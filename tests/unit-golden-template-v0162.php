<?php
/**
 * Offline unit tests for WPSlug Golden Template v0.16.2:
 * - MULTISITE-STD-2026-20 M1 (MultisiteOptionStore, locks, tamper guard, hide-menu, wp_delete_site)
 * - SuiteRegistrar + D-54 opt-in UsageBeacon (default OFF, zero PII, nonce/cap guard, white-label)
 * - DEMO-STD-2026-21 DemoFixtures/DemoCatalog/DemoCliCommand (prod guard, idempotent backup, 0 residue reset)
 * - .tushuo/wpslug.json, .distignore, line budgets, canonical ABSPATH guards, and clean copy
 *
 * Run: php tests/unit-golden-template-v0162.php
 *
 * @package WPSlug
 */

declare(strict_types=1);

$root = dirname(__DIR__);
if (!defined('ABSPATH')) {
    define('ABSPATH', $root . '/');
}
if (!defined('WPSLUG_VERSION')) {
    define('WPSLUG_VERSION', '1.3.3');
}
if (!defined('WPSLUG_PLUGIN_FILE')) {
    define('WPSLUG_PLUGIN_FILE', $root . '/wpslug.php');
}
if (!defined('WPSLUG_PLUGIN_DIR')) {
    define('WPSLUG_PLUGIN_DIR', $root . '/');
}
if (!defined('WPSLUG_PLUGIN_URL')) {
    define('WPSLUG_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpslug/');
}
if (!defined('WPSLUG_PLUGIN_BASENAME')) {
    define('WPSLUG_PLUGIN_BASENAME', 'wpslug/wpslug.php');
}

// ---- Controlled WordPress Runtime Stubs ----
$GLOBALS['__gt_state'] = [
    'is_multisite'     => true,
    'is_network_admin' => false,
    'env_type'         => 'local',
    'caps'             => [
        'manage_options'         => true,
        'manage_network_options' => true,
    ],
    'current_blog'     => 1,
    'blog_stack'       => [],
    'sites'            => [1 => (object) ['blog_id' => 1], 2 => (object) ['blog_id' => 2]],
    'blog_options'     => [1 => [], 2 => []],
    'site_options'     => [],
    'transients'       => [],
    'crons'            => [],
    'actions'          => [],
    'filters'          => [],
    'http_calls'       => 0,
    'cli_log'          => [],
    'whitelabel'       => false,
];

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        /** @var string */
        public $code;
        /** @var string */
        public $message;
        /** @var mixed */
        public $data;
        public function __construct($code = '', $message = '', $data = '')
        {
            $this->code    = (string) $code;
            $this->message = (string) $message;
            $this->data    = $data;
        }
        public function get_error_code(): string { return $this->code; }
        public function get_error_message(): string { return $this->message; }
    }
}

if (!class_exists('WP_CLI')) {
    class WP_CLI
    {
        public static function success(string $msg): void { $GLOBALS['__gt_state']['cli_log'][] = ['success', $msg]; }
        public static function error(string $msg): void { $GLOBALS['__gt_state']['cli_log'][] = ['error', $msg]; }
        public static function line(string $msg = ''): void { $GLOBALS['__gt_state']['cli_log'][] = ['line', $msg]; }
        public static function add_command(string $name, $cb, array $args = []): bool { return true; }
    }
}

function is_wp_error($thing): bool { return $thing instanceof WP_Error; }
function is_multisite(): bool { return (bool) $GLOBALS['__gt_state']['is_multisite']; }
function is_network_admin(): bool { return (bool) $GLOBALS['__gt_state']['is_network_admin']; }
function is_admin(): bool { return true; }
function wp_get_environment_type(): string { return (string) $GLOBALS['__gt_state']['env_type']; }
function current_user_can(string $cap): bool { return !empty($GLOBALS['__gt_state']['caps'][$cap]); }
function is_super_admin(): bool { return !empty($GLOBALS['__gt_state']['caps']['manage_network_options']); }
function get_current_blog_id(): int { return (int) $GLOBALS['__gt_state']['current_blog']; }
function get_site($id) { return $GLOBALS['__gt_state']['sites'][(int) $id] ?? null; }
function switch_to_blog(int $blog_id): bool
{
    $GLOBALS['__gt_state']['blog_stack'][] = $GLOBALS['__gt_state']['current_blog'];
    $GLOBALS['__gt_state']['current_blog'] = $blog_id;
    if (!isset($GLOBALS['__gt_state']['blog_options'][$blog_id])) {
        $GLOBALS['__gt_state']['blog_options'][$blog_id] = [];
    }
    return true;
}
function restore_current_blog(): bool
{
    if (!empty($GLOBALS['__gt_state']['blog_stack'])) {
        $GLOBALS['__gt_state']['current_blog'] = (int) array_pop($GLOBALS['__gt_state']['blog_stack']);
    }
    return true;
}
function get_option(string $name, $default = false)
{
    $bid = get_current_blog_id();
    return array_key_exists($name, $GLOBALS['__gt_state']['blog_options'][$bid])
        ? $GLOBALS['__gt_state']['blog_options'][$bid][$name]
        : $default;
}
function update_option(string $name, $value, $autoload = null): bool
{
    unset($autoload);
    $bid = get_current_blog_id();
    $GLOBALS['__gt_state']['blog_options'][$bid][$name] = $value;
    return true;
}
function delete_option(string $name): bool
{
    $bid = get_current_blog_id();
    unset($GLOBALS['__gt_state']['blog_options'][$bid][$name]);
    return true;
}
function get_site_option(string $name, $default = false)
{
    return array_key_exists($name, $GLOBALS['__gt_state']['site_options'])
        ? $GLOBALS['__gt_state']['site_options'][$name]
        : $default;
}
function update_site_option(string $name, $value): bool
{
    $GLOBALS['__gt_state']['site_options'][$name] = $value;
    return true;
}
function delete_site_option(string $name): bool
{
    unset($GLOBALS['__gt_state']['site_options'][$name]);
    return true;
}
function delete_transient(string $name): bool
{
    unset($GLOBALS['__gt_state']['transients'][$name]);
    return true;
}
function wp_next_scheduled(string $hook)
{
    return $GLOBALS['__gt_state']['crons'][$hook] ?? false;
}
function wp_schedule_event(int $timestamp, string $recurrence, string $hook): bool
{
    $GLOBALS['__gt_state']['crons'][$hook] = ['ts' => $timestamp, 'recurrence' => $recurrence];
    return true;
}
function wp_clear_scheduled_hook(string $hook): int
{
    unset($GLOBALS['__gt_state']['crons'][$hook]);
    return 1;
}
function add_action(string $hook, $cb, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['__gt_state']['actions'][$hook][$priority][] = $cb;
    return true;
}
function do_action(string $hook, ...$args): void
{
    if (empty($GLOBALS['__gt_state']['actions'][$hook])) {
        return;
    }
    ksort($GLOBALS['__gt_state']['actions'][$hook]);
    foreach ($GLOBALS['__gt_state']['actions'][$hook] as $cbs) {
        foreach ($cbs as $cb) {
            call_user_func_array($cb, $args);
        }
    }
}
function add_filter(string $hook, $cb, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['__gt_state']['filters'][$hook][$priority][] = $cb;
    return true;
}
function apply_filters(string $hook, $value, ...$args)
{
    if ($hook === 'wenpai_admin_ui_whitelabel_config' && !empty($GLOBALS['__gt_state']['whitelabel'])) {
        return ['active' => true, 'hide_links' => true];
    }
    if (empty($GLOBALS['__gt_state']['filters'][$hook])) {
        return $value;
    }
    ksort($GLOBALS['__gt_state']['filters'][$hook]);
    foreach ($GLOBALS['__gt_state']['filters'][$hook] as $cbs) {
        foreach ($cbs as $cb) {
            $value = call_user_func_array($cb, array_merge([$value], $args));
        }
    }
    return $value;
}
function wp_remote_post($url, $args = [])
{
    $GLOBALS['__gt_state']['http_calls']++;
    return new WP_Error('http_blocked_in_unit_test', 'No outbound HTTP in unit test');
}
function wp_remote_get($url, $args = [])
{
    $GLOBALS['__gt_state']['http_calls']++;
    return new WP_Error('http_blocked_in_unit_test', 'No outbound HTTP in unit test');
}
function __(string $text, string $domain = 'default'): string { unset($domain); return $text; }
function esc_html__(string $text, string $domain = 'default'): string { unset($domain); return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_html(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_attr(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_url(string $url): string { return $url; }
function wp_kses_post(string $html): string { return $html; }
function sanitize_key($key): string { return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key)); }
function sanitize_html_class($classname, string $fallback = ''): string { $c = (string) preg_replace('/[^A-Za-z0-9_\-]/', '', (string) $classname); return '' !== $c ? $c : $fallback; }
function wp_parse_url(string $url, int $component = -1) { return parse_url($url, $component); }
function sanitize_text_field($str): string { return trim(strip_tags((string) $str)); }
function sanitize_textarea_field($str): string { return trim((string) $str); }
function wp_unslash($value) { return $value; }
function wp_parse_args($args, $defaults = []): array { return array_merge((array) $defaults, is_array($args) ? $args : []); }
function wp_json_encode($data) { return json_encode($data); }
function wp_create_nonce(string $action): string { return 'nonce-' . $action; }
function wp_verify_nonce($nonce, string $action) { return $nonce === 'nonce-' . $action ? 1 : false; }
function admin_url(string $path = ''): string { return 'https://example.test/wp-admin/' . ltrim($path, '/'); }
function network_admin_url(string $path = ''): string { return 'https://example.test/wp-admin/network/' . ltrim($path, '/'); }
function add_query_arg(array $args, string $url): string { return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($args); }
function get_bloginfo(string $show = ''): string { return $show === 'version' ? '6.9' : 'Test Site'; }
function home_url(string $path = ''): string { return 'https://secret-private-domain.example.com/' . ltrim($path, '/'); }
function get_locale(): string { return 'zh_CN'; }
function wp_salt(string $scheme = 'auth'): string { return 'test-salt-' . $scheme; }
function wp_generate_uuid4(): string { return '11111111-2222-4333-8444-555555555555'; }
function checked($a, $b = true, $echo = true): string { return (string) $a === (string) $b ? ' checked="checked"' : ''; }
function selected($a, $b = true, $echo = true): string { return (string) $a === (string) $b ? ' selected="selected"' : ''; }
function wpslug_brand_name(): string { return '文派素格'; }
function wpslug_plugin_name(): string { return 'WPSlug'; }
function get_post_types($args = [], $output = 'names'): array { unset($args, $output); return ['post' => 'post', 'page' => 'page']; }
function get_taxonomies($args = [], $output = 'names'): array { unset($args, $output); return ['category' => 'category', 'post_tag' => 'post_tag']; }

require_once $root . '/lib/wenpai-admin-ui/core/load.php';
if (function_exists('wenpai_plugin_core_boot')) {
    wenpai_plugin_core_boot();
}
require_once $root . '/lib/wenpai-admin-ui/php/class-wenpai-admin-icons.php';
require_once $root . '/lib/wenpai-admin-ui/php/class-wenpai-admin-ui.php';
require_once $root . '/includes/class-wpslug-validator.php';
require_once $root . '/includes/class-wpslug-multisite-store.php';
require_once $root . '/includes/class-wpslug-multisite-ui.php';
require_once $root . '/includes/class-wpslug-telemetry.php';
require_once $root . '/includes/class-wpslug-suite-integration.php';
require_once $root . '/includes/class-wpslug-settings.php';
require_once $root . '/includes/Demo/DemoCatalog.php';
require_once $root . '/includes/Demo/DemoFixtures.php';
require_once $root . '/includes/Demo/DemoCliCommand.php';

$passed = 0;
$failed = 0;
$assert = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        $passed++;
        echo "ok {$passed} - {$label}\n";
    } else {
        $failed++;
        echo "FAIL - {$label}\n";
    }
};

// =========================================================================
// 1. Quality, Modularity, ABSPATH Guard, Zero Banned Copy & Zero Inline CSS
// =========================================================================
$budgets = [
    'includes/class-wpslug-multisite-store.php' => 500,
    'includes/class-wpslug-multisite-ui.php'    => 500,
    'includes/class-wpslug-telemetry.php'       => 500,
    'includes/Demo/DemoCatalog.php'             => 260,
    'includes/Demo/DemoFixtures.php'            => 320,
    'includes/Demo/DemoCliCommand.php'          => 160,
    'templates/admin/page.php'                  => 500,
    'templates/admin/help.php'                  => 500,
    'templates/admin/network.php'               => 500,
    'wpslug.php'                                => 500,
    'uninstall.php'                             => 500,
];
foreach ($budgets as $rel => $max_lines) {
    $abs   = $root . '/' . $rel;
    $lines = is_file($abs) ? count(file($abs) ?: []) : 9999;
    $assert(is_file($abs) && $lines <= $max_lines, "{$rel} <= {$max_lines}L (actual {$lines}L)");
}

$new_classes = [
    'includes/class-wpslug-multisite-store.php',
    'includes/class-wpslug-multisite-ui.php',
    'includes/class-wpslug-telemetry.php',
    'includes/Demo/DemoCatalog.php',
    'includes/Demo/DemoFixtures.php',
    'includes/Demo/DemoCliCommand.php',
];
foreach ($new_classes as $rel) {
    $src        = (string) file_get_contents($root . '/' . $rel);
    $guard_pos  = strpos($src, "if ( ! defined( 'ABSPATH' ) )");
    $class_pos  = strpos($src, 'final class ');
    $last_use   = strrpos($src, "\nuse ");
    $after_use  = ($last_use === false) || ($guard_pos !== false && $guard_pos > $last_use);
    $assert($guard_pos !== false && $class_pos !== false && $guard_pos < $class_pos && $after_use, "{$rel} has canonical ABSPATH guard after use and before class");
}

$banned = [
    "\u{6587}\u{6D3E}\u{7AD9}\u{7FA4}",
    "\u{95ED}\u{73AF}",
    "\u{6536}\u{53E3}",
    "\u{62C9}\u{9F50}",
    "\u{6253}\u{7A7F}",
    "\u{8D4B}\u{80FD}",
    "\u{62CD}\u{677F}",
    "\u{843D}\u{76D8}",
    "\u{2014}\u{2014}",
    'docs.cocobook.com',
];
$scan_files = array_merge(array_keys($budgets), ['.tushuo/wpslug.json']);
$found_banned = [];
foreach ($scan_files as $rel) {
    $src = (string) file_get_contents($root . '/' . $rel);
    foreach ($banned as $term) {
        if (strpos($src, $term) !== false) {
            $found_banned[] = "{$rel}:{$term}";
        }
    }
}
$assert($found_banned === [], 'zero banned copy terms across all new and edited files');

$net_tpl_src  = (string) file_get_contents($root . '/templates/admin/network.php');
$help_tpl_src = (string) file_get_contents($root . '/templates/admin/help.php');
$assert(strpos($net_tpl_src, 'style=') === false && strpos($help_tpl_src, 'style=') === false, 'network.php and help.php have zero inline style attributes');
$assert(strpos($net_tpl_src, '文派多站点') !== false, 'network.php uses canonical 文派多站点 terminology');

// =========================================================================
// 2. Multisite M1 (MULTISITE-STD-2026-20)
// =========================================================================
$store = WPSlug_Multisite_Store::store(true);
$assert(
    $store instanceof \WenPai\PluginCore\Storage\MultisiteOptionStore
    && $store->get_mode() === \WenPai\PluginCore\Storage\MultisiteOptionStore::MODE_NETWORK_DEFAULT_SITE_OVERRIDE,
    'MultisiteStore uses MultisiteOptionStore in MODE_NETWORK_DEFAULT_SITE_OVERRIDE'
);

// Non-Super Admin denied from network save
$GLOBALS['__gt_state']['caps']['manage_network_options'] = false;
$denied = WPSlug_Multisite_UI::process_network_save([
    '_wpnonce'       => wp_create_nonce(WPSlug_Multisite_UI::NONCE_ACTION),
    'wpslug_network' => ['conversion_mode' => 'translation'],
]);
$assert(is_wp_error($denied) && $denied->get_error_code() === 'wpslug_network_forbidden', 'non-Super Admin denied from saving network settings');

// Super Admin bad nonce rejected
$GLOBALS['__gt_state']['caps']['manage_network_options'] = true;
$bad_nonce = WPSlug_Multisite_UI::process_network_save([
    '_wpnonce'       => 'invalid-nonce',
    'wpslug_network' => ['conversion_mode' => 'pinyin'],
]);
$assert(is_wp_error($bad_nonce) && $bad_nonce->get_error_code() === 'wpslug_network_bad_nonce', 'invalid nonce rejected on network settings save');

// Super Admin saves network baseline, locks conversion_mode & max_length, hides subsite menu
$saved_net = WPSlug_Multisite_UI::process_network_save([
    '_wpnonce'                  => wp_create_nonce(WPSlug_Multisite_UI::NONCE_ACTION),
    'wpslug_network'            => [
        'enable_conversion' => '1',
        'conversion_mode'   => 'pinyin',
        'pinyin_separator'  => '-',
        'max_length'        => 64,
    ],
    '_wenpai_locked_keys'       => ['conversion_mode', 'max_length'],
    '_wenpai_hide_subsite_menu' => '1',
]);
$assert(
    is_array($saved_net)
    && !empty($saved_net['saved'])
    && $saved_net['locked_keys'] === ['conversion_mode', 'max_length']
    && $saved_net['hide_subsite_menu'] === true,
    'Super Admin saves M1 network baseline, locks, and hide-subsite-menu toggle'
);

// Subsite inherits network baseline, can override unlocked fields, cannot tamper locked fields
$settings = new WPSlug_Settings();
$eff_before = $settings->getOptions();
$assert($eff_before['max_length'] === 64 && $eff_before['pinyin_separator'] === '-', 'subsite inherits network default baseline');

$tampered = $settings->validateOptions([
    'conversion_mode'  => 'translation', // LOCKED -> must revert to 'pinyin'
    'max_length'       => 12,            // LOCKED -> must revert to 64
    'pinyin_separator' => '_',           // UNLOCKED -> allowed override
]);
$assert(
    $tampered['conversion_mode'] === 'pinyin'
    && $tampered['max_length'] === 64
    && $tampered['pinyin_separator'] === '_',
    'server-side lock enforcement rejects tampered locked keys while permitting unlocked subsite override'
);
update_option('wpslug_options', $tampered);
$eff_after = $settings->getOptions();
$assert($eff_after['pinyin_separator'] === '_' && $eff_after['max_length'] === 64, 'subsite effective options preserve override and network lock');

// Hide subsite menu: hidden for subsite admin, visible for Super Admin
$GLOBALS['__gt_state']['caps']['manage_network_options'] = false;
$assert(WPSlug_Multisite_Store::should_hide_subsite_menu() === true, 'hide_subsite_menu hides menu for subsite admin');
$GLOBALS['__gt_state']['caps']['manage_network_options'] = true;
$assert(WPSlug_Multisite_Store::should_hide_subsite_menu() === false, 'hide_subsite_menu preserves menu visibility for Super Admin');

// Multisite UI helpers delegate to wenpai-admin-ui v0.16.2 with zero inline styles
ob_start();
WPSlug_Multisite_UI::render_scope_banner(false);
$banner_html = (string) ob_get_clean();
$badge_locked   = WPSlug_Multisite_UI::provenance_badge_html('conversion_mode');
$badge_override = WPSlug_Multisite_UI::provenance_badge_html('pinyin_separator');
$lock_toggle    = WPSlug_Multisite_UI::network_lock_toggle_html('conversion_mode');
ob_start();
WPSlug_Multisite_UI::render_hide_subsite_menu_row();
$hide_row_html = (string) ob_get_clean();

$assert(
    strpos($banner_html, '文派多站点') !== false && strpos($banner_html, 'style=') === false,
    'multisite_scope_banner renders canonical 文派多站点 markup with zero inline styles'
);
$assert(
    strpos($badge_locked, '全网锁定') !== false && strpos($badge_override, '子站自定义') !== false,
    'field_provenance_badge_html distinguishes network_locked and site_override'
);
$assert(
    strpos($lock_toggle, '_wenpai_locked_keys[]') !== false && strpos($lock_toggle, 'checked') !== false,
    'network_lock_toggle_html renders checked lock checkbox for locked field'
);
$assert(
    strpos($hide_row_html, 'data-wenpai-ms-hide-menu') !== false && strpos($hide_row_html, '_wenpai_hide_subsite_menu') !== false,
    'network_hide_subsite_menu_row renders standardized hide-menu control'
);

// wp_delete_site cleanup hook cleans deleted subsite (blog 2) without touching blog 1
switch_to_blog(2);
update_option('wpslug_options', ['conversion_mode' => 'pinyin']);
update_option('wpslug_telemetry_opt_in', 1);
update_option('_wpslug_demo_state', ['active' => true]);
restore_current_blog();

WPSlug_Multisite_Store::register_cleanup_hook();
do_action('wp_delete_site', (object) ['blog_id' => 2]);
switch_to_blog(2);
$b2_clean = get_option('wpslug_options', null) === null
    && get_option('wpslug_telemetry_opt_in', null) === null
    && get_option('_wpslug_demo_state', null) === null;
restore_current_blog();
$b1_intact = is_array(get_option('wpslug_options', null));
$assert($b2_clean && $b1_intact, 'wp_delete_site hook cleans deleted subsite options while preserving other sites');

// =========================================================================
// 3. SuiteRegistrar + D-54 Opt-In Telemetry (UsageBeacon)
// =========================================================================
\WenPai\PluginCore\Ecosystem\SuiteRegistrar::reset_for_tests();
WPSlug_Suite_Integration::reset_for_tests();
WPSlug_Suite_Integration::init();

$beacon = \WenPai\PluginCore\Ecosystem\SuiteRegistrar::beacon('wpslug');
$assert($beacon instanceof \WenPai\PluginCore\Telemetry\UsageBeacon, 'SuiteRegistrar registers wpslug UsageBeacon');
$assert(WPSlug_Telemetry::is_opted_in() === false && $beacon->can_send() === false, 'UsageBeacon is strictly default OFF (opt-in = false)');
$assert(wp_next_scheduled(WPSlug_Telemetry::CRON_HOOK) === false, 'weekly beacon cron is NOT scheduled when opted out');

// Capability & nonce guard on telemetry opt-in save
$GLOBALS['__gt_state']['caps']['manage_options'] = false;
$tel_no_cap = WPSlug_Telemetry::process_post_save([
    '_wpnonce'                => wp_create_nonce(WPSlug_Telemetry::NONCE_ACTION),
    'wpslug_telemetry_opt_in' => '1',
]);
$assert(is_wp_error($tel_no_cap) && $tel_no_cap->get_error_code() === 'wpslug_telemetry_forbidden', 'telemetry save rejects users without manage_options');

$GLOBALS['__gt_state']['caps']['manage_options'] = true;
$tel_bad_nonce = WPSlug_Telemetry::process_post_save([
    '_wpnonce'                => 'bad',
    'wpslug_telemetry_opt_in' => '1',
]);
$assert(is_wp_error($tel_bad_nonce) && $tel_bad_nonce->get_error_code() === 'wpslug_telemetry_bad_nonce', 'telemetry save rejects invalid nonce');

$tel_ok = WPSlug_Telemetry::process_post_save([
    '_wpnonce'                => wp_create_nonce(WPSlug_Telemetry::NONCE_ACTION),
    'wpslug_telemetry_opt_in' => '1',
]);
$assert(is_array($tel_ok) && $tel_ok['enabled'] === true && $beacon->can_send() === true, 'valid nonce + capability enables opt-in telemetry');
$assert(wp_next_scheduled(WPSlug_Telemetry::CRON_HOOK) !== false, 'enabling opt-in schedules weekly beacon cron');

// Zero PII & zero secrets in UsageBeacon payload
update_option('wpslug_options', [
    'enable_conversion' => true,
    'conversion_mode'   => 'pinyin',
    'google_api_key'    => 'AIzaSyFAKE_SECRET_KEY_123456',
    'baidu_secret_key'  => 'BAIDU_TOP_SECRET_999',
]);
$payload_json = (string) json_encode($beacon->build_payload());
$assert(
    strpos($payload_json, 'secret-private-domain.example.com') === false
    && strpos($payload_json, 'AIzaSyFAKE_SECRET_KEY_123456') === false
    && strpos($payload_json, 'BAIDU_TOP_SECRET_999') === false
    && strpos($payload_json, '"wpslug"') !== false,
    'UsageBeacon payload contains zero PII, zero raw domain, and zero API secrets'
);

// Help page renders telemetry card when normal, suppresses completely in white-label mode
$help_normal = Wenpai_Admin_UI::help_page_html([
    'slug'             => 'wpslug',
    'whitelabel'       => false,
    'telemetry_opt_in' => WPSlug_Telemetry::help_page_config(['whitelabel' => false, 'hide_links' => false]),
]);
$assert(
    strpos($help_normal, 'data-wenpai-telemetry-card="1"') !== false
    && strpos($help_normal, 'updates.wenpai.net') === false,
    'Help page renders D-54 opt-in telemetry card without leaking internal hostname'
);

$GLOBALS['__gt_state']['whitelabel'] = true;
$help_wl = Wenpai_Admin_UI::help_page_html([
    'slug'             => 'wpslug',
    'whitelabel'       => true,
    'telemetry_opt_in' => WPSlug_Telemetry::help_page_config(['whitelabel' => true, 'hide_links' => true]),
]);
$assert(
    $beacon->can_send() === false
    && strpos($help_wl, 'data-wenpai-telemetry-card') === false,
    'white-label mode suppresses both UsageBeacon sending and Help page telemetry card'
);
$GLOBALS['__gt_state']['whitelabel'] = false;

WPSlug_Telemetry::set_opt_in(false);
$assert(wp_next_scheduled(WPSlug_Telemetry::CRON_HOOK) === false, 'opting out clears scheduled UsageBeacon cron');

// =========================================================================
// 4. Demo-Data Fixture Pack (DEMO-STD-2026-21)
// =========================================================================
$GLOBALS['__gt_state']['http_calls'] = 0;
$orig_opts = ['enable_conversion' => false, 'conversion_mode' => 'transliteration', 'max_length' => 77];
update_option('wpslug_options', $orig_opts);
delete_option('wpslug_conversion_stats');
delete_option('wpslug_error_log');

// Refuse production without --allow-prod
$GLOBALS['__gt_state']['env_type'] = 'production';
$prod_seed  = \WPSlug\Demo\DemoFixtures::seed('demo', false);
$prod_reset = \WPSlug\Demo\DemoFixtures::reset(false);
$assert(
    is_wp_error($prod_seed) && $prod_seed->get_error_code() === 'wpslug_demo_production_blocked'
    && is_wp_error($prod_reset) && $prod_reset->get_error_code() === 'wpslug_demo_production_blocked',
    'DemoFixtures refuses seed and reset in production unless --allow-prod is passed'
);

// Invalid state rejected
$GLOBALS['__gt_state']['env_type'] = 'local';
$bad_state = \WPSlug\Demo\DemoFixtures::seed('unknown_state', false);
$assert(is_wp_error($bad_state) && $bad_state->get_error_code() === 'wpslug_demo_invalid_state', 'DemoFixtures rejects invalid fixture state');

// Seed demo -> error -> multisite (idempotent backup preserves original pre-demo state)
$res_demo = \WPSlug\Demo\DemoFixtures::seed('demo');
$seeded_opts = get_option('wpslug_options');
$seeded_stats = get_option('wpslug_conversion_stats');
$assert(
    is_array($res_demo) && $res_demo['active'] === true && $res_demo['state'] === 'demo' && $res_demo['has_backup'] === true
    && ($seeded_opts['google_api_key'] ?? '') === ''
    && ($seeded_opts['baidu_secret_key'] ?? '') === ''
    && (int) ($seeded_stats['total_conversions'] ?? 0) > 0,
    'DemoFixtures seed=demo injects realistic synthetic settings/stats with zero real API keys'
);

$res_err = \WPSlug\Demo\DemoFixtures::seed('error');
$err_notice = \WPSlug\Demo\DemoFixtures::active_notice();
$assert(
    is_array($res_err) && $res_err['state'] === 'error'
    && is_array($err_notice) && $err_notice['level'] === 'warn',
    'DemoFixtures seed=error activates synthetic degraded notice without overwriting initial backup'
);

$res_ms = \WPSlug\Demo\DemoFixtures::seed('multisite');
$assert(is_array($res_ms) && $res_ms['state'] === 'multisite', 'DemoFixtures seed=multisite populates multisite fixture');

// Reset restores exact pre-demo options and leaves 0 _wpslug_demo_* keys
$res_reset = \WPSlug\Demo\DemoFixtures::reset();
$restored_opts = get_option('wpslug_options');
$demo_residue = array_filter(
    array_keys($GLOBALS['__gt_state']['blog_options'][1]),
    static function (string $k): bool { return strpos($k, '_wpslug_demo_') === 0; }
);
$assert(
    is_array($res_reset) && $res_reset['active'] === false && $res_reset['has_backup'] === false
    && $restored_opts === $orig_opts
    && get_option('wpslug_conversion_stats', '__missing__') === '__missing__'
    && $demo_residue === [],
    'DemoFixtures reset restores exact pre-demo options and leaves 0 _wpslug_demo_* residue'
);
$assert($GLOBALS['__gt_state']['http_calls'] === 0, 'DemoFixtures seed and reset trigger zero outbound HTTP calls');

// CLI entrypoint smoke test
$cli = new \WPSlug\Demo\DemoCliCommand();
$GLOBALS['__gt_state']['cli_log'] = [];
$cli->seed([], ['state' => 'empty']);
$cli->status([], ['format' => 'json']);
$cli->reset([], []);
$assert(
    count($GLOBALS['__gt_state']['cli_log']) === 3
    && $GLOBALS['__gt_state']['cli_log'][0][0] === 'success'
    && $GLOBALS['__gt_state']['cli_log'][1][0] === 'line'
    && $GLOBALS['__gt_state']['cli_log'][2][0] === 'success',
    'DemoCliCommand seed/status/reset execute cleanly via WP-CLI interface'
);

// =========================================================================
// 5. Tushuo Recipe & .distignore Packaging Contract
// =========================================================================
$tushuo_raw = (string) file_get_contents($root . '/.tushuo/wpslug.json');
$tushuo     = json_decode($tushuo_raw, true);
$assert(
    is_array($tushuo)
    && ($tushuo['preset'] ?? '') === 'tutorial'
    && ($tushuo['plugin'] ?? '') === 'wpslug'
    && !empty($tushuo['wpAdminPath'])
    && !isset($tushuo['url'])
    && isset($tushuo['shots']) && is_array($tushuo['shots']) && count($tushuo['shots']) >= 3 && count($tushuo['shots']) <= 4,
    '.tushuo/wpslug.json has portable wpAdminPath (no hardcoded url) and 3-4 tutorial shots'
);
$assert(
    strpos($tushuo_raw, '"style": "blur"') !== false
    && strpos($tushuo_raw, 'data-wenpai-telemetry-card') !== false,
    '.tushuo/wpslug.json includes API key blur masks and help-and-privacy telemetry shot'
);

$distignore = (string) file_get_contents($root . '/.distignore');
$assert(preg_match('/^\.tushuo$/m', $distignore) === 1, '.distignore excludes .tushuo directory');

if ($failed > 0) {
    fwrite(STDERR, "\nFAILED: {$failed} assertion(s) failed, {$passed} passed.\n");
    exit(1);
}

echo "\nPASS: All {$passed} Golden Template v0.16.2 assertions passed.\n";
exit(0);
