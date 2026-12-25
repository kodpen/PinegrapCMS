<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The form view directory (get_form_view_directory_screen_content.php) lists
 * and counts only the records its form list views show: complete ones unless
 * the list shows the viewer's own, no record by a blank e-mail address, and
 * no list whose page sits in the Recycle Bin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _form_view_directory_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_form_view_directory_screen_content.php');
}

function test_form_view_directory_starts_from_the_complete_filter()
{
	pg_assert_contains('$sql_viewer_filter = pg_form_list_view_complete_sql($viewer_filter == 1);', _form_view_directory_source(), 'incomplete records stay out as on the list');
}

function test_form_view_directory_matches_no_record_by_a_blank_email_address()
{
	$source = _form_view_directory_source();

	pg_assert_contains("LIMIT 1)\", pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS))", $source, 'the contact e-mail clause needs a proven address');
	pg_assert_contains("pg_viewer_email_match_sql('watchers.email_address', pg_proven_email_address(USER_ID, USER_EMAIL_ADDRESS))", $source, 'a watcher added by user id has a blank address');
}

function test_form_view_directory_leaves_out_a_binned_or_deleted_list()
{
	$source = _form_view_directory_source();
	$skip = "if ((\$form_list_view['folder_id'] === null) || pg_folder_binned(\$form_list_view['folder_id'])) {";

	pg_assert_contains($skip, $source, 'a list page in the Recycle Bin or gone is left out');
	pg_assert_true(strpos($source, $skip) < strpos($source, 'registration_entrance.php'), 'before a signed-out visitor is sent to sign in for it');
}
