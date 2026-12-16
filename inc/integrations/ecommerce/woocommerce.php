<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Get turnstile field: Woo Login
function cfturnstile_field_woo_login() {
	if(empty(get_option('cfturnstile_tested')) || get_option('cfturnstile_tested') == 'yes') {
		$unique_id = cfturnstile_request_unique_id('woo-login');
		cfturnstile_field_show('.woocommerce-form-login__submit', 'turnstileWooLoginCallback', 'woocommerce-login-' . $unique_id, '-woo-login-' . $unique_id, 'sct-woocommerce-login');
	}
}

// Get turnstile field: Woo Register
function cfturnstile_field_woo_register() {
	$unique_id = cfturnstile_request_unique_id('woo-register');
	cfturnstile_field_show('.woocommerce-form-register__submit', 'turnstileWooRegisterCallback', 'woocommerce-register-' . $unique_id, '-woo-register-' . $unique_id, 'sct-woocommerce-register');
}

// Get turnstile field: Woo Reset
function cfturnstile_field_woo_reset() {
	$unique_id = cfturnstile_request_unique_id('woo-reset');
	cfturnstile_field_show('.woocommerce-ResetPassword .button', 'turnstileWooResetCallback', 'woocommerce-reset-' . $unique_id, '-woo-reset-' . $unique_id, 'sct-woocommerce-reset');
}

// Get turnstile field: Woo Account Details
function cfturnstile_field_woo_account() {
	$unique_id = cfturnstile_request_unique_id('woo-account');
	cfturnstile_field_show('.woocommerce-EditAccountForm button[name=save_account_details], .woocommerce-EditAccountForm input[name=save_account_details]', 'turnstileWooAccountCallback', 'woocommerce-account-' . $unique_id, '-woo-account-' . $unique_id, 'sct-woocommerce-account');
}

/**
 * Whether the checkout widget has already been handled on this request.
 *
 * @param bool $mark  Set the flag.
 * @param bool $reset Clear the flag.
 * @return bool
 */
function cfturnstile_checkout_widget_rendered( $mark = false, $reset = false ) {
	static $rendered = false;
	if ( $reset ) {
		$rendered = false;
	}
	if ( $mark ) {
		$rendered = true;
	}
	return $rendered;
}

/**
 * Whether this request is a WooCommerce lost password submission.
 *
 * @return bool
 */
function cfturnstile_is_woo_lost_password_request() {
	if ( ! isset( $_POST['wc_reset_password'], $_POST['user_login'] ) ) {
		return false;
	}

	if ( isset( $_REQUEST['woocommerce-lost-password-nonce'] ) ) {
		$nonce = $_REQUEST['woocommerce-lost-password-nonce'];
	} elseif ( isset( $_REQUEST['_wpnonce'] ) ) {
		$nonce = $_REQUEST['_wpnonce'];
	} else {
		return false;
	}

	return (bool) wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), 'lost_password' );
}

/**
 * Whether this is the order-pay or order-received endpoint, which must not get the checkout widget.
 *
 * @return bool
 */
function cfturnstile_is_checkout_endpoint_page() {
	if ( ! function_exists( 'is_wc_endpoint_url' ) ) {
		return false;
	}
	return ( is_wc_endpoint_url( 'order-pay' ) || is_wc_endpoint_url( 'order-received' ) );
}

/**
 * Whether the checkout template is being rendered as a partial, e.g. by Divi's Checkout modules.
 *
 * @return bool
 */
function cfturnstile_is_partial_checkout_render() {
	$partial = false;

	$divi_partial_filters = array(
		array( 'ET_Builder_Module_Woocommerce_Checkout_Billing', 'swap_template' ),
		array( 'ET_Builder_Module_Woocommerce_Checkout_Shipping', 'swap_template' ),
		array( 'ET_Builder_Module_Woocommerce_Checkout_Additional_Info', 'swap_template' ),
		array( 'ET_Builder_Module_Woocommerce_Checkout_Order_Details', 'swap_template' ),
		array( 'ET_Builder_Module_Woocommerce_Checkout_Order_Details', 'swap_template_fe' ),
	);
	foreach ( $divi_partial_filters as $filter ) {
		if ( false !== has_filter( 'wc_get_template', $filter ) ) {
			$partial = true;
			break;
		}
	}

	return (bool) apply_filters( 'cfturnstile_is_partial_checkout_render', $partial );
}

// Get turnstile field: Woo Checkout
function cfturnstile_field_checkout() {
	if(is_wc_endpoint_url('order-received')) {
		return;
	}

	if ( cfturnstile_checkout_widget_rendered() ) {
		return;
	}
	cfturnstile_checkout_widget_rendered( true );

	$guest_only = esc_attr( get_option('cfturnstile_guest_only') );
	if( !$guest_only || ($guest_only && !is_user_logged_in()) ) {
		// Only output the spacer if there is a widget
		ob_start();
		cfturnstile_field_show('', '', 'woocommerce-checkout', '-woo-checkout');
		$field = ob_get_clean();

		if ( '' === trim( $field ) ) {
			return;
		}

		// Failsafe reCAPTCHA on the block checkout needs its response passed to the Store API
		if ( false !== strpos( $field, 'g-recaptcha' ) && cfturnstile_is_block_based_checkout() ) {
			$field .= cfturnstile_woo_block_recaptcha_script();
		}

		if(get_option('cfturnstile_woo_checkout_pos') == "afterpay") {
			echo "<br/>";
		}
		echo $field; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup built and escaped by cfturnstile_field_show().
	}
}

// Render after checkout block
function cfturnstile_render_post_block($block_content) {
	if ( cfturnstile_is_checkout_endpoint_page() ) {
		return $block_content;
	}
	return $block_content . cfturnstile_get_checkout_field();
}

// Render before checkout block
function cfturnstile_render_pre_block($block_content) {
	if ( cfturnstile_is_checkout_endpoint_page() ) {
		return $block_content;
	}
	return cfturnstile_get_checkout_field() . $block_content;
}

/**
 * The checkout widget markup as a string. Empty once already handled on this request.
 *
 * @return string
 */
function cfturnstile_get_checkout_field() {
	ob_start();
	cfturnstile_field_checkout();
	return ob_get_clean();
}

/**
 * Check if the current request is a non-checkout WooCommerce AJAX call.
 *
 * @return bool True if the request is a wc-ajax call that is not placing an order.
 */
function cfturnstile_is_non_checkout_ajax() {
	// Never skip once an order is being placed
	if ( did_action( 'woocommerce_before_checkout_process' ) ) {
		return false;
	}

	$wc_ajax = isset( $_GET['wc-ajax'] ) ? sanitize_text_field( wp_unslash( $_GET['wc-ajax'] ) ) : '';
	if ( $wc_ajax && $wc_ajax !== 'checkout' ) {
		return true;
	}
	return false;
}

/**
 * Whether a gateway halted this checkout to run 3DS before resubmitting the same form.
 *
 * @return bool
 */
function cfturnstile_woo_checkout_deferred_by_gateway() {
	$markers = apply_filters( 'cfturnstile_woo_deferred_checkout_markers', array(
		'globalpayments_gpapi_checkout_validated', // GlobalPayments GPAPI, 3DS enabled.
	) );

	if ( ! is_array( $markers ) || empty( $markers ) || ! function_exists( 'wc_get_notices' ) || ! function_exists( 'WC' ) || ! WC()->session ) {
		return false;
	}

	$notices = wc_get_notices( 'error' );
	if ( empty( $notices ) ) {
		return false;
	}

	foreach ( $notices as $notice ) {
		// WooCommerce 3.9+ stores notices as arrays, older versions as plain strings.
		$message = ( is_array( $notice ) && isset( $notice['notice'] ) ) ? $notice['notice'] : $notice;
		if ( ! is_string( $message ) ) {
			continue;
		}
		foreach ( $markers as $marker ) {
			if ( $marker && false !== strpos( $message, $marker ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Whether a checkout verification flag has already been cleared on this request.
 *
 * @param string $key  Verification key, e.g. 'cfturnstile_checkout_checked'.
 * @param bool   $mark Set the flag.
 * @return bool
 */
function cfturnstile_checkout_clear_handled( $key, $mark = false ) {
	static $handled = array();
	if ( $mark ) {
		$handled[ $key ] = true;
	}
	return ! empty( $handled[ $key ] );
}

/**
 * Last-resort clear for the classic checkout pass.
 */
function cfturnstile_woo_checkout_shutdown_clear() {
	if ( cfturnstile_checkout_clear_handled( 'cfturnstile_checkout_checked' ) ) {
		return;
	}
	cfturnstile_clear_verified( 'cfturnstile_checkout_checked' );
}

/**
 * Last-resort clear for the block checkout pass.
 */
function cfturnstile_woo_block_checkout_shutdown_clear() {
	if ( cfturnstile_checkout_clear_handled( 'cfturnstile_block_checkout_checked' ) ) {
		return;
	}
	global $cfturnstile_block_checkout_token, $cfturnstile_block_checkout_key;
	if ( ! empty( $cfturnstile_block_checkout_token ) ) {
		cfturnstile_clear_verified( $cfturnstile_block_checkout_key, $cfturnstile_block_checkout_token );
	}
}

/**
 * Verification key for the block checkout pass, tied to the shopper's session so a token that
 * passed in one session can't skip the check in another while that request is still running.
 *
 * @return string
 */
function cfturnstile_woo_block_checkout_verified_key() {
	$session = ( function_exists( 'WC' ) && WC()->session ) ? (string) WC()->session->get_customer_id() : '';
	return 'cfturnstile_block_checkout_checked_' . $session;
}

/**
 * Whether a block checkout order with no token can go ahead. Whitelisted visitors get no widget,
 * and neither does anyone while the failsafe is active, so they have no token to send.
 *
 * @param array|null $extensions Store API extension data.
 * @return bool
 */
function cfturnstile_woo_block_checkout_without_token( $extensions ) {
	if ( cfturnstile_whitelisted() || apply_filters( 'cfturnstile_widget_disable', false ) ) {
		return true;
	}

	// Failsafe, only while Cloudflare is down, as on the classic checkout
	if ( ! get_option( 'cfturnstile_failover' ) || ! cfturnstile_is_cloudflare_down() ) {
		return false;
	}
	if ( 'recaptcha' === get_option( 'cfturnstile_failsafe_type', 'allow' ) ) {
		$response = ( is_array( $extensions ) && isset( $extensions['simple-cloudflare-turnstile']['recaptcha'] ) ) ? $extensions['simple-cloudflare-turnstile']['recaptcha'] : '';
		$check    = cfturnstile_verify_recaptcha( (string) $response, 'woocommerce-checkout' );
		return ! empty( $check['success'] );
	}
	return true;
}

/**
 * Failsafe reCAPTCHA on the block checkout: the Store API only sends extension data, so copy the
 * reCAPTCHA response into it when Place Order is clicked.
 *
 * @return string
 */
function cfturnstile_woo_block_recaptcha_script() {
	return '<script data-cfasync="false">(function(w,d){if(w.cfturnstileWooRecaptcha)return;w.cfturnstileWooRecaptcha=1;d.addEventListener("click",function(e){if(!e.target||!e.target.closest||!e.target.closest(".wc-block-components-checkout-place-order-button"))return;var r=d.querySelector(".wp-block-woocommerce-checkout textarea[name=g-recaptcha-response], .wc-block-checkout textarea[name=g-recaptcha-response]"),s=w.wp&&w.wp.data&&w.wp.data.dispatch("wc/store/checkout");if(!r||!s)return;if(typeof s.setExtensionData==="function"){s.setExtensionData("simple-cloudflare-turnstile",{token:"",recaptcha:r.value});}else if(typeof s.__internalSetExtensionData==="function"){s.__internalSetExtensionData("simple-cloudflare-turnstile",{token:"",recaptcha:r.value});}},true);})(window,document);</script>';
}

// Woo Checkout Check
if(get_option('cfturnstile_woo_checkout')) {
	// WooCommerce Checkout
	// CheckoutWC: Only hook when CheckoutWC templates are enabled
	$cfturnstile_cfw_checkout = ( function_exists( 'cfw_templates_disabled' ) && ! cfw_templates_disabled() );
	if($cfturnstile_cfw_checkout) {
		add_action('cfw_checkout_before_payment_method_tab_nav', 'cfturnstile_field_checkout', 10);
	} elseif(empty(get_option('cfturnstile_woo_checkout_pos')) || get_option('cfturnstile_woo_checkout_pos') == "beforepay") {
		add_action('woocommerce_review_order_before_payment', 'cfturnstile_field_checkout', 10);
		add_filter('render_block_woocommerce/checkout-payment-block', 'cfturnstile_render_pre_block', 999, 1); // Before Payment block.
	} elseif(get_option('cfturnstile_woo_checkout_pos') == "afterpay") {
		add_action('woocommerce_review_order_after_payment', 'cfturnstile_field_checkout', 10);
		add_filter('render_block_woocommerce/checkout-payment-block', 'cfturnstile_render_post_block', 999, 1); // After Payment block.
	} elseif(get_option('cfturnstile_woo_checkout_pos') == "beforebilling") {
		add_action('woocommerce_before_checkout_billing_form', 'cfturnstile_field_checkout', 10);
		add_filter('render_block_woocommerce/checkout-contact-information-block', 'cfturnstile_render_pre_block', 999, 1); // Before Contact Information block.
	} elseif(get_option('cfturnstile_woo_checkout_pos') == "afterbilling") {
		add_action('woocommerce_after_checkout_billing_form', 'cfturnstile_field_checkout', 10);
		add_filter('render_block_woocommerce/checkout-shipping-methods-block', 'cfturnstile_render_pre_block', 999, 1); // Before Shipping Methods block.
	} elseif(get_option('cfturnstile_woo_checkout_pos') == "beforesubmit") {
		add_action('woocommerce_review_order_before_submit', 'cfturnstile_field_checkout', 10);
		add_filter('render_block_woocommerce/checkout-actions-block', 'cfturnstile_render_pre_block', 999, 1); // Before Actions block, not sure if this option is still supported.
	}

	// Fallback if the configured position did not render
	add_filter( 'render_block_woocommerce/checkout', 'cfturnstile_render_block_checkout_fallback', 9999, 1 );
	function cfturnstile_render_block_checkout_fallback( $block_content ) {
		if ( ! is_string( $block_content ) || '' === $block_content ) {
			return $block_content;
		}
		if ( cfturnstile_is_checkout_endpoint_page() ) {
			return $block_content;
		}

		// Check the markup, not the flag, as a discarded render can still set it
		if ( false !== strpos( $block_content, 'id="cf-turnstile-woo-checkout"' ) || false !== strpos( $block_content, 'name="cfturnstile_failsafe"' ) ) {
			return $block_content;
		}
		cfturnstile_checkout_widget_rendered( false, true );

		$widget = cfturnstile_get_checkout_field();
		if ( '' === trim( $widget ) ) {
			return $block_content;
		}

		// Above the Place Order button
		if ( preg_match( '/<div[^>]*wp-block-woocommerce-checkout-actions-block[^>]*>/i', $block_content, $match, PREG_OFFSET_CAPTURE ) ) {
			$at = $match[0][1];
			return substr( $block_content, 0, $at ) . $widget . substr( $block_content, $at );
		}

		// Otherwise at the end of the fields block
		$fields = cfturnstile_block_checkout_fields_end( $block_content );
		if ( false !== $fields ) {
			return substr( $block_content, 0, $fields ) . $widget . substr( $block_content, $fields );
		}

		// No fields block either, so append after the checkout
		return $block_content . $widget;
	}

	/**
	 * Offset of the closing tag of the checkout fields block.
	 *
	 * @param string $block_content Rendered woocommerce/checkout block.
	 * @return int|false Offset of the fields block's closing </div>, or false if not found.
	 */
	function cfturnstile_block_checkout_fields_end( $block_content ) {
		if ( ! preg_match( '/<div[^>]*wp-block-woocommerce-checkout-fields-block[^>]*>/i', $block_content, $match, PREG_OFFSET_CAPTURE ) ) {
			return false;
		}

		// Find the matching closing tag, skipping nested blocks
		$offset = $match[0][1] + strlen( $match[0][0] );
		$depth  = 1;
		while ( $depth > 0 && preg_match( '/<(\/?)div\b[^>]*>/i', $block_content, $tag, PREG_OFFSET_CAPTURE, $offset ) ) {
			$depth += ( '/' === $tag[1][0] ) ? -1 : 1;
			$offset = $tag[0][1] + strlen( $tag[0][0] );
			if ( 0 === $depth ) {
				return $tag[0][1];
			}
		}

		return false;
	}

	// Classic checkout fallbacks, run after the configured position
	if ( ! $cfturnstile_cfw_checkout ) {
		// Reset the flag when a real checkout form starts
		add_action( 'woocommerce_before_checkout_form', 'cfturnstile_checkout_form_start', -9999 );
		function cfturnstile_checkout_form_start() {
			if ( cfturnstile_is_checkout_endpoint_page() || cfturnstile_is_partial_checkout_render() ) {
				return;
			}
			cfturnstile_checkout_widget_rendered( false, true );
		}

		add_action( 'woocommerce_checkout_order_review', 'cfturnstile_field_checkout_fallback', 9999 );
		add_action( 'woocommerce_checkout_after_order_review', 'cfturnstile_field_checkout_fallback', 9999 );
		function cfturnstile_field_checkout_fallback() {
			if ( cfturnstile_checkout_widget_rendered() || cfturnstile_is_checkout_endpoint_page() ) {
				return;
			}
			if ( cfturnstile_is_partial_checkout_render() ) {
				return;
			}
			cfturnstile_field_checkout();
		}
	}

	// Check Turnstile
	add_action('woocommerce_checkout_process', 'cfturnstile_woo_checkout_check');
	add_action('woocommerce_after_checkout_validation', 'cfturnstile_woo_checkout_check');
	function cfturnstile_woo_checkout_check() {

		// Only verify once per request, but a repeat call after a failure keeps the order blocked.
		static $cfturnstile_wc_checkout_passed = null;
		if ( true === $cfturnstile_wc_checkout_passed ) {
			return;
		}
		if ( false === $cfturnstile_wc_checkout_passed ) {
			if ( ! wc_has_notice( cfturnstile_failed_message(), 'error' ) ) {
				wc_add_notice( cfturnstile_failed_message(), 'error' );
			}
			return;
		}

		// Skip wc-ajax calls that are not placing an order
		if ( cfturnstile_is_non_checkout_ajax() ) {
			return;
		}

		// Skip if Turnstile disabled for payment method
		$skip = 0;
		if ( isset( $_POST['payment_method'] ) ) {
			$chosen_payment_method = sanitize_text_field( $_POST['payment_method'] );
			// Retrieve the selected payment methods from the cfturnstile_selected_payment_methods option
			$selected_payment_methods = get_option('cfturnstile_selected_payment_methods', array());
			if(is_array($selected_payment_methods)) {
				// Check if the chosen payment method is in the selected payment methods array
				if ( in_array( $chosen_payment_method, $selected_payment_methods, true ) ) {
					$skip = 1;
				}
			}
		}

		// Check if guest only enabled
		$guest = esc_attr( get_option('cfturnstile_guest_only') );
		// Check
		if( !$skip && (!$guest || ( $guest && !is_user_logged_in() )) ) {
			// If this token already passed verification, skip re-check.
			if ( cfturnstile_get_verified( 'cfturnstile_checkout_checked' ) ) {
				$cfturnstile_wc_checkout_passed = true;
				return;
			}
			$check = cfturnstile_check('', 'woocommerce-checkout');
			$success = $check['success'];
			if($success != true) {
				$cfturnstile_wc_checkout_passed = false;
				wc_add_notice( cfturnstile_failed_message(), 'error');
			} else {
				$cfturnstile_wc_checkout_passed = true;
				cfturnstile_set_verified( 'cfturnstile_checkout_checked', '', 120 );
				add_action( 'shutdown', 'cfturnstile_woo_checkout_shutdown_clear' );
			}
		}
	}
	add_action('woocommerce_store_api_checkout_update_order_from_request', 'cfturnstile_woo_checkout_block_check', 10, 2);
	function cfturnstile_woo_checkout_block_check($order, $request) {
		// Skip a repeat call for the same checkout once it has passed. Keyed to the request object,
		// as a Store API batch (/wc/store/v1/batch) runs several checkouts in one PHP request.
		static $cfturnstile_wc_block_checkout_passed = null;
		if ( $cfturnstile_wc_block_checkout_passed === $request ) {
			return;
		}

		// No wc-ajax skip on this REST route, and only check the POST that places the order

		// Skip if Turnstile disabled for payment method
		$skip = 0;
		if ( $request->get_method() === 'POST' ) {
			if ( $request->get_param('payment_method') !== null ) {
				$chosen_payment_method = sanitize_text_field( $request->get_param('payment_method') );
				// Retrieve the selected payment methods from the cfturnstile_selected_payment_methods option
			$selected_payment_methods = get_option('cfturnstile_selected_payment_methods', array());
			if(is_array($selected_payment_methods)) {
				// Check if the chosen payment method is in the selected payment methods array
					if ( in_array( $chosen_payment_method, $selected_payment_methods, true ) ) {
						$skip = 1;
					}
				}
			}

			// Express payments (Apple Pay / Google Pay / Link) are only skipped through this filter, off by default.
			// The express_payment_type / payment_request_type keys in payment_data are sent by the client, so any
			// request can claim them: a filter that returns true should confirm the wallet payment on the server.
			if ( ! $skip ) {
				$payment_data = $request->get_param( 'payment_data' );
				if ( is_array( $payment_data ) && apply_filters( 'cfturnstile_skip_on_express_pay', false, $request->get_param( 'payment_method' ), $payment_data, $request ) ) {
					$skip = 1;
				}
			}

			// Check if guest only enabled
			$guest = esc_attr( get_option('cfturnstile_guest_only') );
			// Check
			if( !$skip && (!$guest || ( $guest && !is_user_logged_in() )) ) {
				$extensions = $request->get_param( 'extensions' );
				$token = ( is_array( $extensions ) && isset( $extensions['simple-cloudflare-turnstile']['token'] ) ) ? $extensions['simple-cloudflare-turnstile']['token'] : '';

				if ( empty( $token ) ) {
					// Whitelisted visitors and the failsafe get no widget, so no token either
					if ( cfturnstile_woo_block_checkout_without_token( $extensions ) ) {
						$cfturnstile_wc_block_checkout_passed = $request;
						return;
					}
					throw new \Exception( cfturnstile_failed_message() );
				}

				// Store token and key so the cleanup callbacks can access them.
				global $cfturnstile_block_checkout_token, $cfturnstile_block_checkout_key;
				$cfturnstile_block_checkout_token = $token;
				$cfturnstile_block_checkout_key   = cfturnstile_woo_block_checkout_verified_key();

				// If this token already passed verification in this session, skip re-check.
				if ( cfturnstile_get_verified( $cfturnstile_block_checkout_key, $token ) ) {
					$cfturnstile_wc_block_checkout_passed = $request;
					return;
				}

				$check = cfturnstile_check( $token, 'woocommerce-checkout' );
				$success = $check['success'];
				if($success != true) {
					throw new \Exception( cfturnstile_failed_message() );
				} else {
					$cfturnstile_wc_block_checkout_passed = $request;
					cfturnstile_set_verified( $cfturnstile_block_checkout_key, $token, 120 );
					add_action( 'shutdown', 'cfturnstile_woo_block_checkout_shutdown_clear' );
				}
			}
		}
	}

	// Express payments (Apple Pay / Google Pay / Link) place their order with their own Store API request,
	// so add the Turnstile token to it wherever wp.apiFetch is loaded (product, cart and checkout pages).
	add_action( 'wp_footer', 'cfturnstile_woo_express_script', 19 );
	function cfturnstile_woo_express_script() {
		if ( ! wp_script_is( 'wp-api-fetch', 'enqueued' ) || cfturnstile_whitelisted()
			|| ( get_option( 'cfturnstile_guest_only' ) && is_user_logged_in() )
			|| ( get_option( 'cfturnstile_failover' ) && cfturnstile_is_cloudflare_down() ) ) {
			return;
		}
		wp_enqueue_script( 'cfturnstile-woo-express', plugins_url( 'simple-cloudflare-turnstile/js/integrations/woocommerce-express.js' ), array( 'wp-api-fetch' ), '1.0', true );
		wp_add_inline_script( 'cfturnstile-woo-express', 'window.cfturnstileExpressVars=' . wp_json_encode( array(
			'sitekey'  => sanitize_text_field( get_option( 'cfturnstile_key' ) ),
			'language' => sanitize_text_field( get_option( 'cfturnstile_language' ) ),
			'theme'    => sanitize_text_field( get_option( 'cfturnstile_theme' ) ),
			'api'      => 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit',
		) ) . ';', 'before' );
	}

	// Clear checkout verification transients after all validation hooks have run
	add_action('woocommerce_after_checkout_validation', 'cfturnstile_woo_checkout_clear_transient', 9999);
	function cfturnstile_woo_checkout_clear_transient() {
		cfturnstile_checkout_clear_handled( 'cfturnstile_checkout_checked', true );

		$deadline_key = cfturnstile_transient_key( 'cfturnstile_checkout_deferred_until' );

		// Keep an existing pass alive while a gateway runs 3DS
		if ( cfturnstile_get_verified( 'cfturnstile_checkout_checked' ) && cfturnstile_woo_checkout_deferred_by_gateway() ) {
			$expire = (int) apply_filters( 'cfturnstile_woo_deferred_checkout_expiry', 900 );
			if ( $expire > 0 && $deadline_key ) {
				// Deadline is only set once, so it can't be extended forever
				$deadline = (int) get_transient( $deadline_key );
				if ( ! $deadline ) {
					$deadline = time() + $expire;
					set_transient( $deadline_key, $deadline, $expire );
				}
				$remaining = $deadline - time();
				if ( $remaining > 0 ) {
					cfturnstile_set_verified( 'cfturnstile_checkout_checked', '', $remaining );
					return;
				}
			}
		}

		if ( $deadline_key ) {
			delete_transient( $deadline_key );
		}
		cfturnstile_clear_verified( 'cfturnstile_checkout_checked' );
	}

	// Block checkout: clear the transient after the order is processed
	add_action('woocommerce_store_api_checkout_order_processed', 'cfturnstile_woo_block_checkout_clear_transient', 9999);
	function cfturnstile_woo_block_checkout_clear_transient() {
		cfturnstile_checkout_clear_handled( 'cfturnstile_block_checkout_checked', true );

		global $cfturnstile_block_checkout_token, $cfturnstile_block_checkout_key;
		if ( ! empty( $cfturnstile_block_checkout_token ) ) {
			cfturnstile_clear_verified( $cfturnstile_block_checkout_key, $cfturnstile_block_checkout_token );
		}
	}

	add_action('woocommerce_loaded', 'cfturnstile_register_endpoint_data', 20);
	function cfturnstile_register_endpoint_data() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'checkout',
				'namespace'       => 'simple-cloudflare-turnstile',
				'schema_callback' => function() {
					return array(
						'token' => array(
							'description'       => __( 'Turnstile token.', 'simple-cloudflare-turnstile' ),
							'type'              => 'string',
							'context'           => array( 'view', 'edit' ),
							'sanitize_callback' => 'sanitize_text_field',
						),
						'recaptcha' => array(
							'description'       => __( 'reCAPTCHA response, sent while the failsafe is active.', 'simple-cloudflare-turnstile' ),
							'type'              => array( 'string', 'null' ), // Optional, Woo passes null when it is not sent
							'context'           => array( 'view', 'edit' ),
							'sanitize_callback' => 'sanitize_text_field',
						),
					);
				},
			)
		);
	}
}


// Woo Checkout Pay Order Check
if(get_option('cfturnstile_woo_checkout_pay')) {
	add_action('woocommerce_pay_order_before_submit', 'cfturnstile_field_checkout', 10);
	add_action('woocommerce_before_pay_action', 'cfturnstile_woo_checkout_pay_check', 10, 2);
	function cfturnstile_woo_checkout_pay_check($order) {
		// Same exemptions as the checkout: guest only (no widget is shown), and skipped payment methods
		if ( get_option('cfturnstile_guest_only') && is_user_logged_in() ) {
			return;
		}
		$selected_payment_methods = get_option('cfturnstile_selected_payment_methods', array());
		if ( isset( $_POST['payment_method'] ) && is_array( $selected_payment_methods ) && in_array( sanitize_text_field( wp_unslash( $_POST['payment_method'] ) ), $selected_payment_methods, true ) ) {
			return;
		}

		$check = cfturnstile_check('', 'woocommerce-checkout');
		$success = $check['success'];
		if($success != true) {
			wc_add_notice( cfturnstile_failed_message(), 'error');
		}
	}
}

// Woo Login Check
if(get_option('cfturnstile_woo_login')) {
	add_action('woocommerce_login_form','cfturnstile_field_woo_login');

	/**
	 * Send the app authorization login (/wc-auth/v1/login/) to wp-login.php.
	 */
	add_action( 'woocommerce_auth_page_header', 'cfturnstile_woo_auth_login_redirect', 1 );
	function cfturnstile_woo_auth_login_redirect() {
		if ( is_user_logged_in() ) {
			return;
		}
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return;
		}
		// Relative path only, never trust the Host header
		$redirect = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		wp_safe_redirect( wp_login_url( $redirect ) );
		exit;
	}
	if(!get_option('cfturnstile_login')) {
		add_action('authenticate', 'cfturnstile_woo_login_check', 21, 1);
		function cfturnstile_woo_login_check($user) {

			// Check skip
			if(!isset($user->ID)) { return $user; }
			if(!isset($_POST['woocommerce-login-nonce'])) { return $user; } // Skip if not WooCommerce login
			if(defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST) { return $user; } // Skip XMLRPC
			if(defined( 'REST_REQUEST' ) && REST_REQUEST) { return $user; } // Skip REST API
			if(is_wp_error($user) && isset($user->errors['empty_username']) && isset($user->errors['empty_password']) ) {return $user; } // Skip Errors

			// Check if already validated
			if( cfturnstile_get_verified( 'cfturnstile_login_checked_' . $user->ID ) ) {
				return $user;
			}

			// Check Turnstile
			$check = cfturnstile_check('', 'woocommerce-login');
			$success = $check['success'];
			if($success != true) {
				$user = new WP_Error( 'cfturnstile_error', cfturnstile_failed_message() );
			} else {
				cfturnstile_set_verified( 'cfturnstile_login_checked_' . $user->ID, '', 300 );
			}
			
			return $user;
			
		}
	}
}

// WP login check to skip when Woo login is disabled
add_filter( 'cfturnstile_wp_login_checks', 'cfturnstile_woo_skip_wp_login_check', 10, 1 );
function cfturnstile_woo_skip_wp_login_check( $skip ) {
	// If the WooCommerce login integration is disabled but a Woo login form is submitted,
	// skip the global WordPress login Turnstile check.
	if (
		! get_option( 'cfturnstile_woo_login' )
		&& isset( $_POST['login'], $_POST['username'], $_POST['password'] )
		&& isset( $_POST['woocommerce-login-nonce'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['woocommerce-login-nonce'] ) ), 'woocommerce-login' )
	) {
		return true;
	}
	return $skip;
}

/**
 * Whether the email being registered appears in the URL of the current request.
 *
 * A social login (OAuth) callback gets the email from the provider, so it is not in the URL. A form handler that
 * reads its fields from the URL would have it there. Values are compared lowercased, URL-decoded and after the
 * usual WordPress cleaning, so extra spaces, capitals, tags or encoding don't hide it.
 *
 * @param string $email The email being registered.
 * @return bool True if the email is in the URL, or if it can't be checked.
 */
function cfturnstile_email_in_query( $email ) {
	$email = strtolower( trim( sanitize_email( (string) $email ) ) );
	if ( '' === $email ) {
		return true; // Can't tell, so don't skip the check.
	}
	$values = array();
	if ( isset( $_SERVER['QUERY_STRING'] ) && is_string( $_SERVER['QUERY_STRING'] ) ) {
		$values[] = wp_unslash( $_SERVER['QUERY_STRING'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}
	if ( ! empty( $_GET ) && is_array( $_GET ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		array_walk_recursive(
			$_GET, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			function ( $value, $key ) use ( &$values ) {
				$values[] = wp_unslash( (string) $key );
				if ( is_scalar( $value ) ) {
					$values[] = wp_unslash( (string) $value );
				}
			}
		);
	}
	foreach ( $values as $value ) {
		foreach ( array( $value, urldecode( $value ), urldecode( urldecode( $value ) ) ) as $decoded ) {
			foreach ( array( $decoded, sanitize_text_field( $decoded ) ) as $candidate ) {
				$candidate = strtolower( $candidate );
				if ( false !== strpos( $candidate, $email ) || strtolower( sanitize_email( $candidate ) ) === $email ) {
					return true;
				}
			}
		}
	}
	return false;
}

// Woo Register Check
if(get_option('cfturnstile_woo_register')) {
	add_action('woocommerce_register_form','cfturnstile_field_woo_register');
	if(!is_admin()) { // Prevents admin registration from failing
		add_action('woocommerce_register_post', 'cfturnstile_woo_register_check', 10, 3);
	}
	function cfturnstile_woo_register_check($username, $email, $validation_errors) {
		if(defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST) { return; } // Skip XMLRPC
		if(defined( 'REST_REQUEST' ) && REST_REQUEST) { return; } // Skip REST API
		if(function_exists('is_checkout') && is_checkout()) { return; } // Skip if on checkout page, to avoid conflicts with the checkout integration
		if(isset($_SERVER['REQUEST_METHOD']) && 'GET' === strtoupper(sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD']))) && ! cfturnstile_email_in_query($email)) { return; } // Skip GET requests (e.g. social login callbacks), as Woo's registration form is only processed from POST data. Still checked if the email is in the URL, as a form handler reading the URL would have it there
		if(apply_filters('cfturnstile_woo_register_checks', false, $username, $email) === true) { return; } // Skip if custom filter returns true, e.g. for social login creating customer without a form
		$check = cfturnstile_check('', 'woocommerce-register');
		$success = isset( $check['success'] ) ? $check['success'] : false;
		if($success != true) {
			$validation_errors->add( 'cfturnstile_error', cfturnstile_failed_message() );
		}
	}
}

// Woo Reset Check
if(get_option('cfturnstile_woo_reset')) {
	add_action('woocommerce_lostpassword_form','cfturnstile_field_woo_reset');
	add_action('lostpassword_post','cfturnstile_woo_reset_check', 10, 1);
	function cfturnstile_woo_reset_check($validation_errors) {
		if ( ! cfturnstile_is_woo_lost_password_request() ) {
			return;
		}

		$check = cfturnstile_check('', 'woocommerce-reset');
		$success = isset( $check['success'] ) ? $check['success'] : false;
		if($success != true) {
			$validation_errors->add( 'cfturnstile_error', cfturnstile_failed_message() );
		}
	}
}

// Woo Account Details Check
if(get_option('cfturnstile_woo_account')) {
	add_action('woocommerce_edit_account_form','cfturnstile_field_woo_account');
	add_action('woocommerce_save_account_details_errors', 'cfturnstile_woo_account_check', 10, 1);
	function cfturnstile_woo_account_check($validation_errors) {
		if ( ! is_wp_error( $validation_errors ) ) {
			return;
		}

		if ( empty( $_POST['save-account-details-nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['save-account-details-nonce'] ) ), 'save_account_details' ) ) {
			return;
		}

		$check = cfturnstile_check('', 'woocommerce-account');
		$success = isset( $check['success'] ) ? $check['success'] : false;
		if($success != true) {
			$validation_errors->add( 'cfturnstile_error', cfturnstile_failed_message() );
		}
	}
}

// Check if WooCommerce block checkout page
function cfturnstile_is_block_based_checkout() {
    if ( function_exists('is_checkout') && !isset($_GET['pay_for_order']) ) {
        // AJAX fragment refreshes only come from the classic checkout
        if ( wp_doing_ajax() ) {
            return false;
        }
        // Go by the page being viewed, as a classic checkout page can exist alongside a block one,
        // and is_checkout() misses a Checkout block that is not on the main checkout page
        $post = get_post();
        if ( $post instanceof WP_Post ) {
            if ( has_block( 'woocommerce/checkout', $post ) ) {
                return true;
            }
            if ( has_shortcode( $post->post_content, 'woocommerce_checkout' ) || has_block( 'woocommerce/classic-shortcode', $post ) ) {
                return false;
            }
        }
        $checkout_page_id = wc_get_page_id( 'checkout' );
        if ( is_checkout() && $checkout_page_id && has_block( 'woocommerce/checkout', get_post( $checkout_page_id )->post_content ) ) {
            return true;
        }
    }
    return false;
}
