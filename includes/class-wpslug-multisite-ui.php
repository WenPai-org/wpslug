<?php
/**
 * Multisite M1 UI controller and wenpai-admin-ui v0.16.2 helper bridge for WPSlug.
 *
 * Delegates all scope banners, provenance badges, lock toggles, and hide-subsite-menu
 * controls strictly to wenpai-admin-ui v0.16.2 helpers with zero inline styles.
 *
 * @package WPSlug
 * @since   1.3.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPSlug_Multisite_UI', false ) ) {

	/**
	 * Renders MULTISITE-STD-2026-20 Network Admin settings and subsite provenance indicators.
	 */
	final class WPSlug_Multisite_UI {

		const MENU_SLUG    = 'wpslug-network';
		const EDIT_ACTION  = 'wpslug_network_settings';
		const NONCE_ACTION = 'wpslug_network_settings_save';

		/**
		 * Whether multisite hooks have been registered.
		 *
		 * @var bool
		 */
		private static $initialized = false;

		/**
		 * Register Network Admin menu and form save hooks idempotently.
		 *
		 * @return void
		 */
		public static function init(): void {
			if ( self::$initialized || ! function_exists( 'add_action' ) ) {
				return;
			}
			add_action( 'network_admin_menu', array( __CLASS__, 'add_network_menu' ) );
			add_action( 'network_admin_edit_' . self::EDIT_ACTION, array( __CLASS__, 'handle_network_save' ) );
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
		 * Register WPSlug Network Admin settings submenu under Settings.
		 *
		 * @return void
		 */
		public static function add_network_menu(): void {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return;
			}
			if ( ! function_exists( 'add_submenu_page' ) ) {
				return;
			}
			$display    = class_exists( 'WPSlug_Suite_Integration', false ) ? WPSlug_Suite_Integration::display() : array();
			$wl         = ! empty( $display['whitelabel'] );
			$brand      = ! empty( $display['brand'] ) ? (string) $display['brand'] : ( function_exists( 'wpslug_brand_name' ) ? wpslug_brand_name() : '文派素格' );
			$menu_label = ! empty( $display['menu_label'] ) ? (string) $display['menu_label'] : ( $wl ? __( '别名', 'wpslug' ) : __( '素格', 'wpslug' ) );
			add_submenu_page(
				'settings.php',
				$brand,
				$menu_label,
				'manage_network_options',
				self::MENU_SLUG,
				array( __CLASS__, 'render_network_page' )
			);
		}

		/**
		 * Return Network Admin settings page URL.
		 *
		 * @param array<string, string> $args Optional query parameters.
		 * @return string
		 */
		public static function network_settings_url( array $args = array() ): string {
			$query = array_merge( array( 'page' => self::MENU_SLUG ), $args );
			if ( function_exists( 'network_admin_url' ) && function_exists( 'add_query_arg' ) ) {
				return (string) add_query_arg( $query, network_admin_url( 'settings.php' ) );
			}
			return 'settings.php?' . http_build_query( $query );
		}

		/**
		 * Human-readable metadata for M1 lockable fields.
		 *
		 * @return array<string, array{label: string, desc: string}>
		 */
		public static function lock_catalog(): array {
			return array(
				'enable_conversion'       => array(
					'label' => __( '启用自动别名转换', 'wpslug' ),
					'desc'  => __( '控制子站新建或发布内容时是否自动生成拉丁别名。', 'wpslug' ),
				),
				'conversion_mode'         => array(
					'label' => __( '默认转换模式', 'wpslug' ),
					'desc'  => __( '全网默认使用的转换引擎（本地拼音、语义拼音、翻译或音译）。', 'wpslug' ),
				),
				'pinyin_format'           => array(
					'label' => __( '拼音格式', 'wpslug' ),
					'desc'  => __( '选择全拼或首字母缩写格式。', 'wpslug' ),
				),
				'pinyin_separator'        => array(
					'label' => __( '拼音分隔符', 'wpslug' ),
					'desc'  => __( '拼音词段之间使用的连接符（连字符、下划线或无分隔）。', 'wpslug' ),
				),
				'max_length'              => array(
					'label' => __( '别名最大长度', 'wpslug' ),
					'desc'  => __( '生成别名的字符长度上限（0 表示不限制）。', 'wpslug' ),
				),
				'force_lowercase'         => array(
					'label' => __( '强制小写', 'wpslug' ),
					'desc'  => __( '将所有生成的别名统一转为小写字母。', 'wpslug' ),
				),
				'auto_convert'            => array(
					'label' => __( '自动转换开关', 'wpslug' ),
					'desc'  => __( '保存文章或分类时自动触发别名转换。', 'wpslug' ),
				),
				'convert_on_publish_only' => array(
					'label' => __( '仅发布时转换', 'wpslug' ),
					'desc'  => __( '草稿与自动保存不触发转换，减少外部翻译消耗。', 'wpslug' ),
				),
				'translation_service'     => array(
					'label' => __( '默认翻译服务', 'wpslug' ),
					'desc'  => __( '多语言翻译模式默认选用的翻译提供方。', 'wpslug' ),
				),
				'enable_seo_optimization' => array(
					'label' => __( '启用 SEO 优化', 'wpslug' ),
					'desc'  => __( '自动清理停用词与标点，保持 URL 简洁。', 'wpslug' ),
				),
				'disable_file_convert'    => array(
					'label' => __( '禁用媒体文件名转换', 'wpslug' ),
					'desc'  => __( '开启后上传媒体保留原始文件名，不进行别名改写。', 'wpslug' ),
				),
				'media_conversion_mode'   => array(
					'label' => __( '媒体文件名转换模式', 'wpslug' ),
					'desc'  => __( '按内容规则转换、MD5 哈希或保持原名。', 'wpslug' ),
				),
			);
		}

		/**
		 * Resolve provenance source for a subsite field.
		 *
		 * @param string $key Option key.
		 * @return string 'constant'|'network_locked'|'site_override'|'network_default'
		 */
		public static function field_provenance( string $key ): string {
			$consts = WPSlug_Multisite_Store::constant_map();
			if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
				return 'constant';
			}
			if ( WPSlug_Multisite_Store::is_key_locked( $key ) ) {
				return 'network_locked';
			}

			$store    = WPSlug_Multisite_Store::store();
			$site_raw = null !== $store ? $store->read_raw( false ) : array();
			if ( array_key_exists( $key, $site_raw ) ) {
				return 'site_override';
			}

			$site_opt = function_exists( 'get_option' ) ? get_option( 'wpslug_options', array() ) : array();
			if ( is_array( $site_opt ) && array_key_exists( $key, $site_opt ) ) {
				$net_opts = WPSlug_Multisite_Store::get_network_options();
				if ( ! array_key_exists( $key, $net_opts ) || $site_opt[ $key ] !== $net_opts[ $key ] ) {
					return 'site_override';
				}
			}

			return 'network_default';
		}

		/**
		 * Summarize locked, inherited, and overridden counts for given field keys.
		 *
		 * @param array<int, string> $keys Field keys to inspect.
		 * @return array{locked: int, inherited: int, overridden: int}
		 */
		public static function provenance_summary( array $keys = array() ): array {
			$target = ! empty( $keys ) ? $keys : WPSlug_Multisite_Store::LOCKABLE_KEYS;
			$counts = array(
				'locked'     => 0,
				'inherited'  => 0,
				'overridden' => 0,
			);
			foreach ( $target as $key ) {
				$src = self::field_provenance( (string) $key );
				if ( 'constant' === $src || 'network_locked' === $src ) {
					++$counts['locked'];
				} elseif ( 'site_override' === $src ) {
					++$counts['overridden'];
				} else {
					++$counts['inherited'];
				}
			}
			return $counts;
		}

		/**
		 * Echo multisite scope banner via Wenpai_Admin_UI::multisite_scope_banner().
		 *
		 * @param bool               $is_network Whether rendering in Network Admin.
		 * @param array<int, string> $keys       Optional field keys for subsite summary.
		 * @return void
		 */
		public static function render_scope_banner( bool $is_network = false, array $keys = array() ): void {
			if ( ! $is_network && ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return;
			}
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) ) {
				return;
			}
			if ( $is_network ) {
				Wenpai_Admin_UI::multisite_scope_banner(
					array(
						'scope' => 'network',
						'title' => __( '文派多站点全网默认策略', 'wpslug' ),
						'desc'  => __( '此处保存为全网默认配置；勾选「锁定全网」的字段将禁止子站修改。', 'wpslug' ),
					)
				);
				return;
			}

			$summary = self::provenance_summary( $keys );
			Wenpai_Admin_UI::multisite_scope_banner(
				array(
					'scope'           => 'site',
					'title'           => __( '文派多站点当前子站配置', 'wpslug' ),
					'locked_count'    => $summary['locked'],
					'inherited_count' => $summary['inherited'],
					'network_url'     => self::network_settings_url(),
				)
			);
		}

		/**
		 * Return field provenance badge markup via Wenpai_Admin_UI::field_provenance_badge_html().
		 *
		 * @param string $key Option key.
		 * @return string
		 */
		public static function provenance_badge_html( string $key ): string {
			if ( '' === $key || ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return '';
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return '';
			}
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) ) {
				return '';
			}

			$source = self::field_provenance( $key );
			$labels = array(
				'constant'        => __( '由 wp-config.php 锁定', 'wpslug' ),
				'network_locked'  => __( '全网锁定', 'wpslug' ),
				'network_default' => __( '继承全网', 'wpslug' ),
				'site_override'   => __( '子站自定义', 'wpslug' ),
			);
			return Wenpai_Admin_UI::field_provenance_badge_html(
				$source,
				array(
					'label'     => isset( $labels[ $source ] ) ? $labels[ $source ] : '',
					'field_key' => $key,
				)
			);
		}

		/**
		 * Return network lock toggle markup via Wenpai_Admin_UI::network_lock_toggle_html().
		 *
		 * @param string $key      Option key.
		 * @param bool   $disabled Whether toggle is disabled.
		 * @return string
		 */
		public static function network_lock_toggle_html( string $key, bool $disabled = false ): string {
			if ( '' === $key || ! class_exists( 'Wenpai_Admin_UI', false ) ) {
				return '';
			}
			$locked = in_array( $key, WPSlug_Multisite_Store::get_locked_keys(), true );
			return Wenpai_Admin_UI::network_lock_toggle_html(
				$key,
				$locked,
				'_wenpai_locked_keys[]',
				array( 'disabled' => $disabled )
			);
		}

		/**
		 * Echo hide-subsite-menu toggle row via Wenpai_Admin_UI::network_hide_subsite_menu_row().
		 *
		 * @return void
		 */
		public static function render_hide_subsite_menu_row(): void {
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) ) {
				return;
			}
			Wenpai_Admin_UI::network_hide_subsite_menu_row(
				array(
					'name'    => '_wenpai_hide_subsite_menu',
					'id'      => 'wpslug-hide-subsite-menu',
					'checked' => WPSlug_Multisite_Store::is_subsite_menu_hidden(),
					'title'   => __( '对子站管理员隐藏文派素格菜单', 'wpslug' ),
					'desc'    => __( '开启后子站管理员将看不到子站菜单，网络超级管理员仍保持可见。', 'wpslug' ),
				)
			);
		}

		/**
		 * Render a compact subsite provenance summary card on Multisite subsites.
		 *
		 * @param array<int, string> $keys Field keys to surface.
		 * @return void
		 */
		public static function render_subsite_provenance_card( array $keys = array() ): void {
			if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				return;
			}
			if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
				return;
			}
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) ) {
				return;
			}
			$catalog = self::lock_catalog();
			$target  = ! empty( $keys ) ? $keys : array(
				'enable_conversion',
				'conversion_mode',
				'pinyin_format',
				'max_length',
				'translation_service',
				'enable_seo_optimization',
			);
			$open    = Wenpai_Admin_UI::card_open_html(
				array(
					'title' => __( '文派多站点字段来源', 'wpslug' ),
					'tip'   => __( '标注当前子站关键项是继承全网策略、子站自定义还是全网锁定。', 'wpslug' ),
					'icon'  => 'info',
				)
			);
			echo $open; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
			foreach ( $target as $key ) {
				$meta  = isset( $catalog[ $key ] ) ? $catalog[ $key ] : array(
					'label' => $key,
					'desc'  => '',
				);
				$badge = self::provenance_badge_html( $key );
				$row   = Wenpai_Admin_UI::row_html(
					array(
						'icon'       => 'info',
						'title'      => $meta['label'],
						'desc'       => $meta['desc'],
						'right_html' => $badge,
					)
				);
				echo $row; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
			}
			echo Wenpai_Admin_UI::card_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
		}

		/**
		 * Process Network Admin form submission with capability and nonce enforcement.
		 *
		 * @param array<string, mixed> $post Unslashed POST payload.
		 * @return array<string, mixed>|\WP_Error
		 */
		public static function process_network_save( array $post ) {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network_options' ) ) {
				return new \WP_Error(
					'wpslug_network_forbidden',
					__( '需要多站点网络超级管理员权限才可保存全网设置。', 'wpslug' ),
					array( 'status' => 403 )
				);
			}

			$nonce = isset( $post['_wpnonce'] ) && is_string( $post['_wpnonce'] ) ? trim( $post['_wpnonce'] ) : '';
			if ( '' === $nonce || ! function_exists( 'wp_verify_nonce' ) || false === wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
				return new \WP_Error(
					'wpslug_network_bad_nonce',
					__( '安全校验失败，请刷新页面后重试。', 'wpslug' ),
					array( 'status' => 403 )
				);
			}

			$raw_vals  = isset( $post['wpslug_network'] ) && is_array( $post['wpslug_network'] ) ? $post['wpslug_network'] : array();
			$bool_keys = array(
				'enable_conversion',
				'force_lowercase',
				'auto_convert',
				'convert_on_publish_only',
				'enable_seo_optimization',
				'disable_file_convert',
			);
			foreach ( $bool_keys as $bk ) {
				$raw_vals[ $bk ] = ! empty( $raw_vals[ $bk ] );
			}

			$raw_locks = isset( $post['_wenpai_locked_keys'] ) && is_array( $post['_wenpai_locked_keys'] )
				? array_map( 'sanitize_key', array_map( 'strval', $post['_wenpai_locked_keys'] ) )
				: array();

			$hide_raw = isset( $post['_wenpai_hide_subsite_menu'] ) ? (string) $post['_wenpai_hide_subsite_menu'] : '0';
			$hide     = in_array( strtolower( trim( $hide_raw ) ), array( '1', 'true', 'yes', 'on' ), true );

			return WPSlug_Multisite_Store::save_network_settings( $raw_vals, $raw_locks, $hide );
		}

		/**
		 * Handle network/edit.php?action=wpslug_network_settings POST request.
		 *
		 * @return void
		 */
		public static function handle_network_save(): void {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified inside process_network_save().
			$raw_post = wp_unslash( $_POST );
			$result   = self::process_network_save( $raw_post );

			if ( is_wp_error( $result ) ) {
				if ( function_exists( 'wp_die' ) ) {
					$err_code = $result->get_error_code();
					$err_msg  = 'wpslug_network_bad_nonce' === $err_code
						? __( '安全校验失败，请刷新页面后重试。', 'wpslug' )
						: __( '需要多站点网络超级管理员权限才可修改此设置。', 'wpslug' );
					wp_die( esc_html( $err_msg ), '', array( 'response' => 403 ) );
				}
				return;
			}

			if ( function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( self::network_settings_url( array( 'settings-updated' => 'true' ) ) );
				exit;
			}
		}

		/**
		 * Render WPSlug Network Admin settings screen.
		 *
		 * @return void
		 */
		public static function render_network_page(): void {
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network_options' ) ) {
				wp_die( esc_html__( '需要多站点网络超级管理员权限才可访问此页面。', 'wpslug' ) );
			}
			if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
				wenpai_admin_ui_boot();
			}
			include WPSLUG_PLUGIN_DIR . 'templates/admin/network.php';
		}
	}
}
