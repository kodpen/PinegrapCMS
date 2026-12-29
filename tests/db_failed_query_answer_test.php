<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a request answers when a database query fails: a lost
 * connection is the guard's "temporarily unavailable" answer
 * (includes/db_guard.php) in the shape the caller reads, any other failed
 * query is logged and answered with the plain sentence. Run in a process of
 * its own, as output_error() ends the request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// What $call printed and whether it came back. $before stands in for parts
// of the site the process has not loaded, the guard among them.
function _db_failed_query_run($before, $call)
{
	return pg_test_php_run('$log = tempnam(sys_get_temp_dir(), "pglog"); ini_set("log_errors", "1"); ini_set("error_log", $log);'
		. "define('PG_FUNCTIONS_DIR', \$pg_dir);"
		. 'class db { public static $con = null; }'
		. 'function lang($text) { return $text; }'
		. $before
		. "require \$pg_dir . '/includes/fn/core.php';"
		. 'register_shutdown_function(function () { $printed = ob_get_clean(); $logged = (string) file_get_contents($GLOBALS["log"]); unlink($GLOBALS["log"]);'
		. ' echo json_encode(array("printed" => $printed, "returned" => !empty($GLOBALS["returned"]), "logged" => $logged)); });'
		. 'ob_start();' . $call . '$GLOBALS["returned"] = true;');
}

function _db_failed_query_guard($answer)
{
	return 'function pg_db_guard_stop_if_lost() { ' . ($answer ? 'echo "guard"; exit;' : '') . ' }';
}

function test_output_error_gives_the_guards_answer_when_the_connection_was_lost()
{
	$run = _db_failed_query_run(_db_failed_query_guard(true), 'output_error("Query failed.");');

	pg_assert_same(array('printed' => 'guard', 'returned' => false, 'logged' => ''), $run);
}

function test_output_error_keeps_its_own_answer_otherwise()
{
	$run = _db_failed_query_run(_db_failed_query_guard(false), 'output_error("Query failed.");');
	pg_assert_contains('Query failed.', $run['printed'] ?? json_encode($run));

	// The installer and the update do not load the guard: their own error.
	$run = _db_failed_query_run('define("INSTALL_OR_UPDATE", true);', 'output_error("Query failed.");');
	pg_assert_contains('Query failed.', $run['printed'] ?? json_encode($run));
	pg_assert_false(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php'), 'db_guard'), 'the installer runs without the guard');
}

// A caller that takes the error as an exception still gets one.
function test_output_error_still_throws_where_it_is_asked_to()
{
	$run = _db_failed_query_run(_db_failed_query_guard(true),
		'pg_error_throws(true); try { output_error("Query failed."); } catch (RuntimeException $e) { echo "thrown"; }');

	pg_assert_same(array('printed' => 'thrown', 'returned' => true, 'logged' => ''), $run);
}

// The Site API and MCP answer JSON: the error reaches api_fault_guard() as an
// exception, never the client as a page with the status 200. A lost connection
// is still the guard's own 503.
function test_output_error_throws_for_the_site_api_and_mcp()
{
	$api = 'define("PG_API_ENTRY", true); function api_fault_guard() {}';
	$call = 'try { output_error("Query failed."); } catch (RuntimeException $e) { echo "thrown: " . $e->getMessage(); }';

	$run = _db_failed_query_run(_db_failed_query_guard(false) . $api, $call);
	pg_assert_same('thrown: Query failed.', $run['printed'] ?? json_encode($run));

	$run = _db_failed_query_run(_db_failed_query_guard(true) . $api, $call);
	pg_assert_same('guard', $run['printed'] ?? json_encode($run));
}

function test_a_failed_query_is_logged_and_ends_the_request()
{
	$run = _db_failed_query_run(_db_failed_query_guard(false), 'pg_db_failed("the reason");');

	pg_assert_contains('Query failed.', $run['printed'] ?? json_encode($run));
	pg_assert_false(strpos($run['printed'] ?? '', 'the reason'), 'the reason is not in the answer');
	pg_assert_contains('Pinegrap: query failed: the reason', $run['logged'] ?? json_encode($run));
	pg_assert_same(false, $run['returned'] ?? null);
}

// get_file.php answers without functions.php, with an output_error() of its
// own. In a namespace, where the test's mysqli_error() stands in for PHP's.
function test_a_files_failed_query_is_logged_and_answered_with_the_plain_sentence()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_file.php');
	preg_match('/^function output_error\(.*?^\}/ms', $source, $match);

	$answer = function ($reason) use ($match) {
		return pg_test_php_run('eval(' . var_export('namespace PgFile; $log = tempnam(sys_get_temp_dir(), "pglog"); ini_set("log_errors", "1"); ini_set("error_log", $log);'
			. 'class db { public static $con = true; }'
			. 'function mysqli_error($con) { return ' . var_export($reason, true) . '; }'
			. ($match[0] ?? '')
			. 'register_shutdown_function(function () { $printed = ob_get_clean(); $logged = (string) file_get_contents($GLOBALS["log"]); unlink($GLOBALS["log"]);'
			. ' echo json_encode(array("printed" => $printed, "logged" => $logged)); });'
			. 'ob_start(); output_error("Query failed.");', true) . ');');
	};

	$run = $answer('the reason');
	pg_assert_contains('Error: Query failed.</div>', $run['printed'] ?? json_encode($run));
	pg_assert_false(strpos($run['printed'] ?? '', 'the reason'), 'the reason is not in the answer');
	pg_assert_contains('Query failed. the reason', $run['logged'] ?? json_encode($run));

	// A file that is missing or refused is no database error: nothing to log.
	$run = $answer('');
	pg_assert_contains('Error: Query failed.</div>', $run['printed'] ?? json_encode($run));
	pg_assert_same('', $run['logged'] ?? json_encode($run));
}

// The installer runs before there is a site to log for and says its own reason.
function test_no_request_ends_by_printing_the_databases_own_text()
{
	$found = array();
	$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS),
		function ($file) {
			return $file->isDir() ? !in_array($file->getFilename(), array('install', 'vendor', 'data', 'local', 'assets'), true) : ($file->getExtension() === 'php');
		}
	));

	foreach ($files as $file) {
		if (preg_match('/\b(exit|die)\s*\(\s*mysqli_(connect_)?error\s*\(/', (string) file_get_contents($file->getPathname()))) {
			$found[] = $file->getFilename();
		}
	}

	pg_assert_same(array(), $found);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_contains('$result = mysqli_query(db::$con, $query) or pg_db_failed();', $source, 'the head of a panel screen');
}

// The two jobs handle a failed query as the other jobs do.
function test_membership_and_recurring_payment_jobs_use_the_shared_answer()
{
	foreach (array('membership_job.php' => 6, 'recurring_payment_job.php' => 3) as $file => $queries) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same($queries, substr_count($source, ' or pg_db_failed();'), $file);
		pg_assert_same($queries, preg_match_all('/\$result = (db_q|mysqli_query)\(/', $source), $file . ': no query without it');
		pg_assert_false(strpos($source, 'mysqli_error('), $file);
	}
}

// The first query of the Site API and of MCP fails for a site without the
// API's tables; a lost connection there is an outage, not a missing upgrade.
function test_api_doors_ask_whether_the_connection_was_lost()
{
	foreach (array('includes/api/bootstrap.php' => 'function api_run()', 'includes/mcp/protocol.php' => 'function pg_mcp_gate()') as $file => $door) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$start = (int) strpos($source, $door);

		pg_assert_contains('api_fail_if_database_lost();', substr($source, $start, (int) strpos($source, "'not_installed'", $start) - $start), $file);
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/db.php');
	pg_assert_true((bool) preg_match('/api_fail_if_database_lost\(\);.*?api_query_stop\(\$message\);/s', $source), 'a query of a route');
}

function test_api_answers_database_unavailable_only_for_a_lost_connection()
{
	$run = function ($errno) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');
		preg_match('/^function api_fail_if_database_lost\(\) \{.*?^\}/ms', $source, $match);

		return pg_test_php_run('function pg_db_guard_errno() { return ' . (int) $errno . '; }'
			. 'function pg_db_guard_lost_status($errno, $status) { return ($errno === 2006) ? 503 : 0; }'
			. 'function api_fail_database_unavailable() { echo json_encode("unavailable"); exit; }'
			. ($match[0] ?? '') . ' api_fail_if_database_lost(); echo json_encode("returned");');
	};

	pg_assert_same('unavailable', $run(2006));
	pg_assert_same('returned', $run(1146), 'a missing table is not an outage');
}
