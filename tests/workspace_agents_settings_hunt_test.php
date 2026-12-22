<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Agents card of the Workspace settings: an agent whose application was
 * revoked or deleted keeps it in its form and can still be saved (paused,
 * renamed); Delete closes the agent's open requests; a model agent's
 * summary keeps a model name whose last letter ends in the byte of "·".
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_agents_settings_hunt_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
	$from = strpos($source, 'function ' . $name . '(');
	$to = ($from === false) ? false : strpos($source, "\nfunction ", $from + 10);

	return ($from === false) ? '' : (($to === false) ? substr($source, $from) : substr($source, $from, $to - $from));
}

function test_workspace_agents_settings_revoked_app_stays_offered()
{
	$apps = array(array('id' => 3, 'name' => 'Board bot', 'status' => 'active'), array('id' => 5, 'name' => 'Old', 'status' => 'disabled'));
	$agent = array('id' => 9, 'kind' => 'app', 'app_id' => 7);

	$options = ws_agents_settings_app_options($apps, $agent, 'Gone app');
	pg_assert_same(array(0, 3, 5, 7), array_keys($options), 'the agent\'s own revoked application is still a choice, selected');
	pg_assert_contains('Gone app', $options[7], 'by its stored name');
	pg_assert_same(array(0, 3, 5), array_keys(ws_agents_settings_app_options($apps, null)), 'a new agent sees the offered ones only');
	pg_assert_same(array(0, 3, 5), array_keys(ws_agents_settings_app_options($apps, array('id' => 2, 'kind' => 'model', 'app_id' => 0))), 'a model agent has none of its own');
	pg_assert_contains('#8', ws_agents_settings_app_options($apps, array('id' => 9, 'kind' => 'app', 'app_id' => 8))[8] ?? '', 'a deleted one by its number');

	pg_assert_same(array(3, 5, 7), ws_agents_settings_app_ids($apps, $agent), 'saved with its own application kept');
	pg_assert_same(array(3, 5), ws_agents_settings_app_ids($apps, null), 'a new agent may not take a revoked one');
	pg_assert_same(array(3, 5), ws_agents_settings_app_ids($apps, array('id' => 9, 'kind' => 'app', 'app_id' => 3)), 'no double');

	$check = workspace_agents_settings_hunt_test_function('ws_agents_settings_check');
	pg_assert_contains('ws_agents_settings_app_ids(ws_agents_settings_apps(), $current)', $check, 'the check accepts the agent\'s own application');
	pg_assert_contains('ws_agents_settings_app_options($apps, $agent', workspace_agents_settings_hunt_test_function('ws_agents_settings_form'), 'the form draws it');
}

function test_workspace_agents_settings_delete_closes_requests()
{
	$act = workspace_agents_settings_hunt_test_function('ws_agents_settings_act');
	$close = strpos($act, 'ws_agents_settings_close_requests($current)');
	pg_assert_true($close !== false, 'Delete closes the agent\'s open requests');
	pg_assert_true($close < strpos($act, 'ws_agent_delete($current)'), 'before the agent is gone');

	$fn = workspace_agents_settings_hunt_test_function('ws_agents_settings_close_requests');
	pg_assert_contains('ws_agent_activity_keys($agent)', $fn, 'every value its requests carry');
	pg_assert_contains("status IN ('queued', 'sent', 'running')", $fn, 'only open ones');
	pg_assert_contains('ws_agent_request_cancel(', $fn, 'the shared cancel, which lets a waiting flow box go on');
	pg_assert_contains('ws_message_touch(', $fn, 'the line under the message is drawn again');
}

function test_workspace_agents_settings_summary_keeps_multibyte_model()
{
	$summary = ws_agents_settings_summary(array('kind' => 'model', 'provider' => 'openai', 'model' => 'модель-з', 'wake_every' => 0, 'door_kind' => 'poll', 'door_last_knock' => 0));
	pg_assert_contains('модель-з', $summary, 'the model\'s last letter kept');
	pg_assert_same(1, preg_match('//u', $summary), 'valid UTF-8');

	$bare = ws_agents_settings_summary(array('kind' => 'model', 'provider' => 'nobody', 'model' => 'm1', 'wake_every' => 5, 'door_kind' => 'poll', 'door_last_knock' => 0));
	pg_assert_false(strpos($bare, '· m1') === 0, 'no leading dot when the provider has no name');
}

function test_workspace_agents_settings_claude_delete_refused_aloud()
{
	$act = workspace_agents_settings_hunt_test_function('ws_agents_settings_act');
	$refuse = strpos($act, "\$refuse(lang('Claude is switched off on its own card, not deleted.'));");
	pg_assert_true($refuse !== false, 'a posted Delete of Claude\'s row says why nothing happened');
	pg_assert_true($refuse < strpos($act, 'ws_agents_settings_close_requests($current)'), 'and closes none of its requests');
}
