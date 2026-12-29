<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that Profit and loss (erp_profit_report(), includes/erp/profit.php)
 * asks as many queries for a thousand documents as for a few, and that reading
 * them together (includes/erp/profit_reads.php) moved no figure: the whole
 * report of a made-up shop is held against tests/erp_profit_books.json,
 * written when every five hundred ids were read by a query of their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

/**
 * Products: a screw of 0.0085 (1), a cable (2), a kit of both (3), goods
 * without a cost (4), labour (5), a gift card (6), a kit with labour (7), a
 * screw whose move has no cost (8); 99 was deleted.
 */
function erp_profit_books_test_shop()
{
	$service = array('shippable' => 0, 'inventory' => 0);
	$shop = array(
		'base' => 'TRY',
		'marked' => true,
		'products' => array(array('id' => 1, 'name' => 'screw', 'short_description' => 'Screw'), array('id' => 2, 'name' => 'cable'), array('id' => 3, 'name' => 'kit', 'bundle' => 1),
			array('id' => 4, 'name' => 'uncosted'), array('id' => 5, 'name' => 'labour') + $service, array('id' => 6, 'name' => 'card', 'gift_card' => 1),
			array('id' => 7, 'name' => 'installed', 'bundle' => 1), array('id' => 8, 'name' => 'part')),
		'product_bundle_items' => array(array('bundle_id' => 3, 'product_id' => 1, 'quantity' => 3), array('bundle_id' => 3, 'product_id' => 2),
			array('bundle_id' => 7, 'product_id' => 2), array('bundle_id' => 7, 'product_id' => 5)),
		'erp_product_costs' => array(array('product_id' => 1, 'avg_cost' => 1, 'avg_cost_fine' => 8500), array('product_id' => 2, 'avg_cost' => 1234), array('product_id' => 8, 'avg_cost' => 333)),
		'erp_accounts' => array(array('id' => 1, 'title' => 'Ada'), array('id' => 2, 'title' => 'Bora')),
		'erp_expenses' => array(array('id' => 1, 'expense_date' => '2026-02-10', 'net_base' => 700, 'total_base' => 840, 'tax_base' => 140)),
		'erp_expense_categories' => array(array('id' => 1, 'name' => 'Rent')),
		'orders' => array(array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-05 12:00:00 UTC'), 'subtotal' => 9000, 'total' => 9000)),
		'order_items' => array(array('id' => 1, 'order_id' => 1, 'product_id' => 2, 'quantity' => 2, 'price' => 3000), array('id' => 2, 'order_id' => 1, 'product_id' => 3, 'price' => 3000)),
		'erp_invoices' => array(), 'erp_invoice_items' => array(), 'erp_stock_moves' => array(), 'erp_invoice_item_components' => array(),
	);

	// id => day, account, lines (product, quantity, total, changes), changes.
	// A line's id is ten times its document's, and its place.
	$usd = array('currency' => 'USD', 'exchange_rate' => 41.3377);
	$back = array('doc_type' => 'return');
	$documents = array(
		// The last day of the year before, and the two ends of the year.
		1 => array('2025-12-31', 1, array(array(1, 7, 500), array(2, 3, 9000))),
		2 => array('2026-01-01', 1, array(array(1, 5, 1000), array(1, 7, 1100), array(0, 1, 333))),
		3 => array('2026-12-31', 2, array(array(2, 1, 5000, array('discount_amount' => 500)), array(4, 2, 800))),
		4 => array('2027-01-01', 2, array(array(2, 1, 5000))),
		// Cancelled, and a draft.
		5 => array('2026-02-01', 1, array(array(2, 1, 7777)), array('status' => 'cancelled')),
		6 => array('2026-02-01', 1, array(array(2, 1, 8888)), array('status' => 'draft')),
		// A second currency, given back in two parts, the second in another month.
		7 => array('2026-02-03', 1, array(array(2, 3, 1001), array(1, 9, 1000), array(99, 1, 77)), $usd),
		8 => array('2026-02-20', 1, array(array(2, 1, 333, array('parent_line_id' => 70))), $usd + $back + array('parent_invoice_id' => 7)),
		9 => array('2026-04-02', 1, array(array(0, 2, 668, array('parent_line_id' => 70)), array(1, 9, 1000, array('parent_line_id' => 71)), array(99, 1, 77, array('parent_line_id' => 72))), $usd + $back + array('parent_invoice_id' => 7)),
		// A return of the year before's invoice, with no move of its own.
		10 => array('2026-01-15', 1, array(array(0, 2, 6000, array('parent_line_id' => 11)), array(0, 3, 214, array('parent_line_id' => 10))), $back + array('parent_invoice_id' => 1)),
		// Kits: with moves, with what they held, with neither; labour; a card.
		11 => array('2026-03-01', 2, array(array(3, 1, 4000), array(3, 2, 8000), array(3, 1, 4000), array(7, 1, 6000), array(5, 1, 2500), array(6, 1, 10000))),
		12 => array('2026-03-09', 2, array(array(3, 1, 4000, array('parent_line_id' => 111)), array(6, 1, 10000, array('parent_line_id' => 115))), $back + array('parent_invoice_id' => 11)),
		// A move without a cost, a line paid for the customer, no account.
		13 => array('2026-03-10', 0, array(array(8, 2, 1500), array(0, 1, 2200, array('on_behalf' => 1)))),
		// Purchases: goods, a cost now, one paid for the customer; and one back.
		14 => array('2026-05-05', 2, array(array(2, 10, 12000), array(0, 1, 1700), array(0, 1, 900, array('on_behalf' => 1))), array('direction' => 'purchase')),
		15 => array('2026-05-06', 2, array(array(0, 1, 700, array('parent_line_id' => 141))), $back + array('direction' => 'purchase', 'parent_invoice_id' => 14)),
	);

	foreach ($documents as $id => $document) {
		$total = 0;

		foreach ($document[2] as $index => $line) {
			$net = $line[2] - ($line[3]['discount_amount'] ?? 0);
			$tax = (int) round($net * 0.2);
			$total += $net + $tax;
			$shop['erp_invoice_items'][] = ($line[3] ?? array()) + array('id' => $id * 10 + $index, 'invoice_id' => $id, 'line_no' => $index + 1,
				'product_id' => $line[0], 'quantity' => $line[1], 'line_total' => $line[2], 'tax_rate' => 20, 'tax_total' => $tax);
		}

		$changes = ($document[3] ?? array()) + array('currency' => 'TRY', 'exchange_rate' => 1);
		$shop['erp_invoices'][] = $changes + array('id' => $id, 'issue_date' => $document[0], 'account_id' => $document[1], 'grand_total' => $total,
			'grand_total_base' => (int) round($total * $changes['exchange_rate']));
	}

	// The other sales lines have no move: their cost is an estimate.
	foreach (array(array(11, 2, 'sale', 3600), array(20, 1, 'sale', 5), array(30, 2, 'sale', 1100), array(70, 2, 'sale', 3700), array(80, 2, 'sales_return', -1233),
		array(110, 1, 'sale', 3), array(110, 2, 'sale', 1200), array(130, 8, 'sale', 0)) as $index => $move) {
		$shop['erp_stock_moves'][] = array('id' => $index + 1, 'line_id' => $move[0], 'product_id' => $move[1], 'kind' => $move[2], 'cost_total' => $move[3], 'unit_cost' => abs($move[3]));
	}

	foreach (array(array(110, 1, 3), array(110, 2, 1), array(111, 1, 4), array(111, 2, 2)) as $index => $part) {
		$shop['erp_invoice_item_components'][] = array('id' => $index + 1, 'line_id' => $part[0], 'product_id' => $part[1], 'quantity' => $part[2]);
	}

	return $shop;
}

// Each period's report and its number of queries; null where the run is not
// possible.
function erp_profit_books_test_run($periods, $copies = 1)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_gift_card_profit_run.php') . ' '
		. escapeshellarg((string) json_encode(array('periods' => $periods, 'copies' => $copies) + erp_profit_books_test_shop())) . ' 2>&1', $lines);
	$runs = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($runs), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));

	return is_array($runs) ? $runs : null;
}

// What is not zero in a report, down to its rows.
function erp_profit_books_test_figures($value)
{
	if (!is_array($value)) {
		return $value;
	}

	return array_filter(array_map('erp_profit_books_test_figures', $value), function ($part) {
		return !in_array($part, array(0, 0.0, '', null, false, array()), true);
	});
}

function erp_profit_books_test_periods()
{
	return array(
		'year' => array('2026-01-01', '2026-12-31'),
		'year_with_orders' => array('2026-01-01', '2026-12-31', true),
		'first_day' => array('2026-01-01', '2026-01-01'),
		'last_day' => array('2026-12-31', '2026-12-31'),
		'over_the_year_end' => array('2025-12-31', '2026-01-31'),
		'second_return_alone' => array('2026-04-01', '2026-04-30'),
		'empty' => array('2028-01-01', '2028-01-31'),
	);
}

function test_erp_profit_read_together_keeps_every_figure()
{
	$runs = erp_profit_books_test_run(erp_profit_books_test_periods());

	if ($runs === null) {
		return;
	}

	$kept = json_decode((string) file_get_contents(__DIR__ . '/erp_profit_books.json'), true);
	pg_assert_same(array_keys(erp_profit_books_test_periods()), array_keys($kept));

	foreach ($kept as $name => $report) {
		// Through JSON as the kept one, so 2.0 and 2 are the same quantity.
		$now = json_decode((string) json_encode(erp_profit_books_test_figures($runs[$name]['report'])), true);
		pg_assert_same($report, $now, $name);
	}
}

// 60 copies are 660 documents of the year and more than 1,000 lines.
function test_erp_profit_asks_no_more_queries_for_more_documents()
{
	$period = array('year' => array('2026-01-01', '2026-12-31'));
	$few = erp_profit_books_test_run($period, 2);
	$many = erp_profit_books_test_run($period, 60);

	if (($few === null) || ($many === null)) {
		return;
	}

	pg_assert_same(30 * $few['year']['report']['totals']['sales'], $many['year']['report']['totals']['sales'], 'the copies are in the report');
	pg_assert_same($few['year']['queries'], $many['year']['queries']);
}

function test_erp_profit_id_lists_name_each_id_once()
{
	pg_assert_same(array(), erp_profit_id_lists(array()));
	pg_assert_same(array(), erp_profit_id_lists(array(0, '', null, -4)));
	pg_assert_same(array('3,1,2'), erp_profit_id_lists(array('3', 1, 3, 0, '2')));

	$lists = erp_profit_id_lists(range(1, ERP_PROFIT_READ_IDS + 1));
	pg_assert_same(2, count($lists));
	pg_assert_same((string) (ERP_PROFIT_READ_IDS + 1), $lists[1]);
}

// By id within each five hundred by day, and not over the whole period.
function test_erp_profit_document_order_keeps_the_days_apart()
{
	pg_assert_same(array(), erp_profit_document_order(array()));
	pg_assert_same(array(2, 5, 9), erp_profit_document_order(array(9, 2, 5)));

	$ordered = erp_profit_document_order(array_merge(range(1000, 501), array(7, 3)));
	pg_assert_same(501, $ordered[0]);
	pg_assert_same(array(1000, 3, 7), array_slice($ordered, 499));
}

function test_erp_profit_products_to_cost_leaves_the_costed_lines()
{
	$line = function ($id, $product_id, $parent_line_id = 0) {
		return array('id' => $id, 'product_id' => $product_id, 'parent_line_id' => $parent_line_id);
	};
	$move = function ($line_id, $product_id, $cost) {
		return array('line_id' => $line_id, 'product_id' => $product_id, 'kind' => 'sale', 'cost_total' => $cost, 'unit_cost' => $cost);
	};

	// Line 1 has its cost, 2 none, 3 a move without one, 4 is a return of 1,
	// 5 names no product, 6 is a bundle that kept what it held, and 7 a return
	// that takes its product from the line it points at.
	$ids = erp_profit_products_to_cost(
		array($line(1, 11), $line(2, 12), $line(3, 13), $line(4, 11, 1), $line(5, 0), $line(6, 16), $line(7, 0, 90)),
		array(1 => $line(1, 11), 90 => $line(90, 19)),
		array($move(1, 11, 500), $move(3, 13, 0)),
		array(6 => array(array('line_id' => 6, 'product_id' => 21, 'quantity' => 1)))
	);
	sort($ids);
	pg_assert_same(array(12, 13, 16, 19, 21), $ids);
}
