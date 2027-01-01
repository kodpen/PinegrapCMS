<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the unit tests under tests/. No Composer, no PHPUnit, no database:
 * the product's function modules are loaded the way a request loads them,
 * minus init.php and the connection, so only code that does not touch the
 * database can be tested here.
 *
 * Usage:  php tools/test.php [--parts[=<n>]] [filter]
 *         With a filter, only test files whose name contains it, and test
 *         functions whose name contains it, are run. The files after the last
 *         one that matches are not loaded.
 *         With --parts the test files are cut into parts, each run by a
 *         process of its own, <n> of them side by side: one a processor and
 *         at most four unless <n> says otherwise. Those side by side work in
 *         copies of the source, made when they start. The same tests run, each
 *         once, and any part that fails or ends early makes the run red.
 * Exit:   0 when every test passes, 1 on any failure or error (or when a
 *         filter matched nothing, a test file declares no test, or a test
 *         ended the run).
 *
 * Adding a test file: create tests/<subject>_test.php with the Pinegrap
 * header and the gate `if (!defined('PG_TEST_RUNNER')) { exit; }`, then write
 * one function per behaviour, named test_<subject>_<what_it_checks>. Every
 * function starting with test_ is picked up and run in the order it is
 * declared, files in name order. Function names share one global namespace
 * across all test files, so keep the subject prefix. A variable at the top of
 * a test file is that file's own, not a global one. Check results with
 * pg_assert_same() (strict ===), pg_assert_true(), pg_assert_false() and
 * pg_assert_contains(); a failed assertion is counted and the test carries
 * on, an exception (or a PHP warning/notice, which is turned into one) ends
 * the test as ERROR. pinegrap/functions.php, the ERP money module the
 * office files (pg_office_load()) and the picture files (pg_picture_load())
 * are already loaded; anything that queries the database belongs in a
 * sandbox check (tools/setup_sandbox.sh), not here.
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

error_reporting(E_ALL);
ini_set('display_errors', '1');

$filter = '';
$side_by_side = 0;
$part = null;

foreach (array_slice($argv, 1) as $argument) {
	if (preg_match('/^--parts(?:=([1-9][0-9]?))?$/', $argument, $matches)) {
		$side_by_side = isset($matches[1]) ? (int) $matches[1] : pg_test_parts_default();
	} elseif (preg_match('/^--part=([0-9]+)\/([1-9][0-9]*)$/', $argument, $matches)) {
		// What --parts starts: this part, of so many.
		$part = array((int) $matches[1], (int) $matches[2]);
	} elseif (strpos($argument, '--') === 0) {
		echo 'Unknown option: ' . $argument . "\n";
		exit(1);
	} elseif ($filter === '') {
		$filter = $argument;
	}
}

$repository = dirname(__DIR__);
$tests_directory = $repository . '/tests';

// -- the PHP processes of the tests ------------------------------------------

// Hundreds of tests start PHP processes of their own, and each compiles the
// product's five hundred files again: 0.4 s, most of what such a process
// takes. They are given a folder of this run where opcache keeps what one has
// compiled for the next. A file that changes is compiled again, as on a site;
// a process whose memory is measured is started with -d opcache.enable_cli=0
// (see tools/load_peaks.php). Without opcache, or where the environment cannot
// be set, the processes compile for themselves and answer the same.
function pg_test_child_cache($folder)
{
	if (!extension_loaded('Zend OPcache') || !function_exists('putenv') || !@mkdir($folder . '/cache', 0700, true)) {
		return false;
	}

	$written = file_put_contents($folder . '/opcache.ini', "opcache.enable=1\nopcache.enable_cli=1\nopcache.file_cache_only=1\n"
		. 'opcache.file_cache="' . str_replace('\\', '/', $folder) . "/cache\"\n");

	// An empty part stands for the folder PHP reads its settings from anyway.
	return ($written !== false) && putenv('PHP_INI_SCAN_DIR=' . getenv('PHP_INI_SCAN_DIR') . PATH_SEPARATOR . $folder);
}

// Takes the folder of a run away; of a link in it, only the link.
function pg_test_folder_remove($folder)
{
	foreach (is_link($folder) ? array() : (array) @scandir($folder) as $name) {
		if (($name === '.') || ($name === '..') || ($name === false)) {
			continue;
		}

		is_dir($folder . '/' . $name) ? pg_test_folder_remove($folder . '/' . $name) : @unlink($folder . '/' . $name);
	}

	return @rmdir($folder) || @unlink($folder);
}

// -- the run in parts --------------------------------------------------------

// How many test files in a row make a part. A process loads the files before
// its own as well, some seconds, and keeps what its tests have read until it
// ends: many small parts cost time, a few large ones memory.
define('PG_TEST_PART_FILES', 500);

// One process a processor, four at most: the largest takes some gigabytes.
function pg_test_parts_default()
{
	$processors = (int) getenv('NUMBER_OF_PROCESSORS');

	if (($processors < 1) && is_readable('/proc/cpuinfo')) {
		$processors = preg_match_all('/^processor\s*:/m', (string) file_get_contents('/proc/cpuinfo'));
	} elseif (($processors < 1) && function_exists('shell_exec')) {
		$processors = (int) @shell_exec('sysctl -n hw.ncpu 2>/dev/null');
	}

	return max(1, min(4, $processors));
}

// The test files of part $part, counted from 0, out of all of them in order.
function pg_test_part_files($files, $part)
{
	return array_slice(array_values($files), $part * PG_TEST_PART_FILES, PG_TEST_PART_FILES);
}

// What the parts of a run answered, put together. $answers holds for each
// its exit code and what it wrote of itself (null when it ended before that),
// $files the names of all test files. 'problems' says why the run is red
// beside the tests that failed: a part that ended early, a file that declares
// no test, one that ran in none of them or in two.
function pg_test_parts_total($answers, $files, $filter)
{
	$total = array('passed' => 0, 'failed' => 0, 'errors' => 0, 'assertions' => 0, 'red' => array(), 'slow' => array(), 'problems' => array());
	$ran = array();

	foreach ($answers as $part => $answer) {
		$told = $answer['told'];

		if (!is_array($told)) {
			$total['problems'][] = 'part ' . ($part + 1) . ' ended before its last test (exit code ' . $answer['code'] . ')';
			continue;
		}

		foreach (array('passed', 'failed', 'errors', 'assertions') as $count) {
			$total[$count] += $told[$count];
		}

		$total['red'] = array_merge($total['red'], $told['red']);
		$total['slow'] = array_merge($total['slow'], $told['slow']);
		$ran = array_merge($ran, $told['files']);

		foreach ($told['empty'] as $file) {
			$total['problems'][] = $file . ' declares no test';
		}

		if (($answer['code'] !== 0) && (($told['failed'] + $told['errors'] + count($told['empty'])) === 0)) {
			$total['problems'][] = 'part ' . ($part + 1) . ' ended with exit code ' . $answer['code'];
		}
	}

	foreach (($total['problems'] === array()) ? $files : array() as $file) {
		$times = count(array_keys($ran, $file, true));

		if ($times !== 1) {
			$total['problems'][] = $file . ' was given to ' . $times . ' parts';
		}
	}

	if (($total['problems'] === array()) && (($total['passed'] + $total['failed'] + $total['errors']) === 0)) {
		$total['problems'][] = ($filter !== '') ? 'No tests matched: ' . $filter : 'No tests found in tests/';
	}

	return $total;
}

// Whether a place of the repository, named from its root, stays out of the
// copies the parts work in: git's own folder, the development tree, and what
// pinegrap/data/ holds of an installation beside the shipped files. A site's
// uploads and backups there may take gigabytes.
function pg_test_tree_skips($place, $is_folder)
{
	if (($place === '.git') || ($place === 'dev')) {
		return true;
	}

	if (!preg_match('~^pinegrap/data/([^/]+)(?:/([^/]+))?$~', $place, $matches)) {
		return false;
	}

	if (!in_array($matches[1], array('files', 'layouts', 'backups', 'temp'), true)) {
		return $is_folder;
	}

	return isset($matches[2]) && ($matches[2] !== '.htaccess')
		&& !(($matches[1] === 'backups') && (substr($matches[2], -8) === '_default'));
}

// Copies the repository, or $place of it, to $target with the times and the
// permissions of its files. A file that goes meanwhile is left out; false when
// one that is there cannot be copied.
function pg_test_tree_copy($repository, $target, $place = '')
{
	$from = $repository . (($place !== '') ? '/' . $place : '');
	$to = $target . (($place !== '') ? '/' . $place : '');

	if (is_link($from)) {
		return !file_exists($from) || @symlink((string) realpath($from), $to);
	}

	if (!is_dir($from)) {
		if (!@copy($from, $to)) {
			clearstatcache();

			return !file_exists($from);
		}

		@chmod($to, fileperms($from) & 0777);

		return touch($to, filemtime($from));
	}

	if (!@mkdir($to, 0755, true)) {
		return false;
	}

	foreach ((array) @scandir($from) as $name) {
		$inner = (($place !== '') ? $place . '/' : '') . $name;

		if (($name === false) || ($name === '.') || ($name === '..') || pg_test_tree_skips($inner, is_dir($repository . '/' . $inner))) {
			continue;
		}

		if (!pg_test_tree_copy($repository, $target, $inner)) {
			return false;
		}
	}

	return true;
}

// Gives the copy what "git ls-files" reads: some tests take the list of the
// shipped files from it, and check nothing where git knows no work tree. Its
// own folder with a copy of the index, not a pointer to the repository's: git
// writes the place it was called from into a linked work tree.
function pg_test_tree_git($repository, $target)
{
	$git = $repository . '/.git';

	if (is_file($git) && preg_match('/^gitdir:\s*(.+?)\s*$/m', (string) file_get_contents($git), $matches)) {
		$git = preg_match('~^(?:/|[a-z]:)~i', $matches[1]) ? $matches[1] : $repository . '/' . $matches[1];
	}

	if (!is_file($git . '/index')) {
		return;
	}

	mkdir($target . '/.git/objects', 0755, true);
	mkdir($target . '/.git/refs');
	copy($git . '/HEAD', $target . '/.git/HEAD');
	copy($git . '/index', $target . '/.git/index');
}

// Runs the parts, so many side by side, and prints what each said once it and
// those before it have ended. Each has a temporary folder of its own: some
// tests look at, or clear, everything of one name there. Those side by side
// each work in a copy of the repository: product code a test calls makes and
// removes files and folders under pinegrap/data/, and a test that walks the
// source meets one that has gone since it was listed.
function pg_test_parts_run($side_by_side, $filter, $folder, $files, $repository)
{
	$settings = '';

	foreach (array('memory_limit', 'max_execution_time') as $name) {
		$settings .= ' -d ' . $name . '=' . escapeshellarg((string) ini_get($name));
	}

	$parts = max(1, (int) ceil(count($files) / PG_TEST_PART_FILES));
	$running = array();
	$codes = array();
	$answers = array();
	$next = 0;

	// The copy each running part works in, and those no part is using.
	$trees = array();
	$free = array();

	while (count($answers) < $parts) {
		for (; ($next < $parts) && (count($running) < $side_by_side); $next++) {
			if ($free === array()) {
				$tree = $folder . '/tree-' . $next;

				if (!pg_test_tree_copy($repository, $tree)) {
					echo 'The source could not be copied to ' . $tree . ".\n";
					pg_test_folder_remove($tree);
					$codes[$next] = -1;
					continue;
				}

				pg_test_tree_git($repository, $tree);
				$free[] = $tree;
			}

			$tree = array_pop($free);
			$own = $folder . '/part-' . $next;
			mkdir($own, 0700, true);

			foreach (array('TMPDIR', 'TMP', 'TEMP') as $name) {
				putenv($name . '=' . $own);
			}

			// The process itself compiles for itself, as a run without parts does.
			$process = proc_open(escapeshellarg(PHP_BINARY) . $settings . ' -d opcache.enable_cli=0 ' . escapeshellarg($tree . '/tools/test.php')
				. ' --part=' . $next . '/' . $parts . (($filter !== '') ? ' ' . escapeshellarg($filter) : ''),
				array(0 => array('file', (DIRECTORY_SEPARATOR === '\\') ? 'NUL' : '/dev/null', 'r'), 1 => array('file', $own . '.out', 'a'), 2 => array('file', $own . '.out', 'a')), $pipes);

			if (is_resource($process)) {
				$running[$next] = $process;
				$trees[$next] = $tree;
			} else {
				$codes[$next] = -1;
				$free[] = $tree;
			}
		}

		foreach ($running as $part => $process) {
			$status = proc_get_status($process);

			if (!$status['running']) {
				// The code is told once: the first time it has ended.
				$codes[$part] = $status['exitcode'];
				proc_close($process);

				// Taken away while others still run, a copy costs the run no time.
				if ($next < $parts) {
					$free[] = $trees[$part];
				} else {
					pg_test_folder_remove($trees[$part]);
				}

				unset($running[$part], $trees[$part]);
			}
		}

		while (isset($codes[count($answers)])) {
			$part = count($answers);
			$own = $folder . '/part-' . $part;
			$told = is_file($own . '.json') ? json_decode((string) file_get_contents($own . '.json'), true) : null;
			$answers[] = array('code' => $codes[$part], 'told' => $told);

			echo 'Part ' . ($part + 1) . ' of ' . $parts . "\n";
			@readfile($own . '.out');
			echo "\n";
		}

		usleep(20000);
	}

	return pg_test_parts_total($answers, $files, $filter);
}

// The tests that took longest, for whoever looks for what makes the run slow.
// It says nothing about a test being right: the time depends on the computer.
function pg_test_slow_text($slow)
{
	usort($slow, function ($one, $other) {
		return ($one[0] < $other[0]) ? 1 : (($one[0] > $other[0]) ? -1 : 0);
	});

	$text = 'Slowest:';

	foreach (array_slice($slow, 0, 10) as $one) {
		$text .= sprintf("\n%7.1f s  %s", $one[0], $one[1]);
	}

	return $text . "\n";
}

// What a run that was killed left behind.
foreach (($part === null) ? (array) glob(sys_get_temp_dir() . '/pg-test-run-*', GLOB_ONLYDIR) : array() as $folder) {
	if ((int) @filemtime($folder) < time() - 86400) {
		pg_test_folder_remove($folder);
	}
}

// A part works in the folder of the run that started it.
if ($part === null) {
	$run_folder = sys_get_temp_dir() . '/pg-test-run-' . getmypid() . '-' . bin2hex(random_bytes(4));
	pg_test_child_cache($run_folder);

	// A process a test forks ends here too and leaves the folder alone.
	$run_owner = getmypid();

	register_shutdown_function(function () use ($run_folder, $run_owner) {
		if (getmypid() === $run_owner) {
			pg_test_folder_remove($run_folder);
		}
	});
}

if ($side_by_side > 1) {
	$started = microtime(true);
	$files = array_map('basename', (array) glob($tests_directory . '/*_test.php'));
	$total = pg_test_parts_run($side_by_side, $filter, $run_folder, $files, $repository);

	echo pg_test_slow_text($total['slow']) . "\n";

	// Every failure again, after the output of all the parts.
	foreach ($total['red'] as $test) {
		echo 'RED: ' . $test . "\n";
	}

	foreach ($total['problems'] as $problem) {
		echo 'STOPPED: ' . $problem . ".\n";
	}

	echo 'Ran ' . $total['assertions'] . ' assertion(s), ' . $side_by_side . ' parts side by side, ' . round(microtime(true) - $started) . " s.\n";
	echo $total['passed'] . ' passed, ' . $total['failed'] . ' failed, ' . $total['errors'] . ' errors' . "\n";

	exit((($total['failed'] + $total['errors'] + count($total['problems'])) > 0) ? 1 : 0);
}

// -- bootstrap ---------------------------------------------------------------

// The gate every test file checks.
define('PG_TEST_RUNNER', true);

// The time limit the run started with: none, since the command line ignores
// php.ini's max_execution_time, unless -d max_execution_time gives one. Every
// test starts with it again (see the run below).
define('PG_TEST_TIME_LIMIT', (int) ini_get('max_execution_time'));

// functions.php defines PG_FUNCTIONS_DIR itself and loads every module under
// includes/fn/. None of them needs a connection, a config file or a $_SERVER
// key just to be loaded, so nothing is faked here.
require_once($repository . '/pinegrap/functions.php');

// The ERP money helpers. bootstrap.php would pull in the whole module, much of
// which runs queries; money.php alone is pure arithmetic behind the same gate.
if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');

// The office, the picture and the widget families' files, which functions.php
// leaves to what uses them: many tests call them by name. That the product loads them on every way to them is read
// from the code (tests/functions_manifest_load_test.php), not seen here.
pg_office_load();
pg_picture_load();

foreach (array('accessibility', 'account', 'ad_region', 'affiliate_sign_up', 'billing_information', 'booking', 'calendar', 'cart', 'cart_link', 'cart_lists', 'catalog', 'checkout_lists', 'comments', 'data_view', 'error', 'express_order', 'folder_view', 'gallery', 'google_reviews', 'language', 'list_sources', 'menu', 'order_form', 'order_lists', 'order_preview', 'part_forms', 'photo_gallery', 'shipping_address', 'shipping_method', 'starters', 'tag_cloud', 'template', 'wishlist') as $family) {
	pg_widget_load($family);
}

// -- assertions --------------------------------------------------------------

// Failures of the test that is running, reset before each test.
$GLOBALS['pg_test_failures'] = array();
$GLOBALS['pg_test_assertions'] = 0;

function pg_test_record($passed, $label, $detail)
{
	$GLOBALS['pg_test_assertions']++;

	if (!$passed) {
		$GLOBALS['pg_test_failures'][] = (($label !== '') ? $label . ': ' : '') . $detail;
	}

	return $passed;
}

function pg_assert_same($expected, $actual, $label = '')
{
	return pg_test_record(
		$expected === $actual,
		$label,
		'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
}

// A test's sample of a web shell line, joined from its parts when the test
// runs: the function's name apart from its bracket, "$_" apart from the
// request variable's name. The detector gets the same text, and the file on
// disk holds no line an antivirus or the Security Scan's own marks would flag.
// Plain parts only, never an encoding: hiding a sample is what a shell does.
function pg_test_join()
{
	return implode('', func_get_args());
}

function pg_assert_true($actual, $label = '')
{
	return pg_test_record($actual === true, $label, 'expected true, got ' . var_export($actual, true));
}

function pg_assert_false($actual, $label = '')
{
	return pg_test_record($actual === false, $label, 'expected false, got ' . var_export($actual, true));
}

// A product file's source with the Cleanup tool's list of retired places
// (pg_clean_up_file_list() in includes/fn/files.php) taken out, for a test
// that checks no file names a retired file: the list names them to delete
// them on an updated site.
function pg_test_without_clean_up_list($path, $source)
{
	if ((string) $path !== 'includes/fn/files.php') {
		return (string) $source;
	}

	return (string) preg_replace('/\nfunction pg_clean_up_file_list\(\).*?\n\}\n/s', "\n", str_replace("\r\n", "\n", (string) $source));
}

function pg_assert_contains($needle, $haystack, $label = '')
{
	if (is_array($haystack)) {
		$found = in_array($needle, $haystack, true);
	} else {
		// Every string contains the empty one, as str_contains() answers from
		// PHP 8.0 on; strpos() before 8.0 warns "Empty needle" and returns false.
		$found = ((string) $needle === '') || (strpos((string) $haystack, (string) $needle) !== false);
	}

	return pg_test_record(
		$found,
		$label,
		var_export($haystack, true) . ' does not contain ' . var_export($needle, true));
}

// Whether a filter matches a test file: its name holds the filter, or the
// name of a test function its text declares does. Read as text, so that a
// file can be judged without loading it. PHP lists a function under its name
// in lower case, and the filter is compared with that.
function pg_test_file_is_wanted($file_name, $source, $filter)
{
	$filter = (string) $filter;

	if (($filter === '') || (strpos((string) $file_name, $filter) !== false)) {
		return true;
	}

	if (stripos((string) $source, $filter) === false) {
		return false;
	}

	preg_match_all('/\bfunction\s+&?\s*(test_[a-z0-9_\x80-\xff]*)/i', (string) $source, $matches);

	foreach ($matches[1] as $function) {
		if (strpos(strtolower($function), $filter) !== false) {
			return true;
		}
	}

	return false;
}

// Loads a test file in a scope of its own: what it assigns at its top, $file
// for one, would otherwise change the run's variables, and its tests would be
// left out without a word. The path has no name here for the same reason.
function pg_test_file_load()
{
	require_once(func_get_arg(0));
}

// The functions $functions lists after the first $count, of which $last was
// the last. PHP lists user functions in the order they were declared and
// takes none out, so a new one is always at the end; comparing the whole list
// at every test file would cost more than loading the files. Were the list
// ever ordered otherwise, the run stops rather than leave tests out.
function pg_test_functions_after($functions, $count, $last)
{
	if (($count > 0) && (!isset($functions[$count - 1]) || ($functions[$count - 1] !== $last))) {
		throw new RuntimeException('get_defined_functions() no longer lists the functions in the order they were declared.');
	}

	return array_slice($functions, $count);
}

// Vendored libraries ship as they are; tools/lint.php skips the same folders.
$vendored_directories = array();

foreach (array('includes/phpmailer', 'includes/stripe', 'includes/iyzipay-php', 'includes/boxpacker', 'includes/dompdf', 'assets/lib') as $relative) {
	$path = realpath(PG_FUNCTIONS_DIR . '/' . $relative);

	if ($path !== false) {
		$vendored_directories[] = $path . DIRECTORY_SEPARATOR;
	}
}

// A warning or notice inside a test is a bug the test would otherwise print
// and pass; turning it into an exception makes the test an ERROR. A
// deprecation raised inside a vendored library is the vendor's: one there
// would otherwise stop the whole run at the first test file that loads it.
set_error_handler(function ($severity, $message, $file, $line) use ($vendored_directories) {
	if (!(error_reporting() & $severity)) {
		return false;
	}

	if (($severity & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
		foreach ($vendored_directories as $directory) {
			if (strpos((string) $file, $directory) === 0) {
				return true;
			}
		}
	}

	throw new ErrorException($message, 0, $severity, $file, $line);
});

// -- discovery and run -------------------------------------------------------

$files = is_dir($tests_directory) ? glob($tests_directory . '/*_test.php') : array();
sort($files);
$part_files = ($part !== null) ? array_fill_keys(pg_test_part_files($files, $part[0]), true) : array_fill_keys($files, true);

// A filtered run ends at the last file the filter matches. The files before it
// are loaded even when they do not match: many tests use a constant, a stand-in
// class or a module an earlier file brought in, and a file's tests run before
// the next file is loaded, so what comes after the last match changes nothing.
$wanted_files = array();
$last_wanted = -1;

foreach ($files as $index => $file) {
	if (isset($part_files[$file]) && pg_test_file_is_wanted(basename($file), ($filter !== '') ? file_get_contents($file) : '', $filter)) {
		$wanted_files[$file] = true;
		$last_wanted = $index;
	}
}

$files = array_slice($files, 0, $last_wanted + 1);

// How many user functions are already filed under the file that declares
// them and which one was the last, and the test functions of each file by its
// real path.
$functions = get_defined_functions()['user'];
$filed_count = count($functions);
$filed_last = ($filed_count > 0) ? $functions[$filed_count - 1] : '';
$tests_by_file = array();

$passed = 0;
$failed = 0;
$errors = 0;
$red = array();
$slow = array();

// The test files that declare no test.
$empty = array();

// Product code that ends its request (exit() after an answer or an error
// screen, as a query without a connection does) would end the run inside the test that called it, with exit code 0
// and every later test left out. The run is red then, and names the test.
$GLOBALS['pg_test_running'] = 'the loading of the tests';
$GLOBALS['pg_test_finished'] = false;

register_shutdown_function(function () {
	if (!$GLOBALS['pg_test_finished']) {
		echo "\n" . 'STOPPED: the run ended in ' . $GLOBALS['pg_test_running'] . ' before its last test: product code called exit().' . "\n";
		exit(1);
	}
});

foreach ($files as $file) {

	$file_name = basename($file);
	$file_matches = ($filter === '') || (strpos($file_name, $filter) !== false);

	pg_test_file_load($file);

	// Listing the functions takes longer than loading a file: those of the
	// files between two matches are filed together at the next match.
	if (!isset($wanted_files[$file])) {
		continue;
	}

	// A test belongs to the file that declares it, not to the file whose
	// require happened to load it: a test file may require another one, at
	// its top or inside a test, and that file's tests must still run under
	// its own name when its turn comes. A diff of the functions declared
	// around this file's require would miss every test of a file loaded
	// earlier that way, so each new test function is filed under its own
	// file once, in the order it was declared.
	$functions = get_defined_functions()['user'];
	$new_functions = pg_test_functions_after($functions, $filed_count, $filed_last);

	foreach ($new_functions as $function) {
		if (strpos($function, 'test_') === 0) {
			$reflection = new ReflectionFunction($function);
			$tests_by_file[(string) $reflection->getFileName()][] = $function;
		}
	}

	if (count($new_functions) > 0) {
		$filed_count = count($functions);
		$filed_last = $functions[$filed_count - 1];
	}

	$tests = array();
	$real_file = (string) realpath($file);

	if (!isset($tests_by_file[$real_file])) {
		$empty[] = $file_name;
		continue;
	}

	foreach ($tests_by_file[$real_file] as $function) {

		if ($file_matches || (strpos($function, $filter) !== false)) {
			$tests[] = $function;
		}

	}

	if (count($tests) === 0) {
		continue;
	}

	echo $file_name . "\n";

	// A request has a session, and which files ran before these tests in the
	// same process depends on the filter and the part.
	if (!isset($_SESSION)) {
		$_SESSION = array();
	}

	foreach ($tests as $function) {

		// Product code raises its own limit (@set_time_limit(120) before an
		// image or a file job), and every call restarts PHP's timer. Windows
		// runs that timer on wall-clock time, Linux on CPU time only, so on
		// Windows the run died with "Maximum execution time of 120 seconds
		// exceeded" in whichever test was running two minutes after such a
		// call. Hosts may disable the function, which PHP 8 then lacks.
		if (function_exists('set_time_limit')) {
			@set_time_limit(PG_TEST_TIME_LIMIT);
		}

		$GLOBALS['pg_test_failures'] = array();
		$GLOBALS['pg_test_running'] = $file_name . ' ' . $function . '()';
		$error = null;
		$started = microtime(true);

		try {
			$function();
		} catch (Throwable $throwable) {
			$error = $throwable;
		}

		$took = microtime(true) - $started;

		if ($took > 0.5) {
			$slow[] = array($took, $file_name . ' ' . $function . '()');
		}

		if (($error !== null) || (count($GLOBALS['pg_test_failures']) > 0)) {
			$red[] = $file_name . ' ' . $function . '()';
		}

		if ($error !== null) {
			$errors++;
			echo '  ERROR ' . $function . "\n";
			echo '        ' . get_class($error) . ': ' . $error->getMessage()
				. ' (' . str_replace($repository . '/', '', $error->getFile()) . ':' . $error->getLine() . ')' . "\n";
		} elseif (count($GLOBALS['pg_test_failures']) > 0) {
			$failed++;
			echo '  FAIL  ' . $function . "\n";
		} else {
			$passed++;
			echo '  PASS  ' . $function . "\n";
		}

		// Assertions that failed before an exception are reported either way.
		foreach ($GLOBALS['pg_test_failures'] as $failure) {
			echo '        ' . str_replace("\n", "\n        ", $failure) . "\n";
		}

	}

}

$GLOBALS['pg_test_finished'] = true;
echo "\n";

// A part leaves its figures for the run that started it, beside its folder; a
// filter may have left it without a test.
if ($part !== null) {
	file_put_contents(sys_get_temp_dir() . '.json', json_encode(array('passed' => $passed, 'failed' => $failed, 'errors' => $errors,
		'assertions' => $GLOBALS['pg_test_assertions'], 'red' => $red, 'slow' => $slow, 'empty' => $empty, 'files' => array_map('basename', array_keys($part_files)))));

	exit((($failed + $errors + count($empty)) > 0) ? 1 : 0);
}

foreach ($empty as $file_name) {
	echo 'STOPPED: ' . $file_name . " declares no test.\n";
}

if (($passed + $failed + $errors + count($empty)) === 0) {
	echo (($filter !== '') ? 'No tests matched: ' . $filter : 'No tests found in tests/') . "\n";
	exit(1);
}

if (($filter === '') && (count($slow) > 0)) {
	echo pg_test_slow_text($slow) . "\n";
}

echo 'Ran ' . $GLOBALS['pg_test_assertions'] . ' assertion(s).' . "\n";
echo $passed . ' passed, ' . $failed . ' failed, ' . $errors . ' errors' . "\n";

exit((($failed + $errors + count($empty)) > 0) ? 1 : 0);
