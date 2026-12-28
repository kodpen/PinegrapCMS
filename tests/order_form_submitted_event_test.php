<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * form.submitted of a record an order makes
 * (pg_order_complete_line_form_create()): announced once, when the record is
 * created, with its order and line; nothing for a record the line only
 * updates, nor for a second completion of the same order. The source field
 * at every door, its values in the event catalogue, and a flow's condition
 * on it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

foreach (array('watch', 'steps', 'flows', 'flow_anchors', 'flow_conditions', 'flow_catalogue', 'flow_quick') as $order_form_event_test_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $order_form_event_test_file . '.php');
}

// Runs the completion's form functions in a process of its own, over stubs
// that note what is announced and which campaigns start. $script is PHP that
// fills $out. Null when PHP cannot be started again.
function _order_form_event_run($script)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
$GLOBALS['told'] = array();
$GLOBALS['campaigns'] = array();
$GLOBALS['match'] = '';
$GLOBALS['form_page'] = array('id' => '4', 'form_name' => 'Warranty', 'submitter_email' => 0, 'administrator_email' => 0, 'administrator_email_bcc_email_address' => '', 'administrator_email_to_email_address' => '');
class db { public static $con; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function replace_variables($request) { return $request['content']; }
function e($text) { return addslashes((string) $text); }
function escape($text) { return addslashes((string) $text); }
function db($sql) { return true; }
function db_value($sql) { return (strpos($sql, 'FROM forms') !== false) ? $GLOBALS['match'] : ''; }
function db_values($sql) { return array(); }
function db_item($sql) { return (strpos($sql, 'custom_form_pages') !== false) ? $GLOBALS['form_page'] : array(); }
function db_items($sql) { return array(); }
function db_q($sql, $params = array()) { return true; }
function pg_form_page_sql($alias) { return '1'; }
function pg_schema_has($table, $column = '') { return true; }
function pg_record_revisions_forget($id) {}
function generate_form_reference_code() { return 'K4M9QZ'; }
function create_auto_email_campaigns($request) { $GLOBALS['campaigns'][] = $request; }
function pg_announce($event, $data = array(), $options = array()) { $GLOBALS['told'][] = array($event, $data, $options); return 0; }
require $pg_dir . '/includes/fn/order_completion.php';
preg_match('/^function pg_event_number\(.*?^}/ms', file_get_contents($pg_dir . '/includes/fn/events.php'), $m);
eval($m[0]);
$source = file_get_contents($pg_dir . '/includes/fn/order_completion.php');
preg_match('/^function pg_order_complete_line_form_create\(.*?^}/ms', $source, $m);
eval(str_replace(array('mysqli_insert_id(db::$con)', 'pg_order_complete_line_form_create('), array('2210', 'form_create_under_test('), $m[0]));
$line = array('order_item_id' => '91', 'product_id' => '5', 'quantity' => '1', 'submit_form_custom_form_page_id' => '4',
	'submit_form_update' => 1, 'submit_form_update_where_field' => 'reference_code', 'submit_form_update_where_value' => 'X');
$order = array('id' => 40, 'order_number' => 1729, 'user_id' => '', 'contact_id' => '884', 'billing_email_address' => 'ada@example.com');
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');
}

function test_order_form_submitted_event_is_announced_once_with_its_order()
{
	$run = _order_form_event_run(<<<'PHP'
form_create_under_test($line, $order, array(), null, array(), false);
$out['told'] = $GLOBALS['told'];
$out['campaigns'] = count($GLOBALS['campaigns']);
$GLOBALS['told'] = array();
form_create_under_test($line, array('contact_id' => '') + $order, array(), null, array(), false);
$out['nobody'] = $GLOBALS['told'][0][1];
$GLOBALS['told'] = array();
$GLOBALS['form_page'] = array();
form_create_under_test($line, $order, array(), null, array(), false);
$out['no_form'] = $GLOBALS['told'];
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('form.submitted', array(
		'id' => 2210, 'form_id' => 4, 'form_name' => 'Warranty', 'reference_code' => 'K4M9QZ', 'contact_id' => 884,
		'source' => 'order', 'order_id' => 40, 'order_number' => '1729', 'order_item_id' => 91,
	), array())), $run['told'] ?? $run, 'once, with its order and line, heard by the surveys too');
	pg_assert_same(1, $run['campaigns'], 'the profiles start as before');
	pg_assert_same(true, array_key_exists('contact_id', $run['nobody']) && ($run['nobody']['contact_id'] === null), 'no contact');
	pg_assert_same(array(), $run['no_form'], 'no record, nothing announced');
}

// A record that was there already was submitted before: the profiles start
// nothing for it either.
function test_order_form_submitted_event_is_not_announced_for_an_updated_record()
{
	$run = _order_form_event_run(<<<'PHP'
$GLOBALS['match'] = '77';
$out['id'] = pg_order_complete_line_form_update($line, array(), null, '0', false);
$out['told'] = $GLOBALS['told'];
$out['campaigns'] = $GLOBALS['campaigns'];
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('id' => 77, 'told' => array(), 'campaigns' => array()), array('id' => (int) ($run['id'] ?? 0)) + $run);
}

// Of two requests completing one order only the one whose UPDATE changed the
// row goes on to the lines, so the record is made, and announced, once.
function test_order_form_submitted_event_second_completion_announces_nothing()
{
	$run = _order_form_event_run(<<<'PHP'
$GLOBALS['changed'] = 0;
$GLOBALS['lines'] = 0;
function pg_cart_recovery_order_date($id) { return 0; }
function lines_under_test() { $GLOBALS['lines']++; }
preg_match('/^function pg_order_complete\(.*?^}/ms', $source, $m);
eval(str_replace(array('mysqli_affected_rows(db::$con)', 'function pg_order_complete(', 'pg_order_complete_lines('), array('$GLOBALS["changed"]', 'function complete_under_test(', 'lines_under_test('), $m[0]));
$out['number'] = complete_under_test(40, array('order_date' => 1000), array(), array('renewal' => true, 'lines' => array($line)));
$out['lines'] = $GLOBALS['lines'];
$out['told'] = $GLOBALS['told'];
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('number' => null, 'lines' => 0, 'told' => array()), $run);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	pg_assert_same(1, substr_count($source, "pg_announce('form.submitted'"), 'one door in the completion');
	pg_assert_same(1, substr_count($source, '= pg_order_complete_line_form_create('), 'one caller of the create');
}

function test_order_form_submitted_event_says_its_source_at_every_door()
{
	$doors = array(
		'custom_form.php'                           => 'site',
		'includes/fn/submitted_form_writes.php'     => 'panel',
		'includes/api/resources/forms.php'          => 'api',
		'includes/workspace/ai_agenda_kinds.php'    => 'workspace',
		'includes/fn/order_completion.php'          => 'order',
	);

	foreach ($doors as $file => $source) {
		pg_assert_same(1, preg_match("/'contact_id'\s*=> [^\n]*\n\s*'source'\s*=> '" . $source . "'/", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $file . ' says ' . $source);
	}

	// draft is a record saved for later (pg_submitted_form_completed_actions()).
	$sources = array('site', 'draft', 'panel', 'api', 'workspace', 'order');
	pg_assert_same($sources, array_keys(ws_flow_form_sources()), 'the flow editor names each');

	require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/webhook_payloads.php');
	$payload = api_webhook_event_payloads()['form.submitted'];

	foreach ($sources as $source) {
		pg_assert_contains($source . ' (', $payload['fields']['source'][1], 'the catalogue names ' . $source);
	}
}

function test_order_form_submitted_event_condition_on_the_source()
{
	$outputs = array_column(ws_flow_event_outputs()['form.submitted'], null, 'key');
	pg_assert_same(array('source', 'source_text', 'order_id', 'order_number'), array_keys($outputs));
	pg_assert_same(ws_flow_form_sources(), $outputs['source']['values']);

	$graph = array('nodes' => array(array('id' => 'start', 'kind' => 'event', 'label' => 'Sent', 'config' => array('event' => 'form.submitted', 'page_id' => 4))), 'edges' => array());
	$rule = array('type' => 'value', 'ref' => '{{trigger.source}}', 'op' => 'neq', 'value' => 'order');
	$hold = function ($payload) use ($rule, $graph) {
		$context = array('trigger' => 'event', 'event' => 'form.submitted', 'event_payload' => $payload);

		return ws_flow_condition_value_holds($rule, array(WS_STEP_TRIGGER => ws_step_trigger_values($context, true)), $graph);
	};
	$order = $hold(array('id' => 2210, 'source' => 'order', 'order_id' => 40));

	pg_assert_same(false, $order['holds'], 'a record an order made is left out');
	pg_assert_contains(ws_flow_form_sources()['order'], $order['text'], 'said in words');
	pg_assert_same(false, strpos($order['text'], '"order"') !== false, 'not by its key');
	pg_assert_same(true, $hold(array('id' => 2211, 'source' => 'site'))['holds'], 'the site form goes on');
	pg_assert_same(true, $hold(array('id' => 2212))['holds'], 'one announced before the field was there goes on');
}

// The API's flow choices and the quick setup name the values too.
function test_order_form_submitted_event_source_values_reach_the_editors()
{
	$choices = ws_flow_choices(array(
		'steps' => array('events' => array('list' => array('form.submitted' => array('label' => 'A form is submitted', 'filter' => 'page')))),
		'trigger_outputs' => array('kinds' => array(), 'events' => ws_flow_event_outputs()),
	), array());
	$source = array_column($choices['events'][0]['outputs'], null, 'key')['source'];
	pg_assert_same(array_keys(ws_flow_form_sources()), array_column($source['values'], 'key'));

	$start = ws_flow_quick_start('event:form.submitted', array('form.submitted' => array('label' => 'A form', 'when' => 'When a form', 'record' => 'form')), ws_flow_kinds());
	$fields = array_column($start['fields'], null, 'key');
	pg_assert_same(ws_flow_form_sources(), $fields['trigger.source']['values']);
	pg_assert_same(false, isset($fields['trigger.record_id']['values']), 'a value without a list has none');
}

// Staff typing a record in: heard when the form's profiles start, with the
// notifications on and the record complete, and once. The shared create
// announces nothing, so the API and the Workspace, which announce by
// themselves, are not heard twice with the notifications on.
function test_order_form_submitted_event_of_a_typed_record()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$told = array();
$enabled = '1';
function db_value($sql) { return $GLOBALS['enabled']; }
function pg_announce($event, $data = array(), $options = array()) { $GLOBALS['told'][] = array($event, $data, $options); return 0; }
require $pg_dir . '/includes/fn/submitted_form_writes.php';
$out = array(
	pg_submitted_form_typed_announce('4', 2210, 'Warranty', 'K4M9QZ', true, false),
	pg_submitted_form_typed_announce('4', 2210, 'Warranty', 'K4M9QZ', false, true),
);
$enabled = '0';
$out[] = pg_submitted_form_typed_announce('4', 2210, 'Warranty', 'K4M9QZ', true, true);
$enabled = '1';
$out[] = pg_submitted_form_typed_announce('4', 2210, 'Warranty', 'K4M9QZ', true, true);
echo json_encode(array($out, $told));
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(array(false, false, false, true), array(array('form.submitted', array(
			'id' => 2210, 'form_id' => 4, 'form_name' => 'Warranty', 'reference_code' => 'K4M9QZ', 'contact_id' => null, 'source' => 'panel',
		), array('listeners' => false)))), $run, 'quiet, saved for later, form off: nobody; else once, no survey to the member of staff');
	}

	$create = pg_test_function_source('pg_submitted_form_create');
	pg_assert_true($create !== '', 'the shared create was read');
	pg_assert_false(strpos($create, 'pg_announce') !== false, 'the shared create announces nothing');
	pg_assert_false(strpos(pg_test_function_source('pg_send_custom_form_notifications'), 'pg_announce') !== false, 'nor do the notification e-mails');

	foreach (array('includes/api/resources/forms.php', 'includes/workspace/ai_agenda_kinds.php') as $file) {
		pg_assert_same(1, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), "pg_announce('form.submitted'"), $file . ' announces once');
	}

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_submitted_form.php');
	pg_assert_same(1, substr_count($screen, 'pg_submitted_form_typed_announce('), 'the screen announces once');
	pg_assert_true(strpos($screen, 'pg_typed_fee_write(') < strpos($screen, 'pg_submitted_form_typed_announce('), 'after its fee is written');
}

// A record saved for later says draft once it is finished, whether its
// sender finished it ($finish) or staff completed it in the panel.
function test_order_form_submitted_event_of_a_finished_draft()
{
	$run = pg_test_php_run(<<<'PHP'
$told = array();
function db_value($sql) { return (strpos($sql, 'form_name') !== false) ? 'Warranty' : 'K4M9QZ'; }
function pg_form_finish_staff_fee($page_id, $form_id, $contact_id) { return null; }
function pg_form_finish_send($page_id, $form_id, $finish) { return true; }
function pg_send_custom_form_notifications($page_id, $form_id, $contact_id = 0, $require = false) { return true; }
function pg_application_entry_record($page_id, $form_id) {}
function pg_announce($event, $data = array(), $options = array()) { $GLOBALS['told'][] = array($event, $data['source'] ?? '', $data['contact_id']); return 0; }
preg_match('/^function pg_submitted_form_completed_actions\(.*?^}/ms', file_get_contents($pg_dir . '/includes/fn/submitted_form_list_edit.php'), $m);
eval($m[0]);
pg_submitted_form_completed_actions(4, 2210, 884, array('contact_id' => 884, 'outcome' => ''));
pg_submitted_form_completed_actions(4, 2210, 0);
echo json_encode($told);
PHP
	);

	if ($run !== null) {
		pg_assert_same(array(array('form.submitted', 'draft', 884), array('form.submitted', 'draft', null)), $run, 'its sender, then staff');
	}
}
