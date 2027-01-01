<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A command-line run of root leaves nothing the web server cannot change
 * (includes/site_user.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/site_user.php');

// A job root started goes on as who owns data/temp: what root writes there
// the web server can no longer change.
function test_site_user_job_of_root_goes_on_as_the_site_user()
{
	pg_assert_same(33, pg_site_user_for('cli', 0, 33), 'root, the web server owns data/temp');
	pg_assert_same(null, pg_site_user_for('cli', 1000, 33), 'another user cannot change');
	pg_assert_same(null, pg_site_user_for('cli', 33, 33), 'the web server\'s own');
	pg_assert_same(null, pg_site_user_for('cli', 0, 0), 'root owns the folder too');
	pg_assert_same(null, pg_site_user_for('cli', 0, false), 'no folder');
	pg_assert_same(null, pg_site_user_for('cli', null, 33), 'no posix extension');
	pg_assert_same(null, pg_site_user_for('fpm-fcgi', 0, 33), 'never a web request');
}

// Run for real where the tests run as root, which CI does not.
function test_site_user_job_of_root_hands_over_what_it_left()
{
	if (!function_exists('posix_geteuid') || (posix_geteuid() !== 0) || !function_exists('posix_setuid') || !function_exists('lchown')) {
		pg_assert_true(true, 'needs root');
		return;
	}

	$base = sys_get_temp_dir() . '/pg_cron_user_' . getmypid();

	foreach (array('temp', 'cache/img/7', 'own') as $folder) {
		mkdir($base . '/data/' . $folder, 0755, true);
	}

	file_put_contents($base . '/outside.txt', 'x');
	file_put_contents($base . '/data/config.php', 'x');
	file_put_contents($base . '/data/temp/state.json', 'x');
	file_put_contents($base . '/data/cache/img/7/320.webp', 'x');
	file_put_contents($base . '/data/own/kept.txt', 'x');
	symlink($base . '/outside.txt', $base . '/data/cache/link');
	chown($base . '/data/temp', 65534);
	chgrp($base . '/data/temp', 65534);
	chown($base . '/data/cache', 65534);

	$code = 'define("PG_CRON_ENTRY", true); require ' . var_export(PG_FUNCTIONS_DIR . '/includes/site_user.php', true) . ';'
		. ' echo json_encode(array(pg_site_user_take(' . var_export($base, true) . '), posix_geteuid(), posix_getegid(), @file_put_contents(' . var_export($base . '/data/temp/state.json', true) . ', "y")));';

	// From the root folder: the file is read before the user changes.
	$out = array();
	exec('cd / && ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $out);
	clearstatcache();

	pg_assert_same('[true,65534,65534,1]', implode("\n", $out), 'another user, and it can write its state');
	pg_assert_same(65534, fileowner($base . '/data/cache/img/7'), 'a folder root made');
	pg_assert_same(65534, fileowner($base . '/data/cache/img/7/320.webp'), 'and what is in it');
	pg_assert_same(0, fileowner($base . '/outside.txt'), 'never what a link points to');
	pg_assert_same(0, fileowner($base . '/data/own/kept.txt'), 'a folder with another owner stays');
	pg_assert_same(0, fileowner($base . '/data/config.php'), 'and so does the configuration');

	exec('rm -rf ' . escapeshellarg($base));
}

// The three jobs a crontab names change the user in their start wait.
function test_site_user_is_taken_before_a_job_writes()
{
	$wait = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/cron_start_wait.php');
	$taken = strpos($wait, 'pg_site_user_take($path);');

	pg_assert_true(($taken !== false) && ($taken < strpos($wait, 'sleep($seconds)')), 'first thing');
}
