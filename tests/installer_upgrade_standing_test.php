<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The upgrade screen says why a database statement may be standing still
 * (#23588): a full disk is a finding only where little room was read, a
 * possibility where the database's disk cannot be read, and with room the
 * step is only slow.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/install/states.php';
require_once PG_FUNCTIONS_DIR . '/includes/install/upgrade_watch.php';
require_once __DIR__ . '/helpers/php_run.php';

function installer_upgrade_standing_process($seconds, $command = 'Query')
{
	return array(
		array('Id' => '6', 'Command' => 'Sleep', 'Time' => '9000'),
		array('Id' => '7', 'Command' => $command, 'Time' => $seconds),
		array('Id' => '8', 'Command' => 'Query', 'Time' => '8000'),
	);
}

function test_installer_upgrade_standing_counts_the_runs_own_statement()
{
	pg_assert_same(200, pg_install_watch_seconds('7', installer_upgrade_standing_process('200')));
	pg_assert_same(0, pg_install_watch_seconds('7', installer_upgrade_standing_process('200', 'Sleep')), 'between two statements nothing waits');
	pg_assert_same(0, pg_install_watch_seconds('9', installer_upgrade_standing_process('200')), 'the run is gone');
	pg_assert_same(0, pg_install_watch_seconds(null, installer_upgrade_standing_process('200')), 'nobody holds the lock');
	pg_assert_same(0, pg_install_watch_seconds('7', installer_upgrade_standing_process(null)));
	pg_assert_same(0, pg_install_watch_seconds('7', installer_upgrade_standing_process('-1')));
}

function test_installer_upgrade_standing_state()
{
	$room = 5 * 1073741824.0;
	$minutes = PG_INSTALL_WATCH_SECONDS;

	pg_assert_same('', pg_install_watch_state($minutes - 1, 0.0, array(0.0)), 'an update that moves never shows it');
	pg_assert_same('slow', pg_install_watch_state($minutes, $room, array($room)));
	pg_assert_same('full', pg_install_watch_state($minutes, 0.0, array($room)));
	pg_assert_same('full', pg_install_watch_state($minutes, $room, array(null, 4096.0)), 'the disk of its temporary files');
	pg_assert_same('full', pg_install_watch_state($minutes, null, array(0.0)), 'the site\'s disk is the only one that can be read');
	pg_assert_same('maybe', pg_install_watch_state($minutes, null, array($room)), 'room on the site\'s disk says nothing of the database\'s');
	pg_assert_same('maybe', pg_install_watch_state($minutes, null, array(null)), 'disk_free_space() is switched off');
}

function test_installer_upgrade_standing_server_on_this_machine()
{
	foreach (array('', 'localhost', 'LOCALHOST', '127.0.0.1', '127.0.0.1:3307', '::1', '[::1]:3306', 'p:localhost', 'localhost:/run/mysqld.sock') as $host) {
		pg_assert_true(pg_install_watch_local($host), $host);
	}

	foreach (array('db', '10.0.0.5', 'mysql.example.com:3306', 'localhost.example.com') as $host) {
		pg_assert_false(pg_install_watch_local($host), $host);
	}
}

function test_installer_upgrade_standing_reads_the_room()
{
	pg_assert_true(pg_install_watch_free(PG_FUNCTIONS_DIR) > 0);
	pg_assert_same(null, pg_install_watch_free(PG_FUNCTIONS_DIR . '/no-such-folder-23588'), 'a folder out of reach is unknown, not full');
	pg_assert_same(null, pg_install_watch_free(''));
}

function test_installer_upgrade_standing_who_is_answered()
{
	$now = 1000;
	$session = array('software' => array('token' => 'abc', 'install' => array('upgrade_watch' => array('lock' => 'pinegrap_upgrade_x', 'until' => 2000))));

	pg_assert_same('pinegrap_upgrade_x', pg_install_watch_allowed($session, 'abc', $now));
	pg_assert_same('', pg_install_watch_allowed($session, 'abd', $now), 'another token');
	pg_assert_same('', pg_install_watch_allowed($session, array('abc'), $now));
	pg_assert_same('', pg_install_watch_allowed($session, 'abc', 2001), 'too long ago');
	pg_assert_same('', pg_install_watch_allowed(array('software' => array('token' => 'abc')), 'abc', $now), 'the upgrade screen was never shown to this session');
	pg_assert_same('', pg_install_watch_allowed(array('software' => array('token' => '', 'install' => $session['software']['install'])), '', $now), 'no token');
	pg_assert_same('', pg_install_watch_allowed(array(), '', $now));
}

function test_installer_upgrade_standing_words()
{
	$html = pg_install_ui_watch();

	foreach (array('full', 'maybe', 'slow') as $state) {
		pg_assert_contains('data-state="' . $state . '"', $html);
	}

	pg_assert_same(3, substr_count($html, 'class="d-none" data-state'), 'none is shown before it is asked');

	list($before, $slow) = explode('data-state="slow"', $html);
	pg_assert_same(2, substr_count($before, h(lang('Follow the upgrade'))), 'the way out stands in the finding and in the possibility');
	pg_assert_false(strpos($slow, h(lang('Follow the upgrade'))), 'and not where there is room');
}

function test_installer_upgrade_standing_is_answered_before_any_table_is_read()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');
	$answer = strpos($php, 'pg_install_watch_answer(');

	pg_assert_true($answer !== false);
	pg_assert_true($answer < strpos($php, 'mysqli_connect('), 'before the first connection of the screen');

	$watch = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/upgrade_watch.php');
	pg_assert_same(0, preg_match('/\bFROM\b|file_put_contents|fwrite|tempnam|session_write/', preg_replace('~/\*.*?\*/|//[^\n]*~s', '', $watch)), 'no table is read and no file is written');
}

function test_installer_upgrade_standing_tells_the_last_run_once()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains('(pg_upgrade_last_told !== answer.last.message)', $php, 'every answer brings it while another run holds the lock');
}

// The question comes before the installer loads its other files, so the file
// that answers it has to bring what it calls.
function test_installer_upgrade_standing_answers_with_its_own_file_alone()
{
	$run = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
require $pg_dir . "/includes/install/upgrade_watch.php";
ob_start();
pg_install_watch_answer("x");
echo json_encode(array(ob_get_clean()));');

	if ($run !== null) {
		pg_assert_same(array('{"state":""}'), $run, 'nobody was shown the screen: no state, and no broken answer');
	}
}

// disk_free_space() does not know a hosting account's quota: room on the disk is said of the
// server alone, and the limit that may have been reached is named.
function test_installer_upgrade_standing_does_not_promise_room_in_the_account()
{
	$notices = pg_install_ui_watch();
	$slow = substr($notices, (int) strpos($notices, 'data-state="slow"'));

	pg_assert_contains(h(lang('There is room on the disk of the server. A space limit of your hosting account cannot be read here, so look at it in your hosting panel if nothing moves.')), $slow);
}
