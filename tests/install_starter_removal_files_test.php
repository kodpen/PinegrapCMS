<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The starter site removal (includes/install_starter_removal.php) deletes
 * the uploads of the submissions, signatures and comments it removes: every
 * row going with its page that holds a file by id names its file column.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_starter_leftovers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_files.php');

function test_install_starter_takes_the_uploads_of_removed_rows()
{
	$taken = array();
	foreach (pg_idt_page_row_columns() as $pair) $taken[$pair[0]] = $pair[1];
	$uploads = pg_idt_page_upload_columns();
	$uses = pg_record_file_id_uses();
	// A short link only opens a file; the file is not its own.
	foreach ($uses as $table => $columns) {
		if (!isset($taken[$table]) || ($table === 'short_links')) continue;
		pg_assert_true(isset($uploads[$table]), $table . ' names its upload column');
	}
	foreach ($uploads as $table => $column) {
		pg_assert_true(isset($taken[$table]), $table . ' goes with its page');
		pg_assert_true(isset($uses[$table]) && in_array($column, $uses[$table], true), $table . '.' . $column . ' is a file use');
	}
}

function test_install_starter_removal_asks_which_uploads_it_owns()
{
	$src = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/install_starter_removal.php');
	pg_assert_contains('pg_record_files_delete(pg_record_files_owned(', $src);
	// The file ids are read before the rows naming them are deleted.
	pg_assert_true(strpos($src, 'pg_idt_page_upload_columns()') < strpos($src, 'foreach (pg_idt_page_row_columns()'), 'ids read before the deletes');
}
