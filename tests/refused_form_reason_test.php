<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reason a refused form gives: the server that could not keep
 * the session, the browser that sent no cookie, or a session that ended
 * (pg_session_refusal_page()); the check of the session storage behind the
 * first, and what the administrator is told of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/full_disk.php');

function refused_form_reason_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_refused_form_reason_page()
{
	$back = '<a href="javascript:history.go(-1)">';

	$lost = pg_session_refusal_page(array('pg_ret' => '1.1.1'), false);
	pg_assert_contains('your session expired', $lost, 'another cookie came: the session was lost');
	pg_assert_same(false, strpos($lost, 'cookies are disabled'));
	pg_assert_contains($back, $lost);

	$blocked = pg_session_refusal_page(array(), false);
	pg_assert_contains('your browser did not send any', $blocked);
	pg_assert_contains('open it in its own window', $blocked, 'shown inside another site');
	pg_assert_contains($back, $blocked);

	$server = pg_session_refusal_page(array('pg_ret' => '1.1.1'), true);
	pg_assert_contains('The server could not keep your session', $server);
	pg_assert_contains($back, $server);
	pg_assert_same($server, pg_session_refusal_page(array(), true), 'a session that never started leaves no cookie');
	pg_assert_same(0, preg_match('~save_path|expired|/tmp|/var~', $server), 'nothing of the server');
}

function test_refused_form_reason_message_says_the_server()
{
	$server = pg_session_refusal_message(array(), true, true);
	pg_assert_contains('The server could not keep your session', $server);
	pg_assert_same($server, pg_session_refusal_message(array('pg_ret' => '1'), false, true));
	pg_assert_same('Your session has expired. Reload the page and sign in again.', pg_session_refusal_message(array('pg_ret' => '1'), true, false));
}

function test_refused_form_reason_both_functions_ask()
{
	foreach (array('includes/fn/auth.php' => 'validate_token_field', 'includes/fn/content.php' => 'require_cookies') as $path => $name) {
		$source = refused_form_reason_source($path);
		$start = strpos($source, 'function ' . $name . '()');
		$body = substr($source, $start, strpos($source, "\n}", $start) - $start);
		pg_assert_contains('output_error(pg_session_refusal_page($_COOKIE));', $body, $name);
	}
}

// A process with sessions in $folder: the storage check on an open session,
// on a closed one, and what $_SESSION holds afterwards.
function refused_form_reason_probe($folder, $kilobytes)
{
	return pg_test_full_disk_run('
		ini_set("session.save_path", $argv[1]);
		ini_set("session.use_cookies", "0");
		ini_set("session.cache_limiter", "");
		ini_set("session.use_strict_mode", "1");
		@pg_session_install_open();
		$_SESSION["software"]["token"] = "t1";
		$answer = array(pg_session_store_keeps(), $_SESSION);
		$status = session_status();
		@session_write_close();
		$answer[] = pg_session_store_keeps();
		$answer[] = $_SESSION;
		$answer[] = session_status() === PHP_SESSION_NONE;
		$_SESSION = array();
		@pg_session_install_open();
		$answer[] = $_SESSION;
		// Whose session it is stays in it; the storage mark must not.
		foreach (array(1, 3, 5) as $at) {
			unset($answer[$at][PG_SESSION_INSTALL_KEY]);
		}
		echo json_encode($answer);', array($folder), $kilobytes);
}

function test_refused_form_reason_storage_check()
{
	$folder = pg_test_full_disk_folder();
	$held = array('software' => array('token' => 't1'));

	$kept = refused_form_reason_probe($folder, 64);

	if ($kept !== null) {
		pg_assert_same(array(true, $held, true, $held, true, $held), $kept, 'room: kept, and no mark is left in the session');

		$full = refused_form_reason_probe($folder, 0);
		pg_assert_same(array(false, $held, false, $held, true, array()), $full, 'a full disk');

		$missing = refused_form_reason_probe($folder . '/none', 64);
		pg_assert_same(array(false, $held, false, $held, true, array()), $missing, 'a folder that takes no file');
	}

	array_map('unlink', (array) glob($folder . '/*'));
	rmdir($folder);
}

function test_refused_form_reason_place()
{
	pg_assert_same('session.save_path: /srv/s', pg_session_store_place('files', '/srv/s', '/tmp'));
	pg_assert_same('session.save_path: /srv/s', pg_session_store_place('files', '2;0600;/srv/s', '/tmp'));
	pg_assert_same('session.save_path: /tmp', pg_session_store_place('files', '', '/tmp'));
	pg_assert_same('session.save_handler: redis', pg_session_store_place('redis', 'tcp://cache:6379?auth=secret', '/tmp'), 'the path may hold a password');
}

function test_refused_form_reason_folder_takes_a_file()
{
	$folder = pg_test_full_disk_folder();
	pg_assert_true(pg_session_folder_takes_file($folder));
	pg_assert_same(false, pg_session_folder_takes_file($folder . '/none'));

	$full = pg_test_full_disk_run('echo json_encode(array(pg_session_folder_takes_file($argv[1])));', array($folder), 4);
	if ($full !== null) {
		pg_assert_same(array(false), $full, 'a file that is cut off');
	}

	pg_assert_same(array(), array_diff(scandir($folder), array('.', '..')), 'no file is left');
	rmdir($folder);
}
