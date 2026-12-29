<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A new installation cut before its administrator was added goes on in the
 * window that started it and opens for nobody else; a restored backup keeps
 * its lock (includes/fn/install_cut_run.php, #21051).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_restore.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_cut_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function install_cut_run_test_state(array $changes = array())
{
	return array_merge(array(
		'id' => '0123456789abcdef',
		'folder' => 'english_default',
		'database' => 'site',
		'host' => 'localhost',
		'phase' => 'swapped',
		'offset' => 0,
		'swapped_tables' => array('config', 'user', 'page'),
		'updated' => 1000000,
	), $changes);
}

function install_cut_run_test_post(array $changes = array())
{
	return array_merge(array('submit' => '1', 'restore_id' => '0123456789abcdef', 'db_database' => 'site', 'db_host' => 'localhost'), $changes);
}

// The whole question as the lock asks it.
function install_cut_run_test_opens(array $state, array $post, $session, $now = 1000060, $waiting = false)
{
	return pg_install_cut_continues($state, pg_install_cut_new_site($state, array('english_default', 'turkish_default'), $waiting), $post, $session, $now);
}

function test_install_cut_run_the_window_that_started_it_goes_on()
{
	$id = '0123456789abcdef';

	pg_assert_true(install_cut_run_test_opens(install_cut_run_test_state(), install_cut_run_test_post(), $id), 'the classic sample site, cut before its administrator');
	pg_assert_true(install_cut_run_test_opens(install_cut_run_test_state(array('folder' => pg_restore_baseline_name())), install_cut_run_test_post(), $id), 'a site from the baseline (a design template or later)');
	pg_assert_true(install_cut_run_test_opens(install_cut_run_test_state(array('phase' => 'loaded', 'swap_tables' => array('config'))), install_cut_run_test_post(), $id), 'the rename went through and was not recorded');
	pg_assert_true(install_cut_run_test_opens(install_cut_run_test_state(array('phase' => 'upgrade')), install_cut_run_test_post(), $id), 'the versions go on as before');
	pg_assert_true(install_cut_run_test_opens(install_cut_run_test_state(array('phase' => 'upgrade', 'folder' => 'site_backup')), install_cut_run_test_post(), $id), 'a restored backup\'s versions too');
}

function test_install_cut_run_nobody_else_goes_on()
{
	$id = '0123456789abcdef';
	$state = install_cut_run_test_state();

	pg_assert_false(install_cut_run_test_opens($state, install_cut_run_test_post(), ''), 'another browser, which has no id in its session');
	pg_assert_false(install_cut_run_test_opens($state, install_cut_run_test_post(), 'fedcba9876543210'), 'a session that started another run');
	pg_assert_false(install_cut_run_test_opens($state, install_cut_run_test_post(array('restore_id' => '')), $id), 'no id posted');
	pg_assert_false(install_cut_run_test_opens($state, install_cut_run_test_post(array('restore_id' => array($id))), $id), 'an array posted');
	pg_assert_false(install_cut_run_test_opens($state, install_cut_run_test_post(), $id, 1000000 + pg_restore_upgrade_window() + 1), 'after the window');
	pg_assert_false(install_cut_run_test_opens($state, install_cut_run_test_post(array('db_database' => 'other')), $id), 'into another database');
	pg_assert_false(install_cut_run_test_opens($state, install_cut_run_test_post(array('db_host' => array('localhost'))), $id), 'an array for the server');
	pg_assert_false(install_cut_run_test_opens($state, array('submit' => '1', 'restore_id' => $id), $id), 'without the database fields');
	pg_assert_false(pg_install_cut_continues(null, true, install_cut_run_test_post(), $id, 1000060), 'without a recorded run');
}

function test_install_cut_run_a_restored_backup_keeps_its_lock()
{
	$id = '0123456789abcdef';

	foreach (array('swapped', 'loaded') as $phase) {
		$state = install_cut_run_test_state(array('folder' => 'site_backup', 'phase' => $phase, 'swap_tables' => array('config')));

		pg_assert_false(pg_install_cut_new_site($state, array('english_default'), false), 'not a new site: ' . $phase);
		pg_assert_false(install_cut_run_test_opens($state, install_cut_run_test_post(), $id), 'its own window is turned away as before: ' . $phase);
	}
}

function test_install_cut_run_an_existing_site_keeps_its_lock()
{
	$id = '0123456789abcdef';

	// Nothing is recorded while a site is updated; while a new one is loaded next to a
	// running site, the site is still the old one and its lock its own.
	pg_assert_false(pg_install_cut_new_site(null, array('english_default'), false), 'an update records no run');

	foreach (array('extract', 'load', 'loaded') as $phase) {
		pg_assert_false(install_cut_run_test_opens(install_cut_run_test_state(array('phase' => $phase)), install_cut_run_test_post(), $id), 'not in place yet: ' . $phase);
	}

	pg_assert_false(install_cut_run_test_opens(install_cut_run_test_state(array('phase' => 'loaded', 'swap_tables' => array('config'))), install_cut_run_test_post(), $id, 1000060, true), 'the loaded tables still wait for the rename');
}

function test_install_cut_run_is_told_for_a_day()
{
	$state = install_cut_run_test_state();

	pg_assert_true(pg_install_cut_told($state, true, 1000000 + 86400), 'within a day');
	pg_assert_false(pg_install_cut_told($state, true, 1000000 + 86401), 'not on a site worked on since');
	pg_assert_false(pg_install_cut_told($state, false, 1000060), 'not of a restored backup');
}

function test_install_cut_run_finds_the_tables_of_the_site_before()
{
	$system = array('config', 'user', 'page', 'orders');
	$live = array('config', 'user', 'page', 'orders', 'wp_posts');

	pg_assert_same(array('orders'), pg_install_cut_leftovers(install_cut_run_test_state(), $system, $live), 'the software\'s table the new site did not load; never a table of other software');
	pg_assert_same(array(), pg_install_cut_leftovers(install_cut_run_test_state(array('phase' => 'upgrade')), $system, $live), 'nothing once the versions may have made tables');
	pg_assert_same(array(), pg_install_cut_leftovers(install_cut_run_test_state(array('swapped_tables' => array())), $system, $live), 'nothing when the loaded names are not known');
}

function test_install_cut_run_installer_wiring()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	$lock_at = strpos($source, "function output_install_lock_screen() {");
	$unlock_at = strpos($source, "\$_POST['install_unlock']", (int) $lock_at);
	$cut_at = strpos($source, 'pg_install_ui_cut_unowned()', (int) $lock_at);

	pg_assert_true(($cut_at !== false) && ($cut_at < $unlock_at), 'without an administrator the lock answers before it reads a password');
	pg_assert_contains('if (($software_installed == true) && ($install_own_site == false)) {', $source, 'only the run\'s own site is replaced without a question');
}

function test_install_cut_run_says_when_the_run_is_gone()
{
	$file = sys_get_temp_dir() . '/pg_run_gone_' . getmypid() . '.json';

	pg_assert_same(array('run' => '', 'gone' => false), pg_install_run_state($file), 'nothing is known of a run that left no lock');

	$held = pg_install_run_hold($file);
	$first = pg_install_run_state($file);

	pg_assert_same(12, strlen($first['run']), 'a run at work is named');
	pg_assert_false($first['gone'], 'and is not gone');

	// what the system does when the process ends or is killed
	fclose($held);
	pg_assert_same(array('run' => $first['run'], 'gone' => true), pg_install_run_state($file), 'the lock went with it');

	$held = pg_install_run_hold($file);
	$second = pg_install_run_state($file);
	pg_assert_true(($second['run'] !== $first['run']) && ($second['gone'] === false), 'the run that goes on has a word of its own');
	pg_assert_same(null, pg_install_run_hold($file), 'one run holds the file at a time');
	pg_assert_true(is_file($file . '.lock'), 'and its lock is left alone');

	fclose($held);
	@unlink($file . '.lock');
}

function test_install_cut_run_progress_answer_keeps_what_was_written()
{
	$answer = json_decode(pg_install_progress_answer('{"steps":[],"done":false,"restore":"a4"}', array('run' => 'abcdefabcdef', 'gone' => true)), true);

	pg_assert_same(array('steps' => array(), 'done' => false, 'restore' => 'a4', 'run' => 'abcdefabcdef', 'gone' => true), $answer, 'the run is added to the progress');
	pg_assert_same('{"steps":[', pg_install_progress_answer('{"steps":[', array('run' => '', 'gone' => false)), 'a file read half written goes out as it is');
}

function test_install_cut_run_screen_looks_for_a_run_that_is_gone()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_contains('$install_run_lock = pg_install_run_hold($install_progress_file);', $source, 'the run holds its lock until the request ends');
	pg_assert_contains('else { pg_install_watch_gone(answer); }', $source, 'every answer of the progress is looked at');
	pg_assert_contains('$("#pg_install_frame").on("load", pg_install_frame_ended);', $source, 'the load event and the lock lead to one place');
}
