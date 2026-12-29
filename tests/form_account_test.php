<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that on a device several people use each form's entry belongs to the
 * person who sent it (includes/fn/form_account.php): the session's note of a
 * form's sign-in, the address compared, and kiosk mode.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_account_mails.php');

function _form_account_field($id, $type, $contact_field = '', $office = 0, $default = '')
{
	return array('id' => $id, 'type' => $type, 'contact_field' => $contact_field, 'office_use_only' => $office, 'default_value' => $default, 'use_folder_name_for_default_value' => 0);
}

function _form_account_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// Only the form's own sign-in leaves the note, and it names its account.
function test_form_account_only_a_form_opens_a_marked_session()
{
	$_SESSION = array();
	pg_assert_false(pg_form_account_opened_session($_SESSION), 'nobody signed in');

	pg_session_sign_in(5, 'alice');
	pg_assert_false(pg_form_account_opened_session($_SESSION), 'a sign-in');

	pg_form_account_mark(5);
	pg_assert_true(pg_form_account_opened_session($_SESSION), 'a form\'s sign-in');

	$_SESSION['sessionuserid'] = 9;
	pg_assert_false(pg_form_account_opened_session($_SESSION), 'another account\'s note');
	pg_assert_false(pg_form_account_opened_session(null), 'no session');
	$_SESSION = array();
}

// Every sign-in with a proof ends in pg_session_sign_in().
function test_form_account_a_real_sign_in_takes_the_note_away()
{
	$_SESSION = array();
	pg_session_sign_in(5, 'alice');
	pg_form_account_mark(5);
	pg_session_sign_in(5, 'alice');
	pg_assert_false(pg_form_account_opened_session($_SESSION), 'the same account');

	pg_form_account_mark(5);
	pg_session_sign_in(9, 'bob');
	pg_assert_false(pg_form_account_opened_session($_SESSION), 'another account');
	$_SESSION = array();

	$callers = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php')) as $file) {
		if (strpos((string) file_get_contents($file), 'pg_form_account_mark($') !== false) {
			$callers[] = basename($file);
		}
	}

	sort($callers);
	pg_assert_same(array('change_password.php', 'custom_form.php', 'form_account.php'), $callers, 'who leaves the note');
}

function test_form_account_address_is_the_one_of_a_signed_out_visitor()
{
	$fields = array(_form_account_field(1, 'text box', 'first_name'), _form_account_field(2, 'email address'), _form_account_field(3, 'text box', 'email_address'));

	pg_assert_same('b@example.com', pg_form_account_typed_address($fields, array(1 => 'B', 2 => 'x@example.com', 3 => ' b@example.com ')), 'the contact\'s field first');
	pg_assert_same('x@example.com', pg_form_account_typed_address(array_slice($fields, 0, 2), array(2 => 'x@example.com')), 'the only e-mail field');
	pg_assert_same('', pg_form_account_typed_address(array(_form_account_field(2, 'email address'), _form_account_field(4, 'email address')), array(2 => 'x@example.com', 4 => 'y@example.com')), 'two e-mail fields');
	pg_assert_same('', pg_form_account_typed_address(array_slice($fields, 0, 1), array(1 => 'B')), 'no such field');
	pg_assert_same('', pg_form_account_typed_address($fields, array(3 => array('b@example.com'))), 'a list is no address');
	pg_assert_same('desk@example.com', pg_form_account_typed_address(array(_form_account_field(5, 'email address', '', 1, 'desk@example.com')), array(5 => 'x@example.com')), 'a staff field holds its default');
}

function test_form_account_another_address_is_another_sender()
{
	$form = array('sessionuserid' => 5, 'software' => array('form_account_user' => 5));

	pg_assert_true(pg_form_account_other_sender($form, 'b@example.com', 'a@example.com'), 'another address');
	pg_assert_false(pg_form_account_other_sender($form, ' A@Example.com ', 'a@example.com'), 'the same, trimmed and without case');
	pg_assert_false(pg_form_account_other_sender($form, '', 'a@example.com'), 'none typed');
	pg_assert_false(pg_form_account_other_sender($form, 'b@', 'a@example.com'), 'no address');
	pg_assert_false(pg_form_account_other_sender(array('sessionuserid' => 5, 'software' => array()), 'b@example.com', 'a@example.com'), 'a session with a password');
}

// The question the form printed is answered in the request that ends the
// session: without it a right answer read as a wrong one.
function test_form_account_new_session_keeps_the_question_of_the_form()
{
	$key = str_repeat('a', 32);
	$entry = array('answer' => 7, 'issued' => 100, 'form' => '5/0');
	$session = array('sessionuserid' => 5, 'software' => array(
		'token' => 't1',
		'form_account_user' => 5,
		'form_captcha' => array($key => $entry, str_repeat('b', 32) => $entry),
		'cart' => array(1),
	));

	pg_assert_same(array('token' => 't1', 'form_captcha' => array($key => $entry)), pg_form_account_carried($session, array('captcha_validation' => $key)), 'the posted question alone');
	pg_assert_same(array('token' => 't1'), pg_form_account_carried($session, array('captcha_validation' => str_repeat('c', 32))), 'a question the session does not hold');
	pg_assert_same(array('token' => 't1'), pg_form_account_carried($session, array('captcha_validation' => array($key))), 'a field posted as a list');

	$session['software']['kiosk'] = array('enabled' => 1);
	pg_assert_same(array('token' => 't1', 'kiosk' => array('enabled' => 1)), pg_form_account_carried($session, array()), 'a kiosk keeps its settings');
}

// The session is settled before the user of the request is read.
function test_form_account_is_asked_before_the_user_is_read()
{
	$init = _form_account_source('init.php');
	$ask = strpos($init, 'pg_form_account_leave();');
	pg_assert_true(($ask !== false) && ($ask < strpos($init, "\ninitialize_user();")), 'init.php');

	$form = _form_account_source('custom_form.php');
	pg_assert_true(strpos($form, "define('PG_CUSTOM_FORM_ENTRY', true);") < strpos($form, "include('init.php');"), 'custom_form.php says who it is');
	pg_assert_contains("pg_session_sign_in(\$user_id, \$username, 'form');\n                pg_form_account_mark(\$user_id);", $form, 'marked after the sign-in');
}

function test_form_account_kiosk_signs_nobody_in()
{
	pg_assert_contains('$account_by_mail = $account_one_answer || pg_form_account_in_kiosk($_SESSION);', _form_account_source('custom_form.php'), 'the form in kiosk mode');
	pg_assert_true(pg_form_account_in_kiosk(array('software' => array('kiosk' => array('enabled' => true)))));
	pg_assert_false(pg_form_account_in_kiosk(array('software' => array())));
	pg_assert_false(pg_form_account_in_kiosk(null));

	pg_assert_contains("if (!USER_LOGGED_IN && !\$account_by_mail) {\n                pg_session_sign_in(", _form_account_source('custom_form.php'), 'the form');
	pg_assert_contains("if (!\$ghost && !\$registration['account']['kiosk']) {\n\n                pg_session_sign_in(", _form_account_source('submit_order.php'), 'the checkout');
}

// A page tells a kiosk's note once; the rest of that page still reads it.
function test_form_account_kiosk_note_is_told_once()
{
	$kiosk = array('email_address' => 'k@example.com', 'user_id' => 7, 'kiosk' => true, 'link_mailed' => true);
	$_SESSION = array('software' => array('custom_form_auto_registration' => array(901 => $kiosk, 902 => array('email_address' => 'o@example.com', 'user_id' => 8, 'kiosk' => false)), 'auto_registration' => $kiosk));

	pg_cf_new_account_mailing(true);
	pg_assert_false(pg_cf_new_account_link_mailed(901), 'an e-mail is no page');
	pg_cf_new_account_mailing(false);
	pg_assert_true(isset($_SESSION['software']['custom_form_auto_registration'][901]), 'an e-mail leaves the note');

	pg_assert_same('', pg_cf_new_account_link(901), 'no link on the page');
	pg_assert_true(pg_cf_new_account_link_mailed(901));
	pg_assert_false(isset($_SESSION['software']['custom_form_auto_registration'][901]), 'out of the session');
	pg_assert_same('k@example.com', pg_cf_new_account_email(901), 'the page still names it');
	pg_assert_true(pg_cf_new_account_link_mailed(901), 'also to its second part');

	pg_assert_false(pg_cf_new_account_link_mailed(902), 'outside a kiosk nothing changes');
	pg_assert_true(isset($_SESSION['software']['custom_form_auto_registration'][902]));

	pg_order_receipt_audience('store');
	pg_assert_false(pg_order_new_account_link_mailed(), 'a receipt by e-mail');
	pg_order_receipt_audience('screen');
	pg_assert_same('', pg_order_new_account_link(), 'no link on the receipt');
	pg_assert_true(pg_order_new_account_link_mailed());
	pg_assert_false(isset($_SESSION['software']['auto_registration']));
	pg_assert_same('k@example.com', pg_order_new_account_email());

	// The next order's note stands before the one told.
	$_SESSION['software']['auto_registration'] = array('email_address' => 'n@example.com', 'user_id' => 9);
	pg_assert_same('n@example.com', pg_order_new_account_email());
	$_SESSION = array();
}

function test_form_account_pages_say_where_the_link_is()
{
	$said = 'The link to set your password is in the e-mail we sent you.';

	pg_assert_contains($said, pg_cf_new_account_html('a@example.com', '', true, true), 'classic page');
	pg_assert_same($said, pg_cf_new_account_password_note('', true, true), 'the layouts\' note');
	pg_assert_contains($said, pg_order_new_account_block('a@example.com', '', true, true, true), 'receipt');
	pg_assert_contains('Forgot password', pg_cf_new_account_html('a@example.com', '', true), 'without an e-mail');
}

// A form that shows its message names the last entry's account, once.
function test_form_account_message_tells_a_kiosk_account_once()
{
	$_SESSION = array('software' => array('custom_form_auto_registration' => array(911 => array('email_address' => 'o@example.com', 'user_id' => 7, 'kiosk' => false))));
	pg_assert_same('', pg_form_account_message_html(), 'outside a kiosk');

	$_SESSION['software']['custom_form_auto_registration'][912] = array('email_address' => 'k@example.com', 'user_id' => 8, 'kiosk' => true, 'link_mailed' => true);
	pg_assert_contains('is in the e-mail we sent you.', pg_form_account_message_html());
	pg_assert_same('', pg_form_account_message_html(), 'told once');
	$_SESSION = array();
}

function test_form_account_link_is_known_by_its_token()
{
	$token = str_repeat('ab', 32);
	$url = 'https://example.com/set-password?x=1&k=' . $token;

	pg_assert_false(pg_form_account_link_mailed($url), 'not yet');
	pg_assert_false(pg_form_account_link_mailed($url, 'Thank you.'), 'a copy without it');
	pg_assert_true(pg_form_account_link_mailed($url, '<a href="https://example.com/de/set-password?x=1&amp;k=' . $token . '">'), 'in another language');
	pg_assert_true(pg_form_account_link_mailed($url), 'kept');
	pg_assert_false(pg_form_account_link_mailed('', ''), 'no link');
}

// The administrator's copy is drawn as an e-mail too, or it would tell the
// note before the page does.
function test_form_account_every_copy_is_drawn_as_an_email()
{
	$send = substr($source = _form_account_source('includes/fn/form_mails.php'), (int) strpos($source, 'function pg_cf_form_mails_send('));
	$send = substr($send, 0, (int) strpos($send, "\n}\n"));

	pg_assert_true(strpos($send, 'pg_cf_new_account_mailing(true);') < strpos($send, "\$plan['submitter'] as"), 'before the first copy');
	pg_assert_true(strpos($send, 'pg_cf_new_account_mailing(false);') > strpos($send, "'to' => \$plan['administrator']"), 'after the last');
	pg_assert_same(0, preg_match('/\breturn;/', substr($send, (int) strpos($send, 'pg_cf_new_account_mailing(true);'))), 'no way out between');
}

// What each request left (tests/helpers/form_sign_in_run.php).
function _form_account_requests(array $steps)
{
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_sign_in_run.php') . ' ' . escapeshellarg(base64_encode((string) json_encode($steps))));
	$answers = json_decode($out, true);
	pg_assert_true(is_array($answers), 'the requests ran: ' . $out);

	return is_array($answers) ? $answers : array_fill(0, count($steps), array('user' => 0, 'cookies' => 0, 'browser' => 0, 'rows' => 0, 'bound' => false, 'left' => 0, 'used' => false));
}

function _form_account_skip_without_sqlite()
{
	return !in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : array(), true);
}

function test_form_account_sign_in_is_bound_and_sends_no_cookie()
{
	if (_form_account_skip_without_sqlite()) {
		return;
	}

	foreach (array('off' => array('limit', 0), 'on' => array('limit', 1), 'strict' => array('limit', 1, true)) as $name => $limit) {
		$run = _form_account_requests(array($limit, array('form'), array('request'), array('request'), array('session_gone'), array('request')));

		pg_assert_same(array(5, 0, 0, 1, true), array($run[1]['user'], $run[1]['cookies'], $run[1]['browser'], $run[1]['rows'], $run[1]['bound']), $name . ': the form\'s request');
		pg_assert_same(array(5, 0, 1, true), array($run[3]['user'], $run[3]['cookies'], $run[3]['rows'], $run[3]['bound']), $name . ': later requests');
		pg_assert_same(array(0, 0, 0), array($run[5]['user'], $run[5]['cookies'], $run[5]['browser']), $name . ': signed out once the session is gone');
	}
}

// The row follows the activity, as another session's does.
function test_form_account_row_lives_as_long_as_the_session_is_used()
{
	if (_form_account_skip_without_sqlite()) {
		return;
	}

	$old = array('row', "created_at = created_at - 100");
	$short = array('row', "expires_at = " . (time() + 600));

	$run = _form_account_requests(array(array('form'), $old, array('request'), $short, array('request')));
	pg_assert_true($run[2]['used'], 'the last use is noted');
	pg_assert_true($run[4]['left'] > 86400, 'a row about to end is kept');

	$run = _form_account_requests(array(array('limit', 1, true), array('form'), $short, array('request')));
	pg_assert_same(5, $run[3]['user'], 'strict limit');
	pg_assert_true($run[3]['left'] > 40000, 'a row about to end is kept with the strict limit');
}

function test_form_account_session_ends_with_its_row()
{
	if (_form_account_skip_without_sqlite()) {
		return;
	}

	$run = _form_account_requests(array(array('form'), array('end_row'), array('request')));
	pg_assert_same(array(0, 0, 0), array($run[2]['user'], $run[2]['rows'], $run[2]['cookies']), 'signed out from a session list');

	$run = _form_account_requests(array(array('limit', 1), array('form'), array('other_device'), array('request')));
	pg_assert_same(array(0, 1), array($run[3]['user'], $run[3]['rows']), 'over the device limit');
}

// A cookie left in the browser names another row and would end the session.
function test_form_account_sign_in_clears_an_earlier_cookie()
{
	if (_form_account_skip_without_sqlite()) {
		return;
	}

	$run = _form_account_requests(array(array('password'), array('session_gone'), array('form'), array('request')));
	pg_assert_same(array(1, 1), array($run[0]['cookies'], $run[1]['browser']), 'the earlier cookie');
	pg_assert_same(array(5, 0), array($run[2]['user'], $run[2]['browser']), 'cleared');
	pg_assert_same(array(5, 0), array($run[3]['user'], $run[3]['cookies']), 'the next request');
}

function test_form_account_session_from_before_the_table_is_bound_without_a_cookie()
{
	if (_form_account_skip_without_sqlite()) {
		return;
	}

	$run = _form_account_requests(array(array('table', false), array('form'), array('table', true), array('request'), array('request')));
	pg_assert_same(array(5, 0, 1, true), array($run[4]['user'], $run[3]['cookies'], $run[4]['rows'], $run[4]['bound']));
}

function test_form_account_password_sign_in_still_sends_its_cookie()
{
	if (_form_account_skip_without_sqlite()) {
		return;
	}

	foreach (array(false, true) as $remember) {
		$run = _form_account_requests(array(array('form'), array('request'), array('password', $remember), array('request')));
		pg_assert_same(array(5, 1, 1, true), array($run[3]['user'], $run[2]['cookies'], $run[3]['browser'], $run[3]['bound']), $remember ? 'remembered' : 'until the browser closes');
	}
}

// Who signs a session in without a cookie: only a form, and the first
// password chosen in a session it opened.
function test_form_account_only_a_forms_sign_in_goes_without_a_cookie()
{
	$calls = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php')) as $file) {
		if (preg_match_all('/^\s*(?:\$\w+ = )?pg_login_set_device_cookie\((.*)\);\s*$/m', (string) file_get_contents($file), $match)) {
			foreach ($match[1] as $arguments) {
				if (preg_match('/^(?:\(int\) )?[^,]+, [^,]+, (.+)$/', $arguments, $third)) {
					$calls[basename($file)] = $third[1];
				}
			}
		}
	}

	ksort($calls);
	pg_assert_same(array('auth.php' => '!pg_form_account_opened_session($_SESSION)', 'change_password.php' => '!$pg_opened_by_form', 'custom_form.php' => 'false'), $calls);
}

// The session lists of the person know the browser that asks without a cookie.
function test_form_account_own_session_is_known_by_its_binding()
{
	$_SESSION = array('software' => array('auth_selector' => str_repeat('a', 24)));
	pg_assert_same(str_repeat('a', 24), pg_account_current_selector(''));
	$_SESSION = array();

	$known = 'pg_account_current_selector(pg_sign_in_cookie_selector())';
	pg_assert_same(2, substr_count(_form_account_source('account_security.php'), $known), 'signing out one device, or all');
	pg_assert_contains($known, _form_account_source('includes/fn/mfa.php'), 'the second step keeps this browser');
	pg_assert_contains($known, _form_account_source('includes/push.php'), 'notifications end with the session');
}

// Outside kiosk mode the link goes in an e-mail of its own only when nothing
// the visitor saw or sees next brings it.
function test_form_account_link_gets_its_own_mail_when_nothing_else_brings_it()
{
	$entry = array('email_address' => 'n@example.com', 'user_id' => 7, 'kiosk' => false);

	pg_assert_true(pg_form_account_own_mail_due($entry, false), 'nothing carried it');
	pg_assert_false(pg_form_account_own_mail_due($entry, true), 'the copy or the next page carries it');
	pg_assert_false(pg_form_account_own_mail_due(array('own_mail' => true) + $entry, false), 'sent already');
	pg_assert_false(pg_form_account_own_mail_due(array('kiosk' => true) + $entry, false), 'a kiosk has its own');
	pg_assert_false(pg_form_account_own_mail_due(null, false), 'no account opened');
}

// A next page brings the link only when it draws this form's record with it.
function test_form_account_next_page_that_draws_no_link()
{
	$button = '{"props":{"_bindings":{"href":"__new_account_set_password_url"}}}';

	pg_assert_false(pg_form_account_page_draws_link(array('type' => 'standard', 'code' => '')), 'a plain page');
	pg_assert_true(pg_form_account_page_draws_link(array('type' => 'custom form confirmation', 'code' => '')), 'the confirmation page');
	pg_assert_true(pg_form_account_page_draws_link(array('type' => 'form item view', 'same_form' => true, 'code' => null)), 'the shipped layout');
	pg_assert_false(pg_form_account_page_draws_link(array('type' => 'form item view', 'same_form' => false, 'code' => null)), 'another form\'s records');
	pg_assert_false(pg_form_account_page_draws_link(array('type' => 'form item view', 'same_form' => true, 'code' => '<p>Thank you</p>')), 'a layout of the site\'s own without it');
	pg_assert_true(pg_form_account_page_draws_link(array('type' => 'form item view', 'same_form' => true, 'code' => '<?=h($auto_registration_password)?>')), 'an older layout\'s sentence');
	pg_assert_true(pg_form_account_page_draws_link(array('type' => 'standard', 'code' => $button)), 'a designed page with the button');
}

// A copy that goes later (a fee was owed) does not bring the link a second time.
function test_form_account_later_copy_leaves_the_mailed_link_out()
{
	$_SESSION = array('software' => array('custom_form_auto_registration' => array(921 => array('email_address' => 'n@example.com', 'user_id' => 7, 'kiosk' => false, 'own_mail' => true))));

	pg_cf_new_account_mailing(true);
	pg_assert_same('', pg_cf_new_account_link(921), 'the copy');
	pg_assert_true(pg_cf_new_account_link_mailed(921), 'which says where the link is');
	pg_cf_new_account_mailing(false);
	pg_assert_false(pg_cf_new_account_link_mailed(921), 'a page draws the link itself');
	pg_assert_contains('is in the e-mail we sent you.', pg_cf_new_account_plain_text('n@example.com', '', true, true));
	pg_assert_contains('Forgot password', pg_cf_new_account_plain_text('n@example.com', '', true), 'without such an e-mail');
	$_SESSION = array();
}

function test_form_account_private_folder_left_out_of_a_known_account()
{
	$row = array('rights' => 1, 'expiration_date' => '2027-01-10');

	pg_assert_true(pg_form_account_private_left_out(false, null, 0, '2026-12-25'), 'no access');
	pg_assert_false(pg_form_account_private_left_out(true, null, 30, '2026-12-25'), 'opened by a folder above');
	pg_assert_true(pg_form_account_private_left_out(true, $row, 30, '2026-12-25'), 'a later end');
	pg_assert_false(pg_form_account_private_left_out(true, $row, 5, '2026-12-25'), 'an earlier end');
	pg_assert_true(pg_form_account_private_left_out(true, $row, 0, '2026-12-25'), 'no end any more');
	pg_assert_false(pg_form_account_private_left_out(true, array('rights' => '1', 'expiration_date' => '0000-00-00'), 30, '2026-12-25'), 'open without an end');
	pg_assert_false(pg_form_account_private_left_out(true, array('rights' => '2', 'expiration_date' => '2027-01-10'), 0, '2026-12-25'), 'may edit the folder');
}

function _form_account_known(array $case)
{
	return json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/form_account_known_run.php') . ' ' . escapeshellarg(base64_encode((string) json_encode($case)))), true);
}

// "Sign in and send the form again" goes once an hour to one account, and
// only when the form gives something the account does not have.
function test_form_account_known_address_is_told_once_an_hour()
{
	$folder = array('private' => 1, 'private_folder_id' => 4, 'private_days' => 0, 'membership' => false);
	$run = _form_account_known(array('forms' => array($folder, $folder)));

	pg_assert_same(1, count($run['mails']), 'twice within the hour');
	pg_assert_same('k@example.com', $run['mails'][0]['to'], 'the typed address');
	pg_assert_contains('https://shop.example.com/sign-in?send_to=%2Fnewsletter', $run['mails'][0]['body']);

	pg_assert_same(2, count(_form_account_known(array('forms' => array($folder, $folder), 'pass' => 3600))['mails']), 'an hour later');
	pg_assert_same(1, count(_form_account_known(array('forms' => array($folder, $folder), 'pass' => 3599))['mails']), 'a second before, over the full hour');
	pg_assert_same(1, count(_form_account_known(array('forms' => array(array('private' => 0) + $folder, $folder)))['mails']), 'a form that gives nothing counts for nothing');
}

function test_form_account_known_address_is_told_only_what_was_left_out()
{
	$folder = array('private' => 1, 'private_folder_id' => 4, 'private_days' => 0, 'membership' => false);
	$member = array('private' => 0, 'membership' => true) + $folder;

	foreach (array(
		'no folder and no membership'      => array(0, array('private' => 0) + $folder, array()),
		'no folder chosen'                 => array(0, array('private_folder_id' => 0) + $folder, array()),
		'has the folder'                   => array(0, $folder, array('access' => true)),
		'a folder in the Recycle Bin'      => array(0, $folder, array('binned' => true)),
		'a disabled account'               => array(0, $folder, array('enabled' => false)),
		'a membership'                     => array(1, $member, array()),
		'a membership to a member'         => array(0, $member, array('member' => 'M1')),
		'a member, whom the form refuses'  => array(0, array('membership' => true) + $folder, array('member' => 'M1')),
	) as $what => $case) {
		pg_assert_same($case[0], count(_form_account_known(array('forms' => array($case[1])) + $case[2])['mails']), $what);
	}
}

// A paid form sent signed out with the address of an account: who is told, and
// that nothing is promised but what staff do.
function test_form_account_paid_form_waits_for_the_account()
{
	$fee = array('auto_registration' => 1, 'user_id' => 0, 'order_id' => 9, 'paid_at' => 100, 'private' => 1, 'private_folder_id' => 4, 'private_days' => 0,
		'membership' => 0, 'membership_days' => 0, 'quiz' => 0, 'quiz_pass_percentage' => 0, 'quiz_score' => null);

	foreach (array(
		'paid'                          => array('k@example.com', array(), array()),
		'not paid'                      => array('', array('paid_at' => 0), array()),
		'refunded'                      => array('', array('fee_ended' => 'refunded'), array()),
		'cancelled'                     => array('', array('fee_ended' => 'cancelled'), array()),
		'its payment taken back'        => array('', array('taken_back' => 1), array()),
		'no fee'                        => array('', array('order_id' => 0), array()),
		'sent by an account'            => array('', array('user_id' => 5), array()),
		'a form that opens no accounts' => array('', array('auto_registration' => 0), array()),
		'gives nothing'                 => array('', array('private' => 0), array()),
		'a quiz not passed'             => array('', array('quiz' => 1, 'quiz_pass_percentage' => 50, 'quiz_score' => 20), array()),
		'given by hand since'           => array('', array(), array('access' => true)),
		'no account has the address'    => array('', array(), array('account' => 0)),
		'the record deleted'            => array('', null, array()),
	) as $what => $case) {
		$run = _form_account_known(array('forms' => array(), 'fee' => ($case[1] === null) ? null : $case[1] + $fee) + $case[2]);
		pg_assert_same($case[0], $run['waits'], $what);
		pg_assert_same(($case[0] === '') ? 0 : 1, count($run['mails']), $what . ', the e-mail');
	}

	$mail = _form_account_known(array('forms' => array(), 'fee' => $fee))['mails'][0];
	pg_assert_same('k@example.com', $mail['to']);
	pg_assert_false(strpos($mail['body'], 'http'), 'no link while nothing is kept for the account');

	// What was kept at the send counts, not the form's settings of today.
	$kept = json_encode(array('folder' => 4, 'folder_days' => 0, 'for_account' => 1));
	$run = _form_account_known(array('forms' => array(), 'fee' => array('private' => 0, 'auto_registration' => 0) + $fee, 'kept' => $kept));
	pg_assert_same('k@example.com', $run['waits']);
	pg_assert_contains('https://shop.example.com/pinegrap/open_paid_form.php?f=8&s=', $run['mails'][0]['body'], 'the signed link');
	pg_assert_contains('by hand', $run['staff']);
	pg_assert_contains('link', $run['staff'], 'staff read that the e-mail has it');
	pg_assert_false(strpos($run['mails'][0]['body'], 'have not begun'), 'no days to count');

	$run = _form_account_known(array('forms' => array(), 'fee' => $fee, 'kept' => json_encode(array('folder' => 4, 'folder_days' => 60, 'for_account' => 1))));
	pg_assert_contains('have not begun', $run['mails'][0]['body'], 'the days count from the opening');

	pg_assert_same(0, count(_form_account_known(array('forms' => array(), 'fee' => $fee, 'kept' => $kept, 'folder' => ''))['mails']), 'the folder deleted since');

	$kept = json_encode(array('member_days' => 30, 'for_account' => 1));

	foreach (array('no member' => array(1, '', ''), 'a membership that ended' => array(1, 'M1', '2020-01-01'), 'a later end' => array(0, 'M1', '2999-01-01'), 'no end' => array(0, 'M1', '0000-00-00')) as $what => $case) {
		pg_assert_same($case[0], count(_form_account_known(array('forms' => array(), 'fee' => array('paid_at' => time()) + $fee, 'kept' => $kept, 'member' => $case[1], 'member_end' => $case[2]))['mails']), $what);
	}
}

// What staff gave by hand since the payment uses the link up, also once it
// has ended. Each part by itself; fewer days than were paid do not.
function test_form_account_given_by_hand_uses_the_link_up()
{
	pg_assert_true(pg_form_account_given_since('2026-03-02', 60, '2026-01-01'), 'the paid days, ended since or not');
	pg_assert_true(pg_form_account_given_since('2026-03-09', 60, '2026-01-01'), 'more');
	pg_assert_false(pg_form_account_given_since('2026-03-01', 60, '2026-01-01'), 'a day less');

	foreach (array('', '0000-00-00') as $end) {
		pg_assert_false(pg_form_account_given_since($end, 60, '2026-01-01'), 'no end date');
	}

	pg_assert_false(pg_form_account_given_since('2026-03-09', 0, '2026-01-01'), 'paid without an end');

	$paid_at = time() - 100 * 86400;
	$day = function ($days) use ($paid_at) { return pg_cf_private_expiry_date(date('Y-m-d', $paid_at), $days); };
	$fee = array('auto_registration' => 1, 'user_id' => 0, 'order_id' => 9, 'paid_at' => $paid_at, 'private' => 1, 'private_folder_id' => 4, 'private_days' => 60,
		'membership' => 0, 'membership_days' => 0, 'quiz' => 0, 'quiz_pass_percentage' => 0, 'quiz_score' => null);
	$folder = array('folder' => 4, 'folder_days' => 60, 'for_account' => 1);
	$member = array('member_days' => 30, 'for_account' => 1);

	foreach (array(
		'the folder, ended since'                  => array('given', $folder, array('folder_end' => $day(60))),
		'fewer days, ended since'                  => array('give', $folder, array('folder_end' => $day(59))),
		'access from before the payment, ended'    => array('give', $folder, array('folder_end' => $day(-5))),
		'the folder without an end'                => array('given', $folder, array('folder_end' => '0000-00-00', 'access' => true)),
		'the membership, ended since'              => array('given', $member, array('member' => 'M1', 'member_end' => $day(30))),
		'the number taken away again'              => array('give', $member, array('member' => '', 'member_end' => $day(30))),
		'the folder by hand, the membership waits' => array('give', $folder + $member, array('folder_end' => $day(60))),
		'the membership by hand, the folder waits' => array('give', $folder + $member, array('member' => 'M1', 'member_end' => $day(30))),
		'both by hand'                             => array('given', $folder + $member, array('member' => 'M1', 'member_end' => $day(30), 'folder_end' => $day(60))),
	) as $what => $case) {
		$run = _form_account_known(array('forms' => array(), 'fee' => $fee, 'kept' => json_encode($case[1])) + $case[2]);
		pg_assert_same($case[0], $run['signed'], $what);
		pg_assert_same(($case[0] === 'give') ? 'k@example.com' : '', $run['waits'], $what);
		pg_assert_contains(($case[0] === 'give') ? $day(0) : 'gives nothing more', $run['staff'], $what . ', what staff read');

		if (strpos($what, ' by hand, the ')) {
			pg_assert_same(strpos($what, 'the folder') !== 0, isset($run['gives']['folder']), $what . ': only the other part is given');
			pg_assert_same(strpos($what, 'the folder') === 0, isset($run['gives']['member_days']), $what);
		}
	}

	$run = _form_account_known(array('forms' => array(), 'fee' => $fee, 'kept' => json_encode($folder), 'enabled' => false));
	pg_assert_same('', $run['staff'], 'a disabled account that has nothing is not said to have it');
}

// Staff read what the payment or the link had to leave out, and why.
function test_form_account_staff_read_what_was_not_given()
{
	$fee = array('auto_registration' => 1, 'user_id' => 5, 'order_id' => 9, 'paid_at' => time(), 'private' => 0, 'private_folder_id' => 0, 'private_days' => 0,
		'membership' => 0, 'membership_days' => 0, 'quiz' => 0, 'quiz_pass_percentage' => 0, 'quiz_score' => null);
	$staff = function (array $kept, array $case = array(), array $change = array()) use ($fee) {
		return _form_account_known(array('forms' => array(), 'fee' => $change + $fee, 'kept' => json_encode($kept + array('at' => 5))) + $case)['staff'];
	};

	pg_assert_contains('the offer SPRING of this form was switched off or over', $staff(array('offer_off' => 3)));
	pg_assert_contains('deleted note or conversation', $staff(array('folder_left' => 4)));
	pg_assert_false(strpos($staff(array('folder_left' => 4)), 'Give it by hand'), 'nobody can');
	pg_assert_same('', $staff(array('offer_off' => 3), array('offer' => '')), 'an offer deleted since has no name to tell');
	pg_assert_same('', $staff(array('offer_off' => 3, 'folder_left' => 4), array(), array('fee_ended' => 'refunded')), 'the payment went back');

	$folder = array('folder' => 4, 'folder_days' => 0, 'for_account' => 1);
	$signed_out = array('user_id' => 0);
	pg_assert_contains('deleted note or conversation', $staff($folder, array('left' => true), $signed_out), 'told while it still waits for the account');
	pg_assert_false(strpos($staff($folder, array(), $signed_out), 'deleted note'), 'an ordinary folder');

	$both = $staff($folder + array('offer_off' => 3), array(), $signed_out);
	pg_assert_contains('waits for the sender', $both);
	pg_assert_contains('SPRING', $both, 'both in one text');
}

function test_form_account_staff_line_goes_inside_the_page()
{
	pg_assert_same("Name: A\n\nWaits <b>", pg_form_account_staff_line_in("Name: A\n", 'plain_text', 'Waits <b>'));
	pg_assert_same('<body>A<p>Waits &lt;b&gt;</p></body>', pg_form_account_staff_line_in('<body>A</body>', 'html', 'Waits <b>'));
	pg_assert_same('A', pg_form_account_staff_line_in('A', 'html', ''), 'nothing waits');
}

// Both e-mails leave after the answer, so its time tells nobody which it was.
function test_form_account_mails_leave_after_the_answer()
{
	$form = _form_account_source('custom_form.php');
	$known = strpos($form, 'pg_form_account_tell_known(');
	$new = strpos($form, 'pg_form_account_tell_new(');

	pg_assert_true(($known !== false) && ($new !== false), 'custom_form.php sends both');
	pg_assert_true($new < strpos($form, 'pg_form_payment_start('), 'before a payment page ends the request');
	pg_assert_true($known < strpos($form, 'pg_form_payment_start('));

	$source = _form_account_source('includes/fn/form_account_mails.php');

	foreach (array('pg_form_account_tell_known', 'pg_form_account_tell_new', 'pg_form_account_tell_paid') as $name) {
		preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match);
		pg_assert_contains('pg_form_account_after_answer(', $match[0] ?? '', $name);
	}
}

// layouts.php is no module functions.php loads by itself: without this the
// form of a new visitor with a next page ended in an error.
function test_form_account_page_facts_loads_the_layouts()
{
    $source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/form_account_mails.php');
    $facts = substr($source, strpos($source, 'function pg_form_account_page_facts('));

    pg_assert_true(strpos($facts, '/includes/fn/layouts.php') < strpos($facts, 'pg_layout_drawn_pages('), 'loaded before it is called');
}

// functions.php does not load them (tests/request_memory_limit_test.php).
function test_form_account_mails_are_loaded_where_a_form_is_sent()
{
	foreach (array('custom_form.php', 'edit_submitted_form.php', 'includes/fn/form_mails.php', 'includes/fn/form_payments.php') as $file) {
		$source = _form_account_source($file);
		$load = strpos($source, "/includes/fn/form_account_mails.php');");

		pg_assert_true(($load !== false) && (preg_match('/pg_form_account_(tell|staff)_\w+\(/', $source, $call, PREG_OFFSET_CAPTURE) === 1) && ($load < $call[0][1]), $file . ' loads them before it calls one');
	}
}
