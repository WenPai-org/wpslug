<?php
/**
 * WPSlug Settings modes, services, post types, taxonomies, and import/export.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Settings_Catalog_Trait
{
    public function getConversionModes()
    {
        // Order matches product copy: local pinyin / semantic pinyin / translation / transliteration.
        $modes = [
            "pinyin" => __("Local pinyin", "wpslug"),
        ];

        $wpmind_ready = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_available()
            : (function_exists("wpmind_is_available") && wpmind_is_available());
        $wpmind_installed = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_installed_active()
            : class_exists("\\WPMind\\WPMind", false);

        if ($wpmind_ready) {
            $modes["semantic_pinyin"] = __(
                "Semantic pinyin",
                "wpslug"
            );
        } elseif ($wpmind_installed) {
            $modes["semantic_pinyin"] = __(
                "Semantic pinyin (requires WenPai XinSi)",
                "wpslug"
            );
        }

        $modes["translation"] = __("Multi-language translation", "wpslug");
        $modes["transliteration"] = __(
            "Foreign Language Transliteration",
            "wpslug"
        );

        return $modes;
    }

    public function getTransliterationMethods()
    {
        $methods = [
            "basic" => __("Basic Character Mapping", "wpslug"),
        ];

        if (function_exists("iconv")) {
            $methods["iconv"] = __("iconv Transliteration", "wpslug");
        }

        if (class_exists("Transliterator")) {
            $methods["intl"] = __("PHP Intl Extension", "wpslug");
        }

        return $methods;
    }

    public function getTranslationServices()
    {
        $services = [
            "none" => __("不使用", "wpslug"),
            "google" => __("Google 翻译", "wpslug"),
            "baidu" => __("百度翻译", "wpslug"),
        ];
        
        // WenPai XinSi (WPMind) first; Google/Baidu stay as BYOK pipelines.
        $wpmind_ready = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_available()
            : (function_exists("wpmind_is_available") && wpmind_is_available());
        $wpmind_installed = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_installed_active()
            : class_exists("\\WPMind\\WPMind", false);

        if ($wpmind_ready) {
            $services = array_merge(
                [
                    "wpmind" => __(
                        "文派心思",
                        "wpslug"
                    ),
                ],
                $services
            );
        } elseif ($wpmind_installed) {
            $services["wpmind"] = __(
                "文派心思（待配置）",
                "wpslug"
            );
        }

        return $services;
    }

    /**
     * Remember a WPMind quota/budget miss for the next admin page load.
     * Billing lives in WPMind; WPSlug only surfaces the notice and falls back.
     *
     * @param WP_Error $error Error from wpmind_translate / wpmind_pinyin.
     * @return void
     */
    public function recordWpmindQuotaNotice($error)
    {
        if (!is_wp_error($error)) {
            return;
        }

        $code = method_exists($error, "get_error_code")
            ? $error->get_error_code()
            : "";
        if (
            !in_array(
                $code,
                ["wpmind_budget_exceeded", "wpmind_api_quota"],
                true
            )
        ) {
            return;
        }

        set_transient(
            "wpslug_wpmind_quota_notice",
            [
                "code" => $code,
                "message" => $error->get_error_message(),
                "time" => time(),
            ],
            DAY_IN_SECONDS
        );
    }

    /**
     * Pull and clear a pending WPMind quota notice.
     *
     * @return array|null
     */
    public function pullWpmindQuotaNotice()
    {
        $notice = get_transient("wpslug_wpmind_quota_notice");
        if ($notice === false || $notice === null) {
            return null;
        }

        delete_transient("wpslug_wpmind_quota_notice");
        return is_array($notice) ? $notice : null;
    }

    public function getLanguages()
    {
        return [
            "auto" => __("Auto Detect", "wpslug"),
            "zh" => __("Chinese (Simplified)", "wpslug"),
            "zh-TW" => __("Chinese (Traditional)", "wpslug"),
            "en" => __("English", "wpslug"),
            "es" => __("Spanish", "wpslug"),
            "fr" => __("French", "wpslug"),
            "de" => __("German", "wpslug"),
            "ja" => __("Japanese", "wpslug"),
            "ko" => __("Korean", "wpslug"),
            "ru" => __("Russian", "wpslug"),
            "ar" => __("Arabic", "wpslug"),
            "it" => __("Italian", "wpslug"),
            "pt" => __("Portuguese", "wpslug"),
            "nl" => __("Dutch", "wpslug"),
            "pl" => __("Polish", "wpslug"),
            "tr" => __("Turkish", "wpslug"),
            "sv" => __("Swedish", "wpslug"),
            "da" => __("Danish", "wpslug"),
            "no" => __("Norwegian", "wpslug"),
            "fi" => __("Finnish", "wpslug"),
            "cs" => __("Czech", "wpslug"),
            "hu" => __("Hungarian", "wpslug"),
            "ro" => __("Romanian", "wpslug"),
            "bg" => __("Bulgarian", "wpslug"),
            "hr" => __("Croatian", "wpslug"),
            "sk" => __("Slovak", "wpslug"),
            "sl" => __("Slovenian", "wpslug"),
            "et" => __("Estonian", "wpslug"),
            "lv" => __("Latvian", "wpslug"),
            "lt" => __("Lithuanian", "wpslug"),
            "mt" => __("Maltese", "wpslug"),
            "el" => __("Greek", "wpslug"),
            "cy" => __("Welsh", "wpslug"),
        ];
    }

    public function getPostTypes()
    {
        $post_types = get_post_types(["public" => true], "objects");
        $enabled_post_types = $this->getOption("enabled_post_types", []);

        if (empty($enabled_post_types)) {
            return $post_types;
        }

        $filtered_post_types = [];
        foreach ($post_types as $post_type) {
            if (in_array($post_type->name, $enabled_post_types)) {
                $filtered_post_types[$post_type->name] = $post_type;
            }
        }

        return $filtered_post_types;
    }

    public function getTaxonomies()
    {
        $taxonomies = get_taxonomies(["public" => true], "objects");
        $enabled_taxonomies = $this->getOption("enabled_taxonomies", []);

        if (empty($enabled_taxonomies)) {
            return $taxonomies;
        }

        $filtered_taxonomies = [];
        foreach ($taxonomies as $taxonomy) {
            if (in_array($taxonomy->name, $enabled_taxonomies)) {
                $filtered_taxonomies[$taxonomy->name] = $taxonomy;
            }
        }

        return $filtered_taxonomies;
    }

    /**
     * Feature labels for per-post-type defaults.
     *
     * @return array<string,string>
     */
    public function getPostTypeFeatures()
    {
        $features = [
            "inherit" => __("Use global conversion mode", "wpslug"),
            "seo_slug" => __("Multi-language translation", "wpslug"),
            "pinyin" => __("Local pinyin", "wpslug"),
        ];

        // Content Types: semantic pinyin only when WPMind is installed/ready.
        $wpmind_ready = class_exists("WPSlug_Suite_Integration", false)
            ? WPSlug_Suite_Integration::is_wpmind_available()
            : (function_exists("wpmind_is_available") && wpmind_is_available());

        if ($wpmind_ready) {
            $features = [
                "inherit" => $features["inherit"],
                "semantic_pinyin" => __(
                    "Semantic pinyin",
                    "wpslug"
                ),
                "seo_slug" => $features["seo_slug"],
                "pinyin" => $features["pinyin"],
            ];
        }

        return $features;
    }

    /**
     * Apply a feature alias onto a copy of options.
     *
     * @param array  $options Base options.
     * @param string $feature Feature key.
     * @return array
     */
    public function applyFeatureToOptions($options, $feature)
    {
        $options = is_array($options) ? $options : [];
        $feature = sanitize_key((string) $feature);

        switch ($feature) {
            case "seo_slug":
                $options["conversion_mode"] = "translation";
                $current_service = isset($options["translation_service"])
                    ? sanitize_key((string) $options["translation_service"])
                    : "";
                if (!in_array($current_service, ["google", "baidu"], true)) {
                    $options["translation_service"] = "wpmind";
                }
                break;
            case "semantic_pinyin":
                $options["conversion_mode"] = "semantic_pinyin";
                break;
            case "pinyin":
                $options["conversion_mode"] = "pinyin";
                break;
        }

        return $options;
    }

    /**
     * Resolve effective options for a post type (global + optional override).
     *
     * @param string $post_type Post type.
     * @return array
     */
    public function resolveOptionsForPostType($post_type)
    {
        $options = $this->getOptions();
        $map = isset($options["post_type_modes"]) &&
            is_array($options["post_type_modes"])
            ? $options["post_type_modes"]
            : [];
        $feature = isset($map[$post_type]) ? $map[$post_type] : "inherit";

        if ($feature === "" || $feature === "inherit") {
            return $options;
        }

        return $this->applyFeatureToOptions($options, $feature);
    }

    public function isPostTypeEnabled($post_type)
    {
        $excluded = array(
            'acf-field-group',
            'acf-field',
            'acf-post-type',
            'acf-taxonomy',
            'acf-ui-options-page',
            'revision',
            'nav_menu_item',
            'custom_css',
            'customize_changeset',
            'oembed_cache',
            'user_request',
            'wp_block',
            'wp_template',
            'wp_template_part',
            'wp_global_styles',
            'wp_navigation',
            'wp_font_family',
            'wp_font_face',
            'attachment',
            'shop_order',
            'shop_order_refund',
            'shop_coupon',
            'product_variation',
            'shop_order_placehold',
        );
        if (in_array($post_type, $excluded, true)) {
            return false;
        }
        $enabled_post_types = $this->getOption("enabled_post_types", []);
        if (empty($enabled_post_types)) {
            if (function_exists('get_post_type_object')) {
                $obj = get_post_type_object($post_type);
                if (is_object($obj) && empty($obj->public)) {
                    return false;
                }
            }
            return true;
        }
        return in_array($post_type, $enabled_post_types, true);
    }

    public function isTaxonomyEnabled($taxonomy)
    {
        $excluded = array(
            'nav_menu',
            'link_category',
            'post_format',
            'wp_theme',
            'wp_template_part_area',
            'wp_pattern_category',
            'product_type',
            'product_visibility',
            'product_shipping_class',
        );
        if (in_array($taxonomy, $excluded, true)) {
            return false;
        }
        $enabled_taxonomies = $this->getOption("enabled_taxonomies", []);
        if (empty($enabled_taxonomies)) {
            if (function_exists('get_taxonomy')) {
                $tax_obj = get_taxonomy($taxonomy);
                if (is_object($tax_obj) && empty($tax_obj->public)) {
                    return false;
                }
            }
            return true;
        }
        return in_array($taxonomy, $enabled_taxonomies, true);
    }

    public function exportOptions()
    {
        $options = $this->getOptions();
        foreach (["google_api_key", "baidu_secret_key"] as $secret_key) {
            unset($options[$secret_key]);
        }
        $export_data = [
            "version" => WPSLUG_VERSION,
            "timestamp" => time(),
            "site_url" => home_url(),
            "options" => $options,
        ];

        return json_encode($export_data, JSON_PRETTY_PRINT);
    }

    public function importOptions($json_data)
    {
        $data = json_decode($json_data, true);

        if (!is_array($data) || !isset($data["options"])) {
            return new WP_Error(
                "invalid_data",
                __("Invalid import data format.", "wpslug")
            );
        }

        $options = $data["options"];
        $current_options = $this->getOptions();
        foreach (["google_api_key", "baidu_secret_key"] as $secret_key) {
            unset($options[$secret_key]);
        }
        $validated_options = $this->validateOptions($options);

        // Import files are intentionally credential-free. Preserve secrets
        // already stored on this site and ignore any injected secret fields.
        foreach (["google_api_key", "baidu_secret_key"] as $secret_key) {
            $validated_options[$secret_key] = isset($current_options[$secret_key])
                ? $current_options[$secret_key]
                : "";
        }

        if (update_option($this->option_name, $validated_options)) {
            return true;
        }

        return new WP_Error(
            "update_failed",
            __("Failed to update options.", "wpslug")
        );
    }

    public function uninstall()
    {
        delete_option($this->option_name);
        delete_option("wpslug_conversion_stats");
        delete_option("wpslug_error_log");
        delete_option("wpslug_cache");
    }
}
