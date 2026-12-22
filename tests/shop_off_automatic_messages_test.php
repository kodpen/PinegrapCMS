<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the SMS and WhatsApp Messages cards while the shop is switched
 * off: the order, shipping, stock and cash on delivery messages are left
 * out, and a save of the cards changes none of their settings.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/shop_switch.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/sms_messages.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/whatsapp_messages.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_templates.php';

// The named fields of a piece of a form, as a browser posts them: a hidden
// field with its value, unescaped.
function shop_off_automatic_messages_test_posted($html)
{
	$post = array();
	preg_match_all('/<input type="hidden" name="([^"]*)" value="([^"]*)"\/>/', $html, $fields, PREG_SET_ORDER);

	foreach ($fields as $field) {
		$post[html_entity_decode($field[1], ENT_QUOTES, 'UTF-8')] = html_entity_decode($field[2], ENT_QUOTES, 'UTF-8');
	}

	return $post;
}

function test_shop_off_automatic_messages_sms_events()
{
	$left_out = array();

	foreach (pg_sms_message_events() as $event => $definition) {
		pg_assert_true(pg_sms_message_event_shown($definition, true, true, true), $event . ' with the shop on');

		if (!pg_sms_message_event_shown($definition, true, true, false)) {
			$left_out[] = $event;
		}
	}

	pg_assert_same(array('order_received', 'order_shipped', 'order_delivered', 'stock_back', 'cod_code'), $left_out);
}

function test_shop_off_automatic_messages_sms_save_keeps_settings()
{
	$before = pg_sms_message_normalize(array('events' => array(
		'order_received' => array('on' => true, 'text' => 'Thanks "^^name^^" & <b>^^order_number^^</b>'),
		'order_shipped'  => array('on' => false, 'text' => "Two\nlines ^^order_number^^"),
		'stock_back'     => array('on' => true, 'text' => ''),
		'cod_code'       => array('on' => true, 'text' => 'Kod: ^^code^^'),
	)));
	$post = array('sms_msg_card' => '1');

	foreach (pg_sms_message_events() as $event => $definition) {
		if (!pg_sms_message_event_shown($definition, true, true, false)) {
			$post += shop_off_automatic_messages_test_posted(pg_sms_message_event_hidden_fields($event, $before[$event]));
		}
	}

	$decision = pg_sms_message_settings_decide($post, $before);
	pg_assert_same(array(), $decision['marks']);
	pg_assert_same($before, $decision['events']);
	pg_assert_false($decision['changed']);
}

function test_shop_off_automatic_messages_whatsapp_events()
{
	$left_out = array();

	foreach (pg_whatsapp_message_events() as $event => $definition) {
		pg_assert_true(pg_whatsapp_message_event_shown($definition, true), $event . ' with the shop on');

		if (!pg_whatsapp_message_event_shown($definition, false)) {
			$left_out[] = $event;
		}
	}

	pg_assert_same(array('order_received', 'order_shipped', 'order_delivered', 'stock_back'), $left_out);
}

// The template of a hidden event may have lost Meta's approval: its settings
// stay all the same, switched on, and no field the card does not show is
// marked. The events the card shows are still saved.
function test_shop_off_automatic_messages_whatsapp_save_keeps_settings()
{
	$before = pg_whatsapp_message_normalize(array('events' => array(
		'order_received' => array('on' => true, 'template' => 'received|tr', 'vars' => array('body:1' => 'name')),
		'stock_back'     => array('on' => false, 'template' => 'back|tr', 'vars' => array('body:1' => 'product')),
		'queue_taken'    => array('on' => false, 'template' => 'queue|tr', 'vars' => array('body:1' => 'number')),
	)));
	$post = array('wa_msg_card' => '1');

	foreach (pg_whatsapp_message_events() as $event => $definition) {
		if (!pg_whatsapp_message_event_shown($definition, false)) {
			$post += shop_off_automatic_messages_test_posted(pg_whatsapp_message_event_hidden_fields($event));
		}
	}

	$decision = pg_whatsapp_message_settings_decide($post + array('wa_msg_queue_taken_template' => 'queue|tr'), $before, array());
	pg_assert_same(array(), $decision['marks']);
	pg_assert_same($before, $decision['events']);
	pg_assert_false($decision['changed']);

	$decision = pg_whatsapp_message_settings_decide($post, $before, array());
	pg_assert_same('', $decision['events']['queue_taken']['template'], 'a shown event follows the post');
	pg_assert_same($before['order_received'], $decision['events']['order_received']);
	pg_assert_true($decision['changed']);
}

function test_shop_off_automatic_messages_templates_tab()
{
	$definitions = pg_sms_message_events();
	$rows = pg_messages_template_sms_rows($definitions, array(), false, false, array(), false);
	pg_assert_same(array('signin_code'), array_column($rows, 'event'));

	$rows = pg_messages_template_sms_rows($definitions, array(), false, false, array(), true);
	pg_assert_true(in_array('order_received', array_column($rows, 'event'), true));
}

// The count on the WhatsApp card's row is of the events the card shows.
function test_shop_off_automatic_messages_whatsapp_count()
{
	pg_assert_contains('pg_whatsapp_message_event_shown(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/contact.php'));
}
