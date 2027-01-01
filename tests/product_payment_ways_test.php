<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The payment methods a product page names
 * (includes/fn/product_payment_ways.php): what the checkout would offer a
 * visitor who buys the product now, over stubs of the checkout's own
 * functions and a database in memory.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// Runs $steps in a PHP of its own. $shop: box, offline, cod, market, order
// (the cart's row), pages (rows always offering), open (page ids the visitor
// may open).
function _product_ways_run($shop, $steps)
{
	$shop += array('box' => false, 'offline' => true, 'cod' => false, 'currency' => '', 'order' => null, 'pages' => array(), 'open' => array(), 'account' => null, 'cart_recurring' => false, 'goods' => true);
	$payments = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
	$copied = '';

	foreach (array('pg_payment_checkout_methods_decide', 'pg_payment_builtin_methods') as $name) {
		$start = (int) strpos($payments, 'function ' . $name . '(');
		$copied .= substr($payments, $start, (int) strpos($payments, "\n}\n", $start) + 3 - $start);
	}

	$out = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("VERSION", "1");
define("ECOMMERCE", true);
define("ECOMMERCE_SHIPPING", true);
define("ECOMMERCE_PAYMENT_GATEWAY", "Iyzipay");
define("ECOMMERCE_OFFLINE_PAYMENT", ' . var_export((bool) $shop['offline'], true) . ');
define("ECOMMERCE_OFFLINE_PAYMENT_ONLY_SPECIFIC_ORDERS", ' . var_export((bool) $shop['box'], true) . ');
$shop = ' . var_export($shop, true) . ';
$asked = array();
$_SESSION = $shop["order"] === null ? array() : array("ecommerce" => array("order_id" => 7));
function h($v) { return htmlspecialchars((string) $v, ENT_QUOTES); }
function lang($v) { return $v; }
function db_value($sql) {
	$GLOBALS["asked"][] = $sql;
	if (strpos($sql, "offline_payment_allowed") !== false) return $GLOBALS["shop"]["order"];
	return $GLOBALS["shop"]["goods"] ? 1 : 0;
}
function db_items($sql) { $GLOBALS["asked"][] = $sql; return array(); }
function pg_payment_order_recurring($id) { return ($id > 0) && $GLOBALS["shop"]["cart_recurring"]; }
function pg_payment_checkout_methods($order) {
	$GLOBALS["order_asked"] = $order;
	$switches = array("Credit/Debit Card" => true, "PayPal Express Checkout" => false, "Pay With Iyzico" => true, "Offline Payment" => ECOMMERCE_OFFLINE_PAYMENT);
	return pg_payment_checkout_methods_decide($switches, array("PayTR"), $order["recurring"], $order["offline_allowed"]);
}
function pg_erp_open_account_option() { return $GLOBALS["shop"]["account"]; }
function pg_sms_code_on($event) { return ($event === "cod") && $GLOBALS["shop"]["cod"]; }
function pg_return_counter_goods_sql() { return "1"; }
function pg_order_hands_over($id) { return false; }
function pg_market_cart_ready() { return true; }
function pg_market_cart_place() { return array("market_id" => 1, "code" => $GLOBALS["shop"]["currency"], "exchange_rate" => 1); }
function pg_market_cart_target($id, $code, $rate, $base) { return array("currency" => $code); }
if ($shop["currency"] !== "") define("VISITOR_MARKET_ID", 1);
function pg_preview_as_page_view_access($id, $folder, $grant) { return in_array($id, $GLOBALS["shop"]["open"], true); }
function pg_page_cache_generation() { return 5; }
require $pg_dir . "/includes/fn/offline_payment_offer.php";
' . str_replace('pg_offline_payment_always_pages_kept()
{', 'pg_offline_payment_always_pages_kept_unused()
{', preg_replace('/^<\?php/', '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_payment_ways.php'))) . '
function pg_offline_payment_always_pages_kept() { $GLOBALS["asked"][] = "pages"; $rows = array(); foreach ($GLOBALS["shop"]["pages"] as $id) $rows[] = array("page_id" => $id, "page_folder" => 1); return $rows; }
' . $copied . '
$out = array();
' . $steps . '
echo json_encode($out);');

	if (!is_array($out) || isset($out['error'])) {
		throw new Exception('The run failed: ' . (is_array($out) ? $out['error'] : 'no PHP'));
	}

	return $out;
}

function _product_ways_offline($shop)
{
	return _product_ways_run($shop, '$out = array(in_array("Offline Payment", pg_product_payment_ways(array("id" => 3)), true), $asked);');
}

function test_product_ways_offline_follows_the_checkout()
{
	pg_assert_same(array(true, array()), _product_ways_offline(array()), 'the box is off: offered, nothing is read');
	pg_assert_same(array(false, array()), _product_ways_offline(array('offline' => false, 'box' => true, 'order' => 1, 'pages' => array(4), 'open' => array(4))), 'offline payments are off: nothing is read');
	pg_assert_same(false, _product_ways_offline(array('box' => true))[0], 'the box is on and no page says always');
	pg_assert_same(true, _product_ways_offline(array('box' => true, 'pages' => array(4), 'open' => array(4)))[0], 'a checkout page says always');
	pg_assert_same(false, _product_ways_offline(array('box' => true, 'pages' => array(4)))[0], 'that page is closed to the visitor');
	pg_assert_same(false, _product_ways_offline(array('box' => true, 'order' => 0))[0], 'a cart nobody allowed it for');

	$allowed = _product_ways_offline(array('box' => true, 'order' => 1));
	pg_assert_same(true, $allowed[0], 'staff allowed it for the cart');
	pg_assert_same(1, count($allowed[1]), 'the pages are not read then');
}

function test_product_ways_cash_on_delivery_keeps_the_same_rule()
{
	$cod = function ($shop) {
		return _product_ways_run($shop + array('cod' => true), '$out = array(in_array("Cash on Delivery", pg_product_payment_ways(array("id" => 3)), true));')[0];
	};

	pg_assert_same(true, $cod(array()), 'offered with offline payment');
	pg_assert_same(false, $cod(array('box' => true)), 'not where offline payment is not');
	pg_assert_same(false, $cod(array('goods' => false)), 'nothing is delivered');
	pg_assert_same(false, $cod(array('cod' => false)), 'the code is off');
}

function test_product_ways_of_a_subscription()
{
	$ways = function ($shop, $product) {
		return _product_ways_run($shop + array('account' => array('value' => 'On Account')), '$out = pg_product_payment_ways(' . var_export($product, true) . ');');
	};
	$all = array('Credit/Debit Card', 'Pay With Iyzico', 'PayTR', 'Offline Payment', 'On Account');
	$left = array('Credit/Debit Card', 'Offline Payment');

	pg_assert_same($all, $ways(array(), array('id' => 3, 'recurring' => '0', 'price' => '100')), 'an ordinary product');
	pg_assert_same($left, $ways(array(), array('id' => 3, 'recurring' => '1', 'price' => '100')), 'a recurring one: no redirect method, no account');
	pg_assert_same($all, $ways(array(), array('id' => 3, 'recurring' => '1', 'price' => '0')), 'nothing to charge again');
	pg_assert_same($left, $ways(array(), array('id' => 3, 'recurring' => '1', 'price' => '0', 'selection_type' => 'donation')), 'a donation by the month');
	pg_assert_same($left, $ways(array('order' => 0, 'cart_recurring' => true), array('id' => 3)), 'a subscription in the cart');
	pg_assert_same($all, $ways(array(), array()), 'no product named');
}

function test_product_ways_asks_in_the_markets_currency()
{
	$asked = '$out = array(pg_product_payment_ways(array("id" => 3)) !== array(), $order_asked["order"]["charged_currency"], $order_asked["card_brands"]);';

	pg_assert_same(array(true, '', true), _product_ways_run(array(), $asked), 'no market: the base currency');
	pg_assert_same(array(true, 'EUR', true), _product_ways_run(array('currency' => 'EUR'), $asked), 'a market\'s visitor');
}

function test_product_ways_kept_pages()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_payment_ways.php');

	$entry = array('created' => 1000, 'generation' => 5, 'version' => '1', 'pages' => array(array('page_id' => 4, 'page_folder' => 1)));
	pg_assert_same(true, pg_offline_payment_always_pages_fresh($entry, 5, '1', 1100), 'kept');
	pg_assert_same(true, pg_offline_payment_always_pages_fresh(array('pages' => array()) + $entry, 5, '1', 1100), 'no page is an answer');
	pg_assert_same(false, pg_offline_payment_always_pages_fresh($entry, 6, '1', 1100), 'a page was saved');
	pg_assert_same(false, pg_offline_payment_always_pages_fresh($entry, 5, '2', 1100), 'an update');
	pg_assert_same(false, pg_offline_payment_always_pages_fresh($entry, 5, '1', 1000 + PG_OFFLINE_ALWAYS_PAGES_TTL), 'too old');
	pg_assert_same(false, pg_offline_payment_always_pages_fresh(array('pages' => array(4)) + $entry, 5, '1', 1100), 'not a row');
	pg_assert_same(false, pg_offline_payment_always_pages_fresh(null, 5, '1', 1100), 'no file');
}

// The table asks for the visitor only where the layout has one, with the
// product; the editor's canvas asks the switches.
function test_product_ways_wiring()
{
	$catalog = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	pg_assert_contains("if (_pg_civ_matching_paths(\$tree_decoded, '_pg_civ_is_payment_section')) {\n        _pg_civ_fill_payment_methods(\$tree_decoded, pg_civ_payment_method_rows(_pg_civ_payment_settings(true, \$_civ_pre_p)));", $catalog);

	$rows = pg_civ_payment_method_rows(array('ecommerce' => true, 'services' => array('PayTR')));
	pg_assert_same(1, count($rows), 'a redirect service has a row');
	pg_assert_same(array('PayTR', ''), array($rows[0][0], $rows[0][2]), 'under its own name, with no fee');
}
