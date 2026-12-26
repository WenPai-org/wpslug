<?php
/**
 * WPSlug Admin post meta box, editor preview AJAX, and bulk actions.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Admin_Editor_Bulk_Trait
{
    public function addPostMetaBox()
    {
        global $post;

        if (!$post || !current_user_can("edit_post", $post->ID)) {
            return;
        }

        $options = $this->settings->getOptions();

        if (
            !$options["enable_conversion"] ||
            !$this->settings->isPostTypeEnabled($post->post_type)
        ) {
            return;
        }

        $display = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::display()
            : ["brand" => "文派素格", "whitelabel" => false];
        $wl = !empty($display["whitelabel"]);
        $brand = "" !== (string) ($display["brand"] ?? "") ? (string) $display["brand"] : __("文派素格", "wpslug");
        $wpmind_ready = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_available()
            : (function_exists("wpmind_is_available") && wpmind_is_available());
        $service = isset($options["translation_service"]) ? (string) $options["translation_service"] : "none";
        $has_translator = ("google" === $service && !empty($options["google_api_key"]))
            || ("baidu" === $service && !empty($options["baidu_app_id"]) && !empty($options["baidu_secret_key"]));
        $can_translate = $wpmind_ready || $has_translator;
        ?>
        <div id="wpslug-editor-tools" class="misc-pub-section wpslug-editor-tools" data-post-id="<?php echo esc_attr(
            (string) $post->ID
        ); ?>">
            <strong><?php echo esc_html($brand . " " . __("预览", "wpslug")); ?></strong>
            <p class="description wpslug-editor-desc">
                <?php esc_html_e(
                    "先预览，确认后再写入。不会在自动保存时静默覆盖。",
                    "wpslug"
                ); ?>
                <?php if (!$can_translate): ?>
                    <?php echo esc_html(
                        $wl
                            ? __("未启用 AI 服务时将回退本地拼音。", "wpslug")
                            : __("未启用文派心思时将回退本地拼音。", "wpslug")
                    ); ?>
                <?php endif; ?>
            </p>
            <p class="wpslug-editor-actions">
                <?php if ($can_translate): ?>
                <button type="button" class="button button-secondary wpslug-editor-seo"><?php echo esc_html($wpmind_ready ? __("用 AI 生成", "wpslug") : __("翻译生成别名", "wpslug")); ?></button>
                <button type="button" class="button button-secondary <?php echo $wpmind_ready ? "wpslug-editor-pinyin" : "wpslug-editor-local-pinyin"; ?>"><?php echo esc_html($wpmind_ready ? __("用语义拼音", "wpslug") : __("预览本地拼音", "wpslug")); ?></button>
                <?php else: ?>
                <button type="button" class="button button-secondary wpslug-editor-local-pinyin"><?php esc_html_e("预览本地拼音", "wpslug"); ?></button>
                <?php endif; ?>
            </p>
            <p class="wpslug-editor-preview" hidden>
                <span class="wpslug-editor-preview-label"><?php esc_html_e(
                    "预览",
                    "wpslug"
                ); ?>:</span>
                <code class="wpslug-editor-preview-value"></code>
                <button type="button" class="button button-primary button-small wpslug-editor-apply">
                    <?php esc_html_e("应用到固定链接", "wpslug"); ?>
                </button>
            </p>
            <p class="wpslug-editor-status description" aria-live="polite"></p>
            <label class="wpslug-disable-section">
                <input type="checkbox" name="wpslug_disable_conversion" value="1">
                <?php esc_html_e(
                    "Disable automatic slug conversion for this post",
                    "wpslug"
                ); ?>
            </label>
        </div>
        <?php
    }

    /**
     * Editor-side preview: generate a candidate slug without writing the post.
     */
    public function ajaxEditorPreview()
    {
        check_ajax_referer("wpslug_editor_nonce", "nonce");

        $post_id = isset($_POST["post_id"]) ? absint($_POST["post_id"]) : 0;
        $text = isset($_POST["text"])
            ? sanitize_text_field(wp_unslash($_POST["text"]))
            : "";
        $feature = isset($_POST["feature"])
            ? sanitize_key(wp_unslash($_POST["feature"]))
            : "seo_slug";
        $post_type = isset($_POST["post_type"])
            ? sanitize_key(wp_unslash($_POST["post_type"]))
            : "post";

        if ($post_id > 0) {
            if (!current_user_can("edit_post", $post_id)) {
                wp_send_json_error(
                    ["message" => __("无权编辑此文章。", "wpslug")],
                    403
                );
            }
            $post = get_post($post_id);
            if ($post) {
                $post_type = $post->post_type;
            }
        } elseif (!current_user_can("edit_posts")) {
            wp_send_json_error(
                ["message" => __("无权生成别名预览。", "wpslug")],
                403
            );
        }

        if ($text === "") {
            wp_send_json_error([
                "message" => __("请先填写标题。", "wpslug"),
            ]);
        }

        if (!in_array($feature, ["seo_slug", "semantic_pinyin", "pinyin"], true)) {
            $feature = "seo_slug";
        }

        $options = $this->settings->resolveOptionsForPostType($post_type);
        $options = $this->settings->applyFeatureToOptions($options, $feature);

        try {
            $converted = $this->converter->convert($text, $options);
            $optimized = $this->optimizer->optimize($converted, $options);
            if ($optimized === "") {
                wp_send_json_error([
                    "message" => __(
                        "生成失败，已可改用本地拼音或稍后重试。",
                        "wpslug"
                    ),
                ]);
            }

            wp_send_json_success([
                "slug" => $optimized,
                "feature" => $feature,
                "mode" => isset($options["conversion_mode"])
                    ? $options["conversion_mode"]
                    : "",
            ]);
        } catch (Exception $e) {
            wp_send_json_error([
                "message" => __(
                    "生成失败，已可改用本地拼音或稍后重试。",
                    "wpslug"
                ),
            ]);
        }
    }

    public function addBulkAction($bulk_actions)
    {
        $options = $this->settings->getOptions();
        if (!$options["enable_conversion"]) {
            return $bulk_actions;
        }

        $modes = $this->settings->getConversionModes();
        $action_text = sprintf(
            /* translators: %s: active conversion mode label. */
            __("Convert Slugs (%s)", "wpslug"),
            $modes[$options["conversion_mode"]]
        );
        $bulk_actions["wpslug-convert"] = $action_text;
        return $bulk_actions;
    }

    public function handleBulkAction($redirect_url, $action, $post_ids)
    {
        if ($action !== "wpslug-convert") {
            return $redirect_url;
        }

        $options = $this->settings->getOptions();
        $converted_count = 0;

        foreach ($post_ids as $post_id) {
            if (!current_user_can("edit_post", $post_id)) {
                continue;
            }

            $post = get_post($post_id);
            if (!$post || !$this->settings->isPostTypeEnabled($post->post_type)) {
                continue;
            }

            $type_options = $this->settings->resolveOptionsForPostType(
                $post->post_type
            );
            $new_slug = $this->converter->convert(
                $post->post_title,
                $type_options
            );
            $new_slug = $this->optimizer->optimize($new_slug, $type_options);

            if (!empty($new_slug) && $new_slug !== $post->post_name) {
                $unique_slug = $this->optimizer->generateUniqueSlug(
                    $new_slug,
                    $post->ID,
                    $post->post_type
                );
                wp_update_post([
                    "ID" => $post->ID,
                    "post_name" => $unique_slug,
                ]);
                $converted_count++;
            }
        }

        $redirect_url = add_query_arg(
            "wpslug-converted",
            $converted_count,
            $redirect_url
        );
        return $redirect_url;
    }

    public function bulkActionNotice()
    {
        // The value is added by handleBulkAction after WordPress verifies the bulk-action nonce.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET["wpslug-converted"])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $count = absint($_GET["wpslug-converted"]);
            $message = sprintf(
                /* translators: %d: number of converted slugs. */
                __("已成功转换 %d 篇内容的别名。", "wpslug"),
                $count
            );
            $tip = __(
                "批量转换会按当前规则重写所选内容的固定链接别名。",
                "wpslug"
            );
            printf(
                '<div class="notice notice-success is-dismissible"><p>%s</p><p>%s</p></div>',
                esc_html($message),
                esc_html($tip)
            );
        }
    }
}
