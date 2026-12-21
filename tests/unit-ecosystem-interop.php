<?php
/**
 * Standalone offline unit tests for WPSlug ecosystem interop and header alignment.
 *
 * Run: php tests/unit-ecosystem-interop.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$failures = 0;

function wpslug_test_assert(bool $cond, string $label): void
{
    global $failures;
    if ($cond) {
        echo "[PASS] {$label}\n";
    } else {
        echo "[FAIL] {$label}\n";
        $failures++;
    }
}

// 1. Verify header metadata alignment between wpslug.php and readme.txt.
$main_src = (string) file_get_contents($root . '/wpslug.php');
$readme_src = (string) file_get_contents($root . '/readme.txt');

preg_match('/^Tested up to:\s*([^\r\n]+)/m', $main_src, $m_tested);
preg_match('/^Tested up to:\s*([^\r\n]+)/m', $readme_src, $r_tested);
preg_match('/^Requires PHP:\s*([^\r\n]+)/m', $main_src, $m_php);
preg_match('/^Requires PHP:\s*([^\r\n]+)/m', $readme_src, $r_php);

wpslug_test_assert(
    isset($m_tested[1], $r_tested[1]) && trim($m_tested[1]) === '7.2' && trim($r_tested[1]) === '7.2',
    'wpslug.php and readme.txt both declare Tested up to: 7.2'
);
wpslug_test_assert(
    isset($m_php[1], $r_php[1]) && trim($m_php[1]) === trim($r_php[1]) && trim($m_php[1]) === '7.4',
    'wpslug.php and readme.txt declare identical Requires PHP: 7.4'
);
wpslug_test_assert(
    strpos($main_src, 'Plugin Name: WPSlug') !== false
        && strpos($main_src, 'Update URI: https://updates.wenpai.net') !== false,
    'Plugin Name and Update URI invariants preserved'
);

// 2. Syntax check modified/added PHP files via php -l.
foreach (['wpslug.php', 'includes/class-wpslug-settings.php', 'tests/unit-ecosystem-interop.php'] as $rel) {
    $out = [];
    $code = 0;
    exec('php -l ' . escapeshellarg($root . '/' . $rel) . ' 2>&1', $out, $code);
    wpslug_test_assert($code === 0, "php -l clean for {$rel}");
}

// 3. Offline runtime test for wpmind_ecosystem_integrations filter callback.
define('ABSPATH', $root . '/');
$GLOBALS['wpslug_test_filters'] = [];
$GLOBALS['wpslug_test_options'] = [];

function plugin_dir_path(string $file): string { return rtrim(dirname($file), '/\\') . '/'; }
function plugin_dir_url(string $file): string { return 'https://example.test/wp-content/plugins/wpslug/'; }
function plugin_basename(string $file): string { return 'wpslug/wpslug.php'; }
function add_action(string $tag, $cb, int $prio = 10, int $args = 1): bool { return true; }
function add_filter(string $tag, $cb, int $prio = 10, int $args = 1): bool {
    $GLOBALS['wpslug_test_filters'][$tag][] = $cb;
    return true;
}
function apply_filters(string $tag, $value, ...$args) {
    foreach ($GLOBALS['wpslug_test_filters'][$tag] ?? [] as $cb) {
        $value = $cb($value, ...$args);
    }
    return $value;
}
function register_activation_hook(string $file, $cb): void {}
function register_deactivation_hook(string $file, $cb): void {}
function register_uninstall_hook(string $file, $cb): void {}
function is_admin(): bool { return false; }
function admin_url(string $path = ''): string { return 'https://example.test/wp-admin/' . ltrim($path, '/'); }
function __(string $text, string $domain = 'default'): string { return $text; }
function get_option(string $key, $default = false) {
    return array_key_exists($key, $GLOBALS['wpslug_test_options']) ? $GLOBALS['wpslug_test_options'][$key] : $default;
}
function wp_parse_args($args, array $defaults = []): array {
    return array_merge($defaults, is_array($args) ? $args : []);
}

require_once $root . '/includes/class-wpslug-settings.php';
require_once $root . '/wpslug.php';

$plugin = WPSlug::getInstance();

// Case A: AI mode + WPMind translation enabled.
$GLOBALS['wpslug_test_options']['wpslug_options'] = [
    'conversion_mode'     => 'semantic_pinyin',
    'translation_service' => 'wpmind',
    'post_type_modes'     => [],
];
$res = $plugin->filterWpmindEcosystemIntegrations(
    [['slug' => 'other', 'name' => 'Other', 'active' => true]],
    ['wpslug' => ['requests' => 12, 'tokens' => 3400]]
);
wpslug_test_assert(count($res) === 2, 'appends wpslug integration entry when AI mode enabled');
$entry = $res[1] ?? [];
wpslug_test_assert(($entry['slug'] ?? '') === 'wpslug' && !empty($entry['active']), 'entry has slug=wpslug and active=true');
wpslug_test_assert(
    strpos((string) ($entry['feature'] ?? ''), '语义拼音') !== false
        && strpos((string) ($entry['feature'] ?? ''), 'AI 翻译') !== false,
    'entry feature includes both 语义拼音 and AI 翻译'
);
wpslug_test_assert(
    ($entry['version'] ?? '') === WPSLUG_VERSION
        && (int) ($entry['requests'] ?? 0) === 12
        && (int) ($entry['tokens'] ?? 0) === 3400,
    'entry propagates version, requests, and tokens'
);

// Case B: Existing wpslug entry is replaced cleanly without duplication.
$dedup = $plugin->filterWpmindEcosystemIntegrations(
    [['slug' => 'wpslug', 'name' => 'Stale', 'active' => true]],
    ['wpslug' => ['requests' => 3, 'tokens' => 90]]
);
wpslug_test_assert(count($dedup) === 1 && ($dedup[0]['requests'] ?? 0) === 3, 'replaces existing wpslug entry without duplication');

// Case C: Pure local pinyin mode with 0 requests omits wpslug and drops stale 0-request entry.
$GLOBALS['wpslug_test_options']['wpslug_options'] = [
    'conversion_mode'     => 'pinyin',
    'translation_service' => 'none',
    'post_type_modes'     => [],
];
$inactive = $plugin->filterWpmindEcosystemIntegrations(
    [['slug' => 'wpslug', 'name' => 'Stale', 'requests' => 0, 'active' => true]],
    []
);
wpslug_test_assert(count($inactive) === 0, 'drops stale 0-request wpslug entry when AI features are disabled');

if ($failures > 0) {
    fwrite(STDERR, "FAILED: {$failures} assertion(s)\n");
    exit(1);
}
echo "ALL_TESTS_PASSED\n";
