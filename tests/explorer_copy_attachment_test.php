<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the File Manager's copies (a pasted file and a copied folder):
 * a submitted form's upload stays marked as one (files.attachment), so
 * get_file.php keeps refusing the copy to visitors without edit access.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_explorer_copy_attachment_folder_copy_keeps_the_mark()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$start = strpos($src, 'pg_file_record_new(', (int) strpos($src, 'function pg_explorer_copy_folder('));
	pg_assert_true($start !== false, 'the folder copy records files');
	$values = substr($src, (int) $start, (int) strpos($src, '));', (int) $start) - (int) $start);
	pg_assert_true(preg_match("/'attachment'\s*=> \(int\) \\\$file\['attachment'\]/", $values) === 1, 'the column is written from the source row');
}

function test_explorer_copy_attachment_file_paste_keeps_the_mark()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_files.php');
	$start = strpos($src, 'pg_file_record_new(', (int) strpos($src, "case 'file':"));
	pg_assert_true($start !== false, 'the paste records a file');
	$values = substr($src, (int) $start, (int) strpos($src, '));', (int) $start) - (int) $start);
	pg_assert_true(preg_match("/'attachment'\s*=> \(int\) \\\$file\['attachment'\]/", $values) === 1, 'the column is written from the source row');
}
