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
                "docs_url" => "https://wpcy.com/document",
                "feedback_url" => "https://wpcy.com/support",
                "whitelabel" => false,
                "hide_links" => false,
            ];
        $hide_links = !empty($display["whitelabel"]) && !empty($display["hide_links"]);
        $homepage_url = $hide_links ? "" : $display["homepage_url"];
        $docs_url = $hide_links
            ? ("https://wpcy.com/slug" === $display["docs_url"] || "https://wpcy.com/document" === $display["docs_url"] ? "" : $display["docs_url"])
            : ("https://wpcy.com/slug" === $display["docs_url"] ? "https://wpcy.com/document" : $display["docs_url"]);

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
            : ($wl ? __("别名", "wpslug") : __("Slug", "wpslug"));
        $page_title = $wl && "" !== (string) ($display["brand"] ?? "")
            ? (string) $display["brand"]
            : __("WPSlug Settings", "wpslug");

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
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin status parameters.
        if (isset($_GET["page"]) && "wpslug" === sanitize_key(wp_unslash($_GET["page"]))) {
            if (isset($_GET["wpslug-error"])) {
                $error_message = sanitize_text_field(wp_unslash($_GET["wpslug-error"]));
                echo '<div class="notice notice-error is-dismissible"><p>' .
                    esc_html($error_message) .
                    "</p></div>";
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $quota = $this->settings->pullWpmindQuotaNotice();
        if (is_array($quota)) {
            $wpmind_url = class_exists("WPSlug_Suite_Integration", false)
                ? WPSlug_Suite_Integration::wpmind_settings_url()
                : admin_url("options-general.php?page=wpmind");
            echo '<div class="notice notice-warning is-dismissible"><p>';
            echo esc_html__(
                "WPMind quota or budget was exceeded while generating a slug. WPSlug fell back to local pinyin so the save was not blocked.",
                "wpslug"
            );
            echo " ";
            printf(
                /* translators: %s: WPMind settings URL. */
                esc_html__(
                    "Top up credits or switch to your own API key in %s.",
                    "wpslug"
                ),
                '<a href="' . esc_url($wpmind_url) . '">' .
                    esc_html__("WPMind settings", "wpslug") .
                    "</a>"
            );
            echo "</p></div>";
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
        ?>
        <?php
        $wpslug_ui_html = Wenpai_Admin_UI::card_open_html([
            "class" => "wpslug-preview",
            "title" => __("Preview", "wpslug"),
            "sub" => __("Test your conversion settings with live preview.", "wpslug"),
            "icon" => "eye",
            "state" => "accent",
        ]);
        echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
        ?>
          <div class="wpslug-preview-fields">
            <div class="field">
              <label class="field-label" for="wpslug-preview-input"><?php esc_html_e("原文", "wpslug"); ?></label>
              <div class="field-ctl"><input type="search" id="wpslug-preview-input" placeholder="<?php esc_attr_e("Enter text to preview conversion...", "wpslug"); ?>" autocomplete="off"></div>
            </div>
            <div class="field" id="wpslug-preview-result-row" hidden>
              <div class="field-label" id="wpslug-preview-result-label"><?php esc_html_e("Slug", "wpslug"); ?></div>
              <div class="field-ctl"><div class="preview-out" id="wpslug-preview-result" role="status" aria-live="polite" aria-labelledby="wpslug-preview-result-label"></div></div>
            </div>
          </div>
          <p class="meta"><?php esc_html_e("不写进文章。输入后直接显示。", "wpslug"); ?></p>
        </section>
        <?php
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
            : admin_url("options-general.php?page=wpmind");

        Wenpai_Admin_UI::unlock_gate([
            "requires_plugin" => "wpmind",
            "active" => $wpmind_ready || $wpmind_installed,
            "feature_title" => $wl ? __("AI 模型路由", "wpslug") : __("文派心思模型路由", "wpslug"),
            "feature_desc" => $wl
                ? __("启用 AI 模型路由后可复用全站统一翻译接口，免重复填写密钥；本地拼音与自备密钥保持免费。", "wpslug")
                : __("启用文派心思后可复用全站统一 AI 模型路由，免重复填写翻译密钥；本地拼音与自备密钥保持免费。", "wpslug"),
            "active_status_label" => $wpmind_ready
                ? ($wl ? __("已联动 AI 服务", "wpslug") : __("已联动文派心思", "wpslug"))
                : __("已启用 · 待配置", "wpslug"),
            "cta_label" => __("了解心思", "wpslug"),
            "manage_url" => $wpmind_url,
            "manage_label" => $wpmind_ready
                ? ($wl ? __("打开 AI 服务", "wpslug") : __("打开心思", "wpslug"))
                : ($wl ? __("配置 AI 服务", "wpslug") : __("配置心思", "wpslug")),
            "whitelabel" => $wl,
            "class" => "wpslug-wpmind-s1",
        ]);
    }

    /**
     * Translation. Key fields follow translation_service through depends_on;
     * Test Connection is a kit field action on google_api_key and
     * baidu_secret_key; WPMind is the kit read-only status field plus S1 slot.
     */
    /**
     * Render wpmind_semantic_route toggle; disable natively when WPMind is active but has 0 configured AI providers.
     *
     * @return void
     */
    private function renderWpmindSemanticRouteField()
    {
        $wpmind_installed = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_installed_active()
            : (defined("WPMIND_VERSION") || class_exists("\\WPMind\\Plugin", false) || class_exists("\\WPMind\\WPMind", false));
        $wpmind_ready = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_available()
            : (function_exists("wpmind_is_available") && (bool) wpmind_is_available());

        if (!$wpmind_installed || $wpmind_ready) {
            $this->field("wpmind_semantic_route");
            return;
        }

        $fw = $this->fw();
        $fields = $fw ? $fw->fields() : [];
        $field_meta = isset($fields["wpmind_semantic_route"]) && is_array($fields["wpmind_semantic_route"])
            ? $fields["wpmind_semantic_route"]
            : ["label" => __("AI 语义拼音与多语言智能路由", "wpslug")];
        $wpmind_url = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::wpmind_settings_url()
            : admin_url("options-general.php?page=wpmind");
        $switch_html = class_exists("Wenpai_Admin_Settings", false)
            ? Wenpai_Admin_Settings::switch_html([
                "id" => "wpslug_options-wpmind_semantic_route",
                "name" => "wpslug_options[wpmind_semantic_route]",
                "checked" => false,
                "disabled" => true,
                "on" => __("已开启", "wpslug"),
                "off" => __("未开启", "wpslug"),
            ])
            : "<input type=\"checkbox\" id=\"wpslug_options-wpmind_semantic_route\" name=\"wpslug_options[wpmind_semantic_route]\" value=\"1\" disabled=\"disabled\">";
        ?>
        <div class="wenpai-field wenpai-field--toggle field wenpai-field--row is-disabled" data-wenpai-field="wpmind_semantic_route" data-wenpai-wpmind-unconfigured="1">
            <div class="field-label"><label class="wenpai-field__label" for="wpslug_options-wpmind_semantic_route"><?php echo esc_html((string) $field_meta["label"]); ?></label></div>
            <div class="field-ctl">
                <?php echo $switch_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit-escaped. ?>
                <p class="wenpai-field__desc">
                    <?php esc_html_e("已启用文派心思，但尚未配置可用的 AI 模型通道。请先完成模型配置后再开启此开关。", "wpslug"); ?>
                    <a href="<?php echo esc_url($wpmind_url); ?>"><?php esc_html_e("前往配置文派心思", "wpslug"); ?></a>
                </p>
            </div>
        </div>
        <?php
    }

    private function renderTranslationSettings($options)
    {
        $this->renderWpmindTranslationSlot();
        $this->renderWpmindSemanticRouteField();
        $this->field("translation_service");
        $this->field("translation_source_lang");
        $this->field("translation_target_lang");
        ?>
        <?php $this->field("google_api_key"); ?>
        <div class="wpslug-api-actions"<?php echo $this->dependsAttrs(["field" => "translation_service", "value" => "google"]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
            <a href="https://cloud.google.com/translate/docs/setup" target="_blank" rel="noopener noreferrer"><?php esc_html_e("Get API Key", "wpslug"); ?><span class="screen-reader-text"><?php esc_html_e("(opens in a new tab)", "wpslug"); ?></span></a>
        </div>
        <?php $this->field("baidu_app_id"); ?>
        <?php $this->field("baidu_secret_key"); ?>
        <div class="wpslug-api-actions"<?php echo $this->dependsAttrs(["field" => "translation_service", "value" => "baidu"]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
            <a href="https://fanyi-api.baidu.com/doc/21" target="_blank" rel="noopener noreferrer"><?php esc_html_e("Get API Key", "wpslug"); ?><span class="screen-reader-text"><?php esc_html_e("(opens in a new tab)", "wpslug"); ?></span></a>
        </div>
        <?php $this->field("wpmind_status"); ?>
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
