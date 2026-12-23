<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for tools/ci_landing_checked.php: which run of a merge train lets a
 * push to development skip the same checks, and that the workflows ask for
 * jobs and steps that exist in them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The tool returns before its command line part when PG_TEST_RUNNER is set.
require_once(dirname(__DIR__) . '/tools/ci_landing_checked.php');

// A green run of php-checks.yml on a merge train, with $change over it.
function ci_landing_test_run(array $change = array())
{
	return array_merge(array(
		'id' => 10,
		'event' => 'pull_request',
		'status' => 'completed',
		'conclusion' => 'success',
		'head_sha' => 'abc',
		'head_branch' => 'merge-train/20261223-0643',
		'head_repository' => array('full_name' => 'kodpen/PinegrapCMS'),
		'path' => '.github/workflows/php-checks.yml',
	), $change);
}

function ci_landing_test_job($name, $step, $conclusion = 'success')
{
	return array('name' => $name, 'conclusion' => $conclusion, 'steps' => array(
		array('name' => 'Check out', 'conclusion' => 'success'),
		array('name' => 'Unit tests', 'conclusion' => $step),
	));
}

// The answer for these runs and jobs; null stands for a failed query.
function ci_landing_test_answer($runs, $jobs, $count = 1)
{
	$options = array('workflow' => 'php-checks.yml', 'sha' => 'abc', 'job' => 'tests', 'jobs' => (string) $count, 'step' => 'Unit tests');
	$answer = ci_landing_checked($options, 'kodpen/PinegrapCMS', function ($path) use ($runs, $jobs) {
		if (strpos($path, '/jobs?') !== false) {
			return ($jobs === null) ? null : array('jobs' => $jobs);
		}

		return ($runs === null) ? null : array('workflow_runs' => $runs);
	});

	return $answer[0];
}

function test_ci_landing_checked_found()
{
	$jobs = array(ci_landing_test_job('tests (PHP 7.1)', 'success'), ci_landing_test_job('report', 'skipped', 'skipped'));

	pg_assert_true(ci_landing_test_answer(array(ci_landing_test_run()), $jobs));
	pg_assert_true(ci_landing_test_answer(array(ci_landing_test_run(array('path' => '.github/workflows/php-checks.yml@refs/pull/1/merge'))), $jobs));
}

function test_ci_landing_checked_other_runs_do_not_count()
{
	$jobs = array(ci_landing_test_job('tests', 'success'));
	$others = array(
		'commit' => array('head_sha' => 'def'),
		'fork' => array('head_repository' => array('full_name' => 'someone/PinegrapCMS')),
		'deleted fork' => array('head_repository' => null),
		'branch' => array('head_branch' => 'fix/merge-train/x'),
		'workflow' => array('path' => '.github/workflows/install-check.yml'),
		'push' => array('event' => 'push'),
		'running' => array('status' => 'in_progress', 'conclusion' => null),
		'failed' => array('conclusion' => 'failure'),
		'cancelled' => array('conclusion' => 'cancelled'),
		'skipped' => array('conclusion' => 'skipped'),
	);

	pg_assert_false(ci_landing_test_answer(array(), $jobs), 'none');

	foreach ($others as $name => $change) {
		pg_assert_false(ci_landing_test_answer(array(ci_landing_test_run($change)), $jobs), $name);
	}
}

// The newest run of the train decides, wherever it stands in the list.
function test_ci_landing_checked_newest_run_decides()
{
	$jobs = array(ci_landing_test_job('tests', 'success'));
	$failed = ci_landing_test_run(array('id' => 11, 'conclusion' => 'failure'));

	pg_assert_false(ci_landing_test_answer(array(ci_landing_test_run(), $failed), $jobs));
	pg_assert_false(ci_landing_test_answer(array($failed, ci_landing_test_run()), $jobs));
	pg_assert_true(ci_landing_test_answer(array($failed, ci_landing_test_run(array('id' => 12))), $jobs));
}

function test_ci_landing_checked_failed_query()
{
	pg_assert_false(ci_landing_test_answer(null, array(ci_landing_test_job('tests', 'success'))));
	pg_assert_false(ci_landing_test_answer(array(ci_landing_test_run()), null));
}

// A job that ended green with its step skipped has checked nothing, and a
// matrix counts only whole.
function test_ci_landing_checked_run_that_skipped()
{
	$runs = array(ci_landing_test_run());

	pg_assert_false(ci_landing_test_answer($runs, array(ci_landing_test_job('tests', 'skipped'))));
	pg_assert_false(ci_landing_test_answer($runs, array(ci_landing_test_job('tests', 'success', 'skipped'))));
	pg_assert_false(ci_landing_test_answer($runs, array(ci_landing_test_job('other', 'success'))));
	pg_assert_false(ci_landing_test_answer($runs, array(array('name' => 'tests', 'conclusion' => 'success'))));

	$two = array(ci_landing_test_job('tests on a', 'success'), ci_landing_test_job('tests on b', 'success'));
	pg_assert_true(ci_landing_test_answer($runs, $two, 2));
	pg_assert_false(ci_landing_test_answer($runs, $two, 3));
	pg_assert_false(ci_landing_test_answer($runs, array($two[0], ci_landing_test_job('tests on b', 'skipped')), 2));
}

// Every call names its own workflow file, a job and a step of that file, and
// is made only for a push to development that is not forced. A renamed job
// or step would otherwise turn the rule off without a word.
function test_ci_landing_checked_workflow_calls()
{
	$calls = array('php-checks' => 2, 'install-check' => 1, 'docker-check' => 1);

	foreach ($calls as $name => $count) {
		$text = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__) . '/.github/workflows/' . $name . '.yml'));
		$found = preg_match_all('/tools\/ci_landing_checked\.php --workflow=(\S+) "--sha=\$GITHUB_SHA" \\\\\n\s+\'--job=([^\']+)\' --jobs=(\d+) \\\\\n\s+\'--step=([^\']+)\'; then/', $text, $match, PREG_SET_ORDER);
		pg_assert_same($count, $found, $name);
		pg_assert_same($count, substr_count($text, "github.event_name == 'push' && github.ref == 'refs/heads/development' && !github.event.forced"), $name);

		foreach ($match as $call) {
			pg_assert_same($name . '.yml', $call[1]);
			pg_assert_contains("\n    name: " . $call[2], $text);
			pg_assert_contains("\n      - name: " . $call[4] . "\n", $text);
		}
	}

	// The number of jobs asked for is the number of databases.
	$text = (string) file_get_contents(dirname(__DIR__) . '/.github/workflows/install-check.yml');
	preg_match('/^        db: \[(.+)\]/m', $text, $databases);
	pg_assert_contains('--jobs=' . count(explode(',', $databases[1])) . ' ', $text);
}
