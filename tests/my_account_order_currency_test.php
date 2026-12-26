<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order totals of the classic My Account screen
 * (get_my_account.php): a market's order is kept in the currency it was
 * charged in, so its total is printed in that currency
 * (pg_order_total_html() in includes/fn/order_currency.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A EUR order of 50.00 on a lira store read "₺50,00": the total carries the
// order's own currency, the code after the figure when the store lists no
// symbol, and a base order prints as prepare_amount() always wrote it.
function test_my_account_order_total_in_the_order_currency()
{
	$order = array('total' => '50.00', 'charged_currency' => 'EUR');

	pg_assert_same(pg_format_money(50, '€'), pg_order_total_html($order, pg_order_money_parts('EUR', 'TRY', '&#8378;', array('EUR' => '€'))), 'the EUR symbol');
	pg_assert_same(pg_format_money(50, '', ' EUR'), pg_order_total_html($order, pg_order_money_parts('EUR', 'TRY', '&#8378;', array())), 'no symbol listed: the code after the figure');
	pg_assert_same(prepare_amount('50.00'), pg_order_total_html(array('total' => '50.00', 'charged_currency' => ''), pg_order_money_parts('', 'TRY', BASE_CURRENCY_SYMBOL, array())), 'a base order as before');
	pg_assert_same(prepare_amount('50.00'), pg_order_total_html(array('total' => '50.00')), 'a site before the currency columns: as before');
}

// Both order lists of the screen read the order's currency and print the
// total through it, never with the base symbol alone.
function test_my_account_order_lists_read_the_order_currency()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_my_account.php');

	pg_assert_contains('$charged_sql = pg_order_charged_ready() ?', $screen, 'the currency column is probed before it is read');
	pg_assert_same(2, substr_count($screen, '(total / 100) AS total" . $charged_sql . "'), 'complete and cancelled orders read it');
	pg_assert_same(2, substr_count($screen, "\$order['total_info'] = pg_order_total_html(\$order);"), 'both lists print the total in it');
	pg_assert_false(strpos($screen, "prepare_amount(\$order['total'])") !== false, 'no order total is printed in the base currency alone');
}

// While a move from dollars to lira runs, an order of $556.48 it had not
// reached yet read "₺556.48". The rows say which order it is, so no order is
// read again for it.
function test_my_account_order_history_while_the_base_currency_moves()
{
	if (!function_exists('exec')) {
		return;
	}

	$order = function ($id, $date, $charged = '', $status = 'complete') {
		return array('id' => $id, 'status' => $status, 'order_date' => $date, 'total' => '556.48', 'charged_currency' => $charged);
	};
	$orders = array($order(1, 500), $order(2, 500, '', 'cancelled'), $order(3, 500, 'EUR'), $order(9, 500, 'USD'), $order(11, 2000));
	$move = array('old' => 'USD', 'new' => 'TRY', 'rate' => '40.00000000', 'at' => 1000, 'finished' => 0,
		'places' => array('orders' => array('stage' => 'placed', 'before' => 5, 'top' => 10)));
	$read = function (array $case) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_history_move_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1', $lines);
		$answer = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($answer), implode("\n", $lines));

		return (array) $answer;
	};

	// Not reached, cancelled and not reached, a third currency, reached, placed after the move.
	$shown = array('$556.48', '$556.48', '€556.48', '$556.48', '₺556.48');
	$answer = $read(array('orders' => $orders, 'move' => $move));
	pg_assert_same($shown, $answer['classic'], 'the classic page');
	pg_assert_same($shown, $answer['list'], 'the designed page');
	pg_assert_true($answer['queries'] <= 2, 'the symbols are read once, no order again');

	$shown = array('₺556.48', '₺556.48', '€556.48', '$556.48', '₺556.48');
	$answer = $read(array('orders' => $orders));
	pg_assert_same($shown, $answer['classic'], 'no move, the classic page');
	pg_assert_same($shown, $answer['list'], 'no move, the designed page');
}

// The rows carry what pg_order_in_move() asks for, on both pages.
function test_my_account_order_rows_name_the_order_for_the_move()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_my_account.php');

	foreach (array("status IN ('complete', 'exported')", "status = 'cancelled'") as $condition) {
		$end = strpos($screen, 'AND (' . $condition . ')');
		$start = strrpos(substr($screen, 0, (int) $end), '"SELECT');
		pg_assert_same(1, preg_match('/^"SELECT\s+id,\s+order_number,\s+order_date,\s+status,/', substr($screen, (int) $start, (int) $end - (int) $start)), $condition);
	}

	$widget = pg_test_function_source('_pg_my_account_extras');
	pg_assert_contains('SELECT id, order_number, order_date, (total / 100) AS total, status', $widget, 'the designed page');
	pg_assert_contains("pg_order_currency_code(pg_order_in_move(\$o)['charged_currency'] ?? '') !== ''", $widget, 'the closed section');
}
