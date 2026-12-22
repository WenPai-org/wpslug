<?php
/**
 * WordPress 6.9+ Core Abilities API registration and WPBee external-tools bridge.
 *
 * Registers 3 dual-channel `wpslug/*` tools (`wpslug/status`, `wpslug/convert-preview`,
 * and `wpslug/batch-fix`) on both `wp_register_ability()` and the associative
 * `wpbee_connect_external_tools` filter without requiring `mcp-adapter`.
 *
 * @package WPSlug
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-wpslug-eco-services.php';
require_once __DIR__ . '/abilities/trait-wpslug-abilities-definitions.php';
require_once __DIR__ . '/abilities/trait-wpslug-abilities-batch-scanner.php';
require_once __DIR__ . '/abilities/trait-wpslug-abilities-executors.php';

final class WPSlug_Abilities
{
    use WPSlug_Abilities_Definitions_Trait;
    use WPSlug_Abilities_Batch_Scanner_Trait;
    use WPSlug_Abilities_Executors_Trait;

    const CATEGORY_SLUG = 'wpslug';
    const FILTER_WPBEE = 'wpbee_connect_external_tools';
    const MAX_PREVIEW_ITEMS = 50;
    const MAX_BATCH_LIMIT = 100;
    const DEFAULT_BATCH_LIMIT = 100;

    /**
     * Tracks whether WordPress hooks have been attached in this process.
     *
     * @var bool
     */
    private static $initialized = false;

    /**
     * Attach WordPress Core Abilities API actions and WPBee external tools filter.
     *
     * @return void
     */
    public static function init()
    {
        if (self::$initialized) {
            return;
        }
        self::$initialized = true;

        if (function_exists('add_action')) {
            add_action('wp_abilities_api_categories_init', array(__CLASS__, 'register_category'));
            add_action('wp_abilities_api_init', array(__CLASS__, 'register_abilities'));
        }
        if (function_exists('add_filter')) {
            add_filter(self::FILTER_WPBEE, array(__CLASS__, 'filter_wpbee_external_tools'));
        }
    }

    /**
     * Reset hook initialization guard for isolated unit tests.
     *
     * @return void
     */
    public static function reset_for_tests()
    {
        self::$initialized = false;
    }

    /**
     * Register the `wpslug` ability category on WordPress 6.9+.
     *
     * @return void
     */
    public static function register_category()
    {
        if (!function_exists('wp_register_ability_category')) {
            return;
        }
        if (function_exists('wp_has_ability_category') && wp_has_ability_category(self::CATEGORY_SLUG)) {
            return;
        }

        $label = function_exists('wpslug_brand_name')
            ? wpslug_brand_name()
            : __('文派素格', 'wpslug');

        wp_register_ability_category(
            self::CATEGORY_SLUG,
            array(
                'label'       => $label,
                'description' => __('文派素格（WPSlug）别名转换状态读取、纯内存别名预演与中文乱码别名批量修复工具。', 'wpslug'),
            )
        );
    }

    /**
     * Register all 3 `wpslug/*` abilities with WordPress 6.9+ Core Abilities API.
     *
     * @return void
     */
    public static function register_abilities()
    {
        if (!function_exists('wp_register_ability')) {
            return;
        }

        foreach (self::get_tool_definitions() as $name => $tool) {
            if (function_exists('wp_has_ability') && wp_has_ability($name)) {
                continue;
            }
            wp_register_ability(
                $name,
                array(
                    'label'               => $tool['label'],
                    'description'         => $tool['description'],
                    'category'            => self::CATEGORY_SLUG,
                    'input_schema'        => $tool['input_schema'],
                    'output_schema'       => $tool['output_schema'],
                    'permission_callback' => $tool['permission_callback'],
                    'execute_callback'    => $tool['execute_callback'],
                    'meta'                => array(
                        'annotations'  => $tool['annotations'],
                        'public'       => true,
                        'show_in_rest' => true,
                        'mcp'          => array('public' => true),
                    ),
                )
            );
        }
    }

    /**
     * Expose the 3 normalized `wpslug/*` definitions keyed by tool name to WPBee Connect.
     *
     * @param mixed $tools Existing external tools map.
     * @return array<string, array<string, mixed>>
     */
    public static function filter_wpbee_external_tools($tools)
    {
        if (!is_array($tools)) {
            $tools = array();
        }

        $existing = array();
        foreach ($tools as $key => $entry) {
            if (is_string($key) && $key !== '') {
                $existing[$key] = true;
            }
            if (is_array($entry) && !empty($entry['name'])) {
                $existing[(string) $entry['name']] = true;
            }
        }

        foreach (self::get_tool_definitions() as $name => $tool) {
            if (isset($existing[$name])) {
                continue;
            }
            $tools[$name] = $tool;
        }

        return $tools;
    }

    /**
     * Strict boolean capability check requiring `manage_options`.
     *
     * @param mixed $input Optional input payload.
     * @return bool
     */
    public static function permission_manage_options($input = array())
    {
        unset($input);
        return function_exists('current_user_can') && true === current_user_can('manage_options');
    }

    /**
     * Strict boolean capability check requiring `edit_posts`.
     *
     * @param mixed $input Optional input payload.
     * @return bool
     */
    public static function permission_edit_posts($input = array())
    {
        unset($input);
        return function_exists('current_user_can') && true === current_user_can('edit_posts');
    }
}
