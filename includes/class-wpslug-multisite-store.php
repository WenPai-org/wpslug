<?php
/**
 * Multisite M1 option store, lock enforcement, menu visibility, and site cleanup.
 *
 * Bridges WenPai\PluginCore\Storage\MultisiteOptionStore (v0.2.0) with WPSlug
 * options under MODE_NETWORK_DEFAULT_SITE_OVERRIDE.
 *
 * @package WPSlug
 * @since   1.3.3
 */

use WenPai\PluginCore\Storage\MultisiteOptionStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPSlug_Multisite_Store', false ) ) {

	/**
	 * Manages M1 multisite defaults, field locks, subsite menu visibility, and cleanup.
	 */
	final class WPSlug_Multisite_Store {

		const STORE_OPTION = 'wpslug_ms_store';

		/**
		 * Key WPSlug fields lockable by Network Super Admins on Network Admin.
		 *
		 * @var array<int, string>
		 */
		const LOCKABLE_KEYS = array(
			'enable_conversion',
			'conversion_mode',
			'pinyin_format',
			'pinyin_separator',
			'max_length',
			'force_lowercase',
			'auto_convert',
			'convert_on_publish_only',
			'translation_service',
			'enable_seo_optimization',
			'disable_file_convert',
			'media_conversion_mode',
		);

		/**
		 * Cached MultisiteOptionStore instance.
		 *
		 * @var MultisiteOptionStore|null
		 */
		private static $store = null;

		/**
		 * Whether wp_delete_site cleanup hook has been wired.
		 *
		 * @var bool
		 */
		private static $cleanup_registered = false;

		/**
		 * Ensure wenpai-plugin-core loader is available.
		 *
		 * @return void
		 */
		public static function ensure_core_loaded(): void {
			if ( class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore', false ) ) {
				return;
			}
			$core_loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
			if ( is_readable( $core_loader ) ) {
				require_once $core_loader;
			}
			if ( ! class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore', false ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
				wenpai_plugin_core_boot();
			}
		}

		/**
		 * Canonical default values for M1-governed WPSlug options.
		 *
		 * @return array<string, mixed>
		 */
		public static function defaults(): array {
			if ( class_exists( 'WPSlug_Settings', false ) ) {
				$settings = new WPSlug_Settings();
				$defs     = $settings->getDefaults();
				if ( is_array( $defs ) && ! empty( $defs ) ) {
					return $defs;
				}
			}
			return array(
				'enable_conversion'          => true,
				'conversion_mode'            => 'pinyin',
				'pinyin_separator'           => '-',
				'pinyin_format'              => 'full',
				'max_length'                 => 50,
				'force_lowercase'            => true,
				'transliteration_method'     => 'basic',
				'translation_service'        => 'none',
				'translation_source_lang'    => 'auto',
				'translation_target_lang'    => 'en',
				'enabled_post_types'         => array( 'post', 'page' ),
				'post_type_modes'            => array(),
				'enabled_taxonomies'         => array( 'category', 'post_tag' ),
				'auto_convert'               => true,
				'convert_on_publish_only'    => true,
				'preserve_english'           => true,
				'preserve_numbers'           => true,
				'disable_file_convert'       => false,
				'media_conversion_mode'      => 'normal',
				'media_file_prefix'          => '',
				'preserve_media_extension'   => true,
				'show_slug_column'           => false,
				'show_editor_panel'          => false,
				'enable_seo_optimization'    => true,
				'remove_stop_words'          => true,
				'smart_punctuation'          => true,
				'mixed_content_optimization' => true,
				'seo_max_words'              => 20,
			);
		}

		/**
		 * Optional wp-config.php constant overrides for critical conversion keys.
		 *
		 * @return array<string, string>
		 */
		public static function constant_map(): array {
			return array(
				'conversion_mode'     => 'WPSLUG_CONVERSION_MODE',
				'translation_service' => 'WPSLUG_TRANSLATION_SERVICE',
			);
		}

		/**
		 * Return the shared MultisiteOptionStore instance (M1: network_default_site_override).
		 *
		 * @param bool $fresh Force a fresh store instance (for unit tests).
		 * @return MultisiteOptionStore|null
		 */
		public static function store( bool $fresh = false ): ?MultisiteOptionStore {
			self::ensure_core_loaded();
			if ( ! class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore', false ) ) {
				return null;
			}
			if ( $fresh || null === self::$store ) {
				self::$store = new MultisiteOptionStore(
					'wpslug',
					self::STORE_OPTION,
					MultisiteOptionStore::MODE_NETWORK_DEFAULT_SITE_OVERRIDE,
					array(
						'defaults'      => self::defaults(),
						'constant_map'  => self::constant_map(),
						'autoload'      => false,
						'lock_meta_key' => '_network_locked',
					)
				);
			}
			return self::$store;
		}

		/**
		 * Reset cached store and hook state for isolated unit tests.
		 *
		 * @return void
		 */
		public static function reset_for_tests(): void {
			self::$store              = null;
			self::$cleanup_registered = false;
		}

		/**
		 * Wire wp_delete_site cleanup hook cleanly via MultisiteOptionStore.
		 *
		 * @return void
		 */
		public static function register_cleanup_hook(): void {
			if ( self::$cleanup_registered ) {
				return;
			}
			$store = self::store();
			if ( null !== $store ) {
				$store->register_site_delete_cleanup( array( __CLASS__, 'cleanup_deleted_site_extras' ) );
				self::$cleanup_registered = true;
			}
		}

		/**
		 * Clean per-site WPSlug options and cron hooks when a subsite is deleted.
		 *
		 * @param int $blog_id Deleted subsite blog ID.
		 * @return void
		 */
		public static function cleanup_deleted_site_extras( int $blog_id ): void {
			if ( $blog_id <= 0 ) {
				return;
			}
			$switched = function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' );
			if ( $switched ) {
				switch_to_blog( $blog_id );
			}
			try {
				if ( function_exists( 'delete_option' ) ) {
					$extra_keys = array(
						'wpslug_options',
						self::STORE_OPTION,
						'wpslug_conversion_stats',
						'wpslug_error_log',
						'wpslug_cache',
						'wpslug_activation_redirect',
						'wpslug_telemetry_opt_in',
						'wpslug_eco_services',
						'_wpslug_demo_backup',
						'_wpslug_demo_state',
						'_wpslug_demo_meta',
					);
					foreach ( $extra_keys as $key ) {
						delete_option( $key );
					}
				}
				if ( function_exists( 'delete_transient' ) ) {
					delete_transient( 'wpslug_admin_tab' );
					delete_transient( 'wpslug_wpmind_quota_notice' );
				}
				if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
					wp_clear_scheduled_hook( 'wpslug_cleanup_cache' );
					wp_clear_scheduled_hook( 'wpslug_daily_cleanup' );
					wp_clear_scheduled_hook( 'wenpai_core_usage_beacon_wpslug' );
				}
			} finally {
				if ( $switched ) {
					restore_current_blog();
				}
			}
		}

		/**
		 * Return list of field keys currently locked at Network Admin level.
		 *
		 * @return array<int, string>
		 */
		public static function get_locked_keys(): array {
			$store = self::store();
			if ( null === $store ) {
				return array();
			}
			$net = $store->read_raw( true );
			if ( ! isset( $net['_network_locked'] ) || ! is_array( $net['_network_locked'] ) ) {
				return array();
			}
			$out = array();
			foreach ( $net['_network_locked'] as $item ) {
				if ( is_string( $item ) && '' !== trim( $item ) ) {
					$out[] = trim( $item );
				}
			}
			return array_values( array_unique( $out ) );
		}

		/**
		 * Check whether a specific field key is locked by network policy or wp-config constant.
		 *
		 * @param string $key Option key.
		 * @return bool
		 */
		public static function is_key_locked( string $key ): bool {
			$consts = self::constant_map();
			if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
				return true;
			}
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return false;
			}
			$locked = self::get_locked_keys();
			return in_array( '*', $locked, true ) || in_array( $key, $locked, true );
		}

		/**
		 * Read network baseline option values merged with canonical defaults.
		 *
		 * @return array<string, mixed>
		 */
		public static function get_network_options(): array {
			$defaults = self::defaults();
			$store    = self::store();
			if ( null === $store ) {
				return $defaults;
			}
			$raw = $store->read_raw( true );
			unset( $raw['_network_locked'] );
			return array_merge( $defaults, $raw );
		}

		/**
		 * Resolve effective options for the current site in multisite mode.
		 *
		 * Priority: wp-config constant > network_locked > subsite override > network_default > default.
		 *
		 * @param array<string, mixed> $defaults Base WPSlug defaults.
		 * @param array<string, mixed> $site_opt Raw subsite wpslug_options array.
		 * @return array<string, mixed>
		 */
		public static function resolve_effective_options( array $defaults, array $site_opt ): array {
			$store = self::store();
			if ( null === $store || ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return wp_parse_args( $site_opt, $defaults );
			}

			$net_raw  = $store->read_raw( true );
			unset( $net_raw['_network_locked'] );
			$site_raw = $store->read_raw( false );
			unset( $site_raw['_network_locked'] );
			$consts   = self::constant_map();

			$effective = $defaults;
			foreach ( $defaults as $key => $default_val ) {
				if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
					$effective[ $key ] = constant( $consts[ $key ] );
					continue;
				}
				$net_val = array_key_exists( $key, $net_raw ) ? $net_raw[ $key ] : $default_val;
				if ( self::is_key_locked( $key ) ) {
					$effective[ $key ] = $net_val;
					continue;
				}
				if ( array_key_exists( $key, $site_opt ) ) {
					$effective[ $key ] = $site_opt[ $key ];
				} elseif ( array_key_exists( $key, $site_raw ) ) {
					$effective[ $key ] = $site_raw[ $key ];
				} else {
					$effective[ $key ] = $net_val;
				}
			}

			return $effective;
		}

		/**
		 * Enforce server-side network locks during subsite settings save.
		 *
		 * Discards tampered subsite POST values for locked/constant keys, reverts them
		 * to the authoritative network baseline, and syncs unlocked overrides to MultisiteOptionStore.
		 *
		 * @param array<string, mixed> $validated Sanitized subsite options array.
		 * @return array<string, mixed>
		 */
		public static function enforce_subsite_locks( array $validated ): array {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return $validated;
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return $validated;
			}

			$store = self::store();
			if ( null === $store ) {
				return $validated;
			}

			$net_opts = self::get_network_options();
			$consts   = self::constant_map();
			$unlocked = array();

			foreach ( $validated as $key => $val ) {
				if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
					$validated[ $key ] = constant( $consts[ $key ] );
					continue;
				}
				if ( self::is_key_locked( (string) $key ) ) {
					if ( array_key_exists( $key, $net_opts ) ) {
						$validated[ $key ] = $net_opts[ $key ];
					}
					continue;
				}
				if ( in_array( (string) $key, self::LOCKABLE_KEYS, true ) ) {
					$unlocked[ $key ] = $val;
				}
			}

			if ( ! empty( $unlocked ) && function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ) ) {
				$store->save( $unlocked, false );
			}

			return $validated;
		}

		/**
		 * Persist Network Admin defaults, field locks, and subsite menu visibility.
		 *
		 * Strictly enforces manage_network_options capability.
		 *
		 * @param array<string, mixed> $values        Raw network option values.
		 * @param array<int, string>   $locked_keys   Requested locked field keys.
		 * @param bool                 $hide_sub_menu Whether to hide subsite menu from subsite admins.
		 * @return array<string, mixed>|\WP_Error
		 */
		public static function save_network_settings( array $values, array $locked_keys, bool $hide_sub_menu ) {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network_options' ) ) {
				return new \WP_Error(
					'wpslug_network_forbidden',
					__( '需要多站点网络超级管理员权限才可修改全网配置。', 'wpslug' ),
					array( 'status' => 403 )
				);
			}

			$store = self::store();
			if ( null === $store ) {
				return new \WP_Error(
					'wpslug_store_unavailable',
					__( '多站点存储引擎未就绪，请检查文派核心库是否完整。', 'wpslug' ),
					array( 'status' => 500 )
				);
			}

			$current = self::get_network_options();
			$merged  = array_merge( $current, $values );
			$clean   = $merged;
			if ( class_exists( 'WPSlug_Settings', false ) ) {
				$clean = ( new WPSlug_Settings() )->validateOptionsLegacy( $merged );
			}

			$filtered_vals = array();
			foreach ( self::LOCKABLE_KEYS as $key ) {
				if ( array_key_exists( $key, $clean ) ) {
					$filtered_vals[ $key ] = $clean[ $key ];
				}
			}

			$save_res = $store->save( $filtered_vals, true );
			if ( is_wp_error( $save_res ) ) {
				return $save_res;
			}

			$allowed_locks = array_values( array_intersect( self::LOCKABLE_KEYS, $locked_keys ) );
			$lock_res      = $store->set_network_locked_keys( $allowed_locks );
			if ( is_wp_error( $lock_res ) ) {
				return $lock_res;
			}

			$hide_res = $store->set_subsite_menu_hidden( $hide_sub_menu );
			if ( is_wp_error( $hide_res ) ) {
				return $hide_res;
			}

			return array(
				'saved'             => true,
				'options'           => self::get_network_options(),
				'locked_keys'       => self::get_locked_keys(),
				'hide_subsite_menu' => self::is_subsite_menu_hidden(),
			);
		}

		/**
		 * Whether Super Admin configured hiding WPSlug menu on subsite dashboards.
		 *
		 * @return bool
		 */
		public static function is_subsite_menu_hidden(): bool {
			$store = self::store();
			return null !== $store && $store->is_subsite_menu_hidden();
		}

		/**
		 * Whether WPSlug subsite menu should be hidden for the current user.
		 *
		 * Always remains visible for Super Admins with manage_network_options.
		 *
		 * @return bool
		 */
		public static function should_hide_subsite_menu(): bool {
			$store = self::store();
			return null !== $store && $store->should_hide_subsite_menu();
		}
	}
}
