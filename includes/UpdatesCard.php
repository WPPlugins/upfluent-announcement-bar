<?php
/**
 * "Get updates" card in the right-hand column of this plugin's own screen,
 * under the offer (PromoCard, which also loads the column's styles). It is a
 * plain link to the sign-up page on upfluent.io: the plugin sends nothing and
 * stores nothing. The link carries UTM parameters naming this plugin, so
 * upfluent.io can count sign-ups per plugin. Administrators only.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class UpdatesCard
{
    const URL    = 'https://upfluent.io/updates/';
    const SOURCE = 'upfluent-announcement-bar';

    /** The sign-up link with this plugin's tracking parameters. */
    public static function url(): string
    {
        return add_query_arg([
            'utm_source'   => self::SOURCE,
            'utm_medium'   => 'plugin',
            'utm_campaign' => 'plugin-updates',
            'utm_content'  => 'admin-card',
        ], self::URL);
    }

    public static function html(): string
    {
        if (!current_user_can('manage_options')) {
            return '';
        }

        return '<section class="upfluent-ab-card upfluent-ab-updates"><div class="upfluent-ab-icon" aria-hidden="true">'
            . '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>'
            . '</div>'
            . '<h2>' . esc_html__('New free plugins, in your inbox', 'upfluent-announcement-bar') . '</h2>'
            . '<p>' . esc_html__('We make free WordPress plugins. Get one short email when a new plugin or a big update ships.', 'upfluent-announcement-bar') . '</p>'
            . '<a class="upfluent-ab-btn" href="' . esc_url(self::url()) . '" target="_blank" rel="noopener">' . esc_html__('Get updates', 'upfluent-announcement-bar') . '</a>'
            . '<p class="upfluent-ab-note">' . esc_html__('Opens upfluent.io. Unsubscribe any time.', 'upfluent-announcement-bar') . '</p>'
            . '</section>';
    }
}
