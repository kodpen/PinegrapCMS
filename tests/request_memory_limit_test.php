<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an ordinary request takes under PHP's default memory_limit of 128 MB
 * without OPcache, as a budget: the bare load of a visitor's page, a panel
 * screen, a Site API call and the general job (tools/load_peaks.php), each in
 * a process of its own, in Turkish. A request adds its own work to its load: 5 to 15 MB on a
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

require_once(dirname(__DIR__) . '/tools/load_peaks.php');

function test_request_memory_limit_each_load_keeps_its_budget()
{
	foreach (pg_loads() as $name => $load) {
		$peak = pg_load_peak($load);

		if (!is_array($peak)) {
			pg_assert_true(false, 'the load of ' . $name . ' is read under ' . $load[1] . ': ' . substr($peak, 0, 300));

			continue;
		}

		fwrite(STDOUT, pg_load_line($name, $load, $peak) . "\n");

		pg_assert_true($peak['used'] <= $load[0], sprintf('the bare load of %s stays within %d MB, it takes %.2f: run php tools/measure_load.php and see which file grew or came in that only one screen, one driver or one job needs (docs/memory/platform/request-memory-limit.md)', $name, $load[0], $peak['used']));
	}
}

// Files of one screen or one step, loaded where they are used: neither
// functions.php nor a file it loads brings them.
function test_request_memory_limit_files_loaded_where_used()
{
	list($exit, $output) = pg_load_run('define("ECOMMERCE", true); require_once(PG_FUNCTIONS_DIR . "/functions.php"); echo "loaded:" . implode(",", array_map("basename", get_included_files()));', '256M');

	pg_assert_true(($exit === 0) && (strpos($output, 'loaded:') !== false), 'functions.php is read: ' . substr($output, 0, 300));

	$loaded = explode(',', substr($output, (int) strpos($output, 'loaded:') + 7));

	// The mails of the press on a confirmation link.
	foreach (array('form_join_mail.php', 'form_submitted_mail.php') as $file) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/includes/fn/' . $file) && !in_array($file, $loaded, true), $file . ' is not part of every request');
	}

	pg_assert_true(in_array('form_account.php', $loaded, true), 'the list holds what every request loads');

	foreach (array('bank_number.php', 'customer_quantity_limit.php', 'form_account_mails.php', 'form_gives.php', 'form_finish.php', 'form_paid_link.php', 'privacy_erase_state.php', 'privacy_retention_overview.php', 'explorer_artifacts.php') as $file) {
		pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/includes/fn/' . $file) && !in_array($file, $loaded, true), $file . ' is not part of every request');
	}

	$office = array_filter($loaded, function ($file) {
		return (strpos($file, 'office') === 0) && ($file !== 'office_load.php');
	});

	pg_assert_same(array(), array_values($office), 'the office files are not part of every request');

	pg_assert_same(array(), array_values(array_intersect(request_memory_limit_picture_files(), $loaded)), 'the picture files are not part of every request');
}

// The one loader brings every office file functions.php leaves out, the second
// call as well as the first, and after one of them was loaded alone.
function test_request_memory_limit_the_office_files_come_together()
{
	list($exit, $output) = pg_load_run('require_once(PG_FUNCTIONS_DIR . "/functions.php"); require_once(PG_FUNCTIONS_DIR . "/includes/fn/office.php"); pg_office_load(); pg_office_load(); echo "loaded:" . implode(",", array_map("basename", get_included_files()));', '256M');

	pg_assert_true(($exit === 0) && (strpos($output, 'loaded:') !== false), 'the office files are read: ' . substr($output, 0, 300));

	$loaded = explode(',', substr($output, (int) strpos($output, 'loaded:') + 7));

	foreach (array('', '_pptx_design', '_edit', '_formula', '_shift', '_sheets', '_format', '_size', '_docx_format', '_docx_kind', '_docx_paragraphs', '_docx_link', '_docx_table', '_docx_picture', '_new') as $part) {
		pg_assert_true(in_array('office' . $part . '.php', $loaded, true), 'office' . $part . '.php is loaded');
	}
}

// The files pg_picture_load() brings, the ones image_editor.php requires
// among them.
function request_memory_limit_picture_files()
{
	return array(
		'image_editor.php', 'image_editor_data.php', 'image_editor_design.php', 'image_editor_drop.php',
		'image_editor_unkept.php', 'image_editor_words.php', 'picture_translation.php', 'picture_drawing.php',
		'drawing_3d.php', 'drawing_3d_layer.php', 'drawing_3d_things.php', 'problem_report.php',
		'problem_report_send.php', 'push_broker.php',
	);
}

// The one loader brings every picture file, after one of them was loaded
// alone and called twice; the two files every panel page asks for its marks
// answer without the rest.
function test_request_memory_limit_the_picture_files_come_together()
{
	$names = 'implode(",", array_map("basename", get_included_files()))';

	list($exit, $output) = pg_load_run('require_once(PG_FUNCTIONS_DIR . "/functions.php"); require_once(PG_FUNCTIONS_DIR . "/includes/fn/picture_translation.php"); pg_picture_load(); pg_picture_load(); echo "loaded:" . ' . $names . ';', '256M');

	pg_assert_true(($exit === 0) && (strpos($output, 'loaded:') !== false), 'the picture files are read: ' . substr($output, 0, 300));
	pg_assert_same(array(), array_values(array_diff(request_memory_limit_picture_files(), explode(',', substr($output, (int) strpos($output, 'loaded:') + 7)))), 'every picture file is loaded');

	list($exit, $output) = pg_load_run('require_once(PG_FUNCTIONS_DIR . "/functions.php"); define("USER_LOGGED_IN", true); $tag = pg_picture_tr_auto_tag(); echo "tag:" . $tag . "loaded:" . ' . $names . ';', '256M');

	pg_assert_same(0, $exit, 'the panel\'s footer asks the marks: ' . substr($output, 0, 300));
	pg_assert_true(strpos($output, 'picture_translation.php') !== false, 'the file of the marks is loaded');
	pg_assert_true(strpos($output, 'image_editor.php') === false, 'the rest of the picture files is not');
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
		list(, $output) = pg_load_run(sprintf($code, $case[1]), $case[0]);
		pg_assert_same($case[2], json_decode($output, true), $case[3]);
	}

	list(, $output) = pg_load_run(sprintf($code, ''), '128M', '-d disable_functions=ini_set');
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

	list(, $output) = pg_load_run('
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

// Builds of PHP 7.1, 7.4 and 8.1 run no shutdown function after a memory error,
// so the Workspace's load is weighed before it starts.
function test_request_memory_limit_a_load_is_weighed_before_it_starts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/memory_limit.php');

	$mb = 1048576;

	foreach (array(
		array(128, 80, 80, 50, false, 'less room than the load needs'),
		array(128, 70, 72, 50, true, 'enough room'),
		array(128, 80, 2, 50, true, 'a warm worker of PHP 7 takes memory it already holds, which the limit does not count'),
		array(0, 300, 300, 50, true, 'no limit'),
	) as $case) {
		pg_assert_same($case[4], pg_memory_limit_fits($case[0] * $mb, $case[1] * $mb, $case[2] * $mb, $case[3] * $mb), $case[5]);
	}

	$folder = sys_get_temp_dir() . '/pg_weigh_' . getmypid();
	mkdir($folder);
	file_put_contents($folder . '/loader.php', "<?php\nrequire_once(PG_FUNCTIONS_DIR . '/one.php');\nrequire_once(PG_FUNCTIONS_DIR . '/two.php');\nrequire_once(PG_FUNCTIONS_DIR . '/gone.php');\n");
	file_put_contents($folder . '/one.php', str_repeat(' ', 100000));
	file_put_contents($folder . '/two.php', str_repeat(' ', 200000));

	pg_assert_same(300000, pg_memory_limit_unread($folder . '/loader.php', $folder, array()), 'the files a loader still has to read');
	pg_assert_same(200000, pg_memory_limit_unread($folder . '/loader.php', $folder, array(realpath($folder . '/one.php'))), 'one read already is left out');

	array_map('unlink', glob($folder . '/*'));
	rmdir($folder);

	pg_assert_true(pg_memory_limit_unread(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php', PG_FUNCTIONS_DIR, array()) > 5 * $mb, 'the Workspace\'s own list is read');
}

// The load itself, in the process of a host that keeps memory_limit at 128M.
function test_request_memory_limit_the_workspace_says_what_to_ask_for()
{
	$code = 'define("ECOMMERCE", true); define("USER_ROLE", %d); require_once(PG_FUNCTIONS_DIR . "/functions.php"); require_once(PG_FUNCTIONS_DIR . "/includes/fn/memory_limit.php"); ob_start(); pg_memory_limit_load(PG_FUNCTIONS_DIR . "/includes/workspace/bootstrap.php", false, %s); echo "went on";';

	list(, $output) = pg_load_run(sprintf($code, 0, '"fpm-fcgi"'), '100M');
	pg_assert_contains('256M', $output, 'staff read what to ask the host for');
	pg_assert_true(strpos($output, 'went on') === false, 'the load is not started');

	foreach (array(array(3, '"fpm-fcgi"', '100M', 'a visitor'), array(0, '"cli"', '100M', 'a job'), array(0, '"fpm-fcgi"', '256M', 'room enough')) as $case) {
		list(, $output) = pg_load_run(sprintf($code, $case[0], $case[1]), $case[2]);
		pg_assert_contains('went on', $output, $case[3] . ' goes on');
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	$at = strpos($source, 'pg_memory_limit_load(__FILE__)');
	pg_assert_true(($at !== false) && ($at < strpos($source, 'require_once(')), 'the Workspace asks before its first file');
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
