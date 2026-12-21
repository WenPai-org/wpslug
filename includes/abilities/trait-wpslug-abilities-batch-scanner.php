<?php
/**
 * Abnormal-slug classification and zero-write batch planning helpers for `wpslug/batch-fix`.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Abilities_Batch_Scanner_Trait
{
    /**
     * Classify whether a slug contains Chinese, percent-encoded bytes, or garbled characters.
     *
     * @param string $slug Existing post_name or term slug.
     * @return string Empty string when clean ASCII slug; otherwise reason code.
     */
    public static function classify_abnormal_slug($slug)
    {
        $slug = (string) $slug;
        if ($slug === '') {
            return '';
        }

        $decoded = rawurldecode($slug);
        if (
            !mb_check_encoding($slug, 'UTF-8')
            || !mb_check_encoding($decoded, 'UTF-8')
            || strpos($slug, "\xEF\xBF\xBD") !== false
            || strpos($decoded, "\xEF\xBF\xBD") !== false
        ) {
            return 'garbled';
        }

        if (preg_match('/[\x{4e00}-\x{9fff}]/u', $slug)) {
            return 'chinese';
        }

        if (preg_match('/%[0-9a-fA-F]{2}/', $slug)) {
            if (preg_match('/[\x{4e00}-\x{9fff}]/u', $decoded)) {
                return 'percent_encoded_chinese';
            }
            return 'percent_encoded';
        }

        if (preg_match('/[^\x00-\x7F]/', $slug)) {
            return 'non_ascii';
        }

        if (preg_match('/[^a-zA-Z0-9\-_]/', $slug)) {
            return 'garbled';
        }

        return '';
    }

    /**
     * Resolve effective scan target (`all`, `posts`, `terms`).
     *
     * @param array<string, mixed> $args Input arguments.
     * @return string|WP_Error
     */
    private static function resolve_batch_target(array $args)
    {
        if (isset($args['target']) && $args['target'] !== '') {
            $target = sanitize_key((string) $args['target']);
            if (!in_array($target, array('all', 'posts', 'terms'), true)) {
                return new WP_Error(
                    'wpslug_invalid_target',
                    __('target 必须是 all、posts 或 terms。', 'wpslug'),
                    array('status' => 400)
                );
            }
            return $target;
        }

        $has_post_filter = !empty($args['post_type']) || !empty($args['post_types']);
        $has_term_filter = !empty($args['taxonomy']) || !empty($args['taxonomies']);
        if ($has_term_filter && !$has_post_filter) {
            return 'terms';
        }
        if ($has_post_filter && !$has_term_filter) {
            return 'posts';
        }

        return 'all';
    }

    /**
     * Build a zero-write batch-fix plan across matching posts and/or terms.
     *
     * @param array<string, mixed> $args          Input filters.
     * @param string               $target        Resolved target (`all`, `posts`, `terms`).
     * @param int                  $limit         Clamped item limit (`1..100`).
     * @param string               $mode_override Optional mode override.
     * @param WPSlug_Converter     $converter     Converter instance.
     * @return array{items: array<int, array<string, mixed>>, total_matched: int, truncated: bool}
     */
    private static function build_batch_fix_plan(array $args, $target, $limit, $mode_override, WPSlug_Converter $converter)
    {
        $settings = new WPSlug_Settings();
        $optimizer = new WPSlug_Optimizer();
        $filter_ids = array();
        if (!empty($args['ids']) && is_array($args['ids'])) {
            $filter_ids = array_values(array_filter(array_map('absint', $args['ids'])));
        }

        $items = array();
        $total_matched = 0;
        $reserved = array();

        if ($target === 'all' || $target === 'posts') {
            foreach (self::collect_candidate_posts($args, $settings, $filter_ids) as $post) {
                $old_slug = isset($post->post_name) ? (string) $post->post_name : '';
                $reason = self::classify_abnormal_slug($old_slug);
                if ($reason === '') {
                    continue;
                }
                $post_type = isset($post->post_type) ? (string) $post->post_type : 'post';
                if (!$settings->isPostTypeEnabled($post_type) && empty($args['post_type']) && empty($args['post_types'])) {
                    continue;
                }
                $opts = self::prepare_preview_options($settings->resolveOptionsForPostType($post_type), $mode_override);
                $source = isset($post->post_title) && trim((string) $post->post_title) !== ''
                    ? (string) $post->post_title
                    : rawurldecode($old_slug);
                $new_slug = $optimizer->optimize($converter->convert($source, $opts), $opts);
                if ($new_slug === '') {
                    continue;
                }
                $unique_slug = self::reserve_unique_post_slug($new_slug, (int) $post->ID, $post_type, $optimizer, $reserved);
                if ($unique_slug === '' || $unique_slug === $old_slug) {
                    continue;
                }
                $total_matched++;
                if (count($items) < $limit) {
                    $items[] = array(
                        'entity_type' => 'post',
                        'id'          => (int) $post->ID,
                        'post_id'     => (int) $post->ID,
                        'subtype'     => $post_type,
                        'title'       => isset($post->post_title) ? (string) $post->post_title : '',
                        'old_slug'    => $old_slug,
                        'new_slug'    => $unique_slug,
                        'reason'      => $reason,
                        'updated'     => false,
                    );
                }
            }
        }

        if ($target === 'all' || $target === 'terms') {
            $base_opts = self::prepare_preview_options($settings->getOptions(), $mode_override);
            foreach (self::collect_candidate_terms($args, $settings, $filter_ids) as $term) {
                $old_slug = isset($term->slug) ? (string) $term->slug : '';
                $reason = self::classify_abnormal_slug($old_slug);
                if ($reason === '') {
                    continue;
                }
                $taxonomy = isset($term->taxonomy) ? (string) $term->taxonomy : 'category';
                if (!$settings->isTaxonomyEnabled($taxonomy) && empty($args['taxonomy']) && empty($args['taxonomies'])) {
                    continue;
                }
                $term_id = isset($term->term_id) ? (int) $term->term_id : 0;
                $source = isset($term->name) && trim((string) $term->name) !== ''
                    ? (string) $term->name
                    : rawurldecode($old_slug);
                $new_slug = $optimizer->optimize($converter->convert($source, $base_opts), $base_opts);
                if ($new_slug === '') {
                    continue;
                }
                $unique_slug = self::reserve_unique_term_slug($new_slug, $term_id, $taxonomy, $term, $reserved);
                if ($unique_slug === '' || $unique_slug === $old_slug) {
                    continue;
                }
                $total_matched++;
                if (count($items) < $limit) {
                    $items[] = array(
                        'entity_type' => 'term',
                        'id'          => $term_id,
                        'term_id'     => $term_id,
                        'subtype'     => $taxonomy,
                        'taxonomy'    => $taxonomy,
                        'title'       => isset($term->name) ? (string) $term->name : '',
                        'old_slug'    => $old_slug,
                        'new_slug'    => $unique_slug,
                        'reason'      => $reason,
                        'updated'     => false,
                    );
                }
            }
        }

        return array(
            'items'         => $items,
            'total_matched' => $total_matched,
            'truncated'     => $total_matched > $limit,
        );
    }

    /**
     * Prepare read-only conversion options with optional mode override.
     *
     * @param array<string, mixed> $opts          Base options.
     * @param string               $mode_override Optional conversion mode.
     * @return array<string, mixed>
     */
    private static function prepare_preview_options(array $opts, $mode_override)
    {
        if ($mode_override !== '') {
            $opts['conversion_mode'] = $mode_override;
            if (
                $mode_override === 'translation'
                && (empty($opts['translation_service']) || $opts['translation_service'] === 'none')
                && function_exists('wpmind_is_available')
                && wpmind_is_available()
            ) {
                $opts['translation_service'] = 'wpmind';
            }
        }
        $opts['read_only'] = true;
        return $opts;
    }

    /**
     * Collect candidate posts matching requested post types, status, and IDs.
     *
     * @param array<string, mixed> $args       Input filters.
     * @param WPSlug_Settings      $settings   Settings instance.
     * @param array<int, int>      $filter_ids Optional ID whitelist.
     * @return array<int, object>
     */
    private static function collect_candidate_posts(array $args, WPSlug_Settings $settings, array $filter_ids)
    {
        $post_types = array();
        if (!empty($args['post_types']) && is_array($args['post_types'])) {
            $post_types = array_values(array_filter(array_map('sanitize_key', $args['post_types'])));
        } elseif (!empty($args['post_type'])) {
            $post_types = array(sanitize_key((string) $args['post_type']));
        } else {
            $configured = (array) $settings->getOption('enabled_post_types', array('post', 'page'));
            $post_types = !empty($configured) ? array_values($configured) : array_values((array) get_post_types(array('public' => true)));
        }

        $status = !empty($args['post_status']) ? sanitize_key((string) $args['post_status']) : 'any';
        if (function_exists('get_posts')) {
            $query = array(
                'post_type'              => $post_types,
                'post_status'            => $status === 'any' ? array('publish', 'draft', 'pending', 'future', 'private') : $status,
                'posts_per_page'         => 500,
                'orderby'                => 'ID',
                'order'                  => 'ASC',
                'no_found_rows'          => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            );
            if (!empty($filter_ids)) {
                $query['post__in'] = $filter_ids;
            }
            $posts = get_posts($query);
            return is_array($posts) ? $posts : array();
        }

        $out = array();
        $store = isset($GLOBALS['wpslug_posts']) && is_array($GLOBALS['wpslug_posts']) ? $GLOBALS['wpslug_posts'] : array();
        foreach ($store as $key => $post) {
            if (!is_object($post)) {
                continue;
            }
            $pid = isset($post->ID) ? (int) $post->ID : (int) $key;
            if (!empty($filter_ids) && !in_array($pid, $filter_ids, true)) {
                continue;
            }
            $pt = isset($post->post_type) ? (string) $post->post_type : 'post';
            if (!empty($post_types) && !in_array($pt, $post_types, true)) {
                continue;
            }
            $ps = isset($post->post_status) ? (string) $post->post_status : 'publish';
            if ($status !== 'any' && $ps !== $status) {
                continue;
            }
            $out[] = $post;
        }
        return $out;
    }

    /**
     * Collect candidate taxonomy terms matching requested taxonomies and IDs.
     *
     * @param array<string, mixed> $args       Input filters.
     * @param WPSlug_Settings      $settings   Settings instance.
     * @param array<int, int>      $filter_ids Optional ID whitelist.
     * @return array<int, object>
     */
    private static function collect_candidate_terms(array $args, WPSlug_Settings $settings, array $filter_ids)
    {
        $taxonomies = array();
        if (!empty($args['taxonomies']) && is_array($args['taxonomies'])) {
            $taxonomies = array_values(array_filter(array_map('sanitize_key', $args['taxonomies'])));
        } elseif (!empty($args['taxonomy'])) {
            $taxonomies = array(sanitize_key((string) $args['taxonomy']));
        } else {
            $configured = (array) $settings->getOption('enabled_taxonomies', array('category', 'post_tag'));
            $taxonomies = !empty($configured) ? array_values($configured) : array_values((array) get_taxonomies(array('public' => true)));
        }

        if (function_exists('get_terms')) {
            $query = array(
                'taxonomy'   => $taxonomies,
                'hide_empty' => false,
                'number'     => 500,
                'orderby'    => 'term_id',
                'order'      => 'ASC',
            );
            if (!empty($filter_ids)) {
                $query['include'] = $filter_ids;
            }
            $terms = get_terms($query);
            return is_array($terms) ? $terms : array();
        }

        $out = array();
        $store = isset($GLOBALS['wpslug_terms']) && is_array($GLOBALS['wpslug_terms']) ? $GLOBALS['wpslug_terms'] : array();
        foreach ($store as $key => $term) {
            if (!is_object($term)) {
                continue;
            }
            $tid = isset($term->term_id) ? (int) $term->term_id : (int) $key;
            if (!empty($filter_ids) && !in_array($tid, $filter_ids, true)) {
                continue;
            }
            $tax = isset($term->taxonomy) ? (string) $term->taxonomy : 'category';
            if (!empty($taxonomies) && !in_array($tax, $taxonomies, true)) {
                continue;
            }
            $out[] = $term;
        }
        return $out;
    }

    /**
     * Reserve a unique post slug across both persisted posts and planned batch items.
     *
     * @param string                           $base_slug Candidate slug.
     * @param int                              $post_id   Current post ID.
     * @param string                           $post_type Post type.
     * @param WPSlug_Optimizer                 $optimizer Optimizer instance.
     * @param array<string, array<string,bool>> $reserved In-batch reservation map.
     * @return string
     */
    private static function reserve_unique_post_slug($base_slug, $post_id, $post_type, WPSlug_Optimizer $optimizer, array &$reserved)
    {
        $bucket = 'post:' . $post_type;
        $candidate = $optimizer->generateUniqueSlug($base_slug, $post_id, $post_type);
        $base = $candidate;
        $suffix = 2;
        while (!empty($reserved[$bucket][$candidate]) && $suffix <= 100) {
            $candidate = $optimizer->generateUniqueSlug($base . '-' . $suffix, $post_id, $post_type);
            $suffix++;
        }
        $reserved[$bucket][$candidate] = true;
        return $candidate;
    }

    /**
     * Reserve a unique term slug across persisted terms and planned batch items.
     *
     * @param string                           $base_slug Candidate slug.
     * @param int                              $term_id   Current term ID.
     * @param string                           $taxonomy  Taxonomy slug.
     * @param object                           $term      Term object.
     * @param array<string, array<string,bool>> $reserved In-batch reservation map.
     * @return string
     */
    private static function reserve_unique_term_slug($base_slug, $term_id, $taxonomy, $term, array &$reserved)
    {
        $bucket = 'term:' . $taxonomy;
        $candidate = function_exists('wp_unique_term_slug')
            ? (string) wp_unique_term_slug($base_slug, $term)
            : $base_slug;
        $base = $candidate;
        $suffix = 2;
        while ((!empty($reserved[$bucket][$candidate]) || self::term_slug_conflicts($candidate, $term_id, $taxonomy)) && $suffix <= 100) {
            $candidate = $base . '-' . $suffix;
            $suffix++;
        }
        $reserved[$bucket][$candidate] = true;
        return $candidate;
    }

    /**
     * Check whether another term in the same taxonomy already owns `$slug`.
     *
     * @param string $slug     Candidate slug.
     * @param int    $term_id  Current term ID.
     * @param string $taxonomy Taxonomy name.
     * @return bool
     */
    private static function term_slug_conflicts($slug, $term_id, $taxonomy)
    {
        if (function_exists('get_term_by')) {
            $found = get_term_by('slug', $slug, $taxonomy);
            return is_object($found) && isset($found->term_id) && (int) $found->term_id !== (int) $term_id;
        }
        return false;
    }
}
