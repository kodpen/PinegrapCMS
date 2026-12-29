<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a list sent to a form that draws one value (name[]=x): the panel
 * screens that refuse it with pg_request_refuse_lists(), and the two that keep
 * what was typed with pg_request_take_fields() (includes/fn/request_lists.php).
 * Such a field was saved as "Array", or read as an empty or wrong value the
 * screen's own error spoke of.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/request_lists.php');

/**
 * A liveform that remembers what it was given.
 *
 * @return object
 */
function pg_test_request_lists_form()
{
	return new class {
		public $errors = array();
		public $fields = array();

		public function add_error($message = '')
		{
			$this->errors[] = $message;
		}

		public function add_fields_to_session()
		{
			$this->fields = $_POST;
		}
	};
}

// The field sent as a list leaves the request and is named in the error; the
// others are kept as typed.
function test_request_take_fields_keeps_the_other_fields()
{
	$saved = array($_POST, $_REQUEST);
	$_POST = array('ship_to_name' => array('x'), 'last_name' => "O'Brien", 'services' => array('a', 'b'));
	$_REQUEST = $_POST;
	$form = pg_test_request_lists_form();

	pg_assert_same(array('ship_to_name'), pg_request_take_fields($form, array('services' => 1)), 'the name taken out');
	pg_assert_same(array('last_name' => "O'Brien", 'services' => array('a', 'b')), $form->fields, 'the others are kept');
	pg_assert_same(false, isset($_REQUEST['ship_to_name']), 'gone from the request too');
	pg_assert_same(1, count($form->errors), 'one error');
	pg_assert_true(strpos($form->errors[0], 'ship_to_name') !== false, 'the error names the field');

	list($_POST, $_REQUEST) = $saved;
}

// A form sent as it was drawn passes with no error.
function test_request_take_fields_passes_a_drawn_form()
{
	$saved = $_POST;
	$_POST = array('first_name' => 'Ada', 'services' => array('a'));
	$form = pg_test_request_lists_form();

	pg_assert_same(array(), pg_request_take_fields($form, array('services' => 1)), 'nothing taken out');
	pg_assert_same($_POST, $form->fields, 'every field kept');
	pg_assert_same(array(), $form->errors, 'no error');

	$_POST = $saved;
}

// Each screen checks after the token and before a field is kept or read.
function test_request_lists_screens_refuse_before_reading()
{
	$screens = array(
		'add_calendar_event.php' => 'pg_request_refuse_lists(',
		'edit_calendar_event.php' => 'pg_request_refuse_lists(',
		'add_cart_quote.php' => 'pg_request_refuse_lists(',
		'edit_featured_and_new_items.php' => 'pg_request_refuse_lists(',
		'edit_supplier_feed.php' => 'pg_request_refuse_lists(',
		'view_markets.php' => 'pg_request_refuse_lists(',
		'workspace_calendar_feed.php' => 'pg_request_refuse_lists(',
		'update_address_book.php' => 'pg_request_take_fields(',
		'edit_submitted_form.php' => 'pg_request_take_fields(',
	);

	foreach ($screens as $screen => $check) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);
		$token = (int) strrpos($source, 'validate_token_field();');
		$call = strpos($source, $check, $token);

		pg_assert_true($call !== false, $screen . ' refuses a list');

		foreach (array('add_fields_to_session(', '->get_field_value(') as $read) {
			$first = strpos($source, $read, $token);

			pg_assert_true(($first === false) || ($call === false) || ($first > $call), $screen . ' checks before ' . $read);
		}
	}
}

// Going back with no typed value must not draw empty boxes: the next save of
// the featured items would clear every mark.
function test_request_lists_featured_items_drawn_from_the_database()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_featured_and_new_items.php');

	pg_assert_true(preg_match('/\$prefill = [^;]*field_in_session\(\'max_input_vars_test\'\)/', $source) === 1, 'filled unless the typed values came back');
}

// The ticket kinds of the event form are lists: a save that has them passes.
function test_request_lists_event_form_names_the_lists_it_draws()
{
	$drawn = array();
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_kinds_form.php');
	preg_match_all('/\bkind_(?:product|places|max)\b/', $source, $found);

	foreach (array_unique($found[0]) as $name) {
		$drawn[$name] = array('1', '2');
	}

	pg_assert_same(3, count($drawn), 'the three lists are drawn');
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');
	pg_assert_same(array(), pg_request_unexpected_lists($drawn, PG_CALENDAR_EVENT_LISTS), 'none is refused');
}
