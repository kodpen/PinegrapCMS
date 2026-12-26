<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of tools/merge_train.php: which PRs may ride a
 * train and in what order, the limits a --build call keeps, an approval the
 * owner has not given yet, when the merging session's waiter wakes it, the
 * product-line count, reading the Changelog section of a PR body and writing
 * it into changelog.txt, quoting a command's arguments on Windows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Both tools return before their command line part when PG_TEST_RUNNER is set.
require_once(dirname(__DIR__) . '/tools/merge_train.php');
require_once(dirname(__DIR__) . '/tools/check_pr.php');

// The count follows the branch guard's rule, so a PR the guard warns about is
// the PR the train puts in a train of its own.
function test_merge_train_product_lines_match_branch_guard()
{
	$files = array(
		'pinegrap/includes/fn/orders.php' => 120,
		'pinegrap/backend/core/js/panel.min.js' => 900,
		'pinegrap/includes/local/tr/a.json' => 40,
		'pinegrap/changelog.txt' => 2,
		'tests/orders_test.php' => 300,
		'tools/merge_train.php' => 500,
		'docs/memory/commerce/orders.md' => 30,
	);

	pg_assert_same(122, merge_train_product_lines($files));
	pg_assert_same(check_pr_product_lines($files), merge_train_product_lines($files));
	pg_assert_same(0, merge_train_product_lines(array()));
}

// The train's git log --format=%s and a commit message with double quotes
// reach git whole on Windows, quoted as the branch guard quotes its git
// arguments.
function test_merge_train_windows_arg_matches_branch_guard()
{
	pg_assert_same('"--format=%s"', merge_train_windows_arg('--format=%s'));
	pg_assert_same('"Fix the \\"Save\\" button (#12)"', merge_train_windows_arg('Fix the "Save" button (#12)'));
	pg_assert_same('"body=50% off!"', merge_train_windows_arg('body=50% off!'));
	pg_assert_same('""', merge_train_windows_arg(''));

	foreach (array('--format=%s', 'a\\"b', 'C:\\dir\\', "a\\\nb", 'C:\\PHP\\php.exe', '.[]|"#\\(.number)"') as $arg) {
		pg_assert_same(check_pr_windows_arg($arg), merge_train_windows_arg($arg), $arg);
	}
}

function test_merge_train_docs_only()
{
	pg_assert_true(merge_train_docs_only(array('docs/memory/workflow/merge-train.md', 'CLAUDE.md', '.github/workflows/php-checks.yml')));
	pg_assert_false(merge_train_docs_only(array('docs/memory/workflow/merge-train.md', 'tools/merge_train.php')));
	pg_assert_false(merge_train_docs_only(array('pinegrap/index.php')));
	pg_assert_false(merge_train_docs_only(array()));
}

// A generated file is settled by the tool that writes it, once no source
// that tool reads is still in conflict.
function test_merge_train_generated_and_sources()
{
	pg_assert_same('index', merge_train_generated('docs/memory/ui/README.md'));
	pg_assert_same('index', merge_train_generated('docs/memory/ui/INDEX.md'));
	pg_assert_same('index', merge_train_generated('docs/memory/core/fn-modules.md'));
	pg_assert_same('index', merge_train_generated('docs/memory/workflow/DECISIONS.md'));
	pg_assert_same('', merge_train_generated('docs/memory/workflow/decisions-made.md'));
	pg_assert_same('script', merge_train_generated('pinegrap/assets/js/pg_image_editor.min.js'));
	pg_assert_same('style', merge_train_generated('pinegrap/assets/css/pg_image_editor.min.css'));
	pg_assert_same('', merge_train_generated('pinegrap/assets/css/pg_image_editor.src.css'));
	pg_assert_same('', merge_train_generated('docs/memory/ui/image-editor-layers.md'));
	pg_assert_same('index', merge_train_source_of('docs/memory/ui/image-editor-layers.md'));
	pg_assert_same('script', merge_train_source_of('pinegrap/assets/js/pg_image_editor_draw.js'));
	pg_assert_same('style', merge_train_source_of('pinegrap/assets/css/pg_image_editor.src.css'));
	pg_assert_same('', merge_train_source_of('pinegrap/includes/fn/image_editor.php'));
	pg_assert_same('template', merge_train_generated('pinegrap/includes/design_templates/index.json'));
	pg_assert_same('', merge_train_generated('pinegrap/includes/design_templates/pinegrap-zoo.php'));
	pg_assert_same('template', merge_train_source_of('pinegrap/includes/design_templates/pinegrap-zoo/parts.php'));
}

function test_merge_train_checks_green()
{
	pg_assert_true(merge_train_checks_green(array(
		array('status' => 'completed', 'conclusion' => 'success'),
		array('status' => 'completed', 'conclusion' => 'skipped'),
		array('status' => 'completed', 'conclusion' => 'neutral'),
	)));
	pg_assert_false(merge_train_checks_green(array(
		array('status' => 'completed', 'conclusion' => 'success'),
		array('status' => 'in_progress', 'conclusion' => null),
	)), 'a running check');
	pg_assert_false(merge_train_checks_green(array(
		array('status' => 'completed', 'conclusion' => 'failure'),
	)), 'a failed check');
	pg_assert_false(merge_train_checks_green(array(
		array('status' => 'completed', 'conclusion' => 'cancelled'),
	)), 'a cancelled check');
	pg_assert_false(merge_train_checks_green(array()), 'no check has run');
}

// The agent channel's report jobs are left out of the verdict, whatever
// their state; the other runs still decide it.
function test_merge_train_checks_green_report_jobs()
{
	$checks = array('name' => 'checks', 'status' => 'completed', 'conclusion' => 'success');
	$queued = array('name' => 'report to the agent channel', 'status' => 'queued', 'conclusion' => null);

	pg_assert_true(merge_train_checks_green(array($checks, $queued)), 'only the channel report is unfinished');
	pg_assert_true(merge_train_checks_green(array($checks, array('name' => 'report to the agent channel', 'status' => 'completed', 'conclusion' => 'failure'))), 'a failed channel report');
	pg_assert_true(merge_train_checks_green(array($checks, array('name' => 'report to the agent channel', 'status' => 'completed', 'conclusion' => 'cancelled'))), 'a cancelled channel report');
	pg_assert_true(merge_train_checks_green(array($checks, array('name' => 'report the hand-over to the agent channel', 'status' => 'in_progress', 'conclusion' => null))), 'the hand-over report running');
	pg_assert_false(merge_train_checks_green(array($queued)), 'only the channel report');
	pg_assert_false(merge_train_checks_green(array($queued, array('name' => 'guards', 'status' => 'in_progress', 'conclusion' => null))), 'another run unfinished');
	pg_assert_false(merge_train_checks_green(array($queued, array('name' => 'guards', 'status' => 'completed', 'conclusion' => 'failure'))), 'another run failed');
	pg_assert_false(merge_train_checks_green(array($checks, array('name' => 'Report to the agent channel', 'status' => 'queued', 'conclusion' => null))), 'the name is matched exactly');
}

function test_merge_train_gating_runs()
{
	$runs = merge_train_gating_runs(array(
		array('name' => 'checks', 'started_at' => '2026-11-11T10:00:00Z', 'completed_at' => '2026-11-11T10:10:00Z'),
		array('name' => 'report to the agent channel', 'started_at' => '2026-11-11T09:00:00Z', 'completed_at' => '2026-11-11T11:10:00Z'),
		array('status' => 'completed'),
	));

	pg_assert_same(2, count($runs));
	pg_assert_same(strtotime('2026-11-11T10:10:00Z'), merge_train_eligible_since($runs, true), 'a late report does not move the ready time');
}

// A commit's checks are read by the newest run of each check name, the
// highest run id: screen-check.yml runs again on a body edit and keeps every
// run on the same head, so an older failed run decides nothing.
function test_merge_train_newest_run_of_each_name()
{
	$checks = array('id' => 50, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'success');
	$old_fail = array('id' => 60, 'name' => 'screen check (PR body)', 'status' => 'completed', 'conclusion' => 'failure');
	$old_cancel = array('id' => 61, 'name' => 'screen check (PR body)', 'status' => 'completed', 'conclusion' => 'cancelled');
	$new_pass = array('id' => 70, 'name' => 'screen check (PR body)', 'status' => 'completed', 'conclusion' => 'success');
	$new_running = array('id' => 80, 'name' => 'screen check (PR body)', 'status' => 'in_progress', 'conclusion' => null);
	$new_fail = array('id' => 90, 'name' => 'screen check (PR body)', 'status' => 'completed', 'conclusion' => 'failure');

	pg_assert_true(merge_train_checks_green(array($checks, $old_fail, $new_pass)), 'an older failed run of the same name');
	pg_assert_true(merge_train_checks_green(array($new_pass, $old_cancel, $old_fail, $checks)), 'older failed and cancelled runs, any list order');
	pg_assert_same('green', merge_train_checks_state(array($checks, $old_fail, $old_cancel, $new_pass)));
	pg_assert_same('green', merge_train_train_state(array($checks, $old_fail, $new_pass), 1, 100000));
	pg_assert_false(merge_train_checks_green(array($checks, $new_pass, $new_fail)), 'the failed run is the newer one');
	pg_assert_same('red', merge_train_checks_state(array($checks, $new_pass, $new_fail)));
	pg_assert_same('red', merge_train_checks_state(array($checks, $old_fail)), 'the only run of a name failed');
	pg_assert_same('running', merge_train_checks_state(array($checks, $old_fail, $new_pass, $new_running)), 'the newest run is unfinished after a pass');
	pg_assert_same('running', merge_train_checks_state(array($checks, $old_fail, $new_running)), 'the newest run is unfinished after a failure');
	pg_assert_same(2, count(merge_train_gating_runs(array($checks, $old_fail, $new_pass))));

	// The eligible time reads the newest runs too: the passing run's end.
	$old_fail['completed_at'] = '2026-11-29T01:00:00Z';
	$new_pass['completed_at'] = '2026-11-29T03:00:00Z';
	$checks['completed_at'] = '2026-11-29T00:30:00Z';
	pg_assert_same(strtotime('2026-11-29T03:00:00Z'), merge_train_eligible_since(merge_train_gating_runs(array($checks, $new_pass, $old_fail)), true));
}

// A run that was only skipped decides nothing while another run of its name
// did more: a draft marked ready seconds after it was opened starts its
// skipped run and the real one together, and either may get the higher id.
function test_merge_train_skipped_run_does_not_decide()
{
	$skipped = array('id' => 70, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'skipped');

	foreach (array('older' => 60, 'newer' => 80) as $order => $id) {
		$real = array('id' => $id, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'success');
		$fail = array('conclusion' => 'failure') + $real;
		$queued = array('status' => 'queued', 'conclusion' => null) + $real;

		foreach (array(false, true) as $reverse) {
			$list = function (array $run) use ($skipped, $reverse) {
				return $reverse ? array($run, $skipped) : array($skipped, $run);
			};

			pg_assert_same('green', merge_train_checks_state($list($real)), "$order passed");
			pg_assert_same(array($real), merge_train_gating_runs($list($real)), "$order passed");
			pg_assert_same('red', merge_train_checks_state($list($fail)), "$order failed");
			pg_assert_same('check not green: checks failure', merge_train_checks_reason($list($fail)), "$order failed");
			pg_assert_same('running', merge_train_checks_state($list($queued)), "$order queued");
			pg_assert_false(merge_train_checks_green($list($queued)), "$order queued");
		}
	}

	// The newest of the runs that did more decides, a skipped one after them
	// or not. The commit is the same, so a red result stays red until a new
	// push or a re-run of the check.
	$pass = array('id' => 50, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'success');
	$fail = array('id' => 60, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'failure');
	$rerun = array('id' => 90, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'success');
	pg_assert_same('red', merge_train_checks_state(array($pass, $fail, $skipped)));
	pg_assert_same('green', merge_train_checks_state(array($rerun, $skipped, $fail, $pass)));
}

// Right after a push the skipped runs can stand alone, before the PHP and
// install runs exist: such a commit has no check yet. Once a run did more
// than skip, the skipped ones beside it pass.
function test_merge_train_only_skipped_runs_are_no_check()
{
	$now = 1800000000;
	$first = array('id' => 40, 'name' => 'screen check (PR body)', 'status' => 'completed', 'conclusion' => 'skipped');
	$second = array('id' => 41) + $first;
	$other = array('id' => 42, 'name' => 'branch guards') + $first;
	$report = array('id' => 43, 'name' => 'report to the agent channel', 'conclusion' => 'success') + $first;

	foreach (array(array($first), array($first, $second), array($second, $first, $other), array($first, $report)) as $runs) {
		pg_assert_same(array(), merge_train_gating_runs($runs));
		pg_assert_false(merge_train_checks_green($runs));
		pg_assert_same('running', merge_train_checks_state($runs));
		pg_assert_same('no checks yet', merge_train_checks_reason($runs));
		pg_assert_same('running', merge_train_train_state($runs, $now - 600, $now));
		pg_assert_same('stuck', merge_train_train_state($runs, $now - 1800, $now));
	}

	$checks = array('id' => 50, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'success');
	pg_assert_same('green', merge_train_checks_state(array($first, $second, $checks)));
	pg_assert_same('running', merge_train_checks_state(array($first, array('status' => 'queued', 'conclusion' => null) + $checks)));
	pg_assert_same('red', merge_train_checks_state(array($first, array('conclusion' => 'failure') + $checks)));
}

// The check runs of a head whose CI has passed, by a short key; $change sets
// a run's fields, or takes the run away with null.
function merge_train_test_full_runs($train, array $change = array())
{
	$runs = array(
		'php' => array('name' => 'lint, consistency checks, unit tests and JS syntax (PHP 8.6, Node 24)', 'conclusion' => 'success'),
		'php71' => array('name' => 'syntax with bundled libraries and unit tests (PHP 7.1)', 'conclusion' => 'success'),
		'guards' => array('name' => 'branch guards (trailers, commit author, changelog, size)', 'conclusion' => 'success'),
		'changes' => array('name' => 'files the install check depends on', 'conclusion' => 'success'),
		'install' => $train
			? array('name' => 'install and upgrade on mysql:8.4', 'conclusion' => 'success')
			: array('name' => 'install and upgrade on ${{ matrix.db }}', 'conclusion' => 'skipped'),
		'screen' => array('name' => 'screen check (PR body)', 'conclusion' => $train ? 'skipped' : 'success'),
	);
	$id = 0;

	foreach ($runs as $key => $run) {
		$runs[$key] = array('id' => ++$id, 'status' => 'completed') + $run;

		if (array_key_exists($key, $change)) {
			$runs[$key] = ($change[$key] === null) ? null : $change[$key] + $runs[$key];
		}
	}

	return array_values(array_filter($runs));
}

// A head is green only with every check it must have: GitHub creates the runs
// of a push one workflow after the other, so a quick one can have passed
// before another exists.
function test_merge_train_missing_checks()
{
	$skipped = array('conclusion' => 'skipped');
	$queued = array('status' => 'queued', 'conclusion' => null);

	foreach (array(false, true) as $train) {
		$label = $train ? 'train' : 'PR';
		$full = merge_train_test_full_runs($train);
		pg_assert_same($full, merge_train_with_missing($full, $train), $label);
		pg_assert_same('green', merge_train_checks_state(merge_train_with_missing($full, $train)), $label);

		foreach (array('php' => 'lint, consistency checks', 'php71' => 'syntax with bundled libraries', 'guards' => 'branch guards', 'changes' => 'files the install check', 'install' => 'install and upgrade on') as $key => $name) {
			$runs = merge_train_with_missing(merge_train_test_full_runs($train, array($key => null)), $train);
			pg_assert_false(merge_train_checks_green($runs), "$label without $key");
			pg_assert_same('running', merge_train_checks_state($runs), "$label without $key");
			pg_assert_same(0, strpos(merge_train_checks_reason($runs), 'checks missing: ' . $name), "$label without $key");
		}

		// Skipped where it has to run counts as missing; on its way does not.
		foreach (array('php', 'php71', 'guards', 'changes') as $key) {
			$runs = merge_train_with_missing(merge_train_test_full_runs($train, array($key => $skipped)), $train);
			pg_assert_same('running', merge_train_checks_state($runs), "$label skipped $key");
			$runs = merge_train_test_full_runs($train, array($key => $queued));
			pg_assert_same($runs, merge_train_with_missing($runs, $train), "$label queued $key");
		}
	}

	// The install matrix may be skipped on a pull request, never on a train.
	$runs = merge_train_with_missing(merge_train_test_full_runs(true, array('install' => $skipped)), true);
	pg_assert_same('checks missing: install and upgrade on ', merge_train_checks_reason($runs));

	// No check at all stays "no checks yet".
	pg_assert_same('no checks yet', merge_train_checks_reason(merge_train_with_missing(array(), true)));

	// A finished failure is red, a missing check beside it or not; a run
	// still going on keeps the head running.
	$fail = array('conclusion' => 'failure');
	pg_assert_same('red', merge_train_checks_state(merge_train_with_missing(merge_train_test_full_runs(true, array('changes' => $fail, 'install' => $skipped)), true)));
	pg_assert_same('running', merge_train_checks_state(merge_train_with_missing(merge_train_test_full_runs(true, array('changes' => $fail, 'install' => null, 'php' => $queued)), true)));
}

// A run GitHub never creates: stuck after half an hour, once nothing that
// exists is still to finish.
function test_merge_train_missing_check_is_stuck()
{
	$now = 1800000000;
	$runs = merge_train_with_missing(merge_train_test_full_runs(true, array('changes' => null, 'install' => null)), true);
	pg_assert_same('running', merge_train_train_state($runs, $now - 1799, $now));
	pg_assert_same('stuck', merge_train_train_state($runs, $now - 1800, $now));
	pg_assert_same('running', merge_train_train_state($runs, 0, $now), 'no commit time');

	$queued = merge_train_with_missing(merge_train_test_full_runs(true, array('php' => array('status' => 'queued', 'conclusion' => null), 'install' => null)), true);
	pg_assert_same('running', merge_train_train_state($queued, $now - 7200, $now), 'another run is still to finish');
}

// The names a head must have are job names of the workflows: a renamed job
// would otherwise keep every pull request and train out.
function test_merge_train_required_checks_are_jobs()
{
	$jobs = '';

	foreach (array('php-checks', 'install-check') as $file) {
		$jobs .= file_get_contents(dirname(__DIR__) . '/.github/workflows/' . $file . '.yml');
	}

	$required = merge_train_required_checks();
	pg_assert_same(5, count($required));

	foreach (array_keys($required) as $name) {
		pg_assert_same(1, preg_match_all('/^    name: ' . preg_quote($name, '/') . '/m', $jobs), $name);
	}
}

// Why a gating run set keeps a ready PR out, in a few words.
function test_merge_train_checks_reason()
{
	$checks = array('id' => 50, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'success');
	$fail = array('id' => 60, 'name' => 'screen check (PR body)', 'status' => 'completed', 'conclusion' => 'failure');
	$running = array('id' => 61, 'name' => 'guards', 'status' => 'queued', 'conclusion' => null);

	pg_assert_same('', merge_train_checks_reason(array($checks)));
	pg_assert_same('check not green: screen check (PR body) failure', merge_train_checks_reason(array($checks, $fail)));
	pg_assert_same('checks running: guards', merge_train_checks_reason(array($checks, $running)));
	pg_assert_same('check not green: screen check (PR body) failure; checks running: guards', merge_train_checks_reason(array($fail, $running, $checks)));
	pg_assert_same('no checks yet', merge_train_checks_reason(array(array('name' => 'report to the agent channel', 'status' => 'queued'))));
}

// The last section of --list names every ready PR that is not taken.
function test_merge_train_left_out_lines()
{
	pg_assert_same(array("Ready but left out:", "  none"), merge_train_left_out_lines(array()));
	pg_assert_same(array(
		"Ready but left out:",
		"  #12448  check not green: screen check (PR body) failure  Fix the cart",
		"  #12455  from a fork  Add a widget",
	), merge_train_left_out_lines(array(
		array('number' => 12455, 'reason' => 'from a fork', 'title' => 'Add a widget'),
		array('number' => 12448, 'reason' => 'check not green: screen check (PR body) failure', 'title' => 'Fix the cart'),
	)));
}

// Green and either labelled ready or quiet for an hour since the last push.
function test_merge_train_eligible()
{
	$now = 1761500000;

	pg_assert_true(merge_train_eligible(array('ready'), true, $now - 60, $now));
	pg_assert_true(merge_train_eligible(array(), true, $now - 3600, $now));
	pg_assert_false(merge_train_eligible(array(), true, $now - 3599, $now));
	pg_assert_false(merge_train_eligible(array('ready'), false, $now - 7200, $now));
	pg_assert_false(merge_train_eligible(array('ready-for-review'), true, $now - 60, $now));
}

// A PR naming an approval issue waits for the owner's decision comment.
function test_merge_train_approval_issue_and_answer()
{
	pg_assert_same(8229, merge_train_approval_issue("Approval: #8229 (the owner approves the screenshots before merge).\n\nStep V3"));
	pg_assert_same(6565, merge_train_approval_issue("Step B11.\n\napproval: #6565"));
	pg_assert_same(0, merge_train_approval_issue('Fixes the approval screen (#6565).'));

	$analysis = "## Mimar analizi\n**Türkçe özet:** Onay sorusu, karar sahibin.";

	pg_assert_false(merge_train_approval_given(array()));
	pg_assert_false(merge_train_approval_given(array($analysis)));
	pg_assert_true(merge_train_approval_given(array($analysis, "**Karar (sahip):** Onaylıyorum — #6562 indiği gibi kalır.")));
	pg_assert_true(merge_train_approval_given(array("## Karar (sahip)\nOnaylandı. #6384'ün görünümü")));
	pg_assert_true(merge_train_approval_given(array("Decision (owner): Approved.")));
	pg_assert_false(merge_train_approval_given(array("## Karar (sahip)\nDeğişiklik istiyorum: başlık daha küçük.")));
	pg_assert_false(merge_train_approval_given(array("Onaylıyorum seçeneği listede.")));
}

// A PR whose body says "Approval: channel" waits for a decision comment on
// the PR itself, from an account with write access to the repository.
function test_merge_train_approval_channel()
{
	pg_assert_true(merge_train_approval_channel("Approval: channel (the owner approves the screenshots before merge).\n\nStep V3"));
	pg_assert_true(merge_train_approval_channel("Step B11.\n\napproval: Channel"));
	pg_assert_false(merge_train_approval_channel('Approval: #8229'));
	pg_assert_false(merge_train_approval_channel('The approval: channel message 41 asks it.'));
	pg_assert_false(merge_train_approval_channel('Approval: channels'));

	$approved = "**Karar (sahip):** Onaylıyorum — ekran indiği gibi kalır.";

	pg_assert_false(merge_train_approval_given_on_pr(array()));
	pg_assert_true(merge_train_approval_given_on_pr(array(array('body' => $approved, 'author_association' => 'OWNER'))));
	pg_assert_true(merge_train_approval_given_on_pr(array(array('body' => $approved, 'author_association' => 'MEMBER'))));
	pg_assert_true(merge_train_approval_given_on_pr(array(array('body' => 'Decision (owner): Approved.', 'author_association' => 'COLLABORATOR'))));
	pg_assert_false(merge_train_approval_given_on_pr(array(array('body' => $approved, 'author_association' => 'CONTRIBUTOR'))));
	pg_assert_false(merge_train_approval_given_on_pr(array(array('body' => $approved, 'author_association' => 'NONE'))));
	pg_assert_false(merge_train_approval_given_on_pr(array(array('body' => $approved))));
	pg_assert_false(merge_train_approval_given_on_pr(array(array('body' => "## Karar (sahip)\nDeğişiklik istiyorum: başlık daha küçük.", 'author_association' => 'OWNER'))));
	pg_assert_true(merge_train_approval_given_on_pr(array(
		array('body' => $approved, 'author_association' => 'NONE'),
		array('body' => "## Karar (sahip)\nOnaylandı.", 'author_association' => 'OWNER'),
	)));
}

// Only a branch of this repository rides a train: a fork's branch, a deleted
// fork's (no head repository) or a PR read without its repositories does not.
function test_merge_train_same_repo()
{
	$repo = array('id' => 1001, 'full_name' => 'kodpen/PinegrapCMS');
	$fork = array('id' => 2002, 'full_name' => 'someone/PinegrapCMS');

	pg_assert_true(merge_train_same_repo(array('head' => array('repo' => $repo), 'base' => array('repo' => $repo))));
	pg_assert_false(merge_train_same_repo(array('head' => array('repo' => $fork), 'base' => array('repo' => $repo))), 'a fork');
	pg_assert_false(merge_train_same_repo(array('head' => array('repo' => null), 'base' => array('repo' => $repo))), 'a deleted fork');
	pg_assert_false(merge_train_same_repo(array('head' => array('repo' => $repo), 'base' => array())), 'no base repository');
	pg_assert_false(merge_train_same_repo(array()), 'no repositories');
}

// A fork's PR from a branch named merge-train/* is no train and holds no lock.
function test_merge_train_open_trains_from_this_repository_only()
{
	$repo = array('id' => 1001);
	$fork = array('id' => 2002);
	$open = array(
		array('number' => 10, 'head' => array('ref' => 'merge-train/20261104-1544', 'repo' => $repo), 'base' => array('repo' => $repo)),
		array('number' => 11, 'head' => array('ref' => 'merge-train/20261104-1600', 'repo' => $fork), 'base' => array('repo' => $repo)),
		array('number' => 12, 'head' => array('ref' => 'fix/dash-country-names', 'repo' => $repo), 'base' => array('repo' => $repo)),
	);
	$numbers = array();

	foreach (merge_train_open_trains($open) as $train) {
		$numbers[] = $train['number'];
	}

	pg_assert_same(array(10), $numbers);
}

function test_merge_train_numbers_in_title()
{
	pg_assert_same(array(1981, 1977, 1984), merge_train_numbers_in_title('Merge train 20261026-2027o: #1981 #1977 #1984'));
	pg_assert_same(array(), merge_train_numbers_in_title('Merge train 20261026-2027o'));
}

function test_merge_train_branch_name()
{
	pg_assert_same('merge-train/20261026-2105', merge_train_branch_name(gmmktime(21, 5, 0, 10, 26, 2026)));
}

// Docs-only PRs land alone; the rest (no wait known) smaller first, up to twelve; a PR over
// the size limit rides only a train of its own.
function test_merge_train_order()
{
	$prs = array(
		array('number' => 1900, 'product_lines' => 400, 'docs_only' => false),
		array('number' => 1901, 'product_lines' => 0, 'docs_only' => true),
		array('number' => 1902, 'product_lines' => 1800, 'docs_only' => false),
		array('number' => 1903, 'product_lines' => 20, 'docs_only' => false),
		array('number' => 1904, 'product_lines' => 400, 'docs_only' => false),
		array('number' => 1905, 'product_lines' => 1200, 'docs_only' => false),
	);

	pg_assert_same(array(
		'alone' => array(1901),
		'train' => array(1905, 1903, 1900, 1904),
		'later' => array(1902),
	), merge_train_order($prs));
}

function test_merge_train_order_caps_the_train()
{
	$prs = array();

	for ($i = 1; $i <= MERGE_TRAIN_MAX_PRS + 2; $i++) {
		$prs[] = array('number' => 2000 + $i, 'product_lines' => $i, 'docs_only' => false);
	}

	$order = merge_train_order($prs);
	pg_assert_same(MERGE_TRAIN_MAX_PRS, count($order['train']));
	pg_assert_same(array(2001 + MERGE_TRAIN_MAX_PRS, 2002 + MERGE_TRAIN_MAX_PRS), $order['later']);
}

// PRs within the limit ride longest-waiting first, so a large one under the
// limit is not starved by smaller ones that keep arriving; equal waits
// smaller first, an unknown wait after the known ones.
function test_merge_train_order_small_longest_waiting_first()
{
	$now = strtotime('2026-11-07T17:00:00Z');
	$prs = array(
		array('number' => 1930, 'product_lines' => 20, 'docs_only' => false, 'eligible_since' => $now - 600),
		array('number' => 1931, 'product_lines' => 979, 'docs_only' => false, 'eligible_since' => $now - 10800),
		array('number' => 1932, 'product_lines' => 5, 'docs_only' => false, 'eligible_since' => null),
		array('number' => 1933, 'product_lines' => 818, 'docs_only' => false, 'eligible_since' => $now - 9000),
		array('number' => 1934, 'product_lines' => 100, 'docs_only' => false, 'eligible_since' => $now - 600),
		array('number' => 1935, 'product_lines' => 1500, 'docs_only' => false, 'eligible_since' => $now - 60),
	);

	pg_assert_same(array('alone' => array(), 'train' => array(1935, 1931, 1930, 1934, 1932), 'later' => array(1933)), merge_train_order($prs));

	// The cap keeps the longest-waiting MERGE_TRAIN_MAX_PRS.
	$prs = array();
	$count = MERGE_TRAIN_MAX_PRS + 2;

	for ($i = 1; $i <= $count; $i++) {
		$prs[] = array('number' => 2100 + $i, 'product_lines' => $count + 1 - $i, 'docs_only' => false, 'eligible_since' => $now - (1000 * $i));
	}

	$order = merge_train_order($prs);
	pg_assert_same(array(2100 + $count, 2099 + $count, 2098 + $count), array_slice($order['train'], 0, 3));
	pg_assert_same(MERGE_TRAIN_MAX_PRS, count($order['train']));
	pg_assert_same(array(2102, 2101), $order['later']);
}

// Together the train stays within MERGE_TRAIN_TOTAL_LIMIT product lines: a
// PR that does not fit waits at the head of the next train, while a smaller
// one behind it still rides.
function test_merge_train_order_total_limit()
{
	$now = strtotime('2026-11-07T22:00:00Z');
	$prs = array(
		array('number' => 2201, 'product_lines' => 900, 'docs_only' => false, 'eligible_since' => $now - 5000),
		array('number' => 2202, 'product_lines' => 850, 'docs_only' => false, 'eligible_since' => $now - 4000),
		array('number' => 2203, 'product_lines' => 800, 'docs_only' => false, 'eligible_since' => $now - 3000),
		array('number' => 2204, 'product_lines' => 950, 'docs_only' => false, 'eligible_since' => $now - 2000),
		array('number' => 2205, 'product_lines' => 400, 'docs_only' => false, 'eligible_since' => $now - 1000),
	);

	pg_assert_same(3000, MERGE_TRAIN_TOTAL_LIMIT);
	pg_assert_same(array('alone' => array(), 'train' => array(2201, 2202, 2203, 2205), 'later' => array(2204)), merge_train_order($prs));

	// The next train starts with the one left behind.
	$prs = array($prs[3], array('number' => 2206, 'product_lines' => 990, 'docs_only' => false, 'eligible_since' => $now - 500),
		array('number' => 2207, 'product_lines' => 990, 'docs_only' => false, 'eligible_since' => $now - 300),
		array('number' => 2208, 'product_lines' => 300, 'docs_only' => false, 'eligible_since' => $now - 100));
	pg_assert_same(array('alone' => array(), 'train' => array(2204, 2206, 2207), 'later' => array(2208)), merge_train_order($prs));
}

// With only oversized PRs waiting, the longest-waiting of them is the train.
function test_merge_train_order_oversized_alone()
{
	$prs = array(
		array('number' => 1905, 'product_lines' => 1200, 'docs_only' => false),
		array('number' => 1902, 'product_lines' => 1800, 'docs_only' => false),
	);

	pg_assert_same(array('alone' => array(), 'train' => array(1905), 'later' => array(1902)), merge_train_order($prs));

	$prs[1]['eligible_since'] = 1700000000;
	pg_assert_same(array('alone' => array(), 'train' => array(1902), 'later' => array(1905)), merge_train_order($prs));
}

// A train carries one oversized PR, the longest-waiting, at its head; the
// small PRs fill it within the total limit, and the other oversized PRs wait.
function test_merge_train_order_one_oversized_with_small()
{
	$now = 1700000000;
	$prs = array(
		array('number' => 1910, 'product_lines' => 40, 'docs_only' => false, 'eligible_since' => $now - 60),
		array('number' => 1911, 'product_lines' => 1500, 'docs_only' => false, 'eligible_since' => $now - 3600),
		array('number' => 1912, 'product_lines' => 1100, 'docs_only' => false, 'eligible_since' => $now - 1800),
		array('number' => 1913, 'product_lines' => 1300, 'docs_only' => false, 'eligible_since' => $now - 7200),
		array('number' => 1914, 'product_lines' => 0, 'docs_only' => true, 'eligible_since' => $now - 60),
		array('number' => 1915, 'product_lines' => 900, 'docs_only' => false, 'eligible_since' => $now - 600),
		array('number' => 1916, 'product_lines' => 900, 'docs_only' => false, 'eligible_since' => $now - 300),
	);

	pg_assert_same(array(
		'alone' => array(1914),
		'train' => array(1913, 1915, 1910),
		'later' => array(1916, 1911, 1912),
	), merge_train_order($prs));

	// Equal waits: the smaller oversized PR first.
	$prs[1]['eligible_since'] = $now - 7200;
	$prs[1]['product_lines'] = 1200;
	pg_assert_same(1911, merge_train_order($prs)['train'][0]);
}

// An oversized PR above the total limit rides alone.
function test_merge_train_order_over_the_total_alone()
{
	$prs = array(
		array('number' => 1920, 'product_lines' => 40, 'docs_only' => false, 'eligible_since' => 1700000000),
		array('number' => 1921, 'product_lines' => 3200, 'docs_only' => false, 'eligible_since' => 1699990000),
	);

	pg_assert_same(array('alone' => array(), 'train' => array(1921), 'later' => array(1920)), merge_train_order($prs));
}

// The rows merge_train_build_limits() takes, from number => product lines;
// null lines stand for a docs-only PR.
function merge_train_test_rows(array $lines)
{
	$rows = array();

	foreach ($lines as $number => $count) {
		$rows[] = array('number' => $number, 'product_lines' => (int) $count, 'docs_only' => $count === null);
	}

	return $rows;
}

// --build with named PRs keeps the limits of merge_train_order(), the PRs the
// train already carries counted.
function test_merge_train_build_limits_total()
{
	$limits = merge_train_build_limits(array(), merge_train_test_rows(array(1 => 1000, 2 => 1000, 3 => 1000)), false);
	pg_assert_same(array('allowed' => true, 'carried' => 0, 'total' => 3000, 'over' => 0, 'oversized' => array(), 'fits' => array(1, 2, 3)), $limits, 'exactly the total');

	$limits = merge_train_build_limits(merge_train_test_rows(array(1 => 900, 2 => 800)), merge_train_test_rows(array(3 => 900, 4 => 600, 5 => 400)), false);
	pg_assert_same(array('allowed' => false, 'carried' => 1700, 'total' => 3600, 'over' => 600, 'oversized' => array(), 'fits' => array(3, 5)), $limits, 'a smaller PR behind one that does not fit still fits');

	$limits = merge_train_build_limits(merge_train_test_rows(array(1 => 1000, 2 => 1000, 3 => 990)), merge_train_test_rows(array(4 => 11)), false);
	pg_assert_same(1, $limits['over']);
	pg_assert_same(array(), $limits['fits']);
	pg_assert_false($limits['allowed']);
}

function test_merge_train_build_limits_second_oversized()
{
	$limits = merge_train_build_limits(array(), merge_train_test_rows(array(1 => 1001, 2 => 1100, 3 => 50)), false);
	pg_assert_same(array('allowed' => false, 'carried' => 0, 'total' => 2151, 'over' => 0, 'oversized' => array(1, 2), 'fits' => array(1, 3)), $limits);

	$limits = merge_train_build_limits(merge_train_test_rows(array(1 => 1200)), merge_train_test_rows(array(2 => 1300)), false);
	pg_assert_false($limits['allowed'], 'the first one is in the train already');
	pg_assert_same(array(1, 2), $limits['oversized']);

	pg_assert_true(merge_train_build_limits(merge_train_test_rows(array(1 => 40)), merge_train_test_rows(array(2 => 1300)), false)['allowed'], 'one oversized PR rides with small ones');
	pg_assert_true(merge_train_build_limits(array(), merge_train_test_rows(array(1 => 1000, 2 => 1000)), false)['allowed'], 'the size limit itself is not oversized');
}

// One PR above the total itself rides alone; a docs-only PR adds nothing.
function test_merge_train_build_limits_over_the_total_alone()
{
	$limits = merge_train_build_limits(array(), merge_train_test_rows(array(1 => 3200)), false);
	pg_assert_same(array('allowed' => true, 'carried' => 0, 'total' => 3200, 'over' => 0, 'oversized' => array(1), 'fits' => array(1)), $limits);
	pg_assert_true(merge_train_build_limits(merge_train_test_rows(array(2 => null)), merge_train_test_rows(array(1 => 3200, 3 => null)), false)['allowed'], 'docs-only PRs beside it');

	$limits = merge_train_build_limits(merge_train_test_rows(array(1 => 3200)), merge_train_test_rows(array(2 => 40, 3 => null)), false);
	pg_assert_false($limits['allowed']);
	pg_assert_same(240, $limits['over']);
	pg_assert_same(array(3), $limits['fits']);

	pg_assert_same(array(1), merge_train_build_limits(array(), merge_train_test_rows(array(1 => 40, 2 => 3200)), false)['fits']);
}

// The flag allows the call and keeps the facts; a train over the limits
// already is not a reason to stop a call that adds nothing to it.
function test_merge_train_build_limits_flag_and_nothing_to_add()
{
	$carried = merge_train_test_rows(array(1 => 1500, 2 => 1400));
	$limits = merge_train_build_limits($carried, merge_train_test_rows(array(3 => 826)), true);
	pg_assert_true($limits['allowed']);
	pg_assert_same(726, $limits['over']);
	pg_assert_same(array(1, 2), $limits['oversized']);

	pg_assert_true(merge_train_build_limits(merge_train_test_rows(array(1 => 1500, 2 => 1400, 3 => 826)), array(), false)['allowed']);
}

// After a stop the PRs left pass again: with the merged ones they are the set
// already judged. A carried PR named again after a new push counts once.
function test_merge_train_build_limits_go_on_after_a_stop()
{
	$all = array(1 => 1400, 2 => 700, 3 => null, 4 => 500, 5 => 400);

	for ($done = 0; $done <= 5; $done++) {
		$limits = merge_train_build_limits(merge_train_test_rows(array_slice($all, 0, $done, true)), merge_train_test_rows(array_slice($all, $done, null, true)), false);
		pg_assert_true($limits['allowed'], "$done merged");
		pg_assert_same(3000, $limits['total']);
	}

	$limits = merge_train_build_limits(merge_train_test_rows(array(1 => 1400, 2 => 900)), merge_train_test_rows(array(1 => 1500)), false);
	pg_assert_same(2400, $limits['total']);
	pg_assert_true($limits['allowed']);
}

function test_merge_train_build_command()
{
	pg_assert_same('php tools/merge_train.php --build 12 15', merge_train_build_command(array(12, 15), array()));
	pg_assert_same('php tools/merge_train.php --build 12 --over-limit --no-push', merge_train_build_command(array(12), array('--no-push', '--stack', '--over-limit')));
}

function test_merge_train_build_limits_lines()
{
	$carried = merge_train_test_rows(array(1 => 1200, 2 => 900));
	$named = merge_train_test_rows(array(3 => 1100, 4 => 500, 5 => null));
	$limits = merge_train_build_limits($carried, $named, false);

	pg_assert_same(array(
		'The train would pass its limits; nothing was merged.',
		'  In the train: 2100 product lines (#1 1200, #2 900)',
		'  #3 adds 1100',
		'  #4 adds 500',
		'  #5 adds 0',
		'  Total limit passed: 3700 product lines, 700 over the 3000 a train holds.',
		'  Size limit passed: 2 PRs over 1000 product lines (#1, #3), a train holds one.',
		'Still fits, in this order: php tools/merge_train.php --build 4 5 --no-push',
		'All of them all the same: php tools/merge_train.php --build 3 4 5 --over-limit --no-push',
	), merge_train_build_limits_lines($carried, $named, $limits, array('--no-push')));

	$carried = array();
	$named = merge_train_test_rows(array(1 => 2990, 2 => 20));
	$lines = merge_train_build_limits_lines($carried, $named, merge_train_build_limits($carried, $named, false), array());
	pg_assert_same('  In the train: 0 product lines', $lines[1]);
	pg_assert_same(7, count($lines), 'only the limit that is passed');

	$carried = merge_train_test_rows(array(1 => 2990));
	$named = merge_train_test_rows(array(2 => 20));
	$lines = merge_train_build_limits_lines($carried, $named, merge_train_build_limits($carried, $named, false), array());
	pg_assert_same('None of the named PRs still fits.', $lines[4]);
}

// A ready PR is eligible from its last green check run, a quiet one from an
// hour after its first check run started.
function test_merge_train_eligible_since()
{
	$runs = array(
		array('started_at' => '2026-11-07T00:00:00Z', 'completed_at' => '2026-11-07T00:03:00Z'),
		array('started_at' => '2026-11-07T00:00:05Z', 'completed_at' => '2026-11-07T00:08:00Z'),
	);

	pg_assert_same(strtotime('2026-11-07T00:08:00Z'), merge_train_eligible_since($runs, true));
	pg_assert_same(strtotime('2026-11-07T01:00:00Z'), merge_train_eligible_since($runs, false));
}

function test_merge_train_changelog_section()
{
	$body = "## Summary\nAdds X.\n\n## Changelog\n\n`[NEW] Added bulk matching (n11).` and, for the `[SCHEME]` line, the `x` table.\n\n## Verified by running\nphp tools/test.php\n";
	pg_assert_same("`[NEW] Added bulk matching (n11).` and, for the `[SCHEME]` line, the `x` table.", merge_train_changelog_section($body));

	pg_assert_same('none', merge_train_changelog_section("## Changelog\r\nnone\r\n"), 'last section, CRLF');
	pg_assert_same('', merge_train_changelog_section("## Summary\nNo changelog heading.\n"));
	pg_assert_same('none', merge_train_changelog_section("### Changelog\nnone\n### Overlaps\nnone\n"), 'a deeper heading');
}

function test_merge_train_changelog_entry_new_and_scheme()
{
	$entry = merge_train_changelog_entry("`[NEW] Added bulk matching of marketplace products (n11).` and, for the `[SCHEME]` line, the `marketplace_remote_products` table.");

	pg_assert_same(array('[NEW] Added bulk matching of marketplace products (n11).'), $entry['new']);
	pg_assert_same('the `marketplace_remote_products` table.', $entry['scheme']);
	pg_assert_false($entry['fix']);
	pg_assert_false($entry['security']);
}

// "none" and a mention of another step's line add nothing but the [FIX]
// line a fix needs.
function test_merge_train_changelog_entry_none()
{
	foreach (array('none', 'none (covered by the open version\'s `[FIX]` line)', "Covered by the open version's `[FIX]` line; no `[NEW]` or `[SCHEME]` item.", 'none (covered by the `[NEW]` line of step 1, #1880)') as $section) {
		$entry = merge_train_changelog_entry($section);
		pg_assert_same(array(), $entry['new'], $section);
		pg_assert_same('', $entry['scheme'], $section);
		pg_assert_false($entry['security'], $section);
	}

	pg_assert_true(merge_train_changelog_entry("Covered by the open version's `[FIX]` line.")['fix']);
	pg_assert_true(merge_train_changelog_entry('`[SECURITY]` line')['security']);
	pg_assert_false(merge_train_changelog_entry('')['fix']);
}

function test_merge_train_changelog_entry_plain_new_line()
{
	$entry = merge_train_changelog_entry("[NEW] Added a merge queue.\n[SCHEME] the `order` table");

	pg_assert_same(array('[NEW] Added a merge queue.'), $entry['new']);
	pg_assert_same('the `order` table', $entry['scheme']);
}

function merge_train_test_changelog()
{
	return "  R E L E A S E   N O T E S\n\n==========================================================\n2026.11.0\n[NEW] Added one.\n==========================================================\n2026.10.4\n[FIX] Miscellaneous bug fixes and new features.\n";
}

// [NEW] lines go after the open version's own, then [FIX] and [SECURITY];
// older versions are left alone.
function test_merge_train_changelog_apply()
{
	$entry = array('new' => array('[NEW] Added two.'), 'fix' => true, 'security' => true, 'scheme' => '');

	pg_assert_same(
		"  R E L E A S E   N O T E S\n\n==========================================================\n2026.11.0\n[NEW] Added one.\n[NEW] Added two.\n[FIX] Miscellaneous bug fixes and new features.\n[SECURITY] Implemented various security fixes.\n==========================================================\n2026.10.4\n[FIX] Miscellaneous bug fixes and new features.\n",
		merge_train_changelog_apply(merge_train_test_changelog(), $entry)
	);
}

function test_merge_train_changelog_apply_is_idempotent()
{
	$entry = array('new' => array('[NEW] Added one.'), 'fix' => false, 'security' => false, 'scheme' => '');
	pg_assert_same(merge_train_test_changelog(), merge_train_changelog_apply(merge_train_test_changelog(), $entry));

	$entry = array('new' => array('[NEW] Added two.'), 'fix' => true, 'security' => false, 'scheme' => '');
	$once = merge_train_changelog_apply(merge_train_test_changelog(), $entry);
	pg_assert_same($once, merge_train_changelog_apply($once, $entry));
}

// A new [NEW] line goes before the catch-all lines already there, and the
// [SCHEME] line keeps its place at the end.
function test_merge_train_changelog_apply_keeps_tag_order()
{
	$contents = "==========================================================\r\n2026.11.0\r\n[NEW] Added one.\r\n[FIX] Miscellaneous bug fixes and new features.\r\n[SCHEME] The `x` table is added.\r\n==========================================================\r\n2026.10.4\r\n";
	$entry = array('new' => array('[NEW] Added two.'), 'fix' => true, 'security' => true, 'scheme' => '');

	pg_assert_same(
		"==========================================================\r\n2026.11.0\r\n[NEW] Added one.\r\n[NEW] Added two.\r\n[FIX] Miscellaneous bug fixes and new features.\r\n[SECURITY] Implemented various security fixes.\r\n[SCHEME] The `x` table is added.\r\n==========================================================\r\n2026.10.4\r\n",
		merge_train_changelog_apply($contents, $entry)
	);
}

function test_merge_train_changelog_apply_without_version()
{
	$entry = array('new' => array('[NEW] Added two.'), 'fix' => false, 'security' => false, 'scheme' => '');
	pg_assert_same(false, merge_train_changelog_apply("No versions here.\n", $entry));
}

// After a generator runs, the files of its kind that merged cleanly but were
// rewritten are staged as well as the conflicted ones.
function test_merge_train_generated_changed()
{
	$status = "UU docs/memory/ui/README.md\n M docs/memory/ui/INDEX.md\n M pinegrap/changelog.txt\n?? docs/memory/erp/INDEX.md\nR  docs/memory/a.md -> docs/memory/b/README.md\n M pinegrap/assets/js/pg_dash.min.js\n";

	pg_assert_same(array('docs/memory/ui/README.md', 'docs/memory/ui/INDEX.md', 'docs/memory/erp/INDEX.md'), merge_train_generated_changed($status, 'index'));
	pg_assert_same(array('pinegrap/assets/js/pg_dash.min.js'), merge_train_generated_changed($status, 'script'));
	pg_assert_same(array(), merge_train_generated_changed('', 'index'));
}

// The merging session's waiter tells a running train from a finished one: a
// train with no check run yet, or only the channel report unfinished beside
// a failure, is read the same way a tick reads it.
function test_merge_train_checks_state()
{
	$success = array('name' => 'checks', 'status' => 'completed', 'conclusion' => 'success');
	$failure = array('name' => 'guards', 'status' => 'completed', 'conclusion' => 'failure');
	$running = array('name' => 'guards', 'status' => 'in_progress', 'conclusion' => null);
	$report = array('name' => 'report to the agent channel', 'status' => 'queued', 'conclusion' => null);

	pg_assert_same('green', merge_train_checks_state(array($success, $report)));
	pg_assert_same('red', merge_train_checks_state(array($success, $failure)));
	pg_assert_same('red', merge_train_checks_state(array($failure, $report)), 'the report job does not keep a failure running');
	pg_assert_same('running', merge_train_checks_state(array($success, $running)));
	pg_assert_same('running', merge_train_checks_state(array($failure, $running)), 'a failure while another run goes on');
	pg_assert_same('running', merge_train_checks_state(array()), 'CI has not started');
	pg_assert_same('running', merge_train_checks_state(array($report)), 'only the report job');
}

// A tick lands or fixes a finished train, ends quietly while every train
// runs, and builds only when no train is open.
function test_merge_train_wait_state_trains()
{
	$running = array('number' => 12, 'sha' => 'aaa', 'state' => 'running');
	$green = array('number' => 15, 'sha' => 'bbb', 'state' => 'green');
	$red = array('number' => 9, 'sha' => 'ccc', 'state' => 'red');
	$eligible = array(array('number' => 20, 'sha' => 'ddd'));

	pg_assert_same('', merge_train_wait_state(array($running), $eligible), 'a running train holds the build');
	pg_assert_same('train #15 bbb green', merge_train_wait_state(array($running, $green), $eligible));
	pg_assert_same('train #9 ccc red; train #15 bbb green', merge_train_wait_state(array($green, $red), array()), 'number order');
}

function test_merge_train_wait_state_build()
{
	pg_assert_same('', merge_train_wait_state(array(), array()), 'nothing to do');
	pg_assert_same(
		'build #7 abc; build #31 def',
		merge_train_wait_state(array(), array(array('number' => 31, 'sha' => 'def'), array('number' => 7, 'sha' => 'abc')))
	);
	pg_assert_same('build #7 new', merge_train_wait_state(array(), array(array('number' => 7, 'sha' => 'new'))), 'a new push is a new state');
}

// The session is woken for work only, and not again for a state it chose to
// leave as it was.
function test_merge_train_wait_key_and_wakes()
{
	$key = merge_train_wait_key('build #7 abc');

	pg_assert_same('', merge_train_wait_key(''));
	pg_assert_same(1, preg_match('/^[0-9a-f]{12}$/', $key));
	pg_assert_same($key, merge_train_wait_key('build #7 abc'), 'the same state, the same key');
	pg_assert_false($key === merge_train_wait_key('build #7 abd'));
	pg_assert_false(merge_train_wait_wakes('', ''), 'nothing to act on');
	pg_assert_false(merge_train_wait_wakes('', $key), 'the old state is gone');
	pg_assert_true(merge_train_wait_wakes($key, ''));
	pg_assert_false(merge_train_wait_wakes($key, $key), 'the state it woke on last time');
	pg_assert_true(merge_train_wait_wakes(merge_train_wait_key('build #7 abd'), $key));
}

function test_merge_train_wait_settings()
{
	$defaults = merge_train_wait_settings(array());

	pg_assert_same(array('since' => '', 'interval' => 120, 'timeout' => 3300, 'error' => ''), $defaults);

	$set = merge_train_wait_settings(array('--since=0123456789ab', '--interval=60', '--timeout=600'));
	pg_assert_same('0123456789ab', $set['since']);
	pg_assert_same(60, $set['interval']);
	pg_assert_same(600, $set['timeout']);
	pg_assert_same('', $set['error']);

	pg_assert_same(30, merge_train_wait_settings(array('--interval=5'))['interval'], 'the interval floor');
	pg_assert_same('', merge_train_wait_settings(array('--since='))['since'], 'an empty key');
	pg_assert_false(merge_train_wait_settings(array('--since=xyz'))['error'] === '', 'not a key');
	pg_assert_false(merge_train_wait_settings(array('--timeout=0'))['error'] === '', 'no time');
	pg_assert_false(merge_train_wait_settings(array('--interval=1m'))['error'] === '', 'not a number');
	pg_assert_false(merge_train_wait_settings(array('--after=3'))['error'] === '', 'an unknown option');
}

// A train whose CI never started wakes the session after half an hour
// instead of reading as running for ever.
function test_merge_train_train_state_stuck()
{
	$now = 1800000000;
	$report = array('name' => 'report to the agent channel', 'status' => 'queued', 'conclusion' => null);
	$running = array('name' => 'guards', 'status' => 'in_progress', 'conclusion' => null);

	pg_assert_same('running', merge_train_train_state(array(), $now - 600, $now), 'ten minutes after the push');
	pg_assert_same('stuck', merge_train_train_state(array(), $now - 1800, $now));
	pg_assert_same('stuck', merge_train_train_state(array($report), $now - 3600, $now), 'only the report job');
	pg_assert_same('running', merge_train_train_state(array($running), $now - 7200, $now), 'a run that started is not stuck');
	pg_assert_same('running', merge_train_train_state(array(), 0, $now), 'no commit time');
	pg_assert_same('green', merge_train_train_state(array(array('name' => 'checks', 'status' => 'completed', 'conclusion' => 'success')), $now - 7200, $now));
	pg_assert_same('train #4 abc stuck', merge_train_wait_state(array(array('number' => 4, 'sha' => 'abc', 'state' => 'stuck')), array()));
}

// The PRs of a train and the heads they were merged with, from its log.
function test_merge_train_taken_heads()
{
	$log = "aaa1 bbb1|[fix] #5 - A title (#12)\r\naaa2 bbb2|Another (#13)\naaa3|A bot's squash (#14)\naaa4|Rebuild the bundles\n";
	pg_assert_same(array(12 => 'bbb1', 13 => 'bbb2', 14 => ''), merge_train_taken_heads($log));
	pg_assert_same(array(), merge_train_taken_heads(''));
}

function test_merge_train_changed_since_it_was_taken()
{
	$pr = array('head' => array('sha' => str_repeat('a', 40)), 'draft' => false);

	pg_assert_same('', merge_train_changed_since(str_repeat('a', 40), $pr, false));
	pg_assert_same('', merge_train_changed_since('', $pr, false), 'a squash names no head');
	pg_assert_same('is no longer open', merge_train_changed_since(str_repeat('a', 40), null, false));
	pg_assert_same('its head moved from bbbbbbbbbb to aaaaaaaaaa', merge_train_changed_since(str_repeat('b', 40), $pr, false));
	pg_assert_same('it went back to draft, its ready label was taken off', merge_train_changed_since(str_repeat('a', 40), array('draft' => true) + $pr, true));
}

// A PR that never had the label rides after a quiet hour; one whose label was
// taken off does not.
function test_merge_train_label_taken_off()
{
	$on = array('event' => 'labeled', 'label' => array('name' => 'ready'));
	$off = array('event' => 'unlabeled', 'label' => array('name' => 'ready'));
	$other = array('event' => 'unlabeled', 'label' => array('name' => 'bug'));

	pg_assert_same(array(false, false, true, false, true), array_map('merge_train_label_taken_off', array(array(), array($other), array($on, $off), array($on, $off, $on), array($on, $off, $other, array('event' => 'closed')))));
}
