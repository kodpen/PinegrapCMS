<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for agents asked to approve (includes/workspace/approval_agents.php):
 * only a request a person makes by hand may ask an agent, never a flow's, a
 * scheduled action's or an application's; an agent never answers a request
 * its own application wrote; the rule counts an agent as a person; what the
 * agent's request carries and tells it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function definitions only: nothing in these files runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approval_agents.php');

function test_approval_agents_allowed_only_by_hand_and_by_a_person()
{
	pg_assert_true(ws_approval_agents_allowed(true, 0), 'the form, a person');
	pg_assert_false(ws_approval_agents_allowed(false, 0), 'a flow or a scheduled action');
	pg_assert_false(ws_approval_agents_allowed(true, 7), 'an application, even marked by hand');
	pg_assert_false(ws_approval_agents_allowed(false, 7), 'an application');
	pg_assert_false(ws_approval_agents_allowed('1', 0), 'only a real true counts');
}

function test_approval_agents_clean_keeps_request_values_once()
{
	pg_assert_same(
		array('agent:5', 'model:2', 'claude'),
		ws_approval_agents_clean(array(' Agent:5 ', 'model:2', 'agent:5', 'app:5', 'agent:0', 'agent:x', '', 'claude', 'agent:5:1', 'claude:1'))
	);
	pg_assert_same(array(), ws_approval_agents_clean(null));
}

function test_approval_agent_never_answers_its_own_applications_request()
{
	pg_assert_false(ws_approval_agent_may_answer(12, 12), 'its own application wrote it');
	pg_assert_true(ws_approval_agent_may_answer(12, 0), 'a person wrote it');
	pg_assert_true(ws_approval_agent_may_answer(12, 9), 'another application wrote it');
}

function test_approval_outcome_counts_an_agent_as_a_person()
{
	$now = 1000;

	pg_assert_same('open', ws_approval_outcome('all', array('approved', 'pending'), $now, 0), 'all: the agent still to answer');
	pg_assert_same('approved', ws_approval_outcome('all', array('approved', 'approved'), $now, 0), 'all: person and agent approved');
	pg_assert_same('approved', ws_approval_outcome('any', array('pending', 'approved'), $now, 0), 'any: the agent approved first');
	pg_assert_same('rejected', ws_approval_outcome('any', array('approved', 'rejected'), $now, 0), 'a refusal settles it');
	pg_assert_same('expired', ws_approval_outcome('all', array('approved', 'pending'), $now, 900), 'an agent that never answered lets it expire');
}

function test_approval_agent_request_state_round_trip()
{
	$state = ws_approval_agent_request_state(array('id' => 41, 'title' => 'Publish the price list', 'rule' => 'all', 'closes_at' => 1700000000, 'extra' => 'x'));

	pg_assert_same(
		array('id' => 41, 'title' => 'Publish the price list', 'rule' => 'all', 'closes_at' => 1700000000),
		ws_approval_agent_request_of(array('ai_state' => $state))
	);
	pg_assert_same(null, ws_approval_agent_request_of(array('ai_state' => '{"item":{"kind":"note"}}')), 'a tag in a note is no approval');
	pg_assert_same(null, ws_approval_agent_request_of(array('ai_state' => '')));
}

function test_approval_agent_brief_names_the_request_and_the_route()
{
	$lines = ws_approval_agent_brief_lines(array('id' => 41, 'title' => 'Publish the price list', 'rule' => 'any', 'closes_at' => 0));
	$text = implode("\n", $lines);

	pg_assert_contains('"Publish the price list" (approval request 41)', $text);
	pg_assert_contains('POST /workspace/approvals/41/decide', $text);
	pg_assert_contains('The first approval settles it', $text);
	pg_assert_false(strpos($text, 'closes on') !== false, 'no deadline, no line');

	$all = implode("\n", ws_approval_agent_brief_lines(array('id' => 2, 'title' => 'T', 'rule' => 'all', 'closes_at' => 1700000000)));

	pg_assert_contains('Everybody asked has to approve it', $all);
	pg_assert_contains('It closes on 2023-11-14 22:13 UTC.', $all);
}

// The bound in the code: only the panel's own form passes may_ask_agents; a flow's
// approval box, a tool that asks first, a member's change and a scheduled
// action ask people only.
function test_approval_flow_callers_never_ask_by_hand()
{
	$root = PG_FUNCTIONS_DIR . '/includes/workspace/';

	foreach (array('scheduled.php', 'steps.php', 'approval_guests.php') as $file) {
		$source = (string) file_get_contents($root . $file);

		pg_assert_true(strpos($source, 'ws_approval_create(') !== false, $file . ' asks for approval');
		pg_assert_false(strpos($source, "'may_ask_agents'") !== false, $file . ' never asks agents');
	}

	pg_assert_contains("'may_ask_agents' => true", (string) file_get_contents($root . 'actions.php'), 'the panel form asks by hand');
}

// An agent asked to approve is asked once: the approval's own request is the
// only one, a tag naming it in the title or text (or its "all" rule) makes
// no second, plain request.
function test_approval_agents_asked_once_by_their_approval()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

	pg_assert_same(
		array('claude' => true, 'ai' => true, 'agents' => array('agent:5', 'model:2')),
		ws_message_ask_skip(array('agent:5', 'claude', 'model:2', 'ai', 'agent:5', '', 7))
	);
	pg_assert_same(array('claude' => false, 'ai' => false, 'agents' => array()), ws_message_ask_skip(null));

	$root = PG_FUNCTIONS_DIR . '/includes/workspace/';
	$approvals = (string) file_get_contents($root . 'approvals.php');
	$messages = (string) file_get_contents($root . 'messages.php');

	pg_assert_contains('$asked = ws_approval_agents_ask($viewer, $channel, ws_approval($approval_id), $checked[\'agents\']);', $approvals, 'the agents asked are kept');
	pg_assert_contains('return $asked;', (string) file_get_contents($root . 'approval_agents.php'), 'the values asked are returned');
	pg_assert_contains("ws_message_ask_noted(\$viewer, \$channel, \$sent['message_id'], \$body, ws_message_by_app(\$app_id), \$asked);", $approvals, 'and skipped by the tags');
	pg_assert_contains("ws_agent_after_send(\$viewer, \$channel, \$message_id, \$body, '', false, array('skip' => \$skip['agents']))", $messages, 'registry agents skipped');
	pg_assert_contains('!$skip[\'claude\'] && function_exists(\'ws_claude_after_send\')', $messages, 'Claude skipped');
	pg_assert_contains('!$skip[\'ai\'] && function_exists(\'ws_ai_after_send\')', $messages, 'Pinegrap AI skipped');
}

function test_approval_agent_note_clean_mentions_nobody()
{
	// The note is quoted in the asker's name in the channel's result line.
	$note = ws_approval_agent_note_clean("Looks fine <@user:3>,\n ask @ahmet or @herkes; mail ops@example.com");

	pg_assert_same(false, ws_message_everyone($note));
	pg_assert_same(0, preg_match('/<@|(?<![\p{L}\p{N}@.<-])@\w/u', $note));
	pg_assert_true(strpos($note, 'ops@example.com') !== false);
	pg_assert_same(255, mb_strlen(ws_approval_agent_note_clean(str_repeat('ğ', 300))));
}

function test_approval_agents_offered_as_unshared_but_never_in_a_guest_room()
{
	pg_assert_true(ws_approval_agents_offered_in(array('kind' => 'public')));
	pg_assert_true(ws_approval_agents_offered_in(array('kind' => 'private')), 'a channel shared with a guest offers them as unshared');
	pg_assert_true(ws_approval_agents_offered_in(array('kind' => 'thread'), array('kind' => 'public')));
	pg_assert_same(false, ws_approval_agents_offered_in(array('kind' => 'guest')), 'a guest\'s own room');
	pg_assert_same(false, ws_approval_agents_offered_in(array('kind' => 'thread'), array('kind' => 'guest')), 'a discussion of a guest\'s room');
	pg_assert_same(false, ws_approval_agents_offered_in(null));

	// The options every check reads (the form, ws_approval_input(), the API
	// and an agent's answer) go through it.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/approval_agents.php');
	$start = strpos($source, 'function ws_approval_agent_options(');
	pg_assert_true(strpos(substr($source, $start, 900), 'ws_approval_agents_offered_in(') !== false);
}
