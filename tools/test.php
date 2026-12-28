<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the unit tests under tests/. No Composer, no PHPUnit, no database:
 * the product's function modules are loaded the way a request loads them,
 * minus init.php and the connection, so only code that does not touch the
 * database can be tested here.
 *
 * Usage:  php tools/test.php [filter]
 *         With a filter, only test files whose name contains it, and test
 *         functions whose name contains it, are run. The files after the last
 *         one that matches are not loaded.
 * Exit:   0 when every test passes, 1 on any failure or error (or when a
 *         filter matched nothing, or a test ended the run).
 *
 * Adding a test file: create tests/<subject>_test.php with the Pinegrap
 * header and the gate `if (!defined('PG_TEST_RUNNER')) { exit; }`, then write
 * one function per behaviour, named test_<subject>_<what_it_checks>. Every
 * function starting with test_ is picked up and run in the order it is
 * declared, files in name order. Function names share one global namespace
 * across all test files, so keep the subject prefix. Check results with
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

$filter = isset($argv[1]) ? (string) $argv[1] : '';

$repository = dirname(__DIR__);
$tests_directory = $repository . '/tests';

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

foreach (array('accessibility', 'account', 'ad_region', 'affiliate_sign_up', 'billing_information', 'booking', 'calendar', 'cart', 'cart_link', 'cart_lists', 'catalog', 'checkout_lists', 'comments', 'data_view', 'error', 'express_order', 'folder_view', 'gallery', 'google_reviews', 'language', 'list_sources', 'menu', 'order_form', 'order_lists', 'order_preview', 'part_forms', 'photo_gallery', 'shipping_address', 'shipping_method', 'starters', 'tag_cloud', 'wishlist') as $family) {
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

// A filtered run ends at the last file the filter matches. The files before it
// are loaded even when they do not match: many tests use a constant, a stand-in
// class or a module an earlier file brought in, and a file's tests run before
// the next file is loaded, so what comes after the last match changes nothing.
$wanted_files = array();
$last_wanted = -1;

foreach ($files as $index => $file) {
	if (pg_test_file_is_wanted(basename($file), ($filter !== '') ? file_get_contents($file) : '', $filter)) {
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

	require_once($file);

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

	foreach ((isset($tests_by_file[$real_file]) ? $tests_by_file[$real_file] : array()) as $function) {

		if ($file_matches || (strpos($function, $filter) !== false)) {
			$tests[] = $function;
		}

	}

	if (count($tests) === 0) {
		continue;
	}

	echo $file_name . "\n";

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

		try {
			$function();
		} catch (Throwable $throwable) {
			$error = $throwable;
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

if (($passed + $failed + $errors) === 0) {
	echo (($filter !== '') ? 'No tests matched: ' . $filter : 'No tests found in tests/') . "\n";
	exit(1);
}

echo 'Ran ' . $GLOBALS['pg_test_assertions'] . ' assertion(s).' . "\n";
echo $passed . ' passed, ' . $failed . ' failed, ' . $errors . ' errors' . "\n";

exit((($failed + $errors) > 0) ? 1 : 0);
