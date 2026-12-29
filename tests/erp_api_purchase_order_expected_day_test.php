<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for POST /erp/purchase-orders/{id} on a purchase order whose goods
 * have come in part (includes/erp/api_purchase_orders.php): the expected day
 * sent alone moves as it does on the order's screen, everything else stays
 * a 409.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// Each case: the statuses the order is read with, one after another (the
// last one stays), the parameters sent, and whether it is a rehearsal. The
// second status is the one the write meets under its lock.
function erp_api_purchase_order_expected_day_run($cases)
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PG_ERP_ENTRY", true);
date_default_timezone_set("Europe/Istanbul");
class Answered extends Exception {}
function answered($what) { $GLOBALS["log"][] = $what; throw new Answered(); }
function lang($text) { return is_array($text) ? str_replace("{var:1}", $text["vars"], $text["string"]) : (string) $text; }
function escape($text) { return (string) $text; }
function waf_table_exists($table) { return true; }
function waf_table_has_column($table, $column) { return true; }
function api_fail($status, $code, $message) { answered(array($status, $code, $message)); }
function api_fail_validation($message, $field) { answered(array(422, $field, $message)); }
function api_fail_not_found($what) { answered(array(404, $what)); }
function api_dry_run_stop($would, $resource, $detail = array()) { if ($GLOBALS["rehearsal"]) { answered(array("rehearsed", $would, $detail["id"])); } }
function api_ok($data, $status = 200) { answered(array($status, $data)); }
function erp_api_day($unix) { return date("Y-m-d", (int) $unix); }
function erp_api_owner() { return array("id" => 1); }
function erp_api_log($text) { $GLOBALS["log"][] = "logged"; }
function erp_tx_begin() { return true; }
function erp_tx_commit() { return true; }
function erp_tx_rollback() {}
function erp_event_purchase_order($id, $event) { $GLOBALS["log"][] = $event; }
function erp_query($sql) { preg_match("/expected_date = \'([^\']*)\'/", $sql, $day); $GLOBALS["log"][] = "day " . $day[1]; return true; }
function db_item($sql) {
	$status = (count($GLOBALS["statuses"]) > 1) ? array_shift($GLOBALS["statuses"]) : $GLOBALS["statuses"][0];
	return array("id" => "7", "status" => $status, "full_number" => "P-7", "account_id" => "3", "issue_date" => "2026-11-04", "expected_date" => "2026-11-18", "grand_total" => "9000", "line_data" => "[]");
}
$source = file_get_contents($pg_dir . "/includes/erp/api_purchase_orders.php");
require $pg_dir . "/includes/erp/purchase_orders.php";
foreach (array("erp_api_purchase_order_for_write", "erp_api_purchase_order_closed_words", "erp_api_purchase_order_expected_update", "erp_api_purchase_orders_update") as $name) {
	if (preg_match("/^function " . $name . "\(.*?^}/ms", $source, $body)) { eval(str_replace("erp_purchase_order_save(", "refused_save(", $body[0])); }
}
function erp_api_purchase_orders_ready() {}
function refused_save($data, $id, $user) { $GLOBALS["log"][] = "refused"; return array("success" => false, "error" => "no", "field" => ""); }
function erp_api_purchase_order_answer($id) { answered(array(200, $id)); }
function erp_api_purchase_order_in($params, $order) { $GLOBALS["log"][] = "whole order"; return array("lines" => array()); }
function erp_api_document_check($data, $names) { return array("lines" => array(), "totals" => array("grand_total" => 0)); }
function erp_api_document_field($field, $names) { return $field; }
$out = array();
foreach (' . var_export($cases, true) . ' as $case) {
	$statuses = $case[0];
	$rehearsal = !empty($case[2]);
	$log = array();
	try { erp_api_purchase_orders_update(array("id" => 7) + $case[1]); } catch (Answered $e) {}
	$out[] = $log;
}
echo json_encode($out);');
}

function test_erp_api_purchase_order_expected_day_moves_on_a_partly_received_order()
{
	$day = strtotime('2027-01-08 12:00:00 UTC');
	$said = erp_api_purchase_order_expected_day_run(array(
		array(array('partial'), array('expected_date' => $day)),
		array(array('partial'), array('expected_date' => '')),
		array(array('partial'), array('expected_date' => $day), true),
		array(array('sent', 'partial'), array('expected_date' => $day)),
	));

	if ($said === null) {
		return;
	}

	pg_assert_same(array('day 2027-01-08', 'erp.purchase_order.changed', 'logged', array(200, 7)), $said[0] ?? $said, 'the day alone is written, and announced');
	pg_assert_same(array('day 0000-00-00', 'erp.purchase_order.changed', 'logged', array(200, 7)), $said[1] ?? $said, 'an empty string clears it');
	pg_assert_same(array(array('rehearsed', 'updated', 7)), $said[2] ?? $said, 'a rehearsal writes nothing');
	pg_assert_same(array('whole order', 'refused', 'day 2027-01-08', 'erp.purchase_order.changed', 'logged', array(200, 7)), $said[3] ?? $said, 'the first goods came in meanwhile');
}

function test_erp_api_purchase_order_expected_day_refusals()
{
	$day = strtotime('2027-01-08 12:00:00 UTC');
	$early = strtotime('2026-11-03 12:00:00 UTC');
	$said = erp_api_purchase_order_expected_day_run(array(
		array(array('partial'), array('expected_date' => $early), true),
		array(array('partial'), array('expected_date' => $day, 'notes' => 'Ring first')),
		array(array('partial'), array('notes' => 'Ring first')),
		array(array('received'), array('expected_date' => $day)),
		array(array('cancelled'), array('expected_date' => $day)),
		array(array('partial', 'received'), array('expected_date' => $day)),
	));

	if ($said === null) {
		return;
	}

	$alone = array(409, 'purchase_order_not_editable', 'Part of the goods has come in: only the expected day can be changed, sent on its own.');
	$closed = array(409, 'purchase_order_not_editable', 'Only an open or sent purchase order can be changed.');

	pg_assert_same(array(
		array(array(422, 'expected_date', 'The goods cannot be expected before the order\'s date.')),
		array($alone),
		array($alone),
		array($closed),
		array($closed),
		array(array(409, 'purchase_order_not_editable', 'The expected day is moved only while goods are still to come.')),
	), $said);
}

function test_erp_api_purchase_order_expected_day_is_described()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api.php');

	pg_assert_contains('Once part of the goods has come in, only expected_date can be changed, sent on its own', $source);
	pg_assert_contains('or the expected day alone once part of the goods has come in', $source, 'the event\'s words');
}
