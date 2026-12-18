<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What Clean Up (includes/fn/clean_up_tool.php) must never take: a work file
 * or folder of a job that is still running in data/temp, a file in the file
 * library written moments ago (an upload before its row, an image save's
 * .tmp), a folder in the file library, a file whose row names it in another
 * case; the list key that stops a delete when the list changed after it was
 * shown; a failed delete of the expired payment records reported as failed.
 * Every file is made in a temporary directory.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');

function clean_up_safety_test_dir($name)
{
	$dir = sys_get_temp_dir() . '/pg_clean_up_' . $name . '_' . bin2hex(random_bytes(4));
	mkdir($dir, 0755, true);

	return $dir;
}

function clean_up_safety_test_remove($path)
{
	if (is_link($path) || is_file($path)) {
		@unlink($path);
		return;
	}

	foreach (array_diff((array) @scandir($path), array('.', '..')) as $item) {
		clean_up_safety_test_remove($path . '/' . $item);
	}

	@rmdir($path);
}

function test_clean_up_touched_since()
{
	$dir = clean_up_safety_test_dir('touched');
	$old = 1700000000;

	file_put_contents($dir . '/old.json', '{}');
	touch($dir . '/old.json', $old);
	file_put_contents($dir . '/new.json', '{}');

	mkdir($dir . '/job/deep', 0755, true);
	file_put_contents($dir . '/job/deep/part.sql', 'x');
	touch($dir . '/job/deep', $old);
	touch($dir . '/job', $old);

	mkdir($dir . '/stale/deep', 0755, true);
	file_put_contents($dir . '/stale/deep/part.sql', 'x');
	touch($dir . '/stale/deep/part.sql', $old);
	touch($dir . '/stale/deep', $old);
	touch($dir . '/stale', $old);

	$since = time() - 3600;
	pg_assert_false(pg_clean_up_touched_since($dir . '/old.json', $since), 'an old file');
	pg_assert_true(pg_clean_up_touched_since($dir . '/new.json', $since), 'a file written now');
	pg_assert_true(pg_clean_up_touched_since($dir . '/job', $since), 'a folder whose deep file is being written');
	pg_assert_false(pg_clean_up_touched_since($dir . '/stale', $since), 'a folder nothing touched');

	clean_up_safety_test_remove($dir);
}

function test_clean_up_temp_items_keep_a_running_job()
{
	$root = clean_up_safety_test_dir('temp');
	$temp = $root . '/data/temp';
	$old = 1700000000;
	mkdir($temp, 0755, true);

	// A restore extracting now, a cache nobody touched for days, a kept log.
	mkdir($temp . '/restore_0123456789abcdef', 0755);
	file_put_contents($temp . '/restore_0123456789abcdef/db.sql', 'x');
	touch($temp . '/restore_0123456789abcdef', $old);
	file_put_contents($temp . '/system_status_cache.json', '{}');
	touch($temp . '/system_status_cache.json', $old);
	file_put_contents($temp . '/php_errors.log', 'x');
	touch($temp . '/php_errors.log', $old);
	file_put_contents($temp . '/.htaccess', 'Deny from all');

	$items = pg_clean_up_temp_items($root . '/', time() - PG_CLEAN_UP_KEEP_SECONDS);
	$paths = array_column($items, 'path');

	pg_assert_same(array('data/temp/system_status_cache.json'), $paths, 'only the stale cache');
	pg_assert_same(array(), pg_clean_up_temp_items($root . '/missing/', 0), 'no data/temp: nothing');

	clean_up_safety_test_remove($root);
}

function test_clean_up_orphans()
{
	$dir = clean_up_safety_test_dir('files');
	$old = 1700000000;

	foreach (array('kept.jpg', 'Photo.JPG', 'left.png', 'note.txt') as $name) {
		file_put_contents($dir . '/' . $name, 'x');
		touch($dir . '/' . $name, $old);
	}

	// An image save's work file and an upload whose row is not written yet.
	file_put_contents($dir . '/kept.jpg.4242.colour.tmp', 'x');
	file_put_contents($dir . '/upload.pdf', 'x');
	// A folder with a dot in its name is no orphan file.
	mkdir($dir . '/archive.d', 0755);
	touch($dir . '/archive.d', $old);

	$orphans = pg_clean_up_orphans(array('kept.jpg', 'photo.jpg', 'note.txt'), $dir, time() - PG_CLEAN_UP_KEEP_SECONDS);
	sort($orphans);

	pg_assert_same(array('left.png'), $orphans, 'only the old file no row names');

	clean_up_safety_test_remove($dir);
}

function test_clean_up_list_key()
{
	$a = array(
		array('path' => 'data/temp/a.json', 'folder' => false, 'orphan' => false),
		array('path' => 'changelog.php', 'folder' => false, 'orphan' => false),
	);
	$b = array_reverse($a);
	$c = array_merge($a, array(array('path' => 'data/temp/job', 'folder' => true, 'orphan' => false)));

	pg_assert_same(pg_clean_up_list_key($a), pg_clean_up_list_key($b), 'the order does not matter');
	pg_assert_false(pg_clean_up_list_key($a) === pg_clean_up_list_key($c), 'a path more changes it');

	$html = pg_clean_up_list_answer(array('items' => $a, 'records' => null))['html'];
	pg_assert_contains('data-pg-clean-up-key="' . pg_clean_up_list_key($a) . '"', $html, 'the button carries the key of what it shows');

	$said = pg_clean_up_run_answer(array('folders' => 0, 'files' => 0, 'deleted' => array(), 'failed' => array(), 'changed' => true));
	pg_assert_false($said['ok'], 'a changed list deletes nothing');
	pg_assert_contains('changed', $said['message'], 'and says so');
}

function test_clean_up_delete_checks_the_key_and_the_records()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');

	pg_assert_contains('function pg_clean_up_delete($key = null)', $source, 'the delete takes the shown key');
	pg_assert_contains("\$result['failed'][] = 'iyzipay_3ds_state'", $source, 'a failed records delete is named');

	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/security.php');
	pg_assert_contains("pg_clean_up_delete(isset(\$request['key'])", $handler, 'clean_up_run passes the key');

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_contains("action: 'clean_up_run', key:", $script, 'the button sends it');
}
