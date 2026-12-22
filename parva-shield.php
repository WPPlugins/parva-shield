<?php
/**
 * Plugin Name: Parva Shield – Content Guard
 * Plugin URI: https://www.parvashield.co.uk
 * Description: Collect moderated community submissions and content reports through Parva Shield.
 * Version: 0.5.14
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Parva Shield
 * License: GPL-2.0-or-later
 * Text Domain: parva-shield
 */

if (!defined('ABSPATH')) { exit; }

define('PARVA_SHIELD_VERSION', '0.5.14');
define('PARVA_SHIELD_OPTION', 'parva_shield_settings');

function parva_shield_settings() {
    $settings = get_option(PARVA_SHIELD_OPTION, array());
    return is_array($settings) ? $settings : array();
}

/**
 * Return the non-autoloaded option key used to find a draft by submission ID.
 *
 * A dedicated option lookup avoids an unindexed postmeta value query.
 */
function parva_shield_submission_index_key($submission_id) {
    return 'parva_shield_submission_post_' . hash('sha256', (string) $submission_id);
}

/**
 * Return the non-autoloaded option key used to find an imported attachment.
 *
 * A dedicated option lookup avoids an unindexed postmeta value query.
 */
function parva_shield_media_index_key($media_id) {
    return 'parva_shield_media_attachment_' . hash('sha256', (string) $media_id);
}

function parva_shield_api_request($path, $payload = null, $method = 'GET') {
    $settings = parva_shield_settings();
    $api_url = isset($settings['api_url']) ? untrailingslashit($settings['api_url']) : '';
    $site_url = isset($settings['site_url']) ? untrailingslashit($settings['site_url']) : '';
    $token = isset($settings['token']) ? $settings['token'] : '';

    if (!$api_url || !$site_url || !$token) {
        return new WP_Error('parva_not_configured', __('Connect this website to Parva Shield first.', 'parva-shield'));
    }

    $url = $api_url . '/' . ltrim($path, '/');
    $args = array(
        'method' => $method,
        'timeout' => 15,
        'redirection' => 0,
        'headers' => array(
            'Authorization' => 'Bearer ' . $token,
            'X-Parva-Site-Url' => $site_url,
            'X-Parva-Site-ID' => isset($settings['site_id']) ? $settings['site_id'] : '',
            'X-Parva-Plugin-Version' => PARVA_SHIELD_VERSION,
            'Accept' => 'application/json',
        ),
    );
    if ($payload !== null) {
        $args['headers']['Content-Type'] = 'application/json';
        $args['body'] = wp_json_encode($payload);
    }
    $response = wp_remote_request($url, $args);
    if (is_wp_error($response)) { return $response; }
    $code = wp_remote_retrieve_response_code($response);
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if ($code < 200 || $code >= 300) {
        $message = is_array($body) && !empty($body['message']) ? sanitize_text_field($body['message']) : (is_array($body) && !empty($body['error']) ? sanitize_text_field($body['error']) : __('The Parva Shield service returned an error.', 'parva-shield'));
        $diagnostic = is_array($body) && !empty($body['diagnostic']) ? sanitize_key($body['diagnostic']) : '';
        if ($diagnostic) { $message .= ' (' . $diagnostic . ')'; }
        return new WP_Error('parva_api_error', $message, array('status' => $code));
    }
    return is_array($body) ? $body : array();
}

function parva_shield_register_settings() {
    register_setting('parva_shield', PARVA_SHIELD_OPTION, array(
        'type' => 'array',
        'sanitize_callback' => 'parva_shield_sanitize_settings',
        'default' => array(),
    ));
}
add_action('admin_init', 'parva_shield_register_settings');

/**
 * Add suggested Parva Shield wording to the WordPress Privacy Policy guide.
 *
 * Site owners should review and adapt this text to reflect their own
 * configuration, privacy notice and legal obligations.
 */
function parva_shield_add_privacy_policy_content() {
    if (!function_exists('wp_add_privacy_policy_content')) {
        return;
    }

    $content = '<h2>' . esc_html__('Parva Shield – Content Guard', 'parva-shield') . '</h2>';
    $content .= '<p>' . esc_html__('This website uses the Parva Shield – Content Guard plugin to collect visitor submissions and content reports for moderation. When you use a Parva Shield submission form, the information you enter may be sent from this website to the Parva Shield cloud service, operated by Caolan Hunt trading as Parva Shield.', 'parva-shield') . '</p>';
    $content .= '<p>' . esc_html__('Submission information may include your name, email address, submission title, optional category and contribution text. If you attach images or videos, those files and related file details are also processed for moderation. If you submit a report, information may include the content reference, report reason, description and any name or email address you choose to provide.', 'parva-shield') . '</p>';
    $content .= '<p>' . esc_html__('The plugin sends this information to Parva Shield over HTTPS so the website operator can receive, review and manage submissions and reports. Optional media files are transferred using a short-lived signed upload link to private storage used by Parva Shield. The plugin also sends technical connection information, such as this website’s URL, its Parva Shield website identifier and plugin version, to authenticate and operate the connection. The connection credential is sent only in server-to-server requests and is not exposed in the visitor’s browser.', 'parva-shield') . '</p>';
    $content .= '<p>' . esc_html__('The website operator uses Parva Shield to review submissions, reports and attachments, and to decide whether content should be approved. Approved submissions may be returned to this WordPress website as unpublished drafts for an authorised editor to review and publish. The website operator is responsible for deciding the purposes and lawful basis for collecting this information, explaining its use to visitors, and setting appropriate retention periods.', 'parva-shield') . '</p>';
    $content .= '<p>' . sprintf(
        /* translators: 1: privacy policy URL, 2: terms URL */
        wp_kses(__('For more information, see the <a href="%1$s">Parva Shield Privacy Policy</a> and <a href="%2$s">Terms and Conditions</a>.', 'parva-shield'), array('a' => array('href' => array()))),
        esc_url('https://www.parvashield.co.uk/privacy'),
        esc_url('https://www.parvashield.co.uk/legal/terms')
    ) . '</p>';

    wp_add_privacy_policy_content(
        esc_html__('Parva Shield – Content Guard', 'parva-shield'),
        wp_kses_post($content)
    );
}
add_action('admin_init', 'parva_shield_add_privacy_policy_content');

function parva_shield_sanitize_settings($input) {
    $old = parva_shield_settings();
    $api_url = isset($input['api_url']) ? esc_url_raw(trim($input['api_url'])) : '';
    $site_url = isset($input['site_url']) ? esc_url_raw(untrailingslashit(trim($input['site_url']))) : '';
    $site_id = isset($input['site_id']) ? sanitize_text_field($input['site_id']) : '';
    $token = isset($input['token']) && $input['token'] !== '' ? sanitize_text_field($input['token']) : (isset($old['token']) ? $old['token'] : '');

    if ($api_url && wp_parse_url($api_url, PHP_URL_SCHEME) !== 'https') { add_settings_error(PARVA_SHIELD_OPTION, 'api_https', __('The API address must use HTTPS.', 'parva-shield')); $api_url = ''; }
    if ($site_url && wp_parse_url($site_url, PHP_URL_SCHEME) !== 'https') { add_settings_error(PARVA_SHIELD_OPTION, 'site_https', __('Your website address must use HTTPS.', 'parva-shield')); $site_url = ''; }
    return array('api_url' => untrailingslashit($api_url), 'site_url' => $site_url, 'site_id' => $site_id, 'token' => $token);
}

function parva_shield_admin_menu() {
    add_options_page(__('Parva Shield', 'parva-shield'), __('Parva Shield', 'parva-shield'), 'manage_options', 'parva-shield', 'parva_shield_settings_page');
}
add_action('admin_menu', 'parva_shield_admin_menu');

/** Load Parva Shield styles on the plugin settings screen only. */
function parva_shield_enqueue_admin_assets($hook_suffix) {
    if ('settings_page_parva-shield' !== $hook_suffix) {
        return;
    }

    wp_enqueue_style(
        'parva-shield',
        plugins_url('assets/css/parva-shield.css', __FILE__),
        array(),
        PARVA_SHIELD_VERSION
    );
}
add_action('admin_enqueue_scripts', 'parva_shield_enqueue_admin_assets');

/** Load frontend styles only on singular content containing a Parva Shield shortcode. */
function parva_shield_enqueue_frontend_assets() {
    if (!is_singular()) {
        return;
    }

    $post = get_post();
    if (!$post || (!has_shortcode($post->post_content, 'parva_shield_submission') && !has_shortcode($post->post_content, 'parva_shield_report'))) {
        return;
    }

    wp_enqueue_style(
        'parva-shield',
        plugins_url('assets/css/parva-shield.css', __FILE__),
        array(),
        PARVA_SHIELD_VERSION
    );
}
add_action('wp_enqueue_scripts', 'parva_shield_enqueue_frontend_assets');


function parva_shield_settings_page() {
    if (!current_user_can('manage_options')) { return; }
    $settings = parva_shield_settings();
    $test_result = null;
    if (isset($_POST['parva_shield_test']) && check_admin_referer('parva_shield_test_connection')) {
        $test_result = parva_shield_api_request('api/v1/wordpress/health');
    }
    ?>
    <div class="wrap">
      <div class="ps-admin-header" style="display:flex;align-items:center;justify-content:space-between;gap:18px;flex-wrap:wrap;margin:18px 0 8px"><div style="display:flex;align-items:center;gap:14px"><img src="<?php echo esc_url(plugins_url('assets/parva-shield-icon.svg', __FILE__)); ?>" alt="" width="56" height="56" style="display:block;border-radius:14px"><div><h1 style="margin:0"><?php esc_html_e('Parva Shield – Content Guard', 'parva-shield'); ?></h1><p style="margin:4px 0 0;color:#64748b"><?php esc_html_e('Safer community content, from submission to publication.', 'parva-shield'); ?></p></div></div><a class="ps-dashboard-button" href="https://www.parvashield.co.uk/dashboard" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-external" aria-hidden="true"></span><?php esc_html_e('Open Parva Shield Dashboard', 'parva-shield'); ?></a></div>
      <p><?php esc_html_e('Connect this WordPress website to your Parva Shield workspace. Credentials are used only by the WordPress server.', 'parva-shield'); ?></p>
      <?php settings_errors(PARVA_SHIELD_OPTION); ?>
      <?php if ($test_result !== null): ?>
        <?php if (is_wp_error($test_result)): ?>
          <?php $ps_error_data = $test_result->get_error_data(); $ps_http_status = is_array($ps_error_data) && isset($ps_error_data['status']) ? absint($ps_error_data['status']) : 0; ?>
          <div class="notice notice-error" style="padding:10px 14px;border-left-width:4px;margin:16px 0" role="alert">
            <p><strong><?php esc_html_e('Parva Shield connection failed', 'parva-shield'); ?></strong></p>
            <p><?php echo esc_html($test_result->get_error_message()); ?></p>
            <p><strong><?php esc_html_e('Diagnostic:', 'parva-shield'); ?></strong>
              <?php if ($ps_http_status): ?>
                <?php /* translators: %d: HTTP response status code. */
                echo esc_html(sprintf(__('HTTP status %d', 'parva-shield'), $ps_http_status)); ?>
              <?php else: ?>
                <?php /* translators: %s: WordPress request error code. */
                echo esc_html(sprintf(__('WordPress request error: %s', 'parva-shield'), $test_result->get_error_code())); ?>
              <?php endif; ?>
            </p>
            <p><?php esc_html_e('Your credential is not shown here. Check the API URL, website URL and website ID, then save settings before testing again.', 'parva-shield'); ?></p>
          </div>
        <?php else: ?>
          <div class="notice notice-success" style="padding:10px 14px;border-left-width:4px;margin:16px 0" role="status">
            <p><strong><?php esc_html_e('Connection successful', 'parva-shield'); ?></strong></p>
            <p><?php esc_html_e('This website is connected to Parva Shield and can send submissions and reports for moderation.', 'parva-shield'); ?></p>
          </div>
        <?php endif; ?>
      <?php endif; ?>
      <form method="post" action="options.php">
        <?php settings_fields('parva_shield'); ?>
        <table class="form-table" role="presentation">
          <tr><th><label for="ps-api-url"><?php esc_html_e('Parva Shield API URL', 'parva-shield'); ?></label></th><td><input id="ps-api-url" class="regular-text" type="url" name="<?php echo esc_attr(PARVA_SHIELD_OPTION); ?>[api_url]" value="<?php echo esc_attr(isset($settings['api_url']) ? $settings['api_url'] : 'https://www.parvashield.co.uk'); ?>" required><p class="description"><?php esc_html_e('Use the live Parva Shield dashboard/API domain supplied for your workspace.', 'parva-shield'); ?></p></td></tr>
          <tr><th><label for="ps-site-url"><?php esc_html_e('Website URL', 'parva-shield'); ?></label></th><td><input id="ps-site-url" class="regular-text" type="url" name="<?php echo esc_attr(PARVA_SHIELD_OPTION); ?>[site_url]" value="<?php echo esc_attr(isset($settings['site_url']) ? $settings['site_url'] : home_url()); ?>" required></td></tr>
          <tr><th><label for="ps-site-id"><?php esc_html_e('Parva Shield website ID', 'parva-shield'); ?></label></th><td><input id="ps-site-id" class="regular-text" type="text" name="<?php echo esc_attr(PARVA_SHIELD_OPTION); ?>[site_id]" value="<?php echo esc_attr(isset($settings['site_id']) ? $settings['site_id'] : ''); ?>" required></td></tr>
          <tr><th><label for="ps-token"><?php esc_html_e('Connection credential', 'parva-shield'); ?></label></th><td><input id="ps-token" class="regular-text" type="password" autocomplete="new-password" name="<?php echo esc_attr(PARVA_SHIELD_OPTION); ?>[token]" value="" placeholder="<?php esc_attr_e('Paste the one-time credential from Parva Shield', 'parva-shield'); ?>"><p class="description"><?php esc_html_e('Leave blank to keep the saved credential. It is never displayed after saving.', 'parva-shield'); ?></p></td></tr>
        </table>
        <?php submit_button(__('Save connection settings', 'parva-shield')); ?>
      </form>
      <form method="post">
        <?php wp_nonce_field('parva_shield_test_connection'); ?>
        <?php submit_button(__('Test connection', 'parva-shield'), 'secondary', 'parva_shield_test'); ?>
      </form>
      <hr><h2><?php esc_html_e('Shortcodes', 'parva-shield'); ?></h2>
      <p><code>[parva_shield_submission]</code> – <?php esc_html_e('Displays the visitor submission form.', 'parva-shield'); ?></p>
      <p><code>[parva_shield_report]</code> – <?php esc_html_e('Displays a report form on a WordPress post created by Parva Shield. The plugin links it to the original submission automatically.', 'parva-shield'); ?></p>
    </div>
    <?php
}

function parva_shield_submission_shortcode() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect status; this does not perform an action.
    $notice = isset($_GET['ps_submission']) ? sanitize_key(wp_unslash($_GET['ps_submission'])) : '';
    ob_start();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect status; this does not perform an action.
    $media_status = isset($_GET['ps_media']) ? sanitize_key(wp_unslash($_GET['ps_media'])) : '';
    if ($notice === 'sent' && $media_status === 'partial') { echo '<p class="parva-shield-notice" role="status">' . esc_html__('Your submission was received, but one or more attachments could not be uploaded. Please contact the website team if you need those files included.', 'parva-shield') . '</p>'; }
    elseif ($notice === 'sent') { echo '<p class="parva-shield-notice" role="status">' . esc_html__('Thank you. Your submission and attachments (if supplied) have been sent for review. All media is awaiting a separate moderator review.', 'parva-shield') . '</p>'; }
    elseif ($notice === 'error') { echo '<p class="parva-shield-error" role="alert">' . esc_html__('We could not send your submission. Please check the form and try again.', 'parva-shield') . '</p>'; }
    ?>
    <form class="parva-shield-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <input type="hidden" name="action" value="parva_shield_submit">
      <?php wp_nonce_field('parva_shield_submit'); ?>
      <p><label><?php esc_html_e('Your name', 'parva-shield'); ?><br><input type="text" name="ps_name" maxlength="120" required></label></p>
      <p><label><?php esc_html_e('Email address', 'parva-shield'); ?><br><input type="email" name="ps_email" maxlength="254" required></label></p>
      <p><label><?php esc_html_e('Title', 'parva-shield'); ?><br><input type="text" name="ps_title" maxlength="200" required></label></p>
      <p><label><?php esc_html_e('Category (optional)', 'parva-shield'); ?><br><input type="text" name="ps_category" maxlength="100"></label></p>
      <p><label><?php esc_html_e('Your contribution', 'parva-shield'); ?><br><textarea name="ps_content" rows="7" maxlength="50000" required></textarea></label></p>
      <p><label><?php esc_html_e('Attach images or videos (optional)', 'parva-shield'); ?><br><input type="file" name="ps_media[]" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime" multiple></label><br><small><?php esc_html_e('Up to 5 files, 20 MB each. JPG, PNG, WEBP, GIF, MP4, WEBM or MOV. All files are reviewed before approval.', 'parva-shield'); ?></small></p>
      <p class="ps-honeypot" aria-hidden="true"><label>Leave this field empty<input type="text" name="ps_website" tabindex="-1" autocomplete="off"></label></p>
      <p><label><input type="checkbox" name="ps_terms" value="1" required> <?php esc_html_e('I have read and agree to the submission guidelines.', 'parva-shield'); ?></label></p>
      <button type="submit"><?php esc_html_e('Send for review', 'parva-shield'); ?></button>
    </form>
    
    <?php
    return ob_get_clean();
}
add_shortcode('parva_shield_submission', 'parva_shield_submission_shortcode');

function parva_shield_handle_submission() {
    if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'parva_shield_submit')) { wp_die(esc_html__('Security check failed.', 'parva-shield'), 403); }
    $payload = array(
        'name' => isset($_POST['ps_name']) ? sanitize_text_field(wp_unslash($_POST['ps_name'])) : '',
        'email' => isset($_POST['ps_email']) ? sanitize_email(wp_unslash($_POST['ps_email'])) : '',
        'title' => isset($_POST['ps_title']) ? sanitize_text_field(wp_unslash($_POST['ps_title'])) : '',
        'category' => isset($_POST['ps_category']) ? sanitize_text_field(wp_unslash($_POST['ps_category'])) : '',
        'content' => isset($_POST['ps_content']) ? sanitize_textarea_field(wp_unslash($_POST['ps_content'])) : '',
        'termsAccepted' => isset($_POST['ps_terms']),
        'website' => isset($_POST['ps_website']) ? sanitize_text_field(wp_unslash($_POST['ps_website'])) : '',
    );
    $result = parva_shield_api_request('api/v1/wordpress/submissions', $payload, 'POST');
    $media_failed = false;
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The upload array is validated field-by-field below: names are sanitized, temporary paths must be genuine uploaded files, sizes are bounded, and MIME types are allow-listed.
    $media_files = isset($_FILES['ps_media']) && is_array($_FILES['ps_media']) ? wp_unslash($_FILES['ps_media']) : array();
    $names = isset($media_files['name']) && is_array($media_files['name']) ? array_map('sanitize_file_name', $media_files['name']) : array();
    if (!is_wp_error($result) && !empty($result['submission']['id']) && !empty($names)) {
        $submission_id = sanitize_text_field($result['submission']['id']);
        $file_count = count($names);
        if ($file_count > 5) { $media_failed = true; }
        for ($i = 0; $i < min($file_count, 5); $i++) {
            if (empty($names[$i])) { continue; }
            $upload_error = isset($media_files['error'][$i]) ? (int) $media_files['error'][$i] : UPLOAD_ERR_NO_FILE;
            if ($upload_error !== UPLOAD_ERR_OK) { $media_failed = true; continue; }
            $tmp = isset($media_files['tmp_name'][$i]) ? sanitize_text_field($media_files['tmp_name'][$i]) : '';
            $size = isset($media_files['size'][$i]) ? (int) $media_files['size'][$i] : 0;
            $name = $names[$i];
            if (!$tmp || !is_uploaded_file($tmp) || $size < 1 || $size > 20 * 1024 * 1024) { $media_failed = true; continue; }
            $mime = function_exists('mime_content_type') ? mime_content_type($tmp) : '';
            $allowed = array('image/jpeg','image/png','image/webp','image/gif','video/mp4','video/webm','video/quicktime');
            if (!in_array($mime, $allowed, true)) { $media_failed = true; continue; }
            $prepare = parva_shield_api_request('api/v1/wordpress/submissions/' . rawurlencode($submission_id) . '/media', array(
                'phase' => 'prepare', 'fileName' => $name, 'mimeType' => $mime, 'fileSize' => $size
            ), 'POST');
            if (is_wp_error($prepare) || empty($prepare['signedUrl']) || empty($prepare['token']) || empty($prepare['storagePath'])) { $media_failed = true; continue; }
            $bytes = file_get_contents($tmp);
            if ($bytes === false || strlen($bytes) !== $size) { $media_failed = true; continue; }
            $upload = wp_remote_request($prepare['signedUrl'], array(
                'method' => 'PUT', 'timeout' => 60, 'redirection' => 0,
                'headers' => array('Content-Type' => $mime, 'x-upsert' => 'false', 'apikey' => isset($prepare['anonKey']) ? $prepare['anonKey'] : ''),
                'body' => $bytes,
            ));
            if (is_wp_error($upload) || wp_remote_retrieve_response_code($upload) < 200 || wp_remote_retrieve_response_code($upload) >= 300) { $media_failed = true; continue; }
            $complete = parva_shield_api_request('api/v1/wordpress/submissions/' . rawurlencode($submission_id) . '/media', array(
                'phase' => 'complete', 'storagePath' => $prepare['storagePath'], 'fileName' => $name,
                'mimeType' => $mime, 'fileSize' => $size
            ), 'POST');
            if (is_wp_error($complete)) { $media_failed = true; }
        }
    }
    $status = is_wp_error($result) || empty($result['submission']['id']) ? 'error' : 'sent';
    $referer = wp_get_referer() ? wp_get_referer() : home_url('/');
    $redirect = remove_query_arg(array('ps_submission', 'ps_media'), $referer);
    $redirect = add_query_arg('ps_submission', $status, $redirect);
    if ($status === 'sent' && $media_failed) { $redirect = add_query_arg('ps_media', 'partial', $redirect); }
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_nopriv_parva_shield_submit', 'parva_shield_handle_submission');
add_action('admin_post_parva_shield_submit', 'parva_shield_handle_submission');

function parva_shield_report_shortcode($atts) {
    $atts = shortcode_atts(array('submission_id' => ''), $atts, 'parva_shield_report');
    $submission_id = sanitize_text_field($atts['submission_id']);

    // When placed directly on a Parva Shield-created WordPress post, use
    // the source submission UUID saved by the signed publishing callback.
    if (!$submission_id && get_the_ID()) {
        $submission_id = sanitize_text_field((string) get_post_meta(get_the_ID(), '_parva_shield_submission_id', true));
    }

    $notice = '';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect status; this does not perform an action.
    if (isset($_GET['ps_report_sent'])) {
        $notice = '<p class="parva-shield-notice" role="status">' . esc_html__('Thank you. Your report has been sent to the moderation team.', 'parva-shield') . '</p>';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is a read-only display flag from the post-submit redirect; it does not process or authorize an action.
    } elseif (isset($_GET['ps_report_error'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect message; this does not perform an action.
        $message = isset($_GET['ps_report_message']) ? sanitize_text_field(wp_unslash($_GET['ps_report_message'])) : __('We could not send your report. Please try again.', 'parva-shield');
        $notice = '<p class="parva-shield-error" role="alert">' . esc_html($message) . '</p>';
    }

    if (!$submission_id) {
        return wp_kses_post($notice) . '<p class="parva-shield-error" role="alert">' . esc_html__('This content is not linked to a Parva Shield submission. Place this shortcode on the WordPress post created from the original Parva Shield submission.', 'parva-shield') . '</p>';
    }

    ob_start();
    echo wp_kses_post($notice);
    ?>
    <details class="parva-shield-report"><summary><?php esc_html_e('Report this content', 'parva-shield'); ?></summary>
      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="parva_shield_report">
        <input type="hidden" name="ps_submission_id" value="<?php echo esc_attr($submission_id); ?>">
        <?php wp_nonce_field('parva_shield_report'); ?>
        <p><label><?php esc_html_e('Reason', 'parva-shield'); ?><br><select name="ps_reason" required><option value=""><?php esc_html_e('Choose a reason', 'parva-shield'); ?></option><option value="spam">Spam</option><option value="harassment">Harassment</option><option value="hate_or_abuse">Hate or abuse</option><option value="inappropriate_content">Inappropriate content</option><option value="misinformation">Misinformation</option><option value="copyright">Copyright</option><option value="privacy">Privacy</option><option value="other">Other</option></select></label></p>
        <p><label><?php esc_html_e('Tell us what concerns you (at least 10 characters)', 'parva-shield'); ?><br><textarea name="ps_description" rows="4" maxlength="5000" required></textarea></label></p>
        <p><label><?php esc_html_e('Your name (optional)', 'parva-shield'); ?><br><input name="ps_name" maxlength="120"></label></p>
        <p><label><?php esc_html_e('Email (optional)', 'parva-shield'); ?><br><input type="email" name="ps_email" maxlength="254"></label></p>
        <p class="ps-honeypot" aria-hidden="true"><label>Leave this field empty<input name="ps_website" tabindex="-1" autocomplete="off"></label></p>
        <button type="submit"><?php esc_html_e('Send report', 'parva-shield'); ?></button>
      </form>
    </details>
    
    <?php
    return ob_get_clean();
}
add_shortcode('parva_shield_report', 'parva_shield_report_shortcode');

function parva_shield_handle_report() {
    if (!isset($_POST['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'parva_shield_report')) { wp_die(esc_html__('Security check failed.', 'parva-shield'), 403); }
    $payload = array(
        'submissionId' => isset($_POST['ps_submission_id']) ? sanitize_text_field(wp_unslash($_POST['ps_submission_id'])) : '',
        'reason' => isset($_POST['ps_reason']) ? sanitize_key(wp_unslash($_POST['ps_reason'])) : '',
        'description' => isset($_POST['ps_description']) ? sanitize_textarea_field(wp_unslash($_POST['ps_description'])) : '',
        'name' => isset($_POST['ps_name']) ? sanitize_text_field(wp_unslash($_POST['ps_name'])) : '',
        'email' => isset($_POST['ps_email']) ? sanitize_email(wp_unslash($_POST['ps_email'])) : '',
        'website' => isset($_POST['ps_website']) ? sanitize_text_field(wp_unslash($_POST['ps_website'])) : '',
    );
    $result = parva_shield_api_request('api/v1/wordpress/reports', $payload, 'POST');
    $referer = wp_get_referer() ? wp_get_referer() : home_url('/');
    if (is_wp_error($result)) {
        $status = (int) $result->get_error_data('parva_api_error')['status'] ?? 0;
        $message = $result->get_error_message();
        if ($status === 401) {
            $message = __('The website connection could not be verified. Please contact the website administrator.', 'parva-shield');
        } elseif ($status >= 500 || !$status) {
            $message = __('The Parva Shield service encountered a problem. Please try again later.', 'parva-shield');
        }
        $redirect = add_query_arg(array('ps_report_error' => '1', 'ps_report_message' => rawurlencode($message)), $referer);
    } else {
        $redirect = add_query_arg('ps_report_sent', '1', $referer);
    }
    wp_safe_redirect($redirect);
    exit;
}
add_action('admin_post_nopriv_parva_shield_report', 'parva_shield_handle_report');
add_action('admin_post_parva_shield_report', 'parva_shield_handle_report');


/**
 * Receive a signed draft-creation request from Parva Shield.
 * The signing key is the SHA-256 digest of the site's existing connection credential.
 */
function parva_shield_register_publish_route() {
    register_rest_route('parva-shield/v1', '/draft', array(
        'methods' => 'POST',
        'callback' => 'parva_shield_create_wordpress_draft',
        'permission_callback' => '__return_true',
    ));
}
add_action('rest_api_init', 'parva_shield_register_publish_route');

function parva_shield_create_wordpress_draft(WP_REST_Request $request) {
    $settings = parva_shield_settings();
    $token = isset($settings['token']) ? (string) $settings['token'] : '';
    if (!$token) {
        return new WP_REST_Response(array('message' => 'The Parva Shield connection credential is not configured.'), 401);
    }

    $timestamp = (string) $request->get_header('x-parva-timestamp');
    $signature = (string) $request->get_header('x-parva-signature');
    if (!ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300 || !preg_match('/^[a-f0-9]{64}$/', $signature)) {
        return new WP_REST_Response(array('message' => 'The signed request is missing or has expired.'), 401);
    }

    $raw_body = $request->get_body();
    $key = hash('sha256', $token);
    $expected = hash_hmac('sha256', $timestamp . '.' . $raw_body, $key);
    if (!hash_equals($expected, $signature)) {
        return new WP_REST_Response(array('message' => 'The request signature could not be verified.'), 401);
    }

    $payload = json_decode($raw_body, true);
    $submission_id = is_array($payload) && isset($payload['submission_id']) ? sanitize_text_field($payload['submission_id']) : '';
    $title = is_array($payload) && isset($payload['title']) ? sanitize_text_field($payload['title']) : '';
    $content = is_array($payload) && isset($payload['content']) ? wp_kses_post($payload['content']) : '';
    if (!$submission_id || !$title || !$content || !wp_is_uuid($submission_id)) {
        return new WP_REST_Response(array('message' => 'The submission details are incomplete or invalid.'), 400);
    }

    // An atomic option lock prevents two simultaneous retries from creating duplicate posts.
    $lock_key = '_parva_shield_publish_lock_' . md5($submission_id);
    $lock_time = (int) get_option($lock_key, 0);
    if ($lock_time && time() - $lock_time > 300) {
        delete_option($lock_key);
    }
    if (!add_option($lock_key, time(), '', false)) {
        return new WP_REST_Response(array('message' => 'A draft for this submission is already being processed. Please wait and retry.'), 409);
    }

    try {
    $post_id = 0;
    if (!empty($payload['existing_post_id'])) {
        $candidate = absint($payload['existing_post_id']);
        if ($candidate && get_post_meta($candidate, '_parva_shield_submission_id', true) === $submission_id) {
            $post_id = $candidate;
        }
    }
    if (!$post_id) {
        $indexed_post_id = absint(get_option(parva_shield_submission_index_key($submission_id), 0));
        if ($indexed_post_id && get_post_meta($indexed_post_id, '_parva_shield_submission_id', true) === $submission_id) {
            $post_id = $indexed_post_id;
        }
    }

    $post_data = array(
        'post_type' => 'post',
        'post_status' => 'draft',
        'post_title' => $title,
        'post_content' => $content,
    );
    if ($post_id) {
        $post_data['ID'] = $post_id;
        $saved_id = wp_update_post(wp_slash($post_data), true);
    } else {
        $saved_id = wp_insert_post(wp_slash($post_data), true);
    }
    if (is_wp_error($saved_id)) {
        return new WP_REST_Response(array('message' => $saved_id->get_error_message()), 500);
    }

    update_post_meta($saved_id, '_parva_shield_submission_id', $submission_id);
    update_post_meta($saved_id, '_parva_shield_source', 'parva_shield');
    update_option(parva_shield_submission_index_key($submission_id), (int) $saved_id, false);

    // Import only moderator-approved media supplied in the signed Parva Shield payload.
    $imported_media_ids = array();
    $media_errors = array();
    if (!empty($payload['media']) && is_array($payload['media'])) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $mime_extensions = array(
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
            'video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov',
        );
        foreach (array_slice($payload['media'], 0, 10) as $media_item) {
            if (!is_array($media_item) || empty($media_item['id']) || empty($media_item['url']) || empty($media_item['mime_type'])) {
                $media_errors[] = 'An approved media item was missing required details.';
                continue;
            }
            $media_id = sanitize_text_field($media_item['id']);
            $media_url = esc_url_raw($media_item['url']);
            $media_host = wp_parse_url($media_url, PHP_URL_HOST);
            $media_mime = sanitize_mime_type($media_item['mime_type']);
            // Signed media links must be HTTPS Supabase storage URLs; never fetch arbitrary hosts.
            if (!$media_id || !$media_host || wp_parse_url($media_url, PHP_URL_SCHEME) !== 'https' || !preg_match('/(^|\.)supabase\.co$/i', $media_host)) {
                $media_errors[] = 'An approved media URL was invalid or was not hosted by Supabase.';
                continue;
            }
            if (!isset($mime_extensions[$media_mime])) {
                $media_errors[] = 'An approved media item has an unsupported media type.';
                continue;
            }
            $indexed_attachment_id = absint(get_option(parva_shield_media_index_key($media_id), 0));
            if (!$indexed_attachment_id) {
                // Older releases did not maintain the option index. Search only
                // attachments already parented to this draft, then verify in PHP.
                $existing_attachment_ids = get_posts(array(
                    'post_type' => 'attachment',
                    'post_status' => 'inherit',
                    'post_parent' => $saved_id,
                    'numberposts' => -1,
                    'fields' => 'ids',
                ));
                foreach ($existing_attachment_ids as $candidate_attachment_id) {
                    if (get_post_meta($candidate_attachment_id, '_parva_shield_media_id', true) === $media_id) {
                        $indexed_attachment_id = (int) $candidate_attachment_id;
                        update_option(parva_shield_media_index_key($media_id), $indexed_attachment_id, false);
                        break;
                    }
                }
            }
            if ($indexed_attachment_id) {
                $attachment_id = $indexed_attachment_id;
                $existing_mime = get_post_mime_type($attachment_id);
                if (!$attachment_id || $existing_mime !== $media_mime || !wp_get_attachment_url($attachment_id)) {
                    $media_errors[] = 'An existing WordPress media attachment could not be verified.';
                    continue;
                }
                wp_update_post(array('ID' => $attachment_id, 'post_parent' => $saved_id));
                $imported_media_ids[] = $attachment_id;
                continue;
            }

            $temporary_file = download_url($media_url, 90);
            if (is_wp_error($temporary_file)) {
                $media_errors[] = 'WordPress could not download an approved media file: ' . $temporary_file->get_error_message();
                continue;
            }
            $downloaded_size = file_exists($temporary_file) ? (int) filesize($temporary_file) : 0;
            $detected_mime = function_exists('mime_content_type') ? mime_content_type($temporary_file) : '';
            if ($downloaded_size < 1 || $downloaded_size > 20 * 1024 * 1024 || $detected_mime !== $media_mime) {
                wp_delete_file($temporary_file);
                $media_errors[] = 'The downloaded media file was empty, too large, or its file type did not match the approved upload.';
                continue;
            }

            $original_name = !empty($media_item['title']) ? sanitize_file_name($media_item['title']) : 'parva-shield-media';
            $extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
            if (!$extension || !in_array($extension, array($mime_extensions[$media_mime], ($media_mime === 'image/jpeg' ? 'jpeg' : $mime_extensions[$media_mime])), true)) {
                $original_name = pathinfo($original_name, PATHINFO_FILENAME) . '.' . $mime_extensions[$media_mime];
            }
            $file_array = array('name' => $original_name, 'tmp_name' => $temporary_file, 'type' => $media_mime);
            $attachment_id = media_handle_sideload($file_array, $saved_id);
            if (is_wp_error($attachment_id)) {
                wp_delete_file($temporary_file);
                $media_errors[] = 'WordPress could not register an approved media file: ' . $attachment_id->get_error_message();
                continue;
            }
            $registered_mime = get_post_mime_type($attachment_id);
            $registered_url = wp_get_attachment_url($attachment_id);
            if ($registered_mime !== $media_mime || !$registered_url) {
                wp_delete_attachment($attachment_id, true);
                $media_errors[] = 'WordPress registered an attachment with an unexpected media type.';
                continue;
            }
            update_post_meta($attachment_id, '_parva_shield_media_id', $media_id);
            update_post_meta($attachment_id, '_parva_shield_submission_id', $submission_id);
            update_option(parva_shield_media_index_key($media_id), (int) $attachment_id, false);
            $imported_media_ids[] = (int) $attachment_id;
        }
    }
    update_post_meta($saved_id, '_parva_shield_media_attachment_ids', $imported_media_ids);

    // Keep approved attachments visible in the draft body as well as in the Media Library.
    $draft_content = $content;
    foreach ($imported_media_ids as $attachment_id) {
        $attachment_url = wp_get_attachment_url($attachment_id);
        if (!$attachment_url) { continue; }
        $attachment_mime = get_post_mime_type($attachment_id);
        if (is_string($attachment_mime) && strpos($attachment_mime, 'image/') === 0) {
            $draft_content .= "\n\n" . wp_get_attachment_image($attachment_id, 'large', false, array('class' => 'parva-shield-submission-image'));
        } elseif (is_string($attachment_mime) && strpos($attachment_mime, 'video/') === 0) {
            // Store an actual Gutenberg core/video block, tied to the WordPress attachment.
            // The attachment URL is the canonical URL returned by WordPress, not the source URL.
            $video_block = '<!-- wp:video ' . wp_json_encode(array('id' => (int) $attachment_id)) . " -->\n";
            $video_block .= '<figure class="wp-block-video"><video controls src="' . esc_url($attachment_url) . '"></video></figure>';
            $video_block .= "\n<!-- /wp:video -->";
            $draft_content .= "\n\n" . $video_block;
        }
    }
    $content_update = wp_update_post(array('ID' => $saved_id, 'post_content' => wp_slash($draft_content)), true);
    if (is_wp_error($content_update)) {
        return new WP_REST_Response(array('message' => 'The WordPress draft was created, but approved media could not be added to its content.'), 500);
    }
    if (!empty($media_errors)) {
        return new WP_REST_Response(array(
            'message' => 'The WordPress draft was created, but one or more approved media files could not be imported: ' . implode(' ', $media_errors),
            'post_id' => (int) $saved_id,
            'media_imported' => count($imported_media_ids),
            'media_errors' => $media_errors,
        ), 422);
    }
    return new WP_REST_Response(array(
        'created' => true,
        'post_id' => (int) $saved_id,
        'status' => 'draft',
        'edit_url' => get_edit_post_link($saved_id, 'raw'),
    ), 200);
    } finally {
        delete_option($lock_key);
    }
}
