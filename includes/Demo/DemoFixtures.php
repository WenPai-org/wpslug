<?php
/**
 * Demo-Data Fixture Pack lifecycle engine for WPSlug (DEMO-STD-2026-21).
 *
 * Provides idempotent seed, exact pre-demo rollback on reset, production environment
 * guard, and zero outbound HTTP / zero PII / zero real API key guarantees.
 *
 * @package WPSlug\Demo
 * @since   1.3.3
 */

namespace WPSlug\Demo;

use WP_Error;
use WPSlug_Multisite_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( __NAMESPACE__ . '\\DemoFixtures', false ) ) {

	/**
	 * Manages deterministic synthetic WPSlug demo states and exact snapshot rollback.
	 */
	final class DemoFixtures {

		const BACKUP_OPTION = '_wpslug_demo_backup';
		const STATE_OPTION  = '_wpslug_demo_state';
		const META_OPTION   = '_wpslug_demo_meta';
		const MISSING_MARK  = '__wpslug_demo_option_missing__';

		/**
		 * Supported demo fixture states.
		 *
		 * @var array<int, string>
		 */
		const VALID_STATES = array( 'empty', 'demo', 'error', 'multisite' );

		/**
		 * Resolve current WordPress environment type safely.
		 *
		 * @return string
		 */
		public static function environment_type(): string {
			return function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'production';
		}

		/**
		 * Enforce production refusal guard unless --allow-prod was explicitly passed.
		 *
		 * @param bool $allow_prod Explicit override flag.
		 * @return true|WP_Error
		 */
		public static function guard_environment( bool $allow_prod = false ) {
			if ( ! $allow_prod && 'production' === self::environment_type() ) {
				return new WP_Error( 'wpslug_demo_production_blocked', __( '检测到 production 生产环境，已拒绝执行演示数据写入。如确需继续请显式传入 --allow-prod。', 'wpslug' ), array( 'status' => 403 ) );
			}
			return true;
		}

		/**
		 * Seed a deterministic zero-PII demo fixture state with idempotent snapshot backup.
		 *
		 * @param string $state      Fixture state: empty, demo, error, multisite.
		 * @param bool   $allow_prod Explicit production override.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function seed( string $state = 'demo', bool $allow_prod = false ) {
			$guard = self::guard_environment( $allow_prod );
			if ( is_wp_error( $guard ) ) {
				return $guard;
			}

			$clean_state = strtolower( trim( $state ) );
			if ( ! in_array( $clean_state, self::VALID_STATES, true ) ) {
				return new WP_Error(
					'wpslug_demo_invalid_state',
					/* translators: %s: Comma-separated list of valid states. */
					sprintf( __( '不支持的演示状态，可选值：%s。', 'wpslug' ), implode( ', ', self::VALID_STATES ) ),
					array( 'status' => 400 )
				);
			}

			self::ensure_backup_snapshot( 'multisite' === $clean_state );

			$fixture = DemoCatalog::fixture_for_state( $clean_state );
			if ( isset( $fixture['options'] ) && is_array( $fixture['options'] ) ) {
				update_option( 'wpslug_options', $fixture['options'], false );
			}
			if ( isset( $fixture['stats'] ) && is_array( $fixture['stats'] ) ) {
				update_option( 'wpslug_conversion_stats', $fixture['stats'], false );
			}
			if ( isset( $fixture['error_log'] ) && is_array( $fixture['error_log'] ) ) {
				update_option( 'wpslug_error_log', $fixture['error_log'], false );
			}
			if ( 'multisite' === $clean_state ) {
				self::apply_multisite_fixture( $fixture );
			}

			$meta = isset( $fixture['meta'] ) && is_array( $fixture['meta'] )
				? $fixture['meta']
				: array( 'active' => true, 'state' => $clean_state );
			update_option( self::META_OPTION, $meta, false );
			update_option(
				self::STATE_OPTION,
				array(
					'active'    => true,
					'state'     => $clean_state,
					'seeded_at' => gmdate( 'c' ),
					'multisite' => function_exists( 'is_multisite' ) && is_multisite(),
				),
				false
			);

			return self::status();
		}

		/**
		 * Restore exact pre-demo options and remove all _wpslug_demo_* residue.
		 *
		 * @param bool $allow_prod Explicit production override.
		 * @return array<string, mixed>|WP_Error
		 */
		public static function reset( bool $allow_prod = false ) {
			$guard = self::guard_environment( $allow_prod );
			if ( is_wp_error( $guard ) ) {
				return $guard;
			}

			$snapshot = get_option( self::BACKUP_OPTION, self::MISSING_MARK );
			if ( is_array( $snapshot ) ) {
				if ( isset( $snapshot['site'] ) && is_array( $snapshot['site'] ) ) {
					self::restore_option_map( $snapshot['site'], false );
				}
				if ( isset( $snapshot['network'] ) && is_array( $snapshot['network'] ) ) {
					self::restore_option_map( $snapshot['network'], true );
				}
				if ( isset( $snapshot['blog_2'] ) && is_array( $snapshot['blog_2'] ) && self::has_blog( 2 ) ) {
					switch_to_blog( 2 );
					try {
						self::restore_option_map( $snapshot['blog_2'], false );
					} finally {
						restore_current_blog();
					}
				}
			}

			self::purge_demo_keys();

			return self::status();
		}

		/**
		 * Return current demo fixture lifecycle status.
		 *
		 * @return array<string, mixed>
		 */
		public static function status(): array {
			$state_row  = get_option( self::STATE_OPTION, array() );
			$has_backup = is_array( get_option( self::BACKUP_OPTION, self::MISSING_MARK ) );
			$active     = is_array( $state_row ) && ! empty( $state_row['active'] );

			return array(
				'active'       => $active,
				'state'        => $active && isset( $state_row['state'] ) ? (string) $state_row['state'] : 'none',
				'has_backup'   => $has_backup,
				'environment'  => self::environment_type(),
				'is_multisite' => function_exists( 'is_multisite' ) && is_multisite(),
				'seeded_at'    => $active && isset( $state_row['seeded_at'] ) ? (string) $state_row['seeded_at'] : '',
			);
		}

		/**
		 * Return active demo notice banner config when seeded into error/degraded state.
		 *
		 * @return array{level: string, text: string}|null
		 */
		public static function active_notice(): ?array {
			if ( ! function_exists( 'get_option' ) ) {
				return null;
			}
			$meta = get_option( self::META_OPTION, null );
			if ( ! is_array( $meta ) || empty( $meta['notice_text'] ) ) {
				return null;
			}
			return array(
				'level' => ! empty( $meta['notice_level'] ) ? (string) $meta['notice_level'] : 'warn',
				'text'  => (string) $meta['notice_text'],
			);
		}

		/**
		 * Capture initial pre-demo snapshot once without ever overwriting an existing backup.
		 *
		 * @param bool $include_network Whether to capture network and blog 2 options.
		 * @return void
		 */
		private static function ensure_backup_snapshot( bool $include_network ): void {
			if ( is_array( get_option( self::BACKUP_OPTION, self::MISSING_MARK ) ) ) {
				return;
			}
			$snapshot = array(
				'captured_at' => gmdate( 'c' ),
				'site'        => self::capture_option_map( DemoCatalog::tracked_site_options(), false ),
			);
			$is_ms    = function_exists( 'is_multisite' ) && is_multisite();
			if ( ( $is_ms || $include_network ) && function_exists( 'get_site_option' ) ) {
				$snapshot['network'] = self::capture_option_map( DemoCatalog::tracked_network_options(), true );
			}
			if ( self::has_blog( 2 ) ) {
				switch_to_blog( 2 );
				try {
					$snapshot['blog_2'] = self::capture_option_map( DemoCatalog::tracked_site_options(), false );
				} finally {
					restore_current_blog();
				}
			}
			update_option( self::BACKUP_OPTION, $snapshot, false );
		}

		/**
		 * Capture existence and exact values for a list of options.
		 *
		 * @param array<int, string> $keys       Option keys.
		 * @param bool               $is_network Whether to read site_option.
		 * @return array<string, array{exists: bool, value: mixed}>
		 */
		private static function capture_option_map( array $keys, bool $is_network ): array {
			$map = array();
			foreach ( $keys as $key ) {
				$val         = $is_network ? get_site_option( $key, self::MISSING_MARK ) : get_option( $key, self::MISSING_MARK );
				$exists      = self::MISSING_MARK !== $val;
				$map[ $key ] = array(
					'exists' => $exists,
					'value'  => $exists ? $val : null,
				);
			}
			return $map;
		}

		/**
		 * Restore option map exactly, deleting keys that did not exist before seeding.
		 *
		 * @param array<string, array{exists: bool, value: mixed}> $map        Snapshot map.
		 * @param bool                                             $is_network Whether to restore site_option.
		 * @return void
		 */
		private static function restore_option_map( array $map, bool $is_network ): void {
			foreach ( $map as $key => $entry ) {
				if ( ! empty( $entry['exists'] ) ) {
					if ( $is_network && function_exists( 'update_site_option' ) ) {
						update_site_option( $key, $entry['value'] );
					} else {
						update_option( $key, $entry['value'], false );
					}
				} elseif ( $is_network && function_exists( 'delete_site_option' ) ) {
					delete_site_option( $key );
				} else {
					delete_option( $key );
				}
			}
		}

		/**
		 * Apply network defaults, locked fields, and blog 2 override for multisite fixture state.
		 *
		 * @param array<string, mixed> $fixture Fixture definition.
		 * @return void
		 */
		private static function apply_multisite_fixture( array $fixture ): void {
			if ( function_exists( 'update_site_option' ) ) {
				$net_vals                    = isset( $fixture['network'] ) && is_array( $fixture['network'] ) ? $fixture['network'] : array();
				$locked                      = isset( $fixture['locked'] ) && is_array( $fixture['locked'] ) ? $fixture['locked'] : array();
				$net_vals['_network_locked'] = $locked;
				update_site_option( WPSlug_Multisite_Store::STORE_OPTION, $net_vals );
				update_site_option( 'wenpai_core_hide_subsite_menu_wpslug', false );
			}
			$override = isset( $fixture['blog_2_override'] ) && is_array( $fixture['blog_2_override'] ) ? $fixture['blog_2_override'] : array();
			if ( self::has_blog( 2 ) ) {
				switch_to_blog( 2 );
				try {
					$base_opt = isset( $fixture['options'] ) && is_array( $fixture['options'] ) ? $fixture['options'] : array();
					update_option( 'wpslug_options', array_merge( $base_opt, $override ), false );
					update_option( WPSlug_Multisite_Store::STORE_OPTION, $override, false );
				} finally {
					restore_current_blog();
				}
				return;
			}
			update_option( WPSlug_Multisite_Store::STORE_OPTION, $override, false );
		}

		/**
		 * Delete all _wpslug_demo_* state and backup options so zero residue remains.
		 *
		 * @return void
		 */
		private static function purge_demo_keys(): void {
			foreach ( array( self::BACKUP_OPTION, self::STATE_OPTION, self::META_OPTION ) as $key ) {
				delete_option( $key );
				if ( function_exists( 'delete_site_option' ) ) {
					delete_site_option( $key );
				}
			}
		}

		/**
		 * Check whether a target multisite blog ID exists and can be switched to.
		 *
		 * @param int $blog_id Target blog ID.
		 * @return bool
		 */
		private static function has_blog( int $blog_id ): bool {
			return function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site' )
				&& function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) && (bool) get_site( $blog_id );
		}
	}
}
