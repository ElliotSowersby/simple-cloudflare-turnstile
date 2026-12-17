<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get turnstile field: EDD Login
function cfturnstile_field_edd_login() { cfturnstile_field_show('#edd_login_submit', 'turnstileEDDLoginCallback', 'edd-login', '-edd-login'); }

// Get turnstile field: EDD Register
function cfturnstile_field_edd_register() { cfturnstile_field_show('#edd_register_form .edd-submit', 'turnstileEDDRegisterCallback', 'edd-register', '-edd-register'); }

// Get turnstile field: EDD Checkout
function cfturnstile_field_edd_checkout() {
    $guest = esc_attr( get_option('cfturnstile_edd_guest_only') );
	if( !$guest || ( $guest && !is_user_logged_in() ) ) {
        cfturnstile_field_show('', '', 'edd-checkout', '-edd-checkout');
    }
}

// EDD Checkout Check
if(get_option('cfturnstile_edd_checkout')) {
	add_action('edd_purchase_form_before_submit', 'cfturnstile_field_edd_checkout', 10);
	add_action('edd_pre_process_purchase', 'cfturnstile_edd_checkout_check');
	function cfturnstile_edd_checkout_check() {
		// Check if already validated (cache-friendly, no PHP session)
		if( cfturnstile_get_verified( 'cfturnstile_edd_checkout_checked' ) ) {
			cfturnstile_clear_verified( 'cfturnstile_edd_checkout_checked' );
			$GLOBALS['cfturnstile_edd_checkout_passed'] = true;
			return;
		}
		// Get guest only
		$guest = esc_attr( get_option('cfturnstile_edd_guest_only') );
		// Check (with or without edd-process-checkout-nonce: EDD only logs a missing nonce, so leaving it out must not skip)
		if( !$guest || ( $guest && !is_user_logged_in() ) ) {
			$check = cfturnstile_check('', 'edd-checkout');
			$success = $check['success'];
			if($success != true) {
				edd_set_error( 'cfturnstile_error', cfturnstile_failed_message() );
			} else {
				$GLOBALS['cfturnstile_edd_checkout_passed'] = true;
				cfturnstile_set_verified( 'cfturnstile_edd_checkout_checked' );
			}
		}
	}
}

// EDD Login Check
if(get_option('cfturnstile_edd_login')) {
	if(empty(get_option('cfturnstile_tested')) || get_option('cfturnstile_tested') == 'yes') {
		add_action('edd_login_fields_after','cfturnstile_field_edd_login');
		add_action('authenticate', 'cfturnstile_edd_login_check', 21, 1);
		function cfturnstile_edd_login_check($user){
			// Checkout logins are left to the checkout checks, but EDD's own login handler is always checked:
			// an AJAX request can make edd_is_checkout() true by posting current_page.
			if(isset($_POST['edd_login_nonce']) && ( doing_action( 'edd_user_login' ) || !edd_is_checkout() )) {
				$check = cfturnstile_check('', 'edd-login');
				$success = $check['success'];
				if($success != true) {
					wp_die( '<p><strong>' . esc_html__( 'ERROR:', 'simple-cloudflare-turnstile' ) . '</strong> ' . cfturnstile_failed_message() . '</p>', 'simple-cloudflare-turnstile', array( 'response'  => 403, 'back_link' => 1, ) );
				}
			}
			return $user;
		}
	}
}

// EDD Default Login Check
add_filter('cfturnstile_wp_login_checks','cfturnstile_edd_default_login_check');
function cfturnstile_edd_default_login_check( $skip = false ) {
    // Return true while an EDD purchase process is logging the customer in, but only once this request passed the
    // EDD checkout check, or for the account EDD has just created. Anyone can post edd_action=purchase with credentials.
    // doing_action(), not did_action(): any edd_action can be fired on /wp-login.php, so did_action() would skip its login.
    return $skip || (
        ( doing_action( 'edd_purchase' ) || doing_action( 'wp_ajax_edd_process_checkout' ) || doing_action( 'wp_ajax_nopriv_edd_process_checkout' )
            || doing_action( 'wp_ajax_edds_process_purchase_form' ) || doing_action( 'wp_ajax_nopriv_edds_process_purchase_form' )
            || doing_action( 'edd_straight_to_gateway' ) || doing_action( 'edd_free_download_process' ) )
        && ( ! empty( $GLOBALS['cfturnstile_edd_checkout_passed'] ) || ! empty( $GLOBALS['cfturnstile_edd_new_user_login'] ) )
    );
}
// EDD passes the ID of the account it has just created, and 0 for a typed username and password
add_action( 'edd_pre_log_user_in', 'cfturnstile_edd_pre_log_user_in', 10, 1 );
function cfturnstile_edd_pre_log_user_in( $user_id ) {
    $GLOBALS['cfturnstile_edd_new_user_login'] = $user_id > 0 && did_action( 'user_register' );
}

// EDD Login Form: with the EDD Login check off, the WP login check verifies it (unless set to wp-login.php only), so show the widget.
if ( ! function_exists( 'cfturnstile_edd_login_check' ) && get_option( 'cfturnstile_login' ) && ! get_option( 'cfturnstile_login_only', 0 ) ) {
    add_action( 'edd_login_fields_after', 'cfturnstile_field_edd_login' );
}

// EDD Login Form: skip the WP login check only inside EDD's own login handler (edd_action=user_login), and only while
// the EDD Login check above verifies it. A public edd_login_nonce must never skip any other login.
// Also skip inside EDD's registration handler, which only logs in the account it has just created.
add_filter('cfturnstile_wp_login_checks', 'cfturnstile_edd_skip_wp_login_check', 10, 1);
function cfturnstile_edd_skip_wp_login_check( $skip ) {
    if (
        function_exists( 'cfturnstile_edd_login_check' )
        && doing_action( 'edd_user_login' )
        && isset( $_POST['edd_login_nonce'] )
        && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['edd_login_nonce'] ) ), 'edd-login-nonce' )
    ) {
        return true;
    }
    if ( doing_action( 'edd_user_register' ) ) {
        return true;
    }
    return $skip;
}

// EDD Register Check
if(get_option('cfturnstile_edd_register')) {
	add_action('edd_register_form_fields_before_submit','cfturnstile_field_edd_register');
	add_action('edd_process_register_form', 'cfturnstile_edd_register_check', 10);
	function cfturnstile_edd_register_check() {
		// Always checked: this hook only fires in EDD's own registration handler (checkout registration doesn't use it),
		// and an AJAX request can make edd_is_checkout() true by posting current_page.
		$check = cfturnstile_check('', 'edd-register');
		$success = $check['success'];
		if($success != true) {
			edd_set_error( 'cfturnstile_error', cfturnstile_failed_message() );
		}
	}
}