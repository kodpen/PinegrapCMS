<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the delete of a panel account says is left behind.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');

function test_user_left_behind_text_names_what_there_is()
{
	pg_assert_same('', pg_user_left_behind_text(array('flows' => 0, 'tasks' => 0)), 'nothing hangs on it');
	pg_assert_same('What is left behind: running flows that stop: 2; open tasks given to the account: 5.', pg_user_left_behind_text(array('tasks' => 5, 'flows' => 2, 'keys' => 0)));
}

function test_user_left_behind_sum()
{
	pg_assert_same(array('flows' => 3, 'keys' => 1), pg_user_left_behind_sum(array(array('flows' => 1, 'keys' => 1), array('flows' => 2, 'keys' => 0))));
	pg_assert_same(array(), pg_user_left_behind_sum(array()));
}

// Edit User asks before the delete, the user list tells after it.
function test_user_left_behind_is_said_on_both_screens()
{
	pg_assert_contains('permanently deleted. What is left &lt;b&gt;', pg_user_left_behind_button(pg_user_form_delete_button(true), 'What is left <b>'), 'in the question, escaped');
	pg_assert_same(pg_user_form_delete_button(true), pg_user_left_behind_button(pg_user_form_delete_button(true), ''), 'nothing left, nothing said');
	pg_assert_contains('pg_user_delete_question_button($output_delete_button', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php'));

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/delete_users.php');
	$count = strpos($list, 'pg_user_left_behind($user_id)');

	pg_assert_true(($count !== false) && ($count < strpos($list, 'pg_user_delete($user_id, (int) $user[')), 'counted before the account goes');
	pg_assert_contains('pg_user_left_behind_text(pg_user_left_behind_sum($left_behind))', $list);
}

function test_user_left_behind_names_bookings_ahead()
{
	pg_assert_same('What is left behind: bookings ahead that lose their staff member: 3; open tasks given to the account: 1.', pg_user_left_behind_text(array('tasks' => 1, 'bookings' => 3)));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
	pg_assert_contains("bookings.status IN ('requested', 'confirmed') AND bookings.end_at >", $source, 'only what is still to come');
}

// A customer visit on the plan goes on standing there with nobody going: the
// question named the open tasks of a sales rep and none of their visits.
function test_user_left_behind_names_customer_visits_ahead()
{
	pg_assert_same('What is left behind: customer visits ahead that lose this person: 2; open tasks given to the account: 1.', pg_user_left_behind_text(array('tasks' => 1, 'visits' => 2)));
	pg_assert_same(
		'Disable this account? Customer visits ahead with this person, which stay as they are: 2.',
		pg_user_disable_question(array('visits' => 2), array('subscriptions' => array(), 'credit' => '', 'points' => 0)),
		'a disabled person goes to none of them either'
	);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
	pg_assert_contains("e.kind = 'visit' AND e.ends_at >", $source, 'only what is still to come');
	pg_assert_contains("'visits'  => array('ws_event_people', 'user_id',", $source, 'counted where the plan is there');
}

// The person may be the only one who edits a listing: with the account gone
// nobody is left on it, and neither question said so.
function test_user_left_behind_names_records_of_a_form_editor()
{
	pg_assert_same('What is left behind: open tasks given to the account: 1; submitted forms that lose their Form Editor: 14.', pg_user_left_behind_text(array('tasks' => 1, 'records' => 14)));
	pg_assert_same(
		'Disable this account? Submitted forms with this person as Form Editor, which stay as they are: 14.',
		pg_user_disable_question(array('records' => 14), array('subscriptions' => array(), 'credit' => '', 'points' => 0))
	);

	$query = pg_user_left_behind_queries(7, false)['records'] ?? array('', '', '');
	pg_assert_same(array('forms', 'form_editor_user_id'), array($query[0], $query[1]));
	pg_assert_contains("forms.form_editor_user_id = '7'", $query[2]);
	pg_assert_contains("forms.form_editor_user_id = '-1'", pg_user_left_behind_queries(0, false)['records'][2] ?? '', 'no account: not every record without an editor');
}

// Deleting ends the credit and the points; a subscription goes on.
function test_user_still_has_names_what_a_customer_keeps()
{
	$has = array('subscriptions' => array('12.00 EUR', '9.00 USD'), 'credit' => '€25.00', 'points' => 1340);

	pg_assert_same('', pg_user_still_has_text(array('subscriptions' => array(), 'credit' => '', 'points' => 0), 'delete'), 'nothing, nothing said');
	pg_assert_same(
		'What the person still has: running subscriptions: 2 (12.00 EUR, 9.00 USD); store credit, which is voided: €25.00; reward points, which are lost: ' . pg_format_number(1340, 0) . '. The subscriptions go on being charged after the account is deleted: the customer can no longer cancel them in My Account, only the Subscriptions screen can.',
		pg_user_still_has_text($has, 'delete')
	);
	pg_assert_same(
		'What the person still has: store credit, which is kept: €25.00; reward points, which are kept: 5.',
		pg_user_still_has_text(array('subscriptions' => array(), 'credit' => '€25.00', 'points' => 5), 'disable'),
		'a disabled account keeps them'
	);
}

function test_user_still_has_counts_several_people()
{
	pg_assert_same('', pg_user_still_have_text(array('subscriptions' => 0, 'credit' => 0, 'points' => 0)));
	pg_assert_same(
		'Selected people who still have a running subscription: 2; store credit, which is voided: 1. The subscriptions go on being charged after the account is deleted: the customer can no longer cancel them in My Account, only the Subscriptions screen can.',
		pg_user_still_have_text(array('subscriptions' => 2, 'credit' => 1, 'points' => 0))
	);
}

// Only what really stops while the account is off is said to stop.
function test_user_disable_question()
{
	$none = array('subscriptions' => array(), 'credit' => '', 'points' => 0);

	pg_assert_same('', pg_user_disable_question(array('notes' => 1, 'tables' => 1, 'keys' => 0), $none), 'notes and tables stay: nothing to ask');
	pg_assert_same(
		'Disable this account? What stops while it is disabled: running flows: 1; scheduled messages and actions: 2; the person\'s applications (Site API): 4. They go on when it is enabled again. Open tasks given to this person, which stay as they are: 3.',
		pg_user_disable_question(array('flows' => 1, 'waiting' => 2, 'keys' => 4, 'tasks' => 3), $none)
	);
	pg_assert_same(
		'Disable this account? Bookings ahead with this person, which stay as they are: 3. What the person still has: reward points, which are kept: 7.',
		pg_user_disable_question(array('bookings' => 3), array('points' => 7) + $none)
	);
}

// The save that disabled the account: one text, '' when nothing is left.
function test_user_disabled_text()
{
	pg_assert_same('', pg_user_disabled_text(array('notes' => 1, 'tables' => 1, 'flows' => 0), array()), 'the plain notice');
	pg_assert_same(
		'What stops while it is disabled: running flows: 1; the person\'s applications (Site API): 4. They go on when it is enabled again.'
		. ' Bookings ahead with this person, which stay as they are: 1,200.'
		. ' "can@agency.test" is still a recipient of the site\'s e-mails in: Alert recipients, Order Receipt BCC (13). Change it where it should stop.',
		pg_user_disabled_text(
			array('flows' => 1, 'keys' => 4, 'bookings' => 1200),
			array('can@agency.test' => array('Alert recipients' => 0, 'Order Receipt BCC' => 13))
		),
		'what stops, the bookings and the recipients, each place counted'
	);
	pg_assert_same(
		'"can@agency.test" is still a recipient of the site\'s e-mails in: Alert recipients. Change it where it should stop.',
		pg_user_disabled_text(array(), array('can@agency.test' => array('Alert recipients' => 0)))
	);
}

function test_user_disabled_text_and_recipients_on_edit_user()
{
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php');

	$was = strpos($edit, '$was_disabled = pg_user_id_is_disabled($audit_user_id);');
	$save = strpos($edit, 'pg_user_update($audit_user_id');
	$told = strpos($edit, 'if (!$was_disabled && pg_user_id_is_disabled($audit_user_id))');

	pg_assert_true(($was !== false) && ($told !== false) && ($was < $save) && ($save < $told), 'only the save that disabled it tells, once it is stored');
	pg_assert_contains("lang('The user has been saved.') . ((\$disabled_text !== '') ? ' ' . h(\$disabled_text) : '') . ((\$disabled_link !== '') ? ' ' . \$disabled_link : '')", $edit, 'in the one notice, escaped');

	pg_assert_contains("pg_mail_recipients_left(array(\$row['user_email'] ?? ''))", $edit, 'the Delete question names the recipients');
	pg_assert_contains('pg_user_delete_question_button($output_delete_button, $left_text, $still_has,', $edit);
}

function test_user_questions_are_wired()
{
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php');
	pg_assert_contains('pg_user_disable_question($left_behind, $still_has, $held[\'hidden\'])', $edit);

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_users.php');
	$answer = strpos($list, 'pg_user_delete_selected_question($user, $selected ?: array())');
	pg_assert_true(($answer !== false) && (strpos($list, 'validate_area_access(') < $answer) && (strpos($list, 'validate_token_field();') < $answer), 'answered to who may open the list, with a token');
	pg_assert_true(strpos($list, 'pg_user_delete(') === false, 'the question deletes nothing');
}

// A switch in the question, off at the start; its text says what changes.
function test_user_delete_question_offers_to_cancel()
{
	$button = pg_user_form_delete_button(true);
	$has = array('subscriptions' => array('12.00 EUR', '9.00 USD'), 'credit' => '', 'points' => 0);
	$asked = pg_user_delete_question_button($button, 'Left "x".', $has);

	pg_assert_contains('data-confirm-check-name="cancel_subscriptions" data-confirm-check-label="Also cancel the running subscriptions (2)"', $asked);
	pg_assert_same(1, preg_match('/data-confirm-check-content="([^"]*)"/', $asked, $ticked));
	pg_assert_contains('Left &quot;x&quot;. What the person still has: running subscriptions: 2 (12.00 EUR, 9.00 USD). The subscriptions are cancelled before the account is deleted', $ticked[1]);
	pg_assert_same(1, preg_match('/data-confirm-content="([^"]*)"/', $asked, $plain));
	pg_assert_contains('no longer cancel them in My Account', $plain[1]);
	pg_assert_true(strpos(pg_user_delete_question_button($button, '', array('subscriptions' => array()) + $has), 'data-confirm-check') === false, 'no subscription, no switch');
}

function user_left_behind_test_io(array &$rows, array $locked = array())
{
	return array(
		'read' => function ($id) use (&$rows) { return $rows[$id] ?? null; },
		'lock' => function ($id) use ($locked) { return !in_array($id, $locked, true); },
		'unlock' => function ($id) { },
		'set_status' => function ($id, $to, $detail, $from) use (&$rows) {
			$rows[$id] = array('status' => $to, 'detail' => $detail) + $rows[$id];
			return true;
		},
		'card_shared' => function ($row) { return true; },
		'call' => function () { return array('success' => true); },
		'log' => function ($message) { },
	);
}

function test_user_cancel_subscriptions_before_the_account_goes()
{
	$staff = pg_subscription_operator_detail(array('id' => 7, 'username' => 'staff'));
	$row = function ($id, $status) { return array('id' => $id, 'status' => $status, 'driver' => 'x', 'next_charge_at' => 9999999999); };

	$rows = array(1 => $row(1, 'active'), 2 => $row(2, 'cancelled'), 3 => $row(3, 'past_due'));
	pg_assert_same(array('cancelled' => 2, 'reason' => '', 'notes' => array()), pg_user_cancel_subscriptions($staff, array(1, 2, 3, 4), user_left_behind_test_io($rows)), 'one cancelled meanwhile and one gone stop nothing');
	pg_assert_same('cancelled', $rows[3]['status']);
	pg_assert_same('operator: staff (#7)', $rows[3]['detail'], 'the cancel of the Subscriptions screen');

	$rows = array(1 => $row(1, 'active'), 2 => $row(2, 'active'), 3 => $row(3, 'active'));
	$kept = pg_user_cancel_subscriptions($staff, array(1, 2, 3), user_left_behind_test_io($rows, array(2)));
	pg_assert_same(1, $kept['cancelled']);
	pg_assert_same('active', $rows[3]['status'], 'the account stays, so the rest is left alone');
	pg_assert_same('ada was not deleted: a running subscription could not be cancelled. The subscription changed meanwhile. Look at it again and retry. Subscriptions cancelled: 1.', pg_user_cancel_refused_text('ada', $kept));
}

// The cancel stands when the payment service does not forget the card; the
// staff member reads it.
function test_user_cancel_subscriptions_tells_a_card_not_forgotten()
{
	$rows = array(1 => array('id' => 1, 'status' => 'active', 'driver' => 'x', 'next_charge_at' => 9999999999));
	$logged = array();
	$io = array(
		'card_shared' => function ($row) { return false; },
		'call' => function () { return array('success' => false); },
		'log' => function ($message) use (&$logged) { $logged[] = $message; },
	) + user_left_behind_test_io($rows);
	$answer = pg_user_cancel_subscriptions('operator: staff (#7)', array(1), $io);

	pg_assert_same(1, $answer['cancelled']);
	pg_assert_same('', $answer['reason'], 'no reason to keep the account');
	pg_assert_same(1, count($answer['notes']));
	pg_assert_same($answer['notes'], $logged, 'and it is in the Site Log as before');
}

// Only with the tick, before the delete, and the account stays on a refusal.
function test_user_delete_cancels_first_on_both_screens()
{
	foreach (array('/edit_user.php' => 'pg_user_delete($audit_user_id', '/delete_users.php' => 'pg_user_delete($user_id') as $file => $delete) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
		$tick = strpos($source, "(\$_POST['cancel_subscriptions'] ?? '') === '1'");
		$cancel = strpos($source, 'pg_user_cancel_subscriptions(pg_subscription_operator_detail($user), ');
		$kept = strpos($source, 'pg_user_cancel_refused_text(');

		pg_assert_true(($tick !== false) && ($tick < $cancel) && ($cancel < $kept) && ($kept < strpos($source, $delete)), $file);
	}
}

function test_subscriptions_screen_names_deleted_accounts()
{
	pg_assert_contains('(s.user_id > 0 AND u.user_id IS NULL) AS account_deleted', pg_subscription_operator_select_sql());

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	pg_assert_contains("!empty(\$row['account_deleted'])", $screen);
	pg_assert_contains('pg_subscription_operator_deleted_accounts()', $screen);
}

// Create Contact saves the form too and leads to the contact: what the save
// says, the switched-off account among it, goes to that screen.
function test_user_save_notices_go_with_create_contact()
{
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php');
	$branch = strpos($edit, "if ((\$_POST['submit_create_contact'] ?? '') == 'Create Contact')");
	$leaves = strpos($edit, "'/edit_contact.php?id=' . \$contact_id", $branch);

	pg_assert_true(($branch !== false) && ($leaves !== false));
	pg_assert_contains("\$say_saved(new liveform('edit_contact'));", substr($edit, $branch, $leaves - $branch), 'said before it leaves');
	pg_assert_true(strpos($edit, '$disabled_text = pg_user_disabled_text(') < $branch, 'read before the branch');
	pg_assert_same(1, substr_count($edit, '$say_saved($liveform_view_users);'), 'the ordinary Save says the same');
}

// Switched off through the API, the account's bookings ahead are told in
// warnings, before a rehearsal ends; a key that may not read bookings hears
// nothing, and the database is not asked.
function test_user_disabled_bookings_told_to_the_api()
{
	pg_assert_same('', pg_user_disabled_bookings_told(5, array('id' => 1, 'role' => 0), array('users:write')));
	pg_assert_same(array('Bookings ahead with this person, which stay as they are: 3.'), pg_user_disabled_sentences(array('bookings' => 3)));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');
	$update = substr($source, strpos($source, 'function api_users_update('));
	$told = strpos($update, 'pg_user_disabled_bookings_told($id, $owner, api_current_scopes())');

	pg_assert_true(($told !== false) && ($told < strpos($update, "api_dry_run_stop('updated', 'user'")));
}
