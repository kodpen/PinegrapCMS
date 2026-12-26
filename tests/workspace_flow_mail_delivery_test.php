<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A marketing e-mail in a run a delivery started
 * (includes/workspace/flow_mail_person.php): not sent for an order cancelled,
 * returned whole or no longer delivered, and sent once an order. The reads
 * run on SQLite in a process of its own.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_person.php');

function test_flow_mail_delivery_reason()
{
	$good = array('status' => 'complete', 'returned' => false, 'delivered' => true);
	$run = function ($id, $open, $sent) {
		return array('id' => $id, 'open' => $open, 'sent' => $sent);
	};

	pg_assert_same('', ws_flow_mail_delivery_reason($good, 5, array()));
	pg_assert_contains('cancelled', ws_flow_mail_delivery_reason(array('status' => 'cancelled') + $good, 5, array()));
	pg_assert_contains('returned', ws_flow_mail_delivery_reason(array('returned' => true) + $good, 5, array()));
	pg_assert_contains('no longer', ws_flow_mail_delivery_reason(array('delivered' => false) + $good, 5, array()));
	pg_assert_contains('already went out', ws_flow_mail_delivery_reason($good, 5, array($run(4, false, true))));
	pg_assert_contains('again later', ws_flow_mail_delivery_reason($good, 5, array($run(6, true, false))));
	pg_assert_same('', ws_flow_mail_delivery_reason($good, 5, array($run(6, false, false))), 'a later run that ended without sending');
	pg_assert_same('', ws_flow_mail_delivery_reason($good, 5, array($run(4, true, false))), 'the earlier run gives way, the later one writes');
}

function test_flow_mail_delivery_refusal_reads()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'SQLite is not available here');
		return;
	}

	$out = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
foreach (array(
	'orders (id INTEGER, status TEXT)',
	'order_items (id INTEGER, order_id INTEGER, quantity INTEGER, shipped_quantity INTEGER, saved_for_later INTEGER)',
	'order_returns (id INTEGER, refunded_at INTEGER)',
	'order_return_items (return_id INTEGER, order_item_id INTEGER, quantity INTEGER)',
	'ship_tos (id INTEGER, order_id INTEGER, delivery_date TEXT)',
	'shipping_tracking_numbers (order_id INTEGER, ship_to_id INTEGER, number TEXT, status TEXT, delivered_at INTEGER, source TEXT)',
	'ws_flow_runs (id INTEGER, flow_id INTEGER, status TEXT, subject_type TEXT, subject_id INTEGER, context TEXT)',
	'ws_flow_run_steps (run_id INTEGER, node_id TEXT, status TEXT, result TEXT)',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { global $pdo; $value = $pdo->query($sql)->fetchColumn(); return ($value === false) ? '' : $value; }
function pg_shipment_rows_ready() { return true; }
function pg_returns_ready() { return true; }
function pg_schema_has($table, $column) { return false; }
function ws_flow_run_context($run) { return (array) json_decode((string) $run['context'], true); }
foreach (array('returns.php' => array('pg_return_order_refunded_whole', 'pg_return_order_fully_refunded'), 'order_list.php' => array('pg_order_line_returned_sql', 'pg_order_line_given_back_sql'), 'shipping.php' => array('pg_shipment_date')) as $file => $names) {
	$source = file_get_contents($pg_dir . '/includes/fn/' . $file);
	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $match)) { throw new Exception($name); }
		eval($match[0]);
	}
}
require $pg_dir . '/includes/workspace/flow_mail_person.php';

// Two orders of one contact, both delivered.
$pdo->exec("INSERT INTO orders VALUES (1, 'complete'), (2, 'complete')");
$pdo->exec("INSERT INTO order_items VALUES (10, 1, 2, 0, 0), (20, 2, 1, 0, 0)");
$pdo->exec("INSERT INTO ship_tos VALUES (100, 1, '0000-00-00'), (200, 2, '0000-00-00')");
$pdo->exec("INSERT INTO shipping_tracking_numbers VALUES (1, 100, 'A', 'delivered', 5, 'panel'), (2, 200, 'B', 'delivered', 5, 'panel')");

function run($id, $order, $status, $event = 'order.delivered', $flow = 9)
{
	global $pdo;
	$row = array('id' => $id, 'flow_id' => $flow, 'status' => $status, 'subject_type' => 'contact', 'subject_id' => 7, 'context' => json_encode(array('event' => $event, 'event_payload' => array('id' => $order))));
	$pdo->prepare('INSERT INTO ws_flow_runs VALUES (?, ?, ?, ?, ?, ?)')->execute(array_values($row));
	return $row;
}
function sent($run, $count)
{
	global $pdo;
	$pdo->prepare('INSERT INTO ws_flow_run_steps VALUES (?, ?, ?, ?)')->execute(array($run, 'step2', 'done', json_encode(array('text' => '', 'data' => array('sent' => $count)))));
}

$first = run(1, 1, 'running');
$out = array();
$ask = function ($name, $run) use (&$out) { $out[$name] = ws_flow_mail_delivery_refusal($run, 'step2'); };

$ask('delivered', $first);
run(2, 2, 'waiting');
run(3, 1, 'waiting', 'order.delivered', 8);
sent(2, 1);
$ask('other order, other flow', $first);
$again = run(4, 1, 'waiting');
$ask('again later', $first);
$ask('the later run', $again);
sent(4, 0);
$pdo->exec("UPDATE ws_flow_runs SET status = 'done' WHERE id = 4");
$ask('later one sent nothing', $first);
sent(1, 1);
$ask('already sent', $again);
$pdo->exec('DELETE FROM ws_flow_run_steps');

$pdo->exec("INSERT INTO order_returns VALUES (1, 50)");
$pdo->exec("INSERT INTO order_return_items VALUES (1, 10, 1)");
$ask('a part returned', $first);
$pdo->exec("UPDATE order_return_items SET quantity = 2");
$ask('all returned', $first);
$pdo->exec("DELETE FROM order_return_items");
$pdo->exec("UPDATE shipping_tracking_numbers SET delivered_at = 0, status = 'created' WHERE order_id = 1");
$ask('taken back', $first);
$pdo->exec("UPDATE orders SET status = 'cancelled' WHERE id = 1");
$ask('cancelled', $first);
$ask('another start', run(5, 1, 'running', 'order.created'));

echo json_encode($out);
PHP
	);

	pg_assert_same(array(
		'delivered'               => '',
		'other order, other flow' => '',
		'again later'             => 'The order was marked as delivered again later, and the run of that delivery writes instead.',
		'the later run'           => '',
		'later one sent nothing'  => '',
		'already sent'            => 'This e-mail already went out for the same order, so nothing was sent.',
		'a part returned'         => '',
		'all returned'            => 'Everything in the order was returned, so nothing was sent.',
		'taken back'              => 'The order is no longer marked as delivered, so nothing was sent.',
		'cancelled'               => 'The order was cancelled, so nothing was sent.',
		'another start'           => '',
	), $out);
}

// The e-mail box asks as it runs and as it is tried, for marketing alone.
function test_flow_mail_delivery_refusal_is_asked()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');

	pg_assert_same(2, substr_count($source, 'ws_flow_mail_delivery_refusal($run, (string) $node[\'id\'])'));
}
