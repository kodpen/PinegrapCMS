<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cart over the storefront API: a cart token opens one cart and nothing
 * else, whose cart a call opens, who the shop's own code takes for the buyer,
 * and the answers as they are documented.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/idempotency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_cart_shipping.php');

function _storefront_cart_routes()
{
	$routes = array();

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'storefront.cart.') === 0) {
			$routes[substr($route['id'], 16)] = $route;
		}
	}

	return $routes;
}

function _storefront_cart_run()
{
	static $answers = null;

	if ($answers === null) {
		$answers = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_cart_run.php')), true);
	}

	pg_assert_true(is_array($answers), 'the helper answered');

	return $answers;
}

function test_storefront_cart_token_opens_one_cart_of_one_application()
{
	$order = array('id' => '12', 'reference_code' => 'AB12CD34EF', 'user_id' => '0', 'status' => 'incomplete', 'order_number' => '0', 'type' => 'online');
	$token = api_storefront_cart_token(12, 'AB12CD34EF', 1000, 7, 'key');
	$state = function ($token, $order, $app_id = 7, $now = 1000, $key = 'key') {
		return api_storefront_cart_token_state($token, $order, $app_id, $now, $key);
	};

	pg_assert_same('ok', $state($token, $order));
	pg_assert_same('invalid', $state($token, $order, 8), 'another application');
	pg_assert_same('invalid', $state($token, $order, 7, 1000, 'other'), 'another key');
	pg_assert_same('invalid', $state($token, $order, 7, 1000, ''), 'no key of the site\'s own');
	pg_assert_same('invalid', $state(api_storefront_cart_token(12, 'AB12CD34EF', 1000, 7, ''), $order, 7, 1000, ''), 'signed without a key');
	pg_assert_same('invalid', $state($token, null), 'no such order');
	pg_assert_same('invalid', $state($token, array('id' => '13') + $order), 'another order with the same code');
	pg_assert_same('invalid', $state($token, array('reference_code' => 'NEW') + $order), 'the code changed');
	pg_assert_same('invalid', $state(api_storefront_cart_token(12, '', 1000, 7, 'key'), array('reference_code' => '') + $order), 'an order without a code');
	pg_assert_same('invalid', $state($token, array('user_id' => '3') + $order), 'an account\'s cart, the code unchanged');

	foreach (array('', 'ct1.12.1000.', substr($token, 0, -1), $token . "\n", str_replace('ct1.', 'cu1.', $token), str_replace('.1000.', '.1001.', $token), str_replace('ct1.12.', 'ct1.012.', $token), array($token)) as $other) {
		pg_assert_same('invalid', $state($other, $order), json_encode($other));
	}

	pg_assert_same('ok', $state($token, $order, 7, 1000 + 30 * 86400));
	pg_assert_same('expired', $state($token, $order, 7, 1001 + 30 * 86400));

	// Placed, cancelled and a sale of the counter are told from a token that
	// is not right, to who holds the right one alone.
	foreach (array(array('status' => 'complete', 'order_number' => '5'), array('status' => 'cancelled'), array('order_number' => '5'), array('type' => 'local')) as $change) {
		pg_assert_same('closed', $state($token, $change + $order, 7, 9000 + 30 * 86400), json_encode($change));
		pg_assert_same('invalid', $state($token, $change + $order, 8), 'and not told to another application');
	}
}

function test_storefront_cart_opens_for_its_guest_or_its_customer()
{
	$got = _storefront_cart_run();

	pg_assert_same(1, $got['guest']);
	pg_assert_same('401 cart_token_required', $got['none']);

	foreach (array('other_order', 'no_order', 'other_app', 'wrong_code', 'account_cart_by_token') as $guess) {
		pg_assert_same('401 cart_token_invalid', $got[$guess], $guess);
	}

	pg_assert_same(4, $got['customer'], 'the customer\'s newest cart, as on the website');
	pg_assert_same('404 not_found', $got['customer_none']);
	pg_assert_same(0, $got['customer_first_line'], 'a first line may start one');
	pg_assert_same(6, $got['customer_empty'], 'one that waits for its first product is found again');
}

function test_storefront_cart_of_a_guest_becomes_the_customers()
{
	$got = _storefront_cart_run();

	pg_assert_same(array(1, array(0, 0, 'AAA')), $got['rehearsed'], 'a rehearsal moves nothing');
	pg_assert_same(array(1, array(2, 20, 'NEW1')), $got['read_with_dry_run'], 'a read rehearses nothing: it joins as without the header');
	pg_assert_same(array(2, 20, 'NEW2'), $got['joined'][1], 'the owner, and a new code');
	pg_assert_same('401 cart_token_invalid', $got['joined'][2], 'the guest\'s token ends');
	pg_assert_same('401 cart_token_invalid', $got['joined'][3], 'for another customer too');
	pg_assert_same(1, $got['joined'][4], 'the customer\'s token opens it');
	pg_assert_same(array(0, 0, 'BBB'), $got['empty_gives_way'][1], 'a cart without a product takes no customer from their own');
	pg_assert_same(array(2, 3), $got['empty_joins_who_has_none']);
}

function test_storefront_cart_is_closed_once_ordered_and_while_it_is_paid()
{
	$got = _storefront_cart_run();

	pg_assert_same('410 cart_closed 8123', $got['ordered'], 'the order\'s number');
	pg_assert_same('401 cart_token_invalid', $got['ordered_guess']);
	pg_assert_same('410 cart_closed', $got['cancelled']);
	pg_assert_same('410 cart_closed', $got['counter']);
	pg_assert_same(array('409 cart_being_paid', '409 cart_being_paid', 0), $got['being_paid'], 'and the customer is not written');
	pg_assert_same(array('own unanswered-sage-1 now', 'other unanswered-sage-1 now'), $got['paid_said'], 'the website\'s own sentence, a customer\'s for the customer alone');
	pg_assert_same('409 cart_being_paid', $got['found_paid'], 'a payment found taken completes no order from here');
	pg_assert_same('409 cart_busy', $got['busy']);
	pg_assert_same('410 cart_closed 8124', $got['ordered_meanwhile'], 'read again after the wait');
	pg_assert_same('401 cart_token_invalid', $got['joined_meanwhile']);
}

function test_storefront_cart_changes_are_limited()
{
	$got = _storefront_cart_run();

	pg_assert_same(array(120, '429 rate_limited'), $got['limit']);
	pg_assert_same(0, $got['rehearsal_counted']);
}

// The buyer the shop's code reads: the shopper for the call alone, and a
// customer whatever role the account has.
function test_storefront_cart_runs_as_its_shopper_and_puts_all_back()
{
	$had = $_SESSION ?? null;
	$_SESSION = array('ecommerce' => array('order_id' => 5, 'currency_id' => 2));
	$before = pg_buyer();
	$shopper = array('kind' => 'customer', 'user_id' => 9, 'contact_id' => 0, 'order_id' => 31, 'market_id' => 0);

	$seen = pg_storefront_with_cart($shopper, function () {
		return array($_SESSION['ecommerce'], pg_buyer(), pg_session_view_person(), pg_market_cart_place());
	});

	pg_assert_same(array('order_id' => 31), $seen[0], 'nothing of the session\'s own cart');
	pg_assert_same(array(true, 9), array($seen[1]['signed_in'], $seen[1]['id']));
	pg_assert_same(array(9, 3), array($seen[2]['id'], $seen[2]['role']), 'a member of staff shops as a customer');
	pg_assert_same(0, $seen[3]['market_id'], 'the cart\'s market, not the one the calling server is in');
	pg_assert_same(array('order_id' => 5, 'currency_id' => 2), $_SESSION['ecommerce']);
	pg_assert_same($before, pg_buyer());

	try {
		pg_storefront_with_cart(array('user_id' => 0, 'order_id' => 0) + $shopper, function () { throw new RuntimeException(json_encode(array($_SESSION['ecommerce'], pg_buyer()['signed_in']))); });
		pg_assert_true(false, 'thrown on');
	} catch (RuntimeException $e) {
		pg_assert_same('[[],false]', $e->getMessage(), 'a guest is nobody');
	}

	pg_assert_same(array('order_id' => 5, 'currency_id' => 2), $_SESSION['ecommerce'], 'after an answer that ends the handler too');
	pg_assert_same($before, pg_buyer());

	$_SESSION = $had ?? array();
}

// The cart page writes the day of a pre-order beside its line; a call's answer
// says it as a message that stands in no order's way.
function test_storefront_cart_says_which_line_is_a_pre_order()
{
	$told = api_storefront_cart_preorder_messages(array(
		array('id' => '7', 'name' => 'Chair & Co', 'preorder_label' => 'Pre-order, ships from 1/30/2027'),
		array('id' => '8', 'name' => 'Pen', 'preorder_label' => ''),
	));

	pg_assert_same(array(array('type' => 'info', 'code' => 'preorder', 'message' => 'Chair & Co: Pre-order, ships from 1/30/2027', 'path' => 'lines.7')), $told);
	pg_assert_same(array(), api_storefront_cart_preorder_messages(array()));

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/storefront_cart.php');
	pg_assert_same(2, substr_count($source, 'api_storefront_cart_preorder_messages('), 'asked where the cart is brought up to date');
}

// The website's cart says that twenty memberships in one line are one
// account's twenty years; an app shows what the answer tells it.
function test_storefront_cart_says_whose_several_pieces_of_access_are()
{
	$line = array('id' => '7', 'name' => 'M20', 'short_description' => 'One Year & More', 'quantity' => '20', 'membership_renewal' => '365',
		'grant_private_access' => '0', 'private_folder' => '0', 'private_days' => '0');

	pg_assert_same(array(array('type' => 'info', 'code' => 'access_adds_up', 'message' => lang(array('string' => '{var:1}: {var:2} × {var:3} days of membership for one account', 'vars' => array('One Year & More', '20', '365'))), 'path' => 'lines.7')),
		api_storefront_cart_access_messages(array($line)));
	pg_assert_same(array(), api_storefront_cart_access_messages(array(array('quantity' => '1') + $line)), 'one piece says nothing');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/storefront_cart.php');
	pg_assert_contains('api_storefront_cart_access_messages(pg_order_access_quantity_lines($order_id))', $source, 'asked where the cart is brought up to date');
}

// The rules of one customer ask pg_buyer(): one that read the constants
// would price an API cart as the visitor's, who is nobody there.
function test_storefront_cart_rules_ask_who_is_buying()
{
	foreach (array(
		'ecommerce.php' => array('pg_offer_current_customer_orders_sql', 'pg_offer_customer_conditions_met', 'initialize_order', 'pg_erp_member_account'),
		'customer_quantity_limit.php' => array('pg_customer_quantity_may_tell', 'pg_customer_quantity_check_order'),
		'cart_product_changes.php' => array('pg_cart_priced_as'),
		'cart_ended_notices.php' => array('pg_cart_list_prices_look'),
	) as $file => $functions) {
		$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file));

		foreach ($functions as $function) {
			pg_assert_true(preg_match('/^function ' . $function . '\(.*?^}/ms', $source, $found) === 1, $function);
			pg_assert_contains('pg_buyer()', $found[0], $function);
			pg_assert_false(preg_match('/\bUSER_(ID|CONTACT_ID|LOGGED_IN)\b/', $found[0]) === 1, $function . ' reads no constant');
		}
	}
}

function test_storefront_cart_routes_say_what_they_take()
{
	$routes = _storefront_cart_routes();

	pg_assert_same(array('create', 'get', 'lines.add', 'lines.update', 'lines.delete_post', 'coupon', 'coupon.delete_post', 'shipping_methods', 'shipping'), array_keys($routes));

	foreach ($routes as $key => $route) {
		pg_assert_same(array(true, false), array($route['cart_token'], $route['mcp']), $key);
		pg_assert_same(($key === 'shipping_methods') ? 'storefront:read' : 'storefront:cart', $route['scope'], $key);
		pg_assert_same(($route['method'] === 'POST') && ($key !== 'create'), !empty($route['dry_run']), $key . ' rehearses a change');
		pg_assert_true(function_exists($route['handler']), $route['handler']);
		pg_assert_same(array(), array_values(array_intersect(array('user_id', 'customer_id', 'contact_id', 'order_id', 'cart_id', 'price'), array_column($route['params'], 'name'))), $key . ' names no person, cart or price');
	}

	pg_assert_same(array('cart_token'), $routes['create']['idempotency_redact'], 'the token is kept in no record');
	pg_assert_true(function_exists($routes['create']['idempotency_restore']));
}

function test_storefront_headers_are_documented_on_reads_too()
{
	$required = function ($route) { return array_column(api_openapi_shopper_headers($route), 'required', 'name'); };

	pg_assert_same(array('Pinegrap-Cart-Token' => false, 'Pinegrap-Customer-Token' => false), $required(array('method' => 'GET', 'cart_token' => true)));
	pg_assert_same(array('Pinegrap-Customer-Token' => true), $required(array('method' => 'GET', 'customer_token' => true)), 'a read of a customer\'s own data');
	pg_assert_same(array(), $required(array('method' => 'GET')));

	// Asked for every verb: before, only a write's headers were listed.
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/openapi.php'));
	pg_assert_contains("\n\t\tforeach (api_openapi_shopper_headers(\$route) as \$header) {", $source);
}

function test_storefront_cart_answer_has_the_documented_keys()
{
	$schema = api_storefront_cart_schema();
	$line = api_storefront_cart_line_present(array('id' => '4', 'product_id' => '70', 'product_name' => 'CHAIR', 'name' => 'Chair', 'quantity' => '3', 'price' => '29995',
		'added_by_offer' => '0', 'saved_for_later' => '1', 'ship_to_id' => '0', 'notes' => 'STAFF'), '7424', array(), 1);

	pg_assert_same(array_keys($schema['lines'][0]), array_keys($line));
	pg_assert_same(array(3, 29995, 89985, 7424, true, null), array($line['quantity'], $line['unit_price'], $line['total'], $line['tax'], $line['saved_for_later'], $line['recipient_id']));

	$row = array_fill_keys(array('ship_to_name', 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'zip_code', 'country', 'phone_number', 'method_name'), 'x')
		+ array('id' => '2', 'complete' => '0', 'shipping_method_id' => '6', 'arrival_date_id' => '0', 'arrival_date' => '0000-00-00', 'packages' => 'STAFF');
	$recipient = api_storefront_cart_recipient_present($row, 900);

	pg_assert_same(array_keys($schema['recipients'][0]), array_keys($recipient));
	pg_assert_same(array_keys($schema['recipients'][0]['address']), array_keys($recipient['address']));
	pg_assert_same(array(null, null, null), array($recipient['shipping_method_id'], $recipient['shipping_method_name'], $recipient['shipping']), 'an unfinished recipient has no method');

	$method = api_storefront_shipping_method_present(array('id' => '6', 'name' => 'Ground', 'description' => '5 &amp; <b>7</b> days', 'cost' => 290.35, 'original_cost' => 580.7, 'discounted' => true), 6);
	pg_assert_same(array_keys(api_storefront_shipping_method_schema()), array_keys($method));
	pg_assert_same(array(29035, 58070, '5 & 7 days', true), array($method['cost'], $method['original_cost'], $method['description'], $method['chosen']), 'a cent is not lost on the way');

	$message = api_storefront_cart_message('warning', 'price_changed', 'The price of <b>A&amp;B</b> has changed.', 'lines.4');
	pg_assert_same(array_keys($schema['messages'][0]), array_keys($message));
	pg_assert_same('The price of A&B has changed.', $message['message']);
}

function test_storefront_coupon_codes_are_limited()
{
	$got = _storefront_cart_run()['codes'];

	pg_assert_same(30, $got['rehearsed'], 'of 140, rehearsed');
	pg_assert_same(0, $got['right_after'], 'past the limit a right code gets the same answer');
	pg_assert_same(1, $got['other_application']);
	pg_assert_same(30, $got['many_carts'], 'a new cart begins no new count');
	pg_assert_same(array(29, 5), $got['right_inside'], 'inside the limit a right code works, and is not counted');
	pg_assert_same(600, $got['address_changed'], 'an address of its own each time: the application\'s ceiling');
	pg_assert_same(3000, $got['busier_application'], 'it grows with the calls the application may make');
}

function test_storefront_cart_gets_the_prices_of_its_owner_alone()
{
	pg_assert_same(array('guest_cart_guest' => 'refreshed', 'guest_cart_customer' => '500 server_error', 'own_cart' => 'refreshed', 'own_cart_guest' => '500 server_error', 'other_cart' => '500 server_error'), _storefront_cart_run()['refresh']);
}

// The cart page writes the schedule when it is shown or updated; without it
// the card is charged once and no subscription is made of the line.
function test_storefront_cart_writes_the_schedule_of_a_recurring_line()
{
	pg_assert_same(array(
		1 => 'Yearly 5 today',
		2 => 'Monthly 0 in 3 days',
		3 => ' 0 0000-00-00',
		4 => 'Weekly 0 in 3 days',
		5 => 'Quarterly 2 in 3 days',
		6 => ' 0 0000-00-00',
		7 => 'Yearly 5 today',
		8 => ' 0 0000-00-00',
		9 => 'Quarterly 2 2999-01-01',
	), _storefront_cart_run()['schedules'], 'the product\'s own, the shopper\'s kept, a passed start alone moved; not a line of no schedule, of another cart or saved for later');
	pg_assert_true(preg_match('/api_storefront_cart_schedules\(\$order_id\);\s+update_order_item_prices\(\);\s+apply_offers_to_cart\(\);/', file_get_contents(dirname(__DIR__) . '/pinegrap/includes/api/storefront_cart.php')) === 1, 'before the cart is priced');
}

function _storefront_key_run()
{
	static $answers = null;

	if ($answers === null) {
		$answers = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_key_run.php')), true);
	}

	pg_assert_true(is_array($answers), 'the helper answered');

	return $answers;
}

// An Idempotency-Key counts for one shopper: their session, their cart, or
// the address stated for the call that starts one.
function test_storefront_key_counts_for_one_shopper()
{
	$got = _storefront_key_run();

	pg_assert_same(str_repeat('a', 24), $got['customer']);
	pg_assert_same('cart:1', $got['guest']);
	pg_assert_same('', $got['nobody'], 'the handler asks for a token');
	pg_assert_same('', $got['other_route'], 'a route that reads no token: a refresh may still send the old one');
	pg_assert_same(array(str_repeat('a', 24), '401 customer_token_invalid'), $got['sign_out']);
	pg_assert_same('address:8.8.8.8', $got['stated']['one']);
	pg_assert_same('address:8.8.4.4', $got['stated']['other']);

	foreach (array('none', 'word', 'inner', 'two') as $address) {
		pg_assert_same('422 validation_failed Pinegrap-Shopper-Address', $got['stated'][$address], $address . ' is no public address');
	}
}

function test_storefront_key_is_asked_with_a_token_that_holds()
{
	$got = _storefront_key_run();

	foreach (array('start', 'line', 'address') as $route) {
		pg_assert_same('401 customer_token_invalid', $got['bad'][$route], $route);
		pg_assert_same('401 customer_token_expired', $got['over'][$route], $route);
		pg_assert_same('401 customer_token_invalid', $got['bad_beside_cart'][$route], $route . ', beside a cart token');
		pg_assert_same('401 customer_token_invalid', $got['ended'][$route], $route . ', the session ended');
	}

	$dead = array('joined' => '401 cart_token_invalid', 'ordered' => '410 cart_closed {"order_number":8123}', 'cancelled' => '410 cart_closed');

	foreach ($dead as $state => $answer) {
		pg_assert_same(array($answer, $answer, str_repeat('a', 24)), $got['dead'][$state], $state . ': the cart token alone, and beside its customer\'s');
	}
}

// Refused before the record is read.
function test_storefront_key_is_asked_before_the_replay()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');
	$asked = strpos($source, 'api_idempotency_scoped_key($app, api_idempotency_key())');

	pg_assert_true(($asked !== false) && ($asked < strpos($source, 'api_idempotency_replay((int)$app[\'id\'], $key, $hash);')));
	pg_assert_true(strpos($source, 'api_current_route($route);') < $asked, 'the route is known by then');

	$one = api_idempotency_scoped_key(array('id' => 7), 'k', 'cart:1');
	pg_assert_true(($one !== 'k') && ($one !== api_idempotency_scoped_key(array('id' => 7), 'k', 'cart:2')));
}

// The site puts one sentence under the other with tags; a message has none.
function test_storefront_plain_text_keeps_sentences_apart()
{
	pg_assert_same('Gone. Sorry, less.', api_storefront_plain('Gone.<br><br />Sorry, <strong>less</strong>.'));
	pg_assert_same('One. Two. Three', api_storefront_plain('<ul class="x"><li>One.</li>' . "\n" . '<li>Two.</li></ul><p>Three</p>'));
	pg_assert_same('A & B < 3, brand', api_storefront_plain(' A &amp; B &lt; 3, br<i>an</i>d '), 'a word is not cut');
}
