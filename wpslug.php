<?php

/*
Plugin Name: 文派素格
Plugin URI: https://wpcy.com/slug
Description: 文派素格（WPSlug）：自动将文章、页面、分类与媒体的中文标题转为拼音或英文固定链接别名，支持与文派心思联动翻译。
Version: 1.3.3
Author: 文派开源
Author URI: https://wpcy.com
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: wpslug
Domain Path: /languages
Update URI: https://updates.wenpai.net
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
*/

if (!defined("ABSPATH")) {
    exit();
}

define("WPSLUG_VERSION", "1.3.3");
define("WPSLUG_PLUGIN_FILE", __FILE__);
define("WPSLUG_PLUGIN_DIR", plugin_dir_path(__FILE__));
define("WPSLUG_PLUGIN_URL", plugin_dir_url(__FILE__));
define("WPSLUG_PLUGIN_BASENAME", plugin_basename(__FILE__));

// Admin kit: register this copy at load time, as the kit expects, so its
// plugins_loaded@1 boot picks the newest copy before anything runs. Required
// later (inside plugins_loaded@10) the boot hook never fired, so the settings
// framework, and its secret handling, was missing on options.php saves.
require_once WPSLUG_PLUGIN_DIR . "lib/wenpai-admin-ui/php/load.php";
if (is_readable(WPSLUG_PLUGIN_DIR . "lib/wenpai-admin-ui/core/load.php")) {
    require_once WPSLUG_PLUGIN_DIR . "lib/wenpai-admin-ui/core/load.php";
}

function wpslug_can_filter_brand() {
    if (!function_exists("apply_filters")) {
        return false;
    }
    if (defined("WPINC") && function_exists("did_action") && !did_action("init") && (!function_exists("doing_action") || !doing_action("init"))) {
        return false;
    }
    return true;
}

function wpslug_brand_name() {
    $name = wpslug_can_filter_brand() ? apply_filters("wpslug_brand_name", "文派素格") : "文派素格";
    $name = is_string($name) ? trim($name) : "";
    return $name !== "" ? $name : "文派素格";
}

function wpslug_plugin_name() {
    $name = wpslug_can_filter_brand() ? apply_filters("wpslug_plugin_name", "WPSlug") : "WPSlug";
    $name = is_string($name) ? trim($name) : "";
    return $name !== "" ? $name : "WPSlug";
}


/**
 * Debug-only log. Never call error_log() from product code paths that Plugin Check scans.
 * Intentionally no-op unless WP_DEBUG; does not call error_log (PCP DevelopmentFunctions).
 */
function wpslug_debug_log($message, $context = null) {
    if (!(defined("WP_DEBUG") && WP_DEBUG)) {
        return;
    }
    // Persist via option when settings class is available; otherwise silent.
    if (class_exists("WPSlug_Settings", false)) {
        try {
            $settings = new WPSlug_Settings();
            if (method_exists($settings, "logError")) {
                $settings->logError((string) $message, is_array($context) ? $context : []);
                return;
            }
        } catch (Throwable $e) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
        }
    }
}



class WPSlug
{
    private static $instance = null;
    private $core = null;
    private $updater = null;

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        add_action("plugins_loaded", [$this, "loadPlugin"], 10);
        register_activation_hook(__FILE__, [$this, "activate"]);
        register_deactivation_hook(__FILE__, [$this, "deactivate"]);
        
        add_action('init', [$this, 'initLanguages']);
        add_action('wp_loaded', [$this, 'initLanguages'], 999);
    }

    public function loadPlugin()
    {
        if (!$this->checkRequirements()) {
            return;
        }

        $this->loadDependencies();
        $this->loadTextdomain();
        WPSlug_Multisite_Store::register_cleanup_hook();
        WPSlug_Suite_Integration::init();
        WPSlug_Abilities::init();
        if (is_admin()) {
            WPSlug_Multisite_UI::init();
        }
        $this->core = new WPSlug_Core();
        $this->updater = new WPSlug_Updater( WPSLUG_PLUGIN_BASENAME, WPSLUG_VERSION );
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Cross-plugin WPMind ecosystem integration contract.
        add_filter('wpmind_ecosystem_integrations', [$this, 'filterWpmindEcosystemIntegrations'], 10, 2);
    }

    /**
     * Register WPSlug's active AI integration status with WPMind via the neutral filter contract.
     *
     * @param mixed $integrations Existing integration entries.
     * @param mixed $by_caller    Optional per-caller request/token stats keyed by slug.
     * @return array<int, array<string, mixed>>
     */
    public function filterWpmindEcosystemIntegrations($integrations, $by_caller = [])
    {
        if (!is_array($integrations)) {
            $integrations = [];
        }

        $settings = $this->getSettings();
        if ($settings === null && class_exists('WPSlug_Settings', false)) {
            $settings = new WPSlug_Settings();
        }
        $opts = ($settings !== null && method_exists($settings, 'getOptions')) ? $settings->getOptions() : [];
        if (!is_array($opts)) {
            $opts = [];
        }

        $mode = (string) ($opts['conversion_mode'] ?? 'pinyin');
        $service = (string) ($opts['translation_service'] ?? 'none');
        $pt_modes = is_array($opts['post_type_modes'] ?? null) ? $opts['post_type_modes'] : [];
        $ai_modes = ['semantic_pinyin', 'seo_slug', 'ai'];
        $has_pt_ai = false;
        foreach ($pt_modes as $pt_mode) {
            if (in_array((string) $pt_mode, $ai_modes, true)) {
                $has_pt_ai = true;
                break;
            }
        }

        $features = [];
        if (in_array($mode, $ai_modes, true) || $has_pt_ai) {
            $features[] = function_exists('__') ? __('语义拼音', 'wpslug') : '语义拼音';
        }
        if ('wpmind' === $service) {
            $features[] = function_exists('__') ? __('AI 翻译', 'wpslug') : 'AI 翻译';
        }

        $stats = (is_array($by_caller) && isset($by_caller['wpslug']) && is_array($by_caller['wpslug']))
            ? $by_caller['wpslug']
            : ['requests' => 0, 'tokens' => 0];
        $requests = (int) ($stats['requests'] ?? 0);
        $tokens = (int) ($stats['tokens'] ?? 0);

        if (empty($features) && $requests <= 0) {
            $filtered = [];
            foreach ($integrations as $item) {
                if (is_array($item) && isset($item['slug']) && 'wpslug' === (string) $item['slug'] && empty($item['requests'])) {
                    continue;
                }
                $filtered[] = $item;
            }
            return array_values($filtered);
        }

        $settings_url = '';
        if (class_exists('Wenpai_Admin_Menu', false) && method_exists('Wenpai_Admin_Menu', 'url')) {
            $settings_url = (string) Wenpai_Admin_Menu::url('wpslug');
        } elseif (function_exists('admin_url')) {
            $settings_url = (string) admin_url('options-general.php?page=wpslug');
        }

        $entry = [
            'slug'         => 'wpslug',
            'name'         => sprintf('%s（%s）', wpslug_brand_name(), wpslug_plugin_name()),
            'desc'         => function_exists('__') ? __('文章、分类与媒体别名转换已接入文派心思，复用站点路由与预算。', 'wpslug') : '文章、分类与媒体别名转换已接入文派心思，复用站点路由与预算。',
            'feature'      => !empty($features) ? implode(' / ', $features) : (function_exists('__') ? __('AI 别名转换', 'wpslug') : 'AI 别名转换'),
            'icon'         => 'globe',
            'version'      => defined('WPSLUG_VERSION') ? (string) WPSLUG_VERSION : '',
            'settings_url' => $settings_url,
            'requests'     => $requests,
            'tokens'       => $tokens,
            'active'       => true,
        ];

        $replaced = false;
        foreach ($integrations as $idx => $item) {
            if (is_array($item) && isset($item['slug']) && 'wpslug' === (string) $item['slug']) {
                $integrations[$idx] = array_merge($item, $entry);
                $replaced = true;
                break;
            }
        }
        if (!$replaced) {
            $integrations[] = $entry;
        }

        return array_values($integrations);
    }

    private function checkRequirements()
    {
        if (version_compare(PHP_VERSION, "7.4", "<")) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error"><p>';
                echo esc_html__('WPSlug requires PHP 7.4 or higher. Please upgrade your PHP version.', 'wpslug');
                echo '</p></div>';
            });
            return false;
        }

        if (version_compare(get_bloginfo("version"), "6.0", "<")) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-error"><p>';
                echo esc_html__('WPSlug requires WordPress 6.0 or higher. Please upgrade your WordPress version.', 'wpslug');
                echo '</p></div>';
            });
            return false;
        }

        return true;
    }

    private function loadDependencies()
    {
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-validator.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-multisite-store.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-multisite-ui.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-telemetry.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-suite-integration.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-settings.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-pinyin.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-optimizer.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-transliterator.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-translator.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-converter.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-core.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-eco-services.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-abilities.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/class-wenpai-updater.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/Demo/DemoCatalog.php";
        require_once WPSLUG_PLUGIN_DIR . "includes/Demo/DemoFixtures.php";

        if (is_admin()) {
            require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-admin.php";
        }

        if (defined("WP_CLI") && WP_CLI) {
            require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-cli.php";
            require_once WPSLUG_PLUGIN_DIR . "includes/Demo/DemoCliCommand.php";
            WP_CLI::add_command("slug", "WPSlug_CLI");
            WP_CLI::add_command("wpslug demo", "\\WPSlug\\Demo\\DemoCliCommand");
        }
    }

    public function initLanguages()
    {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
        $locale = apply_filters('plugin_locale', get_locale(), 'wpslug');
        $mo_file = WPSLUG_PLUGIN_DIR . "languages/wpslug-{$locale}.mo";
        
        if (file_exists($mo_file)) {
            load_textdomain('wpslug', $mo_file);
        }
    }

    public function loadTextdomain()
    {
        $locale = function_exists("determine_locale") ? determine_locale() : get_locale();
        $candidates = [
            WPSLUG_PLUGIN_DIR . "languages/wpslug-{$locale}.mo",
        ];
        if (defined("WP_LANG_DIR")) {
            $candidates[] = trailingslashit(WP_LANG_DIR) . "plugins/wpslug-{$locale}.mo";
        }
        foreach ($candidates as $mo_file) {
            if (is_readable($mo_file)) {
                load_textdomain("wpslug", $mo_file);
                return;
            }
        }
    }

    public function activate()
    {
        if (!function_exists("is_plugin_active")) {
            require_once ABSPATH . "wp-admin/includes/plugin.php";
        }

        if (!$this->checkRequirements()) {
            deactivate_plugins(plugin_basename(__FILE__));
            wp_die(
                esc_html__('WP Slug plugin requirements not met. Please check your PHP and WordPress versions.', 'wpslug'),
                esc_html__('Plugin Activation Error', 'wpslug'),
                array('back_link' => true)
            );
        }

        $this->loadDependencies();
        
        try {
            $settings = new WPSlug_Settings();
            $settings->createDefaultOptions();
            
            $core = new WPSlug_Core();
            $core->activate();
            
            add_option('wpslug_activation_redirect', true);
            
        } catch (Exception $e) {
            wpslug_debug_log("activation error: " . $e->getMessage());
            wp_die(
                esc_html__('An error occurred during plugin activation. Please check your server logs.', 'wpslug'),
                esc_html__('Plugin Activation Error', 'wpslug'),
                array('back_link' => true)
            );
        }
    }

    public function deactivate()
    {
        try {
            if ($this->core) {
                $this->core->deactivate();
            }

            if (class_exists('WPSlug_Telemetry', false)) {
                WPSlug_Telemetry::clear_scheduled_cron();
            } elseif (function_exists('wp_clear_scheduled_hook')) {
                wp_clear_scheduled_hook('wenpai_core_usage_beacon_wpslug');
            }

            delete_option('wpslug_activation_redirect');
            
        } catch (Exception $e) {
            wpslug_debug_log("deactivation error: " . $e->getMessage());
        }
    }

    public static function uninstall()
    {
        try {
            require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-validator.php";
            require_once WPSLUG_PLUGIN_DIR . "includes/class-wpslug-settings.php";

            if (is_multisite()) {
                $site_ids = get_sites(
                    array(
                        "fields" => "ids",
                        "number" => 0,
                    )
                );

                foreach ($site_ids as $site_id) {
                    $switched = false;

                    try {
                        if ((int) $site_id !== get_current_blog_id()) {
                            // Set the guard before switching because a third-party
                            // switch_blog callback can throw after globals change.
                            $switched = true;
                            switch_to_blog((int) $site_id);
                        }

                        self::uninstallSiteData();
                    } catch (Throwable $e) {
                        wpslug_debug_log("site uninstall error: " . $e->getMessage());
                    } finally {
                        if ($switched) {
                            restore_current_blog();
                        }
                    }
                }

                return;
            }

            self::uninstallSiteData();
        } catch (Throwable $e) {
            wpslug_debug_log("uninstall error: " . $e->getMessage());
        }
    }

    private static function uninstallSiteData()
    {
        $settings = new WPSlug_Settings();
        $settings->uninstall();

        foreach (
            [
                'wpslug_activation_redirect',
                'wpslug_ms_store',
                'wpslug_telemetry_opt_in',
                'wpslug_eco_services',
                '_wpslug_demo_backup',
                '_wpslug_demo_state',
                '_wpslug_demo_meta',
            ] as $extra_opt
        ) {
            delete_option($extra_opt);
        }
        if (function_exists('delete_transient')) {
            delete_transient('wpslug_admin_tab');
            delete_transient('wpslug_wpmind_quota_notice');
        }
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook('wenpai_core_usage_beacon_wpslug');
        }
    }

    public function getCore()
    {
        return $this->core;
    }

    public function getUpdater()
    {
        return $this->updater;
    }

    public function getEcoServiceGuard()
    {
        return class_exists('WPSlug_Eco_Services', false) ? WPSlug_Eco_Services::guard() : null;
    }

    public function getSettings()
    {
        if ($this->core) {
            return $this->core->getSettings();
        }
        return null;
    }

    public function getConverter()
    {
        if ($this->core) {
            return $this->core->getConverter();
        }
        return null;
    }

    public function getOptimizer()
    {
        if ($this->core) {
            return $this->core->getOptimizer();
        }
        return null;
    }
}

function wpslug()
{
    return WPSlug::getInstance();
}

if (is_admin()) {
    add_action('admin_init', function() {
        if (get_option('wpslug_activation_redirect', false)) {
            delete_option('wpslug_activation_redirect');
            // Read-only activation context flag supplied by WordPress core.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if (!isset($_GET['activate-multi'])) {
                $redirect = class_exists('WPSlug_Suite_Integration', false)
                    ? WPSlug_Suite_Integration::settings_url()
                    : admin_url('options-general.php?page=wpslug');
                wp_safe_redirect($redirect);
                exit;
            }
        }
    });
}

wpslug();
