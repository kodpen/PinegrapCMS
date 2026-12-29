<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answer of a request to api.php that failed because the
 * software files were replaced under it (includes/update_fault.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/update_fault.php');

function test_update_fault_counts_only_while_files_are_placed()
{
	$now = 1766300000;
	$claim = array('phase' => 'place', 'beat' => $now - 3, 'finished' => null);

	pg_assert_true(pg_update_fault_replacing($claim, true, $now - 1, $now), 'began while the files are placed');
	pg_assert_true(pg_update_fault_replacing($claim, true, $now - 60, $now), 'began before');
	pg_assert_false(pg_update_fault_replacing($claim, false, $now - 1, $now), 'the process that placed them is gone');
	pg_assert_true(pg_update_fault_replacing($claim, null, $now - 1, $now), 'no locks on this server');
	pg_assert_false(pg_update_fault_replacing(array('phase' => 'place', 'beat' => $now - PG_UPDATE_FAULT_UNLOCKED), null, $now - 1, $now), 'no locks, and long dead');

	foreach (array('unpack', 'check', 'take', 'beside', 'ready') as $phase) {
		pg_assert_false(pg_update_fault_replacing(array('phase' => $phase, 'beat' => $now), true, $now - 1, $now), $phase . ' changes no file');
	}

	pg_assert_false(pg_update_fault_replacing(null, true, $now - 1, $now), 'no run');
	pg_assert_false(pg_update_fault_replacing(array('phase' => 'place', 'beat' => $now + 3600), true, $now, $now), 'a clock that moved');
}

function test_update_fault_after_the_replacement_ended()
{
	$now = 1766300000;
	$claim = array('phase' => 'place', 'beat' => $now - 2, 'finished' => 'Success.');

	pg_assert_true(pg_update_fault_replacing($claim, false, $now - 10, $now), 'the request had begun before it ended');
	pg_assert_false(pg_update_fault_replacing($claim, false, $now - 1, $now), 'the request began after it');
}

function test_update_fault_reads_the_run_of_the_updater()
{
	$folder = sys_get_temp_dir() . '/pg_update_fault_' . bin2hex(random_bytes(6));
	mkdir($folder);

	$state = array('run' => 'aabbccddeeff', 'started' => time() - 5, 'phase' => 'place', 'archive' => 'a.zip', 'work' => '');

	pg_assert_false(pg_update_fault_now($folder, time() - 5), 'no update');

	$lock = pg_extract_archive_lock($folder);
	pg_extract_archive_claim_write($folder, $state, 'key');
	pg_assert_true(pg_update_fault_now($folder, time()), 'a run that holds its lock');

	pg_extract_archive_claim_write($folder, array('phase' => 'unpack') + $state, 'key');
	pg_assert_false(pg_update_fault_now($folder, time()), 'a run that still unpacks');

	// A killed run: its lock goes with its process, its claim stays.
	pg_extract_archive_claim_write($folder, $state, 'key');
	fclose($lock);
	pg_assert_false(pg_update_fault_now($folder, time() - 5), 'a killed run');

	$lock = pg_extract_archive_lock($folder);
	pg_assert_true(is_resource($lock), 'the look keeps no lock');
	fclose($lock);

	pg_extract_archive_claim_write($folder, $state, 'key', 'Success.');
	pg_assert_true(pg_update_fault_now($folder, time() - 5), 'ended while the request ran');
	pg_assert_false(pg_update_fault_now($folder, time() + 5), 'ended before the request');

	array_map('unlink', glob($folder . '/*'));
	rmdir($folder);
}

function test_update_fault_errors_of_two_versions()
{
	pg_assert_true(pg_update_fault_fits(E_ERROR, 'Uncaught Error: Call to undefined function pg_x() in /a.php:3'), 'before the handlers');
	pg_assert_true(pg_update_fault_fits(E_ERROR, 'Uncaught ArgumentCountError: Too few arguments'), 'a changed signature');
	pg_assert_true(pg_update_fault_fits(E_COMPILE_ERROR, "Cannot redeclare pg_x()"), 'a function that moved');
	pg_assert_true(pg_update_fault_fits(E_COMPILE_ERROR, "require(): Failed opening required 'a.php'"), 'a file that went');
	pg_assert_false(pg_update_fault_fits(E_ERROR, 'Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes)'), 'memory');
	pg_assert_false(pg_update_fault_fits(E_ERROR, 'Maximum execution time of 30 seconds exceeded'), 'time');
	pg_assert_false(pg_update_fault_fits(E_ERROR, 'Uncaught RuntimeException: Query failed.'), 'an exception');
	pg_assert_false(pg_update_fault_fits(E_WARNING, 'Undefined variable $x'), 'a warning');
}

function test_update_fault_body_says_what_may_be_done()
{
	$body = pg_update_fault_body();

	pg_assert_same('error', $body['status']);
	pg_assert_same('updating', $body['code']);
	pg_assert_same(PG_UPDATE_FAULT_RETRY_AFTER, $body['retry_after']);
	pg_assert_true($body['message'] !== '');
}

// Not guarded, the request is answered as before.
function test_update_fault_is_asked_only_by_api_php()
{
	pg_assert_false(pg_update_fault_guarded());
	pg_assert_false(pg_update_fault_answer());

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/api.php');
	$guard = strpos($source, 'pg_update_fault_guard();');

	pg_assert_true($guard !== false, 'api.php is guarded');
	pg_assert_true($guard < strpos($source, "include('init.php')"), 'before init.php loads the software');
	pg_assert_contains("array('software_update', 'software_rollback')", $source, 'the replacing calls keep their 500');
}

// PHP writes its own "HTTP/1.0 500" line for a fatal error, and
// http_response_code() leaves that line as it is.
function test_update_fault_status_replaces_the_line_of_a_fatal_error()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/update_fault.php');

	pg_assert_contains("header('HTTP/1.1 503 Service Unavailable', true, 503);", $source);
}
