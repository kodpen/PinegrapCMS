<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which earlier orders count as one customer's for an offer
 * (includes/fn/ecommerce.php: pg_offer_customer_orders_sql(), read by the
 * "new customer" and the "per customer" usage conditions). A member's are the
 * account's orders and the guest orders given with the account's address, a
 * guest's are every order whose billing address is the cart's, whatever
 * account it carries. The conditions run in a PHP process of their own on a
 * fake orders table.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs $body in a PHP process of its own with the offers code on a fake
// database: account 5 is Cem.Kaya+shop@gmail.com, account 6 is
// new@example.test; offer 1 is for a new customer, offer 2 once per
// customer, offer 3 twice in total. $user_id 0 is a guest whose cart (order
// 900) holds $cart_email. Answers the JSON $body prints, null when PHP cannot
// be started.
function offer_same_customer_run($user_id, $cart_email, $orders, $body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgoffsame');

	if ($file === false) {
		return null;
	}

	$script = '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');' . "\n"
		. 'require_once(PG_FUNCTIONS_DIR . "/../tests/helpers/contact_since_none.php");' . "\n"
		. ($user_id ? 'define("USER_ID", ' . (int) $user_id . ');' . "\n" : '')
		. '$GLOBALS["orders"] = ' . var_export($orders, true) . ';' . "\n"
		. '$GLOBALS["cart_email"] = ' . var_export($cart_email, true) . ';' . "\n"
		. '$_SESSION = array("ecommerce" => array("order_id" => 900));' . "\n"
		. <<<'PHP'
function e($value) { return addslashes((string) $value); }
function escape($value) { return e($value); }
function escape_like($value) { return str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string) $value); }
function lang($text) { return $text; }
function pg_schema_has($table, $column = null) { return true; }

// The finished orders a query on the orders table finds, read from the
// condition pg_offer_customer_orders_sql() builds.
function fake_orders($sql)
{
	preg_match("/user_id = '([1-9]\d*)'/", $sql, $account);
	preg_match("/orders\.type = 'local'\) AND \(orders\.contact_id = '(\d+)'/", $sql, $buyer);
	$guest_only = (strpos($sql, "orders.user_id = '0'") !== false);
	preg_match_all("/billing_email_address LIKE '([^']*)%'/", $sql, $starts);
	preg_match("/'\+', 1\)(, '\.', ''\))? = '([^']*)'/", $sql, $local);
	preg_match("/'@', -1\) IN \(([^)]*)\)/", $sql, $domains);
	$found = 0;

	foreach ($GLOBALS['orders'] as $order) {
		list($order_user, $email) = $order;
		$type = $order[2] ?? 'online';
		$contact = $order[3] ?? 0;

		if (!$account && !$local) {
			$found++;
			continue;
		}
		if ($account && ($order_user === (int) $account[1]) && (($type !== 'local') || (strpos($sql, "orders.type <> 'local'") === false))) {
			$found++;
			continue;
		}
		if ($buyer && ($type === 'local') && ($contact === (int) $buyer[1])) {
			$found++;
			continue;
		}
		if (!$local || ($guest_only && ($order_user !== 0))) {
			continue;
		}

		$email = strtolower($email);
		$starts_so = false;
		foreach ($starts[1] as $start) {
			$starts_so = $starts_so || (strpos($email, stripslashes(stripslashes($start))) === 0);
		}
		list($name, $domain) = explode('@', trim($email));
		$name = explode('+', $name)[0];
		$name = ($local[1] !== '') ? str_replace('.', '', $name) : $name;

		if ($starts_so && ($name === $local[2]) && in_array("'" . $domain . "'", explode(', ', $domains[1]), true)) {
			$found++;
		}
	}

	return $found;
}

function db_value($sql)
{
	if (strpos($sql, "SELECT billing_email_address FROM orders WHERE id = '900'") !== false) {
		return $GLOBALS['cart_email'];
	}
	if (preg_match("/SELECT user_email FROM user WHERE user_id = '(\d+)'/", $sql, $m)) {
		return ($m[1] === '5') ? 'Cem.Kaya+shop@gmail.com' : 'new@example.test';
	}
	if (preg_match("/SELECT user_contact FROM user WHERE user_id = '(\d+)'/", $sql, $m)) {
		return (int) $m[1] * 10;
	}
	if (preg_match('/^SELECT (COUNT\(DISTINCT orders\.id\)|(orders\.)?id) FROM orders/', trim($sql))) {
		return fake_orders($sql);
	}
	return 0;
}

function db_items($sql)
{
	$rows = array(
		1 => array(array('type' => 'new customer', 'int_value' => 30, 'text_value' => 'no_orders')),
		2 => array(array('type' => 'usage limit', 'int_value' => 0, 'text_value' => '1')),
		3 => array(array('type' => 'usage limit', 'int_value' => 2, 'text_value' => '0')));

	return preg_match("/FROM offer_conditions\s+WHERE offer_id = '(\d+)'/", $sql, $m) ? $rows[(int) $m[1]] : array();
}

function db_values($sql) { return array(); }
function db_item($sql) { return null; }

require PG_FUNCTIONS_DIR . '/includes/authentication.php';
require PG_FUNCTIONS_DIR . '/includes/fn/pasted_address.php';
require PG_FUNCTIONS_DIR . '/includes/fn/referral.php';
require PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php';

function asked()
{
	return array(pg_offer_customer_conditions_met(1), pg_offer_customer_conditions_met(2));
}

PHP
		. $body;

	file_put_contents($file, $script);

	$out = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return ($code === 0) ? json_decode(implode("\n", $out), true) : array('error' => implode("\n", $out));
}

// Asserts what the "new customer" and the "once per customer" offer answer.
function offer_same_customer_assert($expected, $user_id, $cart_email, $orders, $label)
{
	$r = offer_same_customer_run($user_id, $cart_email, $orders, 'echo json_encode(asked());');

	if ($r !== null) {
		pg_assert_same(array($expected, $expected), $r, $label);
	}
}

function test_offer_member_counts_the_account_and_its_guest_orders()
{
	offer_same_customer_assert(false, 5, '', array(array(5, 'other@example.test')), 'an order of the account');
	offer_same_customer_assert(false, 5, '', array(array(0, 'cemkaya@googlemail.com')), 'a guest order with the account address');
	offer_same_customer_assert(true, 5, '', array(array(0, 'cemkayaoglu@gmail.com'), array(6, 'cemkaya@gmail.com')), 'another address, another account');
	offer_same_customer_assert(true, 6, '', array(), 'no order at all');
}

// A member's orders are told by the account: an order of another account does
// not count for them by its billing address.
function test_offer_member_is_not_told_by_the_billing_address_alone()
{
	offer_same_customer_assert(true, 6, '', array(array(5, 'new@example.test')), 'an order of another account with the member\'s address');
	offer_same_customer_assert(true, 6, 'cemkaya@gmail.com', array(array(0, 'cemkaya@gmail.com')), 'the address on the member\'s cart is not asked');
}

// A counter sale keeps the cashier in user_id and its buyer in contact_id:
// account 5 has contact 50, account 6 contact 60.
function test_offer_counter_sale_is_the_buyers_order()
{
	offer_same_customer_assert(true, 5, '', array(array(5, '', 'local', 0)), 'a walk-in sale the account rang up');
	offer_same_customer_assert(true, 5, '', array(array(5, 'new@example.test', 'local', 60)), 'a sale the account rang up for another customer');
	offer_same_customer_assert(false, 6, '', array(array(5, 'new@example.test', 'local', 60)), 'the buyer has bought');
	offer_same_customer_assert(false, 5, '', array(array(5, '', 'online', 0)), 'an online order of the account still counts');
}

function test_offer_guest_counts_every_order_with_the_same_address()
{
	offer_same_customer_assert(false, 0, ' Ayse@Example.test ', array(array(0, 'ayse+list@example.test')), 'a guest order with the address');
	offer_same_customer_assert(false, 0, 'ayse@example.test', array(array(7, 'ayse@example.test')), 'an order that opened an account');
	offer_same_customer_assert(false, 0, 'ayse@example.test', array(array(5, 'Ayse+x@example.test')), 'an order of a member with that billing address');
	offer_same_customer_assert(false, 0, 'ayse@example.test', array(array(5, 'ayse@example.test', 'local', 60)), 'a counter sale made out to the address');
	offer_same_customer_assert(true, 0, 'ayse@example.test', array(array(5, 'fatma@example.test'), array(0, 'fatma@example.test'), array(5, '', 'local', 0)), 'other addresses');
	offer_same_customer_assert(true, 0, 'a.yse@example.test', array(array(0, 'ayse@example.test')), 'a dot counts outside Gmail');
	offer_same_customer_assert(true, 0, '', array(array(0, 'ayse@example.test'), array(0, '')), 'no address written yet');
}

// The cart can get its address between two checks of one request, and the
// guest view stays nobody in particular.
function test_offer_customer_is_asked_again_once_the_address_is_there()
{
	$body = '$before = asked(); $GLOBALS["cart_email"] = "ayse@example.test"; $after = asked();'
		. 'pg_offer_guest_view(true); $view = asked(); pg_offer_guest_view(false);'
		. 'echo json_encode(array($before, $after, $view, pg_offer_customer_conditions_met(3)));';
	$r = offer_same_customer_run(0, '', array(array(0, 'ayse@example.test'), array(5, 'x@example.test')), $body);

	if ($r !== null) {
		pg_assert_same(array(array(true, true), array(false, false), array(true, true), false), $r, 'before, after, guest view, limit for the whole shop');
	}
}

function test_offer_customer_orders_sql()
{
	pg_assert_same('', pg_offer_customer_orders_sql(0, ' '), 'nobody');
	$account = "((orders.user_id = '5') AND (orders.type <> 'local'))";
	pg_assert_same($account, pg_offer_customer_orders_sql(5, ''), 'an account without an address');
	pg_assert_same("(" . $account . " OR ((orders.type = 'local') AND (orders.contact_id = '50')))", pg_offer_customer_orders_sql(5, '', 50), 'and the counter sales to its contact');

	$guest = pg_offer_customer_orders_sql(0, 'O_Neil+x@Example.test');
	pg_assert_same(false, strpos($guest, 'user_id'), 'whatever account the order carries');
	pg_assert_contains("LIKE '" . e(escape_like('o_neil@example.test')) . "%'", $guest, 'the address itself, its underscore literal');
	pg_assert_contains("LIKE '" . e(escape_like('o_neil+')) . "%'", $guest, 'and with a tag');
	pg_assert_same("(" . $account . " OR ((orders.user_id = '0') AND " . $guest . "))", pg_offer_customer_orders_sql(5, 'o_neil@example.test'), 'a member: the account or the guest orders with the address');

	// Every search starts with written characters, so the index is read.
	$gmail = pg_offer_customer_orders_sql(0, 'c.e.m.kaya@googlemail.com');
	pg_assert_same(8, preg_match_all("/LIKE 'c[^%]*k%'/", $gmail), 'a dot or none between the first four characters');
	pg_assert_contains("= 'cemkaya')", $gmail, 'compared without dots');
	pg_assert_contains("IN ('gmail.com', 'googlemail.com')", $gmail, 'on either Gmail domain');
	pg_assert_same(2, substr_count(pg_offer_customer_orders_sql(0, 'ab@gmail.com'), ' LIKE '), 'a short name');

	pg_assert_contains("= 'no address')", pg_offer_customer_orders_sql(0, 'no address'), 'what is no address is compared as written');
}
