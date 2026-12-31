<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a counter sale's refund by lines given from the till
 * (includes/fn/order_refund_till.php): a unit that was never handed over is
 * refunded alone, stops waiting for the buyer and is not kept for them when
 * the goods come in; which orders and which person; how much.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The stories of tests/helpers/order_refund_till_run.php, null where SQLite
// or a second PHP cannot be had.
function order_refund_till_test_run()
{
	static $answer = false;

	if ($answer === false) {
		$answer = null;

		if (extension_loaded('pdo_sqlite') && function_exists('exec') && (PHP_BINARY !== '')) {
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_refund_till_run.php') . ' 2>&1', $lines);
			$parts = explode('@@RESULT@@', implode("\n", $lines));
			$answer = (count($parts) === 2) ? json_decode($parts[1], true) : null;
			pg_assert_true(is_array($answer) && (trim($parts[0]) === ''), 'the run answers: ' . substr(implode("\n", $lines), 0, 2000));
		}
	}

	return $answer;
}

// Of a line: to hand over now, still to come, taken from the stock, on sale.
function order_refund_till_test_units(array $state)
{
	return array($state['ready'], $state['waits'], $state['taken'], $state['on_sale']);
}

function test_order_refund_till_unit_not_in_yet()
{
	if (!($run = order_refund_till_test_run())) {
		return;
	}

	pg_assert_same(array(0, 3, 0, 0), order_refund_till_test_units($run['before']), 'three wait');
	pg_assert_same('', $run['one']['code'], 'one is refunded alone');
	pg_assert_same(array(0, 2, 0, 0), order_refund_till_test_units($run['one']), 'two wait');
	pg_assert_same(array(2500, 2500, 'complete'), array($run['one']['cents'], $run['one']['refunded'], $run['one']['status']));
	pg_assert_same(array(array('2500', 'refund', '', 'lines:12=1')), $run['one']['rows'], 'the record names the line');
	pg_assert_same(0, $run['one']['asked'], 'no payment service is asked');
	pg_assert_same(array(array(2500, array('P' => 1))), $run['one']['mails'], 'the buyer is told');
	pg_assert_same(array('Recorded 25.00 as given back at the counter for order #1001. Nothing was sent to a payment service.'), $run['log']);
}

function test_order_refund_till_goods_that_come_in_later()
{
	if (!($run = order_refund_till_test_run())) {
		return;
	}

	pg_assert_same(array(3, 0, 3, 0), order_refund_till_test_units($run['without_refund']), 'with no refund the buyer gets all three');
	pg_assert_same(array(2, 0, 2, 1), order_refund_till_test_units($run['three_arrive']), 'the refunded one goes on sale');
	pg_assert_same(array(1, 0, 2, 2), order_refund_till_test_units($run['rest_arrives']), 'one handed over, one here, one refunded: nothing more is kept');
}

function test_order_refund_till_goods_kept_for_the_buyer_go_back_on_sale()
{
	if (!($run = order_refund_till_test_run())) {
		return;
	}

	pg_assert_same(1, $run['here_already']['back']);
	pg_assert_same(array(2, 0, 2, 1), order_refund_till_test_units($run['here_already']));
	pg_assert_same(0, $run['part_handed_over']['back'], 'the unit here is for the one still owed');
	pg_assert_same(array(1, 0, 2, 0), order_refund_till_test_units($run['part_handed_over']));
}

function test_order_refund_till_what_is_refused()
{
	if (!($run = order_refund_till_test_run())) {
		return;
	}

	pg_assert_same(array('', 'refund_changed', ''), $run['window_was_older'], 'a window drawn before another refund records nothing');

	foreach (array('too_many', 'none_chosen', 'by_amount') as $name) {
		pg_assert_same(array('lines_refused', array(), 3), array($run[$name]['code'], $run[$name]['rows'], $run[$name]['waits']), $name);
	}

	pg_assert_same(array('service' => 'refund_unavailable', 'transfer' => 'refund_unavailable', 'cancelled' => 'order_cancelled', 'not_said' => 'refund_unavailable'), $run['not_the_till']);
}

// A refund by lines exists with the ERP alone: a sum would leave the unit
// waiting for a buyer who has the money back.
function test_order_refund_till_closed_without_the_erp()
{
	if (!extension_loaded('pdo_sqlite') || !function_exists('exec') || (PHP_BINARY === '')) {
		return;
	}

	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_refund_till_run.php') . ' off 2>&1', $lines);
	$run = json_decode((string) substr((string) strstr(implode("\n", $lines), '@@RESULT@@'), 10), true);
	pg_assert_true(is_array($run), 'the run answers: ' . substr(implode("\n", $lines), 0, 1000));
	pg_assert_same(array(false, 'lines_unavailable', array(), 0, 3), array($run['lines']['ok'], $run['lines']['code'], $run['lines']['rows'], $run['lines']['refunded'], $run['lines']['waits']), 'nothing is recorded, and the unit waits');

	$off = pg_test_php_run(<<<'CODE'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('ERP_ENABLED', false);
function lang($t) { return (string) $t; }
function h($t) { return (string) $t; }
function pg_payment_provider_known($order) { return ''; }
function pg_payment_refund_driver($order) { return ''; }
function pg_payment_provider_refund_refusal($order) { return 'no service'; }
require $pg_dir . '/includes/fn/order_refund.php';
$sale = array('id' => 5, 'type' => 'local', 'status' => 'complete', 'transaction_id' => '');
$manager = array('role' => 0);
echo json_encode(array(
	'may'    => pg_order_refund_till_may($manager),
	'offer'  => pg_order_refund_till_offer($sale, $manager),
	'window' => pg_order_refund_till_no_lines_dialog($sale, $manager),
	'site'   => pg_order_refund_till_no_lines_dialog(array('type' => 'site') + $sale, $manager),
	'gone'   => pg_order_refund_till_no_lines_dialog(array('status' => 'cancelled') + $sale, $manager),
));
CODE
	);

	pg_assert_same(array(false, null, '', ''), array($off['may'] ?? json_encode($off), $off['offer'], $off['site'], $off['gone']));
	pg_assert_contains('the whole sale has to be cancelled', $off['window'], 'the window says why');
	pg_assert_same(false, strpos($off['window'], '<form'), 'and records nothing');
}

function test_order_refund_till_the_whole_sale_and_a_free_one()
{
	if (!($run = order_refund_till_test_run())) {
		return;
	}

	pg_assert_same(array(8500, 'cancelled', 1), array($run['everything']['cents'], $run['everything']['status'], $run['everything']['cancels']), 'all of the money cancels the sale');
	pg_assert_same(array(true, 0, 2, 'complete', 0), array($run['free_sale']['ok'], $run['free_sale']['cents'], $run['free_sale']['waits'], $run['free_sale']['status'], $run['free_sale']['cancels']), 'a unit of a sale of 0 comes off alone');
	pg_assert_same(array(), $run['free_sale']['mails'], 'no money, no e-mail');
}

// Runs a piece of code with the ERP on and stand-ins; the answer it prints.
function order_refund_till_test_alone($code)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('ERP_ENABLED', true);
define('BASE_CURRENCY_CODE', 'CHF');
function lang($t) { if (!is_array($t)) { return (string) $t; } $o = $t['string']; foreach ((array) $t['vars'] as $i => $v) { $o = str_replace('{var:' . ($i + 1) . '}', $v, $o); } return $o; }
function waf_table_has_column($t, $c) { return true; }
function pg_payment_provider_known($order) { return ''; }
function pg_payment_provider_refund_refusal($order) { return 'no service'; }
function pg_payment_refund_driver($order) { return ''; }
function pg_format_number($n, $d) { return number_format($n, $d, '.', ''); }
function pg_money_text($amount) { return number_format($amount, 2, '.', ''); }
function pg_order_log_number($order) { return $order['order_number']; }
function pg_config_text($name) { return ''; }
require $pg_dir . '/includes/fn/order_refund.php';
$sale = array('id' => 5, 'order_number' => '1005', 'type' => 'local', 'status' => 'complete', 'transaction_id' => '');
PHP
		. "\n" . $code);
}

// The right that records money at the counter, asked where the refund is
// planned: the button, the window and the save all go through it.
function test_order_refund_till_who_may()
{
	$run = order_refund_till_test_alone(<<<'PHP'
$ask = function (array $user) use ($sale) { return pg_order_refund_till_closed($sale, $user)['code'] ?? ''; };
echo json_encode(array(
	'manager'     => $ask(array('role' => 2)),
	'cash'        => $ask(array('role' => 3, 'manage_erp' => 1, 'manage_erp_cash' => 1)),
	'erp_no_cash' => $ask(array('role' => 3, 'manage_erp' => 1, 'manage_erp_cash' => 0)),
	'only_orders' => $ask(array('role' => 3)),
	'reads_alone' => $ask(array('role' => 3, 'manage_erp' => 1, 'manage_erp_readonly' => 1, 'manage_erp_cash' => 1)),
	'nobody'      => $ask(array()),
));
PHP
	);

	pg_assert_same(array('manager' => '', 'cash' => '', 'erp_no_cash' => 'not_allowed', 'only_orders' => 'not_allowed', 'reads_alone' => 'not_allowed', 'nobody' => 'not_allowed'), $run);

	pg_assert_contains('$by_till ? pg_order_refund_till_closed($order, (array) ($ask[\'user\'] ?? array()))', pg_test_function_source('pg_order_refund_plan'));
	pg_assert_contains('pg_order_refund_till_closed($order, $user)', pg_test_function_source('pg_order_refund_till_offer'));

	foreach (array('includes/api/resources/order_payment_refund.php', 'includes/workspace/change_order_refund.php') as $door) {
		pg_assert_same(0, preg_match("/'till'\s*=>/", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $door)), $door . ' does not open it');
	}
}

function test_order_refund_till_what_the_window_says()
{
	$run = order_refund_till_test_alone(<<<'PHP'
$paid = array('cents' => 3333, 'remaining' => 9000, 'part' => null);
$part = array('received' => 7000, 'kept' => 5000);
$given = function (array $counts) { return pg_order_refund_till_given(array('lines' => array_map(function ($count) { return array('returned_qty' => $count); }, $counts))); };
echo json_encode(array(
	'cash'   => pg_order_refund_till_texts($sale, $paid, 3333),
	'even'   => pg_order_refund_till_texts($sale, array('cents' => 3335) + $paid, 3335),
	'part'   => pg_order_refund_till_texts($sale, array('cents' => 2000, 'part' => $part) + $paid, 4000),
	'enough' => pg_order_refund_till_texts($sale, array('cents' => 2000, 'part' => $part) + $paid, 2000),
	'later'  => pg_order_refund_till_texts($sale, array('cents' => 0, 'part' => array('received' => 0, 'kept' => 5000)) + $paid, 4000),
	'capped' => pg_order_refund_till_texts($sale, array('cents' => 1000) + $paid, 4000),
	'done'   => pg_order_refund_till_done_text(array('order' => $sale, 'cents' => 3333)),
	'done_0' => pg_order_refund_till_done_text(array('order' => $sale, 'cents' => 0)),
	'given'  => array($given(array(0)), $given(array(9, '1.0000')), $given(array(0.38))),
));
PHP
	);

	pg_assert_same(array('Given in cash: 33.35, rounded to the smallest coin.'), $run['cash'] ?? json_encode($run), 'in the buyer\'s favour');
	pg_assert_same(array(), $run['even']);
	pg_assert_same(array('70.00 was collected for this sale and what the buyer keeps comes to 50.00, so 20.00 is given back. The rest of the lines comes off what is owed.'), $run['part']);
	pg_assert_same(array(), $run['enough']);
	pg_assert_contains('No payment is recorded for this sale', $run['later'][0]);
	pg_assert_contains('stops at what is left', $run['capped'][0]);
	pg_assert_same('The refund of 33.33 was recorded as given at the counter. Given in cash: 33.35, rounded to the smallest coin.', $run['done']);
	pg_assert_same('The lines were taken off the order. No money is given back.', $run['done_0']);
	pg_assert_same(array('0', '10', '0.38'), $run['given']);
}

// The most is what a return gives, and a later return counts these units too.
function test_order_refund_till_amount_goes_by_the_returns_rule()
{
	$money = pg_test_function_source('pg_order_refund_till_money');
	pg_assert_contains('pg_return_part_received($order)', $money);
	pg_assert_contains('pg_return_refund_most($order, $money, max($value, (int) $money[\'returned\']))', $money);
	pg_assert_contains('$back = pg_credit_points_units_back(pg_credit_points_lines_counted((int) $order[\'id\'], (int) $return[\'id\']));', pg_test_function_source('pg_return_refund_plan'));
}
