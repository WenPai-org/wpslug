<?php

define("WPSLUG_VERSION", "1.3.3");
define("WPSLUG_PLUGIN_FILE", __DIR__ . "/../wpslug.php");
define("WPSLUG_PLUGIN_DIR", __DIR__ . "/../");
define("WPSLUG_PLUGIN_URL", "https://example.test/wp-content/plugins/wpslug/");
define("WPSLUG_PLUGIN_BASENAME", "wpslug/wpslug.php");

function wpmind_is_available(): bool
{
    return false;
}

function wpmind_translate(string $text, string $from = 'auto', string $to = 'en', array $options = [])
{
    return $text;
}

function wpmind_pinyin(string $text, array $options = []): string
{
    return $text;
}

if (!function_exists('wp_register_ability_category')) {
    function wp_register_ability_category(string $slug, array $args = [])
    {
        return (object) array('slug' => $slug, 'args' => $args);
    }
}

if (!function_exists('wp_has_ability_category')) {
    function wp_has_ability_category(string $slug): bool
    {
        return false;
    }
}

if (!function_exists('wp_register_ability')) {
    function wp_register_ability(string $name, array $args = [])
    {
        return (object) array('name' => $name, 'args' => $args);
    }
}

if (!function_exists('wp_has_ability')) {
    function wp_has_ability(string $name): bool
    {
        return false;
    }
}

if (!class_exists('WPBEE_Connect_Confirm')) {
    class WPBEE_Connect_Confirm
    {
        /**
         * @param array<string, mixed> $input
         * @param array<string, mixed> $impact_summary
         * @return true|array<string, mixed>|WP_Error
         */
        public static function gate(string $tool, array $input, array $impact_summary = array(), ?int $ttl = null)
        {
            return true;
        }
    }
}

if (!class_exists('WP_CLI')) {
    class WP_CLI {
        /** @param mixed $callable @param array<string, mixed> $args */
        public static function add_command(string $name, $callable, array $args = []): bool { return true; }
        public static function success(string $message): void {}
        public static function warning(string $message): void {}
        public static function error(string $message): void {}
        public static function line(string $message = ''): void {}
    }
}
