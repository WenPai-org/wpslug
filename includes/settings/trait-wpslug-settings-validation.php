<?php
/**
 * WPSlug Settings framework strings and option validation.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Settings_Validation_Trait
{
    /**
     * The kit settings instance for wpslug_options, registered once.
     *
     * WPSlug_Admin::registerSettings() owns register_setting() (it merges the
     * posted tab over the saved option first), so the kit's own admin_init
     * register_setting is removed: two sanitize filters on one option would
     * run the secret "clear" twice and the second pass would restore the key.
     *
     * @return Wenpai_Admin_Settings|null
     */
    public function getFramework()
    {
        if (!class_exists("Wenpai_Admin_Settings")) {
            return null;
        }
        // Kit 0.10 view contract: fields carry 'group' => section id and the
        // framework gets the visible sections map, so field_html() prints
        // data-wenpai-group + server-side hidden for sections other than the
        // open ?section=. The map is recomputed per request from saved options.
        $visible = $this->visibleSections($this->getOptions());
        $sections = [];
        foreach ($this->advancedSections() as $id => $meta) {
            if (in_array($id, $visible, true)) {
                $sections[$id] = $meta["label"];
            }
        }
        $fw = Wenpai_Admin_Settings::get_instance($this->option_name);
        if (null === $fw) {
            $fw = Wenpai_Admin_Settings::register(
                $this->option_name,
                $this->getSchema(),
                [
                    "group" => "wpslug_settings",
                    "strings" => $this->getFrameworkStrings(),
                    "sections" => $sections,
                ]
            );
            if (function_exists("remove_action")) {
                remove_action("admin_init", [$fw, "register_setting"]);
            }
        }
        return $fw;
    }

    /**
     * Kit UI strings, translated in the wpslug text domain. Wording follows the
     * kit defaults (the kit has no text domain of its own). Keys are the ones
     * Wenpai_Admin_Settings::default_strings() has in the vendored copy.
     *
     * @return array<string, string>
     */
    public function getFrameworkStrings()
    {
        return [
            "on" => __("已开启", "wpslug"),
            "off" => __("未开启", "wpslug"),
            "secret_saved" => __("A value is saved and is not shown for security. Leave empty to keep it.", "wpslug"),
            "secret_empty" => __("Not filled in yet.", "wpslug"),
            "secret_clear" => __("Clear the saved value", "wpslug"),
            "saved" => __("Settings saved.", "wpslug"),
            /* translators: %d: number of settings that were not saved. */
            "invalid" => __("Could not save %d settings. Please follow the hint under each field.", "wpslug"),
            "invalid_value" => __("This value is not valid. The previous setting was kept.", "wpslug"),
            "saving" => __("Saving…", "wpslug"),
            "partial_saved" => __("The other settings were saved.", "wpslug"),
            /* translators: %d: total number of fields with errors. */
            "invalid_more" => __("and %d more", "wpslug"),
            "follow_global" => __("Follow the global setting", "wpslug"),
            /* translators: %s: what would be listed, e.g. post types. */
            "empty_choices" => __("No %s to choose from yet.", "wpslug"),
            /* translators: 1: hidden tab label, 2: first tab label. */
            "tab_hidden" => __("The current mode does not use the %1\$s settings, so you are back on %2\$s.", "wpslug"),
            "action_busy" => __("Working", "wpslug"),
            "action_ok" => __("Done.", "wpslug"),
            "action_failed" => __("Could not finish the action. Please try again later.", "wpslug"),
            "tab_expired" => __("Could not save because the page has expired. Please reload it and try again.", "wpslug"),
            "action_denied" => __("Could not finish the action. Please reload the page and try again.", "wpslug"),
            "new_tab" => __("(opens in a new tab)", "wpslug"),
            "secret_multiline" => __("Could not save the key. Please enter a single-line value.", "wpslug"),
            "secret_show" => __("Show", "wpslug"),
            "secret_hide" => __("Hide", "wpslug"),
            "confirm_needed" => __("Please tick the confirmation box first.", "wpslug"),
            "invalid_email" => __("Please enter a valid email address.", "wpslug"),
            "invalid_url" => __("Please enter an address starting with http:// or https://.", "wpslug"),
            "dismiss" => __("Dismiss", "wpslug"),
            /* translators: %s: the recommended product (status dismiss context, else the field label). Screen-reader only. */
            "dismiss_context" => __(": recommendation for %s", "wpslug"),
            "dismissed" => __("Recommendation dismissed.", "wpslug"),
            "imported" => __("Settings imported.", "wpslug"),
            /* translators: %d: number of fields that were not imported. */
            "imported-partial" => __("Settings imported; %d invalid entries kept their previous values.", "wpslug"),
            "import-invalid" => __("Could not import this file. Please use a file exported by this plugin.", "wpslug"),
            "import-newer" => __("Could not import settings from a newer version. Please upgrade the plugin first.", "wpslug"),
            "import-size" => __("Could not import this file. Please keep it under 256 KB.", "wpslug"),
            "reset" => __("Settings restored to defaults.", "wpslug"),
            "reset-confirm" => __("Please tick the confirmation box before resetting.", "wpslug"),
            "import-confirm" => __("Please tick the confirmation box before importing.", "wpslug"),
            "reset_confirm" => __("I confirm I want to restore this plugin's settings to their defaults", "wpslug"),
            "tools_export_title" => __("Export settings", "wpslug"),
            "tools_export_sub" => __("Download a settings file (JSON) without secrets.", "wpslug"),
            "tools_export_button" => __("Export settings", "wpslug"),
            "tools_import_title" => __("Import settings", "wpslug"),
            "tools_import_sub" => __("Restore settings from a previous export. Secrets stay unchanged.", "wpslug"),
            "tools_import_button" => __("Import settings", "wpslug"),
            "tools_import_file" => __("Settings file", "wpslug"),
            "tools_import_confirm" => __("I confirm this file should overwrite the current settings", "wpslug"),
            "tools_import_need_file" => __("Choose a file first", "wpslug"),
            "tools_reset_title" => __("Reset settings", "wpslug"),
            /* translators: %s: in-page link labelled export a copy. */
            "tools_reset_sub" => __("Restores this plugin's settings to their defaults. This cannot be undone. Please %s first.", "wpslug"),
            "tools_reset_export" => __("export a copy", "wpslug"),
            "tools_reset_button" => __("Reset settings", "wpslug"),
            "tools_reset_clear" => __("Also clear saved secrets", "wpslug"),
            "tools_reset_busy" => __("Resetting", "wpslug"),
            /* translators: %d: item position. */
            "repeater_item" => __("Item %d", "wpslug"),
            /* translators: %d: item position. */
            "repeater_delete" => __("Delete item %d", "wpslug"),
            "repeater_add" => __("Add an item", "wpslug"),
            "repeater_move_up" => __("Move up", "wpslug"),
            "repeater_move_down" => __("Move down", "wpslug"),
            // Kit 0.7–0.10 field-type strings.
            "media_select" => __("Select", "wpslug"),
            "media_clear" => __("Clear", "wpslug"),
            "media_empty" => __("None selected", "wpslug"),
            /* translators: 1: selected count, 2: total count. */
            "checkgroup_count" => __('Selected %1$d / %2$d', "wpslug"),
            "checkgroup_all" => __("Select all", "wpslug"),
            "checkgroup_none" => __("Clear", "wpslug"),
            "catalog_filter" => __("Filter…", "wpslug"),
            "entity_search" => __("Search…", "wpslug"),
            "entity_empty" => __("No matches", "wpslug"),
            "entity_clear" => __("Clear", "wpslug"),
            "file_choose" => __("Choose file", "wpslug"),
            "file_drop" => __("Drop files here or click to choose", "wpslug"),
            "file_remove" => __("Remove", "wpslug"),
            "file_uploading" => __("Uploading…", "wpslug"),
            "file_failed" => __("Upload failed", "wpslug"),
            "tags_placeholder" => __("Type and press Enter to add", "wpslug"),
            /* translators: %s: next scheduled run time. */
            "schedule_next" => __("Next run: %s", "wpslug"),
            "schedule_none" => __("Not scheduled", "wpslug"),
            "generate" => __("Generate", "wpslug"),
            /* translators: %s: item title (sortable move-up button aria-label). */
            "sortable_move_up" => __("Move %s up", "wpslug"),
            /* translators: %s: item title (sortable move-down button aria-label). */
            "sortable_move_down" => __("Move %s down", "wpslug"),
            /* translators: 1: item title, 2: new position, 3: item count. */
            "sortable_moved" => __('%1$s moved to position %2$d of %3$d', "wpslug"),
            "chart_data" => __("View data", "wpslug"),
            "statbar_empty" => __("No data yet", "wpslug"),
            "copy_hint" => __("(click to copy)", "wpslug"),
        ];
    }

    public function validateOptions($options)
    {
        $fw = $this->getFramework();
        $validated = $fw
            ? $fw->sanitize(is_array($options) ? $options : [])
            : $this->validateOptionsLegacy($options);
        if (is_array($validated) && class_exists("WPSlug_Multisite_Store", false)) {
            $validated = WPSlug_Multisite_Store::enforce_subsite_locks($validated);
        }
        return $validated;
    }

    public function validateOptionsLegacy($options)
    {
        if (!is_array($options)) {
            return $this->defaults;
        }

        $validated = [];

        foreach ($this->defaults as $key => $default_value) {
            $value = isset($options[$key]) ? $options[$key] : $default_value;

            switch ($key) {
                case "enable_conversion":
                case "force_lowercase":
                case "auto_convert":
                case "convert_on_publish_only":
                case "preserve_english":
                case "preserve_numbers":
                case "disable_file_convert":
                case "preserve_media_extension":
                case "show_slug_column":
                case "show_editor_panel":
                case "wpcy_suite_sync":
                case "wpmind_semantic_route":
                case "enable_seo_optimization":
                case "remove_stop_words":
                case "smart_punctuation":
                case "mixed_content_optimization":
                    $validated[$key] = WPSlug_Validator::validateBoolean(
                        $value
                    );
                    break;

                case "conversion_mode":
                    $validated[$key] = WPSlug_Validator::validateConversionMode(
                        $value
                    );
                    break;

                case "pinyin_separator":
                    $valid_separators = ["-", "_", ""];
                    $validated[$key] = WPSlug_Validator::validateSelect(
                        $value,
                        $valid_separators,
                        "-"
                    );
                    break;

                case "pinyin_format":
                    $valid_formats = ["full", "first"];
                    $validated[$key] = WPSlug_Validator::validateSelect(
                        $value,
                        $valid_formats,
                        "full"
                    );
                    break;

                case "transliteration_method":
                    $validated[
                        $key
                    ] = WPSlug_Validator::validateTransliterationMethod($value);
                    break;

                case "translation_service":
                    $validated[
                        $key
                    ] = WPSlug_Validator::validateTranslationService($value);
                    break;

                case "media_conversion_mode":
                    $valid_modes = ["normal", "md5", "none"];
                    $validated[$key] = WPSlug_Validator::validateSelect(
                        $value,
                        $valid_modes,
                        "normal"
                    );
                    break;

                case "translation_source_lang":
                case "translation_target_lang":
                    $default_lang =
                        $key === "translation_source_lang" ? "auto" : "en";
                    $validated[$key] =
                        WPSlug_Validator::validateLanguageCode($value) ?:
                        $default_lang;
                    break;

                case "max_length":
                    $validated[$key] = WPSlug_Validator::validateInteger(
                        $value,
                        0,
                        500
                    );
                    break;

                case "seo_max_words":
                    $validated[$key] = WPSlug_Validator::validateInteger(
                        $value,
                        1,
                        30
                    );
                    break;

                case "enabled_post_types":
                    $validated[$key] = WPSlug_Validator::validatePostTypes(
                        $value
                    );
                    break;

                case "post_type_modes":
                    $validated[$key] = WPSlug_Validator::validatePostTypeModes(
                        $value
                    );
                    break;

                case "enabled_taxonomies":
                    $validated[$key] = WPSlug_Validator::validateTaxonomies(
                        $value
                    );
                    break;

                case "stop_words_list":
                    $validated[$key] = WPSlug_Validator::validateTextarea(
                        $value
                    );
                    break;

                case "media_file_prefix":
                    $validated[$key] = WPSlug_Validator::validateString(
                        $value,
                        50
                    );
                    break;

                case "google_api_key":
                case "baidu_app_id":
                case "baidu_secret_key":
                    $validated[$key] = WPSlug_Validator::validateApiKey($value);
                    break;

                default:
                    $validated[$key] = WPSlug_Validator::validateString($value);
            }
        }

        return $validated;
    }
}
