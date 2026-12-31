<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Whether Turnstile protects the Ultimate Member login form.
 * Always on while "WordPress Login" covers every login form (not wp-login.php only),
 * as UM checks the password through the "authenticate" filter and would otherwise fail the WP login check.
 *
 * @return bool
 */
function cfturnstile_um_login_enabled() {
  if ( get_option( 'cfturnstile_um_login' ) ) {
    return true;
  }
  return get_option( 'cfturnstile_login' ) && ! get_option( 'cfturnstile_login_only', 0 );
}

// Get turnstile field: Ultimate Member
if(cfturnstile_um_login_enabled()) { add_action('um_after_login_fields','cfturnstile_field_um_login'); }
if(get_option('cfturnstile_um_register')) { add_action('um_after_register_fields','cfturnstile_field_um_register'); }
if(get_option('cfturnstile_um_password')) { add_action('um_after_password_reset_fields','cfturnstile_field_um_password'); }
function cfturnstile_field_um_login() { cfturnstile_field_show('#um-submit-btn', 'turnstileUMCallback', 'ultimate-member', '-um-login'); }
function cfturnstile_field_um_register() { cfturnstile_field_show('#um-submit-btn', 'turnstileUMCallback', 'ultimate-member', '-um-register'); }
function cfturnstile_field_um_password() { cfturnstile_field_show('#um-submit-btn', 'turnstileUMCallback', 'ultimate-member', '-um-password'); }

// Ultimate Member Check
if(cfturnstile_um_login_enabled()) { add_action( 'um_submit_form_errors_hook_login', 'cfturnstile_um_check', 5, 2 ); }
if(get_option('cfturnstile_um_register')) { add_action( 'um_submit_form_errors_hook__registration', 'cfturnstile_um_check', 20, 2 ); }
if(get_option('cfturnstile_um_password')) { add_action( 'um_reset_password_errors_hook', 'cfturnstile_um_check', 20, 2 ); }
function cfturnstile_um_check( $args, $form_data = array() ) {

  $is_login = cfturnstile_um_is_login_context( $form_data );
  $verified_key = cfturnstile_um_verified_key( $form_data );

  // Check if already validated in this request.
  // A pass is never stored across requests: UM fires each of these hooks once per submission,
  // so a stored flag would only let one token cover more logins, registrations or reset emails.
  if ( ! empty( $GLOBALS['cfturnstile_um_passed'][ $verified_key ] ) ) {
    return;
  }

  // Whitelisted
  if(cfturnstile_whitelisted()) {
    return;
  }

  // The Wordfence login check that ran just before this form was sent already verified this token (once only).
  if ( $is_login && cfturnstile_um_consume_wordfence_preflight( $args ) ) {
    $GLOBALS['cfturnstile_um_passed'][ $verified_key ] = true;
    $GLOBALS['cfturnstile_um_login_verified'] = true;
    return;
  }

  // Check
  if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
    $check = cfturnstile_check('', 'ultimate-member');
    $success = $check['success'];
    if($success != true) {
      UM()->form()->add_error( 'cfturnstile', cfturnstile_failed_message() );
      if ( $is_login ) {
        cfturnstile_um_block_login_validation();
      }
    } else {
      $GLOBALS['cfturnstile_um_passed'][ $verified_key ] = true;
      if ( $is_login ) {
        $GLOBALS['cfturnstile_um_login_verified'] = true;
      }
    }
  } else {
    UM()->form()->add_error( 'cfturnstile', cfturnstile_failed_message() );
    if ( $is_login ) {
      cfturnstile_um_block_login_validation();
    }
  }

}

function cfturnstile_um_block_login_validation() {
  remove_action( 'um_submit_form_errors_hook_login', 'um_submit_form_errors_hook_login' );
}

function cfturnstile_um_verified_key( $form_data = array() ) {
  $current_filter = current_filter();

  if ( cfturnstile_um_is_login_context( $form_data ) ) {
    return 'cfturnstile_um_login_checked';
  }

  if ( 'um_submit_form_errors_hook__registration' === $current_filter ) {
    return 'cfturnstile_um_register_checked';
  }

  if ( 'um_reset_password_errors_hook' === $current_filter ) {
    return 'cfturnstile_um_password_checked';
  }

  return 'cfturnstile_um_checked';
}

function cfturnstile_um_is_login_context( $form_data = array() ) {
  if ( 'um_submit_form_errors_hook_login' !== current_filter() ) {
    return false;
  }

  if ( is_array( $form_data ) && isset( $form_data['mode'] ) && 'login' !== $form_data['mode'] ) {
    return false;
  }

  return true;
}

/*
 * Wordfence Login Security preflight (e.g. "JDITC Add Wordfence 2FA to Ultimate Member").
 * The UM login form first sends the credentials and Turnstile response to wordfence_ls_authenticate,
 * where the WordPress login check spends the response, then submits the UM form with the same one.
 * Once that preflight has verified it with a correct password, the UM login check accepts it once more,
 * for that account only. The first UM submission uses it up, whether or not the login then succeeds.
 */
add_action( 'cfturnstile_wp_login_verified', 'cfturnstile_um_store_wordfence_preflight' );
function cfturnstile_um_store_wordfence_preflight( $user ) {
  if ( ! cfturnstile_um_login_enabled() || ! ( doing_action( 'wp_ajax_nopriv_wordfence_ls_authenticate' ) || doing_action( 'wp_ajax_wordfence_ls_authenticate' ) ) ) {
    return;
  }
  $key = cfturnstile_transient_key( 'cfturnstile_um_wordfence_preflight_' . $user->ID );
  if ( $key ) {
    set_transient( $key, 1, 5 * MINUTE_IN_SECONDS ); // As long as a Turnstile token is valid.
  }
}

function cfturnstile_um_consume_wordfence_preflight( $submitted_data ) {
  if ( ! class_exists( '\WordfenceLS\Controller_WordfenceLS' ) || ! is_array( $submitted_data ) ) {
    return false;
  }
  // The account, found from the same fields UM's own login check uses.
  $user = false;
  foreach ( array( 'username', 'user_email', 'user_login' ) as $field ) {
    if ( isset( $submitted_data[ $field ] ) ) {
      $login = $submitted_data[ $field ];
      if ( is_string( $login ) && '' !== $login ) {
        $user = get_user_by( is_email( $login ) ? 'email' : 'login', $login );
      }
      break;
    }
  }
  $key = $user ? cfturnstile_transient_key( 'cfturnstile_um_wordfence_preflight_' . $user->ID ) : false;
  // get_transient() first, as it refuses an expired pass that delete_transient() alone would still remove.
  // Only the request whose delete removes it gets through, so submissions sent together can't share it.
  return $key && get_transient( $key ) && delete_transient( $key );
}

// For add-ons such as the one above to check with function_exists() before reusing the preflight's response.
function cfturnstile_um_wordfence_preflight_supported() {
  return true;
}

// Skip the WP login check for the authenticate call UM makes while checking the password, once UM's own check has passed in this request.
add_filter( 'cfturnstile_wp_login_checks', 'cfturnstile_um_skip_wp_login_check', 10, 1 );
function cfturnstile_um_skip_wp_login_check( $skip ) {
  if ( $skip ) {
    return $skip;
  }

  if ( ! empty( $GLOBALS['cfturnstile_um_login_verified'] ) && cfturnstile_um_login_enabled() && doing_action( 'um_submit_form_errors_hook_login' ) ) {
    unset( $GLOBALS['cfturnstile_um_login_verified'] );
    return true;
  }

  return $skip;
}

// Show the Turnstile error from the WP login check as it is, instead of UM's "Password is incorrect" message.
add_filter( 'um_custom_authenticate_error_codes', 'cfturnstile_um_authenticate_error_codes' );
function cfturnstile_um_authenticate_error_codes( $codes ) {
  $codes   = is_array( $codes ) ? $codes : array();
  $codes[] = 'cfturnstile_error';
  return $codes;
}

// Show the error above the widget on the register and password reset forms.
// Ultimate Member prints form errors itself on the login form only.
if(get_option('cfturnstile_um_register')) { add_action('um_after_register_fields','cfturnstile_um_error_message', 9); }
if(get_option('cfturnstile_um_password')) { add_action('um_after_password_reset_fields','cfturnstile_um_error_message', 9); }
function cfturnstile_um_error_message( $args = array() ) {
  if ( ! function_exists( 'UM' ) || ! UM()->form()->has_error( 'cfturnstile' ) ) {
    return;
  }
  // Another Ultimate Member form on this page was the one submitted.
  if ( ! empty( UM()->form()->processing ) && is_array( $args ) && isset( $args['form_id'] ) && is_numeric( $args['form_id'] )
    && absint( $args['form_id'] ) !== absint( UM()->form()->processing ) ) {
    return;
  }
  echo '<p class="um-notice err um-error-code-cfturnstile">' . wp_kses_post( cfturnstile_failed_message() ) . '</p>';
}
