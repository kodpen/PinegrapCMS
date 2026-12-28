<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the assistant a discussion follows, that need no database: whom
 * a message leaves followed and whom it asks, what an open request of the
 * followed agent does with a new message, and where the column is added and
 * asked for.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_threads.php');

function workspace_thread_follow_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	// The calls, not the comments that name them.
	return preg_replace('~^\s*(//|\*).*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

// Only the three kinds of key are kept.
function test_workspace_thread_follow_clean()
{
	pg_assert_same('claude', ws_thread_follow_clean(' Claude '));
	pg_assert_same('ai', ws_thread_follow_clean('ai'));
	pg_assert_same('mcp:12', ws_thread_follow_clean('mcp:12'));
	pg_assert_same('', ws_thread_follow_clean('mcp:0'), 'no server');
	pg_assert_same('', ws_thread_follow_clean('mcp:x'));
	pg_assert_same('', ws_thread_follow_clean('bot'));
	pg_assert_same('', ws_thread_follow_clean(''));
}

// A person's message that asks nobody and mentions nobody asks the followed
// agent; one that mentions only colleagues does not.
function test_workspace_thread_follow_asks_followed()
{
	pg_assert_same(array('follow' => 'claude', 'ask' => 'claude'), ws_thread_follow_decide('claude', array(), true, false), 'asks nobody');
	pg_assert_same(array('follow' => 'claude', 'ask' => ''), ws_thread_follow_decide('claude', array(), true, true), 'mentions only colleagues');
	pg_assert_same(array('follow' => '', 'ask' => ''), ws_thread_follow_decide('', array(), true, false), 'nobody followed');
	pg_assert_same(array('follow' => 'mcp:4', 'ask' => 'mcp:4'), ws_thread_follow_decide('mcp:4', array(), true, false), 'an MCP agent');
}

// The last agent asked by name is followed from then on, and is asked by its
// name only.
function test_workspace_thread_follow_last_asked()
{
	pg_assert_same(array('follow' => 'ai', 'ask' => ''), ws_thread_follow_decide('claude', array('ai'), true, false), 'another agent asked');
	pg_assert_same(array('follow' => 'ai', 'ask' => ''), ws_thread_follow_decide('', array('claude', 'ai'), true, false), 'the last of two');
	pg_assert_same(array('follow' => 'claude', 'ask' => ''), ws_thread_follow_decide('claude', array('claude'), true, true), 'the followed one by name');
	pg_assert_same(array('follow' => 'mcp:7', 'ask' => ''), ws_thread_follow_decide('ai', array('mcp:7'), true, false), 'an agent server');
}

// An application or a bot never asks, and changes nothing: two agents never
// answer each other.
function test_workspace_thread_follow_not_a_person()
{
	pg_assert_same(array('follow' => 'claude', 'ask' => ''), ws_thread_follow_decide('claude', array(), false, false));
	pg_assert_same(array('follow' => 'claude', 'ask' => ''), ws_thread_follow_decide('claude', array('ai'), false, false), 'a bot naming another agent');
}

// A mention is a person, a team or an application; a record tag is not.
function test_workspace_thread_follow_mentions()
{
	pg_assert_true(ws_thread_body_mentions('<@user:4> look at this'));
	pg_assert_true(ws_thread_body_mentions('<@dept:2> please'));
	pg_assert_false(ws_thread_body_mentions('what about <#order:31>?'));
	pg_assert_false(ws_thread_body_mentions('and the price?'));
}

// An open request that was sent, or that asked by name, takes the new
// message with it; queued ones that only followed give way to a new one.
function test_workspace_thread_follow_pending_plan()
{
	pg_assert_same(array('queue' => true, 'drop' => array()), ws_thread_follow_pending_plan(array()), 'nothing open');
	pg_assert_same(array('queue' => true, 'drop' => array(5)), ws_thread_follow_pending_plan(array(array('id' => 5, 'status' => 'queued', 'named' => false))), 'a queued follow request');
	pg_assert_same(array('queue' => false, 'drop' => array()), ws_thread_follow_pending_plan(array(array('id' => 5, 'status' => 'sent', 'named' => false))), 'a run took it');
	pg_assert_same(array('queue' => false, 'drop' => array()), ws_thread_follow_pending_plan(array(array('id' => 5, 'status' => 'queued', 'named' => true))), 'asked by name');
}

// The step adds the column with the idempotent helper, and every read and
// write asks for it by its exact name first.
function test_workspace_thread_follow_schema()
{
	$migration = file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_contains("upgrade_2026_11_0_workspace_thread_follow(); // 11.0.113", $migration, 'called with its label');
	pg_assert_contains("install_add_column('ws_threads', 'follow_agent', \"VARCHAR(64) NOT NULL DEFAULT ''\")", $migration);
	pg_assert_contains("pg_schema_has('ws_threads', 'follow_agent')", workspace_thread_follow_test_source('ws_thread_follow_ready'));

	foreach (array('ws_thread_follow_agent', 'ws_thread_follow_set') as $function) {
		pg_assert_contains('ws_thread_follow_ready()', workspace_thread_follow_test_source($function), $function . ' asks first');
	}

	pg_assert_contains('ws_thread_follow_ready()', workspace_thread_follow_test_source('ws_message_ask_assistants'), 'the send asks first');
	pg_assert_contains('ws_thread_follow_ready()', workspace_thread_follow_test_source('ws_thread_start'), 'the start asks first');
}

// A scheduled message asks as the writing box does, so it follows too.
function test_workspace_thread_follow_scheduled_send()
{
	$run = workspace_thread_follow_test_source('ws_scheduled_message_run');

	pg_assert_contains('ws_message_ask_assistants(', $run);
	pg_assert_same(false, strpos($run, 'ws_claude_after_send('), 'no hook called by itself');
	pg_assert_contains('ws_thread_follow_ask(', workspace_thread_follow_test_source('ws_message_ask_assistants'));
}

// Claude's instructions and the brief say a followed discussion's request
// need not name the assistant.
function test_workspace_thread_follow_prompts()
{
	pg_assert_contains('In a discussion that follows you a request need not name you', ws_claude_routine_prompt('https://example.test/api/v1'));
	pg_assert_contains('ws_ai_followed_sentence()', workspace_thread_follow_test_source('ws_ai_briefing'));
	pg_assert_contains('Answer the latest messages', ws_ai_followed_sentence());
}

// The header says whom the discussion follows; anybody in an open one may
// stop it, and once stopped bring the last agent back.
function test_workspace_thread_follow_state()
{
	pg_assert_same(array('follow' => 'claude', 'again' => '', 'can_change' => true), ws_thread_follow_state('claude', 'ai', true, false), 'followed: Stop');
	pg_assert_same(array('follow' => '', 'again' => 'ai', 'can_change' => true), ws_thread_follow_state('', 'ai', true, false), 'stopped: Follow again');
	pg_assert_same(array('follow' => '', 'again' => '', 'can_change' => false), ws_thread_follow_state('', '', true, false), 'nobody was ever asked');
	pg_assert_false(ws_thread_follow_state('claude', '', false, false)['can_change'], 'somebody not in it only reads');
	pg_assert_false(ws_thread_follow_state('mcp:4', '', true, true)['can_change'], 'a concluded discussion stays as it was');
	pg_assert_same('mcp:4', ws_thread_follow_state(' MCP:4 ', '', true, false)['follow']);
	pg_assert_same('@Claude', ws_thread_follow_handle('claude'));
	pg_assert_same('@ai', ws_thread_follow_handle('ai'));
	pg_assert_same('', ws_thread_follow_handle(''));
}

// Stop and Follow again: a person's own choice, rehearsed, written through
// the panel's own function, with the system line.
function test_workspace_thread_follow_change_route()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	$route = $routes['workspace.threads.follow'] ?? null;

	pg_assert_true(is_array($route), 'the route is declared');
	pg_assert_same('POST', $route['method']);
	pg_assert_same('/workspace/threads/{id}/follow', $route['path']);
	pg_assert_same('WorkspaceThread', $route['returns']);
	pg_assert_true(!empty($route['dry_run']), 'it rehearses');
	pg_assert_false(pg_mcp_route_is_offered($route), 'no MCP tool');

	$handler = workspace_thread_follow_test_source('ws_api_threads_follow');

	pg_assert_contains('ws_api_person_only(', $handler);
	pg_assert_contains('ws_thread_follow_refusal(', $handler);
	pg_assert_true(strpos($handler, 'api_dry_run_stop(') < strpos($handler, 'ws_thread_follow_change('), 'the rehearsal stops before the write');

	$change = workspace_thread_follow_test_source('ws_thread_follow_change');

	pg_assert_contains('ws_thread_follow_refusal(', $change);
	pg_assert_contains('ws_thread_follow_set(', $change);
	pg_assert_contains('ws_message_system(', $change);
	pg_assert_contains("ws_channel_membership(", workspace_thread_follow_test_source('ws_thread_follow_refusal'), 'anybody in it, nobody else');
	pg_assert_contains("'ws_thread_follow'", file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/actions.php'), 'the panel action is allowed');
}

// The API's discussion carries the follow fields in the declared order.
function test_workspace_thread_follow_api_fields()
{
	$fields = ws_api_thread_follow_fields(array('follow' => 'claude', 'follow_handle' => '@Claude', 'follow_again' => '', 'can_follow' => true));

	pg_assert_same(array('follow' => 'claude', 'follow_handle' => '@Claude', 'follow_again' => null, 'can_follow' => true), $fields);
	pg_assert_same(array('follow' => null, 'follow_handle' => null, 'follow_again' => 'ai', 'can_follow' => false),
		ws_api_thread_follow_fields(array('follow' => '', 'follow_handle' => '', 'follow_again' => 'ai', 'can_follow' => false)));

	$schema = array_keys(ws_api_thread_schema());
	$at = array_search('assistants', $schema, true);

	pg_assert_same(array_keys($fields), array_slice($schema, $at + 1, 4), 'declared after assistants');
}

// A registry agent is kept by the value its requests carry; a broken one is
// not.
function test_workspace_thread_follow_clean_registry()
{
	pg_assert_same('agent:12', ws_thread_follow_clean('agent:12'));
	pg_assert_same('agent:12', ws_thread_follow_clean(' Agent:12 '));
	pg_assert_same('model:3', ws_thread_follow_clean('model:3'));
	pg_assert_same('', ws_thread_follow_clean('agent:0'));
	pg_assert_same('', ws_thread_follow_clean('agent:x'));
	pg_assert_same('', ws_thread_follow_clean('model:'));
	pg_assert_same('', ws_thread_follow_clean('app:4'), 'an application proposal key is no agent');
	pg_assert_same('agent:12', ws_agent_request_value(array('kind' => 'app', 'id' => 12)), 'the same value the request carries');
}

// A registry agent asked by name is followed, a later message that asks
// nobody asks it, and a bot's message changes nothing.
function test_workspace_thread_follow_decide_registry()
{
	pg_assert_same(array('follow' => 'agent:12', 'ask' => ''), ws_thread_follow_decide('claude', array('claude', 'agent:12'), true, true), 'the last asked');
	pg_assert_same(array('follow' => 'agent:12', 'ask' => 'agent:12'), ws_thread_follow_decide('agent:12', array(), true, false), 'asks nobody');
	pg_assert_same(array('follow' => 'model:3', 'ask' => 'model:3'), ws_thread_follow_decide('model:3', array(), true, false), 'a model assistant');
	pg_assert_same(array('follow' => 'agent:12', 'ask' => ''), ws_thread_follow_decide('agent:12', array(), false, false), 'a bot');
	pg_assert_same(array('follow' => 'agent:12', 'ask' => ''), ws_thread_follow_decide('agent:12', array('agent:9'), false, false), 'a bot naming another agent');
}

// Only the rows that reach the discussion count: a name, by handle or tag,
// asks; the channel's other wake rules do not.
function test_workspace_thread_follow_registry_named()
{
	$rows = array(
		array('id' => 9, 'kind' => 'model', 'handle' => 'muhasebe', 'app_id' => 0, 'wake_rule' => 'all'),
		array('id' => 12, 'kind' => 'app', 'handle' => 'mimar', 'app_id' => 40, 'wake_rule' => 'mention'),
	);

	pg_assert_same(array('agent:12'), ws_thread_agents_named($rows, 'what do you think @mimar?'));
	pg_assert_same(array('agent:12'), ws_thread_agents_named($rows, '<@app:40> look'));
	pg_assert_same(array('model:9', 'agent:12'), ws_thread_agents_named($rows, '@mimar and @muhasebe'), 'by id, the last followed');
	pg_assert_same(array(), ws_thread_agents_named($rows, 'and the price?'), 'the all rule starts no follow');
	pg_assert_same(array(), ws_thread_agents_named(array(), '@mimar'), 'no row reaches the discussion');
	pg_assert_same(array(), ws_thread_agents_named($rows, 'mail me at a@mimar.com'));
}

// The row that lets an agent be followed, shown and asked; none, none of
// them.
function test_workspace_thread_follow_reach_pick()
{
	$rows = array(array('id' => 12, 'kind' => 'app', 'handle' => 'mimar', 'app_id' => 40));

	pg_assert_same('mimar', ws_thread_follow_reach_pick($rows, 'agent:12')['handle']);
	pg_assert_same(null, ws_thread_follow_reach_pick($rows, 'model:12'), 'another kind, same number');
	pg_assert_same(null, ws_thread_follow_reach_pick(array(), 'agent:12'), 'taken out of the channel');
	pg_assert_same('', ws_thread_follow_handle('agent:12'), 'no channel, no handle');
	pg_assert_true(ws_thread_follow_is_registry('model:3'));
	pg_assert_false(ws_thread_follow_is_registry('mcp:3'));
}

// The followed registry agent is asked through its own wake path, never
// through Pinegrap AI's.
function test_workspace_thread_follow_ask_registry()
{
	$ask = workspace_thread_follow_test_source('ws_thread_follow_ask');

	pg_assert_contains('ws_agent_after_send($viewer, $channel, $message_id, $body, $agent)', $ask);
	pg_assert_true(strpos($ask, 'ws_thread_follow_is_registry($agent)') < strpos($ask, 'ws_ai_after_send('), 'the registry branch comes before the Pinegrap AI one');
	pg_assert_contains('ws_thread_follow_reaches(', $ask, 'asked only while it reaches the discussion');

	$send = workspace_thread_follow_test_source('ws_agent_after_send');

	pg_assert_contains("\$followed !== ''", $send);
	pg_assert_contains('ws_agent_brake(', $send, 'the brakes stay');
	pg_assert_contains('ws_agent_knock(', $send, 'the push door stays');

	$messages = workspace_thread_follow_test_source('ws_message_ask_assistants');

	pg_assert_contains('ws_thread_agents_asked($body, $message_id, $channel)', $messages);
	pg_assert_contains("\$woken[] = \$kind", $messages, 'the asked registry agent is carried on');
	pg_assert_contains('ws_thread_follow_reaches(', workspace_thread_follow_test_source('ws_thread_follow_agent'));
	pg_assert_contains('ws_thread_follow_reaches(', workspace_thread_follow_test_source('ws_threads_follow_last'));
}

// A discussion started from a registry agent's answer follows that agent
// while a row reaches the discussion; otherwise nobody.
function test_workspace_thread_follow_answer_agent()
{
	$rows = array(array('id' => 12, 'kind' => 'app', 'handle' => 'mimar', 'app_id' => 40), array('id' => 3, 'kind' => 'model', 'handle' => 'muhasebe', 'app_id' => 0));

	pg_assert_same('agent:12', ws_thread_answer_agent('agent:12', $rows));
	pg_assert_same('model:3', ws_thread_answer_agent(' model:3 ', $rows), 'a model assistant');
	pg_assert_same('', ws_thread_answer_agent('agent:9', $rows), 'no row reaches the discussion');
	pg_assert_same('', ws_thread_answer_agent('agent:12', array()), 'taken out of the channel');
	pg_assert_same('', ws_thread_answer_agent('claude', $rows), 'not a registry agent');
	pg_assert_same('', ws_thread_answer_agent('', $rows));
}

// The start and Follow again read the message's agent with the discussion,
// so a registry agent counts there only while it reaches it.
function test_workspace_thread_follow_start_registry()
{
	$agent = workspace_thread_follow_test_source('ws_thread_message_agent');

	pg_assert_contains('ws_thread_answer_agent(', $agent, 'a registry agent\'s answer');
	pg_assert_contains('ws_thread_messages_read(array($message))', $agent, 'the request it answered is read when no list has read it');
	pg_assert_contains('reply_message_id IN (', workspace_thread_follow_test_source('ws_thread_messages_read'));
	pg_assert_contains('ws_thread_agents_asked(ws_tokens_normalise(trim((string) $message[\'body\'])), (int) $message[\'id\'], $channel, $rows, $read)', $agent, 'named ones with the discussion');
	pg_assert_true(strpos($agent, 'ws_thread_answer_agent(') < strpos($agent, "=== 'app'"), 'its answer is looked up before the application branch');

	pg_assert_contains('ws_thread_message_agent($message, ws_channel($thread_id))', workspace_thread_follow_test_source('ws_thread_start'));
	pg_assert_contains('ws_thread_message_agent($message, $channels[$id] ?? null, $reach[$id] ?? array(), ', workspace_thread_follow_test_source('ws_threads_follow_last'));
}

// A message an agent's application wrote by itself gives that agent, while
// one of its rows reaches the discussion.
function test_workspace_thread_writer_agent()
{
	$rows = array(
		array('id' => 4, 'kind' => 'app', 'app_id' => 7),
		array('id' => 5, 'kind' => 'app', 'app_id' => 7),
		array('id' => 6, 'kind' => 'model', 'app_id' => 9),
		array('id' => 8, 'kind' => 'claude', 'app_id' => 11),
	);
	$app = function ($id) {
		return array('id' => 100, 'sender_kind' => 'app', 'sender_id' => $id);
	};

	pg_assert_same('agent:4', ws_thread_writer_agent($app(7), $rows), 'the first reaching agent of the application');
	pg_assert_same('agent:5', ws_thread_writer_agent($app('7'), array_slice($rows, 1)));
	pg_assert_same('model:6', ws_thread_writer_agent($app(9), $rows), 'a model assistant');
	pg_assert_same('', ws_thread_writer_agent($app(11), $rows), 'not a registry kind');
	pg_assert_same('', ws_thread_writer_agent($app(3), $rows), 'no agent of the application reaches it');
	pg_assert_same('', ws_thread_writer_agent($app(7), array()), 'taken out of the channel');
	pg_assert_same('', ws_thread_writer_agent($app(0), array(array('id' => 2, 'kind' => 'app', 'app_id' => 0))), 'no application');
	pg_assert_same('', ws_thread_writer_agent(array('id' => 1, 'sender_kind' => 'user', 'sender_id' => 7), $rows), 'a person wrote it');
}

// The order at the start: the answer's agent, then the writing agent, then
// the agent the root names.
function test_workspace_thread_follow_start_writer()
{
	$agent = workspace_thread_follow_test_source('ws_thread_message_agent');

	pg_assert_contains('ws_thread_writer_agent($message, ', $agent);
	pg_assert_true(strpos($agent, 'ws_thread_answer_agent(') < strpos($agent, 'ws_thread_writer_agent('), 'the answer comes first');
	pg_assert_true(strpos($agent, 'ws_thread_writer_agent(') < strpos($agent, 'ws_thread_agents_asked('), 'the writer before the named one');
}

// Only the requests a message of the discussion asked are the followed
// agent's open answers there: a registry agent's scheduled wake (no message,
// no task) made in the discussion, its only channel, neither holds back the
// person's new message nor is deleted as a follow request in its favour.
function test_workspace_thread_follow_ask_leaves_wakes_alone()
{
	$ask = workspace_thread_follow_test_source('ws_thread_follow_ask');
	$start = strpos($ask, 'FROM ws_ai_requests');
	$end = strpos($ask, '$plan =');

	pg_assert_true(($start !== false) && ($end !== false) && ($end > $start), 'the open requests query is found');
	pg_assert_contains("message_id > 0", substr($ask, $start, $end - $start), 'only requests a message asked are read');
}

// Deleting the message whose name started the follow ends it while the
// agent has not answered since and no later message still names it.
function test_workspace_thread_follow_delete_ends()
{
	pg_assert_true(ws_thread_follow_delete_ends('agent:5', array('agent:5'), false, false), 'named, not answered');
	pg_assert_true(ws_thread_follow_delete_ends('claude', array('ai', 'claude'), false, false), 'the last one named is followed');
	pg_assert_false(ws_thread_follow_delete_ends('agent:5', array('agent:5'), true, false), 'answered since: the follow stays');
	pg_assert_false(ws_thread_follow_delete_ends('agent:5', array('agent:5'), false, true), 'a later message names it again');
	pg_assert_false(ws_thread_follow_delete_ends('agent:5', array('agent:7'), false, false), 'it named another agent');
	pg_assert_false(ws_thread_follow_delete_ends('agent:5', array('agent:5', 'agent:7'), false, false), 'another agent was named last');
	pg_assert_false(ws_thread_follow_delete_ends('agent:5', array(), false, false), 'it named nobody');
	pg_assert_false(ws_thread_follow_delete_ends('', array('agent:5'), false, false), 'nobody followed');
}

// The delete of a message ends the follow it started and closes the
// request it queued; the screens learn of it from the root message's touch.
function test_workspace_thread_follow_delete_wired()
{
	$delete = workspace_thread_follow_test_source('ws_message_delete');

	pg_assert_contains('ws_thread_follow_message_deleted($message)', $delete, 'the delete ends the follow');

	$deleted = workspace_thread_follow_test_source('ws_thread_follow_message_deleted');

	pg_assert_contains('ws_message_by_person(', $deleted, 'only a person\'s message starts a follow');
	pg_assert_contains('ws_thread_agents_asked(', $deleted);
	pg_assert_contains('ws_thread_follow_delete_ends(', $deleted);
	pg_assert_contains("ws_thread_follow_set(\$channel['id'], '')", $deleted, 'the follow ends as Stop ends it');
	pg_assert_contains('ws_agent_request_cancel(', $deleted, 'the request it queued is closed');
	pg_assert_contains('ws_message_touch(', $deleted, 'the bar under the channel message is drawn again');
}

// The discussion panel learns a follow that started or ended without a
// reload: the look sends the follow it shows, and the answer brings the
// discussion's head and its agents once the follow differs.
function test_workspace_thread_follow_sync_redraws()
{
	pg_assert_same(false, ws_thread_follow_sync_changed('agent:5', 'agent:5'));
	pg_assert_same(true, ws_thread_follow_sync_changed('', 'agent:5'), 'started');
	pg_assert_same(true, ws_thread_follow_sync_changed('agent:5', ''), 'ended');
	pg_assert_same(false, ws_thread_follow_sync_changed(null, 'agent:5'), 'a look that sends none asks nothing');

	$actions = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($actions, "case 'ws_sync':");
	$sync = substr($actions, $start, strpos($actions, 'case ', $start + 20) - $start);

	pg_assert_contains('ws_thread_follow_sync_changed(', $sync);
	pg_assert_contains("\$out['thread'] = ws_thread_present(", $sync);
	pg_assert_contains("\$out['agents'] = ws_channel_member_agents(", $sync);

	$js = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('follow: self.isThread ?', $js, 'the panel sends the follow it shows');
	pg_assert_contains('self.redrawFollow()', $js, 'the head line is drawn again');
}
