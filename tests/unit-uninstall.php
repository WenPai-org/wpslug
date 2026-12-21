<?php
/**
 * Offline unit tests for WPSlug root uninstall.php and packaging contract.
 *
 * Verifies:
 * 1. Direct execution without WP_UNINSTALL_PLUGIN exits immediately with zero mutations.
 * 2. Single-site uninstall removes all WPSlug options, explicit/dynamic transients,
 *    and wpslug_* cron hooks while preserving adjacent wpslugger_* namespaces.
 * 3. Multisite uninstall iterates every site with balanced switch/restore_current_blog()
 *    and cleans network sitemeta transients/options without touching adjacent namespaces.
 * 4. Packaging allowlist in scripts/build-candidate.py includes root uninstall.php.
 *
 * Run standalone: php tests/unit-uninstall.php
 * Or via suite:   php tests/php/run.php
 *
 * @package WPSlug
 */

declare(strict_types=1);

$wpslug_uninstall_root = dirname(__DIR__);
$wpslug_uninstall_standalone = !function_exists('check');
$wpslug_uninstall_count = 0;

$wpslug_uninstall_assert = static function (bool $cond, string $message) use (&$wpslug_uninstall_count): void {
    $wpslug_uninstall_count++;
    if (function_exists('check')) {
        check($cond, $message);
        return;
    }
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "ok {$wpslug_uninstall_count} - {$message}\n";
};

/**
 * Execute root uninstall.php inside a clean PHP subprocess with controlled WP stubs.
 *
 * @param string $root       Plugin root directory.
 * @param bool   $define_key Whether to define WP_UNINSTALL_PLUGIN.
 * @param bool   $multisite  Whether to simulate a multisite network (blogs 1, 2, 3).
 * @return array<string, mixed>
 */
$wpslug_run_uninstall_case = static function (string $root, bool $define_key, bool $multisite): array {
    $uninstall_path = $root . '/uninstall.php';
    $runner_code = <<<'PHP'
$cfg = json_decode((string) stream_get_contents(STDIN), true);
$multisite = !empty($cfg['multisite']);
if (!empty($cfg['define_key'])) {
    define('WP_UNINSTALL_PLUGIN', 'wpslug/wpslug.php');
}

$blog_seed = static function (): array {
    return [
        'options' => [
            'wpslug_options'             => ['enable_conversion' => true, 'conversion_mode' => 'pinyin'],
            'wpslug_conversion_stats'    => ['total_conversions' => 12],
            'wpslug_error_log'           => [['message' => 'sample']],
            'wpslug_cache'               => ['legacy' => 1],
            'wpslug_activation_redirect' => true,
            'wpslugger_round3_marker'    => 'keep-adjacent',
            'active_plugins'             => ['wpslug/wpslug.php'],
        ],
        'transients' => [
            'wpslug_admin_tab'                     => 'seo',
            'wpslug_wpmind_quota_notice'           => ['code' => 'wpmind_budget_exceeded'],
            'wpslug_wpmind_0123456789abcdef012345' => 'hello-world',
            'wpslugger_keep_transient'             => 'keep-me',
        ],
        'db_options' => [
            '_transient_wpslug_admin_tab'                             => 'seo',
            '_transient_timeout_wpslug_admin_tab'                     => 1800000000,
            '_transient_wpslug_wpmind_quota_notice'                   => 'a:1:{}',
            '_transient_timeout_wpslug_wpmind_quota_notice'           => 1800000000,
            '_transient_wpslug_wpmind_0123456789abcdef012345'         => 'hello-world',
            '_transient_timeout_wpslug_wpmind_0123456789abcdef012345' => 1800000000,
            '_transient_timeout_wpslug_orphan_expired'                => 1700000000,
            '_transient_wpslugger_keep_transient'                     => 'keep-me',
            '_transient_timeout_wpslugger_keep_transient'             => 1800000000,
            'wpslugger_round3_marker'                                 => 'keep-adjacent',
        ],
        'cron' => [
            1800000100 => [
                'wpslug_cleanup_cache' => ['k1' => ['schedule' => 'daily', 'args' => []]],
                'wpslug_dynamic_job'   => ['k2' => ['schedule' => 'hourly', 'args' => []]],
                'wpslugger_keep_cron'  => ['k3' => ['schedule' => 'daily', 'args' => []]],
                'wp_version_check'     => ['k4' => ['schedule' => 'twicedaily', 'args' => []]],
            ],
        ],
    ];
};

$GLOBALS['__ut_state'] = [
    'multisite'    => $multisite,
    'current_blog' => 1,
    'switch_stack' => [],
    'blogs'        => $multisite ? [1 => $blog_seed(), 2 => $blog_seed(), 3 => $blog_seed()] : [1 => $blog_seed()],
    'sitemeta'     => [
        'wpslug_options'                            => ['network' => true],
        'wpslug_cache'                              => 'net-cache',
        '_site_transient_wpslug_admin_tab'          => 'simple',
        '_site_transient_wpslug_update_check'       => 'cached',
        '_site_transient_timeout_wpslug_update_check' => 1800000000,
        'wpslugger_network_marker'                  => 'keep-network',
        '_site_transient_wpslugger_net'             => 'keep-net-transient',
    ],
    'calls'        => [
        'delete_option'           => 0,
        'delete_transient'        => 0,
        'delete_site_option'      => 0,
        'delete_site_transient'   => 0,
        'wp_clear_scheduled_hook' => 0,
        'wpdb_query'              => 0,
    ],
    'completed'    => false,
];

function is_multisite(): bool { return (bool) $GLOBALS['__ut_state']['multisite']; }
function get_sites(array $args = []): array { unset($args); return array_keys($GLOBALS['__ut_state']['blogs']); }
function get_current_blog_id(): int { return (int) $GLOBALS['__ut_state']['current_blog']; }
function switch_to_blog(int $new_blog_id): bool {
    $GLOBALS['__ut_state']['switch_stack'][] = $GLOBALS['__ut_state']['current_blog'];
    $GLOBALS['__ut_state']['current_blog'] = $new_blog_id;
    return true;
}
function restore_current_blog(): bool {
    if (empty($GLOBALS['__ut_state']['switch_stack'])) {
        return false;
    }
    $GLOBALS['__ut_state']['current_blog'] = (int) array_pop($GLOBALS['__ut_state']['switch_stack']);
    return true;
}
function delete_option(string $name): bool {
    $GLOBALS['__ut_state']['calls']['delete_option']++;
    $b = $GLOBALS['__ut_state']['current_blog'];
    unset($GLOBALS['__ut_state']['blogs'][$b]['options'][$name], $GLOBALS['__ut_state']['blogs'][$b]['db_options'][$name]);
    return true;
}
function delete_transient(string $name): bool {
    $GLOBALS['__ut_state']['calls']['delete_transient']++;
    $b = $GLOBALS['__ut_state']['current_blog'];
    unset(
        $GLOBALS['__ut_state']['blogs'][$b]['transients'][$name],
        $GLOBALS['__ut_state']['blogs'][$b]['db_options']['_transient_' . $name],
        $GLOBALS['__ut_state']['blogs'][$b]['db_options']['_transient_timeout_' . $name]
    );
    return true;
}
function delete_site_option(string $name): bool {
    $GLOBALS['__ut_state']['calls']['delete_site_option']++;
    unset($GLOBALS['__ut_state']['sitemeta'][$name]);
    return true;
}
function delete_site_transient(string $name): bool {
    $GLOBALS['__ut_state']['calls']['delete_site_transient']++;
    unset(
        $GLOBALS['__ut_state']['sitemeta']['_site_transient_' . $name],
        $GLOBALS['__ut_state']['sitemeta']['_site_transient_timeout_' . $name]
    );
    return true;
}
function _get_cron_array(): array {
    $b = $GLOBALS['__ut_state']['current_blog'];
    return $GLOBALS['__ut_state']['blogs'][$b]['cron'];
}
function wp_clear_scheduled_hook(string $hook): int {
    $GLOBALS['__ut_state']['calls']['wp_clear_scheduled_hook']++;
    $b = $GLOBALS['__ut_state']['current_blog'];
    $cleared = 0;
    foreach ($GLOBALS['__ut_state']['blogs'][$b]['cron'] as $ts => &$hooks) {
        if (isset($hooks[$hook])) {
            unset($hooks[$hook]);
            $cleared++;
        }
    }
    return $cleared;
}

class WPSlug_Uninstall_Mock_WPDB {
    public string $options = 'wp_options';
    public string $sitemeta = 'wp_sitemeta';

    public function esc_like(string $text): string {
        return addcslashes($text, '_%\\');
    }

    public function prepare(string $query, ...$args): array {
        return ['sql' => $query, 'args' => $args];
    }

    private static function like_to_regex(string $pattern): string {
        $out = '^';
        $len = strlen($pattern);
        for ($i = 0; $i < $len; $i++) {
            $ch = $pattern[$i];
            if ($ch === '\\' && $i + 1 < $len) {
                $out .= preg_quote($pattern[++$i], '/');
            } elseif ($ch === '%') {
                $out .= '.*';
            } elseif ($ch === '_') {
                $out .= '.';
            } else {
                $out .= preg_quote($ch, '/');
            }
        }
        return '/' . $out . '$/s';
    }

    public function get_col($prepared): array {
        $b = $GLOBALS['__ut_state']['current_blog'];
        $regex = self::like_to_regex((string) ($prepared['args'][0] ?? ''));
        $matched = [];
        foreach (array_keys($GLOBALS['__ut_state']['blogs'][$b]['db_options']) as $k) {
            if (preg_match($regex, (string) $k)) {
                $matched[] = (string) $k;
            }
        }
        return $matched;
    }

    public function query($prepared): int {
        $GLOBALS['__ut_state']['calls']['wpdb_query']++;
        $sql = (string) ($prepared['sql'] ?? '');
        $args = (array) ($prepared['args'] ?? []);
        $regexes = array_map([self::class, 'like_to_regex'], $args);
        $deleted = 0;

        if (strpos($sql, $this->sitemeta) !== false) {
            foreach (array_keys($GLOBALS['__ut_state']['sitemeta']) as $k) {
                foreach ($regexes as $rx) {
                    if (preg_match($rx, (string) $k)) {
                        unset($GLOBALS['__ut_state']['sitemeta'][$k]);
                        $deleted++;
                        break;
                    }
                }
            }
            return $deleted;
        }

        $b = $GLOBALS['__ut_state']['current_blog'];
        foreach (array_keys($GLOBALS['__ut_state']['blogs'][$b]['db_options']) as $k) {
            foreach ($regexes as $rx) {
                if (preg_match($rx, (string) $k)) {
                    unset($GLOBALS['__ut_state']['blogs'][$b]['db_options'][$k]);
                    $deleted++;
                    break;
                }
            }
        }
        return $deleted;
    }
}

$GLOBALS['wpdb'] = new WPSlug_Uninstall_Mock_WPDB();

register_shutdown_function(static function (): void {
    echo json_encode($GLOBALS['__ut_state']);
});

require $cfg['uninstall_path'];
$GLOBALS['__ut_state']['completed'] = true;
PHP;

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open([PHP_BINARY, '-r', $runner_code], $descriptors, $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException('Failed to spawn PHP subprocess for uninstall test');
    }

    fwrite($pipes[0], (string) json_encode([
        'uninstall_path' => $uninstall_path,
        'define_key'     => $define_key,
        'multisite'      => $multisite,
    ]));
    fclose($pipes[0]);

    $stdout = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exit_code = proc_close($proc);

    $decoded = json_decode($stdout, true);
    if (!is_array($decoded)) {
        throw new RuntimeException("Invalid JSON from uninstall subprocess (exit={$exit_code}, stderr={$stderr}): {$stdout}");
    }
    $decoded['exit_code'] = $exit_code;
    $decoded['stderr'] = $stderr;
    return $decoded;
};

// 1. Static & packaging contract checks.
$wpslug_uninstall_file = $wpslug_uninstall_root . '/uninstall.php';
$wpslug_uninstall_assert(is_file($wpslug_uninstall_file), 'root uninstall.php exists');
$wpslug_uninstall_lines = count(file($wpslug_uninstall_file) ?: []);
$wpslug_uninstall_assert($wpslug_uninstall_lines <= 500, "uninstall.php <= 500 lines ({$wpslug_uninstall_lines}L)");

$wpslug_uninstall_src = (string) file_get_contents($wpslug_uninstall_file);
$wpslug_uninstall_assert(
    strpos($wpslug_uninstall_src, "if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) )") !== false,
    'uninstall.php enforces strict WP_UNINSTALL_PLUGIN guard'
);
$wpslug_uninstall_assert(
    stripos($wpslug_uninstall_src, 'DROP TABLE') === false && !preg_match('/\beval\s*\(/', $wpslug_uninstall_src),
    'uninstall.php drops no tables and uses no eval()'
);

$wpslug_pack_src = (string) file_get_contents($wpslug_uninstall_root . '/scripts/build-candidate.py');
$wpslug_uninstall_assert(
    strpos($wpslug_pack_src, '"uninstall.php"') !== false,
    'scripts/build-candidate.py includes uninstall.php in runtime allowlist'
);

// 2. Guard check: when WP_UNINSTALL_PLUGIN is NOT defined, uninstall.php exits without running cleanup.
$wpslug_guarded = $wpslug_run_uninstall_case($wpslug_uninstall_root, false, false);
$wpslug_uninstall_assert($wpslug_guarded['completed'] === false, 'exits early when WP_UNINSTALL_PLUGIN is undefined');
$wpslug_uninstall_assert(
    array_sum($wpslug_guarded['calls']) === 0,
    'performs zero option/transient/cron/DB mutations when WP_UNINSTALL_PLUGIN is undefined'
);
$wpslug_uninstall_assert(
    isset($wpslug_guarded['blogs'][1]['options']['wpslug_options'], $wpslug_guarded['blogs'][1]['transients']['wpslug_admin_tab']),
    'retains all options and transients when WP_UNINSTALL_PLUGIN is undefined'
);

// 3. Single-site cleanup: removes all WPSlug options, transients, and cron hooks while keeping neighbors.
$wpslug_single = $wpslug_run_uninstall_case($wpslug_uninstall_root, true, false);
$wpslug_uninstall_assert($wpslug_single['completed'] === true && $wpslug_single['exit_code'] === 0, 'completes single-site uninstall cleanly');
$wpslug_b1 = $wpslug_single['blogs'][1];
foreach (['wpslug_options', 'wpslug_conversion_stats', 'wpslug_error_log', 'wpslug_cache', 'wpslug_activation_redirect'] as $wpslug_opt) {
    $wpslug_uninstall_assert(!array_key_exists($wpslug_opt, $wpslug_b1['options']), "single-site deletes option {$wpslug_opt}");
}
$wpslug_uninstall_assert(
    ($wpslug_b1['options']['wpslugger_round3_marker'] ?? '') === 'keep-adjacent'
    && ($wpslug_b1['options']['active_plugins'] ?? []) === ['wpslug/wpslug.php'],
    'single-site preserves adjacent wpslugger_* and core options'
);
$wpslug_uninstall_assert(
    $wpslug_b1['transients'] === ['wpslugger_keep_transient' => 'keep-me'],
    'single-site deletes explicit and dynamic WPMind transients while keeping wpslugger_* transient'
);
$wpslug_remaining_db_keys = array_keys($wpslug_b1['db_options']);
sort($wpslug_remaining_db_keys);
$wpslug_uninstall_assert(
    $wpslug_remaining_db_keys === ['_transient_timeout_wpslugger_keep_transient', '_transient_wpslugger_keep_transient', 'wpslugger_round3_marker'],
    'single-site sweeps orphaned _transient_timeout_wpslug_* rows without touching wpslugger_* DB rows'
);
$wpslug_remaining_cron = array_keys($wpslug_b1['cron'][1800000100]);
sort($wpslug_remaining_cron);
$wpslug_uninstall_assert(
    $wpslug_remaining_cron === ['wp_version_check', 'wpslugger_keep_cron'],
    'single-site clears all wpslug_* scheduled cron hooks while preserving non-wpslug cron hooks'
);

// 4. Multisite cleanup: cleans all sites + network sitemeta and restores original blog & switch stack.
$wpslug_multi = $wpslug_run_uninstall_case($wpslug_uninstall_root, true, true);
$wpslug_uninstall_assert($wpslug_multi['completed'] === true && $wpslug_multi['exit_code'] === 0, 'completes multisite uninstall cleanly');
$wpslug_uninstall_assert(
    $wpslug_multi['current_blog'] === 1 && $wpslug_multi['switch_stack'] === [],
    'multisite restores original blog ID and leaves switch stack empty'
);
foreach ([1, 2, 3] as $wpslug_blog_id) {
    $wpslug_blog = $wpslug_multi['blogs'][$wpslug_blog_id];
    $wpslug_uninstall_assert(
        !isset($wpslug_blog['options']['wpslug_options'], $wpslug_blog['options']['wpslug_cache'])
        && ($wpslug_blog['options']['wpslugger_round3_marker'] ?? '') === 'keep-adjacent'
        && $wpslug_blog['transients'] === ['wpslugger_keep_transient' => 'keep-me']
        && !isset($wpslug_blog['cron'][1800000100]['wpslug_cleanup_cache'], $wpslug_blog['cron'][1800000100]['wpslug_dynamic_job']),
        "multisite cleans options, transients, and cron on blog {$wpslug_blog_id}"
    );
}
$wpslug_remaining_sitemeta = array_keys($wpslug_multi['sitemeta']);
sort($wpslug_remaining_sitemeta);
$wpslug_uninstall_assert(
    $wpslug_remaining_sitemeta === ['_site_transient_wpslugger_net', 'wpslugger_network_marker'],
    'multisite cleans network wpslug_* options and site transients while preserving wpslugger_* network keys'
);

if ($wpslug_uninstall_standalone) {
    echo "PASS: {$wpslug_uninstall_count} assertions in unit-uninstall.php\n";
}
