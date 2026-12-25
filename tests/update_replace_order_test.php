<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how an update puts its files in place (includes/fn/update.php):
 * only the files that differ from the disk, by rename from a staging folder,
 * added files first and entry points last; a rollback walks the same states
 * back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_update_entry_point_names()
{
	pg_assert_true(pg_update_entry_is_entry_point('index.php'));
	pg_assert_true(pg_update_entry_is_entry_point('.htaccess'));
	pg_assert_true(pg_update_entry_is_entry_point('pinegrap/init.php'));
	pg_assert_true(pg_update_entry_is_entry_point('pinegrap/functions.php'));
	pg_assert_true(pg_update_entry_is_entry_point('pinegrap/maintenance_scan_job.php'));
	pg_assert_false(pg_update_entry_is_entry_point('pinegrap/includes/fn/update.php'));
	pg_assert_false(pg_update_entry_is_entry_point('pinegrap/includes/workspace/bootstrap.php'));
	pg_assert_false(pg_update_entry_is_entry_point('other/init.php'));
}

// Only a file that is new or whose content differs is in the set; the same
// size with another hash still counts (a file changed by hand).
function test_update_changed_set()
{
	$staged = array(
		'pinegrap/a.php' => array('size' => 3, 'hash' => 'aaa'),
		'pinegrap/b.php' => array('size' => 3, 'hash' => 'bbb'),
		'pinegrap/c.php' => array('size' => 3, 'hash' => 'ccc'),
		'pinegrap/d.php' => array('size' => 4, 'hash' => 'ddd'),
		'pinegrap/e.php' => array('size' => 1, 'hash' => 'eee'),
	);
	$live = array(
		'pinegrap/a.php' => array('size' => 3, 'hash' => 'aaa'),
		'pinegrap/b.php' => array('size' => 3, 'hash' => 'xxx'),
		'pinegrap/c.php' => null,
		'pinegrap/d.php' => array('size' => 5, 'hash' => ''),
	);

	pg_assert_same(array(
		'pinegrap/b.php' => 'changed',
		'pinegrap/c.php' => 'added',
		'pinegrap/d.php' => 'changed',
		'pinegrap/e.php' => 'added',
	), pg_update_changed_set($staged, $live));

	pg_assert_same(array(), pg_update_changed_set(array('index.php' => array('size' => 1, 'hash' => 'h')), array('index.php' => array('size' => 1, 'hash' => 'h'))));
}

// Added files first, changed ones next, entry points last; package order
// inside each group. The reverse walks the same states back, except that a
// file missing on the disk still goes first: the old entry points require it.
function test_update_write_order()
{
	$changed = array(
		'pinegrap/functions.php' => 'changed',
		'pinegrap/includes/workspace/bootstrap.php' => 'changed',
		'pinegrap/includes/fn/development_mode.php' => 'changed',
		'pinegrap/includes/workspace/flow_change_events.php' => 'added',
		'index.php' => 'changed',
		'pinegrap/new_script.php' => 'added',
		'pinegrap/init.php' => 'changed',
		'pinegrap/includes/fn/clean_up_tool.php' => 'added',
	);

	pg_assert_same(array(
		'pinegrap/includes/workspace/flow_change_events.php',
		'pinegrap/includes/fn/clean_up_tool.php',
		'pinegrap/includes/workspace/bootstrap.php',
		'pinegrap/includes/fn/development_mode.php',
		'pinegrap/functions.php',
		'index.php',
		'pinegrap/new_script.php',
		'pinegrap/init.php',
	), pg_update_write_order($changed));

	pg_assert_same(array(
		'pinegrap/includes/workspace/flow_change_events.php',
		'pinegrap/includes/fn/clean_up_tool.php',
		'pinegrap/functions.php',
		'index.php',
		'pinegrap/new_script.php',
		'pinegrap/init.php',
		'pinegrap/includes/workspace/bootstrap.php',
		'pinegrap/includes/fn/development_mode.php',
	), pg_update_write_order($changed, true));
}

// A rollback deletes the added files the update's way walked back: an added
// entry point first, the file written first last.
function test_update_rollback_delete_order()
{
	pg_assert_same(array(
		'pinegrap/maintenance_scan_fix.php',
		'pinegrap/includes/fn/z.php',
		'pinegrap/includes/fn/clean_up_tool.php',
	), pg_update_rollback_delete_order(array(
		'pinegrap/includes/fn/clean_up_tool.php',
		'pinegrap/maintenance_scan_fix.php',
		'pinegrap/includes/fn/z.php',
	)));
}

function test_update_disk_enough()
{
	pg_assert_true(pg_update_disk_enough(false, 50 * 1048576));
	pg_assert_true(pg_update_disk_enough(null, 50 * 1048576));
	pg_assert_true(pg_update_disk_enough(60 * 1048576, 50 * 1048576));
	pg_assert_false(pg_update_disk_enough(54 * 1048576, 50 * 1048576));
	pg_assert_false(pg_update_disk_enough(5 * 1048576, 1048576));
	pg_assert_true(pg_update_disk_enough(7 * 1048576, 1048576));
}

// A package over a tree: the unchanged file is not touched, the changed one
// is a new file put in place by rename (another inode, never truncated), the
// added one is there, and the staging folder is gone.
function test_extract_archive_places_only_changed_files()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$base = sys_get_temp_dir() . '/pg_replace_' . bin2hex(random_bytes(6));
	mkdir($base . '/root/pinegrap/includes', 0755, true);
	mkdir($base . '/stage', 0755, true);
	file_put_contents($base . '/root/pinegrap/same.php', 'same');
	file_put_contents($base . '/root/pinegrap/includes/old.php', 'old');
	touch($base . '/root/pinegrap/same.php', time() - 3600);

	$zip = new ZipArchive();
	$zip->open($base . '/package.zip', ZipArchive::CREATE);
	$zip->addFromString('pinegrap/same.php', 'same');
	$zip->addFromString('pinegrap/includes/old.php', 'new');
	$zip->addFromString('pinegrap/includes/fn/added.php', 'added');
	$zip->close();

	clearstatcache();
	$same_time = filemtime($base . '/root/pinegrap/same.php');
	$old_inode = fileinode($base . '/root/pinegrap/includes/old.php');

	$result = pg_extract_archive($base . '/package.zip', $base . '/root', array('staging' => $base . '/stage'));

	clearstatcache();
	pg_assert_true($result['ok'], $result['message']);
	pg_assert_same($same_time, filemtime($base . '/root/pinegrap/same.php'), 'unchanged file untouched');
	pg_assert_same('new', file_get_contents($base . '/root/pinegrap/includes/old.php'));
	pg_assert_true(fileinode($base . '/root/pinegrap/includes/old.php') !== $old_inode, 'renamed into place');
	pg_assert_same('added', file_get_contents($base . '/root/pinegrap/includes/fn/added.php'));
	pg_assert_same(array($base . '/root/pinegrap/includes/fn/added.php', $base . '/root/pinegrap/includes/old.php'), $result['files']);
	pg_assert_same(0, $result['copied']);
	pg_assert_same(array(), array_values(array_diff(scandir($base . '/stage'), array('.', '..', 'update_files.lock'))), 'staging removed');

	pg_test_replace_cleanup($base);
}

// The working folder on another filesystem than the web root (a data volume):
// PHP's rename() then copies over its target. The live file is never written
// into: a handle opened before still reads the whole old content.
function test_extract_archive_never_writes_into_a_live_file_across_filesystems()
{
	if (!class_exists('ZipArchive') || !is_dir('/dev/shm') || !is_writable('/dev/shm')) {
		return;
	}

	$base = sys_get_temp_dir() . '/pg_replace_' . bin2hex(random_bytes(6));
	$stage = '/dev/shm/pg_replace_' . bin2hex(random_bytes(6));
	mkdir($base . '/root/pinegrap/includes', 0755, true);
	mkdir($stage, 0755, true);

	if (stat($base)['dev'] === stat($stage)['dev']) {
		pg_test_replace_cleanup($base);
		pg_test_replace_cleanup($stage);
		return;
	}

	file_put_contents($base . '/root/pinegrap/includes/old.php', 'the old content');

	$zip = new ZipArchive();
	$zip->open($base . '/package.zip', ZipArchive::CREATE);
	$zip->addFromString('pinegrap/includes/old.php', 'new');
	$zip->addFromString('pinegrap/includes/fn/added.php', 'added');
	$zip->close();

	$reader = fopen($base . '/root/pinegrap/includes/old.php', 'rb');
	$result = pg_extract_archive($base . '/package.zip', $base . '/root', array('staging' => $stage));

	pg_assert_true($result['ok'], $result['message']);
	pg_assert_same('the old content', stream_get_contents($reader), 'the old file is not written into');
	fclose($reader);
	pg_assert_same('new', file_get_contents($base . '/root/pinegrap/includes/old.php'));
	pg_assert_same(array('added.php'), array_values(array_diff(scandir($base . '/root/pinegrap/includes/fn'), array('.', '..'))));
	pg_assert_same(array('fn', 'old.php'), array_values(array_diff(scandir($base . '/root/pinegrap/includes'), array('.', '..'))));

	pg_test_replace_cleanup($base);
	pg_test_replace_cleanup($stage);
}

// A replaced file keeps the mode of the one it replaces, whatever the umask
// of PHP: a static file the web server's own user reads stays readable.
function test_extract_archive_keeps_the_mode_of_a_replaced_file()
{
	if (!class_exists('ZipArchive') || (DIRECTORY_SEPARATOR !== '/')) {
		return;
	}

	$base = sys_get_temp_dir() . '/pg_replace_' . bin2hex(random_bytes(6));
	mkdir($base . '/root/pinegrap', 0755, true);
	mkdir($base . '/stage', 0755, true);
	file_put_contents($base . '/root/pinegrap/shared.css', 'old');
	chmod($base . '/root/pinegrap/shared.css', 0664);

	$zip = new ZipArchive();
	$zip->open($base . '/package.zip', ZipArchive::CREATE);
	$zip->addFromString('pinegrap/shared.css', 'new');
	$zip->close();

	$umask = umask(0077);
	$result = pg_extract_archive($base . '/package.zip', $base . '/root', array('staging' => $base . '/stage'));
	umask($umask);

	clearstatcache();
	pg_assert_true($result['ok'], $result['message']);
	pg_assert_same('new', file_get_contents($base . '/root/pinegrap/shared.css'));
	pg_assert_same('0664', sprintf('%04o', fileperms($base . '/root/pinegrap/shared.css') & 0777));

	pg_test_replace_cleanup($base);
}

// The version list goes last both ways. The panel sends every screen to the
// installer while the list is ahead of the database: an update cut before the
// end must not open that gate over a mixed tree, and a rollback cut before
// its end must not close the screen that offers it again.
function test_update_write_order_version_list_last()
{
	$changed = array(
		'pinegrap/includes/migrations/versions.php' => 'changed',
		'pinegrap/init.php' => 'changed',
		'pinegrap/includes/fn/update.php' => 'changed',
		'pinegrap/includes/fn/new.php' => 'added',
	);

	pg_assert_same(array(
		'pinegrap/includes/fn/new.php',
		'pinegrap/includes/fn/update.php',
		'pinegrap/init.php',
		'pinegrap/includes/migrations/versions.php',
	), pg_update_write_order($changed));

	pg_assert_same(array(
		'pinegrap/includes/fn/new.php',
		'pinegrap/init.php',
		'pinegrap/includes/fn/update.php',
		'pinegrap/includes/migrations/versions.php',
	), pg_update_write_order($changed, true));
}

// What a killed run left behind goes at the start of the next one: its
// unpacked package, a rollback's folder and the new files still waiting next
// to their targets. A young folder goes too: a run that is on holds the lock
// or the claim, so with both free it is a dead one's.
function test_extract_archive_removes_what_a_killed_run_left()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$base = sys_get_temp_dir() . '/pg_replace_' . bin2hex(random_bytes(6));
	mkdir($base . '/root/pinegrap', 0755, true);
	mkdir($base . '/stage/update_stage_0123456789ab/pinegrap', 0755, true);
	mkdir($base . '/stage/update_stage_ba9876543210', 0755, true);
	mkdir($base . '/stage/rollback_20260101000000_01234567', 0755, true);
	mkdir($base . '/stage/update_stage_notours', 0755, true);
	file_put_contents($base . '/stage/update_stage_0123456789ab/pinegrap/a.php', 'left');
	file_put_contents($base . '/root/pinegrap/same.php', 'same');
	file_put_contents($base . '/root/pinegrap/same.php.pg-new', 'left');

	foreach (array('update_stage_0123456789ab', 'rollback_20260101000000_01234567', 'update_stage_notours') as $name) {
		touch($base . '/stage/' . $name, time() - PG_UPDATE_REPLACING_MAX - 60);
	}

	$zip = new ZipArchive();
	$zip->open($base . '/package.zip', ZipArchive::CREATE);
	$zip->addFromString('pinegrap/same.php', 'same');
	$zip->close();

	clearstatcache();
	$result = pg_extract_archive($base . '/package.zip', $base . '/root', array('staging' => $base . '/stage'));

	pg_assert_true($result['ok'], $result['message']);
	pg_assert_same(array('update_stage_notours'), array_values(array_diff(scandir($base . '/stage'), array('.', '..', 'update_files.lock'))));
	pg_assert_same(array('same.php'), array_values(array_diff(scandir($base . '/root/pinegrap'), array('.', '..'))));

	pg_test_replace_cleanup($base);
}

// A second run while one replaces the files (two people press Update, or one
// presses again after a proxy cut the request) used to delete the files the
// first had waiting next to their targets. It is refused and touches nothing.
function test_extract_archive_refuses_while_another_run_replaces_the_files()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$base = sys_get_temp_dir() . '/pg_replace_' . bin2hex(random_bytes(6));
	mkdir($base . '/root/pinegrap', 0755, true);
	mkdir($base . '/stage', 0755, true);
	file_put_contents($base . '/root/pinegrap/a.php', 'old');
	file_put_contents($base . '/root/pinegrap/a.php.pg-new', 'the first run\'s');

	$zip = new ZipArchive();
	$zip->open($base . '/package.zip', ZipArchive::CREATE);
	$zip->addFromString('pinegrap/a.php', 'new');
	$zip->close();

	$first = fopen($base . '/stage/update_files.lock', 'c');
	flock($first, LOCK_EX);

	$result = pg_extract_archive($base . '/package.zip', $base . '/root', array('staging' => $base . '/stage'));

	pg_assert_false($result['ok'], 'refused');
	pg_assert_true(!empty($result['busy']), 'and says why');
	pg_assert_same('old', file_get_contents($base . '/root/pinegrap/a.php'));
	pg_assert_same('the first run\'s', @file_get_contents($base . '/root/pinegrap/a.php.pg-new'), 'the first run keeps its files');

	fclose($first);

	$result = pg_extract_archive($base . '/package.zip', $base . '/root', array('staging' => $base . '/stage'));

	pg_assert_true($result['ok'], $result['message']);
	pg_assert_same('new', file_get_contents($base . '/root/pinegrap/a.php'), 'goes on once the first is done');

	$result = pg_extract_archive($base . '/package.zip', $base . '/root', array('staging' => $base . '/stage'));
	pg_assert_true($result['ok'], 'a finished run leaves no lock');

	pg_test_replace_cleanup($base);
}

// A run the server killed while it held the lock does not keep the next one
// out: the lock belongs to the process and goes with it, the file it leaves
// behind means nothing.
function test_extract_archive_goes_on_after_a_run_killed_while_it_replaced()
{
	if (!class_exists('ZipArchive') || !function_exists('proc_open') || (DIRECTORY_SEPARATOR === '\\')) {
		return;
	}

	$base = sys_get_temp_dir() . '/pg_replace_' . bin2hex(random_bytes(6));
	mkdir($base . '/root/pinegrap', 0755, true);
	mkdir($base . '/stage', 0755, true);
	file_put_contents($base . '/root/pinegrap/a.php', 'old');

	$zip = new ZipArchive();
	$zip->open($base . '/package.zip', ZipArchive::CREATE);
	$zip->addFromString('pinegrap/a.php', 'new');
	$zip->close();

	$code = '$h = fopen(' . var_export($base . '/stage/update_files.lock', true) . ', "c"); flock($h, LOCK_EX); echo "held\n"; sleep(30);';
	$first = proc_open('exec ' . escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code), array(1 => array('pipe', 'w')), $pipes);
	pg_assert_same("held\n", fgets($pipes[1]));

	$result = pg_extract_archive($base . '/package.zip', $base . '/root', array('staging' => $base . '/stage'));
	pg_assert_true(!empty($result['busy']), 'refused while the first run lives');

	proc_terminate($first, 9);
	fclose($pipes[1]);
	proc_close($first);

	pg_assert_true(is_file($base . '/stage/update_files.lock'), 'the killed run leaves the lock file');

	$result = pg_extract_archive($base . '/package.zip', $base . '/root', array('staging' => $base . '/stage'));
	pg_assert_true($result['ok'], $result['message']);
	pg_assert_same('new', file_get_contents($base . '/root/pinegrap/a.php'));

	pg_test_replace_cleanup($base);
}

// Too little free disk refuses before anything is written.
function test_extract_archive_refuses_without_disk_space()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$base = sys_get_temp_dir() . '/pg_replace_' . bin2hex(random_bytes(6));
	mkdir($base . '/root', 0755, true);
	mkdir($base . '/stage', 0755, true);

	$zip = new ZipArchive();
	$zip->open($base . '/package.zip', ZipArchive::CREATE);
	$zip->addFromString('pinegrap/a.php', 'a');
	$zip->close();

	$result = pg_extract_archive($base . '/package.zip', $base . '/root', array('staging' => $base . '/stage', 'free' => 1024));

	pg_assert_false($result['ok']);
	pg_assert_false(file_exists($base . '/root/pinegrap/a.php'));
	pg_assert_same(array(), array_values(array_diff(scandir($base . '/stage'), array('.', '..', 'update_files.lock'))));

	pg_test_replace_cleanup($base);
}

function pg_test_replace_cleanup($path)
{
	if (is_dir($path) && !is_link($path)) {
		foreach (scandir($path) as $name) {
			if ($name !== '.' && $name !== '..') {
				pg_test_replace_cleanup($path . '/' . $name);
			}
		}

		@rmdir($path);
	} elseif (file_exists($path) || is_link($path)) {
		@unlink($path);
	}
}
