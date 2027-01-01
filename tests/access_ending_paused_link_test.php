<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the "Access Ends Soon" e-mail starts no second subscription
 * beside a paused one: its link leads such a reader to the order history
 * (pg_access_ending_buy_url()), and the reorder page (reorder.php) tells a
 * signed-in visitor of the subscription they have.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php');

/**
 * The link of the mail for an account whose subscriptions are the given ones.
 *
 * @param string $names what pg_subscription_running_names() finds, as PHP
 * @param string $order the newest order's page, '' for none
 * @return array|null the link and what was asked; null where PHP cannot be started again
 */
function access_ending_paused_link_run($names, $order = '/shop/my-order?id=7')
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PATH", "/shop/"); define("SOFTWARE_DIRECTORY", "pinegrap");
define("URL_SCHEME", "https://"); define("HOSTNAME_SETTING", "shop.example");
$asked = array();
function pg_tr_active() { return false; }
function pg_customer_rhythm_product_available($sale) { return true; }
function pg_customer_rhythm_link_url($products, $now) { return "https://shop.example/shop/pinegrap/reorder.php?p=" . $products[0]["product_id"] . "-1"; }
function pg_subscription_running_names($user_id, $product_ids) { $GLOBALS["asked"][] = array($user_id, $product_ids); return ' . $names . '; }
function pg_order_access_last_order($user_id, $where) { return array("9001", ' . var_export($order, true) . '); }
' . pg_test_function_source('pg_access_ending_buy_url') . '
echo json_encode(array(pg_access_ending_buy_url(array("product_id" => "3"), 5, 9), $asked));');
}

function test_access_ending_link_of_a_paused_subscriber_is_the_order()
{
	$paused = access_ending_paused_link_run('array("Yoga course")');

	if ($paused === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('https://shop.example/shop/my-order?id=7', $paused[0]);
	pg_assert_same(array(array(5, array(3))), $paused[1], 'one read, of the reader and the product the cart link would hold');

	$no_page = access_ending_paused_link_run('array("Yoga course")', '');
	pg_assert_same('', $no_page[0], 'no order page: no link rather than the cart');
}

function test_access_ending_link_without_a_subscription_is_the_cart()
{
	$plain = access_ending_paused_link_run('array()');

	if ($plain === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same('https://shop.example/shop/pinegrap/reorder.php?p=3-1', $plain[0]);
}

/**
 * The reorder page on an open link to two products, the second of which
 * cannot be ordered, run beside stand-ins for what it reads.
 *
 * @param int $signed_in the account signed in, 0 for none
 * @return array|null the page and the products asked; null where PHP cannot be started again
 */
function access_ending_paused_link_page($signed_in)
{
	$page = preg_replace('/^<\?php/', '', str_replace("include('init.php');", '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/reorder.php')));

	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PATH", "/"); define("SOFTWARE_DIRECTORY", "pinegrap"); define("ECOMMERCE", true);
$_SESSION = ' . var_export(($signed_in > 0) ? array('sessionuserid' => (string) $signed_in) : array(), true) . ';
$_GET = array("p" => "3-1.4-1"); $_SERVER["REQUEST_METHOD"] = "GET";
$asked = array();
function h($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function lang($t) { return is_array($t) ? str_replace("{var:1}", implode("", (array) $t["vars"]), $t["string"]) : $t; }
function output_header_secure($p) { return ""; }
function output_footer_secure() { return ""; }
function pg_secure_card($icon, $title, $body) { return $body; }
function pg_fs_key() { return "k"; }
function get_token_field() { return ""; }
function pg_format_number($n, $d) { return (string) $n; }
function pg_short_time_text($t) { return "soon"; }
function pg_cart_quote_dates_html($skipped) { return ""; }
function pg_customer_rhythm_link_parse($source) { return array("p" => "3-1.4-1", "e" => "9", "s" => "x", "lines" => array()); }
function pg_customer_rhythm_link_state($link, $key, $now) { return "open"; }
function pg_customer_rhythm_link_plan($link) { return array("add" => array(array("product_id" => 3, "quantity" => 1)), "skipped" => array(4), "products" => array(3 => array("name" => "Y1", "short_description" => "Yoga <b>"))); }
function pg_session_signed_in() { return isset($_SESSION["sessionuserid"]); }
function pg_subscription_running_names($user_id, $product_ids) { $GLOBALS["asked"][] = array($user_id, $product_ids); return ($user_id === 5) ? array("Yoga <b>") : array(); }
' . pg_test_function_source('pg_subscription_second_notices') . '
ob_start();
' . $page . '
$html = ob_get_clean();
echo json_encode(array($html, $asked));');
}

function test_reorder_page_tells_a_signed_in_subscriber()
{
	$sentence = 'You already have a subscription to Yoga &lt;b&gt;. This order starts a second one beside it.';
	$subscriber = access_ending_paused_link_page(5);

	if ($subscriber === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_contains($sentence, $subscriber[0]);
	pg_assert_true(strpos($subscriber[0], $sentence) < strpos($subscriber[0], 'Add to Cart'), 'read before the button');
	pg_assert_same(array(array(5, array(3))), $subscriber[1], 'only the products the cart would take');

	foreach (array(6 => 'an account without the subscription', 0 => 'signed out') as $signed_in => $who) {
		$page = access_ending_paused_link_page($signed_in);
		pg_assert_contains('Add to Cart', $page[0], $who);
		pg_assert_false(strpos($page[0], 'already have a subscription') !== false, $who);
	}
}
