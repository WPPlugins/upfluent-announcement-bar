<?php
/**
 * Removes everything the plugin stored. Run by register_uninstall_hook().
 * FluentCart may not be loaded here, so use WordPress APIs or $wpdb directly.
 * Every option, transient, meta key, table and cron hook the plugin adds must
 * be removed here.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class Uninstaller
{
    public static function run(): void
    {
        // User meta is shared by all sites of a network.
        delete_metadata('user', 0, 'upfluent_ab_promos_dismissed', '', true);

        foreach (is_multisite() ? get_sites(['fields' => 'ids', 'number' => 0]) : [0] as $site) {
            if ($site) {
                switch_to_blog($site);
            }
            self::cleanSite();
            if ($site) {
                restore_current_blog();
            }
        }
    }

    private static function cleanSite(): void
    {
        // Left by copies from before the offers were bundled: the cached feed.
        delete_transient('upfluent_ab_promotions');
        delete_option('upfluent_ab_bars');
        delete_option('upfluent_ab_settings'); // the one bar of 0.2.0 and older
        delete_transient('upfluent_ab_activation_redirect');
    }
}
