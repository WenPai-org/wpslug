<?php
/**
 * Wave 38 M-166 modularity verification for WPSlug_Core:
 * - php -l syntax check on class-wpslug-core.php and all includes/core/ traits
 * - line limits (facade <= 150L, traits <= 350L, zero non-vendor >550L under includes/)
 * - ABSPATH guard and zero eval()
 * - ReflectionClass verification of traits, properties, methods, and visibilities
 *
 * @package WPSlug
 */

declare(strict_types=1);

$root = dirname(__DIR__);

if (!defined('ABSPATH')) {
    define('ABSPATH', $root . '/');
}

$failures = [];

$check = static function (bool $cond, string $label) use (&$failures): void {
    if ($cond) {
        echo "ok  {$label}\n";
    } else {
        echo "FAIL {$label}\n";
        $failures[] = $label;
    }
};

$files = [
    'includes/class-wpslug-core.php'                        => 150,
    'includes/core/trait-wpslug-core-post-hooks.php'        => 350,
    'includes/core/trait-wpslug-core-term-media-columns.php'=> 350,
];

foreach ($files as $rel => $budget) {
    $abs = $root . '/' . $rel;
    $check(is_file($abs), "{$rel} exists");
    if (!is_file($abs)) {
        continue;
    }
    $lines = count(file($abs) ?: []);
    $check($lines <= $budget, "{$rel} <= {$budget}L (actual: {$lines}L)");
    $src = (string) file_get_contents($abs);
    $check(false !== strpos($src, "defined('ABSPATH')"), "{$rel} keeps ABSPATH guard");
    $check(!preg_match('/\beval\s*\(/', $src), "{$rel} has no eval()");
    $out  = [];
    $code = 0;
    exec(escapeshellcmd(PHP_BINARY) . ' -l ' . escapeshellarg($abs) . ' 2>&1', $out, $code);
    $check(0 === $code, "{$rel} passes php -l");
}

// Repo-wide check: zero non-vendor PHP files >550L under includes/ (excluding dictionary.php data table if any).
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/includes'));
foreach ($it as $file_info) {
    if (!$file_info->isFile() || $file_info->getExtension() !== 'php') {
        continue;
    }
    $rel   = ltrim(str_replace($root, '', $file_info->getPathname()), '/');
    $lines = count(file($file_info->getPathname()) ?: []);
    $check($lines <= 550, "{$rel} <= 550L (actual: {$lines}L)");
}

require_once $root . '/includes/class-wpslug-core.php';

$check(class_exists('WPSlug_Core', false), 'WPSlug_Core loaded');
$ref    = new ReflectionClass('WPSlug_Core');
$traits = $ref->getTraitNames();

$check(in_array('WPSlug_Core_Post_Hooks_Trait', $traits, true), 'WPSlug_Core uses WPSlug_Core_Post_Hooks_Trait');
$check(in_array('WPSlug_Core_Term_Media_Columns_Trait', $traits, true), 'WPSlug_Core uses WPSlug_Core_Term_Media_Columns_Trait');

$expected_properties = ['settings', 'converter', 'optimizer', 'admin', 'excluded_post_types'];
foreach ($expected_properties as $prop) {
    $check($ref->hasProperty($prop), "WPSlug_Core::\${$prop} preserved");
}
$check($ref->getProperty('excluded_post_types')->isStatic() && $ref->getProperty('excluded_post_types')->isPrivate(), 'WPSlug_Core::$excluded_post_types is private static');

$expected_methods = [
    '__construct'                => 'public',
    'initHooks'                  => 'private',
    'processSanitizeTitle'       => 'public',
    'processPostData'            => 'public',
    'processTermData'            => 'public',
    'processTermDataUpdate'      => 'public',
    'processFileName'            => 'public',
    'processUniquePostSlug'      => 'public',
    'preCategoryNicename'        => 'public',
    'handlePostStatusTransition' => 'public',
    'addSlugColumn'              => 'public',
    'displaySlugColumn'          => 'public',
    'needsConversion'            => 'private',
    'isPlaceholderTitle'         => 'private',
    'isPlaceholderSlug'          => 'private',
    'activate'                   => 'public',
    'isAcfInternalRequest'       => 'private',
    'deactivate'                 => 'public',
    'getSettings'                => 'public',
    'getConverter'               => 'public',
    'getOptimizer'               => 'public',
    'getAdmin'                   => 'public',
];

foreach ($expected_methods as $method => $vis) {
    $check($ref->hasMethod($method), "WPSlug_Core::{$method}() exists");
    if ($ref->hasMethod($method)) {
        $m = $ref->getMethod($method);
        $ok_vis = ($vis === 'public') ? $m->isPublic() : $m->isPrivate();
        $check($ok_vis, "WPSlug_Core::{$method}() is {$vis}");
    }
}

if (!empty($failures)) {
    fwrite(STDERR, count($failures) . " failure(s)\n");
    exit(1);
}

echo "OK: M-166 modularity passed (WPSlug_Core facade + 2 traits, all 22 methods reflected).\n";
