<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how a restore brings a backup's files/ and layouts/ to the site
 * (includes/fn/backup_restore.php): pg_restore_copy_step() copies them into
 * the restore's working folder before anything is loaded, so a full disk
 * stops the restore while the site is still its own, and
 * pg_restore_place_folder() only moves them once the tables are swapped.
 *
 * The tests run as root in cloud sessions, so a file that cannot be put in
 * place is made by a directory at its path, never by chmod.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/full_disk.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function restore_place_folder_fixture()
{
	$base = sys_get_temp_dir() . '/pg_restore_place_' . uniqid('', true);
	mkdir($base . '/stage/files/sub', 0777, true);
	mkdir($base . '/site/keep', 0777, true);
	file_put_contents($base . '/stage/files/a.jpg', str_repeat('a', 1000));
	file_put_contents($base . '/stage/files/b.css', 'body{}');
	file_put_contents($base . '/stage/files/sub/inner.txt', 'inner');
	file_put_contents($base . '/site/a.jpg', 'old');
	file_put_contents($base . '/site/gone.png', str_repeat('g', 500));
	return $base;
}

// The backup's files take the place of the site's, which wait beside them.
function test_restore_place_folder_replaces_the_site_files()
{
	$base = restore_place_folder_fixture();
	$placed = pg_restore_place_folder($base . '/none', $base . '/stage/files', $base . '/site');

	pg_assert_same(array('error' => '', 'copied' => 2, 'failed' => array()), $placed, 'placed');
	pg_assert_same(str_repeat('a', 1000), file_get_contents($base . '/site/a.jpg'), 'backup content');
	pg_assert_false(file_exists($base . '/site/gone.png'), 'a file the backup lacks is out');
	pg_assert_same('old', file_get_contents($base . '/stage/files.old/a.jpg'), 'the old file is kept until the end');
	pg_assert_same(500, filesize($base . '/stage/files.old/gone.png'), 'that one too');
	pg_assert_true(is_dir($base . '/site/keep'), 'a subfolder of the site is left alone');
	pg_assert_false(file_exists($base . '/site/sub'), 'a subfolder of the backup is not placed');

	pg_backup_delete_tree($base);
}

// The tables are the backup's by then: a full disk must not cost a file.
function test_restore_place_folder_needs_no_room()
{
	$base = restore_place_folder_fixture();
	$answer = pg_test_full_disk_run('echo json_encode(pg_restore_place_folder("", $argv[1], $argv[2]));', array($base . '/stage/files', $base . '/site'), 0);

	if ($answer !== null) {
		pg_assert_same(array('error' => '', 'copied' => 2, 'failed' => array()), $answer, 'moved without writing');
		pg_assert_same(str_repeat('a', 1000), file_get_contents($base . '/site/a.jpg'), 'whole');
	}

	pg_backup_delete_tree($base);
}

// A request killed in either half: the next one goes on at the right one, and
// does not take the backup's files for the site's.
function test_restore_place_folder_goes_on_after_a_cut()
{
	foreach (array('out', 'in') as $half) {

		$base = restore_place_folder_fixture();
		mkdir($base . '/stage/files.old');

		if ($half === 'out') {
			rename($base . '/site/a.jpg', $base . '/stage/files.old/a.jpg');
		} else {
			rename($base . '/site/a.jpg', $base . '/stage/files.old/a.jpg');
			rename($base . '/site/gone.png', $base . '/stage/files.old/gone.png');
			rename($base . '/stage/files', $base . '/stage/files.moving');
			rename($base . '/stage/files.moving/a.jpg', $base . '/site/a.jpg');
		}

		$placed = pg_restore_place_folder('', $base . '/stage/files', $base . '/site');

		pg_assert_same(array('error' => '', 'copied' => 2, 'failed' => array()), $placed, 'cut while files went ' . $half);
		pg_assert_same(str_repeat('a', 1000), file_get_contents($base . '/site/a.jpg'), 'the backup\'s file');
		pg_assert_same('old', file_get_contents($base . '/stage/files.old/a.jpg'), 'the site\'s file');
		pg_backup_delete_tree($base);
	}
}

// A file that cannot be put in place is named, waits, and is tried again.
function test_restore_place_folder_names_a_failed_file()
{
	$base = restore_place_folder_fixture();
	mkdir($base . '/site/b.css');

	$placed = pg_restore_place_folder('', $base . '/stage/files', $base . '/site');
	pg_assert_same(array('b.css'), $placed['failed'], 'the blocked file');
	pg_assert_same(1, $placed['copied'], 'one of two');

	rmdir($base . '/site/b.css');
	$placed = pg_restore_place_folder('', $base . '/stage/files', $base . '/site');
	pg_assert_same(array('error' => '', 'copied' => 2, 'failed' => array()), $placed, 'the next try');

	pg_backup_delete_tree($base);
}

// A virus scanner may take a file away while it waits: the site would stay
// closed for good, so it comes from the backup again.
function test_restore_place_folder_takes_a_lost_file_from_the_backup()
{
	$base = restore_place_folder_fixture();
	mkdir($base . '/backup');
	copy($base . '/stage/files/a.jpg', $base . '/backup/a.jpg');
	rename($base . '/stage/files/b.css', $base . '/backup/b.css');

	$placed = pg_restore_place_folder($base . '/backup', $base . '/stage/files', $base . '/site');
	pg_assert_same(array('error' => '', 'copied' => 2, 'failed' => array()), $placed, 'placed');
	pg_assert_same('body{}', file_get_contents($base . '/site/b.css'), 'from the backup');

	pg_backup_delete_tree($base);
}

// A database without a site: straight from the backup, with no second copy.
function test_restore_place_folder_without_a_stage_copies()
{
	$base = restore_place_folder_fixture();
	$placed = pg_restore_place_folder($base . '/stage/files', $base . '/other', $base . '/site');

	pg_assert_same(array('error' => '', 'copied' => 2, 'failed' => array()), $placed, 'placed');
	pg_assert_true(is_file($base . '/stage/files/a.jpg'), 'the backup keeps its file');
	pg_assert_false(file_exists($base . '/other.old'), 'nothing is kept aside');

	pg_backup_delete_tree($base);
}

// A backup folder of its own, a site folder, and the state of its restore.
function restore_copy_step_fixture()
{
	$folder = 'pg_test_restore_' . uniqid();
	$path = PG_FUNCTIONS_DIR . '/data/backups/' . $folder;
	mkdir($path . '/files/sub', 0777, true);
	mkdir($path . '/layouts', 0777, true);
	file_put_contents($path . '/sql.sql', "SELECT 1;\n");
	file_put_contents($path . '/files/a.jpg', str_repeat('a', 30000));
	file_put_contents($path . '/files/123', 'digits');
	file_put_contents($path . '/files/sub/inner.txt', 'inner');
	file_put_contents($path . '/layouts/1.php', 'layout');

	$id = bin2hex(random_bytes(8));
	mkdir(PG_FUNCTIONS_DIR . '/data/temp/site_' . $id . '/files', 0777, true);
	mkdir(PG_FUNCTIONS_DIR . '/data/temp/site_' . $id . '/layouts');

	return array('id' => $id, 'folder' => $folder, 'archive' => false, 'phase' => 'copy', 'offset' => 0, 'size' => 0, 'steps' => 0, 'running' => false, 'step_seconds' => 20);
}

function restore_copy_step_targets(array $state)
{
	$site = PG_FUNCTIONS_DIR . '/data/temp/site_' . $state['id'];

	return array('files' => $site . '/files', 'layouts' => $site . '/layouts');
}

function restore_copy_step_clean(array $state)
{
	pg_restore_work_delete($state['id']);
	pg_backup_delete_tree(PG_FUNCTIONS_DIR . '/data/backups/' . $state['folder']);
	pg_backup_delete_tree(PG_FUNCTIONS_DIR . '/data/temp/site_' . $state['id']);
	@unlink(pg_restore_state_path());
}

function test_restore_copy_step_copies_beside_the_site()
{
	$state = restore_copy_step_fixture();
	$targets = restore_copy_step_targets($state);
	$work = pg_restore_work_path($state['id']);

	$short = pg_restore_copy_step($state, $targets, null, 16777216.0 + 30011);
	pg_assert_same('error', $short['status'], 'a byte short');
	pg_assert_contains(lang('Make room, or restore the backup on an empty installation, which does not need the room of a second site.'), $short['error'], 'both ways out');
	pg_assert_false(is_dir($work), 'nothing is copied without room');
	pg_assert_same('copy', $state['phase'], 'and the restore has not moved on');

	// A killed step left one file whole and one cut off.
	mkdir($work . '/files', 0777, true);
	mkdir($work . '/layouts');
	copy(PG_FUNCTIONS_DIR . '/data/backups/' . $state['folder'] . '/layouts/1.php', $work . '/layouts/1.php');
	file_put_contents($work . '/files/a.jpg', 'aaa');

	$done = pg_restore_copy_step($state, $targets, null, 1073741824.0);
	pg_assert_same('done', $done['status'], $done['error']);
	pg_assert_same(30000, filesize($work . '/files/a.jpg'), 'the cut-off one is copied again');
	pg_assert_same('digits', file_get_contents($work . '/files/123'), 'a name of digits');
	pg_assert_same('layout', file_get_contents($work . '/layouts/1.php'), 'layouts');
	pg_assert_false(file_exists($work . '/files/sub'), 'no subfolder');
	pg_assert_same(array('files' => 2, 'layouts' => 1), $state['staged'], 'the backup\'s own count');
	pg_assert_same('load', $state['phase'], 'the dump comes next');
	pg_assert_same(10.0, $state['size'], 'and size counts it');

	restore_copy_step_clean($state);
}

// The disk runs full although the room was there when it was asked.
function test_restore_copy_step_stops_on_a_full_disk()
{
	$state = restore_copy_step_fixture();

	$answer = pg_test_full_disk_run('$state = json_decode($argv[1], true); $step = pg_restore_copy_step($state, json_decode($argv[2], true), null, 1073741824.0); echo json_encode(array($step["status"], $step["error"], $step["statement"], $state["phase"], is_file(pg_restore_work_path($state["id"]) . "/files/a.jpg")));', array(json_encode($state), json_encode(restore_copy_step_targets($state))), 8);

	if ($answer !== null) {
		pg_assert_same(array('error', lang('The file could not be written. Check that the disk is not full.'), $state['folder'] . '/files/a.jpg', 'copy', false), $answer, 'stopped, the disk named, nothing cut off left');
	}

	restore_copy_step_clean($state);
}

// No site to keep: no second copy, and no way out that is this one already.
function test_restore_copy_step_over_an_empty_database()
{
	$state = restore_copy_step_fixture();
	$state['fresh'] = true;
	$targets = restore_copy_step_targets($state);

	$short = pg_restore_copy_step($state, $targets, null, 100.0);
	pg_assert_same('error', $short['status'], 'the files must fit once');
	pg_assert_false(strpos($short['error'], lang('Make room, or restore the backup on an empty installation, which does not need the room of a second site.')), 'not sent to an empty installation');

	$done = pg_restore_copy_step($state, $targets, null, 1073741824.0);
	pg_assert_same('done', $done['status'], $done['error']);
	pg_assert_false(is_dir(pg_restore_work_path($state['id'])), 'no second copy');
	pg_assert_same(array('files' => 2, 'layouts' => 1), $state['staged'], 'counted all the same');

	restore_copy_step_clean($state);
}

// Between the tables and the files no page is served.
function test_restore_closes_the_site_until_its_files_are_in()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/db_guard.php');
	$before = isset($GLOBALS['pg_db_guard_dir']) ? $GLOBALS['pg_db_guard_dir'] : null;
	$GLOBALS['pg_db_guard_dir'] = pg_test_full_disk_folder();

	pg_assert_false(pg_restore_holds_site(), 'open');
	pg_assert_true(pg_restore_hold_site('0123456789abcdef'), 'closed');
	pg_assert_true(pg_restore_holds_site(), 'and it stays so');
	pg_restore_release_site();
	pg_assert_false(pg_restore_holds_site(), 'open again');

	pg_backup_delete_tree($GLOBALS['pg_db_guard_dir']);
	$GLOBALS['pg_db_guard_dir'] = $before;

	$check = pg_test_function_source('pg_db_guard_check');
	pg_assert_true(strpos($check, 'pg_db_guard_restore_note()') < strpos($check, 'pg_db_guard_is_open()'), 'asked before anything else');

	$swap = pg_test_function_source('pg_restore_swap');
	pg_assert_true(strpos($swap, 'pg_restore_hold_site(') < strpos($swap, "'RENAME TABLE '"), 'closed before the first rename');
}

// The order in the installation screen: copied, loaded, swapped, moved,
// counted, opened, and only then the old side goes.
function test_restore_place_folder_used_by_the_installation()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$last = 0;

	foreach (array('= pg_restore_copy_step(', '= pg_restore_step(', '= pg_restore_swap(', '= pg_restore_place_folder(', "\$install_placed['copied'] < \$install_restore['staged']", 'return_to_form();', 'pg_restore_release_site();', 'pg_restore_drop_old_files(', 'pg_restore_drop_prefixed(', 'pg_exact_columns_convert(get_tables())', 'pg_write_config_file(') as $call) {
		$at = strpos($source, $call, $last);
		pg_assert_true($at !== false, $call . ' in its place');
		$last = (int) $at;
	}

	pg_assert_same(1, substr_count($source, 'pg_restore_place_folder('), 'one place');
}

// Discard deletes the site before the restore: not while the restore can
// still be finished from what is there.
function test_restore_discard_only_when_files_are_lost()
{
	$state = restore_copy_step_fixture();
	$targets = restore_copy_step_targets($state);
	pg_restore_copy_step($state, $targets, null, 1073741824.0);
	$state['phase'] = 'swapped';
	$backup = PG_FUNCTIONS_DIR . '/data/backups/' . $state['folder'];
	$stage = pg_restore_work_path($state['id']) . '/files';

	pg_assert_same(array(), pg_restore_lost_files($state, $targets), 'all of it waits');
	unlink($stage . '/123');
	pg_assert_same(array(), pg_restore_lost_files($state, $targets), 'the backup folder still has it');
	unlink($backup . '/files/123');
	pg_assert_same(array('files'), pg_restore_lost_files($state, $targets), 'gone from both');
	$state['placed'] = array('files' => true);
	pg_assert_same(array(), pg_restore_lost_files($state, $targets), 'a folder already in place');

	restore_copy_step_clean($state);

	$discard = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$discard = substr($discard, (int) strpos($discard, 'function output_install_restore_discard()'));
	pg_assert_true(strpos($discard, '(count($lost) == 0)') < strpos($discard, 'pg_restore_discard();'), 'the server refuses it too');
	pg_assert_true(strpos($discard, "\$_POST['restore_discard_confirm'] !== \$state['id']") < strpos($discard, 'pg_restore_discard();'), 'and wants the answer to its question');
}

// The button asks first, and says what goes and what stays.
function test_restore_discard_asks_first()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/install/run.php');

	pg_assert_false(strpos(pg_install_ui_restore_closed(array(), true), '<button'), 'no Discard while it can be finished');
	pg_assert_false(strpos(pg_install_ui_restore_closed(array('files/a.jpg'), false), 'restore_discard_confirm'), 'the first press only asks');

	pg_restore_state_write(array('id' => '0123456789abcdef', 'folder' => 'x', 'phase' => 'swapped', 'offset' => 0));
	$question = pg_install_ui_restore_closed(array('files/a.jpg'), true);
	@unlink(pg_restore_state_path());

	foreach (array('files/a.jpg', '0123456789abcdef', h(lang('The tables and files of the site before the restore are deleted. This cannot be undone.')), h(lang('No copy of that site was made before the restore. Backups in data/backups are not touched.')), h(lang('The site stays closed to visitors until a backup is restored.'))) as $part) {
		pg_assert_contains($part, $question, $part);
	}
}

// What Discard deletes never reaches the backups.
function test_restore_discard_leaves_the_backups()
{
	$state = restore_copy_step_fixture();
	pg_restore_copy_step($state, restore_copy_step_targets($state), null, 1073741824.0);
	$dump = PG_FUNCTIONS_DIR . '/data/backups/' . $state['folder'] . '/sql.sql';

	pg_restore_state_clear();
	pg_assert_false(is_dir(pg_restore_work_path($state['id'])), 'the working folder goes');
	pg_assert_true(is_file($dump), 'the backup stays');

	restore_copy_step_clean($state);
}
