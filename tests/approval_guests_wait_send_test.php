<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an approval request an application makes to people outside the
 * team (includes/workspace/approval_guests.php): its e-mails wait until a
 * person of the staff presses Send on the card. Where one person's e-mail
 * stands, what the card shows of it and the seal that ties Send to it, who
 * can never send, what the external API says of it, and that no other door
 * names a person outside the team.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
require_once(__DIR__ . '/helpers/php_run.php');

function approval_guests_wait_send_row($over = array())
{
	return array_merge(array(
		'id' => '5', 'approval_id' => '9', 'name' => 'Ayşe', 'email' => 'ayse@example.com', 'token_hint' => '',
		'expires_at' => '0', 'sent_at' => '0', 'sent_by' => '0', 'decision' => 'pending', 'note' => '',
		'decided_at' => '0', 'decided_ip' => '', 'decided_agent' => '', 'decided_hint' => '',
	), $over);
}

function approval_guests_wait_send_letter($over = array())
{
	return array_merge(array('asker' => 'Can', 'site' => 'Shop', 'title' => 'Approve the offer', 'details' => 'Two chairs', 'reply_to' => 'can@example.com'), $over);
}

function test_approval_guests_wait_send_where_an_email_stands()
{
	$sent = array('sent_at' => '1700000000', 'expires_at' => '1800000000');

	pg_assert_same('waiting', ws_approval_guest_mail_state(approval_guests_wait_send_row(), false));
	pg_assert_same('not_sent', ws_approval_guest_mail_state(approval_guests_wait_send_row(), true), 'the request ended before Send');
	pg_assert_same('not_sent', ws_approval_guest_mail_state(approval_guests_wait_send_row(array('email' => hash('sha256', 'x'), 'name' => '')), false), 'an erased person is written to by nobody');
	pg_assert_same('sent', ws_approval_guest_mail_state(approval_guests_wait_send_row($sent), false));
	pg_assert_same('sent', ws_approval_guest_mail_state(approval_guests_wait_send_row($sent), true));
	pg_assert_same('failed', ws_approval_guest_mail_state(approval_guests_wait_send_row(array('sent_at' => '1700000000')), false), 'Send could not hand it over');
	pg_assert_same('sent', ws_approval_guest_mail_state(approval_guests_wait_send_row(array('decision' => 'approved')), true), 'who answered was written to');
}

function test_approval_guests_wait_send_the_waiting_rows_alone()
{
	$rows = array(
		approval_guests_wait_send_row(array('id' => '1')),
		approval_guests_wait_send_row(array('id' => '2', 'sent_at' => '1700000000', 'expires_at' => '1800000000')),
		approval_guests_wait_send_row(array('id' => '3')),
	);

	pg_assert_same(array('1', '3'), array_column(ws_approval_guests_waiting($rows, false), 'id'));
	pg_assert_same(array(), ws_approval_guests_waiting($rows, true));
}

// Nobody holds a waiting row's link, and it would open nothing.
function test_approval_guests_wait_send_a_waiting_link_opens_nothing()
{
	pg_assert_same('expired', ws_approval_guest_state(approval_guests_wait_send_row(), array('closed_at' => '0', 'closes_at' => '0'), 1700000000));
}

// The card's e-mail is the one that goes: only the link and, without a near
// deadline, the day stand as words.
function test_approval_guests_wait_send_card_shows_the_email_as_it_goes()
{
	$guest = approval_guests_wait_send_row();
	$letter = approval_guests_wait_send_letter();
	$soon = time() + 3 * 86400;
	$url = 'https://example.com/workspace_approval.php?t=abc';
	$going = ws_approval_guest_mail_words($guest, 'Can', 'Shop', 'Approve the offer', 'Two chairs', $url, $soon);
	$shown = ws_approval_guest_preview_words(array('closes_at' => $soon), $guest, $letter);

	pg_assert_same($going['subject'], $shown['subject']);
	pg_assert_same($going['body'], str_replace("[the person's own link]", $url, $shown['body']));

	$open = ws_approval_guest_preview_words(array('closes_at' => 0), $guest, $letter);

	pg_assert_contains('Two chairs', $open['body']);
	pg_assert_contains('days after it is sent]', $open['body']);
	pg_assert_false(strpos($shown['body'] . $open['body'], '://'), 'no working address');
}

// The seal holds everything that goes: any change makes it another.
function test_approval_guests_wait_send_seal_follows_what_goes()
{
	$approval = array('id' => 9, 'closes_at' => 0);
	$seal = function ($guests, $letter) use ($approval) {
		$words = array();

		foreach ($guests as $guest) {
			$words[] = ws_approval_guest_preview_words($approval, $guest, $letter);
		}

		return ws_approval_guests_seal($approval, $guests, $letter, $words);
	};
	$guests = array(approval_guests_wait_send_row(), approval_guests_wait_send_row(array('id' => '6', 'name' => 'Ece', 'email' => 'ece@example.com')));
	$kept = $seal($guests, approval_guests_wait_send_letter());

	pg_assert_same($kept, $seal($guests, approval_guests_wait_send_letter()));

	foreach (array('title', 'details', 'asker', 'site', 'reply_to') as $key) {
		pg_assert_true($kept !== $seal($guests, approval_guests_wait_send_letter(array($key => 'other@example.com'))), $key);
	}

	pg_assert_true($kept !== $seal(array($guests[0]), approval_guests_wait_send_letter()), 'fewer people');
	pg_assert_true($kept !== $seal(array(array_merge($guests[0], array('email' => 'eve@example.com')), $guests[1]), approval_guests_wait_send_letter()), 'another address');
}

// Send is a person's of the staff: a call of the external API is refused
// whoever it acts for, and so is a person who is not staff.
function test_approval_guests_wait_send_is_a_persons_of_the_staff()
{
	pg_assert_same(1, preg_match('/^function ws_approval_guests_send\(.*?^\}/ms', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php'), $code));

	foreach (array('app' => array('id' => 4), 'person' => null) as $case => $app) {
		$run = pg_test_php_run('
			function lang($text) { return is_array($text) ? $text["string"] : $text; }
			function api_current_app() { return ' . var_export($app, true) . '; }
			function ws_approval_can_ask_guests($viewer) { return (int) $viewer["role"] < 3; }
			function ws_channel($id) { echo "read;"; return array(); }
			function ws_can_post_channel($viewer, $channel) { return false; }
			' . $code[0] . '
			ob_start();

			foreach (array(0, 3) as $role) {
				$got = ws_approval_guests_send(array("id" => 1, "role" => $role), array("id" => 9, "channel_id" => 2, "message_id" => 3), "");
				echo $role, ":", $got["error"], ";";
			}

			echo json_encode(ob_get_clean());');

		if ($run === null) {
			return;
		}

		$refused = 'Only staff can ask people outside the team to approve.';
		pg_assert_same(($app ? '0:' . $refused : 'read;0:You cannot post in that channel.') . ';3:' . $refused . ';', $run, $case);
	}
}

// What the external API says: a guest's e-mail, and no link time before it.
function test_approval_guests_wait_send_api_says_that_they_wait()
{
	$waiting = ws_api_approval_guest_present(approval_guests_wait_send_row(), true);

	pg_assert_same('waiting', $waiting['mail']);
	pg_assert_same(null, $waiting['link_expires_at']);
	pg_assert_same('not_sent', ws_api_approval_guest_present(approval_guests_wait_send_row(), true, true)['mail']);

	$sent = ws_api_approval_guest_present(approval_guests_wait_send_row(array('sent_at' => '1700000000', 'expires_at' => '1800000000')), true);

	pg_assert_same('sent', $sent['mail']);
	pg_assert_same(api_time(1800000000), $sent['link_expires_at']);

	$schema = ws_api_approval_schema();

	pg_assert_same('integer', $schema['mails_waiting']);
	pg_assert_contains("'mail'", var_export($schema['guests'], true));
}

// Only the panel's forms (the channel's, a task's) and the API's create name a person outside the team:
// a flow's box, the /approval command, an assistant's content proposal and a
// scheduled ask have no way to.
function test_approval_guests_wait_send_no_other_door_names_a_guest()
{
	$doors = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php'), glob(PG_FUNCTIONS_DIR . '/includes/fn/*.php')) as $file) {
		$source = pg_test_read_source($file);

		if (!preg_match_all('/(?<!function )ws_approval_create(_[a-z]+)?(\((?:[^()]++|(?2))*\))/', $source, $calls)) {
			continue;
		}

		$doors[basename($file)] = (strpos(implode('', $calls[2]), "'guests'") !== false);
	}

	pg_assert_true(isset($doors['steps.php'], $doors['commands.php'], $doors['content_proposals.php'], $doors['scheduled_ask.php']), 'the doors are found: ' . implode(', ', array_keys($doors)));

	foreach (array_keys(array_filter($doors)) as $file) {
		pg_assert_true(in_array($file, array('actions.php', 'api_resources.php', 'approval_guests.php'), true), $file . ' names a guest');
	}
}
