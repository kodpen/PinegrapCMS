<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the submissions an erasure and the form submissions rule keep
 * with other people's answers (includes/fn/privacy_kept_threads.php).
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php');
}

// One answer of a submission, as pg_privacy_kept_changes() reads it.
function privacy_kept_threads_test_answer($id, $type, $data, array $more = array())
{
	return $more + array('id' => $id, 'data' => $data, 'file_id' => 0, 'field_type' => $type, 'contact_field' => '', 'rss_field' => '', 'wysiwyg' => 0, 'kind' => '', 'name' => 'field' . $id, 'options' => array());
}

// A submission stays only when a page shows a published answer of somebody else to others.
function test_privacy_kept_threads_split()
{
	$rows = array(
		array('item_id' => '40', 'page_id' => '5', 'written' => '258', 'shown' => '257'),
		array('item_id' => '40', 'page_id' => '6', 'written' => '2', 'shown' => '2'),
		array('item_id' => '41', 'page_id' => '6', 'written' => '3', 'shown' => '3'),
		array('item_id' => '42', 'page_id' => '5', 'written' => '1', 'shown' => '0'),
	);
	$split = pg_privacy_kept_threads_split($rows, function ($page_id, $form_id) {
		return $page_id === 5;
	});

	pg_assert_same(array(40 => 260), $split['kept'], 'answered on a public page, every answer of others counted');
	pg_assert_same(array(41 => 3, 42 => 1), $split['gone'], 'a private conversation and a thread of held answers go');
}

// The person's words go; what places the submission in its lists stays.
function test_privacy_kept_answers()
{
	$texts = array('title' => 'T', 'body' => 'B & C');
	$rows = array(
		privacy_kept_threads_test_answer(1, 'text box', 'Ali', array('contact_field' => 'first_name')),
		privacy_kept_threads_test_answer(2, 'text box', 'A lead', array()),
		privacy_kept_threads_test_answer(3, 'text box', 'My title', array('rss_field' => 'title')),
		privacy_kept_threads_test_answer(4, 'text area', '<p>My story</p>', array('rss_field' => 'description', 'wysiwyg' => 1)),
		privacy_kept_threads_test_answer(5, 'text area', 'A note'),
		privacy_kept_threads_test_answer(6, 'pick list', 'Open', array('options' => array('Open', 'Closed'))),
		privacy_kept_threads_test_answer(7, 'pick list', 'Izmir', array('options' => array('Izmir'), 'contact_field' => 'home_city')),
		privacy_kept_threads_test_answer(8, 'check box', 'typed by hand', array('options' => array('a'))),
		privacy_kept_threads_test_answer(9, 'pick list', 'BOARD1', array('kind' => 'reference')),
		privacy_kept_threads_test_answer(10, 'pick list', 'MYPROFILE', array('kind' => 'reference')),
		privacy_kept_threads_test_answer(11, 'date', '2026-12-01', array('name' => 'Publish Date')),
		privacy_kept_threads_test_answer(12, 'date', '1980-05-01', array('name' => 'birthday')),
		privacy_kept_threads_test_answer(13, 'file upload', '', array('file_id' => 70)),
		privacy_kept_threads_test_answer(14, 'text box', 'my-title', array('kind' => 'slug')),
		privacy_kept_threads_test_answer(15, 'text box', ''),
		privacy_kept_threads_test_answer(16, null, 'of a deleted field'),
		privacy_kept_threads_test_answer(17, 'email address', 'ali@example.com'),
	);

	pg_assert_same(
		array(1 => '', 2 => '', 3 => 'T', 4 => '<p>B &amp; C</p>', 5 => '', 7 => '', 8 => '', 10 => '', 12 => '', 13 => '', 14 => '', 16 => '', 17 => ''),
		pg_privacy_kept_answers($rows, array('MYPROFILE'), array('publish date'), $texts)
	);
}

// A form without a title role: its first text box is the title, never one tied to the contact.
function test_privacy_kept_answers_without_roles_and_twice()
{
	$texts = array('title' => 'T', 'body' => 'B');
	$rows = array(
		privacy_kept_threads_test_answer(1, 'text box', 'Ali', array('contact_field' => 'first_name')),
		privacy_kept_threads_test_answer(2, 'text box', 'Question'),
		privacy_kept_threads_test_answer(3, 'text area', 'Words'),
	);
	$changed = pg_privacy_kept_answers($rows, array(), array(), $texts);

	pg_assert_same(array(1 => '', 2 => 'T', 3 => 'B'), $changed);

	foreach ($rows as $key => $row) {
		$rows[$key]['data'] = $changed[$row['id']];
	}

	pg_assert_same(array(), pg_privacy_kept_answers($rows, array(), array(), $texts), 'nothing is left the second time');

	$photo = array(
		privacy_kept_threads_test_answer(1, 'text box', 'A boat at dawn'),
		privacy_kept_threads_test_answer(2, 'text area', 'My caption', array('rss_field' => 'title')),
	);

	pg_assert_same(array(1 => '', 2 => 'T'), pg_privacy_kept_answers($photo, array(), array(), $texts), 'a caption that is the title, in a text area');
}

// The erasure and the rule both split through the one function, and only the deleted ones lose their thread.
function test_privacy_kept_threads_reach_both_doors()
{
	pg_assert_contains("pg_privacy_erase_form_scope(\$scope['form_ids'], \$scope['user_ids'], \$scope['actors'])", pg_test_function_source('pg_privacy_erase_scope'), 'the erasure');
	pg_assert_contains('pg_privacy_erase_form_scope(array($id), $sender)', pg_test_function_source('pg_privacy_rule_one'), 'the rule');
	pg_assert_contains("\$scope['gone_form_ids']", pg_test_function_source('_pg_privacy_erase_apply_forms'), 'only those that go lose their thread');
	pg_assert_true(in_array('kept_forms', pg_privacy_rule_entries('forms'), true), 'the rule replaces what it keeps');

	$kept = pg_test_function_source('_pg_privacy_erase_apply_kept_forms');

	pg_assert_true(strpos($kept, 'pg_comment_delete_record_thread') === false, 'the thread stays');
	pg_assert_true(strpos($kept, 'pg_privacy_forget_copies(') < strpos($kept, 'pg_privacy_kept_replace('), 'the copies are found by the old address');
}

// The screens say both numbers.
function test_privacy_thread_notes()
{
	$notes = pg_privacy_thread_notes(array('kept' => array(40 => 1258), 'gone' => array(41 => 3, 43 => 0)));

	pg_assert_contains('public page: 1.', $notes['kept']);
	pg_assert_contains('stay with them: ' . pg_format_number(1258, 0) . '.', $notes['kept']);
	pg_assert_contains('shows: 1. Answers deleted with them: 3.', $notes['gone'], 'a submission nobody answered is not counted');
	pg_assert_same(array('kept' => '', 'gone' => ''), pg_privacy_thread_notes(array('kept' => array(), 'gone' => array(43 => 0))));
}

// The answer to the person does not say that a law keeps an answered submission.
function test_privacy_request_answer_names_answered_submissions_apart()
{
	$lists = pg_privacy_request_gather_lists('erase', array('tables' => array('kept_forms' => array('action' => 'anonymise', 'rows' => 1), 'orders' => array('action' => 'anonymise', 'rows' => 2))));

	pg_assert_same(1, count($lists['kept']));
	pg_assert_same(array(1), array_values($lists['answered']));
	pg_assert_contains('other people answered keeps its place', pg_privacy_request_answer_text('erasure', '', 'Site', array('answered' => $lists['answered'])));
}

// A preview names each coming booking; none, no card.
function test_privacy_erase_bookings_card()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

	pg_assert_same('', pg_privacy_erase_bookings_card(array(), false));

	$card = pg_privacy_erase_bookings_card(array(array('id' => 9, 'start_at' => 1800000000, 'service' => 'Cut <b>', 'staff' => 'Ece')), false);

	pg_assert_contains('Coming bookings that will be cancelled', $card);
	pg_assert_contains('edit_booking.php?id=9', $card);
	pg_assert_contains('Cut &lt;b&gt;', $card);
	pg_assert_contains('Coming bookings cancelled', pg_privacy_erase_bookings_card(array(array('id' => 9, 'start_at' => 1800000000, 'service' => '', 'staff' => '')), true));
}

// The money of a cancelled booking is still the person's: what was paid and
// did not go back is named before the order forgets whose it was.
function test_privacy_erase_bookings_name_a_deposit()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');

	$row = array('order_id' => 7, 'paid_at' => 1790000000, 'status' => 'confirmed', 'order_number' => '1007', 'deposit_back' => array('state' => '', 'paid' => 5000, 'back' => 0));
	$deposit = pg_privacy_erase_booking_deposit($row);

	pg_assert_same(7, $deposit['order_id']);
	pg_assert_contains(lang('Deposit paid'), $deposit['text']);
	pg_assert_contains('1007', $deposit['text']);
	pg_assert_contains(lang('Deposit awaiting refund'), pg_privacy_erase_booking_deposit(array('status' => 'requested') + $row)['text'], 'paid, found its time taken');
	pg_assert_same(7, pg_privacy_erase_booking_deposit(array('deposit_back' => array('state' => 'partly', 'paid' => 5000, 'back' => 2000, 'paid_text' => '50.00', 'back_text' => '20.00')) + $row)['order_id'], 'a part went back');
	pg_assert_same(7, pg_privacy_erase_booking_deposit(array('deposit_back' => array('state' => 'cancelled', 'paid' => 5000, 'back' => 0)) + $row)['order_id'], 'its order cancelled, its money kept');

	pg_assert_same(array(), pg_privacy_erase_booking_deposit(array('order_id' => 0, 'paid_at' => 0) + $row), 'no deposit');
	pg_assert_same(array(), pg_privacy_erase_booking_deposit(array('paid_at' => 0) + $row), 'never paid');
	pg_assert_same(array(), pg_privacy_erase_booking_deposit(array('deposit_back' => array('state' => 'refunded', 'paid' => 5000, 'back' => 5000)) + $row), 'given back');
	pg_assert_same(array(), pg_privacy_erase_booking_deposit(array('deposit_back' => array('state' => 'cancelled', 'paid' => 0, 'back' => 0), 'paid_at' => 0) + $row), 'cancelled before it was paid');

	$booking = array('id' => 9, 'start_at' => 1800000000, 'service' => 'Party tent', 'staff' => '');
	$words = h(pg_privacy_erase_deposit_words());

	foreach (array(false, true) as $done) {
		$card = pg_privacy_erase_bookings_card(array($booking + array('deposit' => $deposit)), $done);
		pg_assert_contains('view_order.php?id=7', $card);
		pg_assert_contains(h($deposit['text']), $card);
		pg_assert_contains($words, $card);
	}

	pg_assert_false(strpos(pg_privacy_erase_bookings_card(array($booking + array('deposit' => array())), false), $words), 'nothing owed, nothing said');

	$notes = _pg_privacy_request_gather_notes(array('bookings' => array($booking + array('deposit' => $deposit))));
	pg_assert_contains(h($deposit['text']), $notes, 'and in the request, before "Erase and send"');
	pg_assert_contains($words, $notes);
	pg_assert_contains('pg_booking_deposit_rows(', pg_test_function_source('pg_privacy_erase_coming_bookings'), 'the order is read with the booking');
}

// A booking under way and one whose deposit waits to go back are not
// cancelled, but nobody can tell afterwards whose they were.
function test_privacy_coming_bookings_that_stay()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_public_addresses.php');

	$now = 1800000000;
	$base = array('service_id' => 3, 'start_at' => $now - 3600, 'end_at' => $now + 3600, 'slot_at' => $now - 3600, 'status' => 'confirmed', 'order_id' => 0, 'paid_at' => 0);
	$owed = array('start_at' => $now - 90000, 'end_at' => $now - 80000, 'slot_at' => null, 'status' => 'requested', 'order_id' => 7, 'paid_at' => $now - 100000);
	$rows = pg_privacy_coming_bookings_of(array(
		array('id' => 1) + $base,
		array('id' => 2) + $owed + $base,
		array('id' => 3, 'end_at' => $now) + $base,
		array('id' => 4, 'start_at' => $now + 60) + $base,
		array('id' => 5, 'status' => 'done') + $base,
		array('id' => 6, 'deposit_back' => array('state' => 'refunded', 'paid' => 50, 'back' => 50)) + $owed + $base,
	), array(3 => 'Party tent'), $now);

	pg_assert_same(array(array('bookings_now', 'edit_booking.php?id=1'), array('bookings_refund', 'edit_booking.php?id=2')),
		array_map(function ($row) { return array($row['kind'], $row['url']); }, $rows), 'over, ahead, brought back and given back are not named');
	pg_assert_contains('Party tent', $rows[0]['text']);
	pg_assert_same(1, $rows[0]['count']);

	$card = pg_privacy_coming_card($rows, false);
	pg_assert_contains(h(pg_privacy_coming_labels()['bookings_now']), $card);
	pg_assert_contains(h(pg_privacy_coming_labels()['bookings_refund']), $card);
	pg_assert_contains('pg_privacy_coming_bookings($scope, ', pg_test_function_source('pg_privacy_erase'), 'read with the rest, before anything is written');
}

// List pages are found by the first words of a text, never by a short word.
function test_privacy_search_words()
{
	pg_assert_same(array('My long story about a lamp'), pg_privacy_search_words(array('<p>My long story</p><p>about  a&nbsp;lamp</p>', 'Help', '', '<p>My long story about a lamp</p>')));
	pg_assert_same(40, mb_strlen(pg_privacy_search_words(array(str_repeat('word-', 30)))[0]));
}

// The copies are taken away while the answers that find them are still there.
function test_privacy_forget_copies_runs_before_the_answers_go()
{
	$step = pg_test_function_source('_pg_privacy_erase_apply_form_data');

	pg_assert_true(strpos($step, 'pg_privacy_forget_copies(') < strpos($step, "_pg_privacy_erase_write('form_data'"));
}

// The staff hears of a booking the erasure cancels, once it no longer names the person.
function test_privacy_erase_bookings_tell_the_staff()
{
	$step = pg_test_function_source('_pg_privacy_erase_apply_bookings');
	$read = strpos($step, 'SELECT id FROM bookings');
	$cancel = strpos($step, "UPDATE bookings SET status = 'cancelled'");
	$replace = strpos($step, "_pg_privacy_erase_write('bookings'");
	$tell = strpos($step, "pg_booking_staff_bell((int) \$id, 'cancelled')");

	pg_assert_true(($read !== false) && ($read < $cancel) && ($cancel < $replace) && ($replace < $tell), 'read, cancelled, replaced, told');
}
