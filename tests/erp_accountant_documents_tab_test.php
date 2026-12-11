<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Accountant screen's Sales and Purchases tabs
 * (erp_accountant_screen_documents()): one side's invoices and returns from
 * the pack's rows, oldest first, a return counted against its side, a
 * cancelled document listed and left out of the totals, a foreign document
 * totalled in the base currency.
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

function erp_accountant_documents_tab_test_document($id, $direction, $type, $status, $date, $total, $currency = null)
{
	return array(
		'id' => $id,
		'direction' => $direction,
		'doc_type' => $type,
		'status' => $status,
		'issue_date' => $date,
		'full_number' => 'D' . $id,
		'parent_number' => ($type === 'return') ? 'D1' : null,
		'account_title' => ($id === 2) ? '' : 'Kept ' . $id,
		'live_title' => 'Live ' . $id,
		'currency' => ($currency === null) ? erp_base_currency() : $currency,
		'exchange_rate' => ($currency === null) ? 1 : 2,
		'grand_total' => $total,
		'grand_total_base' => ($currency === null) ? $total : $total * 2,
		'withholding_total' => 0,
	);
}

function erp_accountant_documents_tab_test_line($net, $vat)
{
	return array(array('line_total' => $net, 'discount_amount' => 0, 'tax_total' => $vat, 'tax2_amount' => 0, 'withholding_amount' => 0));
}

function erp_accountant_documents_tab_test_input()
{
	$d = 'erp_accountant_documents_tab_test_document';

	return array(
		array(
			$d(1, 'sales', 'invoice', 'paid', '2026-11-05', 12000),
			$d(2, 'sales', 'invoice', 'issued', '2026-11-02', 6000),
			$d(3, 'sales', 'return', 'issued', '2026-11-07', 1200),
			$d(4, 'sales', 'invoice', 'cancelled', '2026-11-08', 2400),
			$d(5, 'purchase', 'invoice', 'issued', '2026-11-03', 3600),
			$d(6, 'sales', 'invoice', 'issued', '2026-11-09', 1200, 'EUR'),
		),
		array(
			1 => erp_accountant_documents_tab_test_line(10000, 2000),
			2 => erp_accountant_documents_tab_test_line(5000, 1000),
			3 => erp_accountant_documents_tab_test_line(1000, 200),
			4 => erp_accountant_documents_tab_test_line(2000, 400),
			5 => erp_accountant_documents_tab_test_line(3000, 600),
			6 => erp_accountant_documents_tab_test_line(1000, 200),
		),
	);
}

function test_erp_accountant_screen_documents_rows()
{
	list($documents, $lines) = erp_accountant_documents_tab_test_input();
	$sales = erp_accountant_screen_documents($documents, $lines, 'sales');

	pg_assert_same(array(2, 1, 3, 4, 6), array_column($sales['rows'], 'id'), 'one side only, oldest first');
	pg_assert_same('Live 2', $sales['rows'][0]['account'], 'no kept title: the live card');
	pg_assert_same('Kept 1', $sales['rows'][1]['account'], 'the title the document kept');
	pg_assert_true($sales['rows'][2]['is_return']);
	pg_assert_same('D1', $sales['rows'][2]['parent_number'], 'a return names its invoice');
	pg_assert_same('', $sales['rows'][1]['parent_number']);
	pg_assert_true($sales['rows'][3]['cancelled']);
	pg_assert_same(10000, $sales['rows'][1]['net']);
	pg_assert_same(2000, $sales['rows'][1]['vat']);
	pg_assert_same(12000, $sales['rows'][1]['total']);
	pg_assert_true($sales['rows'][4]['foreign']);
	pg_assert_same(1200, $sales['rows'][4]['total'], 'the document\'s own currency');
	pg_assert_same(2400, $sales['rows'][4]['total_base']);

	$purchases = erp_accountant_screen_documents($documents, $lines, 'purchase');
	pg_assert_same(array(5), array_column($purchases['rows'], 'id'));
	pg_assert_same(1, $purchases['totals']['invoices']['count']);
}

function test_erp_accountant_screen_documents_totals()
{
	list($documents, $lines) = erp_accountant_documents_tab_test_input();
	$totals = erp_accountant_screen_documents($documents, $lines, 'sales')['totals'];

	pg_assert_same(3, $totals['invoices']['count'], 'the cancelled one is not counted');
	pg_assert_same(17000, $totals['invoices']['net'], 'foreign net in the base currency');
	pg_assert_same(3400, $totals['invoices']['vat']);
	pg_assert_same(20400, $totals['invoices']['total']);
	pg_assert_same(1, $totals['returns']['count']);
	pg_assert_same(1200, $totals['returns']['total']);
	pg_assert_same(16000, $totals['net']['net'], 'invoices less returns');
	pg_assert_same(19200, $totals['net']['total']);
	pg_assert_same(1, $totals['cancelled']);
	pg_assert_false($totals['has_tax2']);
}

function test_erp_accountant_screen_documents_empty()
{
	$empty = erp_accountant_screen_documents(array(), array(), 'purchase');

	pg_assert_same(array(), $empty['rows']);
	pg_assert_same(0, $empty['totals']['net']['total']);
	pg_assert_same(0, $empty['totals']['cancelled']);
	pg_assert_same(array(), erp_accountant_screen_documents(null, null, 'nonsense')['rows'], 'nothing given');
}
