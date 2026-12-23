<?php

if (!defined("ABSPATH")) {
    exit();
}

require_once __DIR__ . '/settings/trait-wpslug-settings-validation.php';
require_once __DIR__ . '/settings/trait-wpslug-settings-catalog.php';
require_once __DIR__ . '/settings/trait-wpslug-settings-schema.php';
require_once __DIR__ . '/settings/trait-wpslug-settings-diagnostics.php';

class WPSlug_Settings
{
    use WPSlug_Settings_Validation_Trait;
    use WPSlug_Settings_Catalog_Trait;
    use WPSlug_Settings_Schema_Trait;
    use WPSlug_Settings_Diagnostics_Trait;

    private $option_name = "wpslug_options";
    private $defaults;

    public function __construct()
    {
        $this->initDefaults();
    }

    private function initDefaults()
    {
        $this->defaults = [
            "enable_conversion" => true,
            "conversion_mode" => "pinyin",
            "pinyin_separator" => "-",
            "pinyin_format" => "full",
            "max_length" => 50,
            "force_lowercase" => true,
            "transliteration_method" => "basic",
            "translation_service" => "none",
            "google_api_key" => "",
            "baidu_app_id" => "",
            "baidu_secret_key" => "",
            "translation_source_lang" => "auto",
            "translation_target_lang" => "en",
            "enabled_post_types" => ["post", "page"],
            // Empty = inherit global conversion_mode. Example: post=>seo_slug, product=>semantic_pinyin.
            "post_type_modes" => [],
            "enabled_taxonomies" => ["category", "post_tag"],
            "auto_convert" => true,
            // Default on: skip draft/autosave model calls; convert on publish/future.
            "convert_on_publish_only" => true,
            "preserve_english" => true,
            "preserve_numbers" => true,
            "disable_file_convert" => false,
            "media_conversion_mode" => "normal",
            "media_file_prefix" => "",
            "preserve_media_extension" => true,
            "show_slug_column" => false,
            // Block editor sidebar panel (「用 AI 生成」/「用语义拼音」). Off by
            // default for new and existing installs: when off, its script and
            // style are not enqueued at all (WPSlug_Admin::enqueueBlockEditorAssets).
            "show_editor_panel" => false,
            "wpcy_suite_sync" => false,
            "wpmind_semantic_route" => false,
            "enable_seo_optimization" => true,
            "remove_stop_words" => true,
            "smart_punctuation" => true,
            "mixed_content_optimization" => true,
            "seo_max_words" => 20,
            "stop_words_list" =>
                "the,a,an,and,or,but,in,on,at,to,for,of,with,by,from,up,about,into,through,during,before,after,above,below,between,among,since,without,within",
        ];
    }

    public function getOptions()
    {
        $options = get_option($this->option_name, []);
        $options = is_array($options) ? $options : [];
        if (
            function_exists("is_multisite") &&
            is_multisite() &&
            class_exists("WPSlug_Multisite_Store", false)
        ) {
            return WPSlug_Multisite_Store::resolve_effective_options(
                $this->defaults,
                $options
            );
        }
        return wp_parse_args($options, $this->defaults);
    }

    public function getOption($key, $default = null)
    {
        $options = $this->getOptions();

        if (isset($options[$key])) {
            return $options[$key];
        }

        return $default !== null
            ? $default
            : (isset($this->defaults[$key])
                ? $this->defaults[$key]
                : null);
    }

    public function updateOption($key, $value)
    {
        $options = $this->getOptions();
        $options[$key] = $value;
        return update_option($this->option_name, $options);
    }

    public function updateOptions($new_options)
    {
        $current_options = $this->getOptions();
        $merged_options = array_merge($current_options, $new_options);
        return update_option($this->option_name, $merged_options);
    }

    public function resetOptions()
    {
        return update_option($this->option_name, $this->defaults);
    }

    public function createDefaultOptions()
    {
        if (false === get_option($this->option_name)) {
            add_option($this->option_name, $this->defaults);
        }
    }
}
