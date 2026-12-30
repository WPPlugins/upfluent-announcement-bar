<?php
/**
 * REST routes for the settings screen, namespace upfluent-ab/v1.
 *
 *  GET  settings  every announcement (store/settings permission)
 *  POST settings  save the whole list; returns what was stored after sanitizing
 *  POST preview   the HTML of one unsaved announcement, so the preview is the real bar
 *
 * What the site itself asks for is in Visitor.
 */

namespace UpfluentAb;

defined('ABSPATH') || exit;

class Rest
{
    const NS = 'upfluent-ab/v1';

    public function register(): void
    {
        $admin = ['\\UpfluentAb\\Permissions', 'canManageSettings'];
        register_rest_route(self::NS, '/settings', [
            ['methods' => 'GET', 'callback' => [$this, 'getSettings'], 'permission_callback' => $admin],
            ['methods' => 'POST', 'callback' => [$this, 'saveSettings'], 'permission_callback' => $admin],
        ]);
        register_rest_route(self::NS, '/preview', [
            ['methods' => 'POST', 'callback' => [$this, 'preview'], 'permission_callback' => $admin],
        ]);
    }

    public function getSettings(): \WP_REST_Response
    {
        return new \WP_REST_Response(['bars' => Settings::bars()]);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public function saveSettings(\WP_REST_Request $request)
    {
        $input = $request->get_json_params();
        // A request without the list must not empty it.
        if (!is_array($input) || !is_array($input['bars'] ?? null)) {
            return new \WP_Error('upfluent_ab_no_bars', __('Nothing was saved: the list of announcements is missing.', 'upfluent-announcement-bar'), ['status' => 400]);
        }
        return new \WP_REST_Response(['bars' => Settings::save($input['bars'])]);
    }

    public function preview(\WP_REST_Request $request): \WP_REST_Response
    {
        $input = $request->get_json_params();
        return new \WP_REST_Response(['html' => Bar::html(Settings::sanitize(is_array($input) ? $input : []), '', false, true)]);
    }
}
