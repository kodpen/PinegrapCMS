<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Bookings and Site chat cards
 * (includes/dashboard/v2/cards/bookings.php and chats.php, their renderers
 * in assets/js/pg_dash_cards_team.js and pg_dash_cards_visitors.js): the
 * list entries, the gates, the data each hands its renderer and its bounds,
 * which chat counts as waiting, the chat card on the timed refresh list.
 * The reads themselves need the database and are not run here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/gallery.php');

foreach (array('bookings', 'chats') as $dashboard_v2_bc_id) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $dashboard_v2_bc_id . '.php')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/' . $dashboard_v2_bc_id . '.php');
	}
}

// A booking row as pg_booking_agenda_rows() returns it.
function _dashboard_v2_bc_booking($id, $start, $status, $staff = 1)
{
	return array(
		'id'           => $id,
		'service_id'   => 1,
		'staff_id'     => $staff,
		'name'         => 'Person ' . $id,
		'email'        => 'p' . $id . '@example.com',
		'phone'        => '',
		'start_at'     => $start,
		'end_at'       => $start + 1800,
		'status'       => $status,
		'hold_until'   => 0,
		'source'       => 'widget',
		'service_name' => 'Haircut',
	);
}

// A conversation as pg_chat_conversation_list() returns it.
function _dashboard_v2_bc_chat($id, $at, $channel = 'site', $status = 'open')
{
	return array(
		'id'              => $id,
		'channel'         => $channel,
		'status'          => $status,
		'title'           => 'Visitor #' . $id,
		'page_url'        => 'https://example.com/pricing?x=1',
		'preview'         => 'Line ' . $id,
		'last_message_at' => $at,
		'unread'          => false,
	);
}

// Both cards are in the list, built, with no period, narrow; Bookings in
// Team with the timeline sketch, Site chat in Visitors with the chat one.
function test_dashboard_v2_bookings_chats_cards_registered()
{
	$cards = pg_dashboard_v2_cards();
	$gallery = pg_dashboard_v2_gallery_cards();
	$expect = array(
		'bookings' => array('gate' => 'bookings', 'category' => 'team', 'sketch' => 'timeline', 'icon' => 'bi-calendar-check'),
		'chats'    => array('gate' => 'chats', 'category' => 'visitors', 'sketch' => 'chat', 'icon' => 'bi-chat-dots'),
	);

	foreach ($expect as $id => $want) {
		pg_assert_true(isset($cards[$id]), $id);
		pg_assert_true($cards[$id]['built'], $id . ' built');
		pg_assert_same($want['gate'], $cards[$id]['gate'], $id . ' gate');
		pg_assert_same($want['category'], $cards[$id]['category'], $id . ' category');
		pg_assert_same('S', $cards[$id]['width'], $id . ' width');
		pg_assert_same(null, $cards[$id]['period'], $id . ' no period');
		pg_assert_same(false, $cards[$id]['compare'], $id . ' no compare');
		pg_assert_same($want['icon'], $cards[$id]['icon'], $id . ' icon');
		pg_assert_true(in_array($want['gate'], pg_dashboard_v2_gates(), true), $id . ' a known gate');
		pg_assert_same($want['sketch'], $gallery[$id]['sketch'], $id . ' sketch');
		pg_assert_same(1, $gallery[$id]['new'], $id . ' new');
		pg_assert_true(function_exists('pg_dashboard_v2_card_' . $id), $id . ' function');
	}
}

// Site chat is drawn again at the refresh time; Bookings is not.
function test_dashboard_v2_chats_card_on_the_refresh_list()
{
	$timing = pg_dashboard_v2_card_timing();

	pg_assert_true(in_array('chats', $timing['refresh'], true), 'chats refreshed on its own');
	pg_assert_false(in_array('bookings', $timing['refresh'], true), 'bookings not');
	pg_assert_false(in_array('chats', $timing['solo'], true), 'chats in the batch');
}

// Bookings: whoever the agenda opens to, with the module on, the tables
// there and a service; not ready or switched off, not offered.
function test_dashboard_v2_bookings_gate()
{
	pg_assert_true(pg_dashboard_v2_bookings_gate(true, true, 1, null), 'roles 0-2 see every staff member');
	pg_assert_true(pg_dashboard_v2_bookings_gate(true, true, 3, 7), 'a role-3 staff member their own');
	pg_assert_false(pg_dashboard_v2_bookings_gate(true, true, 3, false), 'the agenda refuses them');
	pg_assert_false(pg_dashboard_v2_bookings_gate(true, false, 3, null), 'tables not there: not offered');
	pg_assert_false(pg_dashboard_v2_bookings_gate(true, true, 0, null), 'no service: not offered');
	pg_assert_false(pg_dashboard_v2_bookings_gate(false, true, 3, null), 'Calendars off: not offered');

	// The agenda's own scope, which the card reads through.
	pg_assert_same(null, pg_booking_agenda_scope(2, 0), 'a manager every staff member');
	pg_assert_same(7, pg_booking_agenda_scope(3, 7), 'a staff member their own');
	pg_assert_same(false, pg_booking_agenda_scope(3, 0), 'a user who is not staff: none');
}

// Site chat: only while site chat is on.
function test_dashboard_v2_chats_gate()
{
	pg_assert_true(pg_dashboard_v2_chats_gate(true), 'site chat on');
	pg_assert_false(pg_dashboard_v2_chats_gate(false), 'site chat off: not offered');

	if (!pg_chat_site_enabled()) {
		$admin = array('id' => 1, 'role' => 0);
		pg_assert_false(pg_dashboard_v2_gate('chats', $admin), 'off here: the gate is shut');
		pg_assert_same('denied', pg_dashboard_v2_card_chats($admin, null, 0)['status'], 'the card refuses');
	}
}

// Six rows at most, from the first booking not over yet, earlier ones
// filling the list; the last six once all are over.
function test_dashboard_v2_bookings_pick()
{
	$day = 1767225600;
	$rows = array();
	for ($i = 1; $i <= 10; $i++) {
		$rows[] = _dashboard_v2_bc_booking($i, $day + $i * 3600, 'confirmed');
	}
	$ids = function ($list) {
		return array_map('intval', array_column($list, 'id'));
	};

	pg_assert_same(array(1, 2, 3, 4, 5, 6), $ids(pg_dashboard_v2_bookings_pick($rows, $day, 6)), 'morning: the first six');
	pg_assert_same(array(3, 4, 5, 6, 7, 8), $ids(pg_dashboard_v2_bookings_pick($rows, $day + 3 * 3600 + 60, 6)), 'from the one under way');
	pg_assert_same(array(5, 6, 7, 8, 9, 10), $ids(pg_dashboard_v2_bookings_pick($rows, $day + 9 * 3600, 6)), 'late: six kept by earlier ones');
	pg_assert_same(array(5, 6, 7, 8, 9, 10), $ids(pg_dashboard_v2_bookings_pick($rows, $day + 86400, 6)), 'all over: the last six');
	pg_assert_same(array(), pg_dashboard_v2_bookings_pick(array(), $day, 6), 'no bookings');
}

// The rows: time and service, the person, the staff member only for whom
// sees every staff member, the status as a toned tag, the edit link; the
// requested count in the foot; never more than six.
function test_dashboard_v2_bookings_view()
{
	$day = 1767225600;
	$staff = array(1 => array('name' => 'Deniz'), 2 => array('name' => 'Ada'));
	$rows = array(
		_dashboard_v2_bc_booking(1, $day + 3600, 'done', 1),
		_dashboard_v2_bc_booking(2, $day + 7200, 'requested', 2),
		_dashboard_v2_bc_booking(3, $day + 10800, 'confirmed', 1),
	);
	for ($i = 4; $i <= 9; $i++) {
		$rows[] = _dashboard_v2_bc_booking($i, $day + 3600 * (3 + $i), 'no_show', 2);
	}

	$view = pg_dashboard_v2_bookings_view($rows, $staff, null, 2, $day, '/pg/');

	pg_assert_same(array('rows', 'waiting'), array_keys($view), 'shape');
	pg_assert_same(PG_DASHBOARD_V2_BOOKINGS_ROWS, count($view['rows']), 'bounded to six');
	pg_assert_same(6, PG_DASHBOARD_V2_BOOKINGS_ROWS, 'six rows');
	pg_assert_same(array('text', 'meta', 'note', 'tone', 'over', 'url'), array_keys($view['rows'][0]), 'row keys');
	pg_assert_same(pg_booking_agenda_time($day + 3600) . ' · Haircut', $view['rows'][0]['text'], 'time and service');
	pg_assert_same(lang(array('string' => '{var:1}, with {var:2}', 'vars' => array('Person 1', 'Deniz'))), $view['rows'][0]['meta'], 'with the staff member');
	pg_assert_same(lang('Done'), $view['rows'][0]['note'], 'the agenda\'s label');
	pg_assert_same('warn', $view['rows'][1]['tone'], 'requested waits');
	pg_assert_same('good', $view['rows'][2]['tone'], 'confirmed');
	pg_assert_same('bad', $view['rows'][3]['tone'], 'no-show');
	pg_assert_same('/pg/edit_booking.php?id=2', $view['rows'][1]['url'], 'opens the booking');
	pg_assert_true(strpos($view['waiting'], '2') !== false, 'the requested count');

	$own = pg_dashboard_v2_bookings_view(array($rows[1]), array(), 2, 0, $day, '/pg/');
	pg_assert_same('Person 2', $own['rows'][0]['meta'], 'a staff member\'s own: no staff name');
	pg_assert_same('', $own['waiting'], 'nothing requested: no tag');
}

// A chat waits when the visitor wrote last: the bubble's visitor, or the
// signed-in member who started it; a staff answer or a system line not.
function test_dashboard_v2_chat_waiting()
{
	pg_assert_true(pg_dashboard_v2_chat_waiting(array('sender_kind' => 'visitor', 'sender_user_id' => 0, 'initiator_user_id' => 0)), 'the visitor');
	pg_assert_true(pg_dashboard_v2_chat_waiting(array('sender_kind' => 'user', 'sender_user_id' => 40, 'initiator_user_id' => 40)), 'the member who started it');
	pg_assert_false(pg_dashboard_v2_chat_waiting(array('sender_kind' => 'user', 'sender_user_id' => 2, 'initiator_user_id' => 40)), 'the operator answered');
	pg_assert_false(pg_dashboard_v2_chat_waiting(array('sender_kind' => 'user', 'sender_user_id' => 2, 'initiator_user_id' => 0)), 'answered a guest');
	pg_assert_false(pg_dashboard_v2_chat_waiting(array('sender_kind' => 'system', 'sender_user_id' => 0, 'initiator_user_id' => 0)), 'a system line');
	pg_assert_false(pg_dashboard_v2_chat_waiting(array()), 'no last line');
}

// The open site chats, the waiting ones first by the longest wait, their
// wait as the tag; team chats, closed chats and the viewer's own left out;
// at most five rows, the counts over every open one.
function test_dashboard_v2_chats_view()
{
	$now = 1767225600;
	$list = array(
		_dashboard_v2_bc_chat(1, $now - 60),
		_dashboard_v2_bc_chat(2, $now - 240),
		_dashboard_v2_bc_chat(3, $now - 30),
		_dashboard_v2_bc_chat(4, $now - 10, 'backend'),
		_dashboard_v2_bc_chat(5, $now - 10, 'site', 'closed'),
		_dashboard_v2_bc_chat(6, $now - 5),
	);
	$lasts = array(
		1 => array('sender_kind' => 'user', 'sender_user_id' => 40, 'initiator_user_id' => 40, 'party_name' => 'Maya R.', 'created_at' => $now - 60),
		2 => array('sender_kind' => 'visitor', 'sender_user_id' => 0, 'initiator_user_id' => 0, 'created_at' => $now - 240),
		3 => array('sender_kind' => 'user', 'sender_user_id' => 9, 'initiator_user_id' => 0, 'created_at' => $now - 30),
		4 => array('sender_kind' => 'user', 'sender_user_id' => 8, 'initiator_user_id' => 8, 'created_at' => $now - 10),
		5 => array('sender_kind' => 'visitor', 'sender_user_id' => 0, 'initiator_user_id' => 0, 'created_at' => $now - 10),
		6 => array('sender_kind' => 'user', 'sender_user_id' => 9, 'initiator_user_id' => 9, 'created_at' => $now - 5),
	);

	$view = pg_dashboard_v2_chats_view($list, $lasts, 9, $now, '/pg/');

	pg_assert_same(array('waiting', 'open', 'rows'), array_keys($view), 'shape');
	pg_assert_same(2, $view['waiting'], 'two wait: the visitor and the member');
	pg_assert_same(3, $view['open'], 'team, closed and the viewer\'s own left out');
	pg_assert_same(array('/pg/conversations.php?chat=2', '/pg/conversations.php?chat=1', '/pg/conversations.php?chat=3'), array_column($view['rows'], 'url'), 'the longest wait first, answered after');
	pg_assert_same(lang(array('string' => '{var:1} min', 'vars' => '4')), $view['rows'][0]['note'], 'four minutes');
	pg_assert_same('warn', $view['rows'][0]['tone'], 'a long wait warns');
	pg_assert_same('', $view['rows'][1]['tone'], 'a minute does not');
	pg_assert_same(lang('Answered'), $view['rows'][2]['note'], 'answered');
	pg_assert_same(lang(array('string' => '{var:1} on {var:2}', 'vars' => array('Maya R.', '/pricing'))), $view['rows'][1]['text'], 'name and page');
	pg_assert_same(lang(array('string' => '{var:1} on {var:2}', 'vars' => array(lang('Visitor'), '/pricing'))), $view['rows'][0]['text'], 'a guest');
	pg_assert_same('Line 2', $view['rows'][0]['meta'], 'the last line');
	pg_assert_false(isset($view['rows'][0]['at']), 'no sort key sent');

	$many = array();
	$many_lasts = array();
	for ($i = 1; $i <= 12; $i++) {
		$many[] = _dashboard_v2_bc_chat($i, $now - $i * 60);
		$many_lasts[$i] = array('sender_kind' => 'visitor', 'sender_user_id' => 0, 'initiator_user_id' => 0, 'created_at' => $now - $i * 60);
	}
	$view = pg_dashboard_v2_chats_view($many, $many_lasts, 9, $now, '/pg/');
	pg_assert_same(PG_DASHBOARD_V2_CHATS_ROWS, count($view['rows']), 'bounded');
	pg_assert_same(12, $view['waiting'], 'every waiting chat counted');
}

// The wait, short.
function test_dashboard_v2_chat_wait()
{
	pg_assert_same(lang('Just now'), pg_dashboard_v2_chat_wait(20), 'under a minute');
	pg_assert_same(lang(array('string' => '{var:1} min', 'vars' => '59')), pg_dashboard_v2_chat_wait(3599), 'minutes');
	pg_assert_same(lang(array('string' => '{var:1} h', 'vars' => '2')), pg_dashboard_v2_chat_wait(7300), 'hours');
	pg_assert_same(lang(array('string' => '{var:1} d', 'vars' => '3')), pg_dashboard_v2_chat_wait(3 * 86400 + 5), 'days');
}

// A booking row's time and service and its customer line are cut to one
// line each on a narrow card; each carries its whole text as a title, as
// the Site chat card's rows do.
function test_dashboard_v2_bookings_rows_keep_whole_text()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_team.js');

	pg_assert_true(preg_match('/renderers\.bookings = function.*?name\.title = rows\[i\]\.text;/s', $source) === 1, 'name keeps its text');
	pg_assert_true(preg_match('/renderers\.bookings = function.*?if \(meta\) \{\s*meta\.title = rows\[i\]\.meta;/s', $source) === 1, 'meta keeps its text');
}

// A booking that began yesterday and is still on stands in today's card and
// says the day it began; one of today keeps its hour alone.
function test_dashboard_v2_bookings_view_over_midnight()
{
	$day = strtotime('2026-11-03 00:00:00');
	$night = _dashboard_v2_bc_booking(1, $day - 7200, 'confirmed');
	$night['end_at'] = $day + 7200;
	$view = pg_dashboard_v2_bookings_view(array($night, _dashboard_v2_bc_booking(2, $day + 32400, 'confirmed')), array(), 1, 0, $day + 600, '/p/', $day);

	pg_assert_same(pg_booking_agenda_time($day - 7200, true) . ' · Haircut', $view['rows'][0]['text']);
	pg_assert_false($view['rows'][0]['over'], 'still on');
	pg_assert_same(pg_booking_agenda_time($day + 32400) . ' · Haircut', $view['rows'][1]['text']);
}
