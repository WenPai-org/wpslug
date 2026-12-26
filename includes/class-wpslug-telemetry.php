<?php
/**
 * D-54 Help Page opt-in zero-PII UsageBeacon and SuiteRegistrar controller for WPSlug.
 *
 * Strictly opt-in (default OFF), zero PII, suppressed in white-label mode,
 * and targets https://updates.wenpai.net/api/v1/telemetry via WP-Cron only.
 *
 * @package WPSlug
 * @since   1.3.3
 */

use WenPai\PluginCore\Ecosystem\EcoServiceGuard;
use WenPai\PluginCore\Ecosystem\SuiteRegistrar;
use WenPai\PluginCore\Telemetry\UsageBeacon;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPSlug_Telemetry', false ) ) {

	/**
	 * Coordinates SuiteRegistrar registration, UsageBeacon cron, and Help page opt-in flow.
	 */
	final class WPSlug_Telemetry {

		const OPT_IN_OPTION = 'wpslug_telemetry_opt_in';
		const POST_ACTION   = 'wpslug_save_telemetry';
		const NONCE_ACTION  = 'wpslug_telemetry_opt_in';
		const ENDPOINT_URL  = 'https://updates.wenpai.net/api/v1/telemetry';
		const CRON_HOOK     = 'wenpai_core_usage_beacon_wpslug';

		/**
		 * Whether admin_post handler has been registered.
		 *
		 * @var bool
		 */
		private static $initialized = false;

		/**
		 * Register admin_post handler idempotently.
		 *
		 * @return void
		 */
		public static function init(): void {
			if ( self::$initialized || ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( 'admin_post_' . self::POST_ACTION, array( __CLASS__, 'handle_post_save' ) );
			self::$initialized = true;
		}

		/**
		 * Reset initialization flag for isolated unit tests.
		 *
		 * @return void
		 */
		public static function reset_for_tests(): void {
			self::$initialized = false;
		}

		/**
		 * Whether user has explicitly opted into anonymous usage telemetry (default OFF).
		 *
		 * @return bool
		 */
		public static function is_opted_in(): bool {
			$val = function_exists( 'get_option' ) ? get_option( self::OPT_IN_OPTION, false ) : false;
			if ( is_bool( $val ) ) {
				return $val;
			}
			if ( is_int( $val ) ) {
				return 1 === $val;
			}
			if ( is_string( $val ) ) {
				return in_array( strtolower( trim( $val ) ), array( '1', 'true', 'yes', 'on' ), true );
			}
			return false;
		}

		/**
		 * Update opt-in preference (non-autoload) and reconcile UsageBeacon weekly cron.
		 *
		 * @param bool $enabled Desired opt-in state.
		 * @return bool
		 */
		public static function set_opt_in( bool $enabled ): bool {
			if ( function_exists( 'update_option' ) ) {
				update_option( self::OPT_IN_OPTION, $enabled ? 1 : 0, false );
			}
			if ( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) && class_exists( '\WenPai\PluginCore\Telemetry\UsageBeacon' ) ) {
				$guard = new EcoServiceGuard( 'wpslug', array( UsageBeacon::SERVICE_ID ) );
				$guard->set_service_enabled( UsageBeacon::SERVICE_ID, $enabled );
			}
			if ( class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				$beacon = SuiteRegistrar::beacon( 'wpslug' );
				if ( null !== $beacon ) {
					$beacon->register_cron();
				}
			}
			if ( ! $enabled ) {
				self::clear_scheduled_cron();
			}
			return true;
		}

		/**
		 * Clear scheduled UsageBeacon cron hook cleanly (deactivation / opt-out / uninstall).
		 *
		 * @return void
		 */
		public static function clear_scheduled_cron(): void {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
		}

		/**
		 * Register WPSlug with WenPai\PluginCore\Ecosystem\SuiteRegistrar (M1 + UsageBeacon).
		 *
		 * @return bool True when SuiteRegistrar was available and registered.
		 */
		public static function register_suite(): bool {
			if ( class_exists( 'WPSlug_Multisite_Store', false ) ) {
				WPSlug_Multisite_Store::ensure_core_loaded();
			}
			if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\SuiteRegistrar' ) ) {
				return false;
			}

			// Use static canonical defaults during plugins_loaded so SuiteRegistrar registration
			// never triggers wpslug_brand_name filters (which may load textdomains before init).
			$brand       = '文派素格';
			$plugin_name = 'WPSlug';
			$version     = defined( 'WPSLUG_VERSION' ) ? (string) WPSLUG_VERSION : '';
			$store       = class_exists( 'WPSlug_Multisite_Store', false ) ? WPSlug_Multisite_Store::store() : null;

			SuiteRegistrar::register(
				array(
					'slug'              => 'wpslug',
					'name'              => $brand,
					'plugin_name'       => $plugin_name,
					'version'           => $version,
					'homepage_url'      => 'https://wpcy.com/slug',
					'docs_url'          => 'https://docs.cocobook.com/books/wpslug',
					'support_url'       => 'https://meta.cyberforums.com/new-topic?category_id=2&tags=wpslug',
					'multisite_profile' => 'M1',
					'store'             => $store,
					'diagnostics'       => array( __CLASS__, 'diagnostics_payload' ),
					'status'            => array( __CLASS__, 'suite_status_payload' ),
					'telemetry'         => self::beacon_spec(),
				)
			);

			return true;
		}

		/**
		 * Build secret-free diagnostic payload consumed by SuiteRegistrar.
		 *
		 * @return array<string, mixed>
		 */
		public static function diagnostics_payload(): array {
			$snapshot = class_exists( 'WPSlug_Suite_Integration', false )
				? WPSlug_Suite_Integration::collect_status_snapshot()
				: array(
					'version' => defined( 'WPSLUG_VERSION' ) ? (string) WPSLUG_VERSION : '',
					'enabled' => false,
					'mode'    => 'pinyin',
					'service' => 'none',
					'state'   => 'warn',
					'summary' => '',
				);

			return array(
				'version' => (string) $snapshot['version'],
				'health'  => 'ok' === (string) $snapshot['state'] ? 'ok' : 'warn',
				'summary' => (string) $snapshot['summary'],
				'details' => array(
					'enabled' => ! empty( $snapshot['enabled'] ),
					'mode'    => (string) $snapshot['mode'],
					'service' => (string) $snapshot['service'],
				),
			);
		}

		/**
		 * Build service status payload consumed by SuiteRegistrar for wpcy_service_status.
		 *
		 * @return array<string, string>
		 */
		public static function suite_status_payload(): array {
			$snapshot = class_exists( 'WPSlug_Suite_Integration', false )
				? WPSlug_Suite_Integration::collect_status_snapshot()
				: array(
					'state'   => 'warn',
					'summary' => '',
				);
			$state    = 'ok' === (string) $snapshot['state'] ? 'ok' : 'warn';
			$url      = class_exists( 'WPSlug_Suite_Integration', false )
				? WPSlug_Suite_Integration::settings_url( array( 'tab' => 'settings' ) )
				: 'options-general.php?page=wpslug&tab=settings';

			return array(
				'status'       => $state,
				'summary'      => (string) $snapshot['summary'],
				'action_label' => 'ok' === $state ? __( '管理设置', 'wpslug' ) : __( '去配置', 'wpslug' ),
				'action_url'   => $url,
			);
		}

		/**
		 * Build SuiteRegistrar telemetry spec array for UsageBeacon.
		 *
		 * @return array<string, mixed>
		 */
		public static function beacon_spec(): array {
			return array(
				'endpoint'          => self::ENDPOINT_URL,
				'opt_in_option'     => self::OPT_IN_OPTION,
				'cron_hook'         => self::CRON_HOOK,
				'features_callback' => array( __CLASS__, 'enabled_features' ),
			);
		}

		/**
		 * Return strictly zero-PII list of active feature slugs for UsageBeacon payload.
		 *
		 * @return array<int, string>
		 */
		public static function enabled_features(): array {
			$opts     = function_exists( 'get_option' ) ? get_option( 'wpslug_options', array() ) : array();
			$opts     = is_array( $opts ) ? $opts : array();
			$features = array();

			if ( ! array_key_exists( 'enable_conversion', $opts ) || ! empty( $opts['enable_conversion'] ) ) {
				$features[] = 'conversion_enabled';
			}

			$mode = isset( $opts['conversion_mode'] ) ? sanitize_key( (string) $opts['conversion_mode'] ) : 'pinyin';
			if ( '' !== $mode ) {
				$features[] = 'mode_' . $mode;
			}

			if ( ! array_key_exists( 'enable_seo_optimization', $opts ) || ! empty( $opts['enable_seo_optimization'] ) ) {
				$features[] = 'seo_optimization';
			}

			if ( empty( $opts['disable_file_convert'] ) ) {
				$features[] = 'media_conversion';
			}

			if ( class_exists( 'WPSlug_Suite_Integration', false ) && WPSlug_Suite_Integration::is_wpmind_available() ) {
				$features[] = 'wpmind_linked';
			}

			if ( function_exists( 'is_multisite' ) && is_multisite() ) {
				$features[] = 'multisite_m1';
			}

			return array_values( array_unique( $features ) );
		}

		/**
		 * Build the D-54 help_page() telemetry_opt_in configuration array.
		 *
		 * @param array<string, mixed> $display Resolved plugin display metadata.
		 * @return array<string, mixed>
		 */
		public static function help_page_config( array $display ): array {
			$action_url = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
			$nonce      = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( self::NONCE_ACTION ) : '';

			return array(
				'enabled'     => self::is_opted_in(),
				'option_name' => self::OPT_IN_OPTION,
				'action_url'  => $action_url,
				'ajax_action' => self::POST_ACTION,
				'nonce'       => $nonce,
				'nonce_name'  => '_wpnonce',
				'whitelabel'  => ! empty( $display['whitelabel'] ),
				'hide_links'  => ! empty( $display['hide_links'] ) || ! empty( $display['whitelabel'] ),
			);
		}

		/**
		 * Validate capability + nonce and persist telemetry opt-in preference.
		 *
		 * @param array<string, mixed> $post Unslashed POST payload.
		 * @return array{saved: bool, enabled: bool}|\WP_Error
		 */
		public static function process_post_save( array $post ) {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
				return new \WP_Error(
					'wpslug_telemetry_forbidden',
					__( '您没有足够权限修改此设置。', 'wpslug' ),
					array( 'status' => 403 )
				);
			}

			$nonce = isset( $post['_wpnonce'] ) && is_string( $post['_wpnonce'] ) ? trim( $post['_wpnonce'] ) : '';
			if ( '' === $nonce || ! function_exists( 'wp_verify_nonce' ) || false === wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
				return new \WP_Error(
					'wpslug_telemetry_bad_nonce',
					__( '安全校验失败，请刷新页面后重试。', 'wpslug' ),
					array( 'status' => 403 )
				);
			}

			$raw_val = isset( $post[ self::OPT_IN_OPTION ] ) ? sanitize_text_field( (string) $post[ self::OPT_IN_OPTION ] ) : '0';
			$enabled = in_array( strtolower( trim( $raw_val ) ), array( '1', 'true', 'yes', 'on' ), true );
			self::set_opt_in( $enabled );

			return array(
				'saved'   => true,
				'enabled' => $enabled,
			);
		}

		/**
		 * Handle admin-post.php submission from the Help page telemetry opt-in card.
		 *
		 * @return void
		 */
		public static function handle_post_save(): void {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is verified inside process_post_save().
			$raw_post = wp_unslash( $_POST );
			$result   = self::process_post_save( $raw_post );

			if ( is_wp_error( $result ) ) {
				if ( function_exists( 'wp_die' ) ) {
					$err_code = $result->get_error_code();
					$err_msg  = 'wpslug_telemetry_bad_nonce' === $err_code
						? __( '安全校验失败，请刷新页面后重试。', 'wpslug' )
						: __( '您没有足够权限修改此设置。', 'wpslug' );
					wp_die( esc_html( $err_msg ), '', array( 'response' => 403 ) );
				}
				return;
			}

			$target = class_exists( 'WPSlug_Suite_Integration', false )
				? WPSlug_Suite_Integration::settings_url(
					array(
						'tab'              => 'help',
						'settings-updated' => 'true',
					)
				)
				: admin_url( 'options-general.php?page=wpslug&tab=help&settings-updated=true' );

			if ( function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( $target );
				exit;
			}
		}
	}
}
