<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the votes of agents in the polls of their agent channel
 * (includes/workspace/poll_agent_votes.php): who is let in at the API's door,
 * whose vote it is, how people and agents are told apart in the result, what
 * an anonymous poll keeps, and what a woken agent is given of the poll.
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
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/helpers/poll_votes_world.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_channel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_agent_votes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/interact.php');

// Channel 3 is an agent channel here, 8 another one without the agent, 9 an
// ordinary channel with it, 5 a discussion of channel 3. Agent 1 (application
// 70, "Merger") is of 3 and 9, agent 2 (71, "Scout") of 3; application 72 is
// no agent. The key's owner is person 4. Polls 1 (anonymous, several answers)
// and 2 are the world's; 5, 8 and 9 are asked in the channels of those
// numbers, 10 is an agent question. $call(app, poll, options, device) votes
// over the API: 'ok', or what refused it.
function workspace_poll_agent_votes_test_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$api = '';

	foreach (array(
		'ws_api_polls_vote'              => 'api_resources.php',
		'ws_api_person_only'             => 'api_caller.php',
		'ws_api_own_words_only'          => 'api_caller.php',
		'ws_api_poll_refused'            => 'api_resources.php',
		'ws_api_device_writes_as_person' => 'api_caller.php',
	) as $name => $file) {
		$api .= pg_test_function_text('includes/workspace/' . $file, $name) . "\n";
	}

	$api = preg_replace('/^\s*require_once\(.*poll_agent_votes\.php.*$/m', '', $api) . pg_test_function_text('includes/workspace/api_agent_requests.php', 'ws_api_agent_caller_row') . "\n";

	$setting = <<<'PHP'
$rooms = array(3 => array('agent_channel' => 1), 5 => array('kind' => 'thread', 'about' => 3), 8 => array('agent_channel' => 1));
$pdo->exec("INSERT INTO api_apps VALUES (70, 'Merger'), (71, 'Scout'), (72, 'Shop sync');
INSERT INTO ws_agents (id, app_id, handle, name) VALUES (1, 70, 'merger', 'Merger'), (2, 71, 'scout', 'Scout');
INSERT INTO ws_channel_agents (channel_id, agent_id) VALUES (3, 1), (3, 2), (9, 1);
INSERT INTO ws_messages (id, channel_id) VALUES (105, 5), (108, 8), (109, 9), (110, 3);
INSERT INTO ws_polls (id, channel_id, message_id, agent_question) VALUES (5, 5, 105, 0), (8, 8, 108, 0), (9, 9, 109, 0), (10, 3, 110, 1);
INSERT INTO ws_poll_options (id, poll_id, label, sort) VALUES (51, 5, 'A', 1), (81, 8, 'A', 1), (91, 9, 'A', 1), (101, 10, 'A', 1);");
$session = array('app' => 0, 'device' => null);
class ApiStop extends Exception {}
function api_current_app() { return array('id' => $GLOBALS['session']['app'], 'owner' => array()); }
function api_current_device() { return $GLOBALS['session']['device']; }
function api_fail($status, $code, $message) { throw new ApiStop($status . ' ' . $message); }
function api_fail_validation($message, $field = null) { throw new ApiStop('422 ' . $message); }
function api_fail_not_found($what) { throw new ApiStop('404'); }
function api_dry_run_requested() { return false; }
function api_dry_run_stop($what, $kind, $detail) {}
function ws_api_app_id() { return $GLOBALS['session']['app']; }
function ws_api_viewer() { return array('id' => 4, 'role' => 3, 'member' => true); }
function ws_api_poll_or_404($viewer, $id) { return ws_poll($id); }
function ws_api_poll_message_ok($viewer, $poll) {}
$call = function ($app, $poll, $options, $device = null) {
	$GLOBALS['session'] = array('app' => $app, 'device' => $device);
	try {
		ws_api_polls_vote(array('id' => $poll, 'option_ids' => $options, 'other_text' => 'words'));
	} catch (ApiStop $stop) {
		return $stop->getMessage();
	}
	return 'ok';
};
$rows = function ($poll) {
	return array_map(function ($row) { return implode(':', $row); }, db_items('SELECT option_id, user_id, guest_id, app_id FROM ws_poll_votes WHERE poll_id = ' . (int) $poll . ' ORDER BY option_id, user_id, app_id'));
};

PHP;

	$run = pg_test_php_run(workspace_poll_votes_world() . $api . $setting . $scenario);

	if (is_array($run) && isset($run['error'])) {
		pg_assert_same('', $run['error'], 'the scenario ran');

		return null;
	}

	return $run;
}

function test_ws_poll_agent_votes_doors()
{
	$run = workspace_poll_agent_votes_test_run(<<<'PHP'
$out = array(
	'own'        => $call(70, 2, array(21)),
	'discussion' => $call(70, 5, array(51)),
	'elsewhere'  => $call(70, 8, array(81)),
	'ordinary'   => $call(70, 9, array(91)),
	'no_agent'   => $call(72, 2, array(21)),
	'question'   => $call(70, 10, array(101)),
	'connection_question' => $call(70, 10, array(101), array('id' => 1, 'oauth_client_id' => 6)),
	'person'     => $call(70, 2, array(21), array('id' => 1, 'oauth_client_id' => 0)),
	'connection' => $call(70, 9, array(91), array('id' => 1, 'oauth_client_id' => 6)),
);
db("UPDATE ws_agents SET status = 'paused' WHERE id = 1");
$out['paused'] = $call(70, 2, array());
db("UPDATE ws_agents SET status = 'active' WHERE id = 1");
db('UPDATE ws_channel_agents SET allowed = 0 WHERE agent_id = 1 AND channel_id = 3');
$out['taken_out'] = $call(70, 2, array());
db('UPDATE ws_channel_agents SET allowed = 1');
$rooms[3]['agent_channel'] = 0;
$out['ordinary_now'] = $call(70, 2, array());
$rooms[3]['agent_channel'] = 1;
db('UPDATE ws_polls SET closed_at = 5 WHERE id = 2');
$out['closed'] = $call(70, 2, array());
$out['rows'] = array($rows(2), $rows(5), $rows(8), $rows(9), $rows(10));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	// The words of the refusal every key had before.
	$refused = '403 ' . 'Only the person, signed in on a device, can give this answer; an application cannot give it for them.';

	pg_assert_same(array('ok', 'ok'), array($run['own'], $run['discussion']), 'an agent in its agent channel, and in a discussion of it');

	foreach (array('elsewhere', 'ordinary', 'no_agent', 'question', 'paused', 'taken_out', 'ordinary_now') as $door) {
		pg_assert_same($refused, $run[$door], $door);
	}

	pg_assert_contains('403 ', $run['connection_question'], 'a connection answers no question an application asked');
	pg_assert_same(array('ok', 'ok'), array($run['person'], $run['connection']), 'a device and a connection stay their person');
	pg_assert_same('422 The poll is closed.', $run['closed']);
	pg_assert_same(array(array('21:0:0:70', '21:4:0:0'), array('51:0:0:70'), array(), array('91:4:0:0'), array()), $run['rows'],
		'the agent\'s vote is its own, beside its owner\'s; a refused call leaves a vote cast before');
}

function test_ws_poll_agent_vote_changes_and_is_taken_back()
{
	$run = workspace_poll_agent_votes_test_run(<<<'PHP'
$out = array();
ws_poll_vote_write(1, 4, 0, array(11, 12));
ws_poll_vote_write(1, 0, 6, array(11));
$call(71, 1, array(11));
$out['two'] = array($call(70, 1, array(11, 12)), count($rows(1)));
$out['changed'] = array($call(70, 1, array(13)), $rows(1));
$out['back'] = array($call(70, 1, array()), $rows(1));
$out['one_answer'] = $call(70, 2, array(21, 22));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('ok', 6), $run['two'], 'several options of one agent');
	pg_assert_same(array('ok', array('11:0:6:0', '11:0:0:71', '11:4:0:0', '12:4:0:0', '13:0:0:70')), $run['changed'], 'only its own rows are replaced');
	pg_assert_same(array('ok', array('11:0:6:0', '11:0:0:71', '11:4:0:0', '12:4:0:0')), $run['back']);
	pg_assert_same('422 Only one option can be chosen in this poll.', $run['one_answer']);
}

function test_ws_poll_agent_votes_in_the_box()
{
	$run = workspace_poll_agent_votes_test_run(<<<'PHP'
ws_poll_vote_write(2, 5, 0, array(21));
$call(70, 2, array(21));
$call(71, 2, array(22));
$see = function ($person) use ($map) {
	$poll = $map(2, $person);
	return array($poll['voters'], $poll['agent_voters'], array_column($poll['options'], 'count'), array_column($poll['options'], 'agents'), $poll['voted'], array_column($poll['options'], 'mine'));
};
$out = array('agent' => null, 'names' => array_column($map(2, 4)['options'][0]['voters'], 'name'));
// Votes of one second come in no order.
sort($out['names']);
$out['owner'] = (function () use ($see) { $GLOBALS['session']['device'] = array('id' => 1, 'oauth_client_id' => 0); return $see(4); })();
$GLOBALS['session'] = array('app' => 70, 'device' => null);
$out['agent'] = $see(4);
$out['guest'] = $map(2, 0, 9)['voted'];
$out['asked'] = array_map('intval', $people_asked);
db('DELETE FROM api_apps WHERE id = 70');
db('DELETE FROM ws_agents WHERE id = 1');
$GLOBALS['session'] = array('app' => 0, 'device' => null);
$gone = array_values(array_filter($map(2, 4)['options'][0]['voters'], function ($voter) { return $voter['id'] === 0; }))[0];
$out['gone'] = array($gone['name'], $gone['id'], $gone['app_id'], $gone['agent']);
db('DELETE FROM api_apps');
$out['both_gone'] = $see(4);
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('Merger (application)', 'Person 5'), $run['names']);
	pg_assert_same(array(3, 2, array(2, 1), array(1, 1), false, array(false, false)), $run['owner'], 'two agents are two voters; the owner has not voted');
	pg_assert_same(array(3, 2, array(2, 1), array(1, 1), true, array(true, false)), $run['agent'], 'to the agent\'s key its own choice is the reader\'s');
	pg_assert_false($run['guest'], 'a guest does not read an agent\'s vote as theirs');
	pg_assert_same(array(5), $run['asked'], 'no person is looked for behind an agent\'s row');
	pg_assert_same(array('Application (application)', 0, 70, true), $run['gone'], 'a deleted application reads as in its messages');
	pg_assert_same($run['owner'], $run['both_gone'], 'two deleted applications stay two voters');
}

function test_ws_poll_agent_votes_of_an_anonymous_poll()
{
	$run = workspace_poll_agent_votes_test_run(<<<'PHP'
ws_poll_vote_write(1, 4, 0, array(11));
ws_poll_vote_write(1, 5, 0, array(11));
ws_poll_vote_write(1, 0, 6, array(11));
$call(70, 1, array(11, 12));
$call(71, 1, array(11));
$session = array('app' => 0, 'device' => null);
$see = function () use ($map) {
	$poll = $map(1, 4);
	return array($poll['voters'], $poll['agent_voters'], array_column($poll['options'], 'count'), array_column($poll['options'], 'agents'), array_filter(array_column($poll['options'], 'voters')));
};
$out = array('open' => $see());
db('UPDATE ws_polls SET closed_at = 50 WHERE id = 1');
$out['voters'] = ws_poll_anonymise(1)['voters'];
$out['closed'] = $see();
$out['apps'] = array_map('intval', db_values('SELECT DISTINCT app_id FROM ws_poll_votes ORDER BY app_id'));
$out['left'] = array_map('intval', array(db_value("SELECT COUNT(*) FROM ws_poll_votes WHERE created_at > 0 OR user_id <> 2147483647"), db_value('SELECT COUNT(DISTINCT guest_id) FROM ws_poll_votes')));
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(5, 2, array(5, 1, 0), array(2, 1, 0), array()), $run['open'], 'the agents are counted and nobody is named');
	pg_assert_same(5, $run['voters']);
	pg_assert_same($run['open'], $run['closed'], 'the same figures once no vote names its voter');
	pg_assert_same(array(0, WS_POLL_NOBODY), $run['apps'], 'that it was an agent, not which one');
	pg_assert_same(array(0, 5), $run['left'], 'each voter, the two agents too, has a number of its own');
}

function test_ws_poll_result_tells_agents_apart()
{
	$labels = array(1 => 'A', 2 => 'B');
	$vote = function ($option, $user, $guest = 0, $app = 0) {
		return array('option_id' => $option, 'user_id' => $user, 'guest_id' => $guest, 'app_id' => $app);
	};
	$tally = ws_poll_result_tally($labels, array($vote(1, 4), $vote(1, 0, 6), $vote(1, 0, 0, 70), $vote(1, 0, 0, 71), $vote(2, 0, 0, 70)));

	pg_assert_same(array(1 => 4, 2 => 1), $tally['counts']);
	pg_assert_same(array(4, 2, 4), array($tally['voters'], $tally['agents'], $tally['top']), 'an agent of two options is one voter');
	pg_assert_same(array(array('A'), array(2)), array($tally['winners'], $tally['winner_agents']));
	pg_assert_same(0, ws_poll_result_tally($labels, array($vote(1, 4)))['agents']);

	pg_assert_same('Tea 3', ws_poll_split_text('Tea 3', 3, 0), 'people alone read as before');
	pg_assert_contains('1', ws_poll_split_text('Tea', 3, 1));
	pg_assert_true(ws_poll_split_text('Tea', 3, 0, true) !== 'Tea', 'an option without agents beside one with them');
}

// The line a closed poll leaves.
function test_ws_poll_close_line_tells_agents_apart()
{
	$run = workspace_poll_agent_votes_test_run(<<<'PHP'
$said = array();
$told = array();
function ws_viewer($user) { return array('id' => 4, 'member' => true); }
function pg_load_user_row($id) { return array('user_id' => $id); }
function pg_user_id_is_disabled($id) { return false; }
function ws_message_refs_as_numbers($text) { return $text; }
function ws_plain_line($viewer, $text) { return $text; }
function ws_refs_resolve($viewer, $tokens) { return array(); }
function ws_plain_refs_kept_as_tags($tokens) { return array(); }
function ws_tokens($text) { return array(); }
function ws_message_send($viewer, $channel, $body, $options) { $GLOBALS['said'][] = $body; return array('ok' => true, 'message_id' => 1); }
function ws_message_system($channel_id, $body) { $GLOBALS['said'][] = $body; return 1; }
function pg_announce($event, $data) { $GLOBALS['told'][] = $data; }
ws_poll_vote_write(2, 5, 0, array(21));
$call(70, 2, array(21));
$call(71, 2, array(22));
ws_poll_close(null, ws_poll(2));
ws_poll_vote_write(5, 5, 0, array(51));
ws_poll_close(null, ws_poll(5));
$call(70, 1, array(11));
$call(71, 1, array(12));
ws_poll_close(null, ws_poll(1));
echo json_encode(array('said' => $said, 'told' => array($told[0]['voters'], $told[0]['agent_voters'], array_column($told[0]['options'], 'agent_votes'))));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same('Poll result: **A** (2 of 3 voters; people 1 of 1, agents 1 of 2) - Q', $run['said'][0]);
	pg_assert_same('Poll result: **A** (1 of 1 voter{suffix:3}) - Q', $run['said'][1], 'people alone: the line as it was');
	pg_assert_contains('A (people 0, agents 1), B (people 0, agents 1)', $run['said'][2], 'a tie');
	pg_assert_same(array(3, 2, array(1, 1)), $run['told']);
}

function test_ws_poll_agent_wake_and_request()
{
	$run = workspace_poll_agent_votes_test_run(<<<'PHP'
$asked_tags = array();
$manages = false;
function ws_message_item_tags_writer($viewer, $channel) { return $GLOBALS['manages']; }
function ws_message_ask_item($viewer, $channel, $message_id, $old, $new, $by_app = false, $assistants = true, $as_message = false) { $GLOBALS['asked_tags'][] = array($new, $as_message); return array(); }
function pg_ai_data_block($name, $text) { return '[' . $name . '] ' . $text; }
$new = array('question' => '@merger which?', 'options' => array('@scout', 'B'));
foreach (array(array(3, false, false), array(5, false, false), array(9, false, false), array(3, true, false), array(3, false, true)) as $case) {
	$manages = $case[1];
	ws_poll_ask_tags(array('id' => 5), ws_channel($case[0]), 102, array(), $new, $case[2]);
}
$manages = false;
ws_poll_ask_tags(array('id' => 0, 'guest_id' => 6), ws_channel(3), 102, array(), $new, false);
ws_poll_ask_tags(array('id' => 7, 'reads_only' => true), ws_channel(3), 102, array(), $new, false);
$request = function ($message, $agent = 'agent:1', $status = 'queued') { return array('agent' => $agent, 'message_id' => $message, 'status' => $status); };
db("UPDATE ws_poll_options SET description = 'the first' WHERE id = 21");
$given = ws_poll_agent_requests(array($request(102), $request(110), $request(109), $request(101, 'agent:1', 'answered'), $request(108, 'agent:9'), $request(102, 'claude')));
db('UPDATE ws_polls SET closed_at = 9 WHERE id = 2');
echo json_encode(array('asked' => $asked_tags, 'given' => $given, 'lines' => ws_poll_agent_brief_lines($given['agent:1']), 'closed' => ws_poll_agent_requests(array($request(102)))));
PHP
	);

	if ($run === null) {
		return;
	}

	$whole = "@merger which?\n@scout\nB";

	pg_assert_same(array(array('@merger which?', true), array('@merger which?', true), array($whole, false), array($whole, false), array($whole, false), array($whole, false), array($whole, false)), $run['asked'],
		'in an agent channel and its discussion the question asks for whoever wrote it; elsewhere, for a manager, for an application, for a guest and for whoever only reads there, through the manager\'s check as before');
	pg_assert_contains("!\$as_message && !ws_message_item_tags_writer(", pg_test_function_text('includes/workspace/messages.php', 'ws_message_ask_item'), 'that check asks nobody for them');
	pg_assert_same(array('agent:1', 'agent:9'), array_keys($run['given']));
	pg_assert_same(array(102), array_keys($run['given']['agent:1']), 'no question an application asked, no ordinary channel, no closed request');
	pg_assert_same(array(), $run['given']['agent:9'], 'an agent that is gone');
	pg_assert_same(array(2, array(21, 22)), array($run['given']['agent:1'][102]['id'], array_column($run['given']['agent:1'][102]['options'], 'id')));
	pg_assert_contains("21: A - the first\n22: Other [needs other_text]", implode("\n", $run['lines']));
	pg_assert_contains('POST /workspace/polls/2/vote', implode("\n", $run['lines']));
	pg_assert_same(array('agent:1' => array()), $run['closed']);
	pg_assert_same(array(), ws_poll_agent_brief_lines(array()));
}

// A vote touches the message alone: it asks, rings and wakes nobody.
function test_ws_poll_vote_wakes_nobody()
{
	$vote = pg_test_function_text('includes/workspace/interact.php', 'ws_poll_vote') . pg_test_function_text('includes/workspace/poll_vote_write.php', 'ws_poll_vote_write');

	foreach (array('ws_message_ask_', 'ws_agent_after_', 'ws_notify(', 'pg_announce(') as $asks) {
		pg_assert_true(strpos($vote, $asks) === false, $asks);
	}
}
