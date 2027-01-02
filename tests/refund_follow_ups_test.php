<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what follows the money of some units going back, by the two ways
 * it does: the refund of a return (pg_return_refund()) and View Order's
 * refund by lines (pg_order_refund_send(), pg_order_refund_follow()). The
 * reward points, the event tickets, the folder access and membership days, a
 * referral's reward, the automatic receipt, the affiliate commissions, the
 * return invoice and the customer's e-mail are asked by both, with the same
 * units; a gift card, which no return holds, by the refund by lines alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Two of three units of line 11 given back by lines: $cents of an order of
// 50.00. What was asked after it, in order.
function refund_follow_ups_test_by_lines($cents)
{
	require_once(__DIR__ . '/helpers/php_run.php');

	return pg_test_php_run('$cents = ' . (int) $cents . ';' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
define('BASE_CURRENCY_CODE', 'USD');
$followed = array(); $rows = array();
function lang($t) { return is_array($t) ? $t['string'] : (string) $t; }
function e($t) { return addslashes((string) $t); }
function db($q) { if (strpos($q, 'INSERT INTO order_refunds') === 0) { $GLOBALS['rows'][] = $q; } }
function db_items($q) { return array(); }
function db_value($q) { return $GLOBALS['cents']; }
function log_activity($line, $user = '') {}
function waf_table_has_column($t, $c) { return true; }
function pg_schema_has($t, $c) { return true; }
function pg_payment_call($driver, $call, $with) { return array('success' => true, 'unclear' => false, 'error' => '', 'refund_reference' => 're_1', 'log' => array()); }
function pg_order_refunded_add_expr($cents) { return (int) $cents; }
function pg_order_touch_sql() { return 'id = id'; }
function pg_order_log_number($order) { return $order['order_number']; }
function pg_order_amount_currency($order, $base) { return $base; }
function pg_format_number($n, $d) { return number_format($n, $d); }
function pg_money_decimals($n, $code) { return 2; }

function pg_audit_record($action, $table, $id, $before) {}
function pg_order_mail_address($id) { return 'ann@example.test'; }
function pg_order_refund_lines_load() {}
function pg_order_rights_lock($id) { return function () {}; }
function erp_order_refund_lines_note($lines, $invoice = 0) { return ''; }
// The refund's lines are the ERP's; what follows is asked with the order's.
function pg_credit_points_erp_quantities($id, $source, $quantities) { return ($quantities === array(1 => 2)) ? array(11 => 2) : array(); }
function pg_credit_points_marker($points) { return ''; }
function pg_credit_points_lines_marker($lines) { return 'points-lines:11=2'; }
function pg_credit_points_lines_refunded($id, $lines, $return = null) { $GLOBALS['followed']['points'] = $lines; return array('total' => 0); }
function pg_event_tickets_return_refunded($id, $lines, $return = null) { $GLOBALS['followed']['tickets'] = $lines; $GLOBALS['followed']['noted_first'] = (count($GLOBALS['rows']) === 1); }
function pg_order_refund_rights_back($id, $lines, $return = null) { $GLOBALS['followed']['rights'] = $lines; }
function pg_order_refund_cards_stopped($order, $cards, $user = '') { $GLOBALS['followed']['cards'] = array_column($cards, 'id'); }
function pg_order_refund_cards_marker($cards) { return 'gift-cards:31'; }
function pg_referral_order_refunded($id) { $GLOBALS['followed']['referral'] = $id; }
function pg_delivery_told_order($id) {}
function pg_order_refund_announce($id, $amount, $units = array()) {}
function pg_order_refund_cancels(array $plan, $noted = false) { return $plan['refunded_total'] >= $plan['order']['total']; }
function pg_order_refund_stock_back(array $order, array $units, $user = '') { $GLOBALS['followed']['stock'] = $units; return 2; }
function pg_order_auto_receipt_back($id) { $GLOBALS['followed']['receipt'] = $id; }
function pg_review_order_refunded($id) { $GLOBALS['followed']['reviews'] = $id; }
function process_order_cancellation($id) { $GLOBALS['followed']['cancelled'] = $id; return array('status' => 'success'); }
function pg_order_refund_mail_refusal($order, $to) { return ''; }
function pg_order_refund_cancel_mails() { return true; }
function pg_order_refund_mail_due($asked, $status, $mails) { return $status === null; }
function pg_order_refund_mail_lines($lines, $quantities) { return $quantities; }
function pg_order_refund_mail_send($order, $cents, $lines, $message) { $GLOBALS['followed']['mail'] = $lines; return array('mailed' => true); }
// Without the modules it loads, which have a stand-in above; the table of
// refund attempts is not there.
function pg_refund_attempts_ready() { return false; }
function pg_refund_attempt_order($order, $attempt) { return $order; }
function pg_order_money_step($id) { return 1; }
function pg_order_refund_given($asked, $said, $step) { return $asked; }
function pg_order_refund_short_text($done) { return ''; }
class db { public static $con = null; }
eval(preg_replace(array('/^<\?php/', '/^\s*require_once\(.*$/m'), '', file_get_contents($pg_dir . '/includes/fn/order_refund.php')));
function pg_refund_elsewhere_log($number, $elsewhere, $user) {}
$plan = array('ok' => true, 'code' => '', 'field' => '', 'error' => '', 'order' => array('id' => 5, 'order_number' => '1042', 'status' => 'complete', 'total' => 5000), 'cents' => $cents, 'remaining' => 5000,
	'driver' => 'bank', 'elsewhere' => array('amount' => 0), 'by_lines' => array('quantities' => array(1 => 2)), 'cards' => array(array('id' => 31, 'expiration_date' => '')), 'units' => pg_credit_points_erp_quantities(5, array(), array(1 => 2)), 'put_stock_back' => null, 'attempt' => null, 'source' => array('source' => 'invoice', 'invoice_id' => 21, 'lines' => array()));
$done = pg_order_refund_send_locked($plan, array(), '');
pg_order_refund_follow($done, array('send' => true, 'message' => ''), 3, array());
echo json_encode($followed);
PHP
	);
}

function test_refund_follow_ups_of_a_return()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/returns_without_goods_run.php') . ' 2>&1');
	$run = json_decode((string) substr((string) strstr($text, '@@RESULT@@'), 10), true);
	pg_assert_true(is_array($run), 'the helper ran: ' . substr($text, 0, 400));

	foreach ($run['refund'] as $method => $done) {
		pg_assert_same(array('points' => array(11 => 2), 'referral' => 5, 'rights' => array(11 => 2), 'tickets' => array(11 => 2), 'receipt' => 5), $done['followed'], $method . ': a part of the order moves no commission');
		pg_assert_same(1, count($done['mails']), $method . ': one mail');
	}

	pg_assert_same(5, $run['whole']['commissions'] ?? 0, 'the last of the order\'s money voids them');
}

function test_refund_follow_ups_of_a_refund_by_lines()
{
	$part = refund_follow_ups_test_by_lines(2259);

	if ($part === null) {
		return;
	}

	pg_assert_same(array('points' => array(11 => 2), 'reviews' => 5, 'tickets' => array(11 => 2), 'noted_first' => true, 'rights' => array(11 => 2), 'cards' => array(31), 'stock' => array(11 => 2), 'referral' => 5, 'receipt' => 5, 'mail' => array(1 => 2)), $part);

	// All of it cancels the order, whose cancellation voids the commissions
	// and writes to the customer.
	$whole = refund_follow_ups_test_by_lines(5000);
	pg_assert_same(5, $whole['cancelled'] ?? 0);
	pg_assert_false(isset($whole['mail']), 'one mail a refund');
	pg_assert_false(isset($whole['stock']), 'the cancel puts the stock back');
}

// What the units had given, folder access and membership days, is left the
// same by both ways, with the real functions over the same shop.
function test_refund_follow_ups_leave_the_same_access_by_both_ways()
{
	require_once(__DIR__ . '/helpers/order_refund_rights.php');
	$run = pg_test_order_refund_rights();

	foreach (($run === null) ? array() : $run['both'] as $at => $left) {
		pg_assert_same($left[0], $left[1], 'units ' . $at);
	}
}

// The return invoice opens next with the same lines, from both screens.
function test_refund_follow_ups_hand_off_the_return_invoice()
{
	foreach (array('view_return.php' => "erp_return_hand_off_keep((int) \$erp['invoice_id'], \$erp['quantities'], (int) \$return['id'])",
		'view_order.php' => "erp_return_hand_off_keep((int) \$refund_done['source']['invoice_id'], \$refund_done['by_lines']['quantities'])") as $screen => $call) {
		pg_assert_contains($call, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen));
	}

	// The full amount cancels the order through the store's one cancellation.
	pg_assert_contains('pg_order_cancel_commissions($order_id, $user_id)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'));
}
