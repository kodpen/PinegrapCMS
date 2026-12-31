<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The signed-in shopper's own account over the storefront API: every route
 * takes the shopper from the customer token, an order of somebody else is
 * answered as one that does not exist, and nothing kept for the staff is in
 * an answer.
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

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_account.php');

function _storefront_account_routes()
{
	$ids = array('storefront.customer.me', 'storefront.customer.update', 'storefront.customer.orders', 'storefront.customer.order');

	return array_values(array_filter(api_schema(), function ($route) use ($ids) {
		return in_array($route['id'], $ids, true);
	}));
}

function test_storefront_account_routes_take_the_shopper_from_the_token()
{
	$routes = _storefront_account_routes();
	pg_assert_same(4, count($routes));

	foreach ($routes as $route) {
		pg_assert_same(true, $route['customer_token'], $route['id'] . ' needs the customer token');
		pg_assert_same(false, $route['mcp'], $route['id'] . ' is no MCP tool');
		pg_assert_same('storefront:customer', $route['scope'], $route['id']);

		$named = array_intersect(array('user_id', 'customer_id', 'contact_id', 'member_id', 'email'), array_column($route['params'], 'name'));
		pg_assert_same(array(), array_values($named), $route['id'] . ' takes no parameter naming a person');
	}
}

function test_storefront_account_update_rehearses_and_answers_patch()
{
	foreach (_storefront_account_routes() as $route) {
		if ($route['id'] === 'storefront.customer.update') {
			pg_assert_same(true, $route['dry_run']);
			pg_assert_same(array('PATCH'), $route['also_accepts']);
			pg_assert_same(array_keys(api_storefront_profile_fields()), array_column($route['params'], 'name'), 'every field has its column');
		}
	}
}

// An order as api_order_full() gives it and the handler completes it, with a
// mark in everything that is not the buyer's to read.
function _storefront_account_order()
{
	return array(
		'id' => 1, 'order_number' => '5001', 'status' => 'complete',
		'placed_at' => '2026-12-01T10:00:00Z', 'placed_at_unix' => 1,
		'modified_at' => 'STAFF', 'modified_at_unix' => 'STAFF',
		'customer' => array('contact_id' => 'STAFF', 'member_id' => 'STAFF', 'first_name' => 'Ayla', 'last_name' => 'T', 'email' => 'a@example.com', 'company' => '', 'phone' => ''),
		'billing_address' => array('line_1' => 'Hauptstr. 1', 'line_2' => '', 'city' => 'Berlin', 'state' => '', 'zip' => '10115', 'country' => 'DE'),
		'currency' => 'EUR',
		'totals' => array('subtotal' => 2000, 'discount' => 0, 'tax' => 380, 'shipping' => 500, 'surcharge' => 0, 'gift_card_discount' => 0, 'installment_charges' => 0, 'total' => 2880, 'commission' => 'STAFF', 'cost' => 'STAFF'),
		'tax_lines' => array(array('name' => 'GST', 'rate' => 5.0, 'amount' => 100), array('name' => 'QST', 'rate' => 9.975, 'amount' => 280)),
		'payment' => array('method' => 'STAFF', 'transaction_id' => 'STAFF', 'paid_with' => 'Visa', 'provider' => 'STAFF', 'paid_at' => null, 'awaiting_payment' => false, 'amount_due' => 0, 'to_record' => 'STAFF',
			'shown' => 'Credit/Debit Card', 'card' => '************1111'),
		'offer_code' => '', 'payment_installment' => 1, 'type' => 'STAFF', 'cancelled_at' => null, 'cancellation_reason' => '',
		'refund_status' => 'STAFF', 'refunded_amount' => 0, 'return_paid' => 'STAFF', 'tax_exempt' => 'STAFF', 'vat_id' => 'STAFF', 'vat_checked_at' => 'STAFF', 'vat_request_id' => 'STAFF',
		'notes' => 'STAFF', 'commission' => 'STAFF', 'anything_added_later' => 'STAFF', 'booking' => 'STAFF',
		'items' => array(array(
			'id' => 11, 'product_id' => 41, 'name' => 'CGB-076', 'catalogue_name' => 'STAFF', 'ship_to_id' => 21, 'quantity' => 2, 'price' => 1000, 'tax' => 380, 'tax_lines' => array(array('name' => 'GST', 'rate' => 5.0, 'amount' => 100), array('name' => 'QST', 'rate' => 9.975, 'amount' => 280)), 'shipping' => 'STAFF', 'cost' => 'STAFF', 'access_from' => null,
			'answers' => array(array('unit' => 1, 'field_id' => 'STAFF', 'name' => 'engraving', 'label' => null, 'value' => 'Hi', 'file' => null)),
			'components' => array(array('product_id' => 42, 'name' => 'STAFF', 'description' => 'Mug today', 'product_title' => 'Mug', 'quantity' => 1))
		), array(
			'id' => 12, 'product_id' => null, 'name' => 'GONE', 'catalogue_name' => 'STAFF', 'ship_to_id' => 22, 'quantity' => 1, 'price' => 0, 'tax' => 0, 'tax_lines' => array(), 'shipping' => 0, 'access_from' => null, 'answers' => array(), 'components' => array()
		)),
		'shipments' => array(
			_storefront_account_shipment(21, true),
			_storefront_account_shipment(22, false)
		),
		'reference_code' => 'AAAA', 'note' => 'Ring twice',
		'state' => array('text' => 'Complete', 'stage' => 'complete'),
		'withdrawal' => array('deadline' => '2026-12-20', 'estimated' => true, 'open' => true, 'text' => 'STAFF'),
		'return_options' => null, 'returns' => array()
	);
}

function _storefront_account_shipment($id, $complete)
{
	return array(
		'id' => $id, 'name' => $complete ? 'myself' : 'STAFF',
		'recipient' => array('salutation' => '', 'first_name' => 'Ayla', 'last_name' => 'T', 'company' => '', 'phone' => ''),
		'address' => array('line_1' => 'Hauptstr. 1', 'line_2' => '', 'district' => '', 'city' => 'Berlin', 'state' => '', 'zip' => '10115', 'country' => 'DE'),
		'method' => array('id' => 'STAFF', 'name' => 'Standard', 'code' => 'STAFF'),
		'shipping' => 500, 'requested_arrival' => 'STAFF', 'ship_date' => 'STAFF', 'delivery_date' => 'STAFF', 'complete' => $complete,
		'tracking_numbers' => array('STAFF'),
		'parcels' => array(array('number' => 'T1', 'carrier' => 'ups', 'carrier_name' => 'UPS', 'tracking_url' => 'https://example.com/T1', 'status' => 'in_transit', 'shipped_at' => null, 'delivered_at' => null, 'source' => 'STAFF')),
		'labels' => array('STAFF'), 'answers' => 'STAFF'
	);
}

function _storefront_account_presented()
{
	return api_storefront_order_present(_storefront_account_order(), array(11 => 'Platinum Gift Basket'),
		array(21 => array('estimated_arrival' => '2027-01-05', 'delivered_on' => null)));
}

function test_storefront_account_order_holds_nothing_of_the_staff()
{
	$order = _storefront_account_presented();

	pg_assert_false(strpos(json_encode($order), 'STAFF') !== false, 'a field nobody named does not come through');
	pg_assert_same('Ring twice', $order['note']);
	pg_assert_same('Platinum Gift Basket', $order['items'][0]['name'], 'the title of the website');
	pg_assert_same('CGB-076', $order['items'][0]['sku']);
	pg_assert_same('Mug', $order['items'][0]['components'][0]['name'], 'the title, not the code of the panel');
	pg_assert_same('engraving', $order['items'][0]['answers'][0]['label'], 'a question without a label by its name');
	pg_assert_same(array(2880, 'EUR'), array($order['totals']['total'], $order['currency']));
}

// What the buyer still has to pay: the difference of an exchange, not its
// total, and no day of payment until it is paid.
function test_storefront_account_order_says_what_is_due()
{
	$due = function ($awaits, $row) {
		$payment = api_storefront_order_due(array('paid_at' => 'DAY', 'awaiting_payment' => $awaits), $row + array('status' => 'complete', 'payment_method' => 'Offline Payment', 'total' => 1500, 'received' => 0, 'returned' => 0));

		return array($payment['amount_due'], $payment['paid_at']);
	};
	$exchange = array('paid_at' => 5, 'gift_card_short' => 100, 'follows_kind' => 'exchange', 'return_paid' => 1400);

	pg_assert_same(array(100, null), $due(true, $exchange), 'the difference');
	pg_assert_same(array(0, 'DAY'), $due(false, array('gift_card_short' => 0) + $exchange), 'paid');
	pg_assert_same(array(1500, 'DAY'), $due(true, array('paid_at' => 0, 'gift_card_short' => 0, 'follows_kind' => '')), 'a transfer still to come');
	pg_assert_same(array(1000, 'DAY'), $due(true, array('paid_at' => 0, 'received' => 500)), 'a part of it came');
	pg_assert_same(array(200, 'DAY'), $due(true, array('paid_at' => 5, 'gift_card_short' => 200)), 'what gift cards left, beside a payment that came');
	pg_assert_same(array(null, 'DAY'), $due(null, array()), 'a site that does not keep it');
}

function test_storefront_account_order_leaves_out_an_unfinished_recipient()
{
	$order = _storefront_account_presented();

	pg_assert_same(array(21), array_column($order['shipments'], 'id'));
	pg_assert_same(array(21, null), array_column($order['items'], 'shipment_id'), 'no line points at a row that is not there');
}

// What is answered is what the documentation says.
function test_storefront_account_answers_have_the_documented_keys()
{
	$order = _storefront_account_presented();
	$schema = api_storefront_order_schema();

	pg_assert_same(array_keys($schema), array_keys($order));
	pg_assert_same(array_keys($schema['items'][0]), array_keys($order['items'][0]));
	pg_assert_same(array_keys($schema['shipments'][0]), array_keys($order['shipments'][0]));
	pg_assert_same(array_keys($schema['payment']), array_keys($order['payment']));
	pg_assert_same(array_keys(api_storefront_withdrawal_schema()), array_keys($order['withdrawal']));

	$row = _storefront_account_order();
	pg_assert_same(array_keys(api_storefront_order_list_schema()), array_keys(api_storefront_order_list_present($row, $row['state'])));
}

function test_storefront_account_profile_errors_name_the_sent_field()
{
	$errors = api_storefront_profile_errors(array('business_address_1' => 'Too long.', 'timezone' => ''));

	pg_assert_same(array('address_1', 'timezone'), array_column($errors, 'field'));
	pg_assert_same('Too long.', $errors[0]['message']);
	pg_assert_true($errors[1]['message'] !== '', 'never an empty message');
}

// The two order routes over a shop in memory. Account 2 (contact 20) is the
// shopper, account 3 somebody else, account 1 the cashier of order 5005.
function _storefront_account_run()
{
	static $got = false;

	if ($got !== false) {
		return $got;
	}

	if (!extension_loaded('pdo_sqlite')) {
		return $got = null;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$own = '';

	foreach (array('pg_order_rights_contact_account_sql', 'pg_order_rights_sales_contact_id', 'pg_order_account_orders_sql', 'pg_order_rights_orders_sql', 'pg_order_history_sql') as $name) {
		$start = strpos($source, "\nfunction " . $name . '(');
		$own .= ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start + 3);
	}

	return $got = pg_test_php_run(<<<'PHP'
define('PG_API_ENTRY', true);
define('PG_FUNCTIONS_DIR', $pg_dir);
require_once(PG_FUNCTIONS_DIR . '/../tests/helpers/contact_since_none.php');
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE user (user_id INTEGER, user_contact INTEGER)");
$pdo->exec("INSERT INTO user VALUES (1, 10), (2, 20), (3, 30)");
$pdo->exec("CREATE TABLE orders (id INTEGER, order_number INTEGER, user_id INTEGER, contact_id INTEGER, type TEXT, status TEXT, order_date INTEGER,
	total INTEGER, payment_method TEXT, transaction_id TEXT, reference_code TEXT, card_type TEXT, card_number TEXT)");
foreach (array(
	array(1, 5001, 2, 20, 'online', 'complete', 60), array(2, 5002, 2, 20, 'online', 'cancelled', 50), array(3, 5003, 2, 20, 'online', 'incomplete', 70),
	array(4, 5004, 0, 20, 'online', 'complete', 40), array(5, 5005, 1, 20, 'local', 'complete', 30), array(6, 5006, 3, 30, 'online', 'complete', 20),
	array(7, 5007, 2, 30, 'local', 'complete', 10)) as $o) {
	$pdo->exec("INSERT INTO orders VALUES ({$o[0]}, {$o[1]}, {$o[2]}, {$o[3]}, '{$o[4]}', '{$o[5]}', {$o[6]}, 100, '', '', '', '', '')");
}
class Answered extends Exception {}
function api_rows($sql) { global $pdo; return $pdo->query(str_replace('<=>', 'IS', $sql))->fetchAll(PDO::FETCH_ASSOC); }
function api_row($sql) { $rows = api_rows($sql); return $rows ? $rows[0] : null; }
function api_value($sql) { $row = api_row($sql); return $row ? reset($row) : null; }
function db_value($sql) { return api_value($sql); }
function pg_schema_has($table, $column = '') { return true; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function api_fail($status, $code) { throw new Answered(json_encode(array($status, $code))); }
function api_fail_not_found($what) { api_fail(404, 'not_found', $what); }
function api_ok($data) { throw new Answered(json_encode($data['order_number'])); }
function api_ok_list($rows, $limit, $next, $total) { throw new Answered(json_encode(array(array_map('intval', array_column($rows, 'order_number')), $next, $total))); }
function api_storefront_customer() { global $user; return array('kind' => 'customer', 'user_id' => $user, 'contact_id' => 0, 'order_id' => 0); }
function api_orders_cursor_parts($cursor, $order) { return ($cursor === 'bad') ? null : $cursor; }
function api_orders_cursor_mark($order) { return ''; }
function api_cursor_decode($cursor) { list($v, $i) = explode('.', $cursor); return array('v' => $v, 'i' => $i); }
function api_cursor_encode($v, $i) { return $v . '.' . $i; }
function api_orders_list_sql($where, $order, $cursor, $limit) {
	if ($cursor) { $where[] = "(orders.order_date < {$cursor['v']})"; }
	return "SELECT orders.* FROM orders WHERE " . implode(' AND ', $where) . " ORDER BY orders.order_date DESC LIMIT " . ($limit + 1);
}
function api_order_present($row) { return array('id' => $row['id'], 'order_number' => $row['order_number'], 'status' => $row['status'], 'placed_at' => '', 'placed_at_unix' => 0, 'currency' => 'EUR', 'totals' => array('total' => 100)); }
function pg_order_customer_state_of($row) { return array('text' => '', 'stage' => ''); }
PHP
		. $own . <<<'PHP'

require dirname($pg_dir) . '/tests/helpers/file_alone.php';
pg_test_file_alone($pg_dir . '/includes/api/resources/storefront_account.php');
function answer($id, $call, $params) {
	global $user;
	$user = $id;
	try { $call($params); } catch (Answered $e) { return json_decode($e->getMessage(), true); }
}
function api_order_full($id) { throw new Answered(json_encode('read ' . $id)); }
$out = array(
	'list' => answer(2, 'api_storefront_customer_orders', array('include_count' => true)),
	'other' => answer(3, 'api_storefront_customer_orders', array()),
	'page' => answer(2, 'api_storefront_customer_orders', array('limit' => 2)),
	'next' => answer(2, 'api_storefront_customer_orders', array('limit' => 2, 'cursor' => '50.2')),
	'bad' => answer(2, 'api_storefront_customer_orders', array('cursor' => 'bad')));
foreach (array(5001, 5002, 5005, 5003, 5004, 5006, 5007, 9999) as $number) { $out['order'][$number] = answer(2, 'api_storefront_customer_order', array('number' => $number)); }
print json_encode($out);
PHP
	);
}

function test_storefront_account_lists_the_shoppers_own_orders()
{
	$got = _storefront_account_run();

	if ($got === null) {
		return;
	}

	pg_assert_true(!isset($got['error']), json_encode($got));
	pg_assert_same(array(array(5001, 5002, 5005), null, 3), $got['list'], 'placed, cancelled and bought at the counter; no cart, no guest order');
	pg_assert_same(array(array(5006, 5007), null, null), $got['other'], 'a counter sale is its buyer\'s, not the account it was entered under');
	pg_assert_same(array(array(5001, 5002), '50.2', null), $got['page']);
	pg_assert_same(array(array(5005), null, null), $got['next']);
	pg_assert_same(array(400, 'invalid_cursor'), $got['bad']);
}

function test_storefront_account_an_order_not_the_shoppers_does_not_exist()
{
	$got = _storefront_account_run();

	if ($got === null) {
		return;
	}

	pg_assert_same(array(5001 => 'read 1', 5002 => 'read 2', 5005 => 'read 5'), array_slice($got['order'], 0, 3, true), 'what the list holds opens');

	foreach (array(5003 => 'a cart', 5004 => 'a guest order', 5006 => 'another shopper', 5007 => 'a sale they were the cashier of', 9999 => 'nobody') as $number => $whose) {
		pg_assert_same(array(404, 'not_found'), $got['order'][$number], $whose);
	}
}

// The buyer of the storefront API reads "delivered" where My Account does: a
// first part arrived is no delivery, a spare part on its way takes none back.
function test_api_storefront_delivered_day_follows_the_announcement()
{
	$out = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_INIT_LOADED', true);
define('PG_API_ENTRY', true);
date_default_timezone_set('UTC');
require PG_FUNCTIONS_DIR . '/functions.php';
function api_rows($sql) { return array(array('ship_to_id' => 7, 'quantity' => 2, 'shipped_quantity' => 1, 'show_shipped_quantity' => 1)); }
require PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_account.php';
$answer = array();
foreach (array('waits' => null, 'told' => '2026-12-02T10:00:00Z') as $name => $told) {
	$answer[$name] = api_storefront_order_days(array('id' => 3, 'status' => 'complete', 'shipments' => array(array(
		'id' => 7, 'requested_arrival' => '2026-12-01', 'delivery_date' => '2026-12-01', 'delivered_at' => $told,
		'parcels' => array(array('status' => 'delivered', 'delivered_at' => '2026-12-02T10:00:00Z'), array('status' => 'in_transit', 'delivered_at' => null)),
	))))[7];
}
echo json_encode($answer);
PHP
	);

	if ($out === null) {
		pg_assert_true(true, 'no second PHP here');
		return;
	}

	pg_assert_same(array(
		'waits' => array('estimated_arrival' => '2026-12-01', 'delivered_on' => null),
		'told'  => array('estimated_arrival' => null, 'delivered_on' => '2026-12-02'),
	), $out);
}
