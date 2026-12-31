<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a change applied at its scheduled time, or by a flow's
 * change box, had to say (includes/workspace/change_said_line.php): it is
 * kept with the change and stands under its line in the channel, each
 * sentence by the reader's own right; no message, bell line or value handed
 * to another box holds it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// Runs the product's own ws_scheduled_change() on a booking (7) whose write
// names an order, in channel $row['channel_id'] (0 for none), then $call. The
// readers: 1 set the change up and holds no right for orders, 2 reads bookings
// and orders, 3 bookings alone, 4 orders alone. Answers $call's value, the
// messages posted, the Site Log's lines, the notices and the changes kept.
function workspace_said_line_test_run($call, $before = '')
{
	$code = '';

	foreach (array('ws_scheduled_change', 'ws_change_notice_lines', 'ws_change_right_held', 'ws_change_right_narrowed', 'ws_change_asker_reads', 'ws_change_sees', 'ws_change_values_read') as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	// The two files of the sentences are the real ones; the others are not read.
	$code = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR(?![^\n]*change_said)[^\n]*\n/m', '', $code);
	$file = PG_FUNCTIONS_DIR . '/includes/workspace/change_said_line.php';
	preg_match_all('/\b((?:ws|pg)_\w+)\(/', $code . pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_said.php') . (is_file($file) ? pg_test_read_source($file) : ''), $called);

	$result = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/includes/fn/site_keeper_number.php"; require $pg_dir . "/includes/workspace/change_said.php";' . "\n" . <<<'PHP'
define('WS_MESSAGE_MAX', 5000);
class db { public static $con = null; }
$order = 'Its unpaid order #1042 was cancelled too.';
$loose = '';
$posts = true;
$unread = 0;
$posted = $logged = $told = $kept = array();
$people = array(1 => array('ecommerce' => false, 'bookings' => true), 2 => array('ecommerce' => true, 'bookings' => true), 3 => array('ecommerce' => false, 'bookings' => true), 4 => array('ecommerce' => true, 'bookings' => false));
foreach ($people as $id => $person) { $people[$id] += array('id' => $id, 'role' => 3); }
function lang($text) { if (!is_array($text)) { return $text; } foreach (array_values((array) $text['vars']) as $at => $value) { $text['string'] = str_replace('{var:' . ($at + 1) . '}', $value, $text['string']); } return $text['string']; }
function e($text) { return (string) $text; }
function db($sql) { return true; }
function db_q($sql, $params = array()) {
	global $kept;
	if (strpos($sql, 'INSERT INTO ws_ai_changes') !== false) {
		preg_match('/\(([^()]+)\)\s*VALUES/', $sql, $names);
		preg_match('/VALUES \((.*)\)$/s', trim($sql), $values);
		$row = array('id' => count($kept) + 5);
		$given = array_map('trim', explode(',', $values[1]));
		foreach (array_map('trim', explode(',', $names[1])) as $at => $name) { $row[$name] = ($given[$at] === '?') ? array_shift($params) : trim($given[$at], "'"); }
		$kept[$row['id']] = $row;
	}
	return true;
}
function db_items($sql) { global $kept; return array_values(array_filter($kept, function ($row) use ($sql) { return preg_match('/decision_message_id IN \([^)]*\b' . $row['decision_message_id'] . '\b/', $sql) === 1; })); }
function db_value($sql) { global $kept, $unread; return (strpos($sql, 'ws_inbox') !== false) ? $unread : (preg_match("/id = '([0-9]+)'/", $sql, $m) ? $kept[(int) $m[1]]['snapshot'] : 0); }
function log_activity($text) { $GLOBALS['logged'][] = $text; }
function ws_changes_ready() { return true; }
function ws_record_kinds() { return array('order' => array('right' => 'ecommerce', 'scope' => 'orders:read', 'change' => 'order'), 'booking' => array('right' => '', 'scope' => 'bookings:read', 'change' => '')); }
function ws_change_types() { return array('booking' => array('label' => 'Booking', 'right' => '', 'tag' => 'booking', 'fields' => array()), 'order' => array('label' => 'Order', 'right' => 'ecommerce', 'tag' => 'order', 'fields' => array())); }
function ws_change_allowed($viewer, $type, $id = 0) { return !empty($viewer['bookings']); }
function ws_changes_input() { return array('ok' => true, 'error' => '', 'rows' => array(array('action' => 'update', 'fields' => array(array('name' => 'status', 'from' => 'confirmed', 'to' => 'cancelled'))))); }
function ws_change_record() { return array('id' => 7, 'status' => 'confirmed'); }
function ws_order_booking_unasked($fields) { return $fields; }
function ws_order_restock_unasked($fields) { return $fields; }
function ws_change_record_name() { return 'Ann'; }
function ws_change_write($viewer, $type, $action, $record, $values, $as_job = false) {
	$text = $GLOBALS['order'];
	return array('ok' => true, 'error' => '', 'id' => 7, 'notice' => trim($text . "\n" . $GLOBALS['loose']), 'kinds' => ws_change_said_kinds($text, array('booking' => 7, 'order' => 0)));
}
function ws_channel($id) { return array('id' => (int) $id, 'kind' => 'public', 'name' => 'general'); }
function ws_can_post_channel() { return $GLOBALS['posts']; }
function ws_change_decision_named() { return true; }
function ws_scheduled_change_said() { return array('body' => 'Booking #7: cancelled.', 'text' => 'Booking #7 changed'); }
function ws_flow_unread_turned_on() { return ''; }
function ws_off_sale_said() { return ''; }
function ws_ways_in_after() { return ''; }
function ws_message_send($viewer, $channel, $body, $more) { $GLOBALS['posted'][] = $body; return array('ok' => true, 'message_id' => 11); }
function ws_notify($id, $kind, $data) { $GLOBALS['told'][] = array($id, $kind, $data); return 1; }
PHP
	. "\n" . $before . "\n" . $code . '$quiet = ' . var_export(implode(' ', array_unique($called[1])), true) . ";\n" . <<<'PHP'
// Every other function of the site answers with nothing.
$lists = array('ws_assist_tr_kinds', 'ws_ai_tw_undone', 'ws_bulk_work_types', 'ws_change_channel_read', 'ws_change_place_gated', 'ws_change_record_gated', 'ws_ai_bk_scopes', 'ws_change_site_lines');
foreach (explode(' ', $quiet) as $name) { if (($name !== '') && (strpos($name, 'ws_change_said_') !== 0) && !function_exists($name)) { eval('function ' . $name . '() { return ' . (in_array($name, $lists, true) ? 'array()' : 'null') . '; }'); } }
$run = function ($channel = 3) { global $people; return ws_scheduled_change($people[1], array('id' => 2, 'name' => 'Nightly', 'channel_id' => $channel, 'message_id' => 0), array('type' => 'change', 'record' => 'booking', 'action' => 'update', 'id' => 7, 'fields' => array('status' => 'cancelled'))); };
$line = function ($id, $row = array()) { global $people; return array_column(ws_change_said_lines_map($people[$id], array($row + array('id' => 11, 'kind' => 'decision', 'locked' => 1, 'deleted_at' => 0, 'channel_id' => 3)))[11] ?? array(), 'text'); };
PHP
		. "\n" . '$out = (function () use ($people, $run, $line) { global $posts, $unread, $loose, $order, $kept; ' . $call . ' })();
echo json_encode(array("out" => $out, "posted" => $posted, "logged" => $logged, "told" => $told, "kept" => array_values($kept)));');

	if (is_array($result)) {
		pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));
	}

	return $result;
}

// Everybody in the channel reads the line; what stands under it is read by
// who reads orders too, and by who set the change up.
function test_workspace_said_line_by_each_right()
{
	$ran = workspace_said_line_test_run('$done = $run(); return array($done, $line(1), $line(2), $line(3), $line(4));');

	if ($ran === null) {
		return;
	}

	$order = 'Its unpaid order #1042 was cancelled too.';
	$general = 'The change was applied. The person who set it up sees the details here.';
	pg_assert_same(array($order), $ran['out'][1], 'who set it up reads it whole, as on a card');
	pg_assert_same(array($order), $ran['out'][2], 'a reader with the orders right');
	pg_assert_same(array($general), $ran['out'][3], 'one without it');
	pg_assert_same(array($general), $ran['out'][4], 'and one who may not open the booking');
	pg_assert_same(array('Booking #7: cancelled.'), $ran['posted'], 'the message holds none of it');
	pg_assert_false(strpos($ran['out'][0]['text'], '1042'), 'nor does the run\'s sentence, which {{result}} gives');
	pg_assert_contains('1042', $ran['logged'][0], 'the Site Log keeps it');
}

// It is kept once, with a change of its own the line is found by.
function test_workspace_said_line_is_kept_with_a_change()
{
	$ran = workspace_said_line_test_run('$run(); $order = ""; $run(); return null;');

	if ($ran === null) {
		return;
	}

	pg_assert_same(1, count($ran['kept']), 'a write that said nothing keeps none');
	$row = $ran['kept'][0];
	pg_assert_same(array('0', '0', '3', '11', '1', '1', 'booking', '7', 'applied'), array_map('strval', array($row['request_id'], $row['message_id'], $row['channel_id'], $row['decision_message_id'], $row['requested_by'], $row['decided_by'], $row['record_type'], $row['record_id'], $row['status'])));
	$kept = json_decode($row['snapshot'], true);
	pg_assert_same(array('booking' => 7, 'order' => 0), $kept['said'][0]['kinds']);
	pg_assert_same(1, $kept['said_for']);
	pg_assert_same('Nightly', $kept['scheduled'], 'an application without the scope is told whose words the line had');
}

// A sentence no writer gave a kind is read by who set the change up alone.
function test_workspace_said_line_without_a_kind()
{
	$ran = workspace_said_line_test_run('$loose = "Loose words."; $run(); return array($line(1), $line(2));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('Its unpaid order #1042 was cancelled too.', 'Loose words.'), $ran['out'][0]);
	pg_assert_same(array('Its unpaid order #1042 was cancelled too.', 'The change was applied. The person who set it up sees the details here.'), $ran['out'][1]);
}

// Only a locked decision that stands is looked up.
function test_workspace_said_line_other_messages()
{
	$ran = workspace_said_line_test_run('$run(); return array($line(2, array("kind" => "message")), $line(2, array("locked" => 0)), $line(2, array("deleted_at" => 5)));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array(), array(), array()), $ran['out']);
}

// Who set it up is told in the bell, with no sentence, and once until read.
function test_workspace_said_line_bell()
{
	$ran = workspace_said_line_test_run('$run(); $unread = 4; $run(); $unread = 0; $order = ""; $run(); return null;');

	if ($ran === null) {
		return;
	}

	pg_assert_same(1, count($ran['told']));
	pg_assert_same(array(1, 'change_said'), array_slice($ran['told'][0], 0, 2));
	pg_assert_same(array('channel_id' => 3, 'message_id' => 11, 'actor_id' => 0), $ran['told'][0][2]);

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_said_line.php');
	$said = ws_change_said_inbox_describe(array('id' => 3, 'kind' => 'public', 'name' => 'general'), array('channel_id' => 3, 'message_id' => 11), '#general', '/pinegrap/');
	pg_assert_same(lang('A change you set up was applied'), $said['title']);
	pg_assert_contains('#general', $said['body']);
	pg_assert_same('/pinegrap/workspace.php?channel=3&message=11', $said['url']);
	pg_assert_contains("case 'change_said':", pg_test_function_source('ws_inbox_describe'));
	pg_assert_same('', ws_notice_tool_kinds()['change_said'] ?? null, 'counted on its channel\'s row');
}

// A box with no channel tells its owner in its own result. What it hands to
// another box, whose post or e-mail others read, holds no sentence.
function test_workspace_said_line_box_without_a_channel()
{
	$ran = workspace_said_line_test_run('$done = $run(0); $posts = false; return array($done, $run(3));');

	if ($ran === null) {
		return;
	}

	$done = $ran['out'][0];
	pg_assert_contains('1042', $done['text']);
	pg_assert_same('“Ann” changed ()', $done['own']);
	pg_assert_same(array(), $ran['posted']);
	pg_assert_same(array(), $ran['kept']);
	pg_assert_same(array(), $ran['told']);
	pg_assert_false(strpos(json_encode($ran['out'][1]), '1042'), 'a channel that takes no message: the Site Log alone');

	$data = ws_step_result_data('change', array(), $done);
	pg_assert_same(7, $data['record_id']);
	$row = array('node_id' => 'n2', 'status' => 'done', 'outcome' => 'done', 'result' => ws_flow_result_pack($done['text'], $data));
	$values = ws_step_node_values(array($row));
	pg_assert_same('“Ann” changed ()', $values['n2']['text']);
	pg_assert_same(array('text', 'outcome', 'status', 'record_id'), array_keys($values['n2']), 'and no value of its own');
	pg_assert_contains('1042', ws_flow_result_text($row['result']), 'its owner reads it in the run');

	$plain = array('result' => ws_flow_result_pack('Done', ws_step_result_data('change', array(), array('text' => 'Done', 'data' => array('record_id' => 7))))) + $row;
	pg_assert_same('Done', ws_step_node_values(array($plain))['n2']['text']);

	pg_assert_contains("\$fill['result'] = \$done['own'] ?? \$done['text'];", pg_test_function_source('ws_scheduled_execute'));
	pg_assert_same('a · b', ws_scheduled_run_summary(array('detail' => json_encode(array(array('text' => 'a, 1042', 'own' => 'a'), array('text' => 'b')))), true));
	pg_assert_same('a, 1042 · b', ws_scheduled_run_summary(array('detail' => json_encode(array(array('text' => 'a, 1042', 'own' => 'a'), array('text' => 'b'))))));
}

// An application without the scopes reads the line as before, in the words of
// a scheduled action, and the decision timeline takes it for no proposal.
function test_workspace_said_line_other_doors()
{
	$types = array('booking' => array('label' => 'Booking', 'tag' => '', 'names' => array(), 'fields' => array('status' => array('text', 20, 'Status', 'status'))));
	$change = array('record_type' => 'booking', 'record_id' => 7, 'action' => 'update', 'fields' => json_encode(array(array('name' => 'status', 'from' => 'a', 'to' => 'b'))),
		'snapshot' => json_encode(array('scheduled' => 'Nightly', 'said' => array(array('text' => 'Order #1042')))));
	$text = ws_change_unnamed_text($types, $change, false, 'told');
	pg_assert_contains('“Nightly”', $text);
	pg_assert_false(strpos($text, '1042'));

	pg_assert_contains('(c.request_id > 0 OR c.message_id > 0)', pg_test_function_source('ws_timeline_claude_changes'));
	pg_assert_contains('AND decision_message_id = 0', pg_test_function_source('ws_change_told_beside'), 'the drawer\'s decision never takes it for its own change');

	// The screen draws it, with the same part as a card; words alone never ask.
	pg_assert_contains("ws_change_said_lines_map(\$viewer, \$rows)", pg_test_function_source('ws_message_payloads'));
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_true(strpos($source, 'self.besideNode(main, message.said);') !== false);

	// In a person's own talk with an assistant the line carries it too.
	$line = ws_talk_line(array('id' => 3, 'html' => '<p>Done</p>', 'said' => array(array('text' => 'A <b>'), array('text' => 'C', 'url' => '/x?a=1&b=2', 'label' => 'Open'))), '', 0);
	pg_assert_same('<p>Done</p><ul class="pg-text-meta text-break mt-1 mb-0"><li>A &lt;b&gt;</li><li>C <a href="/x?a=1&amp;b=2">Open</a></li></ul>', $line['html']);
}
