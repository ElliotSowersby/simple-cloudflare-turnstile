<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build a transient key from the Turnstile token in the current POST.
 *
 * While the reCAPTCHA failsafe is in use there is no Turnstile token, so the posted reCAPTCHA response
 * (also single-use) stands in for it. Without it, a check that already passed would verify the spent
 * reCAPTCHA response a second time, and fail.
 *
 * @param string $key   Verification key, e.g. 'cfturnstile_checkout_checked'.
 * @param string $token Optional. Explicit token value (e.g. from block checkout extensions data). Falls back to $_POST['cf-turnstile-response'], then to the reCAPTCHA failsafe response.
 * @return string|false Transient key, or false if no token is present.
 */
function cfturnstile_transient_key( $key, $token = '' ) {
	if ( empty( $token ) ) {
		$token = isset( $_POST['cf-turnstile-response'] ) ? sanitize_text_field( $_POST['cf-turnstile-response'] ) : '';
	}
	if ( empty( $token )
		&& isset( $_POST['cfturnstile_failsafe'], $_POST['g-recaptcha-response'] )
		&& 'recaptcha' === $_POST['cfturnstile_failsafe']
		&& is_string( $_POST['g-recaptcha-response'] ) ) {
		$recaptcha = sanitize_text_field( wp_unslash( $_POST['g-recaptcha-response'] ) );
		if ( '' !== $recaptcha ) {
			$token = 'recaptcha:' . $recaptcha;
		}
	}
	if ( $token ) {
		return 'cft_' . substr( md5( $key . '_t' . $token ), 0, 20 );
	}

	return false;
}

/**
 * Store a verification flag tied to the current Turnstile token.
 *
 * Uses a short-lived transient keyed to the token so each token can only
 * be used once. Turnstile tokens are single-use by design.
 *
 * @param string $key    Verification key, e.g. 'cfturnstile_checkout_checked'.
 * @param string $token  Optional. Explicit token value for contexts where the token is not in $_POST (e.g. block checkout).
 * @param int    $expire Optional. Transient TTL in seconds. Default 10.
 */
function cfturnstile_set_verified( $key, $token = '', $expire = 10 ) {
	$transient_key = cfturnstile_transient_key( $key, $token );
	if ( $transient_key ) {
		set_transient( $transient_key, 1, $expire );
	}
}

/**
 * Check whether a verification flag is set for the current Turnstile token.
 *
 * @param string $key   Verification key, e.g. 'cfturnstile_checkout_checked'.
 * @param string $token Optional. Explicit token value for contexts where the token is not in $_POST (e.g. block checkout).
 * @return bool
 */
function cfturnstile_get_verified( $key, $token = '' ) {
	$transient_key = cfturnstile_transient_key( $key, $token );
	if ( $transient_key ) {
		return (bool) get_transient( $transient_key );
	}
	return false;
}

/**
 * Clear a verification flag.
 *
 * @param string $key   Verification key.
 * @param string $token Optional. Explicit token value for contexts where the token is not in $_POST (e.g. block checkout).
 */
function cfturnstile_clear_verified( $key, $token = '' ) {
	$transient_key = cfturnstile_transient_key( $key, $token );
	if ( $transient_key ) {
		delete_transient( $transient_key );
	}
}

/**
 * Use up a verification flag: true for one request only.
 *
 * Reading the flag and then clearing it are two steps, so requests sent at the same moment could
 * all read it before the first one cleared it. Here the delete is the claim: delete_transient()
 * only returns true for the request that actually removed the flag, and the rest get false.
 *
 * @param string $key   Verification key.
 * @param string $token Optional. Explicit token value for contexts where the token is not in $_POST.
 * @return bool True if the flag was set and this request is the one that used it up.
 */
function cfturnstile_take_verified( $key, $token = '' ) {
	$transient_key = cfturnstile_transient_key( $key, $token );
	if ( ! $transient_key ) {
		return false;
	}
	// Read first, so an expired flag still left in the database does not count.
	if ( ! get_transient( $transient_key ) ) {
		return false;
	}
	return (bool) delete_transient( $transient_key );
}
