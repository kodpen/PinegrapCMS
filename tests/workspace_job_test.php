<?php

/**
 * The Workspace's scheduled job: it comes with the switch, and where nothing
 * runs it the screens say so (includes/fn/workspace_job.php).
 */

require_once PG_FUNCTIONS_DIR . '/includes/fn/cron.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/workspace_job.php';

// Switched on it joins the list; on before, a missing job is one a person
// switched off.
function test_workspace_job_joins_with_the_switch()
{
	pg_assert_same('update_search_index,workspace_recurring_job', pg_cron_list_with_job('update_search_index', PG_WORKSPACE_JOB, false));
	pg_assert_same(null, pg_cron_list_with_job('update_search_index', PG_WORKSPACE_JOB, true));
}

// Said only while the Workspace is on and nothing runs the job.
function test_workspace_job_missing()
{
	pg_assert_same('off', pg_workspace_job_missing(true, array('state' => 'off')));
	pg_assert_same('task', pg_workspace_job_missing(true, array('state' => 'task')));
	pg_assert_same('', pg_workspace_job_missing(false, array('state' => 'off')), 'the Workspace is off');

	foreach (array('ok', 'aside', 'general') as $state) {
		pg_assert_same('', pg_workspace_job_missing(true, array('state' => $state)), $state);
	}
}

// The button is for who may change the scheduled jobs, where pressing it
// helps; a site that runs each job on its own is led to the job's steps.
function test_workspace_job_line()
{
	pg_assert_same('', pg_workspace_job_line_html('', 'Repeating tasks', true));

	$line = pg_workspace_job_line_html('off', 'A <b>', true, 'x.php');
	pg_assert_contains('type="submit" name="workspace_job_on" value="1"', $line);
	pg_assert_contains(h('A <b>'), $line);
	pg_assert_true(strpos($line, 'x.php') === false, 'one button');

	pg_assert_true(strpos(pg_workspace_job_line_html('off', 'A', false, 'x.php'), 'workspace_job_on') === false, 'no right, no button');

	$line = pg_workspace_job_line_html('task', 'A', true, 'x.php');
	pg_assert_contains('href="x.php"', $line);
	pg_assert_true(strpos($line, 'workspace_job_on') === false);
}

// Both places that switch the Workspace on bring the job, the settings only
// when this save switched it on; the button of Team and working hours asks
// for the right to change the scheduled jobs.
function test_workspace_job_places()
{
	$save = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/features.save.php');
	$write = strpos($save, '" . $sql_workspace_setting . "');
	$join = strpos($save, 'pg_workspace_job_switch_on(false);');

	pg_assert_contains("post_value('workspace_enabled') && !db_value(\"SELECT workspace_enabled FROM config LIMIT 1\")", $save);
	pg_assert_true(($write !== false) && ($join > $write), 'after the switch is written');

	$design = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/design_template_publish.php');
	pg_assert_true(strpos($design, '$was_on = pg_design_template_feature_on($name);') < strpos($design, 'pg_workspace_job_switch_on($was_on);'));

	pg_assert_contains("pg_settings_may_open('maintenance', \$user)", pg_test_function_source('pg_workspace_job_press'));
}
