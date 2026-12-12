<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Backup Manager screen (backups.php): what its markup must
 * carry to stay usable on a phone and in its states.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function backup_manager_screen_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/backups.php');
}

function test_backup_manager_bucket_table_scrolls_in_its_card()
{
	$source = backup_manager_screen_test_source();

	// .pg-card-table keeps 40rem below md and leaves the sideways scroll to
	// a .table-responsive wrapper. Without one, "Copies in the bucket" at
	// 390 px pushed the whole page 267 px sideways.
	$table = strpos($source, '<table class="table table-hover mb-0 pg-card-table">');
	pg_assert_true($table !== false, 'the bucket table is drawn');
	$before = substr($source, max(0, $table - 200), 200);
	pg_assert_contains('<div class="table-responsive">', $before, 'inside a scrolling wrapper');
}
