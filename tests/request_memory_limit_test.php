<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an ordinary request takes under PHP's default memory_limit of 128 MB
 * without OPcache, as a budget: the bare load of a visitor's page, a panel
 * screen, a Site API call and the general job, each in a process of its own,
 * in Turkish. A request adds its own work to its load: 5 to 15 MB on a
 * visitor's page or a list. Also the one function that raises the limit, and
 * what the installer and System Status advise.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs PHP code in a process of its own; array(exit code, output).
function request_memory_limit_test_run($code, $limit, $settings = '')
{
	$file = tempnam(sys_get_temp_dir(), 'pg_request_memory_');

	file_put_contents($file, '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
' . $code);

	$lines = array();
	$exit = 1;

	exec(escapeshellarg(PHP_BINARY) . ' -d opcache.enable_cli=0 -d memory_limit=' . $limit . ' -d display_errors=1 ' . $settings . ' ' . escapeshellarg($file) . ' 2>&1', $lines, $exit);

	unlink($file);

	return array($exit, implode("\n", $lines));
}

// The peak in MB of a load, with the words of a page of $words words read in
// Turkish; null when the process ended before.
function request_memory_limit_test_peak($load, $limit)
{
	list($exit, $output) = request_memory_limit_test_run('
define("ECOMMERCE", true);
define("SOFTWARE_LANGUAGE", "tr");
require_once(PG_FUNCTIONS_DIR . "/functions.php");
' . $load . '
$words = array_keys((array) json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . "/includes/local/tr/s.json"), true));
foreach (array_slice($words, 0, 2000) as $word) {
	lang((string) $word);
}
echo "peak:" . (memory_get_peak_usage(true) / 1048576);', $limit);

	$at = strpos($output, 'peak:');

	pg_assert_true(($exit === 0) && ($at !== false), 'the load is read under ' . $limit . ': ' . substr($output, 0, 300));

	return ($at === false) ? null : (float) substr($output, $at + 5);
}

// Each load, its ceiling in MB and the limit it is read under. The first two
// have to leave a request its own 16 MB and 12 more under PHP's default; the
// others do not fit it, live by the raise (pg_memory_limit_raise()) and may
// only not grow. The general job loads its part of the Workspace; a tick with
// something due loads the whole module, which the Site API line holds and guards.
function request_memory_limit_test_loads()
{
	return array(
		"a visitor's page" => array(100, '128M', ''),
		'a panel screen' => array(100, '128M', 'require_once(PG_FUNCTIONS_DIR . "/includes/workspace/parts.php"); ws_part("dashboard");'),
		'the general job, nothing due' => array(100, '256M', 'require_once(PG_FUNCTIONS_DIR . "/includes/workspace/parts.php"); ws_part("job");'),
		'a Site API call' => array(172, '256M', 'define("PG_API_ENTRY", true); define("PG_INIT_LOADED", true); require_once(PG_FUNCTIONS_DIR . "/includes/api/bootstrap.php"); require_once(PG_FUNCTIONS_DIR . "/includes/workspace/api.php");'),
	);
}

function test_request_memory_limit_each_load_keeps_its_budget()
{
	foreach (request_memory_limit_test_loads() as $name => $load) {
		$peak = request_memory_limit_test_peak($load[2], $load[1]);

		if ($peak === null) {
			continue;
		}

		fwrite(STDOUT, sprintf("%s, bare load in Turkish: %.1f MB of its %d on PHP %s\n", $name, $peak, $load[0], PHP_VERSION));

		pg_assert_true($peak <= $load[0], sprintf('the bare load of %s stays within %d MB, it takes %.1f: run php tools/measure_load.php and see which file grew or came in that only one screen, one driver or one job needs (docs/memory/platform/request-memory-limit.md)', $name, $load[0], $peak));
	}
}

// Files of one screen or one step, loaded where they are used: neither
// functions.php nor a file it loads brings them.
function test_request_memory_limit_files_loaded_where_used()
{
	list($exit, $output) = request_memory_limit_test_run('define("ECOMMERCE", true); require_once(PG_FUNCTIONS_DIR . "/functions.php"); echo "loaded:" . implode(",", array_map("basename", get_included_files()));', '256M');

	pg_assert_true(($exit === 0) && (strpos($output, 'loaded:') !== false), 'functions.php is read: ' . substr($output, 0, 300));

	$loaded = explode(',', substr($output, (int) strpos($output, 'loaded:') + 7));

	pg_assert_true(in_array('form_account.php', $loaded, true), 'the list holds what every request loads');

	foreach (array('form_account_mails.php', 'form_gives.php', 'form_finish.php') as $file) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/includes/fn/' . $file) && !in_array($file, $loaded, true), $file . ' is not part of every request');
	}
}

function test_request_memory_limit_raise()
{
	$code = 'require PG_FUNCTIONS_DIR . "/includes/fn/memory_limit.php"; echo json_encode(array(pg_memory_limit_raise(%s), pg_memory_limit_now(), pg_memory_limit_given()));';
	$heavy = 256 * 1024 * 1024;

	foreach (array(
		array('128M', '', array(true, $heavy, 128 * 1024 * 1024), 'a lower limit is raised'),
		array('512M', '', array(true, 512 * 1024 * 1024, 512 * 1024 * 1024), 'a higher one is never lowered'),
		array('-1', '', array(true, 0, 0), 'no limit is left alone'),
		array('128M', '200 * 1024 * 1024', array(true, 200 * 1024 * 1024, 128 * 1024 * 1024), 'as far as it is asked'),
	) as $case) {
		list(, $output) = request_memory_limit_test_run(sprintf($code, $case[1]), $case[0]);
		pg_assert_same($case[2], json_decode($output, true), $case[3]);
	}

	list(, $output) = request_memory_limit_test_run(sprintf($code, ''), '128M', '-d disable_functions=ini_set');
	pg_assert_same(array(false, 128 * 1024 * 1024, 128 * 1024 * 1024), json_decode($output, true), 'a host that forbids it: said, without a word on the page');
}

// Before functions.php, and on every request: a worker that served a raised
// request hands its memory to the next one, which fails under a lower limit.
function test_request_memory_limit_raised_before_the_code_is_read()
{
	foreach (array('init.php' => 'require(dirname(__FILE__) . \'/functions.php\');', 'install/index.php' => 'require (dirname(__FILE__) . \'/../functions.php\');', 'router.php' => 'require (dirname(__FILE__) . \'/functions.php\');') as $file => $code) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$raise = strpos($source, 'pg_memory_limit_raise();');
		$load = strpos($source, $code);

		pg_assert_true(($raise !== false) && ($load !== false) && ($raise < $load), $file);
	}
}

function test_request_memory_limit_bytes_and_advice()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/memory_limit.php');

	pg_assert_same(array(134217728, 1073741824, 65536, 4096, 0, 0, 0), array_map('pg_memory_limit_bytes', array('128M', '1g', '64K', '4096', '-1', '', '0')));

	$both = pg_memory_limit_advice(false, 134217728);

	pg_assert_same('', pg_memory_limit_advice(true, 134217728), 'OPcache on: nothing to ask for');
	pg_assert_contains('256M', $both, 'off under the default limit: both cures');
	pg_assert_true(strpos(pg_memory_limit_advice(false, 268435456), '256M') === false, 'off with room: OPcache alone');
	pg_assert_same(pg_memory_limit_advice(false, 268435456), pg_memory_limit_advice(false, 0), 'no limit is room');
	pg_assert_true(strpos(pg_memory_limit_advice(false, 134217728, false), $both . ' ') === 0, 'a host that forbids the raise is told so as well');
}

// A panel request that ran out of memory answers with a sentence; a
// visitor's says nothing of the server.
function test_request_memory_limit_ran_out()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/memory_limit.php');

	pg_assert_true(pg_memory_limit_ran_out('Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes)'));
	pg_assert_true(!pg_memory_limit_ran_out('Maximum execution time of 30 seconds exceeded'));

	$errors = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/errors.php');
	pg_assert_contains("defined('USER_ROLE') && ((int) USER_ROLE < 3)", $errors, 'staff only');

	list(, $output) = request_memory_limit_test_run('
require PG_FUNCTIONS_DIR . "/functions.php";
require PG_FUNCTIONS_DIR . "/includes/fn/memory_limit.php";
ini_set("display_errors", "0");
ini_set("log_errors", "0");
$_SERVER["SCRIPT_NAME"] = "/pinegrap/api.php";
ob_start();
register_shutdown_function(function () {
	unset($GLOBALS["room"]);
	fwrite(STDERR, "ran:");
	pg_memory_limit_answer();
});
echo "half an answer";
$room = str_repeat(" ", 524288);
$fill = array();
while (true) {
	$fill[] = str_repeat("x", 1048576);
}', '110M');

	// Some builds of PHP 7.1 end the process at the memory error and run no
	// shutdown function: there the page stays blank.
	$at = strpos($output, 'ran:');

	if ($at === false) {
		fwrite(STDOUT, 'PHP ' . PHP_VERSION . " runs no shutdown function after the memory ran out\n");

		return;
	}

	$answer = json_decode(substr($output, $at + 4), true);

	pg_assert_same('error', is_array($answer) ? $answer['status'] : $output, 'the half answer is dropped, JSON is sent');
	pg_assert_contains('256M', is_array($answer) ? $answer['message'] : '', 'what to ask the host for');
}

function test_request_memory_limit_advice_is_translated()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/memory_limit.php');

	pg_assert_true(preg_match_all("/lang\\('([^']+)'\\)/", $source, $found) >= 5, 'the sentences of memory_limit.php');

	foreach (array('tr', 'de', 'es', 'fr') as $language) {
		foreach (array_merge($found[1], array('PHP memory', 'PHP Memory', 'OPcache off')) as $text) {
			$words = (array) json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/' . strtolower($text[0]) . '.json'), true);
			pg_assert_true(isset($words[$text]), $language . ': ' . $text);
		}
	}
}
