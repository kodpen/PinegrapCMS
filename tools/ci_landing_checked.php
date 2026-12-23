<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Says whether a commit pushed to development already passed a workflow on
 * its merge train, so that a landing does not run the same checks again
 * (docs/memory/workflow/ci-landing-checked.md). A train lands by one
 * fast-forward push, so the pushed commit is the train's head.
 *
 * Usage:  php tools/ci_landing_checked.php --workflow=<file.yml> --sha=<commit>
 *             --job=<beginning of the job's name> --jobs=<number> --step=<step name>
 *         Reads GITHUB_REPOSITORY and calls gh api (GH_TOKEN, actions: read).
 * Exit:   0 when the newest run of that workflow for exactly that commit, on
 *         a merge-train/* branch of this repository, ended green and every
 *         one of the named jobs really ran the named step. 1 in every other
 *         case, a failed query included: the caller then runs its checks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit;
}

// The newest run (the highest id) of the workflow file for the commit on a
// merge train of this repository, or null. The run of a fork, of another
// branch, workflow or commit, or of a push is not looked at. The path GitHub
// gives may end in "@<ref>".
function ci_landing_train_run(array $runs, $repository, $workflow, $sha)
{
	$newest = null;

	foreach ($runs as $run) {
		if (!is_array($run) || !isset($run['id'], $run['event'], $run['head_sha'], $run['head_branch'], $run['path'], $run['head_repository']['full_name'])) {
			continue;
		}

		$path = explode('@', $run['path']);

		if (($run['event'] !== 'pull_request')
			|| ($run['head_sha'] !== $sha)
			|| (strpos($run['head_branch'], 'merge-train/') !== 0)
			|| (strcasecmp($run['head_repository']['full_name'], $repository) !== 0)
			|| ($path[0] !== '.github/workflows/' . $workflow)) {
			continue;
		}

		if (($newest === null) || ($run['id'] > $newest['id'])) {
			$newest = $run;
		}
	}

	return $newest;
}

// Whether a run has finished and passed.
function ci_landing_run_green($run)
{
	return is_array($run)
		&& isset($run['status'], $run['conclusion'])
		&& ($run['status'] === 'completed')
		&& ($run['conclusion'] === 'success');
}

// Whether a run did the work: exactly $count of its jobs have a name that
// begins with $job, and each passed with the step $step run, not skipped.
function ci_landing_jobs_did_step(array $jobs, $job, $count, $step)
{
	$found = 0;

	foreach ($jobs as $row) {
		if (!isset($row['name']) || (strpos($row['name'], $job) !== 0)) {
			continue;
		}

		if (!isset($row['conclusion']) || ($row['conclusion'] !== 'success')) {
			return false;
		}

		$did = false;

		foreach (isset($row['steps']) && is_array($row['steps']) ? $row['steps'] : array() as $part) {
			if (isset($part['name'], $part['conclusion']) && ($part['name'] === $step) && ($part['conclusion'] === 'success')) {
				$did = true;
			}
		}

		if (!$did) {
			return false;
		}

		$found++;
	}

	return ($count > 0) && ($found === $count);
}

// The whole answer as array(checked, reason). $fetch takes an API path and
// returns the decoded answer, or null when the query failed.
function ci_landing_checked(array $options, $repository, $fetch)
{
	$runs = $fetch('repos/' . $repository . '/actions/workflows/' . $options['workflow'] . '/runs?event=pull_request&per_page=100&head_sha=' . $options['sha']);

	if (!is_array($runs) || !isset($runs['workflow_runs']) || !is_array($runs['workflow_runs'])) {
		return array(false, 'the runs could not be read');
	}

	$run = ci_landing_train_run($runs['workflow_runs'], $repository, $options['workflow'], $options['sha']);

	if ($run === null) {
		return array(false, 'no merge train ran this workflow for the commit');
	}

	if (!ci_landing_run_green($run)) {
		return array(false, 'the merge train run ' . $run['id'] . ' is not finished and green');
	}

	$jobs = $fetch('repos/' . $repository . '/actions/runs/' . $run['id'] . '/jobs?filter=latest&per_page=100');

	if (!is_array($jobs) || !isset($jobs['jobs']) || !is_array($jobs['jobs'])) {
		return array(false, 'the jobs of run ' . $run['id'] . ' could not be read');
	}

	if (!ci_landing_jobs_did_step($jobs['jobs'], $options['job'], (int) $options['jobs'], $options['step'])) {
		return array(false, 'the merge train run ' . $run['id'] . ' did not run "' . $options['step'] . '" in every job');
	}

	return array(true, 'the merge train ' . $run['head_branch'] . ' passed it in run ' . $run['id']);
}

// The test runner loads this file for the functions above.
if (defined('PG_TEST_RUNNER')) {
	return;
}

$options = getopt('', array('workflow:', 'sha:', 'job:', 'jobs:', 'step:'));
$repository = (string) getenv('GITHUB_REPOSITORY');

foreach (array('workflow', 'sha', 'job', 'jobs', 'step') as $name) {
	if (!isset($options[$name]) || !is_string($options[$name]) || ($options[$name] === '') || ($repository === '')) {
		fwrite(STDERR, "Usage: GITHUB_REPOSITORY=<owner/name> php tools/ci_landing_checked.php --workflow= --sha= --job= --jobs= --step=\n");
		exit(1);
	}
}

list($checked, $reason) = ci_landing_checked($options, $repository, function ($path) {
	$output = array();
	exec('gh api ' . escapeshellarg($path), $output, $status);
	$data = ($status === 0) ? json_decode(implode("\n", $output), true) : null;

	return is_array($data) ? $data : null;
});

echo ($checked ? 'Already checked: ' : 'Not checked before: ') . $reason . ".\n";
exit($checked ? 0 : 1);
