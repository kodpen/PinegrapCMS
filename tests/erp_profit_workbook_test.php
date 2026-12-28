<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the first sheet of the Profit and loss workbook
 * (erp_profit_workbook() in includes/erp/profit.php) says the same as the
 * statement on the screen (erp_profit.php): the same rows in the same order,
 * and none that the screen leaves out. The shops are worked out by
 * helpers/gift_card_sales_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

// The first sheet's rows of a shop that sold one card of 50.00, under the
// heading and the two dates; null where the run is not possible.
function erp_profit_workbook_test_rows($order, $base)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite') || !class_exists('ZipArchive')) {
		return null;
	}

	$shop = array(
		'base' => $base,
		'zone' => 'UTC',
		'from' => '2026-03-01',
		'to' => '2026-03-31',
		'products' => array(array('id' => 2, 'name' => 'CARD', 'gift_card' => 1)),
		'orders' => array($order + array('id' => 1, 'order_number' => 101, 'subtotal' => 5000, 'total' => 5000)),
		'order_items' => array(array('id' => 11, 'order_id' => 1, 'product_id' => 2, 'price' => 5000)),
	);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/gift_card_sales_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
	$figures = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($figures), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	return is_array($figures) ? array_slice($figures['workbook'], 3) : null;
}

function test_erp_profit_workbook_shows_the_gift_cards_sold()
{
	$last = strtotime('2026-03-31 23:00:00 UTC');
	$cases = array(
		'sold in the period' => array(array('order_date' => $last), 'TRY', '50.00'),
		'sold the day after it' => array(array('order_date' => $last + 7200), 'TRY', null),
		// orders.refunded_amount does not say what it was for: the row stays.
		'sold and given back' => array(array('order_date' => $last, 'refunded_amount' => 5000), 'TRY', '50.00'),
		// A base of euros, the card charged in dollars at 0.50.
		'another base currency' => array(array('order_date' => $last, 'charged_currency' => 'USD', 'charged_rate' => 0.5), 'EUR', '25.00'),
	);

	foreach ($cases as $name => $case) {
		$rows = erp_profit_workbook_test_rows($case[0], $case[1]);

		if ($rows === null) {
			return;
		}

		pg_assert_same(array_merge(
			array(array('Sales', '0.00'), array('Returns', '0.00'), array('Net sales', '0.00')),
			($case[2] === null) ? array() : array(array('    Gift cards sold, not in net sales', $case[2])),
			array(array('Cost of goods sold', '0.00'), array('Gross profit', '0.00'), array('Costs from purchase invoices', '0.00'), array('Expenses', '0.00'), array('Net profit', '0.00'))
		), $rows, $name);
	}
}

// A report with something in every row the screen can draw.
function erp_profit_workbook_test_report()
{
	return array(
		'from' => '2026-03-01',
		'to' => '2026-03-31',
		'totals' => erp_profit_finish(array('sales' => 90000, 'order_sales' => 20000, 'returns' => 10000, 'cogs' => 30000, 'cogs_estimated' => 500,
			'goods_lost' => 6000, 'goods_sent_again' => 700, 'purchase_costs' => 1000, 'expenses' => 2000, 'given_up' => 300, 'exchange_difference' => -400, 'cash_rounding' => 5) + erp_profit_blank()),
		'orders' => array('included' => true),
		'goods_lost' => array('returns' => array('rows' => 1, 'amount' => 1000, 'unfit' => 1000, 'held' => 0), 'not_back' => array('rows' => 0), 'counts' => array('rows' => 1, 'amount' => 2000, 'id' => 1), 'picks' => array('rows' => 1, 'amount' => 3000)),
		'goods_sent_again' => array('orders' => array(array('id' => 7, 'number' => '107', 'amount' => 700, 'uncosted' => 0))),
		'expenses' => array('categories' => array(array('name' => 'Rent', 'code' => '770', 'cost' => 1500), array('name' => 'Other', 'code' => '', 'cost' => 500))),
		'exchange_rows' => 1,
		'rounding_rows' => 1,
	);
}

function test_erp_profit_workbook_rows_leave_out_what_the_screen_does()
{
	$report = erp_profit_workbook_test_report();
	$full = erp_profit_summary_rows($report, -700);
	$amounts = array();

	foreach (array_slice($full, 2) as $row) {
		$amounts[] = is_array($row[1]) ? $row[1]['v'] : $row[1];
	}

	pg_assert_same(array(90000, 20000, -10000, 100000, -700, -30000, 500, -6000, -1000, -2000, -3000, -700, -700, 63300, -1000, -2000, -1500, -500, -300, -400, 5, 59605), $amounts, 'every row, a sum of cards below zero too');

	$report['totals'] = array_fill_keys(array_keys($report['totals']), 0);
	$report['orders']['included'] = false;
	$report['goods_lost'] = array_map(function ($part) { return array('rows' => 0) + $part; }, $report['goods_lost']);
	$report['goods_sent_again']['orders'] = array();
	$report['expenses']['categories'] = array();
	$report['exchange_rows'] = $report['rounding_rows'] = 0;
	$bare = erp_profit_summary_rows($report, 0);

	pg_assert_same(array('Sales', 'Returns', 'Net sales', 'Cost of goods sold', 'Gross profit', 'Costs from purchase invoices', 'Expenses', 'Net profit'), array_column(array_slice($bare, 2), 0));
	pg_assert_same('', $bare[6][2], 'no margin without a sale');
}

// A row added to the statement on the screen is missed here until the
// workbook has it, at the same place.
function test_erp_profit_workbook_follows_the_screen()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_profit.php');
	$start = strpos($screen, '$output_statement = ');
	$screen = substr($screen, $start, strpos($screen, '</table>', $start) - $start);

	preg_match_all('/<th scope="row"[^>]*>\' \. (?:h\()?lang\(\'([^\']+)\'\)|(\$output_goods_lost|\$output_goods_sent_again|\$output_expense_lines)/', $screen, $found, PREG_SET_ORDER);
	$labels = array();

	foreach ($found as $row) {
		if (!isset($row[2])) {
			$labels[] = $row[1];
		} elseif ($row[2] === '$output_goods_lost') {
			array_push($labels, 'Goods lost', 'Returned goods not fit for sale', 'Missing in stock counts, less what was found', 'Counted while packing an order');
		} elseif ($row[2] === '$output_goods_sent_again') {
			array_push($labels, 'Goods sent again', 'Order #107');
		} else {
			array_push($labels, 'Rent 770', 'Other');
		}
	}

	$rows = array();

	foreach (array_slice(erp_profit_summary_rows(erp_profit_workbook_test_report(), 700), 2) as $row) {
		// On the screen the estimated part is a note under the cost.
		if (strpos($row[0], 'Of the cost of goods') === false) {
			$rows[] = trim($row[0]);
		}
	}

	pg_assert_same($labels, $rows);
}
