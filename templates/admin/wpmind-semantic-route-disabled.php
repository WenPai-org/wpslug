<?php
/**
 * Disabled wpmind_semantic_route toggle row when WPMind is active but has 0 configured AI providers.
 *
 * @package WPSlug
 */

if (!defined("ABSPATH")) {
    exit;
}

$wpslug_fw = $this->fw();
$wpslug_fields = $wpslug_fw ? $wpslug_fw->fields() : [];
$wpslug_field_meta = isset($wpslug_fields["wpmind_semantic_route"]) && is_array($wpslug_fields["wpmind_semantic_route"])
    ? $wpslug_fields["wpmind_semantic_route"]
    : ["label" => __("AI 语义拼音与多语言智能路由", "wpslug")];
$wpslug_wpmind_url = class_exists("WPSlug_Suite_Integration", false)
    ? WPSlug_Suite_Integration::wpmind_settings_url()
    : admin_url("admin.php?page=wpmind"); // wenpai-lint-disable-line plugin-rules -- WPMind top-level hub fallback when suite/menu helper is absent.
$wpslug_switch_html = class_exists("Wenpai_Admin_Settings", false)
    ? Wenpai_Admin_Settings::switch_html([
        "id" => "wpslug_options-wpmind_semantic_route",
        "name" => "wpslug_options[wpmind_semantic_route]",
        "checked" => false,
        "disabled" => true,
        "on" => __("已开启", "wpslug"),
        "off" => __("未开启", "wpslug"),
    ])
    : '<input type="checkbox" id="wpslug_options-wpmind_semantic_route" name="wpslug_options[wpmind_semantic_route]" value="1" disabled="disabled">';
?>
<div class="wenpai-field wenpai-field--toggle field wenpai-field--row is-disabled" data-wenpai-field="wpmind_semantic_route" data-wenpai-wpmind-unconfigured="1">
    <div class="field-label"><label class="wenpai-field__label" for="wpslug_options-wpmind_semantic_route"><?php echo esc_html((string) $wpslug_field_meta["label"]); ?></label></div>
    <div class="field-ctl">
        <?php echo $wpslug_switch_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit-escaped. ?>
        <p class="wenpai-field__desc">
            <?php esc_html_e("已启用文派心思，但尚未配置可用的 AI 模型通道。请先完成模型配置后再开启此开关。", "wpslug"); ?>
            <a href="<?php echo esc_url($wpslug_wpmind_url); ?>"><?php esc_html_e("前往配置文派心思", "wpslug"); ?></a>
        </p>
    </div>
</div>
