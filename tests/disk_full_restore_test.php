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

	$swap = pg_test_function_source('pg_restore_swap');
	pg_assert_true(strpos($swap, 'if (!pg_restore_state_write($state)) {') < strpos($swap, "'RENAME TABLE '"), 'and before the tables are swapped');
	pg_assert_true(strpos($swap, 'if (!pg_restore_state_write($state)) {') !== false, 'the swap asks at all');
}
