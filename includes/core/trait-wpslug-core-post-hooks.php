<?php

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Core_Post_Hooks_Trait {
    public function processSanitizeTitle($title, $raw_title = '', $context = 'display') {
        if ($context !== 'save' || empty($title)) {
            return $title;
        }

        // Skip during admin menu registration; sanitize_title() is used to
        // generate hook suffixes, not content slugs.  Stop-word removal would
        // mangle the suffix and break plugins that match it (e.g. AIOWPM).
        if (doing_action('admin_menu') || doing_action('network_admin_menu') || doing_action('user_admin_menu')) {
            return $title;
        }

        // Skip when ACF internal post types are being saved
        if ($this->isAcfInternalRequest()) {
            return $title;
        }

        try {
            $options = $this->settings->getOptions();

            if (!$options['enable_conversion']) {
                return $title;
            }

            $processed_title = $this->converter->convert($title, $options);
            $processed_title = $this->optimizer->optimize($processed_title, $options);

            return $processed_title;
        } catch (Exception $e) {
            $this->settings->logError('processSanitizeTitle error: ' . $e->getMessage());
            return $title;
        }
    }

    public function processPostData($data, $postarr, $unsanitized_postarr = array(), $update = null) {
        static $is_processing_post = false;
        if ($is_processing_post || empty($data['post_title'])) {
            return $data;
        }

        $is_processing_post = true;
        $original_postarr = func_num_args() >= 3 ? $unsanitized_postarr : $postarr;
        $is_update = func_num_args() >= 4 ? (bool) $update : !empty($postarr['ID']);

        try {
            $post_type = isset($data['post_type']) ? $data['post_type'] : 'post';
            if (in_array($post_type, self::$excluded_post_types, true)) {
                return $data;
            }
            if (!$this->settings->isPostTypeEnabled($post_type)) {
                return $data;
            }

            $options = $this->settings->resolveOptionsForPostType($post_type);

            if (!$options['enable_conversion'] || !$options['auto_convert']) {
                return $data;
            }

            if (isset($postarr['wpslug_disable_conversion']) && $postarr['wpslug_disable_conversion']) {
                return $data;
            }

            if ($this->isPlaceholderTitle($data['post_title'])) {
                return $data;
            }

            $existing_post = !empty($postarr['ID']) ? get_post($postarr['ID']) : null;
            $from_auto_draft = $existing_post && isset($existing_post->post_status) && $existing_post->post_status === 'auto-draft';
            $explicit_set = isset($original_postarr['post_name']) && (string) $original_postarr['post_name'] !== '';
            $explicit_slug = $explicit_set ? (string) $original_postarr['post_name'] : '';
            // wp_insert_post_data $data may omit post_status while the caller
            // payload (postarr / unsanitized) still carries publish/future.
            $post_status = '';
            if (isset($data['post_status']) && (string) $data['post_status'] !== '') {
                $post_status = (string) $data['post_status'];
            } elseif (isset($postarr['post_status'])) {
                $post_status = (string) $postarr['post_status'];
            } elseif (isset($original_postarr['post_status'])) {
                $post_status = (string) $original_postarr['post_status'];
            }
            $publish_like = in_array($post_status, array('publish', 'future'), true);
            $convert_on_publish_only = !empty($options['convert_on_publish_only']);

            // Draft/autosave path: do not call the model. Still drop placeholder
            // Auto Draft pinyin so it cannot freeze into a later publish.
            if ($convert_on_publish_only && !$publish_like) {
                if ($is_update && $from_auto_draft) {
                    $keep_explicit = $explicit_set
                        && $explicit_slug !== (string) $existing_post->post_name
                        && !$this->isPlaceholderSlug($explicit_slug);
                    if (!$keep_explicit) {
                        $data['post_name'] = '';
                    }
                }
                return $data;
            }

            // Leaving auto-draft: regenerate from the real title. Classic CPT
            // editors resubmit the leftover Auto Draft pinyin as post_name;
            // that is not an author-chosen slug. Keep a slug only when the
            // caller sent a different, non-placeholder value.
            if ($is_update && $from_auto_draft) {
                if (
                    $explicit_set &&
                    $explicit_slug !== (string) $existing_post->post_name &&
                    !$this->isPlaceholderSlug($explicit_slug)
                ) {
                    return $data;
                }
            } else {
                // A slug explicitly supplied by a user, REST client or importer
                // is authoritative. Placeholder leftovers (Auto Draft pinyin)
                // are not author-chosen and must regenerate on publish.
                if ($explicit_set && !$this->isPlaceholderSlug($explicit_slug)) {
                    return $data;
                }

                if (
                    !$explicit_set
                    && $is_update
                    && isset($data['post_name'])
                    && (string) $data['post_name'] !== ''
                    && !$this->isPlaceholderSlug($data['post_name'])
                ) {
                    if (!$existing_post || (string) $existing_post->post_name !== '') {
                        return $data;
                    }
                }
            }

            $slug = $this->converter->convert($data['post_title'], $options);
            $slug = $this->optimizer->optimize($slug, $options);

            if ((string) $slug !== '' && $slug !== $data['post_name']) {
                $slug = wp_unique_post_slug(
                    $slug,
                    !empty($postarr['ID']) ? (int) $postarr['ID'] : 0,
                    isset($data['post_status']) ? $data['post_status'] : 'draft',
                    $data['post_type'],
                    isset($data['post_parent']) ? (int) $data['post_parent'] : 0
                );
                $data['post_name'] = $slug;
            }

            return $data;
        } catch (Exception $e) {
            $this->settings->logError('processPostData error: ' . $e->getMessage());
            return $data;
        } finally {
            $is_processing_post = false;
        }
    }

    public function processUniquePostSlug($slug, $post_ID, $post_status, $post_type, $post_parent, $original_slug) {
        try {
            $options = $this->settings->getOptions();

            if (!$options['enable_conversion'] || !$options['auto_convert']) {
                return $slug;
            }

            if ($post_type === 'attachment') {
                return $slug;
            }

            if (in_array($post_type, self::$excluded_post_types, true)) {
                return $slug;
            }

            if (!$this->settings->isPostTypeEnabled($post_type)) {
                return $slug;
            }

            $old_status = get_post_field('post_status', $post_ID, 'edit');

            if ($old_status !== 'publish' && $post_status === 'publish') {
                $converted_slug = $this->converter->convert($slug, $options);
                $converted_slug = $this->optimizer->optimize($converted_slug, $options);
                if (!empty($converted_slug)) {
                    return $converted_slug;
                }
            }

            return $slug;
        } catch (Exception $e) {
            $this->settings->logError('processUniquePostSlug error: ' . $e->getMessage());
            return $slug;
        }
    }

    public function handlePostStatusTransition($new_status, $old_status, $post) {
        if ($new_status !== 'publish' || $old_status === 'publish') {
            return;
        }

        try {
            $options = $this->settings->getOptions();

            if (!$options['enable_conversion'] || !$options['auto_convert']) {
                return;
            }

            if (in_array($post->post_type, self::$excluded_post_types, true)) {
                return;
            }

            if (!$this->settings->isPostTypeEnabled($post->post_type)) {
                return;
            }

            $new_slug = $this->converter->convert($post->post_title, $options);
            $new_slug = $this->optimizer->optimize($new_slug, $options);

            if (!empty($new_slug) && $new_slug !== $post->post_name) {
                $unique_slug = $this->optimizer->generateUniqueSlug($new_slug, $post->ID, $post->post_type);

                wp_update_post(array(
                    'ID' => $post->ID,
                    'post_name' => $unique_slug
                ));
            }
        } catch (Exception $e) {
            $this->settings->logError('handlePostStatusTransition error: ' . $e->getMessage());
        }
    }

    /**
     * WordPress stores new posts as Auto Draft before the editor title exists.
     *
     * @param string $title Post title.
     * @return bool
     * @since 1.2.3
     */
    private function isPlaceholderTitle($title) {
        $normalized = trim((string) $title);
        if ($normalized === '') {
            return true;
        }

        $placeholders = array(
            'Auto Draft',
            '自动草稿',
            '自動草稿',
        );
        if (function_exists('__')) {
            $placeholders[] = __('Auto Draft', 'wpslug');
        }

        return in_array($normalized, $placeholders, true);
    }

    /**
     * Slugs produced from the Auto Draft placeholder, plus WP's own auto-draft name.
     *
     * @param string $slug Post slug.
     * @return bool
     * @since 1.2.3
     */
    private function isPlaceholderSlug($slug) {
        $normalized = (string) $slug;
        if ($normalized === '') {
            return true;
        }

        return (bool) preg_match('/^(?:auto-draft|zi-dong-cao-gao)(?:-\d+)?$/', $normalized);
    }

    /**
     * Detect if the current execution context is saving an ACF internal post type.
     * Checks the call stack for ACF's internal post type class or field save functions.
     */
    private function isAcfInternalRequest() {
        if (function_exists("get_current_screen")) {
            $screen = get_current_screen();
            if ($screen && in_array($screen->post_type, self::$excluded_post_types, true)) {
                return true;
            }
        }

        // Prefer action/filter signals over debug_backtrace (PCP DevelopmentFunctions).
        $acf_actions = [
            "acf/save_post",
            "acf/update_field",
            "acf/update_field_group",
            "acf/import_field_group",
        ];
        foreach ($acf_actions as $action) {
            if (doing_action($action) || did_action($action)) {
                // did_action alone is too sticky; require doing_action for import/update.
                if (doing_action($action)) {
                    return true;
                }
            }
        }
        if (function_exists("acf_get_setting") && !empty($GLOBALS["acf_form"])) {
            return true;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- read-only signal probe.
        if (isset($_POST["acf"]) && is_array($_POST["acf"])) {
            return true;
        }
        // phpcs:enable

        return false;
    }
}
