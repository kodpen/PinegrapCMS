<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an arrival day or a shipping method that closed since it was
 * chosen, when Checkout is pressed in the cart: what the shipping step says
 * (includes/fn/cart_restored_shipping.php), asked by the classic cart
 * (shopping_cart.php) and the designed one (cart_action.php) alike.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Goes on to the checkout in a PHP process of its own, on a fake database and
// shipping layer. $shop:
//   recipients  id => name, day, date_id, method; complete unless said
//   refused     "method/day" => the answer of check_shipping_method() is no
//   dates       arrival date id => its row; offered unless said
//   express     the shipping step is an express order page
// Answers the messages by form and the recipients left complete. Null when
// PHP cannot be started.
function cart_shipping_closed_press($shop)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$shop += array('refused' => array(), 'dates' => array(), 'express' => false);

	foreach ($shop['recipients'] as $id => $recipient) {
		$shop['recipients'][$id] = $recipient + array('id' => $id, 'ship_to_name' => 'myself', 'address_1' => '1 Main St', 'state' => 'NY', 'zip_code' => '10001',
			'country' => 'US', 'arrival_date' => '0000-00-00', 'arrival_date_id' => '0', 'shipping_method_id' => '5', 'complete' => '1');
	}

	$dir = @tempnam(sys_get_temp_dir(), 'pgclosed');

	if ($dir === false) {
		return null;
	}

	unlink($dir);
	mkdir($dir);
	file_put_contents($dir . '/shipping.php', "<?php\n");
	file_put_contents($dir . '/run.php', <<<'PHP'
<?php
define("PG_FUNCTIONS_DIR", $argv[1]);
$GLOBALS["shop"] = json_decode($argv[2], true);
$GLOBALS["told"] = array();
class liveform {
	private $name;
	public function __construct($name) { $this->name = $name; }
	public function mark_error($field, $message) { $GLOBALS["told"][$this->name] = $message; }
}
function db($sql) { if (preg_match("/SET complete = 0 WHERE id = '(\d+)'/", $sql, $match)) { $GLOBALS["shop"]["recipients"][$match[1]]["complete"] = "0"; } }
function db_value($sql) {
	if (strpos($sql, "FROM shipping_methods") !== false) { return "Courier & Co"; }
	return preg_match("/SELECT complete FROM ship_tos WHERE id = '(\d+)'/", $sql, $match) ? $GLOBALS["shop"]["recipients"][$match[1]]["complete"] : "";
}
function db_item($sql) {
	if (!preg_match("/FROM arrival_dates.*id = '(\d+)'/s", $sql, $match)) { return array(); }
	$date = $GLOBALS["shop"]["dates"][$match[1]] ?? array();
	return ((strpos($sql, "OFFERED") !== false) && empty($date["offered"])) ? array() : $date;
}
function db_items($sql) { return array_values($GLOBALS["shop"]["recipients"]); }
function db_values($sql) { return array("41"); }
function check_shipping_method($asked) { return array("status" => in_array($asked["shipping_method_id"] . "/" . $asked["arrival_date"], $GLOBALS["shop"]["refused"], true) ? "error" : "success", "zone" => array("id" => 4)); }
function validate_product_for_destination($id, $country, $state) { return true; }
function update_shipping_cost_for_ship_to($id) {}
function pg_arrival_dates_offered_sql($time) { return "OFFERED"; }
function pg_order_item_active_sql() { return ""; }
function pg_ship_to_active_sql() { return ""; }
function pg_checkout_page_is_express($id) { return $GLOBALS["shop"]["express"]; }
function pg_tr_data_text($text) { return $text; }
function prepare_form_data_for_output($day, $type) { return date("n/j/Y", strtotime($day)); }
function h($text) { return htmlspecialchars($text); }
function lang($text) {
	$text = is_array($text) ? $text : array("string" => $text);
	foreach ((array) ($text["vars"] ?? array()) as $i => $var) { $text["string"] = str_replace("{var:" . ($i + 1) . "}", $var, $text["string"]); }
	return $text["string"];
}
require $argv[3] . "/includes/fn/cart_restored_shipping.php";
pg_cart_checkout_shipping_tell(pg_cart_checkout_shipping_check(7), 11);
$complete = array();
foreach ($GLOBALS["shop"]["recipients"] as $id => $recipient) { if ($recipient["complete"] === "1") { $complete[] = $id; } }
echo json_encode(array("told" => $GLOBALS["told"], "complete" => $complete));
PHP
	);

	$output = array();
	exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, $dir . '/run.php', $dir, json_encode($shop), PG_FUNCTIONS_DIR))) . ' 2>&1', $output);
	unlink($dir . '/run.php');
	unlink($dir . '/shipping.php');
	rmdir($dir);
	$answer = json_decode(implode("\n", $output), true);

	return is_array($answer) ? $answer : array('error' => implode("\n", $output));
}

function cart_shipping_closed_date($offered = true, $name = '')
{
	return array('offered' => $offered, 'name' => $name, 'code' => 'STAFF-CODE', 'custom' => '0', 'arrival_date' => '2026-12-31', 'custom_maximum_arrival_date' => '0000-00-00');
}

// The shipping step opened without a word about what changed.
function test_cart_checkout_names_the_day_or_method_that_closed()
{
	$recipients = array(8 => array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3'));
	$cases = array(
		'the arrival date 12/31/2026 is no longer offered. Please choose your shipping again.' => array('dates' => array(3 => cart_shipping_closed_date(false))),
		'the arrival date New Year &lt;Eve&gt; (12/31/2026) is no longer offered. Please choose your shipping again.' => array('dates' => array(3 => cart_shipping_closed_date(false, 'New Year <Eve>'))),
		'Courier &amp; Co is no longer available for New Year (12/31/2026). Please choose another arrival date or shipping method.' => array('dates' => array(3 => cart_shipping_closed_date(true, 'New Year')), 'refused' => array('5/2026-12-31')),
		'the shipping method Courier &amp; Co is no longer available. Please choose your shipping again.' => array('dates' => array(3 => cart_shipping_closed_date()), 'refused' => array('5/2026-12-31', '5/')),
	);

	foreach ($cases as $text => $shop) {
		$answer = cart_shipping_closed_press($shop + array('recipients' => $recipients));

		if ($answer === null) {
			return;
		}

		pg_assert_same(array('told' => array('shipping_address_and_arrival' => 'Sorry, ' . $text), 'complete' => array()), $answer, $text);
	}

	$answer = cart_shipping_closed_press(array('recipients' => $recipients, 'express' => true));
	pg_assert_same(array('express_order'), array_keys($answer['told'] ?? $answer), 'an express order page is the shipping step');
}

function test_cart_checkout_names_the_recipients_whose_shipping_closed()
{
	$answer = cart_shipping_closed_press(array(
		'recipients' => array(
			8  => array('ship_to_name' => 'Ann <b>', 'shipping_method_id' => '6'),
			9  => array('ship_to_name' => 'Ben'),
			10 => array('ship_to_name' => 'Cem', 'arrival_date' => '2026-12-31', 'arrival_date_id' => '3'),
		),
		'dates'      => array(3 => cart_shipping_closed_date(false)),
		'refused'    => array('6/0000-00-00'),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(9), $answer['complete'] ?? $answer, 'the choice that holds stays');
	pg_assert_same('Sorry, the shipping method Courier &amp; Co is no longer available. Please choose your shipping again. (Ann &lt;b&gt;)'
		. '<br>Sorry, the arrival date 12/31/2026 is no longer offered. Please choose your shipping again. (Cem)', $answer['told']['shipping_address_and_arrival']);
}

function test_cart_checkout_says_nothing_while_the_shipping_holds()
{
	$answer = cart_shipping_closed_press(array(
		'recipients' => array(8 => array('arrival_date' => '2026-12-31', 'arrival_date_id' => '3'), 9 => array('complete' => '0')),
		'dates'      => array(3 => cart_shipping_closed_date()),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('told' => array(), 'complete' => array(8)), $answer);
}

function test_both_carts_ask_the_one_check()
{
	$classic = (string) file_get_contents(PG_FUNCTIONS_DIR . '/shopping_cart.php');
	$designed = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php');

	foreach (array('classic' => $classic, 'designed' => $designed) as $cart => $source) {
		pg_assert_same(1, substr_count($source, 'pg_cart_checkout_shipping_check('), $cart);
		pg_assert_contains('pg_cart_checkout_shipping_tell(', $source, $cart);
	}

	pg_assert_false(strpos($classic, 'check_shipping_method(') !== false, 'the classic cart has no check of its own');

	// A visitor held on the cart by a notice is asked, and told, on the
	// Checkout that goes on.
	pg_assert_true(strpos($designed, 'pg_cart_checkout_shipping_check(') > strpos($designed, '!$lf->check_form_notices()'), 'only on the way out of the cart');
}
