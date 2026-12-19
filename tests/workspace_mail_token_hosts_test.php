<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a connected Google or Microsoft account's mail token goes only
 * to its provider's own IMAP and SMTP servers: the fixed host lists, the
 * box's save, what a stored box signs in with, and the "Connected account"
 * select filtered by the box's mail service.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function workspace_mail_token_hosts_test_account($id, $provider, $purposes = array('mail_read'))
{
	return array('id' => $id, 'provider' => $provider, 'user_id' => 0, 'label' => 'box@example.com', 'purposes' => $purposes, 'status' => 'active');
}

function test_workspace_mail_token_provider_hosts()
{
	pg_assert_same(array('imap.gmail.com', 'smtp.gmail.com'), pg_mail_account_hosts('google'));
	pg_assert_same(array('outlook.office365.com', 'smtp.office365.com', 'smtp-mail.outlook.com'), pg_mail_account_hosts('microsoft'));
	pg_assert_same(array(), pg_mail_account_hosts('dropbox'), 'no mail servers');
	pg_assert_same(array(), pg_mail_account_hosts(''), 'no provider');

	// The services' own IMAP servers are on their provider's list.
	$providers = ws_mail_providers();
	pg_assert_true(in_array($providers['gmail']['host'], pg_mail_account_hosts('google'), true), 'Gmail\'s server');
	pg_assert_true(in_array($providers['gmail']['smtp_host'], pg_mail_account_hosts('google'), true), 'Gmail\'s sending server');
	pg_assert_true(in_array($providers['microsoft']['host'], pg_mail_account_hosts('microsoft'), true), 'Microsoft\'s server');

	pg_assert_same('google', pg_mail_box_account_provider('gmail'));
	pg_assert_same('microsoft', pg_mail_box_account_provider('microsoft'));
	pg_assert_same('', pg_mail_box_account_provider('other'));
	pg_assert_same('', pg_mail_box_account_provider('yandex'));
	pg_assert_same('', pg_mail_box_account_provider(''));
}

function test_workspace_mail_token_hosts_match_exactly()
{
	pg_assert_same('', pg_mail_box_account_fit('gmail', 'google', 'imap.gmail.com'), 'Google passes');
	pg_assert_same('', pg_mail_box_account_fit('microsoft', 'microsoft', 'outlook.office365.com'), 'Microsoft passes');

	foreach (array('imap.gmail.com.evil.example', 'evil-imap.gmail.com', 'x.imap.gmail.com', 'IMAP.GMAIL.COM', 'imap.gmail.com.', ' imap.gmail.com', 'imap.gmail.com:993', 'mail.example.com', '') as $host) {
		pg_assert_same('host', pg_mail_box_account_fit('gmail', 'google', $host), 'refused: "' . $host . '"');
	}

	pg_assert_same('host', pg_mail_box_account_fit('microsoft', 'microsoft', 'imap.gmail.com'), 'another provider\'s server');
	pg_assert_same('host', pg_mail_box_account_fit('gmail', 'google', array('imap.gmail.com')), 'not a string');
}

function test_workspace_mail_token_other_box_takes_no_account()
{
	pg_assert_same('service', pg_mail_box_account_fit('other', 'google', 'mail.example.com'));
	pg_assert_same('service', pg_mail_box_account_fit('other', 'microsoft', 'outlook.office365.com'), 'even naming the provider\'s server');
	pg_assert_same('service', pg_mail_box_account_fit('', 'google', 'imap.gmail.com'), 'no service chosen');
	pg_assert_same('service', pg_mail_box_account_fit('yandex', 'google', 'imap.yandex.com'));
	pg_assert_same('provider', pg_mail_box_account_fit('gmail', 'microsoft', 'imap.gmail.com'));
	pg_assert_same('provider', pg_mail_box_account_fit('gmail', 'dropbox', 'imap.gmail.com'));

	$other = pg_mail_box_account_mismatch('other', workspace_mail_token_hosts_test_account(7, 'google'), 'mail.example.com');
	pg_assert_contains('only on its provider\'s own servers', $other, 'an Other box is refused');
	pg_assert_contains('Gmail or Microsoft 365', $other, 'and told what to choose');

	$foreign = pg_mail_box_account_mismatch('gmail', workspace_mail_token_hosts_test_account(7, 'google'), 'imap.gmail.com.evil.example');
	pg_assert_contains('imap.gmail.com', $foreign, 'a Google box on a foreign server names its own');
	pg_assert_contains('only on its provider\'s own servers', $foreign);

	pg_assert_same('', pg_mail_box_account_mismatch('gmail', workspace_mail_token_hosts_test_account(7, 'google'), 'imap.gmail.com'));
	pg_assert_same('', pg_mail_box_account_mismatch('microsoft', workspace_mail_token_hosts_test_account(7, 'microsoft'), 'outlook.office365.com'));
}

// The save refuses through pg_mail_box_account_mismatch() with the box's
// server; reading a stored box checks the same before any token is asked.
function test_workspace_mail_token_save_and_credentials_check()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');

	pg_assert_contains('pg_mail_box_account_mismatch($values[\'provider\'], $account, $values[\'host\'])', $source, 'the save checks the server');

	$start = strpos($source, 'function ws_mail_box_credentials(');
	$body = substr($source, $start, strpos($source, 'function ws_mail_box_login(') - $start);
	$fit = strpos($body, 'pg_mail_box_account_fit(');

	pg_assert_true($fit !== false, 'credentials check the server');
	pg_assert_true($fit < strpos($body, 'pg_connect_access_token('), 'before a token is asked for');
	pg_assert_contains('\'foreign_server\'', $body);

	pg_assert_true(ws_mail_error_text('foreign_server', '', '') !== ws_mail_error_text('odd', '', ''), 'its own words');
	pg_assert_same('sign_in', ws_mail_box_state(array('enabled' => 1, 'checked_at' => 1, 'last_error' => 'foreign_server|', 'settings' => '{"host":"x.example"}'))['key'], 'the box asks to be signed in again');

	// Every place that signs in to a box's server reads its credentials.
	foreach (array('mail_settings.php', 'mail_fetch.php', 'mail_reply.php') as $file) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		pg_assert_true(substr_count($code, 'pg_imap_login_xoauth2(') <= (($file === 'mail_settings.php') ? 1 : 0), $file . ' signs in with a token only in ws_mail_box_login()');
	}
}

function test_workspace_mail_token_picker_per_provider()
{
	$google = workspace_mail_token_hosts_test_account(4, 'google');
	$microsoft = workspace_mail_token_hosts_test_account(5, 'microsoft');

	pg_assert_true(ws_mail_box_account_fits_service($google, 'gmail'));
	pg_assert_false(ws_mail_box_account_fits_service($microsoft, 'gmail'));
	pg_assert_true(ws_mail_box_account_fits_service($microsoft, 'microsoft'));
	pg_assert_false(ws_mail_box_account_fits_service($google, 'other'), 'an Other box sees no account');
	pg_assert_false(ws_mail_box_account_fits_service($google, ''), 'nor a box with no service');

	pg_assert_same('<option value="4" data-ws-mail-account="google">box@example.com</option>', ws_mail_box_account_option($google, 0, 'gmail'), 'a Google box sees its Google account');
	pg_assert_same('<option value="5" data-ws-mail-account="microsoft" hidden disabled>box@example.com</option>', ws_mail_box_account_option($microsoft, 0, 'gmail'), 'and not a Microsoft one');
	pg_assert_same('<option value="4" data-ws-mail-account="google" hidden disabled>box@example.com</option>', ws_mail_box_account_option($google, 0, 'other'), 'an Other box none');

	// A box saved before keeps its account named, so the save says why.
	pg_assert_same('<option value="4" selected data-ws-mail-account="google">box@example.com</option>', ws_mail_box_account_option($google, 4, 'other'));

	// The card's script hides the same accounts when the service changes.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');
	pg_assert_contains('data-ws-mail-account', substr($source, strpos($source, 'function sync(form)')), 'the script filters the select');
	pg_assert_contains('{gmail: \\\'google\\\', microsoft: \\\'microsoft\\\'}', $source, 'with the same services');
}
