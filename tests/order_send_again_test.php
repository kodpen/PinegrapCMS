<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Send again" on View Order: what may be sent again and how many,
 * what a sent form is refused for, one order however often it is sent, and
 * the lines that name the orders to each other.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_send_again.php');

function order_send_again_test_run()
{
	static $out = null;

	if ($out === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_send_again_run.php') . ' 2>&1');
		$at = strpos($text, '@@RESULT@@');
		$out = ($at === false) ? null : json_decode(substr($text, $at + 10), true);
		pg_assert_true(is_array($out), 'the helper ran: ' . substr($text, 0, 800));
		pg_assert_same('', trim(substr($text, 0, (int) $at)), 'without a warning');
	}

	return $out;
}

function order_send_again_test_deliveries()
{
	$line = array('code' => 'C', 'why' => '', 'ship_to_id' => 3, 'sent' => null);

	return array(3 => array('most' => 5, 'address' => array(), 'lines' => array(
		7 => array('id' => 7, 'name' => 'Cup', 'quantity' => 3, 'most' => 3, 'forms' => 3, 'texts' => array(1 => 'Ada', 2 => 'Bob')) + $line,
		8 => array('id' => 8, 'name' => 'Plate', 'quantity' => 2, 'most' => 2, 'forms' => 1) + $line,
		9 => array('id' => 9, 'name' => 'Bowl', 'quantity' => 1, 'most' => 0, 'forms' => 0, 'why' => 'Not sent yet') + $line)));
}

function order_send_again_test_check(array $sent)
{
	return pg_order_send_again_check($sent + array('send_again_ship_to' => '3', 'send_again_kind' => 'resend_lost'), order_send_again_test_deliveries());
}

function test_order_send_again_refuses_orders_nobody_can_send_from_here()
{
	$order = array('status' => 'complete', 'type' => 'ecommerce', 'billing_email_address' => 'a@example.com', 'billing_first_name' => 'Ada');
	pg_assert_same('', pg_order_send_again_refusal($order, false));
	pg_assert_same('', pg_order_send_again_refusal(array('status' => 'exported') + $order, false));
	pg_assert_true(pg_order_send_again_refusal($order, true) !== '', 'a marketplace package');
	pg_assert_true(pg_order_send_again_refusal(array('type' => 'marketplace') + $order, false) !== '', 'a marketplace order');

	foreach (array('incomplete', 'cancelled', '') as $status) {
		pg_assert_true(pg_order_send_again_refusal(array('status' => $status) + $order, false) !== '', $status);
	}
}

function test_order_send_again_takes_at_most_what_was_sent()
{
	$line = array('gift_card' => false, 'ticket' => false, 'quantity' => 3, 'sent' => null, 'refunded' => 0, 'goods_left' => true);
	pg_assert_same(3, pg_order_send_again_most($line)['most'], 'nobody counted, the parcel left');
	pg_assert_same(2, pg_order_send_again_most(array('refunded' => 1) + $line)['most'], 'one was paid back');
	pg_assert_same(0, pg_order_send_again_most(array('goods_left' => false) + $line)['most'], 'still in the shop');
	pg_assert_same(1, pg_order_send_again_most(array('sent' => 1) + $line)['most'], 'one was sent');
	pg_assert_same(3, pg_order_send_again_most(array('sent' => 9) + $line)['most'], 'never more than ordered');
	pg_assert_same('Not sent yet', pg_order_send_again_most(array('sent' => 0) + $line)['why']);

	foreach (array('gift_card', 'ticket') as $code) {
		$got = pg_order_send_again_most(array($code => true) + $line);
		pg_assert_same(0, $got['most'], $code);
		pg_assert_true($got['why'] !== '', $code . ' says why');
	}
}

function test_order_send_again_reads_the_quantities()
{
	$got = order_send_again_test_check(array('send_again_qty' => array(7 => '', 8 => '2', 9 => '0')));
	pg_assert_same(array(), $got['errors']);
	pg_assert_same(array(array('order_item_id' => 8, 'quantity' => 2, 'pieces' => null)), $got['lines']);

	foreach (array(array(8 => '3'), array(8 => '-1'), array(8 => '1.5'), array(8 => 'two'), array(9 => '1'), array(99 => '1'), array(8 => array('1')), array(), 'x') as $quantities) {
		$got = order_send_again_test_check(array('send_again_qty' => $quantities));
		pg_assert_true(isset($got['errors']['send_again_qty']), json_encode($quantities));
	}

	pg_assert_true(isset(order_send_again_test_check(array('send_again_ship_to' => '4', 'send_again_qty' => array(8 => '1')))['errors']['send_again_ship_to']), 'another order\'s delivery');
}

function test_order_send_again_asks_which_pieces()
{
	pg_assert_same(array(2), order_send_again_test_check(array('send_again_qty' => array(7 => '1'), 'send_again_piece' => array(7 => array('2'))))['lines'][0]['pieces']);
	pg_assert_same(array(1, 2, 3), order_send_again_test_check(array('send_again_qty' => array(7 => '3')))['lines'][0]['pieces'], 'all of them need no tick');
	$ticks = order_send_again_test_check(array('send_again_qty' => array(7 => ''), 'send_again_piece' => array(7 => array('1', '3'))));
	pg_assert_same(array('order_item_id' => 7, 'quantity' => 2, 'pieces' => array(1, 3)), $ticks['lines'][0], 'the ticks are the quantity');

	foreach (array(array(), array('1'), array('1', '4')) as $pieces) {
		$got = order_send_again_test_check(array('send_again_qty' => array(7 => '2'), 'send_again_piece' => array(7 => $pieces)));
		pg_assert_true(isset($got['errors']['send_again_qty']), json_encode($pieces));
	}
}

function test_order_send_again_needs_a_reason()
{
	$sent = array('send_again_qty' => array(8 => '1'));
	pg_assert_true(isset(order_send_again_test_check($sent + array('send_again_kind' => 'exchange'))['errors']['send_again_kind']), 'an exchange is not made here');
	pg_assert_true(isset(order_send_again_test_check($sent + array('send_again_kind' => 'resend_other', 'send_again_note' => ' '))['errors']['send_again_note']));
	pg_assert_true(isset(order_send_again_test_check($sent + array('send_again_kind' => 'resend_other', 'send_again_note' => str_repeat('ş', 501)))['errors']['send_again_note']));
	pg_assert_same('Wet box', order_send_again_test_check($sent + array('send_again_kind' => 'resend_other', 'send_again_note' => "Wet\n box"))['note']);
	pg_assert_same('', order_send_again_test_check($sent + array('send_again_note' => 'left over'))['note'], 'only another reason has words');

	foreach (array_keys(pg_order_send_again_reasons()) as $kind) {
		pg_assert_true(strlen($kind) <= 16, $kind . ' fits orders.follows_kind');
	}
}

function test_order_send_again_makes_one_order_at_no_price()
{
	$out = order_send_again_test_run();
	pg_assert_same(array(array(), 'checked', 0, false, array(array('product_id' => 8, 'quantity' => 1)), array('lock', 'unlock')), array($out['checked']['errors'], $out['checked']['code'], $out['checked']['order_id'], $out['checked']['mailed'], $out['checked']['lines'], $out['checked']['did']), 'a check alone writes, mails and logs nothing');
	pg_assert_same(array('', 'busy', 'refused', 'failed'), array($out['made']['code'], $out['busy']['code'], $out['marketplace']['code'], $out['not_written']['code']));
	pg_assert_same(50, $out['made']['order_id']);
	pg_assert_true($out['made']['mailed']);
	pg_assert_same(array('write', 'resend_broken', array(array('item' => 7, 'product_id' => 8, 'product_name' => 'CUP', 'quantity' => 1, 'pieces' => null, 'price' => 0, 'tax_total' => 0, 'rate' => 20)), array()), $out['made']['did'][1]);
	pg_assert_same('complete 50 {"subtotal":0,"discount":0,"tax":0,"shipping":0,"total":0,"due":0}', $out['made']['did'][2]);
	pg_assert_same('unlock', $out['made']['did'][3], 'the lock is given back before the mail');
	pg_assert_same(0, $out['twice']['order_id'], 'a second press makes none');
	pg_assert_same(50, $out['twice']['before'], 'and names the first');
	pg_assert_same(array('lock', 'unlock'), $out['twice']['did']);
	pg_assert_same(50, $out['no_locks']['order_id'], 'a server without named locks');
}

function test_order_send_again_refuses_on_the_server_too()
{
	$out = order_send_again_test_run();

	foreach (array('marketplace', 'cancelled', 'busy', 'no_state', 'no_zip', 'no_country') as $story) {
		pg_assert_same(0, $out[$story]['order_id'], $story);
		pg_assert_true((bool) $out[$story]['errors'], $story . ' says why');
		pg_assert_same(array(), array_values(array_filter($out[$story]['did'], 'is_array')), $story . ' writes nothing');
	}

	pg_assert_same(0, $out['not_completed']['order_id']);
	pg_assert_true(in_array('remove 50', $out['not_completed']['did'], true), 'an order left incomplete is taken back');
	pg_assert_same(0, $out['not_written']['order_id']);
	pg_assert_true((bool) $out['not_written']['errors']);
	pg_assert_same(array(), array_values(preg_grep('/^(complete|remove)/', array_filter($out['not_written']['did'], 'is_string'))));
	pg_assert_same(false, $out['not_completed']['mailed'], 'nobody is told of an order that was not made');
}

function test_order_send_again_writes_a_changed_address()
{
	$out = order_send_again_test_run();
	$to = function ($story) use ($out) {
		return array_values(array_filter($out[$story]['did'], 'is_array'))[0][3][3] ?? array();
	};
	pg_assert_same(array(), $to('same_address'), 'the same address is no change');
	pg_assert_same('CA', $to('moved')['state'], 'a state by its name is stored as its code');
	pg_assert_same(4, $to('moved')['shipping_method_id']);
	pg_assert_same(0, $to('moved')['address_verified']);
	pg_assert_same(0, $to('two_methods')['shipping_method_id'], 'no method carries both products');
	pg_assert_same(50, $out['stateless']['order_id'], 'a country without states');
}

function test_order_send_again_keeps_the_reason_for_staff()
{
	$out = order_send_again_test_run();
	pg_assert_same(50, $out['no_mail']['order_id'], 'a broken mail leaves the order');
	pg_assert_same(false, $out['no_mail']['mailed']);
	pg_assert_true(strpos(json_encode($out['no_mail']['did']), 'Another reason: Crushed by the van') !== false);
	pg_assert_true(in_array('staff note 50 Crushed by the van', $out['no_mail']['did'], true), 'the words stand on the new order');
	pg_assert_true(strpos(json_encode($out['not_completed']['did']), 'staff note') === false);
	pg_assert_true(strpos($out['body'], '2 × Cup &lt;b&gt;') !== false);
	pg_assert_true(strpos($out['body'], '&lt;Ada&gt;') !== false);
	pg_assert_true(strpos($out['body'], '<a ') === false, 'no link without an address');
}

function test_order_send_again_names_the_orders_to_each_other()
{
	$first = array('id' => 5, 'order_number' => '1001');
	$got = pg_order_follow_lines(array('follows_order_id' => '5', 'follows_kind' => 'resend_lost'), $first, array());
	pg_assert_same(array('Sent again for order <a href="view_order.php?id=5">#1001</a> (Lost on the way)'), $got);
	pg_assert_true(strpos(pg_order_follow_lines(array('follows_order_id' => '5', 'follows_kind' => 'exchange'), $first, array())[0], 'Exchange for order ') === 0);
	pg_assert_true(strpos(pg_order_follow_lines(array('follows_order_id' => '5', 'follows_kind' => 'exchange'), null, array())[0], '<a ') === false, 'a deleted order has no link');
	pg_assert_same(2, count(pg_order_follow_lines(array(), null, array(
		array('id' => 6, 'order_number' => '1002', 'follows_kind' => 'exchange'), array('id' => 7, 'order_number' => '1003', 'follows_kind' => 'resend_other')))));
	pg_assert_same(array(), pg_order_follow_lines(array('follows_order_id' => '0'), null, array()));
}

function test_order_send_again_dialog_reopens_as_it_was_sent()
{
	$html = pg_order_send_again_line_html(order_send_again_test_deliveries()[3]['lines'][7], '"2', array(2));
	pg_assert_true(strpos($html, 'value="&quot;2"') !== false);
	pg_assert_same(1, substr_count($html, ' checked'));
	pg_assert_true(strpos(pg_order_send_again_line_html(order_send_again_test_deliveries()[3]['lines'][9], '', array()), ' disabled>') !== false);
}

function test_order_send_again_says_what_is_in_stock()
{
	$part = function ($id, $each, $stock) {
		return array('product_id' => $id, 'name' => 'P' . $id, 'each' => $each, 'stock' => $stock);
	};

	pg_assert_same(null, pg_order_send_again_stock(array($part(1, 1, null))), 'not counted');
	pg_assert_same(0, pg_order_send_again_stock(array($part(1, 1, 0))));
	pg_assert_same(2, pg_order_send_again_stock(array($part(1, 1, 9), $part(2, 2, 5), $part(3, 1, null))), 'a set: what its scarcest part allows');
	pg_assert_same(0, pg_order_send_again_stock(array($part(1, 1, -3))), 'never below nothing');

	$line = order_send_again_test_deliveries()[3]['lines'][8];
	pg_assert_contains('In stock: 0', pg_order_send_again_line_html(array('stock_parts' => array($part(1, 1, 0))) + $line, '', array()), 'the dialog says that none is left');
	pg_assert_true(strpos(pg_order_send_again_line_html(array('stock_parts' => array($part(1, 1, null))) + $line, '', array()), 'In stock') === false, 'a product that is not counted has no figure');
}

function test_order_send_again_names_what_the_stock_does_not_cover()
{
	$short = function (array $wanted) {
		return pg_order_send_again_short($wanted);
	};
	$cup = array('product_id' => 1, 'name' => 'Cup', 'each' => 1, 'stock' => 3);
	$tea = array('product_id' => 2, 'name' => 'Tea', 'each' => 1, 'stock' => null);

	pg_assert_same(array(), $short(array(array('quantity' => 3, 'parts' => array($cup, $tea)))));
	pg_assert_same(array(1 => array('name' => 'Cup', 'stock' => 3)), $short(array(
		array('quantity' => 2, 'parts' => array($cup)), array('quantity' => 1, 'parts' => array(array('each' => 2) + $cup)))), 'alone and in a set, together more than there is');

	$out = order_send_again_test_run();
	pg_assert_same(array(8 => array('name' => 'CUP', 'stock' => 0)), $out['made']['short'], 'the press says it');
	pg_assert_same(array(), $out['checked']['short']);
}

function test_order_send_again_address_words_follow_the_country()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_send_again.php');

	pg_assert_contains("pg_address_labels_html(\$widths[\$column][1], (\$column === 'zip_code') ? 'zip' : \$column, 'send_again_address[country]', \$country)", $source, 'the labels');
	pg_assert_contains('label.firstChild.nodeValue = label.getAttribute(', $source, 'the mark of a required box stays');
}
