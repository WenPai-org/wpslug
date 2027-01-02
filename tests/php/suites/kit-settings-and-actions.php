<?php

// ---- Settings framework 0.3.0 (vendored kit): secret, multiselect/matrix, depends_on ----
function esc_attr($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_textarea($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function checked($a, $b = true, $echo = true) { return (string) $a === (string) $b ? ' checked="checked"' : ''; }
function selected($a, $b = true, $echo = true) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }
function disabled($a, $b = true, $echo = true) { return (string) $a === (string) $b ? ' disabled="disabled"' : ''; }
function wp_list_pluck($list, $field) { $out = []; foreach ($list as $k => $v) { $out[$k] = $v[$field]; } return $out; }
function remove_action($hook, $callback) {
    foreach ($GLOBALS['wpslug_hooks']['action'][$hook] ?? [] as $i => $cb) {
        if ($cb === $callback) { unset($GLOBALS['wpslug_hooks']['action'][$hook][$i]); }
    }
    return true;
}
require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-icons.php';
require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-ui.php';
require_once WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-settings.php';

$kit_version = trim((string) file_get_contents(WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/VERSION'));
check(version_compare($kit_version, '0.2.5', '>'), 'vendored kit is newer than 0.2.5 so it wins over 0.2.5 copies in other plugins');

$GLOBALS['wpslug_options'] = array_merge((new WPSlug_Settings())->getDefaults(), [
    'google_api_key' => 'saved-google-key',
    'baidu_app_id' => '2026',
    'baidu_secret_key' => 'saved-baidu-secret',
    'enabled_post_types' => ['post', 'product'],
    'enabled_taxonomies' => ['category'],
    'post_type_modes' => ['product' => 'semantic_pinyin'],
]);
$fw_settings = new WPSlug_Settings();
$fw = $fw_settings->getFramework();
check($fw instanceof Wenpai_Admin_Settings, 'registers wpslug_options with the kit settings framework');
$kit_admin_init = array_filter($GLOBALS['wpslug_hooks']['action']['admin_init'] ?? [], function ($cb) {
    return is_array($cb) && $cb[0] instanceof Wenpai_Admin_Settings && ($cb[1] ?? '') === 'register_setting';
});
check($kit_admin_init === [], 'only WPSlug registers the option sanitize callback (no second kit pass)');
$fields = $fw->fields();
check($fields['google_api_key']['type'] === 'secret' && $fields['baidu_secret_key']['type'] === 'secret', 'API keys use the secret field type');
check($fields['baidu_app_id']['type'] === 'text' && empty($fields['baidu_app_id']['secret']), 'Baidu App ID stays a plain text field');
check($fields['conversion_mode']['type'] === 'choice', 'conversion mode uses choice cards');
check($fields['enabled_post_types']['type'] === 'multiselect' && $fields['enabled_taxonomies']['type'] === 'multiselect', 'post types and taxonomies use multiselect');
check($fields['post_type_modes']['type'] === 'matrix' && $fields['post_type_modes']['unset_value'] === 'inherit', 'post type modes use a matrix with inherit as unset');
$unlabelled = array_filter(['enable_conversion', 'conversion_mode', 'auto_convert', 'convert_on_publish_only', 'force_lowercase', 'enabled_post_types', 'post_type_modes', 'enabled_taxonomies'], function ($id) use ($fields) {
    return $fields[$id]['label'] === $id;
});
check($unlabelled === [], 'every rendered field has a real label instead of its option key');

$google_html = $fw->field_html('google_api_key');
check(strpos($google_html, 'saved-google-key') === false && strpos($google_html, 'type="password"') !== false && strpos($google_html, 'value=""') !== false, 'secret field never echoes the saved Google key');
check(strpos($fw->field_html('baidu_secret_key'), 'saved-baidu-secret') === false, 'secret field never echoes the saved Baidu secret');
check(strpos($google_html, 'A value is saved and is not shown for security. Leave empty to keep it.') !== false, 'secret state line uses the WPSlug-translated kit wording');
check(strpos($google_html, '__wenpai_clear') !== false, 'saved secret offers the clear checkbox');

$admin030 = new WPSlug_Admin();
$kept = $admin030->validateOptions(['google_api_key' => '', 'baidu_secret_key' => '']);
check($kept['google_api_key'] === 'saved-google-key' && $kept['baidu_secret_key'] === 'saved-baidu-secret', 'empty secret input keeps the saved keys (behaviour change from 1.3.x)');
$other_tab = $admin030->validateOptions(['pinyin_format' => 'full']);
check($other_tab['google_api_key'] === 'saved-google-key', 'saving another tab keeps the saved secrets');
$replaced = $admin030->validateOptions(['translation_service' => 'google', 'google_api_key' => 'new-google-key']);
check($replaced['google_api_key'] === 'new-google-key', 'a typed secret replaces the saved one');
$hidden_key = $admin030->validateOptions(['translation_service' => 'none', 'google_api_key' => 'posted-while-hidden']);
check($hidden_key['google_api_key'] === 'saved-google-key', 'kit 0.3.0: a key posted while its depends_on hides it keeps the saved value');
$cleared = $admin030->validateOptions(['translation_service' => 'google', 'google_api_key' => '', '__wenpai_clear' => ['google_api_key']]);
check($cleared['google_api_key'] === '' && $cleared['baidu_secret_key'] === 'saved-baidu-secret', 'clear checkbox empties only that secret in one sanitize pass');
check(!array_key_exists('__wenpai_clear', $cleared), 'the clear marker is not stored in the option');

$pt_html = $fw->field_html('enabled_post_types');
check(preg_match('/value="post" checked/', $pt_html) && preg_match('/value="product" checked/', $pt_html) && !preg_match('/value="page" checked/', $pt_html), 'multiselect reads the saved 1.3.x post type list');
check(strpos($pt_html, 'name="wpslug_options[enabled_post_types][]" value=""') !== false, 'multiselect posts an empty sentinel so unticking all still submits');
$pt_saved = $admin030->validateOptions(['enabled_post_types' => ['', 'page', 'bogus', 'post']]);
check($pt_saved['enabled_post_types'] === ['page', 'post'], 'multiselect saves a plain list of known post types, as before');
$pt_none = $admin030->validateOptions(['enabled_post_types' => ['']]);
check($pt_none['enabled_post_types'] === [], 'unticking every post type stores an empty list, which means every post type (as the hint says)');
check($admin030->validateOptions(['enabled_post_types' => ['bogus']])['enabled_post_types'] === ['post', 'page'] && $admin030->validateOptions(['enabled_taxonomies' => ['']])['enabled_taxonomies'] === [], 'only unknown post types fall back to the defaults; unticked taxonomies also mean all');
$tax_saved = $admin030->validateOptions(['enabled_taxonomies' => ['', 'post_tag']]);
check($tax_saved['enabled_taxonomies'] === ['post_tag'], 'taxonomy multiselect keeps the plain list shape');

$matrix_html = $fw->field_html('post_type_modes');
check(preg_match('/name="wpslug_options\[post_type_modes\]\[product\]".*?value="semantic_pinyin" selected/s', $matrix_html) === 1, 'matrix reads the saved post_type => feature map');
check(preg_match('/name="wpslug_options\[post_type_modes\]\[post\]".*?value="inherit" selected/s', $matrix_html) === 1, 'matrix shows rows without an override as inherit');
$matrix_saved = $admin030->validateOptions(['post_type_modes' => ['post' => 'inherit', 'product' => 'pinyin', 'bogus' => 'pinyin', 'page' => 'nope']]);
check($matrix_saved['post_type_modes'] === ['product' => 'pinyin'], 'matrix saves only real overrides in the 1.3.x map shape');

$auto_html = $fw->field_html('auto_convert');
check(strpos($auto_html, 'data-wenpai-depends-on="wpslug_options[enable_conversion]"') !== false && strpos($auto_html, 'data-wenpai-depends-value="1"') !== false, 'auto convert follows the enable switch through depends_on');
check(strpos($auto_html, 'class="wenpai-switch"') !== false && strpos($auto_html, 'role="switch"') !== false, 'toggles use the kit switch');
check(strpos($google_html, 'data-wenpai-depends-on="wpslug_options[translation_service]"') !== false && strpos($google_html, 'data-wenpai-depends-value="google"') !== false, 'Google key follows translation service through depends_on');
check(strpos($fw->field_html('baidu_app_id'), 'data-wenpai-depends-value="baidu"') !== false, 'Baidu App ID follows translation service through depends_on');
$mode_html = $fw->field_html('conversion_mode');
check(strpos($mode_html, 'choice-cards') !== false && strpos($mode_html, '本插件按字转拼音。') !== false, 'conversion mode cards keep their one-line descriptions');
check(strpos($mode_html, 'data-wenpai-depends-on="wpslug_options[enable_conversion]"') !== false, 'conversion mode follows the enable switch');

$GLOBALS['wpslug_options']['conversion_mode'] = 'pinyin';
$GLOBALS['wpslug_options']['pinyin_format'] = 'first';
$GLOBALS['wpslug_options']['enable_seo_optimization'] = true;
check((new WPSlug_Settings())->shouldApplySEO() === false, 'server skips SEO in first-letter mode while keeping the saved SEO switch');
$seo_opts = array_merge((new WPSlug_Settings())->getOptions(), ['remove_stop_words' => true]);
check((new WPSlug_Optimizer())->optimize('the-quick-fox', $seo_opts) === 'the-quick-fox', 'optimizer does not apply stop words in first-letter mode');
$seo_opts['pinyin_format'] = 'full';
check((new WPSlug_Optimizer())->optimize('the-quick-fox', $seo_opts) === 'quick-fox', 'optimizer applies SEO again in full pinyin mode');
$no_service = (new WPSlug_Converter())->convert('文派素格', array_merge($seo_opts, ['conversion_mode' => 'translation', 'translation_service' => 'none']));
check($no_service === 'wen-pai-su-ge', 'translation mode without a service falls back to local pinyin (no auto-picked Google)');

$sections = $admin030->visibleSections(['conversion_mode' => 'pinyin', 'post_type_modes' => []]);
check(!in_array('translit', $sections, true) && !in_array('translate', $sections, true) && in_array('pinyin', $sections, true), 'advanced sections follow the saved mode (pinyin)');
check(in_array('translate', $admin030->visibleSections(['conversion_mode' => 'pinyin', 'post_type_modes' => ['post' => 'seo_slug']]), true), 'translation section shows when a post type uses translation');
check(in_array('translit', $admin030->visibleSections(['conversion_mode' => 'transliteration']), true), 'transliteration section shows in transliteration mode');

$js030 = file_get_contents(WPSLUG_PLUGIN_DIR . 'assets/admin.js');
$tpl030 = file_get_contents(WPSLUG_PLUGIN_DIR . 'templates/admin/page.php') . implode("\n", array_map('file_get_contents', array_merge([WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-admin.php'], glob(WPSLUG_PLUGIN_DIR . 'includes/admin/*.php') ?: [])));
check(strpos($js030, 'initResetSettings') === false && strpos($js030, 'confirm(') === false, 'admin.js has no confirm() reset with hard-coded defaults');
check(strpos($js030, 'wpslug-debug-checkboxes') === false && strpos($js030, 'wpslug-test-form-data') === false && strpos($js030, 'console.log') === false, 'admin.js has no debug buttons or console logging');
check(strpos($js030, 'wpslug-when-on') === false && strpos($js030, 'initTranslationServiceToggle') === false && strpos($js030, 'initConversionModeToggle') === false, 'hand-written show/hide JS is gone (kit depends_on)');
check(strpos($js030, '"checked", false') === false && strpos($js030, 'val("google")') === false, 'admin.js never changes saved values (SEO, translation service)');
check(strpos($js030, 'seo_first_letter') === false && strpos($js030, 'initSEOOptimizationToggle') === false && strpos($js030, 'initMediaSettings') === false && strpos($js030, 'prop("disabled"') === false, 'hand-written SEO and media disable JS is gone (kit depends_on mode disable)');
check(strpos($js030, 'wpslug-test-api') === false && strpos($js030, 'initApiTesting') === false && strpos($js030, 'wpslug_test_api') === false, 'hand-written Test Connection JS is gone (kit field action)');
$css030 = file_get_contents(WPSLUG_PLUGIN_DIR . 'assets/admin.css');
check(strpos($css030, 'wpslug-key-row') === false && strpos($css030, 'wpslug-test-api') === false && strpos($css030, 'wpslug-api-status') === false && strpos($css030, 'wpslug-seo-dependent') === false && strpos($css030, '.field.disabled') === false, 'dead CSS for the replaced hand-written pieces is gone');
check(strpos($tpl030, 'name="wpslug_options[') === false, 'templates have no hand-written wpslug_options controls');
$main030 = file_get_contents(WPSLUG_PLUGIN_DIR . 'wpslug.php');
$load_at = strpos($main030, 'require_once WPSLUG_PLUGIN_DIR . "lib/wenpai-admin-ui/php/load.php";');
check($load_at !== false && $load_at < strpos($main030, 'class WPSlug'), 'kit load.php is required at plugin load time so its plugins_loaded@1 boot runs before options.php saves');
check(strpos($tpl030, 'renderToggle') === false && strpos($tpl030, 'wpslug-when-on') === false, 'old toggle buttons and when-on wrappers are gone');


// ---- Kit 0.3.0 components: field actions, disable-mode depends_on, status ----
function wp_create_nonce($action) { return 'nonce-' . $action; }
function register_setting($group, $option, $args = []) { $GLOBALS['wpslug_registered'][$option] = $args; }
function check_ajax_referer($action, $arg = false, $die = true) { return ($GLOBALS['wpslug_nonce_ok'] ?? true) && $action === 'wpslug_test_api'; }
class WPSlug_Test_Json extends Exception { public $success; public $data; public $status; public function __construct($success, $data, $status) { parent::__construct('json'); $this->success = $success; $this->data = $data; $this->status = $status; } }
function wp_send_json_success($data = null, $status = null) { throw new WPSlug_Test_Json(true, $data, $status); }
function wp_send_json_error($data = null, $status = null) { throw new WPSlug_Test_Json(false, $data, $status); }
$ajax_call = function ($post) {
    $_POST = $post;
    foreach ($GLOBALS['wpslug_hooks']['action']['wp_ajax_wpslug_test_api'] ?? [] as $cb) {
        try { $cb(); } catch (WPSlug_Test_Json $j) { $_POST = []; return $j; }
    }
    $_POST = [];
    return null;
};

check(!method_exists($admin030, 'keyFieldWithTest') && !method_exists($admin030, 'ajaxTestApi'), 'hand-written key row and wpslug_test_api handler are gone');
check(strpos($tpl030, 'wpslug-test-api') === false && strpos($tpl030, 'wpslug-key-row') === false && strpos($tpl030, 'wpslug-seo-dependent') === false && strpos($tpl030, 'wpslug-wpmind-status') === false, 'templates have no hand-written test button, SEO wrappers or WPMind block');

$google_html = $fw->field_html('google_api_key');
$google_row = strpos($google_html, 'field-ctl-row wenpai-field__row');
$google_input = strpos($google_html, '<input type="password"');
$google_button = strpos($google_html, '<button type="button" class="btn btn-secondary" hidden data-wenpai-action="wpslug_test_api"');
check($google_row !== false && $google_input !== false && $google_button !== false && $google_row < $google_input && $google_input < $google_button, 'Test Connection is a kit field action on the same row as the Google key input');
check(strpos($google_html, 'data-wenpai-busy="Testing"') !== false && strpos($google_html, 'Testing…') === false && strpos($google_html, 'Testing...') === false, 'busy text is passed without an ellipsis (the kit appends it)');
check(strpos($google_html, 'data-wenpai-nonce="nonce-wpslug_test_api"') !== false, 'action button carries a nonce for wpslug_test_api');
check(strpos($google_html, 'data-wenpai-data="' . esc_attr('{"service":"google"}') . '"') !== false && strpos($google_html, 'data-wenpai-include="' . esc_attr('["wpslug_options[google_api_key]"]') . '"') !== false, 'Google action sends the service and the key field');
check(strpos($google_html, 'data-wenpai-requires-note="Enter the API key first."') !== false && strpos($google_html, 'saved-google-key') === false, 'Google action is disabled until a key is typed or saved, and never echoes the key');
$baidu_html = $fw->field_html('baidu_secret_key');
check(strpos($baidu_html, 'data-wenpai-include="' . esc_attr('["wpslug_options[baidu_app_id]","wpslug_options[baidu_secret_key]"]') . '"') !== false && strpos($baidu_html, esc_attr('{"service":"baidu"}')) !== false, 'Baidu action sends App ID and Secret Key');

$admin030->registerSettings();
check(count($GLOBALS['wpslug_hooks']['action']['wp_ajax_wpslug_test_api'] ?? []) === 1, 'wp_ajax_wpslug_test_api is registered once, through the kit ajax_action()');
$GLOBALS['wpslug_nonce_ok'] = false;
$denied = $ajax_call(['service' => 'google']);
$GLOBALS['wpslug_nonce_ok'] = true;
check($denied && !$denied->success && $denied->status === 403, 'Test Connection rejects a bad nonce with 403');
$GLOBALS['wpslug_can'] = false;
$denied = $ajax_call(['service' => 'google']);
unset($GLOBALS['wpslug_can']);
check($denied && !$denied->success && $denied->status === 403, 'Test Connection requires manage_options');
$GLOBALS['wpslug_remote_args'] = null;
$ok = $ajax_call(['service' => 'google', 'wpslug_options' => ['google_api_key' => '']]);
check($ok && $ok->success && $ok->data['message'] === 'Connected.', 'Google test succeeds with the saved key when the input is empty');
check(($GLOBALS['wpslug_remote_args']['body']['key'] ?? '') === 'saved-google-key', 'an empty key input tests the saved key (server side only)');
$ajax_call(['service' => 'google', 'wpslug_options' => ['google_api_key' => 'typed-google-key']]);
check(($GLOBALS['wpslug_remote_args']['body']['key'] ?? '') === 'typed-google-key', 'a typed, unsaved key is tested without saving it');
check($GLOBALS['wpslug_options']['google_api_key'] === 'saved-google-key', 'Test Connection does not save the typed key');
$GLOBALS['wpslug_remote_failure'] = true;
$bad = $ajax_call(['service' => 'google']);
check($bad && !$bad->success && $bad->data['message'] === 'Could not connect to Google Translate. Please check the key.', 'Google failure names the service (WP_Error message, not action_failed)');
$GLOBALS['wpslug_remote_failure'] = false;
$bad = $ajax_call(['service' => 'baidu']);
check($bad && !$bad->success && $bad->data['message'] === 'Could not connect to Baidu Translate. Please check the key.', 'Baidu failure (fallback pinyin answer) is reported as a failure that names the service');
$GLOBALS['wpslug_remote_body'] = '{"trans_result":[{"src":"你好","dst":"Hello"}]}';
$ok = $ajax_call(['service' => 'baidu']);
unset($GLOBALS['wpslug_remote_body']);
check($ok && $ok->success, 'Baidu test succeeds when the service answers');
$none = $admin030->testApi('google', ['google_api_key' => '']);
check($none instanceof WP_Error && $none->get_error_message() === 'Enter the API key first.', 'missing Google key is reported with the requires note');
check($admin030->testApi('bogus') instanceof WP_Error, 'unknown service is rejected');

// Disable-mode depends_on (SEO, media): reason shown, saved value kept.
$seo_tree = function ($id) use ($fields) { return $fields[$id]['depends_on']; };
check(($seo_tree('smart_punctuation')['mode'] ?? '') === 'disable' && ($seo_tree('seo_max_words')['mode'] ?? '') === 'disable' && ($seo_tree('enable_seo_optimization')['mode'] ?? '') === 'disable', 'SEO fields use kit depends_on mode disable');
check(($seo_tree('media_conversion_mode')['mode'] ?? '') === 'disable' && ($seo_tree('media_file_prefix')['mode'] ?? '') === 'disable' && ($seo_tree('preserve_media_extension')['mode'] ?? '') === 'disable', 'media fields use kit depends_on mode disable');
$sp_html = $fw->field_html('smart_punctuation');
check(strpos($sp_html, 'data-wenpai-depends="') !== false && strpos($sp_html, '&quot;mode&quot;:&quot;disable&quot;') !== false && strpos($sp_html, 'class="wenpai-field__reason"') !== false, 'SEO field prints the kit disable tree and a reason slot');
check(strpos($sp_html, 'SEO optimization is off. Turn it on to use this.') !== false && strpos($sp_html, 'Not available with first-letter pinyin.') !== false, 'SEO reasons: first-letter pinyin, then SEO switch off');
check(strpos($fw->field_html('stop_words_list'), 'Stop word removal is off. Turn it on to use this.') !== false, 'stop word fields also wait for stop word removal');
$mp_html = $fw->field_html('media_file_prefix');
check(strpos($mp_html, 'data-wenpai-depends-on="wpslug_options[disable_file_convert]"') !== false && strpos($mp_html, 'data-wenpai-depends-not') !== false && strpos($mp_html, 'data-wenpai-depends-mode="disable"') !== false && strpos($mp_html, 'data-wenpai-depends-reason="Automatic file name conversion is disabled.') !== false, 'media fields are disabled with a reason while file conversion is off');
$base_vals = (new WPSlug_Settings())->getOptions();
$off = $fw->inactive_fields(array_merge($base_vals, ['conversion_mode' => 'pinyin', 'pinyin_format' => 'first', 'enable_conversion' => true]));
check(($off['enable_seo_optimization'] ?? '') === 'disable' && ($off['smart_punctuation'] ?? '') === 'disable', 'first-letter pinyin disables the SEO group, including its switch');
$off = $fw->inactive_fields(array_merge($base_vals, ['conversion_mode' => 'translation', 'pinyin_format' => 'first', 'enable_conversion' => true, 'enable_seo_optimization' => true]));
check(!isset($off['enable_seo_optimization']) && !isset($off['smart_punctuation']), 'first-letter format only matters in local pinyin mode');
$off = $fw->inactive_fields(array_merge($base_vals, ['pinyin_format' => 'full', 'enable_seo_optimization' => false]));
check(!isset($off['enable_seo_optimization']) && ($off['remove_stop_words'] ?? '') === 'disable' && ($off['stop_words_list'] ?? '') === 'disable', 'SEO switch off disables its dependents but not itself');
$GLOBALS['wpslug_options']['pinyin_format'] = 'full';
$GLOBALS['wpslug_options']['smart_punctuation'] = true;
$GLOBALS['wpslug_options']['media_file_prefix'] = 'img-';
$kept_seo = $admin030->validateOptions(['enable_seo_optimization' => '0', 'smart_punctuation' => '0']);
check($kept_seo['enable_seo_optimization'] === false && $kept_seo['smart_punctuation'] === true, 'a disabled SEO field keeps its saved value (the switch hidden 0 does not turn it off)');
$kept_media = $admin030->validateOptions(['disable_file_convert' => '1', 'media_file_prefix' => '']);
check($kept_media['disable_file_convert'] === true && $kept_media['media_file_prefix'] === 'img-', 'a disabled media field keeps its saved value');
$strict_evil = $admin030->validateOptions(['disable_file_convert' => '0', 'media_file_prefix' => '../../evil-']);
check($strict_evil['media_file_prefix'] === 'evil-', 'kit schema save strictly sanitizes media_file_prefix (../../evil- -> evil-)');
$strict_img = $admin030->validateOptions(['disable_file_convert' => '0', 'media_file_prefix' => 'img_']);
check($strict_img['media_file_prefix'] === 'img_', 'kit schema save preserves safe media_file_prefix (img_ -> img_)');
$GLOBALS['wpslug_options']['enable_seo_optimization'] = true;
// Read-only WPMind status field.
check($fields['wpmind_status']['type'] === 'status', 'WPMind block is the kit status field');
$ws_html = $fw->field_html('wpmind_status');
check(strpos($ws_html, 'class="pill ok"') !== false && strpos($ws_html, '>已联动<') !== false && strpos($ws_html, 'admin.php?page=wpmind') !== false && strpos($ws_html, 'aria-labelledby="wenpai-f-wpslug_options-wpmind_status-label wenpai-f-wpslug_options-wpmind_status-pill"') !== false, 'WPMind status: pill, link to its settings, label + pill read together');
check(strpos($ws_html, 'data-wenpai-depends-value="wpmind"') !== false && strpos($ws_html, 'name=') === false, 'WPMind status follows translation_service and submits nothing');
$st_off = (new WPSlug_Settings())->getWpmindStatus();
check($st_off['level'] === 'ok', 'status reflects wpmind_is_available()');

// Saved-option compatibility with main 0391cf6: same keys, no status key stored.
$saved030 = $admin030->validateOptions([]);
check(array_keys($saved030) === array_keys((new WPSlug_Settings())->getDefaults()) && !array_key_exists('wpmind_status', $saved030), 'stored option keys are exactly the 1.3.x defaults (status field not stored)');

$page_src = file_get_contents(WPSLUG_PLUGIN_DIR . 'templates/admin/page.php');
check(strpos($page_src, '"Save Changes"') === false && substr_count($page_src, '"保存设置"') === 2, 'every settings tab saves with 保存设置');
check(strpos($page_src, '把本插件的设置恢复为默认值，不可撤销。') !== false, 'reset card subtitle says what is reset');
check(strpos($fields['enabled_post_types']['desc'], 'If none are selected') !== false && strpos($fields['enabled_taxonomies']['desc'], 'If none are selected') !== false, 'post type and taxonomy hints say what none selected means');
