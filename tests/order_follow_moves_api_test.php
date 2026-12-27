<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * POST /returns/{id}/exchange-order and POST /orders/{id}/send-again: what a
 * rehearsal says, that no order is made twice or on sums nobody saw, and how
 * a refusal of the screens' functions is answered.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(__DIR__ . '/helpers/order_follow_moves_run.php');

use pg_follow_moves\run;

function test_order_follow_moves_exchange_rehearsal_then_order()
{
	pg_follow_moves\start(array('dry' => true));
	$said = pg_follow_moves\exchange(array('items' => array(array('order_item_id' => 7, 'product_id' => 20))));

	pg_assert_same(array('dry', 'created', 'order'), array_slice($said, 0, 3));
	pg_assert_same(array('14400:2400:0', 14400, 12000, 2400, 0, 'TRY'), array($said[3]['sums']['confirm_sums'], $said[3]['sums']['total'], $said[3]['sums']['paid_by_return'], $said[3]['sums']['buyer_pays'], $said[3]['sums']['buyer_gets_back'], $said[3]['sums']['currency']));
	pg_assert_same(array(
		array('product_id' => 8, 'name' => 'CUP', 'quantity' => 4, 'stock' => 3, 'leaves_stock' => 3),
		array('product_id' => 9, 'name' => 'PLATE', 'quantity' => 2, 'stock' => null, 'leaves_stock' => 0),
	), $said[3]['stock'], 'a set as its parts, never more than there is');
	pg_assert_same(array('kind' => 'order_receipt', 'to' => 'a***@example.com'), $said[3]['mail']);
	pg_assert_same(array(array(11, array('exchange_to_7' => '20'), '', 4, true)), run::$asked, 'only the sums are asked for');

	run::$receipt = '0';
	pg_assert_same(null, pg_follow_moves\exchange()[3]['mail']);

	pg_follow_moves\start();
	pg_assert_same(array(201, array('id' => 50, 'order_number' => '1050')), pg_follow_moves\exchange(array('confirm_sums' => '14400:2400:0')));
	pg_assert_same(array(array('Exchange order 1050 was made through the API by the application Depo (key pg_live_x).', 'admin')), run::$log);
}

function test_order_follow_moves_exchange_needs_the_sums_seen()
{
	foreach (array(array(), array('confirm_sums' => '100:0:0')) as $params) {
		pg_follow_moves\start();
		$said = pg_follow_moves\exchange($params);
		pg_assert_same(array(409, 'sums_not_confirmed', 'confirm_sums', 14400), array($said[0], $said[1], $said[2], $said[4]['sums']['total']));
		pg_assert_same(array(), run::$log);
	}
}

function test_order_follow_moves_exchange_is_made_once()
{
	pg_follow_moves\start(array('exchange' => array('id' => '40')));
	pg_assert_same(array(200, 40), array(pg_follow_moves\exchange()[0], pg_follow_moves\exchange()[1]['id']));
	pg_assert_same(array(), run::$asked, 'nothing is tried');

	// Made by another request while this one waited.
	pg_follow_moves\start(array('answer' => array('code' => 'refused', 'error' => 'made'), 'late' => array('id' => '41')));
	$said = pg_follow_moves\exchange(array('confirm_sums' => '14400:2400:0'));
	pg_assert_same(array(200, 41, array()), array($said[0], $said[1]['id'], run::$log));
}

function test_order_follow_moves_exchange_refusals()
{
	foreach (array('busy' => array(409, 'return_in_progress', null), 'refused' => array(409, 'exchange_refused', null), 'choice' => array(422, 'validation_failed', 'items'), 'failed' => array(500, 'server_error', null), 'not_found' => array(404, 'not_found', null)) as $code => $expected) {
		foreach (array(true, false) as $dry) {
			pg_follow_moves\start(array('dry' => $dry, 'answer' => array('code' => $code, 'error' => 'why')));
			pg_assert_same($expected, array_slice(pg_follow_moves\exchange(), 0, 3), $code);
		}
	}

	pg_follow_moves\start(array('refusal' => 'A marketplace order'));
	$said = pg_follow_moves\exchange(array('items' => array(array('order_item_id' => 99, 'product_id' => 8))));
	pg_assert_same(array(409, 'exchange_refused', 'A marketplace order'), array($said[0], $said[1], $said[5]), 'why, not the line');

	foreach (array(array('order_item_id' => 99, 'product_id' => 8), array('order_item_id' => 7), array('order_item_id' => 7, 'product_id' => -1), 'x') as $item) {
		pg_follow_moves\start();
		pg_assert_same(array(422, 'items', array()), array(pg_follow_moves\exchange(array('items' => array($item)))[0], pg_follow_moves\exchange(array('items' => array($item)))[2], run::$asked));
	}

	pg_assert_same(422, pg_follow_moves\exchange(array('items' => array(array('order_item_id' => 7, 'product_id' => 8), array('order_item_id' => 7, 'product_id' => null))))[0], 'a line once');
	pg_assert_same(array('exchange_to_7' => '0'), pg_follow_moves\api_return_exchange_posted(array(array('order_item_id' => 7, 'product_id' => null)), array(7 => array()))['posted'], 'money back');
	pg_assert_same(404, pg_follow_moves\exchange(array('id' => 12))[0]);
}

function test_order_follow_moves_send_again_rehearsal_then_order()
{
	pg_follow_moves\start(array('dry' => true));
	$said = pg_follow_moves\again(array('address' => array('line_1' => 'New Road 2', 'country' => 'TR')));

	pg_assert_same(array('dry', 'created', 'order', 5, 'resend_broken', 3, true, 0), array($said[0], $said[1], $said[2], $said[3]['follows_order_id'], $said[3]['follows_kind'], $said[3]['ship_to_id'], $said[3]['new_address'], $said[3]['buyer_pays']));
	pg_assert_same(array(5, 3), array($said[3]['stock'][0]['quantity'], $said[3]['stock'][0]['leaves_stock']), 'a cup alone and two sets of two');
	pg_assert_same(array('kind' => 'goods_sent_again', 'to' => 'a***@example.com'), $said[3]['mail']);
	pg_assert_same(true, run::$asked[0][1], 'only the check is asked for');

	$address = run::$asked[0][0]['send_again_address'];
	pg_assert_same(array('New Road 2', 'Austin', '', 'TR', '555'), array($address['address_1'], $address['city'], $address['state'], $address['country'], $address['phone_number']), 'what is left out stays, the state of another country does not');

	pg_follow_moves\start();
	$said = pg_follow_moves\again(array('items' => array(array('order_item_id' => 7, 'quantity' => 1, 'pieces' => array(2))), 'last_order_id' => 40));
	pg_assert_same(array(201, 50, true), array($said[0], $said[1]['id'], $said[1]['buyer_mailed']));
	pg_assert_same(array('send_again_seen' => 40, 'send_again_ship_to' => 3, 'send_again_qty' => array(7 => 1), 'send_again_piece' => array(7 => array(2)), 'send_again_kind' => 'resend_broken', 'send_again_note' => ''), run::$asked[0][0]);
	pg_assert_same('Order 1050, goods sent again, was made through the API by the application Depo (key pg_live_x).', run::$log[0][0]);
}

function test_order_follow_moves_send_again_refusals()
{
	$cases = array(
		array(array('order_id' => 0, 'before' => 40), array(409, 'order_already_follows', 'last_order_id', 40)),
		array(array('order_id' => 0), array(422, 'validation_failed', 'last_order_id', null)),
		array(array('order_id' => 0, 'code' => 'busy', 'errors' => array('_error' => 'x')), array(409, 'order_in_progress', null, null)),
		array(array('order_id' => 0, 'code' => 'refused', 'errors' => array('_error' => 'x')), array(409, 'order_not_sendable', null, null)),
		array(array('order_id' => 0, 'code' => 'failed', 'errors' => array('_error' => 'x')), array(500, 'server_error', null, null)),
		array(array('order_id' => 0, 'code' => '', 'errors' => array('send_again_qty' => 'x')), array(422, 'validation_failed', 'items', null)),
		array(array('order_id' => 0, 'code' => '', 'errors' => array('send_again_address' => 'x')), array(422, 'validation_failed', 'address', null)),
	);

	foreach ($cases as $case) {
		foreach (array(true, false) as $dry) {
			pg_follow_moves\start(array('dry' => $dry, 'answer' => $case[0] + array('code' => '')));
			pg_assert_same($case[1], array_slice(pg_follow_moves\again(), 0, 4));
			pg_assert_same(array(), run::$log);
		}
	}

	pg_follow_moves\start(array('deliveries' => 2));
	pg_follow_moves\again();
	pg_assert_same(0, run::$asked[0][0]['send_again_ship_to'], 'of two deliveries none is guessed');

	pg_follow_moves\start();
	pg_assert_same(array(422, 'address'), array(pg_follow_moves\again(array('address' => array('street' => 'x')))[0], pg_follow_moves\again(array('address' => array('city' => array())))[2]));
	pg_assert_same(404, pg_follow_moves\again(array('id' => 6))[0]);
	run::$ready = false;
	pg_assert_same(503, pg_follow_moves\again()[0]);
}

function test_order_follow_moves_routes()
{
	$found = 0;

	foreach (api_schema() as $route) {
		if (in_array($route['id'], array('orders.send_again', 'returns.exchange_order'), true)) {
			$found++;
			pg_assert_same(array('POST', 'orders:write', true, true), array($route['method'], $route['scope'], $route['moves_money'], $route['dry_run']), $route['id']);
			pg_assert_contains('Ask the person each time', $route['description']);
		}
	}

	pg_assert_same(2, $found);
}
