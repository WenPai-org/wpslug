<?php
/**
 * Normalized schema and metadata definitions for `wpslug/*` Abilities and WPBee tools.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

trait WPSlug_Abilities_Definitions_Trait
{
    /**
     * Return all 3 normalized `wpslug/*` tool definitions keyed by tool name.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function get_tool_definitions()
    {
        $readonly_annotations = array(
            'readonly'    => true,
            'destructive' => false,
            'idempotent'  => true,
        );

        $confirm_write_annotations = array(
            'readonly'         => false,
            'destructive'      => false,
            'idempotent'       => false,
            'requires_confirm' => true,
        );

        $output_schema = array(
            'type'                 => 'object',
            'additionalProperties' => true,
        );

        return array(
            'wpslug/status' => array(
                'name'                => 'wpslug/status',
                'label'               => __('读取别名转换状态', 'wpslug'),
                'title'               => __('读取别名转换状态', 'wpslug'),
                'description'         => __('只读返回当前转换模式（拼音、多语言翻译、WPMind 语义拼音或外文转写）、词库与分隔符配置、启用范围（文章、页面、分类法与媒体）以及 WPMind 接入状态，不含任何敏感凭据。', 'wpslug'),
                'category'            => self::CATEGORY_SLUG,
                'annotations'         => $readonly_annotations,
                'input_schema'        => array(
                    'type'                 => 'object',
                    'properties'           => array(),
                    'default'              => array(),
                    'additionalProperties' => false,
                ),
                'output_schema'       => $output_schema,
                'permission_callback' => array(__CLASS__, 'permission_manage_options'),
                'execute_callback'    => array(__CLASS__, 'execute_status'),
                'clear_cache'         => false,
            ),
            'wpslug/convert-preview' => array(
                'name'                => 'wpslug/convert-preview',
                'label'               => __('纯内存预演别名转换', 'wpslug'),
                'title'               => __('纯内存预演别名转换', 'wpslug'),
                'description'         => __('输入最多 50 条标题或文本数组及可选转换模式，在纯内存中计算并返回建议别名列表，零数据库写入。', 'wpslug'),
                'category'            => self::CATEGORY_SLUG,
                'annotations'         => $readonly_annotations,
                'input_schema'        => array(
                    'type'                 => 'object',
                    'properties'           => array(
                        'texts' => array(
                            'type'        => 'array',
                            'items'       => array('type' => 'string'),
                            'minItems'    => 1,
                            'maxItems'    => self::MAX_PREVIEW_ITEMS,
                            'description' => __('待预演转换的标题或文本数组（单次最多 50 条）。', 'wpslug'),
                        ),
                        'titles' => array(
                            'type'        => 'array',
                            'items'       => array('type' => 'string'),
                            'minItems'    => 1,
                            'maxItems'    => self::MAX_PREVIEW_ITEMS,
                            'description' => __('texts 的兼容字段：待预演转换的标题数组（单次最多 50 条）。', 'wpslug'),
                        ),
                        'mode' => array(
                            'type'        => 'string',
                            'enum'        => array('pinyin', 'semantic_pinyin', 'translation', 'transliteration'),
                            'description' => __('可选转换模式，未传时默认使用当前站点配置模式。', 'wpslug'),
                        ),
                    ),
                    'default'              => array(),
                    'additionalProperties' => false,
                ),
                'output_schema'       => $output_schema,
                'permission_callback' => array(__CLASS__, 'permission_edit_posts'),
                'execute_callback'    => array(__CLASS__, 'execute_convert_preview'),
                'clear_cache'         => false,
            ),
            'wpslug/batch-fix' => array(
                'name'                => 'wpslug/batch-fix',
                'label'               => __('批量扫描并修复中文或乱码别名', 'wpslug'),
                'title'               => __('批量扫描并修复中文或乱码别名', 'wpslug'),
                'description'         => __('按条件扫描含中文、百分号编码或乱码别名的文章与分类项。默认 dry_run 为 true，仅返回最多 100 条精确修改前后对照列表；仅在显式传 dry_run 为 false（若存在 WPBEE_Connect_Confirm 确认门则联动校验 confirm_token）时执行批量更新并返回每条旧新别名便于回滚。', 'wpslug'),
                'category'            => self::CATEGORY_SLUG,
                'annotations'         => $confirm_write_annotations,
                'input_schema'        => array(
                    'type'                 => 'object',
                    'properties'           => array(
                        'target' => array(
                            'type'        => 'string',
                            'enum'        => array('all', 'posts', 'terms'),
                            'default'     => 'all',
                            'description' => __('扫描范围：posts（文章与页面）、terms（分类项）或 all（两者）。', 'wpslug'),
                        ),
                        'post_type' => array(
                            'type'        => 'string',
                            'description' => __('可选：限定单个文章类型（如 post、page）。', 'wpslug'),
                        ),
                        'post_types' => array(
                            'type'        => 'array',
                            'items'       => array('type' => 'string'),
                            'description' => __('可选：限定多个文章类型列表。', 'wpslug'),
                        ),
                        'post_status' => array(
                            'type'        => 'string',
                            'description' => __('可选：限定文章状态（如 publish、draft、any）。', 'wpslug'),
                        ),
                        'taxonomy' => array(
                            'type'        => 'string',
                            'description' => __('可选：限定单个分类法（如 category、post_tag）。', 'wpslug'),
                        ),
                        'taxonomies' => array(
                            'type'        => 'array',
                            'items'       => array('type' => 'string'),
                            'description' => __('可选：限定多个分类法列表。', 'wpslug'),
                        ),
                        'ids' => array(
                            'type'        => 'array',
                            'items'       => array(
                                'type'    => 'integer',
                                'minimum' => 1,
                            ),
                            'description' => __('可选：仅扫描指定的文章 ID 或分类项 ID 列表。', 'wpslug'),
                        ),
                        'mode' => array(
                            'type'        => 'string',
                            'enum'        => array('pinyin', 'semantic_pinyin', 'translation', 'transliteration'),
                            'description' => __('可选：指定本次修复使用的转换模式，默认沿用站点配置。', 'wpslug'),
                        ),
                        'limit' => array(
                            'type'        => 'integer',
                            'minimum'     => 1,
                            'maximum'     => self::MAX_BATCH_LIMIT,
                            'default'     => self::DEFAULT_BATCH_LIMIT,
                            'description' => __('单次返回与更新的条数上限（1 至 100，超出自动截断为 100）。', 'wpslug'),
                        ),
                        'dry_run' => array(
                            'type'        => 'boolean',
                            'default'     => true,
                            'description' => __('默认 true 仅预演前后对照列表；显式传 false 才执行写入。', 'wpslug'),
                        ),
                        'confirm_token' => array(
                            'type'        => 'string',
                            'description' => __('可选：当 WPBEE_Connect_Confirm 确认门启用时，提交第二阶段写入所需的确认令牌。', 'wpslug'),
                        ),
                    ),
                    'default'              => array(),
                    'additionalProperties' => false,
                ),
                'output_schema'       => $output_schema,
                'permission_callback' => array(__CLASS__, 'permission_manage_options'),
                'execute_callback'    => array(__CLASS__, 'execute_batch_fix'),
                'clear_cache'         => true,
            ),
        );
    }
}
