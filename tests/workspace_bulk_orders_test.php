<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one job for many orders as a card of rows
 * (includes/workspace/bulk_orders.php): what is asked for, a row that fails,
 * a run that is killed and carried on by another process, a row corrected,
 * and what a card of orders is kept out of.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_twins.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');

// One request over the shared database file; null where PHP cannot be started.
function pg_test_bulk_orders_run($file, $rows, $dies = '')
{
	if (!function_exists('exec') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, __DIR__ . '/helpers/bulk_orders_run.php', $file, json_encode($rows), $dies))) . ' 2>&1', $lines, $code);

	if ($dies !== '') {
		pg_assert_same(3, $code, implode("\n", $lines));

		return array();
	}

	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran;
}

// A file of its own for one card.
function pg_test_bulk_orders_file()
{
	$file = tempnam(sys_get_temp_dir(), 'pgbo');
	unlink($file);

	return $file;
}

function pg_test_bulk_orders_card($rows)
{
	$spec = array('type' => 'order', 'action' => 'update', 'scope' => 'work', 'operation' => 'run', 'field' => '', 'fields' => array(), 'rows' => array());

	foreach ($rows as $at => $row) {
		$fields = array();

		foreach ($row[2] ?? array() as $name => $value) {
			$fields[] = array('name' => $name, 'from' => null, 'to' => $value);
		}

		$spec['rows'][$at + 1] = array('id' => $row[0], 'number' => (string) $row[0], 'action' => $row[1], 'fields' => $fields, 'total' => 1000);
	}

	return $spec;
}

function test_ws_bulk_orders_asked()
{
	pg_assert_same(array('invoice', 'label'), ws_bulk_orders_asked(array('operation' => 'run', 'value' => 'label, invoice'))['actions'], 'in the order they are worked');
	pg_assert_same(array('ship'), ws_bulk_orders_asked(array('operation' => 'run', 'value' => array('ship')))['actions']);

	foreach (array(array('operation' => 'run', 'value' => 'edocument'), array('operation' => 'run', 'value' => ''), array('operation' => 'set', 'value' => 'ship'), array('operation' => 'run', 'value' => 'ship', 'action' => 'delete')) as $bulk) {
		pg_assert_true(ws_bulk_orders_asked($bulk)['error'] !== '', json_encode($bulk));
	}
}

function test_ws_bulk_orders_is_a_card_of_rows()
{
	pg_assert_true(in_array('order', ws_bulk_types(), true));
	pg_assert_false(in_array('order', ws_bulk_create_types(), true), 'an order is not made in bulk');
	pg_assert_true(ws_bulk_work_is(array('type' => 'order')));
	pg_assert_true(ws_bulk_work_row_is(array('record_type' => 'order', 'action' => 'bulk')));
	pg_assert_contains("(\$by_kind !== '') && (\$type === 'order') && (\$action === 'bulk')", pg_test_function_source('ws_change_apply'), 'never by a job, an application or a tier');
	pg_assert_false(ws_bulk_work_leave_may(array(), pg_test_bulk_orders_card(array(array(7, 'ship')))), 'never by a leave to apply');
}

function test_ws_bulk_orders_failed_row_holds_no_other()
{
	$file = pg_test_bulk_orders_file();
	$ran = pg_test_bulk_orders_run($file, array(array(12, 'invoice'), array(13, 'invoice'), array(66, 'label'), array(14, 'invoice')));

	if ($ran !== null) {
		pg_assert_same('applied', $ran['status']);
		pg_assert_same(array('12:invoice', '14:invoice'), $ran['did']);
		pg_assert_same(array('failed', 'No stock.'), $ran['rows'][2]);
		pg_assert_same('failed', $ran['rows'][3][0], 'an order the person may not change');
		pg_assert_same('#1013: No stock.', $ran['errors'][0], 'the list names the order');
		unlink($file);
	}
}

function test_ws_bulk_orders_killed_run_is_carried_on()
{
	$rows = array(array(12, 'invoice'), array(12, 'label'), array(14, 'invoice'), array(14, 'label'), array(15, 'ship'), array(16, 'invoice'));
	$all = array('12:invoice', '12:label', '14:invoice', '14:label', '15:ship', '16:invoice');

	foreach (array('after:14:invoice' => array(3, 'done', $all), 'before:14:invoice' => array(3, 'failed', array_values(array_diff($all, array('14:invoice')))),
		'after:12:label' => array(2, 'done', $all), 'before:12:label' => array(2, 'lost', array_values(array_diff($all, array('12:label')))),
		'after:15:ship' => array(5, 'lost', $all), 'after:16:invoice' => array(6, 'done', $all)) as $dies => $want) {
		$file = pg_test_bulk_orders_file();

		if (pg_test_bulk_orders_run($file, $rows, $dies) === null) {
			return;
		}

		$ran = pg_test_bulk_orders_run($file, $rows);
		pg_assert_same($want[2], $ran['did'], $dies . ': every other row once, none twice');
		pg_assert_same($want[1], $ran['rows'][$want[0]][0], $dies);
		pg_assert_same('applied', $ran['status'], $dies);
		unlink($file);
	}
}

function test_ws_bulk_orders_correction_takes_one_row()
{
	$card = pg_test_bulk_orders_card(array(array(7, 'ship', array('address_id' => 3)), array(7, 'label', array('address_id' => 3)), array(8, 'ship', array('address_id' => 4))));
	$parts = ws_change_twin_parts(array('id' => 1, 'record_type' => 'order', 'action' => 'bulk', 'record_id' => 0, 'fields' => json_encode($card), 'snapshot' => '{}'));
	$new = ws_change_twin_parts(array('id' => 2, 'record_type' => 'order', 'action' => 'ship', 'record_id' => 7, 'fields' => json_encode(array(
		array('name' => 'address_id', 'from' => null, 'to' => 3), array('name' => 'ship_date', 'from' => null, 'to' => '2026-12-28'))), 'snapshot' => '{}'));
	$met = array();

	foreach ($parts as $key => $part) {
		$met[$key] = ws_change_twin_same($part, reset($new), false);
	}

	pg_assert_same(array(1 => true, 2 => false, 3 => false), $met, 'the row corrected leaves, the others stay');
	pg_assert_false(ws_change_twin_same($parts[1], reset($new), true), 'done as it was, it is not the same work');
}

function test_ws_bulk_orders_no_way_back()
{
	$types = ws_change_types();
	$row = function ($rows) {
		return array('record_type' => 'order', 'action' => 'bulk', 'record_id' => 0, 'fields' => json_encode(pg_test_bulk_orders_card($rows)));
	};

	pg_assert_true(ws_change_no_way_back($row(array(array(7, 'ship'), array(7, 'invoice'))), $types));

	$spec = pg_test_bulk_orders_card(array(array(7, 'invoice'), array(8, 'label')));
	pg_assert_true(strpos(ws_bulk_orders_warning($spec, array()), ws_order_document_way_back('invoice')) !== false);
	pg_assert_same(ws_order_document_way_back('label'), ws_bulk_orders_warning($spec, array('rows' => array(1 => array('done', '')))), 'of the steps still waiting');

	// The question of a row's own press: its own step's, and none for a row done.
	$shown = array(array('row' => 1, 'state' => ''), array('row' => 2, 'state' => 'done'), array('row' => 0, 'state' => 'refused'));
	$rows = ws_bulk_orders_rows_for(array('id' => 1, 'role' => 0, 'ecommerce' => true), array('requested_by' => 1, 'record_type' => 'order', 'record_id' => 0), $spec, $shown, true);

	pg_assert_same(3, count($rows));
	pg_assert_same(array(), ws_bulk_orders_rows_for(array('id' => 1, 'role' => 3), array('requested_by' => 1, 'record_type' => 'order', 'record_id' => 0), $spec, $shown, true), 'nothing without the orders right');
	pg_assert_same(ws_order_document_way_back('invoice'), $rows[0]['asks'] ?? '');
	pg_assert_false(isset($rows[1]['asks']) || isset($rows[2]['asks']));
	pg_assert_contains("'asks' => 1", pg_test_function_source('ws_changes_map'), 'and reaches the card');
}

function test_ws_bulk_orders_summary_without_amounts()
{
	$spec = pg_test_bulk_orders_card(array(array(7, 'invoice'), array(7, 'label'), array(8, 'invoice')));
	$short = ws_bulk_work_summary($spec, 3, false);

	pg_assert_true(strpos($short, '(2)') !== false, $short);
	pg_assert_false(strpos($short, ws_money_out(2000)) !== false, 'no amount for readers who may not open orders');
	pg_assert_true(strpos(ws_bulk_work_summary($spec, 3), ws_money_out(2000)) !== false, 'an order\'s total once');
}

function test_ws_bulk_orders_refusal()
{
	pg_assert_true(ws_bulk_work_refusal(array('type' => 'order', 'filter' => array('paid' => true)), array(), array()) !== '', 'without orders:read');
	pg_assert_same('', ws_bulk_work_refusal(array('type' => 'order', 'filter' => array('paid' => true)), array(), array('orders:read')));
	pg_assert_true(ws_bulk_work_refusal(array('type' => 'order', 'ids' => array(7, 8)), array('order:7'), array('orders:read')) !== '', 'an id it did not read');
	pg_assert_same('', ws_bulk_work_refusal(array('type' => 'order', 'ids' => array(7)), array('order:7'), array('orders:read')));
}

// A kind's rules are given when a request is about it (ai_change_kinds.php).
function test_ws_bulk_orders_guide_given_when_asked()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_kinds.php');

	$kinds = ws_ai_change_kinds_named('Fatura kes ve etiketle: bugünün ödenen siparişleri', ws_change_types());

	pg_assert_true(in_array('order', ws_ai_change_kinds_bulk($kinds), true), 'the tool holds them from the start');
	pg_assert_contains("\$has('order') ? ws_bulk_orders_guide()", pg_test_function_source('ws_bulk_guide'), 'and another request gets them with its first call');
}

// The ids of a search that was cut are not all the orders asked for.
function test_ws_bulk_orders_a_cut_search_is_told()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reach.php');

	$page = array('type' => 'order', 'ids' => array(7, 8), 'query' => null, 'total' => 40);
	$bulk = array('type' => 'order', 'action' => 'update', 'operation' => 'run', 'value' => 'invoice', 'ids' => '8,7');

	pg_assert_same($page, ws_bulk_page_named(array('bulk_pages' => array($page)), $bulk), 'without a scope too');
	pg_assert_same(null, ws_bulk_page_named(array('bulk_pages' => array($page)), array('ids' => '7') + $bulk), 'one order of the page');
	pg_assert_same(array('scope' => 'filter', 'total' => 40), ws_bulk_page_reach(array(), $bulk, $page), 'a filter reaches them all');
	pg_assert_same('', ws_bulk_page_reach(array(), $bulk, array('query' => 'Yilmaz') + $page)['scope'], 'a name no filter holds');
	pg_assert_same('', ws_bulk_search_told(array('order')), 'and no scope search is offered');
}

// The addresses of the orders the next test asks about: 7 has two, 8 one.
function pg_test_bulk_orders_addresses($order_id)
{
	return ($order_id === 7) ? array(array('id' => 31), array('id' => 32)) : array(array('id' => 41));
}

// A tracking number is of one address's parcel: never told to the others.
function test_ws_bulk_orders_tracking_number_of_one_address()
{
	eval(str_replace(array('function ws_bulk_orders_fields(', 'ws_order_ship_addresses('), array('function pg_test_bulk_orders_fields(', 'pg_test_bulk_orders_addresses('), pg_test_function_source('ws_bulk_orders_fields')));

	$parcels = array(array('number' => 'TR100'));

	pg_assert_same(array(array('address_id' => 31, 'ship_date' => '2026-12-28'), array('address_id' => 32, 'ship_date' => '2026-12-28')), pg_test_bulk_orders_fields('ship', 7, array('ship_date' => '2026-12-28')), 'a day is of every address');
	pg_assert_same(array(array('parcels' => $parcels)), pg_test_bulk_orders_fields('ship', 7, array('parcels' => $parcels)), 'one row that names no address, which the order\'s own check refuses');
	pg_assert_contains('address_id', ws_order_ship_refusal('complete', array(array('id' => 31), array('id' => 32)), array('parcels' => $parcels), '2026-12-28'));
	pg_assert_same(array(array('address_id' => 32, 'parcels' => $parcels)), pg_test_bulk_orders_fields('ship', 7, array('address_id' => 32, 'parcels' => $parcels)));
	pg_assert_same(2, count(pg_test_bulk_orders_fields('ship', 7, array('parcels' => array()))), 'no number, nothing to mix up');
	pg_assert_same(2, count(pg_test_bulk_orders_fields('label', 7, array('parcels' => $parcels))), 'a label takes no number');
	pg_assert_same(array(array('parcels' => $parcels)), pg_test_bulk_orders_fields('ship', 8, array('parcels' => $parcels)));
}

// One order asked for, or the last one waiting: Apply asks as its row does.
function test_ws_bulk_orders_one_row_is_asked_about_too()
{
	$spec = pg_test_bulk_orders_card(array(array(7, 'invoice'), array(8, 'invoice')));

	pg_assert_contains('This does 2 step', ws_bulk_work_present($spec, array())['confirm']);
	pg_assert_same('This does 1 step on orders, one after another, and none of them is undone from here. Go on?', ws_bulk_work_present($spec, array('rows' => array(1 => array('done', ''))))['confirm']);
	pg_assert_same('', ws_bulk_work_present($spec, array('rows' => array(1 => array('done', ''), 2 => array('done', ''))))['confirm'], 'nothing waits');
	pg_assert_same('', ws_bulk_work_present(array('type' => 'task', 'action' => 'create', 'rows' => array(1 => array('id' => 0, 'fields' => array()))), array())['confirm'], 'one task, which Undo takes back');
}

function pg_test_bulk_orders_found($sql)
{
	$order = array('id' => 7, 'order_number' => '1007', 'billing_first_name' => 'Ana', 'billing_last_name' => '', 'billing_company' => '', 'total' => 2495, 'base_total' => 2745, 'charged_currency' => 'EUR');

	return array($order, array('id' => 8, 'total' => 4995, 'base_total' => 4995, 'charged_currency' => '') + $order);
}

// The invoice of an order charged in euros is in euros; the heading adds the
// orders up in the shop's currency.
function test_ws_bulk_orders_row_names_the_orders_own_money()
{
	eval(str_replace(array('function ws_bulk_orders_find(', 'db_items(', 'ws_order_money_out($row,'), array('function pg_test_bulk_orders_find(', 'pg_test_bulk_orders_found(', 'pg_test_bulk_orders_money($row,'), pg_test_function_source('ws_bulk_orders_find')));
	$orders = pg_test_bulk_orders_find(array('ids' => array(7, 8)), 50)['orders'];

	pg_assert_same(array(2745, 4995), array_column($orders, 'total'));
	pg_assert_contains('EUR 2495', ws_bulk_orders_does('invoice', $orders[7], array()));
	pg_assert_contains('base 4995', ws_bulk_orders_does('invoice', $orders[8], array()));
}

function pg_test_bulk_orders_money($row, $minor)
{
	return (($row['charged_currency'] === '') ? 'base' : $row['charged_currency']) . ' ' . $minor;
}
