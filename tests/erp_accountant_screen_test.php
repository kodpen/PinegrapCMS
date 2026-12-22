<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Accountant screen's Summary tab (erp_accountant_screen_summary()): a
 * card a kind of document the pack's Summary sheet has, expenses only when
 * they are there, the VAT result with the withheld VAT taken off only when
 * the rule says so, and an empty period told apart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');

function erp_accountant_screen_test_summary()
{
	$kind = function ($count, $net, $vat, $tax2 = 0) {
		return array('count' => $count, 'net' => $net, 'vat' => $vat, 'tax2' => $tax2, 'total' => $net + $vat + $tax2);
	};

	return array(
		'sales' => $kind(4, 100000, 20000),
		'sales_return' => $kind(1, 10000, 2000),
		'purchase' => $kind(3, 50000, 10000),
		'purchase_return' => $kind(0, 0, 0),
		'withholding_sales' => 3000,
		'withholding_purchase' => 0,
		'cancelled' => 2,
		'output_vat' => 18000,
		'input_vat' => 10000,
		'expense_vat' => 0,
	);
}

function test_erp_accountant_screen_summary_cards()
{
	$screen = erp_accountant_screen_summary(erp_accountant_screen_test_summary());

	pg_assert_same(array('sales', 'sales_return', 'purchase', 'purchase_return'), array_column($screen['cards'], 'key'), 'the sheet\'s kinds, in its order, no expenses');
	pg_assert_same(4, $screen['cards'][0]['count']);
	pg_assert_same(100000, $screen['cards'][0]['net']);
	pg_assert_same(20000, $screen['cards'][0]['vat']);
	pg_assert_same(120000, $screen['cards'][0]['total']);
	pg_assert_same(0, $screen['cards'][3]['count'], 'a kind with nothing in it keeps its card');
	pg_assert_false($screen['empty']);
	pg_assert_false($screen['has_tax2']);
	pg_assert_same(2, $screen['cancelled']);
}

function test_erp_accountant_screen_summary_expenses_and_tax2()
{
	$summary = erp_accountant_screen_test_summary();
	$summary['expense'] = array('count' => 2, 'net' => 5000, 'vat' => 1000, 'tax2' => 0, 'total' => 6000);
	$summary['purchase']['tax2'] = 700;
	$screen = erp_accountant_screen_summary($summary);

	pg_assert_same('expense', $screen['cards'][4]['key'], 'expenses last when they are there');
	pg_assert_true($screen['has_tax2'], 'a second tax anywhere shows its row');
}

function test_erp_accountant_screen_summary_result()
{
	$off = erp_accountant_screen_summary(erp_accountant_screen_test_summary(), array('net_withholding' => false));

	pg_assert_same(18000, $off['result']['calculated']);
	pg_assert_same(10000, $off['result']['deductible']);
	pg_assert_same(0, $off['result']['withheld'], 'withheld VAT stays on without the rule');
	pg_assert_same(8000, $off['result']['difference']);

	$on = erp_accountant_screen_summary(erp_accountant_screen_test_summary(), array('net_withholding' => true));

	pg_assert_same(3000, $on['result']['withheld']);
	pg_assert_same(5000, $on['result']['difference'], 'calculated less withheld less deductible');
	pg_assert_true($on['result']['net_withholding']);
}

function test_erp_accountant_screen_summary_empty()
{
	$empty = array(
		'sales' => array('count' => 0, 'net' => 0, 'vat' => 0, 'tax2' => 0, 'total' => 0),
		'sales_return' => array('count' => 0, 'net' => 0, 'vat' => 0, 'tax2' => 0, 'total' => 0),
		'purchase' => array('count' => 0, 'net' => 0, 'vat' => 0, 'tax2' => 0, 'total' => 0),
		'purchase_return' => array('count' => 0, 'net' => 0, 'vat' => 0, 'tax2' => 0, 'total' => 0),
		'cancelled' => 0,
	);

	pg_assert_true(erp_accountant_screen_summary($empty)['empty'], 'no document at all');

	$empty['cancelled'] = 1;
	pg_assert_false(erp_accountant_screen_summary($empty)['empty'], 'a cancelled document is still a document of the period');
	pg_assert_true(erp_accountant_screen_summary(null)['empty'], 'no summary');
	pg_assert_same(0, erp_accountant_screen_summary(null)['result']['difference']);
}

// The Packs table scrolls inside its frame: the frame body holds the table's
// absolutely placed "Actions" heading, or at phone width that heading sits
// past the frame and the whole page scrolls sideways.
function test_erp_accountant_screen_packs_frame_holds_its_table()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_accountant.php');

	pg_assert_true((bool) preg_match('/<div class="pg-report-frame-body[^"]*\bposition-relative\b[^"]*">\s*<table class="pg-report-table" data-pg-sort id="erp_accountant_packs">/', $src),
		'the packs frame body is the positioned box of its table');
}

// The lock date box: the date a refused Lock was sent with, so the reason
// under it speaks of what was typed; else the lock, else last month's end.
function test_erp_accountant_screen_lock_field_value()
{
	pg_assert_same('2030-01-01', erp_accountant_lock_field_value('2026-10-31', '2026-11-30', '2030-01-01'), 'refused date kept');
	pg_assert_same('', erp_accountant_lock_field_value('2026-10-31', '2026-11-30', ''), 'refused empty date kept');
	pg_assert_same('2026-10-31', erp_accountant_lock_field_value('2026-10-31', '2026-11-30', null), 'the lock');
	pg_assert_same('2026-11-30', erp_accountant_lock_field_value('', '2026-11-30', null), 'no lock: last month');
}

// The tab row scrolls inside itself on a phone instead of widening the page:
// the five names are longer than the screen in some languages.
function test_erp_accountant_screen_tab_row_scrolls_in_itself()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_accountant.php');

	pg_assert_true((bool) preg_match('/<nav class="pg-seg pg-list-seg\b[^"]*" id="erp_accountant_tabs"/', $src), 'the row takes the scrolling segments');
	pg_assert_contains("getElementById(\\'erp_accountant_tabs\\')", $src, 'the open tab is scrolled into the row');
}
