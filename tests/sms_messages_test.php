<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order's text messages (includes/fn/sms_messages.php): filling
 * a template in, reading the stored switches and what a post of the SMS
 * Messages card asks for. No database and no provider.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function sms_messages_test_post($overrides = array())
{
	return $overrides + array(
		'sms_msg_card'                 => '1',
		'sms_msg_order_received_text'  => '',
		'sms_msg_order_shipped_text'   => '',
		'sms_msg_order_delivered_text' => '',
	);
}

// Fields are filled in; one without a value leaves no gap behind.
function test_sms_messages_render_fills_and_closes_gaps()
{
	pg_assert_same(
		'Shop: Order 1001 shipped. 123456789 https://t.example/1',
		pg_sms_message_render('^^store^^: Order ^^order_number^^ shipped. ^^carrier^^ ^^tracking_number^^ ^^tracking_url^^', array(
			'store'           => 'Shop',
			'order_number'    => '1001',
			'carrier'         => '',
			'tracking_number' => '123456789',
			'tracking_url'    => 'https://t.example/1',
		)));

	pg_assert_same('Hi Ann.', pg_sms_message_render('Hi ^^name^^ ^^unknown^^.', array('name' => 'Ann')));
}

// A value typed with a line break goes in on one line.
function test_sms_messages_render_keeps_values_on_one_line()
{
	pg_assert_same("Dear Ann Lee,\nthanks", pg_sms_message_render("Dear ^^name^^,\nthanks", array('name' => "Ann\r\nLee")));
}

function test_sms_messages_template_fields_in_order()
{
	pg_assert_same(array('store', 'order_number'), pg_sms_message_template_fields('^^store^^ ^^order_number^^ ^^store^^ ^^not a field^^'));
}

// Every event is there and off until it is switched on.
function test_sms_messages_normalize_defaults_off()
{
	$events = pg_sms_message_normalize(null);

	pg_assert_same(array('order_received', 'order_shipped', 'order_delivered', 'stock_back', 'cod_code', 'signin_code', 'erp_overdue', 'booking_confirmed', 'booking_reminder', 'booking_rescheduled', 'booking_cancelled'), array_keys($events));
	pg_assert_same(array('on' => false, 'text' => ''), $events['order_shipped']);

	$events = pg_sms_message_normalize(array('events' => array('order_received' => array('on' => 1, 'text' => 'X'), 'order_shipped' => 'junk')));
	pg_assert_same(array('on' => true, 'text' => 'X'), $events['order_received']);
	pg_assert_same(array('on' => false, 'text' => ''), $events['order_shipped']);
}

// A pane without the card says nothing about it.
function test_sms_messages_decide_ignores_other_panes()
{
	pg_assert_same(null, pg_sms_message_settings_decide(array('sms_provider' => 'netgsm'), pg_sms_message_normalize(null)));
}

// The built-in text sent back unchanged is stored as the built-in one.
function test_sms_messages_decide_keeps_builtin_text_empty()
{
	$events = pg_sms_message_events();

	$decision = pg_sms_message_settings_decide(sms_messages_test_post(array(
		'sms_msg_order_received_on'   => '1',
		'sms_msg_order_received_text' => $events['order_received']['text'],
	)), pg_sms_message_normalize(null));

	pg_assert_same(array('on' => true, 'text' => ''), $decision['events']['order_received']);
	pg_assert_true($decision['changed']);
	pg_assert_same(array(), $decision['marks']);
}

// Nothing changed is not written again.
function test_sms_messages_decide_unchanged()
{
	$before = pg_sms_message_normalize(array('events' => array('order_delivered' => array('on' => true, 'text' => 'Delivered ^^order_number^^'))));

	$decision = pg_sms_message_settings_decide(sms_messages_test_post(array(
		'sms_msg_order_delivered_on'   => '1',
		'sms_msg_order_delivered_text' => "Delivered ^^order_number^^\r\n",
	)), $before);

	pg_assert_false($decision['changed']);
}

// A field the event has no value for, and a text too long, are marked.
function test_sms_messages_decide_marks_unknown_field_and_length()
{
	$decision = pg_sms_message_settings_decide(sms_messages_test_post(array(
		'sms_msg_order_received_text'  => 'Order ^^order_number^^ via ^^tracking_url^^',
		'sms_msg_order_delivered_text' => str_repeat('a', pg_sms_message_max_length() + 1),
	)), pg_sms_message_normalize(null));

	pg_assert_contains('^^tracking_url^^', $decision['marks']['sms_msg_order_received_text']);
	pg_assert_true(isset($decision['marks']['sms_msg_order_delivered_text']));
	pg_assert_false(isset($decision['marks']['sms_msg_order_shipped_text']));
}

// The built-in texts use only their own event's fields.
function test_sms_messages_builtin_texts_use_known_fields()
{
	foreach (pg_sms_message_events() as $event => $definition) {
		pg_assert_same(array(), array_values(array_diff(pg_sms_message_template_fields($definition['text']), $definition['fields'])), $event);
		pg_assert_true(isset(pg_sms_kinds()[$definition['kind']]) && !pg_sms_kinds()[$definition['kind']], $event);
	}
}

// A marketplace's order is not texted by the shop: the marketplace tells its
// own buyer, and the phone on the order may be the marketplace's relay. The
// order screen, a bulk mark or an import adding tracking to such an order
// sends nothing.
function test_sms_messages_marketplace_order_is_not_texted()
{
	pg_assert_false(pg_sms_order_texted(array('type' => 'marketplace')), 'a marketplace order');
	pg_assert_true(pg_sms_order_texted(array('type' => 'online')), 'a web order');
	pg_assert_true(pg_sms_order_texted(array('type' => 'offline')), 'an order taken by the shop');
	pg_assert_true(pg_sms_order_texted(array()), 'a row without the type');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/sms_messages.php');
	pg_assert_contains('if (!$order || !pg_sms_order_texted($order)) {', $source, 'every order message reads the order through the check');
}


// A market's order keeps its total in the currency it was charged in: the
// text names it in that currency, not with the base symbol (a EUR order of
// 50.00 read "50,00" with the lira sign on a lira store).
function test_sms_messages_order_total_in_the_order_currency()
{
	$order = array('order_number' => '1001', 'billing_first_name' => 'Ann', 'total' => 5000, 'charged_currency' => 'EUR');

	$eur = pg_sms_order_fields($order, pg_order_money_parts('EUR', 'TRY', '&#8378;', array('EUR' => '€')));
	pg_assert_same(pg_money_text(50, '€'), $eur['total'], 'the EUR symbol');
	pg_assert_same(array('order_number' => '1001', 'name' => 'Ann'), array_slice($eur, 0, 2, true));

	$code = pg_sms_order_fields($order, pg_order_money_parts('EUR', 'TRY', '&#8378;', array()));
	pg_assert_same(pg_money_text(50, '', ' EUR'), $code['total'], 'no symbol listed: the code after the figure');

	$base = pg_sms_order_fields(array('charged_currency' => '') + $order, pg_order_money_parts('', 'TRY', '&#8378;', array()));
	pg_assert_same(pg_money_text(50, '&#8378;'), $base['total'], 'an order in the base currency');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/sms_messages.php');
	pg_assert_contains('(pg_order_charged_ready() ? ", charged_currency" : "")', $source, 'the order row carries its currency');
	pg_assert_false(strpos($source, "/ 100, BASE_CURRENCY_SYMBOL)") !== false, 'no order total is named with the base symbol');
}

// A code's message must carry the code; the built-in one stays allowed.
function test_sms_messages_code_event_needs_code()
{
	$decision = pg_sms_message_settings_decide(sms_messages_test_post(array(
		'sms_msg_cod_code_on'   => '1',
		'sms_msg_cod_code_text' => '^^store^^: confirm your order',
	)), pg_sms_message_normalize(null));

	pg_assert_contains('^^code^^', $decision['marks']['sms_msg_cod_code_text']);

	$decision = pg_sms_message_settings_decide(sms_messages_test_post(array(
		'sms_msg_cod_code_on'   => '1',
		'sms_msg_cod_code_text' => 'Code ^^code^^',
	)), pg_sms_message_normalize(null));

	pg_assert_same(array(), $decision['marks']);
	pg_assert_same('otp', pg_sms_message_events()['cod_code']['kind']);
	pg_assert_false(pg_sms_message_normalize(null)['cod_code']['on'], 'off by default');
}

// The overdue receivable reminder is a transactional reminder, off until it
// is switched on, and its built-in text names the account and what is due.
function test_sms_messages_erp_overdue_event()
{
	$definition = pg_sms_message_events()['erp_overdue'];

	pg_assert_same('reminder', $definition['kind']);
	pg_assert_true(!empty($definition['erp']), 'shown only while the ERP module is on');
	pg_assert_same(array('store', 'account', 'count', 'total'), $definition['fields']);
	pg_assert_false(pg_sms_message_normalize(null)['erp_overdue']['on'], 'off by default');

	$text = pg_sms_message_render($definition['text'], array(
		'store'   => 'Shop',
		'account' => 'Acme Ltd',
		'count'   => '2',
		'total'   => '1.250,00 TL',
	));

	pg_assert_contains('Shop', $text);
	pg_assert_contains('Acme Ltd', $text);
	pg_assert_contains('2', $text);
	pg_assert_contains('1.250,00 TL', $text);
	pg_assert_same(array(), pg_sms_message_template_fields($text), 'every field filled in');
}

// While the ERP module is off the card leaves the event out but carries its
// stored switch and text, so a save keeps them.
function test_sms_messages_erp_event_hidden_keeps_values()
{
	pg_assert_true(pg_sms_message_event_shown(pg_sms_message_events()['order_received'], false, false, true));
	pg_assert_false(pg_sms_message_event_shown(pg_sms_message_events()['erp_overdue'], false));
	pg_assert_true(pg_sms_message_event_shown(pg_sms_message_events()['erp_overdue'], true));

	$html = pg_sms_message_event_hidden_fields('erp_overdue', array('on' => true, 'text' => 'Pay ^^total^^'));

	pg_assert_contains('name="sms_msg_erp_overdue_on" value="1"', $html);
	pg_assert_contains('name="sms_msg_erp_overdue_text" value="Pay ^^total^^"', $html);
	pg_assert_same('', pg_sms_message_event_hidden_fields('erp_overdue', array('on' => false, 'text' => '')));
}

// A text that differs only as another spelling of the same number ("0100"
// and "100", "1e2") is a change: compared loosely, PHP read both as 100 and
// the new text was never written.
function test_sms_messages_decide_numeric_looking_text_is_a_change()
{
	$before = pg_sms_message_normalize(array('events' => array('order_delivered' => array('on' => true, 'text' => '100'))));

	foreach (array('0100', '1e2', '100.0') as $typed) {
		$decision = pg_sms_message_settings_decide(sms_messages_test_post(array(
			'sms_msg_order_delivered_on'   => '1',
			'sms_msg_order_delivered_text' => $typed,
		)), $before);

		pg_assert_true($decision['changed'], $typed);
		pg_assert_same($typed, $decision['events']['order_delivered']['text']);
	}
}
