<?php
/**
 * Help & Privacy tab view for WPSlug (D-54 opt-in telemetry + diagnostics + FAQ).
 *
 * Included by templates/admin/page.php when tab === 'help'.
 *
 * @package WPSlug
 * @since   1.3.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

Wenpai_Admin_Shell::page_head(
	__( '帮助', 'wpslug' ),
	__( '新保存的标题按所选模式写成拉丁字母别名。', 'wpslug' )
);

$wpslug_diag_items = array(
	array(
		'label' => __( '当前版本', 'wpslug' ),
		'value' => WPSLUG_VERSION,
	),
	array(
		'label' => __( 'WordPress / PHP', 'wpslug' ),
		'value' => 'WP ' . get_bloginfo( 'version' ) . ' / PHP ' . PHP_VERSION,
	),
	array(
		'label' => __( '转换模式', 'wpslug' ),
		'value' => $wpslug_enabled ? ( $wpslug_modes[ $wpslug_conv ] ?? $wpslug_conv ) : __( '未启用', 'wpslug' ),
	),
	array(
		'label' => $wpslug_wl ? __( 'AI 模型路由', 'wpslug' ) : __( '文派心思', 'wpslug' ),
		'value' => $wpslug_mind
			? __( '已联动', 'wpslug' )
			: ( $wpslug_mind_installed ? __( '待配置', 'wpslug' ) : __( '未安装', 'wpslug' ) ),
	),
);
$wpslug_copy_lines = array();
foreach ( $wpslug_diag_items as $wpslug_ditem ) {
	$wpslug_copy_lines[] = $wpslug_ditem['label'] . ': ' . $wpslug_ditem['value'];
}

$wpslug_quick_links = array(
	array(
		'icon'  => 'equalizer',
		'title' => __( '前往设置', 'wpslug' ),
		'desc'  => __( '切换转换模式、调整拼音与翻译配置。', 'wpslug' ),
		'href'  => $url( 'settings' ),
	),
);
if ( '' !== $wpslug_display['docs_url'] ) {
	$wpslug_quick_links[] = array(
		'icon'     => 'info',
		'title'    => __( '使用文档', 'wpslug' ),
		'desc'     => __( '查看模式说明、WP-CLI 与常见问题。', 'wpslug' ),
		'href'     => $wpslug_display['docs_url'],
		'target'   => '_blank',
		'official' => ! $wpslug_wl,
	);
}
if ( '' !== $wpslug_display['feedback_url'] ) {
	$wpslug_quick_links[] = array(
		'icon'     => 'feedback',
		'title'    => __( '问题反馈', 'wpslug' ),
		'desc'     => __( '反馈转换兼容问题或功能建议。', 'wpslug' ),
		'href'     => $wpslug_display['feedback_url'],
		'target'   => '_blank',
		'official' => ! $wpslug_wl,
	);
}

$wpslug_help_new_tab = __( '(opens in a new tab)', 'wpslug' );
$wpslug_telemetry_ui = class_exists( 'WPSlug_Telemetry', false )
	? WPSlug_Telemetry::help_page_config( $wpslug_display )
	: array();

Wenpai_Admin_UI::help_page(
	array(
		'slug'             => 'wpslug',
		'whitelabel'       => $wpslug_wl,
		'new_tab_label'    => $wpslug_help_new_tab,
		'quick_links'      => $wpslug_quick_links,
		'faq_title'        => __( '使用指南与常见问题', 'wpslug' ),
		'groups'           => array(
			array(
				'title'    => __( '快速开始', 'wpslug' ),
				'desc'     => __( '首次配置按以下顺序完成。', 'wpslug' ),
				'icon'     => 'flash',
				'numbered' => true,
				'open'     => true,
				'steps'    => array(
					array(
						'title' => sprintf(
							/* translators: %s: Enable Plugin label */
							__( '打开「%s」', 'wpslug' ),
							__( 'Enable Plugin', 'wpslug' )
						),
						'body'  => __( '关掉后新保存的不再改，已经写进文章的别名不动。', 'wpslug' ),
					),
					array(
						'title' => __( '选一种模式', 'wpslug' ),
						'body'  => sprintf(
							/* translators: 1: Local pinyin, 2: Multi-language translation, 3: Foreign Language Transliteration */
							__( '%1$s、%2$s或%3$s。没装心思时没有语义拼音。', 'wpslug' ),
							__( 'Local pinyin', 'wpslug' ),
							__( 'Multi-language translation', 'wpslug' ),
							__( 'Foreign Language Transliteration', 'wpslug' )
						),
					),
					array(
						'title' => __( '预览别名', 'wpslug' ),
						'body'  => __( '设置页下面输入标题，立刻看到结果，不写进文章。', 'wpslug' ),
					),
				),
			),
			array(
				'title' => __( '后台页面与转换模式', 'wpslug' ),
				'desc'  => __( '各页面职责与四种模式说明，失败会退回本地拼音。', 'wpslug' ),
				'icon'  => 'equalizer',
				'open'  => false,
				'steps' => array(
					array(
						'title' => __( '概览 / 设置 / 工具 / 文章列表', 'wpslug' ),
						'body'  => __( '概览查看开关与范围；设置支持简单与高级分组保存；工具提供独立预览和重置；批量改已有内容在文章列表执行。', 'wpslug' ),
					),
					array(
						'title' => __( 'Local pinyin', 'wpslug' ),
						'body'  => __( '本插件按字转拼音。没装心思时也用这个。', 'wpslug' ),
					),
					array(
						'title' => __( 'Multi-language translation', 'wpslug' ),
						'body'  => __( '标题先译成目标语言再生成别名。可复用文派心思或自备翻译密钥。', 'wpslug' ),
					),
					array(
						'title' => __( 'Foreign Language Transliteration', 'wpslug' ),
						'body'  => __( '西里尔、阿拉伯、希腊等字母转成拉丁字母。', 'wpslug' ),
					),
					array(
						'title' => __( 'Semantic pinyin', 'wpslug' ),
						'body'  => __( '用文派心思按词语分词生成拼音，安装并启用心思后自动出现。', 'wpslug' ),
					),
				),
			),
			array(
				'title' => __( '常见问题', 'wpslug' ),
				'desc'  => __( '关掉启用、预览、回退、重置与密钥安全。', 'wpslug' ),
				'icon'  => 'help',
				'open'  => false,
				'steps' => array(
					array(
						'title' => sprintf(
							/* translators: %s: Enable Plugin label */
							__( '关掉「%s」后，已经写进文章的别名会怎样？', 'wpslug' ),
							__( 'Enable Plugin', 'wpslug' )
						),
						'body'  => __( '不动。新保存的不再改。模式和三项开关会立刻藏起来，保存过的值还在。', 'wpslug' ),
					),
					array(
						'title' => __( '翻译或转写失败能保存吗？', 'wpslug' ),
						'body'  => __( '能。退回本地拼音，保存不会中断。', 'wpslug' ),
					),
					array(
						'title' => __( '重置会清掉文章别名吗？', 'wpslug' ),
						'body'  => __( '不会。只清本插件选项，且重置前要先勾选确认。', 'wpslug' ),
					),
					array(
						'title' => __( '翻译密钥空着是什么意思？', 'wpslug' ),
						'body'  => __( '不改已保存的值。页面上不会再回显明文密钥。', 'wpslug' ),
					),
				),
			),
			array(
				'title' => __( 'WP-CLI', 'wpslug' ),
				'desc'  => __( '在已激活插件的站点上可用。', 'wpslug' ),
				'icon'  => 'server',
				'open'  => false,
				'steps' => array(
					array(
						'title'     => __( '常用命令', 'wpslug' ),
						'body_html' => '<pre class="wenpai-code"><code>wp slug status' . "\n"
							. 'wp slug preview "你好，世界"' . "\n"
							. 'wp slug convert 123 --dry-run' . "\n"
							. 'wp slug doctor' . "\n"
							. 'wp wpslug demo seed --state=demo' . "\n"
							. 'wp wpslug demo reset</code></pre><p>' . esc_html__( '不要在命令行里粘贴翻译密钥。', 'wpslug' ) . '</p>',
					),
				),
			),
		),
		'diagnostics'      => array(
			'title'     => __( '环境与支持信息', 'wpslug' ),
			'meta'      => __( '提交支持工单时可复制附带，不含任何密钥。', 'wpslug' ),
			'icon'      => 'info',
			'items'     => $wpslug_diag_items,
			'copy_text' => implode( "\n", $wpslug_copy_lines ),
		),
		'telemetry_opt_in' => $wpslug_telemetry_ui,
	)
);

if ( method_exists( 'Wenpai_Admin_UI', 'affiliated_plugins' ) ) {
	echo '<div class="wpslug-affiliated-wrap">';
	Wenpai_Admin_UI::affiliated_plugins(
		[
			"current_slug" => "wpslug",
			"only" => ["wp-china-yes", "wpmind"],
			"synergies" => [
				"wp-china-yes" => __( '共享文派生态中枢、菜单收纳、白标配置与全站诊断汇总。', 'wpslug' ),
				"wpmind"       => __( '为语义拼音与多语言英文别名提供统一 AI 模型路由，免重复填写密钥。', 'wpslug' ),
			],
			"show_all_drawer" => false,
			"show_partners" => false,
			"whitelabel" => $wpslug_wl,
		]
	);
	echo '</div>';
}
