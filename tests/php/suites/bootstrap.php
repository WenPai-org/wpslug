<?php

const WPSLUG_VERSION = '1.2.4';
const WPSLUG_PLUGIN_BASENAME = 'wpslug/wpslug.php';
const DAY_IN_SECONDS = 86400;

$GLOBALS['wpslug_options'] = [];
$GLOBALS['wpslug_hooks'] = [];
$GLOBALS['wpslug_remote_args'] = null;
$GLOBALS['wpslug_posts'] = [];
$GLOBALS['wpslug_terms'] = [];
$GLOBALS['wpslug_remote_failure'] = false;
$GLOBALS['wpslug_wpmind_failure'] = false;
$GLOBALS['wpslug_wpmind_error_code'] = 'wpmind_provider_failure';
$GLOBALS['wpslug_wpmind_last_options'] = null;
$GLOBALS['wpslug_wpmind_pinyin_last_options'] = null;
$GLOBALS['wpslug_transients'] = [];
$GLOBALS['wpslug_post_updates'] = [];
$GLOBALS['wpslug_unique_slug_collision'] = false;

function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) {
    $GLOBALS['wpslug_hooks']['filter'][$hook][] = [
        'callback' => $callback,
        'accepted_args' => $accepted_args,
    ];
}
function add_action($hook, $callback, $priority = 10, $accepted_args = 1) { $GLOBALS['wpslug_hooks']['action'][$hook][] = $callback; }
function is_admin() { return false; }
function wp_parse_args($args, $defaults = []) { return array_merge($defaults, is_array($args) ? $args : []); }
function get_option($name, $default = false) { return $name === 'wpslug_options' ? ($GLOBALS['wpslug_options'] ?: $default) : $default; }
function update_option($name, $value) { if ($name === 'wpslug_options') { $GLOBALS['wpslug_options'] = $value; } return true; }
function add_option($name, $value) { return update_option($name, $value); }
function delete_option($name) { return true; }
function home_url() { return 'https://example.test'; }
function current_time($type) { return '2026-08-09 00:00:00'; }
function wp_debug_backtrace_summary() { return 'test'; }
function __($text, $domain = null) { return $text; }
function sanitize_text_field($value) { return is_scalar($value) ? trim((string) $value) : ''; }
function sanitize_textarea_field($value) { return sanitize_text_field($value); }
function sanitize_key($value) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $value)); }
function get_post_types($args = []) { return ['post', 'page', 'product']; }
function get_taxonomies($args = []) { return ['category', 'post_tag', 'product_cat']; }
function get_post($id) { return $GLOBALS['wpslug_posts'][$id] ?? null; }
function get_term($id, $taxonomy = '') { return $GLOBALS['wpslug_terms'][$id] ?? null; }
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_unique_term_slug($slug, $term) { return $slug; }
function wp_unique_post_slug($slug, $post_id, $status, $type, $parent) {
    return $GLOBALS['wpslug_unique_slug_collision'] ? $slug . '-2' : $slug;
}
function doing_action($hook) { return false; }
function get_current_screen() { return null; }
function wp_remote_post($url, $args) { $GLOBALS['wpslug_remote_args'] = $args; if ($GLOBALS['wpslug_remote_failure']) { return new WP_Error('remote_failure', 'provider unavailable'); } return ['response' => ['code' => 200], 'body' => $GLOBALS['wpslug_remote_body'] ?? '{"data":{"translations":[{"translatedText":"Hello World"}]}}']; }
function wp_remote_retrieve_response_code($response) { return $response['response']['code']; }
function wp_remote_retrieve_body($response) { return $response['body']; }
function wp_rand($min, $max) { return $min; }
function get_transient($key) { return array_key_exists($key, $GLOBALS['wpslug_transients']) ? $GLOBALS['wpslug_transients'][$key] : false; }
function set_transient($key, $value, $ttl) { $GLOBALS['wpslug_transients'][$key] = $value; return true; }
function delete_transient($key) { unset($GLOBALS['wpslug_transients'][$key]); return true; }
function wp_json_encode($value) { return json_encode($value); }
function wp_strip_all_tags($value) { return strip_tags($value); }
function wpmind_is_available() { return $GLOBALS['wpslug_wpmind_available'] ?? true; }
function wpmind_translate($text, $from = 'auto', $to = 'en', $options = []) {
    $GLOBALS['wpslug_wpmind_last_options'] = $options;
    if ($GLOBALS['wpslug_wpmind_failure']) {
        return new WP_Error($GLOBALS['wpslug_wpmind_error_code'], 'provider unavailable');
    }
    return 'semantic-translation';
}
function wpmind_pinyin($text, $options = []) {
    $GLOBALS['wpslug_wpmind_pinyin_last_options'] = $options;
    if ($GLOBALS['wpslug_wpmind_failure']) {
        return new WP_Error($GLOBALS['wpslug_wpmind_error_code'], 'provider unavailable');
    }
    return 'wenpai-suge';
}
function current_user_can($capability, ...$args) { return $GLOBALS['wpslug_can'] ?? true; }
function add_query_arg($key, $value = '', $url = null) {
    if (is_array($key)) {
        $base = (string) $value;
        $qs = http_build_query($key);
        return $qs === '' ? $base : $base . (strpos($base, '?') === false ? '?' : '&') . $qs;
    }
    $base = (string) ($url ?? '');
    return $base . (strpos($base, '?') === false ? '?' : '&') . rawurlencode((string) $key) . '=' . rawurlencode((string) $value);
}
function wp_update_post($data) { $GLOBALS['wpslug_post_updates'][] = $data; if (isset($GLOBALS['wpslug_posts'][$data['ID']])) { $GLOBALS['wpslug_posts'][$data['ID']]->post_name = $data['post_name']; } return $data['ID']; }
function absint($value) { return abs((int) $value); }
function wp_unslash($value) { return $value; }
function admin_url($path = '') { return 'https://example.test/wp-admin/' . ltrim((string) $path, '/'); }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_html__($text, $domain = null) { return esc_html(__($text, $domain)); }
function esc_url($url) { return (string) $url; }

class WPSlug_Test_WPDB {
    public $posts = 'wp_posts';
    public function prepare($query, ...$args) { return $query; }
    public function get_var($query) { return null; }
}
$GLOBALS['wpdb'] = new WPSlug_Test_WPDB();

class WP_Query {
    public $posts = [];
    public function __construct($args = []) {
        foreach ($GLOBALS["wpslug_posts"] as $id => $post) {
            if (($post->post_name ?? null) !== ($args["name"] ?? null)) { continue; }
            if (isset($args["post_type"], $post->post_type) && $post->post_type !== $args["post_type"]) { continue; }
            $this->posts[] = (int) $id;
        }
    }
}

class WP_Error {
    private $code;
    private $message;
    public function __construct($code = '', $message = '') { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return null; }
}

if (!function_exists('sanitize_html_class')) {
    function sanitize_html_class($c, $fallback = '') {
        $s = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $c);
        return '' === $s ? (string) $fallback : $s;
    }
}

require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-suite-integration.php';
require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-validator.php';
require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-settings.php';
require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-pinyin.php';
require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-optimizer.php';
require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-transliterator.php';
require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-translator.php';
require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-converter.php';
require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-core.php';
require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-admin.php';
require WPSLUG_PLUGIN_DIR . 'includes/class-wpslug-cli.php';

$tests = 0;
if (!class_exists("WP_Query")) {
    class WP_Query {
        public $posts = [];
        public function __construct($args = []) {
            foreach (($GLOBALS["wpslug_posts"] ?? []) as $id => $p) {
                if (($p->post_name ?? null) === ($args["name"] ?? null) && (empty($args["post_type"]) || ($p->post_type ?? "post") === $args["post_type"])) {
                    $this->posts[] = (int) $id;
                }
            }
        }
    }
}

function check($condition, string $message): void {
    global $tests;
    $tests++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "ok {$tests} - {$message}\n";
}
