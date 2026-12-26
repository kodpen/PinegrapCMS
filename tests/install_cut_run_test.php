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
