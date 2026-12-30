<?php
/**
 * "Support the developer" card, last in the right-hand column of this plugin's
 * own screen (PromoCard prints the column and loads its styles). It is a plain
 * link to the donation page on upfluent.io: the plugin sends nothing, stores
 * nothing and takes no payment itself. The link carries UTM parameters naming
 * this plugin. Administrators only.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class SupportCard
{
    const URL    = 'https://upfluent.io/donate/';
    const SOURCE = 'upfluent-announcement-bar';

    /** The donation link with this plugin's tracking parameters. */
    public static function url(): string
    {
        return add_query_arg([
            'utm_source'   => self::SOURCE,
            'utm_medium'   => 'plugin',
            'utm_campaign' => 'donate',
            'utm_content'  => 'admin-card',
        ], self::URL);
    }

    public static function html(): string
    {
        if (!current_user_can('manage_options')) {
            return '';
        }

        return '<section class="upfluent-ab-card upfluent-ab-support"><div class="upfluent-ab-icon" aria-hidden="true">'
            . '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg>'
            . '</div>'
            . '<h2>' . esc_html__('Support the developer', 'upfluent-announcement-bar') . '</h2>'
            . '<p>' . esc_html__('This plugin is free, with every feature. If it saves you time, a donation of any amount helps us keep building it.', 'upfluent-announcement-bar') . '</p>'
            . '<a class="upfluent-ab-btn" href="' . esc_url(self::url()) . '" target="_blank" rel="noopener">' . esc_html__('Donate', 'upfluent-announcement-bar') . '</a>'
            . '<p class="upfluent-ab-note">' . esc_html__('Opens upfluent.io. Any amount, no account needed.', 'upfluent-announcement-bar') . '</p>'
            . '</section>';
    }
}
