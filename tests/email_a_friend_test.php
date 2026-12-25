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

	$access = strpos($page, "pg_page_for_visitor(\$liveform->get_field_value('current_page_id'), 'email a friend')");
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

// The link the mail carries is always on the configured host: a link on the
// host the visitor browses (an alias, www.) keeps its page instead of turning
// into the home page, and any other host, scheme or a link with white space
// gives '' (the caller then links the home page).
function test_eaf_link_url()
{
	$site = 'example.com';
	$scheme = 'https://';

	pg_assert_same('https://example.com/about?x=1#top', pg_eaf_link_url('https://example.com/about?x=1#top', $site, 'example.com', $scheme));
	pg_assert_same('https://example.com/about', pg_eaf_link_url('http://www.example.com/about', $site, 'www.example.com', $scheme));
	pg_assert_same('https://example.com/about', pg_eaf_link_url('https://EXAMPLE.com/about', $site, 'example.com', $scheme));
	pg_assert_same('https://example.com/', pg_eaf_link_url('https://example.com', $site, 'example.com', $scheme));
	pg_assert_same('https://example.com/a', pg_eaf_link_url('https://me:pw@example.com/a', $site, 'example.com', $scheme));
	pg_assert_same('https://example.com:8443/a', pg_eaf_link_url('https://localhost:8443/a', 'example.com:8443', 'localhost:8443', $scheme));

	// A forged Host header names the request host: the link still goes to
	// the configured host.
	pg_assert_same('https://example.com/x', pg_eaf_link_url('https://evil.test/x', $site, 'evil.test', $scheme));

	pg_assert_same('', pg_eaf_link_url('https://evil.test/x', $site, 'example.com', $scheme));
	pg_assert_same('', pg_eaf_link_url('https://example.com.evil.test/x', $site, 'example.com', $scheme));
	pg_assert_same('', pg_eaf_link_url('javascript://example.com/%0Aalert(1)', $site, 'example.com', $scheme));
	pg_assert_same('', pg_eaf_link_url('//example.com/x', $site, 'example.com', $scheme));
	pg_assert_same('', pg_eaf_link_url("https://example.com/x\nhttps://evil.test", $site, 'example.com', $scheme));
	pg_assert_same('', pg_eaf_link_url('https://example.com/x see https://evil.test', $site, 'example.com', $scheme));
	pg_assert_same('', pg_eaf_link_url(array('https://example.com/'), $site, 'example.com', $scheme));
	pg_assert_same('', pg_eaf_link_url('', $site, 'example.com', $scheme));
}

// Both the screen and the handler take the link through pg_eaf_link_url(),
// so the link the visitor is shown is the link that is mailed.
function test_eaf_screen_and_handler_share_the_link_rule()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_email_a_friend_screen_content.php');

	pg_assert_true(strpos($screen, 'pg_eaf_link_url(') !== false);
	pg_assert_true(strpos(pg_test_eaf_handler_source(), 'pg_eaf_link_url(') !== false);
	pg_assert_same(false, strpos($screen, 'URL_SCHEME . HOSTNAME . PATH'));
}

// A signed-out visitor has no session username: every log line reads it
// with ?? '', or each refused or sent link logged "Undefined array key".
function test_eaf_handler_log_lines_read_the_username_guarded()
{
	$page = pg_test_eaf_handler_source();

	pg_assert_same(0, preg_match('/\$_SESSION\[\'sessionusername\'\]\);/', $page));
	pg_assert_true(substr_count($page, "\$_SESSION['sessionusername'] ?? ''") >= 2);
}
