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
	$case['ask'] += array('cents' => null, 'quantities' => null, 'refunded_was' => 2500, 'money_elsewhere' => false);
	$case['answer'] += array('success' => false, 'unclear' => false, 'error' => '', 'refund_reference' => '', 'log' => array());

	return pg_test_php_run('$case = json_decode(' . var_export(json_encode($case), true) . ', true);' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
$sql = array(); $calls = array(); $lines = $case['log'];
function lang($t) { if (!is_array($t)) { return (string) $t; } $o = $t['string']; foreach ((array) $t['vars'] as $i => $v) { $o = str_replace('{var:' . ($i + 1) . '}', $v, $o); } return $o; }
function pg_log_lang($t) { return lang($t); }
define('BASE_CURRENCY_CODE', 'USD');
function pg_order_amount_currency($order, $base) { return ($order['charged_currency'] ?? '') ?: $base; }
function pg_money_fraction_refusal($label, $minor, $code, $stored = null) { return (($code === 'JPY') && ($minor % 100) && ($minor !== $stored)) ? 'fraction' : ''; }
function e($t) { return addslashes((string) $t); }
// The table of refund attempts is not there: tests/order_refund_attempts_test.php.
function db_item($q) { return $GLOBALS['case']['order']; }
function db_items($q) { return array(); }
function db_value($q) { if (strpos($q, 'GET_LOCK') !== false) { return $GLOBALS['case']['locked'] ? 0 : 1; }
	if (strpos($q, 'FROM orders follower') !== false) { return 0; }
	return (strpos($q, 'refunded_amount') !== false) ? $GLOBALS['case']['order']['refunded_amount'] + 1000 : ''; }
function db($q) { $GLOBALS['sql'][] = $q; }
class db { public static $con = null; }
function log_activity($line, $user = '') { $GLOBALS['lines'][] = $line; }
function waf_table_has_column($t, $c) { return true; }
function pg_schema_has($t, $c) { return $t !== 'order_refund_attempts'; }
function pg_payment_refund_driver($order) { return 'stripe'; }
function pg_payment_provider_label($key) { return 'Stripe'; }
function pg_payment_log_name($key) { return 'Stripe'; }
function pg_payment_call($key, $operation, $args) { $GLOBALS['calls'][] = $args[1]; return $GLOBALS['case']['answer']; }
function pg_payment_refund_lock_name($id) { return 'lock'; }
function pg_payment_refund_locks_take($names, $wait) { return !$GLOBALS['case']['locked']; }
function pg_payment_refund_lock_wait() { return 0; }
function pg_payment_refund_locks_release($names) { if ($names === array('lock')) { $GLOBALS['sql'][] = 'released'; } }
function pg_order_refund_moved_error($was, $order) { return ((int) $was === (int) $order['refunded_amount']) ? '' : 'moved'; }
function pg_order_refunded_add_expr($cents) { return 'COALESCE(refunded_amount, 0) + ' . (int) $cents; }
function pg_order_touch_sql() { return 'last_modified_timestamp = 1'; }
function pg_order_money_step($id) { return 1; }
function pg_order_log_number($order) { return $order['order_number']; }
function pg_order_money($order, $cents) { return '$' . number_format($cents / 100, 2); }
function pg_event_tickets_return_refunded($id, $lines) { return 0; }
function pg_referral_order_refunded($id) {}
function pg_shipment_rows_ready() { return false; }
function pg_credit_refund_cancel_owed($order, $owed) { return array('sent' => min($GLOBALS['case']['order']['paid_back'] ?? 0, $owed['payment'])); }
function pg_review_order_refunded($id) { $GLOBALS['sql'][] = 'reviews ' . $id; }
function pg_announce($event, $payload, $options) { $GLOBALS['sql'][] = $event . ' ' . $payload['amount']; }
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
	pg_assert_contains('refunded_amount = COALESCE(refunded_amount, 0) + 1000', $run['sql'][1]);
	pg_assert_contains("'1000', 'refund', 're_7'", $run['sql'][2]);
	pg_assert_same(array('START TRANSACTION', 'COMMIT'), array($run['sql'][0], $run['sql'][3]), 'as one write');
	pg_assert_same(array('order.refunded 1000', 'released'), array_slice($run['sql'], -2), 'told under the lock, which is let go last');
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

// Yen have no decimals: a fraction is refused before the service is asked,
// unless it is all that is left of the order.
function test_order_refund_service_refuses_a_fraction_of_a_whole_currency()
{
	$yen = array('charged_currency' => 'JPY', 'total' => 10050, 'refunded_amount' => 0);
	$case = array('order' => $yen, 'answer' => array('success' => true, 'refund_reference' => 're_9'));

	$part = order_refund_service_test_send($case + array('ask' => array('cents' => 1050, 'refunded_was' => 0)));
	pg_assert_same('amount_refused', $part['code'] ?? json_encode($part));
	pg_assert_same(array('fraction', 'amount', array()), array($part['error'], $part['field'], $part['calls']));

	pg_assert_same(true, order_refund_service_test_send($case + array('ask' => array('cents' => 10050, 'refunded_was' => 0)))['ok'], 'the rest goes back whole');
	pg_assert_same(true, order_refund_service_test_send($case + array('ask' => array('cents' => 1000, 'refunded_was' => 0)))['ok']);
}

function test_order_refund_service_refusal_books_nothing()
{
	$run = order_refund_service_test_send(array('ask' => array('cents' => 1000), 'answer' => array('error' => 'Charge already refunded.')));

	pg_assert_same('refused', $run['code'] ?? json_encode($run));
	pg_assert_same('Charge already refunded.', $run['error']);
	pg_assert_same(array('released'), $run['sql']);
	pg_assert_same(array(), $run['lines'], 'and leaves no trace that holds back the next one');
}

function test_order_refund_service_no_clear_answer_books_nothing()
{
	$run = order_refund_service_test_send(array('ask' => array('cents' => 1000), 'answer' => array('unclear' => true, 'error' => 'Not reached.')));

	pg_assert_same('unclear', $run['code'] ?? json_encode($run));
	pg_assert_same(true, $run['unclear']);
	pg_assert_same(array('released'), $run['sql'], 'nothing is booked');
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

// put_stock_back is about the units of the lines: an amount refuses it, and the
// answer counts what the refund and the cancel after it put back.
function test_order_refund_service_puts_the_stock_back()
{
	$route = pg_test_function_source('api_orders_refund_service');

	pg_assert_contains("'put_stock_back'  => isset(\$params['put_stock_back']) ? (bool)\$params['put_stock_back'] : null", $route);
	pg_assert_contains("api_fail_validation(lang('put_stock_back goes only with lines.'), 'put_stock_back');", $route);
	pg_assert_contains("(\$plan['put_stock_back'] === false) ? 0 : pg_order_refund_stock_offer(\$plan)", $route, 'a dry run says what would go back');
	pg_assert_contains("\$stock_put_back += is_array(\$followed['cancelled'])", $route);
	pg_assert_true(array_key_exists('stock_put_back', api_order_refund_service_schema()));
	pg_assert_contains("'put_stock_back'", pg_test_function_source('api_orders_refund_record'), 'a refund made elsewhere refuses it');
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
	pg_assert_contains("'source'          => 'api'", $route, 'the attempt says which door sent it');
}

// Runs pg_order_refund_follow() with a stand-in for the cancellation and
// answers the arguments it was given; null when nothing was cancelled.
function order_refund_service_test_follow($refunded_total, $cancel_booking)
{
	return pg_test_php_run('$total = ' . (int) $refunded_total . '; $booking = ' . var_export($cancel_booking, true) . ';' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
define('BASE_CURRENCY_CODE', 'USD');
$given = null;
function lang($t) { return is_array($t) ? $t['string'] : (string) $t; }
function log_activity($line, $user = '') {}
function pg_order_auto_receipt_back($id) {}
function pg_order_amount_currency($order, $base) { return $base; }
function pg_order_log_number($order) { return '1009'; }
function pg_money_decimals($amount, $code) { return 2; }
function pg_format_number($n, $d) { return (string) $n; }
function pg_audit_record($a, $t, $id, $before) {}
function pg_order_cancellation_mails_customer($order) { return false; }
function db_item($q) { return null; }
function db_items($q) { return array(); }
function pg_schema_has($t, $c) { return false; }
function process_order_cancellation(...$arguments) { $GLOBALS['given'] = $arguments; return array('status' => 'success', 'booking' => array('kept' => 1)); }
require $pg_dir . '/includes/fn/order_refund.php';
$done = array('order' => array('id' => 9, 'total' => 10000), 'cents' => 1000, 'refunded_total' => $total, 'cancels' => $total >= 10000, 'by_lines' => null, 'source' => null, 'elsewhere' => array('amount' => 0));
$followed = pg_order_refund_follow($done, array('send' => false, 'message' => 'Sorry'), 74, array(), '', $booking);
echo json_encode(array('given' => ($given === null) ? null : array('reason' => $given[1](), 'user' => $given[3], 'void' => $given[4], 'booking' => array_key_exists(8, $given) ? $given[8] : 'lost'), 'answer' => $followed['cancelled']));
PHP
	);
}

// The answer to "Also cancel the booking" reaches the cancellation a refund of
// everything causes, whichever door asked it.
function test_order_refund_service_hands_the_booking_answer_on()
{
	foreach (array(true, false, null) as $answer) {
		$run = order_refund_service_test_follow(10000, $answer);
		pg_assert_same($answer, is_array($run['given'] ?? null) ? $run['given']['booking'] : json_encode($run), json_encode($answer));
		pg_assert_same(array('kept' => 1), $run['answer']['booking'], 'and what became of the booking comes back');
	}

	$run = order_refund_service_test_follow(10000, true);
	pg_assert_same(false, $run['given']['void'], 'no void: the money is back already');
	pg_assert_same('The full amount was refunded. Sorry', $run['given']['reason']);

	$part = order_refund_service_test_follow(9999, true);
	pg_assert_true(array_key_exists('given', $part) && ($part['given'] === null), 'a part refund cancels neither');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	$handler = substr($screen, (int) strpos($screen, '$refund_done = pg_order_refund_send('), 4800);
	pg_assert_contains("'cancel_booking'  => pg_order_cancel_stock_asked(\$liveform->get_field_value('cancel_booking_shown'), \$liveform->get_field_value('cancel_booking')),", $screen, 'the refund window\'s switch');
	pg_assert_contains("\$refund_ask['cancel_booking']);", $handler);
	pg_assert_contains("pg_booking_deposit_cancel_notices_for(\$response['booking'] ?? null, \$user)", $handler, 'its notice');

	$route = pg_test_function_source('api_orders_refund_service');
	$gate = strpos($route, 'api_orders_cancel_booking_gate($id);');
	pg_assert_true(($gate !== false) && ($gate < strpos($route, 'api_dry_run_stop(')), 'the right to cancel it is asked before the dry run stops');
	pg_assert_contains("\$app['owner']['username'], \$cancel_booking);", $route, 'the route hands it on');
	pg_assert_contains('api_orders_cancel_booking_answer($booking)', $route, 'and says what became of the booking');
}
