<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A flow that writes to the person of a calendar reservation
 * (includes/workspace/flow_mail_person.php): an order's lines for one date
 * each start a run, and the same words go out once. The reads run on SQLite
 * in a process of its own.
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

function test_flow_box_tells_places()
{
	$graph = array('nodes' => array(
		array('id' => 'plain', 'config' => array('subject' => 'Tomorrow: {{record_title}}', 'body' => 'Start: {{trigger.start_at}}')),
		array('id' => 'counted', 'config' => array('body' => 'Places: {{trigger.quantity}}')),
		array('id' => 'places', 'config' => array('body' => 'Places: {{trigger.places}}')),
		array('id' => 'default', 'config' => array('body' => 'Places: {{trigger.quantity|1}}')),
		array('id' => 'campaign', 'config' => array('body' => 'Places: ^^quantity^^')),
		array('id' => 'template', 'config' => array('params' => array('1' => '{{trigger.quantity}}'))),
		array('id' => 'through', 'config' => array('body' => 'Hello {{node.counted.text}}')),
		array('id' => 'circle', 'config' => array('body' => '{{node.circle.text}} {{node.gone.text}}')),
	));

	foreach (array('plain' => false, 'counted' => true, 'places' => true, 'default' => true, 'campaign' => true, 'template' => true, 'through' => true, 'circle' => false, 'gone' => false) as $id => $expected) {
		pg_assert_same($expected, ws_flow_box_tells_places($graph, $id), $id);
	}
}

function test_flow_reservation_told_once_for_a_date_of_an_order()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'SQLite is not available here');
		return;
	}

	$out = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE ws_flow_runs (id INTEGER, flow_id INTEGER, subject_type TEXT, subject_id INTEGER, context TEXT)');
$pdo->exec('CREATE TABLE ws_flow_run_steps (run_id INTEGER, node_id TEXT, status TEXT, result TEXT)');
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function ws_flow_run_context($run) { return (array) json_decode((string) $run['context'], true); }
require $pg_dir . '/includes/workspace/flow_mail_person.php';

function run($id, $about = array(), $event = 'calendar_event.reserved', $flow = 9)
{
	global $pdo;
	$row = array('id' => $id, 'flow_id' => $flow, 'subject_type' => 'contact', 'subject_id' => 7,
		'context' => json_encode(array('event' => $event, 'event_payload' => $about + array('id' => 1, 'recurrence_number' => 0, 'order_id' => 24, 'quantity' => 1))));
	$pdo->prepare('INSERT INTO ws_flow_runs VALUES (?, ?, ?, ?, ?)')->execute(array_values($row));
	return $row;
}
function sent($run, $data, $status = 'done')
{
	global $pdo;
	$pdo->exec('DELETE FROM ws_flow_run_steps WHERE run_id = ' . $run);
	$pdo->prepare('INSERT INTO ws_flow_run_steps VALUES (?, ?, ?, ?)')->execute(array($run, 'step2', $status, json_encode(array('text' => '', 'data' => $data))));
}
$graph = array('nodes' => array(array('id' => 'step2', 'config' => array('body' => 'See you tomorrow'))));
$counted = array('nodes' => array(array('id' => 'step2', 'config' => array('body' => '{{trigger.quantity}} places'))));
$out = array();
$ask = function ($name, $run, $with = null) use (&$out, $graph) { $out[$name] = (ws_flow_reservation_told_line($run, $with ?: $graph, 'step2') !== ''); };

$first = run(1);
$second = run(2);
$ask('nothing sent yet', $first);
sent(1, array('sent' => 1), 'failed');
$ask('the other failed', $second);
sent(1, array('sent' => 0));
$ask('the other sent nothing', $second);
sent(1, array('sent' => 1));
$ask('sent', $second);
$ask('its own message', $first);
$ask('places told', $second, $counted);
$ask('another date', run(3, array('recurrence_number' => 2)));
$ask('another event', run(4, array('id' => 5)));
$ask('another order', run(5, array('order_id' => 25)));
$ask('another flow', run(6, array(), 'calendar_event.reserved', 8));
$ask('another start', run(7, array(), 'order.created'));
$ask('no order', run(8, array('order_id' => 0)));
sent(1, array('sent' => 0, 'emailed' => 1));
$ask('an e-mail in place of WhatsApp', $second);

echo json_encode($out);
PHP
	);

	pg_assert_same(array(
		'nothing sent yet'               => false,
		'the other failed'               => false,
		'the other sent nothing'         => false,
		'sent'                           => true,
		'its own message'                => false,
		'places told'                    => false,
		'another date'                   => false,
		'another event'                  => false,
		'another order'                  => false,
		'another flow'                   => false,
		'another start'                  => false,
		'no order'                       => false,
		'an e-mail in place of WhatsApp' => true,
	), $out);
}

// The box asks as it runs and as it is tried.
function test_flow_reservation_told_is_asked()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');

	pg_assert_same(2, substr_count($source, 'ws_flow_reservation_told_line($run, $graph, (string) $node[\'id\'])'));
}
