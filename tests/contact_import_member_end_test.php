<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a member's end date in Import Contacts: which dates are read, and
 * a member's row whose date cannot be read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');

function test_contact_import_member_end_dates_read()
{
	foreach (array('2026-12-31', '2026/12/31', '2026-12-31 00:00:00') as $cell) {
		pg_assert_same(array('value' => '2026-12-31', 'problem' => ''), pg_contact_import_value('expiration_date', $cell, 0, 'End'), $cell);
	}

	foreach (array('', '0000-00-00') as $cell) {
		pg_assert_same(array('value' => '0000-00-00', 'problem' => ''), pg_contact_import_value('expiration_date', $cell, 0, 'End'), 'no end: "' . $cell . '"');
	}
}

// Other systems write "no end date" as a zero.
function test_contact_import_member_end_zero_is_no_end()
{
	$names = array(0 => 'first_name', 1 => 'member_id', 2 => 'expiration_date');
	$columns = array(0 => 'Name', 1 => 'Member', 2 => 'End');

	foreach (array('0', '0000-00-00', '0000-00-00 00:00:00', '0000-00-00T00:00:00', '0000/00/00', '00.00.0000', '00/00/0000 00:00', ' 0 ',
		'00:00', '00:00:00', '00,00,0000', '00 / 00 / 0000', '0000-00-00T00:00:00Z', '00.00.0000 00.00', '00.00.0000 00.00.00') as $cell) {
		pg_assert_same(array('value' => '0000-00-00', 'problem' => ''), pg_contact_import_value('expiration_date', $cell, 0, 'End'), 'no end: "' . $cell . '"');
		pg_assert_same('', pg_contact_import_member_end_problem(array('Ada', 'M1', $cell), $names), 'the row is imported: "' . $cell . '"');
		pg_assert_same(array('values' => array('first_name' => 'Ada', 'expiration_date' => '0000-00-00'), 'problems' => array()), pg_contact_import_update_values(array('Ada', 'M1', $cell), $names, $columns, array()), 'an update: "' . $cell . '"');
	}

	foreach (array('-', '.', '00.00', '0-', '10', '0000-00-10', '2026-00-00', '00.01.1900', '0 days', '0000-00-00 0', '00/00/0000 000000', '0000-00-00 00:00:0', '0-000-0', '31.12.2026 00.00') as $cell) {
		pg_assert_contains($cell, pg_contact_import_value('expiration_date', $cell, 0, 'End')['problem'], $cell . ' is named');
	}
}

function test_contact_import_member_end_unreadable()
{
	$names = array(0 => 'first_name', 1 => 'member_id', 2 => 'expiration_date');

	foreach (array('12/31/26', 'Dec 31, 2020', '2026-02-30') as $cell) {
		pg_assert_contains($cell, pg_contact_import_member_end_problem(array('Ada', 'M1', $cell), $names), $cell . ' is named');
	}

	pg_assert_same('', pg_contact_import_member_end_problem(array('Ada', 'M1', '2026-12-31'), $names), 'a date');
	pg_assert_same('', pg_contact_import_member_end_problem(array('Ada', 'M1', ''), $names), 'no end');
	pg_assert_same('', pg_contact_import_member_end_problem(array('Ada', ' ', '12/31/26'), $names), 'no member');
	pg_assert_same('', pg_contact_import_member_end_problem(array('Ada', '12/31/26'), array(0 => 'first_name', 1 => 'expiration_date')), 'no member column');
	pg_assert_same('', pg_contact_import_member_end_problem(array('Ada', 'M1'), array(0 => 'first_name', 1 => 'member_id')), 'no end column');
}

function test_contact_import_member_end_screen()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/import_contacts.php');

	pg_assert_contains("switch ((\$member_end_problem === '') ? \$_POST['import_mode'] : '') {", $source, 'such a row makes no contact');
}
