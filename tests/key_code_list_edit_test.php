<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the All Key Codes list quick edit
 * (includes/fn/key_code_list_edit.php): every value of the list the key
 * code screen changes is a field; the form the screen's own check reads is
 * the stored key code with the one change laid over it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/key_code_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/key_code_list_edit.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $key_code_edit_test_name => $key_code_edit_test_value) {
	if (!defined($key_code_edit_test_name)) {
		define($key_code_edit_test_name, $key_code_edit_test_value);
	}
}

function pg_test_key_code_quick_row(array $over = array())
{
	return $over + array(
		'id' => 4, 'code' => 'VIP<1>', 'offer_code' => 'SUMMER', 'enabled' => '1',
		'expiration_date' => '2026-12-31', 'notes' => 'For the fair', 'single_use' => '0', 'report' => 'offer_code',
		'last_modified_username' => 'ayse', 'last_modified_timestamp' => time(),
		'offer_id' => 9, 'offer_description' => 'Ten off', 'offer_status' => 'enabled',
		'offer_start_date' => '2026-01-01', 'offer_end_date' => '2099-01-01',
	);
}

function test_key_code_quick_edit_every_column_but_the_offer_message_and_last_modified_is_a_field()
{
	$columns = pg_key_code_edit_columns();
	$text = array_values(array_diff(array_keys(pg_key_code_list_columns()), array_keys($columns)));
	sort($text);

	pg_assert_same(array('last_modified', 'offer_message'), $text, 'only the offer\'s message and the last change stay text');
	pg_assert_same(50, $columns['code']['max'], 'the code column\'s length');
	pg_assert_true(!empty($columns['code']['required']) && !empty($columns['offer_code']['required']), 'both codes are required, as on the screen');
	pg_assert_same(array('key_code', 'offer_code'), array_keys($columns['report']['options']), 'the two reports');
	pg_assert_same('0', pg_list_edit_parse($columns['enabled'], '0')['value'], 'disabled is read as 0');
	pg_assert_false(pg_list_edit_parse($columns['enabled'], '2')['ok'], 'nothing else');
}

function test_key_code_quick_form_values_are_the_screen_form_with_one_change()
{
	$row = pg_test_key_code_quick_row();
	$values = pg_key_code_quick_form_values($row, 'notes', 'New note');

	pg_assert_same('New note', $values['notes'], 'the change');
	pg_assert_same('VIP<1>', $values['code'], 'the rest as stored');
	pg_assert_same(prepare_form_data_for_output('2026-12-31', 'date', false), $values['expiration_date'], 'the date in the site\'s order, as the screen opens it');
	pg_assert_same('1', $values['enabled'], 'enabled on');
	pg_assert_same('1', $values['enabled_was'], 'and what it was, so the save keeps the stored flag');
	pg_assert_same('', $values['single_use'], 'a switch that is off posts nothing');

	$off = pg_key_code_quick_form_values($row, 'enabled', '0');
	pg_assert_same('', $off['enabled'], 'turning enabled off');
	pg_assert_same('1', $off['enabled_was'], 'against the stored flag');

	pg_assert_same('', pg_key_code_quick_form_values(pg_test_key_code_quick_row(array('expiration_date' => '0000-00-00')), 'code', 'X')['expiration_date'], 'a code that never expires opens blank');
}

function test_key_code_quick_cells_carry_the_values_their_fields_open_with()
{
	$columns = pg_key_code_edit_columns();
	$cells = pg_key_code_list_row_cells(pg_test_key_code_quick_row(), '2026-11-05', $columns);

	pg_assert_same(array_keys(pg_key_code_list_columns()), array_keys($cells), 'a cell for every column, in order');
	pg_assert_contains('edit_key_code.php?id=4', $cells['code']['html'], 'the code opens the key code');
	pg_assert_contains('VIP&lt;1&gt;', $cells['code']['html'], 'escaped');
	pg_assert_same('VIP<1>', $cells['code']['attributes']['data-pg-edit-value'], 'the field opens with the code as stored');
	pg_assert_contains('edit_offer.php?id=9', $cells['offer_code']['html'], 'the offer code opens its offer');
	pg_assert_same('offer_code', $cells['report']['attributes']['data-pg-edit-value'], 'the report');
	pg_assert_same('0', $cells['single_use']['attributes']['data-pg-edit-value'], 'a switch off');
	pg_assert_false(isset($cells['offer_message']['attributes']['data-pg-edit']), 'the offer\'s message is not a field');

	$lines = pg_key_code_list_row_cells(pg_test_key_code_quick_row(array('notes' => "One\nTwo")), '2026-11-05', $columns);
	pg_assert_same("One\nTwo", $lines['notes']['attributes']['data-pg-edit-value'] ?? null, 'notes on more lines are a field, opened with their lines');
	pg_assert_contains('One<br />', $lines['notes']['html'], 'and drawn with their lines');
	pg_assert_same('textarea', $columns['notes']['type']);

	$plain = pg_key_code_list_row_cells(pg_test_key_code_quick_row(), '2026-11-05', array());
	pg_assert_false(isset($plain['code']['attributes']['data-pg-edit']), 'no fields without quick edit');

	$answer = pg_key_code_quick_saved($cells, 'enabled');
	pg_assert_same('1', $answer['value'], 'the edited field\'s value');
	pg_assert_same('VIP<1>', $answer['cells']['code']['value'], 'the other cells carry theirs');
	pg_assert_false(isset($answer['cells']['enabled']), 'the edited cell is the answer itself');
}

function test_key_code_quick_answer_carries_the_sort_values_of_the_redrawn_cells()
{
	$columns = pg_key_code_edit_columns();
	$row = pg_test_key_code_quick_row(array('expiration_date' => '2027-03-01', 'last_modified_timestamp' => 1767225600));
	$answer = pg_key_code_quick_saved(pg_key_code_list_row_cells($row, '2026-11-05', $columns), 'expiration_date');

	pg_assert_same((string) strtotime('2027-03-01'), $answer['sort'] ?? null, 'the edited date sorts by its new day, not the one the list was drawn with');
	pg_assert_same('1767225600', $answer['cells']['last_modified']['sort'] ?? null, 'Last Modified sorts by the save');
	pg_assert_same('VIP<1>', $answer['cells']['code']['sort'] ?? null, 'a changed code sorts by its new text');
	pg_assert_same('1', $answer['cells']['enabled']['sort'] ?? null, 'the switches too');
	pg_assert_false(isset($answer['cells']['notes']['sort']), 'a cell sorted by its text carries none');
}

function test_key_code_quick_values_as_stored_change_nothing()
{
	$row = pg_test_key_code_quick_row(array('enabled' => '0', 'single_use' => '0', 'expiration_date' => '0000-00-00'));

	// What pg_key_code_form_values() gives for the row unchanged: switches
	// that are off as the unticked boxes post them, a never date as ''.
	$same = array('VIP<1>', 'SUMMER', '0', '', 'For the fair', '', 'offer_code');
	pg_assert_false(pg_key_code_quick_changed($same, $row), 'a switch off and a blank date are the stored values');

	$crlf = pg_test_key_code_quick_row(array('notes' => "One\r\nTwo"));
	pg_assert_false(pg_key_code_quick_changed(array('VIP<1>', 'SUMMER', '1', '2026-12-31', "One\nTwo", '', 'offer_code'), $crlf), 'notes the edit screen stored with CR LF');

	pg_assert_true(pg_key_code_quick_changed(array('VIP<1>', 'SUMMER', '0', '', 'For the fair', '1', 'offer_code'), $row), 'single-use turned on');
	pg_assert_true(pg_key_code_quick_changed(array('VIP<1>', 'SUMMER', '0', '2027-01-01', 'For the fair', '', 'offer_code'), $row), 'a date given');
	pg_assert_true(pg_key_code_quick_changed(array('VIP<2>', 'SUMMER', '0', '', 'For the fair', '', 'offer_code'), $row), 'the code');
}
