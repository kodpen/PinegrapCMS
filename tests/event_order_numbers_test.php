<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order, an invoice and a quote are known by their number; the database
 * id is another record's number. Tests that every event which names one by
 * its id gives the number beside it, that a flow offers the number wherever
 * it offers the id, and that the text a turn of an assistant job starts from
 * and the record route Claude reads tell an order's number and amounts
 * (includes/workspace/ai_record_note.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');

// The name the number behind an id has, '' for an id of another kind of
// record and for the marketplace's own order id, which is a number itself.
function event_order_numbers_name($id)
{
	return (preg_match('/^(?:\w+_)?(?:order|invoice|quote|receipt)_id$/D', (string) $id) && ($id !== 'remote_order_id')) ? substr($id, 0, -3) . '_number' : '';
}

function test_event_order_numbers_stand_beside_every_id()
{
	$checked = 0;

	foreach (api_webhook_event_payloads() as $event => $payload) {
		foreach (array_keys($payload['fields']) as $field) {
			$number = event_order_numbers_name($field);

			if ($number !== '') {
				pg_assert_true(isset($payload['fields'][$number]), $event . ' gives ' . $number . ' beside ' . $field);
				$checked++;
			}
		}
	}

	pg_assert_true($checked > 40, 'the events are read');
}

function test_event_order_numbers_are_offered_to_a_flow()
{
	$checked = 0;

	foreach (ws_flow_event_outputs() as $event => $outputs) {
		$labels = array_column($outputs, 'label', 'key');

		foreach (array_keys($labels) as $key) {
			$number = event_order_numbers_name($key);

			if ($number !== '') {
				pg_assert_true(!empty($labels[$number]), $event . ' offers ' . $number . ' beside ' . $key);
				$checked++;
			}
		}
	}

	pg_assert_true($checked > 8, 'the events of a flow are read');
}

function test_event_order_numbers_none_is_null()
{
	pg_assert_same('1729', pg_event_number(1729), 'a text, as in every order event');

	foreach (array(null, false, '', '0', 0) as $none) {
		pg_assert_same(null, pg_event_number($none), 'a cart, a draft, a record that is gone');
	}
}

// Runs the two functions over stand-ins of what reads the database: an order
// 1015 whose number is 1729, and a cart. $script fills $out.
function event_order_numbers_told($script)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_note.php');
	$source = str_replace('require_once(', 'strlen(', pg_test_function_source('ws_ai_record_order_told') . "\n" . pg_test_function_source('ws_ai_record_text'));

	return pg_test_php_run('$source = ' . var_export($source, true) . ";\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function ws_ai_record_numbered($answer, $readable) {
	return $answer + array('order_number' => ($answer['order'] === '<#order:1015>') ? '1729' : null);
}
function ws_ai_money_record($type, $present) {
	return $present + (($type === 'order') ? array('shipping' => '$24.90', 'total' => '$1,221.70', 'total_minor' => 122170, 'prices_include_tax' => false) : array());
}
function ws_assist_fields_text($fields) {
	$lines = array();
	foreach ($fields as $name => $value) { $lines[] = $name . ': ' . $value; }
	return implode("\n", $lines);
}
eval($source);
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');
}

function test_event_order_numbers_in_the_text_of_a_turn()
{
	$run = event_order_numbers_told(<<<'PHP'
$out['order'] = ws_ai_record_text('order', array('tag' => '<#order:1015>', 'fields' => array('status' => 'complete')));
$out['cart'] = ws_ai_record_text('order', array('tag' => '<#order:1016>', 'fields' => array('status' => 'incomplete')));
$out['page'] = ws_ai_record_text('page', array('tag' => '<#page:9>', 'fields' => array('title' => 'About')));
$out['told'] = ws_ai_record_order_told(array('tag' => '<#order:1015>', 'fields' => array('status' => 'complete')));
$out['refused'] = ws_ai_record_order_told(array('error' => 'There is no such record.'));
$out['other'] = ws_ai_record_order_told(array('tag' => '<#page:1015>'));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same("order_number: 1729\nstatus: complete\nshipping: \$24.90\ntotal: \$1,221.70", $run['order'] ?? $run, 'the number and the amounts, no minor units');
	pg_assert_same("order_number: none, it is a cart\nstatus: incomplete\nshipping: \$24.90\ntotal: \$1,221.70", $run['cart'], 'never the id');
	pg_assert_same('title: About', $run['page'], 'another record as it was');
	pg_assert_same(array('order_number' => '1729', 'amounts' => array('shipping' => '$24.90', 'total' => '$1,221.70', 'total_minor' => 122170, 'prices_include_tax' => false)), $run['told'], 'the route tells the amounts as read_record does');
	pg_assert_same(array(), $run['refused'], 'nothing of a record that was refused');
	pg_assert_same(array(), $run['other']);
}

// Every text a job's request starts from is written by the one function, and
// says that the record keeps more.
function test_event_order_numbers_every_text_of_a_job()
{
	foreach (array('ws_assist_start', 'ws_assist_claude_brief', 'ws_assist_followup_brief', 'ws_assist_second_brief_text') as $function) {
		$source = pg_test_function_source($function);
		pg_assert_contains('ws_ai_record_text(', $source, $function);
		pg_assert_contains('ws_ai_record_note(', $source, $function . ' says what was not read');
		pg_assert_false(strpos($source, 'ws_assist_fields_text(') !== false, $function . ' writes no record of its own');
	}
}

function test_event_order_numbers_in_the_record_route()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php');

	$order = ws_api_claude_record_present(array('tag' => '<#order:1015>', 'name' => 'Order #1729', 'order_number' => '1729', 'amounts' => array('total' => '$1.00'), 'note' => 'More is kept.'));
	pg_assert_same('1729', $order['order_number']);
	pg_assert_same('$1.00', $order['amounts']->total);
	pg_assert_same('More is kept.', $order['note']);

	$page = ws_api_claude_record_present(array('tag' => '<#page:9>', 'name' => 'About'));
	pg_assert_same(array(null, null, ''), array($page['order_number'], $page['amounts'], $page['note']));
	pg_assert_same(array_keys(ws_api_claude_record_schema()), array_keys($page), 'declared as it answers');

	// Asked after the permission and the person's own right.
	$route = pg_test_function_source('ws_api_claude_record');
	pg_assert_true(strpos($route, 'ws_ai_record_order_told(') > strpos($route, "isset(\$read['error'])"), 'a refused record tells nothing');
}
