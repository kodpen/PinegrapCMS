<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the list of names and sizes in a folder backup
 * (includes/fn/backup_file_list.php): it is written last and ends with its
 * own count, the restore finds a short file, a missing one and a list that
 * was cut, and a short file never takes the place of one the site has.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_file_list.php');

// A finished folder backup of three files and a layout beside a site that has
// two of them.
function backup_file_list_fixture()
{
	$base = sys_get_temp_dir() . '/pg_file_list_' . bin2hex(random_bytes(5));

	foreach (array('/backup/files', '/backup/layouts', '/files', '/layouts') as $path) {
		mkdir($base . $path, 0777, true);
	}

	file_put_contents($base . '/backup/sql.sql', 'x');
	file_put_contents($base . '/backup/files/a.jpg', str_repeat('a', 1000));
	file_put_contents($base . '/backup/files/b.jpg', str_repeat('b', 2000));
	file_put_contents($base . '/backup/files/z.jpg', str_repeat('z', 3000));
	file_put_contents($base . '/backup/layouts/12.php', str_repeat('l', 400));
	file_put_contents($base . '/files/a.jpg', 'site a');
	file_put_contents($base . '/files/z.jpg', 'site z');
	file_put_contents($base . '/files/own.jpg', 'site own');

	pg_backup_folder_writing($base . '/backup', true);
	pg_assert_true(pg_backup_folder_finish($base . '/backup'), 'finished');

	return $base;
}

function backup_file_list_look($base)
{
	return pg_backup_file_list_damage($base . '/backup', array('files' => $base . '/files', 'layouts' => $base . '/layouts'));
}

function backup_file_list_cut($path, $bytes)
{
	file_put_contents($path, substr(file_get_contents($path), 0, $bytes));
}

function test_backup_file_list_is_written_by_the_end_of_a_backup()
{
	$base = backup_file_list_fixture();
	$lines = file($base . '/backup/' . PG_BACKUP_FILE_LIST, FILE_IGNORE_NEW_LINES);

	pg_assert_same('Pinegrap backup file list 1', $lines[0], 'the version of the format');
	pg_assert_same('End of list: 4 files', end($lines), 'its own count is the last line');
	pg_assert_true(in_array('2000 files/b.jpg', $lines, true), 'a file with its size');
	pg_assert_true(in_array('400 layouts/12.php', $lines, true), 'a layout');
	pg_assert_same(null, backup_file_list_look($base), 'a whole backup');

	// A finished backup keeps its list: a new one would name what is left.
	unlink($base . '/backup/files/b.jpg');
	pg_assert_true(pg_backup_folder_finish($base . '/backup'));
	pg_assert_true(backup_file_list_look($base) !== null, 'still known as not whole');

	pg_backup_delete_tree($base);
}

function test_backup_file_list_a_short_file()
{
	// Named wherever it stands in the list.
	foreach (array('files/a.jpg' => true, 'files/b.jpg' => false, 'layouts/12.php' => false) as $name => $kept) {
		$base = backup_file_list_fixture();
		backup_file_list_cut($base . '/backup/' . $name, 10);

		pg_assert_same(array('cut' => false, 'files' => array(rawurlencode($name) => array('short' => true, 'kept' => $kept))), backup_file_list_look($base), $name);
		pg_backup_delete_tree($base);
	}
}

function test_backup_file_list_a_missing_file()
{
	$base = backup_file_list_fixture();
	unlink($base . '/backup/files/b.jpg');
	unlink($base . '/backup/files/z.jpg');

	pg_assert_same(array(
		rawurlencode('files/b.jpg') => array('short' => false, 'kept' => false),
		rawurlencode('files/z.jpg') => array('short' => false, 'kept' => true),
	), backup_file_list_look($base)['files']);

	pg_backup_delete_tree($base);
}

function test_backup_file_list_cut_itself()
{
	$base = backup_file_list_fixture();
	$path = $base . '/backup/' . PG_BACKUP_FILE_LIST;
	$text = file_get_contents($path);

	for ($bytes = 0; $bytes < strlen($text); $bytes++) {
		file_put_contents($path, substr($text, 0, $bytes));
		$damage = backup_file_list_look($base);
		pg_assert_same(array('cut' => true, 'files' => array()), $damage, 'cut after ' . $bytes . ' bytes');
	}

	// A line lost in the middle.
	file_put_contents($path, preg_replace('/^2000 .*\n/m', '', $text));
	pg_assert_same(true, backup_file_list_look($base)['cut'], 'the count is another one');

	// Line ends of a copy in text mode.
	file_put_contents($path, str_replace("\n", "\r\n", $text));
	pg_assert_same(null, backup_file_list_look($base), 'changed line ends');

	pg_backup_delete_tree($base);
}

function test_backup_file_list_older_and_later_backups()
{
	$base = backup_file_list_fixture();
	$path = $base . '/backup/' . PG_BACKUP_FILE_LIST;
	$text = file_get_contents($path);
	backup_file_list_cut($base . '/backup/files/a.jpg', 10);

	file_put_contents($path, str_replace('file list 1', 'file list 2', $text));
	pg_assert_same(null, backup_file_list_look($base), 'a format this version does not know');

	unlink($path);
	pg_assert_same(null, backup_file_list_look($base), 'no list: not checked, as before');

	pg_backup_delete_tree($base);
}

function test_backup_file_list_names_with_line_ends_and_bytes()
{
	$base = backup_file_list_fixture();
	$names = array("two\nlines.txt", '50%0A.txt', "latin\xE9.txt");

	foreach ($names as $name) {
		file_put_contents($base . '/backup/files/' . $name, 'text');
	}

	pg_backup_folder_writing($base . '/backup', true);
	pg_backup_folder_finish($base . '/backup');
	pg_assert_same(null, backup_file_list_look($base), 'read back');

	foreach ($names as $name) {
		file_put_contents($base . '/backup/files/' . $name, '');
	}

	$damage = backup_file_list_look($base);
	pg_assert_same(3, count($damage['files']), 'all three');

	// The restore's record and its steps are JSON.
	pg_assert_same($damage, json_decode((string) json_encode($damage), true), 'kept in the record');

	foreach (pg_backup_file_list_lines($damage, true) as $line) {
		pg_assert_true(json_encode(pg_backup_file_list_names($line[1], 200)) !== false, 'shown');
	}

	pg_backup_delete_tree($base);
}

// Both ways the files come: beside the site first, or straight in place.
function test_backup_file_list_a_short_file_never_replaces_the_sites()
{
	foreach (array(true, false) as $staged) {

		$base = backup_file_list_fixture();
		backup_file_list_cut($base . '/backup/files/a.jpg', 10);
		backup_file_list_cut($base . '/backup/files/b.jpg', 10);
		unlink($base . '/backup/files/z.jpg');

		$kept = pg_backup_file_list_kept(backup_file_list_look($base), 'files');
		pg_assert_same(array('a.jpg', 'z.jpg'), $kept, 'the site has these');
		pg_assert_same(array(), pg_backup_file_list_kept(backup_file_list_look($base), 'layouts'), 'no layout');

		if ($staged) {
			mkdir($base . '/stage');
			pg_backup_copy_folder($base . '/backup/files', $base . '/stage');
		}

		// A second call goes on where a cut request stopped.
		foreach (array('first', 'again') as $time) {
			$placed = pg_restore_place_folder($base . '/backup/files', $base . '/stage', $base . '/files', $kept);
			$where = ($staged ? 'beside, ' : 'in place, ') . $time;

			pg_assert_same(array(), $placed['failed'], $where);
			pg_assert_same('site a', file_get_contents($base . '/files/a.jpg'), 'the short one stays out: ' . $where);
			pg_assert_same('site z', file_get_contents($base . '/files/z.jpg'), 'the missing one stays: ' . $where);
			pg_assert_same(10, filesize($base . '/files/b.jpg'), 'the site had none: ' . $where);
			pg_assert_same(false, file_exists($base . '/files/own.jpg'), 'the rest is the backup\'s: ' . $where);
			pg_assert_same(2, $placed['copied'], 'only the backup\'s names are counted: ' . $where);
		}

		pg_backup_delete_tree($base);
	}
}

function test_backup_file_list_lines_say_what_was_done()
{
	$damage = array('cut' => true, 'files' => array(
		'files%2Fa.jpg' => array('short' => true, 'kept' => true),
		'files%2Fb.jpg' => array('short' => true, 'kept' => false),
		'files%2Fc.jpg' => array('short' => false, 'kept' => false),
		'files%2F.htaccess' => array('short' => true, 'kept' => true),
	));
	$text = json_encode(pg_backup_file_list_lines($damage, true), JSON_UNESCAPED_SLASHES);

	pg_assert_same(5, count(pg_backup_file_list_lines($damage, true)), 'the list, three kinds and the software\'s own');
	pg_assert_contains('Repair Software', $text);
	pg_assert_contains('files/c.jpg (missing)', $text);
	pg_assert_same(array(), pg_backup_file_list_lines(null, true), 'nothing for a whole backup or one without a list');
	pg_assert_same('a, b and 2 more', pg_backup_file_list_names(array('a', 'b', 'c', 'd'), 2));
}

function test_backup_file_list_question()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/install/states.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/install/run.php');

	$report = array('folder' => 'b', 'bytes' => 1, 'whole' => true, 'version' => '2026.11.0', 'lost' => array(), 'newer' => array(), 'last' => null, 'files' => array(), 'site' => true,
		'damage' => array('cut' => false, 'files' => array('files%2F%3Cb%3E.jpg' => array('short' => true, 'kept' => true))));
	$html = pg_install_ui_restore_question($report, '0123456789abcdef');

	pg_assert_contains('This backup is not whole.', $html);
	pg_assert_contains('files/&lt;b&gt;.jpg', $html, 'named, and escaped');
	pg_assert_contains('Stop and keep the site', $html);
	pg_assert_same(false, strpos(pg_install_ui_restore_question(array('site' => false) + $report, '0123456789abcdef'), 'keep the site'), 'no site to keep');

	$html = pg_install_ui_restore_damage(array(array('Kept', 'files/<b>.jpg'), array('The list is cut', '')));
	pg_assert_contains('Kept</b><br>files/&lt;b&gt;.jpg', $html, 'the result names them');
	pg_assert_contains('The list is cut</b></div>', $html, 'a line without names');
}

function test_backup_file_list_in_an_archive_of_the_folder()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$base = backup_file_list_fixture();
	pg_backup_folder_zip_write($base . '/backup', $base . '/b.zip');
	pg_assert_true(in_array(PG_BACKUP_FILE_LIST, array_column(pg_restore_archive_read($base . '/b.zip')['entries'], 'name'), true), 'extracted with the rest');
	pg_backup_delete_tree($base);
}
