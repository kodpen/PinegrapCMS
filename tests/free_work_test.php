<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of tools/free_work.php: which lines of a plan file
 * are steps, when a step is done, which open PR holds it, and which plans
 * are shelved or low priority, each plan's priority and the listing's order.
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
require_once(dirname(__DIR__) . '/tools/free_work.php');

function test_free_work_plan_name_from_claim_or_file_name()
{
	pg_assert_same('appointment-booking', free_work_plan_name('docs/memory/plans/appointment-booking-steps-2.md', 'Steps BK6-BK10 of plans/appointment-booking.md; claim as [plan:appointment-booking] BK<n>'));
	pg_assert_same('table-driver', free_work_plan_name('docs/memory/plans/table-driver-steps.md', 'Steps of the table driver'));
	pg_assert_same('activitypub', free_work_plan_name('docs/memory/plans/activitypub.md', 'Plan (owner 2026-11-02): the site as a Fediverse actor'));
}

function test_free_work_steps_skip_order_sections()
{
	$text = "---\nname: x-steps\n---\n\n## Which run side by side?\n- AP1 alone, then AP2 and AP3 together.\n\n"
		. "## Which steps are there?\n- AP1 (M) Actor. `done` (#6378).\n\n- **AP2** (M) Inbox.\n  - detail line\n\n"
		. "## In what order?\n- AP2 first.\n";
	$steps = free_work_steps($text);

	pg_assert_same(array(array('AP1', '(M) Actor. `done` (#6378).'), array('AP2', '(M) Inbox.')), $steps);
}

function test_free_work_steps_without_a_steps_heading()
{
	$text = "## What is left?\n- X2 Returns read and moves: PR #5925.\n- X4 Users read.\n- X1a, X1b: PRs #1, #2.\n- GIF89a : one palette.\n";
	$steps = free_work_steps($text);

	pg_assert_same(array('X2', 'X4'), array_column($steps, 0));
}

function test_free_work_steps_with_numbered_ids()
{
	$text = "## Which steps are there?\n- 1 Done (#7468). Data: `parts.php`.\n\n- 5 Volunteers: `volunteer.php`.\n\n"
		. "- 20-25, 390x844 (E1b): the phone layout.\n- 2026-10-19: open this later.\n\n"
		. "## Steps (claim as `[plan:x] <n> — <topic>`; each waits for the one before it)\n- 3 (done, #7501): `tours.php`.\n\n"
		. "- 4: `mail.php` and `bookings.php`; test.\n- E20 (S) Close-out.\n- **12a** Bold one.\n\n"
		. "## What is there already?\n- 22 start events: orders.\n";
	$steps = free_work_steps($text);

	pg_assert_same(array(
		array('1', 'Done (#7468). Data: `parts.php`.'),
		array('5', 'Volunteers: `volunteer.php`.'),
		array('3', '(done, #7501): `tours.php`.'),
		array('4', '`mail.php` and `bookings.php`; test.'),
		array('E20', '(S) Close-out.'),
		array('12a', 'Bold one.'),
	), $steps);

	pg_assert_true(free_work_step_done($steps[0][1]));
	pg_assert_false(free_work_step_done($steps[1][1]));
	pg_assert_true(free_work_step_done($steps[2][1]));
	pg_assert_false(free_work_step_done($steps[3][1]));
}

function test_free_work_steps_numbered_ids_need_a_steps_heading()
{
	pg_assert_same(array(), free_work_steps("## What is left?\n- 409 panel files.\n- 201 with the order.\n"));
}

function test_free_work_holder_numbered_step()
{
	$titles = array(7540 => '[plan:design-template-charity] 5 — volunteers', 7541 => '[plan:design-template-travel] 4-5 — bookings and enquiries');

	pg_assert_same(7540, free_work_holder('design-template-charity', '5', $titles));
	pg_assert_same(0, free_work_holder('design-template-charity', '6', $titles));
	pg_assert_same(7541, free_work_holder('design-template-travel', '5', $titles));
	pg_assert_same(0, free_work_holder('design-template-travel', '7540', $titles));
	pg_assert_same(0, free_work_holder('design-template-gym', '8', array(7542 => '[plan:design-template-gym] 3 — trainers on Bootstrap 5.3.8')));
	pg_assert_same(7542, free_work_holder('design-template-gym', '3', array(7542 => '[plan:design-template-gym] 3 — trainers on Bootstrap 5.3.8')));
}

function test_free_work_step_done_forms()
{
	foreach (array('(M) Actor. `done` (#6378).', '(S) API. After BK3. Done in #6377.', '(M) Keyframes. Done (#6290).', '(M) Model. Done in PR #6156.', 'Returns read: PR #5925.', 'zones: PRs #5377, #5491.', 'to M4 are done; what is left') as $line) {
		pg_assert_true(free_work_step_done($line), $line);
	}

	foreach (array('(M) Replies as comments. After AP2 and AP3.', 'Users write (#5237): `free` once X4 has landed.', '(S) Close-out. After PX1-PX7.') as $line) {
		pg_assert_false(free_work_step_done($line), $line);
	}
}

function test_free_work_holder_matches_plan_and_whole_id()
{
	$titles = array(
		6465 => '[plan:activitypub] AP3 — publishing and the outbox queue',
		6224 => '[plan:appointment-booking] BK4 — booking widget (1/2)',
		6307 => '[plan:audiences] AU4b — rows the recompute cannot reach',
	);

	pg_assert_same(6465, free_work_holder('activitypub', 'AP3', $titles));
	pg_assert_same(0, free_work_holder('activitypub', 'AP4', $titles));
	pg_assert_same(0, free_work_holder('appointment-booking', 'BK1', $titles));
	pg_assert_same(0, free_work_holder('audiences', 'AU4', $titles));
	pg_assert_same(6307, free_work_holder('audiences', 'AU4b', $titles));
	pg_assert_same(0, free_work_holder('store-credit', 'BK4', $titles));
}

function test_free_work_shelved_by_description_or_file_name()
{
	pg_assert_true(free_work_shelved('DRAFT, not to be started (owner, 2026-10-29): a Workspace channel'));
	pg_assert_true(free_work_shelved('Plan (approved 2026-10-19, watch list): visitor-facing AI assistant'));
	pg_assert_true(free_work_shelved('Team-device API work', 'docs/memory/plans/mobile-api-shelved.md'));
	pg_assert_false(free_work_shelved('Plan (owner 2026-11-02): appointments with real time slots', 'docs/memory/plans/appointment-booking.md'));
}

function test_free_work_low_priority_for_design_templates_or_by_description()
{
	pg_assert_true(free_work_low_priority('docs/memory/plans/design-template-zoo.md', 'Plan: the Zoo and Aquarium design template (pinegrap-zoo)'));
	pg_assert_true(free_work_low_priority('design-template-own-looks-order.md', 'Order of the polishing round after Launch'));
	pg_assert_true(free_work_low_priority('docs/memory/plans/sample-data.md', 'Plan (low priority): more sample rows'));
	pg_assert_false(free_work_low_priority('docs/memory/plans/agent-channel.md', 'Plan (owner 2026-11-06): agents in the Workspace channel'));
	pg_assert_false(free_work_low_priority('docs/memory/plans/flows-next.md', 'Plan (owner 2026-11-05): ready templates for flows'));
}

function test_free_work_cut_keeps_short_lines_and_cuts_long_ones()
{
	pg_assert_same('short line', free_work_cut("short\n line"));
	pg_assert_same(str_repeat('ğ', 9) . '…', free_work_cut(str_repeat('ğ', 20), 10));
}

function test_free_work_steps_nested_and_continued_lines()
{
	$text = "## Which steps are there?\n- A3 (M, schema) Registry. After A2.\n  - A3 `done` (#8038): tables.\n  - A3b (M) after A3: the picker.\n"
		. "- V (visual pass). One step per screen group.\n  - Every V step: the screen beside its picture.\n  - V3 (M) pictures 05-11.\n\n"
		. "2. TD2 (L) After TD1. Browser core.\n   Cut in two: TD2a (#6246) the core; TD2b done (#6304): the Pages list.\n\n"
		. "6. TD14 (M) After every other step. Cut in two: TD14a (#7392); TD14b (open).\n";
	$steps = free_work_steps($text);

	pg_assert_same(array('A3', 'A3b', 'V3', 'TD2', 'TD14'), array_column($steps, 0));
	pg_assert_true(free_work_step_done($steps[0][1]));
	pg_assert_false(free_work_step_done($steps[1][1]));
	pg_assert_true(free_work_step_done($steps[3][1]));
	pg_assert_false(free_work_step_done($steps[4][1]));
}

function test_free_work_steps_done_list_and_word()
{
	$text = "## Which steps?\n- Done: N1 #4692, V2 #6263, N10d #6464.\n- N10d (S) Week card.\n- N15 (S) New card.\n";

	pg_assert_same(array('N15'), array_column(free_work_steps($text), 0));
	pg_assert_true(free_work_step_done('(M) After TD9. Cut in two: TD10a (#6584); TD10b (#6616). TD10 done. Commerce lists.'));
}

function test_free_work_steps_next_part_of_a_several_pr_step()
{
	$text = "## Which steps?\n- D4 (S) Lazy checks. Done (#8091).\n- D5 (M, several PRs) Parts. One PR per part. Done: part 1 (#8112), part 2 (#8131). Next: part 3, the code view, then fonts.\n";
	$steps = free_work_steps($text);

	pg_assert_same(array('D4', 'D5 part 3'), array_column($steps, 0));
	pg_assert_false(free_work_step_done($steps[1][1]));
}

function test_free_work_steps_skip_a_section_beside_another_plan()
{
	$text = "## How does it fit beside designer-performance-and-publish?\n- D5 (parts) keeps the family files bundled.\n\n## Launch\n- L1 (M) Done (#8052).\n- L4 (M) More.\n";

	pg_assert_same(array('L1', 'L4'), array_column(free_work_steps($text), 0));
}

function test_free_work_step_blocked_owner_work_and_free_marks()
{
	pg_assert_true(free_work_step_blocked("(S, `.github/`, owner's machine) Release packages.", ''));
	pg_assert_true(free_work_step_blocked("(S, the owner's public keys) Keys.", ''));
	pg_assert_false(free_work_step_blocked('(M) Risk tiers. After A4.', ''));

	$plan = "- S under 400. The holder marks lines `free`.\n";
	pg_assert_false(free_work_step_blocked('(M) Demux and decode. Part `video`. `free`.', $plan));
	pg_assert_true(free_work_step_blocked('(M) The video layer.', $plan));
}

function test_free_work_sequential_plans()
{
	pg_assert_true(free_work_sequential("## Steps (claim as `[plan:x] <n> — <topic>`; each waits for the one before it, Working mode 1)\n"));
	pg_assert_false(free_work_sequential("## Which steps are there?\n- All eight run side by side.\n"));
}

function test_free_work_own_looks_next_step_per_template()
{
	$text = "## How does a template's polishing go?\n- Step `<id>-1`: its blocks. Step `<id>-2`: home rebuilt on it.\n\n"
		. "## In which order, and why?\n0. G1, G2 (after L1): general blocks. Done in one PR (#8082).\n"
		. "1. Built on the shared builders (`\$story_band`, `\$framed`): they look alike. Most builders first: wedding, photo, school.\n"
		. "4. Templates that already have a family: news, magazine (one step each: motion), forum.\n"
		. "- Wedding: `-1` ([[designer-blocks-wedding]], #8167) done.\n\n"
		. "## Where do the open template plans come?\n- Skiresort: `skiresort-1` (its family) done (#8050); it needs no `-2`.\n"
		. "- Coworking: `-1` ([[a]]) and `-2` ([[b]]) done (#8113, #8127).\n"
		. "- Pharmacy: `-1` ([[designer-blocks-pharmacy]], #8160) done; `-2` places it on home.\n";

	pg_assert_same(array(
		array('wedding-2', true),
		array('pharmacy-2', true),
		array('photo-1', false),
		array('school-1', false),
		array('news-1', false),
		array('magazine-1', false),
		array('forum-1', false),
	), free_work_own_looks($text));
	pg_assert_same(array(), free_work_own_looks("## Which steps are there?\n- A1 (S) One.\n"));
}

function test_free_work_priority_line_only_in_the_frontmatter()
{
	pg_assert_same(9, free_work_priority_line("---\nname: x\ndescription: y\npriority: 9\n---\n\n## Why?\n"));
	pg_assert_same(null, free_work_priority_line("---\nname: x\ndescription: y\n---\n\npriority: 9\n"));
	pg_assert_same(null, free_work_priority_line("no frontmatter\npriority: 9\n"));
}

function test_free_work_priority_default_rule()
{
	pg_assert_same(2, free_work_priority_default('docs/memory/plans/design-template-zoo.md', 'Plan (owner 2026-11-07): the Zoo template'));
	pg_assert_same(2, free_work_priority_default('panel-old-screens-census-site.md', 'Census LM1b of old panel screens'));
	pg_assert_same(2, free_work_priority_default('report-screens.md', 'Plan (owner 2026-11-10): report screens'));
	pg_assert_same(6, free_work_priority_default('cart-recovery.md', 'Plan (owner 2026-11-15, poll 50): recovered carts'));
	pg_assert_same(FREE_WORK_PRIORITY_UNRATED, free_work_priority_default('marketplace-x.md', 'Plan (approved 2026-10-19): Trendyol'));
	pg_assert_same(FREE_WORK_PRIORITY_UNRATED, free_work_priority_default('erp-leftovers.md', 'Open ERP work (owner asked)'));
}

function test_free_work_priorities_steps_files_follow_their_plan()
{
	$files = array(
		'panel-old-screens-census-site-forms.md' => array('Census LM1b (S3)', ''),
		'panel-old-screens-census-site.md' => array('Census LM1b', ''),
		'panel-old-screens.md' => array('Plan (owner 2026-11-15): old screens', "---\nname: panel-old-screens\npriority: 3\n---\n"),
		'cart-recovery-steps.md' => array('Steps of cart-recovery', ''),
		'cart-recovery.md' => array('Plan (owner 2026-11-15)', "---\nname: cart-recovery\npriority: 10\n---\n"),
		'cart-recovery-census.md' => array('Census', "---\nname: cart-recovery-census\npriority: 5\n---\n"),
		'agent-channel-trial.md' => array('Live trial', ''),
		'agent-channel.md' => array('Plan (owner 2026-11-06)', ''),
		'storefront-api-errors.md' => array('Design note', ''),
	);
	$priorities = free_work_priorities($files);

	pg_assert_same(3, $priorities['panel-old-screens-census-site-forms.md']);
	pg_assert_same(3, $priorities['panel-old-screens-census-site.md']);
	pg_assert_same(10, $priorities['cart-recovery-steps.md']);
	pg_assert_same(5, $priorities['cart-recovery-census.md']);
	pg_assert_same(6, $priorities['agent-channel-trial.md']);
	pg_assert_same(FREE_WORK_PRIORITY_UNRATED, $priorities['storefront-api-errors.md']);
}

function test_free_work_plan_order_by_priority_then_date()
{
	$plans = array(
		'look' => array(2, '2026-10-01'),
		'late-request' => array(6, '2026-11-15'),
		'security' => array(9, '2026-11-15'),
		'undated' => array(6, ''),
		'early-request' => array(6, '2026-11-02'),
	);

	pg_assert_same(array('security', 'early-request', 'late-request', 'undated', 'look'), free_work_plan_order($plans));
	pg_assert_same('2026-10-19', free_work_first_date('Plan (approved 2026-10-19; started 2026-11-15)'));
	pg_assert_same('', free_work_first_date('Census'));
}

function test_free_work_holder_matches_a_steps_file_tag()
{
	$titles = array(
		10860 => '[plan:assistants-settings-tidy-steps] AT2 — Claude\'s row and its set-up drawer',
		10822 => '[plan:ai-guide-steps-2] AG9 — the budget',
		10863 => '[plan:channel-documents-steps] KD2 — the card and its windows',
	);

	pg_assert_same(10860, free_work_holder('assistants-settings-tidy', 'AT2', $titles));
	pg_assert_same(10860, free_work_holder('assistants-settings-tidy-steps', 'AT2', $titles));
	pg_assert_same(10822, free_work_holder('ai-guide', 'AG9', $titles));
	pg_assert_same(10863, free_work_holder('channel-documents', 'KD2', $titles));
	pg_assert_same(0, free_work_holder('assistants-settings', 'AT2', $titles));
	pg_assert_same(0, free_work_holder('channel-documents', 'KD3', $titles));
}

// A title that names the steps file with its ending, as the claim rule
// writes it ("[plan:<plan file name>]"), holds the step all the same.
function test_free_work_holder_reads_a_tag_with_the_file_ending()
{
	$titles = array(13568 => '[plan:flows-assist-box-steps-4.md] AB10 — Limits and approval tab');

	pg_assert_same(13568, free_work_holder('flows-assist-box', 'AB10', $titles));
	pg_assert_same(0, free_work_holder('flows-assist', 'AB10', $titles));

	$landed = free_work_landed(array('[plan:flows-assist-box-steps-3.md] AB7 — schema and site settings reader (#13482)'));

	pg_assert_same(array(13482 => '[plan:flows-assist-box-steps-3.md] AB7 — schema and site settings reader'), $landed);
	pg_assert_same(13482, free_work_holder('flows-assist-box', 'AB7', $landed));
}

function test_free_work_landed_steps_from_the_log()
{
	$landed = free_work_landed(array(
		'[plan:channel-documents-steps] KD3 — the agent\'s name (#10797)',
		'[iş] Counter sale: the stock limit counts the sale\'s location (#10848)',
		'Merge train 20261120-2105',
		'[plan:ad-conversions] SC2 — Meta Conversions API (#10812)',
	));

	pg_assert_same(array(10797 => '[plan:channel-documents-steps] KD3 — the agent\'s name', 10812 => '[plan:ad-conversions] SC2 — Meta Conversions API'), $landed);
	pg_assert_same(10797, free_work_holder('channel-documents', 'KD3', $landed));
	pg_assert_same(0, free_work_holder('channel-documents', 'KD3b', $landed));
	pg_assert_same(10812, free_work_holder('ad-conversions', 'SC2', $landed));
}

// A git command run in $dir with a fixed identity and, when given, a fixed
// commit date; false when it fails. $args is a list of arguments, no shell.
function pg_free_work_git($dir, array $args, $date = '')
{
	$env = ($date !== '') ? array('GIT_AUTHOR_DATE' => $date, 'GIT_COMMITTER_DATE' => $date) : array();

	return free_work_git(array_merge(array('-C', $dir, '-c', 'user.name=Test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false'), $args), $env) !== null;
}

// Removes $dir and everything in it, git's read-only object files included.
function pg_free_work_rmdir($dir)
{
	if (is_link($dir) || is_file($dir)) {
		@chmod($dir, 0666);
		@unlink($dir);

		return;
	}

	if (!is_dir($dir)) {
		return;
	}

	foreach ((array) scandir($dir) as $name) {
		if ($name !== '.' && $name !== '..') {
			pg_free_work_rmdir($dir . DIRECTORY_SEPARATOR . $name);
		}
	}

	@rmdir($dir);
}

function test_free_work_landed_pr_older_than_sixty_days_counts()
{
	$source = sys_get_temp_dir() . '/pg-free-work-src-' . getmypid();
	$mirror = sys_get_temp_dir() . '/pg-free-work-mirror-' . getmypid() . '.git';
	pg_free_work_rmdir($source);
	pg_free_work_rmdir($mirror);
	mkdir($source);

	$old = gmdate('Y-m-d\TH:i:s\Z', time() - 200 * 86400);
	$made = pg_free_work_git($source, array('init', '-q', '-b', 'development'))
		&& pg_free_work_git($source, array('commit', '-q', '--allow-empty', '-m', '[plan:old-plan] OP1 — first step (#9001)'), $old)
		&& pg_free_work_git($source, array('commit', '-q', '--allow-empty', '-m', 'Merge train 20261120-2105'));

	if (!$made) {
		pg_free_work_rmdir($source);
		pg_assert_true(false, 'git could not make the test repository');

		return;
	}

	// The clone's own history: the PR of 200 days ago is landed.
	$landed = free_work_landed((array) free_work_log_subjects($source, 'development'));
	pg_assert_same(9001, free_work_holder('old-plan', 'OP1', $landed));
	pg_assert_same(0, free_work_holder('old-plan', 'OP2', $landed));

	// The commits-only mirror: made, then brought up to date.
	$ref = free_work_history_mirror(free_work_file_url($source), $mirror);
	pg_assert_same('refs/heads/development', $ref);
	pg_assert_same(9001, free_work_holder('old-plan', 'OP1', free_work_landed((array) free_work_log_subjects($mirror, (string) $ref))));

	pg_free_work_git($source, array('commit', '-q', '--allow-empty', '-m', '[plan:old-plan] OP2 — second step (#9002)'));
	pg_assert_same('refs/heads/development', free_work_history_mirror(free_work_file_url($source), $mirror));
	$landed = free_work_landed((array) free_work_log_subjects($mirror, 'refs/heads/development'));
	pg_assert_same(9001, free_work_holder('old-plan', 'OP1', $landed));
	pg_assert_same(9002, free_work_holder('old-plan', 'OP2', $landed));

	pg_assert_same(null, free_work_log_subjects($source, 'no-such-branch'));

	pg_free_work_rmdir($source);
	pg_free_work_rmdir($mirror);
}

// The git command line is started without a shell, so it carries nothing
// only a POSIX shell or only cmd.exe understands.
function test_free_work_git_command_has_no_shell_syntax()
{
	$args = array('-C', 'C:\\Users\\Test User\\AppData\\Local\\Temp\\pg-src', 'log', '--format=%s', 'say "hi" 100% !now', '--');

	// escapeshellarg() quotes for cmd.exe when PHP runs on Windows, so the
	// POSIX line is compared on a POSIX system only.
	if (DIRECTORY_SEPARATOR === '/') {
		pg_assert_same('git \'-C\' \'log\'', free_work_git_command(array('-C', 'log'), false));
	}

	pg_assert_same('git "-C" "C:\\Users\\Test User\\AppData\\Local\\Temp\\pg-src" "log" "--format=%s" "say \\"hi\\" 100% !now" "--"', free_work_git_command($args, true));
	pg_assert_same('"a\\\\"', free_work_windows_arg('a\\'));

	foreach (array(false, true) as $windows) {
		$command = free_work_git_command($args, $windows);

		foreach (array('/dev/null', '>', '2>', '&&', 'GIT_', ' cd ') as $posix) {
			pg_assert_false(strpos($command, $posix) !== false, $posix);
		}
	}
}

function test_free_work_file_url()
{
	pg_assert_same('file:///tmp/pg-src', free_work_file_url('/tmp/pg-src'));
	pg_assert_same('file:///C:/Users/Test User/Temp/pg-src', free_work_file_url('C:\\Users\\Test User\\Temp\\pg-src'));
}

function test_free_work_steps_skip_notes_on_a_step()
{
	$text = "## Which steps are there?\n- CX9 AI providers, after CX2 has landed.\n- CX9 done in two: CX9a #10470, CX9b #10493.\n"
		. "- P9 (M, the next open version, #3205) Remove the api2 client.\n- P9 keeps the switch line.\n- P9 tests: `output_test.php`.\n"
		. "- OS1 census: `plans/office-own-code-os1-census.md`.\n- AG13 (M) The report.\n  - AG13b (the report) follows in its own PR.\n"
		. "- 4 (done, #7501): `tours.php`.\n";

	$steps = free_work_steps($text);

	pg_assert_same(array('CX9', 'P9', 'AG13', '4'), array_column($steps, 0));
	pg_assert_true(free_work_step_done($steps[0][1]));
	pg_assert_false(free_work_step_done($steps[1][1]));
	pg_assert_false(free_work_step_done($steps[2][1]));
}

// A step landed under another name of its plan's family (a part's file or
// the parent plan) is landed; a plan that only shares the first words of
// its name, or a deleted one, is no relative.
function test_free_work_holder_reads_a_tag_of_the_same_family()
{
	$names = array('assistant-reach', 'assistant-reach-records', 'assistant-talk', 'assistant-talk-apply-all', 'assistants-settings-tidy', 'cryptography-strengthening', 'cryptography-strengthening-sealed');

	pg_assert_same(array('assistant-reach-records'), free_work_related('assistant-reach', $names));
	pg_assert_same(array('assistant-talk'), free_work_related('assistant-talk-apply-all', $names));
	pg_assert_same(array('cryptography-strengthening'), free_work_related('cryptography-strengthening-sealed', $names));
	pg_assert_same(array(), free_work_related('assistant', array('assistants-settings-tidy')));

	$landed = free_work_landed(array(
		'[plan:assistant-reach-records] AR7 — an order marked as shipped from a change card (#15780)',
		'[plan:assistant-talk] AT15 — proposals decided together (#15755)',
		'[plan:cryptography-strengthening] CS7 — card numbers in the authenticated form (#15807)',
	));

	pg_assert_same(15780, free_work_holder('assistant-reach', 'AR7', $landed, free_work_related('assistant-reach', $names)));
	pg_assert_same(0, free_work_holder('assistant-reach', 'AR7', $landed));
	pg_assert_same(15755, free_work_holder('assistant-talk-apply-all', 'AT15', $landed, free_work_related('assistant-talk-apply-all', $names)));
	pg_assert_same(15807, free_work_holder('cryptography-strengthening-sealed', 'CS7', $landed, free_work_related('cryptography-strengthening-sealed', $names)));
	pg_assert_same(0, free_work_holder('cryptography-strengthening-sealed', 'CS8', $landed, free_work_related('cryptography-strengthening-sealed', $names)));
	pg_assert_same(0, free_work_holder('assistants-settings-tidy', 'AT15', $landed, free_work_related('assistants-settings-tidy', $names)));
}
