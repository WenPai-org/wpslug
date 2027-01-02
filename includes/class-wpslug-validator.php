<?php

if (!defined('ABSPATH')) {
    exit;
}

class WPSlug_Validator {
    
    public static function validateBoolean($value) {
        if (is_bool($value)) {
            return $value;
        }
        
        if (is_string($value)) {
            return ($value === '1' || strtolower($value) === 'true');
        }
        
        if (is_numeric($value)) {
            return (int)$value === 1;
        }
        
        return false;
    }
    
    public static function validateInteger($value, $min = null, $max = null) {
        $int_value = intval($value);
        
        if ($min !== null && $int_value < $min) {
            return $min;
        }
        
        if ($max !== null && $int_value > $max) {
            return $max;
        }
        
        return $int_value;
    }
    
    public static function validateString($value, $max_length = 200) {
        $string_value = sanitize_text_field($value);
        
        if (strlen($string_value) > $max_length) {
            return substr($string_value, 0, $max_length);
        }
        
        return $string_value;
    }

    public static function validateMediaFilePrefix($value, $max_length = 50) {
        if (!is_scalar($value)) {
            return '';
        }

        $string_value = sanitize_text_field((string) $value);
        $clean = preg_replace('/[^A-Za-z0-9_-]/', '', $string_value);
        $clean = is_string($clean) ? $clean : '';

        if (strlen($clean) > $max_length) {
            return substr($clean, 0, $max_length);
        }

        return $clean;
    }
    
    public static function validateTextarea($value) {
        return sanitize_textarea_field($value);
    }
    
    public static function validateArray($value, $default = array()) {
        if (!is_array($value)) {
            return $default;
        }
        
        $sanitized = array_map('sanitize_text_field', $value);
        $filtered = array_filter($sanitized);
        
        return array_slice($filtered, 0, 50);
    }
    
    public static function validateSelect($value, $valid_options, $default) {
        return in_array($value, $valid_options, true) ? $value : $default;
    }
    
    public static function validateApiKey($value) {
        return self::validateString($value, 200);
    }
    
    public static function validateSlug($slug) {
        if (empty($slug)) {
            return false;
        }
        
        if (strlen($slug) > 200) {
            return false;
        }
        
        if (preg_match('/[^a-zA-Z0-9\-_\p{Han}]/u', $slug)) {
            return false;
        }
        
        return true;
    }
    
    public static function validateLanguageCode($code) {
        $valid_codes = array(
            'auto', 'zh', 'zh-TW', 'en', 'es', 'fr', 'de', 'ja', 'ko', 'ru', 
            'ar', 'it', 'pt', 'nl', 'pl', 'tr', 'sv', 'da', 'no', 'fi', 'cs', 
            'hu', 'ro', 'bg', 'hr', 'sk', 'sl', 'et', 'lv', 'lt', 'mt', 'el', 'cy'
        );
        
        return in_array($code, $valid_codes, true) ? $code : 'auto';
    }
    
    public static function validatePostTypes($post_types) {
        if (!is_array($post_types)) {
            return array('post', 'page');
        }
        
        $all_post_types = get_post_types(array('public' => true));
        $validated = array();
        
        foreach ($post_types as $post_type) {
            if (in_array($post_type, $all_post_types)) {
                $validated[] = $post_type;
            }
        }
        
        // Nothing ticked (only the form's empty sentinel) means every post type,
        // as the field hint and isPostTypeEnabled() say. Only unknown names: keep the defaults.
        if (empty($validated) && self::hasPicks($post_types)) {
            return array('post', 'page');
        }
        return $validated;
    }

    /**
     * Map of post_type => feature (inherit|seo_slug|semantic_pinyin|pinyin).
     *
     * @param mixed $map Raw option value.
     * @return array
     */
    public static function validatePostTypeModes($map) {
        if (!is_array($map)) {
            return array();
        }

        $allowed = array('inherit', 'seo_slug', 'semantic_pinyin', 'pinyin');
        $all_post_types = get_post_types(array('public' => true));
        $validated = array();

        foreach ($map as $post_type => $feature) {
            $post_type = sanitize_key((string) $post_type);
            $feature = sanitize_key((string) $feature);
            if ($post_type === '' || !in_array($post_type, $all_post_types, true)) {
                continue;
            }
            if (!in_array($feature, $allowed, true) || $feature === 'inherit') {
                continue;
            }
            $validated[$post_type] = $feature;
        }

        return $validated;
    }
    
    public static function validateTaxonomies($taxonomies) {
        if (!is_array($taxonomies)) {
            return array('category', 'post_tag');
        }
        
        $all_taxonomies = get_taxonomies(array('public' => true));
        $validated = array();
        
        foreach ($taxonomies as $taxonomy) {
            if (in_array($taxonomy, $all_taxonomies)) {
                $validated[] = $taxonomy;
            }
        }
        
        // Nothing ticked (only the form's empty sentinel) means every taxonomy,
        // as the field hint and isTaxonomyEnabled() say. Only unknown names: keep the defaults.
        if (empty($validated) && self::hasPicks($taxonomies)) {
            return array('category', 'post_tag');
        }
        return $validated;
    }
    
    /**
     * Whether a submitted list has any non-empty entry (the form's empty
     * sentinel does not count).
     *
     * @param array $list Submitted list.
     * @return bool
     */
    private static function hasPicks(array $list) {
        foreach ($list as $item) {
            if (is_scalar($item) && '' !== (string) $item) {
                return true;
            }
        }
        return false;
    }

    public static function validateConversionMode($mode) {
        $valid_modes = array('pinyin', 'semantic_pinyin', 'transliteration', 'translation');
        return self::validateSelect($mode, $valid_modes, 'pinyin');
    }
    
    public static function validateTranslationService($service) {
        // 注意：wpmind 服务需要在此列表中才能保存
        $valid_services = array('none', 'google', 'baidu', 'wpmind');
        return self::validateSelect($service, $valid_services, 'none');
    }
    
    public static function validateTransliterationMethod($method) {
        $valid_methods = array('basic', 'iconv', 'intl');
        return self::validateSelect($method, $valid_methods, 'basic');
    }
    
    public static function hasRequiredApiCredentials($options) {
        $errors = array();
        
        if ($options['conversion_mode'] === 'translation') {
            $service = $options['translation_service'];
            
            if ($service === 'google' && empty($options['google_api_key'])) {
                $errors[] = __('Google API key is required for Google Translate service.', 'wpslug');
            }
            
            if ($service === 'baidu' && (empty($options['baidu_app_id']) || empty($options['baidu_secret_key']))) {
                $errors[] = __('Baidu App ID and Secret Key are required for Baidu Translate service.', 'wpslug');
            }
            
            // WPMind 需要已配置
            if ($service === 'wpmind') {
                $wpmind_ready = class_exists('WPSlug_Suite_Integration', false)
                    ? WPSlug_Suite_Integration::is_wpmind_available()
                    : (function_exists('wpmind_is_available') && wpmind_is_available());
                if (!$wpmind_ready) {
                    if (!function_exists('wpmind_is_available') && !class_exists('\\WPMind\\WPMind', false)) {
                        $errors[] = __('WPMind plugin is not installed.', 'wpslug');
                    } else {
                        $errors[] = __('WPMind is not configured. Please configure it in WPMind settings.', 'wpslug');
                    }
                }
            }
        }
        
        return empty($errors) ? true : $errors;
    }
    
    public static function validateSystemRequirements() {
        $requirements = array(
            'php_version' => version_compare(PHP_VERSION, '7.4', '>='),
            'wordpress_version' => version_compare(get_bloginfo('version'), '6.0', '>='),
            'mbstring_extension' => extension_loaded('mbstring'),
            'json_extension' => extension_loaded('json')
        );
        
        $errors = array();
        
        if (!$requirements['php_version']) {
            $errors[] = __('PHP 7.4 or higher is required.', 'wpslug');
        }
        
        if (!$requirements['wordpress_version']) {
            $errors[] = __('WordPress 6.0 or higher is required.', 'wpslug');
        }
        
        if (!$requirements['mbstring_extension']) {
            $errors[] = __('PHP mbstring extension is required.', 'wpslug');
        }
        
        if (!$requirements['json_extension']) {
            $errors[] = __('PHP JSON extension is required.', 'wpslug');
        }
        
        return empty($errors) ? true : $errors;
    }
}