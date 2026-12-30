<?php
/**
 * Plugin Name: UpFluent Announcement Bar – Notification Bar, Countdown & Coupon Banner
 * Plugin URI: https://upfluent.io/announcement-bar-for-fluentcart/
 * Description: An announcement bar and notification bar for the top of any WordPress site. Schedule announcements, choose who sees them, add a countdown timer, coupon banner or button.
 * Version: 0.3.2
 * Author: upfluent.io
 * Author URI: https://upfluent.io/
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Text Domain: upfluent-announcement-bar
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

defined('ABSPATH') || exit;

/** A second copy of the same plugin (e.g. an old folder name) stands aside. */
if (defined('UPFLUENT_AB_FILE')) {
    return;
}

define('UPFLUENT_AB_VERSION', '0.3.2');
define('UPFLUENT_AB_FILE', __FILE__);
define('UPFLUENT_AB_DIR', plugin_dir_path(__FILE__));
define('UPFLUENT_AB_URL', plugin_dir_url(__FILE__));
/** The minified copies in assets/ are loaded unless the site debugs scripts. */
define('UPFLUENT_AB_MIN', (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) ? '' : '.min');

require_once UPFLUENT_AB_DIR . 'includes/Store.php';
require_once UPFLUENT_AB_DIR . 'includes/Permissions.php';
require_once UPFLUENT_AB_DIR . 'includes/UpdatesCard.php';
require_once UPFLUENT_AB_DIR . 'includes/SupportCard.php';
require_once UPFLUENT_AB_DIR . 'includes/PromoCard.php';
require_once UPFLUENT_AB_DIR . 'includes/AdminMenu.php';
require_once UPFLUENT_AB_DIR . 'includes/Uninstaller.php';
require_once UPFLUENT_AB_DIR . 'includes/Settings.php';
require_once UPFLUENT_AB_DIR . 'includes/Audience.php';
require_once UPFLUENT_AB_DIR . 'includes/Shipping.php';
require_once UPFLUENT_AB_DIR . 'includes/Bar.php';
require_once UPFLUENT_AB_DIR . 'includes/Visitor.php';
require_once UPFLUENT_AB_DIR . 'includes/Rest.php';

/** After activation, open the settings screen with the welcome panel once. */
register_activation_hook(__FILE__, function () {
    if (!(defined('WP_CLI') && WP_CLI) && !isset($_GET['activate-multi'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        set_transient('upfluent_ab_activation_redirect', 1, 60);
    }
});
add_action('admin_init', function () {
    if (wp_doing_ajax() || !get_transient('upfluent_ab_activation_redirect')) {
        return;
    }
    delete_transient('upfluent_ab_activation_redirect');
    if (!current_user_can('manage_options')) {
        return;
    }
    wp_safe_redirect(add_query_arg('welcome', '1', \UpfluentAb\AdminMenu::url()));
    exit;
});

/** Support link on the Plugins screen: support runs through upfluent.io. */
add_filter('plugin_row_meta', function ($links, $file) {
    if ($file === plugin_basename(UPFLUENT_AB_FILE)) {
        $links[] = '<a href="' . esc_url('https://upfluent.io/support/') . '" target="_blank" rel="noopener">' . esc_html__('Support', 'upfluent-announcement-bar') . '</a>';
    }
    return $links;
}, 10, 2);

/** Settings link on the Plugins screen. */
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    if (\UpfluentAb\Permissions::canManageSettings()) {
        array_unshift($links, '<a href="' . esc_url(\UpfluentAb\AdminMenu::url()) . '">' . esc_html__('Settings', 'upfluent-announcement-bar') . '</a>');
    }
    return $links;
});

/** Runs on every site; a store plugin (includes/Store.php) only adds page types. */
add_action('plugins_loaded', function () {
    // Settings screen: its own item in WordPress's main menu.
    (new \UpfluentAb\AdminMenu())->register();
    // Offers column (offer card, then Get updates) beside the screen.
    \UpfluentAb\PromoCard::register(\UpfluentAb\AdminMenu::PAGE_SLUG);
    // The bar on the site.
    (new \UpfluentAb\Bar())->register();
    // What it asks for per visitor.
    (new \UpfluentAb\Visitor())->register();
});

add_action('rest_api_init', function () {
    (new \UpfluentAb\Rest())->register();
});

add_action('admin_enqueue_scripts', function () {
    if (!\UpfluentAb\AdminMenu::isCurrentPage()) {
        return;
    }

    // The live preview is the real bar: same styles and script as the site.
    wp_enqueue_style(\UpfluentAb\Bar::HANDLE, UPFLUENT_AB_URL . 'assets/bar' . UPFLUENT_AB_MIN . '.css', [], UPFLUENT_AB_VERSION);
    wp_enqueue_script(\UpfluentAb\Bar::HANDLE, UPFLUENT_AB_URL . 'assets/bar' . UPFLUENT_AB_MIN . '.js', [], UPFLUENT_AB_VERSION, true);

    $deps = ['wp-i18n', \UpfluentAb\Bar::HANDLE];

    wp_enqueue_script('upfluent-ab-admin', UPFLUENT_AB_URL . 'assets/admin' . UPFLUENT_AB_MIN . '.js', $deps, UPFLUENT_AB_VERSION, true);
    wp_set_script_translations('upfluent-ab-admin', 'upfluent-announcement-bar');
    wp_enqueue_style('upfluent-ab-admin', UPFLUENT_AB_URL . 'assets/admin' . UPFLUENT_AB_MIN . '.css', [], UPFLUENT_AB_VERSION);

    $config = [
        'restUrl'     => rest_url(\UpfluentAb\Rest::NS . '/'),
        'nonce'       => wp_create_nonce('wp_rest'),
        'defaults'    => \UpfluentAb\Settings::defaults(),
        'maxBars'     => \UpfluentAb\Settings::MAX_BARS,
        'maxMessages' => \UpfluentAb\Settings::MAX_MESSAGES,
        'maxText'     => \UpfluentAb\Settings::MAX_TEXT,
        'maxShort'    => \UpfluentAb\Settings::MAX_SHORT,
        'maxMinutes'  => \UpfluentAb\Settings::MAX_MINUTES,
        'hasStore'    => \UpfluentAb\Store::isActive(),
        'hasFsb'      => defined('UPFLUENT_FSB_VERSION'),
        // Without either, the free shipping amount has to be typed in.
        'knowsAmount' => \UpfluentAb\Store::hasWooCommerce() || defined('UPFLUENT_FSB_VERSION'),
        'hasCrm'      => \UpfluentAb\Audience::hasCrm(),
        'crm'         => \UpfluentAb\Audience::crmChoices(),
        'timezone'    => wp_timezone_string(),
        'now'         => wp_date('Y-m-d\TH:i'),
    ];

    wp_localize_script('upfluent-ab-admin', 'upfluentAbAdmin', $config);
});

register_uninstall_hook(__FILE__, ['\\UpfluentAb\\Uninstaller', 'run']);
