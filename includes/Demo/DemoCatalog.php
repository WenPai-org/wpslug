<?php
/**
 * Deterministic zero-PII fixture catalog for WPSlug Demo Pack (DEMO-STD-2026-21).
 *
 * Supplies realistic synthetic settings and conversion statistics with zero real API keys,
 * zero PII, and zero outbound HTTP calls.
 *
 * @package WPSlug\Demo
 * @since   1.3.3
 */

namespace WPSlug\Demo;

use WPSlug_Multisite_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( __NAMESPACE__ . '\\DemoCatalog', false ) ) {

	/**
	 * Holds tracked option lists and deterministic state fixture payloads.
	 */
	final class DemoCatalog {

		/**
		 * Site options tracked in pre-demo backup snapshot.
		 *
		 * @return array<int, string>
		 */
		public static function tracked_site_options(): array {
			return array(
				'wpslug_options',
				'wpslug_conversion_stats',
				'wpslug_error_log',
				'wpslug_cache',
				WPSlug_Multisite_Store::STORE_OPTION,
				'wpslug_telemetry_opt_in',
			);
		}

		/**
		 * Network site options tracked in pre-demo backup snapshot.
		 *
		 * @return array<int, string>
		 */
		public static function tracked_network_options(): array {
			return array(
				WPSlug_Multisite_Store::STORE_OPTION,
				'wenpai_core_hide_subsite_menu_wpslug',
				'wpslug_options',
			);
		}

		/**
		 * Return deterministic zero-PII fixture definition for a given state.
		 *
		 * @param string $state One of: empty, demo, error, multisite.
		 * @return array<string, mixed>
		 */
		public static function fixture_for_state( string $state ): array {
			$base = WPSlug_Multisite_Store::defaults();
			$base = array_merge(
				$base,
				array(
					'google_api_key'   => '',
					'baidu_app_id'     => '',
					'baidu_secret_key' => '',
				)
			);

			if ( 'empty' === $state ) {
				return array(
					'options'   => array_merge(
						$base,
						array(
							'enable_conversion' => false,
							'conversion_mode'   => 'pinyin',
						)
					),
					'stats'     => array(
						'total_conversions'      => 0,
						'successful_conversions' => 0,
						'failed_conversions'     => 0,
						'last_conversion'        => null,
						'most_used_mode'         => 'pinyin',
						'performance_data'       => array(),
					),
					'error_log' => array(),
					'meta'      => array(
						'active' => true,
						'state'  => 'empty',
					),
				);
			}

			if ( 'error' === $state ) {
				return array(
					'options'   => array_merge(
						$base,
						array(
							'enable_conversion'   => true,
							'conversion_mode'     => 'translation',
							'translation_service' => 'none',
							'max_length'          => 60,
						)
					),
					'stats'     => array(
						'total_conversions'      => 42,
						'successful_conversions' => 31,
						'failed_conversions'     => 11,
						'last_conversion'        => '2026-12-20 10:15:00',
						'most_used_mode'         => 'translation',
						'performance_data'       => array(
							array(
								'mode'      => 'translation',
								'time'      => 0.084,
								'timestamp' => 1766225700,
							),
						),
					),
					'error_log' => array(
						array(
							'timestamp' => '2026-12-20 10:15:00',
							'message'   => 'Synthetic demo warning: external translation provider not configured; fell back to local pinyin.',
							'context'   => array(
								'mode'     => 'translation',
								'fallback' => 'pinyin',
							),
						),
					),
					'meta'      => array(
						'active'       => true,
						'state'        => 'error',
						'notice_level' => 'warn',
						'notice_text'  => __( '演示故障态：多语言翻译服务未配置，已自动回退为本地拼音转换（无外部请求模拟）。', 'wpslug' ),
					),
				);
			}

			if ( 'multisite' === $state ) {
				$net = array_merge(
					$base,
					array(
						'enable_conversion'       => true,
						'conversion_mode'         => 'pinyin',
						'pinyin_format'           => 'full',
						'pinyin_separator'        => '-',
						'max_length'              => 60,
						'force_lowercase'         => true,
						'enable_seo_optimization' => true,
					)
				);
				return array(
					'options'         => $net,
					'network'         => $net,
					'locked'          => array(
						'enable_conversion',
						'conversion_mode',
						'pinyin_format',
						'max_length',
					),
					'blog_2_override' => array(
						'pinyin_separator'      => '_',
						'media_conversion_mode' => 'md5',
						'show_slug_column'      => true,
					),
					'stats'           => array(
						'total_conversions'      => 512,
						'successful_conversions' => 509,
						'failed_conversions'     => 3,
						'last_conversion'        => '2026-12-20 14:30:00',
						'most_used_mode'         => 'pinyin',
						'performance_data'       => array(
							array(
								'mode'      => 'pinyin',
								'time'      => 0.012,
								'timestamp' => 1766241000,
							),
						),
					),
					'error_log'       => array(),
					'meta'            => array(
						'active' => true,
						'state'  => 'multisite',
						'sites'  => array(
							array(
								'id'    => 1,
								'label' => __( '示例主站', 'wpslug' ),
							),
							array(
								'id'    => 2,
								'label' => __( '示例子站', 'wpslug' ),
							),
						),
					),
				);
			}

			return array(
				'options'   => array_merge(
					$base,
					array(
						'enable_conversion'       => true,
						'conversion_mode'         => 'pinyin',
						'pinyin_format'           => 'full',
						'pinyin_separator'        => '-',
						'max_length'              => 60,
						'force_lowercase'         => true,
						'auto_convert'            => true,
						'convert_on_publish_only' => true,
						'enable_seo_optimization' => true,
						'enabled_post_types'      => array( 'post', 'page' ),
						'enabled_taxonomies'      => array( 'category', 'post_tag' ),
					)
				),
				'stats'     => array(
					'total_conversions'      => 328,
					'successful_conversions' => 324,
					'failed_conversions'     => 4,
					'last_conversion'        => '2026-12-20 12:00:00',
					'most_used_mode'         => 'pinyin',
					'performance_data'       => array(
						array(
							'mode'      => 'pinyin',
							'time'      => 0.011,
							'timestamp' => 1766232000,
						),
						array(
							'mode'      => 'pinyin',
							'time'      => 0.014,
							'timestamp' => 1766235600,
						),
					),
				),
				'error_log' => array(),
				'meta'      => array(
					'active' => true,
					'state'  => 'demo',
				),
			);
		}
	}
}
