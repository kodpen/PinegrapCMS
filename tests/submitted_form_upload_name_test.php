<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name of an upload that replaces a record's file on Edit
 * Submitted Form (includes/forms/submitted_form_form.php): a corrected
 * document sent under the same name keeps the first one's address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');

function test_submitted_form_upload_freed_name()
{
	pg_assert_same('specification.pdf', pg_submitted_form_upload_freed_name('specification[1].pdf', 'specification.pdf', 'specification.pdf'));
	pg_assert_same('', pg_submitted_form_upload_freed_name('plan.pdf', 'plan.pdf', 'specification.pdf'), 'another name: its own address');
	pg_assert_same('', pg_submitted_form_upload_freed_name('specification[1].pdf', 'specification.pdf', ''), 'the old file stayed (another record shows it)');
	pg_assert_same('', pg_submitted_form_upload_freed_name('specification[2].pdf', 'specification.pdf', 'specification[1].pdf'), 'the name belongs to a third file');
	pg_assert_same('', pg_submitted_form_upload_freed_name('', '', ''));
}

function test_edit_submitted_form_gives_the_upload_the_freed_name()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	$set = strpos($src, '$removed_file = pg_submitted_form_set_upload($id, $field, $file_id);');
	$take = strpos($src, 'pg_submitted_form_upload_take_name($file_id, (string) $_FILES[$field[\'id\']][\'name\'], $removed_file);');

	pg_assert_true(($set !== false) && ($take > $set), 'the name is free only once the old file is gone');
}
