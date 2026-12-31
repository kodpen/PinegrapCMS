<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a person chooses as they press Apply on a proposed change
 * (includes/workspace/change_choices.php): a switch starts off and the
 * change runs without it, a tick is asked for before the change is written,
 * and only a person's own press gives either. The real check, apply and
 * write of changes.php run in a process of their own on a kind of the
 * test's, with both forms.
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

function workspace_change_choices_test_body($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, 'function ' . $name . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
}

// Runs $call on the change 5, which $action deletes ('delete': the switch) or
// updates ('update': the tick as well). Answers what it returned, what was
// done in order, the row's snapshot and its status. $extra: more PHP.
function workspace_change_choices_test_run($action, $call, $extra = '')
{
	$code = "function ws_message_pressed(\$on = null) { static \$is = false; \$was = \$is; \$is = \$on ?? \$is; return \$was; }\n";

	foreach (array('ws_change_apply_check', 'ws_change_choices_load', 'ws_change_job_pictures', 'ws_change_apply', 'ws_change_notice_lines', 'ws_change_told_job', 'ws_change_card_only', 'ws_change_write') as $name) {
		$code .= workspace_change_choices_test_body($name) . "\n";
	}

	$code = str_replace('mysqli_affected_rows(db::$con)', '1', $code);
	$code = preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*ai_kind_files[^\n]*\n/m', '', $code);

	$result = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/includes/fn/site_keeper_number.php"; require $pg_dir . "/includes/workspace/change_said.php"; $action = ' . var_export($action, true) . ";\n" . <<<'PHP'
$did = array();
$row = array('id' => 5, 'status' => 'pending', 'requested_by' => 1, 'record_type' => 'thing', 'record_id' => 7, 'action' => $action, 'channel_id' => 3, 'message_id' => 9, 'snapshot' => '{"site":["kept"]}', 'fields' => json_encode(array(
	array('name' => 'title', 'from' => 'A', 'to' => 'B'),
	array('name' => 'choices', 'from' => '', 'to' => array('tell', 'sure')),
	array('name' => 'tell', 'from' => '', 'to' => true),
)));
define('WS_MESSAGE_MAX', 5000);
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'], $text['string']) : $text; }
function e($text) { return addslashes($text); }
function db($sql) { if (preg_match("/SET status = '([a-z]+)'/", $sql, $m)) { $GLOBALS['row']['status'] = $m[1]; } return true; }
function db_q($sql, $params = array()) { if (strpos($sql, 'SET snapshot') !== false) { $GLOBALS['row']['snapshot'] = $params[0]; } return true; }
function db_item($sql) { return $GLOBALS['row']; }
function ws_change_deletes_upload($row) { return false; }
function ws_change_takes_canvas($row) { return false; }
function ws_flow_unread_turned_on($row) { return ''; }
function db_value($sql) { return $GLOBALS['row']['snapshot']; }
function ws_changes_ready() { return true; }
function ws_change_types() { return array('thing' => array('tag' => 'thing', 'fields' => array(), 'choices' => array(
	'tell' => array('form' => 'switch', 'actions' => array('update', 'delete'), 'label' => 'Tell them', 'shows' => 'thing_shows', 'starts' => 'thing_starts', 'said' => 'thing_said'),
	'sure' => array('form' => 'tick', 'actions' => array('update'), 'label' => 'I counted it', 'shows' => 'thing_shows'),
))); }
function thing_shows($action, $id, $values) { return empty($GLOBALS['nothing']) ? array('off' => 'Three hold it.', 'on' => 'They are told.') : null; }
function thing_starts($viewer, $action, $id) { $GLOBALS['did'][] = 'read'; return function () { $GLOBALS['did'][] = 'told'; return array('told' => 3); }; }
function thing_said($set, $facts) { return $set ? 'Told: ' . $facts['told'] : 'Not told'; }
function ws_change_write_thing($viewer, $action, $record, $values) { $GLOBALS['did'][] = 'write'; return array('ok' => empty($GLOBALS['fails']), 'error' => 'no', 'id' => 7); }
function ws_change_allowed($viewer, $type, $id) { return true; }
function ws_change_person_only($type, $types = null) { return false; }
function ws_order_document_is($type, $action) { return false; }
function ws_change_document_is($type, $action) { return false; }
function ws_change_row_asks_always($change, $types = null) { return false; }
function ws_change_standing_leave($change, $types = null) { return null; }
function ws_agent_undo_asked($change, $types = null) { return false; }
function ws_agent_undo_texts($change) { return false; }
function ws_change_erp_readonly_refusal($viewer, $type) { return ''; }
function ws_channel($id) { return array('id' => $id); }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_change_new_resolve($change) { return array('ok' => true, 'fields' => $change['fields']); }
function ws_change_new_decided($key, $message) {}
function ws_message_touch($id) {}
function ws_assist_tr_kinds() { return array(); }
function ws_change_apply_record_check($viewer, $change) { return array('ok' => true, 'error' => '', 'stale' => false, 'record' => array('id' => 7), 'fields' => array(), 'values' => array('title' => 'B')); }
function ws_change_open_load() {}
function ws_change_site_before($type, $action, $id) { return array(); }
function ws_change_site_after($type, $action, $id, $site) { return array(); }
function ws_change_site_keep($id, $site) {}
function ws_ways_in_after($viewer, $type, $action, $record, $values) { return ''; }
function ws_ways_in_decision($viewer, $channel) { return true; }
function ws_ai_tw_undone() { return array(); }
function ws_change_decision_named($viewer, $type, $record, $channel, $about) { return empty($GLOBALS['unnamed']); }
function ws_ai_pk_own_talk($channel, $id) { return false; }
function ws_change_decision_text() { return array('body' => 'Changed.', 'lines' => array()); }
function ws_off_sale_facts_after() { return null; }
function ws_off_sale_said($facts) { return ''; }
function ws_agent_undo_reverse($change, $types) { return null; }
function ws_change_proposer($change) { return ''; }
function ws_change_maker($change) { return 'Claude'; }
function ws_message_send($viewer, $channel, $body, $more) { $GLOBALS['did'][] = $body; return array('ok' => true, 'message_id' => 11); }
PHP
	. "\n" . $extra . "\n" . $code . '$me = array("id" => 1, "role" => 0);' . "\n" . '$out = ' . $call . ';
echo json_encode(array("out" => $out, "did" => $did, "kept" => json_decode($row["snapshot"], true), "status" => $row["status"]));');

	if ($result !== null) {
		pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));
	}

	return $result;
}

function test_workspace_change_choices_a_person_sets_the_switch()
{
	$ran = workspace_change_choices_test_run('delete', 'ws_change_apply($me, 5, false, array("tell"))');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('read', 'write', 'told', "Changed.\nTold: 3"), $ran['did'], 'read before the write, done after it, said in the decision');
	pg_assert_same(array('tell' => array('set' => true, 'facts' => array('told' => 3))), $ran['kept']['choices'], 'kept with the decision');
	pg_assert_same(array('kept'), $ran['kept']['site'], 'beside what else is kept');
	pg_assert_same(array('Told: 3'), $ran['out']['warnings'], 'and told to who pressed');
}

function test_workspace_change_choices_the_switch_starts_off()
{
	$ran = workspace_change_choices_test_run('delete', 'ws_change_apply($me, 5)');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('write', "Changed.\nNot told"), $ran['did'], 'the change runs, nobody is told; a field of the proposal named after it sets nothing');
	pg_assert_same(array('tell' => array('set' => false, 'facts' => array())), $ran['kept']['choices']);
	pg_assert_same('applied', $ran['status']);
}

function test_workspace_change_choices_nothing_is_done_where_nothing_shows_or_the_write_fails()
{
	$none = workspace_change_choices_test_run('delete', 'ws_change_apply($me, 5, false, array("tell"))', '$nothing = true;');

	if ($none === null) {
		return;
	}

	pg_assert_same(array('write', 'Changed.'), $none['did'], 'not offered, so not set');
	pg_assert_false(isset($none['kept']['choices']));

	$failed = workspace_change_choices_test_run('delete', 'ws_change_apply($me, 5, false, array("tell"))', '$fails = true;');
	pg_assert_same(array('read', 'write'), $failed['did'], 'a change that was not written tells nobody');

	$unknown = workspace_change_choices_test_run('delete', 'ws_change_apply($me, 5, false, array("sure", "other", array("tell")))');
	pg_assert_same(array('write', "Changed.\nNot told"), $unknown['did'], 'a key it does not offer is dropped');

	$unnamed = workspace_change_choices_test_run('delete', 'ws_change_apply($me, 5, false, array("tell"))', '$unnamed = true;');
	pg_assert_same('Changed.', end($unnamed['did']), 'where the record is not named, neither is this');
}

function test_workspace_change_choices_a_tier_a_leave_and_a_job_set_none()
{
	foreach (array('a tier' => 'true', 'a leave or a job' => '"assist"') as $road => $by) {
		$ran = workspace_change_choices_test_run('delete', 'ws_change_apply($me, 5, ' . $by . ', array("tell"))');

		if ($ran === null) {
			return;
		}

		pg_assert_false(in_array('told', $ran['did'], true), $road . ' tells nobody');
		pg_assert_true(in_array('write', $ran['did'], true), $road . ' still applies it');

		$tick = workspace_change_choices_test_run('update', 'ws_change_apply($me, 5, ' . $by . ', array("sure"))');
		pg_assert_false($tick['out']['ok'], $road . ' does not get past a tick');
		pg_assert_same(array(), $tick['did']);
		pg_assert_same('pending', $tick['status'], 'the card waits on');
	}
}

function test_workspace_change_choices_are_never_taken_for_a_field_of_the_record()
{
	$ran = workspace_change_choices_test_run('delete', 'array(ws_change_apply($me, 5, false, array("tell"))["ok"], $row["fields"])');

	if ($ran === null) {
		return;
	}

	pg_assert_same(true, $ran['out'][0]);
	pg_assert_same(array('title', 'choices', 'tell'), array_column(json_decode($ran['out'][1], true), 'name'), 'the old and new values of the change stay as they were proposed');
	pg_assert_same(array('said', 'said_for', 'choices', 'site'), array_keys($ran['kept']));

	// Undo gives back the change's own fields, with or without what was chosen.
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	$types = ws_change_types();
	$fields = json_encode(array(array('name' => 'location', 'from' => 'Hall A', 'to' => 'Hall B')));
	$row = array('id' => 5, 'record_type' => 'calendar_event', 'record_id' => 7, 'action' => 'update', 'status' => 'applied', 'fields' => $fields, 'snapshot' => null);
	$kept = array('snapshot' => json_encode(array('choices' => array('notify_reserved' => array('set' => true, 'facts' => array('people' => 2, 'told' => 2)))))) + $row;
	$undo = ws_agent_undo_reverse($row, $types);
	pg_assert_same(array('action' => 'update', 'fields' => array(array('name' => 'location', 'from' => 'Hall B', 'to' => 'Hall A'))), $undo);
	pg_assert_same($undo, ws_agent_undo_reverse($kept, $types), 'the Undo carries no choice');

	// The name of a deleted record is read from the same place.
	pg_assert_same('Open day', ws_change_record_name('calendar_event', array('choices' => array('notify_reserved' => array('set' => true)), 'name' => 'Open day')));

	// The check whether the record changed since compares the fields alone.
	$code = '';

	foreach (array('ws_change_job_pictures', 'ws_change_apply_record_check', 'ws_change_field', 'ws_change_current_value') as $name) {
		$code .= workspace_change_choices_test_body($name) . "\n";
	}

	$since = pg_test_php_run(<<<'PHP'
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function ws_change_types() { return array('thing' => array('fields' => array('title' => array('text', 0, '', 'title')))); }
function ws_change_record($type, $id) { return array('id' => 7, 'title' => $GLOBALS['now']); }
function ws_pf_now($field, $now, $was) { return $now; }
function ws_change_item_moved($type, $item, $record) { return false; }
function ws_change_contact_gone($change) { return false; }
function ws_change_contact_moved($change, $name, $value) { return false; }
function ws_assist_tr_kinds() { return array(); }
function ws_change_check($viewer, $type, $action, $record, $values) { return ''; }
PHP
	. "\ndefine('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n" . $code . <<<'PHP'
$out = array();
foreach (array('A', 'C') as $now) {
	foreach (array(null, '{"choices":{"tell":{"set":true,"facts":{"told":3}}}}') as $snapshot) {
		$check = ws_change_apply_record_check(array('id' => 1), array('record_type' => 'thing', 'record_id' => 7, 'action' => 'update', 'snapshot' => $snapshot, 'fields' => '[{"name":"title","from":"A","to":"B"}]'));
		$out[] = array($check['ok'], $check['stale'], $check['values']);
	}
}
echo json_encode($out);
PHP
	);

	pg_assert_same(array(array(true, false, array('title' => 'B')), array(true, false, array('title' => 'B')), array(false, true, array()), array(false, true, array())), $since, 'the same answer with a choice kept and without');
}

function test_workspace_change_choices_the_step_does_not_run_without_its_tick()
{
	$without = workspace_change_choices_test_run('update', 'ws_change_apply($me, 5, false, array("tell"))');

	if ($without === null) {
		return;
	}

	pg_assert_same('This is applied only by a person who ticks "I counted it" on its card.', $without['out']['error']);
	pg_assert_same(array(array(), 'pending'), array($without['did'], $without['status']), 'nothing is written and the card waits on');

	$with = workspace_change_choices_test_run('update', 'ws_change_apply($me, 5, false, array("sure"))');
	pg_assert_true($with['out']['ok']);
	pg_assert_same('applied', $with['status']);
	pg_assert_true($with['kept']['choices']['sure']['set'], 'kept that it was ticked');
}

function test_workspace_change_choices_several_deciders_set_none()
{
	// The box counts the approvals and writes with an apply of its own.
	$box = 'function ws_assist_decide($viewer, $id, $decision) { static $in = false; if ($in) { return null; } $in = true; return ws_change_apply($viewer, $id, false); }';
	$ran = workspace_change_choices_test_run('delete', 'ws_change_apply($me, 5, false, array("tell"))', $box);

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('write', "Changed.\nNot told"), $ran['did']);
	pg_assert_false(workspace_change_choices_test_run('update', 'ws_change_apply($me, 5, false, array("sure"))', $box)['out']['ok'], 'no approval stands for a tick');
}

function test_workspace_change_choices_a_flow_and_the_api_do_not_pass_a_tick()
{
	$flow = workspace_change_choices_test_run('update', 'ws_change_write($me, "thing", "update", array("id" => 7), array("title" => "B", "sure" => true), true)');

	if ($flow === null) {
		return;
	}

	pg_assert_false($flow['out']['ok'], 'a flow, a scheduled change and a bulk change write as a job');
	pg_assert_same(array(), $flow['did']);
	pg_assert_same(array('write'), workspace_change_choices_test_run('delete', 'ws_change_write($me, "thing", "delete", array("id" => 7), array(), true)')['did'], 'a switch holds nothing back');

	$check = workspace_change_choices_test_run('update', 'ws_change_apply_check($me, 5)');
	pg_assert_false($check['out']['ok'], 'an application and "Approve all" are refused by the check they ask first');
}

function test_workspace_change_choices_only_the_press_hands_them_on()
{
	$handed = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		// "Allow for good" (standing_leave.php) is a press as well.
		if (($file->getExtension() !== 'php') || ($file->getFilename() === 'standing_leave.php')) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		// A call with a fourth argument: a press on a card, and a press on a
		// step of a chain, which names the chain as well.
		if ((strpos($source, 'ws_change_apply(') !== false) && preg_match('/(?<!function )ws_change_apply\((?:[^(),]|\((?:[^()]|\([^()]*\))*\))+(?:,(?:[^(),]|\((?:[^()]|\([^()]*\))*\))+){3,}\)/', $source)) {
			$handed[] = $file->getFilename();
		}
	}

	sort($handed);
	pg_assert_same(array('actions.php', 'change_chain_apply.php'), $handed, 'the assistant\'s, the tier\'s, the leave\'s, the job\'s, the flow\'s and the API\'s calls give none');

	$cards = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
	$start = strpos($cards, 'function ws_talk_decide_all(');
	$all = substr($cards, $start, strpos($cards, "\n}\n", $start) - $start);
	pg_assert_contains('ws_handle_action(', $all);
	pg_assert_true(strpos($all, 'choices') === false, '"Apply all" sets none');
}

function test_workspace_change_choices_card_draws_the_switch_only_for_who_may_press()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_choices.php');

	$shown = array(
		'tell' => array('form' => 'switch', 'label' => 'Tell <them>', 'off' => 'Three "hold" it.', 'on' => 'They are told.'),
		'sure' => array('form' => 'tick', 'label' => 'Sure', 'off' => 'Count it.', 'on' => 'Count it.'),
	);
	$html = ws_change_choices_html($shown, 5, true);
	pg_assert_contains('data-alone="', $html, 'and what is said when it is approved together with others');

	pg_assert_contains('class="pg-switch" type="checkbox" autocomplete="off" data-ws-choice="tell"', $html);
	pg_assert_contains('class="pg-checkbox" type="checkbox" required autocomplete="off" data-ws-choice="sure"', $html);
	pg_assert_true(strpos($html, ' checked') === false, 'starts off');
	pg_assert_contains('Tell &lt;them&gt;', $html);
	pg_assert_contains('data-off="Three &quot;hold&quot; it."', $html);

	$read = ws_change_choices_html($shown, 5, false);
	pg_assert_contains('Three &quot;hold&quot; it.', $read, 'everybody else reads the sentence');
	pg_assert_true(strpos($read, '<input') === false);
	pg_assert_same('', ws_change_choices_html(array(), 5, true), 'nothing where nothing shows');
}
