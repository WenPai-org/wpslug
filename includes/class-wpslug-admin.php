<?php

if (!defined("ABSPATH")) {
    exit();
}

require_once __DIR__ . '/admin/trait-wpslug-admin-page.php';
require_once __DIR__ . '/admin/trait-wpslug-admin-assets-ajax.php';
require_once __DIR__ . '/admin/trait-wpslug-admin-editor-bulk.php';

class WPSlug_Admin
{
    use WPSlug_Admin_Page_Trait;
    use WPSlug_Admin_Assets_Ajax_Trait;
    use WPSlug_Admin_Editor_Bulk_Trait;

    private $settings;
    private $converter;
    private $optimizer;
    private $page_hook = "";

    public function __construct()
    {
        $this->settings = new WPSlug_Settings();
        $this->converter = new WPSlug_Converter();
        $this->optimizer = new WPSlug_Optimizer();

        add_action("admin_menu", [$this, "addAdminMenu"]);
        add_action("admin_init", [$this, "registerSettings"]);
        add_action("admin_enqueue_scripts", [$this, "enqueueScripts"]);
        add_action("admin_notices", [$this, "showAdminNotices"]);
        add_action("wp_ajax_wpslug_preview", [$this, "ajaxPreview"]);
        add_action("wp_ajax_wpslug_editor_preview", [$this, "ajaxEditorPreview"]);
        add_action("post_submitbox_start", [$this, "addPostMetaBox"]);
        add_action("enqueue_block_editor_assets", [$this, "enqueueBlockEditorAssets"]);
        add_filter("bulk_actions-edit-post", [$this, "addBulkAction"]);
        add_filter("bulk_actions-edit-page", [$this, "addBulkAction"]);
        add_filter(
            "handle_bulk_actions-edit-post",
            [$this, "handleBulkAction"],
            10,
            3
        );
        add_filter(
            "handle_bulk_actions-edit-page",
            [$this, "handleBulkAction"],
            10,
            3
        );
        add_action("admin_notices", [$this, "bulkActionNotice"]);
        add_action("load-options-permalink.php", [$this, "addPermalinkNotice"]);

        add_filter("admin_body_class", [$this, "bodyClass"]);
        add_action("admin_post_wpslug_reset", [$this, "handleReset"]);
        add_filter(
            "plugin_action_links_" . WPSLUG_PLUGIN_BASENAME,
            [$this, "actionLinks"]
        );
        add_filter("all_plugins", [$this, "injectPluginSlug"]);
    }
}
