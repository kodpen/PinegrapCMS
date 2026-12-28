<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new records of one answer of Pinegrap AI
 * (includes/workspace/ai_new_records.php): which new record a call goes on,
 * one card for a record proposed twice, and an answer's words held against
 * the proposals that are kept, from counts and never from its language.
 * What reads the records needs the database and is held in source here.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// A new record as propose_change keeps it.
function ai_new_records_test_change($name, $fields, $more = array())
{
	return $more + array('type' => 'task', 'action' => 'create', 'id' => 0, 'fields' => $fields, 'product_ids' => array(), 'reason' => '', 'new' => $name);
}

function test_ai_new_records_each_call_finds_its_record()
{
	$one = array('changes' => array('task:create:1' => ai_new_records_test_change('1', array('title' => 'Paint'))));
	$pick = function ($proposals, $field, $value, $name = '', $last = '') {
		return ws_ai_new_pick($proposals, 'task', $field, $value, $name, array('title'), $last);
	};

	pg_assert_same('1', $pick(array(), 'title', 'Paint')['name'], 'the first one');
	pg_assert_same('1', $pick($one, 'assignees', array(5), '', '1')['name'], 'its next field');
	pg_assert_same('2', $pick($one, 'title', 'Tile', '', '1')['name'], 'another title is another task, not the first one written over');
	pg_assert_same('1', $pick($one, 'title', 'Paint', '', '1')['name'], 'the same call made again');
	pg_assert_same('1', $pick($one, 'title', 'Repaint', '1', '1')['name'], 'a title corrected under its name');
	pg_assert_same('görev', $pick($one, 'title', 'Tile', 'görev', '1')['name'], 'a name the model gives');

	$two = $one;
	$two['changes']['task:create:2'] = ai_new_records_test_change('2', array('title' => 'Tile'));
	$both = $pick($two, 'assignees', array(5), '', '2');
	pg_assert_same('', $both['name'], 'two tasks lack it: never a guess');
	pg_assert_contains('1, 2', $both['error']);

	$two['changes']['task:create:1']['fields']['assignees'] = array(5);
	pg_assert_same('2', $pick($two, 'assignees', array(5), '', '2')['name'], 'the same person on the second task');
	pg_assert_same('3', $pick($two, 'title', 'Call', '', '2')['name']);

	$two['changes']['task:create:2']['fields']['assignees'] = array(6);
	pg_assert_true($pick($two, 'assignees', array(7), '', '2')['error'] !== '', 'a person alone begins no task');

	$drafted = array('tasks' => array(array('title' => 'Sweep', 'new' => 'x')), 'changes' => array());
	pg_assert_contains('propose_task', $pick($drafted, 'title', 'Sweep', 'x')['error'], 'a proposed task keeps its own tool');
	pg_assert_true(ws_ai_new_pick($one, 'product', 'name', 'Mug', '1', array('name'))['error'] !== '', 'a name of another kind');
	pg_assert_same('2', ws_ai_new_pick($one, 'product', 'name', 'Mug', '', array('name'))['name'], 'names are one list for all kinds');
}

function test_ai_new_records_names()
{
	$proposals = array(
		'tasks'   => array(array('title' => 'Sweep', 'new' => 'x')),
		'changes' => array('task:create:1' => ai_new_records_test_change('1', array()), 'product:update:5' => array('type' => 'product', 'action' => 'update', 'id' => 5), 'task:create:2' => ai_new_records_test_change('2', array())),
	);

	pg_assert_same(array('x' => 'task', 1 => 'task', 2 => 'task'), ws_ai_new_names($proposals));
	pg_assert_same(array('x' => 'task', 1 => 'task'), ws_ai_new_names($proposals, 'task:create:2'), 'only what stands before it');
	pg_assert_same('3', ws_ai_new_free(ws_ai_new_names($proposals)));
	pg_assert_same('a', ws_ai_new_asked(array('new' => 'A')));
	pg_assert_same('a', ws_ai_new_asked(array('id' => 'new:a')));
	pg_assert_same('', ws_ai_new_asked(array('id' => 12)));

	$state = array('proposals' => $proposals);
	pg_assert_true(!empty(ws_ai_new_take_out($state, '1')['ok']));
	pg_assert_same(array('x' => 'task', 2 => 'task'), ws_ai_new_names($state['proposals']), 'taken out');
	pg_assert_true(isset(ws_ai_new_take_out($state, 'nobody')['error']));
}

function test_ai_new_records_once()
{
	$once = function ($tasks, $changes) {
		$out = ws_ai_new_once(array('tasks' => $tasks, 'changes' => $changes));

		return array(count($out['proposals']['tasks']), array_values(array_map(function ($change) {
			return (string) ($change['new'] ?? '');
		}, $out['proposals']['changes'])), $out['twins'], $out['proposals']);
	};
	$a = ai_new_records_test_change('a', array('title' => 'Wash', 'assignees' => array(5)));
	$b = ai_new_records_test_change('b', array('assignees' => array(5), 'title' => 'Wash'));
	$note = array('type' => 'task_note') + ai_new_records_test_change('n', array('text' => 'Hot water', 'task_id' => 'new:b'));

	$out = $once(array(), array('a' => $a, 'b' => $b, 'n' => $note));
	pg_assert_same(array('a', 'n'), $out[1], 'one card for a repeated record');
	pg_assert_same('new:a', $out[3]['changes']['n']['fields']['task_id'], 'what named the second names the first');
	pg_assert_same(1, $out[2]);
	pg_assert_same(array('a', 'b'), $once(array(), array('a' => $a, 'b' => $b + array('again' => true)))[1], 'two equal ones the request asked for');
	pg_assert_same(array('a', 'b'), $once(array(), array('a' => $a, 'b' => array('fields' => array('title' => 'Wash', 'assignees' => array(6))) + $b))[1], 'the same task for another person is another task');

	$out = $once(array(array('title' => ' WASH ', 'assignees' => array(5), 'new' => 'x')), array('n' => array('fields' => array('text' => 'Hot', 'task_id' => array('new:x', 7))) + $note, 'a' => $a));
	pg_assert_same(0, $out[0], 'a task proposed with both tools is one');
	pg_assert_same(array('a', 'n'), $out[1], 'and stands before what names it');
	pg_assert_same(array('new:a', 7), $out[3]['changes']['n']['fields']['task_id']);
	pg_assert_same(1, $once(array(array('title' => 'Wash', 'assignees' => array(6), 'new' => 'x')), array('a' => $a))[0], 'given to somebody else it is a second one');
	pg_assert_same(1, $once(array(array('title' => 'Wash', 'assignees' => array(5), 'new' => 'x', 'again' => true)), array('a' => $a))[0]);
}

function test_ai_new_records_told_and_line()
{
	$settled = function ($cards, $left = array(), $twins = 0) {
		return array('proposals' => array(), 'cards' => $cards, 'left' => $left, 'twins' => $twins);
	};
	$left = array(array('name' => 'Meeting', 'why' => 'It has no end.'));

	pg_assert_same('', ws_ai_new_told(3, $settled(3), false), 'three said, three kept');
	pg_assert_same('', ws_ai_new_told(null, $settled(0), false), 'an answer that proposes nothing is not asked');
	pg_assert_same('', ws_ai_new_told(0, $settled(0), true), 'an answer that says none stands there');
	pg_assert_contains('no card stands', ws_ai_new_told(3, $settled(0), false), 'cards said, none kept');
	pg_assert_contains('no card stands', ws_ai_new_told(null, $settled(0), true), 'proposed, refused, nothing kept');
	pg_assert_contains('Only 1', ws_ai_new_told(3, $settled(1), false));
	pg_assert_contains('Meeting is not kept: It has no end.', ws_ai_new_told(3, $settled(3, $left), false));
	pg_assert_contains('again true', ws_ai_new_told(2, $settled(1, array(), 1), false));

	pg_assert_same('', ws_ai_new_line(3, $settled(3), false, 0));
	pg_assert_same('', ws_ai_new_line(null, $settled(0), false, 0));
	pg_assert_same('', ws_ai_new_line(0, $settled(0), true, 0));
	pg_assert_same(lang('No proposal stands under this answer.'), ws_ai_new_line(3, $settled(0), false, 0));
	pg_assert_same(lang('Not everything this answer names stands under it.'), ws_ai_new_line(3, $settled(1), false, 0), 'said without a count');
	pg_assert_same('', ws_ai_new_line(2, $settled(1, array(), 1), false, 0), 'one card for two equal ones is nothing left out');
	pg_assert_contains('Meeting', ws_ai_new_line(3, $settled(3, $left), false, 0), 'what is left out is named to the person');
	pg_assert_contains('10', ws_ai_new_line(10, $settled(10), false, 10), 'the eleventh change is said');

	pg_assert_same('任務卡在下面。', ws_ai_new_worded('任務卡在下面。', ''), 'words of any language stay as they are');
	$kind = array('required' => array('start_date'), 'fields' => array('start_date' => array('date', 0, 'Start date', ''), 'title' => array('text', 9, 'Title', '')));
	pg_assert_same('Start date is required', ws_ai_new_labelled('start_date is required', $kind), 'the person reads the field\'s label');
	pg_assert_same('The title is long.', ws_ai_new_labelled('The title is long.', $kind), 'a plain word stays');

	$long = ws_ai_new_worded(str_repeat('語', 5000), 'The line.');
	pg_assert_true((mb_strlen($long) <= 3700) && (mb_substr($long, -9) === 'The line.'), 'a long answer never cuts the line off');

	// Words that count a proposal where none stands.
	pg_assert_same('The line.', ws_ai_new_none_first('I put it before you.', 'The line.', true), 'a short answer is the line');
	$long = ws_ai_new_none_first(str_repeat('語', 5000), 'The line.', true);
	pg_assert_true((mb_strlen($long) <= 3700) && (mb_substr($long, 0, 9) === 'The line.'), 'a long one opens with it');
	pg_assert_same("Words.\n\nThe line.", ws_ai_new_none_first('Words.', 'The line.', false));
	pg_assert_same('Words.', ws_ai_new_none_first('Words.', '', true));
	pg_assert_contains("(int) \$settled['cards'] === 0) && ((int) \$said > 0)", pg_test_function_source('ws_ai_new_agreed'));

	pg_assert_same('', ws_ai_new_final_told($settled(0), false));
	pg_assert_contains('none is shown', ws_ai_new_final_told($settled(0), true));
	pg_assert_contains('none is shown', ws_ai_new_final_told($settled(0, $left), false));

	foreach (array('ws_ai_new_told', 'ws_ai_new_line', 'ws_ai_new_settle', 'ws_ai_new_agreed') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_false(strpos($source, 'ws_ai_claims_done') !== false || strpos($source, 'preg_match') !== false, $name . ' reads no words');
	}
}

// "5-x" was read by its digits as person 5 and the task went to them.
function test_ai_new_records_assignee_is_a_whole_id()
{
	pg_assert_same(array('people' => array(5, 7), 'unread' => array()), ws_ai_assignees_read(array(5, '7', '<@user:5>', ' 5 ', null, ''), array(5, 7)));
	pg_assert_same(array('people' => array(), 'unread' => array()), ws_ai_assignees_read(array(9), array(5)), 'nobody of the team: left out, as before');

	foreach (array('5-x', 'x5', '5.5', '<@task:5>', '<@user:5> and <@user:7>', true, array(5), 0, -5) as $value) {
		$read = ws_ai_assignees_read(array($value), array(5, 55, 57));
		pg_assert_same(array(), $read['people'], json_encode($value) . ' is nobody');
		pg_assert_same(1, count($read['unread']), json_encode($value) . ' is told');
	}

	$source = pg_test_function_source('ws_ai_drafts_input');
	pg_assert_contains("ws_ai_assignees_read(\$task['assignees']", $source);
	pg_assert_contains("'error' => 'assignees: '", $source, 'the refusal names the field');
	pg_assert_true(ws_ai_new_task_mark(array('title' => 'a', 'assignees' => array('5-x'))) !== ws_ai_new_task_mark(array('title' => 'a', 'assignees' => array(5))));
}

function test_ai_new_records_propose_task()
{
	$paint = array('title' => 'Paint', 'assignees' => array(5));
	$proposals = array('tasks' => array($paint + array('new' => '1')));
	$place = function ($args, $more = array()) use ($proposals) {
		return ws_ai_new_task_place($more ?: $proposals, $args);
	};

	pg_assert_same('1', ws_ai_new_task_place(array(), $paint)['name']);
	pg_assert_same(0, $place(array('title' => ' Paint ', 'assignees' => array('<@user:5>'), 'priority' => 'normal'))['at'], 'repeated: the same one');
	$more = $place($paint + array('again' => true));
	pg_assert_same(array(null, '2'), array($more['at'], $more['name']), 'asked for twice: one more');
	pg_assert_same(null, $place(array('assignees' => array(6)) + $paint)['at'], 'the same work for another person');
	pg_assert_same(0, $place(array('title' => 'Repaint', 'new' => '1'))['at'], 'corrected in place');
	pg_assert_true($place($paint, array('changes' => array('k' => ai_new_records_test_change('a', array()))))['error'] === '');
	pg_assert_true($place($paint + array('new' => 'a'), array('changes' => array('k' => ai_new_records_test_change('a', array()))))['error'] !== '', 'a name taken by another record');

	$ten = array('tasks' => array());

	for ($i = 1; $i <= 10; $i++) {
		$ten['tasks'][] = array('title' => 'T' . $i, 'new' => (string) $i);
	}

	pg_assert_same(true, $place(array('title' => 'Eleventh'), $ten)['over']);
	pg_assert_same('', $place(array('title' => 'T3 again', 'new' => '3'), $ten)['error'], 'one of the ten is still corrected');
	pg_assert_contains('ws_ai_new_task_place(', pg_test_function_source('ws_ai_propose_task'));
}

function test_ai_new_records_held_in_source()
{
	pg_assert_true(ws_ai_holds_answer('propose_change', array('error' => 'x')), 'an answer of the same turn waits for a refused proposal');
	pg_assert_true(ws_ai_holds_answer('propose_task', null), 'and for one cut off');
	pg_assert_false(ws_ai_holds_answer('propose_change', array('ok' => true)));

	foreach (array('ws_ai_final', 'ws_ai_finish_answer', 'ws_ai_quota_close') as $name) {
		pg_assert_contains('ws_ai_new_agreed(', pg_test_function_source($name), $name . ' writes only what is kept');
	}

	pg_assert_contains('ws_change_new_resolve(', pg_test_function_source('ws_change_apply_check'), 'the dry run meets the same refusal');

	foreach (array('ws_change_apply', 'ws_change_dismiss', 'ws_change_sweep_stuck', 'ws_agent_change_undo', 'ws_claude_draft_accept', 'ws_claude_draft_dismiss') as $name) {
		pg_assert_contains('ws_change_new_decided(', pg_test_function_source($name), $name . ' tells the changes that name the record');
	}

	$replace = pg_test_function_source('ws_change_new_replace');
	pg_assert_contains('ws_channel_is_assistant_talk(', $replace, 'a card is replaced in the person\'s own talk only');
	pg_assert_contains('requested_by', $replace);
	pg_assert_contains('!$for_proposal && ws_change_new_replaces(', pg_test_function_source('ws_changes_input'), 'never by an application\'s proposal');
	pg_assert_same(array('kind' => 'change', 'id' => 12), ws_change_new_replaces('C12'));
	pg_assert_same(array('kind' => 'draft', 'id' => 5), ws_change_new_replaces('t5'));
	pg_assert_same(null, ws_change_new_replaces('d5.1'));
}

function test_ai_new_records_api_takes_a_name()
{
	foreach (array(true, false) as $scheduled) {
		$param = ws_api_changes_param('the person', true, $scheduled, $scheduled);
		pg_assert_same('string', $param['of']['new'] ?? '');
		pg_assert_contains('new:', $param['description']);
		pg_assert_same(!$scheduled, isset($param['of']['replaces']), 'an application is not offered to set a card aside');
	}
}
