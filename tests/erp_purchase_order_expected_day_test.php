<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The expected day of a purchase order part of whose goods has come in: the
 * supplier gives a new day for the rest, and the order stayed late against
 * the old one for ever, as nothing on it could be changed. The day alone is
 * now moved (erp_purchase_order_expected_save(), includes/erp/purchase_orders.php).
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

// Each case: the order as it stands under the lock, and the day asked for.
function erp_purchase_order_expected_day_run($cases)
{
	return pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PG_ERP_ENTRY", true);
function lang($text) { return is_array($text) ? $text["string"] : (string) $text; }
function escape($text) { return (string) $text; }
function waf_table_exists($table) { return true; }
function waf_table_has_column($table, $column) { return true; }
function erp_tx_begin() { return true; }
function erp_tx_commit() { $GLOBALS["log"][] = "commit"; return true; }
function erp_tx_rollback() { $GLOBALS["log"][] = "rollback"; }
function erp_event_purchase_order($id, $event) { $GLOBALS["log"][] = $event; }
function erp_query($sql) { $GLOBALS["log"][] = trim(preg_replace("/\s+/", " ", $sql)); return true; }
function db_item($sql) { return strpos($sql, "FOR UPDATE") !== false ? $GLOBALS["row"] : false; }
require $pg_dir . "/includes/erp/purchase_orders.php";
$out = array();
foreach (' . var_export($cases, true) . ' as $case) {
	$row = $case[0];
	$log = array();
	$saved = erp_purchase_order_expected_save(7, $case[1]);
	$out[] = array($saved["success"], $saved["error"], $log);
}
echo json_encode($out);');
}

function erp_purchase_order_expected_day_row($status)
{
	return array('id' => '7', 'status' => $status, 'full_number' => 'P-7', 'issue_date' => '2026-11-04', 'expected_date' => '2026-11-18');
}

function test_erp_purchase_order_expected_day_moves_while_the_rest_is_awaited()
{
	$partial = erp_purchase_order_expected_day_row('partial');
	$said = erp_purchase_order_expected_day_run(array(array($partial, '2027-01-08'), array($partial, ''), array($partial, '2026-11-18')));

	if ($said === null) {
		return;
	}

	$write = "UPDATE erp_purchase_orders SET expected_date = '{day}', updated_at = UNIX_TIMESTAMP() WHERE id = '7'";

	pg_assert_same(array(true, '', array(str_replace('{day}', '2027-01-08', $write), 'erp.purchase_order.changed', 'commit')), $said[0] ?? $said, 'the day alone is written, and announced');
	pg_assert_same(array(true, '', array(str_replace('{day}', '0000-00-00', $write), 'erp.purchase_order.changed', 'commit')), $said[1] ?? $said, 'no day is agreed any more');
	pg_assert_same(array(true, '', array('rollback')), $said[2] ?? $said, 'the same day: nothing changed, nothing announced');
}

function test_erp_purchase_order_expected_day_refusals()
{
	$said = erp_purchase_order_expected_day_run(array(
		array(erp_purchase_order_expected_day_row('partial'), '2026-11-03'),
		array(erp_purchase_order_expected_day_row('partial'), '8 January'),
		array(erp_purchase_order_expected_day_row('received'), '2027-01-08'),
		array(erp_purchase_order_expected_day_row('cancelled'), '2027-01-08'),
		array(false, '2027-01-08'),
	));

	if ($said === null) {
		return;
	}

	$closed = 'The expected day is moved only while goods are still to come.';

	pg_assert_same(array(
		array(false, 'The goods cannot be expected before the order\'s date.', array('rollback')),
		array(false, 'Please enter a valid date.', array()),
		array(false, $closed, array('rollback')),
		array(false, $closed, array('rollback')),
		array(false, 'The purchase order could not be found.', array('rollback')),
	), $said);
}

function test_erp_purchase_order_expected_day_screen_offers_it()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_purchase_order.php');

	pg_assert_contains('erp_purchase_order_expected_save($order_id, ', $screen);
	pg_assert_contains("'mail_message', 'expected_date')", $screen, 'as one value');
}
