<?php

if (!defined('ABSPATH')) {
    exit;
}

class WPSlug_Translator {
    private $converter;

    /**
     * 防止循环调用的静态标志
     * 当使用 WPMind 翻译时，WPMind 内部可能触发 sanitize_title filter
     * 如果没有保护，会导致无限递归
     * 
     * @var bool
     */
    private static $is_translating = false;

    public function __construct() {
        $this->converter = null;
    }

    public function translate($text, $options = array()) {
        if (empty($text)) {
            return '';
        }

        // 防止循环调用：如果正在翻译中，直接回退到拼音
        if (self::$is_translating) {
            return $this->fallbackTranslate($text, $options);
        }

        $service = isset($options['translation_service']) ? $options['translation_service'] : 'none';
        
        switch ($service) {
            case 'wpmind':
                // WPMind 服务需要循环保护
                self::$is_translating = true;
                try {
                    $result = $this->translateWPMind($text, $options);
                } finally {
                    self::$is_translating = false;
                }
                return $result;
            case 'google':
                return $this->translateGoogle($text, $options);
            case 'baidu':
                return $this->translateBaidu($text, $options);
            case 'none':
            default:
                return $this->fallbackTranslate($text, $options);
        }
    }

    private function translateGoogle($text, $options) {
        $api_key = isset($options['google_api_key']) ? trim($options['google_api_key']) : '';
        $source_lang = isset($options['translation_source_lang']) ? $options['translation_source_lang'] : 'auto';
        $target_lang = isset($options['translation_target_lang']) ? $options['translation_target_lang'] : 'en';

        if (empty($api_key)) {
            return $this->fallbackTranslate($text, $options);
        }

        if (strlen($text) > 5000) {
            return $this->fallbackTranslate($text, $options);
        }

        try {
            $url = 'https://translation.googleapis.com/language/translate/v2';
            $params = array(
                'key' => $api_key,
                'q' => $text,
                'target' => $target_lang,
                'format' => 'text'
            );

            // Google detects the source language when the source parameter is
            // omitted. The literal value "auto" is not a valid v2 source code.
            if ('auto' !== $source_lang) {
                $params['source'] = $source_lang;
            }

            $response = wp_remote_post($url, array( // wenpai-lint-disable-line no-sync-http-on-render -- Translation API runs only on post-save, CLI, or explicit AJAX preview/test. // wenpai-lint-disable-line no-sync-http-on-render -- Translation API runs only on post-save, CLI, or explicit AJAX preview/test.
                'timeout' => 15,
                'body' => $params,
                'headers' => array(
                    'User-Agent' => 'WPSlug/' . WPSLUG_VERSION
                )
            ));

            if (is_wp_error($response)) {
                if (isset($options['debug_mode']) && $options['debug_mode']) {
                }
                return $this->fallbackTranslate($text, $options);
            }

            $response_code = wp_remote_retrieve_response_code($response);
            if ($response_code !== 200) {
                if (isset($options['debug_mode']) && $options['debug_mode']) {
                }
                return $this->fallbackTranslate($text, $options);
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if (isset($data['data']['translations'][0]['translatedText'])) {
                $translated = $data['data']['translations'][0]['translatedText'];
                return $this->cleanTranslatedText($translated);
            }

            return $this->fallbackTranslate($text, $options);
        } catch (Exception $e) {
            if (isset($options['debug_mode']) && $options['debug_mode']) {
            }
            return $this->fallbackTranslate($text, $options);
        }
    }

    private function translateBaidu($text, $options) {
        $app_id = isset($options['baidu_app_id']) ? trim($options['baidu_app_id']) : '';
        $secret_key = isset($options['baidu_secret_key']) ? trim($options['baidu_secret_key']) : '';
        $source_lang = isset($options['translation_source_lang']) ? $options['translation_source_lang'] : 'auto';
        $target_lang = isset($options['translation_target_lang']) ? $options['translation_target_lang'] : 'en';

        if (empty($app_id) || empty($secret_key)) {
            return $this->fallbackTranslate($text, $options);
        }

        if (strlen($text) > 6000) {
            return $this->fallbackTranslate($text, $options);
        }

        try {
            $salt = wp_rand(10000, 99999);
            $sign = md5($app_id . $text . $salt . $secret_key);

            $url = 'https://fanyi-api.baidu.com/api/trans/vip/translate';
            $params = array(
                'q' => $text,
                'from' => $source_lang,
                'to' => $target_lang,
                'appid' => $app_id,
                'salt' => $salt,
                'sign' => $sign
            );

            $response = wp_remote_post($url, array( // wenpai-lint-disable-line no-sync-http-on-render -- Translation API runs only on post-save, CLI, or explicit AJAX preview/test.
                'timeout' => 15,
                'body' => $params,
                'headers' => array(
                    'User-Agent' => 'WPSlug/' . WPSLUG_VERSION
                )
            ));

            if (is_wp_error($response)) {
                if (isset($options['debug_mode']) && $options['debug_mode']) {
                }
                return $this->fallbackTranslate($text, $options);
            }

            $response_code = wp_remote_retrieve_response_code($response);
            if ($response_code !== 200) {
                if (isset($options['debug_mode']) && $options['debug_mode']) {
                }
                return $this->fallbackTranslate($text, $options);
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if (isset($data['trans_result'][0]['dst'])) {
                $translated = $data['trans_result'][0]['dst'];
                return $this->cleanTranslatedText($translated);
            }

            if (isset($data['error_code'])) {
                if (isset($options['debug_mode']) && $options['debug_mode']) {
                }
            }

            return $this->fallbackTranslate($text, $options);
        } catch (Exception $e) {
            if (isset($options['debug_mode']) && $options['debug_mode']) {
            }
            return $this->fallbackTranslate($text, $options);
        }
    }

    /**
     * 使用 WPMind AI 翻译
     *
     * @param string $text 要翻译的文本
     * @param array $options 选项
     * @return string 翻译后的文本（slug 格式）
     */
    private function translateWPMind($text, $options) {
        $debug_mode = isset($options['debug_mode']) && $options['debug_mode'];
        
        // 获取语言设置（提前获取以便用于缓存键）
        $source_lang = isset($options['translation_source_lang']) ? $options['translation_source_lang'] : 'zh';
        $target_lang = isset($options['translation_target_lang']) ? $options['translation_target_lang'] : 'en';
        
        // 1. 先检查本地缓存（缓存键包含语言设置）
        $cache_key = 'wpslug_wpmind_' . md5($text . '_' . $source_lang . '_' . $target_lang);
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            if ($debug_mode) {
            }
            return $cached;
        }

        // 2. 检查 WPMind 是否可用（兼容 wpmind_is_available filter 与函数）
        if (!$this->isWpmindAvailable()) {
            if ($debug_mode) {
            }
            return $this->fallbackTranslate($text, $options);
        }

        // 3. 文本长度限制（避免超时）
        if (mb_strlen($text) > 200) {
            if ($debug_mode) {
            }
            return $this->fallbackTranslate($text, $options);
        }

        // 4. 中文字符数限制
        $chinese_count = preg_match_all('/[\x{4e00}-\x{9fff}]/u', $text);
        if ($chinese_count > 50) {
            if ($debug_mode) {
            }
            return $this->fallbackTranslate($text, $options);
        }

        // 5. 调用 WPMind API（优先使用 wpmind_translate，否则经由 wpmind_chat 过滤器路由）
        $result = null;
        if (function_exists('wpmind_translate')) {
            $result = wpmind_translate($text, $source_lang, $target_lang, [
                'context'     => 'wpslug_seo_slug',
                'format'      => 'slug',
                'cache_ttl'   => 86400,
                'max_tokens'  => 100,
                'temperature' => 0.3,
            ]);
        }

        if (null === $result || (is_wp_error($result) && 'wpmind_not_available' === $result->get_error_code())) {
            $result = $this->translateViaWpmindChat($text, $source_lang, $target_lang);
        }

        // WPMind can return WP_Error when the provider is unavailable or rejects the request.
        if (is_wp_error($result)) {
            if (empty($options['read_only'])) {
                (new WPSlug_Settings())->recordWpmindQuotaNotice($result);
            }
            if ($debug_mode) {
            }
            return $this->fallbackTranslate($text, $options);
        }

        if (!is_string($result) || '' === trim($result)) {
            return $this->fallbackTranslate($text, $options);
        }

        $slug = $this->cleanTranslatedText($result);

        // 8. 验证结果有效性
        if (empty($slug)) {
            if ($debug_mode) {
            }
            return $this->fallbackTranslate($text, $options);
        }

        // 9. 缓存结果（7 天），纯内存预演时不写入数据库缓存
        if (empty($options['read_only'])) {
            set_transient($cache_key, $slug, 7 * DAY_IN_SECONDS);
        }

        if ($debug_mode) {
        }

        return $slug;
    }

    /**
     * Route slug translation through WPMind's `wpmind_chat` filter without separate API keys.
     *
     * @param string $text        Source title text.
     * @param string $source_lang Source language code.
     * @param string $target_lang Target language code.
     * @return string|WP_Error|null
     */
    public function translateViaWpmindChat($text, $source_lang = 'auto', $target_lang = 'en') {
        if (!function_exists('apply_filters') || !$this->isWpmindAvailable()) {
            return null;
        }

        $messages = array(
            array(
                'role'    => 'system',
                'content' => sprintf(
                    'Translate the title into a concise SEO URL slug in language "%s". Return only lowercase ASCII words separated by hyphens, with no explanation or punctuation.',
                    $target_lang
                ),
            ),
            array(
                'role'    => 'user',
                'content' => (string) $text,
            ),
        );

        $chat_options = array(
            'context'       => 'wpslug_seo_slug',
            'caller_plugin' => 'wpslug',
            'source_lang'   => (string) $source_lang,
            'target_lang'   => (string) $target_lang,
            'max_tokens'    => 60,
            'temperature'   => 0.2,
        );

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WPMind L1 chat contract.
        $response = apply_filters('wpmind_chat', null, $messages, $chat_options);

        if (is_wp_error($response)) {
            return $response;
        }
        if (is_array($response) && isset($response['content']) && is_string($response['content'])) {
            return $response['content'];
        }
        if (is_string($response)) {
            return $response;
        }
        return null;
    }

    /**
     * Check whether WPMind is available via suite integration helper.
     *
     * @return bool
     */
    private function isWpmindAvailable() {
        if (class_exists('WPSlug_Suite_Integration', false)) {
            return WPSlug_Suite_Integration::is_wpmind_available();
        }
        $default = function_exists('wpmind_is_available') && (bool) wpmind_is_available();
        if (function_exists('apply_filters')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WPMind L1 contract.
            return (bool) apply_filters('wpmind_is_available', $default);
        }
        return $default;
    }

    private function fallbackTranslate($text, $options) {
        if ($this->converter === null) {
            $this->converter = new WPSlug_Converter();
        }
        
        $fallback_options = $options;
        $fallback_options['conversion_mode'] = 'pinyin';
        
        return $this->converter->convert($text, $fallback_options);
    }

    private function cleanTranslatedText($text) {
        $text = wp_strip_all_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/&.+?;/', '', $text);
        $text = preg_replace('/[^a-zA-Z0-9\s\-_]/', '', $text);
        $text = preg_replace('/\s+/', '-', $text);
        $text = preg_replace('/\-+/', '-', $text);
        $text = trim($text, '-_');
        
        return $text;
    }

    public function batchTranslate($items, $options = array()) {
        $results = array();

        if (!is_array($items)) {
            return $results;
        }

        foreach ($items as $item) {
            try {
                $translated = $this->translate($item, $options);
                $results[] = array(
                    'original' => $item,
                    'translated' => $translated,
                    'service' => isset($options['translation_service']) ? $options['translation_service'] : 'none'
                );
            } catch (Exception $e) {
                if (isset($options['debug_mode']) && $options['debug_mode']) {
                }
                $results[] = array(
                    'original' => $item,
                    'translated' => sanitize_title($item),
                    'service' => 'fallback'
                );
            }
        }

        return $results;
    }

    public function getSupportedServices() {
        return array('none', 'google', 'baidu', 'wpmind');
    }

    public function isServiceSupported($service) {
        return in_array($service, $this->getSupportedServices());
    }

    public function isServiceConfigured($service, $options) {
        switch ($service) {
            case 'google':
                return !empty($options['google_api_key']);
            case 'baidu':
                return !empty($options['baidu_app_id']) && !empty($options['baidu_secret_key']);
            case 'wpmind':
                return $this->isWpmindAvailable();
            case 'none':
            default:
                return true;
        }
    }

    public function detectLanguage($text) {
        if (preg_match('/[\x{4e00}-\x{9fff}]/u', $text)) {
            return 'zh';
        }
        if (preg_match('/[\x{0400}-\x{04ff}]/u', $text)) {
            return 'ru';
        }
        if (preg_match('/[\x{0590}-\x{05ff}]/u', $text)) {
            return 'he';
        }
        if (preg_match('/[\x{0600}-\x{06ff}]/u', $text)) {
            return 'ar';
        }
        if (preg_match('/[\x{3040}-\x{309f}]/u', $text)) {
            return 'ja';
        }
        if (preg_match('/[\x{30a0}-\x{30ff}]/u', $text)) {
            return 'ja';
        }
        if (preg_match('/[\x{ac00}-\x{d7af}]/u', $text)) {
            return 'ko';
        }
        
        return 'en';
    }
}
