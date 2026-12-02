<?php
/**
 * WPSlug Settings stats, error logging, feature flags, and system checks.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Settings_Diagnostics_Trait
{
    public function updateConversionStats(
        $mode,
        $success = true,
        $execution_time = 0
    ) {
        $stats = get_option("wpslug_conversion_stats", [
            "total_conversions" => 0,
            "successful_conversions" => 0,
            "failed_conversions" => 0,
            "last_conversion" => null,
            "most_used_mode" => "pinyin",
            "performance_data" => [],
        ]);

        $stats["total_conversions"]++;
        if ($success) {
            $stats["successful_conversions"]++;
        } else {
            $stats["failed_conversions"]++;
        }

        $stats["last_conversion"] = current_time("mysql");
        $stats["most_used_mode"] = $mode;

        if ($execution_time > 0) {
            $stats["performance_data"][] = [
                "mode" => $mode,
                "time" => $execution_time,
                "timestamp" => time(),
            ];

            $stats["performance_data"] = array_slice(
                $stats["performance_data"],
                -100
            );
        }

        update_option("wpslug_conversion_stats", $stats);
    }

    public function logError($message, $context = [])
    {
        $context = $this->redactSensitiveContext($context);
        $log_entry = [
            "timestamp" => current_time("mysql"),
            "message" => $message,
            "context" => $context,
        ];

        $error_log = get_option("wpslug_error_log", []);
        $error_log[] = $log_entry;

        if (count($error_log) > 100) {
            $error_log = array_slice($error_log, -100);
        }

        update_option("wpslug_error_log", $error_log, false);
    }

    /**
     * Prevent credentials from being persisted in the option-backed error log.
     */
    private function redactSensitiveContext($context)
    {
        if (!is_array($context)) {
            return $context;
        }

        foreach ($context as $key => $value) {
            if (preg_match('/(?:api.?key|secret|token|password)/i', (string) $key)) {
                $context[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $context[$key] = $this->redactSensitiveContext($value);
            }
        }

        return $context;
    }

    public function isFeatureEnabled($feature)
    {
        $features = [
            "auto_convert" => $this->getOption("auto_convert"),
            "file_convert" => !$this->getOption("disable_file_convert"),
            "slug_column" => $this->getOption("show_slug_column"),
            "editor_panel" => $this->getOption("show_editor_panel"),
            "seo_optimization" => $this->getOption("enable_seo_optimization"),
            "stop_words" => $this->getOption("remove_stop_words"),
            "smart_punctuation" => $this->getOption("smart_punctuation"),
            "mixed_content" => $this->getOption("mixed_content_optimization"),
        ];

        return isset($features[$feature]) ? $features[$feature] : false;
    }

    public function getStopWords()
    {
        $stop_words_string = $this->getOption("stop_words_list", "");
        if (empty($stop_words_string)) {
            return [];
        }

        $stop_words = explode(",", $stop_words_string);
        return array_map("trim", $stop_words);
    }

    public function isModeEnabled($mode)
    {
        $conversion_mode = $this->getOption("conversion_mode");
        return $conversion_mode === $mode;
    }

    public function isFirstLetterMode()
    {
        $conversion_mode = $this->getOption("conversion_mode");
        $pinyin_format = $this->getOption("pinyin_format");
        return $conversion_mode === "pinyin" && $pinyin_format === "first";
    }

    public function shouldApplySEO()
    {
        $seo_enabled = $this->getOption("enable_seo_optimization");
        $is_first_letter = $this->isFirstLetterMode();
        return $seo_enabled && !$is_first_letter;
    }

    public function getMediaConversionModes()
    {
        return [
            "normal" => __("Normal Conversion (same as content)", "wpslug"),
            "md5" => __("MD5 Hash (generates unique hash)", "wpslug"),
            "none" => __("No Conversion (keep original)", "wpslug"),
        ];
    }

    public function isMediaConversionEnabled()
    {
        return !$this->getOption("disable_file_convert");
    }

    public function getMediaConversionMode()
    {
        return $this->getOption("media_conversion_mode", "normal");
    }

    public function getMediaFilePrefix()
    {
        return $this->getOption("media_file_prefix", "");
    }

    public function shouldPreserveMediaExtension()
    {
        return $this->getOption("preserve_media_extension", true);
    }

    public function getConversionStats()
    {
        return get_option("wpslug_conversion_stats", [
            "total_conversions" => 0,
            "successful_conversions" => 0,
            "failed_conversions" => 0,
            "last_conversion" => null,
            "most_used_mode" => "pinyin",
            "performance_data" => [],
        ]);
    }

    public function getErrorLog()
    {
        return get_option("wpslug_error_log", []);
    }

    public function clearErrorLog()
    {
        return delete_option("wpslug_error_log");
    }

    public function clearConversionStats()
    {
        return delete_option("wpslug_conversion_stats");
    }

    public function getSystemInfo()
    {
        $info = [
            "plugin_version" => WPSLUG_VERSION,
            "wordpress_version" => get_bloginfo("version"),
            "php_version" => PHP_VERSION,
            "iconv_available" => function_exists("iconv"),
            "intl_available" => class_exists("Transliterator"),
            "curl_available" => function_exists("curl_init"),
            "options_count" => count($this->getOptions()),
            "active_mode" => $this->getOption("conversion_mode"),
            "seo_enabled" => $this->getOption("enable_seo_optimization"),
            "media_conversion" => $this->getOption("media_conversion_mode"),
            "enabled_post_types" => $this->getOption("enabled_post_types"),
            "enabled_taxonomies" => $this->getOption("enabled_taxonomies"),
        ];

        return $info;
    }

    public function validateSystemRequirements()
    {
        $requirements = [
            "php_version" => version_compare(PHP_VERSION, "7.4", ">="),
            "wordpress_version" => version_compare(
                get_bloginfo("version"),
                "6.0",
                ">="
            ),
            "mbstring_extension" => extension_loaded("mbstring"),
            "json_extension" => extension_loaded("json"),
        ];

        return $requirements;
    }

    public function isValidConfiguration()
    {
        $errors = $this->getConfigurationErrors();
        return empty($errors);
    }

    public function getConfigurationErrors()
    {
        $options = $this->getOptions();

        if (!$options["enable_conversion"]) {
            return [];
        }

        $errors = [];

        if (class_exists("WPSlug_Validator")) {
            $api_validation = WPSlug_Validator::hasRequiredApiCredentials(
                $options
            );
            if ($api_validation !== true) {
                $errors = array_merge($errors, $api_validation);
            }

            $system_validation = WPSlug_Validator::validateSystemRequirements();
            if ($system_validation !== true) {
                $errors = array_merge($errors, $system_validation);
            }
        } else {
            if ($options["conversion_mode"] === "translation") {
                $service = $options["translation_service"];
                if (
                    $service === "google" &&
                    empty($options["google_api_key"])
                ) {
                    $errors[] = __(
                        "Google API key is required for Google Translate service.",
                        "wpslug"
                    );
                }
                if (
                    $service === "baidu" &&
                    (empty($options["baidu_app_id"]) ||
                        empty($options["baidu_secret_key"]))
                ) {
                    $errors[] = __(
                        "Baidu App ID and Secret Key are required for Baidu Translate service.",
                        "wpslug"
                    );
                }
            }

            $requirements = $this->validateSystemRequirements();
            if (!$requirements["php_version"]) {
                $errors[] = __("PHP 7.4 or higher is required.", "wpslug");
            }
            if (!$requirements["wordpress_version"]) {
                $errors[] = __(
                    "WordPress 6.0 or higher is required.",
                    "wpslug"
                );
            }
            if (!$requirements["mbstring_extension"]) {
                $errors[] = __("PHP mbstring extension is required.", "wpslug");
            }
            if (!$requirements["json_extension"]) {
                $errors[] = __("PHP JSON extension is required.", "wpslug");
            }
        }

        return $errors;
    }
}
