<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the branch guards of tools/check_pr.php: reading git's log and
 * numstat output, the trailer and author checks, the branches that skip
 * them, the files no branch may change, the product-line count and the
 * "Screen check" section of a pull request's body and the @ words of a
 * commit message or a text about to be sent.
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
require_once(dirname(__DIR__) . '/tools/check_pr.php');

function check_pr_test_commit($author, $committer, $message)
{
	return array('id' => str_repeat('a', 40), 'author' => $author, 'committer' => $committer, 'message' => $message);
}

// One record per commit, fields split by 0x1f and records ended by 0x1e and
// git's newline; the message keeps its own newlines.
function test_check_pr_parse_log()
{
	$id1 = str_repeat('1', 40);
	$id2 = str_repeat('2', 40);
	$output = "$id1\x1fErdal Güral\x1ferdaltyy@gmail.com\x1fGitHub\x1fnoreply@github.com\x1fMerge branch 'development'\n\nBody\n\x1e\n"
		. "$id2\x1fClaude\x1fnoreply@anthropic.com\x1fClaude\x1fnoreply@anthropic.com\x1fFix\x1e\n";

	pg_assert_same(array(
		array('id' => $id1, 'author' => 'Erdal Güral <erdaltyy@gmail.com>', 'committer' => 'GitHub <noreply@github.com>', 'message' => "Merge branch 'development'\n\nBody\n"),
		array('id' => $id2, 'author' => 'Claude <noreply@anthropic.com>', 'committer' => 'Claude <noreply@anthropic.com>', 'message' => 'Fix'),
	), check_pr_parse_log($output));

	pg_assert_same(array(), check_pr_parse_log(''));
}

function test_check_pr_commit_by_erdal_passes()
{
	$commit = check_pr_test_commit('Erdal Güral <erdaltyy@gmail.com>', 'Erdal Güral <erdaltyy@gmail.com>', "Add the guard\n\nWhy it is needed.\n");
	pg_assert_same(array(), check_pr_commit_problems($commit, true));
}

// GitHub commits a web UI merge or "Update branch" for the signed-in account.
function test_check_pr_github_committer_passes_with_erdal_as_author()
{
	$commit = check_pr_test_commit('Erdal Güral <erdaltyy@gmail.com>', 'GitHub <noreply@github.com>', "Merge branch 'development' into feature/x\n");
	pg_assert_same(array(), check_pr_commit_problems($commit, true));

	$commit = check_pr_test_commit('claude1 <claude1@kodpen.com>', 'GitHub <noreply@github.com>', "Merge branch 'development' into feature/x\n");
	pg_assert_same(array('author is claude1 <claude1@kodpen.com>, not Erdal Güral <erdaltyy@gmail.com>'), check_pr_commit_problems($commit, true));
}

function test_check_pr_wrong_author_and_committer_fail()
{
	$commit = check_pr_test_commit('Claude <noreply@anthropic.com>', 'Claude <noreply@anthropic.com>', "Merge branch 'development'\n");

	pg_assert_same(array(
		'author is Claude <noreply@anthropic.com>, not Erdal Güral <erdaltyy@gmail.com>',
		'committer is Claude <noreply@anthropic.com>, not Erdal Güral <erdaltyy@gmail.com>',
	), check_pr_commit_problems($commit, true));

	// The name and the e-mail address both count.
	$commit = check_pr_test_commit('Erdal Güral <erdal@example.com>', 'Erdal Güral <erdaltyy@gmail.com>', 'Fix');
	pg_assert_same(1, count(check_pr_commit_problems($commit, true)));

	$commit = check_pr_test_commit('Erdal Gural <erdaltyy@gmail.com>', 'Erdal Güral <erdaltyy@gmail.com>', 'Fix');
	pg_assert_same(1, count(check_pr_commit_problems($commit, true)));

	// Without the identity check only trailers count.
	$commit = check_pr_test_commit('dependabot[bot] <49699333+dependabot[bot]@users.noreply.github.com>', 'GitHub <noreply@github.com>', "CI: bump\n\nSigned-off-by: dependabot[bot]\n");
	pg_assert_same(array(), check_pr_commit_problems($commit, false));
}

function test_check_pr_trailers_fail_in_any_case()
{
	$identity = 'Erdal Güral <erdaltyy@gmail.com>';

	$commit = check_pr_test_commit($identity, $identity, "Fix\n\nCo-Authored-By: Claude <noreply@anthropic.com>\n");
	pg_assert_same(array('carries a Co-Authored-By: trailer'), check_pr_commit_problems($commit, true));

	$commit = check_pr_test_commit($identity, $identity, "Fix\n\nco-authored-by: Someone <a@b.c>\nClaude-Session: https://example.com/x\n");
	pg_assert_same(array('carries a Co-Authored-By: trailer', 'carries a Claude-Session: trailer'), check_pr_commit_problems($commit, true));

	// Checked on every branch, the exempt ones included.
	pg_assert_same(array('carries a Co-Authored-By: trailer', 'carries a Claude-Session: trailer'), check_pr_commit_problems($commit, false));

	// The words inside a sentence are not a trailer.
	$commit = check_pr_test_commit($identity, $identity, "Fix\n\nNo Co-Authored-By: lines here.\n");
	pg_assert_same(array(), check_pr_commit_problems($commit, true));
}

function test_check_pr_branch_exempt()
{
	pg_assert_true(check_pr_branch_exempt('merge-train/2026-10-26-1'));
	pg_assert_true(check_pr_branch_exempt('development'));
	pg_assert_true(check_pr_branch_exempt('main'));
	pg_assert_false(check_pr_branch_exempt('feature/ci-guards'));
	pg_assert_false(check_pr_branch_exempt('feature/merge-train/x'));
	pg_assert_false(check_pr_branch_exempt('dependabot/github_actions/actions/checkout-8'));
	pg_assert_false(check_pr_branch_exempt(''));
}

function test_check_pr_parse_numstat()
{
	$output = "12\t3\tpinegrap/a file.php\0-\t-\tpinegrap/images/x.png\0" . "0\t5\ttools/check_pr.php\0";

	pg_assert_same(array(
		'pinegrap/a file.php' => 15,
		'pinegrap/images/x.png' => 0,
		'tools/check_pr.php' => 5,
	), check_pr_parse_numstat($output));

	pg_assert_same(array(), check_pr_parse_numstat(''));
}

// Growth is added minus deleted, so a file that shrinks is negative.
function test_check_pr_parse_growth()
{
	$output = "12\t3\tpinegrap/a file.php\0-\t-\tpinegrap/images/x.png\0" . "0\t5\ttools/check_pr.php\0";

	pg_assert_same(array(
		'pinegrap/a file.php' => 9,
		'pinegrap/images/x.png' => 0,
		'tools/check_pr.php' => -5,
	), check_pr_parse_growth($output));

	pg_assert_same(array(), check_pr_parse_growth(''));
}

// Only a listed file above the figure warns; exactly the figure does not, and
// an unlisted file never does, however much it grows.
function test_check_pr_growth_warnings()
{
	$listed = array('pinegrap/assets/js/workspace.js', 'pinegrap/includes/fn/output.php');
	$warnings = check_pr_growth_warnings(array(
		'pinegrap/assets/js/workspace.js' => 51,
		'pinegrap/includes/fn/output.php' => 50,
		'pinegrap/includes/fn/ecommerce.php' => 900,
	), $listed, 50);

	pg_assert_same(1, count($warnings));
	pg_assert_true(strpos($warnings[0], 'pinegrap/assets/js/workspace.js grows by 51 lines, above 50') === 0);
	pg_assert_true(strpos($warnings[0], 'large-file-growth-check.md') !== false);

	pg_assert_same(array(), check_pr_growth_warnings(array('pinegrap/includes/fn/output.php' => -400), $listed, 50));
	pg_assert_same(array(), check_pr_growth_warnings(array(), $listed, 50));
}

// A new test that cuts functions out by names it goes through warns; one that
// follows the calls, one that runs no copy and another kind of file do not.
function test_check_pr_copied_function_warnings()
{
	$by_expression = 'foreach ($names as $name) { preg_match(\'/^function \' . $name . \'\(.*?^}/ms\', $source, $found); eval($found[0]); }';
	$warnings = check_pr_copied_function_warnings(array(
		'tests/a_test.php' => $by_expression,
		'tests/b_test.php' => 'foreach ($names as $name) { $code .= pg_test_function_source($name); } eval($code);',
		'tests/helpers/c_run.php' => '$start = strpos($source, "\nfunction " . $name . "("); eval(substr($source, $start));',
		'tests/d_test.php' => 'eval(implode("\n", pg_test_functions_followed(array("a.php" => $names), $own)));',
		'tests/e_test.php' => 'pg_assert_contains("x", pg_test_function_source($name));',
		'tests/f_test.php' => 'eval("class Stand_in {}"); $text = pg_test_function_source(\'one\');',
		'tests/g.txt' => $by_expression,
	));

	pg_assert_same(3, count($warnings));

	foreach (array('tests/a_test.php ', 'tests/b_test.php ', 'tests/helpers/c_run.php ') as $at => $path) {
		pg_assert_same(0, strpos($warnings[$at], $path));
	}
}

// Every listed file exists, so a rename does not silently drop it from the
// check.
function test_check_pr_no_growth_files_exist()
{
	$root = dirname(__DIR__);

	foreach (check_pr_no_growth_files() as $path) {
		pg_assert_true(is_file($root . '/' . $path), $path . ' is listed but missing');
	}

	pg_assert_same(50, PG_CHECK_PR_GROWTH_LIMIT);
}

// pinegrap/data/config.php fails on every branch, a merge train included;
// --no-renames makes a rename list both paths, so a rename to or from it
// counts. pinegrap/changelog.txt fails only on a branch that is not exempt.
function test_check_pr_file_problems()
{
	$config = 'the branch changes pinegrap/data/config.php, whose tracked content stays <?php ?>; restore it with git checkout origin/development -- pinegrap/data/config.php';
	$changelog = 'the branch changes pinegrap/changelog.txt; name the [NEW] line or the [SCHEME] item in the PR body instead (CLAUDE.md, Working mode 7)';

	pg_assert_same(array($config), check_pr_file_problems(array('pinegrap/data/config.php' => 12), false));
	pg_assert_same(array($config), check_pr_file_problems(array('pinegrap/data/config.php' => 0), false));
	pg_assert_same(array(), check_pr_file_problems(array('pinegrap/data/index.php' => 3, 'tools/check_pr.php' => 9), false));
	pg_assert_same(array(), check_pr_file_problems(array(), true));

	// A rename to config.php (git diff --no-renames: one path deleted, one added).
	pg_assert_same(array($config), check_pr_file_problems(check_pr_parse_numstat("0\t1\tpinegrap/data/config.sample.php\0" . "1\t0\tpinegrap/data/config.php\0"), false));

	pg_assert_same(array($config), check_pr_file_problems(array('pinegrap/data/config.php' => 1), true));
	pg_assert_same(array($changelog, $config), check_pr_file_problems(array('pinegrap/changelog.txt' => 2, 'pinegrap/data/config.php' => 1), false));
	pg_assert_same(array(), check_pr_file_problems(array('pinegrap/changelog.txt' => 2), true));
}

function test_check_pr_product_lines()
{
	pg_assert_same(110, check_pr_product_lines(array(
		'pinegrap/includes/fn/output.php' => 100,
		'pinegrap/assets/js/backend.src.js' => 10,
		'pinegrap/assets/js/backend.min.js' => 900,
		'pinegrap/includes/local/tr/a.json' => 40,
		'pinegrap/includes/local/en.json' => 4,
		'tests/check_pr_test.php' => 300,
		'tools/check_pr.php' => 200,
		'docs/memory/workflow/ci-workflows.md' => 20,
	)));

	pg_assert_same(0, check_pr_product_lines(array()));
}

// git's --format keeps its % signs on a Windows command line; a double quote
// and the backslashes before it, or before the closing quote, are escaped as
// the C runtime reads them back, other backslashes stay single.
function test_check_pr_windows_arg()
{
	pg_assert_same('"--format=%H%x1f%an%x1f%B%x1e"', check_pr_windows_arg('--format=%H%x1f%an%x1f%B%x1e'));
	pg_assert_same('"origin/development..HEAD"', check_pr_windows_arg('origin/development..HEAD'));
	pg_assert_same('""', check_pr_windows_arg(''));
	pg_assert_same('"a b!c"', check_pr_windows_arg('a b!c'));
	pg_assert_same('"say \\"hi\\""', check_pr_windows_arg('say "hi"'));
	pg_assert_same('"C:\\dir\\file"', check_pr_windows_arg('C:\\dir\\file'));
	pg_assert_same('"a\\\\\\"b"', check_pr_windows_arg('a\\"b'));
	pg_assert_same('"C:\\dir\\\\"', check_pr_windows_arg('C:\\dir\\'));
	pg_assert_same("\"a\\\nb\"", check_pr_windows_arg("a\\\nb"));
}

// The memory lists tools/memory_index.php writes, and nothing a session
// writes by hand.
function test_check_pr_memory_list()
{
	pg_assert_true(check_pr_memory_list('docs/memory/README.md'));
	pg_assert_true(check_pr_memory_list('docs/memory/ui/README.md'));
	pg_assert_true(check_pr_memory_list('docs/memory/plans/INDEX.md'));
	pg_assert_true(check_pr_memory_list('docs/memory/workflow/DECISIONS.md'));
	pg_assert_true(check_pr_memory_list('docs/memory/core/fn-modules.md'));
	pg_assert_true(!check_pr_memory_list('docs/memory/workflow/decisions-made.md'));
	pg_assert_true(!check_pr_memory_list('docs/memory/ui/look-edit-screens.md'));
	pg_assert_true(!check_pr_memory_list('docs/README.md'));
	pg_assert_true(!check_pr_memory_list('docs/memory/ui/sub/INDEX.md'));
	pg_assert_true(!check_pr_memory_list('README.md'));
}

// A change inside a folder README's key rules passes; any other change to a
// list fails and names the commit to restore it from.
function test_check_pr_memory_list_problem()
{
	$readme = "# x\n\n<!-- key-rules:start -->\n- a rule\n<!-- key-rules:end -->\n\n## Files\n\n- one\n";
	$rules = str_replace('- a rule', "- a rule\n- another rule", $readme);
	$files = str_replace('- one', "- one\n- two", $readme);
	$base = str_repeat('b', 40);

	pg_assert_same('', check_pr_memory_list_problem('docs/memory/ui/README.md', $readme, $readme, $base));
	pg_assert_same('', check_pr_memory_list_problem('docs/memory/ui/README.md', $readme, $rules, $base));
	pg_assert_same('', check_pr_memory_list_problem('docs/memory/ui/README.md', $readme, str_replace("\n", "\r\n", $readme), $base));

	$problem = check_pr_memory_list_problem('docs/memory/ui/README.md', $readme, $files, $base);
	pg_assert_true(strpos($problem, 'git checkout bbbbbbbbbbbb -- docs/memory/ui/README.md') !== false);
	pg_assert_true(strpos($problem, 'key rules change again by hand') !== false);

	$problem = check_pr_memory_list_problem('docs/memory/ui/INDEX.md', "- one\n", "- one\n- two\n", $base);
	pg_assert_true(strpos($problem, 'docs/memory/ui/INDEX.md') !== false);
	pg_assert_true(strpos($problem, 'by hand') === false);

	pg_assert_true(check_pr_memory_list_problem('docs/memory/new/README.md', null, $readme, $base) !== '');
	pg_assert_true(check_pr_memory_list_problem('docs/memory/old/INDEX.md', "- one\n", null, $base) !== '');
	pg_assert_same(null, check_pr_without_key_rules(null));
}

// A built bundle in the change fails with the commit to restore it from; a
// hand-made .min.js beside it and a source pass.
function test_check_pr_bundle_problems()
{
	$bundles = array('pinegrap/assets/css/backend.min.css', 'pinegrap/assets/js/workspace.min.js');
	$base = str_repeat('c', 40);
	$files = array('pinegrap/assets/css/backend.src.css' => 4, 'pinegrap/assets/css/backend.min.css' => 2, 'pinegrap/assets/js/lazy.min.js' => 1);
	$problems = check_pr_bundle_problems($files, $bundles, $base);

	pg_assert_same(1, count($problems));
	pg_assert_true(strpos($problems[0], 'git checkout cccccccccccc -- pinegrap/assets/css/backend.min.css') !== false);
	pg_assert_same(array(), check_pr_bundle_problems(array('pinegrap/assets/js/workspace.js' => 3), $bundles, $base));
	pg_assert_same(array(), check_pr_bundle_problems($files, array(), $base));
}

// The bundle list comes from pg_js_bundles() and pg_css_bundles() of this
// tree, as paths from the repository root.
function test_check_pr_bundles()
{
	$bundles = check_pr_bundles();

	pg_assert_true(in_array('pinegrap/assets/css/backend.min.css', $bundles, true));
	pg_assert_true(in_array('pinegrap/assets/js/workspace.min.js', $bundles, true));
	pg_assert_true(!in_array('pinegrap/assets/js/lazy.min.js', $bundles, true));
}

// A deleted or renamed-away PHP file of the integrity scope fails unless its
// place joins the Cleanup tool's list; a listed folder covers what it holds,
// and files outside the scope or not PHP pass.
function test_check_pr_retired_problems()
{
	$list = array('old_screen.php', 'includes/oldlib');
	$deleted = array(
		'pinegrap/old_screen.php',
		'pinegrap/includes/oldlib/a/b.php',
		'pinegrap/gone.php',
		'pinegrap/includes/fn/gone.php',
		'pinegrap/assets/js/gone.js',
		'pinegrap/install/gone.php',
		'tools/gone.php',
	);
	$problems = check_pr_retired_problems($deleted, $list);

	pg_assert_same(2, count($problems));
	pg_assert_true(strpos($problems[0], "'gone.php'") !== false, 'the root file');
	pg_assert_true(strpos($problems[1], "'includes/fn/gone.php'") !== false, 'the includes/ file');
	pg_assert_same(array(), check_pr_retired_problems(array('pinegrap/gone.php'), array('gone.php')));
	pg_assert_same(array('x.php', 'includes/y.PHP'), check_pr_integrity_php(array('pinegrap/x.php', 'pinegrap/includes/y.PHP', 'pinegrap/assets/z.php', 'x.php')));
}

// The list comes from pg_clean_up_file_list() of this tree.
function test_check_pr_clean_up_list()
{
	pg_assert_same(pg_clean_up_file_list(), check_pr_clean_up_list());
}

// The template's section, as a body written from .github/pull_request_template.md.
function check_pr_test_body($screen, $after = "\n## Could not verify\n\n- nothing\n")
{
	return "## What\n\nA change.\n\n## Verified by running\n\n- php tools/test.php\n\n## Screen check\n\n"
		. "<!-- A PR that draws or changes a panel or Workspace screen opens it on a sandbox. -->\n\n" . $screen . "\n" . $after;
}

function test_check_pr_screen_section()
{
	// No body at all (a PR opened through the API) and a body without the heading.
	pg_assert_same(null, check_pr_screen_section(''));
	pg_assert_same(null, check_pr_screen_section("## What\n\nA change.\n"));
	pg_assert_same(null, check_pr_screen_section("### Screen check\n\n- seen\n"));

	// The section stops at the next heading of its level or above.
	$section = check_pr_screen_section(check_pr_test_body('- seen'));
	pg_assert_contains('- seen', $section);
	pg_assert_false(strpos($section, 'nothing'));

	// Other letter case, spaces after the heading and \r\n line ends.
	$body = "## What\r\n\r\nx\r\n\r\n##  screen CHECK  \r\n\r\n- /backend/dashboard.php 1440 and 390: fine\r\n\r\n## Could not verify\r\n\r\n- none\r\n";
	pg_assert_same('- /backend/dashboard.php 1440 and 390: fine', trim(check_pr_screen_section($body)));

	// The last section of the body; a ### sub-heading stays inside.
	pg_assert_same("- one\n\n### Mobile\n\n- two", trim(check_pr_screen_section("## What\n\nx\n\n## Screen check\n\n- one\n\n### Mobile\n\n- two\n")));
}

function test_check_pr_screen_paths()
{
	pg_assert_same(array('pinegrap/backend/x.php', 'pinegrap/assets/js/backend.src.js'), check_pr_screen_paths(array(
		'pinegrap/backend/x.php' => 3,
		'pinegrap/assets/js/backend.src.js' => 2,
		'pinegrap/assets/js/backend.min.js' => 9,
		'pinegrap/assets/css/backend.min.css' => 9,
		'pinegrap/includes/local/tr/a.php' => 4,
		'pinegrap/assets/lib/bootstrap/x.css' => 1,
		'tools/check_pr.php' => 5,
		'docs/memory/x.md' => 2,
	)));
	pg_assert_same(array(), check_pr_screen_paths(array('tools/check_pr.php' => 1, 'docs/memory/x.md' => 1)));
}

function test_check_pr_markup_lines()
{
	$diff = "diff --git a/pinegrap/includes/fn/seo.php b/pinegrap/includes/fn/seo.php\n"
		. "index 1..2 100644\n--- a/pinegrap/includes/fn/seo.php\n+++ b/pinegrap/includes/fn/seo.php\n"
		. "@@ -1,0 +2,3 @@\n+\$rows = db_items(\"SELECT id FROM page WHERE a < b\");\n+\techo '<div class=\"card\">';\n+++\$count;\n"
		. "diff --git a/pinegrap/assets/js/backend.src.js b/pinegrap/assets/js/backend.src.js\n"
		. "--- a/pinegrap/assets/js/backend.src.js\n+++ b/pinegrap/assets/js/backend.src.js\n"
		. "@@ -4 +4 @@\n-old\n+el.className = 'x';\n+var a = \$('<span>');\n"
		. "diff --git a/pinegrap/assets/css/backend.src.css b/pinegrap/assets/css/backend.src.css\n"
		. "new file mode 100644\n--- /dev/null\n+++ b/pinegrap/assets/css/backend.src.css\n"
		. "@@ -0,0 +1,2 @@\n+.pg-x { gap: 0; }\n+\n"
		. "diff --git a/pinegrap/assets/js/backend.min.js b/pinegrap/assets/js/backend.min.js\n"
		. "--- a/pinegrap/assets/js/backend.min.js\n+++ b/pinegrap/assets/js/backend.min.js\n@@ -1 +1 @@\n+<div class=\"x\">\n"
		. "diff --git a/pinegrap/old.php b/pinegrap/old.php\ndeleted file mode 100644\n--- a/pinegrap/old.php\n+++ /dev/null\n@@ -1 +0,0 @@\n-<div>\n";

	pg_assert_same(array(
		array('pinegrap/includes/fn/seo.php', "\techo '<div class=\"card\">';"),
		array('pinegrap/assets/js/backend.src.js', "el.className = 'x';"),
		array('pinegrap/assets/js/backend.src.js', "var a = \$('<span>');"),
		array('pinegrap/assets/css/backend.src.css', '.pg-x { gap: 0; }'),
	), check_pr_markup_lines($diff));

	// A query and an API answer carry no markup.
	$diff = "diff --git a/pinegrap/api.php b/pinegrap/api.php\n--- a/pinegrap/api.php\n+++ b/pinegrap/api.php\n"
		. "@@ -1 +1,2 @@\n+\$out = array('class' => 'x', 'n' => \$i < \$max);\n+if (\$a<\$b) { return json_encode(\$out); }\n";
	pg_assert_same(array(), check_pr_markup_lines($diff));
	pg_assert_same(array(), check_pr_markup_lines(''));
}

function test_check_pr_screen_problem_no_markup()
{
	$paths = array('pinegrap/api.php');

	// Counted paths without a markup line: nothing is asked, whatever the section is.
	pg_assert_same('', check_pr_screen_problem(null, $paths, array()));
	pg_assert_same('', check_pr_screen_problem(check_pr_screen_section(check_pr_test_body('')), $paths, array()));
	pg_assert_same('', check_pr_screen_problem(check_pr_screen_section(check_pr_test_body('- ')), $paths, array()));
	pg_assert_same('', check_pr_screen_problem(check_pr_screen_section(check_pr_test_body('none')), $paths, array()));
	pg_assert_same('', check_pr_screen_problem(check_pr_screen_section(check_pr_test_body('- none: no screen changes')), $paths, array()));

	// No file under pinegrap/ that counts: nothing is asked.
	pg_assert_same('', check_pr_screen_problem(null, array(), array()));
}

function test_check_pr_screen_problem_markup()
{
	$paths = array('pinegrap/api.php', 'pinegrap/assets/css/backend.src.css');
	$markup = array(
		array('pinegrap/assets/css/backend.src.css', '.pg-x { gap: 0; }'),
		array('pinegrap/assets/css/backend.src.css', '.pg-y { gap: 1px; }'),
	);

	// No section: refused, naming the markup's count and first file.
	$problem = check_pr_screen_problem(null, $paths, $markup);
	pg_assert_contains('has no "## Screen check" section', $problem);
	pg_assert_contains('adds markup under pinegrap/ (2 line(s), first in pinegrap/assets/css/backend.src.css)', $problem);
	pg_assert_contains('screen-step-opens-screen.md', $problem);
	pg_assert_false(strpos($problem, 'file(s) under pinegrap/') !== false, 'the message names the markup, not the counted files');

	// Only the template's comment and an empty list mark: refused as empty.
	foreach (array('', '- ') as $screen) {
		$problem = check_pr_screen_problem(check_pr_screen_section(check_pr_test_body($screen)), $paths, $markup);
		pg_assert_contains('is empty', $problem, $screen);
		pg_assert_contains('2 line(s), first in pinegrap/assets/css/backend.src.css', $problem, $screen);
	}

	// "none" alone fails, whatever the punctuation, and the section's text is never in the message.
	foreach (array('none', '- none', 'None.', '- none:', 'none -', 'yok') as $screen) {
		$problem = check_pr_screen_problem(check_pr_screen_section(check_pr_test_body($screen)), $paths, $markup);
		pg_assert_contains('without a reason', $problem, $screen);
		pg_assert_contains('first in pinegrap/assets/css/backend.src.css', $problem, $screen);
	}

	$secret = 'zq-section-text-zq';
	pg_assert_false(strpos(check_pr_screen_problem(check_pr_screen_section(check_pr_test_body('<!-- ' . $secret . ' -->')), $paths, $markup), $secret) !== false, 'the section is not quoted');

	// With a reason or a named screen it passes; what the reason says is the merging session's to read.
	pg_assert_same('', check_pr_screen_problem(check_pr_screen_section(check_pr_test_body('- none: the rule is used by the designer canvas only')), $paths, $markup));
	pg_assert_same('', check_pr_screen_problem(check_pr_screen_section(check_pr_test_body("none\n- the class names are for the e-mail template")), $paths, $markup));
	pg_assert_same('', check_pr_screen_problem(check_pr_screen_section(check_pr_test_body('- /backend/x.php at 1440 and 390, empty and full: fine')), $paths, $markup));
}

function test_check_pr_screen_note()
{
	pg_assert_same('', check_pr_screen_note(array()));

	$note = check_pr_screen_note(array(
		array('pinegrap/backend/x.php', "echo '<div>';"),
		array('pinegrap/backend/y.php', "echo '<span>';"),
		array('pinegrap/backend/y.php', "echo '<b>';"),
	));
	pg_assert_same('Screen check: this branch adds markup (3 line(s), first in pinegrap/backend/x.php): the PR body needs a filled "## Screen check" before the PR is ready (docs/memory/workflow/screen-step-opens-screen.md).', $note);
}

// An @ followed by a letter mentions an account wherever the text is plain:
// a quoted sentence, a table cell, a list item; each word is named once.
function test_check_pr_at_words_found_in_plain_text()
{
	pg_assert_same(array('@helper'), check_pr_at_words('The panel says "Ask @helper to sort the list."'));
	pg_assert_same(array('@agent', '@sample'), check_pr_at_words("| Handle | Text |\n|---|---|\n| @agent | ok |\n| x | hi @sample and @agent |"));
	pg_assert_same(array('@first'), check_pr_at_words("- (@first) said it"));
	pg_assert_same(array('@org/team', '@types/node'), check_pr_at_words("Tell @org/team; the package @types/node."));
	pg_assert_same(array('@name'), check_pr_at_words("Ölçü@name is a word, and so is @name."), 'a non-ASCII letter before the @ is a letter');
}

// A code span, a fenced block and an HTML comment are no mention.
function test_check_pr_at_words_code_is_skipped()
{
	pg_assert_same(array(), check_pr_at_words('Ask `@helper` or ``a ` @two`` to sort.'));
	pg_assert_same(array(), check_pr_at_words("Text\n```js\nconst a = '@helper';\n```\n~~~\n@other\n~~~\n"));
	pg_assert_same(array('@after'), check_pr_at_words("````\n```\n@inside\n````\n@after"), 'a shorter fence does not close a longer one');
	pg_assert_same(array(), check_pr_at_words("```\n@open"), 'an unclosed fence hides the rest');
	pg_assert_same(array(), check_pr_at_words("<!-- @hidden -->\n"));
	pg_assert_same(array('@loose'), check_pr_at_words('A lone ` then @loose'), 'an unclosed backtick is plain text');
	pg_assert_same(array(), check_pr_at_words('```@inline``` is a code span'));
}

// An e-mail address and an @ followed by a space or a digit are no mention.
function test_check_pr_at_words_not_mentions()
{
	pg_assert_same(array(), check_pr_at_words('Commit author Erdal Güral <erdaltyy@gmail.com>, user_x@host.'));
	pg_assert_same(array(), check_pr_at_words('Type @ picker to open it; 2 @ 3 each; @2x image.'));
	pg_assert_same(array(), check_pr_at_words(''));
}

function test_check_pr_at_words_problem()
{
	pg_assert_same('', check_pr_at_words_problem(array(), 'the PR body', 'correct it'));

	$message = check_pr_at_words_problem(array('@helper', '@agent'), 'the PR body', 'correct the body at once');
	pg_assert_true(strpos($message, 'the PR body holds @helper, @agent outside a code span') === 0);
	pg_assert_true(strpos($message, 'correct the body at once, each word in backticks (`@helper`)') !== false);
	pg_assert_true(strpos($message, 'php tools/check_pr.php --text=<file>') !== false);
	pg_assert_true(strpos($message, 'pr-text-at-words.md') !== false);
}
