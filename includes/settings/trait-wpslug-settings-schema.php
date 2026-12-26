<?php
/**
 * WPSlug Settings field schema, tabs, WPMind status, and choices.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Settings_Schema_Trait
{
    /**
     * Declarative schema for Wenpai_Admin_Settings (kit 0.3.0).
     * Defaults come from $this->defaults; sanitize reuses WPSlug_Validator so
     * stored shapes stay exactly as before (lists of names, post_type => feature).
     */
    public function getSchema()
    {
        $V = "WPSlug_Validator";
        $rules = [
            "conversion_mode" => function ($v) use ($V) { return $V::validateConversionMode($v); },
            "pinyin_separator" => function ($v) use ($V) { return $V::validateSelect($v, ["-", "_", ""], "-"); },
            "pinyin_format" => function ($v) use ($V) { return $V::validateSelect($v, ["full", "first"], "full"); },
            "transliteration_method" => function ($v) use ($V) { return $V::validateTransliterationMethod($v); },
            "translation_service" => function ($v) use ($V) { return $V::validateTranslationService($v); },
            "media_conversion_mode" => function ($v) use ($V) { return $V::validateSelect($v, ["normal", "md5", "none"], "normal"); },
            "translation_source_lang" => function ($v) use ($V) { return $V::validateLanguageCode($v) ?: "auto"; },
            "translation_target_lang" => function ($v) use ($V) { return $V::validateLanguageCode($v) ?: "en"; },
            "max_length" => function ($v) use ($V) { return $V::validateInteger($v, 0, 500); },
            "seo_max_words" => function ($v) use ($V) { return $V::validateInteger($v, 1, 30); },
            "enabled_post_types" => function ($v) use ($V) { return $V::validatePostTypes($v); },
            "post_type_modes" => function ($v) use ($V) { return $V::validatePostTypeModes($v); },
            "enabled_taxonomies" => function ($v) use ($V) { return $V::validateTaxonomies($v); },
            "stop_words_list" => function ($v) use ($V) { return $V::validateTextarea($v); },
            "media_file_prefix" => function ($v) use ($V) { return $V::validateString($v, 50); },
            "google_api_key" => function ($v) use ($V) { return $V::validateApiKey($v); },
            "baidu_app_id" => function ($v) use ($V) { return $V::validateApiKey($v); },
            "baidu_secret_key" => function ($v) use ($V) { return $V::validateApiKey($v); },
        ];
        $when_on = ["field" => "enable_conversion", "value" => true];
        // SEO and media groups are disabled (not hidden) with a reason (kit
        // depends_on mode "disable"). A disabled field keeps its saved value.
        $not_first_letter = [
            "relation" => "OR",
            "reason" => __("Not available with first-letter pinyin. Switch to full pinyin to turn it on.", "wpslug"),
            "rules" => [
                ["field" => "conversion_mode", "value" => "pinyin", "not" => true],
                ["field" => "pinyin_format", "value" => "first", "not" => true],
            ],
        ];
        $seo_on = ["field" => "enable_seo_optimization", "value" => true, "reason" => __("SEO optimization is off. Turn it on to use this.", "wpslug")];
        $stop_words_on = ["field" => "remove_stop_words", "value" => true, "reason" => __("Stop word removal is off. Turn it on to use this.", "wpslug")];
        $seo_group = ["mode" => "disable", "rules" => [$not_first_letter, $seo_on]];
        $stop_words_group = ["mode" => "disable", "rules" => [$not_first_letter, $seo_on, $stop_words_on]];
        $media_on = [
            "mode" => "disable",
            "rules" => [
                ["field" => "disable_file_convert", "value" => true, "not" => true, "reason" => __("Automatic file name conversion is disabled. Turn off the switch above to use this.", "wpslug")],
            ],
        ];
        // Test Connection: kit field action, handled by WPSlug_Admin::testApiAction().
        $test_action = function ($service, array $include, $note) {
            return [
                "id" => "test",
                "label" => __("Test Connection", "wpslug"),
                "ajax" => "wpslug_test_api",
                // No ellipsis: the kit JS appends it.
                "busy" => __("Testing", "wpslug"),
                "include" => $include,
                "data" => ["service" => $service],
                "requires" => $include,
                "requires_note" => $note,
            ];
        };
        $settings = $this;
        $post_types = function () {
            return self::objectChoices(get_post_types(["public" => true], "objects"));
        };
        $post_type_rows = function () {
            return self::objectChoices(get_post_types(["public" => true], "objects"), true);
        };
        $taxonomies = function () {
            return self::objectChoices(get_taxonomies(["public" => true], "objects"));
        };
        $meta = [
            "enable_conversion" => [
                "label" => __("Enable Plugin", "wpslug"),
                "desc" => __("Enable automatic slug conversion for your content", "wpslug"),
            ],
            "conversion_mode" => [
                "type" => "choice",
                "label" => __("Conversion Mode", "wpslug"),
                "desc" => __("Choose local pinyin, semantic pinyin (XinSi AI), multi-language translation, or transliteration.", "wpslug"),
                "choices" => function () use ($settings) { return $settings->getConversionModeChoices(); },
                "depends_on" => $when_on,
            ],
            "auto_convert" => [
                "label" => __("Auto Convert", "wpslug"),
                "desc" => __("Automatically convert slugs when saving posts and terms", "wpslug"),
                "depends_on" => $when_on,
            ],
            "convert_on_publish_only" => [
                "label" => __("Convert on Publish Only", "wpslug"),
                "desc" => __("Only convert post slugs when status is publish or future (skips draft autosaves)", "wpslug"),
                "depends_on" => $when_on,
            ],
            "force_lowercase" => [
                "label" => __("Force Lowercase", "wpslug"),
                "desc" => __("Convert all slugs to lowercase for consistency", "wpslug"),
                "depends_on" => $when_on,
            ],
            "preserve_english" => ["label" => __("Preserve English letters in mixed content", "wpslug")],
            "preserve_numbers" => ["label" => __("Preserve numbers in slugs", "wpslug")],
            "pinyin_format" => ["type" => "select", "label" => __("Pinyin Format", "wpslug"), "desc" => __("Choose between full pinyin or first letters only. First letter mode creates very concise URLs and automatically disables SEO optimization.", "wpslug"), "choices" => ["full" => __("Full Pinyin (ni-hao)", "wpslug"), "first" => __("First Letter Only (n-h)", "wpslug")]],
            "pinyin_separator" => ["type" => "select", "label" => __("Word Separator", "wpslug"), "desc" => __("Choose the separator between pinyin words.", "wpslug"), "choices" => ["-" => __("Hyphen (-)", "wpslug"), "_" => __("Underscore (_)", "wpslug"), "" => __("No Separator", "wpslug")]],
            "transliteration_method" => ["type" => "select", "label" => __("Transliteration Method", "wpslug"), "desc" => __("Choose the transliteration method. iconv and Intl provide better accuracy if available.", "wpslug"), "choices" => function () use ($settings) { return $settings->getTransliterationMethods(); }],
            "translation_service" => ["type" => "select", "label" => __("Translation Service", "wpslug"), "desc" => __("Choose translation service. Useful for non-English content to generate English slugs.", "wpslug"), "choices" => function () use ($settings) { return $settings->getTranslationServices(); }],
            "translation_source_lang" => ["type" => "select", "label" => __("Source Language", "wpslug"), "desc" => __("Source language for translation. Auto-detect is recommended.", "wpslug"), "choices" => $this->getLanguages()],
            "translation_target_lang" => ["type" => "select", "label" => __("Target Language", "wpslug"), "desc" => __("Target language for translation. English is recommended for SEO.", "wpslug"), "choices" => $this->getLanguages()],
            "google_api_key" => [
                "type" => "secret",
                "label" => __("API Key", "wpslug"),
                "desc" => __("Enter your Google Translate API key.", "wpslug"),
                "depends_on" => ["field" => "translation_service", "value" => "google"],
                "actions" => [$test_action("google", ["google_api_key"], __("Enter the API key first.", "wpslug"))],
            ],
            "baidu_app_id" => [
                "label" => __("App ID", "wpslug"),
                "desc" => __("Enter your Baidu Translate App ID.", "wpslug"),
                "depends_on" => ["field" => "translation_service", "value" => "baidu"],
            ],
            "baidu_secret_key" => [
                "type" => "secret",
                "label" => __("Secret Key", "wpslug"),
                "desc" => __("Enter your Baidu Translate Secret Key.", "wpslug"),
                "depends_on" => ["field" => "translation_service", "value" => "baidu"],
                "actions" => [$test_action("baidu", ["baidu_app_id", "baidu_secret_key"], __("Enter the App ID and Secret Key first.", "wpslug"))],
            ],
            "wpcy_suite_sync" => [
                "label" => __("套件白标与站点诊断联动", "wpslug"),
                "desc" => __("继承文派叶子白标展示，并接入统一菜单与诊断。", "wpslug"),
                "requires_plugin" => "wp-china-yes",
                "requires_plugin_args" => [
                    "feature_desc" => __("启用文派叶子后解锁全套白标与统一诊断。", "wpslug"),
                    "active_desc" => __("已联动文派叶子，白标与诊断同步已就绪。", "wpslug"),
                    "cta_label" => __("了解文派叶子", "wpslug"),
                    "manage_label" => __("打开设置", "wpslug"),
                ],
            ],
            "wpmind_semantic_route" => [
                "label" => __("AI 语义拼音与多语言智能路由", "wpslug"),
                "desc" => __("复用文派心思模型路由执行语义拼音与多语言翻译。", "wpslug"),
                "requires_plugin" => "wpmind",
                "requires_plugin_args" => [
                    "feature_desc" => __("启用文派心思后解锁语义拼音与 AI 别名路由。", "wpslug"),
                    "active_desc" => __("已联动文派心思统一模型路由。", "wpslug"),
                    "cta_label" => __("了解文派心思", "wpslug"),
                    "manage_label" => __("打开设置", "wpslug"),
                ],
            ],
            "enabled_post_types" => [
                "type" => "multiselect",
                "label" => __("Post Types", "wpslug"),
                "desc" => __("Select post types to apply slug conversion. If none are selected, every post type is converted.", "wpslug"),
                "choices" => $post_types,
            ],
            "post_type_modes" => [
                "type" => "matrix",
                "label" => __("Default strategy per post type", "wpslug"),
                "desc" => __("Optional overrides per post type. Example: posts → multi-language translation; products → semantic pinyin (XinSi AI). Choose “use global” to follow the conversion mode above.", "wpslug"),
                "rows" => $post_type_rows,
                "row_label" => __("Post type", "wpslug"),
                "col_label" => __("Default feature", "wpslug"),
                "choices" => function () use ($settings) { return $settings->getPostTypeFeatures(); },
                "unset_value" => "inherit",
            ],
            "enabled_taxonomies" => [
                "type" => "multiselect",
                "label" => __("Taxonomies", "wpslug"),
                "desc" => __("Select taxonomies to apply slug conversion. If none are selected, every taxonomy is converted.", "wpslug"),
                "choices" => $taxonomies,
            ],
            "disable_file_convert" => ["label" => __("Disable automatic file name conversion for uploaded media", "wpslug"), "desc" => __("When checked, media files will not be converted automatically.", "wpslug")],
            "media_conversion_mode" => ["type" => "select", "label" => __("Media Conversion Mode", "wpslug"), "desc" => __("Choose how media file names should be processed. MD5 creates unique hashes for file names.", "wpslug"), "choices" => function () use ($settings) { return $settings->getMediaConversionModes(); }, "depends_on" => $media_on],
            "media_file_prefix" => ["label" => __("Media File Prefix", "wpslug"), "desc" => __("Optional prefix to add to all media file names (e.g., \"img-\", \"file-\").", "wpslug"), "depends_on" => $media_on],
            "preserve_media_extension" => ["label" => __("Always preserve the original file extension", "wpslug"), "desc" => __("Ensures file extensions are kept even when using MD5 conversion.", "wpslug"), "depends_on" => $media_on],
            "show_slug_column" => ["label" => __("Show slug column in post and page lists for easy reference", "wpslug")],
            "show_editor_panel" => ["label" => __("Show the slug preview panel in the block editor sidebar", "wpslug"), "desc" => __("Adds the AI and semantic pinyin preview buttons to the block editor sidebar. When off, the panel and its script are not loaded.", "wpslug")],
            "enable_seo_optimization" => ["label" => __("Enable SEO-friendly slug optimization", "wpslug"), "desc" => __("Apply SEO best practices to generated slugs.", "wpslug"), "depends_on" => ["mode" => "disable", "rules" => [$not_first_letter]]],
            "smart_punctuation" => ["label" => __("Intelligently handle punctuation marks", "wpslug"), "desc" => __("Convert colons, semicolons, and other punctuation to hyphens or remove them.", "wpslug"), "depends_on" => $seo_group],
            "mixed_content_optimization" => ["label" => __("Optimize mixed language and number content", "wpslug"), "desc" => __("Better handling of content mixing languages with numbers and English text.", "wpslug"), "depends_on" => $seo_group],
            "remove_stop_words" => ["label" => __("Remove common stop words from slugs", "wpslug"), "desc" => __('Remove words like "the", "a", "an", "and", etc. to create cleaner slugs.', "wpslug"), "depends_on" => $seo_group],
            "seo_max_words" => ["label" => __("Maximum Words", "wpslug"), "desc" => __("Maximum number of words to keep in slug for SEO optimization.", "wpslug"), "min" => 1, "max" => 30, "depends_on" => $stop_words_group],
            "stop_words_list" => ["type" => "textarea", "label" => __("Stop Words List", "wpslug"), "desc" => __("Comma-separated list of stop words to remove from slugs.", "wpslug"), "depends_on" => $stop_words_group],
        ];
        // Per-tab save (kit 'tab'): each settings form posts the kit tab marker
        // (tab_input_html()), so only that form's fields are written and every
        // other field keeps its saved value. Ids match the simple page and the
        // advanced sections in WPSlug_Admin. max_length is on no page, so it is
        // in no tab and is never written from a form.
        $tabs = self::fieldTabs();
        $schema = [];
        foreach ($this->defaults as $key => $default) {
            $m = isset($meta[$key]) ? $meta[$key] : [];
            if (is_bool($default)) {
                $type = "toggle";
                $fn = function ($v) use ($V) { return $V::validateBoolean($v); };
            } else {
                $type = is_int($default) ? "number" : (is_array($default) ? "multicheck" : "text");
                $fn = isset($rules[$key]) ? $rules[$key] : function ($v) use ($V) { return $V::validateString($v); };
            }
            $field = [
                "type" => isset($m["type"]) ? $m["type"] : $type,
                "default" => $default,
                "label" => isset($m["label"]) ? $m["label"] : $key,
                "desc" => isset($m["desc"]) ? $m["desc"] : "",
                "choices" => isset($m["choices"]) ? $m["choices"] : [],
                "min" => isset($m["min"]) ? $m["min"] : null,
                "max" => isset($m["max"]) ? $m["max"] : null,
                "depends_on" => isset($m["depends_on"]) ? $m["depends_on"] : [],
                "tab" => isset($tabs[$key]) ? $tabs[$key] : "",
                // Kit 0.10 group contract: advanced-section fields join the
                // ?section= view rules; simple-tab and untabbed fields have no group.
                "group" => isset($tabs[$key]) && "" !== $tabs[$key] && "simple" !== $tabs[$key] ? $tabs[$key] : "",
                // WPSlug validators keep the stored shapes of 1.3.x (see tests).
                "sanitize" => function ($v) use ($fn, $default) { return $fn(null === $v ? $default : $v); },
            ];
            foreach (["rows", "row_label", "col_label", "unset_value", "actions", "requires_plugin", "requires_plugin_args"] as $extra) {
                if (array_key_exists($extra, $m)) {
                    $field[$extra] = $m[$extra];
                }
            }
            $schema[$key] = $field;
        }
        // Read-only (kit "status" type): not submitted and not stored, so the
        // saved option keeps exactly the keys of $this->defaults.
        $schema["wpmind_status"] = [
            "type" => "status",
            "label" => __("WenPai XinSi", "wpslug"),
            "depends_on" => ["field" => "translation_service", "value" => "wpmind"],
            "status" => function () use ($settings) { return $settings->getWpmindStatus(); },
            "tab" => "translate",
            "group" => "translate",
        ];
        return $schema;
    }

    /**
     * Advanced settings sections (kit 0.10 group contract): id => meta used by
     * the settings template for the subnav and cards, and by getFramework()
     * for the 'sections' map. Order matters: pinyin is always first, which is
     * also the fallback section.
     *
     * @return array<string, array{label: string, icon: string, sub: string}>
     */
    public function advancedSections()
    {
        return [
            "pinyin" => [
                "label" => __("Pinyin", "wpslug"),
                "icon" => "flash",
                "sub" => __("Configure Chinese characters to Pinyin romanization.", "wpslug"),
            ],
            "translit" => [
                "label" => __("Transliteration", "wpslug"),
                "icon" => "map",
                "sub" => __("Convert foreign scripts (Cyrillic, Arabic, Greek) to Latin alphabet.", "wpslug"),
            ],
            "translate" => [
                "label" => __("Translation", "wpslug"),
                "icon" => "sparkle",
                "sub" => __("Use online translation services to convert text to English slugs.", "wpslug"),
            ],
            "seo" => [
                "label" => __("SEO Optimization", "wpslug"),
                "icon" => "equalizer",
                "sub" => __("Optimize slugs for better search engine performance and user experience.", "wpslug"),
            ],
            "media" => [
                "label" => __("Media Files", "wpslug"),
                "icon" => "image",
                "sub" => __("Configure how media file names are handled during upload.", "wpslug"),
            ],
            "types" => [
                "label" => __("Content Types", "wpslug"),
                "icon" => "server",
                "sub" => __("哪些文章类型和分类法参与转换。", "wpslug"),
            ],
        ];
    }

    /**
     * Advanced sections shown for the saved settings. Decided on the server
     * from saved values (no live switching): transliteration only when it is
     * the global mode; translation when it is the global mode or a post type
     * uses multi-language translation. Pinyin is the fallback of every mode,
     * so it always shows.
     *
     * @param array $options Saved options.
     * @return string[] Section ids.
     */
    public function visibleSections($options)
    {
        $mode = isset($options["conversion_mode"]) ? (string) $options["conversion_mode"] : "pinyin";
        $map = isset($options["post_type_modes"]) && is_array($options["post_type_modes"]) ? $options["post_type_modes"] : [];
        $ids = ["pinyin"];
        if ("transliteration" === $mode) {
            $ids[] = "translit";
        }
        if ("translation" === $mode || in_array("seo_slug", $map, true)) {
            $ids[] = "translate";
        }
        return array_merge($ids, ["seo", "media", "types"]);
    }

    /**
     * Settings form (kit tab) of every stored field: "simple" for the simple
     * page, otherwise the advanced section id. Each form renders exactly these
     * fields (tests/php/run.php checks it), so a ticked-off checkbox on the
     * saved form really means "empty" and nothing outside it is touched.
     *
     * @return array<string, string> Field id => tab id.
     */
    public static function fieldTabs()
    {
        $map = [
            "simple" => ["enable_conversion", "conversion_mode", "auto_convert", "convert_on_publish_only", "force_lowercase", "wpcy_suite_sync"],
            "pinyin" => ["pinyin_format", "pinyin_separator", "preserve_english", "preserve_numbers"],
            "translit" => ["transliteration_method"],
            "translate" => ["wpmind_semantic_route", "translation_service", "translation_source_lang", "translation_target_lang", "google_api_key", "baidu_app_id", "baidu_secret_key"],
            "seo" => ["enable_seo_optimization", "smart_punctuation", "mixed_content_optimization", "remove_stop_words", "seo_max_words", "stop_words_list"],
            "media" => ["disable_file_convert", "media_conversion_mode", "media_file_prefix", "preserve_media_extension"],
            "types" => ["enabled_post_types", "post_type_modes", "enabled_taxonomies", "show_slug_column", "show_editor_panel"],
        ];
        $out = [];
        foreach ($map as $tab => $ids) {
            foreach ($ids as $id) {
                $out[$id] = $tab;
            }
        }
        return $out;
    }

    /**
     * WPMind status for the read-only status field on the translation section.
     *
     * The on-site WPMind settings link opens in the current tab; the off-site
     * "Learn more" link opens in a new tab.
     *
     * @return array{level: string, text: string, desc: string[], link: array{url: string, label: string, target?: string}}
     */
    public function getWpmindStatus()
    {
        $wpmind_ready = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_available()
            : (function_exists("wpmind_is_available") && wpmind_is_available());
        $wpmind_installed = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_installed_active()
            : (defined("WPMIND_VERSION") || class_exists("\\WPMind\\WPMind", false) || class_exists("\\WPMind\\Plugin", false));
        $wpmind_url = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::wpmind_settings_url()
            : (function_exists("admin_url") ? admin_url("admin.php?page=wpmind") : "admin.php?page=wpmind"); // wenpai-lint-disable-line plugin-rules -- WPMind top-level hub fallback when suite/menu helper is absent.

        if ($wpmind_ready) {
            return [
                "level" => "ok",
                "text" => __("Active", "wpslug"),
                // Pill already says Active; keep one short line (matches overview card tone).
                "desc" => [
                    __("Top up and manage keys in WenPai XinSi. This page does not sell credits.", "wpslug"),
                ],
                "link" => [
                    "url" => $wpmind_url,
                    "label" => __("XinSi settings", "wpslug"),
                ],
            ];
        }

        if ($wpmind_installed) {
            return [
                "level" => "warn",
                "text" => __("待配置", "wpslug"),
                "desc" => [
                    __("已启用文派心思，配置模型通道后即可使用语义拼音与多语言翻译。", "wpslug"),
                ],
                "link" => [
                    "url" => $wpmind_url,
                    "label" => __("配置心思", "wpslug"),
                ],
            ];
        }

        $hide_links = class_exists("WPSlug_Suite_Integration", false)
            && !empty(WPSlug_Suite_Integration::display()["whitelabel"]);

        $status = [
            "level" => "warn",
            "text" => __("Not active", "wpslug"),
            "desc" => [
                __("WenPai XinSi is off. Local pinyin still works.", "wpslug"),
            ],
        ];
        if (!$hide_links) {
            $status["link"] = [
                "url" => "https://wpcy.com/mind/",
                "label" => __("Learn more", "wpslug"),
                // Off-site: new tab; the kit adds rel="noopener noreferrer" and a screen-reader note.
                "target" => "_blank",
            ];
        }
        return $status;
    }

    /**
     * Choice cards for conversion_mode: label plus the one-line description.
     *
     * @return array<string, array{label: string, desc: string}>
     */
    public function getConversionModeChoices()
    {
        $desc = [
            "pinyin" => __("本插件按字转拼音。", "wpslug"),
            "semantic_pinyin" => __("文派心思生成拼音；连不上就用本插件拼音。", "wpslug"),
            "translation" => __("先译成英文，再做成别名。", "wpslug"),
            "transliteration" => __("外文字母改成拉丁字母。", "wpslug"),
        ];
        $out = [];
        foreach ($this->getConversionModes() as $mode => $label) {
            $out[$mode] = [
                "label" => $label,
                "desc" => isset($desc[$mode]) ? $desc[$mode] : "",
            ];
        }
        return $out;
    }

    /**
     * name => label from get_post_types()/get_taxonomies() objects (or plain names).
     *
     * @param array $items    Objects with ->name and ->label, or names.
     * @param bool  $with_key Use array('label', 'desc' => name) for matrix rows.
     * @return array
     */
    private static function objectChoices($items, $with_key = false)
    {
        $out = [];
        foreach ((array) $items as $k => $item) {
            if (is_object($item) && isset($item->name)) {
                $name = (string) $item->name;
                $label = isset($item->label) ? (string) $item->label : $name;
            } else {
                $name = is_string($k) ? $k : (string) $item;
                $label = (string) $item;
            }
            $out[$name] = $with_key ? ["label" => $label, "desc" => $name] : $label;
        }
        return $out;
    }

    public function getDefaults()
    {
        return $this->defaults;
    }

    public function getOptionName()
    {
        return $this->option_name;
    }
}
