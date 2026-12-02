<?php
defined('ABSPATH') || exit;

class CreativeHire_CPT {

    const POST_TYPE = 'creativehire';
    const JOBS_SLUG = 'mellowhire-jobs';

    public static function init() {
        add_action('init', [__CLASS__, 'register_post_type']);
        add_action('wp_loaded', [__CLASS__, 'refresh_rewrite_rules']);
        add_filter('post_type_archive_title', [__CLASS__, 'archive_title']);
        add_filter('get_the_archive_title', [__CLASS__, 'archive_title']);
        add_filter('wp_robots', [__CLASS__, 'archive_robots']);
        add_filter('wpseo_title', [__CLASS__, 'archive_title']);
        add_filter('wpseo_opengraph_title', [__CLASS__, 'archive_title']);
        add_filter('wpseo_robots_array', [__CLASS__, 'yoast_archive_robots']);
        add_filter('wpseo_sitemap_post_type_archive_link', [__CLASS__, 'yoast_sitemap_archive_link'], 10, 2);
        add_filter('wpseo_canonical', [__CLASS__, 'refresh_seo_job_url']);
        add_filter('wpseo_opengraph_url', [__CLASS__, 'refresh_seo_job_url']);
        add_filter('manage_' . self::POST_TYPE . '_posts_columns', [__CLASS__, 'add_columns']);
        add_action('manage_' . self::POST_TYPE . '_posts_custom_column', [__CLASS__, 'render_column'], 10, 2);
        add_filter('single_template', [__CLASS__, 'load_template']);
    }

    public static function register_post_type() {
        $labels = [
            'name'               => __( 'mellowhire Jobs', 'mellowhire' ),
            'singular_name'      => __( 'mellowhire job', 'mellowhire' ),
            'add_new_item'       => __( 'Add job', 'mellowhire' ),
            'edit_item'          => __( 'Edit job', 'mellowhire' ),
            'new_item'           => __( 'New job', 'mellowhire' ),
            'view_item'          => __( 'View job', 'mellowhire' ),
            'search_items'       => __( 'Search jobs', 'mellowhire' ),
            'not_found'          => __( 'No jobs found', 'mellowhire' ),
            'not_found_in_trash' => __( 'No jobs in trash', 'mellowhire' ),
            'all_items'          => __( 'All jobs', 'mellowhire' ),
            'menu_name'          => 'mellowhire',
        ];

        register_post_type(self::POST_TYPE, [
            'labels'             => $labels,
            'public'             => true,
            'publicly_queryable' => true,
            'has_archive'        => true,
            'show_in_rest'       => true,
            'rest_base'          => 'creativehire',
            'menu_icon'          => CREATIVEHIRE_PLUGIN_URL . 'assets/mellowhire-mark.svg',
            'supports'           => ['title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'author', 'revisions'],
            'taxonomies'         => ['category', 'post_tag'],
            'rewrite'            => ['slug' => self::JOBS_SLUG],
            'capabilities'       => [
                'create_posts' => 'do_not_allow',
            ],
            'map_meta_cap'       => true,
        ]);
    }

    public static function refresh_rewrite_rules($hard = false) {
        if ($hard || self::JOBS_SLUG !== get_option('mellowhire_jobs_slug')) {
            flush_rewrite_rules($hard);
            update_option('mellowhire_jobs_slug', self::JOBS_SLUG);
        }
    }

    public static function archive_title($title) {
        return is_post_type_archive(self::POST_TYPE) ? __( 'Career opportunities', 'mellowhire' ) : $title;
    }

    public static function archive_robots($robots) {
        if (is_post_type_archive(self::POST_TYPE)) {
            unset($robots['index']);
            $robots['noindex'] = true;
        }

        return $robots;
    }

    public static function yoast_archive_robots($robots) {
        if (is_post_type_archive(self::POST_TYPE)) {
            $robots['index'] = 'noindex';
        }

        return $robots;
    }

    public static function yoast_sitemap_archive_link($url, $post_type) {
        return self::POST_TYPE === $post_type ? false : $url;
    }

    public static function refresh_seo_job_url($url) {
        if (!is_string($url) || (!is_post_type_archive(self::POST_TYPE) && !is_singular(self::POST_TYPE))) {
            return $url;
        }

        $archive = get_post_type_archive_link(self::POST_TYPE);
        $archive_path = untrailingslashit((string) wp_parse_url($archive, PHP_URL_PATH));
        $path = wp_parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || basename($archive_path) !== self::JOBS_SLUG
            || wp_parse_url($url, PHP_URL_HOST) !== wp_parse_url($archive, PHP_URL_HOST)) {
            return $url;
        }

        // Yoast may retain the indexable URL from before the permalink change.
        $previous = rtrim(dirname($archive_path), '/') . '/creativehire-jobs';
        if ($path !== $previous && strpos($path, $previous . '/') !== 0) {
            return $url;
        }

        $updated_path = $archive_path . substr($path, strlen($previous));
        return substr_replace($url, $updated_path, strpos($url, $path), strlen($path));
    }

    public static function add_columns($columns) {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'title') {
                $new['creativehire_posting_type'] = __( 'Type', 'mellowhire' );
                $new['creativehire_location'] = __( 'Location', 'mellowhire' );
                $new['creativehire_status'] = __( 'mellowhire status', 'mellowhire' );
                $new['creativehire_synced'] = __( 'Last synced', 'mellowhire' );
            }
        }
        return $new;
    }

    public static function render_column($column, $post_id) {
        switch ($column) {
            case 'creativehire_posting_type':
                $type = get_post_meta($post_id, '_creativehire_posting_type', true);
                $map = ['spontaneous' => __( 'Open application', 'mellowhire' ), 'job' => __( 'Job', 'mellowhire' )];
                echo esc_html($map[$type] ?? __( 'Job', 'mellowhire' ));
                break;
            case 'creativehire_location':
                echo esc_html(get_post_meta($post_id, '_creativehire_location', true) ?: '-');
                break;
            case 'creativehire_status':
                $status = get_post_meta($post_id, '_creativehire_status', true);
                $map = ['published' => __( 'Published', 'mellowhire' ), 'closed' => __( 'Closed', 'mellowhire' ), 'archived' => __( 'Archived', 'mellowhire' )];
                echo esc_html($map[$status] ?? ucfirst($status ?: '-'));
                break;
            case 'creativehire_synced':
                $synced = get_post_meta($post_id, '_creativehire_last_synced', true);
                echo $synced ? esc_html($synced) : '-';
                break;
        }
    }

    public static function load_template($template) {
        if (!is_singular(self::POST_TYPE)) {
            return $template;
        }

        $chosen = CreativeHire_Settings::get_template();

        if ($chosen === 'default') {
            return $template;
        }

        if ($chosen === 'plugin') {
            $plugin_template = CREATIVEHIRE_PLUGIN_DIR . 'templates/single-creativehire.php';
            if (file_exists($plugin_template)) {
                return $plugin_template;
            }
            return $template;
        }

        if (!is_string($chosen) || validate_file($chosen) !== 0) {
            return $template;
        }

        $theme_template = locate_template($chosen);
        if ($theme_template) {
            return $theme_template;
        }

        return $template;
    }
}
