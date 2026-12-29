<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an address with goods on back order: no estimated shipping or
 * delivery day in the order view's timeline (pg_shipment_timeline_steps(),
 * pg_sw_order_back_order_steps()) nor among the recipient's days
 * (pg_sw_order_recipient_days()), and none stored at checkout.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once dirname(__DIR__) . '/pinegrap/includes/fn/widgets_lists_order.php';

function _back_order_address($values = array())
{
	return $values + array(
		'name' => 'Ann Lee', 'back_order' => true, 'ship_date' => '2026-12-29', 'delivery_date' => '2027-01-01',
		'shipped_quantity' => 0, 'parcels' => array(),
		'lines' => array(array('quantity' => 1, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0)),
	);
}

function test_back_order_address_gives_no_estimate()
{
	$steps = pg_shipment_timeline_steps(array(_back_order_address()));

	pg_assert_same(0, $steps['shipped']['ts']);
	pg_assert_same(0, $steps['delivered']['ts']);
}

function test_back_order_leaves_the_other_address_its_estimate()
{
	$here = _back_order_address(array('name' => 'Bob', 'back_order' => false, 'ship_date' => '2026-12-31', 'delivery_date' => '2027-01-04'));
	$steps = pg_shipment_timeline_steps(array(_back_order_address(), $here));

	pg_assert_same(strtotime('2026-12-31'), $steps['shipped']['ts']);
	pg_assert_true($steps['shipped']['estimate']);
	pg_assert_same(strtotime('2027-01-04'), $steps['delivered']['ts']);
}

function test_back_order_part_that_left_stays_shipped()
{
	$sent = strtotime('2026-12-30 12:00');
	$steps = pg_shipment_timeline_steps(array(_back_order_address(array(
		'shipped_quantity' => 1,
		'parcels'          => array(array('shipped_at' => $sent, 'delivered_at' => 0)),
		'lines'            => array(array('quantity' => 3, 'shipped_quantity' => 1, 'show_shipped_quantity' => 1)),
	))));

	pg_assert_same($sent, $steps['shipped']['ts']);
	pg_assert_false($steps['shipped']['estimate']);
	pg_assert_same(0, $steps['delivered']['ts'], 'the rest has no day');
}

function test_back_order_step_says_the_words_in_the_place_of_the_date()
{
	$here = _back_order_address(array('name' => 'Bob', 'back_order' => false));
	$one = pg_sw_order_back_order_steps(array(_back_order_address()));

	pg_assert_same(1, count($one));
	pg_assert_same('On back order, ships when it comes in', $one[0]['ts']);
	pg_assert_same('shipped', $one[0]['kind']);
	pg_assert_same('', $one[0]['note']);
	pg_assert_same('Ann Lee', pg_sw_order_back_order_steps(array(_back_order_address(), $here))[0]['note'], 'several: whose');
	pg_assert_same(array(), pg_sw_order_back_order_steps(array($here)));

	$cancelled = array_merge($one, array(array('label' => 'Cancelled', 'ts' => 'x', 'kind' => 'cancelled')));
	pg_assert_same(1, count(pg_sw_order_steps_settled($cancelled)), 'a cancelled order ships nothing');
}

function test_back_order_recipient_has_no_estimated_day()
{
	$row = array('arrival_date' => '2027-01-05', 'ship_date' => '2026-12-29', 'delivery_date' => '2027-01-01');
	$none = array('arrival_date' => '', 'ship_date' => '', 'delivery_date' => '');

	pg_assert_same($none, pg_sw_order_recipient_days($row, _back_order_address()));
	pg_assert_same('2027-01-05', pg_sw_order_recipient_days($row, _back_order_address(array('back_order' => false)))['arrival_date']);
	pg_assert_same('2026-12-29', pg_sw_order_recipient_days($row, _back_order_address(array('shipped_quantity' => 1)))['ship_date'], 'a part was sent that day');
}

// The dates of a new order are not written for such an address.
function test_back_order_address_stores_no_dates()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/order_completion.php');
	$body = substr($source, strpos($source, 'function pg_order_complete_ship_dates('));

	$asked = strpos($body, 'pg_pack_back_order_addresses(');
	$left = strpos($body, "isset(\$back_orders[(int) \$ship_to['id']])");
	pg_assert_true(($asked !== false) && ($left > $asked) && ($left < strpos($body, 'get_ship_date(')));
}

// The lines take the stock, and what they took tells of the back order.
function test_back_order_dates_are_worked_out_after_the_lines_took_the_stock()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/order_completion.php');
	$lines = strpos($source, '$collected = pg_order_complete_lines(');
	$dates = strpos($source, '    pg_order_complete_ship_dates($order_id,');

	pg_assert_true(($lines !== false) && ($dates > $lines));
}

/**
 * The two dates an order for one unit of a pre-order (27 February, placed on
 * 29 December) stores, with $stock pieces in the shop before its line takes
 * one: the functions' own source, where the database and get_ship_date() are
 * stand-ins.
 */
function _back_order_preorder_dates($stock)
{
	static $loaded = false;

	if (!$loaded) {
		$code = '';
		foreach (array('order_completion' => array('pg_order_complete_preorder_days', 'pg_order_complete_ship_dates'), 'preorder' => array('pg_preorder_address_days')) as $module => $names) {
			require_once(dirname(__DIR__) . '/pinegrap/includes/fn/' . $module . '.php');
			$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/' . $module . '.php');
			foreach ($names as $name) {
				$start = strpos($source, 'function ' . $name . '(');
				$code .= substr($source, $start, strpos($source, "\n}\n", $start) - $start + 3);
			}
		}

		eval('namespace PgBackOrderPreorder;
			const ECOMMERCE_SHIPPING = true;
			class Stub { public static $stock = 0; public static $stored = null; }
			function e($value) { return addslashes((string) $value); }
			function db_items($sql) {
				if (strpos($sql, "FROM ship_tos") !== false) {
					return array(array("id" => "5", "ship_to_name" => "myself", "country" => "DE", "country_id" => "", "arrival_date" => "0000-00-00", "shipping_method_id" => "7", "handle_days" => "0", "base_transit_days" => "7", "adjust_transit" => "0", "transit_on_sunday" => "1", "transit_on_saturday" => "1"));
				}
				return (strpos($sql, "products.inventory") !== false) ? array(array("inventory" => "1", "inventory_quantity" => (string) Stub::$stock, "preorder" => "1", "preorder_date" => "2027-02-27")) : array();
			}
			function db($sql) { return 0; }
			function db_q($sql, $values = array()) { Stub::$stored = $values; return true; }
			function pg_schema_has($table, $column) { return true; }
			function pg_product_preorder_ready() { return true; }
			function pg_preorder_select_sql($table, $more) { return ""; }
			function pg_stock_web_sql($table, $which) { return "products.inventory_quantity"; }
			function pg_order_item_active_sql() { return ""; }
			function pg_preorder_today() { return "2026-12-29"; }
			function pg_pack_back_order_addresses(array $ids) { return array(); }
			function get_ship_date($request) { return array("status" => "success", "ship_date" => max("2026-12-29", $request["from"])); }
			' . preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', $code));
		$loaded = true;
	}

	\PgBackOrderPreorder\Stub::$stock = $stock;
	$days = \PgBackOrderPreorder\pg_order_complete_preorder_days(1);
	\PgBackOrderPreorder\Stub::$stock = max(0, $stock - 1); // the line takes its unit
	\PgBackOrderPreorder\pg_order_complete_ship_dates(1, (int) strtotime('2026-12-29 10:00:00'), '', 0, $days);

	return array_slice(\PgBackOrderPreorder\Stub::$stored, 0, 2);
}

function test_back_order_last_piece_of_a_preorder_that_came_in_ships_now()
{
	pg_assert_same(array('2026-12-29', '2027-01-05'), _back_order_preorder_dates(1), 'the last piece is the buyer\'s');
	pg_assert_same(array('2026-12-29', '2027-01-05'), _back_order_preorder_dates(2), 'one is left');
	pg_assert_same(array('2027-02-27', '2027-03-06'), _back_order_preorder_dates(0), 'none here: the pre-order\'s day');
}

// The days are read before the lines take the stock, and are the ones used.
function test_back_order_preorder_days_are_read_before_the_lines_took_the_stock()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/order_completion.php');
	$read = strpos($source, '    $preorder_days = pg_order_complete_preorder_days($order_id);');

	pg_assert_true(($read !== false) && ($read < strpos($source, '$collected = pg_order_complete_lines(')));
	pg_assert_contains("\$user_id, \$preorder_days);", $source);
}
