<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page's content and design asked for on a task or in a note
 * (includes/workspace/assistant_page_proposals.php): where the proposal
 * stands, what ends it, who gets a link and a button, and that nobody but
 * the asker reads the words behind it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_calls.php');
require_once(__DIR__ . '/helpers/function_text.php');

ws_ai_cards_load();

/**
 * The functions under test copied under the prefix app_, with what they ask
 * of the site answered from $GLOBALS['app']. Defined once.
 */
function assistant_page_proposals_load()
{
	if (function_exists('app_ws_ai_task_answer')) {
		return;
	}

	$answers = array(
		'ws_ai_cards_load'          => 'return null;',
		'ws_ai_viewer'              => 'return $GLOBALS["app"]["asker"];',
		'ws_ai_talk_holds'          => 'return is_array(func_get_arg(1)) && $GLOBALS["app"]["talk"];',
		'ws_note_for'               => 'return $GLOBALS["app"]["note"];',
		'ws_note_locked_by_owner'   => 'return $GLOBALS["app"]["locked"];',
		'ws_task'                   => 'return $GLOBALS["app"]["task"];',
		'ws_can_see_task'           => 'return $GLOBALS["app"]["sees"];',
		'ws_design_ai'              => 'return true;',
		'pg_design_ai_ready'        => 'return true;',
		'pg_design_ai_user_may'     => 'return (int) (func_get_arg(0)["role"] ?? 3) <= 1;',
		'ws_person_name'            => 'return "Maria Rossi";',
		'ws_plain_text'             => 'return func_get_arg(1);',
		'ws_ai_talk_line_send'      => '$GLOBALS["app"]["sent"][] = func_get_arg(2); return $GLOBALS["app"]["line"];',
		'ws_ai_note_talk_post'      => '$GLOBALS["app"]["sent"][] = "note"; return $GLOBALS["app"]["line"];',
		'ws_ai_note_line_drop'      => '$GLOBALS["app"]["sent"][] = "drop"; return null;',
		'ws_ai_note_made_of'        => 'return 0;',
		'ws_talk_work_file'         => 'return array();',
		'ws_task_delegation_answer' => 'if (!$GLOBALS["app"]["open"]) { return false; } $GLOBALS["app"]["open"] = false; $GLOBALS["app"]["answer"] = func_get_arg(1); return true;',
		'ws_message'                => 'return array("id" => func_get_arg(0), "channel_id" => 70, "deleted_at" => 0);',
		'ws_channel'                => 'return array("id" => func_get_arg(0), "kind" => ((int) func_get_arg(0) === 70) ? "assistant" : "public");',
		'pg_design_ai_store_proposals' => '$GLOBALS["app"]["stored"][] = array_slice(func_get_args(), 1); return array("ok" => true);',
		'pg_design_ai_attach'       => '$GLOBALS["app"]["attached"][] = func_get_args(); return null;',
		'pg_design_ai_proposal'     => 'return $GLOBALS["app"]["proposal"];',
		'pg_design_ai_request_present' => 'return array("prompt" => func_get_arg(0)["note_text"]);',
		'pg_design_ai_ws_action'    => '$GLOBALS["app"]["pressed"][] = func_get_arg(1); return array("ok" => true, "error" => "");',
		'pg_design_ai_talk_pages'   => '$GLOBALS["app"]["pages"] = count(func_get_arg(0)); return array();',
		'pg_design_ai_talk_row_card' => 'return array("id" => "design:" . func_get_arg(0)["id"]);',
		'db'                        => '$GLOBALS["app"]["sql"][] = func_get_arg(0); return null;',
		'db_value'                  => 'return (strpos(func_get_arg(0), "GET_LOCK") !== false) ? 1 : ((strpos(func_get_arg(0), "design_proposals") !== false) ? $GLOBALS["app"]["kept"] : "running");',
		'db_item'                   => 'return $GLOBALS["app"]["found"];',
		'db_items'                  => '$GLOBALS["app"]["sql"][] = func_get_arg(0); return $GLOBALS["app"]["rows"];',
		'mysqli_affected_rows'      => 'return 1;',
	);
	$copied = pg_test_functions_followed(array('ws_ai_page_place_refusal', 'ws_ai_page_propose_refusal', 'ws_ai_pages_unplaced', 'ws_ai_pages_place', 'ws_ai_pages_drop', 'ws_ai_task_answer',
		'ws_ai_task_talk_post', 'ws_ai_task_page_line', 'ws_ai_note_line_words', 'ws_ai_note_answer', 'ws_claude_page_place_told', 'pg_design_ai_tools_allowed', 'pg_design_ai_linked_request', 'pg_design_ai_left_in_channel', 'pg_design_ai_words_open', 'pg_design_ai_talk_decide', 'pg_design_ai_talk_cards', 'pg_design_ai_answer_cards'), array_keys($answers));
	$code = '';

	foreach ($answers as $name => $body) {
		$code .= 'function app_' . $name . '() { ' . $body . " }\n";
	}

	$code .= implode("\n", $copied);

	$code = preg_replace('/(?<![A-Za-z0-9_\'"$>])(' . implode('|', array_merge(array_keys($copied), array_keys($answers))) . ')\(/', 'app_$1(', $code);
	eval(str_replace('db::$con', 'null', $code));
}

// A request asked on a task, or with $kind 'note' in a note.
function assistant_page_proposals_site($over = array(), $kind = 'task')
{
	assistant_page_proposals_load();
	$GLOBALS['app'] = $over + array(
		'asker' => array('id' => 3, 'role' => 1), 'talk' => true, 'note' => array('id' => 8), 'locked' => false, 'task' => array('id' => 5), 'sees' => true,
		'line' => 90, 'kept' => 0, 'open' => true, 'answer' => null, 'sent' => array(), 'stored' => array(), 'attached' => array(), 'pressed' => array(), 'sql' => array(),
		'proposal' => null, 'found' => null, 'rows' => array(),
	);

	return array('id' => 9, 'note_id' => ($kind === 'note') ? 8 : 0, 'task_id' => ($kind === 'task') ? 5 : 0, 'channel_id' => 0, 'message_id' => 0, 'page_id' => 0,
		'requested_by' => 3, 'agent' => 'ai', 'note_text' => 'Shorten the headline');
}

function assistant_page_proposals_lost()
{
	return array(
		'no talk with the assistant' => array(array('talk' => false), array('task', 'note')),
		'the asker left the team'    => array(array('asker' => null), array('task', 'note')),
		'the task is deleted'        => array(array('task' => null), array('task')),
		'the task is seen no more'   => array(array('sees' => false), array('task')),
		'the note is shared no more' => array(array('note' => null), array('note')),
		'the note is locked'         => array(array('locked' => true), array('note')),
	);
}

// Where a proposal has a place, and who may have a page proposed.
function test_assistant_page_proposals_place()
{
	foreach (array('task', 'note') as $kind) {
		$row = assistant_page_proposals_site(array(), $kind);
		pg_assert_same('', app_ws_ai_page_place_refusal($row, $GLOBALS['app']['asker']), $kind);
		pg_assert_same('', app_ws_ai_page_propose_refusal($row), $kind);

		$row = assistant_page_proposals_site(array('asker' => array('id' => 3, 'role' => 3)), $kind);
		pg_assert_true(app_ws_ai_page_propose_refusal($row) !== '', $kind . ': the asker changes no pages');
	}

	foreach (assistant_page_proposals_lost() as $why => $case) {
		foreach ($case[1] as $kind) {
			$row = assistant_page_proposals_site($case[0], $kind);
			pg_assert_true(app_ws_ai_page_place_refusal($row, $GLOBALS['app']['asker']) !== '', $kind . ': ' . $why);
			pg_assert_true(app_ws_ai_page_propose_refusal($row) !== '', $kind . ': ' . $why);
		}
	}

	$row = assistant_page_proposals_site(array('talk' => false, 'asker' => null));
	pg_assert_same('', app_ws_ai_page_place_refusal(array('task_id' => 0, 'note_id' => 0) + $row, null), 'a channel\'s stands in the channel');
}

// The page tools are given only where the proposal can stand.
function test_assistant_page_proposals_tools()
{
	foreach (array('task', 'note') as $kind) {
		$row = assistant_page_proposals_site(array('talk' => false), $kind);
		pg_assert_false(app_pg_design_ai_tools_allowed($row, $GLOBALS['app']['asker']), $kind . ' of a person with no talk');

		$row = assistant_page_proposals_site(array(), $kind);
		pg_assert_false(app_pg_design_ai_tools_allowed($row, array('id' => 3, 'role' => 3)), $kind . ' of a person who changes no pages');
	}
}

// A run's answer is kept once; its proposals go under one line of the talk.
function test_assistant_page_proposals_task_answer()
{
	$row = assistant_page_proposals_site();
	$pages = array(array('page_id' => 4, 'ops' => array(), 'summary' => ''), array('page_id' => 6, 'ops' => array(), 'summary' => 'Its own'));

	pg_assert_true(app_ws_ai_task_answer($row, 'A shorter headline.', $pages, array('app_id' => 2)));
	pg_assert_same(1, count($GLOBALS['app']['sent']));
	pg_assert_contains('<#task:5>', $GLOBALS['app']['sent'][0]);
	pg_assert_contains('Shorten the headline', $GLOBALS['app']['sent'][0]);
	pg_assert_same(array('A shorter headline.', 'Its own'), array_column($GLOBALS['app']['stored'][0][0], 'summary'), 'a proposal without a summary says the answer\'s words');
	pg_assert_same(array('ai', 2, 70, 90), array_slice($GLOBALS['app']['stored'][0], 1));
	pg_assert_same('A shorter headline.', $GLOBALS['app']['answer']);

	pg_assert_false(app_ws_ai_task_answer($row, 'Again', $pages, array('app_id' => 2)), 'closed already');
	pg_assert_same(1, count($GLOBALS['app']['stored']), 'and nothing is kept twice');

	$row = assistant_page_proposals_site();
	app_ws_ai_task_answer($row, 'Words alone.', array(), array('app_id' => 2));
	pg_assert_same(array(), $GLOBALS['app']['sent'], 'no proposal, no line in the talk');
}

// Claude's are kept before the answer and only get their line with it; a
// place lost meanwhile sets them aside and the answer says none stands.
function test_assistant_page_proposals_kept_before()
{
	$row = array('agent' => 'claude') + assistant_page_proposals_site(array('kept' => 1));
	app_ws_ai_task_answer($row, 'Proposed.', array(), array('app_id' => 2));
	pg_assert_same(array(array(9, 70, 90)), $GLOBALS['app']['attached']);
	pg_assert_same(array(), $GLOBALS['app']['stored']);

	foreach (assistant_page_proposals_lost() as $why => $case) {
		if (!in_array('task', $case[1], true)) {
			continue;
		}

		$row = array('agent' => 'claude') + assistant_page_proposals_site($case[0] + array('kept' => 1));
		pg_assert_true(app_ws_ai_task_answer($row, 'Proposed.', array(), array('app_id' => 2)), $why);
		pg_assert_same(array(), $GLOBALS['app']['sent'], $why . ': nothing is written');
		pg_assert_contains(lang('No proposal stands under this answer.'), $GLOBALS['app']['answer'], $why);
		pg_assert_contains("status = 'dismissed'", implode(' ', $GLOBALS['app']['sql']), $why);
	}
}

// The same for a note, whose words are kept last.
function test_assistant_page_proposals_note_answer()
{
	$pages = array(array('page_id' => 4, 'ops' => array()));

	$row = assistant_page_proposals_site(array(), 'note');
	pg_assert_same(array('ok' => true, 'closed' => true, 'error' => ''), app_ws_ai_note_answer($row, 'Shorter.', array(), array('app_id' => 2), $pages));
	pg_assert_same(array('note'), $GLOBALS['app']['sent']);
	pg_assert_same(1, count($GLOBALS['app']['stored']));

	$row = assistant_page_proposals_site(array('line' => 0), 'note');
	pg_assert_false(app_ws_ai_note_answer($row, 'Shorter.', array(), array('app_id' => 2), $pages)['ok'], 'no place: the model is told');
	pg_assert_same(array(), $GLOBALS['app']['stored']);

	$row = array('agent' => 'claude') + assistant_page_proposals_site(array('line' => 0, 'kept' => 1), 'note');
	pg_assert_true(app_ws_ai_note_answer($row, 'Shorter.', array(), array('app_id' => 2))['closed'], 'Claude\'s answer is not refused for ever');
	pg_assert_contains(lang('No proposal stands under this answer.'), implode(' ', $GLOBALS['app']['sql']));

	$row = assistant_page_proposals_site(array(), 'note');
	app_ws_ai_note_answer($row, 'Words.', array(), array('app_id' => 2));
	pg_assert_same(array('drop'), $GLOBALS['app']['sent'], 'nothing proposed, no line');
}

// Only the asker gets the link; nobody reads the page's name there.
function test_assistant_page_proposals_task_line()
{
	$row = assistant_page_proposals_site();
	$place = array('channel_id' => 70, 'message_id' => 90, 'count' => 2);

	pg_assert_contains('channel=70&message=90', app_ws_ai_task_page_line(array('id' => 3), $row, $place));
	pg_assert_same(app_ws_ai_note_line_words($row, 2), app_ws_ai_task_page_line(array('id' => 4), $row, $place));
	pg_assert_same('', app_ws_ai_task_page_line(array('id' => 3), $row, null));
}

// A proposal is decided in the talk it stands in, and in no other.
function test_assistant_page_proposals_decide()
{
	assistant_page_proposals_site(array('found' => array('request_id' => 9, 'stands_in' => 70, 'channel_id' => 0)));
	pg_assert_true(app_pg_design_ai_talk_decide(array('id' => 3, 'role' => 1), array('id' => 70), 12, 'apply')['ok']);
	pg_assert_same(array('apply'), $GLOBALS['app']['pressed']);

	foreach (array(71, 0) as $talk) {
		pg_assert_false(app_pg_design_ai_talk_decide(array('id' => 4, 'role' => 1), array('id' => $talk ?: 72), 12, 'apply')['ok'], 'another talk');
	}

	pg_assert_same(1, count($GLOBALS['app']['pressed']));
}

// The words of a task, a note or a talk are not read through a proposal's
// number by another designer; a channel's are as before.
function test_assistant_page_proposals_words_kept()
{
	$designer = array('id' => 4, 'role' => 1);
	$proposal = array('request_id' => 9, 'message_id' => 90, 'page_id' => 4, 'channel_id' => 70);

	foreach (array('task' => array('task_id' => 5), 'note' => array('note_id' => 8), 'talk' => array('channel_id' => 70)) as $kind => $place) {
		$found = $place + array('id' => 9, 'requested_by' => 3, 'note_id' => 0, 'task_id' => 0, 'page_id' => 0, 'node_id' => '', 'channel_id' => 0, 'note_text' => 'private');
		assistant_page_proposals_site(array('proposal' => $proposal, 'found' => $found));
		pg_assert_same(null, app_pg_design_ai_linked_request($designer, 12, 4), $kind . ': another designer');
		pg_assert_same(array('prompt' => 'private'), app_pg_design_ai_linked_request(array('id' => 3, 'role' => 1), 12, 4), $kind . ': the asker');
	}

	assistant_page_proposals_site(array('proposal' => array('channel_id' => 5) + $proposal, 'found' => array('channel_id' => 5, 'requested_by' => 3, 'note_text' => 'open', 'page_id' => 0) + $found));
	pg_assert_same(array('prompt' => 'open'), app_pg_design_ai_linked_request($designer, 12, 4), 'a channel\'s');
}

// The cards stand by the answer's own message, or by the page's request it
// closes; read with one query.
function test_assistant_page_proposals_answer_cards()
{
	assistant_page_proposals_site(array('rows' => array(
		array('id' => 1, 'request_id' => 20, 'message_id' => 0, 'page_id' => 4),
		array('id' => 2, 'request_id' => 9, 'message_id' => 90, 'page_id' => 4),
		array('id' => 3, 'request_id' => 9, 'message_id' => 90, 'page_id' => 4),
	)));
	$cards = app_pg_design_ai_answer_cards(array(90, 91), array(91 => 20), array('id' => 3));

	pg_assert_same(array('design:2', 'design:3'), array_column($cards[90], 'id'));
	pg_assert_same(array('design:1'), array_column($cards[91], 'id'));
	pg_assert_same(array(1, 3), array(count($GLOBALS['app']['sql']), $GLOBALS['app']['pages']), 'one read of the proposals, one of their pages');
	pg_assert_same(array(), app_pg_design_ai_answer_cards(array(), array(), array('id' => 3)));
}

// Both assistants are told where it goes and not to name the page.
function test_assistant_page_proposals_told()
{
	pg_assert_contains('Maria Rossi', ws_ai_page_place_rule('Maria Rossi'));
	pg_assert_contains('without its name', ws_ai_page_place_rule('Maria Rossi'));

	$row = assistant_page_proposals_site();
	$told = implode(' ', app_ws_claude_page_place_told($row, $GLOBALS['app']['asker']));
	pg_assert_contains('"request_id": 9', $told);
	pg_assert_contains('without its name', $told);
	pg_assert_same(array(), app_ws_claude_page_place_told($row, array('id' => 3, 'role' => 3)), 'nothing for a person who changes no pages');
}
