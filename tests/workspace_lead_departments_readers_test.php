<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An archived department gives its lead no rights over people; its own tasks
 * stay with the lead. Every reader of the led departments is listed here with
 * the reading it takes, so a new one has to say which of the two it is.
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

// file => how many times it asks each reading, with what it asks it for.
function workspace_lead_departments_readers_test_listed()
{
	return array(
		// People: departments in use only.
		'ws_lead_departments' => array(
			'includes/workspace/access.php'        => 2, // ws_led_people(); overruling a clash with leave (ws_may_override())
			'includes/workspace/actions.php'       => 1, // what the forms offer a lead
			'includes/workspace/api_resources.php' => 1, // ws_api_task_seen_sql() lists by it: fewer of an archived department's tasks, never more
			'includes/workspace/schedule.php'      => 2, // a department's plan item, made and changed
		),
		'ws_led_people' => array(
			'includes/dashboard/v2/cards.php'      => 1, // the team card's gate
			'includes/dashboard/v2/cards/team.php' => 1,
			'includes/dashboard/widgets/widget_30.php' => 1,
			'includes/workspace/access.php'        => 2, // giving work, the board
			'includes/workspace/recurrence.php'    => 2, // who a repeat may still be given to
			'includes/workspace/schedule.php'      => 1, // whose leave a lead may correct
			'welcome.php'                          => 1,
		),
		// The department's own tasks: archived ones too.
		'ws_lead_task_departments' => array(
			'includes/workspace/access.php'              => 2, // seeing and editing a task
			'includes/workspace/flow_records_find.php'   => 1, // the tasks a flow's box finds
			'includes/workspace/my_tasks_over_limit.php' => 1,
			'includes/workspace/tasks.php'               => 1, // My Tasks' counts
		),
	);
}

function test_workspace_lead_departments_every_reader_is_listed()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || (strpos($path, 'data/') === 0)) {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if ((strpos($source, 'ws_lead_') === false) && (strpos($source, 'ws_led_people') === false)) {
			continue;
		}

		if (preg_match_all('/(?<!function )\b(ws_lead_departments|ws_led_people|ws_lead_task_departments)\((?!\))/', $source, $matches)) {
			foreach ($matches[1] as $name) {
				$found[$name][$path] = ($found[$name][$path] ?? 0) + 1;
			}
		}
	}

	foreach (workspace_lead_departments_readers_test_listed() as $name => $listed) {
		$read = $found[$name] ?? array();
		ksort($listed);
		ksort($read);
		pg_assert_same($listed, $read, $name . '(): list a new reader with the reading it takes');
	}
}

function test_workspace_lead_departments_two_readings()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');
	$body = function ($name) use ($source) {
		return preg_match('/\nfunction ' . $name . '\(.*?\n\}\n/s', $source, $match) ? $match[0] : '';
	};

	pg_assert_contains('d.archived = 0', $body('ws_lead_departments'), 'over people: departments in use only');
	pg_assert_contains('ws_lead_departments($user_id)', $body('ws_led_people'), 'the people a lead has come from those');
	pg_assert_false(strpos($body('ws_lead_task_departments'), 'archived'), 'the department\'s own tasks: archived ones too');
	pg_assert_contains('ws_lead_task_departments(', $body('ws_can_see_task'));
	pg_assert_contains('ws_lead_task_departments(', $body('ws_can_edit_task'));
	pg_assert_contains('ws_assignable_ids(', $body('ws_can_assign_to'));
	pg_assert_contains('ws_led_people(', $body('ws_assignable_ids'), 'editing such a task gives nobody new to put on it');
}

function test_workspace_lead_departments_said_at_the_archive()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/team_settings.php');

	pg_assert_contains("lang('Its lead keeps its tasks, but not the rights over its people.')", $source, 'the archive says what stays with the lead');
}
