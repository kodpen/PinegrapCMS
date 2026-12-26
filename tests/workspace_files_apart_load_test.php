<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The files of the Workspace that are not in its general load
 * (includes/workspace/bootstrap.php), as a Site API call, the general job and
 * most screens never run them: mail settings, calendars, flow templates, the
 * typed commands, the import of a table and others. Whoever names a function
 * or a constant of one loads the file before that line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/helpers/file_loads.php';

function workspace_files_apart_load_test_apart()
{
	return array(
		'agent_door_guide', 'agents_settings', 'app_commands', 'assist_trial', 'briefing', 'bulk_sources',
		'calendar', 'calendar_feed', 'calendar_sync', 'channel_activity', 'channel_activity_repo',
		'channel_board_rules', 'command_registry', 'commands', 'conversation_timeline', 'customer_history',
		'flow_catalogue', 'flow_quick', 'flow_templates', 'github_links', 'home', 'ical_zone', 'mail_add',
		'mail_drafts_screen', 'mail_pane', 'mail_rules', 'mail_settings', 'meetings', 'my_calendar', 'palette',
		'person_status_command', 'personal_ical', 'personal_plan_contact', 'roadmap_templates',
		'scheduled_convert', 'site_calendars', 'wtable_choices', 'wtable_flow', 'wtable_import',
		'wtable_retype_flows', 'wtable_retype_widgets',
	);
}

function test_workspace_files_apart_are_not_in_the_general_load()
{
	$api = file_loads_reach('includes/workspace/api.php');

	pg_assert_true(isset($api['includes/workspace/bootstrap.php']) && isset($api['includes/workspace/tasks.php']), 'the Site API loads the module');

	foreach (workspace_files_apart_load_test_apart() as $name) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/includes/workspace/' . $name . '.php'), $name . '.php is there');
		pg_assert_false(isset($api['includes/workspace/' . $name . '.php']), $name . '.php is loaded by what uses it, not by bootstrap.php, api.php or a file they load');
	}
}

// The rows of every route are built for each call: a row that reads a
// constant or a list of one of these files would bring it back into all.
function test_workspace_files_apart_are_not_asked_by_the_route_rows()
{
	$code = 'error_reporting(-1); ini_set("display_errors", "1"); define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("ECOMMERCE", true); define("WORKSPACE_ENABLED", true);'
		. ' require PG_FUNCTIONS_DIR . "/functions.php"; define("PG_API_ENTRY", true); define("PG_INIT_LOADED", true);'
		. ' require PG_FUNCTIONS_DIR . "/includes/api/bootstrap.php"; $routes = count(api_schema());'
		. ' echo "@@" . json_encode(array($routes, array_map("basename", preg_grep("~includes.workspace.~", get_included_files()))));';
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=1G -r ' . escapeshellarg($code) . ' 2>&1', $lines);
	$output = implode("\n", $lines);
	$answer = json_decode((string) substr((string) strstr($output, '@@'), 2), true);

	pg_assert_true(is_array($answer) && ($answer[0] > 800) && in_array('api.php', $answer[1], true), 'the rows are built: ' . substr($output, 0, 300));

	$apart = array_map(function ($name) {
		return $name . '.php';
	}, workspace_files_apart_load_test_apart());

	pg_assert_same(array(), array_values(array_intersect($apart, is_array($answer) ? array_values($answer[1]) : array())), 'loaded by the route rows');
}

function test_what_names_a_workspace_file_apart_loads_it_first()
{
	// Where every file is read strictly, that reading holds these as well
	// (tests/functions_manifest_load_test.php).
	if (!function_exists('file_loads_missing')) {
		return;
	}

	$apart = array();

	foreach (workspace_files_apart_load_test_apart() as $name) {
		$apart['includes/workspace/' . $name . '.php'] = true;
	}

	// Lists of the panel's actions, of tables and of doors: words that are
	// called as a function is, or a name whose file stands beside it.
	$lists = array(
		'pg_email_mailbox_actions', 'upgrade_2026_11_0_workspace_flow_templates', 'upgrade_2026_11_0_ws_roadmap_templates',
		'pg_panel_actions', 'pg_settings_later_readers', 'ws_flow_actions_without_workspace', 'ws_mail_actions_without_workspace',
		'ws_ai_parity_screen_actions', 'ws_channel_agents_actions', 'ws_direct_action_classes', 'ws_flow_templates_saved_ready',
		'ws_parts', 'get_tables',
	);
	list($seen, $missing) = file_loads_missing($apart);
	$left = array_values(array_filter($missing, function ($line) use ($lists) {
		return !preg_match('~ (?:' . implode('|', $lists) . ')\(\) names ~', $line);
	}));

	pg_assert_true($seen > 150, 'the callers are found: ' . $seen);
	pg_assert_same(array(), $left, 'every caller loads the file before it names it');
}
