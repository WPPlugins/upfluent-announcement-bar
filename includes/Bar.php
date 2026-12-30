<?php
/**
 * The bar on the site, printed right after <body>. One announcement shows at a
 * time: the first in the list that fits the page and the visitor. The markup is
 * the same for every visitor, so cached pages stay correct; when a choice depends
 * on the visitor, assets/pick.js makes it before the page paints (Audience).
 *
 * One message sits still. Several messages (or one, with "always scroll") move
 * across the screen: bar.js repeats the list until it fills the width and CSS
 * animates it. The countdown, coupon and button stay still beside them.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class Bar
{
    const HANDLE = 'upfluent-ab-bar';

    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueueAssets']);
        // Before other top-of-page bars, so announcements sit at the very top.
        add_action('wp_body_open', [$this, 'printBar'], 5);
    }

    public function enqueueAssets(): void
    {
        if (!Audience::candidates()) {
            return;
        }
        wp_enqueue_style(self::HANDLE, UPFLUENT_AB_URL . 'assets/bar' . UPFLUENT_AB_MIN . '.css', [], UPFLUENT_AB_VERSION);
        wp_enqueue_script(self::HANDLE, UPFLUENT_AB_URL . 'assets/bar' . UPFLUENT_AB_MIN . '.js', [], UPFLUENT_AB_VERSION, ['in_footer' => true, 'strategy' => 'defer']);
    }

    public function printBar(): void
    {
        $candidates = Audience::candidates();
        $choose     = false;
        foreach ($candidates as $candidate) {
            $rules = $candidate['ask'] || $candidate['rules'] ? wp_json_encode((object) $candidate['rules'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : '';
            if ($candidate['ask']) {
                echo '<template data-upfluent-ab-rules="' . esc_attr($rules) . '" data-id="' . esc_attr($candidate['bar']['id']) . '"></template>';
            } else {
                echo self::html($candidate['bar'], $rules, $choose || $rules !== ''); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped in html()
            }
            $choose = $choose || $rules !== '';
        }
        if (!$choose && !Audience::followsVisits()) {
            return;
        }
        // Inline and right here, so the right announcement is chosen before the page paints.
        $config = [
            'url'  => admin_url('admin-ajax.php'),
            // Answers kept in the visitor's tab are dropped when the announcements or the visitor change.
            'seal' => substr(wp_hash(wp_json_encode(Settings::bars()) . '|' . get_current_user_id()), 0, 12),
        ];
        wp_print_inline_script_tag(
            'window.upfluentAbPick=' . wp_json_encode($config) . ';'
            . file_get_contents(UPFLUENT_AB_DIR . 'assets/pick' . UPFLUENT_AB_MIN . '.js')
        );
    }

    /** Whether an announcement has anything to show. */
    public static function hasContent(array $bar): bool
    {
        return $bar['messages'] || $bar['coupon']['code'] !== '' || self::hasButton($bar) || self::hasShipping($bar);
    }

    /** Only free shipping progress: there is nothing to show until the store has an amount for this visitor's cart. */
    public static function isOnlyShipping(array $bar): bool
    {
        return self::hasShipping($bar) && !$bar['messages'] && $bar['coupon']['code'] === '' && !self::hasButton($bar) && self::countdown($bar) === '';
    }

    private static function hasButton(array $bar): bool
    {
        return $bar['button']['text'] !== '' && $bar['button']['url'] !== '';
    }

    private static function hasShipping(array $bar): bool
    {
        return $bar['shipping']['enabled'] && Store::isActive();
    }

    /**
     * The bar's markup; '' when there is nothing to show.
     *
     * @param string $rules   JSON for pick.js, '' for a bar everyone gets.
     * @param bool   $hidden  Printed hidden, for pick.js to show.
     * @param bool   $preview On the settings screen: example shipping amounts.
     */
    public static function html(array $bar, string $rules = '', bool $hidden = false, bool $preview = false): string
    {
        if (!self::hasContent($bar)) {
            return '';
        }
        $items = '';
        // Whether there is a message to read before the shipping message arrives.
        $silent = false;
        if (self::hasShipping($bar)) {
            $sample  = $preview ? Shipping::sample($bar['shipping']) : ['state' => 'hidden'];
            $empty   = $sample['state'] === 'hidden';
            $silent  = $empty && !$bar['messages'];
            $items  .= '<li class="upfluent-ab-item" data-shipping' . ($empty ? ' hidden' : '') . '><span>' . esc_html($sample['text'] ?? '') . '</span></li>';
        }
        foreach ($bar['messages'] as $message) {
            $items .= '<li class="upfluent-ab-item">'
                . ($message['url'] !== '' ? self::link($message, esc_html($message['text'])) : '<span>' . esc_html($message['text']) . '</span>')
                . '</li>';
        }
        $extras  = self::countdown($bar) . self::coupon($bar) . self::button($bar);
        $look    = $bar['look'];
        $classes = 'upfluent-ab upfluent-ab--' . $look['size'] . ($look['uppercase'] ? ' upfluent-ab--upper' : '')
            . ($bar['dismiss'] ? ' upfluent-ab--closable' : '') . ($extras !== '' ? ' upfluent-ab--extras' : '')
            . ($silent && self::isOnlyShipping($bar) ? ' upfluent-ab--waiting' : '') . ($preview && self::hasShipping($bar) ? ' has-progress' : '');

        return '<div class="' . esc_attr($classes) . '" role="region"'
            . ' aria-label="' . esc_attr__('Announcements', 'upfluent-announcement-bar') . '"'
            . ' data-upfluent-ab="' . esc_attr($bar['always_scroll'] ? 'always' : 'auto') . '"'
            . ' data-id="' . esc_attr($bar['id']) . '"'
            . ' data-speed="' . esc_attr((string) Settings::pxPerSecond($bar['speed'])) . '"'
            . ' data-key="' . esc_attr(self::key($bar)) . '"'
            . ($rules !== '' ? ' data-upfluent-ab-rules="' . esc_attr($rules) . '"' : '')
            . (self::hasShipping($bar) && !$preview ? ' data-shipping-url="' . esc_url(admin_url('admin-ajax.php')) . '"' : '')
            . ' style="' . esc_attr('--upfluent-ab-background:' . $look['background'] . ';--upfluent-ab-text:' . $look['text']) . '"'
            . ($hidden ? ' hidden' : '') . '>'
            . ($items !== '' ? '<div class="upfluent-ab-view"' . ($silent ? ' hidden' : '') . '><div class="upfluent-ab-track"><ul class="upfluent-ab-group">' . $items . '</ul></div></div>' : '')
            . ($extras !== '' ? '<div class="upfluent-ab-extras">' . $extras . '</div>' : '')
            . ($bar['dismiss']
                ? '<button type="button" class="upfluent-ab-dismiss" aria-label="' . esc_attr__('Close announcements', 'upfluent-announcement-bar') . '">&times;</button>'
                : '')
            . (self::hasShipping($bar)
                ? '<div class="upfluent-ab-progress" aria-hidden="true"><i style="width:' . ($preview ? (int) ($sample['progress'] ?? 0) : 0) . '%"></i></div>'
                : '')
            . '</div>';
    }

    /** @param string $inner Escaped HTML. */
    private static function link(array $link, string $inner, string $attributes = ''): string
    {
        return '<a' . $attributes . ' href="' . esc_url($link['url']) . '"' . ($link['new_tab'] ? ' target="_blank" rel="noopener"' : '') . '>' . $inner . '</a>';
    }

    /** The digits are filled in by bar.js: the time left differs per visitor and per second. */
    private static function countdown(array $bar): string
    {
        $countdown = $bar['countdown'];
        $at        = $countdown['type'] === 'date' ? Settings::timestamp($countdown['at']) : 0;
        if ($countdown['type'] === 'none' || ($countdown['type'] === 'date' && !$at)) {
            return '';
        }
        return '<span class="upfluent-ab-countdown"'
            . ($at ? ' data-at="' . $at . '"' : ' data-timer="' . esc_attr(self::timerKey($bar)) . '" data-minutes="' . (int) $countdown['minutes'] . '"')
            . ' data-done="' . esc_attr($countdown['done']) . '"'
            /* translators: short for "days" in a countdown, as in 2d 04:12:09 */
            . ' data-days="' . esc_attr__('d', 'upfluent-announcement-bar') . '" hidden>'
            . ($countdown['label'] !== '' ? '<span class="upfluent-ab-before">' . esc_html($countdown['label']) . '</span> ' : '')
            . '<span class="upfluent-ab-time" role="timer"></span></span>';
    }

    private static function coupon(array $bar): string
    {
        $coupon = $bar['coupon'];
        if ($coupon['code'] === '') {
            return '';
        }
        /* translators: %s: a coupon code */
        $label = sprintf(__('Copy the code %s', 'upfluent-announcement-bar'), $coupon['code']);
        return '<span class="upfluent-ab-coupon">'
            . ($coupon['label'] !== '' ? '<span class="upfluent-ab-before">' . esc_html($coupon['label']) . '</span> ' : '')
            . '<button type="button" class="upfluent-ab-code" data-code="' . esc_attr($coupon['code']) . '"'
            . ' data-copied="' . esc_attr__('Copied!', 'upfluent-announcement-bar') . '"'
            . ' aria-label="' . esc_attr($label) . '">'
            . '<span>' . esc_html($coupon['code']) . '</span></button>'
            . '<span class="upfluent-ab-said" role="status"></span></span>';
    }

    private static function button(array $bar): string
    {
        $button = $bar['button'];
        return self::hasButton($bar) ? self::link($button, esc_html($button['text']),
            ' class="upfluent-ab-button" style="' . esc_attr('background:' . $button['background'] . ';color:' . $button['color']) . '"') : '';
    }

    /** Changes when what the bar says changes, so a closed bar comes back with new content. */
    public static function key(array $bar): string
    {
        $said  = (string) wp_json_encode($bar['messages']);
        $extra = array_filter([
            'id'        => $bar['id'] === Settings::LEGACY_ID ? '' : $bar['id'],
            'coupon'    => $bar['coupon']['code'],
            'button'    => self::hasButton($bar) ? $bar['button']['text'] . $bar['button']['url'] : '',
            'countdown' => $bar['countdown']['type'] === 'none' ? [] : $bar['countdown'],
            'shipping'  => $bar['shipping']['enabled'] ? $bar['shipping'] : [],
        ]);
        // The bar of 0.2.0 keeps its key, so visitors who closed it don't see it again after the update.
        // The others are salted: the key is in the page even when the coupon is not.
        return substr($extra ? wp_hash($said . wp_json_encode($extra)) : md5($said), 0, 12);
    }

    /** Names a visitor's own countdown; a new length starts a new one. */
    public static function timerKey(array $bar): string
    {
        return $bar['id'] . '-' . $bar['countdown']['minutes'];
    }

    /** Which of Settings::PAGE_TYPES the current page is. A front page is always "home". */
    public static function pageType(): string
    {
        if (is_front_page()) {
            return 'home';
        }
        $store = Store::pageType();
        if ($store !== '') {
            return $store;
        }
        if (is_home() || is_singular('post') || is_category() || is_tag()) {
            return 'post';
        }
        return 'other';
    }
}
