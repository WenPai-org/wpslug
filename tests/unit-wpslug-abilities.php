<?php
/**
 * G-WPMU-05 offline unit test suite for `wpslug/*` Abilities & WPBee external tools:
 * - Modularity (all touched/added files <= 500L) & zero `Requires Plugins: mcp-adapter`
 * - Dual-channel registration (`wp_register_ability` + associative `wpbee_connect_external_tools`)
 * - JSON Schema & WPBee external tool contract validation
 * - Fail-closed capability enforcement (`manage_options` & `edit_posts`)
 * - `wpslug/status` completeness & zero credential leakage
 * - `wpslug/convert-preview` pure in-memory execution (max 50 items) & zero DB writes across all modes
 * - `wpslug/batch-fix` default `dry_run: true`, `limit <= 100` truncation, execution rollback pairs & `WPBEE_Connect_Confirm::gate()` linkage
 *
 * @package WPSlug
 */

declare(strict_types=1);

require __DIR__ . '/helpers/wpslug-abilities-test-stubs.php';

$root = dirname(__DIR__);

require_once $root . '/includes/class-wpslug-validator.php';
require_once $root . '/includes/class-wpslug-settings.php';
require_once $root . '/includes/class-wpslug-pinyin.php';
require_once $root . '/includes/class-wpslug-optimizer.php';
require_once $root . '/includes/class-wpslug-transliterator.php';
require_once $root . '/includes/class-wpslug-translator.php';
require_once $root . '/includes/class-wpslug-converter.php';
require_once $root . '/includes/class-wpslug-abilities.php';

$passed = 0;
$failed = 0;

function wpslug_test_assert(bool $cond, string $label): void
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

// 1. Modularity <= 500L & No `Requires Plugins: mcp-adapter`
$checked_files = array(
    'wpslug.php',
    'includes/class-wpslug-converter.php',
    'includes/class-wpslug-translator.php',
    'includes/class-wpslug-abilities.php',
    'includes/abilities/trait-wpslug-abilities-definitions.php',
    'includes/abilities/trait-wpslug-abilities-batch-scanner.php',
    'includes/abilities/trait-wpslug-abilities-executors.php',
    'tests/phpstan-bootstrap.php',
    'tests/helpers/wpslug-abilities-test-stubs.php',
    'tests/helpers/wpbee-confirm-mock.php',
    'tests/unit-wpslug-abilities.php',
);
foreach ($checked_files as $rel) {
    $abs = $root . '/' . $rel;
    $lines = count(file($abs) ?: array());
    wpslug_test_assert($lines > 0 && $lines <= 500, "{$rel} <= 500 lines ({$lines}L)");
}

$plugin_src = (string) file_get_contents($root . '/wpslug.php');
$readme_src = (string) file_get_contents($root . '/readme.txt');
wpslug_test_assert(stripos($plugin_src, 'mcp-adapter') === false, 'wpslug.php never declares Requires Plugins: mcp-adapter');
wpslug_test_assert(stripos($readme_src, 'mcp-adapter') === false, 'readme.txt never declares mcp-adapter');
wpslug_test_assert(strpos($plugin_src, 'WPSlug_Abilities::init()') !== false, 'wpslug.php boots WPSlug_Abilities::init()');

// 2. Dual-Channel Registration & Schema Contract
WPSlug_Abilities::reset_for_tests();
WPSlug_Abilities::init();
WPSlug_Abilities::init(); // Idempotency check
wpslug_test_assert(count($GLOBALS['wpslug_hooks']['action']['wp_abilities_api_init'] ?? array()) === 1, 'WPSlug_Abilities::init() registers hooks once');

do_action('wp_abilities_api_categories_init');
do_action('wp_abilities_api_init');

wpslug_test_assert(wp_has_ability_category('wpslug'), 'Core Abilities category "wpslug" registered');

$expected_tools = array(
    'wpslug/status' => array(
        'readonly'    => true,
        'destructive' => false,
        'idempotent'  => true,
    ),
    'wpslug/convert-preview' => array(
        'readonly'    => true,
        'destructive' => false,
        'idempotent'  => true,
    ),
    'wpslug/batch-fix' => array(
        'readonly'         => false,
        'destructive'      => false,
        'idempotent'       => false,
        'requires_confirm' => true,
    ),
);

$wpbee_tools = apply_filters(
    'wpbee_connect_external_tools',
    array(
        'other/sibling' => array('name' => 'other/sibling', 'label' => 'Sibling'),
    )
);
wpslug_test_assert(isset($wpbee_tools['other/sibling']), 'wpbee_connect_external_tools preserves sibling registrations');

foreach ($expected_tools as $name => $expected_ann) {
    wpslug_test_assert(wp_has_ability($name), "Core Ability registered: {$name}");
    $core = $GLOBALS['wpslug_registered_abilities'][$name];
    wpslug_test_assert(
        ($core['category'] ?? '') === 'wpslug'
        && !empty($core['meta']['public'])
        && !empty($core['meta']['show_in_rest'])
        && ($core['meta']['annotations'] ?? array()) === $expected_ann,
        "Core Ability metadata & annotations valid: {$name}"
    );

    wpslug_test_assert(isset($wpbee_tools[$name]), "WPBee external tool keyed associatively by name: {$name}");
    $ext = $wpbee_tools[$name];
    wpslug_test_assert(
        1 === preg_match('/^[a-z0-9]+(-[a-z0-9]+)*\/[a-z0-9]+(-[a-z0-9]+)*$/', $name)
        && ($ext['category'] ?? '') === 'wpslug'
        && is_string($ext['label'] ?? null) && trim($ext['label']) !== ''
        && is_string($ext['description'] ?? null) && trim($ext['description']) !== ''
        && ($ext['input_schema']['type'] ?? '') === 'object'
        && ($ext['input_schema']['additionalProperties'] ?? null) === false
        && ($ext['annotations'] ?? array()) === $expected_ann
        && is_callable($ext['permission_callback'] ?? null)
        && is_callable($ext['execute_callback'] ?? null)
        && is_bool($ext['clear_cache'] ?? null),
        "WPBee external tool contract valid: {$name}"
    );
}

$preview_props = $wpbee_tools['wpslug/convert-preview']['input_schema']['properties'];
wpslug_test_assert(($preview_props['texts']['maxItems'] ?? 0) === 50, 'convert-preview schema caps texts maxItems at 50');
$batch_props = $wpbee_tools['wpslug/batch-fix']['input_schema']['properties'];
wpslug_test_assert(
    ($batch_props['dry_run']['default'] ?? null) === true
    && ($batch_props['limit']['maximum'] ?? 0) === 100,
    'batch-fix schema defaults dry_run=true and caps limit maximum=100'
);

// First-registration-wins check on wpbee_connect_external_tools
$pre_existing = apply_filters(
    'wpbee_connect_external_tools',
    array(
        'wpslug/status' => array('name' => 'wpslug/status', 'label' => 'Custom Pre-Registered'),
    )
);
wpslug_test_assert(($pre_existing['wpslug/status']['label'] ?? '') === 'Custom Pre-Registered', 'filter preserves pre-existing registration of same tool key');

// 3. Permission Refusal (Fail-Closed)
$GLOBALS['wpslug_caps'] = array();
foreach (array_keys($expected_tools) as $name) {
    $tool = $wpbee_tools[$name];
    wpslug_test_assert(call_user_func($tool['permission_callback'], array()) === false, "anonymous permission_callback denied: {$name}");
    $err = call_user_func($tool['execute_callback'], array());
    wpslug_test_assert(
        is_wp_error($err) && $err->get_error_code() === 'wpslug_forbidden' && ($err->get_error_data()['status'] ?? 0) === 403,
        "anonymous execute_callback fail-closed 403: {$name}"
    );
}

// Editor (`edit_posts` without `manage_options`): allowed only on `convert-preview`
$GLOBALS['wpslug_caps'] = array('edit_posts' => true, 'manage_options' => false);
wpslug_test_assert(WPSlug_Abilities::permission_edit_posts() === true, 'editor granted wpslug/convert-preview');
wpslug_test_assert(WPSlug_Abilities::permission_manage_options() === false, 'editor denied manage_options tools');
wpslug_test_assert(is_wp_error(WPSlug_Abilities::execute_status()), 'editor blocked from execute_status');
wpslug_test_assert(is_wp_error(WPSlug_Abilities::execute_batch_fix()), 'editor blocked from execute_batch_fix');

// 4. `wpslug/status` Correctness & Zero Secret Leakage
$GLOBALS['wpslug_caps'] = array('edit_posts' => true, 'manage_options' => true);
$raw_google_secret = 'AIzaSySecretKey_DO_NOT_LEAK_9911';
$raw_baidu_id = 'BAIDU_APP_ID_8822';
$raw_baidu_secret = 'BaiduSecret_DO_NOT_LEAK_7733';
$GLOBALS['wpslug_options_store']['wpslug_options'] = array(
    'enable_conversion'    => true,
    'conversion_mode'      => 'semantic_pinyin',
    'translation_service'  => 'google',
    'pinyin_separator'     => '_',
    'pinyin_format'        => 'full',
    'enabled_post_types'   => array('post', 'page'),
    'enabled_taxonomies'   => array('category', 'post_tag'),
    'disable_file_convert' => false,
    'google_api_key'       => $raw_google_secret,
    'baidu_app_id'         => $raw_baidu_id,
    'baidu_secret_key'     => $raw_baidu_secret,
);
$GLOBALS['wpslug_wpmind_available'] = true;
$GLOBALS['wpslug_db_writes'] = 0;

$status = WPSlug_Abilities::execute_status();
$status_json = (string) json_encode($status);
wpslug_test_assert(
    is_array($status)
    && $status['conversion_mode'] === 'semantic_pinyin'
    && $status['dictionary']['loaded'] === true
    && $status['dictionary']['pinyin_separator'] === '_'
    && $status['scope']['post'] === true
    && $status['scope']['page'] === true
    && $status['scope']['taxonomy'] === true
    && $status['scope']['media'] === true
    && $status['wpmind_connected'] === true
    && $status['providers_configured']['google'] === true
    && $status['providers_configured']['baidu'] === true,
    'wpslug/status returns mode, dictionary/separator, post/page/taxonomy/media scope & wpmind connection'
);
wpslug_test_assert(
    strpos($status_json, $raw_google_secret) === false
    && strpos($status_json, $raw_baidu_id) === false
    && strpos($status_json, $raw_baidu_secret) === false,
    'wpslug/status leaks zero API keys or App IDs'
);
wpslug_test_assert($GLOBALS['wpslug_db_writes'] === 0, 'wpslug/status performs zero DB writes');

// 5. `wpslug/convert-preview` Pure In-Memory & Zero DB Writes
$GLOBALS['wpslug_options_store']['wpslug_options']['pinyin_separator'] = '-';
$GLOBALS['wpslug_options_store']['wpslug_options']['conversion_mode'] = 'pinyin';
$GLOBALS['wpslug_options_store']['wpslug_options']['translation_service'] = 'none';
$GLOBALS['wpslug_db_writes'] = 0;

$p_pinyin = WPSlug_Abilities::execute_convert_preview(array('texts' => array('文派素格', 'WordPress 多站点')));
wpslug_test_assert(
    is_array($p_pinyin)
    && $p_pinyin['count'] === 2
    && $p_pinyin['items'][0]['slug'] === 'wen-pai-su-ge'
    && strpos($p_pinyin['items'][1]['slug'], 'wordpress') !== false,
    'convert-preview converts Chinese & mixed texts in pinyin mode'
);

$p_sem = WPSlug_Abilities::execute_convert_preview(array('titles' => array('文派素格'), 'mode' => 'semantic_pinyin'));
wpslug_test_assert(is_array($p_sem) && $p_sem['items'][0]['slug'] === 'wenpai-suge', 'convert-preview supports titles alias & semantic_pinyin mode');

$p_trans = WPSlug_Abilities::execute_convert_preview(array('texts' => array('文派素格'), 'mode' => 'translation'));
wpslug_test_assert(is_array($p_trans) && $p_trans['items'][0]['slug'] === 'wenpai-slug-guide', 'convert-preview supports WPMind translation mode');

$p_ru = WPSlug_Abilities::execute_convert_preview(array('texts' => array('Привет мир'), 'mode' => 'transliteration'));
wpslug_test_assert(is_array($p_ru) && $p_ru['items'][0]['slug'] === 'privet-mir', 'convert-preview supports transliteration mode');

// Simulate WPMind budget error during preview: must still fall back cleanly with ZERO transient/option writes
$GLOBALS['wpslug_wpmind_failure'] = true;
$p_err_fb = WPSlug_Abilities::execute_convert_preview(array('texts' => array('文派素格'), 'mode' => 'semantic_pinyin'));
$p_tr_fb = WPSlug_Abilities::execute_convert_preview(array('texts' => array('文派素格'), 'mode' => 'translation'));
$GLOBALS['wpslug_wpmind_failure'] = false;
wpslug_test_assert(
    $p_err_fb['items'][0]['slug'] === 'wen-pai-su-ge' && $p_tr_fb['items'][0]['slug'] === 'wen-pai-su-ge',
    'convert-preview falls back to local pinyin on WPMind failure'
);
wpslug_test_assert($GLOBALS['wpslug_db_writes'] === 0, 'convert-preview performs strictly ZERO DB/option/transient writes across all modes & error paths');

// Boundary tests on `convert-preview` (empty, 50 ok, 51 rejected, bad mode rejected)
wpslug_test_assert(is_wp_error(WPSlug_Abilities::execute_convert_preview(array('texts' => array()))), 'convert-preview rejects empty texts array');
$fifty = WPSlug_Abilities::execute_convert_preview(array('texts' => array_fill(0, 50, '你好世界')));
wpslug_test_assert(is_array($fifty) && $fifty['count'] === 50 && $GLOBALS['wpslug_db_writes'] === 0, 'convert-preview accepts 50 items with zero DB writes');
$fifty_one = WPSlug_Abilities::execute_convert_preview(array('texts' => array_fill(0, 51, '你好世界')));
wpslug_test_assert(is_wp_error($fifty_one) && $fifty_one->get_error_code() === 'wpslug_preview_limit_exceeded', 'convert-preview rejects >50 items');
wpslug_test_assert(is_wp_error(WPSlug_Abilities::execute_convert_preview(array('texts' => array('你好'), 'mode' => 'bogus'))), 'convert-preview rejects unknown mode');

// 6. `wpslug/batch-fix` Default `dry_run: true`, `limit <= 100` Truncation & Execution
$GLOBALS['wpslug_posts'] = array(
    10 => (object) array('ID' => 10, 'post_title' => '保留别名', 'post_name' => 'customer-kept-slug', 'post_type' => 'post', 'post_status' => 'publish'),
    11 => (object) array('ID' => 11, 'post_title' => '文派素格', 'post_name' => '%e6%96%87%e6%b4%be%e7%b4%a0%e6%a0%bc', 'post_type' => 'post', 'post_status' => 'publish'),
    12 => (object) array('ID' => 12, 'post_title' => '你好世界', 'post_name' => '你好世界', 'post_type' => 'page', 'post_status' => 'publish'),
    13 => (object) array('ID' => 13, 'post_title' => '你好世界', 'post_name' => 'bad??slug', 'post_type' => 'page', 'post_status' => 'publish'),
);
$GLOBALS['wpslug_terms'] = array(
    21 => (object) array('term_id' => 21, 'name' => '新闻动态', 'slug' => '%e6%96%b0%e9%97%bb', 'taxonomy' => 'category'),
    22 => (object) array('term_id' => 22, 'name' => 'Clean Tag', 'slug' => 'clean-tag', 'taxonomy' => 'post_tag'),
);
$GLOBALS['wpslug_db_writes'] = 0;

$dry_default = WPSlug_Abilities::execute_batch_fix();
wpslug_test_assert(
    is_array($dry_default)
    && $dry_default['dry_run'] === true
    && $dry_default['updated_count'] === 0
    && $dry_default['planned_count'] === 4
    && $GLOBALS['wpslug_db_writes'] === 0
    && $GLOBALS['wpslug_posts'][11]->post_name === '%e6%96%87%e6%b4%be%e7%b4%a0%e6%a0%bc'
    && $GLOBALS['wpslug_terms'][21]->slug === '%e6%96%b0%e9%97%bb',
    'batch-fix defaults to dry_run=true with exact 4-item diff and zero DB writes'
);
wpslug_test_assert(
    $dry_default['items'][1]['new_slug'] !== $dry_default['items'][2]['new_slug'],
    'batch-fix dry_run reserves unique slugs across duplicate-title items in same batch'
);

// Non-boolean dry_run="false" must stay in dry_run protection
$dry_string = WPSlug_Abilities::execute_batch_fix(array('dry_run' => 'false'));
wpslug_test_assert($dry_string['dry_run'] === true && $GLOBALS['wpslug_db_writes'] === 0, 'batch-fix keeps dry_run=true when dry_run is string "false"');

// `limit <= 100` truncation & clamping assertions
$many_posts = array();
for ($i = 1; $i <= 125; $i++) {
    $many_posts[$i] = (object) array(
        'ID'          => $i,
        'post_title'  => '中文标题 ' . $i,
        'post_name'   => '%e4%b8%ad%e6%96%87-' . $i,
        'post_type'   => 'post',
        'post_status' => 'publish',
    );
}
$saved_posts = $GLOBALS['wpslug_posts'];
$saved_terms = $GLOBALS['wpslug_terms'];
$GLOBALS['wpslug_posts'] = $many_posts;
$GLOBALS['wpslug_terms'] = array();

$trunc_default = WPSlug_Abilities::execute_batch_fix();
wpslug_test_assert(
    $trunc_default['limit'] === 100
    && count($trunc_default['items']) === 100
    && $trunc_default['matched_count'] === 125
    && $trunc_default['truncated'] === true
    && $GLOBALS['wpslug_db_writes'] === 0,
    'batch-fix truncates >100 matching items to 100 by default'
);

$trunc_over = WPSlug_Abilities::execute_batch_fix(array('limit' => 250));
wpslug_test_assert(
    $trunc_over['limit'] === 100
    && count($trunc_over['items']) === 100
    && $trunc_over['truncated'] === true,
    'batch-fix clamps explicit limit=250 down to 100'
);

$trunc_small = WPSlug_Abilities::execute_batch_fix(array('limit' => 5));
wpslug_test_assert(
    $trunc_small['limit'] === 5
    && count($trunc_small['items']) === 5
    && $trunc_small['truncated'] === true,
    'batch-fix honors explicit limit=5 truncation'
);
wpslug_test_assert(is_wp_error(WPSlug_Abilities::execute_batch_fix(array('limit' => 0))), 'batch-fix rejects limit < 1');

// Restore 4 abnormal items and execute `dry_run: false`
$GLOBALS['wpslug_posts'] = $saved_posts;
$GLOBALS['wpslug_terms'] = $saved_terms;
$applied = WPSlug_Abilities::execute_batch_fix(array('dry_run' => false));
wpslug_test_assert(
    is_array($applied)
    && $applied['dry_run'] === false
    && $applied['updated_count'] === 4
    && $GLOBALS['wpslug_posts'][10]->post_name === 'customer-kept-slug'
    && $GLOBALS['wpslug_posts'][11]->post_name === 'wen-pai-su-ge'
    && $applied['items'][0]['old_slug'] === '%e6%96%87%e6%b4%be%e7%b4%a0%e6%a0%bc'
    && $applied['items'][0]['new_slug'] === 'wen-pai-su-ge'
    && $GLOBALS['wpslug_terms'][21]->slug !== '%e6%96%b0%e9%97%bb',
    'batch-fix with explicit dry_run=false updates abnormal slugs, preserves clean slugs, and returns old/new rollback pairs'
);

$rerun = WPSlug_Abilities::execute_batch_fix(array('dry_run' => false));
wpslug_test_assert($rerun['matched_count'] === 0 && $rerun['updated_count'] === 0, 'batch-fix is idempotent after abnormal slugs are fixed');

// 7. Linkage with `WPBEE_Connect_Confirm::gate()` when present
wpslug_test_assert(!class_exists('WPBEE_Connect_Confirm', false), 'standalone execution ran before WPBEE_Connect_Confirm was loaded');
require __DIR__ . '/helpers/wpbee-confirm-mock.php';

$GLOBALS['wpslug_posts'] = array(
    51 => (object) array('ID' => 51, 'post_title' => '文派素格', 'post_name' => '%e6%96%87%e6%b4%be', 'post_type' => 'post', 'post_status' => 'publish'),
);
$GLOBALS['wpslug_terms'] = array();
$GLOBALS['wpslug_db_writes'] = 0;

$gated_without_token = WPSlug_Abilities::execute_batch_fix(array('dry_run' => false));
wpslug_test_assert(
    is_array($gated_without_token)
    && ($gated_without_token['status'] ?? '') === 'plan_required'
    && !empty($gated_without_token['confirm_token'])
    && $GLOBALS['wpslug_db_writes'] === 0
    && $GLOBALS['wpslug_posts'][51]->post_name === '%e6%96%87%e6%b4%be',
    'WPBEE_Connect_Confirm::gate() blocks dry_run=false without token and returns plan_required + confirm_token'
);

$bad_token_res = WPSlug_Abilities::execute_batch_fix(array('dry_run' => false, 'confirm_token' => 'forged_token'));
wpslug_test_assert(
    is_wp_error($bad_token_res) && $bad_token_res->get_error_code() === 'wpbee_confirm_invalid_token' && $GLOBALS['wpslug_db_writes'] === 0,
    'WPBEE_Connect_Confirm::gate() rejects invalid token with zero DB writes'
);

$confirmed_res = WPSlug_Abilities::execute_batch_fix(array('dry_run' => false, 'confirm_token' => $gated_without_token['confirm_token']));
wpslug_test_assert(
    is_array($confirmed_res)
    && $confirmed_res['dry_run'] === false
    && $confirmed_res['updated_count'] === 1
    && $GLOBALS['wpslug_posts'][51]->post_name === 'wen-pai-su-ge',
    'WPBEE_Connect_Confirm::gate() allows execution once valid confirm_token is supplied'
);

if ($failed > 0) {
    fwrite(STDERR, "FAILED: {$failed} assertion(s)\n");
    exit(1);
}

echo "PASS: {$passed} assertions in unit-wpslug-abilities.php\n";
