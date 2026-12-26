<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the amounts of the order view widget (includes/fn/widgets.php,
 * includes/fn/order_currency.php, includes/fn/widgets_entity_fields.php): a
 * placed order prints in the currency it is kept in, whatever currency the
 * visitor picked, by the function of the buyer's printed summary.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The orders of a lira shop as a visitor who picked dollars reads them; null
// where the run is not possible.
function order_view_kept_read(array $case)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_kept_currency_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), implode("\n", $lines));

	return (array) $answer;
}

function test_order_view_prints_the_order_as_it_is_kept()
{
	$read = order_view_kept_read(array('orders' => array(
		1 => array(),
		2 => array('charged' => 'EUR'),
		3 => array('charged' => 'TRY', 'market' => 2),
	)));

	if ($read === null) {
		return;
	}

	pg_assert_same(array('total' => '₺556.48', 'gift_card' => '₺25.00', 'refunded' => '₺10.00', 'code' => 'TRY', 'line_tax' => '₺92.75'), $read[1], 'an order without a charged currency');
	pg_assert_same(array('total' => '€556.48', 'gift_card' => '€25.00', 'refunded' => '€10.00', 'code' => 'EUR', 'line_tax' => '€92.75'), $read[2], 'an order charged in another currency');
	pg_assert_same($read[1], $read[3], 'a market in the base currency');
}

function test_order_view_symbol_of_the_widget_stands_for_the_base()
{
	$read = order_view_kept_read(array('symbol' => 'TL ', 'orders' => array(1 => array(), 2 => array('charged' => 'EUR'))));

	if ($read === null) {
		return;
	}

	pg_assert_same(array('TL 556.48', 'TL 25.00', 'TL 92.75'), array($read[1]['total'], $read[1]['gift_card'], $read[1]['line_tax']), 'the base currency');
	pg_assert_same(array('€556.48', '€25.00', '€92.75'), array($read[2]['total'], $read[2]['gift_card'], $read[2]['line_tax']), 'another currency keeps its own');
}

// While a move to another base currency runs, an order it has not reached yet
// is in the old base.
function test_order_view_reads_an_order_the_base_move_has_not_reached()
{
	$move = array('old' => 'USD', 'new' => 'TRY', 'rate' => '50.00000000', 'at' => 1000, 'places' => array('orders' => array('stage' => 'orders', 'before' => 10, 'top' => 10)));
	$read = order_view_kept_read(array('move' => $move, 'orders' => array(1 => array(), 11 => array('date' => 2000))));

	if ($read === null) {
		return;
	}

	pg_assert_same(array('$556.48', '$25.00', 'USD', '$92.75'), array($read[1]['total'], $read[1]['gift_card'], $read[1]['code'], $read[1]['line_tax']), 'placed before the move');
	pg_assert_same(array('₺556.48', 'TRY'), array($read[11]['total'], $read[11]['code']), 'placed after it');
}

function test_order_view_widget_asks_the_function_of_the_printed_summary()
{
	$body = pg_test_function_source('_render_system_widget_order_view');

	pg_assert_contains('return pg_order_money($order_charged, (int)$cents, $order_symbol);', $body, 'the widget');
	foreach (array('pg_visitor_money(', 'pg_order_prints_as_kept(', 'pg_order_display_converts(', 'pg_order_total_with_charged(') as $other) {
		pg_assert_true(strpos($body, $other) === false, $other . ' is no second reading');
	}
	pg_assert_same(2, substr_count($body, "'order_symbol'"), 'the order fields and the line fields write the same symbol');
	pg_assert_same(1, preg_match('/\'__order_total\'\s*=> h\(\$fmt_money\(/', $body), 'the total is escaped');
}
