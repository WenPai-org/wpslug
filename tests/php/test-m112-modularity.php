<?php
/**
 * Wave 28 M-112 modularity verification:
 * - php -l syntax check on both main classes and all new Trait files
 * - line limits (main classes <= 250L, all Trait files <= 500L)
 * - zero non-vendor >750L PHP files under includes/
 * - standalone require_once loading without Composer autoload
 * - Reflection verification of key public/private methods and Traits
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__, 2) . '/');
}

$root = dirname(__DIR__, 2);

$main_files = [
    'includes/class-wpslug-settings.php',
    'includes/class-wpslug-admin.php',
];

$trait_dirs = [
    'includes/settings',
    'includes/admin',
];

$failures = [];

$check_lint = static function ($abs, $rel) use (&$failures) {
    $out  = [];
    $code = 0;
    exec('php -l ' . escapeshellarg($abs) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        $failures[] = sprintf('php -l failed for %s: %s', $rel, implode(' ', $out));
    }
};

foreach ($main_files as $rel) {
    $abs = $root . '/' . $rel;
    if (!is_file($abs)) {
        $failures[] = "Missing main file: {$rel}";
        continue;
    }
    $lines = count(file($abs));
    if ($lines > 250) {
        $failures[] = "Main file {$rel} exceeds 250 lines ({$lines}L)";
    }
    $check_lint($abs, $rel);
}

$trait_count = 0;
foreach ($trait_dirs as $dir_rel) {
    $dir_abs = $root . '/' . $dir_rel;
    $files   = glob($dir_abs . '/*.php');
    if (!is_array($files) || count($files) < 3) {
        $failures[] = "Expected >= 3 Trait files under {$dir_rel}";
        continue;
    }
    sort($files);
    foreach ($files as $abs) {
        $trait_count++;
        $rel   = ltrim(str_replace($root, '', $abs), '/');
        $lines = count(file($abs));
        if ($lines > 500) {
            $failures[] = "Trait file {$rel} exceeds 500 lines ({$lines}L)";
        }
        $check_lint($abs, $rel);
    }
}

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/includes'));
foreach ($it as $file_info) {
    if (!$file_info->isFile() || $file_info->getExtension() !== 'php') {
        continue;
    }
    $abs   = $file_info->getPathname();
    $lines = count(file($abs));
    if ($lines > 750) {
        $rel        = ltrim(str_replace($root, '', $abs), '/');
        $failures[] = "Non-vendor PHP file {$rel} exceeds 750 lines ({$lines}L)";
    }
}

require_once $root . '/includes/class-wpslug-settings.php';
require_once $root . '/includes/class-wpslug-admin.php';

$expected_methods = [
    'WPSlug_Settings' => [
        '__construct',
        'getOptions',
        'getOption',
        'updateOption',
        'updateOptions',
        'resetOptions',
        'createDefaultOptions',
        'getFramework',
        'getFrameworkStrings',
        'validateOptions',
        'validateOptionsLegacy',
        'getConversionModes',
        'getTransliterationMethods',
        'getTranslationServices',
        'recordWpmindQuotaNotice',
        'pullWpmindQuotaNotice',
        'getLanguages',
        'getPostTypes',
        'getTaxonomies',
        'getPostTypeFeatures',
        'applyFeatureToOptions',
        'resolveOptionsForPostType',
        'isPostTypeEnabled',
        'isTaxonomyEnabled',
        'exportOptions',
        'importOptions',
        'uninstall',
        'getSchema',
        'advancedSections',
        'visibleSections',
        'fieldTabs',
        'getWpmindStatus',
        'getConversionModeChoices',
        'getDefaults',
        'getOptionName',
        'updateConversionStats',
        'logError',
        'isFeatureEnabled',
        'getStopWords',
        'getMediaConversionModes',
        'getSystemInfo',
        'validateSystemRequirements',
        'isValidConfiguration',
        'getConfigurationErrors',
    ],
    'WPSlug_Admin' => [
        '__construct',
        'handleReset',
        'registerPluginLinks',
        'injectPluginSlug',
        'bodyClass',
        'addAdminMenu',
        'registerSettings',
        'preventDefaultNotice',
        'showAdminNotices',
        'displayAdminPage',
        'visibleSections',
        'addPermalinkNotice',
        'displayPermalinkNotice',
        'validateOptions',
        'enqueueScripts',
        'enqueueBlockEditorAssets',
        'ajaxPreview',
        'testApiAction',
        'testApi',
        'addPostMetaBox',
        'ajaxEditorPreview',
        'addBulkAction',
        'handleBulkAction',
        'bulkActionNotice',
    ],
];

foreach ($expected_methods as $class_name => $methods) {
    if (!class_exists($class_name, false)) {
        $failures[] = "Class {$class_name} not loaded";
        continue;
    }
    $ref = new ReflectionClass($class_name);
    if (count($ref->getTraitNames()) < 3) {
        $failures[] = "Class {$class_name} expected >= 3 traits";
    }
    foreach ($methods as $method) {
        if (!$ref->hasMethod($method)) {
            $failures[] = "Missing method {$class_name}::{$method}()";
        }
    }
}

if (!empty($failures)) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "OK: M-112 modularity passed (2 main classes <= 250L, {$trait_count} traits <= 500L, zero >750L files under includes/, all methods reflected).\n";
