<?php
/**
 * WenPai 插件更新器（WPSlug 适配器）
 *
 * 将 Update URI: https://updates.wenpai.net 的更新检测与弹窗详情委托给
 * WenPai Plugin Core 的 `\WenPai\PluginCore\Updater\UpdaterClient`，同时保留
 * 公开 API、覆盖过滤器（`wpslug_updater_override` / `wenpai_updater_override`）、
 * 非标准目录（如 CI 的 `hostexecutor/`）本地头兜底与 `wp_kses_post()` 弹窗清洗。
 *
 * @package  WPSlug
 * @version  1.3.0
 * @requires WordPress 6.0+
 * @requires PHP 7.4+
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( class_exists( 'WPSlug_Updater' ) ) {
    return;
}

class WPSlug_Updater {

    const VERSION         = '1.3.0';
    const API_URL         = 'https://updates.wenpai.net/api/v1';
    const PLUGIN_HOME_URL = 'https://wpcy.com/slug';
    const PLUGIN_SLUG     = 'wpslug';
    const BOOT_PRIORITY   = 5;

    /** @var self|null */
    private static $instance = null;

    /** @var string */
    private $plugin_file;

    /** @var string */
    private $slug;

    /** @var string */
    private $version;

    /** @var array<string, mixed> */
    private $options;

    /** @var \WenPai\PluginCore\Updater\UpdaterClient|null */
    private $client = null;

    /** @var bool */
    private $booted = false;

    /** @var bool */
    private $registered = false;

    /**
     * 初始化更新器；若在 `plugins_loaded` 之前构造则延后至优先级 5（核心仲裁为 0）。
     *
     * @param string               $plugin_file 插件主文件 basename。
     * @param string               $version     当前插件版本。
     * @param array<string, mixed> $options     可选 UpdaterClient 配置项。
     */
    public function __construct( string $plugin_file, string $version, array $options = [] ) {
        $this->plugin_file = ltrim( trim( $plugin_file ), '/\\' );
        $this->slug        = ( isset( $options['slug'] ) && is_string( $options['slug'] ) && '' !== trim( $options['slug'] ) )
            ? trim( $options['slug'] )
            : self::PLUGIN_SLUG;
        $this->version     = trim( $version );
        $this->options     = $options;
        self::$instance    = $this;

        $should_defer = function_exists( 'add_action' )
            && function_exists( 'did_action' )
            && 0 === did_action( 'plugins_loaded' )
            && ( ! function_exists( 'doing_action' ) || ! doing_action( 'plugins_loaded' ) );

        if ( $should_defer ) {
            add_action( 'plugins_loaded', [ $this, 'boot' ], self::BOOT_PRIORITY );
        } else {
            $this->boot();
        }
    }

    /** @return self|null */
    public static function get_instance(): ?self {
        return self::$instance;
    }

    public static function reset_for_tests(): void {
        self::$instance = null;
    }

    /**
     * 构造并注册委托的 UpdaterClient（幂等）。
     *
     * @return void
     */
    public function boot(): void {
        if ( $this->booted ) {
            return;
        }
        $this->booted = true;

        $this->client = $this->create_client();
        if ( null !== $this->client ) {
            $this->registered = $this->client->register();
            if ( $this->registered && function_exists( 'add_filter' ) ) {
                add_filter( 'plugins_api', [ $this, 'finalize_plugin_info_filter' ], 25, 3 );
            }
            return;
        }

        if ( ! $this->is_overridden() && function_exists( 'add_filter' ) ) {
            add_filter( 'update_plugins_updates.wenpai.net', [ $this, 'check_update' ], 10, 4 );
            add_filter( 'plugins_api', [ $this, 'plugin_info' ], 20, 3 );
            $this->registered = true;
        }
    }

    /** @return \WenPai\PluginCore\Updater\UpdaterClient|null */
    public function get_client() {
        return $this->client;
    }

    public function is_using_plugin_core(): bool {
        return null !== $this->client;
    }

    public function is_registered(): bool {
        return $this->registered;
    }

    /**
     * 检查插件更新（委托 UpdaterClient）。
     *
     * @param array<string, mixed>|object|false $update      当前更新数据。
     * @param array<string, mixed>              $plugin_data 插件头信息。
     * @param string                            $plugin_file 插件文件路径。
     * @param string[]                          $locales     语言列表。
     * @return object|array<string, mixed>|false
     */
    public function check_update( $update, array $plugin_data, string $plugin_file, array $locales ) {
        $client = $this->ensure_client();
        if ( null === $client ) {
            return $update;
        }

        $result = $client->check_update( $update, $plugin_data, $plugin_file, $locales );
        if ( $result instanceof \stdClass ) {
            $icons         = isset( $result->icons ) && is_array( $result->icons ) ? $result->icons : [];
            $url           = isset( $result->url ) && is_string( $result->url ) ? $result->url : '';
            $media         = self::normalize_update_assets( $icons, $url );
            $result->icons = $media['icons'];
            $result->url   = $media['url'];
        }

        return $result;
    }

    /**
     * Drop broken remote SVG icons and fill an empty or non-product plugin URL.
     *
     * @param array<string, string> $icons Icon URLs from the update API.
     * @param string                $url   Plugin URL from the update API.
     * @return array{icons: array<string, string>, url: string}
     * @since 1.2.3
     */
    public static function normalize_update_assets( array $icons, string $url = '' ): array {
        $candidate_url = ( '' !== $url && false !== strpos( $url, 'wpcy.com/slug' ) ) ? $url : '';

        if ( class_exists( '\\WenPai\\PluginCore\\Updater\\UpdaterClient', false ) ) {
            return \WenPai\PluginCore\Updater\UpdaterClient::normalize_update_assets(
                $icons,
                $candidate_url,
                self::PLUGIN_HOME_URL
            );
        }

        unset( $icons['svg'] );
        $clean_icons = [];
        foreach ( $icons as $key => $icon_url ) {
            $trimmed = trim( $icon_url );
            if ( 0 === strpos( $trimmed, 'https://' ) ) {
                $clean_icons[ $key ] = $trimmed;
            }
        }

        return [
            'icons' => $clean_icons,
            'url'   => '' !== $candidate_url ? $candidate_url : self::PLUGIN_HOME_URL,
        ];
    }

    /**
     * Sanitize all plugin_info modal section strings via `wp_kses_post()`.
     *
     * @param \stdClass $info Plugin information object.
     * @return \stdClass
     */
    public static function sanitize_plugin_info_sections( \stdClass $info ): \stdClass {
        if ( empty( $info->sections ) || ! is_array( $info->sections ) ) {
            return $info;
        }

        $sanitized = [];
        foreach ( $info->sections as $key => $content ) {
            if ( ! is_string( $key ) || ! is_scalar( $content ) ) {
                continue;
            }
            $raw = (string) $content;
            if ( function_exists( 'wp_kses_post' ) ) {
                $sanitized[ $key ] = wp_kses_post( $raw );
            } else {
                $clean             = (string) preg_replace( '#<(script|style|iframe|object|embed)\b[^>]*>.*?</\1>#is', '', $raw );
                $clean             = strip_tags( $clean, '<p><br><ul><ol><li><strong><em><code><pre><a><h2><h3><h4>' );
                $clean             = (string) preg_replace( '/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean );
                $clean             = (string) preg_replace( '/\bhref\s*=\s*(["\'])\s*javascript:[^"\']*\1/i', 'href="#"', $clean );
                $sanitized[ $key ] = $clean;
            }
        }
        $info->sections = $sanitized;

        return $info;
    }

    /**
     * 插件详情弹窗数据（委托 UpdaterClient，并执行本地头兜底与 wp_kses_post 清洗）。
     *
     * @param false|object|array<string, mixed> $result 当前结果。
     * @param string                            $action API 动作。
     * @param object                            $args   请求参数。
     * @return false|object|array<string, mixed>
     */
    public function plugin_info( $result, string $action, object $args ) {
        if ( 'plugin_information' !== $action || ! isset( $args->slug ) || (string) $args->slug !== $this->slug ) {
            return $result;
        }

        $client = $this->ensure_client();
        $info   = ( null !== $client ) ? $client->plugin_info( $result, $action, $args ) : $result;

        return $this->finalize_plugin_info_filter( $info, $action, $args );
    }

    /**
     * Post-filter on `plugins_api` (priority 25): local header fallback + `wp_kses_post()`.
     *
     * @param false|object|array<string, mixed> $result Current plugins_api payload.
     * @param string                            $action API action.
     * @param object                            $args   Request arguments.
     * @return false|object|array<string, mixed>
     */
    public function finalize_plugin_info_filter( $result, string $action, object $args ) {
        if ( 'plugin_information' !== $action || ! isset( $args->slug ) || (string) $args->slug !== $this->slug ) {
            return $result;
        }

        if ( ! ( $result instanceof \stdClass ) ) {
            $fallback = $this->build_local_fallback_info();
            if ( ! ( $fallback instanceof \stdClass ) ) {
                return $result;
            }
            $result = $fallback;
        } else {
            $result = $this->overlay_local_fallback_metadata( $result );
        }

        $icons            = isset( $result->icons ) && is_array( $result->icons ) ? $result->icons : [];
        $home             = isset( $result->homepage ) && is_string( $result->homepage ) ? $result->homepage : '';
        $media            = self::normalize_update_assets( $icons, $home );
        $result->icons    = $media['icons'];
        $result->homepage = $media['url'];
        $result->slug     = $this->slug;

        return self::sanitize_plugin_info_sections( $result );
    }

    /** @return \WenPai\PluginCore\Updater\UpdaterClient|null */
    private function ensure_client() {
        if ( null === $this->client ) {
            $this->client = $this->create_client();
        }
        return $this->client;
    }

    /** @return \WenPai\PluginCore\Updater\UpdaterClient|null */
    private function create_client() {
        if ( ! class_exists( '\\WenPai\\PluginCore\\Updater\\UpdaterClient', false ) ) {
            return null;
        }

        $opts                    = $this->options;
        $opts['slug']            = $this->slug;
        $opts['home_url']        = ( isset( $opts['home_url'] ) && is_string( $opts['home_url'] ) && '' !== trim( $opts['home_url'] ) )
            ? trim( $opts['home_url'] )
            : self::PLUGIN_HOME_URL;
        $opts['api_url']         = ( isset( $opts['api_url'] ) && is_string( $opts['api_url'] ) && '' !== trim( $opts['api_url'] ) )
            ? trim( $opts['api_url'] )
            : self::API_URL;
        $opts['override_filter'] = ( isset( $opts['override_filter'] ) && is_string( $opts['override_filter'] ) && '' !== trim( $opts['override_filter'] ) )
            ? trim( $opts['override_filter'] )
            : 'wpslug_updater_override';

        if ( ! isset( $opts['brand_callback'] ) && function_exists( 'wpslug_brand_name' ) ) {
            $opts['brand_callback'] = 'wpslug_brand_name';
        }
        if ( ! isset( $opts['plugins_root'] ) || ! is_string( $opts['plugins_root'] ) || '' === trim( $opts['plugins_root'] ) ) {
            $root = $this->resolve_plugins_root_for_client();
            if ( '' !== $root ) {
                $opts['plugins_root'] = $root;
            }
        }

        return new \WenPai\PluginCore\Updater\UpdaterClient( $this->plugin_file, $this->version, $opts );
    }

    private function is_overridden(): bool {
        if ( ! function_exists( 'apply_filters' ) ) {
            return false;
        }
        if ( (bool) apply_filters( 'wpslug_updater_override', false, $this->slug, $this->plugin_file ) ) {
            return true;
        }
        return (bool) apply_filters(
            'wenpai_updater_override', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai ecosystem hook.
            false,
            $this->slug,
            $this->plugin_file
        );
    }

    private function resolve_plugins_root_for_client(): string {
        if ( defined( 'WP_PLUGIN_DIR' ) ) {
            $wp_root = rtrim( (string) WP_PLUGIN_DIR, '/\\' );
            if ( '' !== $wp_root && is_readable( $wp_root . '/' . $this->plugin_file ) ) {
                return $wp_root;
            }
        }

        $local_path = $this->resolve_local_plugin_path();
        if ( '' !== $local_path ) {
            $actual_basename = basename( dirname( $local_path ) ) . '/' . basename( $local_path );
            if ( $actual_basename === $this->plugin_file ) {
                return dirname( dirname( $local_path ) );
            }
        }

        return '';
    }

    private function resolve_local_plugin_path(): string {
        $candidates = [];
        if ( isset( $this->options['local_plugin_file'] ) && is_string( $this->options['local_plugin_file'] ) ) {
            $candidates[] = trim( $this->options['local_plugin_file'] );
        }
        if ( isset( $this->options['plugins_root'] ) && is_string( $this->options['plugins_root'] ) && '' !== trim( $this->options['plugins_root'] ) ) {
            $root         = rtrim( trim( $this->options['plugins_root'] ), '/\\' );
            $candidates[] = $root . '/' . $this->plugin_file;
            $candidates[] = $root . '/wpslug.php';
        }
        if ( defined( 'WP_PLUGIN_DIR' ) ) {
            $candidates[] = rtrim( (string) WP_PLUGIN_DIR, '/\\' ) . '/' . $this->plugin_file;
        }
        if ( defined( 'WPSLUG_PLUGIN_FILE' ) ) {
            $candidates[] = (string) WPSLUG_PLUGIN_FILE;
        }
        if ( defined( 'WPSLUG_PLUGIN_DIR' ) ) {
            $candidates[] = rtrim( (string) WPSLUG_PLUGIN_DIR, '/\\' ) . '/wpslug.php';
        }
        $candidates[] = dirname( __DIR__ ) . '/wpslug.php';

        foreach ( $candidates as $path ) {
            if ( '' !== $path && is_readable( $path ) ) {
                return $path;
            }
        }
        return '';
    }

    /** @return \stdClass|false */
    private function build_local_fallback_info() {
        $local_path = $this->resolve_local_plugin_path();
        if ( '' === $local_path ) {
            return false;
        }

        $brand_cb = ( isset( $this->options['brand_callback'] ) && is_callable( $this->options['brand_callback'] ) )
            ? $this->options['brand_callback']
            : ( function_exists( 'wpslug_brand_name' ) ? 'wpslug_brand_name' : null );

        if ( class_exists( '\\WenPai\\PluginCore\\Updater\\UpdaterInfoFormatter', false ) ) {
            $actual_basename = basename( dirname( $local_path ) ) . '/' . basename( $local_path );
            $built           = \WenPai\PluginCore\Updater\UpdaterInfoFormatter::build_plugin_info(
                [],
                $actual_basename,
                $this->slug,
                $this->version,
                self::PLUGIN_HOME_URL,
                $brand_cb,
                dirname( dirname( $local_path ) )
            );
            if ( $built instanceof \stdClass ) {
                return $built;
            }
        }

        $headers = $this->read_local_headers( $local_path );
        if ( empty( $headers ) ) {
            return false;
        }

        $info               = new \stdClass();
        $info->name         = is_callable( $brand_cb ) ? (string) call_user_func( $brand_cb ) : ( $headers['Name'] ?? $this->slug );
        $info->slug         = $this->slug;
        $info->version      = $this->version;
        $info->author       = $headers['Author'] ?? '';
        $info->homepage     = ! empty( $headers['PluginURI'] ) ? $headers['PluginURI'] : self::PLUGIN_HOME_URL;
        $info->icons        = [];
        $info->requires     = $headers['RequiresWP'] ?? '';
        $info->tested       = $headers['TestedUpTo'] ?? '';
        $info->requires_php = $headers['RequiresPHP'] ?? '';
        $info->sections     = [ 'description' => $headers['Description'] ?? '' ];
        $info->external     = true;

        return $info;
    }

    private function overlay_local_fallback_metadata( \stdClass $info ): \stdClass {
        $headers = $this->read_local_headers( $this->resolve_local_plugin_path() );
        if ( empty( $headers ) ) {
            return $info;
        }

        if ( function_exists( 'wpslug_brand_name' ) ) {
            $info->name = wpslug_brand_name();
        } elseif ( ! empty( $headers['Name'] ) ) {
            $info->name = $headers['Name'];
        }
        if ( ! empty( $headers['Author'] ) ) {
            $info->author = $headers['Author'];
        }
        if ( ! empty( $headers['RequiresWP'] ) ) {
            $info->requires = $headers['RequiresWP'];
        }
        if ( ! empty( $headers['RequiresPHP'] ) ) {
            $info->requires_php = $headers['RequiresPHP'];
        }
        if ( ! empty( $headers['TestedUpTo'] ) ) {
            $info->tested = $headers['TestedUpTo'];
        }
        if ( ! empty( $headers['Description'] ) ) {
            if ( ! isset( $info->sections ) || ! is_array( $info->sections ) ) {
                $info->sections = [];
            }
            if ( empty( $info->sections['description'] ) ) {
                $info->sections['description'] = $headers['Description'];
            }
        }

        return $info;
    }

    /** @return array<string, string> */
    private function read_local_headers( string $plugin_path ): array {
        if ( '' === $plugin_path || ! is_readable( $plugin_path ) ) {
            return [];
        }

        $headers = [];
        if ( function_exists( 'get_plugin_data' ) ) {
            $parsed = get_plugin_data( $plugin_path, false, false );
            foreach ( $parsed as $k => $v ) {
                if ( is_string( $v ) ) {
                    $headers[ $k ] = $v;
                }
            }
        }

        if ( empty( $headers ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin header read (first 8 KB).
            $head = (string) file_get_contents( $plugin_path, false, null, 0, 8192 );
            $map  = [
                'Name'        => 'Plugin Name',
                'PluginURI'   => 'Plugin URI',
                'Version'     => 'Version',
                'Description' => 'Description',
                'Author'      => 'Author',
                'RequiresWP'  => 'Requires at least',
                'RequiresPHP' => 'Requires PHP',
                'TestedUpTo'  => 'Tested up to',
            ];
            foreach ( $map as $key => $label ) {
                if ( 1 === preg_match( '/^[ \t\/*#@]*' . preg_quote( $label, '/' ) . ':(.*)$/mi', $head, $m ) ) {
                    $headers[ $key ] = trim( $m[1] );
                }
            }
        }

        $readme = dirname( $plugin_path ) . '/readme.txt';
        if ( is_readable( $readme ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local shipped readme.txt metadata read.
            $raw = (string) file_get_contents( $readme, false, null, 0, 8192 );
            if ( 1 === preg_match( '/^Tested up to:\s*(\S+)\s*$/mi', $raw, $m ) ) {
                $headers['TestedUpTo'] = trim( $m[1] );
            }
            if ( 1 === preg_match( '/^Requires at least:\s*(\S+)\s*$/mi', $raw, $m ) ) {
                $headers['RequiresWP'] = trim( $m[1] );
            }
            if ( 1 === preg_match( '/^Requires PHP:\s*(\S+)\s*$/mi', $raw, $m ) ) {
                $headers['RequiresPHP'] = trim( $m[1] );
            }
        }

        return $headers;
    }
}
