<?php
defined('ABSPATH') || exit;
require_once __DIR__ . '/class-creativehire-i18n.php';

class CreativeHire_Form {

    public static function max_file_size() {
        return min(50 * MB_IN_BYTES, wp_max_upload_size());
    }

    public static function init() {
        add_filter('the_content', [__CLASS__, 'append_form_to_content']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        add_action('wp_ajax_creativehire_apply', [__CLASS__, 'handle_ajax_apply']);
        add_action('wp_ajax_nopriv_creativehire_apply', [__CLASS__, 'handle_ajax_apply']);
        add_action('wp_ajax_creativehire_video_interview', [__CLASS__, 'handle_video_interview']);
        add_action('wp_ajax_nopriv_creativehire_video_interview', [__CLASS__, 'handle_video_interview']);
        add_action('wp_ajax_creativehire_branding', [__CLASS__, 'handle_branding']);
        add_action('wp_ajax_nopriv_creativehire_branding', [__CLASS__, 'handle_branding']);
    }

    public static function handle_video_interview() {
        check_ajax_referer('creativehire_apply', 'creativehire_nonce');
        nocache_headers();
        $job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
        if (!$job_id) wp_send_json_error(['message' => __( 'Video interview unavailable.', 'mellowhire' )]);
        $lang = CreativeHire_I18n::language();
        $result = CreativeHire_Sync::api_request('video_interview_launch', [
            'job_id' => $job_id, 'site_url' => home_url(), 'lang' => $lang,
        ], 12);
        if (is_wp_error($result) || empty($result['url'])) {
            wp_send_json_error(['message' => __( 'The video interview is currently unavailable. Try again later.', 'mellowhire' )]);
        }
        wp_send_json_success(['url' => $result['url']]);
    }

    public static function handle_branding() {
        nocache_headers();
        $result = CreativeHire_Sync::api_request('get_branding', [], 3);
        wp_send_json_success(['branding' => is_wp_error($result) ? null : ($result['branding'] ?? null)]);
    }

    public static function enqueue_assets() {
        if (!is_singular(CreativeHire_CPT::POST_TYPE)) {
            return;
        }

        wp_enqueue_style(
            'creativehire-form',
            CREATIVEHIRE_PLUGIN_URL . 'assets/css/creativehire-form.css',
            [],
            CREATIVEHIRE_VERSION
        );

        if ('plugin' === CreativeHire_Settings::get_template()) {
            wp_enqueue_style(
                'mellowhire-job-template',
                CREATIVEHIRE_PLUGIN_URL . 'assets/css/mellowhire-job-template.css',
                ['creativehire-form'],
                CREATIVEHIRE_VERSION
            );
        }

        wp_enqueue_style(
            'creativehire-branding-fonts',
            CREATIVEHIRE_PLUGIN_URL . 'assets/fonts/public-branding/fonts.css',
            [],
            CREATIVEHIRE_VERSION
        );

        wp_enqueue_script(
            'creativehire-form',
            CREATIVEHIRE_PLUGIN_URL . 'assets/js/creativehire-form.js',
            [],
            CREATIVEHIRE_VERSION,
            true
        );

        wp_localize_script('creativehire-form', 'creativeHire', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('creativehire_apply'),
            'maxFileSize' => self::max_file_size(),
            'messages' => [
                /* translators: 1: File name. 2: Maximum upload size. */
                'fileTooLarge' => sprintf( __( '%1$s is too large. The limit is %2$s per file.', 'mellowhire' ), '%s', size_format( self::max_file_size() ) ),
                'unexpectedResponse' => __( 'Unexpected response from the server.', 'mellowhire' ),
                'genericError' => __( 'Something went wrong. Try again.', 'mellowhire' ),
                'networkError' => __( 'Network error. Check your connection and try again.', 'mellowhire' ),
                'openingInterview' => __( 'Opening the video interview…', 'mellowhire' ),
                'interviewTitle' => __( 'AI video interview', 'mellowhire' ),
                'interviewUnavailable' => __( 'The video interview is currently unavailable. Try again later.', 'mellowhire' ),
                'recordingReady' => __( 'Recording ready to submit.', 'mellowhire' ),
                'questionsChanged' => __( 'The questions have changed. Reload the form.', 'mellowhire' ),
                'savingRecording' => __( 'Saving recording…', 'mellowhire' ),
                'interviewIncomplete' => __( 'Complete the video interview before submitting.', 'mellowhire' ),
            ],
        ]);
    }

    public static function append_form_to_content($content) {
        if (!is_singular(CreativeHire_CPT::POST_TYPE) || !in_the_loop() || !is_main_query() || get_the_ID() !== get_queried_object_id()) {
            return $content;
        }

        $post_id = get_the_ID();
        $status  = get_post_meta($post_id, '_creativehire_status', true);

        if ($status !== 'published') {
            $content .= '<div class="creativehire-closed"><p>' . esc_html__( 'This position is no longer accepting applications.', 'mellowhire' ) . '</p></div>';
            return self::wrap_public_content($content);
        }

        $schema_json = get_post_meta($post_id, '_creativehire_form_schema', true);
        $schema      = json_decode($schema_json, true);

        if (empty($schema) || !is_array($schema)) {
            return self::wrap_public_content($content);
        }

        $job_id = get_post_meta($post_id, '_creativehire_job_id', true);
        $location = get_post_meta($post_id, '_creativehire_location', true);
        $employment = get_post_meta($post_id, '_creativehire_employment_type', true);
        $posting_type = get_post_meta($post_id, '_creativehire_posting_type', true) ?: 'job';
        $is_spontaneous = ($posting_type === 'spontaneous');

        $meta_html = '';
        if ($location || $employment || $is_spontaneous) {
            $meta_html .= '<div class="creativehire-meta">';
            if ($is_spontaneous) {
                $meta_html .= '<span class="creativehire-meta__item creativehire-meta__item--posting-type">' . esc_html__( 'Open application', 'mellowhire' ) . '</span>';
            }
            if ($location) {
                $meta_html .= '<span class="creativehire-meta__item">' . esc_html($location) . '</span>';
            }
            if ($employment) {
                $types = [
                    'employment' => __( 'Employment', 'mellowhire' ),
                    'internship' => __( 'Internship', 'mellowhire' ),
                    'thesis'     => __( 'Thesis project', 'mellowhire' ),
                ];
                $meta_html .= '<span class="creativehire-meta__item">' . esc_html($types[$employment] ?? $employment) . '</span>';
            }
            $meta_html .= '</div>';
        }

        $form_title = $is_spontaneous ? __( 'Send an open application', 'mellowhire' ) : __( 'Submit your application', 'mellowhire' );
        $success_text = $is_spontaneous
            ? __( 'Thank you for your open application. We will be in touch if we find a possible match.', 'mellowhire' )
            : __( 'Thank you for your application. We will be in touch as soon as we can.', 'mellowhire' );

        ob_start();
        ?>
        <div class="creativehire-form-wrapper" id="creativehire-apply">
            <h2 class="creativehire-form__title"><?php echo esc_html($form_title); ?></h2>

            <div class="creativehire-form__success" style="display:none;">
                <p><?php echo esc_html($success_text); ?></p>
            </div>

            <form class="creativehire-form" data-job-id="<?php echo esc_attr($job_id); ?>">
                <?php wp_nonce_field('creativehire_apply', 'creativehire_nonce'); ?>

                <div class="creativehire-form__grid">
                    <?php foreach ($schema as $field): ?>
                        <?php
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_field() escapes all dynamic values where it builds the form tags.
                        echo self::render_field( $field );
                        ?>
                    <?php endforeach; ?>
                </div>

                <div class="creativehire-form__error" role="alert" style="display:none;"></div>

                <?php if ( '1' === get_post_meta( $post_id, '_creativehire_ai_scoring_notice', true ) ) : ?>
                    <p class="creativehire-field__hint"><?php echo esc_html__( 'The hiring team may use AI to score your application from 0 to 5 against the job criteria. People review applications and make hiring decisions. Contact the employer for details about how your data is used.', 'mellowhire' ); ?></p>
                <?php endif; ?>

                <div class="creativehire-form__actions">
                    <button type="submit" class="creativehire-form__submit">
                        <span class="creativehire-form__submit-text"><?php echo esc_html($form_title); ?></span>
                        <span class="creativehire-form__submit-loading" style="display:none;"><?php esc_html_e( 'Submitting…', 'mellowhire' ); ?></span>
                    </button>
                </div>
            </form>
        </div>
        <?php
        $form_html = ob_get_clean();

        return self::wrap_public_content($meta_html . $content . $form_html);
    }

    private static function wrap_public_content($content) {
        return '<div class="creativehire-public"><div class="creativehire-public__brand" hidden></div>' . $content . '</div>';
    }

    private static function render_video_interview($field) {
        $lang = CreativeHire_I18n::language();
        $questions = $field['questions'] ?? [];
        if (!is_array($questions) || count($questions) < 1 || count($questions) > 3) return '';
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS;
        $revision = hash('sha256', json_encode(['video_interview', $field['language'], $questions], $flags));
        $required = !empty($field['required']);
        $html = '<fieldset class="creativehire-video-interview" data-creativehire-interview data-revision="' . esc_attr($revision)
            . '" data-required="' . ($required ? '1' : '0') . '" data-language="' . $lang . '"><legend>'
            . esc_html($field['label']) . ($required ? ' *' : '') . '</legend>';
        return $html . '<button type="button" data-interview-launch>' . esc_html__( 'Set up camera', 'mellowhire' ) . '</button>'
            . (!$required ? '<button type="button" data-interview-skip hidden>' . esc_html__( 'Skip', 'mellowhire' ) . '</button>' : '')
            . '<div data-interview-embed hidden></div><p data-interview-status role="status" hidden></p></fieldset>';
    }

    private static function render_field($field) {
        if (($field['type'] ?? '') === 'video_interview') return self::render_video_interview($field);
        $id          = sanitize_key($field['id'] ?? '');
        $type        = $field['type'] ?? 'text';
        $label       = esc_html( CreativeHire_I18n::field_label( $id, $field['label'] ?? '' ) );
        $placeholder = esc_attr($field['placeholder'] ?? '');
        $required    = !empty($field['required']);
        $half        = $field['half'] ?? null;
        $accept      = esc_attr($field['accept'] ?? '');
        $options     = $field['options'] ?? [];
        $req_attr    = $required ? ' required' : '';
        $req_mark    = $required ? ' <span class="creativehire-field__required">*</span>' : '';

        $class = 'creativehire-field';
        if ($half === 'left')  $class .= ' creativehire-field--half-left';
        if ($half === 'right') $class .= ' creativehire-field--half-right';

        $html = '<div class="' . esc_attr($class) . '">';
        if ($type !== 'checkbox') {
            $html .= '<label class="creativehire-field__label" for="creativehire-' . $id . '">' . $label . $req_mark . '</label>';
        }

        switch ($type) {
            case 'textarea':
                $html .= '<textarea class="creativehire-field__input" id="creativehire-' . $id . '" name="' . $id . '" placeholder="' . $placeholder . '" rows="4"' . $req_attr . '></textarea>';
                break;

            case 'select':
                $html .= '<select class="creativehire-field__input" id="creativehire-' . $id . '" name="' . $id . '"' . $req_attr . '>';
                $html .= '<option value="">' . ($placeholder ?: esc_html__( 'Choose…', 'mellowhire' )) . '</option>';
                foreach ($options as $opt) {
                    $html .= '<option value="' . esc_attr($opt['value'] ?? '') . '">' . esc_html($opt['label'] ?? '') . '</option>';
                }
                $html .= '</select>';
                break;

            case 'file':
                $html .= '<input class="creativehire-field__input creativehire-field__input--file" type="file" id="creativehire-' . $id . '" name="' . $id . '"' . ($accept ? ' accept="' . $accept . '"' : '') . $req_attr . ' />';
                /* translators: %s: Maximum upload size. */
                $html .= '<small class="creativehire-field__hint">' . esc_html( sprintf( __( 'Up to %s per file.', 'mellowhire' ), size_format( self::max_file_size() ) ) ) . '</small>';
                break;

            case 'checkbox':
                $html .= '<input type="hidden" name="' . $id . '" value="Nej" />';
                $html .= '<label class="creativehire-field__checkbox" for="creativehire-' . $id . '">';
                $html .= '<input type="checkbox" id="creativehire-' . $id . '" name="' . $id . '" value="Ja"' . $req_attr . ' />';
                $html .= '<span>' . $label . $req_mark . '</span>';
                $html .= '</label>';
                break;

            default:
                $input_type = in_array($type, ['email', 'tel', 'url', 'number', 'date']) ? $type : 'text';
                $html .= '<input class="creativehire-field__input" type="' . $input_type . '" id="creativehire-' . $id . '" name="' . $id . '" placeholder="' . $placeholder . '"' . $req_attr . ' />';
                break;
        }

        $html .= '</div>';
        return $html;
    }

    public static function handle_ajax_apply() {
        check_ajax_referer('creativehire_apply', 'creativehire_nonce');

        $job_id = isset( $_POST['job_id'] ) ? sanitize_text_field( wp_unslash( $_POST['job_id'] ) ) : '';
        if (empty($job_id)) {
            wp_send_json_error(['message' => __( 'The job ID is missing.', 'mellowhire' )]);
        }

        $first_name = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
        $last_name  = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
        $email      = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

        if (empty($first_name) || empty($last_name) || empty($email)) {
            wp_send_json_error(['message' => __( 'First name, last name and email are required.', 'mellowhire' )]);
        }

        $files = self::validate_uploads($_FILES);

        $payload = [
            'action'     => 'apply',
            'job_id'     => $job_id,
            'first_name' => $first_name,
            'last_name'  => $last_name,
            'email'      => $email,
            'lang'       => CreativeHire_I18n::language(),
            'phone'      => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
            'answers'    => [],
        ];

        if ( isset( $_POST['_mh_video_interview'] ) ) {
            $video_interview = null;
            if ( is_string( $_POST['_mh_video_interview'] ) ) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate the decoded recording reference against its exact schema before forwarding it.
                $video_interview = json_decode( wp_unslash( $_POST['_mh_video_interview'] ), true, 4 );
            }
            $token = $video_interview['token'] ?? null;
            $revision = $video_interview['revision'] ?? null;
            if ( 'video' !== ( $video_interview['mode'] ?? null ) || !self::is_interview_id( $token ) || !self::is_interview_id( $revision ) ) {
                wp_send_json_error(['message' => __( 'Complete the video interview before submitting.', 'mellowhire' )]);
            }
            $payload['interview'] = [ 'mode' => 'video', 'token' => $token, 'revision' => $revision ];
            $payload['site_url'] = home_url();
        }
        $request_id = isset( $_POST['_mh_application_request_id'] )
            ? sanitize_text_field( wp_unslash( $_POST['_mh_application_request_id'] ) ) : '';
        if ( self::is_interview_id( $request_id ) ) {
            $payload['application_request_id'] = $request_id;
        }

        $excluded = ['action', 'creativehire_nonce', '_wp_http_referer', 'job_id', 'first_name', 'last_name', 'email', 'phone', '_mh_video_interview', '_mh_application_request_id'];
        foreach ($_POST as $key => $value) {
            $key = sanitize_key($key);
            if ($key !== '' && !in_array($key, $excluded, true) && is_string($value)) {
                $payload['answers'][$key] = sanitize_textarea_field(wp_unslash($value));
            }
        }

        self::submit_application($payload, $files);
    }

    private static function is_interview_id($value) {
        return is_string($value) && preg_match('/\A[a-f0-9]{64}\z/', $value);
    }

    private static function validate_uploads($uploads) {
        $files = [];
        foreach ($uploads as $field_key => $file_info) {
            $error = $file_info['error'] ?? UPLOAD_ERR_NO_FILE;
            if ($error === UPLOAD_ERR_NO_FILE) continue;

            $key = sanitize_key($field_key);
            $name = is_string($file_info['name'] ?? null) ? sanitize_file_name($file_info['name']) : '';
            $path = $file_info['tmp_name'] ?? null;
            $size = is_string($path) && is_file($path) ? wp_filesize($path) : 0;
            if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                || $size > self::max_file_size()) {
                /* translators: 1: File name. 2: Maximum upload size. */
                wp_send_json_error(['message' => sprintf( __( '%1$s is too large. The limit is %2$s per file.', 'mellowhire' ), $name ?: __( 'File', 'mellowhire' ), size_format( self::max_file_size() ) )]);
            }
            // Use WordPress's file type and extension check, never the browser's Content-Type.
            $type = $error === UPLOAD_ERR_OK && $size > 0 && $name !== ''
                ? wp_check_filetype_and_ext($path, $name) : [];
            if ($key === '' || $key !== $field_key || strlen($key) > 160 || empty($type['ext']) || empty($type['type'])) {
                /* translators: %s: File name. */
                wp_send_json_error(['message' => sprintf( __( 'Could not receive %s. Try again.', 'mellowhire' ), $name ?: __( 'File', 'mellowhire' ) )]);
            }
            $files[$key] = [
                'name' => $type['proper_filename'] ?: $name,
                'path' => $path,
                'size' => $size,
                'type' => $type['type'],
            ];
        }
        return $files;
    }

    private static function submit_application($payload, $files) {
        $api_url = CreativeHire_Settings::get_api_url();
        $api_key = CreativeHire_Settings::get_api_key();

        if (empty($api_url) || empty($api_key)) {
            wp_send_json_error(['message' => __( 'mellowhire is not connected. Contact the site administrator.', 'mellowhire' )]);
        }

        $response = wp_safe_remote_post(add_query_arg('action', 'apply', $api_url), [
            'headers' => [
                'Content-Type' => 'application/json',
                'X-Api-Key'    => $api_key,
            ],
            'body'    => wp_json_encode($payload),
            'timeout' => 30,
            'redirection' => 0,
        ]);

        if (is_wp_error($response)) {
            wp_send_json_error(['message' => __( 'Could not submit your application. Try again.', 'mellowhire' )]);
        }

        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 201 || empty($body['success'])) {
            wp_send_json_error(['message' => __( 'Could not submit your application. Check that the job is still open and try again.', 'mellowhire' )]);
        }

        $application_id = $body['application_id'] ?? '';
        $failed_files = [];

        if (!empty($application_id)) {
            foreach ($files as $field_key => $file_info) {
                $file_name = $file_info['name'];
                $mime_type = $file_info['type'];
                $headers = ['Content-Type' => 'application/json', 'X-Api-Key' => $api_key];
                $init = wp_safe_remote_post(add_query_arg('action', 'init_upload_file', $api_url), [
                    'headers' => $headers,
                    'body' => wp_json_encode(['application_id' => $application_id, 'field_key' => $field_key,
                        'file_name' => $file_name, 'file_type' => $mime_type, 'file_size' => $file_info['size']]),
                    'timeout' => 30,
                    'redirection' => 0,
                ]);
                $session = is_wp_error($init) ? [] : json_decode(wp_remote_retrieve_body($init), true);
                if (is_wp_error($init) || wp_remote_retrieve_response_code($init) !== 201 || empty($session['success']) || empty($session['upload_url']) || empty($session['upload_id'])) {
                    $failed_files[] = $file_name;
                    continue;
                }
                // The file bypasses Functions' HTTP request size limit.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the temporary upload supplied by PHP before it is discarded.
                $contents = file_get_contents($file_info['path']);
                if ($contents === false) { $failed_files[] = $file_name; continue; }
                $upload = wp_safe_remote_request($session['upload_url'], [
                    'method' => 'PUT',
                    'headers' => ['Content-Type' => $mime_type, 'Content-Length' => (string) strlen($contents)],
                    'body' => $contents,
                    'timeout' => 180,
                    'redirection' => 0,
                ]);
                unset($contents);
                if (is_wp_error($upload) || !in_array(wp_remote_retrieve_response_code($upload), [200, 201], true)) {
                    $failed_files[] = $file_name;
                    continue;
                }
                $complete = wp_safe_remote_post(add_query_arg('action', 'complete_upload_file', $api_url), [
                    'headers' => $headers,
                    'body' => wp_json_encode(['application_id' => $application_id, 'upload_id' => $session['upload_id']]),
                    'timeout' => 30,
                    'redirection' => 0,
                ]);
                $result = is_wp_error($complete) ? [] : json_decode(wp_remote_retrieve_body($complete), true);
                if (is_wp_error($complete) || wp_remote_retrieve_response_code($complete) !== 201 || empty($result['success'])) $failed_files[] = $file_name;

            }
        }

        if (!empty($application_id)) {
            wp_safe_remote_post(add_query_arg('action', 'trigger_ai', $api_url), [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'X-Api-Key'    => $api_key,
                ],
                'body'    => wp_json_encode(['application_id' => $application_id]),
                'timeout'  => 1,
                'blocking' => false,
                'redirection' => 0,
            ]);
        }

        if ($failed_files) {
            wp_send_json_success([
                'upload_warning' => true,
                /* translators: %s: Comma-separated list of file names. */
                'message' => sprintf( __( 'Your application was received, but these files could not be uploaded: %s. Contact us to complete your application.', 'mellowhire' ), implode( ', ', $failed_files ) ),
            ]);
        }
        wp_send_json_success(['message' => __( 'Application submitted.', 'mellowhire' )]);
    }
}
