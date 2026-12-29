<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the agent registry's checks (includes/workspace/agents.php)
 * that need no database: an agent's handle and its door, and the heading of
 * the Agents card (includes/workspace/agents_settings.php).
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(__DIR__ . '/helpers/language_map.php');

// The Agents card is headed with a key of its own. "Agents" belongs to the
// real-estate template, whose estate agents are "Danışmanlar" in Turkish;
// under that key the card of the Workspace's agents ("ajan" everywhere else
// on it) read "Danışmanlar" too.
function test_workspace_agents_card_heading()
{
	$reflection = new ReflectionFunction('ws_agents_settings_card');
	$lines = pg_test_read_source_lines($reflection->getFileName());
	$card = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

	pg_assert_same(1, preg_match("~<span class=\"pg-title-section[^\"]*\">' \\. h\\(lang\\('([^']+)'\\)\\)~", $card, $heading), 'the card has a heading');

	$turkish = pg_test_language_map('tr');
	$key = (string) ($heading[1] ?? '');

	pg_assert_same('Workspace agents', $key);
	pg_assert_same('Ajanlar', $turkish[$key] ?? null, 'the card is headed "Ajanlar" in Turkish, as its texts call it');
	pg_assert_contains('› Ajanlar', (string) ($turkish['@{var:1} is paused in Site Settings › Assistants and agents › Workspace agents.'] ?? ''), 'and that is the name other screens send people to');
	pg_assert_false(strpos($card, "lang('Agents')") !== false, 'never the real-estate template\'s key');

	pg_assert_same('Danışmanlar', $turkish['Agents'] ?? null, 'the template\'s estate agents keep their wording');
	pg_assert_contains("lang('Agents')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-realestate/pages_public.php'), 'and the template still asks for it');
}

function test_workspace_agent_handle_problem()
{
	pg_assert_same('', ws_agent_handle_problem('koordinator-a', array('claude', 'ai'), array('erdal')));
	pg_assert_true(ws_agent_handle_problem('Koordinator', array(), array()) !== '', 'upper case is not the shape');
	pg_assert_true(ws_agent_handle_problem('1bot', array(), array()) !== '', 'starts with a letter');
	pg_assert_true(ws_agent_handle_problem('ko ordinator', array(), array()) !== '', 'no spaces');
	pg_assert_true(ws_agent_handle_problem('ci', array('CI'), array()) !== '', 'held by another agent, whatever its case');
	pg_assert_true(ws_agent_handle_problem('erdal', array(), array('Erdal')) !== '', 'a person\'s user name');
	pg_assert_true(ws_agent_handle_problem('all', array(), array()) !== '', 'a word the Workspace keeps');
}

function test_workspace_agent_door_problem()
{
	pg_assert_same('', ws_agent_door_problem('poll', ''));
	pg_assert_true(ws_agent_door_problem('poll', 'https://example.com/hook') !== '', 'a poll door has no address');
	pg_assert_same('', ws_agent_door_problem('push', 'https://api.anthropic.com/v1/claude_code/routines/trig_01abc/fire'), 'a routine fire address');
	pg_assert_same('', ws_agent_door_problem('push', ' https://hooks.example.com/pinegrap '), 'any https receiver');
	pg_assert_true(ws_agent_door_problem('push', 'http://hooks.example.com/pinegrap') !== '', 'https only');
	pg_assert_true(ws_agent_door_problem('push', '') !== '', 'a push door needs an address');
	pg_assert_true(ws_agent_door_problem('push', 'https://api.anthropic.com/integrations/v1/code/webhook-triggers/abc/fire') !== '', 'a session webhook nobody but Anthropic can sign');
	pg_assert_true(ws_agent_door_problem('ring', '') !== '', 'push or poll');
}

function test_workspace_channel_agent_check_defaults_and_fields()
{
	$new = ws_channel_agent_check(array(), null, false);
	pg_assert_true($new['ok']);
	pg_assert_same(array('wake_rule' => 'mention', 'wake_prefix' => '', 'tier' => 1, 'loop_guard' => 1), $new['values'], 'a new row: mention, tier 1, loop guard on');

	$prefix = ws_channel_agent_check(array('wake_rule' => 'prefix', 'wake_prefix' => ' [ci] '), null, false);
	pg_assert_same('[ci]', $prefix['values']['wake_prefix']);

	$kept = ws_channel_agent_check(array('loop_guard' => false), array('wake_rule' => 'prefix', 'wake_prefix' => '[ready]', 'tier' => 2, 'loop_guard' => 1), false);
	pg_assert_same(array('wake_rule' => 'prefix', 'wake_prefix' => '[ready]', 'tier' => 2, 'loop_guard' => 0), $kept['values'], 'fields left out keep the row\'s value');

	$dropped = ws_channel_agent_check(array('wake_rule' => 'all', 'wake_prefix' => '[ci]'), null, false);
	pg_assert_same('', $dropped['values']['wake_prefix'], 'only a prefix wake keeps a prefix');

	pg_assert_same('wake_rule_invalid', ws_channel_agent_check(array('wake_rule' => 'always'), null, false)['error']);
	pg_assert_same('wake_prefix_invalid', ws_channel_agent_check(array('wake_rule' => 'prefix'), null, false)['error']);
	pg_assert_same('wake_prefix_invalid', ws_channel_agent_check(array('wake_rule' => 'prefix', 'wake_prefix' => str_repeat('x', 33)), null, false)['error']);
}

function test_workspace_channel_agent_check_tier_is_the_managers()
{
	pg_assert_same('tier_forbidden', ws_channel_agent_check(array('tier' => 2), null, false)['error'], 'raising the tier');
	pg_assert_same('tier_forbidden', ws_channel_agent_check(array('tier' => 1), array('tier' => 3), false)['error'], 'lowering it too');
	pg_assert_true(ws_channel_agent_check(array('tier' => 2), array('tier' => 2), false)['ok'], 'the same tier sent back');
	pg_assert_same(3, ws_channel_agent_check(array('tier' => 3), null, true)['values']['tier'], 'the manager');
	pg_assert_same('tier_invalid', ws_channel_agent_check(array('tier' => 4), null, true)['error']);
	pg_assert_same('tier_invalid', ws_channel_agent_check(array('tier' => 0), null, true)['error']);
}

// A private channel takes a new agent only from whoever manages it: from
// then on the messages that wake the agent and the channel's memory reach its
// application or its model's provider, and whether a private channel's words
// leave the site is its manager's choice. An agent the channel has is still
// changed by whoever may post there, and any other channel takes one from
// them as before.
function test_workspace_channel_agent_enter_verdict()
{
	$row = array('channel_id' => 30, 'agent_id' => 7, 'allowed' => 1);

	pg_assert_same('manager_only', ws_channel_agent_enter_verdict('private', null, false), 'a member adds no agent to a private channel');
	pg_assert_same('', ws_channel_agent_enter_verdict('private', null, true), 'whoever manages it does');
	pg_assert_same('', ws_channel_agent_enter_verdict('private', $row, false), 'a member changes what wakes an agent the channel has');
	pg_assert_same('manager_only', ws_channel_agent_enter_verdict('private', array('allowed' => 0) + $row, false), 'a row that does not allow the agent is not having it');
	pg_assert_same('', ws_channel_agent_enter_verdict('private', array('allowed' => 0) + $row, true), 'which its manager may allow again');
	pg_assert_same('', ws_channel_agent_enter_verdict('public', null, false), 'a public channel takes one from whoever may post');

	pg_assert_true(ws_channel_agent_error_text('manager_only') !== ws_channel_agent_error_text('no_such_code'), 'the refusal has a sentence of its own');
}

// The panel action asks it before the row is written, and only for a write
// that can add: taking an agent out is left to whoever may post.
function test_workspace_channel_agent_enter_is_asked_by_the_panel_action()
{
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/channel_agents_panel.php');
	$action = substr($panel, strpos($panel, 'function ws_channel_agents_action('));
	$action = substr($action, 0, strpos($action, "\nfunction "));
	$asked = strpos($action, 'ws_channel_agent_set_one(');

	pg_assert_true($asked !== false, 'the panel action adds through the single add');
	pg_assert_true(strpos($action, 'ws_channel_agent_remove(') < strrpos($action, 'ws_channel_agent_set_one('), 'the single add comes after the branch that takes an agent out');

	// The single add, also the one-go add's: who may bring it in, before the row is written.
	$one = substr($panel, strpos($panel, 'function ws_channel_agent_set_one('));
	$one = substr($one, 0, strpos($one, "\nfunction "));
	$enter = strpos($one, 'ws_channel_agent_enter_problem(');

	pg_assert_true($enter !== false, 'the single add asks it');
	pg_assert_true($enter < strpos($one, 'ws_channel_agent_save('), 'before the row is written');
}

// So does the route, before anything is written or rehearsed, and not for a
// removal either.
function test_workspace_channel_agent_enter_is_asked_by_the_route()
{
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_agents.php');
	$set = substr($api, strpos($api, 'function ws_api_channel_agents_set('));
	$set = substr($set, 0, strpos($set, "\nfunction "));

	pg_assert_contains('ws_channel_agent_enter_problem($viewer, $channel, $current)', $set, 'the route asks who lets a new agent in');
	pg_assert_true(strpos($set, 'ws_channel_agent_enter_problem(') < strpos($set, 'api_dry_run_stop('), 'before the rehearsal stops');
	pg_assert_true(strpos($set, 'ws_channel_agent_enter_problem(') < strpos($set, 'ws_channel_agent_save('), 'and before the row is written');

	$remove = substr($api, strpos($api, 'function ws_api_channel_agents_remove('));
	pg_assert_false(strpos($remove, 'ws_channel_agent_enter_problem(') !== false, 'taking an agent out is not adding one');
}

// The routes' own words say the same: adding to a private channel takes its
// manager, while whoever may post there, a member, still changes an agent
// the channel has and takes one out.
function test_workspace_channel_agent_routes_say_who_adds_and_who_takes_out()
{
	$said = array();
	$documented = array();

	foreach (ws_agent_api_routes() as $route) {
		$said[$route['id']] = (string) $route['description'];
		$documented[$route['id']] = api_openapi_operation_description($route);
	}

	pg_assert_contains('(a private one only when the owner manages it)', $said['workspace.channels.agents.set'], 'a private channel\'s new agent is its manager\'s');
	pg_assert_contains('an agent the channel has (in a private one as a member)', $said['workspace.channels.agents.set'], 'a change takes a member');
	pg_assert_contains('an agent added to a private channel, by anybody but a manager', $documented['workspace.channels.agents.set'], 'and the refusal is named with the others');
	pg_assert_contains('Whoever may post in the channel takes an agent out of it', $said['workspace.channels.agents.remove'], 'taking one out takes the right to post');
	pg_assert_false(strpos($said['workspace.channels.agents.remove'], 'may add') !== false, 'not the right to add');
}

function test_workspace_agent_shape_hides_secrets()
{
	$agent = ws_agent_shape(array('id' => '3', 'kind' => 'claude', 'handle' => 'claude', 'door_kind' => 'push', 'door_secret_sealed' => 'abc:def', 'key_sealed' => null, 'wake_every' => '30'));
	pg_assert_same(3, $agent['id']);
	pg_assert_same(30, $agent['wake_every']);
	pg_assert_true($agent['door_secret_set']);
	pg_assert_true(!$agent['key_set']);
	pg_assert_true(!array_key_exists('door_secret_sealed', $agent) && !array_key_exists('key_sealed', $agent), 'no sealed value is carried');
}

function test_workspace_agent_brakes()
{
	pg_assert_same(0, ws_agent_chain_depth(array()));
	pg_assert_same(2, ws_agent_chain_depth(array(array('by_agent' => true), array('by_agent' => true), array('by_agent' => false), array('by_agent' => true))), 'a person ends the count');
	pg_assert_same('', ws_agent_brake(WS_AGENT_DEPTH_MAX - 1, WS_AGENT_HOURLY_MAX - 1));
	pg_assert_same('depth', ws_agent_brake(WS_AGENT_DEPTH_MAX, 0));
	pg_assert_same('hourly', ws_agent_brake(0, WS_AGENT_HOURLY_MAX));
}

function test_workspace_agent_routes()
{
	$routes = array();

	foreach (ws_agent_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	pg_assert_same(array('workspace.channels.agents.list', 'workspace.channels.agents.card', 'workspace.channels.agents.set', 'workspace.channels.agents.wake', 'workspace.channels.agents.remove', 'workspace.channels.agents.remove_post'), array_keys($routes));
	pg_assert_same('workspace:read', $routes['workspace.channels.agents.card']['scope']);
	pg_assert_same('workspace:read', $routes['workspace.channels.agents.list']['scope']);
	pg_assert_true(!empty($routes['workspace.channels.agents.set']['dry_run']) && !empty($routes['workspace.channels.agents.remove']['dry_run']), 'writes rehearse');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_agents.php');
	$set = substr($source, strpos($source, 'function ws_api_channel_agents_set('));
	pg_assert_true(strpos($set, 'ws_channel_agent_check(') < strpos($set, 'api_dry_run_stop('), 'the check runs before the rehearsal stops');
	pg_assert_true(strpos($set, 'api_dry_run_stop(') < strpos($set, 'ws_channel_agent_save('), 'nothing is written in a rehearsal');
}

function test_workspace_agent_save_check()
{
	$app = array('kind' => 'app', 'handle' => '@Coordinator-a', 'name' => ' Coordinator A ', 'app_id' => 4, 'door_kind' => 'push', 'door_url' => 'https://hooks.example.com/a', 'wake_every' => 30);
	$ok = ws_agent_save_check($app, null, array('claude'), array('erdal'), array(4, 5));
	pg_assert_true($ok['ok'], $ok['error']);
	pg_assert_same('coordinator-a', $ok['values']['handle'], 'kept lower case, without the @');
	pg_assert_same('Coordinator A', $ok['values']['name']);
	pg_assert_same('active', $ok['values']['status'], 'a new agent starts active');
	pg_assert_same('', $ok['values']['provider'], 'an app agent has no provider');

	pg_assert_same('app_id', ws_agent_save_check(array('app_id' => 0) + $app, null, array(), array(), array(4))['field'], 'an app agent needs its application');
	pg_assert_same('app_id', ws_agent_save_check(array('app_id' => 9) + $app, null, array(), array(), array(4))['field'], 'an application that is not there');
	pg_assert_same('door_url', ws_agent_save_check(array('door_url' => 'http://x.test/') + $app, null, array(), array(), array(4))['field']);
	pg_assert_same('handle', ws_agent_save_check(array('handle' => 'erdal') + $app, null, array(), array('erdal'), array(4))['field']);
	pg_assert_same('wake_every', ws_agent_save_check(array('wake_every' => 1441) + $app, null, array(), array(), array(4))['field']);
	pg_assert_same('kind', ws_agent_save_check(array('kind' => 'claude') + $app, null, array(), array(), array(4))['field'], 'a second Claude is not made by hand');

	$shared = ws_agent_save_check($app, null, array(), array(), array(4, 5), array(4));
	pg_assert_same(array(false, 'app_id'), array($shared['ok'], $shared['field']), 'an application another agent works through is refused');
	pg_assert_true(ws_agent_save_check(array('app_id' => 5) + $app, null, array(), array(), array(4, 5), array(4))['ok'], 'an application of its own passes');
	pg_assert_true(ws_agent_save_check(array('kind' => 'model', 'provider' => 'openai', 'model' => 'm', 'app_id' => 4) + $app, null, array(), array(), array(4), array(4))['ok'], 'only an app agent needs the application to itself');

	$model = array('kind' => 'model', 'handle' => 'chatgpt', 'name' => 'ChatGPT', 'provider' => 'openai', 'model' => 'gpt-4.1-mini', 'door_kind' => 'push', 'door_url' => 'https://x.test/');
	$checked = ws_agent_save_check($model, null, array(), array(), array());
	pg_assert_true($checked['ok'], $checked['error']);
	pg_assert_same(array('poll', ''), array($checked['values']['door_kind'], $checked['values']['door_url']), 'a provider with a fixed address keeps none: the site is the door');
	pg_assert_same('model', ws_agent_save_check(array('model' => '') + $model, null, array(), array(), array())['field']);
	pg_assert_same('provider', ws_agent_save_check(array('provider' => 'nobody') + $model, null, array(), array(), array())['field'], 'only a provider of ws_model_providers()');

	$anthropic = ws_agent_save_check(array('provider' => 'anthropic', 'model' => 'model-a') + $model, null, array(), array(), array());
	pg_assert_true($anthropic['ok'], $anthropic['error']);
	pg_assert_same(array('anthropic', 'poll', ''), array($anthropic['values']['provider'], $anthropic['values']['door_kind'], $anthropic['values']['door_url']), 'Anthropic is a provider with a fixed address');

	$azure = ws_agent_save_check(array('provider' => 'azure', 'door_url' => 'https://res.openai.azure.com/openai/v1') + $model, null, array(), array(), array());
	pg_assert_true($azure['ok'], $azure['error']);
	pg_assert_same('https://res.openai.azure.com/openai/v1', $azure['values']['door_url'], 'Azure keeps the address given');
	pg_assert_same('door_url', ws_agent_save_check(array('provider' => 'azure', 'door_url' => '') + $model, null, array(), array(), array())['field'], 'Azure needs an address');
	pg_assert_same('door_url', ws_agent_save_check(array('provider' => 'azure', 'door_url' => 'http://res.example/v1') + $model, null, array(), array(), array())['field'], 'Azure only over https');
	pg_assert_true(ws_agent_save_check(array('provider' => 'custom', 'door_url' => 'http://localhost:11434/v1') + $model, null, array(), array(), array())['ok'], 'a custom server may be plain http');

	$claude = ws_agent_shape(array('id' => 1, 'kind' => 'claude', 'handle' => 'claude', 'name' => 'Claude', 'status' => 'active', 'door_kind' => 'push', 'door_url' => 'https://api.anthropic.com/v1/claude_code/routines/trig_1/fire'));
	$kept = ws_agent_save_check(array('kind' => 'app', 'handle' => 'other', 'name' => 'Claude', 'status' => 'paused', 'door_url' => ''), $claude, array('claude'), array(), array());
	pg_assert_true($kept['ok'], $kept['error']);
	pg_assert_same(array('claude', 'claude', 'push', $claude['door_url'], 'paused'), array($kept['values']['kind'], $kept['values']['handle'], $kept['values']['door_kind'], $kept['values']['door_url'], $kept['values']['status']), 'Claude keeps its kind, handle and door');
}

function test_workspace_agent_seen_once_a_minute()
{
	pg_assert_true(ws_agent_seen_due(0, 1700000000), 'never seen: written');
	pg_assert_true(!ws_agent_seen_due(1700000000, 1700000059), 'within the minute: not written again');
	pg_assert_true(ws_agent_seen_due(1700000000, 1700000060), 'a minute later: written');
	pg_assert_same(0, ws_agent_shape(array('id' => 3))['seen_at'], 'a site before the step reads 0');
	pg_assert_same(1700000000, ws_agent_shape(array('seen_at' => '1700000000'))['seen_at']);
}

function test_workspace_agent_seen_words()
{
	$now = 1700000000;
	$poll = array('kind' => 'app', 'door_kind' => 'poll');

	pg_assert_same(array('label' => lang('Not seen yet'), 'not_seen' => true), ws_agent_seen_words($poll + array('seen_at' => 0), $now));
	pg_assert_same(array('label' => lang('Last seen a moment ago'), 'not_seen' => false), ws_agent_seen_words($poll + array('seen_at' => $now - 20), $now));
	pg_assert_same(array('label' => lang(array('string' => 'Last seen {var:1} min ago', 'vars' => 2)), 'not_seen' => false), ws_agent_seen_words($poll + array('seen_at' => $now - 150), $now));
	pg_assert_true(!ws_agent_seen_words($poll + array('seen_at' => $now - 599), $now)['not_seen'], 'under ten minutes');
	pg_assert_true(ws_agent_seen_words($poll + array('seen_at' => $now - 600), $now)['not_seen'], 'ten minutes: not seen');
	pg_assert_same(lang(array('string' => 'Last seen {var:1} h ago', 'vars' => 3)), ws_agent_seen_words($poll + array('seen_at' => $now - 3 * 3600 - 5), $now)['label']);
	pg_assert_same(lang(array('string' => 'Last seen {var:1}', 'vars' => pg_short_time_text($now - 2 * 86400))), ws_agent_seen_words($poll + array('seen_at' => $now - 2 * 86400), $now)['label'], 'older: the date');

	pg_assert_same(array('label' => '', 'not_seen' => false), ws_agent_seen_words(array('kind' => 'app', 'door_kind' => 'push', 'seen_at' => 0), $now), 'a push agent keeps its knocks');
	pg_assert_same(array('label' => '', 'not_seen' => false), ws_agent_seen_words(array('kind' => 'model', 'door_kind' => 'poll', 'seen_at' => 0), $now), 'a model agent is run by the site');
}

function test_workspace_agent_caller_marks_seen()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_requests.php');
	$caller = substr($source, strpos($source, 'function ws_api_agent_caller('));
	$caller = substr($caller, 0, strpos($caller, "\n}\n"));

	pg_assert_contains('ws_agent_seen_mark((array) $row);', $caller, 'every call with the agent\'s key marks it seen');
}

function test_workspace_agent_apps_taken()
{
	$rows = array(
		array('id' => 3, 'kind' => 'app', 'app_id' => 4),
		array('id' => 7, 'kind' => 'app', 'app_id' => 4),
		array('id' => 8, 'kind' => 'app', 'app_id' => 5),
		array('id' => 9, 'kind' => 'model', 'app_id' => 6),
		array('id' => 1, 'kind' => 'claude', 'app_id' => 0),
	);

	pg_assert_same(array(4, 5), ws_agent_apps_taken($rows, 0), 'a new agent may take no application an app agent holds');
	pg_assert_same(array(5), ws_agent_apps_taken($rows, 3), 'the first agent of a shared application keeps it: its key resolves to it');
	pg_assert_same(array(4, 5), ws_agent_apps_taken($rows, 7), 'the second agent of a shared application is refused it');
	pg_assert_same(array(4), ws_agent_apps_taken($rows, 8));
	pg_assert_same(array(6), ws_agent_apps_taken(array(array('id' => 2, 'kind' => 'app', 'app_id' => 6, 'status' => 'off')), 0), 'an agent switched off still holds its application');
}

// A push door's last error belongs to the door it was met at: a new kind,
// address or token starts it clean.
function test_workspace_agent_door_error_clears()
{
	$current = array('kind' => 'app', 'door_kind' => 'push', 'door_url' => 'https://hooks.example.com/a');
	$same = array('door_kind' => 'push', 'door_url' => 'https://hooks.example.com/a');

	pg_assert_false(ws_agent_door_error_clears($current, $same, null), 'nothing of the door changed');
	pg_assert_true(ws_agent_door_error_clears($current, array('door_kind' => 'poll', 'door_url' => ''), null), 'push to poll');
	pg_assert_true(ws_agent_door_error_clears(array('door_kind' => 'poll', 'door_url' => '') + $current, $same, null), 'poll to push');
	pg_assert_true(ws_agent_door_error_clears($current, array('door_url' => 'https://hooks.example.com/b') + $same, null), 'a new address');
	pg_assert_true(ws_agent_door_error_clears($current, $same, 'sealed'), 'a new token');
	pg_assert_true(ws_agent_door_error_clears($current, $same, ''), 'the token removed');
	pg_assert_false(ws_agent_door_error_clears(null, $same, 'sealed'), 'a new agent has no error yet');
	pg_assert_false(ws_agent_door_error_clears(array('kind' => 'model') + $current, array('door_url' => 'https://x.example.com/v1') + $same, null), 'a model agent\'s error is its model\'s, cleared by a call');
}

// Only a push door shows its last error; a model agent's error stays shown.
function test_workspace_agent_door_error_shown()
{
	pg_assert_same('Refused (403)', ws_agent_door_error_shown(array('kind' => 'app', 'door_kind' => 'push', 'door_error' => 'Refused (403)')));
	pg_assert_same('', ws_agent_door_error_shown(array('kind' => 'app', 'door_kind' => 'poll', 'door_error' => 'Refused (403)')), 'a poll door is never knocked');
	pg_assert_same('Quota', ws_agent_door_error_shown(array('kind' => 'model', 'door_kind' => 'push', 'door_error' => 'Quota')));
	pg_assert_same('', ws_agent_door_error_shown(array('kind' => 'app', 'door_kind' => 'push', 'door_error' => '')));
}

// The drawer's one sentence on the door.
function test_workspace_agent_door_state_words()
{
	$now = 1800000000;
	$poll = array('kind' => 'app', 'door_kind' => 'poll', 'door_url' => '', 'door_error' => '', 'door_failures' => 0, 'door_last_knock' => 0, 'seen_at' => 0);
	$push = array('door_kind' => 'push', 'door_url' => 'https://hooks.example.com/pinegrap') + $poll;

	pg_assert_same('', ws_agent_door_state_words(array('kind' => 'model') + $poll, $now), 'a model agent has no door of its own');
	pg_assert_true(strpos(ws_agent_door_state_words($poll, $now), 'has not read it yet') !== false, 'poll, never seen');
	pg_assert_true(strpos(ws_agent_door_state_words(array('seen_at' => $now - 120) + $poll, $now), '2 min ago') !== false, 'poll, seen');
	pg_assert_true(strpos(ws_agent_door_state_words($push, $now), 'hooks.example.com') !== false, 'push names the address\'s host');
	pg_assert_true(strpos(ws_agent_door_state_words($push, $now), 'No knock yet') !== false, 'push, no knock');
	pg_assert_true(strpos(ws_agent_door_state_words(array('door_last_knock' => $now - 60) + $push, $now), 'answered') !== false, 'push, answered');
	pg_assert_true(strpos(ws_agent_door_state_words(array('door_last_knock' => $now - 60, 'door_error' => 'x', 'door_failures' => 3) + $push, $now), '3') !== false, 'push, failing');
}
