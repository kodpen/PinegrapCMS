<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the panel's Assistant draws under an answer and its
 * picker (includes/workspace/assistant_talk_cards.php,
 * assets/js/pg_assistant_cards.js): the work list's rows, a proposal's
 * card in each state, the decision routed through the Workspace card's
 * own actions for the talk's own changes only, the link buttons (a record
 * the reader may not open and a model's own address are never one), and
 * the picker as a listbox. Reading the rows needs the database and is held
 * in source here.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_assistant_cards_work_list()
{
	pg_assert_same(null, ws_talk_work_line('answer', array(), array(), 1), 'the answer is no step');
	pg_assert_same(null, ws_talk_work_line('fail', array(), array(), 1), 'nor a refusal to go on');
	pg_assert_same(array('tool' => 'read_record', 'ok' => true, 'report' => '', 'at' => 5), ws_talk_work_line('read_record', array('type' => 'product'), array('name' => 'Mug'), 5));
	pg_assert_same(false, ws_talk_work_line('read_record', array(), array('error' => 'Not found.'), 5)['ok'], 'a refused call is kept as refused');
	pg_assert_same('visitors', ws_talk_work_line('read_report', array('report' => 'visitors'), array('rows' => array()), 5)['report'], 'a report read is kept for its button');
	pg_assert_same('', ws_talk_work_line('read_report', array('report' => 'visitors'), array('error' => 'That report cannot be read here.'), 5)['report'], 'a report refused gives no button');

	$lines = array();

	for ($i = 0; $i < WS_TALK_WORK_LINES + 3; $i++) {
		$lines = ws_talk_work_append($lines, array('tool' => 'read_record', 'ok' => true, 'n' => $i));
	}

	pg_assert_same(WS_TALK_WORK_LINES, count($lines), 'the list keeps its limit');
	pg_assert_same(3, $lines[0]['n'], 'the oldest go');

	$rows = ws_talk_work_rows(array(array('tool' => 'read_report', 'ok' => true), array('tool' => 'propose_change', 'ok' => false)));
	pg_assert_same(array(array('text' => 'Read a report', 'ok' => true), array('text' => 'Proposal not made', 'ok' => false)), $rows);
	pg_assert_same('Used a tool', ws_talk_work_label('something_new'));

	// Kept only for a request asked in a talk, after each of Pinegrap AI's
	// calls, in a file a request.
	pg_assert_contains('ws_channel_is_assistant_talk($channel)', pg_test_function_source('ws_talk_work_tool'));
	pg_assert_contains("/data/assistant_talk/request-", pg_test_function_source('ws_talk_work_path'));
	pg_assert_contains('ws_talk_work_tool($row, $name, $call[\'args\'], $result);', pg_test_function_source('ws_ai_step'));
}

// A proposing call says that a proposal was prepared only where one was.
function test_assistant_cards_work_list_proposals()
{
	$rows = function ($name, $result) {
		$line = ws_talk_work_line($name, array(), $result, 5);

		return $line ? ws_talk_work_rows(array($line)) : array();
	};
	$made = array(array('text' => 'Prepared a proposal', 'ok' => true));
	$not = array(array('text' => 'Proposal not made', 'ok' => false));

	foreach (array('propose_task', 'propose_change', 'propose_bulk_change', 'propose_flow', 'propose_new_kind') as $name) {
		pg_assert_same($made, $rows($name, array('ok' => true)), $name);
		pg_assert_same($not, $rows($name, array('error' => 'x')), $name . ' refused');
		pg_assert_same(array(), $rows($name, array('rules' => 'x', 'note' => 'y')), $name . ' answered with the rules of a kind');
	}

	pg_assert_same($made, $rows('propose_bulk_change', array('ok' => true, 'left_out' => 3)), 'rows left out: the card stands');

	// Drafted in the step after the call, so nothing is prepared yet.
	pg_assert_same(array(), $rows('propose_scheduled_action', array('ok' => true, 'note' => 'Not drafted yet')));
	pg_assert_same($not, $rows('propose_scheduled_action', array('error' => 'x')));
	pg_assert_same($made, $rows('propose_scheduled_action', array('drafted' => true)), 'written by the step that drafts');

	// The other tools are worded as before.
	pg_assert_same(array(array('text' => 'Wrote a document', 'ok' => false)), $rows('write_document', array('error' => 'x')));
}

function pg_test_talk_change($over = array())
{
	return array_merge(array(
		'id' => 4, 'type' => 'product', 'type_label' => 'Product', 'action' => 'update', 'action_label' => '',
		'record_html' => '<a>Mug</a>', 'record_label' => '', 'hidden' => false, 'warning' => '', 'status' => 'pending',
		'error' => '', 'decided' => '', 'undone' => '', 'can_apply' => true, 'can_dismiss' => true, 'can_undo' => false, 'no_right' => false,
		'fields' => array(array('label' => 'Price', 'from' => '10.00', 'to' => '12.00', 'html' => '')),
	), $over);
}

function test_assistant_cards_card_states()
{
	$waiting = ws_talk_change_card(pg_test_talk_change(), 'bi-box-seam');
	pg_assert_true($waiting['can_apply'] && $waiting['can_dismiss'], 'waiting: Apply and Dismiss');
	pg_assert_same(array(array('label' => 'Price', 'from' => '10.00', 'to' => '12.00')), $waiting['compare'], 'Compare has the before and after');
	pg_assert_same('bi-box-seam', $waiting['icon']);
	pg_assert_same('', $waiting['line'], 'nothing decided yet');

	$new = ws_talk_change_card(pg_test_talk_change(array('action' => 'create', 'action_label' => 'New record', 'record_label' => 'Ceramic mug', 'fields' => array(array('label' => 'Name', 'from' => '', 'to' => 'Ceramic mug')))), '');
	pg_assert_same(array(), $new['compare'], 'a new record draws no Compare');
	pg_assert_same('Ceramic mug', $new['name']);
	pg_assert_same('', $new['record_html'], 'the name stands in for the tag');

	$many = array();

	for ($i = 0; $i < 8; $i++) {
		$many[] = array('label' => 'F' . $i, 'from' => '', 'to' => 'v');
	}

	$long = ws_talk_change_card(pg_test_talk_change(array('fields' => $many)), '');
	pg_assert_same(WS_TALK_CARD_ROWS, count($long['rows']), 'at most six rows');
	pg_assert_same(2, $long['more'], 'and "2 more"');

	$applied = ws_talk_change_card(pg_test_talk_change(array('status' => 'applied', 'decided' => '15:24', 'can_apply' => false, 'can_dismiss' => false, 'can_undo' => true)), '');
	pg_assert_same('Applied · 15:24', $applied['line']);
	pg_assert_true($applied['can_undo'], 'Undo where it can be undone');
	pg_assert_false($applied['can_apply'] || $applied['can_dismiss'], 'a decided card has no Apply or Dismiss');

	$dismissed = ws_talk_change_card(pg_test_talk_change(array('status' => 'dismissed', 'can_apply' => false, 'can_dismiss' => false, 'can_undo' => true)), '');
	pg_assert_same('Dismissed', $dismissed['line']);
	pg_assert_false($dismissed['can_undo'], 'only an applied change is undone');

	$stale = ws_talk_change_card(pg_test_talk_change(array('status' => 'stale', 'can_apply' => false, 'can_dismiss' => false)), '');
	pg_assert_same('The record changed after the proposal, so it was not applied.', $stale['line'], 'a card not written over says why');

	// A decider who may not make the change: the server's own answer is
	// kept, and the sentence says why.
	$refused = ws_talk_change_card(pg_test_talk_change(array('can_apply' => false, 'no_right' => true)), '');
	pg_assert_false($refused['can_apply'], 'no Apply for a person who may not make it');
	pg_assert_contains('may not change a record of this kind', $refused['no_right']);

	$hidden = ws_talk_change_card(pg_test_talk_change(array('hidden' => true)), '');
	pg_assert_same(array(), $hidden['compare'], 'no values for a reader who may not see them');
}

function pg_test_talk_bulk_change($over = array(), $bulk = array())
{
	$fields = array();

	for ($i = 0; $i < 8; $i++) {
		$fields[] = array('label' => 'Mug ' . $i, 'from' => '10.00', 'to' => '15.00', 'html' => '');
	}

	return pg_test_talk_change(array_merge(array(
		'action' => 'bulk', 'action_label' => 'Bulk change', 'record_html' => '', 'record_label' => 'Every product', 'fields' => $fields,
		'bulk' => array_merge(array('total' => 42, 'delete' => false, 'create' => false, 'progress' => null, 'mine' => true), $bulk),
	), $over));
}

// One place says what a press asks first, for each door; a row of a card of
// work brings its own sentence to the column.
function test_assistant_cards_one_place_says_what_a_press_asks()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');

	pg_assert_same('', ws_change_press_asks(array('status' => 'pending')), 'a change with no warning');
	pg_assert_same('It stays issued.', ws_change_press_asks(array('status' => 'pending', 'warning' => 'It stays issued.')));
	pg_assert_same('', ws_change_press_asks(array('status' => 'applied', 'warning' => 'It stays issued.')), 'a decided one');
	pg_assert_same('Gone for good. This changes 3 records at once. Go on?', ws_change_press_asks(array('status' => 'pending', 'action' => 'bulk', 'warning' => 'x', 'bulk' => array('total' => 3, 'empties' => 'Gone for good.'))));
	pg_assert_same('2 steps. Go on?', ws_change_press_asks(array('status' => 'pending', 'action' => 'bulk', 'warning' => 'x', 'bulk' => array('total' => 2, 'work' => true, 'confirm' => '2 steps. Go on?'))));

	$row = array('label' => '#1760', 'from' => '', 'to' => 'Invoice', 'html' => '', 'row' => 1, 'state' => '', 'mark' => '', 'why' => '');
	$card = ws_talk_change_card(pg_test_talk_bulk_change(array('fields' => array($row + array('asks' => 'It stays issued.'), array('row' => 2) + $row)),
		array('total' => 2, 'work' => true, 'each' => true, 'take_out' => true, 'said' => '', 'confirm' => '2 steps. Go on?')), '');
	pg_assert_same('It stays issued.', $card['rows'][0]['asks'] ?? null, 'the row\'s own question');
	pg_assert_true(!isset($card['rows'][1]['asks']), 'a row that asks nothing');
	pg_assert_same('2 steps. Go on?', $card['confirm']);
}

function test_assistant_cards_bulk_change_card()
{
	// Decided on its own card: Apply asks first, naming the records.
	$bulk = ws_talk_change_card(pg_test_talk_bulk_change(), '');
	pg_assert_true($bulk['can_apply'] && $bulk['can_dismiss'], 'a bulk change has Apply and Dismiss in the talk');
	pg_assert_same('', $bulk['elsewhere'], 'no line sends it to the Workspace');
	pg_assert_same('This changes 42 records at once. Go on?', $bulk['confirm']);
	pg_assert_same(WS_TALK_CARD_ROWS, count($bulk['rows']), 'its first rows');
	pg_assert_same(42 - WS_TALK_CARD_ROWS, $bulk['more'], '"and N more" counts the records it reaches');
	pg_assert_same('', $bulk['note'], 'its title names how many');
	pg_assert_true($bulk['alone'], 'never taken by Apply all');
	pg_assert_same(array(), $bulk['compare'], 'its rows are a sample: no Compare');
	pg_assert_false($bulk['step'], 'nothing to carry on while it waits');

	pg_assert_contains('This deletes 42 records at once.', ws_talk_change_card(pg_test_talk_bulk_change(array(), array('delete' => true)), '')['confirm']);
	pg_assert_same('This makes 42 new records at once. Go on?', ws_talk_change_card(pg_test_talk_bulk_change(array(), array('create' => true)), '')['confirm']);

	// Being applied: how far it has got, carried on by the one who applied it.
	$progress = array('done' => 30, 'skipped' => 8, 'failed' => 2, 'total' => 42, 'errors' => array());
	$running = ws_talk_change_card(pg_test_talk_bulk_change(array('status' => 'applying', 'can_apply' => false, 'can_dismiss' => false), array('progress' => $progress)), '');
	pg_assert_same('Being applied… 40 of 42 done', $running['line']);
	pg_assert_true($running['step'], 'the card asks for the next slice');
	pg_assert_same('', $running['note'], 'the result is told once it ends');
	pg_assert_same('', $running['confirm'], 'nothing is asked once applied');
	pg_assert_false(ws_talk_change_card(pg_test_talk_bulk_change(array('status' => 'applying'), array('progress' => $progress, 'mine' => false)), '')['step'], 'only the one who applied it carries it on');

	$done = ws_talk_change_card(pg_test_talk_bulk_change(array('status' => 'applied', 'decided' => '15:24', 'can_apply' => false, 'can_dismiss' => false), array('progress' => $progress)), '');
	pg_assert_same('Applied · 15:24 · 2 could not be changed', $done['line'], 'the folded line says what was not done');
	pg_assert_false($done['nothing']);
	$none = ws_talk_change_card(pg_test_talk_bulk_change(array('status' => 'applied', 'decided' => '15:24'), array('progress' => array('done' => 0, 'skipped' => 42, 'failed' => 0, 'total' => 42, 'errors' => array()))), '');
	pg_assert_same('Applied · 15:24 · nothing was changed', $none['line'], 'never plainly applied when nothing was');
	pg_assert_true($none['nothing'], 'and no tick beside it');
	pg_assert_same('30 changed · 8 left as they were · 2 could not be changed', $done['note']);
	pg_assert_false($done['step']);

	// The next slice goes through the Workspace's own action.
	pg_assert_contains("'step' => 'ws_ai_bulk_step'", pg_test_function_source('ws_talk_decide_actions'));

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');
	pg_assert_contains('askQuestion([data.confirm].concat(chosenWords(choices)).join(" "), words, data.yes, data.confirm === data.warning)', $script, 'Apply asks with the look\'s confirm');
	pg_assert_contains('decide(data.id, "step")', $script, 'the card carries the work on');
}

function test_assistant_cards_warning_asks_once_more()
{
	// The question of Apply is the one a channel asks: the card's own warning.
	$lasting = 'Takes 1 date off the calendar and tells 3 people by e-mail. No money is given back and it cannot be undone.';
	$card = ws_talk_change_card(pg_test_talk_change(array('type' => 'calendar_day', 'action' => 'create', 'lasting' => true, 'warning' => $lasting)), '');
	pg_assert_same($lasting, $card['confirm'], 'a card that cannot be undone');

	$mild = 'The product goes on sale in the shop as soon as this is applied.';
	$card = ws_talk_change_card(pg_test_talk_change(array('warning' => $mild)), '');
	pg_assert_same($mild, $card['confirm'], 'a card with a mild warning');

	$bin = 'This moves the record to the Recycle Bin, where it can be restored.';
	pg_assert_same($bin, ws_talk_change_card(pg_test_talk_change(array('action' => 'delete', 'warning' => $bin)), '')['confirm'], 'a deletion');

	pg_assert_same('', ws_talk_change_card(pg_test_talk_change(), '')['confirm'], 'a card with no warning is applied at one press');
	pg_assert_same('', ws_talk_change_card(pg_test_talk_change(array('status' => 'applied', 'warning' => $mild)), '')['confirm'], 'a decided card asks nothing');

	// A bulk change asks with its number, a warning beside it or not.
	pg_assert_same('This changes 42 records at once. Go on?', ws_talk_change_card(pg_test_talk_bulk_change(array('warning' => $mild)), '')['confirm'], 'a bulk change');
}

function test_assistant_cards_mcp_call_card()
{
	$call = array(
		'type' => 'mcp_call', 'type_label' => 'Tool call', 'action' => 'run', 'action_label' => '@linear', 'record_html' => '', 'record_label' => 'create_issue',
		'fields' => array(array('name' => 'title', 'label' => 'title', 'from' => '', 'to' => 'Fix the cart', 'html' => '')),
		'warning' => 'This runs create_issue on @linear with your own account.',
		'account' => array('server_id' => 3, 'alias' => 'linear'), 'blocked' => '',
	);
	$card = ws_talk_change_card(pg_test_talk_change($call), '');
	pg_assert_true($card['can_apply'] && $card['can_dismiss'], 'an MCP call has Apply and Dismiss in the talk');
	pg_assert_same('', $card['elsewhere']);
	pg_assert_same('Tool call', $card['kind']);
	pg_assert_same('bi-plug', $card['icon']);
	pg_assert_same('@linear', $card['action'], 'the connected account\'s server');
	pg_assert_same('create_issue', $card['name'], 'the tool');
	pg_assert_same(array(array('label' => 'title', 'from' => '', 'to' => 'Fix the cart', 'html' => '')), $card['rows'], 'its arguments as rows');
	pg_assert_same('Runs with your own account on @linear.', $card['note']);
	pg_assert_same('This runs create_issue on @linear with your own account.', $card['warning']);
	pg_assert_true($card['alone'], 'never taken by Apply all');
	pg_assert_same($call['warning'], $card['confirm'], 'Apply asks with the card\'s own sentence, as in a channel');

	$blocked = ws_talk_change_card(pg_test_talk_change(array_merge($call, array('can_apply' => false, 'account' => null, 'blocked' => 'Connect your own account to @linear to run it: the call runs with it.'))), '');
	pg_assert_false($blocked['can_apply'], 'no Apply before the account is connected');
	pg_assert_same('Connect your own account to @linear to run it: the call runs with it.', $blocked['blocked']);
	pg_assert_same('', $blocked['note']);
}

function test_assistant_cards_decided_through_the_workspace_card()
{
	$decide = pg_test_function_source('ws_talk_decide');

	// Only a change of the person's own talk, and only through the
	// Workspace card's actions: no second road writes a change.
	pg_assert_contains("(int) \$row['channel_id'] !== (int) \$talk['id']", $decide, 'a change of another channel is refused');
	pg_assert_same(array('apply' => 'ws_ai_change_apply', 'for_good' => 'ws_ai_change_apply', 'dismiss' => 'ws_ai_change_dismiss', 'undo' => 'ws_agent_change_undo', 'open' => 'ws_flow_from_draft', 'step' => 'ws_ai_bulk_step', 'take_out' => 'ws_assist_change_edit', 'apply_row' => 'ws_assist_change_edit'), ws_talk_decide_actions());
	pg_assert_contains('$actions = ws_talk_decide_actions();', $decide);
	pg_assert_contains('ws_handle_action($actions[$decision]', $decide);
	// Opened as a flow: the editor's address of the flow the Workspace's
	// own action made.
	pg_assert_contains("ws_talk_flow_url((int) (\$done['data']['flow_id'] ?? 0))", $decide);
	pg_assert_contains("'flow_url', 'left'", pg_test_function_source('pg_assistant_talk_decide'), 'the panel answer carries them');
	pg_assert_false(strpos($decide, 'UPDATE ') !== false, 'nothing written here');

	// The Workspace's apply lets only the asker with the right decide.
	pg_assert_contains('$may = $asker && $sees && ws_change_allowed($viewer, $type, (int) $row[\'record_id\']);', pg_test_function_source('ws_changes_map'));

	$actions = pg_panel_actions();
	pg_assert_same(array('file' => 'assistant.php', 'handler' => 'pg_panel_assistant_talk_decide', 'exempt' => true, 'token' => true, 'write' => true), $actions['assistant_talk_decide'] ?? null);
	pg_assert_contains('ws_talk_find($viewer, $key)', pg_test_function_source('pg_assistant_talk_decide'), 'the person\'s own talk, behind its gate');
}

// A press refused because the card is over (applied on the phone, the answer
// of the press before lost, its record changed) answers the card as it stands,
// so it is closed without a reload; one that still waits keeps its refusal.
function test_assistant_cards_refused_press_on_a_card_that_is_over()
{
	$code = '';

	foreach (array('ws_talk_decide', 'ws_talk_decision_over', 'ws_talk_decide_actions', 'ws_talk_task_decide', 'ws_talk_task_actions', 'pg_design_ai_talk_decide') as $name) {
		$code .= pg_test_function_source($name) . "\n";
	}

	$ran = pg_test_php_run('define("WS_TALK_TASK_CARD", "task:"); $status = "pending"; $refuses = true;
function lang($text) { return $text; }
function db_item($sql) { return array("id" => 5, "channel_id" => 3, "message_id" => 9, "record_type" => "product", "snapshot" => "", "request_id" => 4, "stands_in" => 3); }
function db_value($sql) { return $GLOBALS["status"]; }
function ws_handle_action($action, $request) { return $GLOBALS["refuses"] ? array("status" => "error", "message" => "Refused.") : array("status" => "success", "data" => array("flow_id" => 8)); }
function pg_design_ai_ws_action($viewer, $action, $id) { return array("ok" => !$GLOBALS["refuses"], "error" => "Refused."); }
function pg_design_ai_talk_card_id($id) { return "design:" . $id; }
function pg_design_ai_talk_cards($ids, $viewer) { return array(4 => array(array("id" => "design:5", "status" => $GLOBALS["status"]))); }
function ws_talk_answer_cards($viewer, $id) { return array(array("id" => 5, "status" => $GLOBALS["status"])); }
function ws_talk_answer_task_cards($viewer, $id) { return array(array("id" => "task:5", "status" => $GLOBALS["status"])); }
function ws_talk_answer_all_cards($viewer, $id) { return array(); }
function ws_talk_card_said($card, $answer) { return $card; }
function ws_talk_twin_lines($viewer, $talk, $id) { return array("here" => false, "lines" => array()); }
function ws_talk_bulk($cards) { return null; }
function ws_talk_flow_url($id) { return "flow " . $id; }
function ws_talk_flow_notes($row) { return array(); }
function ws_change_new_named($ref, $id) { return false; }
' . $code . '
$talk = array("id" => 3); $out = array();
$press = function ($way, $decision, $now) use ($talk) { $GLOBALS["status"] = $now; $done = $way(array("id" => 1), $talk, 5, $decision); return array($done["ok"] ? $done["card"]["status"] : $done["error"], $done["flow_url"] ?? ""); };
foreach (array(array("ws_talk_decide", "apply", "pending"), array("ws_talk_decide", "apply", "stale"), array("ws_talk_decide", "dismiss", "applied"), array("ws_talk_decide", "undo", "applied"), array("ws_talk_decide", "undo", "undone"),
	array("ws_talk_decide", "step", "applied"), array("ws_talk_decide", "open", "applied"), array("ws_talk_task_decide", "open", "pending"), array("ws_talk_task_decide", "dismiss", "accepted"),
	array("pg_design_ai_talk_decide", "apply", "pending"), array("pg_design_ai_talk_decide", "apply", "dismissed"), array("pg_design_ai_talk_decide", "undo", "applied")) as $one) { $out[] = $press($one[0], $one[1], $one[2]); }
$refuses = false; $out[] = $press("ws_talk_decide", "open", "applied"); echo json_encode($out);');

	if ($ran === null) {
		return;
	}

	$refused = array('Refused.', '');
	pg_assert_same(array($refused, array('stale', ''), array('applied', ''), $refused, array('undone', ''), $refused, array('applied', '')), array_slice($ran, 0, 7), 'a change');
	pg_assert_same(array($refused, array('accepted', '')), array_slice($ran, 7, 2), 'a proposed task');
	pg_assert_same(array($refused, array('dismissed', ''), $refused), array_slice($ran, 9, 3), 'a page design');
	pg_assert_same(array('applied', 'flow 8'), $ran[12], 'opened as a flow');
}

function test_assistant_cards_bulk_row()
{
	$waiting = ws_talk_change_card(pg_test_talk_change(), '');
	$no_right = ws_talk_change_card(pg_test_talk_change(array('can_apply' => false, 'no_right' => true)), '');
	$elsewhere = ws_talk_change_card(pg_test_talk_bulk_change(), '');
	$applied = ws_talk_change_card(pg_test_talk_change(array('status' => 'applied', 'decided' => '11:33', 'can_apply' => false, 'can_dismiss' => false)), '');

	pg_assert_same(null, ws_talk_bulk(array()), 'no card: no row');
	pg_assert_same(null, ws_talk_bulk(array($waiting)), 'one card waits: no row');
	pg_assert_same(array('apply' => 2, 'dismiss' => 2), ws_talk_bulk(array($waiting, $waiting)), 'two wait: the row, both counted');
	pg_assert_same(null, ws_talk_bulk(array($waiting, $elsewhere, $elsewhere)), 'a bulk change is decided on its own card');
	pg_assert_same(null, ws_talk_bulk(array($waiting, $applied, $applied)), 'a decided card is not counted');
	pg_assert_same(array('apply' => 2, 'dismiss' => 3), ws_talk_bulk(array($waiting, $waiting, $no_right, $elsewhere, $applied)), 'Apply all counts only what may be applied');

	$design = array_merge($waiting, array('id' => 'design-7'));
	pg_assert_same(null, ws_talk_bulk(array($waiting, $design, $design)), 'a design proposal\'s card is decided on its own');

	// A site settings change is applied by itself: never in the row.
	$alone = ws_talk_change_card(pg_test_talk_change(array('alone' => true)), '');
	pg_assert_true($alone['alone'], 'the card says it goes alone');
	pg_assert_same(null, ws_talk_bulk(array($waiting, $alone, $alone)), 'a settings card is not counted');
	pg_assert_same(array('apply' => 2, 'dismiss' => 2), ws_talk_bulk(array($waiting, $alone, $waiting)), 'Apply all (2) beside a settings card');
	pg_assert_false(ws_talk_bulk_takes($alone), 'Apply all does not take a settings card');
	pg_assert_true(ws_talk_bulk_takes($waiting));
	pg_assert_false(ws_talk_bulk_takes($design), 'nor a design proposal');
	pg_assert_false(ws_talk_bulk_takes($applied), 'nor a decided card');

	pg_assert_same('9 applied.', ws_talk_bulk_sentence('apply', 9, 0));
	pg_assert_same('7 applied, 2 could not be applied.', ws_talk_bulk_sentence('apply', 7, 2));
	pg_assert_same('3 dismissed.', ws_talk_bulk_sentence('dismiss', 3, 0));
	pg_assert_same('2 dismissed, 1 could not be dismissed.', ws_talk_bulk_sentence('dismiss', 2, 1));
}

function test_assistant_cards_decided_together()
{
	$all = pg_test_function_source('ws_talk_decide_all');

	// Only an answer of the person's own talk, only Apply or Dismiss, and
	// each change through the Workspace card's own action: no second road.
	pg_assert_contains("(\$channel <= 0) || (\$channel !== (int) \$talk['id'])", $all, 'an answer of another channel is refused');
	pg_assert_contains("array('apply' => 'ws_ai_change_apply', 'dismiss' => 'ws_ai_change_dismiss')", $all, 'no Undo all');
	pg_assert_contains('ws_handle_action($actions[$decision], array(\'change_id\' => (int) $card[\'id\']))', $all);
	pg_assert_contains("!ws_talk_bulk_takes(\$card) || empty(\$card[\$key])", $all, 'only a card still waiting with that button, the set the row counts');
	pg_assert_contains('ws_talk_answer_all_cards($viewer, (int) $message_id)', $all, 'every card of the answer comes back');
	pg_assert_contains('ws_talk_answer_design_cards($viewer, (int) $message_id)', pg_test_function_source('ws_talk_answer_all_cards'), 'the answer\'s design proposals stay in its list after Apply all');
	pg_assert_false(strpos($all, 'UPDATE ') !== false, 'nothing written here');
	pg_assert_false(strpos($all, 'break;') !== false || strpos($all, 'return array(\'ok\' => false', strpos($all, 'foreach')) !== false, 'a failure does not stop the rest');
	pg_assert_contains("'trouble'", $all, 'what failed keeps its sentence on its card');

	$panel = pg_test_function_source('pg_assistant_talk_decide');
	pg_assert_contains('ws_talk_decide_all($viewer, $talk, (int) ($request[\'message_id\'] ?? 0), $decision)', $panel, 'one request for the answer');
	pg_assert_contains("'bulk' => \$done['bulk']", $panel, 'a single decision keeps the row up');
	// Only the keys the decision answered: a design proposal's has no bulk,
	// so the row stays as it is.
	pg_assert_contains("array_intersect_key(\$done, array_flip(array('card', 'cards', 'bulk', 'others', 'flow_url', 'left', 'flow_id', 'notes')))", $panel, 'a design proposal\'s decision leaves the row as it is');
	pg_assert_contains('pg_design_ai_talk_decide($viewer, $talk, $proposal, $decision)', $panel, 'the design proposal\'s road stays');
	pg_assert_contains("ws_talk_bulk(\$cards)", pg_test_function_source('ws_talk_extras'), 'each answer carries its row');

	$cards = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');
	pg_assert_contains('askApply(words, bulk, list)', $cards, 'Apply all asks first, with the cards whose switch it would leave behind');
	pg_assert_contains('run("dismiss");', $cards, 'Dismiss all does not');
	pg_assert_contains('busy(true);', $cards, 'every button is off while it runs');
	pg_assert_contains('message_id: messageId, all: 1', file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js'));
}

/**
 * "Apply all (2)" under an answer with two page title changes: what the
 * press counts and says is read from the cards as they stand after, never
 * from the action's answer alone.
 */
function test_assistant_cards_apply_all_pages()
{
	$page = function ($id, $status, $line = '') {
		return array('id' => $id, 'kind' => 'Page', 'status' => $status, 'line' => $line, 'alone' => false,
			'can_apply' => ($status === 'pending'), 'can_dismiss' => ($status === 'pending'));
	};
	$ok = array('status' => 'success', 'message' => '');

	// Both written: each card shows it, and the sentence counts both.
	$out = ws_talk_bulk_outcome('apply', array(11 => $ok, 12 => $ok), array($page(11, 'applied', 'Applied · 13:47'), $page(12, 'applied', 'Applied · 13:47')));
	pg_assert_same(2, $out['done'], 'both page changes applied');
	pg_assert_same(0, $out['failed']);
	pg_assert_same(array(), $out['troubles']);
	pg_assert_same('2 applied.', ws_talk_bulk_sentence('apply', $out['done'], $out['failed'], 2));

	// The action answered success but the change still waits: nothing was
	// written, so it is not counted as applied and its card says so.
	$out = ws_talk_bulk_outcome('apply', array(11 => $ok, 12 => $ok), array($page(11, 'applied'), $page(12, 'pending')));
	pg_assert_same(1, $out['done'], 'a change still waiting is not applied');
	pg_assert_same(1, $out['failed']);
	pg_assert_same(array(12 => 'It could not be applied.'), $out['troubles'], 'its card says why');
	pg_assert_same('1 applied, 1 could not be applied.', ws_talk_bulk_sentence('apply', $out['done'], $out['failed'], 2));

	// One refused: its sentence on its card, the other counted.
	$refused = array('status' => 'error', 'message' => 'You may not change a record of this kind.');
	$out = ws_talk_bulk_outcome('apply', array(11 => $ok, 12 => $refused), array($page(11, 'applied'), $page(12, 'pending')));
	pg_assert_same(array(1, 1), array($out['done'], $out['failed']));
	pg_assert_same(array(12 => 'You may not change a record of this kind.'), $out['troubles']);

	// Stale or failed: the card's own line says why; no second sentence.
	$out = ws_talk_bulk_outcome('apply', array(11 => $ok, 12 => $refused), array($page(11, 'stale', 'The record changed after the proposal, so it was not applied.'), $page(12, 'failed', 'The record is gone.')));
	pg_assert_same(array(0, 2), array($out['done'], $out['failed']), 'neither is counted as applied');
	pg_assert_same(array(), $out['troubles'], 'a decided card keeps its own line');
	pg_assert_same('2 could not be applied.', ws_talk_bulk_sentence('apply', 0, 2, 2), 'none applied is never a success');

	// Dismiss all reads the same way.
	$out = ws_talk_bulk_outcome('dismiss', array(11 => $ok, 12 => $ok), array($page(11, 'dismissed'), $page(12, 'pending')));
	pg_assert_same(array(1, 1), array($out['done'], $out['failed']));
	pg_assert_same(array(12 => 'It could not be dismissed.'), $out['troubles']);

	// Nothing left waiting when pressed: no "0 applied.".
	pg_assert_same('Nothing was waiting to be applied.', ws_talk_bulk_sentence('apply', 0, 0, 0));
	pg_assert_same('Nothing was waiting to be dismissed.', ws_talk_bulk_sentence('dismiss', 0, 0, 0));

	$all = pg_test_function_source('ws_talk_decide_all');
	pg_assert_contains('ws_talk_bulk_outcome($decision, $answers, $cards)', $all, 'counted from the cards after the press');
	pg_assert_contains('ws_talk_answer_post_cards((int) $message_id)', pg_test_function_source('ws_talk_answer_all_cards'), 'the answer\'s drafted posts stay in its list after Apply all');
}

function test_assistant_cards_decision_line_left_out()
{
	pg_assert_true(ws_talk_line_left_out(array('kind' => 'decision', 'parent_id' => 12)), 'a card decision\'s line is not drawn');
	pg_assert_false(ws_talk_line_left_out(array('kind' => 'decision', 'parent_id' => 0)), 'a decision under no answer is');
	pg_assert_false(ws_talk_line_left_out(array('kind' => 'message', 'parent_id' => 12)), 'an answer to a line is');
	pg_assert_false(ws_talk_line_left_out(array('kind' => 'system', 'parent_id' => 0)), 'a refusal is');
	pg_assert_contains('ws_talk_line_left_out($payload)', pg_test_function_source('ws_talk_view_lines'), 'left out of every read of the talk');
}

function test_assistant_cards_link_buttons()
{
	$screens = ws_talk_report_screens();
	$tokens = array(
		array('sigil' => '#', 'type' => 'product', 'id' => 3),
		array('sigil' => '#', 'type' => 'order', 'id' => 9),
		array('sigil' => '#', 'type' => 'page', 'id' => 2),
		array('sigil' => '@', 'type' => 'user', 'id' => 1),
		array('sigil' => '#', 'type' => 'product', 'id' => 3),
	);
	$refs = array(
		'product:3' => array('label' => '#Ceramic mug', 'url' => '/backend/edit_product.php?id=3', 'known' => true, 'icon' => 'bi-box-seam'),
		// Not known to the reader: no button.
		'order:9'   => array('label' => '#Order 9', 'url' => '/backend/view_order.php?id=9', 'known' => false, 'icon' => 'bi-receipt'),
		// Gone: no button.
		'page:2'    => array('label' => '#Home page', 'url' => '/backend/page.php?id=2', 'known' => true, 'gone' => true, 'icon' => 'bi-file-earmark'),
		'user:1'    => array('label' => '@Ayşe', 'url' => '/backend/edit_user.php?id=1', 'known' => true, 'icon' => 'bi-person'),
	);

	$links = ws_talk_link_buttons(array('visitors', 'traffic', 'nope'), $tokens, $refs, $screens, '/backend/');
	pg_assert_same(array(
		array('text' => 'Open visitors', 'url' => '/backend/visitors.php', 'icon' => 'bi-bar-chart'),
		array('text' => 'Ceramic mug', 'url' => '/backend/edit_product.php?id=3', 'icon' => 'bi-box-seam'),
	), $links, 'the report once, then the records the reader may open, each once; no person');

	// A model's own address: only tags and reports are read, never the
	// words, so a link written in the answer gives no button.
	$written = ws_tokens('See <a href="https://evil.example/">this</a> and https://evil.example/x');
	pg_assert_same(array(), ws_talk_link_buttons(array(), $written, array(), $screens, '/backend/'), 'a written address is never a button');

	foreach ($screens as $key => $screen) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . $screen['file']), 'the screen of ' . $key . ' is there');
	}
}

function test_assistant_cards_on_the_lines()
{
	pg_assert_contains("ws_talk_extras(\$viewer, \$rows, \$changes, \$out)", pg_test_function_source('ws_talk_view_lines'));
	pg_assert_contains(', false);', pg_test_function_source('ws_talk_last_line'), 'the dashboard card reads no cards');
	pg_assert_contains("'work'    => array_merge(ws_talk_work_running(\$open), \$pieces['rows'])", pg_test_function_source('pg_assistant_talk_sync'), 'the running work list comes with each read, the pieces\' lines after it');
	pg_assert_contains('pg_assistant_panel_chosen()', pg_test_function_source('pg_assistant_talk_open'), 'the picker\'s choice kept for the session');
	pg_assert_contains('pg_assistant_panel_choose($request[\'assistant\'] ?? \'\');', pg_test_function_source('pg_assistant_panel_state_keep'), 'kept by the state action');
	pg_assert_contains('pg_panel_assistant_gate(true);', file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/assistant.php'), 'whose session stays open');

	pg_assistant_panel_choose('nobody');
	pg_assert_same('', pg_assistant_panel_chosen(), 'only an assistant is kept');
	pg_assistant_panel_choose('claude');
	pg_assert_same('claude', pg_assistant_panel_chosen());
	unset($_SESSION['pg_assistant_panel_assistant']);
}

// A flow draft (propose_flow, or a scheduled action drafted from a
// sentence) under an answer: "Open as a flow" and Dismiss while it waits
// for its person, the opened flow's link after; a bulk change still says
// where it is decided.
function test_assistant_cards_flow_draft()
{
	foreach (array('OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap') as $name => $value) {
		if (!defined($name)) {
			define($name, $value);
		}
	}

	$draft = array('channel_id' => 3, 'sentence' => '', 'data' => array('name' => 'Morning digest'), 'notes' => array());

	foreach (array('flow', 'scheduled') as $type) {
		$waiting = ws_talk_change_card(pg_test_talk_change(array('type' => $type, 'action' => 'draft', 'action_label' => 'Draft', 'record_label' => 'Morning digest', 'can_apply' => false, 'draft' => $draft, 'flow_id' => 0)), 'bi-diagram-3');
		pg_assert_true($waiting['can_open'], $type . ': a waiting draft opens as a flow');
		pg_assert_same(lang('Open as a flow'), $waiting['open_flow'], $type . ': the button\'s words');
		pg_assert_true($waiting['can_dismiss'], $type . ': and may be dismissed');
		pg_assert_false($waiting['can_apply'], $type . ': never applied');
		pg_assert_same('', $waiting['elsewhere'], $type . ': no dead "Decide it in the Workspace." line');
		pg_assert_same('', $waiting['flow_url'], $type . ': no flow yet');
		pg_assert_same('bi-diagram-3', ws_talk_change_card(pg_test_talk_change(array('type' => $type, 'action' => 'draft')), '')['icon'], $type . ': the Flows icon');
	}

	// Not the person it waits for, or no longer allowed: the entry carries
	// no draft, so no button.
	$other = ws_talk_change_card(pg_test_talk_change(array('type' => 'flow', 'action' => 'draft', 'can_apply' => false, 'can_dismiss' => false, 'draft' => null)), '');
	pg_assert_false($other['can_open'], 'no draft, no Open as a flow');
	pg_assert_same('', $other['elsewhere'], 'nor a line sending them elsewhere');

	$opened = ws_talk_change_card(pg_test_talk_change(array('type' => 'flow', 'action' => 'draft', 'status' => 'applied', 'decided' => '15:24', 'can_apply' => false, 'can_dismiss' => false, 'draft' => null, 'flow_id' => 12)), '');
	pg_assert_same(lang(array('string' => 'Opened as a flow · {var:1}', 'vars' => '15:24')), $opened['line']);
	pg_assert_same('/pinegrap/workspace_flows.php?flow=12', $opened['flow_url'], 'the opened flow\'s link');
	pg_assert_same(lang('Open the flow'), $opened['flow_link']);
	pg_assert_false($opened['can_open'] || $opened['can_undo'], 'opened: nothing more to press but the link');

	$bulk = ws_talk_change_card(pg_test_talk_change(array('action' => 'bulk', 'flow_id' => 12)), '');
	pg_assert_false($bulk['can_open'], 'a bulk change is not opened as a flow');
	pg_assert_same('', $bulk['flow_url'], 'nor links one');

	$cards = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');
	pg_assert_contains('buttons.push({rank: "yes", text: data.open_flow, run: function () {', $cards);
	pg_assert_contains('act("open", deciding());', $cards);
	pg_assert_contains('window.location.href = after.go;', $cards, 'opened: the flow\'s editor');
	pg_assert_contains('ways.push({text: data.flow_link, href: data.flow_url});', $cards, 'the decided line links the flow');
	pg_assert_contains('after.go = answer.data.flow_url;', file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js'));
}

function test_assistant_cards_script()
{
	$bundles = pg_js_bundles();
	pg_assert_same(array('assets/js/workspace_send_key.js', 'assets/js/pg_assistant_ask.js', 'assets/js/pg_assistant_context.js', 'assets/js/pg_assistant_plans.js', 'assets/js/pg_assistant_memory.js', 'assets/js/pg_assistant_feedback.js', 'assets/js/pg_assistant_permission.js', 'assets/js/pg_assistant_setup.js', 'assets/js/pg_assistant_conversations.js', 'assets/js/pg_assistant_pieces.js', 'assets/js/pg_assistant_talk.js', 'assets/js/pg_assistant_chain.js', 'assets/js/pg_assistant_cards.js', 'assets/js/pg_assistant_watch.js', 'assets/js/pg_assistant_watch_switch.js', 'assets/js/pg_assistant_fill.js', 'assets/js/pg_assistant_panel.js'), $bundles['assets/js/pg_assistant.min.js'] ?? null);

	$cards = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');

	// The picker is a listbox with its active option named.
	pg_assert_contains('list.setAttribute("role", "listbox");', $cards);
	pg_assert_contains('option.setAttribute("role", "option");', $cards);
	pg_assert_contains('"aria-activedescendant"', $cards);
	pg_assert_contains('open.setAttribute("aria-haspopup", "listbox");', $cards);
	pg_assert_contains('if (assistants.length < 2) {', $cards, 'one assistant: no caret');

	pg_assert_contains('action: "assistant_talk_decide"', file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_talk.js'));

	// The link buttons open the server's addresses, in the same tab.
	pg_assert_contains('link.href = item.url;', $cards);
	pg_assert_false(strpos($cards, '_blank') !== false, 'never a new tab');
}
