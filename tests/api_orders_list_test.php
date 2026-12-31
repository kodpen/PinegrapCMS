<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for GET /orders (includes/api/resources/orders.php): the status
 * filter of several values, the newest-first sort, the modified_since
 * listing, the cursor mark that keeps a cursor to the listing it was made
 * for, the page SQL of each listing and modified_at on the Order.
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

// orders.php pulls in the outbound webhook module, whose gate asks for
// init.php; behind the gate both files only declare functions.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

if (!function_exists('api_money')) {
	function api_money($minor_units)
	{
		return (int) $minor_units;
	}
}

if (!function_exists('api_time')) {
	function api_time($unix)
	{
		$unix = (int) $unix;

		return ($unix <= 0) ? null : gmdate('Y-m-d\TH:i:s\Z', $unix);
	}
}

function api_orders_list_test_route()
{
	foreach (api_schema() as $route) {
		if ($route['id'] === 'orders.list') {
			return $route;
		}
	}

	return null;
}

function api_orders_list_test_param($name)
{
	foreach (api_orders_list_test_route()['params'] as $param) {
		if ($param['name'] === $name) {
			return $param;
		}
	}

	return null;
}

function test_api_orders_status_filter_takes_a_comma_list()
{
	pg_assert_same(array('complete'), api_orders_status_filter('complete'), 'one status works as before');
	pg_assert_same(array('complete', 'exported'), api_orders_status_filter('complete,exported'), 'two statuses');
	pg_assert_same(array('complete', 'exported'), api_orders_status_filter(' complete , exported '), 'spaces around the values are dropped');
	pg_assert_same(array('complete', 'exported'), api_orders_status_filter('complete,exported,complete'), 'a status named twice is asked once');
	pg_assert_same(array('incomplete', 'complete', 'exported', 'cancelled'), api_orders_status_filter('incomplete,complete,exported,cancelled'), 'all four');
}

function test_api_orders_status_filter_refuses_an_unknown_value()
{
	pg_assert_same(null, api_orders_status_filter('complete,shipped'), 'a value that is no status refuses the whole filter');
	pg_assert_same(null, api_orders_status_filter('Complete'), 'the spelling is the column\'s, case included');
	pg_assert_same(null, api_orders_status_filter('canceled'), 'one L is not the column\'s spelling');
	pg_assert_same(null, api_orders_status_filter('complete,,exported'), 'an empty value is refused, not skipped');
	pg_assert_same(null, api_orders_status_filter(','), 'only commas');
}

function test_api_orders_list_order_follows_sort_and_modified_since()
{
	pg_assert_same('placed', api_orders_list_order(array()), 'oldest placed first by default');
	pg_assert_same('placed', api_orders_list_order(array('sort' => 'placed')), 'placed asked for');
	pg_assert_same('placed_desc', api_orders_list_order(array('sort' => 'placed_desc')), 'newest first');
	pg_assert_same('modified', api_orders_list_order(array('modified_since' => 1793088000)), 'modified_since walks the last change');
}

function test_api_orders_cursor_carries_its_listing()
{
	$marks = array(api_orders_cursor_mark('placed'), api_orders_cursor_mark('placed_desc'), api_orders_cursor_mark('modified'));

	pg_assert_same(3, count(array_unique($marks)), 'each listing has its own mark');

	foreach (array('placed', 'placed_desc', 'modified') as $order) {
		pg_assert_same('eyJ2IjoxLCJpIjoyfQ', api_orders_cursor_parts(api_orders_cursor_mark($order) . 'eyJ2IjoxLCJpIjoyfQ', $order), $order . ': its own cursor reads back');
	}

	pg_assert_same(null, api_orders_cursor_parts(api_orders_cursor_mark('placed_desc') . 'eyJ2IjoxLCJpIjoyfQ', 'placed'), 'a newest-first cursor under the oldest-first sort');
	pg_assert_same(null, api_orders_cursor_parts(api_orders_cursor_mark('placed') . 'eyJ2IjoxLCJpIjoyfQ', 'placed_desc'), 'an oldest-first cursor under the newest-first sort');
	pg_assert_same(null, api_orders_cursor_parts(api_orders_cursor_mark('modified') . 'eyJ2IjoxLCJpIjoyfQ', 'placed'), 'a modified_since cursor without the filter');
	pg_assert_same(null, api_orders_cursor_parts(api_orders_cursor_mark('placed') . 'eyJ2IjoxLCJpIjoyfQ', 'modified'), 'a placed cursor under modified_since');

	// A cursor handed out before the mark existed is an oldest-first one.
	pg_assert_same('eyJ2IjoxLCJpIjoyfQ', api_orders_cursor_parts('eyJ2IjoxLCJpIjoyfQ', 'placed'), 'an unmarked cursor still walks the default sort');
	pg_assert_same(null, api_orders_cursor_parts('eyJ2IjoxLCJpIjoyfQ', 'placed_desc'), 'an unmarked cursor is no newest-first one');
	pg_assert_same(null, api_orders_cursor_parts('eyJ2IjoxLCJpIjoyfQ', 'modified'), 'an unmarked cursor is no modified_since one');
}

function test_api_orders_list_sql_oldest_first()
{
	$sql = api_orders_list_sql(array(), 'placed', null, 50, array());

	pg_assert_true(strpos($sql, 'ORDER BY orders.order_date ASC, orders.id ASC') !== false, 'oldest first');
	pg_assert_true(strpos($sql, 'LIMIT 51') !== false, 'one row past the page tells whether there is more');
	pg_assert_true(strpos($sql, 'WHERE') === false, 'no filter, no WHERE');

	$sql = api_orders_list_sql(array(), 'placed', array('v' => 100, 'i' => 7), 50, array());

	pg_assert_true(strpos($sql, "(orders.order_date > '100' OR (orders.order_date = '100' AND orders.id > '7'))") !== false, 'the cursor walks forward');
}

function test_api_orders_list_sql_newest_first()
{
	$sql = api_orders_list_sql(array("orders.status IN ('complete', 'exported')"), 'placed_desc', array('v' => 100, 'i' => 7), 20, array());

	pg_assert_true(strpos($sql, 'ORDER BY orders.order_date DESC, orders.id DESC') !== false, 'newest first');
	pg_assert_true(strpos($sql, "(orders.order_date < '100' OR (orders.order_date = '100' AND orders.id < '7'))") !== false, 'the cursor walks backward in time');
	pg_assert_true(strpos($sql, "WHERE orders.status IN ('complete', 'exported') AND (orders.order_date <") !== false, 'the filter and the cursor together');
	pg_assert_true(strpos($sql, 'LIMIT 21') !== false, 'the page size');
}

function test_api_orders_list_sql_by_last_change()
{
	$sql = api_orders_list_sql(array(), 'modified', array('v' => 1793088845, 'i' => 812), 50, array());

	pg_assert_true(strpos($sql, 'ORDER BY orders.last_modified_timestamp ASC, orders.id ASC') !== false, 'oldest change first');
	pg_assert_true(strpos($sql, "(orders.last_modified_timestamp > '1793088845' OR (orders.last_modified_timestamp = '1793088845' AND orders.id > '812'))") !== false, 'the cursor walks the stamp and the id');
	pg_assert_same('last_modified_timestamp', api_orders_cursor_column('modified'), 'the next cursor is taken from the stamp');
	pg_assert_same('order_date', api_orders_cursor_column('placed_desc'), 'and from the order date otherwise');
}

function test_api_orders_list_where()
{
	pg_assert_same(array(), api_orders_list_where(array(), null), 'nothing asked, nothing filtered');

	pg_assert_same(
		array("orders.status IN ('complete', 'exported')"),
		api_orders_list_where(array(), array('complete', 'exported')),
		'the status set');

	pg_assert_same(
		array("orders.status IN ('cancelled')"),
		api_orders_list_where(array(), array('cancelled')),
		'one status');

	pg_assert_same(
		array("orders.last_modified_timestamp >= '1793088000'"),
		api_orders_list_where(array('modified_since' => 1793088000), null),
		'changed at or after the moment');

	pg_assert_same(
		array("orders.order_date >= '10'", "orders.order_date <= '20'"),
		api_orders_list_where(array('updated_since' => 10, 'date_to' => 20), null),
		'updated_since and date_to still compare the order date');
}

function test_api_orders_list_handler_counts_and_reads_marked_cursors()
{
	$source = pg_test_function_source('api_orders_list');

	pg_assert_true(strpos($source, 'api_orders_cursor_parts(') !== false, 'the handler reads the cursor through its mark');
	pg_assert_true(strpos($source, 'api_orders_cursor_mark(') !== false, 'and marks the next one');
	pg_assert_true(strpos($source, 'api_orders_status_filter(') !== false, 'the status is a set');
	pg_assert_true(preg_match('/COUNT\(\*\) FROM orders"\s*\.\s*\(empty\(\$where\)/', $source) === 1, 'the count takes the same filters, without the cursor');
}

function test_api_orders_list_route_declares_the_new_parameters()
{
	$status = api_orders_list_test_param('status');

	pg_assert_same('string', $status['type'], 'status is a comma list, checked by the handler');
	pg_assert_true(!empty($status['description']), 'status says it takes several values');

	$sort = api_orders_list_test_param('sort');

	pg_assert_same('enum', $sort['type'], 'sort is an enum');
	pg_assert_same(array('placed', 'placed_desc'), $sort['values'], 'the two sorts');
	pg_assert_true(!isset($sort['default']), 'no default, so sort sent beside modified_since is seen');

	$since = api_orders_list_test_param('modified_since');

	pg_assert_same('datetime', $since['type'], 'modified_since is a moment');
}

function test_api_order_present_carries_the_last_change()
{
	$row = array(
		'id' => '812', 'order_number' => '10812', 'order_date' => '1793023380', 'status' => 'cancelled',
		'last_modified_timestamp' => '1793088845',
		'contact_id' => '0', 'member_id' => null,
		'billing_first_name' => '', 'billing_last_name' => '', 'billing_email_address' => '',
		'billing_company' => '', 'billing_address_1' => '', 'billing_address_2' => '',
		'billing_city' => '', 'billing_state' => '', 'billing_zip_code' => '', 'billing_country' => '',
		'billing_phone_number' => '', 'subtotal' => 0, 'discount' => 0, 'tax' => 0, 'shipping' => 0,
		'surcharge' => 0, 'total' => 0, 'payment_method' => '', 'transaction_id' => '', 'special_offer_code' => ''
	);

	$order = api_order_present($row);

	pg_assert_same('2026-10-27T08:14:05Z', $order['modified_at'], 'ISO-8601 UTC');
	pg_assert_same(1793088845, $order['modified_at_unix'], 'and unix');

	$row['last_modified_timestamp'] = '0';
	$order = api_order_present($row);

	pg_assert_same(null, $order['modified_at'], 'null for a zero stamp');
	pg_assert_same(0, $order['modified_at_unix'], 'zero stays zero');

	$schema = api_order_schema();

	pg_assert_same('datetime?', $schema['modified_at'], 'declared nullable');
	pg_assert_same('integer', $schema['modified_at_unix'], 'declared integer');
	pg_assert_true(strpos(api_order_select(array()), 'orders.last_modified_timestamp') !== false, 'the select reads the stamp');
}

/* ---- The delivery addresses, only when they are named ---- */

// The handler over stand-ins of the database: what it answers and which
// queries read ship_tos.
function test_api_orders_list_gives_the_delivery_addresses_when_named()
{
	$got = pg_test_php_run('
		define("PG_FUNCTIONS_DIR", $pg_dir); require_once(PG_FUNCTIONS_DIR . "/../tests/helpers/contact_since_none.php"); define("PG_API_PANEL", true); define("PG_INIT_LOADED", true);
		$asked = array(); $input = array(); $out = array();
		function lang($text) { return is_array($text) ? $text["string"] : $text; }
		function escape($text) { return addslashes($text); }
		function pg_schema_has($table, $column) { return ($table === "ship_tos"); }
		function pg_ship_to_district_ready() { return true; }
		function pg_order_tax_columns_sql($ready = null) { return "1"; }
		function pg_order_charged_ready() { return false; }
		function pg_order_awaiting_payment($row) { return false; }
		function api_current_scopes() { return array(); }
		function api_has_scope($scopes, $scope) { return false; }
		function api_request_input() { return $GLOBALS["input"]; }
		function api_order_present_row($id) { return array("id" => (string) $id, "order_date" => "5"); }
		function api_cursor_encode($value, $id) { return $value . "." . $id; }
		function api_ok_list($rows, $limit, $next, $total) { $GLOBALS["out"][] = $rows; }
		function api_rows($sql) {
			if (strpos($sql, "FROM ship_tos") !== false) {
				$GLOBALS["asked"][] = preg_replace("/\\s+/", " ", $sql);
				$to = array("address_2" => "", "city" => "Izmir", "state" => "", "country" => "TR");
				return array(array("id" => "71", "order_id" => "1", "address_1" => "A", "district" => "Konak", "zip_code" => "") + $to, array("id" => "72", "order_id" => "3", "address_1" => "B", "district" => "", "zip_code" => "35000") + $to,
					array("id" => "73", "order_id" => "3", "address_1" => "C", "district" => "", "zip_code" => "35001") + $to);
			}
			return array_map("api_order_present_row", array(1, 2, 3));
		}
		$code = file_get_contents($pg_dir . "/includes/api/resources/orders.php");
		foreach (array("api_order_present", "api_orders_tax_lines", "api_orders_shipping_states", "api_order_select") as $name) {
			$code = str_replace("function " . $name . "(", "function " . $name . "_whole(", $code);
		}
		function api_order_present($row) { return array("id" => (int) $row["id"]); }
		function api_orders_tax_lines($ids) { return array(); }
		function api_orders_shipping_states($rows) { return array(); }
		function api_order_select($present = null, $more = "") { return "SELECT orders"; }
		foreach (array("api_order_shipment_address", "api_orders_list_names_addresses", "api_orders_addresses_sql", "api_orders_addresses", "api_orders_list", "api_orders_list_order", "api_orders_cursor_column", "api_orders_cursor_mark", "api_orders_list_where", "api_orders_list_sql", "api_orders_follow_chain") as $name) {
			preg_match("/^function " . $name . "\\(.*?^}/ms", $code, $of);
			eval($of[0]);
		}
		foreach (array(array(), array("fields" => "id,status"), array("fields" => array("delivery_addresses")), array("fields" => "id, delivery_addresses")) as $input) {
			api_orders_list(array("limit" => 5));
		}
		echo json_encode(array("asked" => $asked, "out" => $out));
	');

	if ($got === null) { return; }

	pg_assert_true(isset($got['out']), 'ran: ' . substr((string) ($got['error'] ?? ''), 0, 600));

	foreach (array(0, 1, 2) as $unnamed) {
		pg_assert_same(array(array('id' => 1), array('id' => 2), array('id' => 3)), $got['out'][$unnamed], 'not asked for, not there');
	}

	pg_assert_same(1, count($got['asked']), 'one query for the page, and none where it is not named');
	pg_assert_contains('order_id IN (1,2,3)', $got['asked'][0]);
	$rows = $got['out'][3];
	pg_assert_same(array(array('id' => 71, 'line_1' => 'A', 'line_2' => '', 'district' => 'Konak', 'city' => 'Izmir', 'state' => '', 'zip' => '', 'country' => 'TR')), $rows[0]['delivery_addresses']);
	pg_assert_same(array(), $rows[1]['delivery_addresses'], 'sent nowhere');
	pg_assert_same(array(72, 73), array_column($rows[2]['delivery_addresses'], 'id'));
}

function test_api_orders_addresses_ask_for_a_district_only_where_it_is_kept()
{
	pg_assert_contains('district', api_orders_addresses_sql(array(4), true));
	pg_assert_same(false, strpos(api_orders_addresses_sql(array('4; DROP'), false), 'district'));
	pg_assert_contains('IN (4)', api_orders_addresses_sql(array('4; DROP'), false));
}

function test_api_orders_list_describes_the_delivery_addresses()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
	$route = api_orders_list_test_route();
	pg_assert_contains('delivery_addresses is listed only when it is named', $route['fields_told']);
	pg_assert_contains('delivery_addresses', $route['details'], 'not in the description, which the MCP tool gives and which has no fields');
	pg_assert_contains('$route[\'fields_told\']', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/openapi.php'));
	pg_assert_same(array('id', 'line_1', 'line_2', 'district', 'city', 'state', 'zip', 'country'), array_keys(api_order_schema()['delivery_addresses'][0]));
}

// The Order object is one for the list and for one order: the document of the
// list names each field a row leaves out.
function test_api_orders_list_says_what_a_row_leaves_out()
{
	foreach (api_schema() as $route) {

		if ($route['id'] === 'orders.list') {

			foreach (array('items', 'shipments', 'delivery_addresses', 'booking', 'parasut_invoice_total', 'marketplace_notes', 'stock_put_back_notes') as $field) {

				pg_assert_true(preg_match('/\b' . $field . '\b/', $route['description'] . ' ' . $route['details']) === 1, $field);

			}

		}

	}
}
