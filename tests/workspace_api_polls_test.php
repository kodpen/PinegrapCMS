<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a poll over the Workspace API: closed_at on the poll, can_vote
 * false past closes_at and in an earlier version of the conversation, and
 * the field the vote, change and close refusals name.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_question.php');

// A ws_polls row as the vote finds it.
function ws_api_polls_test_row($closes_at = 0, $closed_at = 0)
{
	return array('id' => 14, 'message_id' => 5601, 'channel_id' => 3, 'closes_at' => $closes_at, 'closed_at' => $closed_at, 'multiple' => 0, 'anonymous' => 0);
}

function ws_api_polls_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// An open poll in the current conversation takes a vote.
function test_ws_poll_vote_state_open()
{
	$state = ws_poll_vote_state(ws_api_polls_test_row(time() + 3600), false);

	pg_assert_true($state['ok'], 'open until an hour from now');
	pg_assert_true(ws_poll_vote_state(ws_api_polls_test_row(0), false)['ok'], 'open until somebody closes it');
}

// Past closes_at but not yet closed: no vote, said on closes_at, and the
// vote closes it.
function test_ws_poll_vote_state_past_closes_at()
{
	$state = ws_poll_vote_state(ws_api_polls_test_row(time() - 60), false);

	pg_assert_false($state['ok'], 'its time ran out');
	pg_assert_same('closes_at', $state['field']);
	pg_assert_true($state['expired'], 'the vote closes it');
	pg_assert_same(lang('The poll is closed.'), $state['error']);
}

// Closed: no vote, said on closes_at, nothing left to close.
function test_ws_poll_vote_state_closed()
{
	$state = ws_poll_vote_state(ws_api_polls_test_row(0, time() - 600), false);

	pg_assert_false($state['ok']);
	pg_assert_same('closes_at', $state['field']);
	pg_assert_false($state['expired'], 'already closed');
}

// In an earlier version of the conversation: no vote, said on message_id,
// and the poll is left as it was even past its time.
function test_ws_poll_vote_state_earlier_version()
{
	$state = ws_poll_vote_state(ws_api_polls_test_row(time() + 3600), true);

	pg_assert_false($state['ok'], 'kept as it was');
	pg_assert_same('message_id', $state['field']);
	pg_assert_same(lang('This message is in an earlier version of the conversation, which is kept as it was.'), $state['error']);
	pg_assert_false(ws_poll_vote_state(ws_api_polls_test_row(time() - 60), true)['expired'], 'not closed by a refused vote');
}

// The card's can_vote is the vote's own state, so the panel and the API agree.
function test_ws_polls_map_can_vote_asks_the_vote_state()
{
	$source = ws_api_polls_test_source('ws_polls_map');

	pg_assert_contains('ws_poll_vote_state(', $source, 'can_vote from the vote state');
	pg_assert_contains("'closed_at'", $source, 'the closing time is carried');
	pg_assert_contains('ws_poll_vote_state(', ws_api_polls_test_source('ws_poll_vote_check'), 'the vote meets the same state');
}

// closed_at on the poll: null while open, the closing time once closed.
function test_ws_api_poll_present_closed_at()
{
	$closed = 1793091600;
	$present = ws_api_poll_present(array('id' => 14, 'closed' => true, 'closed_at' => $closed, 'closes_at' => 0, 'voters' => 0, 'options' => array(), 'result_id' => 0));

	pg_assert_same(api_time($closed), $present['closed_at']);
	pg_assert_same(null, ws_api_poll_present(array('id' => 14, 'closed_at' => 0, 'closes_at' => 0, 'voters' => 0, 'options' => array(), 'result_id' => 0))['closed_at'], 'open');
	pg_assert_same('datetime?', ws_api_poll_schema()['closed_at'] ?? null, 'declared');
	pg_assert_same(array_keys(ws_api_poll_schema()), array_keys($present), 'the answer has the declared fields in order');
}

// The refusals name their field: message_id for an earlier version, closes_at
// for a closed or expired poll, on the vote, the change and the close alike;
// the vote refuses through the same function before a dry run stops.
function test_ws_api_poll_refusals_name_their_field()
{
	pg_assert_contains("ws_api_poll_refused(lang('This message is in an earlier version of the conversation, which is kept as it was.'), 'message_id')", ws_api_polls_test_source('ws_api_poll_or_404'), 'an earlier version');

	$refused = ws_api_polls_test_source('ws_api_poll_refused');
	pg_assert_contains("lang('The poll is closed.')", $refused, 'a closed poll');
	pg_assert_contains("'closes_at'", $refused, 'named on closes_at');

	$vote = ws_api_polls_test_source('ws_api_polls_vote');
	pg_assert_contains("ws_api_poll_refused(\$checked['error'], \$checked['field'])", $vote, 'the vote refusal');
	pg_assert_true(strpos($vote, "ws_api_poll_refused(\$checked['error']") < strpos($vote, 'api_dry_run_stop('), 'a dry run meets it');
	pg_assert_contains('ws_api_poll_or_404(', ws_api_polls_test_source('ws_api_polls_update'), 'the change');
	pg_assert_contains('ws_api_poll_or_404(', ws_api_polls_test_source('ws_api_polls_close'), 'the close');
}

// An application's question is rehearsed with the settings it will be kept
// to: no anonymous vote and no closing time, and agent_question reported.
function test_ws_api_poll_create_rehearsal_agent_question()
{
	$closes = time() + 86400;
	$checked = array('options' => array('a', 'b'), 'closes_at' => $closes);
	$data = array('multiple' => true, 'anonymous' => true);

	$agent = ws_api_poll_create_rehearsal(7, $checked, $data, 1);

	pg_assert_same(7, $agent['channel_id']);
	pg_assert_same(array('a', 'b'), $agent['options']);
	pg_assert_true($agent['multiple'], 'multiple is kept');
	pg_assert_false($agent['anonymous'], 'an agent question is never anonymous');
	pg_assert_same(0, $agent['closes_at'], 'an agent question has no closing time');
	pg_assert_true($agent['agent_question'], 'reported as an agent question');

	$person = ws_api_poll_create_rehearsal(7, $checked, $data, 0);

	pg_assert_true($person['anonymous'], 'a person\'s poll keeps anonymous');
	pg_assert_same($closes, $person['closes_at'], 'a person\'s poll keeps its closing time');
	pg_assert_false($person['agent_question']);
}

// The rehearsal is built with the flag ws_poll_create() stores, before the
// dry run stops.
function test_ws_api_polls_create_rehearses_kept_settings()
{
	$create = ws_api_polls_test_source('ws_api_polls_create');

	pg_assert_contains('ws_agent_question_ready() ? ws_agent_question_flag($app_id, $writer[\'via_client_id\']) : 0', $create, 'the stored flag');
	pg_assert_true(strpos($create, 'ws_api_poll_create_rehearsal(') < strpos($create, 'api_dry_run_stop('), 'built before the stop');
	pg_assert_contains('ws_agent_question_settings(', ws_api_polls_test_source('ws_api_poll_create_rehearsal'), 'the settings applied');
}

// The texts say what an application's question does: settled by the first
// answer, taken back and not closed, no closing time and no hidden vote.
function test_ws_api_polls_texts_tell_the_agent_question()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array('workspace.polls.create', 'workspace.polls.close', 'workspace.polls.again') as $id) {
		pg_assert_contains('agent question', $routes[$id]['description'], $id);
		pg_assert_contains('the first answer', $routes[$id]['description'], $id . ' says what settles it');
		pg_assert_contains('/workspace/polls/{id}/withdraw', $routes[$id]['description'], $id . ' names the way back');
	}

	$create = $routes['workspace.polls.create'];

	// The description is the MCP tool's text: closes_at is told of in details
	// and in the parameter, for a person's poll.
	pg_assert_false(strpos($create['description'], 'closes_at'), 'no closing time promised');
	pg_assert_false(strpos($create['description'], '/close'), 'no close promised');
	pg_assert_contains("closes_at closes a person's poll by itself", $create['details']);
	pg_assert_contains('422', $routes['workspace.polls.close']['description']);

	foreach (array('workspace.polls.create' => array('anonymous', 'closes_at'), 'workspace.polls.again' => array('closes_at')) as $id => $names) {
		$params = array_column($routes[$id]['params'], 'description', 'name');

		foreach ($names as $name) {
			pg_assert_contains('Not kept in an agent question', $params[$name], $id . ' ' . $name);
		}
	}

	// What the texts say is what is stored and refused.
	pg_assert_same(array('multiple' => 1, 'anonymous' => 0, 'closes_at' => 0), ws_agent_question_settings(array('multiple' => 1, 'anonymous' => 1, 'closes_at' => 1893456000), true));
	pg_assert_true(ws_agent_question_close_refusal(array('agent_question' => 1, 'closed_at' => 0)) !== '', 'an open one is not closed by hand');
}
