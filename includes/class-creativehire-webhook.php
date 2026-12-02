<?php
defined('ABSPATH') || exit;

class CreativeHire_Webhook {

    public static function init() {
        add_action('rest_api_init', [__CLASS__, 'register_routes']);
    }

    public static function register_routes() {
        register_rest_route('creativehire/v1', '/webhook', [
            'methods'             => 'POST',
            'callback'            => [__CLASS__, 'handle_webhook'],
            'permission_callback' => [__CLASS__, 'verify_api_key'],
        ]);
    }

    public static function verify_api_key($request) {
        $incoming_key = $request->get_header('X-Api-Key');
        $stored_key   = CreativeHire_Settings::get_api_key();

        if (empty($stored_key) || empty($incoming_key)) {
            return new WP_Error('unauthorized', __('Missing API key', 'mellowhire'), ['status' => 401]);
        }

        if (!hash_equals($stored_key, $incoming_key)) {
            return new WP_Error('forbidden', __('Invalid API key', 'mellowhire'), ['status' => 403]);
        }

        return true;
    }

    public static function handle_webhook($request) {
        $body = $request->get_json_params();
        $job  = $body['job'] ?? null;

        if (!CreativeHire_Sync::valid_job($job)) {
            return new WP_REST_Response(['error' => __('Invalid job data.', 'mellowhire')], 400);
        }

        if (!CreativeHire_Sync::sync_single_job($job)) {
            return new WP_REST_Response(['error' => __('Sync failed.', 'mellowhire')], 500);
        }

        return new WP_REST_Response(['success' => true], 200);
    }
}
