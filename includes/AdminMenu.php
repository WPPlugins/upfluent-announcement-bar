<?php
/**
 * The settings screen: its own item in WordPress's main menu, in the same place
 * on every site, with or without a store plugin.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class AdminMenu
{
    const PAGE_SLUG = 'upfluent-ab';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addPage']);
    }

    public static function url(): string
    {
        return admin_url('admin.php?page=' . self::PAGE_SLUG);
    }

    public static function isCurrentPage(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return isset($_GET['page']) && sanitize_text_field(wp_unslash($_GET['page'])) === self::PAGE_SLUG;
    }

    public function addPage(): void
    {
        add_menu_page(
            __('UpFluent Announcement Bar', 'upfluent-announcement-bar'),
            __('Announcement Bar', 'upfluent-announcement-bar'),
            Permissions::menuCapability(),
            self::PAGE_SLUG,
            [$this, 'render'],
            'dashicons-megaphone',
            59
        );
    }

    /** The admin app mounts here (assets/admin.js). */
    public function render(): void
    {
        if (!Permissions::canManageSettings()) {
            echo '<div class="upfluent-ab-app"><section class="upf-card"><p>'
                . esc_html__('You do not have permission to change these settings.', 'upfluent-announcement-bar')
                . '</p></section></div>';
            return;
        }
        echo PromoCard::open(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup
        echo '<div id="upfluent-ab-app" class="upfluent-ab-app"></div>';
        echo PromoCard::close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in PromoCard and UpdatesCard
    }
}
