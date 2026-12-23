<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for tools/ci_changed_files.php: which files the PHP checks of a pull
 * request read, or everything; that the checks take such a list without
 * letting a finding in it through; and that php-checks.yml cuts nothing on a
 * merge train or a push.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Each tool returns before its command line part when PG_TEST_RUNNER is set.
require_once(dirname(__DIR__) . '/tools/ci_changed_files.php');
require_once(dirname(__DIR__) . '/tools/ci_landing_checked.php');

function ci_changed_test_excludes()
{
	return ci_changed_analysis_excludes(file_get_contents(dirname(__DIR__) . '/tools/phpcs.xml'));
}

// The choice for a change given as git prints it, "M path" a line.
function ci_changed_test_choice($lines, $branch = 'fix/cart')
{
	$text = '';

	foreach ($lines as $line) {
		$text .= $line[0] . "\0" . substr($line, 2) . "\0";
	}

	return ci_changed_choice(ci_changed_parse($text), $branch, ci_changed_test_excludes());
}

function ci_changed_test_expect($choice, $mode, array $lint = array(), array $analyse = array())
{
	pg_assert_same($mode, $choice['mode'], $choice['reason']);
	pg_assert_same($lint, $choice['lint'], $choice['reason']);
	pg_assert_same($analyse, $choice['analyse'], $choice['reason']);
}

// Runs a script of tools/ in a process of its own: array(exit code, output).
function ci_changed_test_run($script, array $arguments)
{
	$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/tools/' . $script);

	foreach ($arguments as $argument) {
		$command .= ' ' . escapeshellarg($argument);
	}

	exec($command . ' 2>&1', $output, $status);

	return array($status, implode("\n", $output));
}

function test_ci_changed_files_docs_only()
{
	$choice = ci_changed_test_choice(array('M docs/memory/ui/README.md', 'A docs/x.php'));
	ci_changed_test_expect($choice, 'docs');
	pg_assert_same("skip=docs\n", ci_changed_output($choice));

	// CLAUDE.md is outside docs/: the unit tests run, the PHP passes do not.
	ci_changed_test_expect(ci_changed_test_choice(array('M docs/a.md', 'M CLAUDE.md')), 'changed');
	// A file moved out of docs/ is a change outside it.
	ci_changed_test_expect(ci_changed_test_choice(array('A docs/a.md', 'D pinegrap/a.md')), 'changed');
}

function test_ci_changed_files_one_php_file()
{
	$choice = ci_changed_test_choice(array('M pinegrap/includes/fn/cart.php', 'M docs/a.md'));
	ci_changed_test_expect($choice, 'changed', array('pinegrap/includes/fn/cart.php'), array('pinegrap/includes/fn/cart.php'));
	pg_assert_same("files=changed\nlint=yes\nanalyse=yes\n", ci_changed_output($choice));

	ci_changed_test_expect(ci_changed_test_choice(array('M index.php', 'M download_assistant.php')), 'changed', array('index.php', 'download_assistant.php'), array('index.php', 'download_assistant.php'));

	// A test and a starter site's layout parse, but are not analysed.
	$choice = ci_changed_test_choice(array('M tests/cart_test.php', 'M pinegrap/data/x/layout.php'));
	ci_changed_test_expect($choice, 'changed', array('tests/cart_test.php', 'pinegrap/data/x/layout.php'));
	pg_assert_same("files=changed\nlint=yes\n", ci_changed_output($choice));
}

function test_ci_changed_files_no_php_file()
{
	$choice = ci_changed_test_choice(array('M pinegrap/assets/js/workspace.js', 'M .github/workflows/screen-check.yml'));
	ci_changed_test_expect($choice, 'changed');
	pg_assert_same("files=changed\n", ci_changed_output($choice));
}

function test_ci_changed_files_deleted_and_renamed()
{
	ci_changed_test_expect(ci_changed_test_choice(array('D pinegrap/old.php')), 'changed');
	ci_changed_test_expect(ci_changed_test_choice(array('D pinegrap/old.php', 'A pinegrap/new.php')), 'changed', array('pinegrap/new.php'), array('pinegrap/new.php'));
	// Moved out of tools/: the old name counts too.
	ci_changed_test_expect(ci_changed_test_choice(array('D tools/a.php', 'A pinegrap/a.php')), 'all');
}

function test_ci_changed_files_vendored_library()
{
	foreach (array('pinegrap/includes/stripe/init.php', 'pinegrap/assets/lib/x/a.php', 'pinegrap/pclzip.lib.php') as $path) {
		ci_changed_test_expect(ci_changed_test_choice(array('M ' . $path)), 'changed', array($path));
	}
}

function test_ci_changed_files_everything()
{
	$php = 'M pinegrap/index.php';

	foreach (array('M tools/lint.php', 'M tools/phpstan-baseline.neon', 'D tools/phpcs.xml', 'M .github/workflows/php-checks.yml') as $line) {
		$choice = ci_changed_test_choice(array($php, $line));
		ci_changed_test_expect($choice, 'all');
		pg_assert_same('', ci_changed_output($choice), $line);
	}

	ci_changed_test_expect(ci_changed_test_choice(array($php), 'merge-train/20261223-2254'), 'all');
	ci_changed_test_expect(ci_changed_test_choice(array('M docs/a.md'), 'merge-train/20261223-2254'), 'all');
	ci_changed_test_expect(ci_changed_test_choice(array($php), ''), 'all');
}

// Nothing git would not print, and no name that breaks a list, is guessed at.
function test_ci_changed_files_unreadable_diff()
{
	foreach (array(null, '', 'M', "M\0", "M\0a.php", "M\0a.php\0D\0", "X\0a.php\0", "R100\0a.php\0b.php\0", "\0a.php\0") as $text) {
		pg_assert_same(null, ci_changed_parse($text), json_encode($text));
	}

	ci_changed_test_expect(ci_changed_choice(null, 'fix/cart', ci_changed_test_excludes()), 'all');
	ci_changed_test_expect(ci_changed_choice(array('a.php' => 'M'), 'fix/cart', null), 'all');
	pg_assert_same(null, ci_changed_analysis_excludes('<ruleset/>'));

	foreach (array("pinegrap/a\nb.php", '-x.php', ' a.php', 'pinegrap/a.php ') as $path) {
		ci_changed_test_expect(ci_changed_choice(array($path => 'M'), 'fix/cart', ci_changed_test_excludes()), 'all');
	}
}

// PHPStan leaves out the same files: the choice reads the phpcs list alone.
function test_ci_changed_files_same_excludes_in_phpstan()
{
	preg_match('/^\texcludePaths:\n(.*?)^\t\w/ms', str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__) . '/tools/phpstan.neon')), $block);
	preg_match_all('#- \.\./(\S+)#', $block[1], $match);
	preg_match_all('#<exclude-pattern>\*/([^<]+)</exclude-pattern>#', file_get_contents(dirname(__DIR__) . '/tools/phpcs.xml'), $patterns);
	$phpcs = array();

	foreach ($patterns[1] as $pattern) {
		$phpcs[] = str_replace('\\', '', preg_replace('#(/\*|\$)$#', '', $pattern));
	}

	$phpstan = $match[1];
	sort($phpstan);
	sort($phpcs);
	pg_assert_same($phpstan, $phpcs);
}

// PHPStan keeps the paths of the full run and leaves out everything but the
// listed files, never a name that only begins like one of them.
function test_ci_changed_files_phpstan_config()
{
	$root = sys_get_temp_dir() . '/ci_changed_files_tree_' . getmypid();
	$files = array('p/a.php', 'p/a.phpx.php', 'p/fn/b.php', 'p/fn/c.txt', 'p/fn_x.php', 'p/lib/d.php', 'p/lib/e/f.php', 'p/w[1].php', 'index.php');

	foreach (array('', '/p', '/p/fn', '/p/lib', '/p/lib/e') as $directory) {
		mkdir($root . $directory);
	}

	foreach ($files as $file) {
		touch($root . '/' . $file);
	}

	$one = ci_changed_phpstan_excludes($root, array('p/fn_x.php'), array('p', 'index.php'));
	$two = ci_changed_phpstan_excludes($root, array('p/a.phpx.php', 'p/lib/e/f.php'), array('p', 'index.php'));

	foreach ($files as $file) {
		unlink($root . '/' . $file);
	}

	foreach (array('/p/lib/e', '/p/lib', '/p/fn', '/p', '') as $directory) {
		rmdir($root . $directory);
	}

	sort($one);
	sort($two);
	// "p/fn" begins like the kept p/fn_x.php: its files are named instead.
	pg_assert_same(array('index.php', 'p/a.php', 'p/a.phpx.php', 'p/fn/b.php', 'p/lib'), $one);
	// "p/a.php" begins like the kept p/a.phpx.php: it is analysed too.
	pg_assert_same(array('index.php', 'p/fn', 'p/fn_x.php', 'p/lib/d.php'), $two);

	$config = ci_changed_phpstan_config('/r', array('p/100%.php'));
	pg_assert_contains("includes:\n\t- \"/r/tools/phpstan.neon\"\n", $config);
	pg_assert_contains("\texcludePaths:\n\t\tanalyse:\n\t\t\t- \"/r/p/100%%.php\"\n", $config);
	pg_assert_false(strpos($config, "\tpaths:"));
}

// tools/check_php_compat.php on the report of a run over named files.
function test_ci_changed_files_compat_report()
{
	$directory = sys_get_temp_dir() . '/ci_changed_files_' . getmypid();
	mkdir($directory);
	$finding = array('source' => 'PHPCompatibility.X', 'line' => 3, 'type' => 'ERROR', 'message' => 'not in PHP 7.1');
	$answer = function (array $files, $list) use ($directory) {
		file_put_contents($directory . '/report.json', json_encode(array('totals' => array('errors' => 0, 'warnings' => 0), 'files' => $files)));
		file_put_contents($directory . '/list.txt', $list);

		return ci_changed_test_run('check_php_compat.php', array($directory . '/report.json', '--files=' . $directory . '/list.txt'));
	};

	$clean = $answer(array('index.php' => array('messages' => array())), "index.php\n");
	$new = $answer(array('pinegrap/index.php' => array('messages' => array($finding))), "pinegrap/index.php\n");
	$lacking = $answer(array('index.php' => array('messages' => array())), "index.php\npinegrap/index.php\n");
	$empty = $answer(array('index.php' => array('messages' => array())), '');
	array_map('unlink', glob($directory . '/*'));
	rmdir($directory);

	// submit_order.php's baseline entries say nothing here.
	pg_assert_same(0, $clean[0], $clean[1]);
	pg_assert_false(strpos($clean[1], 'submit_order.php'), $clean[1]);
	pg_assert_same(1, $new[0], $new[1]);
	pg_assert_contains('NEW  pinegrap/index.php', $new[1]);
	pg_assert_same(1, $lacking[0], $lacking[1]);
	pg_assert_same(1, $empty[0], $empty[1]);
}

// tools/lint.php on named files: one that does not parse and one that is not
// there fail.
function test_ci_changed_files_lint_list()
{
	$list = tempnam(sys_get_temp_dir(), 'lint');
	$broken = dirname(__DIR__) . '/tests/ci_changed_files_broken_' . getmypid() . '.php';
	$results = array();
	file_put_contents($broken, "<?php\nif (\n");

	foreach (array('good' => 'index.php', 'broken' => 'tests/' . basename($broken), 'missing' => 'no_such_file.php', 'none' => '') as $name => $line) {
		file_put_contents($list, $line . "\n");
		$results[$name] = ci_changed_test_run('lint.php', array('--files=' . $list));
	}

	unlink($broken);
	unlink($list);
	$results['no list'] = ci_changed_test_run('lint.php', array('--files=' . $list));

	foreach (array('good' => 0, 'broken' => 1, 'missing' => 1, 'none' => 0, 'no list' => 1) as $name => $status) {
		pg_assert_same($status, $results[$name][0], $name . ': ' . $results[$name][1]);
	}
}

// The workflow asks only for a pull request that is no merge train, and a
// step is cut on files=changed alone, so a train and a push run every step.
function test_ci_changed_files_workflow()
{
	$text = str_replace("\r\n", "\n", file_get_contents(dirname(__DIR__) . '/.github/workflows/php-checks.yml'));
	$jobs = explode("\n  php71:\n", $text);
	pg_assert_same(2, count($jobs));
	$jobs[1] = explode("\n  channel:\n", $jobs[1])[0];
	$scope = "        id: scope\n        if: \${{ (github.event_name == 'pull_request' && !startsWith(github.head_ref, 'merge-train/')) || (github.event_name == 'push' && github.ref == 'refs/heads/development' && !github.event.forced) }}\n";

	foreach ($jobs as $job) {
		pg_assert_same(1, substr_count($job, $scope));
		pg_assert_same(1, substr_count($job, 'if answer=$(php tools/ci_changed_files.php "--branch=$HEAD_REF" "--lists=$RUNNER_TEMP") && [ -n "$answer" ]; then'));
		// The push branch of the step ends before the tool is asked.
		pg_assert_true(strpos($job, "            exit 0\n") < strpos($job, 'tools/ci_changed_files.php "--branch'));

		// Each condition on lint= or analyse= lets every other run through.
		pg_assert_same(
			substr_count($job, "outputs.lint == 'yes'") + substr_count($job, "outputs.analyse == 'yes'"),
			preg_match_all("/\\(steps\\.scope\\.outputs\\.files != 'changed' \\|\\| steps\\.scope\\.outputs\\.(lint|analyse) == 'yes'\\)/", $job)
		);
	}

	$unit = "      - name: Unit tests (tests/*_test.php)\n        if: \${{ steps.scope.outputs.skip == '' && ";
	pg_assert_contains($unit . "hashFiles('tools/test.php') != '' }}\n", $jobs[0]);
	pg_assert_contains($unit . "steps.scope.outputs.files != 'changed' && hashFiles('tools/test.php') != '' }}\n", $jobs[1]);
}

// A pull request's green run, its unit tests run or skipped, is no landing's.
function test_ci_changed_files_is_no_landing()
{
	$options = array('workflow' => 'php-checks.yml', 'sha' => 'abc', 'job' => 'tests', 'jobs' => '1', 'step' => 'Unit tests');
	$answer = function ($branch, $step) use ($options) {
		$result = ci_landing_checked($options, 'o/r', function ($path) use ($branch, $step) {
			if (strpos($path, '/jobs?') !== false) {
				return array('jobs' => array(array('name' => 'tests', 'conclusion' => 'success', 'steps' => array(array('name' => 'Unit tests', 'conclusion' => $step)))));
			}

			return array('workflow_runs' => array(array('id' => 1, 'event' => 'pull_request', 'status' => 'completed', 'conclusion' => 'success', 'head_sha' => 'abc', 'head_branch' => $branch, 'head_repository' => array('full_name' => 'o/r'), 'path' => '.github/workflows/php-checks.yml')));
		});

		return $result[0];
	};

	pg_assert_true($answer('merge-train/1', 'success'));
	pg_assert_false($answer('merge-train/1', 'skipped'));
	pg_assert_false($answer('fix/cart', 'success'));
	pg_assert_false($answer('fix/cart', 'skipped'));
}
