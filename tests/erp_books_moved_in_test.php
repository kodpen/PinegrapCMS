<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a firm that brings its books in from another program: two people
 * of one name in the accounts file and on the Opening balances form, what is
 * left of an opening balance, and a document dated before it
 * (includes/erp/import.php, includes/fn/erp_openings.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');

// The second Ayşe was skipped as a repeat of the first, so her card and what
// she owes never came in.
function test_erp_import_two_people_of_one_name_in_a_file()
{
	$seen = array();
	$row = function ($phone, $email = '') {
		return array('tax_number' => '', 'email' => $email, 'title' => 'Ayşe Yılmaz', 'phone' => $phone);
	};

	pg_assert_same(0, erp_import_file_duplicate($row('0532 555 00 04'), 2, $seen), 'the first');
	pg_assert_same(0, erp_import_file_duplicate($row('0532 555 00 05'), 3, $seen), 'another phone is another person');
	pg_assert_same(3, erp_import_file_duplicate($row('+90 532 555 00 05'), 4, $seen), 'one phone written two ways is one person');
	pg_assert_same(2, erp_import_file_duplicate($row('5325550004'), 5, $seen), 'and so it is without its first zero');
	pg_assert_same(2, erp_import_file_duplicate($row(''), 6, $seen), 'a row without a phone says nothing else');
}

// Her phone and city were written over the card of the other one.
function test_erp_import_name_with_another_phone_is_not_that_account()
{
	$one = array(array('id' => '4', 'phone' => '0532 555 00 04'));

	pg_assert_same(array('id' => 0, 'by' => 'phone'), erp_import_title_pick($one, '0532 555 00 05'), 'another phone');
	pg_assert_same(array('id' => 4, 'by' => 'title'), erp_import_title_pick($one, '+90 532 555 00 04'), 'the same phone');
	pg_assert_same(array('id' => 4, 'by' => 'title'), erp_import_title_pick($one, ''), 'no phone on the row');
	pg_assert_same(array('id' => 4, 'by' => 'title'), erp_import_title_pick(array(array('id' => '4', 'phone' => '')), '0532'), 'none on the card');
	pg_assert_contains("\$existing['by'] === 'phone'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/import.php'), 'the plan refuses such a row');
}

// Both rows read "Ayşe Yılmaz", and the balance went to whichever came first.
function test_erp_openings_rows_of_one_name_say_which()
{
	$account = array('id' => 4, 'title' => 'Ayşe Yılmaz', 'kind' => 'customer', 'tax_number' => '', 'city' => 'Ankara', 'currency' => 'TRY');
	$row = erp_openings_row($account, array(), array(), 'TRY', '', 'Ayşe Yılmaz (Ankara · #4)');

	pg_assert_contains('>Ayşe Yılmaz (Ankara · #4)</a>', $row, 'the name in the row');
	pg_assert_contains(h(lang(array('string' => 'Amount: {var:1}', 'vars' => 'Ayşe Yılmaz (Ankara · #4)'))), $row, 'and what a screen reader hears for the box');
	pg_assert_contains('>Ayşe Yılmaz</a>', erp_openings_row($account, array(), array(), 'TRY', ''), 'a name of its own stays as it is');
	pg_assert_contains('erp_account_labels(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php'), 'compared with every account, not with this page alone');
}
