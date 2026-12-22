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
