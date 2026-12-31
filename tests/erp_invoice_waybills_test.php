<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the delivery notes and the ship date of an invoice that stands
 * for several orders (includes/erp/invoice_waybills.php,
 * includes/erp/invoice_ship_date.php): whose goods a note lists, which notes
 * stand in the way of another, and the day and carrier the invoice states.
 * Read by the header alone such an invoice looked typed: one note listed the
 * goods of every order at the account's address. The writes run in a PHP
 * process of their own with a fake db layer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_from_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_ship_date.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(__DIR__ . '/helpers/php_run.php');

// The order a note is for is named, or told by its address; never guessed.
function test_erp_invoice_waybill_pick_never_takes_the_first_order()
{
	$orders = array(21, 22, 23);

	pg_assert_same(array(22, ''), array_slice(array_values(erp_invoice_waybill_pick('PGF1', $orders, 22)), 0, 2), 'named');
	pg_assert_same(array(23, ''), array_slice(array_values(erp_invoice_waybill_pick('PGF1', $orders, 0, 23)), 0, 2), 'its address is of an order');

	$none = erp_invoice_waybill_pick('PGF1', $orders, 0);
	pg_assert_same(array(0, 'order_required'), array($none['order_id'], $none['code']));
	pg_assert_contains('PGF1', $none['error']);

	foreach (array(array(99, 0), array(99, 21), array(0, 99)) as $asked) {
		$other = erp_invoice_waybill_pick('PGF1', $orders, $asked[0], $asked[1]);
		pg_assert_same(0, $other['order_id'], json_encode($asked));
		pg_assert_same('order_unknown', $other['code'], json_encode($asked));
		pg_assert_contains('PGF1', $other['error']);
	}
}

// An invoice of one order answers with it, whatever was asked.
function test_erp_invoice_waybill_pick_of_one_order()
{
	foreach (array(0, 7, 99) as $asked) {
		pg_assert_same(array('order_id' => 7, 'code' => '', 'error' => ''), erp_invoice_waybill_pick('PGF1', array(7), $asked));
	}
}

// The notes of any of its orders leave another order's note alone; one that
// is of none of them does not.
function test_erp_invoice_waybill_notes_of_its_other_orders_do_not_refuse()
{
	$notes = array(
		array('id' => 5, 'full_number' => 'PGFS1', 'order_id' => '21'),
		array('id' => 6, 'full_number' => 'PGFS2', 'order_id' => '22'),
		array('id' => 7, 'full_number' => 'PGFS3', 'order_id' => '0'),
	);
	$ids = function ($order_id, $orders) use ($notes) {
		return array_column(erp_waybill_invoice_other_notes($notes, $order_id, $orders), 'id');
	};

	pg_assert_same(array(7), $ids(23, array(21, 22, 23)));
	pg_assert_same(array(7), $ids(21, array(21, 22, 23)));
	pg_assert_same(array(5, 6, 7), $ids(99, array(21, 22, 23)), 'an order that is not on it');
	pg_assert_same(array(5, 6, 7), $ids(0, array()), 'a typed invoice');
	pg_assert_same(array(6, 7), $ids(21, array(21)), 'an invoice of one order');
}

// The day and the carrier stand only where every order says the same.
function test_erp_invoice_shipment_stated()
{
	$left = function ($day, $title = '', $number = '') {
		return array('shipment_date' => $day, 'carrier_title' => $title, 'carrier_vkn' => $number);
	};
	$none = $left('0000-00-00');

	pg_assert_same($left('2026-12-19', 'Kargo A', '1'), erp_invoice_shipment_stated(array(21 => $left('2026-12-19', 'Kargo A', '1'), 22 => $left('2026-12-19', 'Kargo A', '1'))));
	pg_assert_same($none, erp_invoice_shipment_stated(array(21 => $left('2026-12-19', 'Kargo A', '1'), 22 => $left('2026-12-20', 'Kargo B', '1'))), 'different days');
	pg_assert_same($left('0000-00-00', 'Kargo A', '1'), erp_invoice_shipment_stated(array(21 => $left('2026-12-19', 'Kargo A', '1'), 22 => $left('0000-00-00', 'Kargo A', '1'))), 'one has not left');
	pg_assert_same($none, erp_invoice_shipment_stated(array(21 => $left('2026-12-19'), 22 => $none, 23 => $left('2026-12-19'))), 'the middle one has not left');
	pg_assert_same($none, erp_invoice_shipment_stated(array()));
}

// What an order does not say itself, its first note that knows it does.
function test_erp_invoice_shipment_stated_reads_the_notes()
{
	$none = array('shipment_date' => '0000-00-00', 'carrier_title' => '', 'carrier_vkn' => '');
	$note = function ($order_id, $day, $title = '', $number = '') {
		return array('order_id' => (string) $order_id, 'ship_date' => $day, 'carrier_title' => $title, 'carrier_vkn' => $number);
	};

	pg_assert_same('0000-00-00', erp_invoice_shipment_stated(array(21 => $none, 22 => $none), array($note(21, '2026-12-19', 'Kargo A', '1')))['shipment_date'], 'one of two is noted');

	$both = array($note(21, '2026-12-19', 'Kargo A', '1'), $note(22, '2026-12-19'), $note(22, '2026-12-21', 'Kargo A', '1'));
	pg_assert_same(array('shipment_date' => '2026-12-19', 'carrier_title' => 'Kargo A', 'carrier_vkn' => '1'), erp_invoice_shipment_stated(array(21 => $none, 22 => $none), $both));

	$own = array('shipment_date' => '2026-12-18') + $none;
	pg_assert_same('0000-00-00', erp_invoice_shipment_stated(array(21 => $own, 22 => $none), $both)['shipment_date'], 'the order\'s own day goes before its note\'s');
}

// Runs $script beside invoice 90 of $orders (order id => the day it left).
function erp_invoice_waybills_test_run($shipment_date, $days, $notes, $script)
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PG_ERP_ENTRY", true);
class db { public static $con = null; }
$days = ' . var_export($days, true) . ';
$notes = ' . var_export($notes, true) . ';
$invoice = array("id" => "90", "full_number" => "PGF90", "direction" => "sales", "doc_type" => "invoice", "status" => "issued", "order_id" => "0",
	"shipment_date" => ' . var_export($shipment_date, true) . ', "carrier_title" => "", "carrier_vkn" => "", "edoc_status" => "none", "edoc_external_id" => "");
$writes = array();
function lang($text) {
	if (!is_array($text)) { return (string) $text; }
	foreach (array_values((array) $text["vars"]) as $i => $value) { $text["string"] = str_replace("{var:" . ($i + 1) . "}", (string) $value, $text["string"]); }
	return $text["string"];
}
function escape($value) { return addslashes((string) $value); }
function prepare_form_data_for_output($value) { return (string) $value; }
function log_activity($text) {}
function erp_archive_replace_invoice($id) {}
function pg_schema_has() { return true; }
function erp_edoc_invoice_party_editable($invoice) { return true; }
function erp_invoice_for_order($order_id) { return isset($GLOBALS["days"][$order_id]) ? 90 : 0; }
function erp_order_shipment($order_id) { return array("shipment_date" => $GLOBALS["days"][$order_id], "carrier_title" => "", "carrier_vkn" => ""); }
function db_value($sql) { return null; }
function db_item($sql) { return $GLOBALS["invoice"]; }
function db_items($sql) {
	if (strpos($sql, "FROM erp_invoice_items") === false) { return $GLOBALS["notes"]; }
	return array_map(function ($order_id) { return array("order_id" => $order_id); }, array_keys($GLOBALS["days"]));
}
function erp_query($sql) { if (preg_match("/shipment_date = \'([^\']*)\'/", $sql, $found)) { $GLOBALS["writes"][] = $found[1]; } return true; }
function erp_test_matched() { return 1; }
require $pg_dir . "/includes/erp/invoice_orders.php";
require $pg_dir . "/includes/erp/invoice_from_orders.php";
eval("?>" . str_replace("mysqli_affected_rows(db::\$con)", "erp_test_matched()", (string) file_get_contents($pg_dir . "/includes/erp/invoice_ship_date.php")));
$out = array();
' . $script . '
echo json_encode(array("out" => $out, "writes" => $writes));');
}

// The invoice takes a day once every order left on it, and gives it back when
// one of them turns out to have left on another.
function test_erp_invoice_ship_date_follow_of_several_orders()
{
	$cases = array(
		array('the last one left', '0000-00-00', array(21 => '2026-12-19', 22 => '2026-12-19'), '0000-00-00', array('2026-12-19')),
		array('one has not left', '0000-00-00', array(21 => '2026-12-19', 22 => '0000-00-00'), '0000-00-00', array()),
		array('they left on different days', '0000-00-00', array(21 => '2026-12-19', 22 => '2026-12-20'), '0000-00-00', array()),
		array('one was corrected', '2026-12-19', array(21 => '2026-12-18', 22 => '2026-12-19'), '2026-12-19', array('0000-00-00')),
		array('another day of its own', '2026-12-10', array(21 => '2026-12-18', 22 => '2026-12-19'), '2026-12-19', array()),
	);

	foreach ($cases as $case) {
		$run = erp_invoice_waybills_test_run($case[1], $case[2], array(), '$out = erp_invoice_ship_date_follow(21, "' . $case[3] . '");');

		if ($run === null) {
			return;
		}

		pg_assert_same(array('out' => (count($case[4]) > 0), 'writes' => $case[4]), $run, $case[0]);
	}
}

// The screens say the common day; days that differ are no one day to take.
function test_erp_invoice_ship_date_difference_of_several_orders()
{
	$run = erp_invoice_waybills_test_run('0000-00-00', array(21 => '2026-12-19', 22 => '2026-12-19'), array(), '
$out[] = erp_invoice_ship_date_difference($invoice);
$out[] = erp_invoice_ship_date_use_order(90);
$days[22] = "2026-12-20";
$out[] = erp_invoice_ship_date_difference($invoice);
$days = array();
$out[] = erp_invoice_ship_date_difference($invoice);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('open' => true, 'date' => '2026-12-19', 'text' => 'The ship date of the orders is 2026-12-19, this invoice has none.'), $run['out'][0] ?? $run);
	pg_assert_same('The invoice\'s shipment date is now 2026-12-19, as on its orders.', $run['out'][1]['message']);
	pg_assert_same(null, $run['out'][2]);
	pg_assert_same(null, $run['out'][3], 'a typed invoice');
	pg_assert_same(array('2026-12-19'), $run['writes']);
}

// None of the group's files reads the header's order as the invoice's.
function test_erp_invoice_waybills_ask_invoice_orders()
{
	foreach (array('includes/erp/waybills.php', 'includes/erp/invoice_ship_date.php', 'includes/erp/invoice_waybills.php', 'add_erp_waybill.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(0, preg_match_all('/\$(?:invoice|named)\[\'order_id\'\]/', $source), $file);
	}
}
