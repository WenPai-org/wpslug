<?php
/**
 * Wave-7 S2 unlock gates (wp-china-yes & wpmind) and classic editor full => false unit test.
 *
 * @package WPSlug
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped

define('ABSPATH', __DIR__ . '/');
define('WPSLUG_VERSION', '1.4.0');
define('WPSLUG_PLUGIN_DIR', dirname(__DIR__) . '/');
define('WPSLUG_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpslug/');

$GLOBALS['wpslug_w7_options'] = [];
$GLOBALS['wpslug_w7_filters'] = [];
$GLOBALS['wpslug_w7_styles']        = [];
$GLOBALS['wpslug_w7_inline_styles'] = [];
$GLOBALS['wpslug_w7_scripts']       = [];
$GLOBALS['wpslug_w7_localized']     = [];
$GLOBALS['wpslug_w7_transients']    = [];
$GLOBALS['wpslug_w7_can_manage']    = true;

if (!function_exists('__')) {
    function __($text, $domain = 'default') {
        unset($domain);
        return (string) $text;
    }
}
if (!function_exists('esc_html')) {
    function esc_html($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('esc_attr')) {
    function esc_attr($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('esc_url')) {
    function esc_url($url) {
        return htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('esc_html__')) {
    function esc_html__($text, $domain = 'default') {
        return esc_html(__($text, $domain));
    }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key($key) {
        return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
    }
}
if (!function_exists('sanitize_html_class')) {
    function sanitize_html_class($class, $fallback = '') {
        $s = preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $class);
        return '' !== $s ? $s : (string) $fallback;
    }
}
if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($text) {
        return trim(strip_tags((string) $text));
    }
}
if (!function_exists('wp_kses_post')) {
    function wp_kses_post($data) {
        return (string) $data;
    }
}
if (!function_exists('wp_parse_url')) {
    function wp_parse_url($url, $component = -1) {
        return parse_url((string) $url, $component);
    }
}
if (!function_exists('wp_parse_args')) {
    function wp_parse_args($args, $defaults = []) {
        return array_merge((array) $defaults, is_array($args) ? $args : []);
    }
}
if (!function_exists('get_option')) {
    function get_option($name, $default = false) {
        return array_key_exists($name, $GLOBALS['wpslug_w7_options']) ? $GLOBALS['wpslug_w7_options'][$name] : $default;
    }
}
if (!function_exists('update_option')) {
    function update_option($name, $value) {
        $GLOBALS['wpslug_w7_options'][$name] = $value;
        return true;
    }
}
if (!function_exists('apply_filters')) {
    function apply_filters($tag, $value) {
        $args = array_slice(func_get_args(), 1);
        if (isset($GLOBALS['wpslug_w7_filters'][$tag])) {
            foreach ($GLOBALS['wpslug_w7_filters'][$tag] as $cb) {
                $args[0] = call_user_func_array($cb, $args);
            }
        }
        return $args[0];
    }
}
if (!function_exists('add_filter')) {
    function add_filter($tag, $cb) {
        $GLOBALS['wpslug_w7_filters'][$tag][] = $cb;
    }
}
if (!function_exists('add_action')) {
    function add_action() {}
}
if (!function_exists('admin_url')) {
    function admin_url($path = '') {
        return 'https://example.test/wp-admin/' . ltrim((string) $path, '/');
    }
}
if (!function_exists('wp_json_encode')) {
    function wp_json_encode($data) {
        return json_encode($data);
    }
}
if (!function_exists('checked')) {
    function checked($checked, $current = true, $display = true) {
        $out = ((string) $checked === (string) $current) ? ' checked="checked"' : '';
        if ($display) {
            echo $out;
        }
        return $out;
    }
}
if (!function_exists('disabled')) {
    function disabled($disabled, $current = true, $display = true) {
        $out = ((string) $disabled === (string) $current) ? ' disabled="disabled"' : '';
        if ($display) {
            echo $out;
        }
        return $out;
    }
}
if (!function_exists('selected')) {
    function selected($selected, $current = true, $display = true) {
        $out = ((string) $selected === (string) $current) ? ' selected="selected"' : '';
        if ($display) {
            echo $out;
        }
        return $out;
    }
}
if (!function_exists('add_settings_error')) {
    function add_settings_error() {}
}
if (!function_exists('get_post_types')) {
    function get_post_types($args = [], $output = 'objects') {
        unset($args, $output);
        $post = (object) ['name' => 'post', 'label' => 'Posts'];
        $page = (object) ['name' => 'page', 'label' => 'Pages'];
        return ['post' => $post, 'page' => $page];
    }
}
if (!function_exists('get_taxonomies')) {
    function get_taxonomies($args = [], $output = 'objects') {
        unset($args, $output);
        $cat = (object) ['name' => 'category', 'label' => 'Categories'];
        return ['category' => $cat];
    }
}
if (!function_exists('wenpai_admin_ui_winner_dir')) {
    function wenpai_admin_ui_winner_dir() {
        return WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui';
    }
}
if (!function_exists('plugins_url')) {
    function plugins_url($path = '', $plugin = '') {
        unset($plugin);
        return WPSLUG_PLUGIN_URL . 'lib/wenpai-admin-ui/' . ltrim((string) $path, '/');
    }
}
if (!function_exists('wp_register_style')) {
    function wp_register_style($handle, $src = '', $deps = [], $ver = false) {
        $GLOBALS['wpslug_w7_styles'][$handle] = ['src' => $src, 'deps' => $deps, 'ver' => $ver];
    }
}
if (!function_exists('wp_enqueue_style')) {
    function wp_enqueue_style($handle, $src = '', $deps = [], $ver = false) {
        $GLOBALS['wpslug_w7_styles'][$handle] = ['src' => $src, 'deps' => $deps, 'ver' => $ver];
    }
}
if (!function_exists('wp_enqueue_script')) {
    function wp_enqueue_script($handle, $src = '', $deps = [], $ver = false) {
        $GLOBALS['wpslug_w7_scripts'][$handle] = ['src' => $src, 'deps' => $deps, 'ver' => $ver];
    }
}
if (!function_exists('wp_add_inline_style')) {
    function wp_add_inline_style($handle, $data) {
        $GLOBALS['wpslug_w7_inline_styles'][$handle][] = (string) $data;
        return true;
    }
}
if (!function_exists('wp_localize_script')) {
    function wp_localize_script($handle, $object_name, $l10n) {
        $GLOBALS['wpslug_w7_localized'][$handle] = ['name' => $object_name, 'data' => $l10n];
        return true;
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can($cap) {
        return 'manage_options' === $cap ? !empty($GLOBALS['wpslug_w7_can_manage']) : true;
    }
}
if (!function_exists('get_transient')) {
    function get_transient($key) {
        return array_key_exists($key, $GLOBALS['wpslug_w7_transients']) ? $GLOBALS['wpslug_w7_transients'][$key] : false;
    }
}
if (!function_exists('delete_transient')) {
    function delete_transient($key) {
        unset($GLOBALS['wpslug_w7_transients'][$key]);
        return true;
    }
}
if (!function_exists('wp_create_nonce')) {
    function wp_create_nonce($action = -1) {
        return 'nonce-' . $action;
    }
}
if (!function_exists('get_current_screen')) {
    function get_current_screen() {
        return (object) ['post_type' => 'post'];
    }
}
if (!function_exists('use_block_editor_for_post_type')) {
    function use_block_editor_for_post_type($pt) {
        unset($pt);
        return false;
    }
}

require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-icons.php';
require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-loader.php';
require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-ui.php';
require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-settings.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-validator.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-settings.php';
if (!class_exists('WPSlug_Converter', false)) {
    class WPSlug_Converter {}
}
if (!class_exists('WPSlug_Optimizer', false)) {
    class WPSlug_Optimizer {}
}
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-admin.php';

$passed = 0;
$failed = 0;
$assert = static function ($cond, $msg) use (&$passed, &$failed) {
    if ($cond) {
        ++$passed;
    } else {
        ++$failed;
        fwrite(STDERR, "FAIL: {$msg}\n");
    }
};

$settings = new WPSlug_Settings();
$fw = $settings->getFramework();
$assert($fw instanceof Wenpai_Admin_Settings, 'WPSlug settings framework boots');

// 1. Locked states render disabled controls + native locked unlock gate.
$GLOBALS['wpslug_w7_filters']['wenpai_is_wp_china_yes_active'] = [static fn() => false];
$GLOBALS['wpslug_w7_filters']['wenpai_is_wpmind_active']       = [static fn() => false];

$fields = $fw->fields();
$assert(!isset($fields['wpcy_suite_sync']), 'dead no-op switch wpcy_suite_sync removed from settings schema');
$assert(!isset($fields['wpmind_semantic_route']), 'dead no-op switch wpmind_semantic_route removed from settings schema');

// 2. Kit ecosystem_card() renders clean Tier-1/2 upward funnel gates when inactive.
$eco_locked = Wenpai_Admin_UI::ecosystem_card_html([
    ['requires_plugin' => 'wp-china-yes', 'feature_title' => '文派叶子生态中枢'],
    ['requires_plugin' => 'wpmind', 'feature_title' => '文派心思 AI 语义别名'],
], ['caller_slug' => 'wpslug']);
$assert(false !== strpos($eco_locked, 'data-wenpai-unlock-gate="wp-china-yes"'), 'ecosystem_card renders wp-china-yes upward funnel gate');
$assert(false !== strpos($eco_locked, 'data-wenpai-unlock-gate="wpmind"'), 'ecosystem_card renders wpmind upward funnel gate');

// 3. Unlocked state switches badge to unlocked + 已联动 when active.
$GLOBALS['wpslug_w7_filters']['wenpai_is_wp_china_yes_active'] = [static fn() => true];
$GLOBALS['wpslug_w7_filters']['wenpai_is_wpmind_active']       = [static fn() => true];

$unlocked = Wenpai_Admin_UI::unlock_gate_html(['requires_plugin' => 'wpmind']);
$assert(false !== strpos($unlocked, 'data-wenpai-unlock-state="unlocked"') && false !== strpos($unlocked, '已联动'), 'unlock_gate switches to unlocked + 已联动 when active');

// 4. White-label hides official wpcy.com / wenpai.org links.
$GLOBALS['wpslug_w7_filters']['wenpai_is_wpmind_active'] = [static fn() => false];
$wl = Wenpai_Admin_UI::unlock_gate_html(['requires_plugin' => 'wpmind', 'whitelabel' => true]);
$assert(false === strpos($wl, 'wpcy.com') && false === strpos($wl, 'wenpai.org'), 'white-label hides official links on wpmind gate');

// 5. Classic editor loads full => false embed handle only (never full wenpai-admin-ui).
$admin = new WPSlug_Admin();
$admin->enqueueScripts('post.php');
$assert(isset($GLOBALS['wpslug_w7_styles'][Wenpai_Admin_Loader::EMBED_HANDLE]), 'classic post.php enqueues wenpai-admin-ui-embed');
$assert(!isset($GLOBALS['wpslug_w7_styles'][Wenpai_Admin_Loader::STYLE_HANDLE]), 'classic post.php never enqueues full wenpai-admin-ui CSS');
$assert(in_array(Wenpai_Admin_Loader::EMBED_HANDLE, $GLOBALS['wpslug_w7_styles']['wpslug-editor']['deps'], true), 'wpslug-editor depends on wenpai-admin-ui-embed in classic editor');

// Block editor loads zero kit CSS.
$GLOBALS['wpslug_w7_styles'] = [];
$GLOBALS['wpslug_w7_options']['wpslug_options']['show_editor_panel'] = true;
$admin->enqueueBlockEditorAssets();
$assert(!isset($GLOBALS['wpslug_w7_styles'][Wenpai_Admin_Loader::EMBED_HANDLE]), 'block editor does not enqueue wenpai-admin-ui-embed');
$assert(!isset($GLOBALS['wpslug_w7_styles'][Wenpai_Admin_Loader::STYLE_HANDLE]), 'block editor does not enqueue full wenpai-admin-ui');

// 6. Overview places wpmind unlock_gate AFTER card_close_html() (never wedged inside 运行状态 rows),
// and all cards use unified calm headers (zero state => accent blue card icons, zero raw </section> in preview).
$page_src  = (string) file_get_contents(WPSLUG_PLUGIN_DIR . "templates/admin/page.php");
$trait_src = (string) file_get_contents(WPSLUG_PLUGIN_DIR . "includes/admin/trait-wpslug-admin-page.php");
$ov_start  = strpos($page_src, 'if ("overview" === $tab)');
$ov_end    = strpos($page_src, 'elseif ("settings" === $tab)');
$ov_src    = (false !== $ov_start && false !== $ov_end) ? substr($page_src, $ov_start, $ov_end - $ov_start) : "";
$close_pos = strpos($ov_src, "card_close_html()");
$gate_pos  = strpos($ov_src, "Wenpai_Admin_UI::ecosystem_card(");
$assert(false !== $close_pos && false !== $gate_pos && $gate_pos > $close_pos, "Overview places ecosystem_card after 运行状态 card_close_html()");
$assert(false === strpos($page_src, '"state" => "accent"'), "templates/admin/page.php has zero accent-tinted card/row icons");
$assert(false === strpos($trait_src, '"state" => "accent"') && false !== strpos($trait_src, "card_close_html()"), "renderPreviewCard uses calm muted icon, standard tip, and card_close_html()");
$assert(false !== strpos($page_src, 'wenpai-tool-card--reset'), "Tools reset card uses kit wenpai-tool-card--reset class");

// 7. R1 Audit fixes: BYOK preservation, edit.php minimal CSS, quota notice cap guard, block panel short title & honest button.
$byok_g = $settings->applyFeatureToOptions(['conversion_mode' => 'pinyin', 'translation_service' => 'google', 'google_api_key' => 'k'], 'seo_slug');
$byok_b = $settings->applyFeatureToOptions(['conversion_mode' => 'pinyin', 'translation_service' => 'baidu', 'baidu_app_id' => 'a', 'baidu_secret_key' => 's'], 'seo_slug');
$byok_n = $settings->applyFeatureToOptions(['conversion_mode' => 'pinyin', 'translation_service' => 'none'], 'seo_slug');
$assert($byok_g['translation_service'] === 'google' && $byok_b['translation_service'] === 'baidu' && $byok_n['translation_service'] === 'wpmind', 'applyFeatureToOptions(seo_slug) preserves google/baidu BYOK and defaults none to wpmind');

// edit.php loads only embed + inline truncation CSS when show_slug_column is enabled.
$GLOBALS['wpslug_w7_styles'] = [];
$GLOBALS['wpslug_w7_inline_styles'] = [];
$GLOBALS['wpslug_w7_options']['wpslug_options']['show_slug_column'] = false;
$admin->enqueueScripts('edit.php');
$assert($GLOBALS['wpslug_w7_styles'] === [], 'edit.php enqueues nothing when show_slug_column is disabled');
$GLOBALS['wpslug_w7_options']['wpslug_options']['show_slug_column'] = true;
$admin->enqueueScripts('edit.php');
$assert(
    isset($GLOBALS['wpslug_w7_styles'][Wenpai_Admin_Loader::EMBED_HANDLE])
    && !isset($GLOBALS['wpslug_w7_styles'][Wenpai_Admin_Loader::STYLE_HANDLE])
    && !isset($GLOBALS['wpslug_w7_styles']['wpslug-admin'])
    && !empty($GLOBALS['wpslug_w7_inline_styles'][Wenpai_Admin_Loader::EMBED_HANDLE]),
    'edit.php enqueues embed handle + inline truncation CSS without full admin.css when show_slug_column is enabled'
);

// Block editor uses wp-editor dep, short panel title '别名', and honest local pinyin button label.
$GLOBALS['wpslug_w7_scripts'] = [];
$GLOBALS['wpslug_w7_localized'] = [];
$GLOBALS['wpslug_w7_options']['wpslug_options']['enable_conversion'] = true;
$GLOBALS['wpslug_w7_options']['wpslug_options']['show_editor_panel'] = true;
$GLOBALS['wpslug_w7_options']['wpslug_options']['translation_service'] = 'none';
$admin->enqueueBlockEditorAssets();
$loc = $GLOBALS['wpslug_w7_localized']['wpslug-editor']['data'] ?? [];
$assert(in_array('wp-editor', $GLOBALS['wpslug_w7_scripts']['wpslug-editor']['deps'] ?? [], true), 'block editor script declares wp-editor dependency');
$assert(($loc['strings']['panelTitle'] ?? '') === '别名', 'block editor panelTitle uses 2-char short title 别名');
$assert(($loc['strings']['localPinyinButton'] ?? '') === '预览本地拼音' && ($loc['canTranslate'] ?? true) === false, 'editor localizes honest 预览本地拼音 fallback when no translator is ready');

// Quota notice guard: non-admin users must NOT consume wpslug_wpmind_quota_notice.
$GLOBALS['wpslug_w7_transients']['wpslug_wpmind_quota_notice'] = ['code' => 'wpmind_api_quota', 'message' => 'quota', 'time' => time()];
$GLOBALS['wpslug_w7_can_manage'] = false;
ob_start();
$admin->showAdminNotices();
$non_admin_notice = (string) ob_get_clean();
$assert('' === $non_admin_notice && isset($GLOBALS['wpslug_w7_transients']['wpslug_wpmind_quota_notice']), 'showAdminNotices preserves wpslug_wpmind_quota_notice for non-admin users');
$GLOBALS['wpslug_w7_can_manage'] = true;
ob_start();
$admin->showAdminNotices();
$admin_notice = (string) ob_get_clean();
$assert(false !== strpos($admin_notice, 'notice-warning') && !isset($GLOBALS['wpslug_w7_transients']['wpslug_wpmind_quota_notice']), 'showAdminNotices renders and clears wpslug_wpmind_quota_notice for manage_options users');

// Redundant options-permalink.php notice removed cleanly while keeping method contract.
ob_start();
$admin->displayPermalinkNotice();
$perm_notice = (string) ob_get_clean();
$assert('' === $perm_notice, 'displayPermalinkNotice emits no unsolicited notice on options-permalink.php');

// Overview visual polish + Simple settings S1 inline unlock_gate + Help S3 funnel.
$help_src = (string) file_get_contents(WPSLUG_PLUGIN_DIR . 'templates/admin/help.php');
$assert(false !== strpos($ov_src, '"tile" => false') && false !== strpos($ov_src, '"feature_title" => __("文派叶子", "wpslug")'), 'Overview removes duplicate lightning card icon and unifies 文派叶子 row title');
$assert(false !== strpos($page_src, '"inline" => true') && false !== strpos($page_src, '"cta_variant" => "ghost"'), 'Simple settings page renders inline wpmind unlock_gate');
$assert(false !== strpos($help_src, "'show_learn_more' => true") && false !== strpos($help_src, "'bisheng'") && false === strpos($help_src, 'wp wpslug demo'), 'Help page enables show_learn_more with bisheng and removes internal demo CLI commands');

echo "PASS wpslug wave7-s2-unlock-gates: {$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
