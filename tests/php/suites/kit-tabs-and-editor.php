<?php

// ---- Per-tab save (kit tab marker + nonce): saving one form never touches another ----
function wp_verify_nonce($nonce, $action) { return $nonce === 'nonce-' . $action ? 1 : false; }
function add_settings_error($setting, $code, $message, $type = 'error') { $GLOBALS['wpslug_settings_errors'][] = ['setting' => $setting, 'code' => $code, 'message' => $message, 'type' => $type]; }
function esc_html_e($text, $domain = null) { echo esc_html__($text, $domain); }
$tab_map = WPSlug_Settings::fieldTabs();
$tab_ids = array_values(array_unique($tab_map));
check($tab_ids === ['simple', 'pinyin', 'translit', 'translate', 'seo', 'media', 'types'], 'every settings form has a kit tab: simple page plus the six advanced sections');
$untabbed = array_diff(array_keys((new WPSlug_Settings())->getDefaults()), array_keys($tab_map));
check(array_values($untabbed) === ['max_length'], 'every stored field is in a tab except max_length, which no page shows');
foreach ($tab_map as $id => $t) {
    if ($fields[$id]['tab'] !== $t) { check(false, "schema tab of {$id}"); }
}
check($fields['wpmind_status']['tab'] === 'translate', 'schema carries each field\'s tab (WPMind status on translate)');

// Kit 0.10 group contract: advanced-section fields carry 'group' = section id;
// simple-tab and untabbed fields have none. field_html() then prints
// data-wenpai-group and hides fields of other ?section= values server-side.
check($fields['smart_punctuation']['group'] === 'seo' && $fields['media_conversion_mode']['group'] === 'media' && $fields['wpmind_status']['group'] === 'translate', 'advanced fields carry their section as group');
check($fields['auto_convert']['group'] === '' && $fields['conversion_mode']['group'] === '' && $fields['max_length']['group'] === '', 'simple-tab and untabbed fields have no group');
$pinyin_field_html = $fw->field_html('pinyin_format');
check(strpos($pinyin_field_html, 'data-wenpai-group="pinyin"') !== false && strpos($pinyin_field_html, 'data-wenpai-view-hidden') === false, 'field of the fallback section is not view-hidden without ?section=');
$seo_field_html = $fw->field_html('smart_punctuation');
check(strpos($seo_field_html, 'data-wenpai-group="seo"') !== false && strpos($seo_field_html, 'data-wenpai-view-hidden') !== false && strpos($seo_field_html, ' hidden') !== false, 'field of another section is view-hidden server-side');
$_GET['section'] = 'seo';
$seo_field_html = $fw->field_html('smart_punctuation');
$media_field_html = $fw->field_html('media_conversion_mode');
unset($_GET['section']);
check(strpos($seo_field_html, 'data-wenpai-view-hidden') === false && strpos($media_field_html, 'data-wenpai-view-hidden') !== false, '?section=seo shows seo fields and keeps media fields view-hidden');

// Each form renders exactly the fields of its tab (else an unrendered checkbox would read as unticked).
$GLOBALS['wpslug_options'] = array_merge((new WPSlug_Settings())->getDefaults(), ['conversion_mode' => 'translation', 'translation_service' => 'google']);
$renderers = ['pinyin' => 'renderPinyinSettings', 'translit' => 'renderTransliterationSettings', 'translate' => 'renderTranslationSettings', 'seo' => 'renderSEOSettings', 'media' => 'renderMediaSettings', 'types' => 'renderAdvancedSettings'];
foreach ($renderers as $t => $method) {
    $rm = new ReflectionMethod($admin030, $method);
    $rm->setAccessible(true);
    ob_start(); $rm->invoke($admin030, $GLOBALS['wpslug_options']); $html = ob_get_clean();
    preg_match_all('/name="wpslug_options\[([a-z_]+)\]/', $html, $mm);
    $rendered = array_values(array_unique(array_diff($mm[1], ['__wenpai_clear'])));
    $expected = array_keys(array_filter($tab_map, function ($x) use ($t) { return $x === $t; }));
    sort($rendered); sort($expected);
    check($rendered === $expected, "advanced section {$t} renders exactly the fields of tab {$t} (" . implode(',', array_diff($expected, $rendered)) . ')');
}
$page_src = file_get_contents(WPSLUG_PLUGIN_DIR . 'templates/admin/page.php');
$simple_src = substr($page_src, strpos($page_src, '<?php if ("simple" === $mode) : ?>'), strpos($page_src, '<?php else : ?>', strpos($page_src, '<?php if ("simple" === $mode) : ?>')) - strpos($page_src, '<?php if ("simple" === $mode) : ?>'));
$simple_missing = array_filter(array_keys(array_filter($tab_map, function ($x) { return $x === 'simple'; })), function ($id) use ($simple_src) { return strpos($simple_src, '"' . $id . '"') === false; });
check($simple_missing === [], 'simple page renders every field of tab simple (' . implode(',', $simple_missing) . ')');
check(strpos($page_src, 'wpslug_current_tab') === false && substr_count($page_src, 'tab_input_html(') === 1 && strpos($page_src, 'tab_input_html("advanced" === $mode ? $section : "simple")') !== false, 'the settings form prints the kit tab marker once: simple, or the open advanced section');
$marker = $fw->tab_input_html('seo');
check(strpos($marker, 'name="wpslug_options[__wenpai_tab]" value="seo"') !== false && strpos($marker, 'name="wpslug_options[__wenpai_tab_nonce]" value="nonce-wenpai_tab_wpslug_options_seo"') !== false, 'tab marker carries a per-tab nonce');

// Non-default values on every tab, including secrets, multiselects and the matrix.
$tab_base = array_merge((new WPSlug_Settings())->getDefaults(), [
    'enable_conversion' => true, 'conversion_mode' => 'translation', 'auto_convert' => false, 'convert_on_publish_only' => false, 'force_lowercase' => false,
    'pinyin_format' => 'full', 'pinyin_separator' => '_', 'preserve_english' => false, 'preserve_numbers' => false,
    'transliteration_method' => 'basic',
    'translation_service' => 'google', 'translation_source_lang' => 'zh', 'translation_target_lang' => 'en', 'google_api_key' => 'G-KEY\\123', 'baidu_app_id' => '2026', 'baidu_secret_key' => 'BAIDU-SECRET',
    'enable_seo_optimization' => true, 'smart_punctuation' => false, 'mixed_content_optimization' => true, 'remove_stop_words' => true, 'seo_max_words' => 7, 'stop_words_list' => 'the,a',
    'disable_file_convert' => false, 'media_conversion_mode' => 'md5', 'media_file_prefix' => 'img-', 'preserve_media_extension' => false,
    'enabled_post_types' => ['post', 'product'], 'post_type_modes' => ['post' => 'seo_slug', 'product' => 'pinyin'], 'enabled_taxonomies' => ['category'], 'show_slug_column' => true,
    'max_length' => 80,
]);
// What the browser posts for a field: toggles as hidden 0 + checked 1, multiselects with the empty sentinel, secrets empty.
$as_posted = function ($id, $value) use ($fields) {
    $type = $fields[$id]['type'];
    if ($type === 'toggle') { return $value ? '1' : '0'; }
    if ($type === 'multiselect') { return array_merge([''], $value); }
    if ($type === 'secret') { return ''; }
    if ($type === 'matrix') { $rows = []; foreach (['post', 'page', 'product'] as $r) { $rows[$r] = $value[$r] ?? 'inherit'; } return $rows; }
    return is_int($value) ? (string) $value : $value;
};
// A different value per field, to see whether a field outside the saved tab moved.
$other_value = function ($id, $value) use ($fields) {
    $type = $fields[$id]['type'];
    if ($type === 'toggle') { return !$value; }
    if ($type === 'multiselect') { return []; }
    if ($type === 'matrix') { return []; }
    if ($type === 'secret') { return 'OTHER-SECRET'; }
    if ($type === 'number') { return 3; }
    $choices = $fields[$id]['choices'] instanceof Closure ? call_user_func($fields[$id]['choices'], $fields[$id]) : $fields[$id]['choices'];
    if (is_array($choices) && $choices !== []) { foreach (array_keys($choices) as $k) { if ((string) $k !== (string) $value) { return (string) $k; } } }
    return 'other-' . $value;
};
$changed_keys = function ($before, $after) { $out = []; foreach ($before as $k => $v) { if (!array_key_exists($k, $after) || $after[$k] !== $v) { $out[] = $k; } } return $out; };
foreach ($tab_ids as $t) {
    $own = array_keys(array_filter($tab_map, function ($x) use ($t) { return $x === $t; }));
    $marker_in = ['__wenpai_tab' => $t, '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_' . $t];
    // 1) Simple-page style form: only this tab's fields are posted, unchanged.
    $GLOBALS['wpslug_options'] = $tab_base;
    $in = $marker_in;
    foreach ($own as $id) { $in[$id] = $as_posted($id, $tab_base[$id]); }
    $out = $admin030->validateOptions($in);
    check($changed_keys($tab_base, $out) === [], "saving tab {$t} unchanged changes nothing anywhere (" . implode(',', $changed_keys($tab_base, $out)) . ')');
    check(!array_key_exists('__wenpai_tab', $out) && !array_key_exists('__wenpai_tab_nonce', $out), "tab {$t}: the marker is not stored");
    check(($GLOBALS['wpslug_transients']['wpslug_admin_tab'] ?? '') === $t, "tab {$t}: the saved form is remembered in the wpslug_admin_tab transient");
    // 2) Advanced-page style form: every section is in the form; other sections post different values.
    $in = $marker_in;
    foreach ($tab_base as $id => $v) {
        if ($id === 'max_length') { continue; }
        $in[$id] = in_array($id, $own, true) ? $as_posted($id, $v) : $as_posted($id, $other_value($id, $v));
        if (!in_array($id, $own, true) && $fields[$id]['type'] === 'secret') { $in[$id] = 'OTHER-SECRET'; }
    }
    $GLOBALS['wpslug_options'] = $tab_base;
    $out = $admin030->validateOptions($in);
    check($changed_keys($tab_base, $out) === [], "saving tab {$t} ignores values posted for every other tab (" . implode(',', $changed_keys($tab_base, $out)) . ')');
    // 3) Edits on the saved tab land; nothing outside it moves.
    $in = $marker_in;
    $edit = [];
    foreach ($own as $id) {
        $type = $fields[$id]['type'];
        if (in_array($type, ['toggle', 'multiselect', 'matrix'], true)) { $edit[$id] = $other_value($id, $tab_base[$id]); }
        $in[$id] = $as_posted($id, array_key_exists($id, $edit) ? $edit[$id] : $tab_base[$id]);
    }
    $GLOBALS['wpslug_options'] = $tab_base;
    $out = $admin030->validateOptions($in);
    $outside = array_values(array_diff($changed_keys($tab_base, $out), $own));
    check($outside === [], "editing tab {$t} leaves every other tab's toggles, multiselects, matrix and secrets as saved (" . implode(',', $outside) . ')');
    foreach ($edit as $id => $want) {
        if ($fields[$id]['depends_on'] !== [] && isset($fw->inactive_fields($out)[$id])) { continue; }
        if (!empty($fields[$id]['requires_plugin']) && class_exists('Wenpai_Admin_UI', false) && !Wenpai_Admin_UI::is_required_plugin_active($fields[$id]['requires_plugin'])) {
            check($out[$id] === $tab_base[$id], "tab {$t}: S2 locked field {$id} preserves stored value");
            continue;
        }
        if ($out[$id] !== $want) { check(false, "tab {$t}: edit of {$id} saved"); }
    }
}
// Explicit cases named in the QA report (N1).
$GLOBALS['wpslug_options'] = $tab_base;
$simple_save = $admin030->validateOptions(['__wenpai_tab' => 'simple', '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_simple', 'enable_conversion' => '1', 'conversion_mode' => 'translation', 'auto_convert' => '0', 'convert_on_publish_only' => '0', 'force_lowercase' => '1']);
check($simple_save['force_lowercase'] === true && $simple_save['show_slug_column'] === true && $simple_save['preserve_media_extension'] === false && $simple_save['remove_stop_words'] === true
    && $simple_save['enabled_post_types'] === ['post', 'product'] && $simple_save['enabled_taxonomies'] === ['category'] && $simple_save['post_type_modes'] === ['post' => 'seo_slug', 'product' => 'pinyin']
    && $simple_save['google_api_key'] === 'G-KEY\\123' && $simple_save['baidu_secret_key'] === 'BAIDU-SECRET' && $simple_save['max_length'] === 80, 'simple page save: advanced toggles, multiselects, matrix and secrets are untouched');
$GLOBALS['wpslug_options'] = $tab_base;
$seo_save = $admin030->validateOptions(['__wenpai_tab' => 'seo', '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_seo', 'enable_seo_optimization' => '1', 'smart_punctuation' => '1', 'mixed_content_optimization' => '0', 'remove_stop_words' => '1', 'seo_max_words' => '9', 'stop_words_list' => 'the']);
check($seo_save['smart_punctuation'] === true && $seo_save['mixed_content_optimization'] === false && $seo_save['seo_max_words'] === 9
    && $changed_keys($tab_base, $seo_save) === ['smart_punctuation', 'mixed_content_optimization', 'seo_max_words', 'stop_words_list'], 'SEO tab save writes only the SEO fields');
$GLOBALS['wpslug_options'] = $tab_base;
$types_none = $admin030->validateOptions(['__wenpai_tab' => 'types', '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_types', 'enabled_post_types' => [''], 'enabled_taxonomies' => [''], 'post_type_modes' => ['post' => 'seo_slug', 'page' => 'inherit', 'product' => 'pinyin'], 'show_slug_column' => '1']);
check($types_none['enabled_post_types'] === [] && $types_none['enabled_taxonomies'] === [] && $changed_keys($tab_base, $types_none) === ['enabled_post_types', 'enabled_taxonomies'], 'unticking every post type and taxonomy on the types tab stores [] (all) and changes nothing else');
$GLOBALS['wpslug_options'] = $types_none;
$tpl_settings = new WPSlug_Settings();
check($tpl_settings->isPostTypeEnabled('product') && $tpl_settings->isPostTypeEnabled('page') && $tpl_settings->isTaxonomyEnabled('product_cat'), 'an empty list really converts every post type and taxonomy');

// Forged, expired or swapped tab nonces write nothing and report tab_expired.
foreach ([
    'forged' => ['__wenpai_tab' => 'simple', '__wenpai_tab_nonce' => 'forged'],
    'expired' => ['__wenpai_tab' => 'seo', '__wenpai_tab_nonce' => ''],
    'swapped' => ['__wenpai_tab' => 'types', '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_seo'],
] as $case => $bad) {
    $GLOBALS['wpslug_options'] = $tab_base;
    $GLOBALS['wpslug_settings_errors'] = [];
    $in = $bad + ['enable_conversion' => '0', 'force_lowercase' => '1', 'smart_punctuation' => '1', 'enabled_post_types' => [''], 'post_type_modes' => [], 'google_api_key' => 'NEW', '__wenpai_clear' => ['baidu_secret_key'], 'show_slug_column' => '0'];
    $out = $admin030->validateOptions($in);
    $errs = array_values(array_filter($GLOBALS['wpslug_settings_errors'], function ($e) { return $e['code'] === 'wenpai_tab'; }));
    check($changed_keys($tab_base, $out) === [] && array_keys($out) === array_keys($tab_base), "{$case} tab nonce writes nothing (" . implode(',', $changed_keys($tab_base, $out)) . ')');
    check(count($errs) === 1 && $errs[0]['message'] === $settings->getFrameworkStrings()['tab_expired'] && $errs[0]['type'] === 'error', "{$case} tab nonce reports the WPSlug tab_expired message");
}
// Without a marker (update_option() from code, import, CLI) absent keys keep their saved value.
$GLOBALS['wpslug_options'] = $tab_base;
$partial = $admin030->validateOptions(['pinyin_separator' => '-']);
check($changed_keys($tab_base, $partial) === ['pinyin_separator'], 'a partial array without a tab marker changes only the keys it carries');
$GLOBALS['wpslug_options'] = $tab_base;

// ---- Kit v0.3.0 (a6ca430): workarounds removed, new kit features ----
// No conversion_mode mirror: the SEO section has no control for another tab's field.
$GLOBALS['wpslug_options'] = array_merge($tab_base, ['conversion_mode' => 'pinyin', 'pinyin_format' => 'first']);
$seo_rm = new ReflectionMethod($admin030, 'renderSEOSettings');
$seo_rm->setAccessible(true);
ob_start(); $seo_rm->invoke($admin030, $GLOBALS['wpslug_options']); $seo_first = ob_get_clean();
check(!method_exists($admin030, 'conversionModeMirror') && strpos($seo_first, 'data-wpslug-mirror') === false && strpos($seo_first, 'name="wpslug_options[conversion_mode]"') === false, 'advanced SEO section has no hidden conversion_mode mirror control');
// Cross-tab condition (conversion_mode lives on the simple page) rendered from saved values.
$sp_first = $fw->field_html('smart_punctuation');
check(strpos($sp_first, 'data-wenpai-dep-disabled') !== false && strpos($sp_first, 'is-disabled') !== false, 'saved local pinyin + first letters: SEO field is printed disabled (no JS needed)');
check(preg_match_all('/<input\b(?![^>]*\bdisabled\b)[^>]*name="wpslug_options\[smart_punctuation\]"/', $sp_first) === 0 && preg_match('/<input[^>]*type="hidden"[^>]*name="wpslug_options\[smart_punctuation\]"[^>]*disabled|<input[^>]*disabled[^>]*type="hidden"[^>]*name="wpslug_options\[smart_punctuation\]"/', $sp_first) === 1, 'disabled SEO switch submits nothing, hidden 0 included');
check(preg_match('~<p class="wenpai-field__reason"[^>]*>Not available with first-letter pinyin. Switch to full pinyin to turn it on.</p>~', $sp_first) === 1, 'reason is printed from saved values (not hidden)');
check(strpos($sp_first, esc_attr('"on":"wpslug_options[conversion_mode]"')) !== false && strpos($sp_first, esc_attr('"saved":false')) !== false, 'the conversion_mode condition carries its saved result for kit JS (trigger is on another tab)');
$GLOBALS['wpslug_options'] = array_merge($tab_base, ['conversion_mode' => 'translation', 'pinyin_format' => 'first']);
$sp_on = $fw->field_html('smart_punctuation');
check(strpos($sp_on, 'data-wenpai-dep-disabled') === false && strpos($sp_on, ' disabled') === false && strpos($sp_on, esc_attr('"saved":true')) !== false, 'saved translation mode: SEO field is enabled from saved values');
// Disabled fields keep the stored value; their (absent) submission is never sanitized.
$GLOBALS['wpslug_options'] = array_merge($tab_base, ['conversion_mode' => 'pinyin', 'pinyin_format' => 'first', 'smart_punctuation' => false, 'seo_max_words' => 7, 'stop_words_list' => 'the,a']);
$seo_disabled = $admin030->validateOptions(['__wenpai_tab' => 'seo', '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_seo']);
check($seo_disabled['smart_punctuation'] === false && $seo_disabled['enable_seo_optimization'] === true && $seo_disabled['seo_max_words'] === 7 && $seo_disabled['stop_words_list'] === 'the,a', 'saving the SEO tab while it is disabled (nothing submitted) keeps every stored value, not the defaults');
$GLOBALS['wpslug_options'] = array_merge($tab_base, ['disable_file_convert' => true, 'preserve_media_extension' => false]);
$media_disabled = $admin030->validateOptions(['__wenpai_tab' => 'media', '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_media', 'disable_file_convert' => '1']);
check($media_disabled['preserve_media_extension'] === false && $media_disabled['media_file_prefix'] === 'img-' && $media_disabled['media_conversion_mode'] === 'md5', 'disabled media fields keep their stored values (preserve extension stays off, not the default on)');
// Hidden fields (hide mode): kit 0.3.0 keeps the saved value for any field whose depends_on fails, whatever was posted.
$GLOBALS['wpslug_options'] = array_merge($tab_base, ['enable_conversion' => true, 'auto_convert' => true]);
$hidden_save = $admin030->validateOptions(['__wenpai_tab' => 'simple', '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_simple', 'enable_conversion' => '0', 'conversion_mode' => 'translation', 'auto_convert' => '0', 'convert_on_publish_only' => '0', 'force_lowercase' => '0']);
check($hidden_save['enable_conversion'] === false && $hidden_save['auto_convert'] === true && $hidden_save['conversion_mode'] === $tab_base['conversion_mode'], 'simple page: fields hidden by the enable switch keep their saved values (kit 0.3.0), only the switch itself is saved');
// Multi-line secrets are refused with WPSlug's string.
$GLOBALS['wpslug_options'] = $tab_base;
$GLOBALS['wpslug_settings_errors'] = [];
$ml = $admin030->validateOptions(['__wenpai_tab' => 'translate', '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_translate', 'translation_service' => 'google', 'translation_source_lang' => 'zh', 'translation_target_lang' => 'en', 'google_api_key' => "line1\nline2", 'baidu_app_id' => '2026', 'baidu_secret_key' => '']);
$ml_err = array_values(array_filter($GLOBALS['wpslug_settings_errors'], function ($e) { return $e['code'] === 'google_api_key'; }));
check($ml['google_api_key'] === 'G-KEY\\123' && count($ml_err) === 1 && $ml_err[0]['message'] === 'Could not save the key. Please enter a single-line value.', 'a multi-line key keeps the saved one and reports the WPSlug secret_multiline message');
check(strpos($fw->field_html('google_api_key'), 'data-wenpai-multiline="Could not save the key. Please enter a single-line value."') !== false, 'secret input carries the translated multi-line message for kit JS');
// WPMind status link: on-site in the current tab, off-site in a new tab with noopener.
$GLOBALS['wpslug_options'] = $tab_base;
$ws_on = $fw->field_html('wpmind_status');
check(strpos($ws_on, 'href="https://example.test/wp-admin/admin.php?page=wpmind">') !== false && strpos($ws_on, 'target=') === false, 'WPMind settings link (on-site) opens in the current tab');
$GLOBALS['wpslug_wpmind_available'] = false;
$ws_off = $fw->field_html('wpmind_status');
unset($GLOBALS['wpslug_wpmind_available']);
check(strpos($ws_off, 'href="https://wpcy.com/mind/') !== false && strpos($ws_off, 'target="_blank" rel="noopener noreferrer"') !== false && strpos($ws_off, '<span class="screen-reader-text">(opens in a new tab)</span>') !== false, 'Learn more link (off-site) opens in a new tab with noopener and a screen-reader note');
// Kit 0.3.0 claims core's settings_errors() on its pages (S7/S8), so WPSlug no longer hides core notices itself.
check(!method_exists($admin030, 'hideDefaultNotices'), 'WPSlug no longer injects CSS to hide core settings notices (kit 0.3.0 claims them)');
check(substr_count($main030, 'lib/wenpai-admin-ui/php/load.php') === 1, 'kit load.php is required exactly once, at plugin load time');
check(version_compare(trim(file_get_contents(WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/VERSION')), '0.4.0', '>='), 'vendored kit is 0.4.0 or newer');
check(strpos(file_get_contents(WPSLUG_PLUGIN_DIR . 'lib/wenpai-admin-ui/php/load.php'), "add_action( 'plugins_loaded', 'wenpai_admin_ui_complete', 2 )") !== false, 'vendored load.php completes Menu/Settings after an older copy boots (kit #24)');
// Action results carry the WP_Error code for kit JS (data-wenpai-code / wenpai:action).
$res = Wenpai_Admin_Settings::action_result($admin030->testApi('bogus'));
check($res['ok'] === false && $res['code'] === 'wpslug_invalid_service' && $res['message'] !== '', 'Test Connection errors pass their WP_Error code to kit JS');
$GLOBALS['wpslug_options'] = $tab_base;
$kit_keys = array_keys(Wenpai_Admin_Settings::default_strings());
$our_keys = array_keys($settings->getFrameworkStrings());
check(array_diff($kit_keys, $our_keys) === [], 'WPSlug translates every kit string (missing: ' . implode(', ', array_diff($kit_keys, $our_keys)) . ')');
check(substr($settings->getFrameworkStrings()['action_busy'], -3) !== '…', 'action_busy has no ellipsis (kit JS appends one)');
$page_tpl = file_get_contents(WPSLUG_PLUGIN_DIR . 'templates/admin/page.php');
check(substr_count($page_tpl, '"new_tab_label" => __("(opens in a new tab)", "wpslug")') === 2, 'Shell open() and close() get the translated new-tab hint (kit default is fixed Chinese)');
// ---- Block editor sidebar panel: core Button/Flex, no hand-rolled spacing ----
$editor_js = file_get_contents(WPSLUG_PLUGIN_DIR . 'assets/editor.js');
$editor_css = file_get_contents(WPSLUG_PLUGIN_DIR . 'assets/editor.css');
check(strpos($editor_js, 'isSecondary') === false && strpos($editor_js, 'isPrimary') === false, 'block panel buttons use the Button variant prop, not deprecated isSecondary/isPrimary');
check(substr_count($editor_js, 'variant: "secondary",' . "\n" . '                __next40pxDefaultSize: true,') === 2, 'both preview buttons are secondary at the 40px core size');
check(preg_match('/className: "wpslug-block-actions",\s+justify: "flex-start",\s+align: "center",\s+gap: 2,\s+wrap: true,/', $editor_js) === 1, 'preview buttons sit in a core Flex row: centered, 8px gap, wraps in a narrow sidebar');
check(strpos($editor_css, '.components-button + .components-button') === false, 'no margin hack between sidebar buttons (it pushed the second one down)');
// ---- Setting show_editor_panel: block editor panel is opt-in (default off) ----
if (!defined('WPSLUG_PLUGIN_URL')) { define('WPSLUG_PLUGIN_URL', 'https://example.test/wp-content/plugins/wpslug/'); }
if (!function_exists('wp_enqueue_script')) {
    function wp_register_script($handle, ...$args) { $GLOBALS['wpslug_assets']['register_script'][] = $handle; return true; }
    function wp_register_style($handle, ...$args) { $GLOBALS['wpslug_assets']['register_style'][] = $handle; return true; }
    function wp_enqueue_script($handle, $src = '', $deps = [], $ver = false, $in_footer = false) { $GLOBALS['wpslug_assets']['script'][$handle] = $deps; }
    function wp_enqueue_style($handle, $src = '', $deps = [], $ver = false) { $GLOBALS['wpslug_assets']['style'][$handle] = $src; }
    function wp_localize_script($handle, $name, $data) { $GLOBALS['wpslug_assets']['localize'][$handle] = $name; return true; }
}
$panel_settings = new WPSlug_Settings();
check($panel_settings->getDefaults()['show_editor_panel'] === false, 'show_editor_panel defaults to off for new installs');
$GLOBALS['wpslug_options'] = $tab_base;
unset($GLOBALS['wpslug_options']['show_editor_panel']);
check((new WPSlug_Settings())->getOptions()['show_editor_panel'] === false, 'existing installs without the key read show_editor_panel as off');
check($fields['show_editor_panel']['type'] === 'toggle' && $fields['show_editor_panel']['tab'] === 'types' && $fields['show_editor_panel']['default'] === false, 'show_editor_panel is a kit toggle on the post types & display section');
$GLOBALS['wpslug_assets'] = [];
$panel_admin = new WPSlug_Admin();
$panel_admin->enqueueBlockEditorAssets();
check($GLOBALS['wpslug_assets'] === [], 'panel off: enqueue_block_editor_assets registers, enqueues and localizes nothing');
$GLOBALS['wpslug_options']['show_editor_panel'] = true;
$GLOBALS['wpslug_assets'] = [];
$panel_admin->enqueueBlockEditorAssets();
check(isset($GLOBALS['wpslug_assets']['script']['wpslug-editor'], $GLOBALS['wpslug_assets']['style']['wpslug-editor']) && in_array('wp-edit-post', $GLOBALS['wpslug_assets']['script']['wpslug-editor'], true) && ($GLOBALS['wpslug_assets']['localize']['wpslug-editor'] ?? '') === 'wpslugEditor', 'panel on: the block editor script, style and strings are enqueued');
$GLOBALS['wpslug_options']['enable_conversion'] = false;
$GLOBALS['wpslug_assets'] = [];
$panel_admin->enqueueBlockEditorAssets();
check($GLOBALS['wpslug_assets'] === [], 'panel on but plugin disabled: still nothing enqueued');
$sp = $fields['show_editor_panel']['sanitize'];
check($sp('1') === true && $sp('0') === false && $sp('') === false && $sp(null) === false && $sp(true) === true && $sp('yes') === false && $sp(['1']) === false, 'show_editor_panel sanitizes to a strict bool');
$GLOBALS['wpslug_options'] = $tab_base;
$panel_on = $admin030->validateOptions(['__wenpai_tab' => 'types', '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_types', 'enabled_post_types' => ['post'], 'enabled_taxonomies' => ['category'], 'post_type_modes' => [], 'show_slug_column' => '1', 'show_editor_panel' => '1']);
check($panel_on['show_editor_panel'] === true, 'saving the types section with the toggle ticked stores bool true');
$GLOBALS['wpslug_options'] = array_merge($tab_base, ['show_editor_panel' => true]);
$panel_off = $admin030->validateOptions(['__wenpai_tab' => 'types', '__wenpai_tab_nonce' => 'nonce-wenpai_tab_wpslug_options_types', 'enabled_post_types' => ['post'], 'enabled_taxonomies' => ['category'], 'post_type_modes' => [], 'show_slug_column' => '1', 'show_editor_panel' => '0']);
check($panel_off['show_editor_panel'] === false, 'unticking the toggle stores bool false');
check((new WPSlug_Settings())->validateOptionsLegacy(['show_editor_panel' => 'true'])['show_editor_panel'] === true && (new WPSlug_Settings())->validateOptionsLegacy([])['show_editor_panel'] === false, 'legacy validation also casts show_editor_panel to bool, default off');
$GLOBALS['wpslug_options'] = $tab_base;
// ---- 「获取 API 密钥」 off-site links: new tab with noopener noreferrer and a screen-reader note ----
$GLOBALS['wpslug_options'] = array_merge($tab_base, ['translation_service' => 'google']);
$tr_m = new ReflectionMethod($admin030, 'renderTranslationSettings');
$tr_m->setAccessible(true);
ob_start(); $tr_m->invoke($admin030, $GLOBALS['wpslug_options']); $tr_html = ob_get_clean();
$get_key_links = [];
preg_match_all('#<a href="(https://(?:cloud\.google\.com|fanyi-api\.baidu\.com)[^"]*)"([^>]*)>(.*?)</a>#s', $tr_html, $gk, PREG_SET_ORDER);
check(count($gk) === 2, 'translation tab has the Google and Baidu Get API Key links');
foreach ($gk as $g) {
    check(strpos($g[2], 'target="_blank"') !== false && strpos($g[2], 'rel="noopener noreferrer"') !== false && strpos($g[3], '<span class="screen-reader-text">(opens in a new tab)</span>') !== false, 'Get API Key link ' . $g[1] . ' opens in a new tab with noopener noreferrer and the translated new-tab note');
}
$GLOBALS['wpslug_options'] = $tab_base;
