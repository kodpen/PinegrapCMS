<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for E-mail a Friend (email_a_friend.php and
 * get_email_a_friend_screen_content.php): who may send from the page, a field
 * posted as a list, a mail that could not be sent, and the link the mail
 * carries.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_eaf_handler_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_a_friend.php');
}

// An e-mail a friend page in a private or membership folder sends only for
// a visitor who may view that folder, checked before any mail goes.
function test_eaf_handler_checks_view_access()
{
	$page = pg_test_eaf_handler_source();

	$access = strpos($page, 'check_view_access($folder_id)');
	$send = strpos($page, 'email(array(');

	pg_assert_true($access !== false);
	pg_assert_true($access < $send);
}

// A field posted as a list (recipients_email_address[]=...) counts as not
// given: the visitor reads the form's own "required" message, never a 500
// from validate_email_address() or the text "Array" in the mail.
function test_eaf_handler_list_fields_count_as_not_given()
{
	$page = pg_test_eaf_handler_source();

	$single = strpos($page, 'pg_liveform_single_values($liveform');
	$validate = strpos($page, "validate_required_field('from_email_address'");

	pg_assert_true($single !== false);
	pg_assert_true($single < $validate);

	foreach (array('current_page_id', 'link_url', 'from_email_address', 'recipients_email_address', 'subject', 'message', 'send_me_a_copy') as $field) {
		pg_assert_true(preg_match("/pg_liveform_single_values\\(\\\$liveform, array\\([^)]*'" . $field . "'/", $page) === 1, $field);
	}
}

// A mail that could not be sent takes the visitor back to the form with a
// message, instead of on to the page that says it was sent.
function test_eaf_handler_mail_failure_returns_to_the_form()
{
	$page = pg_test_eaf_handler_source();

	pg_assert_true(preg_match('/\$sent\s*=\s*email\(array\(/', $page) === 1);

	$failed = strpos($page, 'if (!$sent)');
	$next = strpos($page, 'SELECT next_page_id');

	pg_assert_true($failed !== false);
	pg_assert_true($failed < $next);
	pg_assert_true(strpos($page, "lang('The e-mail could not be sent. Please try again later.')", $failed) !== false);
}
