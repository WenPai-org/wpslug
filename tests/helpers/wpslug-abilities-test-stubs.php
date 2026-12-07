<?php
/**
 * Offline WordPress 6.9+ Core Abilities API and DB-write counter stubs for G-WPMU-05 unit tests.
 *
 * @package WPSlug
 */

declare(strict_types=1);

const ABSPATH = __DIR__ . '/../../';
const WPSLUG_PLUGIN_DIR = __DIR__ . '/../../';
const WPSLUG_VERSION = '1.3.3';
const WPSLUG_PLUGIN_BASENAME = 'wpslug/wpslug.php';
const DAY_IN_SECONDS = 86400;

$GLOBALS['wpslug_options_store'] = array();
$GLOBALS['wpslug_transients'] = array();
$GLOBALS['wpslug_hooks'] = array('action' => array(), 'filter' => array());
$GLOBALS['wpslug_posts'] = array();
$GLOBALS['wpslug_terms'] = array();
$GLOBALS['wpslug_db_writes'] = 0;
$GLOBALS['wpslug_caps'] = array();
$GLOBALS['wpslug_wpmind_available'] = true;
$GLOBALS['wpslug_wpmind_failure'] = false;
$GLOBALS['wpslug_wpmind_error_code'] = 'wpmind_budget_exceeded';
$GLOBALS['wpslug_ability_categories'] = array();
$GLOBALS['wpslug_registered_abilities'] = array();
$GLOBALS['wpslug_confirm_enabled'] = false;
$GLOBALS['wpslug_confirm_tokens'] = array();

function wpslug_brand_name(): string
{
    return '文派素格';
}

function add_action(string $hook, $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['wpslug_hooks']['action'][$hook][] = array(
        'callback'      => $callback,
        'priority'      => $priority,
        'accepted_args' => $accepted_args,
    );
    return true;
}

function do_action(string $hook, ...$args): void
{
    foreach ($GLOBALS['wpslug_hooks']['action'][$hook] ?? array() as $entry) {
        call_user_func_array($entry['callback'], $args);
    }
}

function add_filter(string $hook, $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['wpslug_hooks']['filter'][$hook][] = array(
        'callback'      => $callback,
        'priority'      => $priority,
        'accepted_args' => $accepted_args,
    );
    return true;
}

function apply_filters(string $hook, $value, ...$args)
{
    foreach ($GLOBALS['wpslug_hooks']['filter'][$hook] ?? array() as $entry) {
        $value = call_user_func_array($entry['callback'], array_merge(array($value), $args));
    }
    return $value;
}

function wp_parse_args($args, array $defaults = array()): array
{
    return array_merge($defaults, is_array($args) ? $args : array());
}

function get_option(string $name, $default = false)
{
    return array_key_exists($name, $GLOBALS['wpslug_options_store'])
        ? $GLOBALS['wpslug_options_store'][$name]
        : $default;
}

function update_option(string $name, $value, $autoload = null): bool
{
    unset($autoload);
    $GLOBALS['wpslug_db_writes']++;
    $GLOBALS['wpslug_options_store'][$name] = $value;
    return true;
}

function add_option(string $name, $value): bool
{
    return update_option($name, $value);
}

function delete_option(string $name): bool
{
    $GLOBALS['wpslug_db_writes']++;
    unset($GLOBALS['wpslug_options_store'][$name]);
    return true;
}

function get_transient(string $key)
{
    return array_key_exists($key, $GLOBALS['wpslug_transients'])
        ? $GLOBALS['wpslug_transients'][$key]
        : false;
}

function set_transient(string $key, $value, int $ttl = 0): bool
{
    unset($ttl);
    $GLOBALS['wpslug_db_writes']++;
    $GLOBALS['wpslug_transients'][$key] = $value;
    return true;
}

function delete_transient(string $key): bool
{
    $GLOBALS['wpslug_db_writes']++;
    unset($GLOBALS['wpslug_transients'][$key]);
    return true;
}

function __(string $text, ?string $domain = null): string
{
    unset($domain);
    return $text;
}

function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_html__(string $text, ?string $domain = null): string
{
    return esc_html(__($text, $domain));
}

function sanitize_text_field($value): string
{
    return is_scalar($value) ? trim((string) $value) : '';
}

function sanitize_textarea_field($value): string
{
    return sanitize_text_field($value);
}

function sanitize_key($value): string
{
    return strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', (string) $value));
}

function sanitize_title(string $title): string
{
    return strtolower(trim((string) preg_replace('/[^a-zA-Z0-9\-_]+/', '-', $title), '-'));
}

function wp_strip_all_tags(string $value): string
{
    return strip_tags($value);
}

function wp_json_encode($value)
{
    return json_encode($value);
}

function absint($value): int
{
    return abs((int) $value);
}

function current_time(string $type): string
{
    unset($type);
    return '2026-12-07 00:00:00';
}

function home_url(string $path = ''): string
{
    return 'https://example.test/' . ltrim($path, '/');
}

function get_bloginfo(string $show = ''): string
{
    return $show === 'version' ? '6.9' : 'Test';
}

function current_user_can(string $capability): bool
{
    return !empty($GLOBALS['wpslug_caps'][$capability]);
}

function get_post_types(array $args = array(), string $output = 'names'): array
{
    unset($args);
    if ($output === 'objects') {
        return array(
            'post' => (object) array('name' => 'post', 'label' => 'Posts'),
            'page' => (object) array('name' => 'page', 'label' => 'Pages'),
        );
    }
    return array('post', 'page');
}

function get_taxonomies(array $args = array(), string $output = 'names'): array
{
    unset($args);
    if ($output === 'objects') {
        return array(
            'category' => (object) array('name' => 'category', 'label' => 'Categories'),
            'post_tag' => (object) array('name' => 'post_tag', 'label' => 'Tags'),
        );
    }
    return array('category', 'post_tag');
}

function get_post(int $id)
{
    return $GLOBALS['wpslug_posts'][$id] ?? null;
}

function get_posts(array $args = array()): array
{
    $types = isset($args['post_type']) ? (array) $args['post_type'] : array();
    $statuses = isset($args['post_status']) ? (array) $args['post_status'] : array();
    $include = isset($args['post__in']) ? array_map('intval', (array) $args['post__in']) : array();
    $limit = isset($args['posts_per_page']) ? (int) $args['posts_per_page'] : 500;
    $out = array();

    foreach ($GLOBALS['wpslug_posts'] as $id => $post) {
        $pid = isset($post->ID) ? (int) $post->ID : (int) $id;
        if (!empty($include) && !in_array($pid, $include, true)) {
            continue;
        }
        if (!empty($types) && !in_array($post->post_type ?? 'post', $types, true)) {
            continue;
        }
        if (!empty($statuses) && !in_array('any', $statuses, true) && !in_array($post->post_status ?? 'publish', $statuses, true)) {
            continue;
        }
        $out[] = $post;
        if ($limit > 0 && count($out) >= $limit) {
            break;
        }
    }
    return $out;
}

function wp_update_post(array $data)
{
    $GLOBALS['wpslug_db_writes']++;
    $id = (int) ($data['ID'] ?? 0);
    if ($id <= 0 || !isset($GLOBALS['wpslug_posts'][$id])) {
        return 0;
    }
    if (isset($data['post_name'])) {
        $GLOBALS['wpslug_posts'][$id]->post_name = (string) $data['post_name'];
    }
    return $id;
}

function get_terms(array $args = array()): array
{
    $taxes = isset($args['taxonomy']) ? (array) $args['taxonomy'] : array();
    $include = isset($args['include']) ? array_map('intval', (array) $args['include']) : array();
    $number = isset($args['number']) ? (int) $args['number'] : 500;
    $out = array();

    foreach ($GLOBALS['wpslug_terms'] as $id => $term) {
        $tid = isset($term->term_id) ? (int) $term->term_id : (int) $id;
        if (!empty($include) && !in_array($tid, $include, true)) {
            continue;
        }
        if (!empty($taxes) && !in_array($term->taxonomy ?? 'category', $taxes, true)) {
            continue;
        }
        $out[] = $term;
        if ($number > 0 && count($out) >= $number) {
            break;
        }
    }
    return $out;
}

function get_term_by(string $field, $value, string $taxonomy = '')
{
    if ($field !== 'slug') {
        return false;
    }
    foreach ($GLOBALS['wpslug_terms'] as $term) {
        if (($term->slug ?? '') === (string) $value && ($taxonomy === '' || ($term->taxonomy ?? '') === $taxonomy)) {
            return $term;
        }
    }
    return false;
}

function wp_unique_term_slug(string $slug, $term): string
{
    $tid = isset($term->term_id) ? (int) $term->term_id : 0;
    $tax = isset($term->taxonomy) ? (string) $term->taxonomy : 'category';
    $candidate = $slug;
    $suffix = 2;
    while ($suffix <= 100) {
        $found = get_term_by('slug', $candidate, $tax);
        if (!$found || (int) $found->term_id === $tid) {
            break;
        }
        $candidate = $slug . '-' . $suffix;
        $suffix++;
    }
    return $candidate;
}

function wp_update_term(int $term_id, string $taxonomy, array $args = array())
{
    $GLOBALS['wpslug_db_writes']++;
    if (!isset($GLOBALS['wpslug_terms'][$term_id]) || ($GLOBALS['wpslug_terms'][$term_id]->taxonomy ?? '') !== $taxonomy) {
        return new WP_Error('invalid_term', 'Term not found');
    }
    if (isset($args['slug'])) {
        $GLOBALS['wpslug_terms'][$term_id]->slug = (string) $args['slug'];
    }
    return array('term_id' => $term_id, 'term_taxonomy_id' => $term_id);
}

function wpmind_is_available(): bool
{
    return (bool) $GLOBALS['wpslug_wpmind_available'];
}

function wpmind_pinyin(string $text, array $options = array())
{
    unset($text, $options);
    if (!empty($GLOBALS['wpslug_wpmind_failure'])) {
        return new WP_Error($GLOBALS['wpslug_wpmind_error_code'], 'quota exceeded');
    }
    return 'wenpai-suge';
}

function wpmind_translate(string $text, string $from = 'auto', string $to = 'en', array $options = array())
{
    unset($text, $from, $to, $options);
    if (!empty($GLOBALS['wpslug_wpmind_failure'])) {
        return new WP_Error($GLOBALS['wpslug_wpmind_error_code'], 'quota exceeded');
    }
    return 'wenpai-slug-guide';
}

function wp_register_ability_category(string $slug, array $args = array())
{
    $GLOBALS['wpslug_ability_categories'][$slug] = $args;
    return (object) array('slug' => $slug, 'args' => $args);
}

function wp_has_ability_category(string $slug): bool
{
    return isset($GLOBALS['wpslug_ability_categories'][$slug]);
}

function wp_register_ability(string $name, array $args = array())
{
    $GLOBALS['wpslug_registered_abilities'][$name] = $args;
    return (object) array('name' => $name, 'args' => $args);
}

function wp_has_ability(string $name): bool
{
    return isset($GLOBALS['wpslug_registered_abilities'][$name]);
}

function is_wp_error($thing): bool
{
    return $thing instanceof WP_Error;
}

class WP_Error
{
    private $code;
    private $message;
    private $data;

    public function __construct(string $code = '', string $message = '', $data = null)
    {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code(): string
    {
        return $this->code;
    }

    public function get_error_message(): string
    {
        return $this->message;
    }

    public function get_error_data()
    {
        return $this->data;
    }
}

class WP_Query
{
    public $posts = array();

    public function __construct(array $args = array())
    {
        foreach ($GLOBALS['wpslug_posts'] as $id => $post) {
            if (($post->post_name ?? null) !== ($args['name'] ?? null)) {
                continue;
            }
            if (isset($args['post_type'], $post->post_type) && $post->post_type !== $args['post_type']) {
                continue;
            }
            $this->posts[] = (int) $id;
        }
    }
}
