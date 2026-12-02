<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-creativehire-i18n.php';

class CreativeHire_Settings {
    const OPTION_API_URL  = 'creativehire_api_url';
    const OPTION_API_KEY  = 'creativehire_api_key';
    const OPTION_INTERVAL = 'creativehire_sync_interval';
    const OPTION_TEMPLATE = 'creativehire_template';

    public static function init() {
        add_action( 'admin_menu', [ __CLASS__, 'add_menu_page' ] );
        add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
        add_action( 'admin_post_creativehire_manual_sync', [ __CLASS__, 'handle_manual_sync' ] );
    }

    public static function add_menu_page() {
        add_options_page( 'mellowhire', 'mellowhire', 'manage_options', 'creativehire', [ __CLASS__, 'render_page' ] );
    }

    public static function enqueue_assets() {
        wp_enqueue_style( 'mellowhire-admin', CREATIVEHIRE_PLUGIN_URL . 'assets/css/mellowhire-admin.css', [], CREATIVEHIRE_VERSION );
    }

    public static function register_settings() {
        register_setting( 'creativehire_settings', self::OPTION_API_URL, [
            'type'              => 'string',
            'sanitize_callback' => [ __CLASS__, 'sanitize_api_url' ],
            'default'           => '',
        ] );
        register_setting( 'creativehire_settings', self::OPTION_API_KEY, [
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default'           => '',
        ] );
        register_setting( 'creativehire_settings', self::OPTION_INTERVAL, [
            'type'              => 'string',
            'sanitize_callback' => [ __CLASS__, 'sanitize_interval' ],
            'default'           => 'five_minutes',
        ] );
        register_setting( 'creativehire_settings', self::OPTION_TEMPLATE, [
            'type'              => 'string',
            'sanitize_callback' => [ __CLASS__, 'sanitize_template' ],
            'default'           => 'default',
        ] );
    }

    public static function get_api_url() {
        return get_option( self::OPTION_API_URL, '' );
    }

    public static function get_api_key() {
        return get_option( self::OPTION_API_KEY, '' );
    }

    public static function is_connected() {
        return self::get_api_url() && self::get_api_key();
    }

    public static function get_interval() {
        return self::sanitize_interval( get_option( self::OPTION_INTERVAL, 'five_minutes' ) );
    }

    public static function get_template() {
        return get_option( self::OPTION_TEMPLATE, 'default' );
    }

    public static function sanitize_api_url( $value ) {
        if ( '' === $value ) {
            return '';
        }

        $url = is_string( $value ) ? esc_url_raw( $value, [ 'http', 'https' ] ) : '';
        if ( ! $url || ! wp_http_validate_url( $url ) ) {
            add_settings_error( self::OPTION_API_URL, 'invalid_url', __( 'Enter a valid mellowhire API URL.', 'mellowhire' ) );
            return self::get_api_url();
        }

        return $url;
    }

    public static function sanitize_interval( $value ) {
        return in_array( $value, [ 'five_minutes', 'fifteen_minutes', 'thirty_minutes', 'hourly' ], true )
            ? $value : 'five_minutes';
    }

    public static function sanitize_template( $value ) {
        return is_string( $value ) && array_key_exists( $value, self::templates() ) ? $value : 'default';
    }

    private static function intervals() {
        return [
            'five_minutes'    => __( 'Every 5 minutes', 'mellowhire' ),
            'fifteen_minutes' => __( 'Every 15 minutes', 'mellowhire' ),
            'thirty_minutes'  => __( 'Every 30 minutes', 'mellowhire' ),
            'hourly'          => __( 'Hourly', 'mellowhire' ),
        ];
    }

    private static function templates() {
        return [
            'default' => __( 'Theme default', 'mellowhire' ),
            'plugin'  => __( 'mellowhire template', 'mellowhire' ),
        ] + wp_get_theme()->get_page_templates( null, 'page' );
    }

    private static function url( $args = [] ) {
        return add_query_arg( [ 'page' => 'creativehire' ] + $args, admin_url( 'options-general.php' ) );
    }

    public static function handle_manual_sync() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to sync jobs.', 'mellowhire' ) );
        }
        check_admin_referer( 'creativehire_manual_sync' );

        $result = CreativeHire_Sync::sync_jobs();
        wp_safe_redirect( self::url( [ 'synced' => $result ? '1' : '0' ] ) );
        exit;
    }

    public static function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // The query parameters only select a read-only tab or status message.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $tab = isset( $_GET['tab'] ) && 'help' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ? 'help' : 'connection';
        $synced = isset( $_GET['synced'] ) ? sanitize_key( wp_unslash( $_GET['synced'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $tabs = [
            'connection' => __( 'Connection', 'mellowhire' ),
            'help'       => __( 'Help', 'mellowhire' ),
        ];
        ?>
        <div class="wrap">
            <h1 class="mellowhire-settings__title">
                <img src="<?php echo esc_url( CREATIVEHIRE_PLUGIN_URL . 'assets/mellowhire-mark.svg' ); ?>" width="32" height="32" alt="" />
                mellowhire
            </h1>
            <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'mellowhire settings', 'mellowhire' ); ?>">
                <?php foreach ( $tabs as $key => $label ) : ?>
                    <a href="<?php echo esc_url( self::url( [ 'tab' => $key ] ) ); ?>"
                       class="nav-tab<?php echo $tab === $key ? ' nav-tab-active' : ''; ?>"
                        <?php if ( $tab === $key ) : ?>aria-current="page"<?php endif; ?>>
                        <?php echo esc_html( $label ); ?>
                    </a>
                <?php endforeach; ?>
            </nav>

            <?php
            if ( 'help' === $tab ) {
                self::render_help();
            } else {
                self::render_connection( $synced );
            }
            ?>
        </div>
        <?php
    }

    private static function render_connection( $synced ) {
        $last_sync = get_option( 'creativehire_last_sync', '' );
        ?>
        <?php if ( '1' === $synced ) : ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Jobs synced.', 'mellowhire' ); ?></p></div>
        <?php elseif ( '0' === $synced ) : ?>
            <div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Sync failed. Check the API URL and key, then try again.', 'mellowhire' ); ?></p></div>
        <?php endif; ?>

        <form method="post" action="options.php">
            <?php settings_fields( 'creativehire_settings' ); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="creativehire_api_url"><?php esc_html_e( 'API URL', 'mellowhire' ); ?></label></th>
                    <td>
                        <input type="url" id="creativehire_api_url" name="<?php echo esc_attr( self::OPTION_API_URL ); ?>"
                               value="<?php echo esc_attr( self::get_api_url() ); ?>" class="regular-text"
                               placeholder="https://mellowhire.com/api/wordpress-sync" />
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="creativehire_api_key"><?php esc_html_e( 'API key', 'mellowhire' ); ?></label></th>
                    <td>
                        <input type="password" id="creativehire_api_key" name="<?php echo esc_attr( self::OPTION_API_KEY ); ?>"
                               value="<?php echo esc_attr( self::get_api_key() ); ?>" class="regular-text" autocomplete="off" />
                        <p class="description"><?php esc_html_e( 'Copy the URL and key from the WordPress integration in mellowhire.', 'mellowhire' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="creativehire_sync_interval"><?php esc_html_e( 'Sync interval', 'mellowhire' ); ?></label></th>
                    <td><?php self::render_select( self::OPTION_INTERVAL, self::get_interval(), self::intervals() ); ?></td>
                </tr>
                <tr>
                    <th scope="row"><label for="creativehire_template"><?php esc_html_e( 'Job page template', 'mellowhire' ); ?></label></th>
                    <td>
                        <?php self::render_select( self::OPTION_TEMPLATE, self::get_template(), self::templates() ); ?>
                        <p class="description"><?php esc_html_e( 'Choose Theme default to use the active theme’s single-job layout.', 'mellowhire' ); ?></p>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>

        <hr />
        <h2><?php esc_html_e( 'Sync status', 'mellowhire' ); ?></h2>
        <p>
            <?php esc_html_e( 'Last successful sync', 'mellowhire' ); ?>
            <strong><?php echo $last_sync ? esc_html( $last_sync ) : esc_html__( 'Never', 'mellowhire' ); ?></strong>
        </p>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'creativehire_manual_sync' ); ?>
            <input type="hidden" name="action" value="creativehire_manual_sync" />
            <?php submit_button( __( 'Sync now', 'mellowhire' ), 'secondary', 'submit', false ); ?>
        </form>
        <?php
    }

    private static function render_select( $name, $current, $options ) {
        ?>
        <select id="<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( $name ); ?>">
            <?php foreach ( $options as $value => $label ) : ?>
                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    private static function render_help() {
        ?>
        <section class="mellowhire-settings__help">
            <h2><?php esc_html_e( 'Connect mellowhire', 'mellowhire' ); ?></h2>
            <ol>
                <li><?php esc_html_e( 'Open the WordPress integration in mellowhire. Copy the API URL and key. Save this site’s full HTTPS address there to enable video interviews and receive job updates.', 'mellowhire' ); ?></li>
                <li><?php esc_html_e( 'Open the Connection tab in WordPress. Paste the API URL and key, save your settings, then click Sync now.', 'mellowhire' ); ?></li>
                <li><?php esc_html_e( 'Publish a job or an open application in mellowhire. Confirm it appears in the mellowhire menu in WordPress.', 'mellowhire' ); ?></li>
            </ol>

            <h2><?php esc_html_e( 'Create a careers page', 'mellowhire' ); ?></h2>
            <p><?php esc_html_e( 'Create a page under Pages → Add New and name it Careers. In the block inserter, find mellowhire Jobs. Edit the job card and pagination using the regular Query Loop blocks, then publish the page and add it to your site menu.', 'mellowhire' ); ?></p>

            <p><?php esc_html_e( 'Use this page as your main careers page. The automatic jobs archive is available by URL and marked noindex for search engines.', 'mellowhire' ); ?></p>

            <h2><?php esc_html_e( 'Style individual job pages', 'mellowhire' ); ?></h2>
            <ul>
                <li><?php esc_html_e( 'Choose mellowhire template under Connection for a styled job page and application form. The layout uses your theme’s header and footer.', 'mellowhire' ); ?></li>
                <li><?php esc_html_e( 'For a custom layout, choose Theme default. In a block theme, edit the single-job template in Appearance → Editor → Templates and keep the Post Content block. In a classic theme, add single-creativehire.php to a child theme and keep the_content().', 'mellowhire' ); ?></li>
                <li><?php esc_html_e( 'If you use mellowhire Pro, Public branding in mellowhire styles the job content and form. Use WordPress to style the rest of the template and the careers page.', 'mellowhire' ); ?></li>
            </ul>
            <p><?php esc_html_e( 'Add CSS in the Site Editor’s Styles panel or Appearance → Customize → Additional CSS, depending on your theme.', 'mellowhire' ); ?></p>
            <pre><code>.single-creativehire .creativehire-public {
    max-width: 48rem;
    margin-inline: auto;
}</code></pre>

            <h2><?php esc_html_e( 'Troubleshooting', 'mellowhire' ); ?></h2>
            <ul>
                <li><?php esc_html_e( 'Empty list: publish an opening in mellowhire, then run Sync now and check that the job is published in WordPress.', 'mellowhire' ); ?></li>
                <li><?php esc_html_e( 'Failed sync: copy the current API URL and key from mellowhire, save them, and try again.', 'mellowhire' ); ?></li>
                <li><?php esc_html_e( 'Job page returns 404: check that the job is still open. If it is, resave Settings → Permalinks.', 'mellowhire' ); ?></li>
                <li><?php esc_html_e( 'Video interview unavailable: save this site’s HTTPS address in the mellowhire WordPress integration, then click Sync now in WordPress.', 'mellowhire' ); ?></li>
                <li><?php esc_html_e( 'Missing form: confirm that the published job has an application form and that the single template displays the job content. Run Sync now after updating the form.', 'mellowhire' ); ?></li>
            </ul>
            <p><a href="<?php echo esc_url( CreativeHire_I18n::support_url() ); ?>"><?php esc_html_e( 'Contact mellowhire support', 'mellowhire' ); ?></a></p>
        </section>
        <?php
    }
}
