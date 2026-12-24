<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a cart that is still there after the visit ends
 * (includes/fn/cart_saved.php): which carts come back, to whom, on which
 * requests, and that a cart shared or handed to another person stays theirs.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_saved.php');

function cart_saved_test_order(array $change = array())
{
	return $change + array('id' => '5', 'reference_code' => 'AB12CD34EF', 'user_id' => '7', 'status' => 'incomplete',
		'order_number' => null, 'order_date' => '1790000000', 'type' => 'online', 'line_count' => '2');
}

// The cookie names one cart by its reference, and nothing else is read as one.
function test_cart_saved_cookie_value()
{
	$value = pg_cart_saved_value(cart_saved_test_order());
	$parts = pg_cart_saved_parse($value);

	pg_assert_same('AB12CD34EF', $parts['code'] ?? null);
	pg_assert_same(pg_cart_saved_mark(cart_saved_test_order()), $parts['mark'] ?? null);
	pg_assert_same('', pg_cart_saved_value(array('reference_code' => '', 'user_id' => 7)));

	foreach (array(null, '', array('x'), 'AB12CD34EF', "AB12CD34EF.0123456789abcdef\n", "AB'--.0123456789abcdef", 'AB12CD34EF.0123') as $bad) {
		pg_assert_same(null, pg_cart_saved_parse($bad), json_encode($bad));
	}
}

// The browser's own cart comes back, a guest's and an account's alike.
function test_cart_saved_opens_the_browsers_own_cart()
{
	foreach (array('7', '0') as $owner) {
		$order = cart_saved_test_order(array('user_id' => $owner));
		pg_assert_same(true, pg_cart_saved_opens($order, pg_cart_saved_mark($order)));
	}

	$order = cart_saved_test_order(array('line_count' => '0'));
	pg_assert_same(false, pg_cart_saved_opens($order, pg_cart_saved_mark($order)), 'an emptied cart');
	pg_assert_same(false, pg_cart_saved_opens(null, 'x'), 'a cart that is gone');
}

// A cart handed over through its link and taken by another account stays
// with that account: the first browser does not fetch it back.
function test_cart_saved_leaves_a_cart_that_was_handed_over()
{
	foreach (array('7', '0') as $first) {
		$mark = pg_cart_saved_mark(cart_saved_test_order(array('user_id' => $first)));
		pg_assert_same(false, pg_cart_saved_opens(cart_saved_test_order(array('user_id' => '9')), $mark), 'first owner ' . $first);
	}
}

// What is no cart to come back to.
function test_cart_saved_is_cart()
{
	pg_assert_same(true, pg_cart_saved_is_cart(cart_saved_test_order()));
	pg_assert_same(false, pg_cart_saved_is_cart(null));

	foreach (array(
		'ordered'                         => array('status' => 'complete'),
		'exported'                        => array('status' => 'exported'),
		'numbered, payment on its way'    => array('order_number' => '1001'),
		'a counter sale'                  => array('type' => 'local'),
		'a marketplace order'             => array('type' => 'marketplace'),
		'a form fee, deposit or renewal'  => array('order_date' => '0'),
	) as $what => $change) {
		pg_assert_same(false, pg_cart_saved_is_cart(cart_saved_test_order($change)), $what);
	}
}

// A kiosk and staff who act for a customer keep and open no cart.
function test_cart_saved_session_keeps()
{
	pg_assert_same(true, pg_cart_saved_session_keeps(null));
	pg_assert_same(true, pg_cart_saved_session_keeps(array('ghost' => false)));
	pg_assert_same(false, pg_cart_saved_session_keeps(array('ghost' => true)));
	pg_assert_same(false, pg_cart_saved_session_keeps(array('logged_in_as_different_user' => true)));
	pg_assert_same(false, pg_cart_saved_session_keeps(array('kiosk' => array('enabled' => true))));
}

// A checkout sent twice must not go on with an older cart after the first
// one was ordered: only the scripts that fill a cart open one.
function test_cart_saved_script_fills()
{
	foreach (array('/api.php', '/shop/pinegrap/cart_action.php', '/pinegrap/order_form.php') as $script) {
		pg_assert_same(true, pg_cart_saved_script_fills($script), $script);
	}

	foreach (array('/pinegrap/express_order.php', '/pinegrap/order_preview.php', '/pinegrap/billing_information.php',
		'/pinegrap/shipping_method.php', '/pinegrap/shipping_address_and_arrival.php', '/pinegrap/add_order.php', '/index.php', '') as $script) {
		pg_assert_same(false, pg_cart_saved_script_fills($script), $script);
	}
}

// The line that offers the account's other cart leads to the cart's own link.
function test_cart_saved_offer_is_the_carts_link()
{
	$line = pg_cart_saved_offer('/shop/fr/panier', 'AB12CD34EF');

	pg_assert_contains('href="/shop/fr/panier?r=AB12CD34EF"', $line);
	pg_assert_contains('&quot;', pg_cart_saved_offer('/a"b', 'X'), 'the address is escaped');
}

// Runs the opening against recorded queries in a PHP process of its own.
// $rows are what the two lookups answer: 'cookie' and 'account'.
function cart_saved_test_run(array $rows, $user_id, array $session, $cookie, $code)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !($file = @tempnam(sys_get_temp_dir(), 'pgcs'))) {
		return null;
	}

	$source = str_replace("(PHP_SAPI !== 'cli')", 'true', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_saved.php'));

	file_put_contents($file, '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("ECOMMERCE", true); define("PATH", "/shop/");' . "\n"
		. 'define("USER_LOGGED_IN", ' . var_export($user_id > 0, true) . '); define("USER_ID", ' . (int) $user_id . ');' . "\n"
		. '$GLOBALS["rows"] = ' . var_export($rows, true) . '; $_SESSION = ' . var_export($session, true) . ';' . "\n"
		. '$_COOKIE = ' . var_export($cookie === '' ? array() : array('pg_cart' => $cookie), true) . ';' . "\n"
		. <<<'PHP'
$GLOBALS['asked'] = array(); $GLOBALS['opened'] = array();
function pg_preview_as_may_write() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_order_item_active_sql($table = '') { return ' AND (saved_for_later = 0)'; }
function db_q($sql, array $params = array()) {
	$kind = (strpos($sql, 'reference_code = ?') !== false) ? 'cookie' : ((strpos($sql, 'user_id = ?') !== false) ? 'account' : 'cart');
	$GLOBALS['asked'][] = array($kind, preg_replace('/\s+/', ' ', $sql), $params);
	return array($GLOBALS['rows'][$kind] ?? null);
}
function mysqli_fetch_row_of($result) { return $result[0]; }
function pg_cart_link_open($id) { $GLOBALS['opened'][] = $id; $_SESSION['ecommerce']['order_id'] = $id; }
function pg_stock_hold_release($id) {}
PHP
		. "\n" . str_replace('mysqli_fetch_assoc(', 'mysqli_fetch_row_of(', substr($source, 5)) . "\n"
		. $code . "\n"
		. 'echo json_encode(array("opened" => $GLOBALS["opened"], "asked" => $GLOBALS["asked"], "cookie" => $_COOKIE["pg_cart"] ?? null, "order" => $_SESSION["ecommerce"]["order_id"] ?? null));');
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $out);
	@unlink($file);
	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), 'the recorded run answered: ' . implode("\n", $out));

	return is_array($answer) ? $answer : null;
}

// Next morning: the cookie's cart; on another device: the account's newest.
// A plain visit asks the database nothing.
function test_cart_saved_open_finds_the_cart()
{
	$guest = cart_saved_test_order(array('user_id' => '0'));
	$run = cart_saved_test_run(array('cookie' => $guest, 'cart' => $guest), 0, array(), pg_cart_saved_value($guest), 'pg_cart_saved_open();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(5), $run['opened'], 'the browser\'s cart');
	pg_assert_same(pg_cart_saved_value($guest), $run['cookie'], 'kept for another 30 days');

	$run = cart_saved_test_run(array('account' => cart_saved_test_order()), 7, array(), '', 'pg_cart_saved_open();');
	pg_assert_same(array(5), $run['opened'], 'the account\'s cart on another device');
	pg_assert_same(array(7, 0), $run['asked'][0][2] ?? null);
	pg_assert_contains('ORDER BY last_modified_timestamp DESC, id DESC', $run['asked'][0][1] ?? '');

	$run = cart_saved_test_run(array(), 0, array(), '', 'pg_cart_saved_open();');
	pg_assert_same(array(array(), array()), array($run['opened'], $run['asked']), 'a visitor or robot without the cookie');
}

// The cart of this visit is never replaced.
function test_cart_saved_open_keeps_the_visits_cart()
{
	$order = cart_saved_test_order();
	$run = cart_saved_test_run(array('cookie' => $order, 'account' => $order), 7, array('ecommerce' => array('order_id' => 44)), pg_cart_saved_value($order), 'pg_cart_saved_open();');

	if ($run !== null) {
		pg_assert_same(array(), $run['opened']);
		pg_assert_same(44, $run['order']);
	}
}

// A cart another account took over or ordered: not opened, the cookie goes,
// and the account's lookup asks only for open carts that are still its own.
function test_cart_saved_open_leaves_a_shared_cart_alone()
{
	$cookie = pg_cart_saved_value(cart_saved_test_order());

	foreach (array('taken over' => array('user_id' => '9'), 'ordered' => array('status' => 'complete', 'order_number' => '1001')) as $what => $change) {
		$run = cart_saved_test_run(array('cookie' => cart_saved_test_order($change)), 7, array(), $cookie, 'pg_cart_saved_open();');

		if ($run === null) {
			return;
		}

		pg_assert_same(array(), $run['opened'], $what);
		pg_assert_same(null, $run['cookie'], $what . ': the cookie is removed');
		$sql = $run['asked'][1][1] ?? '';

		foreach (array('(user_id = ?)', "(status = 'incomplete')", '(IFNULL(order_number, 0) = 0)', "(type IN ('', 'online'))", '(order_date > 0)') as $condition) {
			pg_assert_contains($condition, $sql, $what);
		}
	}
}

// Every session that ends in this browser takes the cookie with it, and the
// link and a cart that comes back are opened by one function.
function test_cart_saved_is_wired()
{
	$read = function ($file) {
		return file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_contains('pg_cart_saved_forget();', $read('includes/fn/output.php'));
	pg_assert_contains('pg_cart_link_open(', $read('retrieve_order.php'));
	pg_assert_contains('pg_cart_link_open(', $read('includes/fn/cart_saved.php'));
	pg_assert_contains('pg_cart_saved_remember();', $read('connect_user_to_order.php'));

	$ecommerce = $read('includes/fn/ecommerce.php');
	$start = strpos($ecommerce, 'function initialize_order()');
	pg_assert_true(strpos($ecommerce, 'pg_cart_saved_before_write();', $start) < strpos($ecommerce, 'INSERT INTO orders', $start), 'before an order is written');
}
