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
        "homepage_url" => "https://wpcy.com/slug",
        "docs_url" => "https://wpcy.com/slug",
        "feedback_url" => "https://wpcy.com/support",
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
    $wpslug_notice = __("Settings saved.", "wpslug");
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
    : admin_url("options-general.php?page=wpmind");

Wenpai_Admin_Shell::open([
    "slug" => "wpslug",
    "name" => $wpslug_display["brand"],
    "mark_html" => $wpslug_icon("feather"),
    "home_url" => $url("overview"),
    "current" => $tab,
    "row_icon_style" => "bare",
    "whitelabel" => $wpslug_wl,
    "tabs" => [
        ["id" => "overview", "label" => __("概览", "wpslug"), "url" => $url("overview"), "icon_html" => $wpslug_icon("home")],
        ["id" => "settings", "label" => __("设置", "wpslug"), "url" => $url("settings"), "icon_html" => $wpslug_icon("equalizer")],
        ["id" => "tools", "label" => __("工具", "wpslug"), "url" => $url("tools"), "icon_html" => $wpslug_icon("server")],
    ],
    "help_url" => $url("help"),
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
      <?php if (!$wpslug_enabled) : ?>
      <?php
      Wenpai_Admin_UI::next([
          "icon" => "flash",
          "title" => __("转换还没开", "wpslug"),
          "desc" => __("去设置里选拼音、心思或翻译。", "wpslug"),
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
          "state" => $wpslug_enabled ? "ok" : "warn",
          "title" => __("转换模式", "wpslug"),
          "tip" => __("可在设置页切换本地拼音、语义拼音、多语言翻译或外语音译。", "wpslug"),
          "desc" => $wpslug_enabled ? ($wpslug_modes[$wpslug_conv] ?? $wpslug_conv) : __("未启用。", "wpslug"),
          "pill" => [
              "text" => $wpslug_enabled ? __("已开启", "wpslug") : __("未开启", "wpslug"),
              "state" => $wpslug_enabled ? "ok" : "warn",
          ],
      ]);
      echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.

      $wpslug_mind_ctl = "";
      $wpslug_mind_state = "";
      $wpslug_mind_desc = __("未安装时本地拼音仍可正常使用。", "wpslug");
      $wpslug_mind_pill = ["text" => __("未安装", "wpslug"), "state" => "mute"];
      if ($wpslug_mind) {
          $wpslug_mind_state = "ok";
          $wpslug_mind_desc = __("已联动文派心思。额度与模型配置请到文派心思管理。", "wpslug");
          $wpslug_mind_pill = ["text" => __("已联动", "wpslug"), "state" => "ok"];
          $wpslug_mind_ctl = Wenpai_Admin_UI::button_html([
              "label" => __("打开心思", "wpslug"),
              "href" => $wpslug_wpmind_url,
              "variant" => "ghost",
              "size" => "sm",
          ]);
      } elseif ($wpslug_mind_installed) {
          $wpslug_mind_state = "warn";
          $wpslug_mind_desc = __("已启用文派心思，配置模型通道后即可使用语义拼音与多语言翻译。", "wpslug");
          $wpslug_mind_pill = ["text" => __("待配置", "wpslug"), "state" => "warn"];
          $wpslug_mind_ctl = Wenpai_Admin_UI::button_html([
              "label" => __("配置心思", "wpslug"),
              "href" => $wpslug_wpmind_url,
              "variant" => "ghost",
              "size" => "sm",
          ]);
      } elseif (!$wpslug_wl) {
          $wpslug_mind_ctl = Wenpai_Admin_UI::button_html([
              "label" => __("了解心思", "wpslug"),
              "href" => "https://wpcy.com/mind",
              "target" => "_blank",
              "variant" => "ghost",
              "size" => "sm",
          ]);
      }
      $wpslug_ui_html = Wenpai_Admin_UI::row_html([
          "icon" => "sparkle",
          "state" => $wpslug_mind_state,
          "title" => __("文派心思", "wpslug"),
          "tip" => __("语义拼音与 AI 翻译复用文派心思的模型路由和额度，未安装时自动使用本地拼音。", "wpslug"),
          "desc" => $wpslug_mind_desc,
          "pill" => $wpslug_mind_pill,
          "control_html" => $wpslug_mind_ctl,
      ]);
      echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.

      $wpslug_scope_text = !empty($wpslug_types)
          ? implode(" / ", $wpslug_types)
          : __("全部公开文章类型", "wpslug");
      $wpslug_ui_html = Wenpai_Admin_UI::row_html([
          "icon" => "info",
          "state" => "ok",
          "title" => __("文章类型范围", "wpslug"),
          "tip" => __("未勾选任何文章类型时，默认作用于全部公开文章类型；可在高级设置「内容类型」中调整。", "wpslug"),
          "right_html" => '<span class="scope">' . esc_html($wpslug_scope_text) . '</span>',
      ]);
      echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
      echo Wenpai_Admin_UI::card_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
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
        "advanced" === $mode
            ? __("一次只看一组。预览在这页下面。", "wpslug")
            : __("选好模式后，在下面直接看别名。", "wpslug"),
        $wpslug_mode_switch
    );
    ?>
    <div class="wenpai-stack">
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
        <section class="card wpslug-simple">
          <?php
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
              "state" => "accent",
              "title" => __("Enable Plugin", "wpslug"),
              "title_id" => "wpslug-row-enable_conversion-t",
              "tip" => __("Enable automatic slug conversion for your content", "wpslug"),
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
                        "label" => __("配置心思", "wpslug"),
                        "href" => $wpslug_wpmind_url,
                        "variant" => "ghost",
                        "size" => "sm",
                    ]),
            ]);
            ?>
            <?php elseif (!$wpslug_mind && !$wpslug_wl) : ?>
            <?php
            Wenpai_Admin_UI::notice([
                "level" => "info",
                "wrap" => false,
                "text" => __("未安装时本地拼音仍可正常使用。安装文派心思后可使用语义拼音与多语言翻译。", "wpslug"),
            ]);
            ?>
            <?php endif; ?>
          </div>
          <?php $this->renderSwitchRow("auto_convert"); ?>
          <?php $this->renderSwitchRow("convert_on_publish_only"); ?>
          <?php $this->renderSwitchRow("force_lowercase"); ?>
          </div>
          <div class="card-foot">
            <button type="submit" class="btn btn-primary"><?php esc_html_e("保存设置", "wpslug"); ?></button>
          </div>
        </section>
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
                "sub" => $wpslug_meta["sub"],
                "icon" => $wpslug_meta["icon"],
                "state" => "accent",
                "attrs" => $wpslug_card_attrs,
            ]);
            echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
            $this->{$wpslug_method}($options);
            if ($section === $wpslug_section_id) :
            ?>
          <div class="card-foot">
            <button type="submit" class="btn btn-primary"><?php esc_html_e("保存设置", "wpslug"); ?></button>
          </div>
            <?php endif; ?>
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
    </div>

<?php elseif ("tools" === $tab) : ?>
    <?php
    Wenpai_Admin_Shell::page_head(
        __("工具", "wpslug"),
        __("本页可直接预览别名，不写进文章。重置是危险动作，要先勾选确认。", "wpslug")
    );
    ?>
    <div class="wenpai-stack">
      <?php $this->renderPreviewCard(); ?>
      <?php
      $wpslug_ui_html = Wenpai_Admin_UI::card_open_html([
          "title" => __("Reset to Defaults", "wpslug"),
          "sub" => __("把本插件的设置恢复为默认值，不可撤销。", "wpslug"),
          "icon" => "info",
          "state" => "bad",
      ]);
      echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
      ?>
        <form method="post" action="<?php echo esc_url(admin_url("admin-post.php")); ?>">
          <?php wp_nonce_field("wpslug_reset"); ?>
          <input type="hidden" name="action" value="wpslug_reset">
          <?php
          $wpslug_ui_html = Wenpai_Admin_UI::gate_html([
              "name" => "wpslug_reset_confirm",
              "label" => __("I confirm I want to restore this plugin's settings to their defaults", "wpslug"),
              "note" => __("这会清掉本插件的设置，不清文章别名。", "wpslug"),
          ]);
          echo $wpslug_ui_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
          ?>
          <div class="card-foot start">
            <span class="meta"><?php esc_html_e("未勾选不能点。", "wpslug"); ?></span>
            <button type="submit" class="btn btn-danger" data-wenpai-need-apply disabled><?php esc_html_e("Reset to Defaults", "wpslug"); ?></button>
          </div>
        </form>
      <?php echo Wenpai_Admin_UI::card_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper. ?>
    </div>
<?php elseif ("help" === $tab) : ?>
    <?php
    Wenpai_Admin_Shell::page_head(
        __("帮助", "wpslug"),
        __("新保存的标题按所选模式写成拉丁字母别名。", "wpslug")
    );

    $wpslug_diag_items = [
        [
            "label" => __("当前版本", "wpslug"),
            "value" => WPSLUG_VERSION,
        ],
        [
            "label" => __("WordPress / PHP", "wpslug"),
            "value" => "WP " . get_bloginfo("version") . " / PHP " . PHP_VERSION,
        ],
        [
            "label" => __("转换模式", "wpslug"),
            "value" => $wpslug_enabled ? ($wpslug_modes[$wpslug_conv] ?? $wpslug_conv) : __("未启用", "wpslug"),
        ],
        [
            "label" => __("文派心思", "wpslug"),
            "value" => $wpslug_mind
                ? __("已联动", "wpslug")
                : ($wpslug_mind_installed ? __("待配置", "wpslug") : __("未安装", "wpslug")),
        ],
    ];
    $wpslug_copy_lines = [];
    foreach ($wpslug_diag_items as $wpslug_ditem) {
        $wpslug_copy_lines[] = $wpslug_ditem["label"] . ": " . $wpslug_ditem["value"];
    }

    $wpslug_quick_links = [
        [
            "icon" => "equalizer",
            "title" => __("前往设置", "wpslug"),
            "desc" => __("切换转换模式、调整拼音与翻译配置。", "wpslug"),
            "href" => $url("settings"),
        ],
    ];
    if ("" !== $wpslug_display["docs_url"]) {
        $wpslug_quick_links[] = [
            "icon" => "info",
            "title" => __("使用文档", "wpslug"),
            "desc" => __("查看模式说明、WP-CLI 与常见问题。", "wpslug"),
            "href" => $wpslug_display["docs_url"],
            "target" => "_blank",
            "official" => true,
        ];
    }
    if ("" !== $wpslug_display["feedback_url"]) {
        $wpslug_quick_links[] = [
            "icon" => "feedback",
            "title" => __("问题反馈", "wpslug"),
            "desc" => __("反馈转换兼容问题或功能建议。", "wpslug"),
            "href" => $wpslug_display["feedback_url"],
            "target" => "_blank",
            "official" => true,
        ];
    }

    $wpslug_help_new_tab = __("(opens in a new tab)", "wpslug");
    Wenpai_Admin_UI::help_page([
        "slug" => "wpslug",
        "whitelabel" => $wpslug_wl,
        "new_tab_label" => $wpslug_help_new_tab,
        "quick_links" => $wpslug_quick_links,
        "faq_title" => __("使用指南与常见问题", "wpslug"),
        "groups" => [
            [
                "title" => __("快速开始", "wpslug"),
                "desc" => __("首次配置按以下顺序完成。", "wpslug"),
                "icon" => "flash",
                "numbered" => true,
                "open" => true,
                "steps" => [
                    [
                        "title" => sprintf(
                            /* translators: %s: Enable Plugin label */
                            __("打开「%s」", "wpslug"),
                            __("Enable Plugin", "wpslug")
                        ),
                        "body" => __("关掉后新保存的不再改，已经写进文章的别名不动。", "wpslug"),
                    ],
                    [
                        "title" => __("选一种模式", "wpslug"),
                        "body" => sprintf(
                            /* translators: 1: Local pinyin, 2: Multi-language translation, 3: Foreign Language Transliteration */
                            __("%1\$s、%2\$s或%3\$s。没装心思时没有语义拼音。", "wpslug"),
                            __("Local pinyin", "wpslug"),
                            __("Multi-language translation", "wpslug"),
                            __("Foreign Language Transliteration", "wpslug")
                        ),
                    ],
                    [
                        "title" => __("预览别名", "wpslug"),
                        "body" => __("设置页下面输入标题，立刻看到结果，不写进文章。", "wpslug"),
                    ],
                ],
            ],
            [
                "title" => __("后台页面与转换模式", "wpslug"),
                "desc" => __("各页面职责与四种模式说明，失败会退回本地拼音。", "wpslug"),
                "icon" => "equalizer",
                "open" => false,
                "steps" => [
                    [
                        "title" => __("概览 / 设置 / 工具 / 文章列表", "wpslug"),
                        "body" => __("概览查看开关与范围；设置支持简单与高级分组保存；工具提供独立预览和重置；批量改已有内容在文章列表执行。", "wpslug"),
                    ],
                    [
                        "title" => __("Local pinyin", "wpslug"),
                        "body" => __("本插件按字转拼音。没装心思时也用这个。", "wpslug"),
                    ],
                    [
                        "title" => __("Multi-language translation", "wpslug"),
                        "body" => __("标题先译成目标语言再生成别名。可复用文派心思或自备翻译密钥。", "wpslug"),
                    ],
                    [
                        "title" => __("Foreign Language Transliteration", "wpslug"),
                        "body" => __("西里尔、阿拉伯、希腊等字母转成拉丁字母。", "wpslug"),
                    ],
                    [
                        "title" => __("Semantic pinyin", "wpslug"),
                        "body" => __("用文派心思按词语分词生成拼音，安装并启用心思后自动出现。", "wpslug"),
                    ],
                ],
            ],
            [
                "title" => __("常见问题", "wpslug"),
                "desc" => __("关掉启用、预览、回退、重置与密钥安全。", "wpslug"),
                "icon" => "help",
                "open" => false,
                "steps" => [
                    [
                        "title" => sprintf(
                            /* translators: %s: Enable Plugin label */
                            __("关掉「%s」后，已经写进文章的别名会怎样？", "wpslug"),
                            __("Enable Plugin", "wpslug")
                        ),
                        "body" => __("不动。新保存的不再改。模式和三项开关会立刻藏起来，保存过的值还在。", "wpslug"),
                    ],
                    [
                        "title" => __("翻译或转写失败能保存吗？", "wpslug"),
                        "body" => __("能。退回本地拼音，保存不会中断。", "wpslug"),
                    ],
                    [
                        "title" => __("重置会清掉文章别名吗？", "wpslug"),
                        "body" => __("不会。只清本插件选项，且重置前要先勾选确认。", "wpslug"),
                    ],
                    [
                        "title" => __("翻译密钥空着是什么意思？", "wpslug"),
                        "body" => __("不改已保存的值。页面上不会再回显明文密钥。", "wpslug"),
                    ],
                ],
            ],
            [
                "title" => __("WP-CLI", "wpslug"),
                "desc" => __("在已激活插件的站点上可用。", "wpslug"),
                "icon" => "server",
                "open" => false,
                "steps" => [
                    [
                        "title" => __("常用命令", "wpslug"),
                        "body_html" => '<pre class="wenpai-code"><code>wp slug status' . "\n"
                            . 'wp slug preview "你好，世界"' . "\n"
                            . 'wp slug convert 123 --dry-run' . "\n"
                            . 'wp slug doctor</code></pre><p>' . esc_html__("不要在命令行里粘贴翻译密钥。", "wpslug") . "</p>",
                    ],
                ],
            ],
        ],
        "diagnostics" => [
            "title" => __("环境与支持信息", "wpslug"),
            "meta" => __("提交支持工单时可复制附带，不含任何密钥。", "wpslug"),
            "icon" => "info",
            "items" => $wpslug_diag_items,
            "copy_text" => implode("\n", $wpslug_copy_lines),
        ],
    ]);

    if (method_exists("Wenpai_Admin_UI", "affiliated_plugins")) {
        echo '<div class="wpslug-affiliated-wrap">';
        Wenpai_Admin_UI::affiliated_plugins([
            "current_slug" => "wpslug",
            "only" => ["wp-china-yes", "wpmind"],
            "synergies" => [
                "wp-china-yes" => __("共享文派生态中枢、菜单收纳、白标配置与全站诊断汇总。", "wpslug"),
                "wpmind" => __("为语义拼音与多语言英文别名提供统一 AI 模型路由，免重复填写密钥。", "wpslug"),
            ],
            "show_all_drawer" => false,
            "show_partners" => false,
            "whitelabel" => $wpslug_wl,
        ]);
        echo "</div>";
    }
    ?>
<?php endif; ?>

<?php
Wenpai_Admin_Shell::close([
    "version" => $wpslug_display["plugin_name"] . " " . WPSLUG_VERSION,
    "doc_url" => $wpslug_display["docs_url"],
    "doc_label" => __("使用文档", "wpslug"),
    "whitelabel" => $wpslug_wl,
    "new_tab_label" => __("(opens in a new tab)", "wpslug"),
]);
