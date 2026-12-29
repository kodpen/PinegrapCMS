<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how many of a line a customer may ask back while the order goes
 * in parts (includes/fn/return_sent.php): at most what was sent, less what
 * returns and refunds by lines took, staff not limited but told, and what
 * both order pages say.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_sent.php');

// What the stories of helpers/returns_only_sent_run.php left.
function returns_only_sent_test_run($story)
{
	static $out = null;

	if ($out === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/returns_only_sent_run.php') . ' 2>&1');
		$at = strpos($text, '@@RESULT@@');
		pg_assert_true($at === 0, 'the stories run without a word: ' . substr($text, 0, 600));
		$out = json_decode(substr($text, $at + 10), true);
	}

	return $out[$story];
}

function returns_only_sent_test_left($box, $lid, $ribbon)
{
	return array(11 => $box, 12 => $lid, 13 => $ribbon);
}

function test_returns_only_sent_customer_is_offered_what_left()
{
	pg_assert_same(returns_only_sent_test_left(36, 0, 2), returns_only_sent_test_run('part'), '36 of 60 sent, the lids wait, the other address says nothing');
	pg_assert_same(returns_only_sent_test_left(60, 4, 2), returns_only_sent_test_run('part_staff'), 'staff are not limited');
	pg_assert_same(array('36 of 60 sent', '0 of 4 sent', ''), returns_only_sent_test_run('told'), 'they are told');
}

// A pre-order sold at the counter: a unit that was not handed over cannot
// come back, whoever records it.
function test_returns_only_sent_counter_preorder()
{
	foreach (array('counter' => 36, 'counter_none' => 0, 'counter_all' => 60) as $story => $box) {
		$left = returns_only_sent_test_left($box, 4, 2);
		pg_assert_same(array($left, $left), returns_only_sent_test_run($story), $story);
	}
}

function test_returns_only_sent_the_server_refuses_more()
{
	pg_assert_same(array(false, 'Box: at most 36 can be returned. So far 36 of 60 were sent.', 0), returns_only_sent_test_run('ask_40'));
	pg_assert_same(array(false, 'Lid has not been sent yet, so it cannot be returned.', 0), returns_only_sent_test_run('ask_unsent'));
	pg_assert_same(array(true, '', 36), returns_only_sent_test_run('ask_36'));
	pg_assert_same(array(true, '', 40), returns_only_sent_test_run('staff_40'), 'staff may record more than was sent');
	pg_assert_same(array(true, '', 40), returns_only_sent_test_run('api_40'), 'an app records for the shop');
	pg_assert_same(false, returns_only_sent_test_run('app_41')[0], 'an app held to the customer\'s rules');
	pg_assert_same(array(true, '', 40), returns_only_sent_test_run('sent_meanwhile'), 'the rest left before the request came');
	pg_assert_same(array(false, 'Box: at most 6 can be returned. So far 36 of 60 were sent.', 30), returns_only_sent_test_run('held_meanwhile'), 'asked again under the lock');
}

function test_returns_only_sent_no_limit_where_nothing_is_known()
{
	pg_assert_same(returns_only_sent_test_left(60, 4, 2), returns_only_sent_test_run('nothing_recorded'), 'a shop that records nothing');
	pg_assert_same(returns_only_sent_test_left(60, 4, 2), returns_only_sent_test_run('all_zero'), 'no unit of the address is recorded as sent');
	pg_assert_same(returns_only_sent_test_left(36, 4, 2), returns_only_sent_test_run('old'), 'of the lids of an old order nobody knows');
	pg_assert_same(returns_only_sent_test_left(60, 4, 2), returns_only_sent_test_run('tracked'), 'a tracking number alone: all of the address left');
	pg_assert_same(returns_only_sent_test_left(36, 4, 2), returns_only_sent_test_run('tracked_typed'), 'the typed quantity goes before the number');
	pg_assert_same(returns_only_sent_test_left(60, 4, 1), returns_only_sent_test_run('other_address'), 'each address by itself');
}

function test_returns_only_sent_a_piece_is_taken_off_once()
{
	pg_assert_same(21, returns_only_sent_test_run('held')[11], '36 less an open return and a paid one; a rejected one holds nothing');
	pg_assert_same(36, returns_only_sent_test_run('refunded_unsent')[11], 'the refunded ones never left');
	pg_assert_same(30, returns_only_sent_test_run('refunded_sent_too')[11], 'six of the refunded ones had been sent');
	pg_assert_same(30, returns_only_sent_test_run('recorded_same')[11], 'a return recorded with 0 names the same six');
	pg_assert_same(26, returns_only_sent_test_run('paid_beside')[11], 'one that paid money names others');
	pg_assert_same(36, returns_only_sent_test_run('tracked_refunded_before')[11], 'refunded before the parcel left: never sent, taken off once');
	pg_assert_same(36, returns_only_sent_test_run('tracked_refunded_after')[11], 'refunded after it left');
	pg_assert_true(returns_only_sent_test_run('queries') <= 14, 'one reading for the order, not one a line: ' . returns_only_sent_test_run('queries'));
}

function test_returns_only_sent_left_never_below_zero()
{
	pg_assert_same(0, pg_return_sent_left(60, 36, 40, array()), 'staff recorded more than was sent');
	pg_assert_same(0, pg_return_sent_left(60, 0, 0, array()));
	pg_assert_same(60, pg_return_sent_left(60, null, 0, array()));
	pg_assert_same(1, pg_return_sent_left(1, 1, 0, array('paid' => 1)), 'refunded, then given back to the customer: free again');
}

// Goods given back before the parcel was packed: with a tracking number alone
// the whole line may read as sent.
function test_returns_only_sent_what_a_refund_by_lines_took()
{
	pg_assert_same(2, pg_return_sent_left(3, 3, 0, array('screen' => 1)));
	pg_assert_same(2, pg_return_sent_left(3, 2, 0, array('screen' => 1)), 'the unsent one was refunded');
	pg_assert_same(2, pg_return_sent_left(3, null, 0, array('screen' => 1)), 'nothing recorded as sent');
}

function returns_only_sent_test_line(array $line)
{
	return $line + array('id' => 11, 'name' => 'Box', 'quantity' => 60, 'returnable' => 0, 'held' => 0, 'gift_card' => false, 'sent' => null, 'refunded' => 0);
}

function test_returns_only_sent_says_why_nothing_is_left()
{
	pg_assert_same('Not sent yet', pg_return_none_text(returns_only_sent_test_line(array('sent' => 0))));
	pg_assert_same('Already in a return', pg_return_none_text(returns_only_sent_test_line(array('sent' => 36, 'held' => 36))));
	pg_assert_same('Already refunded', pg_return_none_text(returns_only_sent_test_line(array('refunded' => 60))));
	pg_assert_same('Gift cards cannot be returned', pg_return_none_text(returns_only_sent_test_line(array('gift_card' => true, 'sent' => 0))));
	pg_assert_same('Already in a return', pg_return_none_text(array('id' => 1, 'returnable' => 0)), 'a line that says no more');
}

// Both order pages: the classic form and the designed one, also when the
// design was saved before.
function test_returns_only_sent_both_order_pages_say_it()
{
	require_once(__DIR__ . '/widget_default_parts_order_forms_test.php');

	$deliveries = array(array('ship_to_id' => 9, 'label' => 'Ann', 'deadline' => '', 'shipping' => '', 'lines' => array(
		returns_only_sent_test_line(array('returnable' => 36, 'sent' => 36)),
		returns_only_sent_test_line(array('id' => 12, 'name' => 'Lid', 'quantity' => 4, 'sent' => 0)),
		returns_only_sent_test_line(array('id' => 13, 'name' => 'Cup', 'quantity' => 1, 'sent' => 1, 'held' => 1)),
	)));
	$classic = _pof_visible(pg_return_form_html($deliveries, array('action' => '/x', 'token' => '', 'order_id' => 5, 'send_to' => '/')));

	pg_assert_contains('Box 36 of 60 sent 60', $classic);
	pg_assert_contains('Lid 0 of 4 sent 4 Not sent yet', $classic);
	pg_assert_contains('Cup 1 Already in a return', $classic, 'all sent: no sentence');

	$rows = pg_sw_list_order_return_form_rows($deliveries)['order.return_delivery_lines'][9];
	pg_assert_same(array('', 'Not sent yet', ''), array_column($rows, '__return_item_none'));
	pg_assert_contains('36 of 60 sent', $rows[0]['__return_item_pieces_html']);
}

function test_returns_only_sent_a_design_saved_before_says_it_too()
{
	$list = array('type' => 'loop_area', 'props' => array('source' => 'order.return_delivery_lines'), 'children' => array(
		pg_sw_part_el('tr', '', 'Product', array(), array(pg_sw_part_order_return_qty_cell())),
	));

	pg_sw_order_return_form_wire($list, array('action' => '/x', 'token' => '', 'order_id' => 5, 'send_to' => '/'));
	$cell = $list['children'][0]['children'][0]['children'];
	$held = $cell[2]['props'];
	$none = $cell[3]['props'];

	pg_assert_same('Already in a return', $held['text'], 'the design keeps its words');
	pg_assert_same(array('__return_item_none', 'empty'), array($held['_bindings']['show_if_3'], $held['_bindParams']['show_if_3']['op']));
	pg_assert_same(array('__return_item_none', '__return_item_none', $held['cssClass']), array($none['_bindings']['text'], $none['_bindings']['show_if'], $none['cssClass']));

	pg_sw_order_return_form_wire($list, array('action' => '/x', 'token' => '', 'order_id' => 5, 'send_to' => '/'));
	pg_assert_same(4, count(array_filter($list['children'][0]['children'][0]['children'], function ($c) { return $c['props']['tag'] === 'span' || $c['props']['tag'] === 'input'; })), 'put in once');
}

function test_returns_only_sent_staff_are_told_on_the_return()
{
	pg_assert_same('', pg_return_sent_beyond_text(array(returns_only_sent_test_line(array('sent' => 36, 'held' => 36)))));
	pg_assert_same('', pg_return_sent_beyond_text(array(returns_only_sent_test_line(array('held' => 60)))), 'nothing recorded');
	pg_assert_contains('More items are in returns than were sent', pg_return_sent_beyond_text(array(returns_only_sent_test_line(array('sent' => 36, 'held' => 40)))));
	pg_assert_same('', pg_return_sent_beyond_text(array(returns_only_sent_test_line(array('sent' => 36, 'held' => 40))), false), 'no word of a refund the order\'s screen does not have');

	foreach (array('add_return.php', 'view_return.php') as $screen) {
		pg_assert_contains('pg_return_sent_html(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
	}
}

// A product without the right of withdrawal (includes/fn/return_exempt.php).
function test_returns_only_sent_a_line_without_the_right_needs_a_fault()
{
	$run = 'returns_only_sent_test_run';
	$why = 'No right of withdrawal for Lid: Made to order or personalised. It can be returned if it arrived damaged, is faulty, is the wrong item or is not as described.';

	pg_assert_same(returns_only_sent_test_left(60, 4, 2), $run('exempt_left'), 'still offered');
	pg_assert_same(array(array(11 => '', 12 => 'made_to_order', 13 => ''), array(11 => '', 12 => '', 13 => '')), $run('exempt_read'), 'not read for staff');
	pg_assert_same(array(false, $why, 0), $run('exempt_mind'));
	pg_assert_same(array(false, $why, 0), $run('exempt_mind_beside'), 'beside goods that may go back');
	pg_assert_same(array(true, '', 1), $run('exempt_mind_other_line'));
	pg_assert_same(array(true, '', 2), $run('exempt_fault'));
	pg_assert_same(array(false, true), $run('exempt_app'), 'an app held to the customer\'s rules, one that records for the shop');
	pg_assert_same(array(true, '', 1), $run('exempt_staff'));
	pg_assert_same(true, $run('exempt_gone'), 'a deleted product\'s line keeps the right');
	pg_assert_contains('A donation or a payment on an account, not a purchase', $run('exempt_donation'));
	pg_assert_same(array(true, '', 1), $run('exempt_purchase'), 'marked as a purchase: the buyer has the right');
}
