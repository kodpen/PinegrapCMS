<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a full disk during a restore, a backup and an update: the site's
 * configuration and server rules, the progress of a restore and the backup
 * that is already there stay whole, and what did not fit is said. The files
 * are written in a process that runs out of space (tests/helpers/full_disk.php).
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

// The installation writes config.php after the tables are in place, on a
// restore over the site's own file with its encryption key. It emptied that
// file first and reported the step as done whatever fitted.
function test_disk_full_installer_keeps_the_configuration()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');

	pg_assert_same(false, strpos($source, "fopen(CONFIG_FILE_PATH, 'w')"), 'never emptied before the new text fits');

	$start = strpos($source, 'if (!pg_write_config_file($config_data)) {');
	pg_assert_true($start !== false, 'the write is checked');

	$block = substr($source, (int) $start, strpos($source, "add_install_step(lang('Wrote the configuration')", (int) $start) - (int) $start);
	pg_assert_contains('$liveform->mark_error(', $block, 'the operator is told');
	pg_assert_contains('return_to_form();', $block, 'and the step is not reported as done');
}

// The server rules: a file that did not fit was reported as written, and the
// sub-directory line was put in by emptying the operator's own file first.
function test_disk_full_installer_keeps_the_server_rules()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$start = (int) strpos($source, '$server_config_target = pg_server_config_target();');
	$block = substr($source, $start, strpos($source, '// From here on the site is in place', $start) - $start);

	pg_assert_same(0, preg_match('/@?(file_put_contents|fopen|fwrite)\(/', $block), 'written by the helper only');
	pg_assert_same(2, substr_count($block, 'pg_file_write_in_place($server_config_target[\'file\'], '), 'both writes');
	pg_assert_contains("\$server_config_target['name'], 'warning');", $block, 'a file that was not written is said');
}

// The disk is the cause, not the database: the installer sent the operator to
// the software provider with this text as a MySQL error.
function test_disk_full_restore_names_the_disk_not_the_database()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$start = (int) strpos($source, '$install_restore_failed = function (');
	$block = substr($source, $start, strpos($source, '};', $start) - $start);
	$own = strpos($block, '} else if ($statement == \'\') {');
	$disk = strpos($block, 'if (pg_restore_disk_error($message) == true) {');
	$other = strpos($block, 'Please contact the software provider');

	pg_assert_true($own !== false, 'a text of the restore itself has its own branch');
	pg_assert_true(($disk < $own) && ($own < $other), 'before the one of the database');
	pg_assert_contains('pg_restore_tables(pg_restore_prefix_new())', $block, 'what could not be removed is said');
}

// What MySQL and MariaDB answered on a full disk, and errors that are not.
function test_disk_full_restore_knows_the_servers_words()
{
	foreach (array(
		"Error writing file './ddl_recovery.log' (Errcode: 28 \"No space left on device\")",
		"The table 'pgr_new_form_data' is full",
		"Create table/tablespace 'pgr_new_accounting_sync' failed, as disk is full",
		"Failed to set SDI 'pg.config' in tablespace 'pg/config'.",
		"Error on rename of './pg/calendars' to './pg/pgr_old_calendars' (errno: 168 - Unknown (generic) error from engine)",
		"Can't create table `pg`.`ws_polls` (errno: 135 \"No more room in record file\")",
		"Error writing file './pg/config.MYD' (Errcode: 122 \"Disk quota exceeded\")",
		"Disk got full writing 'information_schema.(temporary)' (Errcode: 28 \"No space left on device\")",
	) as $error) {
		pg_assert_true(pg_restore_disk_error($error), $error);
	}

	foreach (array('', "Table 'pgr_new_page' already exists", "Unknown column 'full' in 'field list'", 'Lock wait timeout exceeded; try restarting transaction', "Can't create table (errno: 280)") as $error) {
		pg_assert_false(pg_restore_disk_error($error), $error);
	}
}

// Once the tables are swapped the restore has to go on, so its record is
// written into the room it has; before the swap it stops instead.
function test_disk_full_restore_records_the_swap()
{
	$source = pg_test_function_source('pg_restore_state_write');
	pg_assert_contains("array('swapped', 'upgrade'), true) && is_file(\$path) && pg_file_write_in_place(\$path, \$text)", $source, 'only after the swap');
}

// "Try again" posts the form over the message that stopped it: the old errors
// have to go first, or the post is sent back with them and nothing is tried.
function test_disk_full_try_again_is_judged_on_its_own()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/install/index.php');
	$last = 0;

	foreach (array("\$_POST['design_template'] = \$_REQUEST['design_template'] = 'later';", '$liveform->unmark_errors();', '$liveform->clear_notices();', '$liveform->add_fields_to_session();') as $part) {
		$at = strpos($source, $part, $last);
		pg_assert_true($at !== false, $part . ' in its place');
		$last = (int) $at;
	}
}

// A restore that cannot record its progress stops before it loads or extracts
// anything: the next request started from the old record and loaded the same
// rows again. No cut-off record is left either, one was with every step.
function test_disk_full_restore_stops_without_its_record()
{
	$code = '$before = glob(pg_restore_state_path() . ".*"); $state = array("id" => "0123456789abcdef", "folder" => pg_restore_baseline_name(), "archive" => false, "phase" => "load", "offset" => 0, "running" => false, "steps" => 0, "sets" => array("broken"), "lock" => "", "step_seconds" => 4);'
		. ' $written = pg_restore_state_write($state); $step = pg_restore_step($state);'
		. ' echo json_encode(array($written, $step["status"], $step["error"] === pg_restore_state_error(), count(glob(pg_restore_state_path() . ".*")) - count($before)));';
	$answer = pg_test_full_disk_run($code, array(), 0);

	pg_assert_true(($answer === null) || ($answer === array(false, 'error', true, 0)), 'stopped: ' . var_export($answer, true));

	$extract = pg_test_function_source('pg_restore_extract_step');
	pg_assert_true(strpos($extract, 'if (!pg_restore_state_write($state)) {') < strpos($extract, '@mkdir('), 'before the first folder is made');

	$copy = pg_test_function_source('pg_restore_copy_step');
	pg_assert_true(strpos($copy, 'if (!pg_restore_state_write($state)) {') < strpos($copy, '@mkdir('), 'the copy of a folder too');

	$swap = pg_test_function_source('pg_restore_swap');
	pg_assert_true(strpos($swap, 'if (!pg_restore_state_write($state)) {') < strpos($swap, "'RENAME TABLE '"), 'and before the tables are swapped');
	pg_assert_true(strpos($swap, 'if (!pg_restore_state_write($state)) {') !== false, 'the swap asks at all');
}

// Replacing a finished folder backup: the new one is written beside it, so
// the earlier one is whole whatever the disk does, and takes its place only
// when it is finished. It was written over, and removed when a file did not
// fit: neither backup was left.
function test_disk_full_replacing_a_backup_keeps_the_earlier_one()
{
	$root = pg_test_full_disk_folder();
	$folder = $root . '/weekly';
	$make = function ($path, $text) {
		mkdir($path . '/files', 0777, true);
		mkdir($path . '/layouts');
		file_put_contents($path . '/sql.sql', $text);
		file_put_contents($path . '/files/a.txt', $text);
	};

	pg_assert_same($folder, pg_backup_folder_target($folder, true), 'a new backup is written in place');
	$make($folder, 'first');
	$new = pg_backup_folder_target($folder, true);
	pg_assert_same($root . '/.weekly.new', $new, 'a finished one is kept');

	$make($new, 'second');
	pg_backup_folder_writing($new, true);
	pg_assert_same($new, pg_backup_folder_target($folder), 'the later steps find it');
	pg_assert_same(1, pg_backup_newest($root)['count'], 'and it does not count as a backup');
	pg_assert_same('first', file_get_contents($folder . '/sql.sql'), 'the earlier one is whole');

	pg_assert_true(pg_backup_folder_finish($folder), 'finished');
	pg_assert_same('second', file_get_contents($folder . '/files/a.txt'), 'the new one took its place');
	pg_assert_same(array('weekly'), array_values(array_diff(scandir($root), array('.', '..'))), 'nothing is left beside it');

	// An unfinished folder protects nothing: it is written over.
	pg_backup_folder_writing($folder, true);
	pg_assert_same($folder, pg_backup_folder_target($folder, true), 'an unfinished one');

	// What a killed run left goes after a day; a backup moved aside comes back.
	$make($root . '/.gone.new', 'cut');
	$make($root . '/.late.new', 'at work');
	$make($root . '/.lost.old', 'moved aside');
	touch($root . '/.gone.new', time() - 90000);
	touch($root . '/.lost.old', time() - 90000);
	pg_backup_folder_sweep($root);
	pg_assert_same(array('.late.new', 'lost', 'weekly'), array_values(array_diff(scandir($root), array('.', '..'))), 'swept');

	pg_backup_delete_tree($root);

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/software.php');
	pg_assert_true(strpos($source, 'pg_backup_folder_target(') < strpos($source, 'pg_backup_dump_database($'), 'it asks before it writes');
	pg_assert_contains('pg_backup_folder_finish(', $source);

	// The automatic one always writes beside.
	pg_assert_contains("'/.' . \$state['name'] . '.new'", pg_test_function_source('pg_backup_run_copy'));
	pg_assert_contains('pg_backup_folder_finish(', pg_test_function_source('pg_backup_run_unit'));

}

// data/temp on another disk than data/backups: rename() copies there, and a
// cut-off copy took the place of the good archive of the same name.
function test_disk_full_moving_a_backup_in_keeps_the_earlier_one()
{
	$root = pg_test_full_disk_folder();
	$target = $root . '/weekly.zip';
	$other = is_writable('/dev/shm') ? '/dev/shm/pg_full_disk_' . uniqid() : $root . '/work.zip';
	file_put_contents($target, 'the earlier backup');
	file_put_contents($other, str_repeat('b', 20000));

	if (stat($root)['dev'] !== stat(dirname($other))['dev']) {
		$answer = pg_test_full_disk_run('echo json_encode(array(pg_backup_move_in($argv[1], $argv[2])));', array($other, $target));
		pg_assert_true(($answer === null) || ($answer === array(false)), 'refused: ' . var_export($answer, true));
		pg_assert_same('the earlier backup', file_get_contents($target), 'the earlier archive is whole');
		pg_assert_same(array('weekly.zip'), array_values(array_diff(scandir($root), array('.', '..', 'work.zip'))), 'no cut copy stays');
		file_put_contents($other, str_repeat('b', 20000));
	}

	pg_assert_true(pg_backup_move_in($other, $target), 'with room it goes in');
	pg_assert_same(20000, (int) filesize($target), 'whole');
	pg_assert_false(file_exists($other), 'moved, not copied');

	foreach (array('pg_backup_run_unit', 'pg_backup_s3_fetch', 'pg_update_backup_pack') as $writer) {
		pg_assert_contains('pg_backup_move_in(', pg_test_function_source($writer), $writer);
	}

	pg_backup_delete_tree($root);
}

// The dump's writer took a short count for a whole write, so the last piece
// of a dump could be cut off without a word.
function test_disk_full_dump_says_a_short_write()
{
	$root = pg_test_full_disk_folder();
	$code = 'include PG_FUNCTIONS_DIR . "/mysqldump.php"; $file = new \Ifsnop\Mysqldump\CompressNone(); $file->open($argv[1]); $file->write(str_repeat("a", 5000));'
		. ' try { $file->write(str_repeat("b", 5000)); echo json_encode("taken"); } catch (\Exception $e) { echo json_encode("refused"); }';
	$answer = pg_test_full_disk_run($code, array($root . '/sql.sql'));
	pg_assert_true(($answer === null) || ($answer === 'refused'), var_export($answer, true));
	pg_backup_delete_tree($root);
}

// Extracting a backup in the File Manager: the files that did not fit were
// only counted, and the answer was a success with a folder of holes.
function test_disk_full_extracting_a_backup_stops_and_clears()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$root = pg_test_full_disk_folder();
	$zip = new ZipArchive();
	$zip->open($root . '/site.zip', ZipArchive::CREATE);
	$zip->addFromString('files/a.txt', 'small');
	$zip->addFromString('files/big.txt', str_repeat('0123456789', 2000));
	$zip->close();

	$code = 'function respond($answer) { echo json_encode($answer); exit; }'
		. ' function pg_explorer_backup_root() { return $GLOBALS["argv"][1]; }'
		. ' function pg_explorer_backup_path($path) { return $GLOBALS["argv"][1] . "/" . $path; }'
		. ' function pg_explorer_archive_size($zip) { return array(20005, 2); }'
		. ' function pg_explorer_backup_entry_blocked($segments) { return false; }'
		. ' require_once PG_FUNCTIONS_DIR . "/includes/explorer/handle_backups.php";'
		. ' pg_explorer_handle_backup_extract("explorer_backup_extract", array("path" => "site.zip"), array("role" => 0, "id" => 1));';
	$answer = pg_test_full_disk_run($code, array($root));

	if ($answer !== null) {
		pg_assert_same('error', is_array($answer) ? $answer['status'] : $answer, 'said');
		pg_assert_contains('files/big.txt', $answer['message'], 'with the file');
		pg_assert_same(array('site.zip'), array_values(array_diff(scandir($root), array('.', '..'))), 'and nothing keeps the disk full');
	}

	pg_backup_delete_tree($root);
}

// Compressing files in the File Manager: the archive is written when it is
// closed; one that did not fit was "There was nothing to compress."
function test_disk_full_compressing_says_the_cause()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_zip.php');
	$start = (int) strpos($source, '$written = @$zip->close();');
	pg_assert_true($start > 0, 'the close is checked');
	pg_assert_true(strpos($source, "lang('The zip archive could not be created.')", $start) < strpos($source, "lang('There was nothing to compress.')", $start), 'before the empty selection');
}
