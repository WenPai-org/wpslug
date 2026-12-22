<?php
/**
 * Offline unit tests for WPSlug first-party Text Domain integrity and languages/wpslug.pot.
 *
 * Verifies:
 * 1. Brand and release metadata stay locked (Plugin Name: 文派素格, Version: 1.3.3,
 *    Requires PHP: 7.4, Text Domain: wpslug, Domain Path: /languages, Update URI).
 * 2. includes/core/trait-wpslug-core-post-hooks.php passes 'wpslug' to __('Auto Draft', 'wpslug')
 *    without MissingArgDomain suppressions, and every first-party PHP gettext call passes 'wpslug'.
 * 3. languages/wpslug.pot header aligns with Project-Id-Version: 文派素格 1.3.3, canonical
 *    wpslug bug-report slug, X-Domain: wpslug, >= 430 extracted entries, and includes Auto Draft.
 *
 * Run standalone: php tests/unit-i18n-pot.php
 * Or via suite:   php tests/php/run.php
 *
 * @package WPSlug
 */

declare(strict_types=1);

$wpslug_i18n_root = dirname(__DIR__);
$wpslug_i18n_standalone = !function_exists('check');
$wpslug_i18n_count = 0;

$wpslug_i18n_assert = static function (bool $cond, string $message) use (&$wpslug_i18n_count): void {
    $wpslug_i18n_count++;
    if (function_exists('check')) {
        check($cond, $message);
        return;
    }
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "ok {$wpslug_i18n_count} - {$message}\n";
};

// 1. Metadata and brand invariants.
$wpslug_main_src = (string) file_get_contents($wpslug_i18n_root . '/wpslug.php');
$wpslug_readme_src = (string) file_get_contents($wpslug_i18n_root . '/readme.txt');

$wpslug_i18n_assert(
    (bool) preg_match('/^Plugin Name:\s*文派素格\s*$/mu', $wpslug_main_src),
    'wpslug.php header keeps canonical brand name 文派素格'
);
$wpslug_i18n_assert(
    (bool) preg_match('/^Version:\s*1\.3\.3\s*$/m', $wpslug_main_src)
        && false !== strpos($wpslug_main_src, 'define("WPSLUG_VERSION", "1.3.3");')
        && (bool) preg_match('/^Stable tag:\s*1\.3\.3\s*$/m', $wpslug_readme_src),
    'wpslug.php header, WPSLUG_VERSION constant, and readme.txt Stable tag align at 1.3.3'
);
$wpslug_i18n_assert(
    (bool) preg_match('/^Requires PHP:\s*7\.4\s*$/m', $wpslug_main_src)
        && (bool) preg_match('/^Text Domain:\s*wpslug\s*$/m', $wpslug_main_src)
        && (bool) preg_match('/^Domain Path:\s*\/languages\s*$/m', $wpslug_main_src)
        && (bool) preg_match('/^Update URI:\s*https:\/\/updates\.wenpai\.net\s*$/m', $wpslug_main_src),
    'wpslug.php keeps Requires PHP 7.4, Text Domain wpslug, Domain Path /languages, and Update URI'
);

// 2. Specific fix in trait-wpslug-core-post-hooks.php + repo-wide token_get_all() gettext domain audit.
$wpslug_post_hooks_path = $wpslug_i18n_root . '/includes/core/trait-wpslug-core-post-hooks.php';
$wpslug_post_hooks_src = (string) file_get_contents($wpslug_post_hooks_path);

$wpslug_i18n_assert(
    (bool) preg_match("/__\\(\\s*'Auto Draft'\\s*,\\s*'wpslug'\\s*\\)/", $wpslug_post_hooks_src),
    'trait-wpslug-core-post-hooks.php passes wpslug text domain to Auto Draft __() call'
);
$wpslug_i18n_assert(
    false === strpos($wpslug_post_hooks_src, 'MissingArgDomain'),
    'trait-wpslug-core-post-hooks.php has no MissingArgDomain phpcs suppression'
);

$wpslug_gettext_domain_arg = [
    '__'         => 2,
    '_e'         => 2,
    '_c'         => 2,
    'esc_html__' => 2,
    'esc_html_e' => 2,
    'esc_attr__' => 2,
    'esc_attr_e' => 2,
    'translate'  => 2,
    '_x'         => 3,
    '_ex'        => 3,
    'esc_html_x' => 3,
    'esc_attr_x' => 3,
    '_n'         => 4,
    '_nx'        => 5,
    '_n_noop'    => 3,
    '_nx_noop'   => 4,
];

$wpslug_gettext_total = 0;
$wpslug_gettext_issues = [];
$wpslug_it = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($wpslug_i18n_root, FilesystemIterator::SKIP_DOTS)
);

foreach ($wpslug_it as $wpslug_file) {
    if (!$wpslug_file->isFile() || $wpslug_file->getExtension() !== 'php') {
        continue;
    }
    $wpslug_rel = ltrim(str_replace('\\', '/', substr($wpslug_file->getPathname(), strlen($wpslug_i18n_root))), '/');
    if (preg_match('#^(tests|vendor|node_modules|prototypes|lib|dist|\.git|\.forgejo)/#', $wpslug_rel)) {
        continue;
    }

    $wpslug_tokens = token_get_all((string) file_get_contents($wpslug_file->getPathname()));
    $wpslug_tok_count = count($wpslug_tokens);

    for ($i = 0; $i < $wpslug_tok_count; $i++) {
        if (!is_array($wpslug_tokens[$i]) || $wpslug_tokens[$i][0] !== T_STRING) {
            continue;
        }
        $wpslug_fn = $wpslug_tokens[$i][1];
        if (!isset($wpslug_gettext_domain_arg[$wpslug_fn])) {
            continue;
        }

        $prev = $i - 1;
        while ($prev >= 0 && is_array($wpslug_tokens[$prev]) && in_array($wpslug_tokens[$prev][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            $prev--;
        }
        if ($prev >= 0 && is_array($wpslug_tokens[$prev]) && in_array($wpslug_tokens[$prev][0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
            continue;
        }

        $open = $i + 1;
        while ($open < $wpslug_tok_count && is_array($wpslug_tokens[$open]) && in_array($wpslug_tokens[$open][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            $open++;
        }
        if ($open >= $wpslug_tok_count || $wpslug_tokens[$open] !== '(') {
            continue;
        }

        $wpslug_gettext_total++;
        $depth = 1;
        $args = [[]];
        for ($k = $open + 1; $k < $wpslug_tok_count && $depth > 0; $k++) {
            $tk = $wpslug_tokens[$k];
            if ($tk === '(' || $tk === '[' || $tk === '{') {
                $depth++;
                $args[count($args) - 1][] = $tk;
            } elseif ($tk === ')' || $tk === ']' || $tk === '}') {
                $depth--;
                if ($depth > 0) {
                    $args[count($args) - 1][] = $tk;
                }
            } elseif ($tk === ',' && $depth === 1) {
                $args[] = [];
            } else {
                $args[count($args) - 1][] = $tk;
            }
        }

        if (count($args) > 1) {
            $last = end($args);
            $has_code = false;
            foreach ($last as $lt) {
                if (!is_array($lt) || !in_array($lt[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    $has_code = true;
                    break;
                }
            }
            if (!$has_code) {
                array_pop($args);
            }
        }
        if (count($args) === 1 && empty($args[0])) {
            $args = [];
        }

        $domain_pos = $wpslug_gettext_domain_arg[$wpslug_fn];
        if (count($args) < $domain_pos) {
            $wpslug_gettext_issues[] = "{$wpslug_rel}:{$wpslug_tokens[$i][2]} {$wpslug_fn}() missing text domain";
            continue;
        }

        $domain_expr = '';
        foreach ($args[$domain_pos - 1] as $dt) {
            if (is_array($dt) && in_array($dt[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $domain_expr .= is_array($dt) ? $dt[1] : $dt;
        }
        if ($domain_expr !== "'wpslug'" && $domain_expr !== '"wpslug"') {
            $wpslug_gettext_issues[] = "{$wpslug_rel}:{$wpslug_tokens[$i][2]} {$wpslug_fn}() unexpected domain {$domain_expr}";
        }
    }
}

$wpslug_i18n_assert(
    $wpslug_gettext_total >= 525,
    "scans all first-party PHP gettext calls (found {$wpslug_gettext_total})"
);
$wpslug_i18n_assert(
    $wpslug_gettext_issues === [],
    'zero first-party gettext calls omit or mismatch the wpslug text domain'
        . ($wpslug_gettext_issues === [] ? '' : ': ' . implode('; ', $wpslug_gettext_issues))
);

// 3. languages/wpslug.pot freshness and header contract.
$wpslug_pot_path = $wpslug_i18n_root . '/languages/wpslug.pot';
$wpslug_i18n_assert(is_file($wpslug_pot_path), 'languages/wpslug.pot exists');
$wpslug_pot_src = is_file($wpslug_pot_path) ? (string) file_get_contents($wpslug_pot_path) : '';

$wpslug_i18n_assert(
    false !== strpos($wpslug_pot_src, '"Project-Id-Version: 文派素格 1.3.3\n"'),
    'languages/wpslug.pot Project-Id-Version matches 文派素格 1.3.3'
);
$wpslug_i18n_assert(
    false !== strpos($wpslug_pot_src, '"X-Domain: wpslug\n"')
        && false !== strpos($wpslug_pot_src, '"Report-Msgid-Bugs-To: https://wordpress.org/support/plugin/wpslug\n"'),
    'languages/wpslug.pot declares X-Domain wpslug and canonical wpslug bug-report URL'
);
$wpslug_i18n_assert(
    false !== strpos($wpslug_pot_src, 'msgid "文派素格"')
        && false !== strpos($wpslug_pot_src, '#: includes/core/trait-wpslug-core-post-hooks.php:')
        && false !== strpos($wpslug_pot_src, 'msgid "Auto Draft"'),
    'languages/wpslug.pot extracts 文派素格 and Auto Draft from trait-wpslug-core-post-hooks.php'
);

$wpslug_pot_blocks = preg_split('/\R{2,}/', trim($wpslug_pot_src)) ?: [];
$wpslug_pot_entries = 0;
foreach ($wpslug_pot_blocks as $idx => $block) {
    if ($idx === 0) {
        continue;
    }
    if (preg_match('/^msgid\s+"/m', $block)) {
        $wpslug_pot_entries++;
    }
}
$wpslug_i18n_assert(
    $wpslug_pot_entries >= 430,
    "languages/wpslug.pot contains full extracted catalog (>= 430 entries, actual: {$wpslug_pot_entries})"
);
$wpslug_i18n_assert(
    !preg_match('/^#:\s+lib\//m', $wpslug_pot_src),
    'languages/wpslug.pot excludes vendored lib/ strings'
);

if ($wpslug_i18n_standalone) {
    echo "PASS: {$wpslug_i18n_count} assertions in unit-i18n-pot.php\n";
}
