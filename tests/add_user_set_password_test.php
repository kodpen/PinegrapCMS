<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the e-mail an administrator's new account sends its owner
 * carries a set password link, never the password the account was created
 * with.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/user_permissions.php');

// The address, the link and the sign-in lines; no password line.
function test_add_user_email_body_carries_the_link()
{
	$body = pg_new_user_email_body('a@example.com', 'https://example.com/set-password?k=abc', "Login:\nhttps://example.com/\n");

	pg_assert_contains('Email: a@example.com', $body);
	pg_assert_contains('Set your password: https://example.com/set-password?k=abc', $body);
	pg_assert_contains("Login:\nhttps://example.com/", $body);
	pg_assert_false(strpos($body, 'Password:') !== false, 'no password line');
}

// Without a link (no encryption key) the owner is pointed at the reset form.
function test_add_user_email_body_without_link()
{
	$body = pg_new_user_email_body('a@example.com', '', '');

	pg_assert_contains('Forgot password', $body);
	pg_assert_false(strpos($body, 'k=') !== false, 'no link');
}

// add_user.php neither mails the random password nor repeats it in the
// notice of a notified user, and sends the link as a secret e-mail.
function test_add_user_does_not_mail_the_password()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_user.php') . pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

	pg_assert_same(0, preg_match('/lang\(\'Password\'\)\s*\.\s*":\s*\$random_password/', $source), 'password line in the e-mail');
	pg_assert_false(strpos($source, 'has been emailed to the user.\',\'vars\'=>h($random_password)') !== false, 'password in the notice');
	pg_assert_contains('pg_new_user_email_body(', $source);
	pg_assert_contains("'secret' => true", $source);
}

// Bulk import with "Notify User" sends the same "New Account" e-mail and
// never writes the random password into it: it goes through
// pg_user_new_account_mail().
function test_import_users_does_not_mail_the_password()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/import_users.php');

	pg_assert_same(0, preg_match('/lang\(\'Password\'\)\s*\.\s*":\s*\$random_password/', $source), 'password line in the e-mail');
	pg_assert_contains("\$mail = pg_user_new_account_mail(\$user_id, array('email' => \$email_address) + \$_POST);", $source, 'the builder Create User sends through');
	pg_assert_contains("if (!\$mail['sent'])", $source, 'a refused e-mail is named');
	pg_assert_false(strpos($source, "lang('New Account')") !== false, 'no second copy of the text');
}

// The notice after Create User follows "Notify User", the send and the link,
// and never carries a password: the function takes none.
function test_new_user_notice_never_carries_a_password()
{
	$function = new ReflectionFunction('pg_new_user_notice');
	pg_assert_same(3, $function->getNumberOfParameters(), 'no password parameter');

	$url = 'https://example.com/set-password?k=abc&x=1';
	$linked = pg_new_user_notice(false, false, $url);
	$plain = pg_new_user_notice(false, false, '');

	pg_assert_contains('The user has not been notified. Pass this link on to set a password; it works once, for 24 hours.', $linked);
	pg_assert_contains('can set a password with "Forgot password" on the sign-in page', $plain);
	pg_assert_contains('A link to set a password has been emailed', pg_new_user_notice(true, true, $url));
	pg_assert_contains('could not be sent', pg_new_user_notice(true, false, $url));
	pg_assert_false(strpos($linked . $plain, 'k=abc') !== false, 'the text carries no link; the box does');
}

// The box shows the link read-only, escaped, with the look's copy button;
// no link, no box.
function test_new_user_notice_link_box()
{
	$box = pg_new_user_notice_link_box('https://example.com/set-password?k=abc&x="1"');

	pg_assert_contains('readonly', $box);
	pg_assert_contains('value="https://example.com/set-password?k=abc&amp;x=&quot;1&quot;"', $box);
	pg_assert_contains('data-pg-copy=', $box);
	pg_assert_same('', pg_new_user_notice_link_box(''));
}

// add_user.php issues the link for a user who is not notified too, and
// pg_user_create() hands back no password.
function test_add_user_issues_the_link_without_notify()
{
	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_user.php');
	$write = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

	pg_assert_contains('pg_set_password_link_issue(', $add);
	pg_assert_contains('pg_new_user_notice_link_box(', $add);
	pg_assert_false(strpos($add, "\$created['password']") !== false, 'add_user.php reads no password');
	pg_assert_false(strpos($write, "'password' => \$random_password") !== false, 'pg_user_create() returns no password');
}

// A Designer and a Manager carry every right in the areas listed; an
// administrator every right.
function test_rights_note_by_role()
{
	pg_assert_same('This role carries every right.', pg_user_permission_everything_title(0));
	pg_assert_same('This role carries every right in the areas below.', pg_user_permission_everything_title(1));
	pg_assert_same('This role carries every right in the areas below.', pg_user_permission_everything_title(2));

	$note = pg_user_permission_everything();
	pg_assert_contains('data-pg-title-areas="This role carries every right in the areas below."', $note);
}

// An invitation the mail server refused leaves the administrator the link:
// "Forgot password" is sent by the same server, so naming it alone left the
// new user no way in until the server came back.
function test_new_user_notice_gives_the_link_when_the_mail_failed()
{
	$url = 'https://example.com/set-password?k=abc';

	pg_assert_same('The user has been created, but the e-mail could not be sent. Pass this link on to set a password; it works once, for 24 hours.', pg_new_user_notice(true, false, $url));
	pg_assert_contains('Forgot password', pg_new_user_notice(true, false, ''), 'no link was issued');

	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_user.php');
	pg_assert_contains("if (!\$sent) {\n        \$new_user_notice .= pg_new_user_notice_link_box(\$set_password_url);", $add, 'the box is drawn whenever no e-mail went');
}
