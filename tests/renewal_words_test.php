<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a buyer reads about a subscription before paying
 * (includes/fn/renewal_words.php): the sentence of a cart line and of a
 * product page for every schedule, and the place the notice takes in a
 * layout that has none for it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/renewal_words.php');

function _test_renewal_line($fields = array())
{
	return pg_renewal_line_words($fields + array('amount' => 1995, 'period' => 'Monthly', 'payments' => 0, 'later_at' => 0),
		function ($amount) { return 'AED ' . number_format($amount / 100, 2); },
		function ($at) { return gmdate('Y-m-d', $at); });
}

function test_renewal_line_charged_today_says_amount_and_period()
{
	pg_assert_same('After today\'s payment, AED 19.95 is charged again every month until it is cancelled.', _test_renewal_line());
	pg_assert_same('After today\'s payment, AED 19.95 is charged again every three months, 4 payments in all.',
		_test_renewal_line(array('period' => 'Quarterly', 'payments' => 4)), 'a counted schedule says its count');
	pg_assert_contains('every month', _test_renewal_line(array('period' => '')), 'no period kept is monthly, as the order takes it');
}

function test_renewal_line_with_one_payment_today_says_nothing()
{
	pg_assert_same('', _test_renewal_line(array('payments' => 1)));
}

function test_renewal_line_that_starts_later_says_its_day_and_period()
{
	$at = gmmktime(0, 0, 0, 1, 4, 2027);
	pg_assert_same('AED 19.95 is charged every week from 2027-01-04 until it is cancelled.', _test_renewal_line(array('period' => 'Weekly', 'later_at' => $at)));
	pg_assert_same('AED 19.95 is charged every year from 2027-01-04, 12 payments in all.', _test_renewal_line(array('period' => 'Yearly', 'later_at' => $at, 'payments' => 12)));
	pg_assert_same('AED 19.95 is charged once, on 2027-01-04.', _test_renewal_line(array('later_at' => $at, 'payments' => 1)));
}

function test_renewal_line_without_an_amount_says_nothing()
{
	pg_assert_same('', _test_renewal_line(array('amount' => 0)));
}

function test_renewal_every_period_has_words()
{
	$words = array();
	foreach (array('Monthly', 'Weekly', 'Every Two Weeks', 'Twice every Month', 'Every Four Weeks', 'Quarterly', 'Twice every Year', 'Yearly') as $period) {
		$words[] = pg_renewal_every($period);
	}
	pg_assert_same(8, count(array_unique($words)), 'each its own');
}

function test_renewal_product_words()
{
	$words = function ($fields) {
		return pg_renewal_product_words($fields + array('recurring' => 1, 'price' => 1900, 'payment_period' => 'Monthly', 'number_of_payments' => 0, 'start' => 0, 'recurring_schedule_editable_by_customer' => 0));
	};
	pg_assert_same('', $words(array('recurring' => 0)), 'a product sold once');
	pg_assert_same('', $words(array('price' => 0)), 'nothing is charged for it');
	pg_assert_same('', $words(array('number_of_payments' => 1)), 'one payment, today');
	pg_assert_same('Subscription: charged when you order, then again every month until it is cancelled.', $words(array()));
	pg_assert_same('Subscription: charged when you order, then again every month, 6 payments in all.', $words(array('number_of_payments' => 6)));
	pg_assert_same('Subscription: charged every month, first 5 days after you order, until it is cancelled.', $words(array('start' => 5)));
	pg_assert_same('Subscription: charged every month, first one day after you order, until it is cancelled.', $words(array('start' => 1)));
	pg_assert_same('Subscription: charged every month, first 5 days after you order, 6 payments in all.', $words(array('start' => 5, 'number_of_payments' => 6)));
	pg_assert_contains('You can change this schedule in the cart.', $words(array('recurring_schedule_editable_by_customer' => 1)));
}

function test_renewal_notice_names_each_product_escaped()
{
	pg_assert_same('', pg_renewal_notice_html(array()));
	$html = pg_renewal_notice_html(array(array('product' => 'A & B', 'words' => 'One.'), array('product' => 'C', 'words' => 'Two.')));
	pg_assert_contains('A &amp; B', $html);
	pg_assert_contains('Two.', $html);
}

function _test_renewal_node($tag, $class = '', $children = array(), $bindings = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => $class, '_bindings' => $bindings), 'children' => $children);
}

function _test_renewal_tree($children)
{
	return array('type' => 'root', 'props' => array(), 'children' => $children);
}

// The tree as nested tags, the notice as [N].
function _test_renewal_shape($node)
{
	$out = '';
	foreach ($node['children'] ?? array() as $child) {
		$out .= (strpos((string) ($child['props']['html'] ?? ''), '__renewal_notice') !== false) ? '[N]'
			: '<' . ($child['props']['tag'] ?? $child['type']) . '>' . _test_renewal_shape($child) . '</>';
	}
	return $out;
}

function test_renewal_notice_stands_before_every_complete_order_button()
{
	$button = _test_renewal_node('button', 'btn', array(), array('action' => 'eo_submit_purchase'));
	$tree = _test_renewal_tree(array(
		_test_renewal_node('div', 'card-body', array(_test_renewal_node('h2'), $button)),
		_test_renewal_node('section', '', array(_test_renewal_node('div', 'd-flex gap-2', array(_test_renewal_node('a'), $button)))),
	));
	pg_renewal_place($tree);
	pg_assert_same('<div><h2></>[N]<button></></><section>[N]<div><a></><button></></></>', _test_renewal_shape($tree), 'never squeezed into a row of buttons');
}

function test_renewal_notice_is_not_added_where_the_design_places_it()
{
	$tree = _test_renewal_tree(array(
		_test_renewal_node('p', '', array(), array('text' => '__renewal_notice')),
		_test_renewal_node('button', 'btn', array(), array('action' => 'cart_checkout')),
	));
	$before = $tree;
	pg_renewal_place($tree);
	pg_assert_same($before, $tree);
}

function test_renewal_notice_finds_the_other_ways_a_layout_draws_the_button()
{
	foreach (array(
		_test_renewal_node('div', '', array(), array('section' => 'eo_submit_button')),
		_test_renewal_node('a', 'btn', array(), array('href' => '__checkout_url')),
		array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => '^^__checkout_button^^'), 'children' => array()),
	) as $i => $node) {
		$tree = _test_renewal_tree(array($node));
		pg_renewal_place($tree);
		pg_assert_same(0, strpos(_test_renewal_shape($tree), '[N]'), 'way ' . $i);
	}
}

function test_renewal_notice_without_a_button_stands_at_the_top()
{
	$tree = _test_renewal_tree(array(array('type' => 'container', 'props' => array(), 'children' => array(_test_renewal_node('h1')))));
	pg_renewal_place($tree);
	pg_assert_contains('[N]', _test_renewal_shape($tree));
}
