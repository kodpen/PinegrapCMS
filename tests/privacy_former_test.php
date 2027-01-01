<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the addresses and phone numbers a person had before their contact
 * or account was given others, in a personal data request
 * (includes/fn/privacy_former.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');

/**
 * What tests/helpers/privacy_merged_run.php answers, null without pdo_sqlite.
 */
function _privacy_former_run()
{
	static $got = false;

	if ($got !== false) {
		return $got;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return $got = null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_merged_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	return $got = (is_array($got) ? $got : null);
}

/** Orders, submissions, messages and queue numbers a request takes; the copy and what waits follow the orders. */
function _privacy_former_takes(array $expected, array $got, $how)
{
	pg_assert_same($expected, array($got['orders'], $got['forms'], $got['whatsapp_inbox'], $got['waiting_tickets']), $how . ': the erasure');
	pg_assert_same($expected[0], $got['copied'], $how . ': the copy');
	pg_assert_same($expected[0], $got['waits'], $how . ': what waits in a queue');
}

function test_privacy_former_takes_what_carries_their_name()
{
	if (($got = _privacy_former_run()) === null) {
		return;
	}

	foreach (array('former', 'former_by_id', 'former_same_name') as $how) {
		_privacy_former_takes(array(array(41, 45, 46, 47), array(51), array(61), array(81)), $got[$how], $how);
		pg_assert_false($got[$how]['asked'], $how . ': nobody else has the address, so nobody is asked who is meant');
		pg_assert_same(array('ada.now@example.com'), $got[$how]['emails'], $how . ': a former address is not one of today');
		pg_assert_same(array(5, 2, 2), array($got[$how]['former']['left'], $got[$how]['former']['named'], $got[$how]['former']['tied']), $how . ': the rest is counted');
		pg_assert_same(array('ada@example.com' => 1000, '491711234567' => 1000), $got[$how]['former']['days'], $how . ': with the last day it was theirs');
		pg_assert_same(2, $got[$how]['former']['marks'], $how . ': both are marked when the erasure leaves records');
	}
}

function test_privacy_former_what_names_nobody_waits_for_its_tick()
{
	if (($got = _privacy_former_run()) === null) {
		return;
	}

	_privacy_former_takes(array(array(41, 42, 45, 46, 47), array(51, 52), array(61, 62), array(81, 83)), $got['former_ticked'], 'ticked');
	pg_assert_same(array(array(), array(544)), array($got['former']['former']['cells'], $got['former_ticked']['former']['cells']), 'a field of somebody else\'s submission that holds it');
	pg_assert_same(array(array(), array('first@example.com', 'account@example.com')), array($got['former']['former']['plain'], $got['former_ticked']['former']['plain']), 'an address under which another name stands is never looked for by itself');
}

// The record tied to another living contact is that one's, for its own request.
function test_privacy_former_leaves_the_other_person_alone()
{
	if (($got = _privacy_former_run()) === null) {
		return;
	}

	_privacy_former_takes(array(array(44), array(53, 54), array(), array()), $got['former_eda'], 'the other');
	pg_assert_same(array('left' => 0, 'named' => 0, 'tied' => 0), array_intersect_key($got['former_eda']['former'], array('left' => 1, 'named' => 1, 'tied' => 1)));
}

function test_privacy_former_address_somebody_else_has_today()
{
	if (($got = _privacy_former_run()) === null) {
		return;
	}

	pg_assert_same(array(true, array(), null), array($got['former_given']['asked'], $got['former_given']['orders'], $got['former_given']['former']), 'who is meant is asked');
	pg_assert_same(array('Ada Ak', 'Deniz Er'), array_slice($got['former_given']['names'], 0, 2), 'by their names');

	$ada = $got['former_given_ada'];
	pg_assert_same(array(array(41, 45, 46, 47), array(1), array(5)), array($ada['orders'], $ada['contacts'], $ada['users']), 'ticked: theirs, and what stands at their address of today');
	pg_assert_same(array(2, 1), array($ada['left'], $ada['marked']), 'the rest waits, and the address is marked');
	pg_assert_same(array(array(41, 42, 45, 46, 47), array(81, 83)), array($got['former_given_all']['orders'], $got['former_given_all']['waiting_tickets']), 'by the tick of the address');
}

// A retention rule or a job: it loses nothing it took before, and takes by the name alone.
function test_privacy_former_a_caller_that_cannot_ask()
{
	if (($got = _privacy_former_run()) === null) {
		return;
	}

	$one = $got['former_given_cannot_ask'];
	_privacy_former_takes(array(array(41, 45, 46, 47), array(51), array(61), array(81)), $one, 'cannot ask');
	pg_assert_same(array(array(1), array(5), 0), array($one['contacts'], $one['users'], $one['left']), 'with the account of the contact');
	pg_assert_same(array(5, 2, 2, false), array($one['former']['left'], $one['former']['named'], $one['former']['tied'], $one['former']['asked']));
}

function test_privacy_former_ends_with_the_trail()
{
	if (($got = _privacy_former_run()) === null) {
		return;
	}

	pg_assert_same(array(array(46), null), array($got['former_erased']['orders'], $got['former_erased']['former']), 'an erased line leads nowhere');
}

function test_privacy_former_of_one_record()
{
	$line = function ($at, array $before, $action = 'update') {
		return array('id' => $at, 'action' => $action, 'at' => $at, 'before' => $before);
	};
	$had = pg_privacy_former_of(array('email_address' => 'c@example.com', 'home_country' => 'DE'), array(
		$line(900, array('email_address' => 'B@example.com')),
		$line(800, array('email_address' => 'c@example.com', 'mobile_phone' => '0171 1234567')),
		$line(700, array('email_address' => 'b@example.com')),
		$line(600, array('email_address' => 'a@example.com')),
		$line(500, array(), 'delete'),
		$line(400, array('email_address' => 'stranger@example.com')),
	));

	pg_assert_same(array('b@example.com' => 900, 'a@example.com' => 600), $had['emails'], 'the last day of each; the address of today and an earlier holder\'s are none');
	pg_assert_same(array(800), array_values($had['numbers']));
	pg_assert_same(array('old@example.com' => 5), pg_privacy_former_of(array('user_email' => 'new@example.com'), array($line(5, array('user_email' => 'old@example.com'))))['emails'], 'an account');
}

function test_privacy_former_whose_a_record_is()
{
	$whose = array('contact_ids' => array(1), 'user_ids' => array(5), 'names' => array('ada ak'));
	$live = array('contacts' => array(1, 9), 'users' => array(5, 6));
	$is = function ($contact, $user, $name, $name_first = false, $profile = '') use ($whose, $live) {
		return pg_privacy_former_is(array('contact_id' => $contact, 'user_id' => $user, 'name' => $name, 'profile' => $profile), $whose, $live, $name_first);
	};

	pg_assert_same(array('mine', 'mine', 'mine'), array($is(1, 0, ''), $is(0, 5, 'Filiz'), $is(0, 0, 'ADA  Ak')));
	pg_assert_same(array('mine', 'nobody'), array($is(0, 0, '', false, 'ada ak'), $is(0, 0, '', false, 'a.')), 'a WhatsApp name');
	pg_assert_same(array('nobody', 'nobody'), array($is(0, 0, ''), $is(77, 0, '')), 'nobody, also under a contact that is gone');
	pg_assert_same(array('named', 'tied', 'tied'), array($is(0, 0, 'Filiz'), $is(9, 0, 'Ada Ak'), $is(0, 6, '')));
	pg_assert_same(array('mine', 'named'), array($is(0, 6, 'Ada Ak', true), $is(0, 5, 'Filiz', true)), 'a booking is whose name it carries');
}

function test_privacy_former_marks_and_scope()
{
	$found = array('former' => array('ticked' => false, 'emails' => array('a@example.com' => 1, 'b@example.com' => 2), 'numbers' => array('491711234567' => 3), 'rows' => array('bookings' => array(7, 3), 'forms' => array(4), 'form_data' => array(8)),
		'left' => 2, 'values' => array('a@example.com' => 1), 'named' => 1, 'tied' => 1, 'marks' => array('a@example.com' => 'a@example.com', '491711234567' => '491711234567'), 'seen' => array()));

	pg_assert_same(array('left' => 4, 'emails' => array('a@example.com'), 'numbers' => array('491711234567')), pg_privacy_former_left($found));
	pg_assert_same(array('former_bookings_ids' => array(3, 7)), pg_privacy_former_scope($found), 'submissions and fields have lists of their own');
	$found['former']['ticked'] = true;
	pg_assert_same(2, pg_privacy_former_left($found)['left'], 'what the tick takes is not left');
	pg_assert_same(array('b@example.com'), pg_privacy_former_plain($found));
	pg_assert_same(array('left' => 0, 'emails' => array(), 'numbers' => array()), pg_privacy_former_left(array()));
	pg_assert_contains('IN (3)', pg_privacy_former_where('bookings', array('former_bookings_ids' => array(3))));
	pg_assert_same('', pg_privacy_former_where('bookings', array()));
}

function test_privacy_former_named_record_is_activity()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');

	$wheres = array();

	foreach (pg_privacy_rule_activity_checks(array('former_bookings_ids' => array(901), 'former_chat_conversations_ids' => array(902), 'former_waiting_tickets_ids' => array(903), 'former_whatsapp_inbox_ids' => array(904), 'former_ws_mail_conversations_ids' => array(905), 'former_feedback_responses_ids' => array(906))) as $check) {
		$wheres[] = $check[0] . ':' . preg_replace('/\D/', '', $check[2]);
	}

	foreach (array('bookings:901', 'chat_conversations:902', 'waiting_tickets:903', 'whatsapp_inbox:904', 'ws_mail_conversations:905', 'feedback_responses:906') as $one) {
		pg_assert_true(in_array($one, $wheres, true), $one);
	}
}

function test_privacy_former_is_asked_by_itself()
{
	$former = array('ticked' => false, 'left' => 2, 'values' => array('a@example.com' => 1600000000, '491711234567' => 1600000000));
	$html = pg_privacy_people_fields(array('people' => array(), 'nameless_ids' => array(), 'kept' => null, 'former' => $former), null, false);

	pg_assert_contains('name="former_only"', $html);
	pg_assert_contains('a@example.com', $html);
	pg_assert_contains('+491711234567', $html);
	pg_assert_same(false, strpos($html, 'name="address_only"'), 'nobody else is asked about');
	pg_assert_same(false, strpos($html, ' checked'), 'the tick does not come by itself');
	pg_assert_contains('name="former_only" value="1"', pg_privacy_people_hidden(array('former_only' => true)));
}
