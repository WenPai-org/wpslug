<?php
defined("ABSPATH") || exit();
/** @var array $options */
/** @var string $tab */
/** @var string $mode */
/** @var callable $url */
/** @var string $section */
/** @var array<string, array{label: string, icon: string, sub: string}> $adv_sections */
$wpslug_enabled = !empty($options["enable_conversion"]);
$wpslug_conv = isset($options["conversion_mode"]) ? (string) $options["conversion_mode"] : "pinyin";
$wpslug_types = is_array($options["enabled_post_types"] ?? null) ? $options["enabled_post_types"] : [];
$wpslug_mind = class_exists("WPSlug_Suite_Integration", false)
    ? WPSlug_Suite_Integration::is_wpmind_available()
    : (function_exists("wpmind_is_available") && wpmind_is_available());
$wpslug_mind_installed = class_exists("WPSlug_Suite_Integration", false)
    ? WPSlug_Suite_Integration::is_wpmind_installed_active()
    : ($wpslug_mind || defined("WPMIND_VERSION") || class_exists("\\WPMind\\Plugin", false) || class_exists("\\WPMind\\WPMind", false));
$wpslug_display = class_exists("WPSlug_Suite_Integration", false)
    ? WPSlug_Suite_Integration::display()
    : [
        "brand" => wpslug_brand_name(),
        "plugin_name" => wpslug_plugin_name(),
        "menu_label" => "",
        "homepage_url" => "https://wpcy.com/slug",
        "help_url" => "",
        "docs_url" => "https://docs.cocobook.com/books/wpslug",
        "feedback_url" => "https://meta.cyberforums.com/new-topic?category_id=2&tags=wpslug",
        "icon_style" => "brand",
        "logo_url" => "",
        "hide_logo" => false,
        "whitelabel" => false,
        "hide_links" => false,
    ];
$wpslug_wl = !empty($wpslug_display["whitelabel"]);
$wpslug_modes = $this->settings->getConversionModes();
$wpslug_notice = "";
$wpslug_level = "";
// phpcs:disable WordPress.Security.NonceVerification.Recommended
// The settings tab uses the kit notice (receipt / error summary) below.
if ("settings" !== $tab && isset($_GET["settings-updated"]) && "true" === $_GET["settings-updated"]) {
    $wpslug_notice = __("设置已保存。", "wpslug");
    $wpslug_level = "ok";
}
if (isset($_GET["wpslug_notice"]) && "reset-confirm" === $_GET["wpslug_notice"]) {
    $wpslug_notice = __("重置前请先勾选确认。", "wpslug");
    $wpslug_level = "bad";
}
// phpcs:enable
$wpslug_icon = static function ($n) {
    return class_exists("Wenpai_Admin_Icons", false) ? Wenpai_Admin_Icons::svg($n) : "";
};
$wpslug_wpmind_url = class_exists("WPSlug_Suite_Integration", false)
    ? WPSlug_Suite_Integration::wpmind_settings_url()
    : admin_url("admin.php?page=wpmind"); // wenpai-lint-disable-line plugin-rules -- WPMind top-level hub fallback when suite/menu helper is absent.

if ($wpslug_wl && !empty($wpslug_display["hide_logo"])) {
    $wpslug_mark_html = "";
} elseif ($wpslug_wl && "" !== (string) ($wpslug_display["logo_url"] ?? "")) {
    $wpslug_mark_html = '<img src="' . esc_url((string) $wpslug_display["logo_url"]) . '" alt="' . esc_attr($wpslug_display["brand"]) . '" width="22" height="22">';
} elseif ("font" === (string) ($wpslug_display["icon_style"] ?? "brand")) {
    $wpslug_mark_html = $wpslug_icon("link");
} else {
    $wpslug_mark_html = $wpslug_icon("feather");
}
$wpslug_help_url = "" !== (string) ($wpslug_display["help_url"] ?? "")
    ? (string) $wpslug_display["help_url"]
    : $url("help");

Wenpai_Admin_Shell::open([
    "slug" => "wpslug",
    "name" => $wpslug_display["brand"],
    "mark_html" => $wpslug_mark_html,
    "home_url" => $url("overview"),
    "current" => $tab,
    "row_icon_style" => "bare",
    "whitelabel" => $wpslug_wl,
    "tabs" => [
        ["id" => "overview", "label" => __("概览", "wpslug"), "url" => $url("overview"), "icon_html" => $wpslug_icon("home")],
        ["id" => "settings", "label" => __("设置", "wpslug"), "url" => $url("settings"), "icon_html" => $wpslug_icon("equalizer")],
        ["id" => "tools", "label" => __("工具", "wpslug"), "url" => $url("tools"), "icon_html" => $wpslug_icon("server")],
    ],
    "help_url" => $wpslug_help_url,
    "help_label" => __("帮助", "wpslug"),
    "help_icon_html" => $wpslug_icon("help"),
    "feedback_url" => $wpslug_display["feedback_url"],
    "feedback_label" => __("反馈", "wpslug"),
    "feedback_icon_html" => $wpslug_icon("feedback"),
    "new_tab_label" => __("(opens in a new tab)", "wpslug"),
]);
?>
    <?php
    if ("settings" === $tab && ($wpslug_notice_fw = $this->settings->getFramework())) {
        echo $wpslug_notice_fw->notices_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit escapes every part.
    }
    ?>
    <?php if ("" !== $wpslug_notice) : ?>
    <?php
    Wenpai_Admin_UI::notice([
        "level" => $wpslug_level ?: "info",
        "text" => $wpslug_notice,
        "fade" => "ok" === $wpslug_level,
    ]);
    ?>
    <?php endif; ?>

<?php if ("overview" === $tab) : ?>
    <?php
    Wenpai_Admin_Shell::page_head(
        __("概览", "wpslug"),
        __("将标题改写成拼音或翻译别名，可按文章类型分别选用。", "wpslug")
    );
    ?>
    <div class="wenpai-stack">
      <?php
      if (class_exists("WPSlug_Multisite_UI", false)) {
          WPSlug_Multisite_UI::render_scope_banner(false);
      }
      $wpslug_demo_notice = class_exists("\\WPSlug\\Demo\\DemoFixtures", false)
          ? \WPSlug\Demo\DemoFixtures::active_notice()
          : null;
      if (is_array($wpslug_demo_notice)) {
          Wenpai_Admin_UI::notice([
              "level" => $wpslug_demo_notice["level"],
              "text" => $wpslug_demo_notice["text"],
          ]);
      }
      ?>
      <?php if (!$wpslug_enabled) : ?>
      <?php
      Wenpai_Admin_UI::next([
          "icon" => "flash",
          "title" => __("转换还没开", "wpslug"),
          "desc" => $wpslug_wl ? __("去设置里选拼音或翻译。", "wpslug") : __("去设置里选拼音、文派心思或翻译。", "wpslug"),
          "actions" => [[
              "label" => __("去设置", "wpslug"),
              "variant" => "primary",
              "href" => $url("settings"),
          ]],
      ]);
      ?>
      <?php endif; ?>
      <?php
      $wpslug_ui_html = Wenpai_Admin_UI::card_open_html([
          "title" => __("运行状态", "wpslug"),
          "tile" => false,
      ]);
      echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
      $wpslug_ui_html = Wenpai_Admin_UI::row_html([
          "icon" => "flash",
          "title" => __("转换模式", "wpslug"),
          "tip" => __("可在设置页切换本地拼音、语义拼音、多语言翻译或外语音译。", "wpslug"),
          "desc" => $wpslug_enabled ? ($wpslug_modes[$wpslug_conv] ?? $wpslug_conv) : "",
          "pill" => [
              "text" => $wpslug_enabled ? __("已开启", "wpslug") : __("未开启", "wpslug"),
              "state" => $wpslug_enabled ? "ok" : "warn",
          ],
      ]);
      echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.

      $wpslug_pt_map = ["post" => __("文章", "wpslug"), "page" => __("页面", "wpslug")];
      $wpslug_type_labels = array_map(static function ($pt) use ($wpslug_pt_map) {
          $obj = function_exists("get_post_type_object") ? get_post_type_object($pt) : null;
          return ($obj && !empty($obj->labels->singular_name)) ? (string) $obj->labels->singular_name : (($obj && !empty($obj->label)) ? (string) $obj->label : ($wpslug_pt_map[$pt] ?? (string) $pt));
      }, $wpslug_types);
      $wpslug_scope_text = !empty($wpslug_type_labels) ? implode(" / ", $wpslug_type_labels) : __("全部公开文章类型", "wpslug");
      $wpslug_ui_html = Wenpai_Admin_UI::row_html([
          "icon" => "info",
          "title" => __("文章类型范围", "wpslug"),
          "tip" => __("未勾选任何文章类型时，默认作用于全部公开文章类型；可在高级设置「内容类型」中调整。", "wpslug"),
          "right_html" => '<span class="scope">' . esc_html($wpslug_scope_text) . '</span>',
      ]);
      echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
      echo Wenpai_Admin_UI::card_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.

      if (method_exists("Wenpai_Admin_UI", "ecosystem_card")) {
          Wenpai_Admin_UI::ecosystem_card(
              [
                  [
                      "requires_plugin" => "wp-china-yes",
                      "feature_title" => __("文派叶子", "wpslug"),
                      "feature_desc" => __("启用文派叶子，自动收纳菜单与汇总诊断。", "wpslug"),
                      "active_desc" => __("已自动接管菜单收纳、白标与状态诊断。", "wpslug"),
                      "active_status_label" => __("已联动", "wpslug"),
                      "cta_label" => __("了解文派叶子", "wpslug"),
                      "manage_label" => __("打开设置", "wpslug"),
                  ],
                  [
                      "requires_plugin" => "wpmind",
                      "feature_title" => $wpslug_wl ? __("AI 语义别名", "wpslug") : __("文派心思 AI 语义别名", "wpslug"),
                      "feature_desc" => $wpslug_wl
                          ? __("启用 AI 服务后使用语义拼音与翻译路由。", "wpslug")
                          : __("启用文派心思后使用语义拼音与 AI 翻译。", "wpslug"),
                      "active_desc" => $wpslug_mind
                          ? ($wpslug_wl ? __("已联动全站统一 AI 模型路由。", "wpslug") : __("已联动文派心思统一模型路由。", "wpslug"))
                          : __("已启用，完成模型配置后即可使用。", "wpslug"),
                      "active_status_state" => $wpslug_mind ? "ok" : "warn",
                      "active_status_label" => $wpslug_mind ? __("已联动", "wpslug") : __("待配置", "wpslug"),
                      "manage_url" => $wpslug_wpmind_url,
                      "manage_label" => $wpslug_mind ? __("打开设置", "wpslug") : __("去配置", "wpslug"),
                  ],
              ],
              [
                  "caller_slug" => "wpslug",
                  "whitelabel" => $wpslug_wl,
              ]
          );
      }
      ?>
    </div>

<?php elseif ("settings" === $tab) : ?>
    <?php
    $wpslug_mode_switch = Wenpai_Admin_UI::mode_switch_html([
        "label" => __("设置深度", "wpslug"),
        "items" => [
            ["label" => __("简单", "wpslug"), "href" => $url("settings", ["mode" => "simple"]), "current" => "simple" === $mode],
            ["label" => __("高级", "wpslug"), "href" => $url("settings", ["mode" => "advanced", "section" => $section]), "current" => "advanced" === $mode],
        ],
    ]);
    Wenpai_Admin_Shell::page_head(
        __("设置", "wpslug"),
        "",
        $wpslug_mode_switch
    );
    ?>
    <div class="wenpai-stack">
    <?php
    if (class_exists("WPSlug_Multisite_UI", false)) {
        WPSlug_Multisite_UI::render_scope_banner(false);
    }
    ?>
    <?php if ("advanced" === $mode) : ?>
    <?php
    $wpslug_ui_html = Wenpai_Admin_UI::subnav_html([
        "current" => $section,
        "label" => __("设置分组", "wpslug"),
        "items" => array_map(static function ($wpslug_id, $wpslug_meta) use ($url) {
            return [
                "id" => $wpslug_id,
                "label" => $wpslug_meta["label"],
                "url" => $url("settings", ["mode" => "advanced", "section" => $wpslug_id]),
            ];
        }, array_keys($adv_sections), array_values($adv_sections)),
    ]);
    echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
    ?>
    <?php endif; ?>
    <form method="post" action="options.php" id="wpslug-settings-form" data-wenpai-groups data-wenpai-groups-default="<?php echo esc_attr(array_key_first($adv_sections)); ?>">
      <?php settings_fields("wpslug_settings"); ?>
      <?php
      // Kit per-tab save: this form writes only the simple page's fields or the
      // open advanced section's fields (schema 'tab'); the other sections are
      // still in the form for depends_on, but the kit keeps their saved values.
      if ($wpslug_form_fw = $this->settings->getFramework()) {
          echo $wpslug_form_fw->tab_input_html("advanced" === $mode ? $section : "simple"); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit-escaped hidden inputs.
      }
      ?>
        <?php if ("simple" === $mode) : ?>
        <?php
        $wpslug_ui_html = Wenpai_Admin_UI::card_open_html([
            "class" => "wpslug-simple",
            "title" => __("转换设置", "wpslug"),
            "icon" => "equalizer",
        ]);
        echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
        $wpslug_fw = $this->settings->getFramework();
        $wpslug_on_attrs = $wpslug_fw ? $wpslug_fw->depends_on_attrs(["field" => "enable_conversion", "value" => true]) : "";
        $wpslug_control = "";
        if ($wpslug_fw) {
            ob_start();
            $wpslug_fw->render_control("enable_conversion", ["labelledby" => "wpslug-row-enable_conversion-t"]);
            $wpslug_control = (string) ob_get_clean();
        }
        $wpslug_ui_html = Wenpai_Admin_UI::row_html([
            "icon" => "flash",
            "title" => __("启用转换", "wpslug"),
            "title_id" => "wpslug-row-enable_conversion-t",
            "tip" => __("开启后自动转换文章、分类与媒体别名。", "wpslug"),
            "control_html" => $wpslug_control,
        ]);
        echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
        ?>
          <div class="wpslug-on-group"<?php echo $wpslug_on_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit-escaped data attributes. ?>>
          <div class="wpslug-mode-field">
            <?php if ($wpslug_fw) { $wpslug_fw->render_field("conversion_mode"); } ?>
            <?php if (!$wpslug_mind && $wpslug_mind_installed) : ?>
            <?php
            Wenpai_Admin_UI::notice([
                "level" => "warn",
                "wrap" => false,
                "text_html" => esc_html__("已启用文派心思，配置模型通道后即可使用语义拼音与多语言翻译。", "wpslug")
                    . " "
                    . Wenpai_Admin_UI::button_html([
                        "label" => __("打开设置", "wpslug"),
                        "href" => $wpslug_wpmind_url,
                        "variant" => "ghost",
                        "size" => "sm",
                    ]),
            ]);
            ?>
            <?php elseif (!$wpslug_mind && !$wpslug_wl) : ?>
            <?php
            Wenpai_Admin_UI::unlock_gate([
                "requires_plugin" => "wpmind",
                "active" => false,
                "inline" => true,
                "caller_slug" => "wpslug",
                "cta_variant" => "ghost",
                "feature_desc" => __("免填翻译密钥，复用文派心思自动生成语义拼音与英文别名。", "wpslug"),
                "cta_label" => __("了解文派心思", "wpslug"),
                "whitelabel" => $wpslug_wl,
            ]);
            ?>
            <?php endif; ?>
          </div>
          <?php $this->renderSwitchRow("auto_convert"); ?>
          <?php $this->renderSwitchRow("convert_on_publish_only"); ?>
          <?php $this->renderSwitchRow("force_lowercase"); ?>
          </div>
          <?php
          Wenpai_Admin_UI::card_foot([
              "actions" => [["label" => __("保存设置", "wpslug"), "type" => "submit", "variant" => "primary"]],
          ]);
          ?>
        <?php echo Wenpai_Admin_UI::card_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper. ?>
        <?php else : ?>
        <?php
        $wpslug_renderers = [
            "pinyin" => "renderPinyinSettings",
            "translit" => "renderTransliterationSettings",
            "translate" => "renderTranslationSettings",
            "seo" => "renderSEOSettings",
            "media" => "renderMediaSettings",
            "types" => "renderAdvancedSettings",
        ];
        foreach ($wpslug_renderers as $wpslug_section_id => $wpslug_method) :
            if (!isset($adv_sections[$wpslug_section_id])) {
                continue;
            }
            $wpslug_meta = $adv_sections[$wpslug_section_id];
            $wpslug_card_attrs = ["data-wenpai-group" => $wpslug_section_id];
            if ($section !== $wpslug_section_id) {
                $wpslug_card_attrs["hidden"] = true;
                $wpslug_card_attrs["data-wenpai-view-hidden"] = true;
            }
            $wpslug_ui_html = Wenpai_Admin_UI::card_open_html([
                "title" => $wpslug_meta["label"],
                "tip" => $wpslug_meta["sub"],
                "icon" => $wpslug_meta["icon"],
                "attrs" => $wpslug_card_attrs,
            ]);
            echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
            $this->{$wpslug_method}($options);
            if ($section === $wpslug_section_id) {
                Wenpai_Admin_UI::card_foot([
                    "actions" => [["label" => __("保存设置", "wpslug"), "type" => "submit", "variant" => "primary"]],
                ]);
            }
            ?>
        <?php
            echo Wenpai_Admin_UI::card_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
        endforeach;
        ?>
        <?php endif; ?>
    </form>
    <?php
    // Simple page: the preview follows the switch (kit depends_on). Advanced page
    // has no switch on it, so it uses the saved state.
    $wpslug_preview_attrs = "simple" === $mode
        ? $this->settings->getFramework()->depends_on_attrs(["field" => "enable_conversion", "value" => true])
        : ($wpslug_enabled ? "" : " hidden");
    ?>
    <div class="wpslug-preview-wrap"<?php echo $wpslug_preview_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit-escaped data attributes. ?>>
    <?php $this->renderPreviewCard(); ?>
    </div>
    <?php
    if (class_exists("WPSlug_Multisite_UI", false)) {
        WPSlug_Multisite_UI::render_subsite_provenance_card();
    }
    ?>
    </div>

<?php elseif ("tools" === $tab) : ?>
    <?php
    Wenpai_Admin_Shell::page_head(__("工具", "wpslug"));
    ?>
    <div class="wenpai-stack">
      <?php $this->renderPreviewCard(); ?>
      <?php
      $wpslug_ui_html = Wenpai_Admin_UI::card_open_html([
          "class" => "wenpai-tool-card wenpai-tool-card--reset",
          "title" => __("恢复默认", "wpslug"),
          "tip" => __("把本插件的设置恢复为默认值，不可撤销。", "wpslug"),
          "icon" => "refresh",
      ]);
      echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
      ?>
        <form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>">
          <?php wp_nonce_field("wpslug_reset"); ?>
          <input type="hidden" name="action" value="wpslug_reset">
          <?php
          $wpslug_ui_html = Wenpai_Admin_UI::gate_html([
              "name" => "wpslug_reset_confirm",
              "label" => __("确认将本插件设置恢复为默认值", "wpslug"),
              "note" => __("仅重置本插件设置，不改动已有文章别名。", "wpslug"),
          ]);
          echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
          Wenpai_Admin_UI::card_foot([
              "start" => true,
              "meta" => __("未勾选不能点。", "wpslug"),
              "actions" => [[
                  "label" => __("恢复默认", "wpslug"),
                  "type" => "submit",
                  "variant" => "danger",
                  "attrs" => ["data-wenpai-need-apply" => true, "disabled" => true],
              ]],
          ]);
          ?>
        </form>
      <?php echo Wenpai_Admin_UI::card_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper. ?>
    </div>
<?php elseif ("help" === $tab) : ?>
    <?php include WPSLUG_PLUGIN_DIR . "templates/admin/help.php"; ?>
<?php endif; ?>

<?php
Wenpai_Admin_Shell::close([
    "version" => ($wpslug_wl ? $wpslug_display["brand"] : $wpslug_display["plugin_name"]) . " " . WPSLUG_VERSION,
    "doc_url" => $wpslug_display["docs_url"],
    "doc_label" => __("使用文档", "wpslug"),
    "whitelabel" => $wpslug_wl,
    "new_tab_label" => __("(opens in a new tab)", "wpslug"),
]);
