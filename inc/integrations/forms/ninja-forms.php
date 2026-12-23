<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ninja Forms 3.11+ has its own Turnstile field, which needs two allowances.
 */
add_filter('script_loader_tag', 'cfturnstile_ninja_script_tags', 10, 2);
function cfturnstile_ninja_script_tags($tag, $handle) {
	// It loads its own copy of api.js. Loading api.js twice makes Cloudflare ignore the second copy,
	// so drop Ninja Forms' copy when ours is on the page.
	if ( 'nf-cloudflare-turnstile' === $handle && ( wp_script_is('cfturnstile', 'enqueued') || wp_script_is('cfturnstile', 'done') ) ) {
		return '';
	}
	// On every form render it turns the data-callback of each .cf-turnstile element whose function doesn't
	// exist (ours, unless disable-submit.js is loaded) into its own field callback, which throws when our
	// widget is solved. So define ours first; disable-submit.js still replaces them when it loads.
	if ( 'nf-front-end-deps' === $handle ) {
		$tag = '<script id="cfturnstile-ninja-callbacks">(function(){var n=["turnstileNinjaCallback","turnstileWSFormCallback"],l=document.querySelectorAll(".cf-turnstile[data-callback]");for(var i=0;i<l.length;i++){n.push(l[i].getAttribute("data-callback"));}for(i=0;i<n.length;i++){if(n[i]&&typeof window[n[i]]!=="function"){window[n[i]]=function(){};}}})();</script>' . "\n" . $tag;
	}
	return $tag;
}

/**
 * Whether a form uses Ninja Forms' own Turnstile field (read from the saved form, never the request).
 */
function cfturnstile_ninja_has_native_field($form_id) {
	foreach ( Ninja_Forms()->form( absint($form_id) )->get_fields() as $field ) {
		if ( 'turnstile' === $field->get_setting('type') ) {
			return true;
		}
	}
	return false;
}

if ( get_option('cfturnstile_ninja') ) {

	// Remember the form being built (for forms and previews), as the submit button filter gets no form ID.
	add_filter('ninja_forms_display_before_form', 'cfturnstile_ninja_form_id', 10, 2);
	function cfturnstile_ninja_form_id($html, $form_id) {
		$GLOBALS['cfturnstile_ninja_form_id'] = absint($form_id);
		return $html;
	}

	// Get turnstile field: Ninja Forms (printed by Ninja Forms' own field template, before the submit button)
	add_filter('ninja_forms_display_before_field_type_submit', 'cfturnstile_field_ninja_form');
	function cfturnstile_field_ninja_form($html) {
		$form_id = isset($GLOBALS['cfturnstile_ninja_form_id']) ? $GLOBALS['cfturnstile_ninja_form_id'] : 0;
		if ( ! $form_id || cfturnstile_form_disable($form_id, 'cfturnstile_ninja_disable') || cfturnstile_ninja_has_native_field($form_id) ) {
			return $html;
		}
		wp_enqueue_script('cfturnstile-ninja-js', plugins_url('simple-cloudflare-turnstile/js/integrations/ninja-forms.js'), array(), '1.0', true);
		ob_start();
		cfturnstile_field_show('.nf-form-cont .submit-wrap input', 'turnstileNinjaCallback', 'ninja-forms-' . $form_id, '-ninja-' . wp_rand());
		return $html . ob_get_clean();
	}

	// Ninja Forms Check
	add_filter('ninja_forms_submit_data', 'cfturnstile_ninja_check');
	function cfturnstile_ninja_check($form_data) {
		$form_id = isset($form_data['id']) ? absint($form_data['id']) : 0;
		if ( ! $form_id || cfturnstile_form_disable($form_id, 'cfturnstile_ninja_disable') || cfturnstile_ninja_has_native_field($form_id) ) {
			return $form_data;
		}

		// Ninja Forms posts its fields as JSON, so ninja-forms.js sends the widget's inputs as "extra" data.
		foreach ( array('cf-turnstile-response', 'cfturnstile_failsafe', 'g-recaptcha-response') as $key ) {
			if ( isset($form_data['extra'][ $key ]) ) {
				if ( is_string($form_data['extra'][ $key ]) ) {
					$_POST[ $key ] = sanitize_text_field($form_data['extra'][ $key ]);
				}
				unset($form_data['extra'][ $key ]);
			}
		}

		$check = cfturnstile_check('', 'ninja-forms-' . $form_id);
		if ( empty($check['success']) ) {
			// Respond the way Ninja Forms refuses a submission, so the message shows as a form error.
			wp_send_json(array(
				'data'   => array( 'form_id' => $form_data['id'] ),
				'errors' => array( 'form' => array( 'cfturnstile' => cfturnstile_failed_message() ) ),
				'debug'  => array(),
			));
		}
		return $form_data;
	}

}
