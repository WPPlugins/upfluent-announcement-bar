<?php
/**
 * The plugin's announcements: a list in the order they are tried, each with its
 * content, look, schedule and rules for who sees it. Always read through bars()
 * and written through save(), so every field is sanitized in one place and the
 * bar can print it as is.
 *
 * Up to 0.2.0 there was one bar in the option upfluent_ab_settings. It is read
 * as the first announcement until the list is saved, and never changed or removed
 * (except by the uninstaller), so going back to an older version loses nothing.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class Settings
{
    const OPTION        = 'upfluent_ab_bars';
    const LEGACY_OPTION = 'upfluent_ab_settings';
    /** The id of the bar taken over from it. */
    const LEGACY_ID     = 'first';
    const MAX_BARS      = 20;
    const MAX_MESSAGES  = 10;
    const MAX_TEXT      = 200;
    const MAX_SHORT     = 60;
    const MAX_ADDRESSES = 50;
    const MAX_MINUTES   = 10080; // a week

    /** Scroll speed slider (1 slowest to 10 fastest), in pixels per second. The same pace for short and long bars. */
    const SPEED_LEVELS = [1 => 20, 2 => 30, 3 => 40, 4 => 55, 5 => 70, 6 => 90, 7 => 110, 8 => 135, 9 => 165, 10 => 200];
    /** Speeds saved before 0.1.3 were words; they map onto the slider at the same pace. */
    const LEGACY_SPEEDS = ['slow' => 3, 'normal' => 5, 'fast' => 7];
    const SIZES         = ['small', 'medium', 'large'];

    /** Page types the owner can switch the bar on or off for (Bar::pageType()). The store ones only occur with a store plugin (Store). */
    const PAGE_TYPES = ['home', 'shop', 'product', 'cart', 'checkout', 'post', 'other'];

    /** Fields that take one of a few words; the first is the default. */
    const PLACES     = ['types', 'only'];
    const LOGINS     = ['any', 'in', 'out'];
    const VISITS     = ['any', 'new', 'returning'];
    const DEVICES    = ['any', 'phone', 'desktop'];
    const CRM_MODES  = ['any', 'has', 'not'];
    const COUNTDOWNS = ['none', 'date', 'visitor'];

    /** @var array[]|null */
    private static $cache = null;

    /** A new announcement: off, no messages, for everyone on every page. */
    public static function defaults(): array
    {
        return [
            'id'            => '',
            // Only shown in the list on the settings screen.
            'name'          => '',
            // Off: this announcement is never printed.
            'enabled'       => false,
            // When it shows, "2026-11-27T09:00" in the site's timezone; '' = no limit.
            'start'         => '',
            'end'           => '',
            // Each: ['text' => string, 'url' => string ('' = no link), 'new_tab' => bool].
            'messages'      => [],
            'button'        => ['text' => '', 'url' => '', 'new_tab' => false, 'background' => '#ffffff', 'color' => '#1a1a1a'],
            'coupon'        => ['code' => '', 'label' => __('Use code', 'upfluent-announcement-bar')],
            // date: until "at" for everyone. visitor: "minutes" from the first time a visitor sees it.
            // done '' = the bar goes away when the time is up.
            'countdown'     => ['type' => 'none', 'at' => '', 'minutes' => 15, 'label' => __('Ends in', 'upfluent-announcement-bar'), 'done' => ''],
            // amount '' = read from the store's own shipping settings (Shipping).
            'shipping'      => [
                'enabled' => false,
                'amount'  => '',
                'intro'   => __('Free shipping on orders over {threshold}', 'upfluent-announcement-bar'),
                'short'   => __('You are {remaining} away from free shipping', 'upfluent-announcement-bar'),
                'done'    => __('Your order ships free!', 'upfluent-announcement-bar'),
            ],
            'look'          => [
                'background' => '#a8322a',
                'text'       => '#ffffff',
                'uppercase'  => true,
                'size'       => 'medium',
            ],
            // Slider level, a key of SPEED_LEVELS.
            'speed'         => 5,
            // Off: one message sits still and only several scroll. On: one message scrolls too.
            'always_scroll' => false,
            // On: a close button; the bar stays closed for that visitor until its content changes.
            'dismiss'       => false,
            // types: the page types in "show". only: the addresses in "pages". Never on "except".
            'place'         => 'types',
            'show'          => array_fill_keys(self::PAGE_TYPES, true),
            'pages'         => [],
            'except'        => [],
            // Every rule must fit (Audience).
            'who'           => ['login' => 'any', 'visit' => 'any', 'device' => 'any', 'campaign' => '', 'crm' => 'any', 'tags' => [], 'lists' => []],
        ];
    }

    /** @return array[] Every announcement, first one first. */
    public static function bars(): array
    {
        if (self::$cache === null) {
            $stored = get_option(self::OPTION, null);
            if (!is_array($stored)) {
                $legacy = get_option(self::LEGACY_OPTION, null);
                $stored = is_array($legacy) && !empty($legacy['messages'])
                    ? [['id' => self::LEGACY_ID, 'name' => __('My announcement', 'upfluent-announcement-bar')] + $legacy]
                    : [];
            }
            self::$cache = self::sanitizeAll($stored);
        }
        return self::$cache;
    }

    /** Sanitizes and stores the whole list; returns what was stored. */
    public static function save(array $bars): array
    {
        $clean = self::sanitizeAll($bars);
        update_option(self::OPTION, $clean, true);
        self::$cache = $clean;
        return $clean;
    }

    /** Pixels per second for a saved speed level. */
    public static function pxPerSecond(int $level): int
    {
        return self::SPEED_LEVELS[$level] ?? self::SPEED_LEVELS[5];
    }

    /** Unix time of a "2026-11-27T09:00" in the site's timezone; 0 for ''. */
    public static function timestamp(string $local): int
    {
        if ($local === '') {
            return 0;
        }
        $date = \DateTime::createFromFormat('Y-m-d\TH:i', $local, wp_timezone());
        return $date ? $date->setTime((int) $date->format('H'), (int) $date->format('i'))->getTimestamp() : 0;
    }

    public static function sanitizeAll(array $bars): array
    {
        $out = [];
        foreach (array_slice(array_values(array_filter($bars, 'is_array')), 0, self::MAX_BARS) as $bar) {
            $clean = self::sanitize($bar);
            while ($clean['id'] === '' || isset($out[$clean['id']])) {
                $clean['id'] = substr(md5(uniqid('', true)), 0, 8);
            }
            $out[$clean['id']] = $clean;
        }
        return array_values($out);
    }

    public static function sanitize(array $input): array
    {
        $out = self::defaults();

        $id         = is_string($input['id'] ?? null) ? $input['id'] : '';
        $out['id']  = preg_match('/^[a-z0-9]{4,16}$/', $id) ? $id : '';
        $out['name'] = self::text($input['name'] ?? '', self::MAX_SHORT);
        foreach (['enabled', 'always_scroll', 'dismiss'] as $flag) {
            $out[$flag] = !empty($input[$flag]);
        }
        $out['start'] = self::dateTime($input['start'] ?? '');
        $out['end']   = self::dateTime($input['end'] ?? '');

        foreach ((array) ($input['messages'] ?? []) as $message) {
            $text = is_array($message) ? self::text($message['text'] ?? '', self::MAX_TEXT) : '';
            if ($text === '') {
                continue;
            }
            $url = self::url($message['url'] ?? '');
            $out['messages'][] = ['text' => $text, 'url' => $url, 'new_tab' => $url !== '' && !empty($message['new_tab'])];
            if (count($out['messages']) >= self::MAX_MESSAGES) {
                break;
            }
        }

        $button = (array) ($input['button'] ?? []);
        $out['button']['text']    = self::text($button['text'] ?? '', self::MAX_SHORT);
        $out['button']['url']     = self::url($button['url'] ?? '');
        $out['button']['new_tab'] = !empty($button['new_tab']);
        self::colors($out['button'], $button, ['background', 'color']);

        $coupon = (array) ($input['coupon'] ?? []);
        $out['coupon']['code'] = self::text($coupon['code'] ?? '', self::MAX_SHORT);
        self::texts($out['coupon'], $coupon, ['label'], self::MAX_SHORT);

        $countdown = (array) ($input['countdown'] ?? []);
        self::choice($out['countdown'], 'type', $countdown, self::COUNTDOWNS);
        $out['countdown']['at'] = self::dateTime($countdown['at'] ?? '');
        if (is_numeric($countdown['minutes'] ?? null)) {
            $out['countdown']['minutes'] = min(self::MAX_MINUTES, max(1, (int) $countdown['minutes']));
        }
        self::texts($out['countdown'], $countdown, ['label', 'done'], self::MAX_SHORT);

        $shipping = (array) ($input['shipping'] ?? []);
        $amount   = str_replace(',', '.', self::text($shipping['amount'] ?? '', 12));
        $out['shipping']['enabled'] = !empty($shipping['enabled']);
        $out['shipping']['amount']  = is_numeric($amount) && (float) $amount > 0 ? (string) round((float) $amount, 2) : '';
        self::texts($out['shipping'], $shipping, ['intro', 'short', 'done'], self::MAX_TEXT);

        $look = (array) ($input['look'] ?? []);
        self::colors($out['look'], $look, ['background', 'text']);
        if (array_key_exists('uppercase', $look)) {
            $out['look']['uppercase'] = !empty($look['uppercase']);
        }
        if (in_array($look['size'] ?? '', self::SIZES, true)) {
            $out['look']['size'] = $look['size'];
        }

        $speed = $input['speed'] ?? null;
        if (is_string($speed) && isset(self::LEGACY_SPEEDS[$speed])) {
            $out['speed'] = self::LEGACY_SPEEDS[$speed];
        } elseif (is_numeric($speed) && isset(self::SPEED_LEVELS[(int) $speed]) && (float) $speed === (float) (int) $speed) {
            $out['speed'] = (int) $speed;
        }

        self::choice($out, 'place', $input, self::PLACES);
        $show = (array) ($input['show'] ?? []);
        foreach (self::PAGE_TYPES as $type) {
            if (array_key_exists($type, $show)) {
                $out['show'][$type] = !empty($show[$type]);
            }
        }
        $out['pages']  = self::addresses($input['pages'] ?? []);
        $out['except'] = self::addresses($input['except'] ?? []);

        $who = (array) ($input['who'] ?? []);
        self::choice($out['who'], 'login', $who, self::LOGINS);
        self::choice($out['who'], 'visit', $who, self::VISITS);
        self::choice($out['who'], 'device', $who, self::DEVICES);
        self::choice($out['who'], 'crm', $who, self::CRM_MODES);
        $out['who']['campaign'] = self::lower(self::text($who['campaign'] ?? '', self::MAX_SHORT));
        foreach (['tags', 'lists'] as $group) {
            $out['who'][$group] = array_values(array_unique(array_filter(array_map('absint', (array) ($who[$group] ?? [])))));
        }

        return $out;
    }

    /** Lower case; WordPress has no stand-in for mb_strtolower() on hosts without mbstring. */
    public static function lower(string $text): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
    }

    private static function text($value, int $max): string
    {
        return is_scalar($value) ? mb_substr(trim(sanitize_text_field((string) $value)), 0, $max) : '';
    }

    private static function url($value): string
    {
        return is_string($value) ? esc_url_raw(trim($value), ['http', 'https']) : '';
    }

    private static function dateTime($value): string
    {
        $date = is_string($value) ? \DateTime::createFromFormat('Y-m-d\TH:i', $value) : false;
        return $date && $date->format('Y-m-d\TH:i') === $value ? $value : '';
    }

    private static function texts(array &$out, array $input, array $keys, int $max): void
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $input)) {
                $out[$key] = self::text($input[$key], $max);
            }
        }
    }

    private static function colors(array &$out, array $input, array $keys): void
    {
        foreach ($keys as $key) {
            $color = sanitize_hex_color(is_string($input[$key] ?? null) ? $input[$key] : '');
            if ($color) {
                $out[$key] = $color;
            }
        }
    }

    private static function choice(array &$out, string $key, array $input, array $allowed): void
    {
        if (in_array($input[$key] ?? null, $allowed, true)) {
            $out[$key] = $input[$key];
        }
    }

    /** One page address per entry (or per line); not sanitize_text_field(), which would drop %-encoded letters. */
    private static function addresses($value): array
    {
        $lines = is_string($value) ? preg_split('/\R/', $value) : (array) $value;
        $out   = [];
        foreach ($lines as $line) {
            $line = is_string($line) ? mb_substr(trim(wp_strip_all_tags($line)), 0, 300) : '';
            if ($line !== '' && !preg_match('/\s/', $line)) {
                $out[] = $line;
            }
        }
        return array_slice(array_values(array_unique($out)), 0, self::MAX_ADDRESSES);
    }
}
