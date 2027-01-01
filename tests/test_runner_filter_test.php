<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How tools/test.php finds what to run: which test files a filter matches,
 * read as text, and which functions a test file has just declared, read from
 * the end of PHP's own list. And that no test file is left out unsaid.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_runner_filter_matches_a_file_by_its_name_or_its_tests()
{
	$source = "<?php\n// The refund of a gift card.\nfunction cart_helper_total() {}\n"
		. "function test_cart_Total_is_whole() {}\nif (true) {\n\tfunction  test_cart_empty() {}\n}\n";

	pg_assert_true(pg_test_file_is_wanted('cart_test.php', $source, ''), 'no filter');
	pg_assert_true(pg_test_file_is_wanted('cart_test.php', $source, 'cart_test'), 'the file name');
	pg_assert_true(pg_test_file_is_wanted('cart_test.php', $source, 'total_is'), 'a test, under the lower case name PHP lists');
	pg_assert_true(pg_test_file_is_wanted('cart_test.php', $source, 'cart_empty'), 'a test declared under a condition');
	pg_assert_false(pg_test_file_is_wanted('cart_test.php', $source, 'refund'), 'a word of a comment');
	pg_assert_false(pg_test_file_is_wanted('cart_test.php', $source, 'helper_total'), 'a function that is no test');
	pg_assert_false(pg_test_file_is_wanted('cart_test.php', $source, 'Total_is'), 'the filter itself keeps its case');
}

// PHP adds a new function at the end of the list, however it is declared.
function test_runner_filter_new_functions_are_the_end_of_the_list()
{
	$before = get_defined_functions()['user'];

	eval('if (true) { function pg_runner_filter_z() { function pg_runner_filter_inner() {} } }
		function pg_runner_filter_a() {}
		$closure = function () {}; $closure();');
	pg_runner_filter_z();

	$after = get_defined_functions()['user'];
	$count = count($before);

	pg_assert_same($before, array_slice($after, 0, $count), 'the functions before keep their places');
	pg_assert_same(
		array('pg_runner_filter_a', 'pg_runner_filter_z', 'pg_runner_filter_inner'),
		pg_test_functions_after($after, $count, $before[$count - 1]),
		'the new ones follow in the order they were declared');
}

function test_runner_filter_a_list_in_another_order_stops_the_run()
{
	pg_assert_same(array('c'), pg_test_functions_after(array('a', 'b', 'c'), 2, 'b'), 'in order');
	pg_assert_same(array('a'), pg_test_functions_after(array('a'), 0, ''), 'nothing filed yet');
	pg_assert_same(array(), pg_test_functions_after(array('a', 'b'), 2, 'b'), 'nothing new');

	foreach (array(array('a', 'c', 'b'), array('a')) as $functions) {
		$stopped = false;

		try {
			pg_test_functions_after($functions, 2, 'b');
		} catch (RuntimeException $exception) {
			$stopped = true;
		}

		pg_assert_true($stopped, implode(' ', $functions));
	}
}

// A run in parts gives every file to one of them, whatever their number.
function test_runner_parts_share_out_every_file_once()
{
	foreach (array(0, 1, PG_TEST_PART_FILES - 1, PG_TEST_PART_FILES, PG_TEST_PART_FILES + 1, 1234) as $count) {
		$files = array();

		for ($index = 0; $index < $count; $index++) {
			$files[] = 'file_' . $index . '_test.php';
		}

		$given = array();

		for ($part = 0; $part < ceil($count / PG_TEST_PART_FILES); $part++) {
			$share = pg_test_part_files($files, $part);
			pg_assert_true(count($share) > 0, $count . ' files: part ' . $part . ' has some');
			$given = array_merge($given, $share);
		}

		pg_assert_same($files, $given, $count . ' files');
	}
}

// The parts' answers as one: red for a test that failed, a part that ended
// early or with another exit code, and a file left out or run twice.
function test_runner_parts_are_red_where_one_run_would_be()
{
	$told = function ($files, $passed, $failed = 0, $red = array()) {
		return array('passed' => $passed, 'failed' => $failed, 'errors' => 0, 'assertions' => 10, 'red' => $red, 'slow' => array(), 'empty' => array(), 'files' => $files);
	};
	$answer = function ($code, $told) {
		return array('code' => $code, 'told' => $told);
	};
	$files = array('a_test.php', 'b_test.php');
	$first = $answer(0, $told(array('a_test.php'), 3));

	$total = pg_test_parts_total(array($first, $answer(0, $told(array('b_test.php'), 2))), $files, '');
	pg_assert_same(array(5, 0, 20, array()), array($total['passed'], $total['failed'], $total['assertions'], $total['problems']), 'all green');

	$total = pg_test_parts_total(array($first, $answer(1, $told(array('b_test.php'), 1, 1, array('b_test.php test_b()')))), $files, '');
	pg_assert_same(array(4, 1, array('b_test.php test_b()'), array()), array($total['passed'], $total['failed'], $total['red'], $total['problems']), 'a test failed');

	foreach (array(
		'ended early' => array($answer(255, null), 'part 2 ended before its last test (exit code 255)'),
		'ended early with code 0' => array($answer(0, null), 'part 2 ended before its last test (exit code 0)'),
		'another exit code' => array($answer(139, $told(array('b_test.php'), 2)), 'part 2 ended with exit code 139'),
		'a file left out' => array($answer(0, $told(array(), 0)), 'b_test.php was given to 0 parts'),
		'a file run twice' => array($answer(0, $told(array('a_test.php', 'b_test.php'), 5)), 'a_test.php was given to 2 parts'),
	) as $name => $case) {
		$total = pg_test_parts_total(array($first, $case[0]), $files, '');
		pg_assert_same(array($case[1]), $total['problems'], $name);
	}

	$total = pg_test_parts_total(array($answer(0, $told(array('a_test.php'), 0)), $answer(0, $told(array('b_test.php'), 0))), $files, 'nothing');
	pg_assert_same(array('No tests matched: nothing'), $total['problems'], 'a filter that matches nothing');
}

// The runner itself, in a repository of a few test files and an empty product:
// what it says and its exit code, in one process and in parts.
function test_runner_leaves_no_test_file_out_unsaid()
{
	$base = sys_get_temp_dir() . '/pg_runner_scope_' . uniqid('', true);
	$gate = "<?php\nif (!defined('PG_TEST_RUNNER')) { exit; }\n";

	foreach (array('tools', 'tests', 'pinegrap/includes/erp') as $folder) {
		mkdir($base . '/' . $folder, 0777, true);
	}

	copy(dirname(__DIR__) . '/tools/test.php', $base . '/tools/test.php');
	file_put_contents($base . '/pinegrap/includes/erp/money.php', '<?php');
	file_put_contents($base . '/pinegrap/functions.php', "<?php\ndefine('PG_FUNCTIONS_DIR', __DIR__);\nfunction pg_office_load() {}\nfunction pg_picture_load() {}\nfunction pg_widget_load(\$family) {}\n");

	// Every name the runner uses for itself, as a test file may use it too.
	preg_match_all('/\$([a-z_]+)\b/', (string) file_get_contents(dirname(__DIR__) . '/tools/test.php'), $matches);
	$names = array_values(array_diff(array_unique($matches[1]), array('this')));
	pg_assert_true(in_array('file', $names, true) && in_array('wanted_files', $names, true), 'the names are read');

	file_put_contents($base . '/tests/a_test.php', $gate . 'foreach (array(\'x\', \'y\') as $file) {}' . "\n" . 'foreach (' . var_export($names, true) . ' as $taken) { $$taken = \'taken\'; }'
		. "\nfunction test_a_one() { pg_assert_true(true); }\nfunction test_a_two() { pg_assert_true(true); }\n");
	file_put_contents($base . '/tests/b_test.php', $gate . "function test_b_one() { pg_assert_true(true); }\n");

	$run = function ($arguments) use ($base) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($base . '/tools/test.php') . ' ' . $arguments . ' 2>&1', $lines, $code);

		return array($code, implode("\n", $lines));
	};

	foreach (array('', '--parts=2') as $arguments) {
		$answer = $run($arguments);
		pg_assert_same(0, $answer[0], 'every test ran: ' . $arguments);
		pg_assert_contains('3 passed, 0 failed, 0 errors', $answer[1], 'every test is counted: ' . $arguments);
	}

	file_put_contents($base . '/tests/c_test.php', $gate . "function tset_c_one() {}\n");

	foreach (array('' => '3 passed', '--parts=2' => '3 passed', 'c_test' => '0 passed', '--parts=2 c_test' => '0 passed') as $arguments => $passed) {
		$answer = $run($arguments);
		pg_assert_same(1, $answer[0], 'a file without a test is red: ' . $arguments);
		pg_assert_contains('STOPPED: c_test.php declares no test.', $answer[1], 'and named: ' . $arguments);
		pg_assert_contains($passed . ', 0 failed, 0 errors', $answer[1], 'beside the tests that ran: ' . $arguments);
		pg_assert_false(strpos($answer[1], 'exit code'), 'which is all there is to say: ' . $arguments);
	}

	$answer = $run('b_one');
	pg_assert_same(0, $answer[0], 'a filter that leaves the file out');
	pg_assert_contains('1 passed, 0 failed, 0 errors', $answer[1], 'runs what it matches');

	pg_test_folder_remove($base);
}

// A repository of three parts whose tools/test.php says where it ran, and
// makes and removes folders under pinegrap/data/ while it walks pinegrap/.
function test_runner_parts_side_by_side_work_in_trees_of_their_own()
{
	$base = sys_get_temp_dir() . '/pg_runner_trees_' . uniqid('', true);
	$repository = $base . '/repository';
	mkdir($repository . '/tools', 0777, true);
	mkdir($repository . '/pinegrap/data', 0777, true);
	file_put_contents($repository . '/tools/test.php', '<?php
		$part = (int) substr($argv[1], 7);
		$root = dirname(__DIR__);
		$meets = 0;
		file_put_contents($root . "/pinegrap/data/runs-" . $part, "");
		for ($until = microtime(true) + 0.5; microtime(true) < $until;) {
			mkdir($root . "/pinegrap/data/temp/site_" . $part, 0777, true);
			$meets += count(array_diff(scandir($root . "/pinegrap/data/temp"), array(".", "..", "site_" . $part)));
			rmdir($root . "/pinegrap/data/temp/site_" . $part);
			foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . "/pinegrap", FilesystemIterator::SKIP_DOTS)) as $file) {}
		}
		file_put_contents(sys_get_temp_dir() . ".json", json_encode(array("passed" => 1, "failed" => $meets, "errors" => 0, "assertions" => 1,
			"red" => array($root), "slow" => array(), "empty" => array(), "files" => json_decode(file_get_contents($root . "/files.json"))[$part])));');

	$files = array();

	for ($index = 0; $index < 2 * PG_TEST_PART_FILES + 1; $index++) {
		$files[] = 'file_' . $index . '_test.php';
	}

	file_put_contents($repository . '/files.json', json_encode(array_chunk($files, PG_TEST_PART_FILES)));

	// The run points its parts' temporary folder through the environment.
	$environment = array();

	foreach (array('TMPDIR', 'TMP', 'TEMP') as $name) {
		$environment[$name] = getenv($name);
	}

	mkdir($base . '/run');
	ob_start();

	try {
		$total = pg_test_parts_run(2, '', $base . '/run', $files, $repository);
	} finally {
		$said = ob_get_clean();

		foreach ($environment as $name => $value) {
			putenv(($value === false) ? $name : $name . '=' . $value);
		}
	}

	pg_assert_same(array(3, 0, array()), array($total['passed'], $total['failed'], $total['problems']), 'no part meets a folder of another: ' . $said);
	pg_assert_true($total['red'][0] !== $total['red'][1], 'two side by side have two trees');
	pg_assert_same(2, count(array_unique($total['red'])), 'the third part takes one that is free again');
	pg_assert_false(in_array(realpath($repository), array_map('realpath', $total['red']), true), 'none works in the repository');
	pg_assert_same(array('.', '..'), scandir($repository . '/pinegrap/data'), 'and nothing is written there');

	pg_test_folder_remove($base);
}

// The copy holds every file of the source as it is, and not what belongs to
// an installation or to git.
function test_runner_tree_copy_holds_the_source_and_not_the_installation()
{
	$base = sys_get_temp_dir() . '/pg_runner_copy_' . uniqid('', true);
	$kept = array('.github/a.yml', '.htaccess', 'docs/dev/a.md', 'pinegrap/data/.htaccess', 'pinegrap/data/backups/.htaccess', 'pinegrap/data/backups/english_default/files/a.css',
		'pinegrap/data/config.php', 'pinegrap/data/files/.htaccess', 'pinegrap/data/layouts/.htaccess', 'pinegrap/data/temp/.htaccess', 'pinegrap/includes/data/temp/a.php', 'tools/run.sh');
	$left = array('.git/config', 'dev/a.php', 'pinegrap/data/backups/monday/sql.sql', 'pinegrap/data/files/upload.jpg', 'pinegrap/data/layouts/7.php', 'pinegrap/data/temp/a.json');

	foreach (array_merge($kept, $left) as $file) {
		@mkdir(dirname($base . '/from/' . $file), 0777, true);
		file_put_contents($base . '/from/' . $file, $file);
		touch($base . '/from/' . $file, 1700000000);
	}

	chmod($base . '/from/tools/run.sh', 0755);
	pg_assert_true(pg_test_tree_copy($base . '/from', $base . '/to'), 'copied');

	$copied = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base . '/to', FilesystemIterator::SKIP_DOTS)) as $file) {
		$copied[] = str_replace('\\', '/', substr((string) $file, strlen($base . '/to/')));
		pg_assert_same(1700000000, $file->getMTime(), $file . ' keeps its time');
	}

	sort($copied);
	pg_assert_same($kept, $copied, 'the files of the copy');
	pg_assert_same('tools/run.sh', file_get_contents($base . '/to/tools/run.sh'), 'with their text');
	pg_assert_same(fileperms($base . '/from/tools/run.sh'), fileperms($base . '/to/tools/run.sh'), 'a script can still be run');

	file_put_contents($base . '/file', '');
	pg_assert_false(pg_test_tree_copy($base . '/from', $base . '/file/to'), 'a copy that cannot be made is said');

	pg_test_folder_remove($base);
}

// Tests that take the shipped files from git check nothing where it fails.
function test_runner_tree_answers_git_with_the_shipped_files()
{
	$list = function ($folder) {
		exec('git -C ' . escapeshellarg($folder) . ' ls-files 2>&1', $lines, $code);

		return array($code, $lines);
	};

	$repository = dirname(PG_FUNCTIONS_DIR);
	$listed = $list($repository);

	if ($listed[0] !== 0) {
		pg_assert_true(true, 'no git work tree: skipped');

		return;
	}

	$copy = sys_get_temp_dir() . '/pg_runner_git_' . uniqid('', true);
	mkdir($copy);
	pg_test_tree_git($repository, $copy);
	pg_assert_true($listed === $list($copy), 'the same list');
	pg_assert_true(count($listed[1]) > 1000, 'a whole one');

	// A linked work tree names its git folder in a file.
	mkdir($copy . '/linked');
	mkdir($copy . '/second');
	file_put_contents($copy . '/linked/.git', "gitdir: ../.git\n");
	pg_test_tree_git($copy . '/linked', $copy . '/second');
	pg_assert_true($listed === $list($copy . '/second'), 'from a linked work tree too');

	pg_test_folder_remove($copy);
}
