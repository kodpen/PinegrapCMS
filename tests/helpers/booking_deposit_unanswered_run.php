<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Presses Pay on a booking's deposit (pg_booking_pay_charge()) whose earlier
 * payment had no answer, with the lock, the hold and the service played.
 * Prints what each case answered and did as JSON after @@RESULT@@.
 *
 * Not a test file: tests/booking_deposit_unanswered_test.php runs it as a
 * process of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgBookingDepositUnanswered;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('ECOMMERCE_PAYMENT_GATEWAY', 'Iyzipay');

class Scene
{
	public static $case = array();
	public static $did = array();
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_booking_pay_pending() { return array('booking_id' => 9, 'order_id' => 42, 'driver' => 'iyzico', 'state' => array()); }
function pg_payment_order_lock($order_id) { Scene::$did[] = 'lock ' . $order_id; return Scene::$case['lock']; }
function pg_payment_wait_busy_sentence() { return 'busy'; }
function db_item($sql)
{
	Scene::$did[] = 'read';

	return array('id' => '42', 'status' => Scene::$case['status'], 'transaction_id' => 'iyzico-bank-1', 'offline_payment_allowed' => '1', 'total' => '5000');
}
function pg_form_payment_methods($offline, $order) { return array('Offline Payment' => 'Offline'); }
function pg_booking_pay_settle($pending, $order, $pay) { return array('pending' => $pending, 'order' => $order, 'error' => '', 'gone' => false); }
function pg_booking_pay_keep_hold($booking_id, $now) { Scene::$did[] = 'hold'; return Scene::$case['hold']; }
function pg_payment_order_driver($method, $gateway) { return 'iyzico'; }
function pg_form_payment_earlier($order, $key, $pending) { Scene::$did[] = 'ask' . (($key === '') ? '' : ' ' . $key); return Scene::$case['earlier']; }
function pg_form_payment_finish() { Scene::$did[] = 'finish'; return array('outcome' => 'complete', 'status' => 'paid'); }
function pg_booking_confirm($booking, $status, $now) { return array('answer' => 'ok'); }

require_once(__DIR__ . '/function_text.php');
\pg_test_functions_define(array('includes/fn/booking_deposit_pay.php' => array('pg_booking_pay_charge')), 'PgBookingDepositUnanswered');

$unclear = array('outcome' => 'failed', 'error' => 'do not pay again');
$result = array();

foreach (array(
	'busy'          => array('lock' => false),
	'paid meanwhile' => array('status' => 'complete'),
	'gone unclear'  => array('hold' => false, 'earlier' => $unclear),
	'gone paid'     => array('hold' => false, 'earlier' => array('outcome' => 'complete', 'status' => 'paid')),
	'gone unpaid'   => array('hold' => false),
	'held'          => array(),
) as $label => $case) {
	Scene::$case = $case + array('lock' => true, 'status' => 'incomplete', 'hold' => true, 'earlier' => null);
	Scene::$did = array();
	$answer = pg_booking_pay_charge('Offline Payment', '', 1000);
	$result[$label] = array('outcome' => $answer['outcome'], 'error' => $answer['error'] ?? '', 'did' => Scene::$did);
}

echo '@@RESULT@@' . json_encode($result);
