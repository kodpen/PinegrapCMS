<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the walk-in queue's desk (includes/fn/walk_in_queue_desk.php):
 * a place's staff list, who reaches which place's desk, which buttons the
 * desk offers, a waiting row's pills, the minutes shown, the services a
 * number may be sent to and the wiring of the conditional writes.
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

function test_walk_in_queue_desk_staff_list_is_clean_ids()
{
	pg_assert_same(array(7, 3), pg_waiting_place_staff(array('staff' => array('7', 3, 7, 0, -2, 'x'))));
	pg_assert_same(array(), pg_waiting_place_staff(array('staff' => 'not a list')));
	pg_assert_same(array(), pg_waiting_place_staff(array()));
}

function test_walk_in_queue_desk_scope_is_every_place_for_managers_and_named_places_for_staff()
{
	$places = array(
		array('id' => 4, 'settings' => array('staff' => array(9, 12))),
		array('id' => 5, 'settings' => array('staff' => array(12))),
		array('id' => 6, 'settings' => array()),
	);

	pg_assert_same(null, pg_waiting_desk_scope(0, 1, $places));
	pg_assert_same(null, pg_waiting_desk_scope(2, 1, $places));
	pg_assert_same(array(4, 5), pg_waiting_desk_scope(3, 12, $places));
	pg_assert_same(array(4), pg_waiting_desk_scope(3, 9, $places));
	pg_assert_same(false, pg_waiting_desk_scope(3, 40, $places), 'a user named nowhere');
	pg_assert_same(false, pg_waiting_desk_scope(4, 12, $places), 'no role past 3');

	pg_assert_true(pg_waiting_desk_scope_allows(null, 6));
	pg_assert_true(pg_waiting_desk_scope_allows(array(4, 5), 5));
	pg_assert_same(false, pg_waiting_desk_scope_allows(array(4, 5), 6));
	pg_assert_same(false, pg_waiting_desk_scope_allows(false, 4));
}

function test_walk_in_queue_desk_buttons_follow_the_desk_and_the_number_at_it()
{
	$now = 1000000;

	// An open desk, nobody at it: only Call next (with someone waiting),
	// Pause and Close.
	$free = pg_waiting_desk_buttons('open', null, $now, 3, 2);
	pg_assert_same(array('call_next' => true, 'call_again' => false, 'not_here' => false, 'transfer' => false, 'finish' => false, 'pause' => true, 'resume' => false, 'close' => true), $free);
	pg_assert_same(false, pg_waiting_desk_buttons('open', null, $now, 3, 0)['call_next'], 'nobody waiting');

	// A number called a minute ago: Not here waits for the place's minutes,
	// Call next and Close wait for the number to be ended.
	$called = array('called_at' => $now - 60);
	$busy = pg_waiting_desk_buttons('open', $called, $now, 3, 2);
	pg_assert_same(false, $busy['call_next']);
	pg_assert_same(false, $busy['not_here']);
	pg_assert_same(false, $busy['close']);
	pg_assert_true($busy['call_again'] && $busy['transfer'] && $busy['finish']);
	pg_assert_true(pg_waiting_desk_buttons('open', array('called_at' => $now - 180), $now, 3, 2)['not_here']);

	// A paused desk calls nobody new; it may resume or close.
	$paused = pg_waiting_desk_buttons('paused', null, $now, 3, 5);
	pg_assert_same(false, $paused['call_next']);
	pg_assert_same(false, $paused['pause']);
	pg_assert_true($paused['resume'] && $paused['close']);

	pg_assert_same(array_fill_keys(array_keys($free), false), pg_waiting_desk_buttons('closed', null, $now, 3, 5), 'a closed desk offers nothing');
}

function test_walk_in_queue_desk_pills_name_priority_booking_and_on_the_way()
{
	$groups = array(array('key' => 'p1', 'name' => 'Elderly'), array('key' => 'p2', 'name' => 'Pregnant'));

	pg_assert_same(array(), pg_waiting_desk_pills(array('priority' => '', 'booking_id' => 0, 'on_way_at' => 0), $groups));
	pg_assert_same(array(
		array('priority', 'Pregnant'),
		array('booked', ''),
		array('on_way', ''),
	), pg_waiting_desk_pills(array('priority' => 'p2', 'booking_id' => 31, 'on_way_at' => 5), $groups));
	pg_assert_same(array(array('priority', '')), pg_waiting_desk_pills(array('priority' => 'p9', 'booking_id' => 0, 'on_way_at' => 0), $groups), 'a removed group still goes first');
}

// The time a booked number is due at, on the site's clock.
function test_walk_in_queue_desk_booked_pill_says_its_time_on_the_site_clock()
{
	$ticket = array('priority' => '', 'booking_id' => 31, 'booking_at' => strtotime('2026-12-24 16:05'), 'on_way_at' => 0);

	pg_assert_same(array(array('booked', '4:05 PM')), pg_waiting_desk_pills($ticket, array(), 'twelve_hours'), '12 hours');
	pg_assert_same(array(array('booked', '16:05')), pg_waiting_desk_pills($ticket, array(), 'twenty_four_hours'), '24 hours');
	pg_assert_same(array(array('booked', pg_short_time_text($ticket['booking_at'], 'time'))), pg_waiting_desk_pills($ticket, array()), 'the site\'s setting');
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/queue_desk.php'), "'H:i'"), 'the screen writes no clock of its own');
}

function test_walk_in_queue_desk_minutes_since_never_goes_below_zero()
{
	pg_assert_same(0, pg_waiting_minutes_since(1000, 1059));
	pg_assert_same(1, pg_waiting_minutes_since(1000, 1060));
	pg_assert_same(12, pg_waiting_minutes_since(1000, 1000 + 12 * 60 + 30));
	pg_assert_same(0, pg_waiting_minutes_since(2000, 1000), 'a clock behind');
	pg_assert_same(0, pg_waiting_minutes_since(0, 1000), 'no time');
}

function test_walk_in_queue_desk_transfer_offers_the_other_services()
{
	$services = array(
		array('key' => 's1', 'name' => 'Teller', 'letter' => 'A', 'minutes' => 6),
		array('key' => 's2', 'name' => 'Loans', 'letter' => 'B', 'minutes' => 20),
		array('key' => 's3', 'name' => 'Cards', 'letter' => 'C', 'minutes' => 5),
	);

	pg_assert_same(array('s2', 's3'), array_column(pg_waiting_transfer_services($services, 's1'), 'key'));
	pg_assert_same(array(), pg_waiting_transfer_services(array($services[0]), 's1'));
}

function test_walk_in_queue_desk_wiring()
{
	$module = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_desk.php');
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/queue_desk.php');

	// Two desks never call one person: the call takes the row only while it waits.
	pg_assert_contains("SET state = 'called'", $module);
	pg_assert_contains("AND state = 'waiting'", $module);
	pg_assert_contains("WHERE id = ? AND state = 'closed'", $module, 'a desk opens only while closed');
	pg_assert_contains('validate_token_field()', $screen, 'a write carries the form token');
	pg_assert_contains('pg_waiting_desk_scope_allows($qd_scope', $screen, 'staff reach only their places');
	pg_assert_contains('Pinegrap - Enterprise Website Platform', $screen);
}

function test_walk_in_queue_desk_call_lock_is_per_desk_and_database()
{
	$name = pg_waiting_desk_lock_name(12);

	pg_assert_contains('_12', $name, 'the lock names the desk');
	pg_assert_true($name !== pg_waiting_desk_lock_name(13), 'each desk has its own lock');
	pg_assert_true(strlen($name) <= 64, 'GET_LOCK takes at most 64 characters');

	// Two clicks of Call next at one desk ran side by side, both found the
	// desk free and each called a person: the call holds the desk's lock and
	// looks at the desk again inside it.
	$module = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_desk.php');
	$call = substr($module, strpos($module, 'function pg_waiting_call_next('));
	$call = substr($call, 0, strpos($call, "\n}\n"));
	pg_assert_contains('pg_waiting_desk_locked(', $call);
	pg_assert_true(strpos($call, 'pg_waiting_desk_locked(') < strpos($call, 'pg_waiting_call_next_locked('), 'the call runs inside the lock');
	$lock = substr($module, strpos($module, 'function pg_waiting_desk_locked('));
	$lock = substr($lock, 0, strpos($lock, "\n}\n"));
	pg_assert_contains('GET_LOCK', $lock);
	pg_assert_contains('RELEASE_LOCK', $lock);
	pg_assert_false(strpos($call, 'pg_waiting_desk_current(') !== false, 'the desk is not looked at before the lock');
	$locked = substr($module, strpos($module, 'function pg_waiting_call_next_locked('));
	pg_assert_contains('pg_waiting_desk_current(', substr($locked, 0, strpos($locked, "\n}\n")), 'the desk is looked at inside the lock');
}

// The role-3 ladder: a User-role person whose only access is a place's staff
// list reaches the panel (welcome screen, sign-in landing, the site's
// toolbar, the set and reset password mails) and so finds My desk.
function test_walk_in_queue_desk_staff_is_on_every_role_3_ladder()
{
	foreach (array('welcome.php', 'get_page.php', 'includes/fn/content.php', 'set_password.php') as $file) {
		pg_assert_contains("pg_waiting_user_is_staff(\$user)", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file . ' knows a desk\'s staff');
	}

	pg_assert_contains("pg_waiting_user_is_staff(array('id' => \$_POST['user_id'] ?? 0, 'role' => \$user_role))", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/reset_password.php'), 'reset_password.php names the panel login for a desk\'s staff');

	pg_assert_false(pg_waiting_user_is_staff(array('id' => 5, 'role' => 2)), 'a manager is no staff member: the role passes the ladder already');
	pg_assert_false(pg_waiting_user_is_staff(array('id' => 0, 'role' => 3)), 'no account');
}

// The body of one function of the desk module, for the wiring checks below.
function walk_in_queue_desk_test_body($name)
{
	$module = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_desk.php');
	$body = substr($module, strpos($module, 'function ' . $name . '('));

	return substr($body, 0, strpos($body, "\n}\n"));
}

// A number moved back by Not here went back to waiting silently called: its
// called bit stayed set, so the next Call next sent nothing.
function test_walk_in_queue_desk_moved_back_number_gets_a_second_called_message_and_no_second_ahead()
{
	$first = pg_waiting_notice_bit('taken') | pg_waiting_notice_bit('ahead') | pg_waiting_notice_bit('called');
	$again = pg_waiting_notices_waiting_again($first);

	pg_assert_true(pg_waiting_notice_due('called', $again), 'the next call claims the called message');
	pg_assert_false(pg_waiting_notice_due('ahead', $again), 'N are ahead is not sent a second time');
	pg_assert_false(pg_waiting_ahead_due(1, 3, $again));
	pg_assert_false(pg_waiting_notice_due('taken', $again));

	$ticket = array('id' => 31, 'called_at' => 1000000);
	$second = array('id' => 31, 'called_at' => 1000900);
	pg_assert_true(pg_waiting_notice_reference($ticket, 'called') !== pg_waiting_notice_reference($second, 'called'), 'the outbox does not drop the second call as a repeat');
	pg_assert_true(strlen(pg_waiting_notice_reference(array('id' => 4294967295, 'called_at' => 4294967295), 'called')) <= 64, 'the outbox takes at most 64 characters');

	$not_here = walk_in_queue_desk_test_body('pg_waiting_not_here');
	$moved = substr($not_here, strpos($not_here, "'moved_back'"));
	pg_assert_contains('pg_waiting_notices_wait_again_sql()', substr($moved, 0, strpos($moved, "'moved_back' : ''")), 'cleared in the UPDATE that puts it back to waiting');
}

function test_walk_in_queue_desk_transferred_number_called_gets_its_new_number_and_the_new_desk()
{
	$transferred = pg_waiting_notices_waiting_again(pg_waiting_notice_bit('taken') | pg_waiting_notice_bit('called'));
	pg_assert_true(pg_waiting_notice_due('called', $transferred));

	$text = pg_waiting_notice_text('called', '', array('number' => pg_waiting_number('B', 3), 'desk' => 'Desk 5'));
	pg_assert_contains(pg_waiting_number('B', 3), $text);
	pg_assert_contains('Desk 5', $text);

	$transfer = walk_in_queue_desk_test_body('pg_waiting_transfer_write');
	pg_assert_contains('pg_waiting_notices_wait_again_sql()', $transfer, 'cleared in the UPDATE that sends it to the other service');

	// The message is built from the row read after the call: the new letter
	// and count, and the desk that called it.
	$call = walk_in_queue_desk_test_body('pg_waiting_call_next_locked');
	pg_assert_true(strpos($call, 'db_item(') < strpos($call, "pg_waiting_notify(\$ticket, \$place, 'called', array('desk' => \$desk['name']))"));
	pg_assert_same(PG_WAITING_NOTICE_KEEP_ON_WAIT_AGAIN, 255 & ~pg_waiting_notice_bit('called'));
	pg_assert_same('notices = notices & ' . PG_WAITING_NOTICE_KEEP_ON_WAIT_AGAIN, pg_waiting_notices_wait_again_sql());
}

function test_walk_in_queue_desk_call_again_sends_no_message()
{
	$call_again = walk_in_queue_desk_test_body('pg_waiting_call_again');

	pg_assert_false(strpos($call_again, 'pg_waiting_notify') !== false);
	pg_assert_false(strpos($call_again, 'notices') !== false, 'the called bit stays set');
	pg_assert_false(pg_waiting_notice_due('called', pg_waiting_notice_bit('called')));
}

function test_walk_in_queue_desk_two_call_next_clicks_on_one_call_send_one_message()
{
	$claimed = 0 | pg_waiting_notice_bit('called');

	pg_assert_true(pg_waiting_notice_due('called', 0));
	pg_assert_false(pg_waiting_notice_due('called', $claimed), 'the second claim finds the bit set');
	pg_assert_false(pg_waiting_notice_due('other', 0));

	$ticket = array('id' => 31, 'called_at' => 1000000);
	pg_assert_same(pg_waiting_notice_reference($ticket, 'called'), pg_waiting_notice_reference($ticket, 'called'), 'one call, one reference');
	pg_assert_same('queue:31:taken', pg_waiting_notice_reference($ticket, 'taken'));
	pg_assert_same('queue:31:ahead', pg_waiting_notice_reference($ticket, 'ahead'));
	pg_assert_same('queue:31:called:1000000', pg_waiting_notice_reference($ticket, 'called'));

	$notify = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/walk_in_queue_tickets.php');
	pg_assert_contains('WHERE id = ? AND (notices & ?) = 0', $notify, 'the claim stays one conditional UPDATE');
}

// Close desk in one tab while Call next ran in another (or through the API)
// called a person to the desk after it closed: the number stayed called at a
// closed desk, which Remove then took. The call reads the desk again inside
// its lock, and closing holds the same lock.
function test_walk_in_queue_desk_call_needs_the_desk_still_open_and_closing_holds_the_lock()
{
	$desk = array('id' => 4, 'user_id' => 7, 'state' => 'open');

	pg_assert_true(pg_waiting_desk_may_call(array('state' => 'open', 'user_id' => '7'), $desk));
	pg_assert_false(pg_waiting_desk_may_call(array('state' => 'closed', 'user_id' => '0'), $desk), 'closed since');
	pg_assert_false(pg_waiting_desk_may_call(array('state' => 'paused', 'user_id' => '7'), $desk), 'paused since');
	pg_assert_false(pg_waiting_desk_may_call(array('state' => 'open', 'user_id' => '9'), $desk), 'closed and opened by someone else');
	pg_assert_false(pg_waiting_desk_may_call(null, $desk), 'removed');

	$call = walk_in_queue_desk_test_body('pg_waiting_call_next_locked');
	pg_assert_true(strpos($call, 'pg_waiting_desk_may_call(') < strpos($call, "SET state = 'called'"), 'the desk is read again before the call');

	$set = walk_in_queue_desk_test_body('pg_waiting_desk_set_state');
	pg_assert_true(strpos($set, 'pg_waiting_desk_locked(') < strpos($set, 'pg_waiting_desk_current('), 'closing looks at the desk inside the lock');
	pg_assert_true(strpos($set, 'pg_waiting_desk_locked(') < strpos($set, 'UPDATE waiting_desks'));
}
