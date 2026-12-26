<?php
/**
 * WPSlug Admin menu, notices, settings registration, and page rendering.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Admin_Page_Trait
{
    public function handleReset()
    {
        if (!current_user_can("manage_options")) {
            wp_die(esc_html__("You do not have sufficient permissions to access this page.", "wpslug"));
        }
        check_admin_referer("wpslug_reset");
        $tools_url = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::settings_url(["tab" => "tools"])
            : admin_url("options-general.php?page=wpslug&tab=tools");
        if (empty($_POST["wpslug_reset_confirm"])) {
            wp_safe_redirect(add_query_arg("wpslug_notice", "reset-confirm", $tools_url));
            exit;
        }
        delete_option("wpslug_options");
        wp_safe_redirect(add_query_arg("settings-updated", "true", $tools_url));
        exit;
    }


    /**
     * Register standardized WordPress Plugins list (`plugins.php`) action and row meta links.
     *
     * @return void
     */
    public function registerPluginLinks()
    {
        if (!defined("WPSLUG_PLUGIN_FILE") || !class_exists("Wenpai_Admin_Shell", false)) {
            return;
        }
        $display = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::display()
            : [
                "homepage_url" => "https://wpcy.com/slug",
                "docs_url" => "https://docs.cocobook.com/books/wpslug",
                "feedback_url" => "https://wpcy.com/support",
                "whitelabel" => false,
                "hide_links" => false,
            ];
        $hide_links = !empty($display["whitelabel"]) && !empty($display["hide_links"]);
        $homepage_url = $hide_links ? "" : $display["homepage_url"];
        $docs_url = $hide_links
            ? ("https://wpcy.com/slug" === $display["docs_url"] || "https://wpcy.com/document" === $display["docs_url"] || "https://docs.cocobook.com/books/wpslug" === $display["docs_url"] ? "" : $display["docs_url"])
            : ("https://wpcy.com/slug" === $display["docs_url"] ? "https://docs.cocobook.com/books/wpslug" : $display["docs_url"]);

        Wenpai_Admin_Shell::register_plugin_links(
            WPSLUG_PLUGIN_FILE,
            [
                "slug" => "wpslug",
                "menu_slug" => "wpslug",
                "homepage_url" => $homepage_url,
                "docs_url" => $docs_url,
                "support_url" => $display["feedback_url"],
            ]
        );
    }

    /**
     * Give the list table a slug so "View details" appears (Update URI plugins
     * only get a slug after an update check lands in the transient).
     *
     * @param array<string, array<string, mixed>> $plugins Plugins.
     * @return array<string, array<string, mixed>>
     */
    public function injectPluginSlug($plugins)
    {
        $file = WPSLUG_PLUGIN_BASENAME;
        if (isset($plugins[$file]) && empty($plugins[$file]["slug"])) {
            $plugins[$file]["slug"] = "wpslug";
        }
        return $plugins;
    }

    public function bodyClass($classes)
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if (isset($_GET["page"]) && "wpslug" === sanitize_key(wp_unslash($_GET["page"]))) {
            $classes .= " wpslug-admin";
        }
        // phpcs:enable
        return $classes;
    }

    public function addAdminMenu()
    {
        if (class_exists("WPSlug_Multisite_Store", false) && WPSlug_Multisite_Store::should_hide_subsite_menu()) {
            return;
        }
        $display = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::display()
            : ["brand" => "", "menu_label" => "", "whitelabel" => false];
        $wl = !empty($display["whitelabel"]);
        $menu_label = "" !== (string) ($display["menu_label"] ?? "")
            ? (string) $display["menu_label"]
            : ($wl ? __("别名", "wpslug") : __("素格", "wpslug"));
        $page_title = "" !== (string) ($display["brand"] ?? "")
            ? (string) $display["brand"]
            : __("文派素格", "wpslug");

        if (class_exists("Wenpai_Admin_Menu", false)) {
            $hook = Wenpai_Admin_Menu::register([
                "slug" => "wpslug",
                "label" => $menu_label,
                "title" => $page_title,
                "render" => [$this, "displayAdminPage"],
            ]);
            if (is_string($hook)) {
                $this->page_hook = $hook;
            }
            return;
        }
        $hook = add_options_page(
            $page_title,
            $menu_label,
            "manage_options",
            "wpslug",
            [$this, "displayAdminPage"]
        );
        if (is_string($hook)) {
            $this->page_hook = $hook;
        }
    }

    public function registerSettings()
    {
        register_setting("wpslug_settings", "wpslug_options", [
            "type" => "array",
            "sanitize_callback" => [$this, "validateOptions"],
            "default" => [],
            "show_in_rest" => false,
        ]);

        add_filter("wp_redirect", [$this, "preventDefaultNotice"], 10, 2);

        // Test Connection (kit field action on the key fields). admin_init runs
        // on admin-ajax.php before wp_ajax_*; the kit checks the nonce
        // (_wpnonce, action wpslug_test_api) and manage_options in handle_ajax().
        $fw = $this->fw();
        if ($fw) {
            $fw->ajax_action("wpslug_test_api", [$this, "testApiAction"], ["capability" => "manage_options"]);
        }
    }

    public function preventDefaultNotice($location, $status)
    {
        if (strpos($location, "page=wpslug") !== false) {
            if (strpos($location, "settings-updated=true") !== false) {
                return $location;
            }
        }
        return $location;
    }

    public function showAdminNotices()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Allowlisted admin notice codes.
        if (isset($_GET["page"], $_GET["wpslug-error"]) && "wpslug" === sanitize_key(wp_unslash($_GET["page"]))) {
            $code = sanitize_key(wp_unslash($_GET["wpslug-error"]));
            $map = [
                "invalid_nonce" => __("安全校验失败，请刷新页面后重试。", "wpslug"),
                "permission_denied" => __("您没有权限执行此操作。", "wpslug"),
                "reset_failed" => __("重置设置失败，请重试。", "wpslug"),
                "api_test_failed" => __("翻译接口测试失败，请检查配置。", "wpslug"),
                "save_failed" => __("保存设置失败，请检查填写内容。", "wpslug"),
            ];
            if (isset($map[$code])) {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($map[$code]) . "</p></div>";
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if (current_user_can("manage_options") && is_array($this->settings->pullWpmindQuotaNotice())) {
            $display = class_exists("WPSlug_Suite_Integration", false) ? WPSlug_Suite_Integration::display() : ["brand" => "文派素格", "whitelabel" => false];
            $brand = "" !== (string) ($display["brand"] ?? "") ? (string) $display["brand"] : __("文派素格", "wpslug");
            $wpmind_url = class_exists("WPSlug_Suite_Integration", false) ? WPSlug_Suite_Integration::wpmind_settings_url() : admin_url("admin.php?page=wpmind"); // wenpai-lint-disable-line plugin-rules -- WPMind top-level hub fallback when suite/menu helper is absent.
            $link = '<a href="' . esc_url($wpmind_url) . '">' . esc_html(!empty($display["whitelabel"]) ? __("AI 服务设置", "wpslug") : __("文派心思设置", "wpslug")) . "</a>";
            /* translators: %s: Plugin brand name. */
            $msg1 = sprintf(esc_html__("AI 服务调用暂不可用，%s 已自动回退本地拼音以确保保存不中断。", "wpslug"), esc_html($brand));
            /* translators: %s: AI settings link HTML. */
            $msg2 = sprintf(esc_html__("可在 %s 检查模型通道，或改用自有翻译密钥。", "wpslug"), $link);
            echo '<div class="notice notice-warning is-dismissible"><p>' . $msg1 . " " . $msg2 . "</p></div>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $msg1/$msg2 are pre-escaped.
        }
    }


    /**
     * The kit settings instance. The kit is vendored in lib/ and always loaded
     * (the page shell needs it too), so there is no hand-written fallback.
     *
     * @return Wenpai_Admin_Settings|null
     */
    private function fw()
    {
        return $this->settings->getFramework();
    }

    /**
     * Echo one framework field.
     *
     * @param string $id Field id.
     */
    private function field($id)
    {
        $fw = $this->fw();
        if ($fw) {
            $fw->render_field($id);
        }
    }

    /**
     * Data attributes that make a hand-written block follow a field (kit depends_on).
     *
     * @param array $depends_on Same shape as the schema key.
     * @return string Leading space included, or ''.
     */
    private function dependsAttrs(array $depends_on)
    {
        $fw = $this->fw();
        return $fw ? $fw->depends_on_attrs($depends_on) : "";
    }

    /**
     * Same attributes as dependsAttrs(), as an array for Wenpai_Admin_UI attrs.
     *
     * @param array $depends_on Same shape as the schema key.
     * @return array<string, string>
     */
    private function dependsAttrList(array $depends_on)
    {
        $attrs = [];
        if (preg_match_all('/([a-zA-Z0-9-]+)="([^"]*)"/', $this->dependsAttrs($depends_on), $m, PREG_SET_ORDER)) {
            foreach ($m as $pair) {
                $attrs[$pair[1]] = html_entity_decode($pair[2], ENT_QUOTES);
            }
        }
        return $attrs;
    }

    /**
     * Simple-page row: title and description on the left, the kit switch on the right.
     *
     * @param string $id Toggle field id.
     */
    private function renderSwitchRow($id)
    {
        $fw = $this->fw();
        if (!$fw) {
            return;
        }
        $f = $fw->fields()[$id];
        $rid = "wpslug-row-" . $id;
        ob_start();
        $fw->render_control($id, ["labelledby" => $rid . "-t"]);
        $control = (string) ob_get_clean();
        $wpslug_ui_html = Wenpai_Admin_UI::row_html([
            "title" => $f["label"],
            "title_id" => $rid . "-t",
            "tip" => $f["desc"],
            "control_html" => $control,
            "attrs" => $this->dependsAttrList((array) $f["depends_on"]),
        ]);
        echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
    }

    private function renderPreviewCard()
    {
        $wpslug_ui_html = Wenpai_Admin_UI::card_open_html([
            "class" => "wpslug-preview",
            "title" => __("实时预览", "wpslug"),
            "tip" => __("输入测试标题，即时查看当前规则生成的别名。", "wpslug"),
            "icon" => "eye",
        ]);
        echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
        ?>
          <div class="wpslug-preview-fields">
            <div class="field wenpai-field--row wenpai-field--center">
              <div class="field-label"><label class="wenpai-field__label" for="wpslug-preview-input"><?php esc_html_e("原文", "wpslug"); ?></label></div>
              <div class="field-ctl"><input type="search" id="wpslug-preview-input" placeholder="<?php esc_attr_e("输入标题以预览转换结果…", "wpslug"); ?>" autocomplete="off"></div>
            </div>
            <div class="field wenpai-field--row wenpai-field--center" id="wpslug-preview-result-row" hidden>
              <div class="field-label" id="wpslug-preview-result-label"><span class="wenpai-field__label"><?php esc_html_e("别名", "wpslug"); ?></span></div>
              <div class="field-ctl"><div class="preview-out" id="wpslug-preview-result" role="status" aria-live="polite" aria-labelledby="wpslug-preview-result-label"></div></div>
            </div>
          </div>
          <p class="meta"><?php esc_html_e("不写进文章。输入后直接显示。", "wpslug"); ?></p>
        <?php
        echo Wenpai_Admin_UI::card_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
    }

    public function displayAdminPage()
    {
        if (!current_user_can("manage_options")) {
            wp_die(
                esc_html__(
                    "You do not have sufficient permissions to access this page.",
                    "wpslug"
                )
            );
        }

        $options = $this->settings->getOptions();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $tab = isset($_GET["tab"]) ? sanitize_key(wp_unslash($_GET["tab"])) : "overview";
        $mode = isset($_GET["mode"]) ? sanitize_key(wp_unslash($_GET["mode"])) : "simple";
        // phpcs:enable
        if (!in_array($tab, ["overview", "settings", "tools", "help"], true)) {
            $tab = "overview";
        }
        if ($mode !== "advanced") {
            $mode = "simple";
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view parameter.
        $section = isset($_GET["section"]) ? sanitize_key(wp_unslash($_GET["section"])) : "pinyin";
        $adv_sections = array_intersect_key(
            $this->settings->advancedSections(),
            array_flip($this->visibleSections($options))
        );
        if (!isset($adv_sections[$section])) {
            $section = "pinyin";
        }
        if (function_exists("wenpai_admin_ui_boot")) {
            wenpai_admin_ui_boot();
        }
        $url = static function ($t, $extra = []) {
            $args = array_merge(["tab" => $t], $extra);
            if (class_exists("WPSlug_Suite_Integration", false)) {
                return WPSlug_Suite_Integration::settings_url($args);
            }
            return admin_url("options-general.php?" . http_build_query(array_merge(["page" => "wpslug"], $args)));
        };
        include WPSLUG_PLUGIN_DIR . "templates/admin/page.php";
    }

    /**
     * Advanced sections shown for the saved settings. Decided on the server
     * from saved values (no live switching): transliteration only when it is
     * the global mode; translation when it is the global mode or a post type
     * uses multi-language translation. Pinyin is the fallback of every mode,
     * so it always shows. Fields of a section that is not shown are not in the
     * form, and validateOptions() keeps their saved values.
     *
     * @param array $options Saved options.
     * @return string[] Section ids.
     */
    public function visibleSections($options)
    {
        return $this->settings->visibleSections($options);
    }

    private function renderPinyinSettings($options)
    {
        $this->field("pinyin_format");
        $this->field("pinyin_separator");
        $this->field("preserve_english");
        $this->field("preserve_numbers");
    }

    private function renderTransliterationSettings($options)
    {
        $this->field("transliteration_method");
    }

    /**
     * Render the S1 dual-state contextual linkage row for WPMind in translation settings.
     *
     * Active: shows synced state + direct button to WPMind settings.
     * Inactive + non-whitelabel: calm suggestion pointing to wpcy.com/mind.
     * Inactive + whitelabel: hidden.
     *
     * @return void
     */
    private function renderWpmindTranslationSlot()
    {
        if (!class_exists("Wenpai_Admin_UI", false)) {
            return;
        }
        $wpmind_ready = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_available()
            : (function_exists("wpmind_is_available") && wpmind_is_available());
        $wpmind_installed = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_installed_active()
            : ($wpmind_ready || defined("WPMIND_VERSION") || class_exists("\WPMind\Plugin", false) || class_exists("\WPMind\WPMind", false));
        $display = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::display()
            : ["whitelabel" => false, "hide_links" => false];
        $wl = !empty($display["whitelabel"]);
        $hide_links = $wl && !empty($display["hide_links"]);
        if (!$wpmind_ready && !$wpmind_installed && $hide_links) {
            return;
        }
        $wpmind_url = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::wpmind_settings_url()
            : admin_url("admin.php?page=wpmind"); // wenpai-lint-disable-line plugin-rules -- WPMind top-level hub fallback when suite/menu helper is absent.

        Wenpai_Admin_UI::unlock_gate([
            "requires_plugin" => "wpmind",
            "active" => $wpmind_ready || $wpmind_installed,
            "feature_title" => $wl ? __("AI 模型路由", "wpslug") : __("文派心思模型路由", "wpslug"),
            "feature_desc" => $wl
                ? __("启用 AI 服务后复用全站统一翻译接口。", "wpslug")
                : __("启用文派心思后复用全站统一模型路由。", "wpslug"),
            "active_desc" => $wpmind_ready
                ? ($wl ? __("已联动全站统一 AI 模型路由。", "wpslug") : __("已联动文派心思统一模型路由。", "wpslug"))
                : __("已启用，完成模型配置后即可使用。", "wpslug"),
            "caller_slug" => "wpslug",
            "active_status_state" => $wpmind_ready ? "ok" : "warn",
            "active_status_label" => $wpmind_ready
                ? ($wl ? __("已联动 AI 服务", "wpslug") : __("已联动文派心思", "wpslug"))
                : __("待配置", "wpslug"),
            "cta_label" => __("了解文派心思", "wpslug"),
            "manage_url" => $wpmind_url,
            "manage_label" => $wpmind_ready
                ? __("打开设置", "wpslug")
                : __("去配置", "wpslug"),
            "whitelabel" => $wl,
            "class" => "wpslug-wpmind-s1",
        ]);
    }

    /**
     * Translation. Key fields follow translation_service through depends_on;
     * Test Connection is a kit field action on google_api_key and
     * baidu_secret_key; WPMind is the kit read-only status field plus S1 slot.
     */
    private function renderTranslationSettings($options)
    {
        $this->renderWpmindTranslationSlot();
        $this->field("translation_service");
        $this->field("translation_source_lang");
        $this->field("translation_target_lang");
        ?>
        <?php $this->field("google_api_key"); ?>
        <div class="wpslug-api-actions"<?php echo $this->dependsAttrs(["field" => "translation_service", "value" => "google"]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
            <a href="https://cloud.google.com/translate/docs/setup" target="_blank" rel="noopener noreferrer"><?php esc_html_e("获取密钥", "wpslug"); ?><span class="screen-reader-text"><?php esc_html_e("(opens in a new tab)", "wpslug"); ?></span></a>
        </div>
        <?php $this->field("baidu_app_id"); ?>
        <?php $this->field("baidu_secret_key"); ?>
        <div class="wpslug-api-actions"<?php echo $this->dependsAttrs(["field" => "translation_service", "value" => "baidu"]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
            <a href="https://fanyi-api.baidu.com/doc/21" target="_blank" rel="noopener noreferrer"><?php esc_html_e("获取密钥", "wpslug"); ?><span class="screen-reader-text"><?php esc_html_e("(opens in a new tab)", "wpslug"); ?></span></a>
        </div>
        <?php
    }

    /**
     * SEO. Disabled-with-reason linkage is kit depends_on (mode "disable")
     * in the schema. conversion_mode is on the simple page, not here: the kit
     * prints the condition's result against saved values (initial disabled
     * state and data-wenpai-depends-saved), so no mirror control is needed.
     */
    private function renderSEOSettings($options)
    {
        $this->field("enable_seo_optimization");
        $this->field("smart_punctuation");
        $this->field("mixed_content_optimization");
        $this->field("remove_stop_words");
        $this->field("seo_max_words");
        $this->field("stop_words_list");
    }

    private function renderMediaSettings($options)
    {
        $this->field("disable_file_convert");
        $this->field("media_conversion_mode");
        $this->field("media_file_prefix");
        $this->field("preserve_media_extension");
    }

    private function renderAdvancedSettings($options)
    {
        $this->field("enabled_post_types");
        $this->field("post_type_modes");
        $this->field("enabled_taxonomies");
        $this->field("show_slug_column");
        $this->field("show_editor_panel");
    }
}
