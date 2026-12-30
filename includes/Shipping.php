<?php
/**
 * How far the visitor's cart is from free shipping. The amount comes from where
 * the checkout gets it, so the bar does not promise what the checkout won't give:
 * WooCommerce's Free shipping method for the visitor's zone, or, on FluentCart,
 * the rules of UpFluent Free Shipping Bar when that is active. An amount typed
 * in the announcement goes before both.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class Shipping
{
    /**
     * @param array $shipping The announcement's shipping settings.
     * @return array ['state' => 'hidden'|'intro'|'short'|'done', 'text' => string, 'progress' => int 0-100]
     */
    public static function state(array $shipping): array
    {
        $cart = self::cart((float) $shipping['amount']);
        if (!$cart) {
            return ['state' => 'hidden'];
        }
        $remaining = max(0, $cart['threshold'] - $cart['subtotal']);
        $state     = !$cart['items'] ? 'intro' : ($cart['free'] ? 'done' : 'short');
        return self::message($shipping, $state, $cart['money']($cart['threshold']), $cart['money']($remaining),
            $cart['free'] ? 100 : (int) min(100, floor($cart['subtotal'] * 100 / max(0.01, $cart['threshold']))));
    }

    /** An example for the settings screen's preview. */
    public static function sample(array $shipping): array
    {
        $threshold = (float) $shipping['amount'] ?: 50.0;
        $money     = Store::hasFluentCart() || !Store::hasWooCommerce() ? [self::class, 'fluentCartMoney'] : [self::class, 'wooCommerceMoney'];
        return self::message($shipping, 'short', $money($threshold), $money($threshold * 0.4), 60);
    }

    private static function message(array $shipping, string $state, string $threshold, string $remaining, int $progress): array
    {
        $text = strtr($shipping[$state], ['{threshold}' => $threshold, '{remaining}' => $remaining]);
        return $text === '' ? ['state' => 'hidden'] : ['state' => $state, 'text' => $text, 'progress' => $state === 'intro' ? 0 : $progress];
    }

    /**
     * Amounts are in the store's currency, as decimals.
     *
     * @return array|null ['items' => bool, 'subtotal' => float, 'threshold' => float, 'free' => bool, 'money' => callable];
     *                    null when there is no free shipping to work towards.
     */
    private static function cart(float $amount)
    {
        $fluentCart  = Store::hasFluentCart() ? self::fluentCart($amount) : null;
        $wooCommerce = Store::hasWooCommerce() && !($fluentCart && $fluentCart['items']) ? self::wooCommerce($amount) : null;
        // With both stores, the one the visitor is filling a cart in.
        return $wooCommerce && ($wooCommerce['items'] || !$fluentCart) ? $wooCommerce : $fluentCart;
    }

    private static function wooCommerce(float $amount)
    {
        if (!function_exists('WC') || !WC()->cart) {
            return null;
        }
        $cart  = WC()->cart;
        $items = !$cart->is_empty();
        if ($items && !$cart->needs_shipping()) {
            return null;
        }
        // The same subtotal as WC_Shipping_Free_Shipping::is_available().
        $subtotal = (float) $cart->get_displayed_subtotal();
        $discount = (float) $cart->get_discount_total() + ($cart->display_prices_including_tax() ? (float) $cart->get_discount_tax() : 0);
        $out      = ['items' => $items, 'subtotal' => $subtotal - $discount, 'threshold' => $amount, 'free' => false, 'money' => [self::class, 'wooCommerceMoney']];

        if ($amount > 0) {
            $out['free'] = $items && $out['subtotal'] >= $amount;
            return $out;
        }

        $packages = $cart->get_shipping_packages();
        $package  = $packages ? reset($packages) : [
            'destination' => ['country' => WC()->customer->get_shipping_country(), 'state' => WC()->customer->get_shipping_state(), 'postcode' => WC()->customer->get_shipping_postcode()],
        ];
        $best = null;
        foreach (\WC_Shipping_Zones::get_zone_matching_package($package)->get_shipping_methods(true) as $method) {
            // "both" also needs a coupon, so an amount alone does not reach it.
            if ($method->id === 'free_shipping' && in_array($method->requires, ['min_amount', 'either'], true)
                && (float) $method->min_amount > 0 && (!$best || (float) $method->min_amount < (float) $best->min_amount)) {
                $best = $method;
            }
        }
        if (!$best) {
            return null;
        }
        $out['threshold'] = (float) $best->min_amount;
        $out['subtotal']  = $best->ignore_discounts === 'yes' ? $subtotal : $out['subtotal'];
        $out['free']      = $items && $best->is_available($package);
        return $out;
    }

    private static function fluentCart(float $amount)
    {
        if ($amount <= 0) {
            return self::freeShippingBar();
        }
        if (!class_exists('\FluentCart\App\Helpers\CartHelper') || !class_exists('\FluentCart\App\Services\OrderService')) {
            return null;
        }
        $cart  = \FluentCart\App\Helpers\CartHelper::getCart();
        $items = is_object($cart) && is_array($cart->cart_data) ? $cart->cart_data : [];
        if ($items && !$cart->requireShipping()) {
            return null;
        }
        // Items after coupons, without shipping and tax, in cents.
        $subtotal = $items ? (float) \FluentCart\App\Services\OrderService::getItemsAmountTotal($items, false, false) / 100 : 0.0;
        return ['items' => (bool) $items, 'subtotal' => $subtotal, 'threshold' => $amount, 'free' => $items && $subtotal >= $amount, 'money' => [self::class, 'fluentCartMoney']];
    }

    /** Asks UpFluent Free Shipping Bar over its public route, which knows the shopper's region and the checkout's rules. */
    private static function freeShippingBar()
    {
        if (!defined('UPFLUENT_FSB_VERSION')) {
            return null;
        }
        $data = rest_do_request(new \WP_REST_Request('GET', '/upfluent-fsb/v1/state'))->get_data();
        if (!is_array($data) || !in_array($data['state'] ?? '', ['intro', 'short', 'unlocked'], true)) {
            return null;
        }
        return [
            'items'     => $data['state'] !== 'intro',
            'subtotal'  => $data['subtotal_after_discounts'] / 100,
            'threshold' => $data['threshold'] / 100,
            'free'      => (bool) $data['qualifies'],
            'money'     => [self::class, 'fluentCartMoney'],
        ];
    }

    public static function wooCommerceMoney(float $amount): string
    {
        return html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8');
    }

    public static function fluentCartMoney(float $amount): string
    {
        if (class_exists('\FluentCart\App\Helpers\Helper') && method_exists('\FluentCart\App\Helpers\Helper', 'toDecimal')) {
            return wp_strip_all_tags(html_entity_decode((string) \FluentCart\App\Helpers\Helper::toDecimal((int) round($amount * 100)), ENT_QUOTES, 'UTF-8'));
        }
        return number_format_i18n($amount, 2);
    }
}
