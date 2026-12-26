<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose right a scheduled SMS campaign is sent with
 * (includes/fn/email_campaign_right.php): the person who scheduled it, as an
 * e-mail campaign is.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');

// User 5 (role 3, campaign right, contact group 1) made and scheduled the SMS
// campaign 9 to group 1; 2 is a manager, 6 a role 3 user with the campaign
// right alone. The e-mail campaign 9 is ready beside it.
function _sms_right_run(array $steps)
{
	if (!extension_loaded('pdo_sqlite') || !function_exists('shell_exec')) {
		return null;
	}

	$setup = array(
		"INSERT INTO user (user_id, user_role, user_manage_emails) VALUES (2, 2, 'no'), (5, 3, 'yes'), (6, 3, 'yes')",
		"INSERT INTO contact_groups VALUES (1, 'static', '', 0), (4, 'static', '', 0)",
		'INSERT INTO users_contact_groups_xref VALUES (5, 1)',
		'INSERT INTO sms_campaigns (id, created_by, updated_by) VALUES (9, 5, 5)',
		"INSERT INTO contact_groups_sms_campaigns_xref VALUES (1, 9, 'included')",
		'INSERT INTO email_campaigns (id, created_user_id, last_modified_user_id) VALUES (9, 2, 2)',
		'INSERT INTO email_recipients (email_campaign_id, complete) VALUES (9, 0)',
	);
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/email_campaign_right_run.php') . ' ' . escapeshellarg((string) json_encode(array_merge($setup, $steps))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	if (!is_array($seen)) {
		pg_assert_same('an answer', $output, 'the stand-in runs');
		return array('answers' => array(), 'status' => array(9 => ''), 'sms' => array(9 => ''), 'kept' => array(), 'told' => array());
	}

	return $seen;
}

function _sms_right_assert($steps, $reason, $why, $scheduler = 5)
{
	$seen = _sms_right_run(array_merge($steps, array('run_sms')));

	if ($seen === null) {
		return;
	}

	pg_assert_same(array(true), $seen['answers'], $why . ': the right was read');
	pg_assert_same(($reason === '') ? 'ready' : 'paused', $seen['sms'][9], $why);
	pg_assert_same(($reason === '') ? array() : array('sms_campaign_held_9' => $reason), $seen['kept'], $why . ': the reason kept');
	pg_assert_same(($reason === '') ? array() : array('sms:9:' . $reason . ':' . $scheduler . ':0/2'), $seen['told'], $why . ': who is told');
	pg_assert_same('ready', $seen['status'][9], $why . ': the e-mail campaign of the same number is not touched');
}

function test_sms_campaign_right_still_there_is_sent()
{
	_sms_right_assert(array(), '', 'the right is still there');
	_sms_right_assert(array('UPDATE sms_campaigns SET updated_by = 0'), '', 'nobody saved it since: its maker');
	_sms_right_assert(array('DELETE FROM contact_groups'), '', 'a deleted group asks nothing');
	_sms_right_assert(array('UPDATE sms_campaigns SET created_by = 0, updated_by = 0'), '', 'no person scheduled it');
	_sms_right_assert(array('DELETE FROM user', 'UPDATE sms_campaigns SET start_at = 2001'), '', 'one still ahead is asked when it is due');
	_sms_right_assert(array('DELETE FROM user WHERE user_id = 5', 'UPDATE sms_campaigns SET updated_by = 2'), '', 'a manager scheduled it again');
}

function test_sms_campaign_right_gone_is_held()
{
	_sms_right_assert(array("UPDATE user SET user_manage_emails = 'no' WHERE user_id = 5"), 'no_right', 'the campaign right');
	_sms_right_assert(array('DELETE FROM users_contact_groups_xref'), 'no_right', 'the contact group');
	_sms_right_assert(array("INSERT INTO contact_groups_sms_campaigns_xref VALUES (4, 9, 'excluded')"), 'no_right', 'an excluded contact group');
	_sms_right_assert(array('UPDATE user SET user_disabled_at = 1 WHERE user_id = 5'), 'disabled', 'a disabled account');
	_sms_right_assert(array('DELETE FROM user WHERE user_id = 5'), 'deleted', 'a deleted account');
	_sms_right_assert(array('INSERT INTO users_contact_groups_xref VALUES (6, 1)', 'UPDATE sms_campaigns SET updated_by = 6'), 'no_right', 'a role 3 user has their own campaigns only', 6);
}

function test_sms_campaign_right_held_once_until_a_person_answers()
{
	$seen = _sms_right_run(array(
		'UPDATE user SET user_disabled_at = 1 WHERE user_id = 5', 'run_sms', 'run_sms',
		'UPDATE user SET user_disabled_at = 0 WHERE user_id = 5', 'run_sms',
	));

	if ($seen === null) {
		return;
	}

	pg_assert_same('paused', $seen['sms'][9], 'the right came back: it still waits');
	pg_assert_same(1, count($seen['told']), 'told once');

	$seen = _sms_right_run(array('DELETE FROM user WHERE user_id = 5', 'run_sms', "UPDATE sms_campaigns SET status = 'ready', updated_by = 2", 'run_sms'));
	pg_assert_same('ready', $seen['sms'][9], 'a person with the right released it');
	pg_assert_same(array(), $seen['kept'], 'the reason goes');
}

// The two channels number their campaigns apart: neither prunes the other's.
function test_sms_campaign_right_reason_is_apart_from_email()
{
	$seen = _sms_right_run(array(
		'DELETE FROM user WHERE user_id = 5', 'run_sms', 'run',
		"INSERT INTO config_text VALUES ('campaign_held_12', 'deleted')",
		"INSERT INTO email_campaigns (id, status) VALUES (12, 'paused')", 'run_sms', 'run',
	));

	if ($seen !== null) {
		pg_assert_same(array('campaign_held_12' => 'deleted', 'sms_campaign_held_9' => 'deleted'), $seen['kept']);
	}

	pg_assert_same('campaign_held_9', pg_campaign_held_name('email', 9));
	pg_assert_same('sms_campaign_held_9', pg_campaign_held_name('sms', 9));
}

function test_sms_campaign_right_unread_sends_nothing()
{
	foreach (array('FROM user WHERE', 'FROM contact_groups_sms', "SET status = 'paused'", 'FROM sms_campaigns') as $part) {
		$seen = _sms_right_run(array(
			($part === "SET status = 'paused'") ? 'DELETE FROM user WHERE user_id = 5' : 'SELECT 1',
			'fail:' . $part, 'run_sms',
		));

		if ($seen !== null) {
			pg_assert_same(array(false), $seen['answers'], 'the run is told to stop: ' . $part);
			pg_assert_same('ready', $seen['sms'][9], 'and the campaign is not held for it');
		}
	}

	$run = pg_test_function_source('pg_sms_campaigns_run_due');
	$asked = strpos($run, 'if (!pg_sms_campaigns_hold_without_right($now');
	pg_assert_true(($asked !== false) && ($asked < strpos($run, 'pg_sms_campaigns_hold_late($now')) && ($asked < strpos($run, "SET status = 'queued'")), 'asked before the late check and the claim');
}

function test_sms_campaign_right_words()
{
	$held = array('reason' => 'no_right', 'sent' => 0, 'waiting' => 3);
	$card = pg_campaign_held_card('edit_sms_campaign.php', 7, $held, false, 'sms');

	pg_assert_contains(h(pg_email_campaign_held_text('no_right')), $card, 'the screen says why');
	pg_assert_false(strpos($card, 'value="send"'), 'no Send now without the right');
	pg_assert_contains(h(pg_email_campaign_sender_refused_text('sms')), $card, 'and who has to send it');
	pg_assert_true(pg_email_campaign_sender_refused_text('sms') !== pg_email_campaign_sender_refused_text(), 'an SMS campaign has no page');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_sms_campaign.php');
	$asked = strpos($screen, "pg_sms_campaign_sender_refusal(\$user['id']");
	pg_assert_true(($asked !== false) && ($asked < strpos($screen, 'pg_sms_campaign_held_answer(')), 'a posted Send now is asked first');
}

// Said at the save, not first at the send time.
function test_campaign_right_missing_is_said_at_the_save()
{
	foreach (array('', null) as $refusal) {
		pg_assert_same('', pg_campaign_save_refused_text($refusal, 'ready'), 'nothing to say');
	}

	pg_assert_same('', pg_campaign_save_refused_text('no_right', 'paused'), 'one that is not scheduled');
	pg_assert_contains(pg_email_campaign_sender_refused_text('sms'), pg_campaign_save_refused_text('no_right', 'ready', 'sms'));
	pg_assert_true(pg_campaign_save_refused_text('no_right', 'ready') !== pg_campaign_save_refused_text('no_right', 'ready', 'email', false), 'a site that sends from the window puts nothing on hold');

	foreach (array('edit_sms_campaign.php', 'edit_email_campaign.php') as $file) {
		pg_assert_contains('pg_campaign_save_refused_text(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

// A saved group the person at the screen is not offered stays with the
// campaign: an excluded one left out by a save would add its numbers.
function test_sms_campaign_save_keeps_the_groups_not_offered()
{
	$post = array('name' => 'Spring', 'body' => 'Text', 'send' => 'now', 'contact_group_3' => 'included', 'contact_group_8' => 'included');
	$kept = array(array('contact_group_id' => '8', 'type' => 'excluded'), array('contact_group_id' => '3', 'type' => 'excluded'));
	$values = pg_sms_campaign_decide($post, array(3), 1000, null, null, $kept)['values'];

	pg_assert_same(array(3), $values['included'], 'a group on the screen is as posted');
	pg_assert_same(array(8), $values['excluded'], 'the other as it was saved, whatever was posted');

	unset($post['contact_group_3']);
	$decision = pg_sms_campaign_decide($post, array(3), 1000, null, null, array(array('contact_group_id' => '8', 'type' => 'included')));
	pg_assert_same(array(), $decision['errors'], 'a kept group is a recipient');
}
