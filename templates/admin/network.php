<?php
/**
 * Network Admin settings template for WPSlug (MULTISITE-STD-2026-20 M1).
 *
 * Uses wenpai-admin-ui v0.16.2 shell and multisite helpers exclusively with zero inline styles.
 *
 * @package WPSlug
 * @since   1.3.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpslug_net_display = class_exists( 'WPSlug_Suite_Integration', false )
	? WPSlug_Suite_Integration::display()
	: array(
		'brand'        => function_exists( 'wpslug_brand_name' ) ? wpslug_brand_name() : '文派素格',
		'plugin_name'  => function_exists( 'wpslug_plugin_name' ) ? wpslug_plugin_name() : 'WPSlug',
		'menu_label'   => '',
		'homepage_url' => 'https://wpcy.com/slug',
		'help_url'     => '',
		'docs_url'     => 'https://docs.cocobook.com/books/wpslug',
		'feedback_url' => 'https://meta.cyberforums.com/new-topic?category_id=2&tags=wpslug',
		'icon_style'   => 'brand',
		'logo_url'     => '',
		'hide_logo'    => false,
		'whitelabel'   => false,
		'hide_links'   => false,
	);
$wpslug_net_wl      = ! empty( $wpslug_net_display['whitelabel'] );
$wpslug_net_icon    = static function ( string $name ): string {
	return class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( $name ) : '';
};
$wpslug_net_opts    = WPSlug_Multisite_Store::get_network_options();
$wpslug_net_catalog = WPSlug_Multisite_UI::lock_catalog();
$wpslug_net_url     = WPSlug_Multisite_UI::network_settings_url();
$wpslug_net_saved   = false;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag.
if ( isset( $_GET['settings-updated'] ) && 'true' === sanitize_key( wp_unslash( (string) $_GET['settings-updated'] ) ) ) {
	$wpslug_net_saved = true;
}

$wpslug_net_modes = array(
	'pinyin'          => __( '本地拼音', 'wpslug' ),
	'semantic_pinyin' => __( '语义拼音', 'wpslug' ),
	'translation'     => __( '多语言翻译', 'wpslug' ),
	'transliteration' => __( '外语音译', 'wpslug' ),
);
$wpslug_net_formats = array(
	'full'  => __( '全拼', 'wpslug' ),
	'first' => __( '首字母', 'wpslug' ),
);
$wpslug_net_seps = array(
	'-' => __( '连字符 (-)', 'wpslug' ),
	'_' => __( '下划线 (_)', 'wpslug' ),
	''  => __( '无分隔符', 'wpslug' ),
);
$wpslug_net_services = array(
	'none'   => __( '不使用第三方翻译', 'wpslug' ),
	'wpmind' => __( '文派心思', 'wpslug' ),
	'google' => __( 'Google 翻译', 'wpslug' ),
	'baidu'  => __( '百度翻译', 'wpslug' ),
);
$wpslug_net_media_modes = array(
	'normal' => __( '按内容规则转换', 'wpslug' ),
	'md5'    => __( 'MD5 哈希', 'wpslug' ),
	'none'   => __( '不转换（保留原名）', 'wpslug' ),
);

if ( $wpslug_net_wl && ! empty( $wpslug_net_display['hide_logo'] ) ) {
	$wpslug_net_mark = '';
} elseif ( $wpslug_net_wl && '' !== (string) ( $wpslug_net_display['logo_url'] ?? '' ) ) {
	$wpslug_net_mark = '<img src="' . esc_url( (string) $wpslug_net_display['logo_url'] ) . '" alt="' . esc_attr( $wpslug_net_display['brand'] ) . '" width="22" height="22">';
} elseif ( 'font' === (string) ( $wpslug_net_display['icon_style'] ?? 'brand' ) ) {
	$wpslug_net_mark = $wpslug_net_icon( 'link' );
} else {
	$wpslug_net_mark = $wpslug_net_icon( 'feather' );
}

Wenpai_Admin_Shell::open(
	array(
		'slug'               => 'wpslug',
		'name'               => $wpslug_net_display['brand'],
		'mark_html'          => $wpslug_net_mark,
		'home_url'           => $wpslug_net_url,
		'current'            => 'network',
		'row_icon_style'     => 'bare',
		'whitelabel'         => $wpslug_net_wl,
		'tabs'               => array(
			array(
				'id'        => 'network',
				'label'     => __( '文派多站点', 'wpslug' ),
				'url'       => $wpslug_net_url,
				'icon_html' => $wpslug_net_icon( 'server' ),
			),
		),
		'feedback_url'       => $wpslug_net_display['feedback_url'],
		'feedback_label'     => __( '反馈', 'wpslug' ),
		'feedback_icon_html' => $wpslug_net_icon( 'feedback' ),
		'new_tab_label'      => __( '(opens in a new tab)', 'wpslug' ),
	)
);
?>
<?php if ( $wpslug_net_saved ) : ?>
	<?php
	Wenpai_Admin_UI::notice(
		array(
			'level' => 'ok',
			'text'  => __( '文派多站点全网策略已保存。', 'wpslug' ),
			'fade'  => true,
		)
	);
	?>
<?php endif; ?>

<?php
Wenpai_Admin_Shell::page_head(
	__( '全网默认策略', 'wpslug' ),
	__( '设定子站默认规则，可按项锁定防篡改。', 'wpslug' )
);
?>

<div class="wenpai-stack">
	<?php WPSlug_Multisite_UI::render_scope_banner( true ); ?>

	<form method="post" action="<?php echo esc_url( network_admin_url( 'edit.php?action=' . WPSlug_Multisite_UI::EDIT_ACTION ) ); ?>" id="wpslug-network-settings-form">
		<?php wp_nonce_field( WPSlug_Multisite_UI::NONCE_ACTION ); ?>

		<?php
		$wpslug_net_card_open = Wenpai_Admin_UI::card_open_html(
			array(
				'title' => __( '全网默认转换策略与字段锁', 'wpslug' ),
				'tip'   => __( '未锁定字段允许子站独立覆盖；勾选「锁定全网」后子站保存将被服务端拦截。', 'wpslug' ),
				'icon'  => 'server',
			)
		);
		echo $wpslug_net_card_open; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.

		$wpslug_render_net_switch = static function ( string $key, bool $checked ): string {
			$id = 'wpslug-net-' . $key;
			return '<span class="wenpai-switch">'
				. '<input type="hidden" name="wpslug_network[' . esc_attr( $key ) . ']" value="0" />'
				. '<input type="checkbox" role="switch" class="wenpai-switch__input" id="' . esc_attr( $id ) . '" name="wpslug_network[' . esc_attr( $key ) . ']" value="1"' . checked( $checked, true, false ) . ' />'
				. '<span class="wenpai-switch__track" aria-hidden="true"></span>'
				. '</span>';
		};

		$wpslug_render_net_select = static function ( string $key, string $current, array $choices ): string {
			$id   = 'wpslug-net-' . $key;
			$html = '<select id="' . esc_attr( $id ) . '" name="wpslug_network[' . esc_attr( $key ) . ']">';
			foreach ( $choices as $val => $label ) {
				$html .= '<option value="' . esc_attr( (string) $val ) . '"' . selected( $current, (string) $val, false ) . '>' . esc_html( (string) $label ) . '</option>';
			}
			$html .= '</select>';
			return $html;
		};

		$wpslug_net_controls = array(
			'enable_conversion'       => $wpslug_render_net_switch( 'enable_conversion', ! empty( $wpslug_net_opts['enable_conversion'] ) ),
			'conversion_mode'         => $wpslug_render_net_select( 'conversion_mode', (string) ( $wpslug_net_opts['conversion_mode'] ?? 'pinyin' ), $wpslug_net_modes ),
			'pinyin_format'           => $wpslug_render_net_select( 'pinyin_format', (string) ( $wpslug_net_opts['pinyin_format'] ?? 'full' ), $wpslug_net_formats ),
			'pinyin_separator'        => $wpslug_render_net_select( 'pinyin_separator', (string) ( $wpslug_net_opts['pinyin_separator'] ?? '-' ), $wpslug_net_seps ),
			'max_length'              => '<input type="number" min="0" max="500" id="wpslug-net-max_length" name="wpslug_network[max_length]" value="' . esc_attr( (string) (int) ( $wpslug_net_opts['max_length'] ?? 50 ) ) . '" />',
			'force_lowercase'         => $wpslug_render_net_switch( 'force_lowercase', ! empty( $wpslug_net_opts['force_lowercase'] ) ),
			'auto_convert'            => $wpslug_render_net_switch( 'auto_convert', ! empty( $wpslug_net_opts['auto_convert'] ) ),
			'convert_on_publish_only' => $wpslug_render_net_switch( 'convert_on_publish_only', ! empty( $wpslug_net_opts['convert_on_publish_only'] ) ),
			'translation_service'     => $wpslug_render_net_select( 'translation_service', (string) ( $wpslug_net_opts['translation_service'] ?? 'none' ), $wpslug_net_services ),
			'enable_seo_optimization' => $wpslug_render_net_switch( 'enable_seo_optimization', ! empty( $wpslug_net_opts['enable_seo_optimization'] ) ),
			'disable_file_convert'    => $wpslug_render_net_switch( 'disable_file_convert', ! empty( $wpslug_net_opts['disable_file_convert'] ) ),
			'media_conversion_mode'   => $wpslug_render_net_select( 'media_conversion_mode', (string) ( $wpslug_net_opts['media_conversion_mode'] ?? 'normal' ), $wpslug_net_media_modes ),
		);

		foreach ( WPSlug_Multisite_Store::LOCKABLE_KEYS as $wpslug_net_key ) {
			$wpslug_net_meta = isset( $wpslug_net_catalog[ $wpslug_net_key ] ) ? $wpslug_net_catalog[ $wpslug_net_key ] : array(
				'label' => $wpslug_net_key,
				'desc'  => '',
			);
			$wpslug_net_ctl  = isset( $wpslug_net_controls[ $wpslug_net_key ] ) ? $wpslug_net_controls[ $wpslug_net_key ] : '';
			$wpslug_net_lock = WPSlug_Multisite_UI::network_lock_toggle_html( $wpslug_net_key );
			$wpslug_net_row  = Wenpai_Admin_UI::row_html(
				array(
					'icon'         => 'equalizer',
					'title'        => $wpslug_net_meta['label'],
					'desc'         => $wpslug_net_meta['desc'],
					'control_html' => $wpslug_net_ctl . ' ' . $wpslug_net_lock,
				)
			);
			echo $wpslug_net_row; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
		}

		echo Wenpai_Admin_UI::card_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
		?>

		<?php
		$wpslug_vis_card = Wenpai_Admin_UI::card_open_html(
			array(
				'title' => __( '子站后台菜单可见性', 'wpslug' ),
				'tip'   => __( '在文派多站点网络中统一隐藏或开放子站管理员的菜单入口。', 'wpslug' ),
				'icon'  => 'equalizer',
			)
		);
		echo $wpslug_vis_card; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper.
		WPSlug_Multisite_UI::render_hide_subsite_menu_row();
		?>
		<?php
		Wenpai_Admin_UI::card_foot(
			array(
				'actions' => array(
					array(
						'label'   => __( '保存设置', 'wpslug' ),
						'type'    => 'submit',
						'variant' => 'primary',
					),
				),
			)
		);
		?>
		<?php echo Wenpai_Admin_UI::card_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI helper. ?>
	</form>
</div>

<?php
Wenpai_Admin_Shell::close(
	array(
		'version'       => ( $wpslug_net_wl ? $wpslug_net_display['brand'] : $wpslug_net_display['plugin_name'] ) . ' ' . WPSLUG_VERSION,
		'doc_url'       => $wpslug_net_display['docs_url'],
		'doc_label'     => __( '使用文档', 'wpslug' ),
		'whitelabel'    => $wpslug_net_wl,
		'new_tab_label' => __( '(opens in a new tab)', 'wpslug' ),
	)
);
