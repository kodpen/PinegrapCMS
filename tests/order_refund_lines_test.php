<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a refund that names its lines on a site with the ERP off
 * (includes/fn/order_refund_lines.php): the lines are optional, their sum may
 * be lowered, the refunded units stop waiting for the buyer, and a refund of
 * a sum leaves them waiting; through a payment service and from the till.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_lines.php');

// The stories of tests/helpers/order_refund_till_run.php with the ERP off,
// null where SQLite or a second PHP cannot be had.
function order_refund_lines_test_run()
{
	static $answer = false;

	if ($answer === false) {
		$answer = null;

		if (extension_loaded('pdo_sqlite') && function_exists('exec') && (PHP_BINARY !== '')) {
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_refund_till_run.php') . ' off 2>&1', $lines);
			$parts = explode('@@RESULT@@', implode("\n", $lines));
			$answer = (count($parts) === 2) ? json_decode($parts[1], true) : null;
			pg_assert_true(is_array($answer) && (trim($parts[0]) === ''), 'the run answers: ' . substr(implode("\n", $lines), 0, 2000));
		}
	}

	return $answer;
}

// Of the line on pre-order: to hand over now, still to come, taken from the
// stock, on sale.
function order_refund_lines_test_units(array $state)
{
	return array($state['ready'], $state['waits'], $state['taken'], $state['on_sale']);
}

function test_order_refund_lines_a_named_unit_waits_no_more()
{
	if (!($run = order_refund_lines_test_run())) {
		return;
	}

	foreach (array('service' => 1, 'till' => 0) as $way => $asked) {
		$story = $run[$way];

		pg_assert_same(3, $story['waiting'], $way . ': three wait');
		pg_assert_same(array('', 2500, 2500, 'complete', $asked), array($story['one']['code'], $story['one']['cents'], $story['one']['refunded'], $story['one']['status'], $story['one']['asked']), $way . ': 25.00 of 85.00');
		pg_assert_same(array(0, 2, 0, 0), order_refund_lines_test_units($story['one']), $way . ': two wait');
		pg_assert_true(preg_match('/^lines:\d+2=1$/', $story['one']['rows'][0][3]) === 1, $way . ': the record names the line');
		pg_assert_same(array(2, 0, 2, 1), order_refund_lines_test_units($story['three_arrive']), $way . ': three come in, two are kept');
		pg_assert_same('lines_refused', $story['too_many'], $way . ': a unit goes back once');
		pg_assert_same(array(1, array(2, 0, 2, 1)), array($story['here_already']['back'], order_refund_lines_test_units($story['here_already'])), $way . ': one kept for the order goes back on sale');
		pg_assert_same(array(8500, 'cancelled', 1), array($story['rest']['refunded'], $story['rest']['status'], $story['rest']['cancels']), $way . ': all given back cancels the sale');
	}
}

function test_order_refund_lines_a_sum_names_none()
{
	if (!($run = order_refund_lines_test_run())) {
		return;
	}

	foreach (array('service', 'till') as $way) {
		$story = $run[$way];

		pg_assert_same(array('', 2500, 2500, ''), array($story['sum']['code'], $story['sum']['cents'], $story['sum']['refunded'], $story['sum']['rows'][0][3]), $way . ': the sum typed, no line noted');
		pg_assert_same(array(0, 3, 0, 0), order_refund_lines_test_units($story['sum']), $way . ': three wait on');
		pg_assert_same(array(3, 0, 3, 0), order_refund_lines_test_units($story['sum_three_arrive']), $way . ': and all three are kept');
		pg_assert_same(array('amount_exceeds_remaining', 'amount_refused'), array($story['sum_too_much'], $story['sum_nothing']), $way);
		pg_assert_same(array(8500, 'cancelled'), array($story['sum_all']['refunded'], $story['sum_all']['status']), $way . ': the rest cancels the sale');
	}
}

function test_order_refund_lines_their_sum_may_be_lowered()
{
	if (!($run = order_refund_lines_test_run())) {
		return;
	}

	foreach (array('service', 'till') as $way) {
		$story = $run[$way];

		pg_assert_same(array(2000, 2000, 2), array($story['lowered']['cents'], $story['lowered']['refunded'], $story['lowered']['waits']), $way . ': 20.00 for a unit of 25.00');
		pg_assert_same(array('amount_mismatch', array(), 0), array($story['more_than_the_lines']['code'], $story['more_than_the_lines']['rows'], $story['more_than_the_lines']['asked']), $way . ': never more than the lines come to');
		pg_assert_same(array('amount_refused', 'amount_refused'), array($story['nothing_for_them'], $story['no_amount']), $way);
	}

	pg_assert_same(array('', 0, 2, 'complete'), array($run['free_sale']['code'], $run['free_sale']['cents'], $run['free_sale']['waits'], $run['free_sale']['status']), 'a unit of a sale of 0 comes off with 0');
}

function test_order_refund_lines_are_counted_in_whole_units()
{
	if (!($run = order_refund_lines_test_run())) {
		return;
	}

	foreach (array('service', 'till') as $way) {
		$story = $run[$way];

		pg_assert_same(array('lines_refused', 0, array(), 0), array($story['half_a_unit']['code'], $story['half_a_unit']['refunded'], $story['half_a_unit']['rows'], $story['half_a_unit']['asked']), $way . ': the money of half a unit would leave the whole unit waiting');
		pg_assert_same(array('', 500), array($story['half_the_shipping']['code'], $story['half_the_shipping']['refunded']), $way . ': half the shipping may go back');
	}
}

function test_order_refund_lines_one_by_one_come_to_the_whole()
{
	if (!($run = order_refund_lines_test_run())) {
		return;
	}

	foreach (array('service', 'till') as $way) {
		$steps = $run[$way]['to_the_cent'];

		pg_assert_same(22298, array_sum(array_column($steps, 'cents')), $way . ': no cent is left behind');
		pg_assert_same(array('complete', 'complete', 'cancelled'), array_column($steps, 'status'), $way . ': and the last unit closes the sale');
	}
}

// Gift cards paid a part: all of the payment money by lines leaves the order
// while goods nobody gave back stand on it. Each row: the plan's word, the
// money, the status, the cancellations, the stock of each line, the refund's
// e-mails, and whether the window says what becomes of the order.
function test_order_refund_lines_beside_gift_cards()
{
	if (!($run = order_refund_lines_test_run())) {
		return;
	}

	$stays = array(false, 7000, 'complete', 0);
	$gone = array(true, 7000, 'cancelled', 1);

	foreach (array('service', 'till') as $way) {
		$cards = $run['cards_' . $way];
		$read = function ($name, $from = 0, $count = 4) use ($cards, $way) {
			return is_array($cards[$name]) ? array_slice($cards[$name], $from, $count) : $way . ' ' . $name . ': ' . json_encode($cards[$name]);
		};

		pg_assert_same($stays, $read('two_lines'), $way . ': the third line stands');
		pg_assert_same(array(1, 1), $read('two_lines', 5, 2), $way . ': the buyer hears of the refund alone, and the window says it');
		pg_assert_same(array(false, 4000, 'complete', 0), $read('one_line'), $way . ': a line worth more than the payment money');
		pg_assert_same(array(false, 3000, 'complete', 0), $read('first'), $way);
		pg_assert_same(array(true, 4000, 'cancelled', 1), $read('last_goods'), $way . ': nothing is left for the cards to pay');
		pg_assert_same($gone, $read('amount'), $way . ': an amount names no line');
		pg_assert_same(array(true, 7500, 'cancelled', 1), $read('shipping_left'), $way . ': shipping is no goods');
		pg_assert_same(array(false, 7500, 'complete', 0), $read('shipping_taken'), $way);
		pg_assert_same(array(false, 10000, 'complete', 0), $read('a_unit_left'), $way . ': one unit of two stands');
		pg_assert_same(array(true, 4000, 'cancelled', 1), $read('free_line_left'), $way . ': a free line');
		pg_assert_same($gone, $read('no_cards'), $way . ': without cards as ever');
	}

	pg_assert_same('1,0,0', $run['cards_service']['two_lines'][4], 'the two lines are on sale again, the third keeps its unit');
}

function test_order_refund_lines_who_and_which_order()
{
	if (!($run = order_refund_lines_test_run())) {
		return;
	}

	pg_assert_same('not_allowed', $run['not_allowed'], 'the till asks for the right to the orders');
	pg_assert_same('refund_unavailable', $run['service_by_till'], 'an order a service took money for is not given back from the till');
	pg_assert_same('refund_unavailable', $run['transfer']);
	pg_assert_same(array(1, 1), array_values($run['noted_before']), 'units refunded on an invoice while the ERP was on are not offered again');
	pg_assert_same(array(0, ''), $run['nobody_waits'], 'nothing is said where no unit waits');
}

function test_order_refund_lines_sum()
{
	pg_assert_same(2500, pg_order_refund_lines_sum(2500, null), 'nothing typed');
	pg_assert_same(array(2500, 1, null, null, null), array_map(function ($typed) { return pg_order_refund_lines_sum(2500, $typed); }, array(2500, 1, 0, -1, 2501)));
	pg_assert_same(array(0, null), array(pg_order_refund_lines_sum(0, 0), pg_order_refund_lines_sum(0, 1)), 'lines worth nothing');
}

function test_order_refund_lines_chosen()
{
	pg_assert_same(array(5 => '1', 8 => 'x'), pg_order_refund_lines_chosen(array(5 => '1', 6 => '0', 7 => ' ', 8 => 'x')), 'what is no number is refused with the lines');
	pg_assert_same(array(array(), array()), array(pg_order_refund_lines_chosen(null), pg_order_refund_lines_chosen(array(5 => '0'))));
}

// Runs a piece of code with the ERP off and stand-ins; the answer it prints.
function order_refund_lines_test_off($code, $erp = false)
{
	return pg_test_php_run('define("ERP_ENABLED", ' . ($erp ? 'true' : 'false') . ');' . <<<'CODE'
define('PG_FUNCTIONS_DIR', $pg_dir);
function lang($t) { return is_array($t) ? str_replace('{var:1}', $t['vars'][0], $t['string']) : (string) $t; }
function h($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function pg_schema_has($table, $column = null) { return true; }
function waf_table_has_column($table, $column) { return true; }
CODE
	. $code);
}

function test_order_refund_lines_needed_with_the_erp_alone()
{
	$code = <<<'CODE'
require $pg_dir . '/includes/fn/order_refund.php';
$out = array();
foreach (array('manager' => array('role' => 2), 'erp' => array('role' => 3, 'manage_erp' => 1), 'orders' => array('role' => 3, 'manage_ecommerce' => 1)) as $who => $user) {
	$out[$who] = array(pg_order_refund_by_lines($user), pg_order_refund_lines_needed($user));
}
echo json_encode($out);
CODE;

	pg_assert_same(array('manager' => array(true, false), 'erp' => array(true, false), 'orders' => array(true, false)), order_refund_lines_test_off($code), 'off: may, need not');
	pg_assert_same(array('manager' => array(true, true), 'erp' => array(true, true), 'orders' => array(false, false)), order_refund_lines_test_off($code, true), 'on: as the return invoice asks');
}

// POST /orders/{id}/refund follows the same function.
function test_order_refund_lines_in_the_api()
{
	$run = order_refund_lines_test_off(pg_test_function_source('api_order_refund_lines_read') . <<<'CODE'

require $pg_dir . '/includes/fn/order_refund_lines.php';
function pg_is_whole_number($value) { return is_int($value); }
$source = array('source' => 'order', 'lines' => array(array('id' => 12, 'remaining_qty' => 2, 'description' => 'Lamp')));
$codes = function ($read) { return array($read['quantities'], array_column($read['errors'], 'code')); };
echo json_encode(array(
	'amount' => $codes(api_order_refund_lines_read(array(), $source, false)),
	'lines'  => $codes(api_order_refund_lines_read(array(array('line_id' => 12, 'quantity' => 1)), $source, false)),
	'other'  => $codes(api_order_refund_lines_read(array(array('line_id' => 13, 'quantity' => 1)), $source, false)),
	'needed' => $codes(api_order_refund_lines_read(array(), $source)),
	'erp'    => function_exists('erp_ledger_post') || in_array($pg_dir . '/includes/erp/bootstrap.php', array_map('strval', get_included_files()), true),
));
CODE
	);

	pg_assert_same(array(null, array()), $run['amount'] ?? $run, 'an amount alone, as before');
	pg_assert_same(array(array(12 => '1'), array()), $run['lines'], 'or a line');
	pg_assert_same(array(array(), array('line_unknown')), $run['other']);
	pg_assert_same(array(null, array('lines_required', 'line_open')), $run['needed'], 'with the ERP on they are needed');
	pg_assert_same(false, $run['erp'], 'the ERP itself is not loaded');

	$route = pg_test_function_source('api_orders_refund_service');
	pg_assert_contains("pg_order_refund_lines_needed(\$app['owner'])", $route);
	pg_assert_same(false, strpos($route, "'till'"), 'the till\'s door stays on View Order');
}

function test_order_refund_lines_said_of_waiting_units()
{
	pg_assert_same('', pg_order_refund_waiting_text(0));
	pg_assert_contains('3', pg_order_refund_waiting_text(3));
	pg_assert_true(pg_order_refund_waiting_text(1) !== '');
}

// The return priced the same unit with figures of its own: an order refunded
// by both kept a cent and never closed.
function test_order_refund_lines_and_a_return_come_to_the_whole()
{
	if (!($run = order_refund_lines_test_run())) {
		return;
	}

	foreach (array('service', 'till') as $way) {
		pg_assert_same(array(0), array_values(array_unique($run[$way]['beside_a_return'])), $way . ': no cent is left behind');
	}
}
