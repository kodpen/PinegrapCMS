<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A new installation runs its versions over several requests: no request
 * starts a version once it has used up the pass budget, the screen posts the
 * installation form again, and that post alone gets past the lock of the
 * site the installation has just put in place.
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

function install_run_continues_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// runner.php is not loaded by the test run; its one pure helper is taken from the source.
function install_run_continues_test_load_deadline()
{
	if (function_exists('install_run_deadline_passed')) {
		return true;
	}

	$source = install_run_continues_test_source('includes/migrations/runner.php');

	if (preg_match('/function install_run_deadline_passed\(.*?\n}\n/s', $source, $match) !== 1) {
		return false;
	}

	eval($match[0]);

	return function_exists('install_run_deadline_passed');
}

function install_run_continues_test_state(array $changes = array())
{
	return array_merge(array(
		'id' => '0123456789abcdef',
		'folder' => 'en',
		'phase' => 'upgrade',
		'offset' => 0,
		'updated' => 1000000,
		'site' => array('user_id' => 1, 'admin_created' => true, 'admin_message' => ''),
	), $changes);
}

function test_install_run_continues_deadline_stops_only_once_passed()
{
	pg_assert_true(install_run_continues_test_load_deadline(), 'install_run_deadline_passed() is in runner.php');

	pg_assert_false(install_run_deadline_passed(0, 5000.0), 'no deadline never stops a run');
	pg_assert_false(install_run_deadline_passed(100.0, 99.5), 'before the deadline the next version starts');
	pg_assert_true(install_run_deadline_passed(100.0, 100.0), 'at the deadline no new version starts');
	pg_assert_true(install_run_deadline_passed(100.0, 130.0), 'after it neither');
}

function test_install_run_continues_runner_honours_the_deadline()
{
	$source = install_run_continues_test_source('includes/migrations/runner.php');

	pg_assert_contains("\$deadline = isset(\$options['deadline'])", $source, 'the run reads the deadline option');
	pg_assert_contains('if (($one) || (install_run_deadline_passed($deadline)))', $source, 'a version that pauses past the deadline ends the run');
	pg_assert_contains('if (($key < $last_key) && (install_run_deadline_passed($deadline)))', $source, 'no version is started past the deadline');
}

function test_install_run_continues_opens_only_for_the_same_installation()
{
	$state = install_run_continues_test_state();
	$id = '0123456789abcdef';

	pg_assert_true(pg_restore_upgrade_continues($state, $id, $id, 1000000 + 60), 'the same id, posted and in the session, within the window');
	pg_assert_true(pg_restore_upgrade_continues($state, $id, $id, 1000000 + pg_restore_upgrade_window()), 'at the end of the window');

	pg_assert_false(pg_restore_upgrade_continues($state, $id, $id, 1000000 + pg_restore_upgrade_window() + 1), 'not after the window');
	pg_assert_false(pg_restore_upgrade_continues($state, $id, '', 1000060), 'not without the id in the session (another browser)');
	pg_assert_false(pg_restore_upgrade_continues($state, $id, 'fedcba9876543210', 1000060), 'not with another session id');
	pg_assert_false(pg_restore_upgrade_continues($state, 'fedcba9876543210', 'fedcba9876543210', 1000060), 'not for another installation');
	pg_assert_false(pg_restore_upgrade_continues($state, '', '', 1000060), 'not without a posted id');
	pg_assert_false(pg_restore_upgrade_continues($state, array($id), $id, 1000060), 'not with an array posted');
	pg_assert_false(pg_restore_upgrade_continues(null, $id, $id, 1000060), 'not once the state is gone (the last step cleared it)');
	pg_assert_false(pg_restore_upgrade_continues(install_run_continues_test_state(array('updated' => 0)), $id, $id, 1000060), 'not for a state without its time');

	foreach (array('extract', 'load', 'loaded', 'swapped') as $phase) {
		pg_assert_false(pg_restore_upgrade_continues(install_run_continues_test_state(array('phase' => $phase)), $id, $id, 1000060), 'not while the site is not yet in place: ' . $phase);
	}
}

function test_install_run_continues_a_continued_state_still_matches()
{
	$state = install_run_continues_test_state(array('database' => 'site', 'host' => 'localhost'));

	pg_assert_true(pg_restore_matches($state, '0123456789abcdef', 'en', 'site', 'localhost'), 'the installation whose site is in place is continued without its dump file');
	pg_assert_false(pg_restore_matches($state, '0123456789abcdef', 'en', 'other', 'localhost'), 'but only in its own database');
}

function test_install_run_continues_installer_wiring()
{
	$source = install_run_continues_test_source('install/index.php');

	pg_assert_contains('$install_upgrade_continues = pg_restore_upgrade_continues(', $source, 'the lock asks whether the post continues the installation');
	pg_assert_contains("&& (\$automated_upgrade == false) && (\$install_upgrade_continues == false)) {", $source, 'that post skips the lock screen');
	pg_assert_contains("(!isset(\$_REQUEST['install_action']))", $source, 'no other action of the installer is opened');
	pg_assert_contains("\$install_restore['phase'] = 'upgrade';", $source, 'the state says the site is in place before the versions run');
	pg_assert_contains("\$_SESSION['software']['install']['continue_id'] = \$install_restore['id'];", $source, 'the session keeps the id');
	pg_assert_contains("'deadline' => \$install_versions_deadline", $source, 'the installation runs its versions inside the budget');
	pg_assert_contains('goto install_versions;', $source, 'a continuing request goes straight to the versions');

	// The state is moved on only after config.php is written and before the versions run.
	$config_at = strpos($source, "add_install_step(lang('Wrote the configuration'), 'data/config.php');");
	$phase_at = strpos($source, "\$install_restore['phase'] = 'upgrade';");
	$run_at = strpos($source, "'deadline' => \$install_versions_deadline");
	$cleared_at = strpos($source, "unset(\$_SESSION['software']['install']['continue_id']);", (int) $run_at);

	pg_assert_true(($config_at !== false) && ($phase_at > $config_at) && ($run_at > $phase_at), 'config.php, then the state, then the versions');
	pg_assert_true(($cleared_at !== false) && ($cleared_at > $run_at), 'the last step forgets the id');
}
