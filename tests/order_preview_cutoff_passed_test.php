<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an arrival day or a shipping method that closed while the order
 * preview was open: the recipients asked again before the payment
 * (includes/fn/cart_restored_shipping.php) and what the shopper is told
 * (submit_order.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Presses Purchase Now in a PHP process of its own, on a fake database and
// shipping layer. $shop:
//   recipients  id => name, day, date_id, method; complete unless said
//   refused     "method/day" => the answer of check_shipping_method() is no
//   offered     arrival date id => custom, day, latest; the ones still offered
//   goes        whether the products may go to the address
//   rate        false: the live rate cannot be had
//   order       the orders row; mode: the payment return
//   service     what the service answers about the payment the order keeps:
//               only that part of the checkout runs then, with the driver key
//               'pays' about to take the new payment
// Answers the address, the messages, the recipients left complete, the log
// and how often a method was asked about. Null when PHP cannot be started.
function order_preview_cutoff_press($shop)
{
	$shop += array('refused' => array(), 'offered' => array(), 'goes' => true, 'rate' => true, 'mode' => '', 'shipping' => true, 'order' => array());
	$shop['order'] += array('status' => 'incomplete', 'transaction_id' => '', 'payment_method' => '');

	foreach ($shop['recipients'] as $id => $recipient) {
		$shop['recipients'][$id] = $recipient + array('id' => $id, 'ship_to_name' => 'myself', 'address_1' => '1 Main St', 'state' => 'NY', 'zip_code' => '10001',
			'country' => 'US', 'arrival_date' => '0000-00-00', 'arrival_date_id' => '0', 'shipping_method_id' => '5', 'complete' => '1');
	}

	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$dir = @tempnam(sys_get_temp_dir(), 'pgcutoff');

	if ($dir === false) {
		return null;
	}

	unlink($dir);
	mkdir($dir . '/includes/fn', 0777, true);

	// The shipping layer is the fake below; the module under test is the real one.
	file_put_contents($dir . '/shipping.php', "<?php\n");
	file_put_contents($dir . '/includes/fn/cart_restored_shipping.php', '<?php require_once $GLOBALS["argv"][3] . "/includes/fn/cart_restored_shipping.php";');
	file_put_contents($dir . '/includes/fn/payment_current.php', '<?php require_once $GLOBALS["argv"][3] . "/includes/fn/payment_current.php";');
	file_put_contents($dir . '/includes/fn/payment_unanswered.php', '<?php require_once $GLOBALS["argv"][3] . "/includes/fn/payment_unanswered.php";');

	file_put_contents($dir . '/run.php', <<<'PHP'
<?php
define("PG_FUNCTIONS_DIR", $argv[1]);
define("PATH", "/shop/");
$GLOBALS["shop"] = json_decode($argv[2], true);
$GLOBALS["seen"] = array("messages" => array(), "log" => array(), "asked" => 0);
define("ECOMMERCE_SHIPPING", $GLOBALS["shop"]["shipping"]);
define("ECOMMERCE_END_OF_DAY_TIME", "17:00");
class liveform {
	public function __construct($name) {}
	public function mark_error($field, $message) { $GLOBALS["seen"]["messages"][$field] = $message; }
	public function assign_field_value($field, $value) {}
}
function order_preview_cutoff_end($url) {
	$complete = array();
	foreach ($GLOBALS["shop"]["recipients"] as $id => $recipient) { if ($recipient["complete"] === "1") { $complete[] = $id; } }
	echo json_encode(array("url" => $url, "complete" => $complete) + $GLOBALS["seen"]);
	exit;
}
function go($url) { order_preview_cutoff_end($url); }
function db($sql) {
	if (preg_match("/UPDATE ship_tos SET complete = 0 WHERE id IN \(([\d, ]+)\)/", $sql, $match)) { foreach (explode(", ", $match[1]) as $id) { $GLOBALS["shop"]["recipients"][$id]["complete"] = "0"; } return true; }
	if (preg_match("/UPDATE ship_tos SET complete = 0 WHERE id = '(\d+)'/", $sql, $match)) { $GLOBALS["shop"]["recipients"][$match[1]]["complete"] = "0"; return true; }
	if (strpos($sql, "billing_complete") !== false) { order_preview_cutoff_end("placed"); }
	if (strpos($sql, "FROM ship_tos") !== false) {
		foreach ($GLOBALS["shop"]["recipients"] as $id => $recipient) { if ($recipient["complete"] !== "1") { return $id; } }
	}
	return "";
}
function db_value($sql) {
	if (strpos($sql, "FROM shipping_methods") !== false) { return "Courier & Co"; }
	if (preg_match("/SELECT complete FROM ship_tos WHERE id = '(\d+)'/", $sql, $match)) { return $GLOBALS["shop"]["recipients"][$match[1]]["complete"]; }
	return "";
}
function db_item($sql) {
	if (strpos($sql, "FROM orders") !== false) { return $GLOBALS["shop"]["order"]; }
	if (strpos($sql, "FROM order_items") !== false) { return array("product_name" => "C-1", "short_description" => "Cake"); }
	if (preg_match("/FROM arrival_dates.*id = '(\d+)'/s", $sql, $match)) { return $GLOBALS["shop"]["offered"][$match[1]] ?? array(); }
	return array();
}
function db_items($sql) { return array_values($GLOBALS["shop"]["recipients"]); }
function db_values($sql) { return array("41"); }
function check_shipping_method($asked) {
	$GLOBALS["seen"]["asked"]++;
	return array("status" => in_array($asked["shipping_method_id"] . "/" . $asked["arrival_date"], $GLOBALS["shop"]["refused"], true) ? "error" : "success", "message" => "", "zone" => array("id" => 4));
}
function validate_product_for_destination($id, $country, $state) { return $GLOBALS["shop"]["goes"]; }
function update_shipping_cost_for_ship_to($id) { $GLOBALS["seen"]["priced"][] = $id; if (!$GLOBALS["shop"]["rate"]) { $GLOBALS["shop"]["recipients"][$id]["complete"] = "0"; } }
function pg_arrival_dates_offered_sql($time) { return "(status = 1)"; }
function pg_order_item_active_sql() { return ""; }
function pg_tr_data_text($text) { return $text; }
function pg_staff_lang($build) { return $build(); }
function prepare_form_data_for_output($day, $type) { return date("n/j/Y", strtotime($day)); }
function h($text) { return htmlspecialchars($text); }
function log_activity($message) { $GLOBALS["seen"]["log"][] = $message; }
function pg_log_lang($text) { return $text["string"]; }
function check_banned_ip_addresses($action) {}
function pg_payment_posted_secret($name) { return ""; }
function pg_payment_driver($key) { return null; }
function pg_payment_is_return_mode($mode) { return $mode !== ""; }
function pg_payment_return_method($mode) { return ""; }
function pg_checkout_page_serves($type_value, $page_id) { return true; }
function pg_checkout_back_page_id($type_value, $page_id) { return $page_id; }
function pg_payment_return_gate($type_value, $mode) {}
function pg_ship_to_active_sql() { return ""; }
function pg_sw_cart_url() { return "/shop/cart"; }
function e($text) { return addslashes((string) $text); }
function lang($text) {
	$text = is_array($text) ? $text : array("string" => $text);
	foreach ((array) ($text["vars"] ?? array()) as $i => $var) { $text["string"] = str_replace("{var:" . ($i + 1) . "}", $var, $text["string"]); }
	return $text["string"];
}
function encode_url_path($path) { return $path; }
function pg_live_page_name($id) { return array(11 => "shipping", 20 => "billing")[$id] ?? ""; }
function pg_checkout_next_page_id($step, $page, $next) { return $next; }
function pg_checkout_page_is_express($id) { return false; }
require $argv[3] . "/includes/fn/payment_earlier.php";
$_GET["mode"] = $GLOBALS["shop"]["mode"];
$_SESSION = array("ecommerce" => array("order_id" => 7, "shopping_cart_page_id" => 5, "shipping_address_and_arrival_page_id" => 11, "billing_information_page_id" => 20));
if (isset($GLOBALS["shop"]["service"])) {
	require $argv[3] . "/includes/fn/cart_restored_shipping.php";
	$order = array("id" => 7) + $GLOBALS["shop"]["order"];
	$inquire = function ($key) use ($order) {
		return pg_payment_earlier($order, 1000, $key, array(), array(
			"call"   => function ($driver, $args) { $GLOBALS["seen"]["service"][] = $driver; return $GLOBALS["shop"]["service"] + array("error" => "", "raw" => array(), "log" => array(), "state" => array()); },
			"change" => function () { return true; },
			"alert"  => function () {}));
	};
	$checked = pg_order_preview_unpaid_shipping_check($order, $inquire($GLOBALS["shop"]["pays"]), function () use ($inquire) { return $inquire(""); });
	$GLOBALS["seen"]["answer"] = $checked["earlier"]["answer"] === null ? null : $checked["earlier"]["answer"]["success"];
	$GLOBALS["seen"]["changes"] = array_map("pg_cart_shipping_change_text", $checked["changes"]);
	order_preview_cutoff_end("");
}
require $argv[3] . "/submit_order.php";
submit_order("order preview");
PHP
	);

	$output = array();
	exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, $dir . '/run.php', $dir, json_encode($shop), PG_FUNCTIONS_DIR))) . ' 2>&1', $output);
	unlink($dir . '/run.php');
	unlink($dir . '/shipping.php');
	unlink($dir . '/includes/fn/cart_restored_shipping.php');
	unlink($dir . '/includes/fn/payment_current.php');
	unlink($dir . '/includes/fn/payment_unanswered.php');
	rmdir($dir . '/includes/fn');
	rmdir($dir . '/includes');
	rmdir($dir);
	$answer = json_decode(implode("\n", $output), true);

	return is_array($answer) ? $answer : array('error' => implode("\n", $output));
}

function order_preview_cutoff_day($day = '2026-12-31', $custom = '0', $latest = '0000-00-00')
{
	return array('custom' => $custom, 'arrival_date' => $day, 'custom_maximum_arrival_date' => $latest);
}

// The cut-off of the day passed while the order preview was open, and the
// order was placed: only ship_tos.complete was looked at.
function test_order_preview_asks_a_day_whose_cutoff_passed()
{
	$answer = order_preview_cutoff_press(array(
		'recipients' => array(8 => array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3')),
		'offered'    => array(3 => order_preview_cutoff_day()),
		'refused'    => array('5/2026-12-31'),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same('/shop/shipping?ship_to_id=8', $answer['url'] ?? $answer, 'the shipping step of the recipient');
	pg_assert_same('Sorry, your order was not placed: Courier &amp; Co is no longer available for 12/31/2026. Please choose another arrival date or shipping method.',
		$answer['messages']['incomplete_ship_tos_error'], 'the day and the method are named');
	pg_assert_same(1, count($answer['log']), 'one line for the staff');
	pg_assert_contains('Courier & Co is no longer available for 12/31/2026', $answer['log'][0]);
}

function test_order_preview_places_an_order_whose_shipping_holds()
{
	$recipient = array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3');
	$answer = order_preview_cutoff_press(array('recipients' => array(8 => $recipient), 'offered' => array(3 => order_preview_cutoff_day())));

	if ($answer === null) {
		return;
	}

	pg_assert_same('placed', $answer['url'] ?? $answer);
	pg_assert_same(1, $answer['asked'], 'the method is asked once');

	foreach (array('no date asked for' => array(), 'the date typed by the buyer' => array('arrival_date' => '2026-12-30', 'arrival_date_id' => '4')) as $what => $recipient) {
		$answer = order_preview_cutoff_press(array('recipients' => array(8 => $recipient), 'offered' => array(4 => order_preview_cutoff_day('0000-00-00', '1', '2026-12-30'))));
		pg_assert_same('placed', $answer['url'] ?? $answer, $what);
	}

	$answer = order_preview_cutoff_press(array('recipients' => array()));
	pg_assert_same('placed', $answer['url'] ?? $answer, 'only digital goods');
	$answer = order_preview_cutoff_press(array('recipients' => array(8 => array()), 'refused' => array('5/0000-00-00'), 'shipping' => false));
	pg_assert_same('placed', $answer['url'] ?? $answer, 'a site that ships nothing');
}

function test_order_preview_asks_a_day_no_longer_offered()
{
	$gone = array(
		'disabled, ended or deleted' => array(),
		'moved to another day'       => array(3 => order_preview_cutoff_day('2027-01-02')),
		'past the latest day taken'  => array(3 => order_preview_cutoff_day('0000-00-00', '1', '2026-12-30')),
	);

	foreach ($gone as $what => $offered) {
		$answer = order_preview_cutoff_press(array(
			'recipients' => array(8 => array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3')),
			'offered'    => $offered,
		));

		if ($answer === null) {
			return;
		}

		pg_assert_same('/shop/shipping?ship_to_id=8', $answer['url'] ?? $answer, $what);
		pg_assert_same('Sorry, your order was not placed: the arrival date 12/31/2026 is no longer offered. Please choose your shipping again.', $answer['messages']['incomplete_ship_tos_error'], $what);
	}
}

// Every other reason is told as what it is, not as a closed day.
function test_order_preview_names_the_method_the_address_and_the_rate()
{
	$recipient = array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3');
	$offered = array(3 => order_preview_cutoff_day());
	$answer = order_preview_cutoff_press(array('recipients' => array(8 => $recipient), 'offered' => $offered, 'refused' => array('5/2026-12-31', '5/')));

	if ($answer === null) {
		return;
	}

	pg_assert_contains('the shipping method Courier &amp; Co is no longer available. Please', (string) ($answer['messages']['incomplete_ship_tos_error'] ?? ''), 'switched off');

	$answer = order_preview_cutoff_press(array('recipients' => array(8 => $recipient), 'offered' => $offered, 'goes' => false));
	pg_assert_contains('Cake cannot be delivered to its shipping address', (string) ($answer['messages']['incomplete_ship_tos_error'] ?? ''), 'the product is named');

	$answer = order_preview_cutoff_press(array('recipients' => array(8 => $recipient), 'offered' => $offered, 'rate' => false));
	pg_assert_contains('could not get the real-time rate', (string) ($answer['messages']['incomplete_ship_tos_error'] ?? ''), 'no live rate');
}

function test_order_preview_asks_only_the_recipients_that_fail()
{
	$day = array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3');
	$shop = array(
		'recipients' => array(
			7 => array('ship_to_name' => 'Ann', 'shipping_method_id' => '6') + $day,
			8 => array('ship_to_name' => 'Bob <b>') + $day,
			9 => array('ship_to_name' => 'Cem')),
		'offered'    => array(3 => order_preview_cutoff_day()),
		'refused'    => array('5/2026-12-31'),
	);
	$answer = order_preview_cutoff_press($shop);

	if ($answer === null) {
		return;
	}

	pg_assert_same('/shop/shipping?ship_to_id=8', $answer['url'] ?? $answer);
	pg_assert_same(array(7, 9), $answer['complete'], 'the others keep their shipping');
	pg_assert_contains('shipping method. (Bob &lt;b&gt;)', $answer['messages']['incomplete_ship_tos_error']);

	// Two that fail are both named on the first one's page.
	$shop['refused'][] = '6/2026-12-31';
	$answer = order_preview_cutoff_press($shop);
	pg_assert_same('/shop/shipping?ship_to_id=7', $answer['url'] ?? $answer);
	pg_assert_same(2, substr_count($answer['messages']['incomplete_ship_tos_error'], 'is no longer available for'));

	// One that was never finished has no reason of its own.
	$shop['recipients'][7]['complete'] = '0';
	$answer = order_preview_cutoff_press($shop);
	pg_assert_same('/shop/shipping?ship_to_id=7', $answer['url'] ?? $answer);
	pg_assert_contains('because the shipping info is incomplete', $answer['messages']['incomplete_ship_tos_error']);
	pg_assert_contains('(Bob &lt;b&gt;)', $answer['messages']['incomplete_ship_tos_error']);
}

// Money that is authorised or taken is never sent back to the shipping step
// because the clock passed the cut-off at the bank's page.
function test_order_preview_leaves_a_payment_under_way_alone()
{
	$shop = array(
		'recipients' => array(8 => array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3')),
		'refused'    => array('5/2026-12-31', '5/'),
	);

	foreach (array('stripe_return', 'iyzipay_threeds_return', 'paypal_express_checkout') as $mode) {
		$answer = order_preview_cutoff_press(array('mode' => $mode) + $shop);

		if ($answer === null) {
			return;
		}

		pg_assert_same('placed', $answer['url'] ?? $answer, $mode);
		pg_assert_same(0, $answer['asked'], $mode);
	}

	$answer = order_preview_cutoff_press(array('order' => array('transaction_id' => 'pi_3Abc')) + $shop);
	pg_assert_same('placed', $answer['url'] ?? $answer, 'a payment started before and not known yet');
	$answer = order_preview_cutoff_press(array('order' => array('status' => 'complete')) + $shop);
	pg_assert_same(array(8), $answer['complete'] ?? $answer, 'a placed order keeps its recipients');
}

// The buyer left the bank's page, the day closed, and Purchase Now is pressed
// again: once the service says that nothing was paid, the shipping is asked
// before a new payment starts.
function test_order_preview_asks_again_once_the_earlier_payment_is_known_to_be_unpaid()
{
	$none = array('success' => true, 'status' => 'none');
	$shop = array(
		'recipients' => array(
			8 => array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3', 'ship_to_name' => 'Ann'),
			9 => array('shipping_method_id' => '6', 'ship_to_name' => 'Bob')),
		'offered'    => array(3 => order_preview_cutoff_day()),
		'refused'    => array('5/2026-12-31'),
	);

	// Stripe asks about its own payment only when it takes the new one, so it
	// is asked before the day is refused.
	foreach (array('iyzico-bank-1-2' => array('iyzico', 'iyzico'), 'pi_3Abc' => array('stripe', 'stripe'), 'PG7T1' => array('stripe', 'paytr')) as $payment => $drivers) {
		$answer = order_preview_cutoff_press(array('order' => array('transaction_id' => $payment), 'service' => $none, 'pays' => $drivers[0]) + $shop);

		if ($answer === null) {
			return;
		}

		pg_assert_same(array(9), $answer['complete'] ?? $answer, $payment);
		pg_assert_contains('Courier & Co is no longer available for 12/31/2026', (string) ($answer['changes'][8] ?? ''), $payment);
		pg_assert_same(array($drivers[1]), $answer['service'], $payment . ': asked once');
		pg_assert_false(isset($answer['priced']), 'the order was totalled before: nobody is priced anew');
	}
}

function test_order_preview_keeps_a_payment_that_was_taken_or_is_not_known()
{
	$shop = array(
		'recipients' => array(8 => array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3')),
		'refused'    => array('5/2026-12-31', '5/'),
	);

	foreach (array('paid' => true, 'unknown' => false) as $status => $success) {
		foreach (array('iyzico-bank-1-2' => 'iyzico', 'pi_3Abc' => 'stripe') as $payment => $pays) {
			$answer = order_preview_cutoff_press(array('order' => array('transaction_id' => $payment), 'pays' => $pays, 'service' => array('success' => $success, 'status' => $status)) + $shop);

			if ($answer === null) {
				return;
			}

			pg_assert_same(array(8), $answer['complete'] ?? $answer, $payment . ' ' . $status);
			pg_assert_same(array(), $answer['changes'], $payment . ' ' . $status);
			pg_assert_same($success, $answer['answer'], 'its answer is acted on, no new payment');
		}
	}
}

// While the shipping holds, the payment's own driver goes on as before.
function test_order_preview_goes_on_while_the_shipping_holds()
{
	$answer = order_preview_cutoff_press(array(
		'recipients' => array(8 => array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3')),
		'offered'    => array(3 => order_preview_cutoff_day()),
		'order'      => array('transaction_id' => 'pi_3Abc'),
		'pays'       => 'stripe',
		'service'    => array('success' => true, 'status' => 'none'),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(8), $answer['complete'] ?? $answer);
	pg_assert_false(isset($answer['service']), 'nothing more is asked of the service');
	pg_assert_false(isset($answer['priced']));

	// The stock is let go before the buyer is sent away, and no payment has
	// been started by then.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$checked = strpos($source, 'pg_order_preview_unpaid_shipping_check(');
	$released = strpos($source, 'pg_stock_hold_release($stock_hold_order_id);', $checked);
	$sent = strpos($source, '$ask_shipping_again((int) key(', $checked);
	pg_assert_true(($checked !== false) && ($checked < $released) && ($released < $sent) && ($sent < strpos($source, "pg_payment_call(\$payment_driver, 'authorize'")));
}
