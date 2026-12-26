<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the e-mail to the people who reserved a calendar event that is
 * moved, loses a date or is deleted (includes/fn/calendar_event_notice.php):
 * which changes tell them, one message an address, its words, and the switch
 * at each place that changes an event. No database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');

function calendar_event_notice_test_event($overrides = array())
{
	return $overrides + array(
		'start_date_and_time'     => '2030-03-04 10:00:00',
		'end_date_and_time'       => '2030-03-04 12:00:00',
		'recurrence'              => '1',
		'recurrence_type'         => 'week',
		'recurrence_month_type'   => '',
		'recurrence_days'         => array(),
		'total_recurrence_number' => '3',
	);
}

function calendar_event_notice_test_side($event = array(), $overrides = array(), $exceptions = array())
{
	return $overrides + array(
		'name'       => 'Choir evening',
		'place'      => 'Hall A',
		'all_day'    => false,
		'show_start' => true,
		'show_end'   => true,
		'shared'     => false,
		'windows'    => ($event === null) ? array() : pg_calendar_event_notice_windows(calendar_event_notice_test_event($event), $exceptions),
	);
}

function test_calendar_event_notice_windows()
{
	$days = function ($windows) {
		return array_map(function ($window) {
			return date('Y-m-d H:i', $window[0]) . '/' . date('H:i', $window[1]);
		}, $windows);
	};

	pg_assert_same(
		array(0 => '2030-03-04 10:00/12:00', 2 => '2030-03-18 10:00/12:00', 3 => '2030-03-25 10:00/12:00'),
		$days(pg_calendar_event_notice_windows(calendar_event_notice_test_event(), array('1'))), 'a removed date is left out');
	pg_assert_same(
		array(0 => '2030-03-04 10:00/12:00', 1 => '2030-03-06 10:00/12:00', 2 => '2030-03-11 10:00/12:00'),
		$days(pg_calendar_event_notice_windows(calendar_event_notice_test_event(array('recurrence_type' => 'day', 'recurrence_days' => array('mon' => 1, 'wed' => 1), 'total_recurrence_number' => 2)), array())), 'a daily repeat on two weekdays');
	pg_assert_same(array(), pg_calendar_event_notice_windows(false, array()), 'a deleted event');
}

function test_calendar_event_notice_change_of_one_date()
{
	$now = strtotime('2030-03-10 00:00:00');
	$was = calendar_event_notice_test_side();

	pg_assert_same(null, pg_calendar_event_notice_change($was, calendar_event_notice_test_side(array(), array('name' => 'New name', 'show_end' => false)), 1, $now), 'a new name tells nobody');
	pg_assert_same(null, pg_calendar_event_notice_change($was, calendar_event_notice_test_side(null), 0, $now), 'a date already over tells nobody');
	pg_assert_same(null, pg_calendar_event_notice_change($was, calendar_event_notice_test_side(array('total_recurrence_number' => '9')), 1, $now), 'a longer series tells nobody');

	$moved = pg_calendar_event_notice_change($was, calendar_event_notice_test_side(array('start_date_and_time' => '2030-03-04 11:00:00')), 1, $now);
	pg_assert_same('moved', $moved['kind'], 'a new start');
	pg_assert_same('2030-03-11 10:00', date('Y-m-d H:i', $moved['was'][0][0]));
	pg_assert_same('2030-03-11 11:00', date('Y-m-d H:i', $moved['now'][0][0]));

	pg_assert_same('moved', pg_calendar_event_notice_change($was, calendar_event_notice_test_side(array('end_date_and_time' => '2030-03-04 13:00:00')), 1, $now)['kind'], 'a new end');
	pg_assert_same('moved', pg_calendar_event_notice_change($was, calendar_event_notice_test_side(array(), array('place' => 'Hall B')), 1, $now)['kind'], 'a new place');
	pg_assert_same('moved', pg_calendar_event_notice_change($was, calendar_event_notice_test_side(array(), array('all_day' => true)), 1, $now)['kind'], 'all day');
	pg_assert_same('gone', pg_calendar_event_notice_change($was, calendar_event_notice_test_side(null), 1, $now)['kind'], 'deleted');
	pg_assert_same('gone', pg_calendar_event_notice_change($was, calendar_event_notice_test_side(array('total_recurrence_number' => '1')), 2, $now)['kind'], 'cut off by a shorter series');

	$removed = calendar_event_notice_test_side(array(), array(), array(2));
	pg_assert_same('gone', pg_calendar_event_notice_change($was, $removed, 2, $now)['kind'], 'the removed date');
	pg_assert_same(null, pg_calendar_event_notice_change($was, $removed, 1, $now), 'the other dates hear nothing');
	pg_assert_same(null, pg_calendar_event_notice_change($removed, $removed, 2, $now), 'the same save again tells nobody');
}

function test_calendar_event_notice_change_of_shared_places()
{
	$now = strtotime('2030-03-10 00:00:00');
	$shared = array('shared' => true);
	$was = calendar_event_notice_test_side(array(), $shared);
	$gone = pg_calendar_event_notice_change($was, calendar_event_notice_test_side(array(), $shared, array(2)), 0, $now);

	pg_assert_same('gone', $gone['kind'], 'everyone hears of one removed date');
	pg_assert_same(array('2030-03-18'), array_map(function ($window) {
		return date('Y-m-d', $window[0]);
	}, $gone['was']), 'and of that date alone');
	pg_assert_same(null, pg_calendar_event_notice_change($was, calendar_event_notice_test_side(array(), $shared, array(0)), 0, $now), 'a past date removed tells nobody');
	$moved = pg_calendar_event_notice_change($was, calendar_event_notice_test_side(array('start_date_and_time' => '2030-03-04 11:00:00'), $shared), 0, $now);
	pg_assert_same(array(3, 3), array(count($moved['was']), count($moved['now'])), 'a moved series names no date already over');
	pg_assert_same(3, count(pg_calendar_event_notice_change($was, calendar_event_notice_test_side(null), 0, $now)['was']), 'deleted: every date still to come');
}

function test_calendar_event_notice_one_message_an_address()
{
	$holder = function ($order, $number, $email, $language = '') {
		return array('order_id' => $order, 'recurrence_number' => $number, 'email' => $email, 'language' => $language);
	};
	$found = pg_calendar_event_notice_people(array(
		$holder(5, 1, 'a@example.com', 'de'),
		$holder(7, 2, 'A@Example.com', 'tr'),
		$holder(7, 1, 'A@Example.com', 'tr'),
		$holder(8, 3, 'b@example.com'),
		$holder(9, 1, ''),
	), function ($number) {
		return ($number === 3) ? null : array('kind' => 'gone', 'was' => array(), 'now' => array(), 'whole' => true);
	});

	pg_assert_same(1, count($found['people']), 'one address, one message; an unchanged date none');
	pg_assert_same(array(5, 7), $found['people'][0]['orders']);
	pg_assert_same(array(1, 2), array_keys($found['people'][0]['changes']));
	pg_assert_same('tr', $found['people'][0]['language'], 'the newest order speaks');
	pg_assert_same(array(9), array_column($found['unreachable'], 'order_id'), 'an order without an address is counted');
}

function test_calendar_event_notice_mail_words()
{
	$now = strtotime('2030-03-10 00:00:00');
	$was = calendar_event_notice_test_side();
	$mail = function ($after, $before = null, $tickets = array()) use ($was, $now) {
		$before = $before ? $before : $was;

		return pg_calendar_event_notice_mail("Choir <b>\nevening", array(1 => pg_calendar_event_notice_change($before, $after, 1, $now)), $before, $after, $tickets, 'https://example.com/', 'j/n/Y', 'H:i');
	};

	$moved = $mail(calendar_event_notice_test_side(array('start_date_and_time' => '2030-03-04 11:00:00'), array('place' => 'Hall & B')), null, array('https://example.com/tickets.php?o=1&t=x'));
	pg_assert_contains('11/3/2030 10:00 –  12:00', preg_replace('/–\s*/u', '–  ', $moved['body']), 'the old time');
	pg_assert_contains('11/3/2030 11:00 –  12:00', preg_replace('/–\s*/u', '–  ', $moved['body']), 'the new time');
	pg_assert_contains('Hall A', $moved['body']);
	pg_assert_contains('Hall &amp; B', $moved['body']);
	pg_assert_contains('Choir &lt;b&gt; evening', $moved['body']);
	pg_assert_contains('tickets.php?o=1&amp;t=x', $moved['body']);
	pg_assert_false(strpos($moved['subject'], "\n"), 'the subject is one line');

	$gone = $mail(calendar_event_notice_test_side(null));
	pg_assert_contains('11/3/2030', $gone['body']);
	pg_assert_false(stripos($gone['body'], 'refund'), 'no refund is promised');
	pg_assert_false(strpos($gone['body'], 'tickets.php'), 'no tickets, no link');

	$quiet = array('show_start' => false, 'show_end' => false);
	$hidden = $mail(calendar_event_notice_test_side(array('start_date_and_time' => '2030-03-04 11:00:00'), $quiet), calendar_event_notice_test_side(array(), $quiet));
	pg_assert_contains('10:00', $hidden['body'], 'hidden times show when they are all that changed');
	pg_assert_contains('11:00', $hidden['body']);
}

function test_calendar_event_notice_mail_names_what_stands_there_now()
{
	$was = calendar_event_notice_test_side();
	$mail = function ($after) use ($was) {
		$change = pg_calendar_event_notice_change($was, $after, 1, strtotime('2030-03-10 00:00:00'));

		return pg_calendar_event_notice_mail($was['name'], array(1 => $change), $was, $after, array(), 'https://example.com/', 'j/n/Y', 'H:i');
	};
	$replaced = $mail(calendar_event_notice_test_side(array(), array('name' => "Tide &\nTime", 'place' => 'Hall B')));

	pg_assert_contains('New time or place: Choir evening', $replaced['subject'], 'the name they reserved');
	pg_assert_same(1, preg_match('~Before:<br>Choir evening<br[ /]*>.*Hall A</p>.*Now:</strong><br>Tide &amp; Time<br[ /]*>.*Hall B</p>~su', $replaced['body']), 'both names, each on its side');

	$moved = $mail(calendar_event_notice_test_side(array(), array('place' => 'Hall B')));
	pg_assert_same(1, substr_count($moved['body'], 'Choir evening'), 'the same name is said once');
	pg_assert_false(strpos($mail(calendar_event_notice_test_side(null, array('name' => '')))['body'], 'Now'), 'a deleted event has no new name');
}

function test_calendar_event_notice_long_series_is_a_range()
{
	$windows = array_values(pg_calendar_event_notice_windows(calendar_event_notice_test_event(array('total_recurrence_number' => '20')), array()));
	$side = calendar_event_notice_test_side();

	pg_assert_same(1, count(pg_calendar_event_notice_dates($windows, $side, true, 'j/n/Y', 'H:i')));
	$part = pg_calendar_event_notice_dates($windows, $side, false, 'j/n/Y', 'H:i');
	pg_assert_same(PG_CALENDAR_EVENT_NOTICE_DATES + 1, count($part));
	pg_assert_same('…', end($part));
}

function test_calendar_event_notice_staff_words()
{
	$sent = array('people' => 5, 'told' => 3, 'waiting' => 1, 'failed' => 1);

	pg_assert_same(1, count(pg_calendar_event_notice_words(4, true, false, null)['warnings']), 'off: the sentence of before');
	pg_assert_same(array('notices' => array(), 'warnings' => array()), pg_calendar_event_notice_words(4, false, false, null), 'nothing moved');
	pg_assert_same(array('notices' => array(), 'warnings' => array()), pg_calendar_event_notice_words(4, true, true, array('people' => 0) + $sent), 'nobody affected');
	pg_assert_same(array(1, 2), array_map('count', array_values(pg_calendar_event_notice_words(4, true, true, $sent))));
	pg_assert_true(pg_calendar_event_reserved_text(2, true) !== pg_calendar_event_reserved_text(2), 'the sentence follows the switch');
	pg_assert_same('', pg_calendar_event_reserved_text(0, true));
}

function test_calendar_event_notice_switch_at_every_place()
{
	$edit = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_calendar_event.php');
	$form = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/forms/calendar_event_form.php');
	$remove = pg_test_read_source(PG_FUNCTIONS_DIR . '/update_calendar_event_exception.php');
	$api = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php');
	$card = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');

	pg_assert_true(preg_match('/if \(\$places_reserved > 0\) \{\s+\$output_locations \.= .*?\'name\' => \'notify_reserved\'/s', $form) === 1, 'Edit Event shows it only while places are reserved');
	pg_assert_contains('data-confirm-check-name="notify_reserved_delete"', $edit);
	pg_assert_same(2, substr_count($edit, 'pg_calendar_event_notice_before('), 'the save and the delete');
	pg_assert_contains('SELECT show_start_time, show_end_time FROM calendar_events', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php'), 'the times an event shows are read');
	pg_assert_true(strpos($edit, 'pg_calendar_event_notice_before(') < strpos($edit, 'DELETE FROM calendar_events WHERE'), 'read before the event is gone');
	$takes = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_remove.php');
	pg_assert_true(strpos($takes, 'pg_calendar_event_notice_before(') < strpos($takes, 'INSERT INTO calendar_event_exceptions'));
	pg_assert_true(strpos($remove, 'pg_calendar_event_notice_remove_question(') < strpos($remove, 'pg_calendar_event_date_remove('), 'Remove asks first');
	pg_assert_same(4, substr_count($api, "!empty(\$params['notify_reserved'])"), 'the change and the delete ask, and answer the counts to who asked');
	pg_assert_false(strpos($card, 'pg_calendar_event_notice'), 'a change card tells nobody');

	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	$places = array();

	foreach (api_schema() as $endpoint) {
		foreach ($endpoint['params'] ?? array() as $param) {
			if ($param['name'] === 'notify_reserved') {
				pg_assert_true(empty($param['required']) && ($param['type'] === 'bool'));
				$places[$endpoint['id']] = $param['in'];
			}
		}
	}

	pg_assert_same(array('calendars.event_update' => 'body', 'calendars.event_delete' => 'query', 'calendars.event_delete_post' => 'body'), $places);
}

function test_calendar_event_notice_question_switch_in_the_dialog()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_contains("getAttribute('data-confirm-check-name')", $js);
	pg_assert_contains('pgConfirmCheckField(el.form, checkName, check.checked === true)', $js);
	pg_assert_contains('data-pg-confirm-check', $js);
}

// A counter sale has no billing address: the notice of a moved event went to
// the cashier's account, not to the buyer.
function test_calendar_event_notice_counter_sale_is_told_to_the_buyer()
{
	$function = new ReflectionFunction('pg_calendar_event_notice_holders');
	$lines = file($function->getFileName());
	$source = implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));

	pg_assert_contains('pg_order_mail_addresses(array_column($rows, \'order_id\'))', $source, 'the address the order\'s other mails go to');
	pg_assert_contains("IF(orders.type <=> 'local', contacts.email_address, user.user_email)", $source, 'the contact\'s address for a counter sale');
	pg_assert_contains('LEFT JOIN contacts ON (orders.contact_id > 0) AND (contacts.id = orders.contact_id)', $source, 'the order\'s contact');
	pg_assert_contains("\$counter = pg_schema_has('orders', 'type');", $source, 'only where the column is');
}
