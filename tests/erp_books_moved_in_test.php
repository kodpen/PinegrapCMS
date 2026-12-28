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

// An invoice of November was added to an opening balance of 31 December that
// already held it, and the customer owed it twice.
function test_erp_opening_day_and_the_warning_of_a_document_before_it()
{
	$openings = array('account' => array(1 => '2026-12-31'), 'contact' => array());

	pg_assert_same('2026-12-31', erp_opening_covers_day(1, '2026-11-20', $openings), 'before it');
	pg_assert_same('2026-12-31', erp_opening_covers_day(1, '2026-12-31', $openings), 'on its day');
	pg_assert_same('', erp_opening_covers_day(1, '2027-01-01', $openings), 'after it');
	pg_assert_same('', erp_opening_covers_day(2, '2026-11-20', $openings), 'an account without one');
	pg_assert_same('', erp_opening_covers_day(1, '', $openings), 'no day');

	pg_assert_same('', erp_opening_twice_text('', 'invoice'), 'nothing to say');
	pg_assert_true(erp_opening_twice_text('2026-12-31', 'invoice') !== erp_opening_twice_text('2026-12-31', 'money'), 'each says what to take back');

	foreach (array('add_erp_manual_invoice.php' => 'invoice', 'edit_erp_invoice_draft.php' => 'invoice', 'add_erp_receipt.php' => 'money', 'erp_bank_statement.php' => 'money') as $file => $what) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("erp_opening_twice_warning(", $source, $file);
		pg_assert_contains("'" . $what . "')", $source, $file);
	}
}

// Record the N suggested lines posted the payments of December too, which
// the opening balance had already taken off.
function test_erp_bank_line_before_the_opening_is_not_suggested()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');

	$line = function ($id, $day) {
		return array('id' => $id, 'status' => 'new', 'doc_date' => $day, 'amount' => 100, 'direction' => 'in');
	};
	$suggest = function ($line) {
		return array('account_id' => 1, 'invoice_id' => ($line['id'] === 3) ? 9 : 0, 'reason' => '');
	};
	$none = function () {
		return array();
	};
	$open = function () {
		return '';
	};
	$opened = function () {
		return array('account' => array(1 => '2026-12-31'), 'contact' => array());
	};
	$lines = array($line(1, '2026-12-20'), $line(2, '2027-01-02'), $line(3, '2026-12-21'));

	pg_assert_same(array(2, 3), array_keys(erp_bank_statement_suggestions($lines, $suggest, $open, $none, $opened)), 'only the line that closes an invoice of these books stays from before');
}

// The note named what was owed on the first day, long after it was paid, and
// the dashboard and the assistants never named it at all.
function test_erp_openings_left_is_what_no_payment_covered_yet()
{
	$opened = function ($id, $amount, $base = null, $currency = 'TRY') {
		return array('account_id' => $id, 'title' => 'Cari ' . $id, 'currency' => $currency, 'at_par' => ($base === null) ? 1 : 0, 'amount' => $amount, 'amount_base' => ($base === null) ? $amount : $base);
	};
	$moves = array(
		array('account_id' => 1, 'currency' => 'TRY', 'at_par' => 1, 'position' => 1000),
		array('account_id' => 2, 'currency' => 'TRY', 'at_par' => 1, 'position' => 0),
		array('account_id' => 3, 'currency' => 'EUR', 'at_par' => 0, 'position' => 100),
		array('account_id' => 4, 'currency' => 'TRY', 'at_par' => 1, 'position' => 900),
		array('account_id' => 5, 'currency' => 'TRY', 'at_par' => 1, 'position' => 700),
	);
	$rows = array(
		array('account_id' => 4, 'direction' => 'sales', 'currency' => 'TRY', 'exchange_rate' => 1, 'open' => 600),
		array('account_id' => 5, 'direction' => 'purchase', 'currency' => 'TRY', 'exchange_rate' => 1, 'open' => 200),
	);
	$openings = array($opened(1, 1000), $opened(2, 500), $opened(3, 400, 20040, 'EUR'), $opened(4, 800), $opened(5, 800));
	$left = erp_openings_left_fold($openings, $moves, $rows, 'sales', 'TRY', true);

	pg_assert_same(array(1, 3, 4, 5), array_keys($left['accounts']), 'the paid one is gone');
	pg_assert_same(1000, $left['accounts'][1]['amount'], 'nothing paid');
	pg_assert_same(5010, $left['accounts'][3]['amount'], 'a quarter of the euros, at the rate it was opened at');
	pg_assert_same(300, $left['accounts'][4]['amount'], 'what the open invoices do not explain');
	pg_assert_same(800, $left['accounts'][5]['amount'], 'never more than was brought in');
	pg_assert_same(1000 + 5010 + 300 + 800, $left['amount'], 'in all');

	$moves[0]['position'] = -300;
	$purchase = erp_openings_left_fold(array($opened(1, 1000)), $moves, array(), 'purchase', 'TRY', true);
	pg_assert_same(300, $purchase['amount'], 'and what the firm owes, the other way round');
}

function test_erp_openings_left_is_named_wherever_what_is_owed_is_told()
{
	pg_assert_same('', erp_openings_card_note('2 belge', array('accounts' => array(), 'amount' => 0)) === '2 belge' ? '' : 'x', 'nothing left, the note stays');
	pg_assert_contains(erp_money_out(5000), erp_openings_card_note('2 belge', array('accounts' => array(1 => array()), 'amount' => 5000)), 'the figure beside the documents');

	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_reports.php');
	pg_assert_true(array_key_exists('openings', erp_api_aging_report_schema()), 'the aging report of the API');
	pg_assert_true(array_key_exists('openings', erp_api_dashboard_side_schema()), 'its dashboard');
	pg_assert_contains('erp_openings_card_note(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_dashboard.php'), 'the ERP Dashboard');
}

// The same number written with its country code in a second file named
// neither of two namesakes, though it names the only one.
function test_erp_import_one_of_two_namesakes_by_the_number_with_its_country_code()
{
	$rows = array(array('id' => 8, 'phone' => '0533 111 22 33'), array('id' => 9, 'phone' => '0533 111 22 44'), array('id' => 10, 'phone' => ''));

	pg_assert_same(array('id' => 8, 'by' => 'title'), erp_import_title_pick($rows, '+90 533 111 22 33'), 'with the code');
	pg_assert_same(array('id' => 9, 'by' => 'title'), erp_import_title_pick($rows, '5331112244'), 'without the zero');
	pg_assert_same(array('id' => 0, 'by' => 'titles'), erp_import_title_pick($rows, '0533 111 22 55'), 'nobody\'s number');
	pg_assert_same(array('id' => 0, 'by' => 'titles'), erp_import_title_pick($rows, ''), 'no number');
}

// Asked "who owes me what", an assistant is given figures without names: the
// accounts of the openings are left out as those of the invoices are, and the
// report's description says the openings are a figure of their own.
function test_erp_openings_are_told_to_an_assistant_without_names()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');

	pg_assert_same(array('total' => 10, 'openings' => 5, 'openings_count' => 1), ws_report_ai_figures('aging', array('total' => 10, 'openings' => 5, 'openings_count' => 1, 'openings_by_account' => array(array('title' => 'Acme')), 'accounts' => array(array('title' => 'Acme')))), 'no name');
	pg_assert_contains('openings', ws_report_ai_catalogue()['aging']['about'], 'the aging report says it');
	pg_assert_contains('openings', ws_report_ai_catalogue()['erp_dashboard']['about'], 'the first screen says it');
}
