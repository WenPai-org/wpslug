<?php
/**
 * WPSlug Admin permalink notice, asset enqueueing, AJAX preview, and API test.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Admin_Assets_Ajax_Trait
{
    public function addPermalinkNotice()
    {
        // Deprecated: avoid injecting unsolicited banners on WP core options-permalink.php (HOST-SURFACES-STD-2026-24).
    }

    public function displayPermalinkNotice()
    {
        // No-op kept for backward compatibility (M-112 method contract).
    }

    /**
     * Sanitize callback of wpslug_options.
     *
     * Settings forms post the kit tab marker (tab_input_html()): the kit then
     * writes only that form's fields, keeps every other field as saved, and
     * writes nothing when the marker's nonce is forged or expired (tab_expired).
     * The input goes to the kit untouched; merging the saved option in first
     * would hide an unticked checkbox on the saved form.
     *
     * Without a marker (update_option() from code, CLI, import, older forms)
     * keys absent from the input keep their saved value, so a partial array
     * never turns other toggles off or empties multiselects.
     *
     * @param mixed $input Raw value.
     * @return array
     */
    public function validateOptions($input)
    {
        $posted = is_array($input) ? $input : [];
        $fw = $this->fw();
        $tab_key = $fw ? Wenpai_Admin_Settings::TAB_KEY : "__wenpai_tab";
        if (isset($posted[$tab_key]) && is_scalar($posted[$tab_key])) {
            // Remembered for one minute so the page reopens on the saved form.
            set_transient("wpslug_admin_tab", sanitize_key((string) $posted[$tab_key]), 60);
            return $this->settings->validateOptions($posted);
        }
        return $this->settings->validateOptions(array_merge($this->settings->getOptions(), $posted));
    }

    public function enqueueScripts($hook)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page slug check for asset scoping.
        $current_page = isset($_GET["page"]) ? sanitize_key(wp_unslash($_GET["page"])) : "";
        $is_wpslug_page = "toplevel_page_wpslug" === $hook
            || "settings_page_wpslug" === $hook
            || "settings_page_wpslug-network" === $hook
            || ("" !== $this->page_hook && $hook === $this->page_hook)
            || (is_string($hook) && "_page_wpslug" === substr($hook, -12))
            || "wpslug" === $current_page
            || "wpslug-network" === $current_page;

        if ($is_wpslug_page) {
            $this->enqueueSettingsAssets();
            return;
        }

        if ("edit.php" === $hook) {
            if ($this->settings->getOption("show_slug_column")) {
                if (function_exists("wenpai_admin_ui_boot")) { wenpai_admin_ui_boot(); }
                if (class_exists("Wenpai_Admin_Loader", false)) {
                    Wenpai_Admin_Loader::enqueue(["full" => false]);
                    if (function_exists("wp_add_inline_style")) {
                        wp_add_inline_style(Wenpai_Admin_Loader::EMBED_HANDLE, '.wp-list-table .wpslug-slug{display:inline-block;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:middle;padding:2px 6px;border-radius:var(--we-r);font-size:12px;background:var(--we-bg);color:var(--we-i);}.wp-list-table .wpslug-na{color:var(--we-m);font-style:italic;font-size:12px;}.wp-list-table .wpslug-error{color:var(--we-b);font-size:12px;}');
                    }
                }
            }
            return;
        }

        if (in_array($hook, ["post.php", "post-new.php"], true)) {
            $screen = function_exists("get_current_screen")
                ? get_current_screen()
                : null;
            $post_type = $screen && !empty($screen->post_type)
                ? $screen->post_type
                : "post";
            // Block editor loads via enqueue_block_editor_assets instead.
            if (
                function_exists("use_block_editor_for_post_type") &&
                use_block_editor_for_post_type($post_type)
            ) {
                return;
            }
            $this->enqueueEditorAssets(false);
        }
    }

    /**
     * Block editor assets (Gutenberg sidebar panel).
     */
    public function enqueueBlockEditorAssets()
    {
        // Setting "show_editor_panel" (default off): when off, register and
        // enqueue nothing, so the panel's script and style never load.
        if (!$this->settings->getOption("show_editor_panel")) {
            return;
        }
        $this->enqueueEditorAssets(true);
    }

    private function enqueueSettingsAssets()
    {
        if (function_exists("wenpai_admin_ui_boot")) {
            wenpai_admin_ui_boot();
        }
        if (class_exists("Wenpai_Admin_Loader", false)) {
            Wenpai_Admin_Loader::enqueue(["full" => true]);
        }
        wp_enqueue_script(
            "wpslug-admin",
            WPSLUG_PLUGIN_URL . "assets/admin.js",
            ["jquery", "wenpai-admin-ui"],
            WPSLUG_VERSION,
            true
        );
        wp_enqueue_style(
            "wpslug-admin",
            WPSLUG_PLUGIN_URL . "assets/admin.css",
            ["wenpai-admin-ui"],
            WPSLUG_VERSION
        );

        $saved_tab = get_transient("wpslug_admin_tab");
        if ($saved_tab) {
            delete_transient("wpslug_admin_tab");
        }

        wp_localize_script("wpslug-admin", "wpslug_ajax", [
            "ajax_url" => admin_url("admin-ajax.php"),
            "nonce" => wp_create_nonce("wpslug_nonce"),
            "current_tab" => $saved_tab ?: "general",
            "strings" => [
                "preview" => __("实时预览", "wpslug"),
                "converting" => __("转换中…", "wpslug"),
                "no_text" => __("请输入要预览的标题。", "wpslug"),
                "conversion_error" => __("转换失败，请检查相关设置。", "wpslug"),
                "seo_word_warning" => __("词数过多可能不利于搜索收录。", "wpslug"),
            ],
        ]);
    }

    /**
     * @param bool $block Whether loading inside the block editor.
     */
    private function enqueueEditorAssets($block)
    {
        $screen = function_exists("get_current_screen")
            ? get_current_screen()
            : null;
        $post_type = $screen && !empty($screen->post_type)
            ? $screen->post_type
            : "post";

        if (!$this->settings->isPostTypeEnabled($post_type)) {
            return;
        }

        $options = $this->settings->getOptions();
        if (empty($options["enable_conversion"])) {
            return;
        }

        $deps = ["jquery"];
        if ($block) {
            $deps = [
                "wp-plugins",
                "wp-editor",
                "wp-edit-post",
                "wp-element",
                "wp-components",
                "wp-data",
                "wp-i18n",
            ];
        }

        $css_deps = [];
        if (!$block) {
            if (function_exists("wenpai_admin_ui_boot")) {
                wenpai_admin_ui_boot();
            }
            if (class_exists("Wenpai_Admin_Loader", false)) {
                Wenpai_Admin_Loader::enqueue(["full" => false]);
                $css_deps[] = Wenpai_Admin_Loader::EMBED_HANDLE;
            }
        }

        // filemtime so sidebar CSS/JS updates land without a plugin version bump.
        $editor_css = WPSLUG_PLUGIN_DIR . "assets/editor.css";
        $editor_js = WPSLUG_PLUGIN_DIR . "assets/editor.js";
        wp_enqueue_style(
            "wpslug-editor",
            WPSLUG_PLUGIN_URL . "assets/editor.css",
            $css_deps,
            is_readable($editor_css) ? (string) filemtime($editor_css) : WPSLUG_VERSION
        );
        wp_enqueue_script(
            "wpslug-editor",
            WPSLUG_PLUGIN_URL . "assets/editor.js",
            $deps,
            is_readable($editor_js) ? (string) filemtime($editor_js) : WPSLUG_VERSION,
            true
        );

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

        wp_localize_script("wpslug-editor", "wpslugEditor", [
            "ajaxUrl" => admin_url("admin-ajax.php"),
            "nonce" => wp_create_nonce("wpslug_editor_nonce"),
            "postType" => $post_type,
            "wpmindReady" => $wpmind_ready,
            "hasTranslator" => $has_translator,
            "canTranslate" => $can_translate,
            "isBlock" => (bool) $block,
            "strings" => [
                "panelTitle" => __("别名", "wpslug"),
                "seoButton" => $wpmind_ready ? __("用 AI 生成", "wpslug") : __("翻译生成别名", "wpslug"),
                "pinyinButton" => __("用语义拼音", "wpslug"),
                "localPinyinButton" => __("预览本地拼音", "wpslug"),
                "applyButton" => __("应用到固定链接", "wpslug"),
                "generating" => __("生成中…", "wpslug"),
                "emptyTitle" => __("请先填写标题。", "wpslug"),
                "previewLabel" => __("预览", "wpslug"),
                "applied" => __("已写入固定链接，保存后生效。", "wpslug"),
                "error" => __("生成失败，已可改用本地拼音或稍后重试。", "wpslug"),
                "wpmindMissing" => $wl
                    ? __("未启用 AI 服务时将回退本地拼音。", "wpslug")
                    : __("未启用文派心思时将回退本地拼音。", "wpslug"),
                "hint" => __(
                    "先预览，确认后再写入。不会在自动保存时静默覆盖。",
                    "wpslug"
                ),
            ],
        ]);
    }

    public function ajaxPreview()
    {
        check_ajax_referer("wpslug_nonce", "nonce");

        if (!current_user_can("manage_options")) {
            wp_send_json_error(["message" => __("You are not allowed to manage WPSlug settings.", "wpslug")], 403);
        }

        $text = isset($_POST["text"]) ? sanitize_text_field(wp_unslash($_POST["text"])) : "";
        $options = $this->settings->getOptions();
        // Preview may include the unsaved settings form. Validate, do not save.
        // Nonce checked above with check_ajax_referer().
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (isset($_POST["wpslug_options"]) && is_array($_POST["wpslug_options"])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $posted = wp_unslash($_POST["wpslug_options"]);
            $draft = $this->settings->validateOptions(array_merge($options, $posted));
            if (is_array($draft) && $draft !== []) {
                $options = $draft;
            }
        }

        if (empty($text)) {
            wp_send_json_error([
                "message" => __("Please enter some text to preview.", "wpslug"),
            ]);
        }

        try {
            $converted = $this->converter->convert($text, $options);
            $optimized = $this->optimizer->optimize($converted, $options);

            wp_send_json_success([
                "original" => $text,
                "converted" => $converted,
                "optimized" => $optimized,
                "final" => $optimized,
                "mode" => $options["conversion_mode"],
                "detected_language" => $this->converter->detectLanguage($text),
            ]);
        } catch (Exception $e) {
            wp_send_json_error([
                "message" => __(
                    "Conversion failed. Please check your settings.",
                    "wpslug"
                ),
            ]);
        }
    }

    /**
     * Kit action handler for Test Connection (wp_ajax_wpslug_test_api).
     * Wenpai_Admin_Settings::handle_ajax() has already checked the nonce and
     * manage_options before this runs.
     *
     * @param array $values Posted values of wpslug_options (an empty secret means the saved one).
     * @return string|WP_Error Success receipt, or an error naming the service.
     */
    public function testApiAction($values = [])
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked in Wenpai_Admin_Settings::handle_ajax().
        $service = isset($_POST["service"]) ? sanitize_key(wp_unslash($_POST["service"])) : "";
        return $this->testApi($service, is_array($values) ? $values : []);
    }

    /**
     * Test one translation service with the given (possibly unsaved) values.
     *
     * @param string $service google|baidu.
     * @param array  $values  Field values over the saved options.
     * @return string|WP_Error
     */
    public function testApi($service, array $values = [])
    {
        $options = array_merge($this->settings->getOptions(), $values);

        if ($service === "google") {
            $failed = __("Could not connect to Google Translate. Please check the key.", "wpslug");
            if (trim((string) $options["google_api_key"]) === "") {
                return new WP_Error("wpslug_missing_key", __("Enter the API key first.", "wpslug"));
            }
        } elseif ($service === "baidu") {
            $failed = __("Could not connect to Baidu Translate. Please check the key.", "wpslug");
            if (trim((string) $options["baidu_app_id"]) === "" || trim((string) $options["baidu_secret_key"]) === "") {
                return new WP_Error("wpslug_missing_key", __("Enter the App ID and Secret Key first.", "wpslug"));
            }
        } else {
            return new WP_Error("wpslug_invalid_service", __("Could not run the test. Please choose a translation service first.", "wpslug"));
        }

        // The translator falls back to local pinyin when the service fails, so
        // a result equal to that fallback means the service did not answer.
        $probe = "你好";
        $test_options = array_merge($options, [
            "translation_service" => $service,
            "translation_source_lang" => "zh",
            "translation_target_lang" => "en",
        ]);
        $fallback = $this->converter->convert($probe, array_merge($test_options, ["conversion_mode" => "pinyin"]));

        try {
            $result = (new WPSlug_Translator())->translate($probe, $test_options);
        } catch (Exception $e) {
            return new WP_Error("wpslug_test_exception", $failed);
        }

        if (is_string($result) && $result !== "" && $result !== $fallback) {
            return __("Connected.", "wpslug");
        }
        return new WP_Error("wpslug_test_failed", $failed);
    }
}
