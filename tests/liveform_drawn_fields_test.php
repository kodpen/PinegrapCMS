<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hidden fields of a form that comes back with its typed
 * values: the form token is the session's present one, and a field that says
 * which page or record was drawn keeps the value it was drawn with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!class_exists('liveform', false)) {
	require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');
}

// Posts $fields to a form in an empty session, runs $callback with the form
// and puts everything back.
function _test_drawn_fields_posted($fields, $callback)
{
	$saved = array(isset($_SESSION) ? $_SESSION : null, $_REQUEST, $_POST, $_SERVER['REQUEST_METHOD'] ?? null);
	$_SESSION = array('software' => array('token' => 'present'));
	$_REQUEST = $fields;
	$_POST = $fields;
	$_SERVER['REQUEST_METHOD'] = 'POST';

	try {
		$form = new liveform('drawn_fields_test');
		$form->add_fields_to_session();
		$callback($form);
	} finally {
		liveform::forget_request_values();
		$_SESSION = $saved[0];
		$_REQUEST = $saved[1];
		$_POST = $saved[2];

		if ($saved[3] === null) {
			unset($_SERVER['REQUEST_METHOD']);
		} else {
			$_SERVER['REQUEST_METHOD'] = $saved[3];
		}
	}
}

// The token of the first send is neither kept nor put into the form drawn
// after a sign-in gave the session a new one; what was typed is.
function test_liveform_token_is_not_kept_with_the_typed_values()
{
	_test_drawn_fields_posted(array('token' => 'old', 'first_name' => 'Ann'), function ($form) {
		pg_assert_false(strpos(serialize($_SESSION), '"old"') !== false, 'the session keeps no posted token');
		pg_assert_true($form->field_in_session('token'), 'the form still counts as sent');

		$html = $form->prepare('<input type="hidden" name="token" value="present"><input type="text" name="first_name">');
		pg_assert_contains('name="token" value="present"', $html, 'the present token');
		pg_assert_contains('value="Ann"', $html, 'the typed value');

		pg_assert_contains('value="present"', $form->output_field(array('type' => 'hidden', 'name' => 'token', 'value' => 'present')), 'output_field');
	});
}

// A session that already keeps a token from before does not bring it back,
// also where the session has no token to draw.
function test_liveform_token_kept_by_an_earlier_release_is_not_drawn()
{
	_test_drawn_fields_posted(array('first_name' => 'Ann'), function ($form) {
		$_SESSION['software']['liveforms']['drawn_fields_test'][0]['token'] = array('value' => 'old');

		pg_assert_contains('value="present"', $form->prepare('<input type="hidden" name="token" value="present">'), 'prepare');
		pg_assert_contains('value=""', $form->prepare('<input type="hidden" name="token" value="">'), 'an empty token stays empty');
		pg_assert_contains('<input name="token" value="present">', $form->prepare('<input name="token" value="present">'), 'any spelling of the tag');
		pg_assert_contains('value="present"', $form->output_field(array('type' => 'hidden', 'name' => 'token', 'value' => 'present')), 'output_field');
	});
}

// A field that says what was drawn keeps its own value, in both renderers.
function test_liveform_drawn_field_keeps_its_own_value()
{
	$names = array('page_id', 'next_page_id', 'ship_to_id', 'folder_id', 'id', 'sig', 'product_id', 'send_to', 'current_url',
		'opt_in_displayed', 'update_contact_displayed', 'office_use_only', 'action', 'item_id', 'pg_form_issued', 'pg_form_drawing');

	_test_drawn_fields_posted(array_fill_keys($names, 'old'), function ($form) use ($names) {
		foreach ($names as $name) {
			pg_assert_contains('value="drawn"', $form->prepare('<input type="hidden" name="' . $name . '" value="drawn">'), $name . ' in a layout');
			pg_assert_contains('value="drawn"', $form->output_field(array('type' => 'hidden', 'name' => $name, 'value' => 'drawn')), $name . ' by output_field');
		}
	});
}

// Drawn without a value it is filled as before: a sign-in form keeps where it
// leads, and the pages that set() the value rely on it.
function test_liveform_drawn_field_without_a_value_is_filled()
{
	_test_drawn_fields_posted(array('send_to' => '/kept'), function ($form) {
		pg_assert_contains('value="/kept"', $form->prepare('<input type="hidden" name="send_to">'), 'no value');
		pg_assert_contains('value="/kept"', $form->prepare('<input type="hidden" name="send_to" value="" />'), 'an empty value');
		pg_assert_contains('value="/kept"', $form->output_field(array('type' => 'hidden', 'name' => 'send_to')), 'output_field');
	});
}

// What the visitor chose comes back: a visible field by one of these names,
// and a hidden field a script writes.
function test_liveform_chosen_values_still_come_back()
{
	_test_drawn_fields_posted(array('product_id' => '7', 'font_color' => 'ff0000'), function ($form) {
		pg_assert_contains('value="7"', $form->prepare('<input type="text" name="product_id" value="1">'), 'a visible field');
		pg_assert_contains('value="7" checked', $form->prepare('<input type="radio" name="product_id" value="7">'), 'a choice');
		pg_assert_contains('value="ff0000"', $form->prepare('<input type="hidden" name="font_color" value="000000">'), 'a hidden field of a script');
	});
}
