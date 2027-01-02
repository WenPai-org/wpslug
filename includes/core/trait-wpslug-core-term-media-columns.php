<?php

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Core_Term_Media_Columns_Trait {
    public function processTermData($data, $taxonomy, $args) {
        try {
            $options = $this->settings->getOptions();

            if (!$options['enable_conversion'] || !$options['auto_convert']) {
                return $data;
            }

            if (!$this->settings->isTaxonomyEnabled($taxonomy)) {
                return $data;
            }

            if (!empty($data['name']) && empty($args['slug'])) {
                $slug = $this->converter->convert($data['name'], $options);
                $slug = $this->optimizer->optimize($slug, $options);

                if (!empty($slug)) {
                    $term_args = is_array($args) ? $args : array();
                    if (!isset($term_args['taxonomy'])) {
                        $term_args['taxonomy'] = $taxonomy;
                    }
                    $data['slug'] = function_exists('wp_unique_term_slug')
                        ? wp_unique_term_slug($slug, (object) $term_args)
                        : $slug;
                }
            }

            return $data;
        } catch (Exception $e) {
            $this->settings->logError('processTermData error: ' . $e->getMessage());
            return $data;
        }
    }

    public function processTermDataUpdate($data, $term_id, $taxonomy, $args) {
        try {
            $options = $this->settings->getOptions();

            if (!$options['enable_conversion'] || !$options['auto_convert']) {
                return $data;
            }

            if (!$this->settings->isTaxonomyEnabled($taxonomy)) {
                return $data;
            }

            $existing_term = get_term($term_id, $taxonomy);
            if (!is_wp_error($existing_term) && !empty($existing_term->slug)) {
                return $data;
            }

            if (!empty($data['name']) && empty($args['slug'])) {
                $slug = $this->converter->convert($data['name'], $options);
                $slug = $this->optimizer->optimize($slug, $options);

                if (!empty($slug)) {
                    $term_args = is_array($args) ? $args : array();
                    if (!isset($term_args['taxonomy'])) {
                        $term_args['taxonomy'] = $taxonomy;
                    }
                    $data['slug'] = function_exists('wp_unique_term_slug')
                        ? wp_unique_term_slug($slug, (object) $term_args)
                        : $slug;
                }
            }

            return $data;
        } catch (Exception $e) {
            $this->settings->logError('processTermDataUpdate error: ' . $e->getMessage());
            return $data;
        }
    }

    public function processFileName($filename, $filename_raw = '') {
        try {
            $options = $this->settings->getOptions();

            if (!$options['enable_conversion'] || $options['disable_file_convert']) {
                return $filename;
            }

            $media_mode = $this->settings->getOption('media_conversion_mode', 'normal');
            $media_prefix = $this->settings->getOption('media_file_prefix', '');

            $parts = explode('.', $filename);
            $extension = '';

            if (count($parts) > 1) {
                $extension = array_pop($parts);
                $name = implode('.', $parts);
            } else {
                $name = $filename;
            }

            switch ($media_mode) {
                case 'md5':
                    $converted_name = md5($name . time());
                    break;

                case 'none':
                    $converted_name = $name;
                    break;

                case 'normal':
                default:
                    if ($this->needsConversion($name)) {
                        $converted_name = $this->converter->convert($name, $options);
                        $converted_name = $this->optimizer->optimize($converted_name, $options);
                    } else {
                        $converted_name = $name;
                    }
                    break;
            }

            $media_prefix = is_scalar($media_prefix)
                ? substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) $media_prefix), 0, 50)
                : '';
            if ('' !== $media_prefix) {
                $converted_name = $media_prefix . $converted_name;
            }

            return $extension ? $converted_name . '.' . $extension : $converted_name;
        } catch (Exception $e) {
            $this->settings->logError('processFileName error: ' . $e->getMessage());
            return $filename;
        }
    }

    public function preCategoryNicename($slug, $name = '') {
        try {
            $options = $this->settings->getOptions();

            if (!$options['enable_conversion'] || !$options['auto_convert']) {
                return $slug;
            }

            if ($slug) {
                return $slug;
            }

            // Legacy method is not registered as a hook; keep input handling safe if called directly.
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $tag_name = isset($_POST['tag-name']) ? sanitize_text_field(wp_unslash($_POST['tag-name'])) : $name;

            if ($tag_name) {
                $converted_slug = $this->converter->convert($tag_name, $options);
                $converted_slug = $this->optimizer->optimize($converted_slug, $options);
                return sanitize_title($converted_slug);
            }

            return $slug;
        } catch (Exception $e) {
            $this->settings->logError('preCategoryNicename error: ' . $e->getMessage());
            return $slug;
        }
    }

    public function addSlugColumn($columns) {
        try {
            $options = $this->settings->getOptions();

            if (isset($options['show_slug_column']) && $options['show_slug_column']) {
                $columns['wpslug_slug'] = __('Slug', 'wpslug');
            }

            return $columns;
        } catch (Exception $e) {
            return $columns;
        }
    }

    public function displaySlugColumn($column_name, $post_id) {
        if ($column_name !== 'wpslug_slug') {
            return;
        }

        try {
            $post = get_post($post_id);
            if (!$post || $post->post_status === 'trash') {
                echo '<span class="wenpai-embed wpslug-na">' . esc_html__('N/A', 'wpslug') . '</span>';
                return;
            }

            $permalink = get_permalink($post_id);
            $home_url = trailingslashit(home_url());

            if ($permalink && strpos($permalink, $home_url) === 0) {
                $slug = str_replace($home_url, '/', $permalink);
            } else {
                $slug = '/' . $post->post_name;
            }

            echo '<code class="wenpai-embed wpslug-slug" title="' . esc_attr($slug) . '">' . esc_html($slug) . '</code>';
        } catch (Exception $e) {
            echo '<span class="wenpai-embed wpslug-error">' . esc_html__('Error', 'wpslug') . '</span>';
        }
    }

    private function needsConversion($text) {
        return preg_match('/[^\x00-\x7F]/', $text);
    }
}
