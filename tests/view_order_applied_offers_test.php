<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's order screen (view_order.php) and its print (print_order.php)
 * name the offers applied to the order, not only the code its buyer typed:
 * an offer without a code, on a product or on shipping, was named nowhere.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _view_order_applied_offer($code, $description = '')
{
	return array('id' => '1', 'code' => $code, 'description' => $description);
}

// The offers in the reader's order, by their message, else by their code.
function test_view_order_offer_names_in_order()
{
	pg_assert_same(
		array('names' => array('Spring sale', 'FREESHIP', 'Ten off'), 'typed' => false),
		pg_order_view_offer_names(array(_view_order_applied_offer('S1', 'Spring sale'), _view_order_applied_offer('FREESHIP'), _view_order_applied_offer('TEN', 'Ten off')), '')
	);
	pg_assert_same(array('names' => array(), 'typed' => false), pg_order_view_offer_names(array(), 'SPRING'), 'a typed code that applied nothing');
	pg_assert_same(array('names' => array(), 'typed' => false), pg_order_view_offer_names(array(_view_order_applied_offer('', ' ')), ''), 'an offer without words');
}

// An offer whose only name is the code the buyer typed is named by the typed
// code's own row, which then says that it applied.
function test_view_order_typed_code_is_named_once()
{
	$offers = array(_view_order_applied_offer('S1', 'Spring sale'), _view_order_applied_offer('WINTER'));
	pg_assert_same(array('names' => array('Spring sale'), 'typed' => true), pg_order_view_offer_names($offers, 'WINTER'));
	pg_assert_same(array('names' => array('Spring sale'), 'typed' => true), pg_order_view_offer_names($offers, ' winter'), 'as the buyer wrote it');
	pg_assert_same(array('names' => array('Spring sale', 'WINTER'), 'typed' => false), pg_order_view_offer_names($offers, 'S1'), 'an offer with a message keeps its name beside the typed code');
	pg_assert_same(array('names' => array('Spring sale', 'WINTER'), 'typed' => false), pg_order_view_offer_names($offers, 'KEY-1'), 'a key code is another word than the offer\'s code');
}

// The row of the Order Information card: nothing without an offer, the names
// escaped.
function test_view_order_offers_row()
{
	pg_assert_same('', pg_order_view_offers_row(array()));
	$row = pg_order_view_offers_row(array('Spring <b>sale</b>', 'Free shipping'));
	pg_assert_contains('<dt>' . h(lang('Applied Offers')) . '</dt>', $row);
	pg_assert_contains('Spring &lt;b&gt;sale&lt;/b&gt;', $row);
	pg_assert_same(2, substr_count($row, '<bdi>'), 'each on a line of its own');
	pg_assert_contains('<dt>' . h(lang('Applied Offer')) . '</dt>', pg_order_view_offers_row(array('Free shipping')));
}

// Both screens ask the one reader of an order's offers.
function test_view_order_and_print_read_the_applied_offers()
{
	foreach (array('view_order.php', 'print_order.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_order_view_offer_names(pg_sw_list_order_applied_offers($id), $special_offer_code)', $source, $file);
		pg_assert_same(false, strpos($source, 'discount_offer_id'), $file . ' has no reader of its own');
	}
}
