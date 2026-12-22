<?php
/**
 * Uninstall cleanup for WPSlug (文派素格).
 *
 * Removes WPSlug-owned options, transients, and scheduled hooks on single-site
 * and multisite installations while preserving post, term, and media slugs as
 * well as adjacent plugin namespaces (e.g. wpslugger_*).
 *
 * @package WPSlug
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Clean WPSlug options, transients, and scheduled hooks for the active blog.
 *
 * @return void
 */
function wpslug_uninstall_site_data() {
    $options = array(
        'wpslug_options',
        'wpslug_ms_store',
        'wpslug_conversion_stats',
        'wpslug_error_log',
        'wpslug_cache',
        'wpslug_activation_redirect',
        'wpslug_telemetry_opt_in',
        'wpslug_eco_services',
        '_wpslug_demo_backup',
        '_wpslug_demo_state',
        '_wpslug_demo_meta',
    );

    if ( function_exists( 'delete_option' ) ) {
        foreach ( $options as $option_name ) {
            delete_option( $option_name );
        }
    }

    $known_transients = array(
        'wpslug_admin_tab',
        'wpslug_wpmind_quota_notice',
    );

    if ( function_exists( 'delete_transient' ) ) {
        foreach ( $known_transients as $transient_name ) {
            delete_transient( $transient_name );
        }
    }

    // Sweep dynamic WPMind translation cache transients (_transient_wpslug_*)
    // and any orphaned timeout rows without touching adjacent wpslugger_* keys.
    if (
        isset( $GLOBALS['wpdb'] )
        && is_object( $GLOBALS['wpdb'] )
        && ! empty( $GLOBALS['wpdb']->options )
        && method_exists( $GLOBALS['wpdb'], 'prepare' )
        && method_exists( $GLOBALS['wpdb'], 'esc_like' )
    ) {
        $wpdb            = $GLOBALS['wpdb'];
        $transient_like  = $wpdb->esc_like( '_transient_wpslug_' ) . '%';
        $timeout_like    = $wpdb->esc_like( '_transient_timeout_wpslug_' ) . '%';
        $prefix_len      = strlen( '_transient_' );

        if ( method_exists( $wpdb, 'get_col' ) && function_exists( 'delete_transient' ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup enumerates dynamic transient keys.
            $rows = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                    $transient_like
                )
            );
            if ( is_array( $rows ) ) {
                foreach ( $rows as $option_key ) {
                    $option_key = (string) $option_key;
                    if ( 0 === strpos( $option_key, '_transient_wpslug_' ) ) {
                        delete_transient( substr( $option_key, $prefix_len ) );
                    }
                }
            }
        }

        if ( method_exists( $wpdb, 'query' ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall sweep for expired/orphaned transient rows.
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                    $transient_like,
                    $timeout_like
                )
            );
        }
    }

    if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
        $hooks = array(
            'wpslug_cleanup_cache'            => true,
            'wpslug_daily_cleanup'            => true,
            'wenpai_core_usage_beacon_wpslug' => true,
        );

        if ( function_exists( '_get_cron_array' ) ) {
            $cron_array = _get_cron_array();
            if ( ! empty( $cron_array ) ) {
                foreach ( $cron_array as $events ) {
                    if ( empty( $events ) ) {
                        continue;
                    }
                    foreach ( array_keys( $events ) as $hook_name ) {
                        $hook_name = (string) $hook_name;
                        if ( 0 === strpos( $hook_name, 'wpslug_' ) ) {
                            $hooks[ $hook_name ] = true;
                        }
                    }
                }
            }
        }

        foreach ( array_keys( $hooks ) as $hook_name ) {
            wp_clear_scheduled_hook( $hook_name );
        }
    }
}

/**
 * Clean network-level WPSlug site options and site transients on multisite.
 *
 * @return void
 */
function wpslug_uninstall_network_data() {
    if ( function_exists( 'delete_site_option' ) ) {
        foreach (
            array(
                'wpslug_options',
                'wpslug_ms_store',
                'wpslug_conversion_stats',
                'wpslug_error_log',
                'wpslug_cache',
                'wpslug_activation_redirect',
                'wenpai_core_hide_subsite_menu_wpslug',
                '_wpslug_demo_backup',
                '_wpslug_demo_state',
                '_wpslug_demo_meta',
            ) as $option_name
        ) {
            delete_site_option( $option_name );
        }
    }

    if ( function_exists( 'delete_site_transient' ) ) {
        delete_site_transient( 'wpslug_admin_tab' );
        delete_site_transient( 'wpslug_wpmind_quota_notice' );
    }

    if (
        isset( $GLOBALS['wpdb'] )
        && is_object( $GLOBALS['wpdb'] )
        && ! empty( $GLOBALS['wpdb']->sitemeta )
        && method_exists( $GLOBALS['wpdb'], 'prepare' )
        && method_exists( $GLOBALS['wpdb'], 'esc_like' )
        && method_exists( $GLOBALS['wpdb'], 'query' )
    ) {
        $wpdb = $GLOBALS['wpdb'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Network uninstall sweep for site transient rows.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
                $wpdb->esc_like( '_site_transient_wpslug_' ) . '%',
                $wpdb->esc_like( '_site_transient_timeout_wpslug_' ) . '%'
            )
        );
    }
}

/**
 * Execute WPSlug uninstall across single-site or multisite networks.
 *
 * @return void
 */
function wpslug_uninstall_run() {
    if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
        $site_ids = get_sites(
            array(
                'fields' => 'ids',
                'number' => 0,
            )
        );

        if ( ! empty( $site_ids ) ) {
            foreach ( $site_ids as $site_id ) {
                $target_blog_id = (int) $site_id;
                $current_id     = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
                $switched       = false;

                try {
                    if ( function_exists( 'switch_to_blog' ) && $target_blog_id > 0 && $target_blog_id !== $current_id ) {
                        $switched = true;
                        switch_to_blog( $target_blog_id );
                    }
                    wpslug_uninstall_site_data();
                } finally {
                    if ( $switched && function_exists( 'restore_current_blog' ) ) {
                        restore_current_blog();
                    }
                }
            }
        }

        wpslug_uninstall_network_data();
        return;
    }

    wpslug_uninstall_site_data();
}

wpslug_uninstall_run();
