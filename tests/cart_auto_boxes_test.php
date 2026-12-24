<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the boxes the Shopping Cart and Express Order widgets add by
 * themselves (pg_sw_box_auto(), pg_sw_box_settle() in
 * includes/fn/widgets_finish.php): the applied offers, the suggested offers
 * and the checkout's messages stand once, where the design shows them, and
 * are added only for the screen sizes no box of the design is seen at.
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

function _auto_box_node($tag, $children = array(), $props = array())
{
	return array('type' => 'semantic', 'props' => $props + array('tag' => $tag), 'children' => $children);
}

// $tree drawn as the cart draws it, with the offers $labels: the bindings,
// the static values, the element's marker and the widget's own box in
// front, then the finish pass.
function _auto_box_cart($tree, $labels = array('Ten off'))
{
	$offers = pg_cart_applied_offers_html($labels);
	$scope  = pg_sw_finish_open(array('sid' => 91, 'kind' => 'shopping_cart', 'email' => false));
	try {
		_apply_shopping_cart_bindings($tree, array());
		$html = pg_sw_fill_longest(_render_tree_node($tree, 0, 0), array('__applied_offers' => pg_sw_box_mark('offers', $offers),
			'__applied_offers_count' => (string) count($labels), '__ship_to_key' => '0', '__cart_count' => '3'));
		$html = str_replace('<!--pg-applied-offers-placeholder-->', pg_sw_box_mark('offers', $offers), $html);
		if (pg_sw_list_wanted('cart')) {
			pg_sw_list_publish('cart', pg_sw_list_cart_rows(array(), array_map(function ($label) {
				return array('id' => 1, 'code' => 'CODE', 'description' => $label);
			}, $labels)));
		}

		return pg_sw_finish_widget_html(pg_sw_box_auto('offers', $offers) . $html, $scope);
	} finally {
		pg_sw_finish_close();
	}
}

// The four places the offers can come from: the content element, a box
// bound to the section, the list, none.
function test_cart_auto_boxes_offers_stand_once()
{
	$element = array('type' => 'content', 'props' => array('contentType' => 'applied_offers'), 'children' => array());
	$bound   = _auto_box_node('div', array(), array('_bindings' => array('section' => 'applied_offers')));
	$words   = _auto_box_node('p', array(), array('text' => 'Words'));
	$list    = pg_cart_part('applied_offers');

	foreach (array('element' => array($words, $element), 'section' => array($words, $bound), 'list' => array_merge(array($words), $list)) as $name => $kids) {
		$html = _auto_box_cart(_auto_box_node('div', $kids));
		pg_assert_same(1, substr_count($html, 'Ten off'), $name . ': the offer is named once');
		pg_assert_true(strpos($html, 'Words') < strpos($html, 'Ten off'), $name . ': where the design put it');
	}

	$html = _auto_box_cart(_auto_box_node('div', array($words)));
	pg_assert_same(1, substr_count($html, 'Ten off'), 'without a place the widget adds the box');
	pg_assert_true(strpos($html, 'Words') > strpos($html, 'Ten off'), 'above the design');
	pg_assert_same(0, substr_count($html, 'd-none'), 'at every size');

	pg_assert_same(2, substr_count(_auto_box_cart(_auto_box_node('div', array($element, $bound))), 'Ten off'), 'the element and a bound box each print it, as placed');
	pg_assert_same(0, substr_count(_auto_box_cart(_auto_box_node('div', array($words, $bound)), array()), 'Applied Offer'), 'nothing without an offer');
	pg_assert_same(0, preg_match('/<!--\/?pg-(box|auto)/', _auto_box_cart(_auto_box_node('div', $list))), 'no marker is left');
}

// A box the buyer never sees does not take the offers away.
function test_cart_auto_boxes_hidden_by_a_condition_or_an_empty_list()
{
	$bound = _auto_box_node('div', array(), array('_bindings' => array('section' => 'applied_offers')));
	$when  = function ($op, $value) use ($bound) {
		return _auto_box_node('div', array(_auto_box_node('section', array($bound), pg_sw_part_when('__cart_count', $op, $value))));
	};
	pg_assert_same(1, substr_count(_auto_box_cart($when('gt', '5')), 'Ten off'), 'a condition that does not hold');
	pg_assert_contains('<section', _auto_box_cart($when('gt', '1')));
	pg_assert_same(1, substr_count(_auto_box_cart($when('gt', '1')), 'Ten off'), 'one that holds');

	$lines = array('type' => 'loop_area', 'props' => array('source' => 'cart.items'), 'children' => array($bound));
	pg_assert_same(1, substr_count(_auto_box_cart(_auto_box_node('div', array($lines))), 'Ten off'), 'a box in a list without a row');

	$row = _auto_box_node('li', array(), pg_sw_part_when('__offer_code', 'eq', 'OTHER') + array('text' => 'x'));
	$row['props']['_bindings']['text'] = '__offer_text';
	$list = array('type' => 'loop_area', 'props' => array('source' => 'cart.offers'), 'children' => array($row));
	pg_assert_same(1, substr_count(_auto_box_cart(_auto_box_node('ul', array($list))), 'Ten off'), 'rows a condition all hides');
}

// Hidden at some sizes, the box is added for those alone.
function test_cart_auto_boxes_hidden_at_a_size()
{
	$bound = _auto_box_node('div', array(), array('_bindings' => array('section' => 'applied_offers')));
	$in    = function ($class) use ($bound) {
		return _auto_box_node('div', array($bound), array('cssClass' => $class));
	};
	$cases = array('d-none d-md-block' => 'd-md-none', 'd-md-none' => 'd-none d-md-block', 'd-lg-none' => 'd-none d-lg-block',
		'd-md-none d-lg-flex' => 'd-none d-md-block d-lg-none');
	foreach ($cases as $class => $added) {
		$html = _auto_box_cart(_auto_box_node('div', array($in($class))));
		pg_assert_same(0, strpos($html, '<div class="' . $added . '"><div class="pg-cart-applied-offers'), $class . ' leaves ' . $added);
		pg_assert_same(2, substr_count($html, 'Ten off'));
	}

	$html = _auto_box_cart(_auto_box_node('div', array($in('d-none'))));
	pg_assert_same(0, strpos($html, '<div class="pg-cart-applied-offers'), 'hidden everywhere: added everywhere');
	$html = _auto_box_cart(_auto_box_node('div', array($in('d-md-none'), $in('d-none d-md-block'))));
	pg_assert_same(2, substr_count($html, 'Ten off'), 'a phone copy and a wide one need no third');
	$beside = _auto_box_node('div', array(_auto_box_node('p', array(), array('text' => 'a > b', 'cssClass' => 'd-none')), $bound));
	pg_assert_same(1, substr_count(_auto_box_cart($beside), 'Ten off'), 'a hidden neighbour hides nothing');

	// A list's row by its own classes, not only by those around it.
	$row  = _auto_box_node('p', array(), array('text' => 'x', 'cssClass' => 'd-none d-md-block', '_bindings' => array('text' => '__offer_text')));
	$list = array('type' => 'loop_area', 'props' => array('source' => 'cart.offers'), 'children' => array($row));
	pg_assert_same(0, strpos(_auto_box_cart(_auto_box_node('div', array($list))), '<div class="d-md-none">'), 'the row\'s own classes');
}

function test_cart_auto_boxes_display_classes()
{
	$no = false;
	pg_assert_same(array($no, $no, $no, $no, $no, $no), pg_sw_box_class_hidden('row d-flex'));
	pg_assert_same(array(true, true, $no, $no, $no, $no), pg_sw_box_class_hidden('d-none d-md-block'));
	pg_assert_same(array($no, $no, $no, true, true, true), pg_sw_box_class_hidden('d-lg-none'));
	pg_assert_same(array(true, true, true, true, true, true), pg_sw_box_class_hidden('d-none d-block'), 'd-none wins at its size');
	pg_assert_same(array($no, $no, $no, $no, $no, $no), pg_sw_box_class_hidden('d-none-x my-d-none d-print-none'));
	pg_assert_same('', pg_sw_box_show_class(array(true, true, true, true, true, true)));
	pg_assert_same('d-none d-xl-block', pg_sw_box_show_class(array($no, $no, $no, $no, true, true)));
}

// The Express Order: each section placed, its list, neither. The boxes do
// not stand in for one another.
function test_cart_auto_boxes_express_order()
{
	$draw = function ($tree, $boxes = array('offers', 'suggestions', 'notices')) {
		$html  = array('offers' => '<div>Ten off</div>', 'suggestions' => '<div>Nearly free</div>', 'notices' => '<div>Card refused</div>');
		$scope = pg_sw_finish_open(array('sid' => 92, 'kind' => 'express_order', 'email' => false));
		try {
			_eo_apply_section_bindings($tree, array('applied_offers' => pg_sw_box_mark('offers', $html['offers']),
				'upsell_offers' => pg_sw_box_mark('suggestions', $html['suggestions']), 'errors_notices' => pg_sw_box_mark('notices', $html['notices'])));
			$out = str_replace('^^__ship_to_key^^', '0', _render_tree_node($tree, 0, 0));
			if (pg_sw_list_wanted('checkout')) {
				pg_sw_list_publish('checkout', array('checkout.offers' => array(0 => array(array('__offer_code' => 'A', '__offer_text' => 'Ten off'))),
					'checkout.suggestions' => array(0 => array(array('__offer_text' => 'Nearly free', '__offer_action_url' => '', '__offer_action_label' => '')))));
			}
			$auto = '';
			foreach ($boxes as $key) $auto .= pg_sw_box_auto($key, $html[$key]);

			return pg_sw_finish_widget_html($auto . $out, $scope);
		} finally {
			pg_sw_finish_close();
		}
	};
	$section = function ($name) {
		return _auto_box_node('div', array(), array('_bindings' => array('section' => $name)));
	};
	$list = function ($source) {
		return array('type' => 'loop_area', 'props' => array('source' => $source),
			'children' => array(_auto_box_node('li', array(), array('text' => 'x', '_bindings' => array('text' => '__offer_text')))));
	};
	$words = _auto_box_node('p', array(), array('text' => 'Words'));

	$trees = array(
		'neither'  => array($words),
		'sections' => array($words, $section('eo_applied_offers'), $section('eo_upsell_offers'), $section('eo_errors_notices')),
		'lists'    => array($words, $list('checkout.offers'), $list('checkout.suggestions')),
	);
	foreach ($trees as $name => $kids) {
		$html = $draw(_auto_box_node('div', $kids));
		foreach (array('Ten off', 'Nearly free', 'Card refused') as $text) {
			pg_assert_same(1, substr_count($html, $text), $name . ': ' . $text . ' once');
		}
	}
	$html = $draw(_auto_box_node('div', $trees['sections']));
	pg_assert_true(strpos($html, 'Words') < strpos($html, 'Card refused'), 'the messages stay where the design put them');
	$html = $draw(_auto_box_node('div', array($words, $section('eo_applied_offers'))));
	pg_assert_true(strpos($html, 'Nearly free') < strpos($html, 'Words'), 'the offers applied do not stand for the suggested ones');
}

// The renderers hand their boxes to the pass and decide nothing themselves.
function test_cart_auto_boxes_wiring()
{
	$php = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_same(2, substr_count($php, "pg_sw_box_auto('offers', \$applied_offers_html)"), 'the cart, with rows of its own and without');
	pg_assert_contains("'__applied_offers'             => pg_sw_box_mark('offers', \$applied_offers_html),", $php);
	foreach (array('notices' => 'errors_notices', 'suggestions' => 'upsell_offers', 'offers' => 'applied_offers') as $key => $section) {
		pg_assert_contains("pg_sw_box_mark('" . $key . "', \$sections_html['" . $section . "'])", $php);
		pg_assert_contains("pg_sw_box_auto('" . $key . "', '<div class=\"container", $php);
	}
}
