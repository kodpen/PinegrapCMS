<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the warning of a waiting change card by its reader's own right
 * (includes/workspace/change_card_warning.php): a booking's cancel that takes
 * an order along, an order's that takes a booking along, what an assistant is
 * told of both, and the same sentence on Edit Booking.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_cancel_order.php');

// Runs $call where booking 7 rests on order 1042. The readers: 1 reads
// bookings and orders, 2 bookings alone, 3 orders alone.
function workspace_change_warning_by_right_run($call)
{
	$code = '';

	foreach (array('ws_change_right_held', 'ws_change_right_narrowed', 'ws_change_sees') as $name) {
		$code .= preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', pg_test_function_source($name)) . "\n";
	}

	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); $call = function () { ' . $call . ' };' . "\n" . <<<'PHP'
$people = array();
foreach (array(1 => array(true, true), 2 => array(false, true), 3 => array(true, false)) as $id => $holds) { $people[$id] = array('id' => $id, 'role' => 3, 'ecommerce' => $holds[0], 'bookings' => $holds[1]); }
$order = array('order_id' => 9, 'order_number' => '1042', 'kind' => 'goes', 'offline' => false);
$offer = array('facts' => array('id' => 7, 'status' => 'confirmed', 'start_at' => time() + 86400, 'service' => 'Massage', 'when' => 'Monday'), 'opens' => true, 'asks' => true);
$scopes = null;
$alone = true;
function lang($text) { return is_array($text) ? str_replace('{var:1}', implode(' ', (array) $text['vars']), $text['string']) : $text; }
function db_item($sql) { return array('id' => 7, 'order_id' => 9, 'status' => 'confirmed'); }
function pg_booking_deposit_ready() { return true; }
function pg_booking_message_ahead_text($ways) { return 'The customer is told by e-mail.'; }
function pg_booking_deposit_cancel_offer($id, $viewer, $now) { return array('opens' => !empty($viewer['bookings']), 'asks' => $GLOBALS['offer']['asks'] && !empty($viewer['bookings'])) + $GLOBALS['offer']; }
function ws_record_kinds() { return array('order' => array('right' => 'ecommerce', 'scope' => 'orders:read', 'change' => 'order')); }
function ws_change_types() { return array('booking' => array('right' => '', 'scope' => 'bookings:read', 'fields' => array()), 'order' => array('right' => 'ecommerce', 'tag' => 'order', 'fields' => array())); }
function ws_change_asker_reads($viewer, $row) { return false; }
function ws_change_allowed($viewer, $type, $id) { return !empty($viewer['bookings']); }
function ws_ai_bk_scopes() { return array(); }
function api_current_app() { return ($GLOBALS['scopes'] === null) ? null : array('id' => 1); }
function api_current_scopes() { return $GLOBALS['scopes']; }
function ws_change_told_to_others($row) { return !$GLOBALS['alone']; }
function ws_contact_values_replace($text, $with) { return $text; }
require $pg_dir . '/includes/workspace/change_said.php';
require $pg_dir . '/includes/workspace/change_scopes.php';
PHP
	. "\n" . $code . <<<'PHP'
foreach (array('booking_cancel_order' => array('pg_booking_cancel_order_ahead_text', 'pg_booking_cancel_order_stays_text'), 'booking_deposit_back' => array('pg_booking_deposit_name', 'pg_booking_deposit_cancel_line', 'pg_booking_deposit_cancels')) as $file => $names) {
	foreach ($names as $name) { preg_match('/^function ' . $name . '\(.*?^}/ms', file_get_contents($pg_dir . '/includes/fn/' . $file . '.php'), $found); eval($found[0]); }
}
function pg_booking_cancel_order_read($booking) { return $GLOBALS['order']; }
$load = function ($file, $names) use ($pg_dir) {
	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^}/ms', file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'), $found)) { eval(preg_replace('/^\s*require_once\([^\n]*\n/m', '', $found[0])); }
	}
};
$load('change_card_warning', array('ws_change_warning_names', 'ws_change_card_warns_viewer'));
$load('change_booking_chain', array('ws_booking_cancels', 'ws_booking_chain_warning', 'ws_booking_chain_order'));
// One still to come, whose customer hears of it.
function ws_booking_cancel_told_text($id, $ways) { return pg_booking_message_ahead_text($ways); }
$load('change_order_booking', array('ws_order_booking_warning'));
function ws_booking_told_ways($action, $id, $values) { return array('mail'); }
$cancel = array('status' => 'cancelled');
$out = $call();
echo json_encode(array('out' => $out));
PHP
	);
}

function test_workspace_change_warning_of_a_bookings_order_by_right()
{
	$ran = workspace_change_warning_by_right_run('global $people, $order, $scopes; $out = array(); $say = function ($id) use ($people) { return ws_booking_chain_warning("update", 7, array("status" => "cancelled"), $people[$id]); };
$out["both"] = $say(1); $out["bookings"] = $say(2);
$order["kind"] = "paid"; $out["paid both"] = $say(1); $out["paid bookings"] = $say(2); $order["kind"] = "invoice"; $out["invoice bookings"] = $say(2); $order["kind"] = "goes";
$scopes = array("bookings:read"); $out["app"] = $say(1); $scopes[] = "orders:read"; $out["app with orders"] = $say(1); $scopes = null;
$order = null; $out["none"] = $say(2); return $out;');
	$told = 'The customer is told by e-mail.';

	pg_assert_same(array(
		'both'             => $told . ' Its unpaid order #1042 is cancelled too.',
		'bookings'         => $told . ' A linked order will be cancelled too.',
		'paid both'        => $told . ' Order #1042 stays: money was received for it.',
		'paid bookings'    => $told . ' A linked order stays as it is.',
		'invoice bookings' => $told . ' A linked order stays as it is.',
		'app'              => $told . ' A linked order will be cancelled too.',
		'app with orders'  => $told . ' Its unpaid order #1042 is cancelled too.',
		'none'             => $told,
	), $ran['out'] ?? null, json_encode($ran));
}

function test_workspace_change_warning_of_an_orders_booking_by_right()
{
	$ran = workspace_change_warning_by_right_run('global $people, $offer; $out = array(); $say = function ($id, $takes) use ($people) { return ws_order_booking_warning($people[$id], 9, array("status" => "cancelled", "cancel_booking" => $takes)); };
$out["both"] = $say(1, true); $out["orders"] = $say(3, true); $out["orders, kept"] = $say(3, false);
$offer["facts"]["start_at"] = time() - 60; $offer["asks"] = false; $out["begun, both"] = $say(1, true); $out["begun, orders"] = $say(3, true); return $out;');

	pg_assert_same(array(
		'both'          => 'The order is the deposit of a booking: Massage · Monday.',
		'orders'        => 'A linked booking will be cancelled too.',
		'orders, kept'  => 'A linked booking stays as it is.',
		'begun, both'   => 'The order is the deposit of a booking: Massage · Monday. Its time has come, so it stays as it is.',
		'begun, orders' => 'A linked booking stays as it is.',
	), $ran['out'] ?? null, json_encode($ran));
}

// An answer others read names no record of another kind, whoever asked.
function test_workspace_change_warning_told_where_others_read()
{
	$ran = workspace_change_warning_by_right_run('global $people, $alone; $out = array(); foreach (array(true, false) as $alone) { $viewer = ws_change_card_warns_viewer(array("id" => 1), $people[1]);
$out[] = ws_booking_chain_warning("update", 7, array("status" => "cancelled"), $viewer); $out[] = ws_order_booking_warning($viewer, 9, array("cancel_booking" => true)); } return $out;');

	pg_assert_same(array(
		'The customer is told by e-mail. Its unpaid order #1042 is cancelled too.', 'The order is the deposit of a booking: Massage · Monday.',
		'The customer is told by e-mail. A linked order will be cancelled too.', 'A linked booking will be cancelled too.',
	), $ran['out'] ?? null, json_encode($ran));
}

// Every warning that names another kind of record is handed its reader.
function test_workspace_change_warning_hands_the_reader_on()
{
	$read = function ($file) {
		return pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');
	};
	$card = $read('change_card_warning');

	pg_assert_contains('ws_booking_chain_warning($action, (int) $row[\'record_id\'], $values, $viewer)', $card);
	pg_assert_contains('ws_order_cancel_warning($viewer, (int) $row[\'record_id\'], $values, ', $card);
	pg_assert_contains('ws_order_booking_warning($viewer, (int) $order_id, $values)', $read('change_order_state_warning'));
	pg_assert_contains('$viewer = ws_change_card_warns_viewer($request, $viewer);', $card, 'and what an assistant is told');
	pg_assert_contains('ws_order_booking_warning($viewer, $id, $values)', $read('change_order_refund'));
	pg_assert_contains('ws_order_refund_warning($viewer, $read, $values)', $read('change_order_money'));
	pg_assert_contains('ws_order_money_warning($action, $read, $viewer, $values)', $read('change_order_documents'));
}

function test_edit_booking_says_the_cards_sentence()
{
	$order = array('order_id' => 9, 'order_number' => '1042', 'offline' => true, 'kind' => 'goes');

	foreach (array('goes', 'paid', 'paying', 'invoice', 'goods', 'shared') as $kind) {
		foreach (array(true, false) as $names) {
			$html = pg_booking_cancel_order_html(array('kind' => $kind) + $order, true, $names);
			pg_assert_contains(h(pg_booking_cancel_order_ahead_text(array('kind' => $kind) + $order, $names)), $html, $kind);
			pg_assert_same($names, strpos($html, '1042') !== false, $kind);
		}
	}

	$html = pg_booking_cancel_order_html($order, true, false);
	pg_assert_contains('A linked order will be cancelled too. Switched off, it stays open for payment.', $html);
	pg_assert_contains('name="cancel_order"', $html, 'the switch stays');
	pg_assert_false(strpos($html, 'offline') !== false, 'nor how it is paid');

	foreach (array('cancelled' => 'A linked order was cancelled too.', 'failed' => 'A linked order could not be cancelled and stays. Someone who manages orders can cancel it.', 'kept' => 'A linked order stays as it is.', 'paid' => 'A linked order stays as it is.') as $outcome => $says) {
		pg_assert_same(array('warning' => $outcome === 'failed', 'text' => $says), pg_booking_cancel_order_notice(array('order_number' => '1042', 'outcome' => $outcome), false));
	}

	pg_assert_true(pg_booking_cancel_order_named(array('role' => '2')));
	pg_assert_true(pg_booking_cancel_order_named(array('role' => '3', 'manage_ecommerce' => 1)));
	pg_assert_false(pg_booking_cancel_order_named(array('role' => '3', 'manage_ecommerce' => 0)));

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');
	pg_assert_same(3, substr_count($screen, 'pg_booking_cancel_order_named($user)'), 'the switch, the closing message and the deposit\'s line');
}
