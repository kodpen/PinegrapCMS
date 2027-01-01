<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Opens a cart whose payment is not known, through the real doors
 * (pg_cart_saved_open(), pg_cart_link_open()), and prints the sentence each
 * visit is left with as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_under_payment_test.php runs it as a process
 * of its own, with "guest" or "account".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgUnansweredCartSentence;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('USER_LOGGED_IN', ($argv[1] ?? '') === 'account');
define('USER_ID', USER_LOGGED_IN ? 5 : 0);
define('PG_ORDER_UNDER_PAYMENT_KEEP', 60);

class Scene
{
	public static $payment = '';
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function row() { return array('id' => '42', 'user_id' => USER_LOGGED_IN ? '5' : '0', 'transaction_id' => Scene::$payment); }
function db_item($sql) { return row(); }
function pg_order_under_payment($order_id, $io = array(), $ask_again = false, $opening = false) { return 'open'; }
function pg_order_payment_is_mine($order_id) { return false; }
function pg_cart_saved_may_open() { return true; }
function pg_cart_saved_kept() { return row(); }
function pg_cart_saved_forget() {}
function pg_cart_held_waits($order, $user_id) { return false; }

require_once(__DIR__ . '/function_text.php');
\pg_test_functions_define(array(
	'includes/fn/payment_unanswered.php'  => array('pg_payment_unanswered_ways', 'pg_payment_unanswered_read'),
	'includes/fn/order_under_payment.php' => array('pg_order_under_payment_door', 'pg_order_under_payment_sentence', 'pg_order_under_payment_note'),
	'includes/fn/cart_link_owner.php'     => array('pg_cart_link_open'),
	'includes/fn/cart_saved.php'          => array('pg_cart_saved_open', 'pg_cart_saved_open_own'),
), 'PgUnansweredCartSentence');

$result = array();

foreach (array('unanswered' => time() - 86400, 'going on' => time() - 60) as $label => $at) {
	Scene::$payment = 'unanswered-sage-' . $at;

	foreach (array('cookie' => 'pg_cart_saved_open', 'link' => 'pg_cart_link_open') as $way => $open) {
		$_SESSION = array();
		$opened = call_user_func_array(__NAMESPACE__ . '\\' . $open, ($way === 'link') ? array(42) : array());
		$result[$label][$way] = array($opened, pg_order_under_payment_note());
	}
}

echo '@@RESULT@@' . json_encode($result);
