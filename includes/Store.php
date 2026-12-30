<?php
/**
 * What the bar knows about the site's store plugin, if there is one. The bar
 * works without a store; FluentCart and WooCommerce only add the shop, product,
 * cart and checkout page types, so an owner can switch the bar off on checkout.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class Store
{
    public static function hasFluentCart(): bool
    {
        return defined('FLUENT_CART_DIR_FILE');
    }

    public static function hasWooCommerce(): bool
    {
        return class_exists('WooCommerce');
    }

    public static function isActive(): bool
    {
        return self::hasFluentCart() || self::hasWooCommerce();
    }

    /** 'shop', 'product', 'cart' or 'checkout' for the page being viewed; '' when it is no store page. */
    public static function pageType(): string
    {
        $type = self::hasFluentCart() ? self::fluentCartPageType() : '';
        return $type === '' && self::hasWooCommerce() ? self::wooCommercePageType() : $type;
    }

    /** Products are the fluent-products post type; the other pages are chosen in FluentCart's store settings. */
    private static function fluentCartPageType(): string
    {
        if (is_singular('fluent-products')) {
            return 'product';
        }
        if (is_post_type_archive('fluent-products') || is_tax(get_object_taxonomies('fluent-products'))) {
            return 'shop';
        }
        if (is_page() && class_exists('\FluentCart\Api\StoreSettings')) {
            $store = new \FluentCart\Api\StoreSettings();
            $page  = (int) get_queried_object_id();
            foreach (['shop', 'cart', 'checkout'] as $type) {
                if ($page === (int) $store->get($type . '_page_id')) {
                    return $type;
                }
            }
        }
        return '';
    }

    /** The order received page counts as no store page, as FluentCart's receipt page does. */
    private static function wooCommercePageType(): string
    {
        if (is_product()) {
            return 'product';
        }
        if (is_shop() || is_product_taxonomy()) {
            return 'shop';
        }
        if (is_cart()) {
            return 'cart';
        }
        return is_checkout() && !is_order_received_page() ? 'checkout' : '';
    }
}
