<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the text message to the people who reserved a calendar event and
 * whose order has no e-mail address (includes/fn/calendar_event_text.php):
 * who gets one, one a number, its words and length, and the list of those
 * staff have to call. No database, nothing is sent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_notice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_back.php');

function calendar_event_text_test_side($start, $overrides = array())
{
	return $overrides + array(
		'name' => 'Choir', 'place' => 'Hall A', 'all_day' => false, 'show_start' => true, 'show_end' => false, 'shared' => false,
		'windows' => $start ? array(1 => array(strtotime($start), strtotime($start) + 3600)) : array(),
	);
}

function calendar_event_text_test_words($before, $after, $number = 1)
{
	$change = pg_calendar_event_notice_change($before, $after, $number, strtotime('2030-01-01'));

	return pg_calendar_event_text_changed('My Shop', "Choir\nevening", array($number => $change), $before, $after, 'j/n/Y', 'H:i');
}

function test_calendar_event_text_only_where_orders_are_texted()
{
	$settings = array('order_received' => array('on' => false), 'order_shipped' => array('on' => false), 'order_delivered' => array('on' => false), 'booking_cancelled' => array('on' => true));

	pg_assert_false(pg_calendar_event_texts_switched_on($settings), 'the booking messages are not the order notices');
	pg_assert_true(pg_calendar_event_texts_switched_on(array('order_shipped' => array('on' => true)) + $settings));
}

function test_calendar_event_text_who_gets_one()
{
	$order = array('order_number' => '1010', 'billing_first_name' => 'Ana', 'billing_last_name' => '', 'billing_phone_number' => ' +44 7911 123456 ', 'billing_country' => 'GB', 'type' => '');
	$number = function ($overrides, $texts = true) use ($order) {
		return pg_calendar_event_text_contact($overrides + $order, $texts)['number'];
	};

	pg_assert_same(array('order_number' => '1010', 'name' => 'Ana', 'phone' => '+44 7911 123456', 'dial' => '+447911123456', 'number' => '447911123456'), pg_calendar_event_text_contact($order, true));
	pg_assert_same('', $number(array(), false), 'a site that texts no order notice');
	pg_assert_same('', $number(array('type' => 'marketplace')), 'a marketplace tells its own buyer');
	pg_assert_same('447911123456', $number(array('type' => 'local')), 'a till buyer is told of their own booking');
	pg_assert_same('', $number(array('type' => 'local'), false), 'and only where the site texts its order notices');
	pg_assert_same('', $number(array('billing_phone_number' => 'ask at the desk')));
}

function test_calendar_event_text_one_message_a_number()
{
	$holder = function ($order, $number, $email, $phone) {
		return array('order_id' => $order, 'recurrence_number' => $number, 'email' => $email, 'number' => $phone, 'phone' => $phone, 'language' => 'de');
	};
	$people = pg_calendar_event_notice_people(array(
		$holder(5, 1, '', '447911123456'),
		$holder(5, 2, '', '447911123456'),
		$holder(6, 1, '', '447911123456'),
		$holder(7, 1, 'a@example.com', '447911123456'),
	), function () {
		return array('kind' => 'gone', 'was' => array(), 'now' => array(), 'whole' => true);
	})['people'];

	pg_assert_same(2, count($people), 'several places and orders of one number are one text');
	pg_assert_same(array('', '447911123456', array(5, 6), array(1, 2)), array($people[0]['email'], $people[0]['number'], $people[0]['orders'], array_keys($people[0]['changes'])));
	pg_assert_same('a@example.com', $people[1]['email'], 'who has an address is written to');

	$back = pg_calendar_event_back_people(array(array('order_number' => '1', 'status' => 'complete', 'refund_status' => '', 'quantity' => 1, 'returned' => 0) + $holder(5, 1, '', '447911123456')));
	pg_assert_same(array('', '447911123456'), array($back['people'][0]['email'], $back['people'][0]['phone']));
}

function test_calendar_event_text_words()
{
	$was = calendar_event_text_test_side('2030-03-04 10:00:00');

	pg_assert_same('My Shop: Choir evening on 4/3/2030 10:00 will not take place.', calendar_event_text_test_words($was, calendar_event_text_test_side('')));
	pg_assert_same('My Shop: Choir evening on 4/3/2030 10:00 has moved to 5/3/2030 11:00.', calendar_event_text_test_words($was, calendar_event_text_test_side('2030-03-05 11:00:00')));
	pg_assert_same('My Shop: The place of Choir evening on 4/3/2030 10:00 has changed. Hall B', calendar_event_text_test_words($was, calendar_event_text_test_side('2030-03-04 10:00:00', array('place' => 'Hall B'))));
	pg_assert_same('My Shop: Choir evening on 4/3/2030 10:00 has moved to 5/3/2030 10:00. Hall B', calendar_event_text_test_words($was, calendar_event_text_test_side('2030-03-05 10:00:00', array('place' => 'Hall B'))));
	pg_assert_contains(lang('Place: not given'), calendar_event_text_test_words($was, calendar_event_text_test_side('2030-03-04 10:00:00', array('place' => ''))));

	$quiet = array('show_start' => false);
	$hidden = calendar_event_text_test_words(calendar_event_text_test_side('2030-03-04 10:00:00', $quiet), calendar_event_text_test_side('2030-03-04 11:00:00', $quiet));
	pg_assert_contains('10:00', $hidden, 'hidden times show when they are all that changed');
	pg_assert_contains('11:00', $hidden);

	pg_assert_same('My Shop: Choir on 4/3/2030 takes place after all. Order #7: refunded, you no longer have a reservation.',
		pg_calendar_event_text_back('My Shop', 'Choir', '4/3/2030', pg_calendar_event_back_lines(array(3 => array('number' => '7', 'state' => 'refunded', 'places' => 0)))));
}

function test_calendar_event_text_names_what_stands_there_now()
{
	$was = calendar_event_text_test_side('2030-03-11 10:00');

	pg_assert_contains('has changed. Hall B. It is now called Tide & Time.', calendar_event_text_test_words($was, calendar_event_text_test_side('2030-03-11 10:00', array('name' => "Tide &\nTime", 'place' => 'Hall B'))), 'another name in the same save');
	pg_assert_false(strpos(calendar_event_text_test_words($was, calendar_event_text_test_side('2030-03-11 10:00', array('place' => 'Hall B'))), 'now called'), 'the same name');
	pg_assert_false(strpos(calendar_event_text_test_words($was, calendar_event_text_test_side('', array('name' => ''))), 'now called'), 'a deleted event');
}

function test_calendar_event_text_stays_short()
{
	$windows = array();

	for ($i = 0; $i < 9; $i++) {
		$windows[$i] = array(strtotime('2030-03-04 10:00:00') + $i * 86400, strtotime('2030-03-04 11:00:00') + $i * 86400);
	}

	$series = calendar_event_text_test_side('', array('shared' => true, 'windows' => $windows));
	$text = calendar_event_text_test_words($series, calendar_event_text_test_side(''), 0);
	pg_assert_contains('4/3/2030', $text);
	pg_assert_contains('12/3/2030', $text, 'a whole series is its first and last date');
	pg_assert_contains('will not take place.', $text);

	$long = pg_calendar_event_text_fit('My Shop', array(str_repeat('ş', 300) . '.', str_repeat('b', 300) . '.'));
	pg_assert_same('My Shop: ' . str_repeat('ş', 300) . '. …', $long, 'a sentence that does not fit is left out whole');
	pg_assert_true(mb_strlen(pg_calendar_event_text_fit('My Shop', array(str_repeat('ş', 900))), 'UTF-8') <= pg_sms_message_max_length());
}

function test_calendar_event_text_those_to_call()
{
	$rows = array(
		array('order_id' => 5, 'order_number' => '1005', 'name' => '', 'phone' => '0212 555 00 00'),
		array('order_id' => 6, 'order_number' => '1006', 'name' => 'Ana <b>', 'phone' => '0212-5550000'),
		array('order_id' => 7, 'order_number' => '1007', 'name' => 'Bo', 'phone' => ''),
		array('order_id' => 9, 'order_number' => '1009', 'name' => 'Di', 'phone' => '07911 123456', 'dial' => '+447911123456'),
		array('order_id' => 10, 'order_number' => '1010', 'name' => 'Di', 'phone' => '+44 7911 123456', 'dial' => '+447911123456'),
		array('order_id' => 8, 'order_number' => '1008', 'name' => 'Cy', 'phone' => '1'),
	);
	$left = pg_calendar_event_text_left_of($rows, array(5, 6, 7, 9, 10));

	pg_assert_same(3, count($left), 'one line a number, however it is typed');
	pg_assert_same(array('Ana <b>', array(5 => '1005', 6 => '1006')), array($left[0]['name'], $left[0]['orders']));

	$html = pg_calendar_event_text_left_html($left);
	pg_assert_contains('Ana &lt;b&gt;', $html);
	pg_assert_contains('href="tel:02125550000"', $html);
	pg_assert_contains(lang('No phone number'), $html);
	pg_assert_contains('view_order.php?id=7', $html);
	pg_assert_same('', pg_calendar_event_text_left_html(array()));
}

function test_calendar_event_text_numbers_only_for_who_opens_orders()
{
	pg_assert_true(pg_calendar_event_text_sees_phones(array('role' => '2', 'manage_ecommerce' => '')));
	pg_assert_true(pg_calendar_event_text_sees_phones(array('role' => '3', 'manage_ecommerce' => '1')));
	pg_assert_false(pg_calendar_event_text_sees_phones(array('role' => '3', 'manage_ecommerce' => '')));
	pg_assert_false(pg_calendar_event_text_sees_phones(null));

	$sent = array('people' => 5, 'told' => 2, 'texted' => 2, 'waiting' => 0, 'failed' => 1, 'left' => array(array('name' => 'Ana', 'phone' => '555 0101', 'dial' => '5550101', 'orders' => array(5 => '1005'))));
	$words = pg_calendar_event_notice_words(5, true, true, $sent);
	pg_assert_same(array(1, 1), array(count($words['notices']), count($words['warnings'])));

	$form = new class {
		public $shown = '';
		public function add_notice($text) { $this->shown .= $text; }
		public function add_warning($text) { $this->shown .= $text; }
	};
	pg_calendar_event_notice_show($form, $words, array('role' => '3', 'manage_ecommerce' => ''));
	pg_assert_false(strpos($form->shown, '555 0101'), 'the count alone');
	pg_calendar_event_notice_show($form, $words, array('role' => '1'));
	pg_assert_contains('555 0101', $form->shown);

	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php');
	pg_assert_same(array('people' => 5, 'email' => 2, 'text' => 2, 'waiting' => 0, 'not_told' => 1), api_calendar_reserved_told_present($sent), 'the API answers counts alone');
}
