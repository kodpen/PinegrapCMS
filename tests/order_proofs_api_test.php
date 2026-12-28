<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the proofs of order lines outside the panel: the external API's
 * routes and answers (includes/api/resources/order_proofs.php), the reason
 * that ships goods whose proof is not approved, the order.proof.* events, and
 * what an erasure and the retention rules reach.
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/order_proofs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

/** The routes about proofs, by id. */
function _order_proofs_api_routes()
{
	$routes = array();

	foreach (api_schema() as $route) {
		if (strpos($route['id'], 'orders.proofs') === 0) {
			$routes[$route['id']] = $route;
		}
	}

	return $routes;
}

/** The body of a function of the API's order files. */
function _order_proofs_api_body($file, $function)
{
	preg_match('/^function ' . $function . '\(.*?^}/ms', str_replace("\r\n", "\n", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/' . $file)), $found);

	return $found[0] ?? '';
}

function test_order_proofs_api_rights_follow_the_orders()
{
	$scopes = array();

	foreach (_order_proofs_api_routes() as $id => $route) {
		$scopes[$id] = $route['method'] . ' ' . $route['scope'];
	}

	ksort($scopes);
	pg_assert_same(array(
		'orders.proofs'         => 'GET orders:read',
		'orders.proofs.approve' => 'POST orders:write',
		'orders.proofs.file'    => 'GET orders:read',
		'orders.proofs.get'     => 'GET orders:read',
		'orders.proofs.send'    => 'POST orders:write',
		'orders.proofs.waiting' => 'GET orders:read',
	), $scopes, 'and no route changes or removes a version');

	$routes = _order_proofs_api_routes();

	foreach (array('orders.proofs.send', 'orders.proofs.approve') as $id) {
		pg_assert_true(!empty($routes[$id]['dry_run']), $id . ' can be rehearsed');
		// Not "only adds": a client asks its person before it.
		pg_assert_same(0, preg_match('/\.(create|propose)$/', $id));
	}

	pg_assert_same('file', $routes['orders.proofs.send']['form_file'], 'part of the Idempotency-Key fingerprint');
	pg_assert_false($routes['orders.proofs.file']['mcp']);
}

function test_order_proofs_api_one_version()
{
	$proof = array('id' => '5', 'order_id' => '10', 'order_item_id' => '101', 'version' => '2', 'file_id' => '7', 'note' => null, 'status' => 'approved', 'sent_by' => '3', 'sent_at' => '1000',
		'answered_by' => '0', 'answer_name' => 'Ada', 'answer_note' => 'Fine', 'answered_at' => '2000', 'reminders' => '1', 'updated_at' => '2000');
	$files = array(7 => array('id' => '7', 'name' => 'front.pdf', 'size' => '12'));
	$out = api_order_proof_present($proof, $files, 'https://x.test/integration.php', true);

	pg_assert_same(array('name' => 'front.pdf', 'size' => 12, 'url' => 'https://x.test/integration.php/orders/10/proofs/5/file'), $out['file']);
	pg_assert_same(array('buyer', 'Ada', 'Fine', ''), array($out['answered_by'], $out['answer_name'], $out['answer_note'], $out['note']));
	pg_assert_same(array_keys(api_order_proof_schema()), array_keys($out), 'every field is declared');
	pg_assert_same('staff', api_order_proof_present(array('answered_by' => '3') + $proof, $files, '', true)['answered_by']);

	$open = api_order_proof_present(array('answered_at' => '0', 'status' => 'sent') + $proof, array(), '', false);
	pg_assert_same(array(null, null, null, false), array($open['answered_by'], $open['answered_at'], $open['file'], $open['newest']), 'a file that is gone is null');

	pg_assert_same(null, api_order_proof_state_present(null));
	pg_assert_same(null, api_order_proof_state_present(array('state' => '', 'waits' => false)));
	pg_assert_same(array('state' => 'sent', 'waits' => true), api_order_proof_state_present(array('state' => 'sent', 'waits' => true, 'marked' => true)));
}

function test_order_proofs_api_refusals()
{
	foreach (array('newer' => 'proof_changed', 'meanwhile' => 'proof_changed', 'answered' => 'proof_answered', 'often' => 'proof_answered_often', 'cart' => 'order_incomplete', 'cancelled' => 'order_cancelled', 'given_back' => 'order_line_given_back', 'booking_over' => 'order_booking_over') as $code => $answer) {
		pg_assert_same(array(409, $answer, null), api_order_proof_refusal($code), $code);
	}

	pg_assert_same(array(422, 'validation_failed', 'note'), api_order_proof_refusal('note'));
	pg_assert_same(500, api_order_proof_refusal('failed')[0]);

	pg_assert_same('', api_order_proofs_state_sql(''));
	pg_assert_contains("NOT EXISTS (", api_order_proofs_state_sql('to_send'), 'waits, and no version is open');
	pg_assert_contains("status = 'changes'", api_order_proofs_state_sql('changes'));
}

function test_order_proofs_api_writes_go_through_the_order_screen()
{
	$send = _order_proofs_api_body('api/resources/order_proofs.php', 'api_orders_proofs_send');
	$file = _order_proofs_api_body('api/resources/order_proofs.php', 'api_order_proof_file_input');
	$write = _order_proofs_api_body('api/resources/order_proofs.php', 'api_order_proof_write');

	// Every check stands before the rehearsal stops, every write after it.
	pg_assert_true(strpos($send, 'pg_order_proof_panel_file_refusal(') < strpos($send, 'api_dry_run_stop('));
	pg_assert_true(strpos($send, 'api_dry_run_stop(') < strpos($send, 'pg_order_proof_panel_send('));
	pg_assert_true(strpos($write, 'pg_order_ship_mark_lock(') < strpos($write, 'call_user_func($write)'));
	pg_assert_contains('pg_order_proof_tell_buyer(', $write);

	// A file is picked only by a key that reads files, and only one it reads.
	pg_assert_contains("api_require_scope('files:read')", $file);
	pg_assert_contains('api_files_public_clause()', $file);
	pg_assert_contains('is_uploaded_file(', $file);
}

function test_order_proofs_api_a_reason_holds_for_one_call()
{
	pg_assert_same('', pg_order_proof_ship_release(9001));
	pg_assert_same('Buyer said yes', pg_order_proof_ship_release(9001, "  Buyer\n said  yes ", 'ada'));
	pg_assert_same(array('reason' => 'Buyer said yes', 'by' => 'ada'), pg_order_proof_ship_released(9001));
	pg_assert_same('', pg_order_proof_ship_release(9002), 'another address stays held');
	pg_order_proof_ship_release(9001, '');
	pg_assert_same('', pg_order_proof_ship_release(9001));

	$ship = _order_proofs_api_body('api/resources/orders.php', 'api_orders_ship');
	$label = _order_proofs_api_body('api/resources/orders.php', 'api_orders_label_create');

	pg_assert_true(strpos($ship, "'proof_reason'") < strpos($ship, 'pg_order_proof_ship_check('), 'read before the check');
	pg_assert_true(strpos($label, "'proof_reason'") < strpos($label, 'pg_shipment_label_create_check('), 'read before the check');
	pg_assert_true(strpos($label, 'pg_order_proof_ship_log(') > strpos($label, '= pg_shipment_label_create('), 'logged once a label was made');

	foreach (array($ship, $label) as $body) {
		pg_assert_same(1, preg_match("/pg_order_proof_ship_release\([^;]*, ''\);/", $body), 'held again after the write');
	}
}

function test_order_proofs_events_name_nobody()
{
	$proof = array('id' => '5', 'order_id' => '10', 'order_item_id' => '101', 'version' => '2', 'note' => 'n', 'status' => 'changes', 'answered_by' => '0', 'answer_name' => 'Ada', 'answer_note' => 'Bigger', 'answered_at' => '2000');

	pg_assert_same(array('id' => 10, 'order_number' => '1010', 'proof_id' => 5, 'order_item_id' => 101, 'version' => 2, 'state' => 'changes', 'answered_by' => 'buyer'), pg_order_proof_event_payload($proof, 1010));
	pg_assert_same(array('order.proof.sent', 'order.proof.approved', 'order.proof.changes_requested', ''), array_map('pg_order_proof_event', array('sent', 'approved', 'changes', 'replaced')));
}

function test_order_proofs_go_with_the_orders_personal_data()
{
	$rules = pg_privacy_rules_catalogue();

	foreach (array('orders', 'amazon_orders', 'tiktok_shop_orders') as $key) {
		pg_assert_true(in_array('order_item_proofs', $rules[$key]['entries'], true), $key);
		pg_assert_same('orders', end($rules[$key]['entries']), 'the order itself last');
	}

	pg_assert_false(in_array('order_item_proofs', $rules['carts']['entries'], true), 'a cart has none');

	// The files go before the rows are written over.
	$hook = _order_proofs_api_body('fn/privacy.php', '_pg_privacy_erase_apply_order_item_proofs');
	pg_assert_true((strpos($hook, 'pg_order_proof_files_delete(') > 0) && (strpos($hook, 'pg_order_proof_files_delete(') < strpos($hook, '_pg_privacy_erase_write(')));
}
