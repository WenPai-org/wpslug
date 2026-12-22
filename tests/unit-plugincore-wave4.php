<?php
/**
 * Wave 4D standalone unit test suite for WPSlug PluginCore wiring:
 * - Top-level `wpslug.php` requires `lib/wenpai-admin-ui/core/load.php`
 * - Deferred `UpdaterClient` construction/registration on `plugins_loaded` priority >= 5 (after core priority 0)
 * - Override filter preservation (`wpslug_updater_override` & `wenpai_updater_override`)
 * - `UpdaterClient` delegation for `check_update` and `normalize_update_assets`
 * - `wp_kses_post()` sanitization of `plugin_info` modal sections (direct & via `plugins_api` hook)
 * - Local header fallback across non-canonical checkout folder names (e.g. `hostexecutor/`)
 * - `EcoServiceGuard` wiring with canonical IDs only (`wpbridge_updates`, `wpmind_ai_gateway`)
 * - Read-only `eco_services` + `updater_via_plugincore` exposed in `wpslug/status` Ability
 *
 * @package WPSlug
 */

declare(strict_types=1);

define('ABSPATH', dirname(__DIR__) . '/');
define('WPSLUG_VERSION', '1.3.3');
define('WPSLUG_PLUGIN_FILE', dirname(__DIR__) . '/wpslug.php');
define('WPSLUG_PLUGIN_DIR', dirname(__DIR__) . '/');
define('WPSLUG_PLUGIN_BASENAME', 'wpslug/wpslug.php');
define('WP_PLUGIN_DIR', sys_get_temp_dir() . '/wpslug-unrelated-plugins-' . getmypid());
define('DAY_IN_SECONDS', 86400);

$GLOBALS['wpslug_w4_actions'] = array();
$GLOBALS['wpslug_w4_filters'] = array();
$GLOBALS['wpslug_w4_did_actions'] = array();
$GLOBALS['wpslug_w4_doing_action'] = '';
$GLOBALS['wpslug_w4_site_transients'] = array();
$GLOBALS['wpslug_w4_options'] = array();
$GLOBALS['wpslug_w4_db_writes'] = 0;
$GLOBALS['wpslug_w4_kses_calls'] = 0;
$GLOBALS['wpslug_w4_caps'] = array('manage_options' => true, 'edit_posts' => true);
$GLOBALS['wpslug_w4_wpmind_available'] = true;

if (!class_exists('WP_Error', false)) {
    class WP_Error
    {
        /** @var string */
        private $code;
        /** @var string */
        private $message;
        /** @var mixed */
        private $data;

        /**
         * @param string $code Error code.
         * @param string $message Error message.
         * @param mixed  $data Optional data.
         */
        public function __construct(string $code = '', string $message = '', $data = '')
        {
            $this->code = $code;
            $this->message = $message;
            $this->data = $data;
        }

        public function get_error_code(): string
        {
            return $this->code;
        }

        public function get_error_message(): string
        {
            return $this->message;
        }

        /** @return mixed */
        public function get_error_data()
        {
            return $this->data;
        }
    }
}

function is_wp_error($thing): bool
{
    return $thing instanceof WP_Error;
}

function wpslug_brand_name(): string
{
    return '文派素格';
}

function __($text, $domain = 'default'): string
{
    unset($domain);
    return (string) $text;
}

function esc_html($text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sanitize_key($key): string
{
    return strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $key));
}

function sanitize_text_field($str): string
{
    return trim(strip_tags((string) $str));
}

function wp_unslash($value)
{
    return is_string($value) ? stripslashes($value) : $value;
}

function wp_json_encode($data)
{
    return json_encode($data);
}

function wp_parse_url(string $url)
{
    return parse_url($url);
}

function wp_parse_args($args, array $defaults = array()): array
{
    return array_merge($defaults, is_array($args) ? $args : array());
}

function current_user_can(string $cap): bool
{
    return !empty($GLOBALS['wpslug_w4_caps'][$cap]);
}

function wpmind_is_available(): bool
{
    return !empty($GLOBALS['wpslug_w4_wpmind_available']);
}

function wp_kses_post(string $data): string
{
    $GLOBALS['wpslug_w4_kses_calls']++;
    $clean = (string) preg_replace('#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1>#is', '', $data);
    $clean = strip_tags($clean, '<p><br><ul><ol><li><strong><em><code><pre><a><h2><h3><h4><img>');
    $clean = (string) preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
    $clean = (string) preg_replace('/\bhref\s*=\s*(["\'])\s*javascript:[^"\']*\1/i', 'href="#"', $clean);
    return $clean;
}

function add_action(string $hook, $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['wpslug_w4_actions'][$hook][$priority][] = array(
        'callback'      => $callback,
        'accepted_args' => $accepted_args,
    );
    return true;
}

function did_action(string $hook): int
{
    return (int) ($GLOBALS['wpslug_w4_did_actions'][$hook] ?? 0);
}

function doing_action(?string $hook = null): bool
{
    if ($hook === null) {
        return $GLOBALS['wpslug_w4_doing_action'] !== '';
    }
    return $GLOBALS['wpslug_w4_doing_action'] === $hook;
}

function do_action(string $hook, ...$args): void
{
    $GLOBALS['wpslug_w4_did_actions'][$hook] = ($GLOBALS['wpslug_w4_did_actions'][$hook] ?? 0) + 1;
    $prev = $GLOBALS['wpslug_w4_doing_action'];
    $GLOBALS['wpslug_w4_doing_action'] = $hook;
    $buckets = $GLOBALS['wpslug_w4_actions'][$hook] ?? array();
    ksort($buckets, SORT_NUMERIC);
    foreach ($buckets as $entries) {
        foreach ($entries as $entry) {
            call_user_func_array($entry['callback'], array_slice($args, 0, $entry['accepted_args']));
        }
    }
    $GLOBALS['wpslug_w4_doing_action'] = $prev;
}

function add_filter(string $hook, $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['wpslug_w4_filters'][$hook][$priority][] = array(
        'callback'      => $callback,
        'accepted_args' => $accepted_args,
    );
    return true;
}

function apply_filters(string $hook, $value, ...$args)
{
    $buckets = $GLOBALS['wpslug_w4_filters'][$hook] ?? array();
    ksort($buckets, SORT_NUMERIC);
    foreach ($buckets as $entries) {
        foreach ($entries as $entry) {
            $call_args = array_merge(array($value), $args);
            $value = call_user_func_array($entry['callback'], array_slice($call_args, 0, $entry['accepted_args']));
        }
    }
    return $value;
}

function get_site_transient(string $key)
{
    return array_key_exists($key, $GLOBALS['wpslug_w4_site_transients'])
        ? $GLOBALS['wpslug_w4_site_transients'][$key]
        : false;
}

function set_site_transient(string $key, $value, int $expiration = 0): bool
{
    unset($expiration);
    $GLOBALS['wpslug_w4_site_transients'][$key] = $value;
    return true;
}

function delete_site_transient(string $key): bool
{
    unset($GLOBALS['wpslug_w4_site_transients'][$key]);
    return true;
}

function get_option(string $name, $default = false)
{
    return array_key_exists($name, $GLOBALS['wpslug_w4_options'])
        ? $GLOBALS['wpslug_w4_options'][$name]
        : $default;
}

function update_option(string $name, $value, $autoload = null): bool
{
    unset($autoload);
    $GLOBALS['wpslug_w4_db_writes']++;
    $GLOBALS['wpslug_w4_options'][$name] = $value;
    return true;
}

function get_post_types($args = array(), string $output = 'names'): array
{
    unset($args, $output);
    return array('post', 'page');
}

function get_taxonomies($args = array(), string $output = 'names'): array
{
    unset($args, $output);
    return array('category', 'post_tag');
}

$passed = 0;
$failed = 0;

function w4_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "ok {$passed} - {$label}\n";
        return;
    }
    $failed++;
    fwrite(STDERR, "FAIL - {$label}\n");
}

$root = dirname(__DIR__);

// 1. Static wiring checks on wpslug.php
$main_src = (string) file_get_contents($root . '/wpslug.php');
w4_assert(
    strpos($main_src, 'lib/wenpai-admin-ui/core/load.php') !== false,
    'wpslug.php top-level requires lib/wenpai-admin-ui/core/load.php'
);
w4_assert(
    strpos($main_src, 'includes/class-wpslug-eco-services.php') !== false,
    'wpslug.php loads includes/class-wpslug-eco-services.php'
);
w4_assert(
    strpos($main_src, 'Update URI: https://updates.wenpai.net') !== false,
    'wpslug.php keeps Update URI: https://updates.wenpai.net'
);

// 2. Load PluginCore loader + WPSlug updater BEFORE plugins_loaded fires -> verify deferral to priority >= 5
require_once $root . '/lib/wenpai-admin-ui/core/load.php';
require_once $root . '/includes/class-wenpai-updater.php';
require_once $root . '/includes/class-wpslug-eco-services.php';
require_once $root . '/includes/class-wpslug-suite-integration.php';
require_once $root . '/includes/class-wpslug-validator.php';
require_once $root . '/includes/class-wpslug-settings.php';
require_once $root . '/includes/class-wpslug-pinyin.php';
require_once $root . '/includes/class-wpslug-optimizer.php';
require_once $root . '/includes/class-wpslug-transliterator.php';
require_once $root . '/includes/class-wpslug-translator.php';
require_once $root . '/includes/class-wpslug-converter.php';
require_once $root . '/includes/class-wpslug-abilities.php';

w4_assert(
    !class_exists('\\WenPai\\PluginCore\\Updater\\UpdaterClient', false),
    'UpdaterClient is not loaded before plugins_loaded@0 arbitration'
);

$deferred_updater = new WPSlug_Updater(WPSLUG_PLUGIN_BASENAME, WPSLUG_VERSION);
w4_assert(
    !$deferred_updater->is_using_plugin_core() && !$deferred_updater->is_registered(),
    'WPSlug_Updater defers UpdaterClient construction & registration before plugins_loaded'
);
w4_assert(
    isset($GLOBALS['wpslug_w4_actions']['plugins_loaded'][0])
    && isset($GLOBALS['wpslug_w4_actions']['plugins_loaded'][WPSlug_Updater::BOOT_PRIORITY])
    && WPSlug_Updater::BOOT_PRIORITY >= 5,
    'core boots at plugins_loaded@0 and WPSlug_Updater defers to plugins_loaded@>=5'
);

// Fire plugins_loaded: priority 0 arbitrates core, priority 5 boots WPSlug_Updater
do_action('plugins_loaded');

w4_assert(
    class_exists('\\WenPai\\PluginCore\\Updater\\UpdaterClient', false),
    'wenpai-plugin-core SemVer arbitration loaded UpdaterClient at priority 0'
);
w4_assert(
    $deferred_updater->is_using_plugin_core()
    && $deferred_updater->is_registered()
    && $deferred_updater->get_client() instanceof \WenPai\PluginCore\Updater\UpdaterClient,
    'WPSlug_Updater booted and registered UpdaterClient at plugins_loaded@5'
);
w4_assert(
    isset($GLOBALS['wpslug_w4_filters']['update_plugins_updates.wenpai.net'][10])
    && isset($GLOBALS['wpslug_w4_filters']['plugins_api'][20])
    && isset($GLOBALS['wpslug_w4_filters']['plugins_api'][25]),
    'update_plugins_updates.wenpai.net@10 and plugins_api@20+25 hooks registered'
);

// 3. Preserve override filters (`wpslug_updater_override` & `wenpai_updater_override`)
$GLOBALS['wpslug_w4_filters'] = array();
add_filter('wpslug_updater_override', static function () {
    return true;
});
$overridden_per_plugin = new WPSlug_Updater(WPSLUG_PLUGIN_BASENAME, WPSLUG_VERSION);
w4_assert(
    !$overridden_per_plugin->is_registered()
    && empty($GLOBALS['wpslug_w4_filters']['update_plugins_updates.wenpai.net']),
    'wpslug_updater_override yields cleanly without registering hooks'
);

$GLOBALS['wpslug_w4_filters'] = array();
add_filter('wenpai_updater_override', static function () {
    return true;
});
$overridden_shared = new WPSlug_Updater(WPSLUG_PLUGIN_BASENAME, WPSLUG_VERSION);
w4_assert(
    !$overridden_shared->is_registered()
    && empty($GLOBALS['wpslug_w4_filters']['update_plugins_updates.wenpai.net']),
    'wenpai_updater_override yields cleanly without registering hooks'
);

// 4. UpdaterClient delegation for check_update + normalize_update_assets
$GLOBALS['wpslug_w4_filters'] = array();
$GLOBALS['wpslug_w4_site_transients'] = array();
$mock_sha256 = str_repeat('a', 64);
$mock_transport = static function (string $url, array $args) use ($mock_sha256) {
    unset($args);
    if (strpos($url, '/update-check') !== false) {
        return array(
            'response' => array('code' => 200),
            'headers'  => array('content-type' => 'application/json'),
            'body'     => (string) json_encode(array(
                'plugins' => array(
                    'wpslug/wpslug.php' => array(
                        'id'           => 'https://updates.wenpai.net/wpslug',
                        'slug'         => 'wpslug',
                        'version'      => '1.4.0',
                        'url'          => 'https://stale-domain.example/old',
                        'package'      => 'https://1.1.1.1/releases/wpslug-1.4.0.zip',
                        'sha256'       => $mock_sha256,
                        'icons'        => array(
                            '1x'  => 'https://updates.wenpai.net/assets/wpslug/icon-128x128.png',
                            'svg' => 'https://updates.wenpai.net/assets/wpslug/icon-256x256.svg',
                        ),
                        'requires'     => '6.0',
                        'tested'       => '7.2',
                        'requires_php' => '7.4',
                    ),
                ),
            )),
        );
    }

    if (strpos($url, '/plugins/wpslug/info') !== false) {
        return array(
            'response' => array('code' => 200),
            'headers'  => array('content-type' => 'application/json'),
            'body'     => (string) json_encode(array(
                'name'          => 'Stale Bridge Name',
                'slug'          => 'wpslug',
                'version'       => '1.4.0',
                'homepage'      => 'https://stale-domain.example/old',
                'download_link' => 'https://1.1.1.1/releases/wpslug-1.4.0.zip',
                'icons'         => array(
                    '1x'  => 'https://updates.wenpai.net/assets/wpslug/icon-128x128.png',
                    'svg' => 'https://updates.wenpai.net/assets/wpslug/icon-256x256.svg',
                ),
                'sections'      => array(
                    'changelog' => '<p>Added <strong>PluginCore</strong></p><script>alert("xss")</script><a href="javascript:evil()" onclick="steal()">click</a>',
                ),
            )),
        );
    }

    return new WP_Error('mock_404', 'Unexpected URL: ' . $url);
};

$delegated_updater = new WPSlug_Updater(
    WPSLUG_PLUGIN_BASENAME,
    WPSLUG_VERSION,
    array(
        'api_url'   => 'https://1.1.1.1/api/v1',
        'transport' => $mock_transport,
    )
);

$update_obj = $delegated_updater->check_update(
    false,
    array('Version' => WPSLUG_VERSION),
    WPSLUG_PLUGIN_BASENAME,
    array('zh_CN')
);
w4_assert(
    $update_obj instanceof stdClass
    && $update_obj->new_version === '1.4.0'
    && $update_obj->sha256 === $mock_sha256
    && !isset($update_obj->icons['svg'])
    && ($update_obj->icons['1x'] ?? '') === 'https://updates.wenpai.net/assets/wpslug/icon-128x128.png'
    && $update_obj->url === WPSlug_Updater::PLUGIN_HOME_URL,
    'check_update delegates through UpdaterClient with SHA-256, stripped SVG icon, and wpcy.com/slug URL'
);

// 5. plugin_info sanitization via wp_kses_post() (both via plugins_api filter and direct call)
$GLOBALS['wpslug_w4_kses_calls'] = 0;
$modal_via_hook = apply_filters(
    'plugins_api',
    false,
    'plugin_information',
    (object) array('slug' => 'wpslug')
);
w4_assert(
    $modal_via_hook instanceof stdClass
    && $GLOBALS['wpslug_w4_kses_calls'] > 0
    && isset($modal_via_hook->sections['changelog'])
    && strpos($modal_via_hook->sections['changelog'], '<script') === false
    && strpos($modal_via_hook->sections['changelog'], 'onclick=') === false
    && strpos($modal_via_hook->sections['changelog'], 'javascript:') === false
    && strpos($modal_via_hook->sections['changelog'], '<strong>PluginCore</strong>') !== false
    && $modal_via_hook->homepage === WPSlug_Updater::PLUGIN_HOME_URL
    && !isset($modal_via_hook->icons['svg']),
    'plugins_api hook sanitizes raw HTML sections via wp_kses_post() and normalizes metadata'
);

$GLOBALS['wpslug_w4_kses_calls'] = 0;
$modal_direct = $delegated_updater->plugin_info(
    false,
    'plugin_information',
    (object) array('slug' => 'wpslug')
);
w4_assert(
    $modal_direct instanceof stdClass
    && $GLOBALS['wpslug_w4_kses_calls'] > 0
    && strpos((string) ($modal_direct->sections['changelog'] ?? ''), '<script') === false,
    'direct plugin_info() call also sanitizes all sections via wp_kses_post()'
);

// 6. Local header fallback when checkout folder name differs from `wpslug` (e.g. `hostexecutor/`)
$tmp_base = sys_get_temp_dir() . '/wpslug-ci-checkout-' . getmypid();
$hostexec_dir = $tmp_base . '/hostexecutor';
if (!is_dir($hostexec_dir)) {
    mkdir($hostexec_dir, 0777, true);
}
file_put_contents(
    $hostexec_dir . '/wpslug.php',
    "<?php\n/*\nPlugin Name: 文派素格\nPlugin URI: https://wpcy.com/slug\nDescription: <b>本地兜底说明</b><script>bad()</script>\nVersion: 1.3.3\nAuthor: 文派开源\nRequires at least: 6.0\nTested up to: 7.2\nRequires PHP: 7.4\n*/\n"
);
file_put_contents(
    $hostexec_dir . '/readme.txt',
    "=== 文派素格 ===\nRequires at least: 6.0\nTested up to: 7.2\nRequires PHP: 7.4\nStable tag: 1.3.3\n"
);

$offline_transport = static function (string $url, array $args) {
    unset($url, $args);
    return new WP_Error('http_request_failed', 'Offline in CI');
};

// 6a. Basename is `hostexecutor/wpslug.php` (as on Forgejo CI)
$GLOBALS['wpslug_w4_filters'] = array();
$GLOBALS['wpslug_w4_site_transients'] = array();
$hostexec_updater = new WPSlug_Updater(
    'hostexecutor/wpslug.php',
    '1.3.3',
    array(
        'api_url'           => 'https://1.1.1.1/api/v1',
        'transport'         => $offline_transport,
        'local_plugin_file' => $hostexec_dir . '/wpslug.php',
    )
);
$fallback_a = $hostexec_updater->plugin_info(false, 'plugin_information', (object) array('slug' => 'wpslug'));
w4_assert(
    $fallback_a instanceof stdClass
    && $fallback_a->slug === 'wpslug'
    && $fallback_a->version === '1.3.3'
    && $fallback_a->name === '文派素格'
    && $fallback_a->requires === '6.0'
    && $fallback_a->tested === '7.2'
    && $fallback_a->requires_php === '7.4'
    && $fallback_a->homepage === 'https://wpcy.com/slug'
    && strpos((string) ($fallback_a->sections['description'] ?? ''), '<script') === false,
    'offline local header fallback succeeds when checkout folder is hostexecutor/ (basename hostexecutor/wpslug.php)'
);

// 6b. Basename is `wpslug/wpslug.php` while actual checkout dir on disk is `hostexecutor/`
$GLOBALS['wpslug_w4_filters'] = array();
$GLOBALS['wpslug_w4_site_transients'] = array();
$mismatched_updater = new WPSlug_Updater(
    'wpslug/wpslug.php',
    '1.3.3',
    array(
        'api_url'           => 'https://1.1.1.1/api/v1',
        'transport'         => $offline_transport,
        'local_plugin_file' => $hostexec_dir . '/wpslug.php',
    )
);
$fallback_b = apply_filters('plugins_api', false, 'plugin_information', (object) array('slug' => 'wpslug'));
w4_assert(
    $fallback_b instanceof stdClass
    && $fallback_b->slug === 'wpslug'
    && $fallback_b->version === '1.3.3'
    && $fallback_b->tested === '7.2'
    && $fallback_b->requires === '6.0'
    && $fallback_b->requires_php === '7.4'
    && strpos((string) ($fallback_b->sections['description'] ?? ''), '<script') === false,
    'offline local header fallback succeeds via plugins_api even when basename differs from checkout folder'
);

// Clean up temporary directory created by this test (only files we created)
@unlink($hostexec_dir . '/wpslug.php');
@unlink($hostexec_dir . '/readme.txt');
@rmdir($hostexec_dir);
@rmdir($tmp_base);

// 7. EcoServiceGuard wiring with canonical IDs only + Ability exposure
WPSlug_Eco_Services::reset_for_tests();
$GLOBALS['wpslug_w4_options'] = array();
$declared = WPSlug_Eco_Services::declared_service_ids();
$catalog_ids = \WenPai\PluginCore\Registry\EcosystemCatalog::ids();
$all_canonical = !empty($declared) && count(array_diff($declared, $catalog_ids)) === 0;
w4_assert(
    $all_canonical
    && $declared === array('wpbridge_updates', 'wpmind_ai_gateway'),
    'WPSlug_Eco_Services declares ONLY canonical IDs from EcosystemCatalog::ids()'
);

$guard = WPSlug_Eco_Services::guard();
w4_assert(
    $guard instanceof \WenPai\PluginCore\Ecosystem\EcoServiceGuard,
    'WPSlug_Eco_Services::guard() returns WenPai\\PluginCore\\Ecosystem\\EcoServiceGuard'
);
w4_assert(
    $guard->is_service_enabled('wpbridge_updates') === true
    && $guard->is_service_enabled('wpmind_ai_gateway') === true,
    'declared services default to enabled'
);
$tier0_err = $guard->set_service_enabled('wpbridge_updates', false);
w4_assert(
    is_wp_error($tier0_err) && $tier0_err->get_error_code() === 'wenpai_tier0_locked',
    'Tier 0 wpbridge_updates cannot be disabled'
);

// Disable wpmind_ai_gateway -> short-circuits WPSlug_Suite_Integration::is_wpmind_available()
$GLOBALS['wpslug_w4_wpmind_available'] = true;
$disable_res = $guard->set_service_enabled('wpmind_ai_gateway', false);
w4_assert(
    is_array($disable_res)
    && $disable_res['enabled'] === false
    && WPSlug_Eco_Services::is_enabled('wpmind_ai_gateway') === false
    && WPSlug_Suite_Integration::is_wpmind_available() === false,
    'disabling wpmind_ai_gateway short-circuits WPSlug_Suite_Integration::is_wpmind_available()'
);

// Re-enable wpmind_ai_gateway cleanly
$guard->set_service_enabled('wpmind_ai_gateway', true);
w4_assert(
    WPSlug_Eco_Services::is_enabled('wpmind_ai_gateway') === true
    && WPSlug_Suite_Integration::is_wpmind_available() === true,
    're-enabling wpmind_ai_gateway restores WPMind availability'
);

// 8. wpslug/status Ability exposes read-only eco_services + updater_via_plugincore with zero DB writes
$GLOBALS['wpslug_w4_options']['wpslug_options'] = array(
    'enable_conversion' => true,
    'conversion_mode'   => 'pinyin',
    'google_api_key'    => 'SUPER_SECRET_SHOULD_NOT_APPEAR',
);
$GLOBALS['wpslug_w4_db_writes'] = 0;
$status = WPSlug_Abilities::execute_status();
$status_json = (string) json_encode($status);
w4_assert(
    is_array($status)
    && isset($status['eco_services']) && is_array($status['eco_services'])
    && ($status['eco_services']['via_plugincore'] ?? false) === true
    && ($status['eco_services']['declared_ids'] ?? array()) === array('wpbridge_updates', 'wpmind_ai_gateway')
    && ($status['eco_services']['services']['wpbridge_updates']['enabled'] ?? false) === true
    && ($status['eco_services']['services']['wpbridge_updates']['tier'] ?? -1) === 0
    && ($status['eco_services']['services']['wpmind_ai_gateway']['enabled'] ?? false) === true
    && ($status['updater_via_plugincore'] ?? false) === true,
    'wpslug/status Ability exposes read-only eco_services and updater_via_plugincore=true'
);
w4_assert(
    $GLOBALS['wpslug_w4_db_writes'] === 0
    && strpos($status_json, 'SUPER_SECRET_SHOULD_NOT_APPEAR') === false,
    'wpslug/status performs zero DB writes and leaks zero secrets'
);

if ($failed > 0) {
    fwrite(STDERR, "\nFAILED: {$failed} assertion(s) failed, {$passed} passed.\n");
    exit(1);
}

echo "\nPASS: All {$passed} Wave 4D PluginCore assertions passed.\n";
exit(0);
