<?php
defined( 'ABSPATH' ) || exit;

class CreativeHire_Sync {
    const CRON_HOOK = 'creativehire_sync_cron';

    public static function init() {
        add_action( self::CRON_HOOK, [ __CLASS__, 'sync_jobs' ] );
        add_filter( 'cron_schedules', [ __CLASS__, 'add_cron_schedules' ] );
        add_action( 'init', [ __CLASS__, 'schedule_cron' ] );

        foreach ( [ CreativeHire_Settings::OPTION_INTERVAL, CreativeHire_Settings::OPTION_API_URL, CreativeHire_Settings::OPTION_API_KEY ] as $option ) {
            add_action( 'add_option_' . $option, [ __CLASS__, 'schedule_cron' ] );
            add_action( 'update_option_' . $option, [ __CLASS__, 'schedule_cron' ] );
        }
    }

    public static function add_cron_schedules( $schedules ) {
        return $schedules + [
            'five_minutes'    => [ 'interval' => 300, 'display' => __( 'Every 5 minutes', 'mellowhire' ) ],
            'fifteen_minutes' => [ 'interval' => 900, 'display' => __( 'Every 15 minutes', 'mellowhire' ) ],
            'thirty_minutes'  => [ 'interval' => 1800, 'display' => __( 'Every 30 minutes', 'mellowhire' ) ],
        ];
    }

    public static function schedule_cron() {
        $scheduled = wp_get_schedule( self::CRON_HOOK );
        if ( ! CreativeHire_Settings::is_connected() ) {
            if ( $scheduled ) {
                self::unschedule_cron();
            }
            return;
        }

        $interval = CreativeHire_Settings::get_interval();
        if ( $scheduled !== $interval ) {
            self::unschedule_cron();
            wp_schedule_event( time(), $interval, self::CRON_HOOK );
        }
    }

    public static function unschedule_cron() {
        wp_clear_scheduled_hook( self::CRON_HOOK );
    }

    public static function api_request( $action, $params = [], $timeout = 30 ) {
        if ( ! CreativeHire_Settings::is_connected() ) {
            return new WP_Error( 'missing_config', __( 'The mellowhire API URL or key is missing.', 'mellowhire' ) );
        }

        $url = add_query_arg( [ 'action' => $action ] + $params, CreativeHire_Settings::get_api_url() );
        $response = wp_safe_remote_get( $url, [
            'headers'     => [ 'X-Api-Key' => CreativeHire_Settings::get_api_key() ],
            'timeout'     => $timeout,
            'redirection' => 0,
        ] );
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );
        $raw_body = wp_remote_retrieve_body( $response );
        $body = json_decode( $raw_body, true );
        if ( 200 !== $code || ! is_array( $body ) ) {
            return new WP_Error( 'api_error', __( 'mellowhire returned an invalid response.', 'mellowhire' ) );
        }

        // JSON objects, including an empty object, are never a jobs snapshot.
        if ( 'list_jobs' === $action && ! is_array( json_decode( $raw_body )->jobs ?? null ) ) {
            return new WP_Error( 'invalid_jobs', __( 'mellowhire returned an invalid jobs list.', 'mellowhire' ) );
        }

        return $body;
    }

    public static function sync_jobs() {
        return self::with_sync_lock( [ __CLASS__, 'sync_jobs_locked' ] );
    }

    private static function sync_jobs_locked() {
        $result = self::api_request( 'list_jobs', [ 'video_interview' => '2', 'site_url' => home_url() ] );
        if ( is_wp_error( $result ) ) {
            return false;
        }

        $remote_ids = [];
        foreach ( $result['jobs'] as $job ) {
            if ( ! self::valid_job( $job ) || isset( $remote_ids[ $job['id'] ] ) ) {
                return false;
            }
            $remote_ids[ $job['id'] ] = true;
        }

        foreach ( $result['jobs'] as $job ) {
            if ( ! self::upsert_job( $job ) ) {
                return false;
            }
        }

        self::trash_removed_jobs( $remote_ids );
        self::register_links();
        update_option( 'creativehire_last_sync', current_time( 'mysql' ) );
        return true;
    }

    public static function valid_job( $job ) {
        return is_array( $job )
            && is_string( $job['id'] ?? null ) && '' !== $job['id']
            && $job['id'] === sanitize_text_field( $job['id'] )
            && in_array( $job['status'] ?? null, [ 'published', 'draft', 'closed', 'archived' ], true )
            && ( ! isset( $job['form_schema'] ) || is_array( $job['form_schema'] ) );
    }

    public static function sync_single_job( $job ) {
        if ( ! self::valid_job( $job ) ) {
            return false;
        }

        return self::with_sync_lock( static function () use ( $job ) {
            if ( ! self::upsert_job( $job ) ) {
                return false;
            }
            self::register_links();
            return true;
        } );
    }

    private static function with_sync_lock( $callback ) {
        global $wpdb;

        // Serialize cron, manual sync and webhooks per site on the database connection.
        $key = 'mellowhire_sync_' . md5( DB_NAME . ':' . $wpdb->options );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- MySQL advisory locks are connection-scoped and must not be cached.
        if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $key ) ) ) {
            return false;
        }

        try {
            return call_user_func( $callback );
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the advisory lock on this connection.
            $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $key ) );
        }
    }

    public static function register_links() {
        if ( ! CreativeHire_Settings::is_connected() ) {
            return;
        }

        $posts = get_posts( [
            'post_type'   => CreativeHire_CPT::POST_TYPE,
            'post_status' => 'publish',
            'numberposts' => -1,
        ] );
        $links = [];
        foreach ( $posts as $post ) {
            $job_id = get_post_meta( $post->ID, '_creativehire_job_id', true );
            if ( $job_id ) {
                $links[] = [ 'job_id' => $job_id, 'url' => get_permalink( $post->ID ) ];
            }
        }
        if ( ! $links ) {
            return;
        }

        wp_safe_remote_post( add_query_arg( 'action', 'register_links', CreativeHire_Settings::get_api_url() ), [
            'headers'     => [
                'Content-Type' => 'application/json',
                'X-Api-Key'    => CreativeHire_Settings::get_api_key(),
            ],
            'body'        => wp_json_encode( [ 'action' => 'register_links', 'site_url' => home_url(), 'links' => $links ] ),
            'timeout'     => 15,
            'redirection' => 0,
        ] );
    }

    private static function upsert_job( $job ) {
        $existing = self::find_post_by_job_id( $job['id'] );
        $status = $job['status'];
        $publishing = 'published' === $status;
        if ( ! $publishing && ( ! $existing || 'trash' === $existing->post_status ) ) {
            return true;
        }

        $post_data = [
            'post_title'   => sanitize_text_field( $job['title'] ?? '' ),
            'post_content' => wp_kses_post( $job['description'] ?? '' ),
            'post_type'    => CreativeHire_CPT::POST_TYPE,
            'post_status'  => $publishing ? 'publish' : 'draft',
        ];
        if ( ! empty( $job['slug'] ) ) {
            $post_data['post_name'] = sanitize_title( $job['slug'] );
        }

        if ( $existing ) {
            if ( 'trash' === $existing->post_status && ! wp_untrash_post( $existing->ID ) ) {
                return false;
            }
            $post_data['ID'] = $existing->ID;
            $post_id = wp_update_post( wp_slash( $post_data ), true );
        } else {
            $post_id = wp_insert_post( wp_slash( $post_data ), true );
        }
        if ( ! $post_id || is_wp_error( $post_id ) ) {
            return false;
        }

        update_post_meta( $post_id, '_creativehire_job_id', $job['id'] );
        update_post_meta( $post_id, '_creativehire_status', $status );
        update_post_meta( $post_id, '_creativehire_location', sanitize_text_field( $job['location'] ?? '' ) );
        update_post_meta( $post_id, '_creativehire_employment_type', sanitize_text_field( $job['employment_type'] ?? '' ) );
        update_post_meta( $post_id, '_creativehire_posting_type', sanitize_text_field( $job['posting_type'] ?? 'job' ) );
        update_post_meta( $post_id, '_creativehire_ai_scoring_notice', ( $job['ai_scoring_notice'] ?? false ) === true ? '1' : '0' );
        update_post_meta( $post_id, '_creativehire_form_schema', wp_slash( wp_json_encode( $job['form_schema'] ?? [], JSON_UNESCAPED_UNICODE ) ) );
        update_post_meta( $post_id, '_creativehire_last_synced', current_time( 'mysql' ) );
        return true;
    }

    private static function find_post_by_job_id( $job_id ) {
        $posts = get_posts( [
            'post_type'   => CreativeHire_CPT::POST_TYPE,
            'post_status' => [ 'publish', 'draft', 'pending', 'private', 'future', 'trash' ],
            // The stored ID is the persistent mapping from a job to its native post.
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'meta_key'    => '_creativehire_job_id',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            'meta_value'  => $job_id,
            'numberposts' => 1,
        ] );

        return $posts[0] ?? null;
    }

    private static function trash_removed_jobs( $remote_ids ) {
        $posts = get_posts( [
            'post_type'   => CreativeHire_CPT::POST_TYPE,
            'post_status' => [ 'publish', 'draft', 'pending' ],
            'numberposts' => -1,
        ] );

        foreach ( $posts as $post ) {
            $job_id = get_post_meta( $post->ID, '_creativehire_job_id', true );
            if ( $job_id && ! isset( $remote_ids[ $job_id ] ) ) {
                wp_trash_post( $post->ID );
            }
        }
    }
}
