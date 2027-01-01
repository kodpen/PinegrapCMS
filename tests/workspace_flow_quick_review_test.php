<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ready recipes that thank for an order and ask for a review
 * (includes/workspace/flow_quick.php): what each starts on and sends, the
 * older flow that counts its days from the order, and the note a card gives
 * beside a live flow that already writes to the customer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_flow_quick_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_automatic.php');

/** The recipe made a graph as the dialog sends it, on its own start. */
function flow_quick_review_test_graph($key)
{
	$catalogue = ws_flow_quick_test_catalogue();

	foreach ($catalogue['recipes'] as $recipe) {
		if ($recipe['key'] === $key) {
			return ws_flow_quick_graph($catalogue, array('start' => $recipe['fits'][0], 'steps' => $recipe['steps']))['graph'];
		}
	}

	return null;
}

/** The flow the recipe of one start made: thanks, a wait, the review. */
function flow_quick_review_test_old($wait = array())
{
	$mail = function ($purpose) {
		return array('kind' => 'email', 'config' => array('recipient' => 'record_person', 'purpose' => $purpose, 'subject' => 'S', 'body' => 'B'));
	};

	return ws_flow_quick_graph(ws_flow_quick_test_catalogue(), array('start' => 'event:order.created', 'steps' => array(
		$mail('info'),
		array('kind' => 'delay', 'config' => $wait + array('mode' => 'for', 'amount' => 7, 'unit' => 'days')),
		$mail('marketing'),
	)))['graph'];
}

function test_flow_quick_review_recipes()
{
	$thank = flow_quick_review_test_graph('thank_order');
	$ask = flow_quick_review_test_graph('ask_review');

	pg_assert_same(array('event', 'email'), array_column($thank['nodes'], 'kind'), 'the thanks are one e-mail');
	pg_assert_same('order.created', $thank['nodes'][0]['config']['event']);
	pg_assert_same('info', $thank['nodes'][1]['config']['purpose']);

	pg_assert_same(array('event', 'delay', 'email'), array_column($ask['nodes'], 'kind'));
	pg_assert_same('order.delivered', $ask['nodes'][0]['config']['event'], 'the days are counted from the delivery');
	pg_assert_same(array(7, 'days'), array((int) $ask['nodes'][1]['config']['amount'], $ask['nodes'][1]['config']['unit']));
	pg_assert_same('marketing', $ask['nodes'][2]['config']['purpose']);

	$keys = array_column(ws_flow_quick_test_catalogue()['recipes'], 'key');
	pg_assert_false(in_array('thank_then_review', $keys, true), 'the one that asked from the order is offered no more');
}

function test_flow_quick_review_after_order_days()
{
	pg_assert_same(7, ws_flow_quick_after_order_days(flow_quick_review_test_old()));
	pg_assert_same(10, ws_flow_quick_after_order_days(flow_quick_review_test_old(array('amount' => 10))), 'the days the shop chose');
	pg_assert_same(0, ws_flow_quick_after_order_days(flow_quick_review_test_old(array('unit' => 'hours'))));
	pg_assert_same(0, ws_flow_quick_after_order_days(flow_quick_review_test_graph('thank_order')));
	pg_assert_same(0, ws_flow_quick_after_order_days(flow_quick_review_test_graph('ask_review')), 'a wait after the delivery');
	pg_assert_same(0, ws_flow_quick_after_order_days(array()));
}

function test_flow_quick_review_overlaps()
{
	$recipes = ws_flow_quick_test_catalogue()['recipes'];
	$notes = function ($status, $graph) use ($recipes) {
		$rows = ws_flow_quick_overlaps($recipes, array(array('id' => 4, 'name' => 'Old one', 'status' => $status)), array(4 => $graph));

		return array_filter(array_column($rows, 'note', 'key'));
	};

	pg_assert_same(array(), array_filter(array_column(ws_flow_quick_overlaps($recipes, array(), array()), 'note')), 'a new shop reads no note');

	$old = $notes('live', flow_quick_review_test_old());
	pg_assert_same(array('thank_order', 'ask_review'), array_keys($old));
	pg_assert_contains('“Old one” already writes to the customer when an order is placed', $old['thank_order']);
	pg_assert_contains('again 7 days after the order', $old['ask_review']);

	pg_assert_same(array(), $notes('paused', flow_quick_review_test_old()), 'a paused flow writes to nobody');
	pg_assert_same(array('thank_order'), array_keys($notes('live', flow_quick_review_test_graph('thank_order'))));
	$asks = array_keys($notes('live', flow_quick_review_test_graph('ask_review')));
	sort($asks);
	pg_assert_same(array('ask_review', 'review_due'), $asks, 'both recipes that ask for a review');
	pg_assert_same(array(), $notes('live', flow_quick_review_test_graph('approve_order')), 'an e-mail after an approval thanks nobody');
}

function test_flow_quick_review_cards()
{
	$html = pg_messages_recipes_html(array(array('key' => 'ask_review', 'title' => 'Ask', 'icon' => 'bi-star', 'steps' => array(), 'help' => 'Waits <b>', 'note' => 'Twice & more')));

	pg_assert_contains('Waits &lt;b&gt;', $html);
	pg_assert_contains('Twice &amp; more', $html);

	$plain = pg_messages_recipes_html(array(array('key' => 'win_back', 'title' => 'Back', 'icon' => 'bi-x', 'steps' => array())));
	pg_assert_false(strpos($plain, 'pg-text-2 fg-body') || substr_count($plain, 'pg-text-2') > 1, 'a recipe with nothing to say draws no empty line');
}
