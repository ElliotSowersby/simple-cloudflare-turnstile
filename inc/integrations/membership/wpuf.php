<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*
* Get the field
*/
function cfturnstile_field_wpuf() {
    cfturnstile_field_show('.wpuf-form input[type=submit]', 'turnstileWPUFCallback', 'wp-user-frontend', '-' . wp_rand());
}

/* 
* Login
*/
// The login form isn't inside a ".wpuf-form" element. Its button has the WordPress "wp-submit" ID.
function cfturnstile_field_wpuf_login() {
    cfturnstile_field_show('.wpuf-login-form #wp-submit', 'turnstileWPCallback', 'wp-user-frontend', '-' . wp_rand());
}
if(get_option('cfturnstile_login')) {
    add_action('wpuf_login_form_bottom','cfturnstile_field_wpuf_login');
    add_filter('wpuf_process_login_errors', 'cfturnstile_wpuf_hold_recaptcha_response', 999);
    add_filter('wpuf_login_credentials', 'cfturnstile_wpuf_restore_recaptcha_response', 0);
}

/**
 * Login with the reCAPTCHA failsafe: keep the reCAPTCHA response away from WP User Frontend's own check.
 *
 * WP User Frontend's login handler verifies any posted "g-recaptcha-response" with its own reCAPTCHA keys, even
 * while its own login reCAPTCHA is off, and stops the request before the WordPress login check runs. The response
 * is set aside here (this filter runs before that check) and put back right before wp_signon(), where the
 * WordPress login check verifies it as usual.
 *
 * @param WP_Error $validation_error Errors collected by WP User Frontend so far. Returned unchanged.
 * @return WP_Error
 */
function cfturnstile_wpuf_hold_recaptcha_response( $validation_error ) {
    if (
        isset( $_POST['cfturnstile_failsafe'], $_POST['g-recaptcha-response'] )
        && 'recaptcha' === $_POST['cfturnstile_failsafe']
        && is_string( $_POST['g-recaptcha-response'] )
        && get_option('cfturnstile_failover')
        && 'recaptcha' === get_option('cfturnstile_failsafe_type', 'allow')
        && function_exists('wpuf_get_option')
        && 'on' !== wpuf_get_option( 'login_form_recaptcha', 'wpuf_profile', 'off' ) // Its own login reCAPTCHA is on: that check is wanted.
    ) {
        $GLOBALS['cfturnstile_wpuf_recaptcha_response'] = $_POST['g-recaptcha-response'];
        unset( $_POST['g-recaptcha-response'] );
    }
    return $validation_error;
}

/**
 * Put the reCAPTCHA failsafe response back, right before WP User Frontend calls wp_signon().
 *
 * @param array $credentials The login credentials. Returned unchanged.
 * @return array
 */
function cfturnstile_wpuf_restore_recaptcha_response( $credentials ) {
    if ( isset( $GLOBALS['cfturnstile_wpuf_recaptcha_response'] ) ) {
        $_POST['g-recaptcha-response'] = $GLOBALS['cfturnstile_wpuf_recaptcha_response'];
        unset( $GLOBALS['cfturnstile_wpuf_recaptcha_response'] );
    }
    return $credentials;
}

/*
* Register
*/
if(get_option('cfturnstile_wpuf_register')) {
    add_action('wpuf_reg_form_bottom','cfturnstile_field_wpuf');
    add_action( 'wpuf_process_registration_errors', 'cfturnstile_wpuf_check_register', 10, 1 );
}
// Function to check register
function cfturnstile_wpuf_check_register( $validation_error ) {
    if(!cfturnstile_whitelisted()) {
        if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
            $check = cfturnstile_check('', 'wp-user-frontend');
            $success = $check['success'];
            if($success != true) {
                $validation_error->add( 'cfturnstile_error', cfturnstile_failed_message() );
            } else {
                $nonce = wp_create_nonce( 'cfturnstile_login_check' );
            }
        } else {
            $validation_error->add( 'cfturnstile_error', cfturnstile_failed_message() );
        }
    }
    return $validation_error;
}
  
/*
* Password Reset
*/
if(get_option('cfturnstile_reset')) {
    remove_action('lostpassword_post','cfturnstile_wp_reset_check', 10, 1);
    add_action('lostpassword_post','cfturnstile_wpuf_check_reset', 20, 1);
}
/**
 * Whether the lost password check should leave this request alone.
 *
 * This check replaces the WordPress one, but it runs on every "lostpassword_post", which also fires
 * when retrieve_password() is called for reasons that have no widget.
 *
 * @return bool
 */
function cfturnstile_wpuf_skip_reset_check() {
    // WP User Frontend's login widget sends its lost password form to admin-ajax.php. That form has the widget, so it is checked.
    if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && 'wpuf_lost_password' === $_REQUEST['action'] ) {
        return false;
    }

    // A signed-in user sending a reset link from wp-admin: Users > "Send password reset", or "Send Reset Link" on a profile.
    if ( is_admin() && is_user_logged_in() ) {
        return true;
    }

    // A WooCommerce lost password submission is cfturnstile_woo_reset_check()'s to handle. Checking here as well
    // would spend the single-use token twice.
    if ( function_exists('cfturnstile_is_woo_lost_password_request') && cfturnstile_is_woo_lost_password_request() ) {
        return true;
    }

    return false;
}

/**
 * Check the lost password forms: WordPress, WP User Frontend's page and its login widget.
 *
 * @param WP_Error|null $errors Passed by the login widget and WordPress, not by WP User Frontend's page.
 */
function cfturnstile_wpuf_check_reset( $errors = null ) {
    if ( cfturnstile_wpuf_skip_reset_check() ) {
        return;
    }
    if(!cfturnstile_whitelisted()) {
        $check = cfturnstile_check('', 'wordpress-reset');
        $success = $check['success'];
        if($success != true) {
            // The login widget shows these errors; a wp_die() page there would leave its form with no message.
            if ( wp_doing_ajax() && is_wp_error( $errors ) ) {
                $errors->add( 'cfturnstile_error', cfturnstile_failed_message() );
                return;
            }
            wp_die( '<p><strong>' . esc_html__( 'ERROR:', 'simple-cloudflare-turnstile' ) . '</strong> ' . cfturnstile_failed_message() . '</p>', 'simple-cloudflare-turnstile', array( 'response'  => 403, 'back_link' => 1, ) );
        } else {
            $nonce = wp_create_nonce( 'cfturnstile_login_check' );
        }
    }
}

/*
* Forms
*/
if(get_option('cfturnstile_wpuf_forms')) {
    add_action('wpuf_add_post_form_bottom','cfturnstile_field_wpuf_form');
    add_action( 'wpuf_add_post_validate', 'cfturnstile_wpuf_check', 20 );
}
// Function to check forms
function cfturnstile_wpuf_check() {
    if(!cfturnstile_whitelisted()) {
        $check = cfturnstile_check('', 'wp-user-frontend');
        $success = $check['success'];
        if($success != true) {
            $errors = cfturnstile_failed_message();
        }
    }
    if(empty($errors)) { return; }
    return $errors;
}
// Function to add field
function cfturnstile_field_wpuf_form() {
    ?>
    <li class="wpuf-el post_content">
        <div class="wpuf-label"></div>
        <div class="wpuf-fields">
            <?php cfturnstile_field_show('.wpuf-form input[type=submit]', 'turnstileWPUFCallback', 'wp-user-frontend', '-' . wp_rand()); ?>
        </div>
    </li>
    <?php
}
