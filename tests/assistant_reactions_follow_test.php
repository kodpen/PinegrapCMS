<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reactions under the lines of the Assistant column that are
 * drawn already: a reading of the talk brings those that changed since the
 * reading before it, in the tab that asked and in another one, with no
 * request more; a press of the person's own is not undone by a reading that
 * began before it. The scripts run under Node on a small document
 * (tests/helpers/small_dom.js).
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
require_once(__DIR__ . '/assistant_column_place_test.php');

/**
 * Runs $script with a talk whose lines can be reacted to and whose first
 * reading was made at 100. under(id) is what stands under a line.
 */
function assistant_reactions_follow_run($script)
{
	return assistant_column_place_run($script, 0, assistant_column_place_tabs() . <<<'JS'
var plainData = talkData;
talkData = function (count) {
    var data = plainData(count);
    data.moment = 100;
    data.lines.forEach(function (one) { one.reactions = []; one.can_react = true; });
    data.lines[2].reactions = [mark('😀', true)];
    return data;
};
function mark(emoji, mine) { return {emoji: emoji, count: 1, mine: !!mine, who: ['A']}; }
function asking(id) { var one = line(id, true); one.reactions = []; one.can_react = true; return one; }
function under(id) {
    var rows = talk.querySelectorAll('.pg-assistant-line').filter(function (one) { return one.getAttribute('data-line') === String(id); });
    if (rows.length !== 1) { return rows.length + ' lines'; }
    return rows[0].querySelectorAll('.pg-assistant-react-emoji').map(function (one) { return one.textContent; }).join('');
}
function press(id) {
    talk.querySelectorAll('.pg-assistant-line').filter(function (one) { return one.getAttribute('data-line') === String(id); })[0]
        .querySelector('.pg-assistant-react').dispatchEvent({type: 'click', stopPropagation: function () {}});
}
function sinces() { return syncs().map(function (one) { return one.fields.since; }); }

JS
	);
}

function test_assistant_reactions_follow_the_answer_in_the_tab_that_asked()
{
	$got = assistant_reactions_follow_run(<<<'JS'
column.querySelector('.pg-assistant-field').value = 'How many products?';
column.querySelector('form').dispatchEvent({type: 'submit'});
asked('assistant_talk_send')[0].answer({message_id: 13});
syncs()[0].answer({lines: [asking(13)], running: true, moment: 103, reacted: []});
out.asked = under(13);
runTimers();
syncs()[1].answer({lines: [], running: true, moment: 106, reacted: [{id: 13, reactions: [mark('👀')]}]});
out.works = under(13);
runTimers();
syncs()[2].answer({lines: [line(14)], running: false, moment: 109, reacted: [{id: 13, reactions: [mark('✅')]}, {id: 900, reactions: [mark('✅')]}]});
out.answered = under(13);
out.lines = drawn();
out.other = under(3);
out.reads = syncs().length;
out.since = sinces();
runTimers();
out.idle = syncs().length;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same('', $got['asked']);
	pg_assert_same('👀', $got['works'], 'the assistant has seen it');
	pg_assert_same('✅', $got['answered'], 'the answer comes with the question\'s own reaction');
	pg_assert_same(range(1, 14), $got['lines'], 'each line once, and none the talk does not show');
	pg_assert_same('😀', $got['other'], 'a line nothing is said of keeps its own');
	pg_assert_same(array(100, 103, 106), $got['since'], 'each reading asks from the moment of the one before');
	pg_assert_same(3, $got['reads'], 'no reading but those that wait for the answer');
	pg_assert_same(3, $got['idle'], 'and none after it');
}

function test_assistant_reactions_follow_in_another_tab()
{
	$got = assistant_reactions_follow_run(<<<'JS'
tells({wrote: 'claude', page: 'other'});
var question = asking(13);
question.reactions = [mark('👀')];
syncs()[0].answer({lines: [question], running: true, moment: 103, reacted: []});
out.works = under(13);
runTimers();
syncs()[1].answer({lines: [], running: false, moment: 106, reacted: [{id: 13, reactions: []}]});
out.failed = under(13);
leaves();
enters();
var last = syncs()[syncs().length - 1];
out.since = last.fields.since;
last.answer({lines: [], running: false, moment: 200, reacted: [{id: 3, reactions: [mark('🎉')]}]});
out.entered = under(3);
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same('👀', $got['works']);
	pg_assert_same('', $got['failed'], 'the last reaction taken away leaves none');
	pg_assert_same(106, $got['since']);
	pg_assert_same('🎉', $got['entered'], 'a tab entered again draws what changed on a line it had');
}

function test_assistant_reactions_keep_a_press_made_meanwhile()
{
	$got = assistant_reactions_follow_run(<<<'JS'
tells({wrote: 'claude', page: 'other'});
syncs()[0].answer({lines: [asking(13)], running: true, moment: 103, reacted: []});
runTimers();
// Read before the press reached the server, answered after it.
press(3);
asked('ws_react')[0].answer({message: {id: 3, reactions: []}});
syncs()[1].answer({lines: [line(14)], running: false, moment: 106, reacted: [{id: 3, reactions: [mark('😀', true)]}, {id: 13, reactions: [mark('✅')]}]});
out.pressed = under(3);
var next = syncs()[syncs().length - 1];
out.since = next.fields.since;
next.answer({lines: [], running: false, moment: 107, reacted: [{id: 3, reactions: []}, {id: 13, reactions: [mark('✅')]}]});
out.after = [under(3), under(13)];
out.reads = syncs().length;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same('', $got['pressed'], 'the reading that began before the press does not undo it');
	pg_assert_same(103, $got['since'], 'the next one asks from the same moment again');
	pg_assert_same(array('', '✅'), $got['after'], 'and brings both');
	pg_assert_same(3, $got['reads']);
}

function test_assistant_reactions_are_read_once_more_after_a_press_with_nothing_due()
{
	$got = assistant_reactions_follow_run(<<<'JS'
leaves();
enters();
press(3);
syncs()[0].answer({lines: [], running: false, moment: 106, reacted: [{id: 5, reactions: [mark('✅')]}]});
out.waits = [under(5), syncs().length];
asked('ws_react')[0].answer({message: {id: 3, reactions: []}});
out.reads = syncs().length;
syncs()[1].answer({lines: [], running: false, moment: 107, reacted: [{id: 3, reactions: []}, {id: 5, reactions: [mark('✅')]}]});
out.after = [under(3), under(5)];
runTimers();
press(5);
asked('ws_react')[1].answer({message: {id: 5, reactions: []}});
out.idle = syncs().length;
JS
	);

	if ($got === null) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	pg_assert_same(array('', 1), $got['waits'], 'nothing is taken while the press is on its way');
	pg_assert_same(2, $got['reads'], 'what was passed over is read once');
	pg_assert_same(array('', '✅'), $got['after']);
	pg_assert_same(2, $got['idle'], 'a press in an idle talk reads nothing');
}

// The server's part: the reactions of the talk's touched lines, read from
// the talk the person was found by and up to the newest line they have.
function test_assistant_reactions_of_the_touched_lines()
{
	$source = '$GLOBALS["asked"] = array();
function ws_messages_touched($channel, $since, $upto, $after = 0, $limit = 50, $user = 0) { $GLOBALS["asked"][] = array($channel, $since, $upto, $after, $limit, $user); return ($since > 0 && $upto > 0) ? array(array("id" => "13"), array("id" => "15")) : array(); }
function ws_reactions_map($ids, $viewer) { $GLOBALS["asked"][] = array($ids, $viewer["id"]); return array(15 => array(array("emoji" => "x", "count" => 1, "mine" => false, "who" => array("A")))); }
' . pg_test_function_source('ws_talk_reacted') . '
$got = ws_talk_reacted(array("id" => 7), array("id" => "4"), "100", "16");
$asked = $GLOBALS["asked"];
echo json_encode(array($got, $asked, ws_talk_reacted(array("id" => 7), array("id" => "4"), "", 16), ws_talk_reacted(array("id" => 7), array("id" => "4"), array("1"), 16)));';
	$got = pg_test_php_run($source);

	if ($got === null) {
		pg_assert_true(true, 'PHP cannot be started again');
		return;
	}

	pg_assert_same(array(
		array('id' => 13, 'reactions' => array()),
		array('id' => 15, 'reactions' => array(array('emoji' => 'x', 'count' => 1, 'mine' => false, 'who' => array('A')))),
	), $got[0], 'an empty list where the last reaction went');
	pg_assert_same(array(array(4, 100, 16, 0, 200, 0), array(array(13, 15), 7)), $got[1], 'the lines of this talk alone, up to the newest one held');
	pg_assert_same(array(), $got[2], 'a screen that names no moment is told nothing');
	pg_assert_same(array(), $got[3]);
}

function test_assistant_reactions_moment_is_taken_before_the_talk_is_read()
{
	foreach (array('pg_assistant_talk_open' => 'ws_talk_page(', 'pg_assistant_talk_sync' => 'ws_talk_since(') as $function => $read) {
		$source = pg_test_function_source($function);
		$moment = strpos($source, '$moment = time();');

		pg_assert_true(($moment !== false) && ($moment < strpos($source, $read)), $function . ' takes the moment first');
	}

	$sync = pg_test_function_source('pg_assistant_talk_sync');
	pg_assert_contains('ws_talk_reacted($viewer, $talk, $request[\'since\'] ?? 0, $request[\'after_id\'] ?? 0)', $sync, 'the talk is the one found for the person');
	pg_assert_true(strpos($sync, 'ws_talk_reacted(') > strpos($sync, 'ws_talk_added_open_now('), 'read after the open requests, so an answer\'s reaction is in the reading that ends with it');
}
