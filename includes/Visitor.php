<?php
/**
 * What the browser asks for after the page has loaded, because it differs per
 * visitor and may not be printed into a page that a cache keeps for everyone:
 *
 *  upfluent_ab_bars      the content of announcements for some visitors only
 *  upfluent_ab_shipping  how far the visitor's cart is from free shipping
 *
 * admin-ajax.php and not a REST route: a REST request only knows who is logged
 * in when it carries a nonce, and the nonce in a cached page is old. Both only
 * read, and only describe the visitor who asks, so neither needs one.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class Visitor
{
    public function register(): void
    {
        foreach (['bars', 'shipping'] as $what) {
            add_action('wp_ajax_upfluent_ab_' . $what, [$this, $what]);
            add_action('wp_ajax_nopriv_upfluent_ab_' . $what, [$this, $what]);
        }
    }

    /** ?ids=a,b: id => the bar's HTML, only for those this visitor may see. */
    public function bars(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, see above
        $ids  = isset($_GET['ids']) ? explode(',', sanitize_text_field(wp_unslash($_GET['ids']))) : [];
        $html = [];
        foreach (Settings::bars() as $bar) {
            if (in_array($bar['id'], $ids, true) && Audience::allowed($bar, time())) {
                $html[$bar['id']] = Bar::html($bar);
            }
        }
        nocache_headers();
        wp_send_json((object) $html);
    }

    /** ?id=a: the shipping message for this visitor's cart. */
    public function shipping(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, see above
        $id    = isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : '';
        $state = ['state' => 'hidden'];
        foreach (Settings::bars() as $bar) {
            if ($bar['id'] === $id && $bar['shipping']['enabled'] && Audience::allowed($bar, time())) {
                $state = Shipping::state($bar['shipping']);
            }
        }
        nocache_headers();
        wp_send_json($state);
    }
}
