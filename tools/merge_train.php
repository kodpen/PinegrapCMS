<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds and lands merge trains: the open PRs to development that are ready
 * are merged onto one merge-train/* branch, one --no-ff merge commit per PR
 * titled "<PR title> (#n)", tested once by CI and landed on development by
 * one fast-forward push.
 *
 * Usage:  php tools/merge_train.php --start [--stack]
 *             Refuses while an open merge-train/* PR exists (the lock);
 *             with --stack it starts on the tip of the newest open train
 *             instead. Creates merge-train/<yyyymmdd-hhmm> from
 *             origin/development and turns rerere on.
 *         php tools/merge_train.php --list
 *             The PRs that may ride a train (a branch of this repository, CI
 *             green on its head, and the ready label or no push for an
 *             hour), with their product lines, in train order: the docs-only
 *             PRs that land alone, the train, and the PRs left for a later
 *             train. A PR from a fork is never listed. Green reads the
 *             newest run of each check name. A last section names each
 *             ready-labelled PR left out, with the reason.
 *         php tools/merge_train.php --build [<n> ...] [--over-limit] [--no-push]
 *             On the current merge-train/* branch: fetches refs/pull/<n>/head
 *             of each PR (the --list train when none is named; a PR from a
 *             fork is left out even when named), merges it
 *             with --no-ff --no-commit, settles the mechanical conflicts
 *             (language files, the generated memory indexes and module
 *             list, .min.js bundles, .min.css stylesheets, the installer's
 *             index of the design templates), writes the
 *             PR's changelog.txt lines from the Changelog section of its
 *             body and commits.
 *             Refuses the whole call, before the first merge, when the train
 *             with the PRs it already carries would pass its limits
 *             (MERGE_TRAIN_TOTAL_LIMIT product lines, one PR over
 *             MERGE_TRAIN_SIZE_LIMIT) and names the PRs that still fit;
 *             --over-limit builds it all the same.
 *             A PR already in the branch is skipped, so after a stop the
 *             same command goes on. It stops, with the merge left open, on a
 *             conflict it cannot settle or a [SCHEME] item, which is worded
 *             by hand. After the last merge it runs tools/memory_index.php
 *             and commits what changed as "Regenerate the memory indexes",
 *             then tools/build_js.php, tools/build_css.php and
 *             tools/build_design_index.php as "Rebuild the bundles" (Node with npx needed): a PR carries no
 *             generated memory list and no bundle (tools/check_pr.php).
 *             Then measures the loads of an ordinary request on PHP 7.1
 *             against their memory ceilings (tools/train_memory.php) and
 *             stops before the push when one is over.
 *             Then pushes the branch and opens or retitles its draft PR,
 *             unless --no-push.
 *         php tools/merge_train.php --indexes
 *             The same regeneration and commits on the current branch, for a
 *             PR that lands alone: run after its merge commit and before
 *             the fast-forward push to development.
 *         php tools/merge_train.php --check
 *             Reads GitHub again and names each PR of the current train
 *             whose head has moved since it was merged in, whose ready label
 *             was taken off, that went back to draft or was closed, with the
 *             commands that build the train without it. Reads only.
 *         php tools/merge_train.php --land
 *             Pushes the current merge-train/* branch to development as a
 *             fast-forward, once it is pushed, origin/development is its
 *             ancestor, CI is green on its tip and --check names no PR.
 *         php tools/merge_train.php --wait [--since=KEY] [--interval=SECONDS]
 *                                          [--timeout=SECONDS]
 *             The merging session's waiter: reads GitHub every --interval
 *             seconds (120 by default, at least 30) as a tick would, and
 *             exits once a tick would act: an open train whose CI has
 *             finished, green or red, or that has had no check run for half
 *             an hour after its push, or with no open train the PRs that
 *             may ride one. It prints one JSON line (key, wake, state); the
 *             session acts and starts it again with --since=<key>, so a
 *             state it chose to leave as it is does not wake it again. A
 *             failed gh call is waited out. --timeout defaults to 3300, so
 *             an idle session is restarted while its prompt cache is warm.
 * Exit:   0 on success, or --wait found work; 1 when a check refused or a
 *         step stopped; 3 when --wait timed out with nothing to act on.
 *
 * GitHub is read and written through `gh api` (REST): gh pr, gh issue,
 * GraphQL and the search API are blocked in cloud sessions. The tool pushes
 * only its own merge-train/* branch and, in --land, development.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit('Forbidden');
}

define('MERGE_TRAIN_REPO', 'repos/kodpen/pinegrapcms');
define('MERGE_TRAIN_IDENTITY_NAME', 'Erdal Güral');
define('MERGE_TRAIN_IDENTITY_EMAIL', 'erdaltyy@gmail.com');
define('MERGE_TRAIN_SIZE_LIMIT', 1000);
define('MERGE_TRAIN_MAX_PRS', 35);
define('MERGE_TRAIN_TOTAL_LIMIT', 3000);
define('MERGE_TRAIN_QUIET_SECONDS', 3600);
define('MERGE_TRAIN_FIX_LINE', '[FIX] Miscellaneous bug fixes and new features.');
define('MERGE_TRAIN_SECURITY_LINE', '[SECURITY] Implemented various security fixes.');
define('MERGE_TRAIN_MODULE_LIST', 'docs/memory/core/fn-modules.md');
define('MERGE_TRAIN_DECISION_LIST', 'docs/memory/workflow/DECISIONS.md');
define('MERGE_TRAIN_INDEX_COMMIT', 'Regenerate the memory indexes');
define('MERGE_TRAIN_BUNDLE_COMMIT', 'Rebuild the bundles');
define('MERGE_TRAIN_WAIT_INTERVAL', 120);
define('MERGE_TRAIN_WAIT_MIN_INTERVAL', 30);
define('MERGE_TRAIN_WAIT_TIMEOUT', 3300);
define('MERGE_TRAIN_WAIT_STUCK_SECONDS', 1800);

// The product lines of a change, path => changed lines: lines in files under
// pinegrap/, minified bundles and the language files under includes/local/
// not counted. The same rule as check_pr_product_lines() in
// tools/check_pr.php, which the tests hold this to.
function merge_train_product_lines(array $files)
{
	$lines = 0;

	foreach ($files as $path => $changed) {
		$path = (string) $path;

		if ((strpos($path, 'pinegrap/') !== 0) || (strpos($path, 'pinegrap/includes/local/') === 0) || (substr($path, -7) === '.min.js')) {
			continue;
		}

		$lines += (int) $changed;
	}

	return $lines;
}

// Whether a PR changes only docs/, CLAUDE.md or .github/ and so lands alone
// as soon as it is green.
function merge_train_docs_only(array $paths)
{
	if (!$paths) {
		return false;
	}

	foreach ($paths as $path) {
		$path = (string) $path;

		if (($path !== 'CLAUDE.md') && (strpos($path, 'docs/') !== 0) && (strpos($path, '.github/') !== 0)) {
			return false;
		}
	}

	return true;
}

// Two CI jobs that only wrote a line to the agent channel. The workflows have
// them no more, but a head checked before still carries their runs; they gate
// nothing, and a queued one stays unfinished for as long as GitHub leaves it
// waiting.
function merge_train_report_jobs()
{
	return array(
		'report to the agent channel',
		'report the hand-over to the agent channel',
	);
}

// The check runs that decide whether a commit is green: the newest run (the
// highest id) of each check name but the agent channel's report jobs. A run
// that was only skipped counts when every run of its name was: a draft marked
// ready at once starts its skipped run and the real one together, and the
// skipped one may get the higher id. An
// older run of the same name decides nothing: screen-check.yml runs again
// when a PR body is edited and every run stays on the same head, so a
// failure on the first body would keep a corrected PR out for good. Of two
// runs with the same id, or with none, the later one in the list counts. A
// run without a name always counts. Empty when every run was skipped.
function merge_train_gating_runs(array $runs)
{
	$gating = array();
	$newest = array();

	foreach ($runs as $run) {
		if (!isset($run['name'])) {
			$gating[] = $run;
			continue;
		}

		if (in_array($run['name'], merge_train_report_jobs(), true)) {
			continue;
		}

		$name = (string) $run['name'];
		// Compared in this order: did more than skip, then the id.
		$rank = array(
			(isset($run['conclusion']) && ($run['conclusion'] === 'skipped')) ? 0 : 1,
			isset($run['id']) ? (int) $run['id'] : 0,
		);

		if (isset($newest[$name]) && ($newest[$name][0] > $rank)) {
			continue;
		}

		if (!isset($newest[$name])) {
			// Keeps the first run of a name at its place in the list.
			$gating[] = $name;
		}

		$newest[$name] = array($rank, $run);
	}

	foreach ($gating as $key => $run) {
		if (is_string($run)) {
			$gating[$key] = $newest[$run][1];
		}
	}

	// Only skipped runs: the others of a fresh push do not exist yet, so the
	// commit has no check so far.
	foreach ($gating as $run) {
		if (!isset($run['conclusion']) || ($run['conclusion'] !== 'skipped')) {
			return $gating;
		}
	}

	return array();
}

// The checks a head to development must have, by the beginning of the job's
// name in php-checks.yml and install-check.yml: true for one that really runs
// on every head, false for one a pull request may skip and a train may not.
function merge_train_required_checks()
{
	return array(
		'lint, consistency checks, unit tests and JS syntax' => true,
		'syntax with bundled libraries and unit tests' => true,
		'branch guards' => true,
		'files the install check depends on' => true,
		'install and upgrade on ' => false,
	);
}

// The runs of a commit and, for each check it must have and has not, an
// unfinished one marked "missing": GitHub creates the runs of a push one
// workflow after the other, and a quick one can pass before another exists.
// A commit without any check stays without one.
function merge_train_with_missing(array $runs, $train)
{
	$gating = merge_train_gating_runs($runs);

	foreach ($gating ? merge_train_required_checks() : array() as $name => $must_run) {
		foreach ($gating as $run) {
			$skipped = isset($run['conclusion']) && ($run['conclusion'] === 'skipped');

			if (isset($run['name']) && (strpos($run['name'], $name) === 0) && (!$skipped || (!$must_run && !$train))) {
				continue 2;
			}
		}

		$runs[] = array('name' => $name, 'status' => 'queued', 'conclusion' => null, 'missing' => true);
	}

	return $runs;
}

// Whether something that exists is still to finish; a missing check is not.
function merge_train_checks_unfinished(array $runs)
{
	foreach (merge_train_gating_runs($runs) as $run) {
		if (empty($run['missing']) && (!isset($run['status']) || ($run['status'] !== 'completed'))) {
			return true;
		}
	}

	return false;
}

// Why a commit's checks keep it out of a train, in a few words, or '' when
// they are green: the gating checks that finished without passing, the ones
// still running, then the ones GitHub has not created.
function merge_train_checks_reason(array $runs)
{
	if (merge_train_checks_green($runs)) {
		return '';
	}

	$runs = merge_train_gating_runs($runs);

	if (!$runs) {
		return 'no checks yet';
	}

	$failed = array();
	$running = array();
	$missing = array();

	foreach ($runs as $run) {
		$name = isset($run['name']) ? (string) $run['name'] : 'unnamed check';

		if (!empty($run['missing'])) {
			$missing[] = $name;
		} elseif (!isset($run['status']) || ($run['status'] !== 'completed')) {
			$running[] = $name;
		} elseif (!in_array(isset($run['conclusion']) ? $run['conclusion'] : '', array('success', 'neutral', 'skipped'), true)) {
			$failed[] = $name . ' ' . (isset($run['conclusion']) ? (string) $run['conclusion'] : 'no conclusion');
		}
	}

	$parts = array();

	if ($failed) {
		$parts[] = 'check not green: ' . implode(', ', $failed);
	}

	if ($running) {
		$parts[] = 'checks running: ' . implode(', ', $running);
	}

	if ($missing) {
		$parts[] = 'checks missing: ' . implode(', ', $missing);
	}

	return implode('; ', $parts);
}

// The last section of --list: each ready-labelled PR no train takes, array(
// 'number', 'reason', 'title'), in number order, so a PR passed over for
// hours shows on the merging session's next look.
function merge_train_left_out_lines(array $left)
{
	usort($left, function ($a, $b) {
		return $a['number'] - $b['number'];
	});

	$lines = array('Ready but left out:');

	foreach ($left as $pr) {
		$lines[] = sprintf('  #%d  %s  %s', $pr['number'], $pr['reason'], $pr['title']);
	}

	if (!$left) {
		$lines[] = '  none';
	}

	return $lines;
}

// Whether the check runs of a commit, as the check-runs endpoint lists them,
// all finished without a failure, the agent channel's report jobs left out
// whatever their state; no run at all, or only report jobs, is not green.
function merge_train_checks_green(array $runs)
{
	$runs = merge_train_gating_runs($runs);

	if (!$runs) {
		return false;
	}

	foreach ($runs as $run) {
		if (!isset($run['status']) || ($run['status'] !== 'completed')) {
			return false;
		}

		if (!in_array(isset($run['conclusion']) ? $run['conclusion'] : '', array('success', 'neutral', 'skipped'), true)) {
			return false;
		}
	}

	return true;
}

// The CI state of a commit as a tick of the merging session reads it:
// 'green' as merge_train_checks_green() says, 'red' when every gating run has
// finished and one did not pass, 'running' while one is unfinished or
// missing or none has started yet.
function merge_train_checks_state(array $runs)
{
	if (merge_train_checks_green($runs)) {
		return 'green';
	}

	$runs = merge_train_gating_runs($runs);

	if (merge_train_checks_unfinished($runs)) {
		return 'running';
	}

	foreach ($runs as $run) {
		if (empty($run['missing']) && !in_array(isset($run['conclusion']) ? $run['conclusion'] : '', array('success', 'neutral', 'skipped'), true)) {
			return 'red';
		}
	}

	return 'running';
}

// A train's state for the waiter: its CI state, or 'stuck' when half an hour
// after its head commit was written no gating run has started, or one it must
// have is missing and nothing else is still to finish: a train whose CI never
// began, or began in part, and that a tick would never see finish.
function merge_train_train_state(array $runs, $committed_at, $now)
{
	$state = merge_train_checks_state($runs);

	if (($state === 'running') && !merge_train_checks_unfinished($runs) && ($committed_at > 0) && (($now - $committed_at) >= MERGE_TRAIN_WAIT_STUCK_SECONDS)) {
		return 'stuck';
	}

	return $state;
}

// Whether a green PR may ride a train: it carries the ready label, or its
// head was last pushed an hour ago or more.
function merge_train_eligible(array $labels, $green, $pushed_at, $now)
{
	if (!$green) {
		return false;
	}

	return in_array('ready', $labels, true) || (($now - $pushed_at) >= MERGE_TRAIN_QUIET_SECONDS);
}

// The issue a PR asks the owner's approval in: the N of an "Approval: #N"
// line of its body (architect-asking.md), or 0.
function merge_train_approval_issue($body)
{
	return preg_match('/^\s*Approval:\s*#(\d+)\b/mi', (string) $body, $match) ? (int) $match[1] : 0;
}

// Whether the owner approved, from the approval issue's comment bodies: a
// decision comment (a line opening with "Karar" or "Decision") that says
// Onaylıyorum / Onaylandı / Approved and asks for no change.
function merge_train_approval_given(array $comments)
{
	foreach ($comments as $body) {
		$body = (string) $body;

		if (preg_match('/^\W*(?:Karar|Decision)\b/mu', $body)
			&& preg_match('/Onayl(?:\x{0131}yorum|and\x{0131})|\bApproved\b/iu', $body)
			&& !preg_match('/De\x{011F}i\x{015F}iklik istiyorum|\bChanges requested\b/iu', $body)) {
			return true;
		}
	}

	return false;
}

// Whether a PR asks the owner's approval on the PR itself: an
// "Approval: channel" line of its body (architect-asking.md).
function merge_train_approval_channel($body)
{
	return (bool) preg_match('/^\s*Approval:\s*channel\b/mi', (string) $body);
}

// Whether the owner approved, from a PR's comments as the issue comments
// endpoint returns them: only a comment of an account with write access to
// the repository counts, so nobody from outside can approve a PR.
function merge_train_approval_given_on_pr(array $comments)
{
	$bodies = array();

	foreach ($comments as $comment) {
		$association = isset($comment['author_association']) ? $comment['author_association'] : '';

		if (in_array($association, array('OWNER', 'MEMBER', 'COLLABORATOR'), true)) {
			$bodies[] = isset($comment['body']) ? $comment['body'] : '';
		}
	}

	return merge_train_approval_given($bodies);
}

// Where a PR still waits on the owner's approval: "#N" for an open approval
// issue without the decision, "this PR" for an "Approval: channel" PR without
// the decision comment, or '' when it does not wait.
function merge_train_approval_waiting($pr)
{
	$body = isset($pr['body']) ? $pr['body'] : '';

	if (merge_train_approval_channel($body)) {
		$comments = merge_train_gh_all('issues/' . (int) $pr['number'] . '/comments');

		return merge_train_approval_given_on_pr($comments) ? '' : 'this PR';
	}

	$issue = merge_train_approval_issue($body);

	if ($issue <= 0) {
		return '';
	}

	$row = merge_train_gh('GET', 'issues/' . $issue);

	if (!isset($row['state']) || ($row['state'] !== 'open')) {
		return '';
	}

	$comments = array();

	foreach (merge_train_gh_all('issues/' . $issue . '/comments') as $comment) {
		$comments[] = isset($comment['body']) ? $comment['body'] : '';
	}

	return merge_train_approval_given($comments) ? '' : '#' . $issue;
}

// Whether a PR's branch lives in this repository, as the pulls endpoint
// describes the PR. Checks and labels say nothing about who wrote a change,
// so a PR from a fork, or from a deleted fork (no head repository), never
// rides a train or counts as one: work from outside the repository reaches
// development only after the owner has reviewed it.
function merge_train_same_repo(array $pr)
{
	$head = isset($pr['head']['repo']['id']) ? (int) $pr['head']['repo']['id'] : 0;
	$base = isset($pr['base']['repo']['id']) ? (int) $pr['base']['repo']['id'] : 0;

	return ($head > 0) && ($head === $base);
}

// The PR numbers a train PR's title names ("Merge train <time>: #a #b").
function merge_train_numbers_in_title($title)
{
	preg_match_all('/#(\d+)/', (string) $title, $matches);

	return array_map('intval', $matches[1]);
}

function merge_train_branch_name($time)
{
	return 'merge-train/' . gmdate('Ymd-Hi', $time);
}

// The time a green PR became eligible, from the check runs of its head: a
// ready PR from its last finished run, a quiet one an hour after its first
// run started. The ready label's own time is not read, so a label put on
// later counts from the green checks.
function merge_train_eligible_since(array $runs, $ready)
{
	$started = null;
	$completed = null;

	foreach ($runs as $run) {
		if (!empty($run['started_at'])) {
			$time = strtotime($run['started_at']);
			$started = ($started === null) ? $time : min($started, $time);
		}

		if (!empty($run['completed_at'])) {
			$time = strtotime($run['completed_at']);
			$completed = ($completed === null) ? $time : max($completed, $time);
		}
	}

	$quiet = ($started === null) ? null : $started + MERGE_TRAIN_QUIET_SECONDS;

	if ($ready) {
		return ($completed === null) ? $quiet : $completed;
	}

	return $quiet;
}

// The train order of eligible PRs, each array('number', 'product_lines',
// 'docs_only', optional 'eligible_since'): 'alone' the docs-only PRs,
// 'train' the next train, 'later' the rest. A train carries at most one PR
// over the size limit, the longest-waiting of them (equal waits smaller
// first), at its head; the PRs within the limit fill it longest-waiting
// first (equal waits smaller first) up to MERGE_TRAIN_MAX_PRS and, together
// with it, within MERGE_TRAIN_TOTAL_LIMIT product lines. One that does not
// fit waits at the head of the next train while a smaller one behind it
// rides. An oversized PR above MERGE_TRAIN_TOTAL_LIMIT itself rides alone.
// A train of its own for every oversized PR cost a full CI round each and
// let the queue grow faster than it landed.
function merge_train_order(array $prs)
{
	$alone = array();
	$small = array();
	$large = array();

	foreach ($prs as $pr) {
		if ($pr['docs_only']) {
			$alone[] = $pr;
		} elseif ($pr['product_lines'] > MERGE_TRAIN_SIZE_LIMIT) {
			$large[] = $pr;
		} else {
			$small[] = $pr;
		}
	}

	$by_size = function ($a, $b) {
		if ($a['product_lines'] !== $b['product_lines']) {
			return ($a['product_lines'] < $b['product_lines']) ? -1 : 1;
		}

		return ($a['number'] < $b['number']) ? -1 : (($a['number'] > $b['number']) ? 1 : 0);
	};
	$numbers = function (array $list) {
		$out = array();

		foreach ($list as $pr) {
			$out[] = (int) $pr['number'];
		}

		return $out;
	};

	// Longest-waiting first: by size alone, small PRs that keep arriving
	// would starve the larger ones. Equal waits fall back to the size order
	// (usort() is not stable before PHP 8); an unknown wait goes after the
	// known ones.
	$by_wait = function ($a, $b) use ($by_size) {
		$a_since = isset($a['eligible_since']) ? $a['eligible_since'] : null;
		$b_since = isset($b['eligible_since']) ? $b['eligible_since'] : null;

		if ($a_since !== $b_since) {
			if ($a_since === null) {
				return 1;
			}

			if ($b_since === null) {
				return -1;
			}

			return ($a_since < $b_since) ? -1 : 1;
		}

		return $by_size($a, $b);
	};

	usort($alone, $by_size);
	usort($small, $by_wait);
	usort($large, $by_wait);

	$train = array();
	$later = array();
	$lines = 0;

	if ($large) {
		$lead = array_shift($large);
		$train[] = $lead;
		$lines = $lead['product_lines'];
	}

	foreach ($small as $pr) {
		if (($lines <= MERGE_TRAIN_TOTAL_LIMIT) && (count($train) < MERGE_TRAIN_MAX_PRS) && (($lines + $pr['product_lines']) <= MERGE_TRAIN_TOTAL_LIMIT)) {
			$train[] = $pr;
			$lines += $pr['product_lines'];
		} else {
			$later[] = $pr;
		}
	}

	$later = array_merge($later, $large);

	return array('alone' => $numbers($alone), 'train' => $numbers($train), 'later' => $numbers($later));
}

// Whether --build may add PRs to a train that carries others: the limits of
// merge_train_order() for PRs that are named instead of chosen. Each PR is
// array('number', 'product_lines', 'docs_only'); $named holds only those that
// would really be merged. Taken in the given order, a PR fits when the train
// with it stays within MERGE_TRAIN_TOTAL_LIMIT product lines, or it is the
// only one that is not docs-only, and when it is not a second one over
// MERGE_TRAIN_SIZE_LIMIT. A docs-only PR always fits. Returns 'allowed' (all
// fit, or $over_limit), the lines 'carried' and in 'total', by how many
// lines the total limit is passed ('over', 0 when it is kept), the numbers
// of all 'oversized' PRs and of the named ones that 'fits' lists.
function merge_train_build_limits(array $carried, array $named, $over_limit)
{
	$again = array();

	foreach ($named as $pr) {
		$again[$pr['number']] = true;
	}

	// The lines, PRs and oversized PRs with every named PR in, and with only
	// those that fit.
	$all = array('lines' => 0, 'prs' => 0, 'oversized' => array());
	$add = function (array $train, array $pr) {
		$train['lines'] += $pr['product_lines'];
		$train['prs'] += $pr['docs_only'] ? 0 : 1;

		if ($pr['product_lines'] > MERGE_TRAIN_SIZE_LIMIT) {
			$train['oversized'][] = $pr['number'];
		}

		return $train;
	};

	foreach ($carried as $pr) {
		// A carried PR that was pushed again and is named again counts once.
		if (!isset($again[$pr['number']])) {
			$all = $add($all, $pr);
		}
	}

	$carried_lines = $all['lines'];
	$fitting = $all;
	$fits = array();

	foreach ($named as $pr) {
		$all = $add($all, $pr);
		$with = $add($fitting, $pr);
		$total_kept = ($with['lines'] <= MERGE_TRAIN_TOTAL_LIMIT) || ($with['prs'] === 1);
		$size_kept = ($pr['product_lines'] <= MERGE_TRAIN_SIZE_LIMIT) || (count($with['oversized']) === 1);

		if ($pr['docs_only'] || ($total_kept && $size_kept)) {
			$fitting = $with;
			$fits[] = $pr['number'];
		}
	}

	return array(
		'allowed' => $over_limit || (count($fits) === count($named)),
		'carried' => $carried_lines,
		'total' => $all['lines'],
		'over' => ($all['prs'] > 1) ? max(0, $all['lines'] - MERGE_TRAIN_TOTAL_LIMIT) : 0,
		'oversized' => $all['oversized'],
		'fits' => $fits,
	);
}

// A --build command ready to paste, with the options of the call that say
// how to build.
function merge_train_build_command(array $numbers, array $options)
{
	return 'php tools/merge_train.php --build ' . implode(' ', array_merge($numbers, array_values(array_intersect(array('--over-limit', '--no-push'), $options))));
}

// What --build prints when merge_train_build_limits() refuses the call.
function merge_train_build_limits_lines(array $carried, array $named, array $limits, array $options)
{
	$in_train = array();
	$numbers = array();

	foreach ($carried as $pr) {
		$in_train[] = '#' . $pr['number'] . ' ' . $pr['product_lines'];
	}

	$lines = array(
		'The train would pass its limits; nothing was merged.',
		'  In the train: ' . $limits['carried'] . ' product lines' . ($in_train ? ' (' . implode(', ', $in_train) . ')' : ''),
	);

	foreach ($named as $pr) {
		$numbers[] = $pr['number'];
		$lines[] = '  #' . $pr['number'] . ' adds ' . $pr['product_lines'];
	}

	if ($limits['over'] > 0) {
		$lines[] = '  Total limit passed: ' . $limits['total'] . ' product lines, ' . $limits['over'] . ' over the ' . MERGE_TRAIN_TOTAL_LIMIT . ' a train holds.';
	}

	if (count($limits['oversized']) > 1) {
		$lines[] = '  Size limit passed: ' . count($limits['oversized']) . ' PRs over ' . MERGE_TRAIN_SIZE_LIMIT . ' product lines (#' . implode(', #', $limits['oversized']) . '), a train holds one.';
	}

	$lines[] = $limits['fits'] ? 'Still fits, in this order: ' . merge_train_build_command($limits['fits'], $options) : 'None of the named PRs still fits.';
	$lines[] = 'All of them all the same: ' . merge_train_build_command($numbers, array_merge($options, array('--over-limit')));

	return $lines;
}

// The text under the "Changelog" heading of a PR body, up to the next
// heading, trimmed; '' when the body has none.
function merge_train_changelog_section($body)
{
	$lines = explode("\n", str_replace("\r\n", "\n", (string) $body));
	$section = null;

	foreach ($lines as $line) {
		if (preg_match('/^#{1,6}\s/', $line)) {
			if ($section !== null) {
				break;
			}

			if (preg_match('/^#{2,6}\s*Changelog\s*$/i', rtrim($line))) {
				$section = array();
			}

			continue;
		}

		if ($section !== null) {
			$section[] = $line;
		}
	}

	return ($section === null) ? '' : trim(implode("\n", $section));
}

// What a Changelog section asks of changelog.txt: 'new' the [NEW] Added …
// lines, 'fix' and 'security' whether it names the [FIX] or [SECURITY]
// line, 'scheme' the item it names for the [SCHEME] line ('' for none).
// "none" and a mention of another PR's [NEW] line add no line.
function merge_train_changelog_entry($section)
{
	$section = (string) $section;
	$entry = array('new' => array(), 'fix' => false, 'security' => false, 'scheme' => '');

	$entry['fix'] = (stripos($section, '[FIX]') !== false);
	$entry['security'] = (stripos($section, '[SECURITY]') !== false);

	if (preg_match('/^none\b/i', $section)) {
		return $entry;
	}

	if (preg_match_all('/\[NEW\][ \t]+(Added\b[^`\r\n]*)/', $section, $matches)) {
		foreach ($matches[1] as $text) {
			$line = '[NEW] ' . rtrim($text);

			if (!in_array($line, $entry['new'], true)) {
				$entry['new'][] = $line;
			}
		}
	}

	if (preg_match('/\[SCHEME\]`?(?:[ \t]+(?:line|item)\b)?[ \t]*[,:]?[ \t]*([^\r\n]*)/i', $section, $match) && preg_match('/[A-Za-z0-9]/', $match[1])) {
		$entry['scheme'] = trim($match[1]);
	}

	return $entry;
}

// changelog.txt with an entry's [NEW], [FIX] and [SECURITY] lines written
// into the open version (the first one, newest on top): [NEW] lines after
// the version's own, then [FIX], [SECURITY], [SCHEME]; a line already there
// is not added again. false when the file names no version. The [SCHEME]
// item is not written: it widens the version's one sentence by hand.
function merge_train_changelog_apply($contents, array $entry)
{
	$contents = (string) $contents;
	$eol = (strpos($contents, "\r\n") !== false) ? "\r\n" : "\n";
	$lines = explode("\n", str_replace("\r\n", "\n", $contents));
	$version = null;

	for ($i = 0; $i < count($lines) - 1; $i++) {
		if (preg_match('/^={10,}\s*$/', $lines[$i]) && preg_match('/^\d{4}\.\d{1,2}\.\d+/', $lines[$i + 1])) {
			$version = $i + 1;
			break;
		}
	}

	if ($version === null) {
		return false;
	}

	$end = $version + 1;

	while (($end < count($lines)) && !preg_match('/^={10,}\s*$/', $lines[$end]) && ($lines[$end] !== '')) {
		$end++;
	}

	$tags = array('[NEW]' => array(), '[FIX]' => array(), '[SECURITY]' => array(), '[SCHEME]' => array());
	$other = array();

	foreach (array_slice($lines, $version + 1, $end - $version - 1) as $line) {
		$tag = preg_match('/^(\[[A-Z]+\])/', $line, $match) ? $match[1] : '';

		if (isset($tags[$tag])) {
			$tags[$tag][] = $line;
		} else {
			$other[] = $line;
		}
	}

	$changed = false;

	foreach ($entry['new'] as $line) {
		if (!in_array($line, $tags['[NEW]'], true)) {
			$tags['[NEW]'][] = $line;
			$changed = true;
		}
	}

	if (!empty($entry['fix']) && !$tags['[FIX]']) {
		$tags['[FIX]'][] = MERGE_TRAIN_FIX_LINE;
		$changed = true;
	}

	if (!empty($entry['security']) && !$tags['[SECURITY]']) {
		$tags['[SECURITY]'][] = MERGE_TRAIN_SECURITY_LINE;
		$changed = true;
	}

	if (!$changed) {
		return $contents;
	}

	$body = array_merge($tags['[NEW]'], $tags['[FIX]'], $tags['[SECURITY]'], $tags['[SCHEME]'], $other);
	array_splice($lines, $version + 1, $end - $version - 1, $body);

	return implode($eol, $lines);
}

// One argument quoted for a Windows command line that starts a program
// without cmd.exe, as the program's C runtime splits the line back into
// arguments: in double quotes, with a double quote escaped by a backslash and
// the backslashes before it, or before the closing quote, doubled. % and !
// stay as they are: escapeshellarg() turns them and " into spaces for cmd.exe.
// The same rule as check_pr_windows_arg() in tools/check_pr.php, which the
// tests hold this to.
function merge_train_windows_arg($arg)
{
	return '"' . preg_replace_callback('/(\\\\*)("|\z)/', function ($match) {
		return $match[1] . $match[1] . (($match[2] === '"') ? '\\"' : '');
	}, (string) $arg) . '"';
}

// What a tick of the merging session would act on, as one line: each open
// train whose CI has finished or never started ("train #n <sha>
// green|red|stuck"), or, with no train
// open, each PR that may ride one ("build #n <sha>"), in number order and
// joined by "; ". '' when a tick would end quietly: every open train still
// running, or nothing to build. A train is array('number', 'sha', 'state'),
// a PR array('number', 'sha'); while a train is open the PRs do not count,
// as a tick builds no train then.
function merge_train_wait_state(array $trains, array $eligible)
{
	$parts = array();

	if ($trains) {
		foreach ($trains as $train) {
			if ($train['state'] !== 'running') {
				$parts[(int) $train['number']] = 'train #' . (int) $train['number'] . ' ' . $train['sha'] . ' ' . $train['state'];
			}
		}
	} else {
		foreach ($eligible as $pr) {
			$parts[(int) $pr['number']] = 'build #' . (int) $pr['number'] . ' ' . $pr['sha'];
		}
	}

	ksort($parts);

	return implode('; ', $parts);
}

// The key --wait prints for a state line and takes back as --since: the
// first 12 hex digits of its SHA-1, '' for the quiet state.
function merge_train_wait_key($state)
{
	return ($state === '') ? '' : substr(sha1($state), 0, 12);
}

// Whether --wait ends on a key: there is something to act on, and it is not
// the state the session woke on last time and chose to leave as it was.
function merge_train_wait_wakes($key, $since)
{
	return ($key !== '') && ($key !== $since);
}

// The PRs a train took from `git log --first-parent --format="%P|%s"`, by
// number: the head each was merged with, or '' for one taken as a squash,
// whose commit does not name it.
function merge_train_taken_heads($log)
{
	$taken = array();

	foreach (explode("\n", str_replace("\r", '', $log)) as $line) {
		if (preg_match('/^([0-9a-f ]*)\|.*\(#(\d+)\)$/', $line, $match)) {
			$parents = explode(' ', $match[1]);
			$taken[(int) $match[2]] = isset($parents[1]) ? $parents[1] : '';
		}
	}

	return $taken;
}

// What changed on a PR since the train took it with $head, or ''. $pr is null
// when it is no longer among the open PRs; $unlabelled says that its ready
// label was taken off (a PR may also ride without one, after a quiet hour).
function merge_train_changed_since($head, $pr, $unlabelled)
{
	if ($pr === null) {
		return 'is no longer open';
	}

	$changes = array();

	if (($head !== '') && ($pr['head']['sha'] !== $head)) {
		$changes[] = 'its head moved from ' . substr($head, 0, 10) . ' to ' . substr($pr['head']['sha'], 0, 10);
	}

	if (!empty($pr['draft'])) {
		$changes[] = 'it went back to draft';
	}

	if ($unlabelled) {
		$changes[] = 'its ready label was taken off';
	}

	return implode(', ', $changes);
}

// Whether the last word on the ready label in a PR's issue events is that it
// was taken off.
function merge_train_label_taken_off(array $events)
{
	$off = false;

	foreach ($events as $event) {
		if (isset($event['event'], $event['label']['name']) && ($event['label']['name'] === 'ready') && in_array($event['event'], array('labeled', 'unlabeled'), true)) {
			$off = ($event['event'] === 'unlabeled');
		}
	}

	return $off;
}

// The --wait settings from its arguments: 'since' a key --wait printed (12
// hex digits) or '', 'interval' and 'timeout' in seconds, the interval at
// least MERGE_TRAIN_WAIT_MIN_INTERVAL so the polling stays well inside
// GitHub's hourly request budget, 'error' '' or what is wrong.
function merge_train_wait_settings(array $arguments)
{
	$settings = array('since' => '', 'interval' => MERGE_TRAIN_WAIT_INTERVAL, 'timeout' => MERGE_TRAIN_WAIT_TIMEOUT, 'error' => '');

	foreach ($arguments as $argument) {
		if (!preg_match('/^--(since|interval|timeout)=(.*)$/', (string) $argument, $match)) {
			$settings['error'] = "Unknown argument: $argument";

			return $settings;
		}

		if ($match[1] === 'since') {
			if (($match[2] !== '') && !preg_match('/^[0-9a-f]{12}$/', $match[2])) {
				$settings['error'] = '--since takes the key --wait printed (12 hex digits).';

				return $settings;
			}

			$settings['since'] = $match[2];
		} elseif (!ctype_digit($match[2]) || ((int) $match[2] < 1)) {
			$settings['error'] = '--' . $match[1] . ' takes a number of seconds.';

			return $settings;
		} else {
			$settings[$match[1]] = (int) $match[2];
		}
	}

	$settings['interval'] = max(MERGE_TRAIN_WAIT_MIN_INTERVAL, $settings['interval']);

	return $settings;
}

// The test runner loads this file for the functions above.
if (defined('PG_TEST_RUNNER') || (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__)) {
	return;
}

$repository = dirname(__DIR__);
chdir($repository);

// Runs a command (a list of arguments, without a shell) and returns its exit
// code; stdout goes to $out, stderr to ours. On Windows the command starts
// without cmd.exe (bypass_shell), so its arguments are quoted for the
// program itself: escapeshellarg() would turn the % of git's --format=%s and
// the double quotes of a commit message into spaces. The argument list form
// of proc_open() that would do this needs PHP 7.4.
function merge_train_run(array $args, &$out = null)
{
	$quote = (DIRECTORY_SEPARATOR === '\\') ? 'merge_train_windows_arg' : 'escapeshellarg';
	$command = implode(' ', array_map($quote, $args));
	$process = proc_open($command, array(1 => array('pipe', 'w'), 2 => STDERR), $pipes, null, null, array('bypass_shell' => true));

	if (!is_resource($process)) {
		$out = '';

		return -1;
	}

	$out = (string) stream_get_contents($pipes[1]);
	fclose($pipes[1]);

	return proc_close($process);
}

// git's stdout trimmed, or false when it fails.
function merge_train_git(array $args)
{
	return (merge_train_run(array_merge(array('git'), $args), $out) === 0) ? trim($out) : false;
}

// Runs git with its output shown; true when it succeeds.
function merge_train_git_shown(array $args)
{
	$code = merge_train_run(array_merge(array('git'), $args), $out);
	fwrite(STDOUT, $out);

	return $code === 0;
}

// A REST call through `gh api`, decoded; exits when it fails.
function merge_train_gh($method, $path, array $fields = array())
{
	$args = array('gh', 'api', '-X', $method, ($path === '') ? MERGE_TRAIN_REPO : MERGE_TRAIN_REPO . '/' . $path);

	foreach ($fields as $name => $value) {
		$args[] = is_bool($value) ? '-F' : '-f';
		$args[] = $name . '=' . (is_bool($value) ? ($value ? 'true' : 'false') : $value);
	}

	if (merge_train_run($args, $out) !== 0) {
		if (merge_train_gh_soft()) {
			throw new RuntimeException("gh api $method $path failed");
		}

		merge_train_fail("gh api $method $path failed");
	}

	$data = json_decode($out, true);

	return is_array($data) ? $data : array();
}

// Whether a failed gh call throws instead of exiting: --wait waits out a
// network error or GitHub's rate limit instead of waking the session for it.
// With $soft the setting is changed first.
function merge_train_gh_soft($soft = null)
{
	static $on = false;

	if ($soft !== null) {
		$on = (bool) $soft;
	}

	return $on;
}

// Every page of a list endpoint.
function merge_train_gh_all($path)
{
	$items = array();
	$separator = (strpos($path, '?') === false) ? '?' : '&';

	for ($page = 1; $page <= 30; $page++) {
		$batch = merge_train_gh('GET', $path . $separator . 'per_page=100&page=' . $page);
		$items = array_merge($items, $batch);

		if (count($batch) < 100) {
			break;
		}
	}

	return $items;
}

function merge_train_fail($message)
{
	fwrite(STDERR, $message . "\n");
	exit(1);
}

// Every commit of a train is written as Erdal Güral (CLAUDE.md, Fixed rules 2).
function merge_train_require_identity()
{
	$name = merge_train_git(array('config', 'user.name'));
	$email = merge_train_git(array('config', 'user.email'));

	if (($name !== MERGE_TRAIN_IDENTITY_NAME) || ($email !== MERGE_TRAIN_IDENTITY_EMAIL)) {
		merge_train_fail('git user.name/user.email must be ' . MERGE_TRAIN_IDENTITY_NAME . ' <' . MERGE_TRAIN_IDENTITY_EMAIL . '>');
	}
}

// The current branch, which must be a merge train with a clean tree and no
// merge in progress.
function merge_train_require_train_branch()
{
	$branch = merge_train_git(array('symbolic-ref', '--short', 'HEAD'));

	if (($branch === false) || (strpos($branch, 'merge-train/') !== 0)) {
		merge_train_fail('Check out a merge-train/* branch first (php tools/merge_train.php --start).');
	}

	if (merge_train_git(array('rev-parse', '-q', '--verify', 'MERGE_HEAD')) !== false) {
		merge_train_fail('A merge is in progress: settle it and commit, or git merge --abort, then run the command again.');
	}

	if (merge_train_git(array('status', '--porcelain', '--untracked-files=no')) !== '') {
		merge_train_fail('The working tree has changes; commit or stash them first.');
	}

	return $branch;
}

// The open PRs to development whose head is a merge-train/* branch of this
// repository.
function merge_train_open_trains(array $open)
{
	$trains = array();

	foreach ($open as $pr) {
		if ((strpos($pr['head']['ref'], 'merge-train/') === 0) && merge_train_same_repo($pr)) {
			$trains[] = $pr;
		}
	}

	return $trains;
}

// The green PRs left out for an approval not given yet, as
// merge_train_candidates() met them: with $add one more, without the list.
function merge_train_waiting_approval($add = null)
{
	static $waiting = array();

	if ($add !== null) {
		$waiting[] = $add;
	}

	return $waiting;
}

// The ready-labelled PRs merge_train_candidates() did not take, each
// array('number', 'reason', 'title'): with $add one more, without the list.
function merge_train_left_out($add = null)
{
	static $left = array();

	if ($add !== null) {
		$left[] = $add;
	}

	return $left;
}

// Whether a PR, as the pulls endpoint lists it, carries the ready label.
function merge_train_has_ready_label(array $pr)
{
	foreach (isset($pr['labels']) ? $pr['labels'] : array() as $label) {
		if (isset($label['name']) && ($label['name'] === 'ready')) {
			return true;
		}
	}

	return false;
}

// The eligible PRs with their product lines and eligible time, as
// merge_train_order() takes them, plus 'title' and 'why' for the list.
function merge_train_candidates()
{
	$open = merge_train_gh_all('pulls?state=open&base=development');
	$in_trains = array();

	// A train's title may not name its PRs; its merge commits do.
	foreach (merge_train_open_trains($open) as $train) {
		$in_trains = array_merge($in_trains, merge_train_numbers_in_title($train['title']));

		foreach (merge_train_gh_all('pulls/' . $train['number'] . '/commits') as $commit) {
			$subject = strtok($commit['commit']['message'], "\n");

			if (preg_match('/\(#(\d+)\)$/', rtrim((string) $subject), $match)) {
				$in_trains[] = (int) $match[1];
			}
		}
	}

	$candidates = array();
	$now = time();

	foreach ($open as $pr) {
		if ((strpos($pr['head']['ref'], 'merge-train/') === 0) || in_array((int) $pr['number'], $in_trains, true)) {
			continue;
		}

		$ready = merge_train_has_ready_label($pr);

		if (!empty($pr['draft']) || !merge_train_same_repo($pr)) {
			if ($ready) {
				merge_train_left_out(array('number' => (int) $pr['number'], 'reason' => !empty($pr['draft']) ? 'draft' : 'from a fork', 'title' => $pr['title']));
			}

			continue;
		}

		$runs = merge_train_gh('GET', 'commits/' . $pr['head']['sha'] . '/check-runs?per_page=100');
		// The report jobs are left out of the push time and the eligible
		// time too: a report finishing an hour late moves neither.
		$runs = merge_train_gating_runs(merge_train_with_missing(isset($runs['check_runs']) ? $runs['check_runs'] : array(), false));
		$labels = array();

		foreach ($pr['labels'] as $label) {
			$labels[] = $label['name'];
		}

		// The first check run on the head starts when it is pushed (or marked
		// ready), unlike the commit date, which a rebase or an old commit
		// keeps from earlier.
		$pushed_at = $now;

		foreach ($runs as $run) {
			if (!empty($run['started_at'])) {
				$pushed_at = min($pushed_at, strtotime($run['started_at']));
			}
		}

		if (!merge_train_eligible($labels, merge_train_checks_green($runs), $pushed_at, $now)) {
			if ($ready) {
				merge_train_left_out(array('number' => (int) $pr['number'], 'reason' => merge_train_checks_reason($runs), 'title' => $pr['title']));
			}

			continue;
		}

		// Screenshots the owner has not approved yet (architect-asking.md).
		$approval = merge_train_approval_waiting($pr);

		if ($approval !== '') {
			merge_train_waiting_approval(array('number' => (int) $pr['number'], 'where' => $approval, 'title' => $pr['title']));

			if ($ready) {
				merge_train_left_out(array('number' => (int) $pr['number'], 'reason' => "waits on the owner's approval (" . $approval . ')', 'title' => $pr['title']));
			}

			continue;
		}

		$files = merge_train_files($pr['number']);
		$candidates[] = array(
			'number' => (int) $pr['number'],
			'sha' => $pr['head']['sha'],
			'product_lines' => merge_train_product_lines($files),
			'docs_only' => merge_train_docs_only(array_keys($files)),
			'title' => $pr['title'],
			'why' => in_array('ready', $labels, true) ? 'ready' : 'quiet',
			'eligible_since' => merge_train_eligible_since($runs, in_array('ready', $labels, true)),
		);
	}

	return $candidates;
}

function merge_train_start(array $options)
{
	merge_train_require_identity();

	$trains = merge_train_open_trains(merge_train_gh_all('pulls?state=open&base=development'));

	if ($trains && !in_array('--stack', $options, true)) {
		$names = array();

		foreach ($trains as $train) {
			$names[] = '#' . $train['number'] . ' ' . $train['head']['ref'];
		}

		merge_train_fail('An open merge train holds the lock: ' . implode(', ', $names) . '. Land it first, or start on its tip with --stack.');
	}

	if ($trains) {
		usort($trains, function ($a, $b) {
			return $b['number'] - $a['number'];
		});
		$ref = $trains[0]['head']['ref'];
	} else {
		$ref = 'development';
	}

	if (!merge_train_git_shown(array('fetch', 'origin', $ref))) {
		merge_train_fail("git fetch origin $ref failed");
	}

	$base = merge_train_git(array('rev-parse', 'origin/' . $ref));
	$branch = merge_train_branch_name(time());

	if (($base === false) || !merge_train_git_shown(array('checkout', '--no-track', '-b', $branch, $base))) {
		merge_train_fail("Could not create $branch from origin/$ref");
	}

	merge_train_git(array('config', 'rerere.enabled', 'true'));
	// --build names in the train PR's title only the PRs merged after this point.
	merge_train_git(array('config', 'branch.' . $branch . '.mergeTrainBase', $base));
	fwrite(STDOUT, "$branch started on origin/$ref ($base).\n");
}

function merge_train_list()
{
	$candidates = merge_train_candidates();
	$by_number = array();

	foreach ($candidates as $pr) {
		$by_number[$pr['number']] = $pr;
	}

	$order = merge_train_order($candidates);
	$headings = array('alone' => 'Land alone (docs, CLAUDE.md, .github only)', 'train' => 'Train', 'later' => 'A later train');

	foreach ($headings as $group => $heading) {
		fwrite(STDOUT, $heading . ":\n");

		foreach ($order[$group] as $number) {
			$pr = $by_number[$number];
			fwrite(STDOUT, sprintf("  #%d  %5d product lines  %-5s  %s\n", $number, $pr['product_lines'], $pr['why'], $pr['title']));
		}

		if (!$order[$group]) {
			fwrite(STDOUT, "  none\n");
		}
	}

	foreach (merge_train_waiting_approval() as $pr) {
		fwrite(STDOUT, sprintf("Waits on the owner's approval (%s): #%d %s\n", $pr['where'], $pr['number'], $pr['title']));
	}

	fwrite(STDOUT, implode("\n", merge_train_left_out_lines(merge_train_left_out())) . "\n");
}

// The conflicted paths of the merge in progress.
function merge_train_unmerged()
{
	$out = merge_train_git(array('-c', 'core.quotePath=false', 'diff', '--name-only', '--diff-filter=U'));

	return ($out === false || $out === '') ? array() : explode("\n", $out);
}

// Stages a path once no conflict marker is left in it.
function merge_train_stage_if_clean($path)
{
	$contents = is_file($path) ? (string) file_get_contents($path) : '';

	if (!preg_match('/^(<<<<<<<|>>>>>>>)( |$)/m', $contents)) {
		merge_train_git(array('add', '--', $path));
	}
}

// Settles the mechanical conflicts of the merge in progress and returns the
// paths still in conflict.
function merge_train_settle()
{
	$unmerged = merge_train_unmerged();

	foreach ($unmerged as $path) {
		if (strpos($path, 'pinegrap/includes/local/') === 0) {
			merge_train_run(array(PHP_BINARY, 'tools/tr_resolve.php', '--development=ours'), $out);
			fwrite(STDOUT, $out);
			break;
		}
	}

	$generated = array('index' => array(), 'script' => array(), 'style' => array(), 'template' => array());
	$open = array('index' => false, 'script' => false, 'style' => false, 'template' => false);

	foreach (merge_train_unmerged() as $path) {
		$kind = merge_train_generated($path);

		if ($kind !== '') {
			$generated[$kind][] = $path;
		} else {
			// The generators read the merged sources, so they run only when
			// those are settled: a source still in conflict holds back the
			// generator that reads it.
			foreach (array_keys($open) as $source) {
				$open[$source] = $open[$source] || (merge_train_source_of($path) === $source);
			}
		}
	}

	$tools = array('index' => 'tools/memory_index.php', 'script' => 'tools/build_js.php', 'style' => 'tools/build_css.php', 'template' => 'tools/build_design_index.php');

	foreach ($tools as $kind => $tool) {
		if ($generated[$kind] && !$open[$kind]) {
			merge_train_run(array(PHP_BINARY, $tool), $out);
			fwrite(STDOUT, $out);

			// The generator also rewrites files of its kind that merged
			// cleanly but now list stale content (a folder's INDEX.md beside
			// a README that conflicted): they go into the commit too.
			merge_train_run(array('git', 'status', '--porcelain', '--untracked-files=all'), $status);

			foreach (array_unique(array_merge($generated[$kind], merge_train_generated_changed((string) $status, $kind))) as $path) {
				merge_train_stage_if_clean($path);
			}
		}
	}

	return merge_train_unmerged();
}

// The paths of `git status --porcelain` output that $kind's generator
// writes (merge_train_generated()), renames left out. Pure.
function merge_train_generated_changed($porcelain, $kind)
{
	$paths = array();

	foreach (explode("\n", str_replace("\r", '', $porcelain)) as $line) {
		$path = trim(substr($line, 3));

		if (($path !== '') && (strpos($path, ' -> ') === false) && (merge_train_generated($path) === $kind)) {
			$paths[] = $path;
		}
	}

	return $paths;
}

// The generator that writes a path: 'index' (the memory README and INDEX
// files, the module list and the decisions list, memory_index.php), 'script' (.min.js bundles,
// build_js.php), 'style' (.min.css stylesheets, build_css.php), 'template' (the
// installer's index of the design templates, build_design_index.php), or '' for
// a file written by hand.
function merge_train_generated($path)
{
	if (((strpos($path, 'docs/memory/') === 0) && in_array(basename($path), array('README.md', 'INDEX.md'), true)) || in_array($path, array(MERGE_TRAIN_MODULE_LIST, MERGE_TRAIN_DECISION_LIST), true)) {
		return 'index';
	}

	if ($path === 'pinegrap/includes/design_templates/index.json') {
		return 'template';
	}

	if (substr($path, -7) === '.min.js') {
		return 'script';
	}

	return (substr($path, -8) === '.min.css') ? 'style' : '';
}

// The generator that reads a hand-written path ('index', 'script', 'style',
// 'template' as above), or ''.
function merge_train_source_of($path)
{
	if (strpos($path, 'docs/memory/') === 0) {
		return 'index';
	}

	if (strpos($path, 'pinegrap/includes/design_templates/') === 0) {
		return 'template';
	}

	if (substr($path, -3) === '.js') {
		return 'script';
	}

	return (substr($path, -4) === '.css') ? 'style' : '';
}

// Runs the generators of $kinds (as in merge_train_generated()) on the current branch and commits the files of
// those kinds they changed as $message: a pull request carries no generated
// memory list and no bundle (tools/check_pr.php), so every landing writes
// them in the commits it pushes. No commit when nothing changed. Stops on a
// generator that fails or a commit that fails.
function merge_train_regenerate(array $kinds, $message)
{
	$tools = array('index' => 'tools/memory_index.php', 'script' => 'tools/build_js.php', 'style' => 'tools/build_css.php', 'template' => 'tools/build_design_index.php');

	foreach ($kinds as $kind) {
		if (merge_train_run(array(PHP_BINARY, $tools[$kind]), $out) !== 0) {
			fwrite(STDOUT, $out);
			merge_train_fail($tools[$kind] . ' failed on the merged files; fix them on the branch and run the command again.');
		}
	}

	merge_train_run(array('git', 'status', '--porcelain', '--untracked-files=all'), $status);
	$paths = array();

	foreach ($kinds as $kind) {
		$paths = array_merge($paths, merge_train_generated_changed((string) $status, $kind));
	}

	if (!$paths) {
		fwrite(STDOUT, "$message: nothing changed.\n");

		return false;
	}

	merge_train_git(array_merge(array('add', '--'), $paths));

	if (!merge_train_git_shown(array('commit', '-m', $message))) {
		merge_train_fail("The commit \"$message\" failed.");
	}

	return true;
}

// The memory indexes and then the bundles, each in a commit of its own when
// it changed: what a landing adds after its merges.
function merge_train_regenerate_all()
{
	merge_train_regenerate(array('index'), MERGE_TRAIN_INDEX_COMMIT);
	merge_train_regenerate(array('script', 'style', 'template'), MERGE_TRAIN_BUNDLE_COMMIT);
}

// The room the train leaves of the memory ceilings on PHP 7.1
// (tools/train_memory.php): a train over one is not pushed, as CI would be red
// on it. Without a PHP 7.1 here the tool says that nothing was measured and
// the build goes on.
function merge_train_require_memory($branch)
{
	$base = merge_train_git(array('config', 'branch.' . $branch . '.mergeTrainBase'));
	$code = merge_train_run(array(PHP_BINARY, 'tools/train_memory.php', '--base=' . ($base ? $base : 'origin/development')), $out);
	fwrite(STDOUT, $out);

	if (!in_array($code, array(0, 3), true)) {
		merge_train_fail("$branch is not pushed: " . (($code === 1) && (strpos($out, 'RED:') !== false) ? 'a load is over its memory ceiling' : 'the memory of its loads could not be read') . ' (above). Every merge is kept on the branch.');
	}
}

// The PRs a train branch carries since its start, from its merge commits'
// "(#n)" subjects.
function merge_train_carried($branch)
{
	$base = merge_train_git(array('config', 'branch.' . $branch . '.mergeTrainBase'));
	$log = merge_train_git(array('log', '--first-parent', '--format=%s', (($base !== false) && ($base !== '')) ? $base . '..HEAD' : 'origin/development..HEAD'));
	$numbers = array();

	foreach (array_reverse(explode("\n", (string) $log)) as $subject) {
		if (preg_match('/\(#(\d+)\)$/', $subject, $match)) {
			$numbers[] = (int) $match[1];
		}
	}

	return $numbers;
}

// The changed lines of a PR's files, path => additions and deletions.
function merge_train_files($number)
{
	$files = array();

	foreach (merge_train_gh_all('pulls/' . $number . '/files') as $file) {
		$files[$file['filename']] = (int) $file['additions'] + (int) $file['deletions'];
	}

	return $files;
}

// A PR as merge_train_build_limits() takes it.
function merge_train_measured($number)
{
	$files = merge_train_files($number);

	return array('number' => $number, 'product_lines' => merge_train_product_lines($files), 'docs_only' => merge_train_docs_only(array_keys($files)));
}

// Whether a commit is in the current branch already.
function merge_train_has_commit($sha)
{
	return merge_train_run(array('git', 'merge-base', '--is-ancestor', $sha, 'HEAD')) === 0;
}

// The PRs of a --build call that would really be merged, as the pulls
// endpoint describes them, their heads fetched; the others are named with
// the reason. Nothing is merged here, so the whole call can still be refused.
function merge_train_rideable(array $numbers)
{
	$rideable = array();

	foreach (array_unique($numbers) as $number) {
		$pr = merge_train_gh('GET', 'pulls/' . $number);

		if (($pr['state'] !== 'open') || !empty($pr['draft'])) {
			fwrite(STDOUT, "#$number is not open and ready; left out.\n");
			continue;
		}

		$approval = merge_train_approval_waiting($pr);

		if ($approval !== '') {
			fwrite(STDOUT, "#$number waits on the owner's approval in $approval; left out.\n");
			continue;
		}

		if (!merge_train_same_repo($pr)) {
			fwrite(STDOUT, "#$number comes from a fork; left out: the owner reviews it.\n");
			continue;
		}

		if (!merge_train_git_shown(array('fetch', 'origin', 'refs/pull/' . $number . '/head'))) {
			merge_train_fail("git fetch of #$number failed");
		}

		$head = merge_train_git(array('rev-parse', 'FETCH_HEAD'));

		if ($head !== $pr['head']['sha']) {
			merge_train_fail("#$number moved while it was read ($head, not {$pr['head']['sha']}); run the command again.");
		}

		if (merge_train_has_commit($head)) {
			fwrite(STDOUT, "#$number is already in the train.\n");
			continue;
		}

		$rideable[] = $pr;
	}

	return $rideable;
}

// Stops a --build call that would take the train past its limits, before its
// first merge; with --over-limit it only says so.
function merge_train_require_limits($branch, array $prs, array $options)
{
	if (!$prs) {
		return;
	}

	$carried = array_map('merge_train_measured', array_values(array_unique(merge_train_carried($branch))));
	$named = array();

	foreach ($prs as $pr) {
		$named[] = merge_train_measured((int) $pr['number']);
	}

	$limits = merge_train_build_limits($carried, $named, in_array('--over-limit', $options, true));

	if (!$limits['allowed']) {
		merge_train_fail(implode("\n", merge_train_build_limits_lines($carried, $named, $limits, $options)));
	}

	if (count($limits['fits']) < count($named)) {
		fwrite(STDOUT, "Over the train's limits, as --over-limit allows: {$limits['total']} product lines, " . count($limits['oversized']) . " oversized.\n");
	}
}

function merge_train_build(array $numbers, array $options)
{
	merge_train_require_identity();
	$branch = merge_train_require_train_branch();

	if (!$numbers) {
		$order = merge_train_order(merge_train_candidates());
		$numbers = $order['train'];

		if (!$numbers) {
			fwrite(STDOUT, "No PR is ready for a train.\n");

			return;
		}
	}

	$prs = merge_train_rideable($numbers);
	merge_train_require_limits($branch, $prs, $options);
	$numbers = array_column($prs, 'number');

	foreach ($prs as $index => $pr) {
		$number = (int) $pr['number'];
		$head = $pr['head']['sha'];
		$message = $pr['title'] . ' (#' . $number . ')';
		// After the last PR a number the train carries, which is skipped:
		// without one, --build would fill the train from the --list order.
		$left = array_slice($numbers, $index + 1);
		$left = $left ? $left : array_slice(merge_train_carried($branch), 0, 1);
		$go_on = merge_train_build_command($left ? $left : array($number), $options);

		// A PR merged just now may have brought it along.
		if (merge_train_has_commit($head)) {
			fwrite(STDOUT, "#$number is already in the train.\n");
			continue;
		}

		fwrite(STDOUT, "Merging #$number {$pr['title']}\n");

		if (!merge_train_git_shown(array('merge', '--no-ff', '--no-commit', $head))) {
			$open = merge_train_settle();

			if ($open) {
				fwrite(STDOUT, "#$number conflicts in:\n  " . implode("\n  ", $open) . "\n"
					. "Settle them and commit with: git commit -m " . escapeshellarg($message) . "\n"
					. "or take the PR out with: git merge --abort\n"
					. "then go on with: $go_on\n");
				exit(1);
			}
		}

		$entry = merge_train_changelog_entry(merge_train_changelog_section(isset($pr['body']) ? $pr['body'] : ''));
		$changelog = 'pinegrap/changelog.txt';
		$contents = (string) file_get_contents($changelog);
		$written = merge_train_changelog_apply($contents, $entry);

		if ($written === false) {
			merge_train_fail("$changelog names no version; the merge of #$number is left open.");
		}

		if ($written !== $contents) {
			file_put_contents($changelog, $written);
			merge_train_git(array('add', '--', $changelog));
		}

		if ($entry['scheme'] !== '') {
			fwrite(STDOUT, "#$number names a [SCHEME] item: {$entry['scheme']}\n"
				. "Widen the open version's [SCHEME] sentence in $changelog (release/upgrade-changelog-rules.md), then:\n"
				. "  git add $changelog && git commit -m " . escapeshellarg($message) . "\n"
				. "  $go_on\n");
			exit(1);
		}

		if (!merge_train_git_shown(array('commit', '-m', $message))) {
			merge_train_fail("The merge commit of #$number failed; the merge is left open.");
		}
	}

	$carried = merge_train_carried($branch);

	if ($carried) {
		merge_train_regenerate_all();
	}

	if ($carried) {
		merge_train_require_memory($branch);
	}

	if (in_array('--no-push', $options, true) || !$carried) {
		fwrite(STDOUT, "$branch carries: #" . implode(' #', $carried) . "\n");

		return;
	}

	if (!merge_train_git_shown(array('push', '-u', 'origin', $branch))) {
		merge_train_fail("git push of $branch failed");
	}

	$title = 'Merge train ' . substr($branch, strlen('merge-train/')) . ': #' . implode(' #', $carried);
	$existing = merge_train_gh('GET', 'pulls?state=open&head=kodpen:' . $branch);

	if ($existing) {
		merge_train_gh('PATCH', 'pulls/' . $existing[0]['number'], array('title' => $title));
		fwrite(STDOUT, "Train PR #{$existing[0]['number']}: $title\n");
	} else {
		$created = merge_train_gh('POST', 'pulls', array('title' => $title, 'head' => $branch, 'base' => 'development', 'draft' => true, 'body' => 'One merge commit per PR: ' . '#' . implode(', #', $carried) . '.'));
		fwrite(STDOUT, "Train PR #{$created['number']}: $title\n");
	}
}

// --indexes: the landing of a pull request alone (docs/memory/workflow/
// merge-train.md): on the branch holding its merge commit, before the
// fast-forward push, the memory indexes and the bundles are regenerated and
// committed.
function merge_train_indexes()
{
	merge_train_require_identity();
	$branch = merge_train_git(array('symbolic-ref', '--short', 'HEAD'));

	if (in_array($branch, array('development', 'main'), true)) {
		merge_train_fail("Run it on the branch that holds the merge, not on $branch.");
	}

	if (merge_train_git(array('rev-parse', '-q', '--verify', 'MERGE_HEAD')) !== false) {
		merge_train_fail('A merge is in progress: commit it first.');
	}

	if (merge_train_git(array('status', '--porcelain', '--untracked-files=no')) !== '') {
		merge_train_fail('The working tree has changes; commit or stash them first.');
	}

	merge_train_regenerate_all();
}

// The lines naming the train's PRs that changed since it took them, read from
// GitHub now, and how to build the train without them; array() for none.
function merge_train_changed_lines($branch)
{
	$base = merge_train_git(array('config', 'branch.' . $branch . '.mergeTrainBase'));
	$base = $base ? $base : merge_train_git(array('merge-base', 'origin/development', 'HEAD'));
	$log = $base ? merge_train_git(array('log', '--first-parent', '--reverse', '--format=%P|%s', $base . '..HEAD')) : false;
	$taken = merge_train_taken_heads((string) $log);

	if (!$taken) {
		merge_train_fail("No merged PR was found on $branch, so none could be checked.");
	}

	$open = array();

	foreach (merge_train_gh_all('pulls?state=open&base=development') as $pr) {
		$open[(int) $pr['number']] = $pr;
	}

	$lines = array();
	$stay = array();

	foreach ($taken as $number => $head) {
		$pr = isset($open[$number]) ? $open[$number] : null;
		$unlabelled = ($pr !== null) && !merge_train_has_ready_label($pr) && merge_train_label_taken_off(merge_train_gh_all('issues/' . $number . '/events'));
		$changed = merge_train_changed_since($head, $pr, $unlabelled);

		if ($changed !== '') {
			$lines[] = "#$number changed since the train took it: $changed.";
		} else {
			$stay[] = $number;
		}
	}

	if ($lines && $stay) {
		$lines[] = "The train without " . ((count($lines) === 1) ? 'it' : 'them') . ":\n"
			. "  git reset --hard $base\n"
			. '  php tools/merge_train.php --build ' . implode(' ', $stay) . " --no-push\n"
			. "  git push --force-with-lease origin $branch";
	} elseif ($lines) {
		$lines[] = 'No other PR rides this train.';
	}

	return $lines;
}

function merge_train_check()
{
	$branch = merge_train_require_train_branch();
	$lines = merge_train_changed_lines($branch);

	if ($lines) {
		fwrite(STDOUT, implode("\n", $lines) . "\n");
		exit(1);
	}

	fwrite(STDOUT, "Every PR of $branch is as the train took it: #" . implode(' #', array_unique(merge_train_carried($branch))) . "\n");
}

function merge_train_land()
{
	merge_train_require_identity();
	$branch = merge_train_require_train_branch();

	if (!merge_train_git_shown(array('fetch', 'origin', 'development', $branch))) {
		merge_train_fail('git fetch failed');
	}

	$head = merge_train_git(array('rev-parse', 'HEAD'));

	if ($head !== merge_train_git(array('rev-parse', 'origin/' . $branch))) {
		merge_train_fail("HEAD is not the pushed origin/$branch: CI tested another commit.");
	}

	if (merge_train_run(array('git', 'merge-base', '--is-ancestor', 'origin/development', 'HEAD')) !== 0) {
		merge_train_fail("origin/development moved past the train's base: merge it into $branch, push and let CI run again.");
	}

	$runs = merge_train_gh('GET', 'commits/' . $head . '/check-runs?per_page=100');

	$runs = merge_train_with_missing(isset($runs['check_runs']) ? $runs['check_runs'] : array(), true);

	if (!merge_train_checks_green($runs)) {
		merge_train_fail("CI is not green on $head: " . merge_train_checks_reason($runs) . '.');
	}

	$changed = merge_train_changed_lines($branch);

	if ($changed) {
		merge_train_fail("$branch is not landed.\n" . implode("\n", $changed));
	}

	// The commit CI has just passed, pushed as it is: tools/pre_push.sh does
	// not check it a second time (on Windows that took 25 minutes or more).
	putenv('PG_MERGE_TRAIN_LANDING=' . $head);
	$pushed = merge_train_git_shown(array('push', 'origin', $head . ':refs/heads/development'));
	putenv('PG_MERGE_TRAIN_LANDING');

	if (!$pushed) {
		merge_train_fail('The fast-forward push to development failed.');
	}

	fwrite(STDOUT, "Landed $branch ($head) on development.\n");
}

// The open trains with their CI state and, with none open, the PRs that may
// ride one, read from GitHub; throws when a gh call fails.
function merge_train_wait_read()
{
	$trains = array();

	foreach (merge_train_open_trains(merge_train_gh_all('pulls?state=open&base=development')) as $train) {
		$runs = merge_train_gh('GET', 'commits/' . $train['head']['sha'] . '/check-runs?per_page=100');
		$runs = merge_train_with_missing(isset($runs['check_runs']) ? $runs['check_runs'] : array(), true);
		$committed_at = 0;

		// Only a train that waits for a run GitHub has not created needs its
		// age.
		if ((merge_train_checks_state($runs) === 'running') && !merge_train_checks_unfinished($runs)) {
			$commit = merge_train_gh('GET', 'commits/' . $train['head']['sha']);
			$committed_at = isset($commit['commit']['committer']['date']) ? (int) strtotime($commit['commit']['committer']['date']) : 0;
		}

		$trains[] = array(
			'number' => (int) $train['number'],
			'sha' => $train['head']['sha'],
			'state' => merge_train_train_state($runs, $committed_at, time()),
		);
	}

	return merge_train_wait_state($trains, $trains ? array() : merge_train_candidates());
}

// --wait: polls until a tick would act on a state other than --since, then
// prints it and exits 0; exits 3 at the timeout. The merging session starts
// it in the background, so only work wakes the session, not the clock.
function merge_train_wait(array $arguments)
{
	$settings = merge_train_wait_settings($arguments);

	if ($settings['error'] !== '') {
		merge_train_fail($settings['error'] . "\nUsage: php tools/merge_train.php --wait [--since=KEY] [--interval=SECONDS] [--timeout=SECONDS]");
	}

	merge_train_gh_soft(true);
	$deadline = time() + $settings['timeout'];

	while (true) {
		try {
			$state = merge_train_wait_read();
			$key = merge_train_wait_key($state);

			if (merge_train_wait_wakes($key, $settings['since'])) {
				$wake = (strpos($state, 'train ') === 0) ? 'train' : 'build';
				fwrite(STDOUT, json_encode(array('key' => $key, 'wake' => $wake, 'state' => $state)) . "\n");
				exit(0);
			}
		} catch (RuntimeException $error) {
			fwrite(STDERR, $error->getMessage() . "; trying again\n");
		}

		if ((time() + $settings['interval']) > $deadline) {
			fwrite(STDERR, "merge_train: nothing to act on before the timeout\n");
			exit(3);
		}

		sleep($settings['interval']);
	}
}

$mode = '';
$options = array();
$numbers = array();
$wait_arguments = array();
$usage = 'Usage: php tools/merge_train.php --start [--stack] | --list | --build [<n> ...] [--over-limit] [--no-push] | --indexes | --check | --land | --wait [--since=KEY] [--interval=SECONDS] [--timeout=SECONDS]';

foreach (array_slice($argv, 1) as $argument) {
	if (in_array($argument, array('--start', '--list', '--build', '--indexes', '--check', '--land', '--wait'), true) && ($mode === '')) {
		$mode = $argument;
	} elseif (in_array($argument, array('--stack', '--no-push', '--over-limit'), true)) {
		$options[] = $argument;
	} elseif (ctype_digit(ltrim($argument, '#')) && ($mode === '--build')) {
		$numbers[] = (int) ltrim($argument, '#');
	} elseif (($mode === '--wait') && (strpos($argument, '=') !== false)) {
		$wait_arguments[] = $argument;
	} else {
		merge_train_fail("Unknown argument: $argument\n$usage");
	}
}

if ($mode === '--start') {
	merge_train_start($options);
} elseif ($mode === '--list') {
	merge_train_list();
} elseif ($mode === '--build') {
	merge_train_build($numbers, $options);
} elseif ($mode === '--indexes') {
	merge_train_indexes();
} elseif ($mode === '--check') {
	merge_train_check();
} elseif ($mode === '--land') {
	merge_train_land();
} elseif ($mode === '--wait') {
	merge_train_wait($wait_arguments);
} else {
	merge_train_fail($usage);
}
