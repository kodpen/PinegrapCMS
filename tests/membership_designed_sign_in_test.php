<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a signed-out visitor of a members' page (get_page.php) and of a
 * closed album on a classic photo gallery page (get_photo_gallery.php) is sent
 * to the site's designed sign-in page (pg_sw_sign_in_url()), with the classic
 * screen as the fallback, and that an account without a membership is refused
 * and never sent round again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The bodies of every "case '<type>':" of an access check in $file.
function _membership_sign_in_cases($file, $type)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	preg_match_all("~case '" . $type . "':(.*?)\\bbreak;~s", $source, $found);

	return $found[1];
}

// The redirect asks for the designed page first and keeps the classic screen,
// in the page's language, as the fallback; a site whose classic page of the
// type is live keeps it for its classic pages.
function test_membership_page_asks_for_the_designed_sign_in_page()
{
	$cases = _membership_sign_in_cases('get_page.php', 'membership');

	pg_assert_same(1, count($cases), 'one membership case');
	pg_assert_contains(
		"pg_sw_sign_in_url(pg_visitor_return_url(), pg_tr_script_url(pg_url_with_send_to(PATH . SOFTWARE_DIRECTORY . '/membership_entrance.php', pg_visitor_return_url())), 'membership entrance', pg_sw_page_is_visual(\$page_id), \$page_id)",
		$cases[0]
	);
}

// Only a signed-out visitor is redirected: the account that comes back
// without a membership meets the refusal.
function test_membership_page_refuses_an_account_without_a_membership()
{
	$cases = _membership_sign_in_cases('get_page.php', 'membership');
	$parts = explode('if ($edit_access == false)', $cases[0]);

	pg_assert_same(2, count($parts), 'the sign-in check comes before the membership check');
	pg_assert_contains('if (pg_session_signed_in() == false)', $parts[0]);
	pg_assert_same(1, substr_count($cases[0], 'header('), 'one redirect');
	pg_assert_same(0, substr_count($parts[1], 'header('), 'no redirect after signing in');
	pg_assert_same(3, substr_count($parts[1], 'output_error('), 'no member id, an ended membership on the page, and on its feed');
}

// Both layouts of the classic gallery page, every album that needs an
// account. The guest case stays: its screen offers going on as a guest.
function test_membership_gallery_albums_ask_for_the_designed_sign_in_page()
{
	$screens = array(
		'private'      => array('index.php', 'login'),
		'registration' => array('registration_entrance.php', 'registration entrance'),
		'membership'   => array('membership_entrance.php', 'membership entrance'),
	);

	foreach ($screens as $type => $screen) {
		$cases = _membership_sign_in_cases('get_photo_gallery.php', $type);
		pg_assert_same(2, count($cases), $type . ': both layouts');

		foreach ($cases as $case) {
			pg_assert_contains(
				"pg_sw_sign_in_url(pg_url_without_send_to(get_request_uri()), pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/" . $screen[0] . "?send_to=' . urlencode(pg_url_without_send_to(get_request_uri()))), '" . $screen[1] . "', pg_sw_page_is_visual(\$page_id), \$page_id)",
				$case,
				$type
			);
		}
	}

	foreach (_membership_sign_in_cases('get_photo_gallery.php', 'guest') as $case) {
		pg_assert_contains('/registration_entrance.php?allow_guest=true&send_to=', $case, 'guest');
	}
}

// A sign-in page the visitor cannot open is no answer: one that lies in a
// members' folder itself would send them round in a circle.
function test_membership_sign_in_page_in_a_members_folder_does_not_count()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widget_helpers.php');
	$start = strpos($source, 'function _pg_sw_open_widget_page_name(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_contains("!pg_preview_as_page_view_access(\$p['page_id'], \$row['page_folder'])) continue;", $body);
}
