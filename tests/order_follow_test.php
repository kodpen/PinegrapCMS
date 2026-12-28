<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order that follows another (includes/fn/order_follow.php): the pieces
 * whose form answers go along, the delivery method it falls back to, the
 * address that taxes a line and what its completion leaves out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow.php');

function test_order_follow_pieces_go_along_under_new_numbers()
{
	pg_assert_same(array(1 => 1, 2 => 2), pg_order_follow_pieces(null, 2));
	pg_assert_same(array(1 => 1), pg_order_follow_pieces(null, 0));
	pg_assert_same(array(3 => 1), pg_order_follow_pieces(array(3), 1));
	pg_assert_same(array(2 => 1, 4 => 2), pg_order_follow_pieces(array('2', 4, 4, 0, -1), 2));
	pg_assert_same(array(2 => 1), pg_order_follow_pieces(array(2, 3), 1), 'no more forms than pieces');
	pg_assert_same(array(), pg_order_follow_pieces(array(), 2), 'none chosen, none copied');
}

function test_order_follow_takes_the_cheapest_method_with_a_known_price()
{
	pg_assert_same(0, pg_order_follow_cheapest_method(array()));
	pg_assert_same(4, pg_order_follow_cheapest_method(array(
		array('id' => 2, 'cost' => 900), array('id' => 3), array('id' => 4, 'cost' => '0'), array('id' => 5, 'cost' => 0), array('id' => 6, 'cost' => ''),
	)));
}

function test_order_follow_line_is_taxed_where_it_was_delivered()
{
	$first = array(
		'order'      => array('billing_country' => 'US', 'billing_state' => 'TX'),
		'recipients' => array(7 => array('country' => 'US', 'state' => 'OR')),
	);

	pg_assert_same(array('US', 'OR'), pg_order_follow_place($first, 7));
	pg_assert_same(array('US', 'TX'), pg_order_follow_place($first, 0), 'nothing is sent: the billing address');
	pg_assert_same(array('US', 'TX'), pg_order_follow_place($first, 8), 'a recipient that is gone');
}

function test_order_follow_is_no_new_sale()
{
	foreach (pg_order_follow_kinds() as $kind) {
		$left_out = pg_order_follow_leaves_out($kind);

		foreach (array('order_campaigns', 'abandoned_campaigns', 'ad_conversion', 'experiment') as $part) {
			pg_assert_true(in_array($part, $left_out, true), $kind . ' leaves out ' . $part);
		}

		foreach (array('messages', 'new_order', 'receipt', 'product_campaigns', 'private_access', 'products') as $part) {
			pg_assert_same($kind !== 'exchange', in_array($part, $left_out, true), $kind . ': ' . $part);
		}
	}
}

function test_order_follow_every_part_left_out_is_asked_by_the_completion()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

	foreach (pg_order_follow_leaves_out('resend_lost') as $part) {
		if ($part !== 'products') {
			pg_assert_contains("in_array('" . $part . "', ", $source);
		}
	}
}

function test_order_follow_gives_nothing_a_second_time()
{
	$line = array('order_item_id' => '5', 'product_id' => '9', 'quantity' => '2', 'inventory' => '1', 'reward_points' => '40',
		'membership_renewal' => '365', 'grant_private_access' => '1', 'gift_card' => '1', 'contact_group_id' => '3', 'email_page' => '12',
		'submit_form' => '1', 'add_comment' => '1', 'reservations' => '1');

	pg_assert_same(array($line), pg_order_follow_lines_given(array($line), pg_order_follow_leaves_out('exchange')));

	$sent = pg_order_follow_lines_given(array($line), pg_order_follow_leaves_out('resend_lost'))[0];
	pg_assert_same(array('5', '9', '2', '1'), array($sent['order_item_id'], $sent['product_id'], $sent['quantity'], $sent['inventory']), 'the goods leave the stock');

	foreach (array('reward_points', 'membership_renewal', 'grant_private_access', 'gift_card', 'contact_group_id', 'email_page', 'submit_form', 'add_comment', 'reservations') as $column) {
		pg_assert_same(0, $sent[$column], $column);
	}

	pg_assert_true(!array_key_exists('gives_tickets', $sent), 'a column the schema lacks is not made up');
}
