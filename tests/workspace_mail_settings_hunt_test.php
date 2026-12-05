<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the Workspace mailboxes card and blocked senders
 * (includes/workspace/mail_settings.php, mail_blocks.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_blocks.php');

function workspace_mail_settings_hunt_box($overrides = array())
{
	return array_merge(array('name' => 'Support', 'address' => 'support@example.com', 'channel_id' => '4', 'enabled' => '1'), $overrides);
}

// A Gmail box that signed in with a connected account and is switched to
// "An app password": the account's select is hidden but still posts its
// choice, which used to win, so the typed password was dropped.
function test_workspace_mail_settings_gmail_app_password_drops_the_hidden_account()
{
	$checked = ws_mail_box_input(workspace_mail_settings_hunt_box(array(
		'provider' => 'gmail', 'google_way' => 'password', 'connection_id' => '12', 'user' => 'support@example.com', 'password' => 'abcd efgh',
	)));

	pg_assert_true($checked['ok'], 'saved');
	pg_assert_same(0, $checked['values']['connection_id'], 'the hidden account is not kept');
	pg_assert_same('support@example.com', $checked['values']['user'], 'the typed user');

	$account = ws_mail_box_input(workspace_mail_settings_hunt_box(array('provider' => 'gmail', 'google_way' => 'connection', 'connection_id' => '12')));

	pg_assert_same(12, $account['values']['connection_id'], 'the account way keeps its account');

	$unsaid = ws_mail_box_input(workspace_mail_settings_hunt_box(array('provider' => 'gmail', 'connection_id' => '12')));

	pg_assert_same(12, $unsaid['values']['connection_id'], 'no way posted: the account stays');
}

// A Microsoft box, or a Gmail box on its account way, saved without an
// account: the refusal was marked on the hidden user name field.
function test_workspace_mail_settings_account_way_without_account_marks_the_account()
{
	foreach (array(array('provider' => 'microsoft'), array('provider' => 'gmail', 'google_way' => 'connection')) as $posted) {
		$checked = ws_mail_box_input(workspace_mail_settings_hunt_box($posted));

		pg_assert_false($checked['ok'], $posted['provider'] . ': refused');
		pg_assert_same('connection_id', $checked['field'], $posted['provider'] . ': the account field is marked');
	}

	$password = ws_mail_box_input(workspace_mail_settings_hunt_box(array('provider' => 'gmail', 'google_way' => 'password')));

	pg_assert_same('user', $password['field'], 'the password way still asks for the user name');
}

// A box read through a connected account keeps no password, so a sending
// server of its own (filled by the service, smtp.gmail.com, under the form's
// default Send through) could never be signed into: every answer failed
// after a save that said nothing.
function test_workspace_mail_settings_connected_box_answers_through_its_account()
{
	$posted = workspace_mail_settings_hunt_box(array('provider' => 'gmail', 'google_way' => 'connection', 'connection_id' => '12', 'reply_via' => 'box'));
	$checked = ws_mail_box_input($posted);

	pg_assert_true($checked['ok'], 'saved');
	pg_assert_same('connection', $checked['values']['reply_via'], 'answers leave through the account');
	pg_assert_same('', $checked['values']['smtp_host'], 'no sending server is filled in');

	$typed = ws_mail_box_input(array_merge($posted, array('smtp_host' => 'smtp.example.com')));

	pg_assert_false($typed['ok'], 'a typed sending server is refused');
	pg_assert_same('reply_via', $typed['field'], 'Send through is marked');

	pg_assert_same('site', ws_mail_box_input(array_merge($posted, array('reply_via' => 'site')))['values']['reply_via'], 'through the site stays');
	pg_assert_same('connection', ws_mail_box_input(workspace_mail_settings_hunt_box(array('provider' => 'microsoft', 'connection_id' => '12', 'reply_via' => 'box')))['values']['reply_via'], 'Microsoft too');

	$password = ws_mail_box_input(workspace_mail_settings_hunt_box(array('provider' => 'gmail', 'google_way' => 'password', 'connection_id' => '12', 'user' => 'a@example.com', 'password' => 'x', 'reply_via' => 'box')));

	pg_assert_same('box', $password['values']['reply_via'], 'a password box sends through its own server');
	pg_assert_same('smtp.gmail.com', $password['values']['smtp_host'], 'filled by the service');
}
