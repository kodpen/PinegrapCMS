<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How often one agent may be woken in an hour is the agent's own
 * (ws_agents.hourly_max): the one reader of the limit, the brake that takes
 * it, every place that counts the hour asking for it, the refusal of a value
 * outside 1 to 999, a save that did not carry the field, and the line that
 * says how often the agent was woken.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_agent_hourly_limit_reader()
{
	pg_assert_same(30, WS_AGENT_HOURLY_MAX);
	pg_assert_same(999, WS_AGENT_HOURLY_MOST);
	pg_assert_same(4, ws_agent_hourly_max(array('hourly_max' => '4')), 'a raw row');
	pg_assert_same(999, ws_agent_hourly_max(array('hourly_max' => 999)));
	pg_assert_same(30, ws_agent_hourly_max(array('id' => 3, 'kind' => 'app')), 'a row of a site without the column');
	pg_assert_same(30, ws_agent_hourly_max(null), 'no row');
	pg_assert_same(30, ws_agent_hourly_max(false), 'a failed read');
	pg_assert_same(30, ws_agent_hourly_max(array('hourly_max' => '0')), 'a number no save writes');
	pg_assert_same(30, ws_agent_hourly_max(array('hourly_max' => '65535')));

	pg_assert_same(120, ws_agent_shape(array('hourly_max' => '120'))['hourly_max'], 'the shaped row carries it');
	pg_assert_same(30, ws_agent_shape(array('id' => '3'))['hourly_max']);
}

function test_workspace_agent_hourly_limit_brake()
{
	pg_assert_same('', ws_agent_brake(0, 4, 5));
	pg_assert_same('hourly', ws_agent_brake(0, 5, 5), 'the agent\'s own limit is reached');
	pg_assert_same('', ws_agent_brake(0, 30, 31), 'a higher one goes past the default');
	pg_assert_same('depth', ws_agent_brake(WS_AGENT_DEPTH_MAX, 0, 999), 'the chain\'s brake does not move');
	pg_assert_same('', ws_agent_brake(0, 0, 1), 'a person\'s message (counted as none) wakes at the lowest limit');
}

// Whoever counts the hour asks for the agent's own limit in the same call.
function test_workspace_agent_hourly_limit_every_reader()
{
	$asked = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		foreach (explode("\n", (string) file_get_contents($file)) as $line) {
			if ((strpos($line, 'ws_agent_brake(') !== false) && (strpos($line, 'ws_agent_hour_count(') !== false)) {
				$asked++;
				pg_assert_contains('ws_agent_hourly_max(', $line, basename($file) . ' asks for the agent\'s own limit');
			}
		}
	}

	pg_assert_same(4, $asked, 'a message, the waiting messages, a scheduled wake, a run on a task');
	pg_assert_contains('ws_agent_hourly_max(ws_assistant_agent_row($key))', pg_test_function_source('ws_task_delegation_run_check'), 'a run on a task takes it from the row already read');
}

function test_workspace_agent_hourly_limit_refusal()
{
	$app = array('kind' => 'app', 'handle' => 'helper', 'name' => 'Helper', 'app_id' => 4);
	$current = ws_agent_shape(array('id' => 3, 'status' => 'active', 'door_kind' => 'poll', 'hourly_max' => 12) + $app);
	$save = function ($typed, $agent = null) use ($app) {
		return ws_agent_save_check($typed + $app, $agent, array(), array(), array(4));
	};

	foreach (array('1' => 1, '30' => 30, ' 45 ' => 45, '999' => 999) as $typed => $kept) {
		$checked = $save(array('hourly_max' => (string) $typed));
		pg_assert_true($checked['ok'], 'typed ' . $typed);
		pg_assert_same($kept, $checked['values']['hourly_max']);
	}

	foreach (array('0', '1000', '-5', '2.5', '1,5', 'many', '', ' ') as $typed) {
		$checked = $save(array('hourly_max' => $typed), $current);
		pg_assert_false($checked['ok'], 'typed "' . $typed . '"');
		pg_assert_same('hourly_max', $checked['field'], 'the field is named');
		pg_assert_contains('Wakes in an hour', $checked['error'], 'by its label');
		pg_assert_contains('999', $checked['error']);
	}

	// A door that does not carry the field leaves the limit.
	pg_assert_same(12, $save(array(), $current)['values']['hourly_max'], 'the agent keeps its own');
	pg_assert_same(12, $save(array('hourly_max' => null), $current)['values']['hourly_max']);
	pg_assert_same(30, $save(array())['values']['hourly_max'], 'a new agent starts with the default');
}

function test_workspace_agent_hourly_limit_form_and_doors()
{
	pg_assert_same('45', ws_agents_settings_input(array('hourly_max' => '45'))['hourly_max']);
	pg_assert_same('', ws_agents_settings_input(array('hourly_max' => ''))['hourly_max'], 'emptied');
	pg_assert_same(null, ws_agents_settings_input(array())['hourly_max'], 'not on the form');
	pg_assert_same('', ws_agents_settings_input(array('hourly_max' => array('9')))['hourly_max'], 'a list is no value');

	$fields = ws_agent_app_setup_fields(9, null, array('handle' => 'a', 'name' => 'A', 'role' => '', 'door_kind' => 'poll', 'door_url' => ''));
	pg_assert_same(null, $fields['hourly_max'], 'Application Access leaves the limit');

	$form = pg_test_function_source('ws_agents_settings_form');
	pg_assert_contains("if (!\$claude && pg_schema_has('ws_agents', 'hourly_max')) {", $form, 'drawn once the column is there, not for Claude\'s routine');
	pg_assert_contains("\$field('hourly_max', lang('Wakes in an hour at most')", $form);
	pg_assert_true((preg_match('/ws_agent_hourly_max\(\$agent\), \' [^\n]*maxlength="([0-9]+)"/', $form, $match) === 1) && ((int) $match[1] > 3), 'a fourth digit is refused at the save, not cut off while typing');

	pg_assert_contains("if (pg_schema_has('ws_agents', 'hourly_max')) {", pg_test_function_source('ws_agent_save'), 'written once the column is there');
	pg_assert_contains("(int) \$viewer['role'] !== 0", pg_test_function_source('ws_agents_settings_check'), 'an administrator\'s');
}

function test_workspace_agent_hourly_limit_said()
{
	pg_assert_same('Woken in the last hour: 3 (30 at most)', ws_agent_hour_text(3, 30));
	pg_assert_contains('ws_agent_hour_text(', pg_test_function_source('ws_agent_activity_block'), 'beside how often it was woken');
}
