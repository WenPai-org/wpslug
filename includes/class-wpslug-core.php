<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/core/trait-wpslug-core-post-hooks.php';
require_once __DIR__ . '/core/trait-wpslug-core-term-media-columns.php';

class WPSlug_Core {
    use WPSlug_Core_Post_Hooks_Trait;
    use WPSlug_Core_Term_Media_Columns_Trait;

    private $settings;
    private $converter;
    private $optimizer;
    private $admin;

    /**
     * Post types that should never have slug conversion applied.
     * Covers ACF Pro / SCF internal types and other known plugin internals.
     */
    private static $excluded_post_types = array(
        'acf-field-group',
        'acf-field',
        'acf-post-type',
        'acf-taxonomy',
        'acf-ui-options-page',
        'revision',
        'nav_menu_item',
        'custom_css',
        'customize_changeset',
        'oembed_cache',
        'user_request',
        'wp_block',
        'wp_template',
        'wp_template_part',
        'wp_global_styles',
        'wp_navigation',
        'wp_font_family',
        'wp_font_face',
        'attachment',
        'shop_order',
        'shop_order_refund',
        'shop_coupon',
        'product_variation',
        'shop_order_placehold',
    );

    public function __construct() {
        $this->settings = new WPSlug_Settings();
        $this->converter = new WPSlug_Converter();
        $this->optimizer = new WPSlug_Optimizer();

        if (is_admin()) {
            $this->admin = new WPSlug_Admin();
        }

        $this->initHooks();
    }

    private function initHooks() {
        // Conversion is intentionally limited to explicit post, term and media
        // write paths. A global sanitize_title filter also runs for menu slugs,
        // plugin internals and other unrelated identifiers, and could trigger a
        // paid/cloud translation request outside a content save.
        add_filter('wp_insert_post_data', array($this, 'processPostData'), 10, 4);
        add_filter('wp_insert_term_data', array($this, 'processTermData'), 10, 3);
        add_filter('wp_update_term_data', array($this, 'processTermDataUpdate'), 10, 4);
        add_filter('sanitize_file_name', array($this, 'processFileName'), 10, 2);
        // wp_insert_post_data and the term data filters are the single write
        // paths. Publish-transition/unique-slug hooks used to rewrite an
        // already chosen slug a second time.

        if (is_admin()) {
            add_filter('manage_posts_columns', array($this, 'addSlugColumn'));
            add_action('manage_posts_custom_column', array($this, 'displaySlugColumn'), 10, 2);
            add_filter('manage_pages_columns', array($this, 'addSlugColumn'));
            add_action('manage_pages_custom_column', array($this, 'displaySlugColumn'), 10, 2);
        }
    }

    public function activate() {
        try {
            $this->settings->createDefaultOptions();
            flush_rewrite_rules();
        } catch (Exception $e) {
            $this->settings->logError('activate error: ' . $e->getMessage());
        }
    }

    public function deactivate() {
        flush_rewrite_rules();
    }

    public function getSettings() {
        return $this->settings;
    }

    public function getConverter() {
        return $this->converter;
    }

    public function getOptimizer() {
        return $this->optimizer;
    }

    public function getAdmin() {
        return $this->admin;
    }
}
