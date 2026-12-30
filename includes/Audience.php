<?php
/**
 * Decides who gets an announcement, in two halves, so cached pages stay correct
 * and nothing meant for some visitors is printed for all of them.
 *
 * Here, while the page is built: the page itself, logged in or not, already over.
 * In the browser (assets/pick.js), from clientRules(): the clock, new or
 * returning, device, campaign link, closed before, a visitor's own timer.
 *
 * An announcement that has not started, or that is for some FluentCRM contacts,
 * is never printed. The page only holds an empty place for it, and the browser
 * asks for the content (Visitor), where allowed() checks again.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class Audience
{
    /** @var array[]|null */
    private static $candidates = null;

    /**
     * The announcements this page may show, first one first.
     *
     * @return array[] Each: ['bar' => array, 'ask' => bool (print only its place), 'rules' => array for pick.js]
     */
    public static function candidates(): array
    {
        if (self::$candidates !== null) {
            return self::$candidates;
        }
        self::$candidates = [];
        $now              = time();
        foreach (Settings::bars() as $bar) {
            if (!self::isLive($bar, $now) || !self::fitsPage($bar) || !self::fitsLogin($bar)) {
                continue;
            }
            if (self::needsCrm($bar) && !self::hasCrm()) {
                continue;
            }
            $ask                = self::needsCrm($bar) || Settings::timestamp($bar['start']) > $now;
            $rules              = self::clientRules($bar);
            self::$candidates[] = ['bar' => $bar, 'ask' => $ask, 'rules' => $rules];
            if (!$ask && !$rules) {
                break; // Always shows, so nothing after it can.
            }
        }
        return self::$candidates;
    }

    /** Switched on, has something to say and is not over. */
    public static function isLive(array $bar, int $now): bool
    {
        $end = self::endsAt($bar);
        return $bar['enabled'] && Bar::hasContent($bar) && (!$end || $end > $now);
    }

    /** Whether the visitor making this request may be sent the announcement's content. */
    public static function allowed(array $bar, int $now): bool
    {
        return self::isLive($bar, $now)
            && Settings::timestamp($bar['start']) <= $now
            && self::fitsLogin($bar)
            && self::fitsContact($bar);
    }

    /** When it stops showing: its end, or its countdown when nothing is said after that. 0 = never. */
    public static function endsAt(array $bar): int
    {
        $ends = [Settings::timestamp($bar['end'])];
        if ($bar['countdown']['type'] === 'date' && $bar['countdown']['done'] === '') {
            $ends[] = Settings::timestamp($bar['countdown']['at']);
        }
        $ends = array_filter($ends);
        return $ends ? min($ends) : 0;
    }

    /** What pick.js has to check; [] when there is nothing to check. */
    public static function clientRules(array $bar): array
    {
        $rules = array_filter([
            'start'    => Settings::timestamp($bar['start']),
            'end'      => self::endsAt($bar),
            'visit'    => $bar['who']['visit'] === 'any' ? '' : $bar['who']['visit'],
            'device'   => $bar['who']['device'] === 'any' ? '' : $bar['who']['device'],
            'campaign' => $bar['who']['campaign'],
            'closed'   => $bar['dismiss'] ? Bar::key($bar) : '',
            'shipping' => Bar::isOnlyShipping($bar), // may turn out to have nothing to say
            'timer'    => $bar['countdown']['type'] === 'visitor' && $bar['countdown']['done'] === '' ? Bar::timerKey($bar) : '',
        ]);
        if (isset($rules['start']) && $rules['start'] <= time()) {
            unset($rules['start']);
        }
        return $rules;
    }

    /** Whether any announcement needs to know how this visitor arrived, so every page has to note it. */
    public static function followsVisits(): bool
    {
        foreach (Settings::bars() as $bar) {
            if (self::isLive($bar, time()) && ($bar['who']['visit'] !== 'any' || $bar['who']['campaign'] !== '')) {
                return true;
            }
        }
        return false;
    }

    public static function fitsPage(array $bar): bool
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared with saved addresses, never stored or printed
        $here = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '/';
        if (self::isListed($here, $bar['except'])) {
            return false;
        }
        return $bar['place'] === 'only' ? self::isListed($here, $bar['pages']) : !empty($bar['show'][Bar::pageType()]);
    }

    /** Whether an address (path and query) is one of these: full addresses or paths, * for anything. */
    public static function isListed(string $here, array $addresses): bool
    {
        [$path, $query] = self::split($here);
        $home           = untrailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
        foreach ($addresses as $address) {
            [$wantedPath, $wantedQuery] = self::split($address);
            // A path may be typed as seen from the site's own home page (/sale/ on example.com/blog).
            $paths = [$wantedPath, untrailingslashit(Settings::lower($home) . $wantedPath)];
            foreach ($paths as $wanted) {
                $pattern = '#^' . str_replace('\*', '.*', preg_quote($wanted, '#')) . '$#u';
                if (preg_match($pattern, $path) && !array_diff_assoc($wantedQuery, $query)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @return array{0: string, 1: string[]} Lower-case path without the last slash, and the query's values. */
    private static function split(string $address): array
    {
        $address = preg_replace('#^https?://[^/?]*#i', '', $address);
        [$path, $queryString] = array_pad(explode('?', explode('#', $address)[0], 2), 2, '');
        parse_str($queryString, $query);
        return [untrailingslashit(Settings::lower('/' . ltrim(rawurldecode($path), '/'))), array_filter($query, 'is_string')];
    }

    private static function fitsLogin(array $bar): bool
    {
        return $bar['who']['login'] === 'any' || ($bar['who']['login'] === 'in') === is_user_logged_in();
    }

    public static function hasCrm(): bool
    {
        return function_exists('FluentCrmApi');
    }

    private static function needsCrm(array $bar): bool
    {
        return $bar['who']['crm'] !== 'any';
    }

    /**
     * FluentCRM knows a visitor who is logged in, or who came from a link in one
     * of its emails (its own cookie). Anyone else is no contact: has none of the tags.
     * "has" without a tag or list chosen fits nobody, never everybody.
     */
    private static function fitsContact(array $bar): bool
    {
        if (!self::needsCrm($bar)) {
            return true;
        }
        if (!self::hasCrm()) {
            return false;
        }
        $contact = \FluentCrmApi('contacts')->getCurrentContact(true, true);
        $has     = $contact && ($contact->hasAnyTagId($bar['who']['tags']) || $contact->hasAnyListId($bar['who']['lists']));
        return $has === ($bar['who']['crm'] === 'has');
    }

    /** FluentCRM's tags and lists for the settings screen. @return array{tags: array[], lists: array[]} */
    public static function crmChoices(): array
    {
        $out = ['tags' => [], 'lists' => []];
        if (self::hasCrm()) {
            foreach (array_keys($out) as $group) {
                foreach (\FluentCrmApi($group)->getInstance()->orderBy('title', 'ASC')->get() as $row) {
                    $out[$group][] = ['id' => (int) $row->id, 'title' => (string) $row->title];
                }
            }
        }
        return $out;
    }
}
