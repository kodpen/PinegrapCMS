<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names of the customer rhythm list and its CSV
 * (includes/fn/customer_rhythm_report.php): a customer is named, and linked
 * to Edit Contact, only when the reader may open that contact; a role-3
 * reader gets "Name not shown" for a contact outside their contact groups.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _crrn_test_record($contact_id)
{
	return array(
		'id' => 3, 'contact_id' => $contact_id, 'orders' => 4, 'first_order_at' => 0, 'last_order_at' => 1790000000 - (45 * 86400), 'last_order_id' => 9,
		'interval_days' => 30, 'stage' => 4, 'chance' => 31, 'expected_value' => 5000, 'next_due_at' => 0,
		'contact_first_name' => 'Ayşe', 'contact_last_name' => 'Kaya', 'order_number' => '1009',
	);
}

// A name reader who may not open the contact sees neither the name nor a link.
function test_customer_rhythm_names_hidden_when_contact_refused()
{
	$row = pg_customer_rhythm_list_row(_crrn_test_record(12), true, 1790000000, false);
	$html = $row['cells']['customer']['html'];

	pg_assert_false(strpos($html, 'Ayşe') !== false, 'no name');
	pg_assert_false(strpos($html, 'edit_contact.php') !== false, 'no link');
	pg_assert_contains('Name not shown', $html);
}

// The contact the reader may open is named and linked; a buyer with no
// contact is named without a link.
function test_customer_rhythm_names_shown_when_contact_admitted()
{
	$row = pg_customer_rhythm_list_row(_crrn_test_record(12), true, 1790000000, true);
	pg_assert_contains('<a href="edit_contact.php?id=12">Ayşe Kaya</a>', $row['cells']['customer']['html']);

	$row = pg_customer_rhythm_list_row(_crrn_test_record(0), true, 1790000000, true);
	pg_assert_contains('Ayşe Kaya', $row['cells']['customer']['html']);
	pg_assert_false(strpos($row['cells']['customer']['html'], '<a ') !== false, 'no link without a contact');
}

// Who may be named: none without the contacts right, everyone for roles
// 0-2, and for role 3 only a contact in one of the reader's groups (a
// buyer with no contact is never named to role 3).
function test_customer_rhythm_names_may_name()
{
	pg_assert_false(pg_customer_rhythm_may_name(array('role' => 0), 12, false));
	pg_assert_true(pg_customer_rhythm_may_name(array('role' => 2), 12, true));
	pg_assert_true(pg_customer_rhythm_may_name(array('role' => 1), 0, true), 'a buyer with no contact, for a manager');
	pg_assert_false(pg_customer_rhythm_may_name(array('role' => 3, 'id' => 5), 0, true), 'a buyer with no contact, for role 3');
}

// The CSV reads the same rule as a column: always for roles 0-2, the
// reader's contact groups for role 3, nothing for role 3 without a group.
function test_customer_rhythm_names_csv_rule()
{
	pg_assert_same('1', pg_customer_rhythm_may_name_sql(1, array()));
	pg_assert_same('(1 AND (customer_rhythm.contact_id IN (SELECT contact_id FROM contacts_contact_groups_xref WHERE contact_group_id IN (4,7))))', pg_customer_rhythm_may_name_sql(3, array(4, '7', 0)));
	pg_assert_same('(1 AND (0 = 1))', pg_customer_rhythm_may_name_sql(3, array()));
	pg_assert_contains(' AS may_name', pg_customer_rhythm_list_from(true, '1')[1]);

	$record = _crrn_test_record(12);
	$cells = str_getcsv(pg_customer_rhythm_csv_line($record + array('may_name' => '0'), 1790000000, 'TRY'), ',', '"', '\\');
	pg_assert_same('', $cells[0], 'no name for a refused contact');
	pg_assert_same('1009', $cells[5]);

	$cells = str_getcsv(pg_customer_rhythm_csv_line($record + array('may_name' => '1'), 1790000000, 'TRY'), ',', '"', '\\');
	pg_assert_same('Ayşe Kaya', $cells[0]);

	$cells = str_getcsv(pg_customer_rhythm_csv_line($record, 1790000000, 'TRY'), ',', '"', '\\');
	pg_assert_same('', $cells[0], 'no rule column, no name');
}
