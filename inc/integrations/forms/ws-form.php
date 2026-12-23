<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a form uses WS Form's own Turnstile field.
 */
function cfturnstile_wsform_has_native_field($form_object) {
	if ( ! is_object($form_object) || empty($form_object->groups) ) {
		return false;
	}
	// Not get_fields_from_form(), which would replace WS Form's own cached field list.
	foreach ( WS_Form_Common::get_fields_from_form_group($form_object->groups, false, false) as $field ) {
		if ( isset($field->type) && 'turnstile' === $field->type ) {
			return true;
		}
	}
	return false;
}

/**
 * WS Form builds each form in JS, so the widget is printed in a template and ws-form.js adds it to the form.
 * ws-form.js also lets WS Form's own Turnstile field render when our api.js loaded first.
 */
add_filter('wsf_pre_render', 'cfturnstile_wsform_pre_render');
function cfturnstile_wsform_pre_render($form_object) {
	$GLOBALS['cfturnstile_wsform_widget'] = '';
	$native = cfturnstile_wsform_has_native_field($form_object);
	if ( $native || get_option('cfturnstile_wsform') ) {
		wp_enqueue_script('cfturnstile-wsform-js', plugins_url('simple-cloudflare-turnstile/js/integrations/ws-form.js'), array('jquery'), '1.0', true);
	}
	if ( ! $native && get_option('cfturnstile_wsform') && ! cfturnstile_form_disable($form_object->id, 'cfturnstile_wsform_disable') ) {
		ob_start();
		cfturnstile_field_show('.wsf-form button[type=submit]', 'turnstileWSFormCallback', 'ws-form-' . $form_object->id, '-wsform-' . wp_rand());
		$GLOBALS['cfturnstile_wsform_widget'] = ob_get_clean();
	}
	return $form_object;
}

// Print the widget template after the form it belongs to.
add_filter('wsf_shortcode', 'cfturnstile_wsform_template');
function cfturnstile_wsform_template($html) {
	if ( empty($GLOBALS['cfturnstile_wsform_widget']) ) {
		return $html;
	}
	$widget = $GLOBALS['cfturnstile_wsform_widget'];
	$GLOBALS['cfturnstile_wsform_widget'] = '';
	if ( ! is_string($html) || ! preg_match('/^<\w+[^>]*\sid="([^"]+)"/', $html, $match) ) {
		return $html;
	}
	return $html . '<template class="cfturnstile-wsform" data-form="' . esc_attr($match[1]) . '">' . $widget . '</template>';
}

if ( get_option('cfturnstile_wsform') ) {

	// ws-form.js resets the widget after each submission, so skip the general reset after a submit event. That
	// also runs when WS Form finds an invalid field and sends nothing, leaving a corrected form with no token.
	add_filter('cfturnstile_token_refresh_skip_forms', 'cfturnstile_wsform_skip_token_refresh');
	function cfturnstile_wsform_skip_token_refresh($selectors) {
		return $selectors . ', form.wsf-form';
	}

	// WS Form Check (submissions only, like WS Form's own captcha fields; saving progress isn't checked)
	add_filter('wsf_submit_validate', 'cfturnstile_wsform_check', 10, 3);
	function cfturnstile_wsform_check($actions, $post_mode, $submit) {
		if ( 'submit' !== $post_mode || ! is_object($submit->form_object) ) {
			return $actions;
		}
		$form_id = absint($submit->form_id);
		if ( cfturnstile_form_disable($form_id, 'cfturnstile_wsform_disable') || cfturnstile_wsform_has_native_field($submit->form_object) ) {
			return $actions;
		}
		$check = cfturnstile_check('', 'ws-form-' . $form_id);
		if ( empty($check['success']) ) {
			$actions[] = cfturnstile_failed_message();
		}
		return $actions;
	}

}
