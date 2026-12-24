<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refund of an order that stays through its payment service
 * (includes/fn/order_refund.php), which View Order and POST
 * /orders/{id}/refund with method service share: what is refused before money
 * moves, what is booked when the service pays, refuses or does not answer,
 * and what the route makes of the caller's lines and says of the e-mail.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/order_payment_refund.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

// Runs pg_order_refund_send() in a process of its own, with stand-ins for the
// database and the payment service. $case: order, ask (lists, as PHP values),
// answer (the service's), log (lines the Site Log holds), locked.
function order_refund_service_test_send($case)
{
	$case += array('order' => array(), 'answer' => array(), 'log' => array(), 'locked' => false);
	$case['order'] += array('id' => 9, 'order_number' => '1009', 'status' => 'complete', 'total' => 10000, 'refunded_amount' => 2500, 'transaction_id' => 'pi_1');
	$case['ask'] += array('cents' => null, 'quantities' => null, 'refunded_was' => 2500, 'money_elsewhere' => false, 'unclear_looked' => false);
	$case['answer'] += array('success' => false, 'unclear' => false, 'error' => '', 'refund_reference' => '', 'log' => array());

	return pg_test_php_run('$case = json_decode(' . var_export(json_encode($case), true) . ', true);' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
$sql = array(); $calls = array(); $lines = $case['log'];
function lang($t) { if (!is_array($t)) { return (string) $t; } $o = $t['string']; foreach ((array) $t['vars'] as $i => $v) { $o = str_replace('{var:' . ($i + 1) . '}', $v, $o); } return $o; }
function pg_log_lang($t) { return lang($t); }
function e($t) { return addslashes((string) $t); }
function db_item($q) { return $GLOBALS['case']['order']; }
function db_items($q) { return array(); }
function db_value($q) { if (strpos($q, 'GET_LOCK') !== false) { return $GLOBALS['case']['locked'] ? 0 : 1; }
	if (preg_match("/log_description LIKE '(.*)'\\) LIMIT/", $q, $m)) { foreach ($GLOBALS['lines'] as $line) { if (preg_match('/^' . str_replace('%', '.*', preg_quote(stripslashes($m[1]), '/')) . '$/', $line)) { return '1'; } } return ''; }
	return (strpos($q, 'refunded_amount') !== false) ? $GLOBALS['case']['order']['refunded_amount'] + 1000 : ''; }
function db($q) { $GLOBALS['sql'][] = $q; }
function log_activity($line, $user = '') { $GLOBALS['lines'][] = $line; }
function waf_table_has_column($t, $c) { return true; }
function pg_schema_has($t, $c) { return true; }
function pg_payment_refund_driver($order) { return 'stripe'; }
function pg_payment_provider_label($key) { return 'Stripe'; }
function pg_payment_log_name($key) { return 'Stripe'; }
function pg_payment_call($key, $operation, $args) { $GLOBALS['calls'][] = $args[1]; return $GLOBALS['case']['answer']; }
function pg_payment_refund_lock_name($id) { return 'lock'; }
function pg_payment_refund_locks_take($names, $wait) { return !$GLOBALS['case']['locked']; }
function pg_payment_refund_locks_release($names) { $GLOBALS['sql'][] = 'released'; }
function pg_order_refund_moved_error($was, $order) { return ((int) $was === (int) $order['refunded_amount']) ? '' : 'moved'; }
function pg_order_refunded_add_expr($cents) { return 'COALESCE(refunded_amount, 0) + ' . (int) $cents; }
function pg_order_touch_sql() { return 'last_modified_timestamp = 1'; }
function pg_order_log_number($order) { return $order['order_number']; }
function pg_order_money($order, $cents) { return '$' . number_format($cents / 100, 2); }
function pg_event_tickets_return_refunded($id, $lines) { return 0; }
function pg_referral_order_refunded($id) {}
require $pg_dir . '/includes/fn/order_refund.php';
$done = pg_order_refund_send(9, $case['ask']);
echo json_encode(array('ok' => $done['ok'], 'code' => $done['code'], 'field' => $done['field'], 'error' => $done['error'], 'unclear' => $done['unclear'], 'reference' => $done['reference'], 'calls' => $calls, 'sql' => $sql, 'lines' => $lines));
PHP
	);
}

function test_order_refund_service_books_what_the_service_paid()
{
	$run = order_refund_service_test_send(array('ask' => array('cents' => 1000), 'answer' => array('success' => true, 'refund_reference' => 're_7')));

	pg_assert_same(true, $run['ok'] ?? json_encode($run));
	pg_assert_same(array(1000), $run['calls'], 'asked once');
	pg_assert_same('re_7', $run['reference']);
	pg_assert_contains('refunded_amount = COALESCE(refunded_amount, 0) + 1000', $run['sql'][0]);
	pg_assert_contains("'1000', 'refund', 're_7'", $run['sql'][1]);
	pg_assert_same('released', end($run['sql']), 'the lock is let go last');
}

function test_order_refund_service_refuses_before_money_moves()
{
	$cases = array(
		'amount_exceeds_remaining' => array('ask' => array('cents' => 7501)),
		'refund_changed'           => array('ask' => array('cents' => 1000, 'refunded_was' => 0)),
		'amount_refused'           => array('ask' => array('cents' => null)),
		'order_cancelled'          => array('ask' => array('cents' => 1000), 'order' => array('status' => 'cancelled')),
		'order_incomplete'         => array('ask' => array('cents' => 1000), 'order' => array('status' => 'incomplete')),
		'refund_busy'              => array('ask' => array('cents' => 1000), 'locked' => true),
	);

	foreach ($cases as $code => $case) {
		$run = order_refund_service_test_send($case + array('answer' => array('success' => true)));
		pg_assert_same($code, $run['code'] ?? json_encode($run));
		pg_assert_same(false, $run['ok'], $code);
		pg_assert_same(array(), $run['calls'], $code . ': the service is not asked');
	}

	$run = order_refund_service_test_send(array('ask' => array('cents' => 7501)));
	pg_assert_same('The refund amount exceeds the remaining refundable amount.', $run['error'], 'the screen\'s sentence');
}

function test_order_refund_service_refusal_books_nothing()
{
	$run = order_refund_service_test_send(array('ask' => array('cents' => 1000), 'answer' => array('error' => 'Charge already refunded.')));

	pg_assert_same('refused', $run['code'] ?? json_encode($run));
	pg_assert_same('Charge already refunded.', $run['error']);
	pg_assert_same(array('released'), $run['sql']);
	pg_assert_same(array(), $run['lines'], 'and leaves no trace that holds back the next one');
}

// Nobody knows whether the money went: nothing is booked, the Site Log keeps
// the trace, and the next call is held back until somebody has looked.
function test_order_refund_service_no_clear_answer_holds_back_the_next()
{
	$first = order_refund_service_test_send(array('ask' => array('cents' => 1000), 'answer' => array('unclear' => true, 'error' => 'Not reached.')));

	pg_assert_same('unclear', $first['code'] ?? json_encode($first));
	pg_assert_same(true, $first['unclear']);
	pg_assert_same(array('released'), $first['sql'], 'nothing is booked');
	pg_assert_same(1, count($first['lines']));

	$paid = array('success' => true, 'refund_reference' => 're_8');
	$again = order_refund_service_test_send(array('ask' => array('cents' => 1000), 'answer' => $paid, 'log' => $first['lines']));
	pg_assert_same('refund_unclear', $again['code']);
	pg_assert_same(array(), $again['calls'], 'the service is not asked again');
	pg_assert_contains('Stripe', $again['error'], 'it says where to look');

	$looked = order_refund_service_test_send(array('ask' => array('cents' => 1000, 'unclear_looked' => true), 'answer' => $paid, 'log' => $first['lines']));
	pg_assert_same(true, $looked['ok']);

	$other = order_refund_service_test_send(array('ask' => array('cents' => 1000), 'answer' => $paid, 'log' => $first['lines'], 'order' => array('order_number' => '100')));
	pg_assert_same(true, $other['ok'], 'order 100 is not held back by order 1009');
}

function order_refund_service_test_source()
{
	return array('source' => 'order', 'invoice_id' => 0, 'lines' => array(
		array('id' => 101, 'description' => 'Shirt', 'remaining_qty' => 2.0),
		array('id' => 102, 'description' => 'Sock', 'remaining_qty' => 0.0),
		array('id' => -1, 'description' => 'Shipping', 'remaining_qty' => 1.0),
	));
}

function test_order_refund_service_reads_the_lines_sent()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

	$source = order_refund_service_test_source();

	$read = api_order_refund_lines_read(array(array('line_id' => 101, 'quantity' => 2), array('line_id' => -1, 'quantity' => 1)), $source);
	pg_assert_same(array(), $read['errors']);
	pg_assert_same(array(101 => '2', -1 => '1'), $read['quantities']);

	$none = api_order_refund_lines_read(array(), $source);
	pg_assert_same(array('lines_required', 'line_open', 'line_open'), array_column($none['errors'], 'code'), 'the open lines are named');
	pg_assert_contains('line_id 101, quantity 2: Shirt', $none['errors'][1]['message']);

	foreach (array(array('line_id' => 102, 'quantity' => 1), array('line_id' => 7, 'quantity' => 1), array('line_id' => 101, 'quantity' => -2), array('line_id' => 101, 'quantity' => 'two'), array('line_id' => 101), 'x') as $line) {
		pg_assert_same(1, count(api_order_refund_lines_read(array($line), $source)['errors']), json_encode($line));
	}

	pg_assert_same(1, count(api_order_refund_lines_read(array(array('line_id' => 101, 'quantity' => 1), array('line_id' => 101, 'quantity' => 1)), $source)['errors']), 'a line sent twice');

	pg_assert_same(array('quantities' => null, 'errors' => array()), api_order_refund_lines_read(array(), null), 'an amount');
	pg_assert_same('lines_not_used', api_order_refund_lines_read(array(array('line_id' => 101, 'quantity' => 1)), null)['errors'][0]['code']);
}

function test_order_refund_service_says_what_the_customer_hears()
{
	$order = array('type' => 'online');

	pg_assert_same('email', api_order_refund_service_notice($order, true, '', null, true));
	pg_assert_same('none', api_order_refund_service_notice($order, false, '', null, true));
	pg_assert_same('none', api_order_refund_service_notice($order, true, 'No address.', null, true));
	pg_assert_same('cancellation_email', api_order_refund_service_notice($order, false, '', 'success', true));
	pg_assert_same('email', api_order_refund_service_notice($order, true, '', 'success', false), 'the site mails no cancellation');
	pg_assert_same('email', api_order_refund_service_notice($order, true, '', 'busy', true), 'the order was not cancelled');
	pg_assert_same('marketplace', api_order_refund_service_notice(array('type' => 'marketplace'), true, '', null, true));
}

// No clear answer is 200: an error would give the Idempotency-Key back, and
// the same call would send the money again.
function test_order_refund_service_no_clear_answer_keeps_the_key()
{
	$route = pg_test_function_source('api_orders_refund_service');
	$unclear = substr($route, strpos($route, "if (\$done['unclear']) {"));

	pg_assert_contains("if (!\$done['ok'] && !\$done['unclear']) {", $route);
	pg_assert_same(false, strpos($unclear, 'api_fail('), 'no error once the money may have moved');
	pg_assert_true(strpos($route, 'api_dry_run_stop(') < strpos($route, 'pg_order_refund_send('), 'a dry run sends nothing');
	pg_assert_contains("'unclear_looked'  => !empty(\$params['confirm_unclear'])", $route);
}
