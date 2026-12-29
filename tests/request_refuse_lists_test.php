<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_request_refuse_lists() (includes/fn/core.php) and the create
 * and edit screens of the records pg_test_refuse_lists_screens() names. Their
 * forms draw no list; a field posted as one (name[]=x) logged "Array to
 * string conversion" and saved "Array", so the save is now refused before
 * the fields reach the session.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The record screens that refuse a list, with the form file they share.
 *
 * @return array screen => form file, both below the software directory
 */
function pg_test_refuse_lists_screens()
{
	$screens = array();

	foreach (array('ad', 'ad_region', 'auto_dialog', 'calendar', 'calendar_event_location', 'contact_group', 'container', 'currency', 'email_campaign_profile', 'field', 'key_code', 'login_region', 'menu', 'menu_item', 'product_attribute') as $record) {
		foreach (array('add_', 'edit_') as $prefix) {
			$screens[$prefix . $record . '.php'] = 'includes/forms/' . $record . '_form.php';
		}
	}

	// Told elsewhere (test_request_refuse_lists_told_elsewhere()).
	unset($screens['edit_field.php']);

	$screens['edit_comment.php'] = 'includes/forms/comment_form.php';
	$screens['add_gift_card.php'] = 'includes/forms/gift_card_form.php';

	return $screens;
}

// With no list posted the helper returns and touches nothing.
function test_request_refuse_lists_returns_when_every_field_fits()
{
	$saved_post = $_POST;
	$_POST = array('name' => 'Header', 'description' => '', 'id' => '5');

	$touched = new class {
		public $errors = array();

		public function add_error($message = '')
		{
			$this->errors[] = $message;
		}
	};

	pg_request_refuse_lists($touched, 'add_menu.php');
	pg_assert_same(array(), $touched->errors, 'no error');

	$_POST = array('choices' => array('a', 'b'));
	pg_request_refuse_lists($touched, 'add_menu.php', array('choices' => 1));
	pg_assert_same(array(), $touched->errors, 'a list the form draws fits');

	$_POST = $saved_post;
}

// Each screen checks right after the token, before the fields reach the
// session or a field is read, and goes back to itself.
function test_request_refuse_lists_record_screens()
{
	foreach (pg_test_refuse_lists_screens() as $screen => $form) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);
		$token = strpos($source, 'validate_token_field();');
		$call = strpos($source, "pg_request_refuse_lists(\$liveform, '" . $screen, (int) $token);

		pg_assert_true(($token !== false) && ($call !== false), $screen . ' refuses a list');

		if (($token === false) || ($call === false)) {
			continue;
		}

		foreach (array('add_fields_to_session(', '$_POST[', 'get_field_value(', 'field_in_session(', 'db(', 'db_q(') as $read) {
			$first = strpos($source, $read, $token);
			pg_assert_true(($first === false) || ($first > $call), $screen . ' checks before ' . $read);
		}
	}
}

// The forms draw no list, so any list is refused. A list field added to one
// of them needs its name in the screen's call, or every save is refused.
function test_request_refuse_lists_forms_draw_no_list()
{
	foreach (pg_test_refuse_lists_screens() as $screen => $form) {
		foreach (array($screen, $form) as $file) {
			$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

			pg_assert_same(0, preg_match('/name\s*=\s*\\\\?["\'][A-Za-z0-9_]+\[|[\'"]name[\'"]\s*=>\s*[\'"][A-Za-z0-9_]+\[/', $source), $file . ' draws no list');
		}
	}
}

// The product group form draws two lists; anything else posted as one is
// refused before the first field is read.
function test_request_refuse_lists_product_groups()
{
	foreach (array('add_product_group.php' => "array('products' => 1)", 'edit_product_group.php' => "array('products' => 1, 'selected_images' => 1)") as $screen => $lists) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);
		$token = (int) strrpos($source, 'validate_token_field();');
		$call = strpos($source, "pg_request_refuse_lists(\$liveform, '" . $screen, $token);

		pg_assert_true($call !== false, $screen . ' refuses a list');
		pg_assert_true(strpos($source, $lists . ');', $token) !== false, $screen . ' names the lists it draws');
		pg_assert_true($call < strpos($source, '$_POST[', $token), $screen . ' checks before a field is read');
	}
}

// Edit Field drops a message that comes with no typed values, so its refusal
// is told on the list of fields; Edit Form Item View keeps no form of its own
// while it saves.
function test_request_refuse_lists_told_elsewhere()
{
	foreach (array(
		'edit_field.php' => 'pg_request_refuse_lists($liveform_view_fields, $pg_back_arrow_url);',
		'edit_form_item_view.php' => "pg_request_refuse_lists(new liveform('edit_form_item_view'), 'edit_form_item_view.php?page_id=",
	) as $screen => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);
		// The save's token check: Edit Field has one more, for the answers of
		// a field its form no longer holds.
		$token = (int) strrpos($source, 'validate_token_field();');
		$at = strpos($source, $call, $token);

		pg_assert_true($at !== false, $screen . ' refuses a list');
		pg_assert_true($at < strpos($source, "\$_POST['", $token), $screen . ' checks before a field is read');
	}
}
