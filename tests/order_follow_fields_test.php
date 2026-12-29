<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order and the orders that follow it outside the panel
 * (includes/fn/order_follow_fields.php): what a list of orders costs to read,
 * what the Site API names to which key, what the order events carry, and what
 * a flow and an assistant's reading give.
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
require_once(__DIR__ . '/api_order_returns_test.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');

// 5 is a sale; 6 its exchange, 9 its goods sent again, 8 an exchange that was
// cancelled, 10 one not completed; 15 follows an order that is gone; 14 has
// nothing to do with any. $reads counts the queries.
function order_follow_fields_test_run($steps)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_ENTRY', true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, order_number TEXT, status TEXT, follows_order_id INTEGER, follows_kind TEXT)");
$pdo->exec("INSERT INTO orders VALUES (5, '1005', 'complete', 0, ''), (6, '1006', 'complete', 5, 'exchange'), (8, '1008', 'cancelled', 5, 'exchange'),
	(9, '1009', 'exported', 5, 'resend_lost'), (10, NULL, 'incomplete', 5, 'exchange'), (14, '1014', 'complete', 0, ''), (15, '1015', 'complete', 99, 'exchange')");
$reads = 0;
$ready = true;
function db_items($sql) { $GLOBALS['reads']++; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : ''; }
// A site without the ERP's tables.
function pg_schema_has($table, $column = '') { return $GLOBALS['ready'] && (strpos($table, 'erp_') !== 0); }
function lang($text) { return $text; }
function rows(array $ids) { return $GLOBALS['pdo']->query("SELECT id, follows_order_id, follows_kind FROM orders WHERE id IN (" . implode(',', $ids) . ")")->fetchAll(PDO::FETCH_ASSOC); }
require $pg_dir . '/includes/api/scopes.php';
require $pg_dir . '/includes/api/auth.php';
PHP
		. "\n" . pg_test_function_source('api_orders_follow_chain') . pg_test_function_source('pg_event_order_follow') . pg_test_function_source('ws_step_record_get_order_row')
		. $steps . "\necho json_encode(\$out);");
}

function order_follow_fields_test_check($steps, $expected, $label = '')
{
	$out = order_follow_fields_test_run($steps);

	if ($out !== null) {
		pg_assert_same($expected, $out, $label);
	}
}

function test_order_follow_fields_a_list_is_read_once()
{
	$read = 'require $pg_dir . "/includes/fn/order_follow_fields.php"; $ask = function ($ids) { $GLOBALS["reads"] = 0; $chain = pg_orders_follow_chain(rows($ids)); return array($GLOBALS["reads"], $chain); };';

	order_follow_fields_test_check($read . ' $out = array($ask(array(14))[0], $ask(array(5, 14))[0], $ask(array(5, 6, 9, 14, 15))[0], $ask(array())[0]);',
		array(1, 1, 2, 0), 'one read where nothing follows, never more than two');

	order_follow_fields_test_check($read . ' $chain = $ask(array(5, 6, 14, 15))[1]; $out = array($chain[5]["number"], array_map(function ($row) { return array((int) $row["id"], $row["order_number"], $row["follows_kind"], $row["status"]); }, $chain[5]["followed_by"]), $chain[6], $chain[14], $chain[15]["number"]);', array(
		null,
		array(array(6, '1006', 'exchange', 'complete'), array(8, '1008', 'exchange', 'cancelled'), array(9, '1009', 'resend_lost', 'exported')),
		array('number' => '1005', 'followed_by' => array()),
		array('number' => null, 'followed_by' => array()),
		null), 'the one not completed is left out, and a followed order that is gone has no number');

	order_follow_fields_test_check('$ready = false;' . $read . ' $out = $ask(array(5, 6));', array(0, array()), 'a site whose update has not run is asked nothing');
}

function test_order_follow_fields_api_reads_for_a_key_that_reads_orders()
{
	order_follow_fields_test_check('$ask = function ($scopes) { api_current_scopes($scopes); $GLOBALS["reads"] = 0; $chain = api_orders_follow_chain(rows(array(5, 6))); return array($GLOBALS["reads"], count($chain)); };
		$out = array($ask(array("orders:read")), $ask(array("orders:write")), $ask(array("products:read")), $ask(array()));',
		array(array(2, 2), array(0, 0), array(0, 0), array(0, 0)), 'a key that only writes orders, one of another area and the storefront read nothing');
}

function order_follow_fields_test_order($more = array())
{
	return $more + array(
		'id' => '6', 'order_number' => '1006', 'order_date' => '1793023380', 'status' => 'complete', 'last_modified_timestamp' => '1793088845', 'contact_id' => '0', 'member_id' => null,
		'billing_first_name' => '', 'billing_last_name' => '', 'billing_email_address' => '', 'billing_company' => '', 'billing_address_1' => '', 'billing_address_2' => '',
		'billing_city' => '', 'billing_state' => '', 'billing_zip_code' => '', 'billing_country' => '', 'billing_phone_number' => '', 'subtotal' => 12000, 'discount' => 0, 'tax' => 0,
		'shipping' => 0, 'surcharge' => 0, 'total' => 12000, 'payment_method' => '', 'transaction_id' => '', 'special_offer_code' => '',
	);
}

function test_order_follow_fields_api_order_names_its_chain()
{
	$pick = function ($row) {
		$order = api_order_present(order_follow_fields_test_order($row));

		return array($order['follows_kind'], $order['follows_order_id'], $order['follows_order_number'], $order['return_paid'], $order['totals']['total'], $order['followed_by']);
	};
	$exchange = array('follows_order_id' => '5', 'follows_kind' => 'exchange', 'return_paid' => '10000');
	$scopes = api_current_scopes();
	api_current_scopes(array('orders:read'));

	pg_assert_same(array('exchange', 5, '1005', 10000, 12000, array()), $pick($exchange + array('follow_chain' => array('number' => '1005', 'followed_by' => array()))), 'the total stays the order\'s own');
	pg_assert_same(array('exchange', 5, null, 10000, 12000, array()), $pick($exchange + array('follow_chain' => array('number' => null, 'followed_by' => array()))), 'the followed order is gone');
	pg_assert_same(array('', null, null, 0, 12000, array(array('order_id' => 9, 'order_number' => '1009', 'follows_kind' => 'resend_lost', 'status' => 'exported'))),
		$pick(array('follows_order_id' => '0', 'follows_kind' => '', 'return_paid' => '0', 'follow_chain' => array('number' => null, 'followed_by' => array(array('id' => '9', 'order_number' => '1009', 'follows_kind' => 'resend_lost', 'status' => 'exported'))))));

	// Without the right to read orders the kind and the money of the order
	// itself are told, never another order; nothing is prepared, none is read.
	api_current_scopes(array('orders:write'));
	pg_assert_same(array('exchange', null, null, 10000, 12000, array()), $pick($exchange));
	api_current_scopes(array());
	pg_assert_same(array(null, null, null, null, 12000, array()), $pick(array()), 'a site without the columns');
	api_current_scopes($scopes);
}

function test_order_follow_fields_api_return_names_its_exchange_order()
{
	$pick = function ($row) {
		$return = api_order_return_present(api_order_returns_test_row($row), array());

		return array($return['exchange_order_id'], $return['exchange_order_number']);
	};
	$made = array('exchange_order_id' => '6', 'exchange_made' => array('id' => '6', 'order_number' => '1006'));
	$scopes = api_current_scopes();

	api_current_scopes(array('orders:read'));
	pg_assert_same(array(6, '1006'), $pick($made));
	pg_assert_same(array(null, null), $pick(array('exchange_order_id' => '8', 'exchange_made' => null)), 'cancelled since');
	pg_assert_same(array(null, null), $pick(array()));
	api_current_scopes(array('orders:write'));
	pg_assert_same(array(null, null), $pick($made), 'a key that may not read orders');
	api_current_scopes($scopes);

	pg_assert_contains('$rows = pg_return_rows_exchanged($rows);', pg_test_function_source('api_order_returns_with_parts'), 'a page asks for all its exchange orders at once');

	// The payments ask each row whether its refund still falls due, which an
	// unprepared row answers with ten queries of its own.
	foreach (array('api_returns_list', 'api_orders_returns') as $list) {
		$source = pg_test_function_source($list);
		$prepared = strpos($source, 'pg_return_rows_exchanged($rows)');

		pg_assert_true(($prepared !== false) && ($prepared < strpos($source, 'api_order_return_payments($rows)')), $list);
	}

	$source = pg_test_function_source('api_return_with_suggestion');
	pg_assert_true(strpos($source, 'api_order_returns_with_parts(') < strpos($source, 'pg_return_refund_plan('), 'one return is asked once too');
}

// The storefront hands on named fields alone, never the order as it stands.
function test_order_follow_fields_the_storefront_names_no_other_order()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_account.php');

	foreach (array('follows_', 'followed_by', 'return_paid', 'exchange_order_') as $name) {
		pg_assert_same(false, strpos($source, $name), $name);
	}
}

function test_order_follow_fields_events_say_what_an_order_follows()
{
	order_follow_fields_test_check('$ask = function ($event, $id) { $GLOBALS["reads"] = 0; return array(array_values(array_diff_key(pg_event_order_follow($event, array("id" => $id)), array("id" => 1))), $GLOBALS["reads"]); };
		$out = array($ask("order.created", 6), $ask("order.shipped", 14), $ask("order.cancelled", 15), $ask("order.return.approved", 6), $ask("contact.created", 6), $ask("order.created", 0));
		$ready = false; $out[] = $ask("order.created", 6);', array(
		array(array('exchange', 5, '1005'), 1),
		array(array('', null, null), 1),
		array(array('exchange', 99, null), 1),
		array(array(), 0), array(array(), 0), array(array(), 0),
		array(array('', null, null), 0)), 'one row for an event of an order, none for another');

	foreach (api_webhook_event_payloads() as $event => $payload) {
		$stamped = count(pg_event_order_follow($event, array('id' => -1))) > 1;
		pg_assert_same($stamped, isset($payload['fields']['follows_kind'], $payload['fields']['follows_order_id'], $payload['fields']['follows_order_number']), $event);
		pg_assert_same($stamped, in_array('follows_kind', array_column(ws_flow_event_outputs()[$event] ?? array(), 'key'), true), $event . ' starting a flow');
	}

	$announce = pg_test_function_source('pg_announce');
	pg_assert_true(strpos($announce, 'pg_event_order_follow($event, (array) $data)') < strpos($announce, 'pg_event_record('), 'the Workspace\'s copy says it too');
}

function test_order_follow_fields_a_flow_reads_them()
{
	order_follow_fields_test_check('function ws_change_allowed($owner, $kind, $id) { return !empty($owner["orders"]) && ($kind === "order"); }
		function pg_order_awaiting_payment(array $order) { return ($order["gift_card_short"] ?? 0) > 0; }
		function pg_order_line_given_back_sql() { return ""; }
		$ask = function ($owner, $row) { return array_values(array_diff_key(ws_step_record_get_order_row($owner, $row), $row)); };
		$row = array("id" => 6, "follows_order_id" => 5, "follows_kind" => "exchange", "return_paid" => 10000, "total" => 12000, "paid_at" => 5, "gift_card_short" => 2000);
		$out = array($ask(array("orders" => 1), $row), $ask(array(), $row), $ask(array("orders" => 1), array("id" => 14)));',
		array(array(0, 'exchange', '1005', 10000, 2000), array(0, 'exchange', '', 10000, 2000), array(1, '', '', 0, 0)), 'the other order\'s number only to an owner who may read it; last, what the buyer still pays');
}

// An assistant reads a return with the exchange order as a tag, as it reads
// the return's own order; the API's own names, told by a key's scopes, are out.
function test_order_follow_fields_an_assistant_reads_the_exchange_order()
{
	$scopes = api_current_scopes();
	api_current_scopes(array());
	$line = ws_record_site_return_line(api_order_returns_test_row(array('ship_to_id' => '-1', 'exchange_order_id' => '6', 'exchange_made' => array('id' => '6', 'order_number' => '1006'))), 200);
	$none = ws_record_site_return_line(api_order_returns_test_row(array('ship_to_id' => '-1')), 200);
	api_current_scopes($scopes);

	pg_assert_same(array('<#order:6>', '1006', false), array($line['exchange_order'], $line['exchange_order_number'], array_key_exists('exchange_order_id', $line)));
	pg_assert_same(array(), array_values(preg_grep('/^exchange_order/', array_keys($none))));
	pg_assert_same(array('scope' => 'orders:read'), array_intersect_key(ws_record_site_kind_info()['return'], array('scope' => 1)), 'returns are read by those who read orders');
}
