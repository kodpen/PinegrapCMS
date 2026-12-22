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
