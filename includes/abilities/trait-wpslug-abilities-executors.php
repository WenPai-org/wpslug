<?php
/**
 * Execution callbacks for `wpslug/*` Abilities and WPBee external tools.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Abilities_Executors_Trait
{
    /**
     * Execute `wpslug/status` (read-only, `manage_options`, zero credentials).
     *
     * @param mixed $input Optional input arguments.
     * @return array<string, mixed>|WP_Error
     */
    public static function execute_status($input = array())
    {
        if (!self::permission_manage_options($input)) {
            return new WP_Error(
                'wpslug_forbidden',
                __('权限不足，读取别名转换状态需要 manage_options 权限。', 'wpslug'),
                array('status' => 403)
            );
        }

        $settings = new WPSlug_Settings();
        $options = $settings->getOptions();
        $wpmind_available = function_exists('wpmind_is_available') && (bool) wpmind_is_available();
        $wpmind_installed = $wpmind_available || function_exists('wpmind_is_available') || class_exists('\\WPMind\\WPMind');
        $dict_loaded = is_file(WPSLUG_PLUGIN_DIR . 'includes/dictionary.php');

        $enabled_post_types = isset($options['enabled_post_types']) && is_array($options['enabled_post_types'])
            ? array_values($options['enabled_post_types'])
            : array();
        $enabled_taxonomies = isset($options['enabled_taxonomies']) && is_array($options['enabled_taxonomies'])
            ? array_values($options['enabled_taxonomies'])
            : array();
        $post_type_modes = isset($options['post_type_modes']) && is_array($options['post_type_modes'])
            ? $options['post_type_modes']
            : array();

        $mode = isset($options['conversion_mode']) ? (string) $options['conversion_mode'] : 'pinyin';
        $service = isset($options['translation_service']) ? (string) $options['translation_service'] : 'none';
        $findings = array();
        if (empty($options['enable_conversion'])) {
            $findings[] = 'conversion_off';
        }
        if ($mode === 'semantic_pinyin' && !$wpmind_available) {
            $findings[] = 'semantic_pinyin_needs_wpmind';
        }
        if ($mode === 'translation' && !$wpmind_available && $service === 'none') {
            $findings[] = 'translation_unconfigured';
        }

        $stop_words = array_values(array_filter($settings->getStopWords(), 'strlen'));
        $eco_services = class_exists('WPSlug_Eco_Services', false)
            ? WPSlug_Eco_Services::status_snapshot()
            : array();
        $updater_via_plugincore = false;
        if (class_exists('WPSlug_Updater', false) && WPSlug_Updater::get_instance() !== null) {
            $updater_via_plugincore = WPSlug_Updater::get_instance()->is_using_plugin_core();
        } elseif (class_exists('\\WenPai\\PluginCore\\Updater\\UpdaterClient', false)) {
            $updater_via_plugincore = true;
        }

        return array(
            'plugin_version'          => defined('WPSLUG_VERSION') ? (string) WPSLUG_VERSION : '',
            'enable_conversion'       => !empty($options['enable_conversion']),
            'auto_convert'            => !empty($options['auto_convert']),
            'convert_on_publish_only' => !empty($options['convert_on_publish_only']),
            'conversion_mode'         => $mode,
            'translation_service'     => $service,
            'transliteration_method'  => isset($options['transliteration_method']) ? (string) $options['transliteration_method'] : 'basic',
            'dictionary'              => array(
                'loaded'            => $dict_loaded,
                'source'            => $dict_loaded ? 'bundled_full' : 'fallback_basic',
                'pinyin_separator'  => isset($options['pinyin_separator']) ? (string) $options['pinyin_separator'] : '-',
                'pinyin_format'     => isset($options['pinyin_format']) ? (string) $options['pinyin_format'] : 'full',
                'force_lowercase'   => !empty($options['force_lowercase']),
                'max_length'        => isset($options['max_length']) ? (int) $options['max_length'] : 50,
                'preserve_english'  => !empty($options['preserve_english']),
                'preserve_numbers'  => !empty($options['preserve_numbers']),
                'seo_optimization'  => !empty($options['enable_seo_optimization']),
                'remove_stop_words' => !empty($options['remove_stop_words']),
                'stop_words_count'  => count($stop_words),
            ),
            'scope'                   => array(
                'post'                   => (bool) $settings->isPostTypeEnabled('post'),
                'page'                   => (bool) $settings->isPostTypeEnabled('page'),
                'taxonomy'               => true,
                'media'                  => empty($options['disable_file_convert']),
                'enabled_post_types'     => $enabled_post_types,
                'all_post_types_enabled' => empty($enabled_post_types),
                'post_type_modes'        => $post_type_modes,
                'enabled_taxonomies'     => $enabled_taxonomies,
                'all_taxonomies_enabled' => empty($enabled_taxonomies),
                'media_conversion_mode'  => isset($options['media_conversion_mode']) ? (string) $options['media_conversion_mode'] : 'normal',
                'media_file_prefix'      => isset($options['media_file_prefix']) ? (string) $options['media_file_prefix'] : '',
                'preserve_media_ext'     => !empty($options['preserve_media_extension']),
            ),
            'wpmind_connected'        => $wpmind_available,
            'wpmind'                  => array(
                'installed'                 => $wpmind_installed,
                'available'                 => $wpmind_available,
                'semantic_pinyin_supported' => function_exists('wpmind_pinyin'),
                'translate_supported'       => function_exists('wpmind_translate'),
            ),
            'providers_configured'    => array(
                'wpmind' => $wpmind_available,
                'google' => trim((string) (isset($options['google_api_key']) ? $options['google_api_key'] : '')) !== '',
                'baidu'  => trim((string) (isset($options['baidu_app_id']) ? $options['baidu_app_id'] : '')) !== ''
                    && trim((string) (isset($options['baidu_secret_key']) ? $options['baidu_secret_key'] : '')) !== '',
            ),
            'eco_services'            => $eco_services,
            'updater_via_plugincore'  => $updater_via_plugincore,
            'findings'                => $findings,
        );
    }

    /**
     * Execute `wpslug/convert-preview` (read-only, `edit_posts`, pure memory, max 50 items, zero DB writes).
     *
     * @param mixed $input Input payload with `texts` (or `titles`) and optional `mode`.
     * @return array<string, mixed>|WP_Error
     */
    public static function execute_convert_preview($input = array())
    {
        if (!self::permission_edit_posts($input)) {
            return new WP_Error(
                'wpslug_forbidden',
                __('权限不足，预演别名转换需要 edit_posts 权限。', 'wpslug'),
                array('status' => 403)
            );
        }

        $args = is_array($input) ? $input : array();
        $raw_items = null;
        if (array_key_exists('texts', $args)) {
            $raw_items = $args['texts'];
        } elseif (array_key_exists('titles', $args)) {
            $raw_items = $args['titles'];
        }

        if (!is_array($raw_items) || empty($raw_items)) {
            return new WP_Error(
                'wpslug_invalid_texts',
                __('请传入非空的 texts 标题或文本数组。', 'wpslug'),
                array('status' => 400)
            );
        }

        if (count($raw_items) > self::MAX_PREVIEW_ITEMS) {
            return new WP_Error(
                'wpslug_preview_limit_exceeded',
                sprintf(
                    /* translators: %d: maximum number of preview items allowed per call. */
                    __('单次预演最多支持 %d 条文本。', 'wpslug'),
                    self::MAX_PREVIEW_ITEMS
                ),
                array('status' => 400)
            );
        }

        $converter = new WPSlug_Converter();
        $optimizer = new WPSlug_Optimizer();
        $settings = new WPSlug_Settings();
        $mode_override = '';

        if (isset($args['mode']) && $args['mode'] !== '') {
            $mode_override = sanitize_key((string) $args['mode']);
            if (!$converter->isModeSupported($mode_override)) {
                return new WP_Error(
                    'wpslug_invalid_mode',
                    __('不支持的别名转换模式。', 'wpslug'),
                    array('status' => 400)
                );
            }
        }

        $options = self::prepare_preview_options($settings->getOptions(), $mode_override);
        $active_mode = isset($options['conversion_mode']) ? (string) $options['conversion_mode'] : 'pinyin';
        $items = array();

        foreach (array_values($raw_items) as $raw_text) {
            if (!is_scalar($raw_text)) {
                return new WP_Error(
                    'wpslug_invalid_texts',
                    __('texts 数组中的每一项都必须是字符串。', 'wpslug'),
                    array('status' => 400)
                );
            }
            $source_text = trim((string) $raw_text);
            $converted = $source_text !== '' ? (string) $converter->convert($source_text, $options) : '';
            $final_slug = $converted !== '' ? (string) $optimizer->optimize($converted, $options) : '';

            $items[] = array(
                'original'  => (string) $raw_text,
                'converted' => $converted,
                'slug'      => $final_slug,
                'language'  => $converter->detectLanguage($source_text),
            );
        }

        return array(
            'mode'  => $active_mode,
            'count' => count($items),
            'items' => $items,
        );
    }

    /**
     * Execute `wpslug/batch-fix` (`manage_options`, default `dry_run: true`, `limit <= 100`, WPBee confirm gate).
     *
     * @param mixed $input Input arguments.
     * @return array<string, mixed>|WP_Error
     */
    public static function execute_batch_fix($input = array())
    {
        if (!self::permission_manage_options($input)) {
            return new WP_Error(
                'wpslug_forbidden',
                __('权限不足，批量修复别名需要 manage_options 权限。', 'wpslug'),
                array('status' => 403)
            );
        }

        $args = is_array($input) ? $input : array();
        $dry_run = !(array_key_exists('dry_run', $args) && false === $args['dry_run']);

        $limit = self::DEFAULT_BATCH_LIMIT;
        if (array_key_exists('limit', $args)) {
            if (!is_numeric($args['limit']) || (int) $args['limit'] < 1) {
                return new WP_Error(
                    'wpslug_invalid_limit',
                    __('limit 必须是不小于 1 的整数。', 'wpslug'),
                    array('status' => 400)
                );
            }
            $limit = min(self::MAX_BATCH_LIMIT, (int) $args['limit']);
        }

        $converter = new WPSlug_Converter();
        $mode_override = '';
        if (isset($args['mode']) && $args['mode'] !== '') {
            $mode_override = sanitize_key((string) $args['mode']);
            if (!$converter->isModeSupported($mode_override)) {
                return new WP_Error(
                    'wpslug_invalid_mode',
                    __('不支持的别名转换模式。', 'wpslug'),
                    array('status' => 400)
                );
            }
        }

        $target = self::resolve_batch_target($args);
        if (is_wp_error($target)) {
            return $target;
        }

        $scan = self::build_batch_fix_plan($args, $target, $limit, $mode_override, $converter);
        $plan_payload = array(
            'dry_run'       => true,
            'target'        => $target,
            'limit'         => $limit,
            'matched_count' => $scan['total_matched'],
            'planned_count' => count($scan['items']),
            'updated_count' => 0,
            'truncated'     => $scan['truncated'],
            'items'         => $scan['items'],
        );

        if (
            class_exists('WPBEE_Connect_Confirm')
            && method_exists('WPBEE_Connect_Confirm', 'gate')
            && !self::is_inside_wpbee_rest_runner()
        ) {
            $gate = WPBEE_Connect_Confirm::gate('wpslug/batch-fix', $args, $plan_payload);
            if (is_wp_error($gate)) {
                return $gate;
            }
            if (is_array($gate)) {
                return array_merge($plan_payload, $gate);
            }
        } elseif ($dry_run) {
            return $plan_payload;
        }

        if ($dry_run) {
            return $plan_payload;
        }

        $executed_items = array();
        $updated_count = 0;

        foreach ($scan['items'] as $item) {
            $ok = false;
            if ($item['entity_type'] === 'post') {
                $res = wp_update_post(
                    array(
                        'ID'        => (int) $item['id'],
                        'post_name' => (string) $item['new_slug'],
                    )
                );
                $ok = !is_wp_error($res) && !empty($res);
            } elseif ($item['entity_type'] === 'term' && function_exists('wp_update_term')) {
                $res = wp_update_term(
                    (int) $item['id'],
                    (string) $item['taxonomy'],
                    array('slug' => (string) $item['new_slug'])
                );
                $ok = !is_wp_error($res) && !empty($res);
            }
            $item['updated'] = $ok;
            if ($ok) {
                $updated_count++;
            }
            $executed_items[] = $item;
        }

        return array(
            'dry_run'       => false,
            'target'        => $target,
            'limit'         => $limit,
            'matched_count' => $scan['total_matched'],
            'planned_count' => count($executed_items),
            'updated_count' => $updated_count,
            'truncated'     => $scan['truncated'],
            'items'         => $executed_items,
        );
    }

    /**
     * Detect whether `WPBEE_Connect_Rest::rest_tool_run()` already verified `WPBEE_Connect_Confirm::gate()`.
     *
     * @return bool
     */
    private static function is_inside_wpbee_rest_runner()
    {
        $trace = (new Exception())->getTrace();
        foreach ($trace as $frame) {
            if (
                isset($frame['class'], $frame['function'])
                && $frame['class'] === 'WPBEE_Connect_Rest'
                && $frame['function'] === 'rest_tool_run'
            ) {
                return true;
            }
        }
        return false;
    }
}
