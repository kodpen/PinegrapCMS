<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the three workflows checking every pull request cancel the runs
 * of an older push, and only those: a push to development or main and an
 * event that leaves the head where it is cancel nothing, and no job outlives
 * a cancelled run. The rule is read from the workflow
 * files as text (docs/memory/workflow/ci-outdated-runs.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A workflow file without its comment lines.
function ci_outdated_runs_test_file($name)
{
	$text = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__) . '/.github/workflows/' . $name . '.yml'));

	return preg_replace('/^[ ]*#.*\n/m', '', $text);
}

// The top-level concurrency block as array(group, cancel-in-progress), or
// null when the file has none.
function ci_outdated_runs_test_block($name)
{
	if (!preg_match('/^concurrency:\n  group: (.+)\n  cancel-in-progress: (.+)\n/m', ci_outdated_runs_test_file($name), $match)) {
		return null;
	}

	return array($match[1], $match[2]);
}

// A pull request's runs share a group by its number; a push, and a draft
// that is not a merge train, get a group of their own (the run's id), so
// they neither cancel nor replace a waiting run.
function test_ci_outdated_runs_group()
{
	$checked = "github.event_name == 'pull_request' && (!github.event.pull_request.draft || startsWith(github.head_ref, 'merge-train/'))";

	foreach (array('php-checks', 'install-check') as $name) {
		$block = ci_outdated_runs_test_block($name);
		pg_assert_same('${{ github.workflow }}-${{ ' . $checked . ' && github.event.pull_request.number || github.run_id }}', $block[0], $name);
	}

	// An edited body is the same head: it waits for no run and replaces none.
	$block = ci_outdated_runs_test_block('screen-check');
	pg_assert_same("\${{ github.workflow }}-\${{ !github.event.pull_request.draft && github.event.action != 'edited' && github.event.pull_request.number || github.run_id }}", $block[0]);
}

// Only `synchronize` brings a new head; every other event would leave its
// cancelled run on the head beside the new one.
function test_ci_outdated_runs_cancel_only_for_a_new_head()
{
	foreach (array('php-checks', 'install-check', 'screen-check') as $name) {
		$block = ci_outdated_runs_test_block($name);
		pg_assert_same("\${{ github.event_name == 'pull_request' && github.event.action == 'synchronize' }}", $block[1], $name);
	}
}

// always() and !cancelled() keep a job for a run that is over: always() even
// in a cancelled one, and a job that starts after the checks have ended waits
// for a machine of its own, so GitHub calls the run finished that much later.
function test_ci_outdated_runs_no_job_outlives_a_cancelled_run()
{
	foreach (array('php-checks', 'install-check', 'screen-check') as $name) {
		pg_assert_false(strpos(ci_outdated_runs_test_file($name), 'always()'), $name);
	}

	pg_assert_false(strpos(ci_outdated_runs_test_file('php-checks'), 'cancelled()'));
	pg_assert_false(strpos(ci_outdated_runs_test_file('php-checks'), '    needs:'));
}
