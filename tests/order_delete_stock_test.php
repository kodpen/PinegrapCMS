<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock of an order that is deleted
 * (includes/fn/order_delete_stock.php, delete_order.php): which orders hold
 * stock, the default, the list's question, the order screen's switch, and
 * that the units go back before the order's rows are gone.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_delete_stock.php');

function test_order_delete_stock_which_orders_hold_stock()
{
	pg_assert_true(pg_order_delete_holds_stock('complete'));
	pg_assert_true(pg_order_delete_holds_stock('exported'));
	pg_assert_false(pg_order_delete_holds_stock('incomplete'), 'a cart took nothing; its lines have no figure and would give their whole quantity');
	pg_assert_false(pg_order_delete_holds_stock('cancelled'), 'its cancel settled the units, also those it was told to keep');
	pg_assert_same(array('units' => 0, 'notes' => array()), pg_order_delete_stock_back(5, false), 'told to put nothing back');
}

function order_delete_stock_test_row($item, $taken, $asked, $each = 1)
{
	return array('item' => $item, 'each' => $each, 'inventory' => '1', 'stock_taken' => $taken, 'asked' => $asked);
}

function order_delete_stock_test_units($ordered, $sent, $known = true)
{
	return array('ordered' => $ordered, 'refunded' => 0, 'sent' => $sent, 'to_send' => $known ? $ordered - $sent : 0, 'known' => $known);
}

function test_order_delete_stock_offer_counts_units()
{
	$offer = pg_order_delete_stock_offer(array(order_delete_stock_test_row(1, '3', 3)), array(1 => order_delete_stock_test_units(3, 1)));
	pg_assert_same(array('held' => 3, 'here' => 2, 'sent' => array(1 => 1)), $offer, 'sent in part: the rest goes back');

	$offer = pg_order_delete_stock_offer(array(order_delete_stock_test_row(1, null, 3), order_delete_stock_test_row(2, '2', 2)), array(1 => order_delete_stock_test_units(3, 0, false), 2 => order_delete_stock_test_units(2, 0)));
	pg_assert_same(array(5, 2), array($offer['held'], $offer['here']), 'a line nobody can tell of counts as left');

	$offer = pg_order_delete_stock_offer(array(order_delete_stock_test_row(1, '4', 6, 2), order_delete_stock_test_row(1, '3', 3)), array(1 => order_delete_stock_test_units(3, 1)));
	pg_assert_same(array(7, 4), array($offer['held'], $offer['here']), 'a bundle: one of three sent took two cups and a mug, and the short sale is not given twice');

	$offer = pg_order_delete_stock_offer(array(array('inventory' => '0') + order_delete_stock_test_row(1, '4', 4)), array(1 => order_delete_stock_test_units(4, 0)));
	pg_assert_same(0, $offer['held'], 'an untracked product holds nothing');
}

function test_order_delete_stock_question_of_the_list()
{
	$sum = pg_order_delete_stock_sum(array(11 => array('held' => 3, 'here' => 1), 12 => array('held' => 2, 'here' => 0)));
	pg_assert_same(array('orders' => 2, 'held' => 5, 'here' => 1), $sum);

	$ask = pg_order_delete_bulk_question($sum);
	pg_assert_contains('2 of them still hold stock: 5 unit(s).', $ask['message']);
	pg_assert_contains('Nothing is put back in stock.', $ask['message'], 'the switch off');
	pg_assert_contains('1 unit(s) that have not left go back in stock. 4 unit(s) were sent', $ask['check']['message'], 'the switch on names both, in units');
	pg_assert_true($ask['check']['on'], 'the default');

	$ask = pg_order_delete_bulk_question(array('orders' => 1, 'held' => 2, 'here' => 0));
	pg_assert_same(null, $ask['check'], 'nothing here, nothing to switch');
	pg_assert_contains('nothing is put back in stock.', $ask['message']);

	$ask = pg_order_delete_bulk_question(array('orders' => 1, 'held' => 2, 'here' => 2));
	pg_assert_false(strpos($ask['check']['message'], 'stay out'), 'one kind only');

	$ask = pg_order_delete_bulk_question(pg_order_delete_stock_sum(array()));
	pg_assert_same(array('message' => 'WARNING: Selected orders will be permanently deleted.', 'check' => null), $ask, 'the question as it was');
}

function test_order_delete_stock_question_of_the_order()
{
	pg_assert_same(' data-confirm-content="Sure &quot;?&quot;"', pg_order_delete_button_attributes('Sure "?"', null), 'an order that holds nothing');

	$html = pg_order_delete_button_attributes('Sure.', array('held' => 3, 'here' => 2, 'sent' => array()));
	pg_assert_contains('data-confirm-check-on="1"', $html, 'on while units are here');
	pg_assert_contains('2 unit(s) that have not left go back in stock. 1 unit(s) were sent', $html);

	$html = pg_order_delete_button_attributes('Sure.', array('held' => 3, 'here' => 0, 'sent' => array()));
	pg_assert_false(strpos($html, 'data-confirm-check-on'), 'off when all left');
	pg_assert_contains('All 3 unit(s) this order took go back', $html, 'turned on for goods that came back');
}

function test_order_delete_stock_bulk_adds_up()
{
	$asked = array();
	$note = array('reason' => 'location_off', 'location_id' => 3, 'location_name' => 'Branch', 'units' => 2, 'products' => array(array('product_id' => 20, 'name' => 'MUG', 'quantity' => 2)));
	$done = pg_order_bulk_delete(array(1, 2, 3), function ($request) use (&$asked, $note) {
		$asked[] = $request['order']['put_stock_back'];

		return ($request['order']['id'] === 3)
			? array('status' => 'error', 'busy' => true)
			: array('status' => 'success', 'stock_put_back' => 2, 'stock_put_back_notes' => array($note));
	}, false);

	pg_assert_same(array(false, false, false), $asked, 'the switch reaches every order');
	pg_assert_same(array(2, 0, 1, 4), array($done['deleted'], $done['gone'], $done['busy'], $done['units']));

	$texts = pg_order_delete_stock_texts($done['units'], $done['notes']);
	pg_assert_same('4 unit(s) were put back in stock.', $texts['notice']);
	pg_assert_same(1, count($texts['warnings']), 'one sentence a location');
	pg_assert_contains('MUG ×&nbsp;4', $texts['warnings'][0]);
	pg_assert_same(array('notice' => '', 'warnings' => array()), pg_order_delete_stock_texts(0, array()));
}

function test_order_delete_stock_goes_back_before_the_rows()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/delete_order.php');
	$back = strpos($source, '$stock_back = pg_order_delete_stock_back(');
	pg_assert_true(($back !== false) && ($back < strpos($source, 'DELETE FROM orders')), 'read while the lines are there');
	pg_assert_true(strpos($source, 'pg_order_cancel_lock(') < $back, 'under the cancel\'s lock');

	$list = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_orders.php');
	pg_assert_contains('data-confirm-ask="delete_question"', $list);
	pg_assert_true(strpos($list, "isset(\$_POST['delete_question'])") > strpos($list, 'pg_order_page_list_selected_ids('), 'counted for the selected orders');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_contains("pg_order_cancel_stock_asked(\$_POST['put_stock_back_delete_shown'] ?? '', \$_POST['put_stock_back_delete'] ?? '')", $screen);

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_contains("data-confirm-check-on", $script, 'the question\'s switch may start on');
}
