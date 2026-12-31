<?php
/**
 *
 * Pinegrap - Kodpen Web Solution Framework
 *
 * Tests for the rule that PayPal Express Checkout takes money only for the
 * token its order holds now (includes/fn/payment_current.php): the return is
 * run through the gate at the top of submit_order() in a PHP process of its
 * own, on an order in memory. PayPal is never called.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_orders.php');

// A return with the token EC-1. $case: order (the orders row, null when it is
// gone), let_go (reference => Unix time), shop (the visit's
// $_SESSION['ecommerce']). Answers where the request ended: "asked" is the
// charge, which only a return that went through the gate reaches. Null when
// PHP cannot be started.
function paypal_express_current_token_return($case)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$dir = @tempnam(sys_get_temp_dir(), 'pgexpress');

	if ($dir === false) {
		return null;
	}

	unlink($dir);
	mkdir($dir . '/includes/fn', 0777, true);

	// Loaded on the way; the run below declares what is used of them.
	file_put_contents($dir . '/liveform.class.php', "<?php\n");
	file_put_contents($dir . '/includes/fn/order_under_payment.php', "<?php\n");
	copy(PG_FUNCTIONS_DIR . '/includes/fn/payment_unanswered.php', $dir . '/includes/fn/payment_unanswered.php');
	file_put_contents($dir . '/run.php', <<<'PHP'
<?php
define("PG_FUNCTIONS_DIR", __DIR__);
define("URL_SCHEME", "https://");
define("HOSTNAME", "shop.test");
define("PATH", "/");
$GLOBALS["case"] = json_decode($argv[1], true);
$GLOBALS["seen"] = array("asked" => false, "error" => "", "note" => "", "locked" => 0);
$_SESSION = array("ecommerce" => $GLOBALS["case"]["shop"]);
$_GET = array("mode" => "paypal_express_checkout_return", "token" => "EC-1", "PayerID" => "P1", "page_id" => "20");
class liveform {
	public function __construct($name) {}
	public function mark_error($field, $message) { $GLOBALS["seen"]["error"] = $message; }
}
register_shutdown_function(function () { echo json_encode($GLOBALS["seen"] + array("cart" => $_SESSION["ecommerce"]["order_id"] ?? 0)); });
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($line) {}
function h($text) { return $text; }
function get_page_name($id) { return "checkout"; }
function encode_url_path($path) { return $path; }
function pg_sw_cart_url() { return "/cart"; }
function pg_cart_saved_forget() {}
function pg_order_under_payment_note($text) { $GLOBALS["seen"]["note"] = $text; }
function pg_payment_return_modes() { return array("paypal" => "paypal_return"); }
function pg_payment_answer($operation, $answer) { return $answer + array("log" => array(), "unclear" => false); }
function pg_payment_unclear_line($key, $order_id, $answer) { return ""; }
function pg_payment_unclear_alert($line, $order, $return) { $GLOBALS["seen"]["alert"] = $line; }
function get_absolute_time($what) { return "31 December"; }
function pg_payment_return_unanswered($service, $order_id, $message, $state) { return array("success" => false, "unclear" => true, "error" => "do not pay again", "log" => array($service . " #" . $order_id)); }
function pg_payment_log_name($key) { return ""; }
function pg_payment_express_order_due($order_id) { return true; }
function pg_payment_order_lock($order_id) { $GLOBALS["seen"]["locked"] = $order_id; return true; }
function pg_payment_order_unlock($order_id) {}
function db_item($sql) { return $GLOBALS["case"]["order"] ?? null; }
function db_value($sql) { return ""; }
function db_q($sql, $values) {
	foreach ($GLOBALS["case"]["let_go"] as $reference => $at) {
		if (strpos($sql, "WHERE conversation_id = ?") !== false ? ($values[0] === $reference) : ($at > (int) $values[3])) {
			return array("id" => 1, "order_id" => 7, "conversation_id" => $reference, "payment_id" => "let go");
		}
	}
	return array("none" => true);
}
function fake_row($row) { return isset($row["id"]) ? $row : null; }
function load($file, $names) {
	$source = str_replace("mysqli_fetch_assoc(", "fake_row(", str_replace("\r\n", "\n", file_get_contents($GLOBALS["argv"][2] . "/includes/fn/" . $file)));
	if (!$names) { eval("?>" . $source); }
	foreach ($names as $name) { preg_match("/^function " . $name . "\(.*?^}/ms", $source, $match); eval($match[0]); }
}
load("payment_current.php", array());
load("order_under_payment.php", array("pg_order_payment_is_mine", "pg_order_payment_is_ours"));
load("payments.php", array("pg_payment_is_return_mode", "pg_payment_express_return_started", "pg_payment_return_gate"));
pg_payment_return_gate("order_preview", $_GET["mode"]);
$GLOBALS["seen"]["asked"] = true;
PHP
	);

	$output = array();
	exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, $dir . '/run.php', json_encode($case), PG_FUNCTIONS_DIR))) . ' 2>&1', $output);
	unlink($dir . '/run.php');
	unlink($dir . '/liveform.class.php');
	unlink($dir . '/includes/fn/order_under_payment.php');
	unlink($dir . '/includes/fn/payment_unanswered.php');
	rmdir($dir . '/includes/fn');
	rmdir($dir . '/includes');
	rmdir($dir);
	$answer = json_decode(implode("\n", $output), true);

	return is_array($answer) ? $answer : array('asked' => null, 'error' => implode("\n", $output), 'note' => '', 'cart' => null, 'locked' => null);
}

function paypal_express_current_token_case($order, $let_go = array(), $shop = array())
{
	return array(
		'order'  => is_array($order) ? $order + array('id' => '7', 'status' => 'incomplete', 'transaction_id' => 'EC-1') : null,
		'let_go' => (object) $let_go,
		'shop'   => $shop + array('order_id' => 7, 'paypal_express' => array('order_id' => 7, 'tokens' => array('EC-1')), 'payment_started' => array('7' => 1000)),
	);
}

function test_paypal_express_return_with_a_token_the_order_does_not_hold_captures_nothing()
{
	foreach (array(
		'let go of, no new payment yet'    => array(array('transaction_id' => ''), array('EC-1' => 2000)),
		'let go of, another PayPal token'  => array(array('transaction_id' => 'EC-2'), array('EC-1' => 2000)),
		'let go of, a payment elsewhere'   => array(array('transaction_id' => 'pi_2'), array('EC-1' => 2000)),
		'paid by another payment'          => array(array('status' => 'complete', 'transaction_id' => 'X1'), array('EC-1' => 2000)),
		'the cart is gone'                 => array(null, array()),
		'the cart left the visit already'  => array(array('transaction_id' => 'pi_2'), array('EC-1' => 2000), array('order_id' => 0)),
	) as $label => $case) {
		$answer = paypal_express_current_token_return(paypal_express_current_token_case($case[0], $case[1], $case[2] ?? array()));

		if ($answer === null) {
			return;
		}

		pg_assert_same(false, $answer['asked'], $label . ': PayPal is not asked ' . $answer['error']);
		pg_assert_same(pg_payment_not_current_sentence(), $answer['note'], $label);
		pg_assert_same(0, $answer['cart'], $label . ': the cart leaves the visit');
	}
}

function test_paypal_express_return_with_the_orders_own_token_goes_on()
{
	foreach (array(
		'the token it holds'                   => array(array(), array()),
		'started before the update'            => array(array('transaction_id' => ''), array()),
		'before the update, nothing kept'      => array(array('transaction_id' => ''), array(), array('paypal_express' => null)),
		'an earlier payment was let go of'     => array(array(), array('EC-0' => 500)),
	) as $label => $case) {
		$answer = paypal_express_current_token_return(paypal_express_current_token_case($case[0], $case[1], $case[2] ?? array()));

		if ($answer === null) {
			return;
		}

		pg_assert_same(array(true, 7, 7), array($answer['asked'], $answer['locked'], $answer['cart']), $label . ' ' . $answer['error']);
	}
}

// The buyer started a second payment in another tab: the first takes nothing,
// and the cart stays, for the second still pays it.
function test_paypal_express_return_of_an_older_tab_keeps_the_cart()
{
	$answer = paypal_express_current_token_return(paypal_express_current_token_case(array('transaction_id' => 'EC-2'), array(), array('paypal_express' => array('order_id' => 7, 'tokens' => array('EC-1', 'EC-2')))));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(false, 7, ''), array($answer['asked'], $answer['cart'], $answer['note']));
	pg_assert_same('The payment could not be verified. Please try again.', $answer['error']);
}

// The charge had no answer: the way back from PayPal opened again charges
// nothing and never says so, also after the cart changed.
function test_paypal_express_return_of_a_charge_without_an_answer_says_so()
{
	foreach (array(
		'its own token'            => 'unanswered-EC-1-1798700000',
		'the token of another tab' => 'unanswered-EC-2-1798700000',
		'a card charge'            => 'unanswered-sage-1798700000',
	) as $label => $mark) {
		$answer = paypal_express_current_token_return(paypal_express_current_token_case(array('transaction_id' => $mark)));

		if ($answer === null) {
			return;
		}

		pg_assert_same(array(false, 'do not pay again', 7), array($answer['asked'], $answer['error'], $answer['cart']), $label . ': the cart stays with the visit that paid');
		pg_assert_contains('#7', $answer['alert'] ?? '', $label . ': the staff are told');
	}
}

// The visit's own list stays the second check.
function test_paypal_express_return_needs_the_visits_token_too()
{
	$answer = paypal_express_current_token_return(paypal_express_current_token_case(array(), array(), array('paypal_express' => array('order_id' => 7, 'tokens' => array('EC-9')))));

	if ($answer === null) {
		return;
	}

	pg_assert_same(false, $answer['asked'], $answer['error']);
}

function test_paypal_express_return_names_its_order()
{
	$kept = array('order_id' => 7, 'tokens' => array('EC-1'));

	pg_assert_same(7, pg_payment_express_return_order_id(array('order_id' => 8, 'paypal_express' => $kept), 'EC-1'), 'the order the token was started for');
	pg_assert_same(8, pg_payment_express_return_order_id(array('order_id' => 8, 'paypal_express' => $kept), 'EC-2'), 'the visit\'s cart');
	pg_assert_same(8, pg_payment_express_return_order_id(array('order_id' => '8'), 'EC-1'));
	pg_assert_same(0, pg_payment_express_return_order_id(array(), 'EC-1'));
	pg_assert_same(0, pg_payment_express_return_order_id(array('order_id' => 8), ''), 'no token');
	pg_assert_same(0, pg_payment_express_return_order_id(array('order_id' => 8), array('EC-1')), 'a token sent as a list');
}

// PayPal cannot be asked about a token, so opening the cart lets go of it at
// once; the service is never asked about it as if it were a driver's payment.
function test_paypal_express_opening_a_cart_lets_go_of_its_token()
{
	foreach (array('PayPal Express Checkout', 'PayPal Checkout', '') as $method) {
		$order = array('id' => '7', 'status' => 'incomplete', 'order_number' => null, 'transaction_id' => 'EC-1AB23456CD789012E', 'payment_method' => $method, 'total' => '4714');
		$let_go = array();

		pg_assert_same('', pg_payment_earlier_driver($order), $method);
		pg_assert_same('free', pg_order_under_payment(7, array(
			'lock'   => function () { return true; },
			'unlock' => function () {},
			'order'  => function () use ($order) { return $order; },
			'look'   => function () { throw new Exception('no service is asked'); },
			'let_go' => function ($order) use (&$let_go) { $let_go[] = $order['transaction_id']; return true; },
		), false, true), $method);
		pg_assert_same(array('EC-1AB23456CD789012E'), $let_go, $method);
	}
}

function test_paypal_express_token_is_written_before_the_visitor_leaves_and_asked_before_the_charge()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php'));
	$block = substr($source, (int) strpos($source, "case 'PayPal Express Checkout':\n                if (ECOMMERCE_PAYPAL_EXPRESS_CHECKOUT_MODE"));
	$written = strpos($block, 'pg_payment_express_hold($payment_order_id, $response[\'TOKEN\'] ?? \'\');');
	$asked = strpos($block, 'pg_payment_is_current($payment_order, $paypal_express_checkout_token)');

	pg_assert_true($written !== false, 'written on the order');
	pg_assert_true($written < strpos($block, "header('Location: ' . \$paypal_express_checkout_url"), 'before the visitor leaves');
	pg_assert_true($asked !== false, 'asked on the row read under the lock');
	pg_assert_true($asked < strpos($block, "'METHOD=DoExpressCheckoutPayment&'"), 'before the charge');
}

// No message of PayPal's comes for a token, so a base currency move converts
// the cart as any other.
function test_paypal_express_token_does_not_keep_a_cart_out_of_a_currency_move()
{
	pg_assert_contains("orders.transaction_id NOT LIKE 'EC-%'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/base_move_orders.php'));
}
