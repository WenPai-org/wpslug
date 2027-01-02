<?php
/**
 * Offline regression tests for 2027-01-02 release audit remediations in WPSlug:
 * - P0: build-candidate.py ships bisheng.json
 * - P1-WPSLUG-1: UTF-8 safe truncation (mb_substr) and non-null finalCleanup()
 * - P1-WPSLUG-2: Empty CPT/taxonomy allowlist blocks WP/FSE/WooCommerce internals & non-public objects
 * - P1-WPSLUG-3: processTermData() calls wp_unique_term_slug() with taxonomy populated
 * - P1-WPSLUG-4: Re-entrancy guard in convertSemanticPinyin() and processPostData()
 * - P1: composer.json locks require.php >=7.4 & config.platform.php 7.4.0
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}
if (!defined('WPSLUG_VERSION')) {
    define('WPSLUG_VERSION', '1.3.3');
}
if (!defined('WPSLUG_PLUGIN_DIR')) {
    define('WPSLUG_PLUGIN_DIR', dirname(__DIR__) . '/');
}

$GLOBALS['wpslug_audit_options']     = array();
$GLOBALS['wpslug_audit_unique_term'] = array();
$GLOBALS['wpslug_audit_wpmind_hits'] = 0;
$GLOBALS['wpslug_audit_reentrant']   = null;

function is_admin() { return false; }
function wp_parse_args($args, $defaults = array()) { return array_merge((array) $defaults, (array) $args); }
function sanitize_key($key) { return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key)); }
function current_time($type, $gmt = 0) { unset($type, $gmt); return '2027-01-02 02:00:00'; }
function get_option($name, $default = false) { return array_key_exists($name, $GLOBALS['wpslug_audit_options']) ? $GLOBALS['wpslug_audit_options'][$name] : $default; }
function update_option($name, $value) { $GLOBALS['wpslug_audit_options'][$name] = $value; return true; }
function add_filter($tag, $cb, $prio = 10, $args = 1) { unset($tag, $cb, $prio, $args); return true; }
function add_action($tag, $cb, $prio = 10, $args = 1) { unset($tag, $cb, $prio, $args); return true; }
function __($text, $domain = 'default') { unset($domain); return (string) $text; }
function is_wp_error($thing) { return false; }
function wp_strip_all_tags($text) { return strip_tags((string) $text); }
function sanitize_text_field($str) { return trim(wp_strip_all_tags((string) $str)); }
function sanitize_textarea_field($str) { return trim(wp_strip_all_tags((string) $str)); }
function get_post_types($args = array(), $output = 'names') { unset($args, $output); return array('post' => 'post', 'page' => 'page', 'product' => 'product'); }
function get_taxonomies($args = array(), $output = 'names') { unset($args, $output); return array('category' => 'category', 'post_tag' => 'post_tag', 'product_cat' => 'product_cat'); }
function wp_check_invalid_utf8($string, $strip = false) {
    unset($strip);
    if (1 === preg_match('//u', (string) $string)) {
        return (string) $string;
    }
    return function_exists('mb_convert_encoding') ? mb_convert_encoding((string) $string, 'UTF-8', 'UTF-8') : '';
}
function get_post_type_object($pt) {
    if ('private_audit_cpt' === $pt) {
        return (object) array('name' => $pt, 'public' => false);
    }
    if ('product' === $pt || 'post' === $pt) {
        return (object) array('name' => $pt, 'public' => true);
    }
    return null;
}
function get_taxonomy($tax) {
    if ('private_audit_tax' === $tax) {
        return (object) array('name' => $tax, 'public' => false);
    }
    if ('category' === $tax || 'product_cat' === $tax) {
        return (object) array('name' => $tax, 'public' => true);
    }
    return null;
}
function wp_unique_term_slug($slug, $term) {
    $GLOBALS['wpslug_audit_unique_term'][] = array(
        'slug'     => $slug,
        'taxonomy' => is_object($term) && isset($term->taxonomy) ? $term->taxonomy : '',
    );
    return $slug . '-2';
}
function wp_unique_post_slug($slug, $post_id, $post_status, $post_type, $post_parent) {
    unset($post_id, $post_status, $post_type, $post_parent);
    return $slug;
}
function get_post($id) { unset($id); return null; }
function wpmind_is_available() { return true; }
function wpmind_pinyin($text, $args = array()) {
    unset($args);
    $GLOBALS['wpslug_audit_wpmind_hits']++;
    if (is_callable($GLOBALS['wpslug_audit_reentrant'])) {
        call_user_func($GLOBALS['wpslug_audit_reentrant'], $text);
    }
    return 'semantic-ok';
}

require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-validator.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-settings.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-pinyin.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-transliterator.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-translator.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-converter.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-optimizer.php';
require_once WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-core.php';

$passed = 0;
$failed = 0;
$assert = static function ($cond, $label) use (&$passed, &$failed) {
    if ($cond) {
        ++$passed;
        echo "ok  {$label}\n";
    } else {
        ++$failed;
        fwrite(STDERR, "FAIL {$label}\n");
    }
};

// 1. [P1-WPSLUG-1] UTF-8 safe truncation & off-by-one fix.
$opt = new WPSlug_Optimizer();
$han20 = str_repeat('中', 20);
$res20 = $opt->optimize($han20, array('max_length' => 50, 'enable_seo_optimization' => false));
$assert($han20 === $res20, 'P1-1a 20 Han chars with max_length=50 preserved intact (not wiped empty)');

$res10 = $opt->optimize($han20, array('max_length' => 10, 'enable_seo_optimization' => false));
$assert(str_repeat('中', 10) === $res10 && 1 === preg_match('//u', $res10), 'P1-1b 20 Han chars truncated to 10 valid UTF-8 chars');

$res_exact = $opt->truncateSlug('abcde-fghij', 5);
$assert('abcde' === $res_exact, 'P1-1c First segment exact-length match has no off-by-one');

// 2. [P1-WPSLUG-2] Empty allowlist blocks WP/FSE/WooCommerce internals and non-public types.
$settings = new WPSlug_Settings();
$GLOBALS['wpslug_audit_options']['wpslug_options'] = array(
    'enabled_post_types' => array(),
    'enabled_taxonomies' => array(),
);
foreach (array('wp_template', 'wp_template_part', 'wp_global_styles', 'wp_navigation', 'revision', 'nav_menu_item', 'attachment', 'shop_order', 'shop_coupon', 'product_variation', 'private_audit_cpt') as $pt) {
    $assert(false === $settings->isPostTypeEnabled($pt), "P1-2 post type blocked when allowlist empty: {$pt}");
}
$assert(true === $settings->isPostTypeEnabled('post') && true === $settings->isPostTypeEnabled('product'), 'P1-2 public post/product still enabled when allowlist empty');

foreach (array('product_type', 'product_visibility', 'product_shipping_class', 'wp_theme', 'nav_menu', 'post_format', 'private_audit_tax') as $tax) {
    $assert(false === $settings->isTaxonomyEnabled($tax), "P1-2 taxonomy blocked when allowlist empty: {$tax}");
}
$assert(true === $settings->isTaxonomyEnabled('category') && true === $settings->isTaxonomyEnabled('product_cat'), 'P1-2 public category/product_cat still enabled when allowlist empty');

// 3. [P1-WPSLUG-3] processTermData() enforces wp_unique_term_slug() with taxonomy.
$GLOBALS['wpslug_audit_options']['wpslug_options'] = array(
    'enable_conversion' => true,
    'auto_convert'      => true,
    'conversion_mode'   => 'pinyin',
    'enabled_taxonomies' => array(),
);
$core = new WPSlug_Core();
$term_data = $core->processTermData(array('name' => '测试分类', 'slug' => ''), 'product_cat', array());
$assert(1 === count($GLOBALS['wpslug_audit_unique_term']), 'P1-3a processTermData calls wp_unique_term_slug()');
$assert('product_cat' === $GLOBALS['wpslug_audit_unique_term'][0]['taxonomy'], 'P1-3b processTermData passes taxonomy into wp_unique_term_slug() term object');
$assert('-2' === substr((string) $term_data['slug'], -2), 'P1-3c processTermData stores deduplicated slug returned by wp_unique_term_slug()');

// 4. [P1-WPSLUG-4] Re-entrancy protection in convertSemanticPinyin() and processPostData().
$converter = new WPSlug_Converter();
$inner_slug = '';
$GLOBALS['wpslug_audit_wpmind_hits'] = 0;
$GLOBALS['wpslug_audit_reentrant'] = function ($txt) use ($converter, &$inner_slug) {
    $inner_slug = $converter->convert($txt, array('conversion_mode' => 'semantic_pinyin', 'read_only' => true));
};
$outer_slug = $converter->convert('中文标题', array('conversion_mode' => 'semantic_pinyin', 'read_only' => true));
$assert('semantic-ok' === $outer_slug, 'P1-4a Outer convertSemanticPinyin returns WPMind result');
$assert(1 === $GLOBALS['wpslug_audit_wpmind_hits'], 'P1-4b Re-entrant convertSemanticPinyin skips nested wpmind_pinyin() call (no infinite loop)');
$assert('' !== $inner_slug && 'semantic-ok' !== $inner_slug, 'P1-4c Re-entrant call falls back safely to local pinyin');

// Re-entrant processPostData() test.
$GLOBALS['wpslug_audit_options']['wpslug_options'] = array(
    'enable_conversion' => true,
    'auto_convert'      => true,
    'conversion_mode'   => 'semantic_pinyin',
    'enabled_post_types' => array(),
);
$nested_post_result = null;
$GLOBALS['wpslug_audit_reentrant'] = function () use ($core, &$nested_post_result) {
    $nested_post_result = $core->processPostData(
        array('post_title' => '嵌套日志', 'post_type' => 'post', 'post_status' => 'publish', 'post_name' => ''),
        array()
    );
};
$outer_post = $core->processPostData(
    array('post_title' => '外层文章', 'post_type' => 'post', 'post_status' => 'publish', 'post_name' => ''),
    array()
);
$assert('semantic-ok' === $outer_post['post_name'], 'P1-4d Outer processPostData converts post_name normally');
$assert(is_array($nested_post_result) && '' === $nested_post_result['post_name'], 'P1-4e Re-entrant processPostData returns input untouched without recursion');

// 5. composer.json enforces PHP >= 7.4 and config.platform.php = 7.4.0.
$composer = json_decode((string) file_get_contents(WPSLUG_PLUGIN_DIR . 'composer.json'), true);
$assert(isset($composer['require']['php']) && '>=7.4' === $composer['require']['php'], 'P1-5a composer.json defines require.php >=7.4');
$assert(isset($composer['config']['platform']['php']) && '7.4.0' === $composer['config']['platform']['php'], 'P1-5b composer.json pins config.platform.php to 7.4.0');

// 6. Strict media_file_prefix sanitization on save and defensively in processFileName().
$saved_evil = $settings->validateOptionsLegacy(array('media_file_prefix' => '../../evil-'));
$assert('evil-' === $saved_evil['media_file_prefix'], 'P1-6a validateOptionsLegacy strips traversal chars (../../evil- -> evil-)');

$saved_ok = $settings->validateOptionsLegacy(array('media_file_prefix' => 'img_'));
$assert('img_' === $saved_ok['media_file_prefix'], 'P1-6b validateOptionsLegacy preserves safe prefix (img_ -> img_)');

$saved_long = $settings->validateOptionsLegacy(array('media_file_prefix' => '../' . str_repeat('a', 65)));
$assert(str_repeat('a', 50) === $saved_long['media_file_prefix'] && 50 === strlen($saved_long['media_file_prefix']), 'P1-6c validateOptionsLegacy caps sanitized media_file_prefix to 50 chars');

// Legacy DB value containing traversal chars must still be stripped defensively before prepending.
$GLOBALS['wpslug_audit_options']['wpslug_options'] = array(
    'enable_conversion'     => true,
    'disable_file_convert'  => false,
    'media_conversion_mode' => 'normal',
    'media_file_prefix'     => '../../evil-',
);
$sanitized_file = $core->processFileName('photo.jpg');
$assert('evil-photo.jpg' === $sanitized_file && false === strpos($sanitized_file, '/') && false === strpos($sanitized_file, '..'), 'P1-6d processFileName defensively strips ../../ from legacy DB media_file_prefix');

$GLOBALS['wpslug_audit_options']['wpslug_options']['media_file_prefix'] = 'img_';
$assert('img_photo.jpg' === $core->processFileName('photo.jpg'), 'P1-6e processFileName preserves safe media_file_prefix img_');

$GLOBALS['wpslug_audit_options']['wpslug_options']['media_file_prefix'] = '../../\\..';
$assert('photo.jpg' === $core->processFileName('photo.jpg'), 'P1-6f processFileName drops prefix containing only traversal/disallowed chars');

echo "\nWPSlug release audit unit tests: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
