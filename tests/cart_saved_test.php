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

// The cookie names one cart by its id and a mark, never by the reference the
// cart's link takes, and nothing else is read as one.
function test_cart_saved_cookie_value()
{
	$value = pg_cart_saved_value(cart_saved_test_order());
	$parts = pg_cart_saved_parse($value);

	pg_assert_same(5, $parts['id'] ?? null);
	pg_assert_same(false, strpos($value, 'AB12CD34EF'));
	pg_assert_same(pg_cart_saved_mark(cart_saved_test_order()), $parts['mark'] ?? null);
	pg_assert_same('', pg_cart_saved_value(array('id' => 5, 'reference_code' => '', 'user_id' => 7)));

	foreach (array(null, '', array('x'), '5', '5.' . str_repeat('a', 32) . "\n", "5'--." . str_repeat('a', 32), '0.' . str_repeat('a', 32), '5.0123', 'AB12CD34EF.0123', 'AB-12.0123456789abcdef') as $bad) {
		pg_assert_same(null, pg_cart_saved_parse($bad), json_encode($bad));
	}
}

// The mark is sealed with the site's key and holds for one cart of one owner.
function test_cart_saved_mark_is_sealed()
{
	$mark = pg_cart_saved_mark(cart_saved_test_order());

	foreach (array('id' => '6', 'user_id' => '0', 'reference_code' => 'AB12CD34EG') as $column => $value) {
		pg_assert_true($mark !== pg_cart_saved_mark(cart_saved_test_order(array($column => $value))), $column);
	}

	$other = cart_saved_test_run(array(), 0, array(), '', '$_SESSION["mark"] = pg_cart_saved_mark(array("id" => 5, "reference_code" => "AB12CD34EF", "user_id" => 7));', 'a site of its own');

	if ($other !== null) {
		pg_assert_true($mark !== $other['session']['mark'], 'another site\'s key');
	}
}

// A cookie written before the cart was named by its id still finds the cart:
// it is exchanged on the first visit, and an account's cart then waits.
function test_cart_saved_old_cookie_is_exchanged()
{
	foreach (array('0' => array(5), '7' => array()) as $owner => $opened) {
		$order = cart_saved_test_order(array('user_id' => (string) $owner));
		$run = cart_saved_test_run(array('code' => $order, 'cart' => $order, 'cookie' => $order), 0, array(), 'AB12CD34EF.' . pg_cart_saved_mark_by_code($order), 'pg_cart_saved_open(); $_SESSION["new"] = pg_cart_saved_value($GLOBALS["rows"]["code"]);');

		if ($run === null) {
			return;
		}

		pg_assert_same($opened, $run['opened'], 'owner ' . $owner);
		pg_assert_same($run['session']['new'], $run['cookie'], 'owner ' . $owner);
		pg_assert_same((string) $owner === '7' ? 5 : null, $run['session']['ecommerce']['cart_held'] ?? null, 'owner ' . $owner);
	}
}

// A guest's cart an account has taken over since: the state is read from the
// order at each request, so once that account is signed out the cart waits.
function test_cart_saved_guest_cart_taken_by_an_account_waits()
{
	$order = cart_saved_test_order(array('user_id' => '0'));
	$run = cart_saved_test_run(array('cookie' => $order), 7, array('ecommerce' => array('order_id' => 5)), pg_cart_saved_value($order),
		'$GLOBALS["rows"]["cookie"]["user_id"] = "7"; pg_cart_saved_remember(); $_SESSION["kept"] = $_COOKIE["pg_cart"];');

	if ($run === null) {
		return;
	}

	$run = cart_saved_test_run(array('cookie' => cart_saved_test_order()), 0, array(), $run['session']['kept'], 'pg_cart_saved_open();');
	pg_assert_same(array(array(), 5), array($run['opened'], $run['session']['ecommerce']['cart_held'] ?? null));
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
function cart_saved_test_run(array $rows, $user_id, array $session, $cookie, $code, $key = null)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !($file = @tempnam(sys_get_temp_dir(), 'pgcs'))) {
		return null;
	}

	$source = str_replace("(PHP_SAPI !== 'cli')", 'true', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_saved.php'));

	file_put_contents($file, '<?php' . "\n"
		. 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("ECOMMERCE", true); define("SOFTWARE_DIRECTORY", "pinegrap"); define("PATH", "/shop/"); define("ENCRYPTION_KEY", ' . var_export(($key === null) ? (defined('ENCRYPTION_KEY') ? ENCRYPTION_KEY : '') : $key, true) . ');' . "\n"
		. 'define("USER_LOGGED_IN", ' . var_export($user_id > 0, true) . '); define("USER_ID", ' . (int) $user_id . ');' . "\n"
		. '$GLOBALS["rows"] = ' . var_export($rows, true) . '; $_SESSION = ' . var_export($session, true) . ';' . "\n"
		. '$_COOKIE = ' . var_export($cookie === '' ? array() : array('pg_cart' => $cookie), true) . ';' . "\n"
		. <<<'PHP'
$GLOBALS['asked'] = array(); $GLOBALS['opened'] = array();
function pg_preview_as_may_write() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_order_item_active_sql($table = '') { return ' AND (saved_for_later = 0)'; }
function db_q($sql, array $params = array()) {
	$kind = (strpos($sql, 'reference_code = ?') !== false) ? 'code' : (preg_match('/WHERE\s+id = \?/', $sql) ? 'cookie' : ((strpos($sql, 'user_id = ?') !== false) ? 'account' : 'cart'));
	$GLOBALS['asked'][] = array($kind, preg_replace('/\s+/', ' ', $sql), $params);
	return array($GLOBALS['rows'][$kind] ?? null);
}
function mysqli_fetch_row_of($result) { return $result[0]; }
function pg_cart_link_open($id) { $GLOBALS['opened'][] = $id; $_SESSION['ecommerce']['order_id'] = $id; return true; }
function pg_order_under_payment_door($id) { return $GLOBALS['rows']['door'] ?? 'free'; }
function pg_order_under_payment_tell($form) {}
function pg_payment_order_unlock($id) {}
function pg_cart_link_record_visit($id) { $GLOBALS['visits'][] = $id; }
function pg_ship_to_after_line_left($id) { $GLOBALS['shipping'][] = $id; }
function pg_market_cart_sync() { $GLOBALS['priced'][] = 'market'; }
function pg_cart_follow_sign_in() { $GLOBALS['priced'][] = $_SESSION['ecommerce']['signed_in_order_id'] ?? 0; }
function db_values($sql) { return array('31', '32'); }
function pg_stock_hold_release_left($id) {}
PHP
		. "\n" . str_replace('mysqli_fetch_assoc(', 'mysqli_fetch_row_of(', substr($source, 5)) . "\n"
		. $code . "\n"
		. 'echo json_encode(array("opened" => $GLOBALS["opened"], "session" => $_SESSION, "priced" => $GLOBALS["priced"] ?? array(), "shipping" => $GLOBALS["shipping"] ?? array(), "visits" => $GLOBALS["visits"] ?? array(), "asked" => $GLOBALS["asked"], "cookie" => $_COOKIE["pg_cart"] ?? null, "order" => $_SESSION["ecommerce"]["order_id"] ?? null));');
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
	pg_assert_same(5, $run['order'], 'the account\'s cart on another device');
	pg_assert_same(array(7, 0), array_slice($run['asked'][0][2] ?? array(), 0, 2));
	pg_assert_contains('(last_modified_timestamp >= ?)', $run['asked'][0][1] ?? '');
	pg_assert_true(abs(($run['asked'][0][2][2] ?? 0) - (time() - PG_CART_SAVED_LIFETIME)) < 60, '30 days since the last change');
	pg_assert_contains('ORDER BY last_modified_timestamp DESC, id DESC', $run['asked'][0][1] ?? '');

	$run = cart_saved_test_run(array(), 0, array(), '', 'pg_cart_saved_open();');
	pg_assert_same(array(array(), array()), array($run['opened'], $run['asked']), 'a visitor or robot without the cookie');
}

// An account's cart named by the cookie: a guest's session never gets it,
// another account goes on with its own, and its own account gets it whole.
function test_cart_saved_open_waits_for_the_account()
{
	$order = cart_saved_test_order();
	$cookie = pg_cart_saved_value($order);
	$run = cart_saved_test_run(array('cookie' => $order), 0, array(), $cookie, 'pg_cart_saved_open();');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(), null, $cookie), array($run['opened'], $run['order'], $run['cookie']), 'a guest');
	pg_assert_same(array('cookie'), array_column($run['asked'], 0), 'nothing is written');

	$own = cart_saved_test_order(array('id' => '8', 'user_id' => '9', 'reference_code' => 'ZZ12CD34EF'));
	$run = cart_saved_test_run(array('cookie' => $order, 'account' => $own), 9, array(), $cookie, 'pg_cart_saved_open();');
	pg_assert_same(array(array(), 8), array($run['opened'], $run['order']), 'another account');

	$run = cart_saved_test_run(array('cookie' => $order), 7, array('ecommerce' => array('cart_held' => 5)), $cookie, 'pg_cart_saved_open();');
	pg_assert_same(array(array(), 5), array($run['opened'], $run['order']), 'its own account, without the link\'s reset');
	pg_assert_same(array('market', 5), $run['priced'], 'prices, shipping and offers, before a page shows a total');
	pg_assert_same(false, isset($run['session']['ecommerce']['cart_held']));
	pg_assert_same(array(array(31, 32), array(5)), array($run['shipping'], $run['visits']));
}

// A cart under a payment stays closed and the browser keeps it; the visit that
// started the payment gets it as it is.
function test_cart_saved_open_leaves_a_cart_under_payment()
{
	$order = cart_saved_test_order();
	$cookie = pg_cart_saved_value($order);

	foreach (array('open' => null, 'taken' => null, 'own' => 5) as $door => $opened) {
		$run = cart_saved_test_run(array('cookie' => $order, 'door' => $door), 7, array(), $cookie, 'pg_cart_saved_open();');

		if ($run === null) {
			return;
		}

		pg_assert_same(array($opened, $cookie), array($run['order'], $run['cookie']), $door);
		pg_assert_same(array(array(), array(), array()), array($run['priced'], $run['shipping'], $run['visits']), $door . ': nothing is written');
	}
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

// A change is noted by the scripts that fill a cart and by a removal.
function test_cart_saved_after_write_notes_the_change()
{
	foreach (array('/pinegrap/cart_action.php' => 1, '/pinegrap/remove_item_from_cart.php' => 1, '/pinegrap/express_order.php' => 0) as $script => $times) {
		$run = cart_saved_test_run(array(), 0, array('ecommerce' => array('order_id' => 44)), '', '$_SERVER["SCRIPT_NAME"] = ' . var_export($script, true) . '; pg_cart_saved_after_write();');

		if ($run === null) {
			return;
		}

		pg_assert_same($times, substr_count(json_encode($run['asked']), 'SET last_modified_timestamp'), $script);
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
	$start = strpos($ecommerce, 'function initialize_order(');
	pg_assert_true(strpos($ecommerce, 'pg_cart_saved_before_write();', $start) < strpos($ecommerce, 'INSERT INTO orders', $start), 'before an order is written');
}
