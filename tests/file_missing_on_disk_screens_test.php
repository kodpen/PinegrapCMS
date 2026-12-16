<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source tests for the screens that show a files row whose file is gone from
 * the disk (a site restored without data/files, a file removed by hand).
 * Edit Comment names the attachment as not on the disk; the quote's signature
 * card shows its "drawing is missing" text instead of a broken image.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function file_missing_on_disk_source($screen)
{
	return file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen . '.php');
}

function test_file_missing_on_disk_comment_attachment_says_not_on_the_disk()
{
	$source = file_missing_on_disk_source('edit_comment');
	pg_assert_true(strpos($source, "is_file(FILE_DIRECTORY_PATH . '/' . \$file_name)") !== false, 'checks the attachment on the disk');
	pg_assert_true(strpos($source, "lang('not on the disk')") !== false, 'says when it is not');
}

function test_file_missing_on_disk_quote_signature_needs_the_drawing()
{
	$source = file_missing_on_disk_source('edit_erp_quote');
	pg_assert_true(strpos($source, "pg_file_kept((string) \$signature['file_name'])") !== false, 'draws the signature only when its file is kept (on the disk or in the object store)');
}
