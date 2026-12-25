<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose right a scheduled campaign is sent with
 * (includes/fn/email_campaign_right.php): the person who scheduled it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_hold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_right.php');

// User 5 (role 3, campaign right, contact group 1) made and scheduled the
// campaign 9 to group 1, one sent and two waiting; 2 is a manager, 6 a role 3
// user with the campaign right alone.
function _campaign_right_run(array $steps)
{
	if (!extension_loaded('pdo_sqlite') || !function_exists('shell_exec')) {
		return null;
	}

	$setup = array(
		"INSERT INTO user (user_id, user_role, user_manage_emails) VALUES (2, 2, 'no'), (5, 3, 'yes'), (6, 3, 'yes')",
		"INSERT INTO contact_groups VALUES (1, 'static', '', 0), (4, 'static', '', 0)",
		'INSERT INTO users_contact_groups_xref VALUES (5, 1)',
		'INSERT INTO page VALUES (7, 3), (8, 66)',
		'INSERT INTO email_campaigns (id, created_user_id, last_modified_user_id, page_id) VALUES (9, 5, 5, 7)',
		"INSERT INTO contact_groups_email_campaigns_xref VALUES (1, 9, 'included')",
		'INSERT INTO email_recipients (email_campaign_id, complete) VALUES (9, 1), (9, 0), (9, 0)',
	);
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/email_campaign_right_run.php') . ' ' . escapeshellarg((string) json_encode(array_merge($setup, $steps))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	if (!is_array($seen)) {
		pg_assert_same('an answer', $output, 'the stand-in runs');
		return array('answers' => array(), 'status' => array(9 => ''), 'kept' => array(), 'told' => array());
	}

	return $seen;
}

function _campaign_right_assert($steps, $reason, $why, $scheduler = 5)
{
	$seen = _campaign_right_run(array_merge($steps, array('run')));

	if ($seen === null) {
		return;
	}

	pg_assert_same(array(true), $seen['answers'], $why . ': the right was read');
	pg_assert_same(($reason === '') ? 'ready' : 'paused', $seen['status'][9], $why);
	pg_assert_same(($reason === '') ? array() : array('campaign_held_9' => $reason), $seen['kept'], $why . ': the reason kept');
	pg_assert_same(($reason === '') ? array() : array('9:' . $reason . ':' . $scheduler . ':1/2'), $seen['told'], $why . ': who is told');
}

function test_campaign_right_still_there_is_sent()
{
	_campaign_right_assert(array(), '', 'the right is still there');
	_campaign_right_assert(array('UPDATE email_campaigns SET last_modified_user_id = 0'), '', 'nobody saved it since: its maker');
	_campaign_right_assert(array('DELETE FROM contact_groups', 'DELETE FROM page'), '', 'a deleted group or page asks nothing');
	_campaign_right_assert(array('UPDATE email_campaigns SET created_user_id = 0, last_modified_user_id = 0'), '', 'no person scheduled it');
	_campaign_right_assert(array('DELETE FROM user', "UPDATE email_campaigns SET type = 'automatic'"), '', 'an automatic one is not asked');
	_campaign_right_assert(array('DELETE FROM user', "UPDATE email_campaigns SET start_time = '2026-12-26 09:00:00'"), '', 'one still ahead is asked when it is due');
}

function test_campaign_right_taken_away_is_held()
{
	_campaign_right_assert(array("UPDATE user SET user_manage_emails = 'no' WHERE user_id = 5"), 'no_right', 'the campaign right');
	_campaign_right_assert(array('DELETE FROM users_contact_groups_xref'), 'no_right', 'the contact group');
	_campaign_right_assert(array("INSERT INTO contact_groups_email_campaigns_xref VALUES (4, 9, 'excluded')"), 'no_right', 'an excluded contact group');
	_campaign_right_assert(array('UPDATE email_campaigns SET page_id = 8'), 'no_right', 'the page');
	_campaign_right_assert(array('INSERT INTO email_campaigns (id, status, created_user_id) VALUES (3, \'complete\', 2)', "UPDATE email_campaigns SET action = 'campaign_received', action_item_id = 3 WHERE id = 9"), 'no_right', 'the campaign whose people get it');
	_campaign_right_assert(array('INSERT INTO email_campaigns (id, status, created_user_id, start_time) VALUES (3, \'ready\', 5, \'2026-12-26 09:00:00\')', "UPDATE email_campaigns SET action = 'campaign_received', action_item_id = 3 WHERE id = 9"), '', 'their own, sending again meanwhile');
}

function test_campaign_right_account_closed_is_held()
{
	_campaign_right_assert(array('UPDATE user SET user_disabled_at = 1 WHERE user_id = 5'), 'disabled', 'a disabled account');
	_campaign_right_assert(array('DELETE FROM user WHERE user_id = 5'), 'deleted', 'a deleted account');
}

function test_campaign_right_is_the_last_schedulers()
{
	_campaign_right_assert(array('DELETE FROM user WHERE user_id = 5', 'UPDATE email_campaigns SET last_modified_user_id = 2'), '', 'a manager scheduled it again');
	_campaign_right_assert(array('UPDATE user SET user_disabled_at = 1 WHERE user_id = 2', 'UPDATE email_campaigns SET last_modified_user_id = 2'), 'disabled', 'the maker still has the right, the scheduler does not', 2);
	_campaign_right_assert(array('INSERT INTO users_contact_groups_xref VALUES (6, 1)', 'UPDATE email_campaigns SET last_modified_user_id = 6'), 'no_right', 'a role 3 user has their own campaigns only', 6);
}

function test_campaign_right_held_once_until_a_person_answers()
{
	$seen = _campaign_right_run(array(
		'UPDATE user SET user_disabled_at = 1 WHERE user_id = 5', 'run', 'run',
		'UPDATE user SET user_disabled_at = 0 WHERE user_id = 5', 'run',
	));

	if ($seen === null) {
		return;
	}

	pg_assert_same('paused', $seen['status'][9], 'the right came back: it still waits');
	pg_assert_same(array('campaign_held_9' => 'disabled'), $seen['kept'], 'and says why');
	pg_assert_same(1, count($seen['told']), 'told once');

	$seen = _campaign_right_run(array(
		'DELETE FROM user WHERE user_id = 5', 'run',
		"UPDATE email_campaigns SET status = 'ready', last_modified_user_id = 2", 'run',
	));
	pg_assert_same('ready', $seen['status'][9], 'a person with the right released it');
	pg_assert_same(array(), $seen['kept'], 'the reason goes');
}

function test_campaign_right_unread_sends_nothing()
{
	foreach (array('FROM user WHERE', 'FROM contact_groups_email', 'FROM page', "SET status = 'paused'") as $part) {
		$seen = _campaign_right_run(array(
			($part === "SET status = 'paused'") ? 'DELETE FROM user WHERE user_id = 5' : 'SELECT 1',
			'fail:' . $part, 'run',
		));

		if ($seen !== null) {
			pg_assert_same(array(false), $seen['answers'], 'the run is told to stop: ' . $part);
			pg_assert_same('ready', $seen['status'][9], 'and the campaign is not held for it');
		}
	}
}

function test_campaign_right_is_asked_at_both_sends()
{
	$job = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	$asked = strpos($job, 'if (!pg_email_campaigns_hold_without_right(');

	pg_assert_true(($asked !== false) && ($asked < strpos($job, 'pg_email_campaigns_pick_due(')) && ($asked < strpos($job, 'pg_email_retry_ready()')), 'the job asks before a pick and before either sending flow');

	$window = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/send_email_campaign.php');
	$asked = strpos($window, "pg_email_campaign_sender_refusal(\$user['id']");

	pg_assert_true(($asked !== false) && ($asked < strpos($window, 'pg_email_campaign_pick_at_send(')), 'Send Campaign asks who presses it');
}

function test_campaign_right_words()
{
	$bell = pg_campaign_held_bell_display(array('title' => 'Spring', 'order_total' => 'email:0:1:2:disabled', 'reference_id' => '7'));

	pg_assert_contains(pg_email_campaign_held_text('disabled'), $bell['description'], 'the bell says why');
	pg_assert_same('edit_email_campaign.php?id=7', $bell['url']);
	pg_assert_contains(h(pg_email_campaign_held_text('deleted')), pg_email_campaign_held_cell('deleted'), 'the list says why');

	$held = array('reason' => 'no_right', 'sent' => 0, 'waiting' => 3);
	$card = pg_campaign_held_card('edit_email_campaign.php', 7, $held);
	pg_assert_contains(h(pg_email_campaign_held_text('no_right')), $card, 'Edit Campaign says why');
	pg_assert_contains('value="send"', $card, 'and offers Send now');
	$card = pg_campaign_held_card('edit_email_campaign.php', 7, $held, false);
	pg_assert_false(strpos($card, 'value="send"'), 'not to somebody without the right');
	pg_assert_contains('value="cancel"', $card, 'who may still cancel it');
}
