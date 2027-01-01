<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for POST /orders (includes/api/resources/orders_create.php): the
 * route row, how the lines are read (pg_local_order_items_input()), the split
 * payment's parts, the answer, and that the handler checks everything before
 * it writes and writes only through the counter sale's own functions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');

function api_orders_create_test_route()
{
	foreach (api_schema() as $route) {
		if ($route['id'] === 'orders.create') {
			return $route;
		}
	}

	return null;
}

function test_api_orders_create_route()
{
	$route = api_orders_create_test_route();

	pg_assert_true(is_array($route), 'declared');
	pg_assert_same('POST', $route['method']);
	pg_assert_same('/orders', $route['path']);
	pg_assert_same('orders:write', $route['scope']);
	pg_assert_true(!empty($route['dry_run']), 'rehearsable');
	pg_assert_same(201, $route['status']);
	pg_assert_same('LocalSale', $route['returns']);

	$names = array_column($route['params'], 'name');
	pg_assert_same(array('items', 'contact_id', 'account_id', 'separate_account', 'tax_exempt', 'payment_method', 'till_id', 'received', 'payment_parts'), $names);

	$methods = null;
	foreach ($route['params'] as $param) {
		if ($param['name'] === 'payment_method') {
			$methods = $param['values'];
		}
	}
	pg_assert_same(api_local_sale_methods(), $methods, 'the route takes the methods the counter offers');
	pg_assert_same(array_keys(local_sale_methods()), api_local_sale_methods(), 'the counter offers them');
}

function test_api_orders_create_items_input()
{
	$read = pg_local_order_items_input(array(
		array('product_id' => 7, 'quantity' => 2),
		array('product_id' => '9', 'quantity' => '1'),
		array('product_id' => 7, 'quantity' => 3),
	));

	pg_assert_same('', $read['error']);
	pg_assert_same(array(7 => 5, 9 => 1), $read['items'], 'one line per product, quantities added');
}

function test_api_orders_create_items_refused()
{
	$shape = array(
		null,
		array(),
		'7',
		array(array('product_id' => 7)),
		array(array('quantity' => 1)),
		array(array('product_id' => 0, 'quantity' => 1)),
		array(array('product_id' => 7, 'quantity' => 1.5)),
		array(array('product_id' => 7, 'quantity' => '2.0')),
		array(array('product_id' => 7, 'quantity' => true)),
		array(5),
	);

	foreach ($shape as $raw) {
		pg_assert_same('shape', pg_local_order_items_input($raw)['error'], var_export($raw, true));
	}

	pg_assert_same('quantity', pg_local_order_items_input(array(array('product_id' => 7, 'quantity' => 0)))['error'], 'zero');
	pg_assert_same('quantity', pg_local_order_items_input(array(array('product_id' => 7, 'quantity' => -1)))['error'], 'minus');
	pg_assert_same('quantity', pg_local_order_items_input(array(array('product_id' => 7, 'quantity' => 10000)))['error'], 'over 9999');

	$merged = pg_local_order_items_input(array(array('product_id' => 7, 'quantity' => 9000), array('product_id' => 8, 'quantity' => 1), array('product_id' => 7, 'quantity' => 1000)));
	pg_assert_same('quantity', $merged['error'], 'a line of one product past 9999');
	pg_assert_same(2, $merged['index'], 'the item that took it past');
}

function test_api_orders_create_parts()
{
	pg_assert_same(
		array(
			'parts' => array(
				array('method' => 'cash', 'till' => 3, 'amount' => 500),
				array('method' => 'card', 'till' => 4, 'amount' => 700),
			),
			'bad' => 0,
		),
		api_local_sale_parts(array(
			array('method' => 'cash', 'till_id' => 3, 'amount' => 500),
			array('method' => 'card', 'till_id' => 4, 'amount' => '700'),
		)),
		'read as the counter reads its split; a form body sends the amount as digits'
	);
	pg_assert_same(array('parts' => array(), 'bad' => 0), api_local_sale_parts(null));
	pg_assert_same(1, api_local_sale_parts(array(array('method' => 'cash', 'till_id' => '3-cash', 'amount' => 500)))['bad'], 'a till is an id: "3-cash" is no till 3');
	pg_assert_same(
		array('method' => 'card', 'till' => 4, 'amount' => 0),
		api_local_sale_parts(array(
			array('method' => 'cash', 'till_id' => 3, 'amount' => 500),
			array('method' => 'card', 'till_id' => 4, 'amount' => 0),
		))['parts'][1],
		'a part of 0 stays the counter\'s empty part'
	);
}

// A part the counter would skip as empty is refused when it was sent with an
// amount that is not a whole number of minor units: skipped, the money it
// stood for would be recorded as owed on the account.
function test_api_orders_create_parts_refuse_malformed()
{
	$cases = array(
		'a decimal amount'      => array('method' => 'card', 'till_id' => 4, 'amount' => 12.5),
		'a decimal string'      => array('method' => 'card', 'till_id' => 4, 'amount' => '12.50'),
		'a negative amount'     => array('method' => 'card', 'till_id' => 4, 'amount' => -200),
		'no amount'             => array('method' => 'card', 'till_id' => 4),
		'a list as the amount'  => array('method' => 'card', 'till_id' => 4, 'amount' => array(200)),
		'not an object at all'  => 'junk',
	);

	foreach ($cases as $label => $part) {
		$read = api_local_sale_parts(array(
			array('method' => 'cash', 'till_id' => 3, 'amount' => 500),
			$part,
		));

		pg_assert_same(2, $read['bad'], $label . ' names the second item');
	}
}

function test_api_orders_create_present()
{
	$result = array(
		'total' => 1200,
		'method' => 'card',
		'invoice' => array('id' => 5, 'number' => 'A-5', 'type' => 'e-Arşiv'),
		'receipt' => array('id' => 9, 'till' => 'Kasa'),
		'receipts' => array(),
		'warnings' => array(3 => 'later'),
	);

	$out = api_local_sale_present($result, array('id' => 1));

	pg_assert_same(array('order', 'cash_to_take', 'invoice', 'receipts', 'account', 'existing_account', 'warnings'), array_keys($out));
	pg_assert_same(array_keys(api_local_sale_schema()), array_keys($out), 'the schema names what is answered');
	pg_assert_same(array('id' => 5, 'number' => 'A-5'), $out['invoice']);
	pg_assert_same(array(array('id' => 9, 'till' => 'Kasa', 'method' => 'card', 'amount' => 1200, 'cash_rounding' => 0)), $out['receipts']);
	pg_assert_same(null, $out['cash_to_take'], 'nothing is asked in cash of a card');
	pg_assert_same(array('later'), $out['warnings']);

	$split = api_local_sale_present(array('total' => 1200, 'method' => 'split', 'invoice' => null, 'receipt' => null, 'receipts' => array(array('id' => 1, 'till' => 'Kasa', 'method' => 'cash', 'amount' => 700)), 'warnings' => array()), null);
	pg_assert_same(null, $split['invoice']);
	pg_assert_same(700, $split['receipts'][0]['amount']);

	$cash = api_local_sale_present(array('cash' => 1195, 'method' => 'cash', 'total' => 1199) + $result, null);
	pg_assert_same(1195, $cash['cash_to_take']);
	pg_assert_same(1195, $cash['receipts'][0]['amount'], 'the receipt is what the till holds');
	pg_assert_same(4, $cash['receipts'][0]['cash_rounding']);
}

// Every check runs before the first write, a refused completion leaves no
// basket, and the sale is the counter's own completion.
function test_api_orders_create_handler_order()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');

	$check = strpos($code, '$checked = pg_local_order_check($user, 0, $lines, $input);');
	$stop = strpos($code, "api_dry_run_stop('created', 'order'");
	$open = strpos($code, '$order_id = pg_local_order_open(');
	$complete = strpos($code, '$done = pg_local_order_complete($user, $order_id, $customer, $input);');
	$discard = strpos($code, 'pg_local_order_discard($order_id);');

	pg_assert_true(($check !== false) && ($stop !== false) && ($check < $stop), 'checked, then the rehearsal stops');
	pg_assert_true(($open !== false) && ($stop < $open), 'nothing written above the stop');
	pg_assert_true(($complete !== false) && ($open < $complete), 'opened, then completed');
	pg_assert_true(($discard !== false) && ($complete < $discard), 'a refused completion is discarded');
	pg_assert_same(0, substr_count($code, "pg_announce('order.created'"), 'order.created comes from the completion, once');
	pg_assert_same(0, substr_count($code, 'INSERT INTO'), 'no write of its own');
}

// A refusal names the product of the line at fault. The completion reads the
// written lines, whose ids are order_items rows, not the 1..n the handler
// gave its rows before the write: each stage passes its own line map.
function test_api_orders_create_refusal_names_product()
{
	$rows = array(
		array('id' => 1, 'product_id' => 41),
		array('id' => 2, 'product_id' => 57),
	);

	pg_assert_same(array(1 => 41, 2 => 57), api_local_sale_line_products($rows));

	// Before the write: line 2 of the handler's rows.
	$early = api_local_sale_refusal(array('line_errors' => array(2 => 'Only 1 in stock.'), 'field' => '', 'code' => '', 'message' => 'x'), api_local_sale_line_products($rows), 'cash');
	pg_assert_same(422, $early['status']);
	pg_assert_same('items', $early['field']);
	pg_assert_true(strpos($early['message'], '57') !== false, 'the product, not the line');

	// At the completion: order_items row 9001 holds product 57.
	$written = array(
		array('id' => 9000, 'product_id' => 41),
		array('id' => 9001, 'product_id' => 57),
	);
	$late = api_local_sale_refusal(array('line_errors' => array(9001 => 'Only 1 in stock.'), 'field' => '', 'code' => '', 'message' => 'x'), api_local_sale_line_products($written), 'cash');
	pg_assert_true(strpos($late['message'], '57') !== false, 'the product of the written line');
	pg_assert_true(strpos($late['message'], '9001') === false, 'never the order_items row id');
}

// The order number not taken (the table lock refused) is the server's
// moment, not a fault in the lines: 503 to try again, not 422 on items.
function test_api_orders_create_number_refusal_is_503()
{
	$till = array('line_errors' => array(), 'field' => 'pay_till', 'code' => '', 'message' => 'x');
	pg_assert_same('till_id', api_local_sale_refusal($till, array(), 'cash')['field'], 'a till in another currency');
	pg_assert_same('payment_parts', api_local_sale_refusal($till, array(), 'split')['field'], 'the till of a part');

	$out = api_local_sale_refusal(array('line_errors' => array(), 'field' => '', 'code' => 'busy', 'message' => 'Another sale is being completed. Try again.'), array(), 'cash');
	pg_assert_same(503, $out['status'], 'another sale still running: try again');

	$out = api_local_sale_refusal(array('line_errors' => array(), 'field' => '', 'code' => 'order_number', 'message' => 'The order number could not be taken. Try again.'), array(), 'cash');
	pg_assert_same(503, $out['status']);
	pg_assert_same('service_unavailable', $out['code']);
	pg_assert_same(null, $out['field']);

	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
	pg_assert_true(strpos($code, "lang('The order number could not be taken. Try again.'), array('code' => 'order_number')") !== false, 'the completion names the refusal');

	$split = api_local_sale_refusal(array('line_errors' => array(), 'field' => '', 'code' => '', 'message' => 'Enter the amount of at least one part.'), array(), 'split');
	pg_assert_same(422, $split['status']);
	pg_assert_same('payment_parts', $split['field']);

	$cash = api_local_sale_refusal(array('line_errors' => array(), 'field' => 'received', 'code' => '', 'message' => 'short'), array(), 'cash');
	pg_assert_same('received', $cash['field']);
}

// The price POST /orders writes for product 7, listed at 100.00.
function api_orders_create_test_price($terms, $with = array())
{
	$rows = api_local_sale_priced_rows(
		array($with + array('id' => 1, 'product_id' => 7, 'quantity' => 2, 'price' => 10000, 'selection_type' => 'checkbox', 'gift_card' => 0)),
		array(7 => $terms)
	);

	return $rows[0]['price'];
}

function test_api_orders_create_agreed_price()
{
	pg_assert_same(8000, api_orders_create_test_price(array('price' => 8000, 'discount_rate' => 0)), 'the account\'s own price');
	pg_assert_same(9000, api_orders_create_test_price(array('price' => 0, 'discount_rate' => 10)), 'the product\'s discount');
	pg_assert_same(10000, api_orders_create_test_price(array('price' => 12000, 'discount_rate' => 0)), 'dearer than the list price: not applied');
	pg_assert_same(10000, api_orders_create_test_price(null), 'nothing agreed');
	pg_assert_same(10000, api_orders_create_test_price(array('price' => 8000, 'discount_rate' => 0), array('selection_type' => 'donation')), 'a donation keeps its amount');
	pg_assert_same(10000, api_orders_create_test_price(array('price' => 8000, 'discount_rate' => 0), array('gift_card' => 1)), 'a gift card keeps its face value');

	$rows = api_local_sale_priced_rows(array(array('id' => 1, 'product_id' => 9, 'quantity' => 1, 'price' => 10000)), array());
	pg_assert_same(10000, $rows[0]['price'], 'no account: no terms at all');
}

// Without a customer, and with the ERP off, no account sets the prices.
function test_api_orders_create_price_account()
{
	pg_assert_same(0, api_local_sale_price_account(null), 'a walk-in sale');
	pg_assert_same(0, api_local_sale_price_account(array('contact_id' => 3, 'account_id' => 0)), 'a contact without an account');

	if (!local_sale_erp_on()) {
		pg_assert_same(0, api_local_sale_price_account(array('contact_id' => 0, 'account_id' => 5)), 'the ERP is off');
	}

	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');

	pg_assert_contains('local_sale_account_buys(', $code, 'the counter\'s own rule for the account');
	pg_assert_false(strpos($code, 'ERP_STOREFRONT_ACCOUNT_PRICES'), 'the store\'s own setting is not asked');
	pg_assert_true(strpos($code, '$rows = api_local_sale_priced_rows(') < strpos($code, '$lines = pg_local_order_lines($rows, '), 'priced before the totals and the rehearsal');
}

// Several pieces of a membership or a timed access add up for the sale's one
// customer. The till says it on the cart line; a program reads it in warnings,
// the rehearsal's too, with what nobody would be given.
function test_api_orders_create_says_what_the_access_gives()
{
	$line = array('product_id' => 5, 'name' => 'M1', 'short_description' => 'Yearly fee', 'quantity' => 20, 'membership_renewal' => 365, 'grant_private_access' => 0, 'private_folder' => 0, 'private_days' => 0);
	$folder = array('product_id' => 6, 'name' => 'F1', 'short_description' => '', 'quantity' => 3, 'membership_renewal' => 0, 'grant_private_access' => 1, 'private_folder' => 9, 'private_days' => 30);
	$fees = 'Yearly fee: ' . lang(array('string' => '{var:1} × {var:2} days of membership, all for this one customer', 'vars' => array('20', '365')));
	$days = 'F1: ' . lang(array('string' => '{var:1} × {var:2} days of access, all for this one customer', 'vars' => array('3', '30')));

	pg_assert_same(array($fees, $days), api_local_sale_adds_up(7, 8, array($line, $folder)), 'a customer with an account');
	pg_assert_same(array($fees), api_local_sale_adds_up(7, 0, array($line, $folder)), 'without an account the folder goes to nobody, which is said apart');
	pg_assert_same(array(), api_local_sale_adds_up(0, 0, array($line, $folder)), 'a walk-in sale');
	pg_assert_same(array(), api_local_sale_adds_up(7, 8, array(array('quantity' => 1) + $line)), 'one piece');

	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');
	pg_assert_contains("'warnings' => array_merge(pg_local_order_rights_warnings(", $code, 'the rehearsal says what nobody would be given');
	pg_assert_contains('$result[\'warnings\'] = array_merge($result[\'warnings\'], $adds_up);', $code, 'the sale says it too');
}
