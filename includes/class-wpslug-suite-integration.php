<?php
/**
 * WenPai ecosystem suite integration for WPSlug.
 *
 * Implements L0 baseline contracts (`wenpai_plugin_display`,
 * `wenpai_site_diagnostics`, `wenpai_admin_ui_site_diagnostics`,
 * `wpcy_service_status`) and L1 WPMind consumer linkage
 * (`wpmind_is_available`, `wpmind_ecosystem_integrations`).
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

class WPSlug_Suite_Integration
{
    /**
     * Whether suite hooks have been registered.
     *
     * @var bool
     */
    private static $initialized = false;

    /**
     * Register all suite-level L0 and L1 hooks idempotently.
     *
     * @return void
     */
    public static function init()
    {
        if (self::$initialized || !function_exists('add_filter')) {
            return;
        }

        $via_registrar = false;
        if (class_exists('WPSlug_Telemetry', false)) {
            WPSlug_Telemetry::init();
            $via_registrar = WPSlug_Telemetry::register_suite();
        }

        if (!$via_registrar) {
            add_filter('wenpai_site_diagnostics', [__CLASS__, 'filter_site_diagnostics']);
            add_filter('wenpai_admin_ui_site_diagnostics', [__CLASS__, 'filter_site_diagnostics']);
            add_filter('wpcy_service_status', [__CLASS__, 'filter_service_status'], 10, 2);
        }
        add_filter('wpmind_ecosystem_integrations', [__CLASS__, 'filter_wpmind_ecosystem_integrations'], 10, 2);

        self::$initialized = true;
    }

    /**
     * Reset initialization guard for unit tests.
     *
     * @internal
     * @return void
     */
    public static function reset_for_tests()
    {
        self::$initialized = false;
        if (class_exists('WPSlug_Telemetry', false)) {
            WPSlug_Telemetry::reset_for_tests();
        }
    }

    /**
     * Resolve display metadata and white-label state via `wenpai_plugin_display`.
     *
     * @return array{
     *     brand: string,
     *     plugin_name: string,
     *     menu_label: string,
     *     homepage_url: string,
     *     help_url: string,
     *     docs_url: string,
     *     feedback_url: string,
     *     icon_style: string,
     *     logo_url: string,
     *     hide_logo: bool,
     *     whitelabel: bool,
     *     hide_links: bool
     * }
     */
    public static function display()
    {
        $canonical_brands = ['文派素格', '文派别名'];
        $legacy_brand = function_exists('wpslug_brand_name') ? wpslug_brand_name() : '文派素格';
        $legacy_plugin = function_exists('wpslug_plugin_name') ? wpslug_plugin_name() : 'WPSlug';

        $defaults = [
            'brand' => $legacy_brand,
            'plugin_name' => $legacy_plugin,
            'menu_label' => '',
            'homepage_url' => 'https://wpcy.com/slug',
            'help_url' => '',
            'docs_url' => 'https://wpcy.com/document',
            'feedback_url' => 'https://meta.cyberforums.com/new-topic?category_id=2&tags=wpslug',
            'icon_style' => 'brand',
            'logo_url' => '',
            'hide_logo' => false,
            'whitelabel' => false,
            'hide_links' => null,
        ];

        $filtered = function_exists('apply_filters')
            ? apply_filters('wenpai_plugin_display', $defaults, 'wpslug') // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite display contract.
            : $defaults;

        if (!is_array($filtered)) {
            $filtered = $defaults;
        }

        $brand = isset($filtered['brand']) && is_string($filtered['brand']) && '' !== trim($filtered['brand'])
            ? trim($filtered['brand'])
            : $defaults['brand'];

        $plugin_name = isset($filtered['plugin_name']) && is_string($filtered['plugin_name']) && '' !== trim($filtered['plugin_name'])
            ? trim($filtered['plugin_name'])
            : $defaults['plugin_name'];

        $menu_label = isset($filtered['menu_label']) && is_string($filtered['menu_label'])
            ? trim($filtered['menu_label'])
            : '';

        $constant_wl = defined('WPCY_WHITELABEL') && (bool) constant('WPCY_WHITELABEL');
        $constant_hide_links = defined('WPCY_WHITELABEL_HIDE_LINKS') && (bool) constant('WPCY_WHITELABEL_HIDE_LINKS');
        $brand_overridden = !in_array($brand, $canonical_brands, true);

        $whitelabel = !empty($filtered['whitelabel'])
            || !empty($filtered['hide_links'])
            || $brand_overridden
            || $constant_wl
            || $constant_hide_links;

        if (array_key_exists('hide_links', $filtered) && null !== $filtered['hide_links']) {
            $hide_links = (bool) $filtered['hide_links'] || $constant_hide_links;
        } else {
            $hide_links = $whitelabel || $constant_hide_links;
        }

        $homepage_url = isset($filtered['homepage_url']) && is_string($filtered['homepage_url'])
            ? trim($filtered['homepage_url'])
            : $defaults['homepage_url'];
        $help_url = isset($filtered['help_url']) && is_string($filtered['help_url'])
            ? trim($filtered['help_url'])
            : '';
        $docs_url = isset($filtered['docs_url']) && is_string($filtered['docs_url'])
            ? trim($filtered['docs_url'])
            : $defaults['docs_url'];
        $feedback_url = isset($filtered['feedback_url']) && is_string($filtered['feedback_url'])
            ? trim($filtered['feedback_url'])
            : $defaults['feedback_url'];

        $raw_icon_style = isset($filtered['icon_style']) && is_string($filtered['icon_style'])
            ? strtolower(trim($filtered['icon_style']))
            : 'brand';
        $icon_style = 'font' === $raw_icon_style ? 'font' : 'brand';
        $logo_url = isset($filtered['logo_url']) && is_string($filtered['logo_url'])
            ? trim($filtered['logo_url'])
            : '';
        $hide_logo = !empty($filtered['hide_logo'])
            || (defined('WPCY_WHITELABEL_HIDE_LOGO') && (bool) constant('WPCY_WHITELABEL_HIDE_LOGO'));

        if ($whitelabel && $hide_links) {
            if ($homepage_url === $defaults['homepage_url']) {
                $homepage_url = '';
            }
            if ($docs_url === $defaults['docs_url']) {
                $docs_url = '';
            }
            if ($feedback_url === $defaults['feedback_url']) {
                $feedback_url = '';
            }
        }

        return [
            'brand' => $brand,
            'plugin_name' => $plugin_name,
            'menu_label' => $menu_label,
            'homepage_url' => $homepage_url,
            'help_url' => $help_url,
            'docs_url' => $docs_url,
            'feedback_url' => $feedback_url,
            'icon_style' => $icon_style,
            'logo_url' => $logo_url,
            'hide_logo' => $hide_logo,
            'whitelabel' => $whitelabel,
            'hide_links' => $hide_links,
        ];
    }

    /**
     * Check whether WPMind is available via the shared `wpmind_is_available` filter.
     *
     * @return bool
     */
    public static function is_wpmind_available()
    {
        if (class_exists('WPSlug_Eco_Services', false) && !WPSlug_Eco_Services::is_enabled('wpmind_ai_gateway')) {
            return false;
        }
        $default = function_exists('wpmind_is_available') && (bool) wpmind_is_available();
        if (function_exists('apply_filters')) {
            return (bool) apply_filters('wpmind_is_available', $default); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WPMind L1 contract.
        }
        return $default;
    }

    /**
     * Check whether WPMind plugin is installed and active (even before a provider key is configured).
     *
     * @return bool
     */
    public static function is_wpmind_installed_active()
    {
        $active = self::is_wpmind_available()
            || defined('WPMIND_VERSION')
            || class_exists('WPMind\\Plugin', false)
            || class_exists('WPMind\\WPMind', false)
            || class_exists('WPMind', false);

        if (!$active && function_exists('get_option')) {
            $plugins = get_option('active_plugins', []);
            if (is_array($plugins) && in_array('wpmind/wpmind.php', $plugins, true)) {
                $active = true;
            }
        }

        if (!$active && function_exists('is_multisite') && is_multisite() && function_exists('get_site_option')) {
            $network_plugins = get_site_option('active_sitewide_plugins', []);
            if (is_array($network_plugins) && array_key_exists('wpmind/wpmind.php', $network_plugins)) {
                $active = true;
            }
        }

        if (function_exists('apply_filters')) {
            return (bool) apply_filters('wpslug_is_wpmind_installed_active', $active);
        }

        return $active;
    }

    /**
     * Build canonical WPSlug admin URL, respecting Wenpai_Admin_Menu suite grouping.
     *
     * @param array<string, mixed> $extra Additional query args.
     * @return string
     */
    public static function settings_url(array $extra = [])
    {
        if (class_exists('Wenpai_Admin_Menu', false) && function_exists('admin_url') && function_exists('add_query_arg')) {
            $url = (string) Wenpai_Admin_Menu::url('wpslug', $extra);
            if ('' !== $url) {
                return $url;
            }
        }

        $query = array_merge(['page' => 'wpslug'], $extra);
        $path = 'options-general.php?' . http_build_query($query);
        return function_exists('admin_url') ? (string) admin_url($path) : $path;
    }

    /**
     * Resolve WPMind admin settings URL, respecting Wenpai_Admin_Menu suite grouping.
     *
     * @return string
     */
    public static function wpmind_settings_url()
    {
        if (class_exists('Wenpai_Admin_Menu', false) && function_exists('admin_url') && function_exists('add_query_arg')) {
            if (method_exists('Wenpai_Admin_Menu', 'plugin_url')) {
                $url = (string) Wenpai_Admin_Menu::plugin_url('wpmind');
                if ('' !== $url) {
                    return $url;
                }
            }
            if (method_exists('Wenpai_Admin_Menu', 'url')) {
                $direct = (string) Wenpai_Admin_Menu::url('wpmind');
                if ('' !== $direct) {
                    return $direct;
                }
            }
        }

        $fallback = 'admin.php?page=wpmind'; // wenpai-lint-disable-line plugin-rules -- WPMind top-level hub fallback when suite/menu helper is absent.
        return function_exists('admin_url') ? (string) admin_url($fallback) : $fallback;
    }

    /**
     * Collect sanitized runtime status snapshot (zero API keys or secrets).
     *
     * @return array{
     *     version: string,
     *     enabled: bool,
     *     mode: string,
     *     mode_label: string,
     *     service: string,
     *     wpmind_available: bool,
     *     ai_linked: bool,
     *     ai_features: string[],
     *     state: string,
     *     pill: string,
     *     summary: string
     * }
     */
    public static function collect_status_snapshot()
    {
        $version = defined('WPSLUG_VERSION') ? (string) WPSLUG_VERSION : '1.3.3';
        $options = [];
        if (class_exists('WPSlug_Settings', false)) {
            $options = (new WPSlug_Settings())->getOptions();
        }
        $options = is_array($options) ? $options : [];

        $enabled = !empty($options['enable_conversion']);
        $mode = isset($options['conversion_mode']) ? (string) $options['conversion_mode'] : 'pinyin';
        $service = isset($options['translation_service']) ? (string) $options['translation_service'] : 'none';
        $pt_modes = isset($options['post_type_modes']) && is_array($options['post_type_modes'])
            ? $options['post_type_modes']
            : [];
        $wpmind_ready = self::is_wpmind_available();

        $mode_labels = [
            'pinyin' => __('本地拼音', 'wpslug'),
            'semantic_pinyin' => __('语义拼音', 'wpslug'),
            'translation' => __('多语言翻译', 'wpslug'),
            'transliteration' => __('外语音译', 'wpslug'),
        ];
        $mode_label = isset($mode_labels[$mode]) ? $mode_labels[$mode] : $mode;

        $service_labels = [
            'wpmind' => __('文派心思', 'wpslug'),
            'google' => __('Google 翻译', 'wpslug'),
            'baidu' => __('百度翻译', 'wpslug'),
            'none' => __('未配置服务', 'wpslug'),
        ];

        $ai_features = [];
        $has_pt_semantic = in_array('semantic_pinyin', $pt_modes, true);
        $has_pt_seo = in_array('seo_slug', $pt_modes, true);
        if ('semantic_pinyin' === $mode || $has_pt_semantic) {
            $ai_features[] = __('语义拼音', 'wpslug');
        }
        if ('wpmind' === $service || $has_pt_seo) {
            $ai_features[] = __('AI 翻译', 'wpslug');
        }
        $ai_linked = !empty($ai_features);

        $needs_config = false;
        if ($enabled && 'translation' === $mode) {
            if ('none' === $service) {
                $needs_config = true;
            } elseif ('wpmind' === $service && !$wpmind_ready) {
                $needs_config = true;
            } elseif ('google' === $service && empty($options['google_api_key'])) {
                $needs_config = true;
            } elseif ('baidu' === $service && (empty($options['baidu_app_id']) || empty($options['baidu_secret_key']))) {
                $needs_config = true;
            }
        } elseif ($enabled && 'semantic_pinyin' === $mode && !$wpmind_ready) {
            $needs_config = true;
        }

        if (!$enabled) {
            $state = 'warn';
            $pill = __('未启用', 'wpslug');
            $summary = __('自动别名转换未开启', 'wpslug');
        } elseif ($needs_config) {
            $state = 'warn';
            $pill = __('待配置', 'wpslug');
            $summary = sprintf(
                /* translators: %s: active conversion mode label */
                __('模式：%s，需完善翻译或文派心思配置（当前回退本地拼音）', 'wpslug'),
                $mode_label
            );
        } else {
            $state = 'ok';
            $pill = __('运行中', 'wpslug');
            if ('translation' === $mode && isset($service_labels[$service])) {
                $summary = sprintf(
                    /* translators: 1: conversion mode label, 2: translation service label */
                    __('已开启 · %1$s（%2$s）', 'wpslug'),
                    $mode_label,
                    $service_labels[$service]
                );
            } else {
                $summary = sprintf(
                    /* translators: %s: active conversion mode label */
                    __('已开启 · %s', 'wpslug'),
                    $mode_label
                );
            }
        }

        return [
            'version' => $version,
            'enabled' => $enabled,
            'mode' => $mode,
            'mode_label' => $mode_label,
            'service' => $service,
            'wpmind_available' => $wpmind_ready,
            'ai_linked' => $ai_linked,
            'ai_features' => $ai_features,
            'state' => $state,
            'pill' => $pill,
            'summary' => $summary,
        ];
    }

    /**
     * Filter `wenpai_site_diagnostics` and `wenpai_admin_ui_site_diagnostics`.
     *
     * Contributes version and active conversion mode summary with zero secrets.
     *
     * @param mixed $entries Existing diagnostic entries.
     * @return array<string|int, mixed>
     */
    public static function filter_site_diagnostics($entries)
    {
        if (!is_array($entries)) {
            $entries = [];
        }

        $display = self::display();
        $snapshot = self::collect_status_snapshot();

        $entries['wpslug'] = [
            'slug' => 'wpslug',
            'label' => $display['brand'],
            'plugin_name' => !empty($display['whitelabel']) ? $display['brand'] : $display['plugin_name'],
            'version' => $snapshot['version'],
            'summary' => $snapshot['summary'],
        ];

        return $entries;
    }

    /**
     * Filter `wpcy_service_status` for the `wpslug` service key.
     *
     * @param mixed $status   Existing service status map.
     * @param mixed $settings Optional WPCY settings snapshot.
     * @return array<string, array<string, string>>
     */
    public static function filter_service_status($status, $settings = [])
    {
        unset($settings);
        if (!is_array($status)) {
            $status = [];
        }

        $snapshot = self::collect_status_snapshot();

        $status['wpslug'] = [
            'summary' => $snapshot['summary'],
            'pill' => $snapshot['pill'],
            'state' => $snapshot['state'],
            'action_label' => 'ok' === $snapshot['state']
                ? __('管理设置', 'wpslug')
                : __('去配置', 'wpslug'),
            'action_url' => self::settings_url(['tab' => 'settings']),
        ];

        return $status;
    }

    /**
     * Filter `wpmind_ecosystem_integrations` so WPMind recognizes WPSlug when active.
     *
     * Updates an existing `wpslug` row in place to avoid duplicates, or appends one.
     *
     * @param mixed $items     Existing integration entries.
     * @param mixed $by_caller Usage stats keyed by caller plugin slug.
     * @return array<int, array<string, mixed>>
     */
    public static function filter_wpmind_ecosystem_integrations($items, $by_caller = [])
    {
        $list = is_array($items) ? array_values($items) : [];
        $stats = is_array($by_caller) && isset($by_caller['wpslug']) && is_array($by_caller['wpslug'])
            ? $by_caller['wpslug']
            : ['requests' => 0, 'tokens' => 0];

        $display = self::display();
        $snapshot = self::collect_status_snapshot();
        $requests = (int) ($stats['requests'] ?? 0);
        $tokens = (int) ($stats['tokens'] ?? 0);
        $linked = $snapshot['ai_linked'] || $requests > 0;

        $entry_name = false !== stripos($display['brand'], $display['plugin_name'])
            ? $display['brand']
            : sprintf('%s（%s）', $display['brand'], $display['plugin_name']);

        $entry = [
            'slug' => 'wpslug',
            'name' => $entry_name,
            'desc' => $linked
                ? __('文章、分类与媒体别名转换已接入文派心思，复用站点模型路由与额度。', 'wpslug')
                : __('已安装文派素格，开启语义拼音或 AI 翻译后即可复用文派心思模型路由。', 'wpslug'),
            'feature' => !empty($snapshot['ai_features'])
                ? implode(' / ', $snapshot['ai_features'])
                : __('AI 别名转换', 'wpslug'),
            'icon' => 'globe',
            'version' => $snapshot['version'],
            'settings_url' => self::settings_url(['tab' => 'settings']),
            'requests' => $requests,
            'tokens' => $tokens,
            'status' => $linked ? __('已联动', 'wpslug') : __('未开启 AI', 'wpslug'),
            'status_tone' => $linked ? 'ok' : 'mute',
            'active' => true,
        ];

        $replaced = false;
        foreach ($list as $idx => $existing) {
            if (is_array($existing) && isset($existing['slug']) && 'wpslug' === sanitize_key((string) $existing['slug'])) {
                $list[$idx] = array_merge($existing, $entry);
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            $list[] = $entry;
        }

        return $list;
    }
}
