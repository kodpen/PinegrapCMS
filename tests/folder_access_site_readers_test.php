<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for folder access in the site's readers other than the page itself:
 * the classic photo gallery page (get_photo_gallery.php) decides an album
 * with the shared folder rule and the signed-in account's own membership,
 * the legacy search page's refusal is translated, and an if tag without a
 * folder id in get_page_content.php reads no missing match.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_folder_access_gallery_membership_refusal()
{
	pg_assert_same('', pg_gal_membership_refusal('M-1', '', '2026-12-15'), 'no end date is a lifetime membership');
	pg_assert_same('', pg_gal_membership_refusal('M-1', '0000-00-00', '2026-12-15'), 'a zero date is a lifetime membership');
	pg_assert_same('', pg_gal_membership_refusal('M-1', '2026-12-15', '2026-12-15'), 'the last day still counts');
	pg_assert_same('', pg_gal_membership_refusal('M-1', '2027-01-01', '2026-12-15'), 'a membership that runs on');
	pg_assert_same('expired', pg_gal_membership_refusal('M-1', '2026-12-14', '2026-12-15'), 'a membership that ended');
	pg_assert_same('member_id', pg_gal_membership_refusal('', '2027-01-01', '2026-12-15'), 'no member id');
	pg_assert_same('member_id', pg_gal_membership_refusal(null, null, '2026-12-15'), 'an account without a contact');
	pg_assert_same('member_id', pg_gal_membership_refusal(array('M-1'), '', '2026-12-15'), 'not a list');
	// A member id of 0 is a member id, as USER_MEMBER and get_file.php read it.
	pg_assert_same('', pg_gal_membership_refusal('0', '', '2026-12-15'), 'member id 0');
}

function test_folder_access_gallery_reads_shared_rule()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_photo_gallery.php');

	// The account is the one loaded by the session's user id, never a lookup
	// by the session's copy of the username.
	pg_assert_same(0, substr_count($source, 'user_username = ?'), 'no lookup by the session username');
	pg_assert_same(0, substr_count($source, 'FROM contacts'), 'membership comes from the loaded account');
	pg_assert_same(2, substr_count($source, 'pg_gal_membership_refusal('), 'both layouts check the opened album');
	pg_assert_same(2, substr_count($source, 'if (check_view_access($child_folder[\'id\']) == false) {'), 'both layouts list albums by the shared rule');
	// The opened album still asks for edit rights to itself first.
	pg_assert_same(2, substr_count($source, 'if (check_edit_access($folder_id) == false) {'), 'opened album asks itself');
}

function test_folder_access_search_refusal_translated()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_search_results.php');

	pg_assert_same(0, substr_count($source, "return 'Sorry, you do not have access to any of the content for this search.';"), 'no bare English');
	pg_assert_same(1, substr_count($source, "return lang('Sorry, you do not have access to any of the content for this search.');"), 'translated');
}

function test_folder_access_if_tag_without_folder_id()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_same(0, substr_count($source, '$folder_id = trim($folder_id_match[1]);'), 'the match is not read when there is none');
	pg_assert_same(1, substr_count($source, "\$folder_id = preg_match('/folder-id=\"(.*?)\"/is', \$tag[1], \$folder_id_match) ? trim(\$folder_id_match[1]) : '';"), 'guarded');
}
