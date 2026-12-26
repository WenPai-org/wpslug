<?php
/**
 * Suite integration contract tests for WPSlug:
 * - L0: wenpai_plugin_display (default + white-label hide_links + custom override)
 * - L0: wenpai_site_diagnostics + wenpai_admin_ui_site_diagnostics (zero secrets)
 * - L0: wpcy_service_status (key 'wpslug', ok/warn live states, action_url)
 * - L1: wpmind-wpslug-translate (wpmind_is_available, wpmind_chat routing without keys,
 *       wpmind_ecosystem_integrations deduplication & status, S1 dual-state row)
 * - D-53 minimal footer & D-54 help_page() + affiliated_plugins() allowlist
 *
 * @package WPSlug
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('WPSLUG_PLUGIN_DIR', dirname(__DIR__, 2) . '/');
define('WPSLUG_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpslug/');
define('WPSLUG_PLUGIN_BASENAME', 'wpslug/wpslug.php');
define('WPSLUG_VERSION', '1.3.3');
define('DAY_IN_SECONDS', 86400);

$GLOBALS['wpslug_test_filters'] = [];
$GLOBALS['wpslug_test_actions'] = [];
$GLOBALS['wpslug_test_options'] = [];
$GLOBALS['wpslug_test_transients'] = [];
$GLOBALS['wpslug_test_wpmind_chat_calls'] = [];

function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) {
    $GLOBALS['wpslug_test_filters'][$hook][] = [
        'callback' => $callback,
        'priority' => $priority,
        'accepted_args' => $accepted_args,
    ];
    return true;
}

function remove_all_filters($hook) {
    unset($GLOBALS['wpslug_test_filters'][$hook]);
    return true;
}

function apply_filters($hook, $value, ...$args) {
    foreach ($GLOBALS['wpslug_test_filters'][$hook] ?? [] as $entry) {
        $cb = $entry['callback'];
        $n = (int) $entry['accepted_args'];
        $pass = array_slice(array_merge([$value], $args), 0, max(1, $n));
        $value = call_user_func_array($cb, $pass);
    }
    return $value;
}

function add_action($hook, $callback, $priority = 10, $accepted_args = 1) {
    $GLOBALS['wpslug_test_actions'][$hook][] = $callback;
    return true;
}

function remove_action($hook, $callback) {
    return true;
}

function is_admin() { return true; }
function wp_parse_args($args, $defaults = []) { return array_merge($defaults, is_array($args) ? $args : []); }
function get_option($name, $default = false) { return array_key_exists($name, $GLOBALS['wpslug_test_options']) ? $GLOBALS['wpslug_test_options'][$name] : $default; }
function update_option($name, $value) { $GLOBALS['wpslug_test_options'][$name] = $value; return true; }
function delete_option($name) { unset($GLOBALS['wpslug_test_options'][$name]); return true; }
function get_transient($key) { return array_key_exists($key, $GLOBALS['wpslug_test_transients']) ? $GLOBALS['wpslug_test_transients'][$key] : false; }
function set_transient($key, $value, $ttl = 0) { $GLOBALS['wpslug_test_transients'][$key] = $value; return true; }
function delete_transient($key) { unset($GLOBALS['wpslug_test_transients'][$key]); return true; }
function admin_url($path = '') { return 'https://example.test/wp-admin/' . ltrim((string) $path, '/'); }
function add_query_arg($args, $url = '') {
    if (is_array($args)) {
        $sep = strpos($url, '?') === false ? '?' : '&';
        return $url . $sep . http_build_query($args);
    }
    return $url;
}
function sanitize_key($value) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $value)); }
function sanitize_html_class($class, $fallback = '') {
    $sanitized = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $class);
    return '' !== $sanitized ? $sanitized : $fallback;
}
function sanitize_text_field($value) { return is_scalar($value) ? trim((string) $value) : ''; }
function sanitize_textarea_field($value) { return sanitize_text_field($value); }
function wp_unslash($value) { return $value; }
function wp_strip_all_tags($value) { return strip_tags((string) $value); }
function __($text, $domain = null) { return (string) $text; }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_url($url) { return (string) $url; }
function esc_html__($text, $domain = null) { return esc_html(__($text, $domain)); }
function esc_html_e($text, $domain = null) { echo esc_html__($text, $domain); }
function esc_attr_e($text, $domain = null) { echo esc_attr(__($text, $domain)); }
function esc_textarea($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function get_bloginfo($show = '') { return '6.7'; }
function current_time($type = 'mysql') { return '2026-12-21 12:00:00'; }
function get_post_types($args = [], $output = 'names') { return ['post', 'page']; }
function get_taxonomies($args = [], $output = 'names') { return ['category', 'post_tag']; }
function checked($a, $b = true, $echo = true) { $r = (string) $a === (string) $b ? ' checked="checked"' : ''; if ($echo) { echo $r; } return $r; }
function selected($a, $b = true, $echo = true) { $r = (string) $a === (string) $b ? ' selected="selected"' : ''; if ($echo) { echo $r; } return $r; }
function disabled($a, $b = true, $echo = true) { $r = (string) $a === (string) $b ? ' disabled="disabled"' : ''; if ($echo) { echo $r; } return $r; }
function wp_list_pluck($list, $field) { $out = []; foreach ($list as $k => $v) { $out[$k] = $v[$field]; } return $out; }
function wp_create_nonce($action = '') { return 'nonce-' . $action; }
function wp_kses($html, $allowed = []) { return (string) $html; }
function wp_kses_allowed_html($context = 'post') { return []; }
function is_wp_error($thing) { return $thing instanceof WP_Error; }
function wpslug_brand_name() { return (string) apply_filters('wpslug_brand_name', '文派素格'); }
function wpslug_plugin_name() { return 'WPSlug'; }

class WP_Error {
    private $code;
    private $message;
    public function __construct($code = '', $message = '') {
        $this->code = $code;
        $this->message = $message;
    }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}

require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-icons.php';
require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-ui.php';
require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-settings.php';
require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-shell.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-validator.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-suite-integration.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-settings.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-pinyin.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-optimizer.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-transliterator.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-translator.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-converter.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-admin.php';

$assertions = 0;
$assert = static function (bool $cond, string $label) use (&$assertions): void {
    $assertions++;
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "ok {$assertions} - {$label}\n";
};

WPSlug_Suite_Integration::init();

// 1. L0: wenpai_plugin_display default and white-label masking.
$display_default = WPSlug_Suite_Integration::display();
$assert('文派素格' === $display_default['brand'] && 'WPSlug' === $display_default['plugin_name'], 'default display brand and plugin_name');
$assert('https://docs.cocobook.com/books/wpslug' === $display_default['docs_url'] && false === $display_default['whitelabel'], 'default display exposes docs.cocobook.com/books/wpslug docs_url');

add_filter('wenpai_plugin_display', static function ($defaults, $slug) {
    if ('wpslug' === $slug) {
        $defaults['brand'] = '客户品牌别名';
        $defaults['plugin_name'] = 'ClientSlug';
        $defaults['whitelabel'] = true;
        $defaults['hide_links'] = true;
    }
    return $defaults;
}, 10, 2);

$display_wl = WPSlug_Suite_Integration::display();
$assert('客户品牌别名' === $display_wl['brand'] && 'ClientSlug' === $display_wl['plugin_name'], 'wenpai_plugin_display overrides brand and plugin_name');
$assert(true === $display_wl['whitelabel'] && '' === $display_wl['docs_url'] && '' === $display_wl['homepage_url'] && '' === $display_wl['feedback_url'], 'white-label clears default external wpcy.com links');

remove_all_filters('wenpai_plugin_display');

// 2. L0: wenpai_site_diagnostics + wenpai_admin_ui_site_diagnostics (zero secrets).
$GLOBALS['wpslug_test_options']['wpslug_options'] = [
    'enable_conversion' => true,
    'conversion_mode' => 'translation',
    'translation_service' => 'google',
    'google_api_key' => 'SECRET-GOOGLE-KEY-999',
    'baidu_app_id' => 'SECRET-BAIDU-APP',
    'baidu_secret_key' => 'dummy-baidu-val-888',
];

$diag1 = apply_filters('wenpai_site_diagnostics', []);
$diag2 = apply_filters('wenpai_admin_ui_site_diagnostics', []);
$assert(isset($diag1['wpslug']) && $diag1['wpslug']['version'] === WPSLUG_VERSION, 'wenpai_site_diagnostics reports wpslug entry with version');
$assert(isset($diag2['wpslug']) && $diag2['wpslug']['summary'] === $diag1['wpslug']['summary'], 'wenpai_admin_ui_site_diagnostics stays in sync');
$diag_json = (string) json_encode($diag1);
$assert(
    strpos($diag_json, 'SECRET-GOOGLE-KEY-999') === false
    && strpos($diag_json, 'SECRET-BAIDU-APP') === false
    && strpos($diag_json, 'dummy-baidu-val-888') === false,
    'diagnostics payload contains zero API keys or secrets'
);

// 3. L0: wpcy_service_status (ok and warn live states).
$svc_ok = apply_filters('wpcy_service_status', [], []);
$assert(isset($svc_ok['wpslug']) && 'ok' === $svc_ok['wpslug']['state'] && '' !== $svc_ok['wpslug']['action_url'], 'wpcy_service_status reports ok state with settings action_url when configured');

$GLOBALS['wpslug_test_options']['wpslug_options']['enable_conversion'] = false;
$svc_off = apply_filters('wpcy_service_status', [], []);
$assert('warn' === $svc_off['wpslug']['state'], 'wpcy_service_status switches to warn when conversion is disabled');

$GLOBALS['wpslug_test_options']['wpslug_options'] = [
    'enable_conversion' => true,
    'conversion_mode' => 'translation',
    'translation_service' => 'wpmind',
];
$svc_unready = apply_filters('wpcy_service_status', [], []);
$assert('warn' === $svc_unready['wpslug']['state'], 'wpcy_service_status switches to warn when translation uses unavailable wpmind');

// 4. L1: wpmind_is_available + wpmind_chat filter routing without duplicate API keys.
$assert(false === WPSlug_Suite_Integration::is_wpmind_available(), 'is_wpmind_available is false when filter is absent');

add_filter('wpmind_is_available', static function () { return true; });
$assert(true === WPSlug_Suite_Integration::is_wpmind_available(), 'is_wpmind_available honors wpmind_is_available filter');

$svc_mind_ok = apply_filters('wpcy_service_status', [], []);
$assert('ok' === $svc_mind_ok['wpslug']['state'], 'wpcy_service_status switches to ok when wpmind_is_available is true');

add_filter('wpmind_chat', static function ($fallback, $messages, $options) {
    $GLOBALS['wpslug_test_wpmind_chat_calls'][] = ['messages' => $messages, 'options' => $options];
    return ['content' => 'wordpress-performance-guide'];
}, 10, 3);

$translator = new WPSlug_Translator();
$translated = $translator->translate('WordPress 性能优化指南', [
    'translation_service' => 'wpmind',
    'translation_source_lang' => 'zh',
    'translation_target_lang' => 'en',
]);
$assert('wordpress-performance-guide' === $translated, 'translator routes English slug translation through wpmind_chat filter without separate keys');
$assert(count($GLOBALS['wpslug_test_wpmind_chat_calls']) === 1 && ($GLOBALS['wpslug_test_wpmind_chat_calls'][0]['options']['context'] ?? '') === 'wpslug_seo_slug', 'wpmind_chat receives wpslug_seo_slug context');

// 5. L1: wpmind_ecosystem_integrations self-registration and deduplication.
$integrations = apply_filters('wpmind_ecosystem_integrations', [
    ['slug' => 'wpslug', 'name' => 'Old Row', 'active' => true],
    ['slug' => 'bisheng', 'name' => 'Bisheng', 'active' => true],
], ['wpslug' => ['requests' => 12, 'tokens' => 450]]);
$wpslug_rows = array_values(array_filter($integrations, static function ($row) {
    return is_array($row) && ($row['slug'] ?? '') === 'wpslug';
}));
$assert(count($wpslug_rows) === 1, 'wpmind_ecosystem_integrations updates existing wpslug entry without duplication');
$assert('文派素格' === $wpslug_rows[0]['name'], 'wpmind_ecosystem_integrations uses clean Chinese brand name without English parens');
$assert('ok' === $wpslug_rows[0]['status_tone'] && 12 === $wpslug_rows[0]['requests'] && true === $wpslug_rows[0]['active'], 'wpmind_ecosystem_integrations reports linked ok state and caller stats');

// 6. S1 dual-state contextual row in Translation settings (active, inactive, white-label hidden).
$admin = new WPSlug_Admin();
$render_s1 = new ReflectionMethod($admin, 'renderWpmindTranslationSlot');
$render_s1->setAccessible(true);

ob_start();
$render_s1->invoke($admin);
$s1_active = (string) ob_get_clean();
$assert(strpos($s1_active, '已联动文派心思') !== false && strpos($s1_active, '打开设置') !== false && strpos($s1_active, 'https://wpcy.com/mind') === false, 'S1 slot shows synced state and WPMind settings link when active');

remove_all_filters('wpmind_is_available');

// 6b. 3-state WPMind detection: installed+active but awaiting provider config -> 待配置 + 打开设置.
$GLOBALS['wpslug_test_options']['active_plugins'] = ['wpmind/wpmind.php'];
$assert(true === WPSlug_Suite_Integration::is_wpmind_installed_active() && false === WPSlug_Suite_Integration::is_wpmind_available(), 'is_wpmind_installed_active detects active wpmind plugin before provider is configured');
ob_start();
$render_s1->invoke($admin);
$s1_awaiting = (string) ob_get_clean();
$assert(strpos($s1_awaiting, '待配置') !== false && strpos($s1_awaiting, '去配置') !== false && strpos($s1_awaiting, 'https://wpcy.com/mind') === false, 'S1 slot shows 待配置 and 去配置 button when WPMind is active but unconfigured');
$GLOBALS['wpslug_test_options']['active_plugins'] = [];

ob_start();
$render_s1->invoke($admin);
$s1_inactive = (string) ob_get_clean();
$assert(strpos($s1_inactive, 'https://wpcy.com/mind') !== false && strpos($s1_inactive, '了解文派心思') !== false, 'S1 slot shows calm wpcy.com/mind suggestion when inactive and non-whitelabel');

// 6c. Chinese switch labels in Wenpai_Admin_Settings strings.
$fw_strings = (new WPSlug_Settings())->getFrameworkStrings();
$assert('已开启' === $fw_strings['on'] && '未开启' === $fw_strings['off'], 'Wenpai_Admin_Settings switch labels use 已开启 / 未开启');

add_filter('wenpai_plugin_display', static function ($defaults, $slug) {
    if ('wpslug' === $slug) {
        $defaults['whitelabel'] = true;
    }
    return $defaults;
}, 10, 2);
ob_start();
$render_s1->invoke($admin);
$s1_wl = (string) ob_get_clean();
$assert('' === trim($s1_wl), 'S1 slot hides completely when inactive and white-labeled');

// 7. Page template contracts: row_icon_style bare, D-53 minimal footer, D-54 help_page & affiliated_plugins.
$tpl = (string) file_get_contents(WPSLUG_PLUGIN_DIR . 'templates/admin/page.php')
    . "\n"
    . (string) file_get_contents(WPSLUG_PLUGIN_DIR . 'templates/admin/help.php');
$assert(strpos($tpl, '"row_icon_style" => "bare"') !== false, 'Shell::open sets row_icon_style => bare');
$assert(strpos($tpl, 'Wenpai_Admin_UI::help_page(') !== false, 'Help tab uses D-54 Wenpai_Admin_UI::help_page()');
$assert(strpos($tpl, 'Wenpai_Admin_UI::affiliated_plugins(') !== false && strpos($tpl, "array( 'wp-china-yes', 'wpmind', 'bisheng' )") !== false && strpos($tpl, "'show_learn_more' => true") !== false, 'Help tab uses affiliated_plugins allowlist [wp-china-yes, wpmind, bisheng] with show_learn_more => true');
$assert(strpos($tpl, "'show_all_drawer' => false") !== false && strpos($tpl, "'show_partners'   => false") !== false, 'affiliated_plugins disables drawer and partners');
$assert(strpos($tpl, '"doc_label" => __("使用文档", "wpslug")') !== false && strpos($tpl, '"feedback" => [') === false, 'D-53 minimal footer uses version left and 使用文档 right only');

remove_all_filters('wenpai_plugin_display');

// 8. Track 1 White-Label alignment: brand override, DB WL flags, custom help/logo/icon_style, footer version.
add_filter('wpslug_brand_name', static function () {
    return '文派素格';
});
$display_canonical = WPSlug_Suite_Integration::display();
$assert(false === $display_canonical['whitelabel'] && '文派素格' === $display_canonical['brand'], 'canonical brand 文派素格 does not trigger white-label');
remove_all_filters('wpslug_brand_name');

add_filter('wpslug_brand_name', static function () {
    return '文派别名';
});
$display_stale = WPSlug_Suite_Integration::display();
$assert(true === $display_stale['whitelabel'], 'stale alias 文派别名 is no longer treated as canonical brand');
remove_all_filters('wpslug_brand_name');

add_filter('wpslug_brand_name', static function () {
    return '星海别名';
});
$display_legacy_wl = WPSlug_Suite_Integration::display();
$assert(true === $display_legacy_wl['whitelabel'] && true === $display_legacy_wl['hide_links'] && '' === $display_legacy_wl['docs_url'], 'custom wpslug_brand_name override activates white-label and clears default wpcy.com links');
remove_all_filters('wpslug_brand_name');

add_filter('wenpai_plugin_display', static function ($defaults, $slug) {
    if ('wpslug' === $slug) {
        $defaults['whitelabel'] = true;
        $defaults['hide_links'] = false;
        $defaults['menu_label'] = '站点别名';
        $defaults['help_url'] = 'https://agency.example.com/help';
        $defaults['icon_style'] = 'font';
        $defaults['logo_url'] = 'https://agency.example.com/logo.svg';
        $defaults['hide_logo'] = true;
    }
    return $defaults;
}, 10, 2);
$display_db_wl = WPSlug_Suite_Integration::display();
$assert(
    true === $display_db_wl['whitelabel']
    && false === $display_db_wl['hide_links']
    && '站点别名' === $display_db_wl['menu_label']
    && 'https://agency.example.com/help' === $display_db_wl['help_url']
    && 'font' === $display_db_wl['icon_style']
    && 'https://agency.example.com/logo.svg' === $display_db_wl['logo_url']
    && true === $display_db_wl['hide_logo'],
    'wenpai_plugin_display propagates whitelabel, hide_links=false, menu_label, help_url, icon_style, logo_url, hide_logo'
);
remove_all_filters('wenpai_plugin_display');

$net_tpl = (string) file_get_contents(WPSLUG_PLUGIN_DIR . 'templates/admin/network.php');
$assert(
    strpos($tpl, '$wpslug_wl ? $wpslug_display["brand"] : $wpslug_display["plugin_name"]') !== false
    && strpos($net_tpl, '$wpslug_net_wl ? $wpslug_net_display[\'brand\'] : $wpslug_net_display[\'plugin_name\']') !== false,
    'page.php and network.php switch footer version to brand under white-label'
);

// 9. WP 6.7+ early-translation guard: never invoke wpslug_brand_name / wpslug_plugin_name filters before init.
$probe_script = <<<'PHP'
<?php
define('ABSPATH', __DIR__ . '/');
define('WPINC', 'wp-includes');
$GLOBALS['_did'] = array();
$GLOBALS['_doing'] = '';
$GLOBALS['_calls'] = array('wpslug_brand_name' => 0, 'wpslug_plugin_name' => 0);
function plugin_dir_path($f) { return dirname($f) . '/'; }
function plugin_dir_url($f) { return 'https://example.test/wp-content/plugins/wpslug/'; }
function plugin_basename($f) { return 'wpslug/wpslug.php'; }
function add_action($h, $cb, $p = 10, $a = 1) { return true; }
function add_filter($h, $cb, $p = 10, $a = 1) { return true; }
function register_activation_hook($f, $cb) {}
function register_deactivation_hook($f, $cb) {}
function is_admin() { return false; }
function did_action($h) { return (int) ($GLOBALS['_did'][$h] ?? 0); }
function doing_action($h = null) { return $h === null ? ($GLOBALS['_doing'] !== '') : ($GLOBALS['_doing'] === $h); }
function apply_filters($h, $v) {
    if (isset($GLOBALS['_calls'][$h])) {
        $GLOBALS['_calls'][$h]++;
        return $h === 'wpslug_brand_name' ? '星海别名' : 'StarSlug';
    }
    return $v;
}
require_once $argv[1];
$before_brand = wpslug_brand_name();
$before_plugin = wpslug_plugin_name();
$before_calls = $GLOBALS['_calls'];
$GLOBALS['_doing'] = 'init';
$during_brand = wpslug_brand_name();
$GLOBALS['_doing'] = '';
$GLOBALS['_did']['init'] = 1;
$after_brand = wpslug_brand_name();
$after_plugin = wpslug_plugin_name();
echo json_encode(array(
    'before_brand' => $before_brand,
    'before_plugin' => $before_plugin,
    'before_calls' => $before_calls,
    'during_brand' => $during_brand,
    'after_brand' => $after_brand,
    'after_plugin' => $after_plugin,
), JSON_UNESCAPED_UNICODE);
PHP;
$probe_file = sys_get_temp_dir() . '/wpslug-early-brand-probe-' . getmypid() . '.php';
file_put_contents($probe_file, $probe_script);
$probe_out = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($probe_file) . ' ' . escapeshellarg(WPSLUG_PLUGIN_DIR . 'wpslug.php'));
@unlink($probe_file);
$probe = is_string($probe_out) ? json_decode(trim($probe_out), true) : null;
$assert(
    is_array($probe)
    && '文派素格' === ($probe['before_brand'] ?? null)
    && 'WPSlug' === ($probe['before_plugin'] ?? null)
    && 0 === ($probe['before_calls']['wpslug_brand_name'] ?? -1)
    && 0 === ($probe['before_calls']['wpslug_plugin_name'] ?? -1)
    && '星海别名' === ($probe['during_brand'] ?? null)
    && '星海别名' === ($probe['after_brand'] ?? null)
    && 'StarSlug' === ($probe['after_plugin'] ?? null),
    'wpslug_brand_name/wpslug_plugin_name defer apply_filters until init on WP runtime (no WP 6.7+ JIT textdomain notice)'
);

$telemetry_src = (string) file_get_contents(WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-telemetry.php');
$assert(
    strpos($telemetry_src, 'wpslug_brand_name(') === false
    && strpos($telemetry_src, 'wpslug_plugin_name(') === false,
    'WPSlug_Telemetry::register_suite() uses static canonical defaults instead of invoking brand filters during plugins_loaded'
);

echo "PASS: {$assertions} suite integration assertions\n";
