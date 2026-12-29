<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for putting a cancelled date back (includes/fn/calendar_event_back.php):
 * who is told, what each order's reservation is now, the words of the message,
 * and that only one request tells them. No database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_back.php');

function calendar_event_back_test_row($overrides = array())
{
	return $overrides + array(
		'id' => 1, 'order_id' => 10, 'order_number' => '1010', 'status' => 'complete', 'refund_status' => '',
		'quantity' => 2, 'returned' => 0, 'recurrence_number' => 3, 'email' => 'ana@example.com', 'language' => 'es',
	);
}

function test_calendar_event_back_kept_row()
{
	pg_assert_same('event_date_gone_12_3', pg_calendar_event_back_name('12', '3'));
	pg_assert_same(array(4, 9), pg_calendar_event_back_parse('{"at":1,"lines":[4,"9",4,0,[1],-2]}'));
	pg_assert_same(array(), pg_calendar_event_back_parse('{"at":1,"lines":[]}'));

	foreach (array('', 'x', '{"at":1}', '5') as $text) {
		pg_assert_same(null, pg_calendar_event_back_parse($text), $text);
	}
}

function test_calendar_event_back_state_of_a_line()
{
	$state = function ($overrides) {
		return implode(' ', pg_calendar_event_back_state(calendar_event_back_test_row($overrides)));
	};

	pg_assert_same('held 2', $state(array()));
	pg_assert_same('held 1', $state(array('returned' => 1)));
	pg_assert_same('refunded 0', $state(array('returned' => 2)));
	pg_assert_same('held 10', $state(array('quantity' => 1, 'piece_places' => 10)), 'a school group of ten is one piece');
	pg_assert_same('refunded 0', $state(array('quantity' => 1, 'returned' => 1, 'piece_places' => 10)));
	pg_assert_same('held 0', $state(array('quantity' => 1, 'piece_places' => 0)), 'a kind that takes no place still stands');
	pg_assert_same('refunded 0', $state(array('status' => 'cancelled', 'refund_status' => 'refunded')));
	// No refund is claimed that nobody made.
	pg_assert_same('cancelled 0', $state(array('status' => 'cancelled')));
	pg_assert_same('cancelled 0', $state(array('status' => 'cancelled', 'refund_status' => 'manual_required')));
}

function test_calendar_event_back_one_message_an_address()
{
	$found = pg_calendar_event_back_people(array(
		calendar_event_back_test_row(array('returned' => 2)),
		calendar_event_back_test_row(array('id' => 2, 'quantity' => 1)),
		calendar_event_back_test_row(array('id' => 3, 'order_id' => 12, 'order_number' => '1012', 'email' => 'Ana@Example.com', 'language' => 'de', 'status' => 'cancelled')),
		calendar_event_back_test_row(array('id' => 4, 'order_id' => 13, 'email' => '')),
		calendar_event_back_test_row(array('id' => 5, 'order_id' => 13, 'email' => '')),
	), array('ana@example.com' => array(5 => 5)));

	pg_assert_same(1, count($found['people']));
	pg_assert_same(2, count($found['unreachable']));
	pg_assert_same(2, pg_calendar_event_back_total($found), 'two lines of one order are one person');
	pg_assert_same('de', $found['people'][0]['language'], "the newest order's language");
	pg_assert_same(array(5), $found['people'][0]['other']);
	pg_assert_same(array('number' => '1010', 'state' => 'held', 'places' => 1), $found['people'][0]['orders'][10]);
	pg_assert_same('cancelled', $found['people'][0]['orders'][12]['state']);
}

function test_calendar_event_back_rows_read_the_places_of_a_piece()
{
	pg_assert_contains('pg_event_ticket_places_sql($event_id) . " AS piece_places', pg_test_function_source('pg_calendar_event_back_rows'));
}

function test_calendar_event_back_message()
{
	$day = strtotime('2030-03-18 18:00:00');
	$side = array(
		'name' => 'Yoga', 'place' => 'Studio <2>', 'all_day' => false, 'show_start' => true, 'show_end' => true, 'shared' => false,
		'windows' => array(3 => array($day, $day + 3600), 5 => array($day + 14 * 86400, $day + 14 * 86400 + 3600)),
	);
	$mail = function ($state, $places, $other) use ($side) {
		return pg_calendar_event_back_mail("Yoga\n& more", array(
			'orders' => array(10 => array('number' => '1010', 'state' => $state, 'places' => $places)), 'other' => $other,
		), $side, 3, array(), 'https://studio.example/', 'm/d/Y', 'g:i A');
	};

	$held = $mail('held', 2, array());
	pg_assert_true(strpos($held['subject'], 'Yoga & more') !== false);
	pg_assert_true(strpos($held['body'], '03/18/2030') !== false && strpos($held['body'], '6:00 PM') !== false, $held['body']);
	pg_assert_true(strpos($held['body'], 'Studio &lt;2&gt;') !== false);
	pg_assert_true(strpos($held['body'], '1010') !== false);
	pg_assert_same(false, strpos($held['body'], lang('To take part on this date, reserve again while places are left.')));
	pg_assert_same(false, strpos($held['body'], '04/01/2030'));

	$gone = $mail('refunded', 0, array(5));
	pg_assert_true(strpos($gone['body'], lang('To take part on this date, reserve again while places are left.')) !== false);
	pg_assert_true(strpos($gone['body'], '04/01/2030') !== false, 'the date they were moved to');
}

function test_calendar_event_back_words_for_staff()
{
	pg_assert_same(array('notices' => array(), 'warnings' => array()), pg_calendar_event_back_words(0, null));
	pg_assert_same(1, count(pg_calendar_event_back_words(2, null)['warnings']));

	$sent = pg_calendar_event_back_words(3, array('people' => 3, 'told' => 2, 'waiting' => 0, 'failed' => 1));
	pg_assert_same(1, count($sent['notices']));
	pg_assert_true(strpos($sent['notices'][0], '2') !== false);
	pg_assert_same(1, count($sent['warnings']));
}

// A reload or a second click never sends twice, and those who held the date
// are kept before it goes.
// Those on the date's waiting list were passed over while it was gone.
function test_calendar_event_back_tells_those_who_wait_for_a_place()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_calendar_event_exception.php');
	$back = substr($source, (int) strpos($source, 'DELETE FROM calendar_event_exceptions'));

	pg_assert_true(preg_match('/if \(\$put_back\) \{.*pg_stock_notify_event_freed\(array\(array\(\(int\) \$calendar_event_id, \(int\) \$recurrence_number\)\)\);.*?\n            \}/s', $back) === 1, 'the date put back frees its places');
}

function test_calendar_event_back_screen()
{
	$remove = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_remove.php');
	$keep = strpos($remove, 'pg_calendar_event_back_keep(');
	pg_assert_true(($keep !== false) && ($keep < strpos($remove, 'INSERT INTO calendar_event_exceptions')));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_calendar_event_exception.php');

	$found = strpos($source, 'pg_calendar_event_back_found(');
	$back = strpos($source, 'DELETE FROM calendar_event_exceptions');
	pg_assert_true(($found !== false) && ($found < $back), 'read before the kept row goes');
	pg_assert_true(strpos($source, 'if ($put_back) {', $back) < strpos($source, 'pg_calendar_event_back_send(', $back));

	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');
	pg_assert_same(2, substr_count($edit, 'pg_calendar_event_back_forget('));
}
