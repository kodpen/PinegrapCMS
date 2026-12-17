<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the express order widget's pick lists drawn again after a submit
 * (includes/fn/widgets_express_order.php): a select the designer filled with
 * its own options comes back with the visitor's option selected, both through
 * the eo_field walker (_eo_apply_field_bindings()) and the named-control
 * walker (_eo_prefill_input_values_in_tree()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A select with an empty option and two answers, bound or named.
function _eosp_select($bound, $name)
{
	$opt = function ($v, $selected = false) {
		$attrs = array(array('name' => 'value', 'value' => $v));
		if ($selected) $attrs[] = array('name' => 'selected', 'value' => '');
		return array('type' => 'semantic', 'props' => array('tag' => 'option', 'text' => $v, '_attrs' => $attrs), 'children' => array());
	};
	$props = array('tag' => 'select', '_attrs' => array());
	if ($bound) {
		$props['_bindings'] = array('eo_field' => $name);
	} else {
		$props['_attrs'][] = array('name' => 'name', 'value' => $name);
	}
	return array('type' => 'semantic', 'props' => $props, 'children' => array($opt('', true), $opt('Mr.'), $opt('Ms.')));
}

// The values of the options that carry `selected`.
function _eosp_selected($select)
{
	$out = array();
	foreach ($select['children'] as $o) {
		$value = null;
		$selected = false;
		foreach ($o['props']['_attrs'] as $a) {
			if ($a['name'] === 'value') $value = $a['value'];
			if ($a['name'] === 'selected') $selected = true;
		}
		if ($selected) $out[] = $value;
	}
	return $out;
}

function test_express_order_bound_select_keeps_the_pick()
{
	$lf = new pg_liveform_snapshot(array(
		'shipping_7_salutation' => array('value' => 'Ms.'),
		'billing_salutation'    => array('value' => 'Mr.'),
	));
	$wrap = array('type' => 'root', 'props' => array(), 'children' => array(
		_eosp_select(true, 'shipping_salutation'),
		_eosp_select(true, 'billing_salutation'),
	));
	_eo_apply_field_bindings($wrap, $lf, 7);
	pg_assert_same(array('Ms.'), _eosp_selected($wrap['children'][0]), 'recipient salutation selected');
	pg_assert_same(array('Mr.'), _eosp_selected($wrap['children'][1]), 'billing salutation selected');
}

function test_express_order_named_select_keeps_the_pick()
{
	$lf = new pg_liveform_snapshot(array('shipping_7_salutation' => array('value' => 'Ms.')));
	$wrap = array('type' => 'root', 'props' => array(), 'children' => array(_eosp_select(false, 'shipping_7_salutation')));
	_eo_prefill_input_values_in_tree($wrap, $lf);
	pg_assert_same(array('Ms.'), _eosp_selected($wrap['children'][0]), 'named select selected');
}

// Nothing posted yet: the designer's own default stays.
function test_express_order_select_without_value_keeps_its_default()
{
	$lf = new pg_liveform_snapshot(array());
	$wrap = array('type' => 'root', 'props' => array(), 'children' => array(_eosp_select(true, 'billing_salutation')));
	_eo_apply_field_bindings($wrap, $lf, 0);
	pg_assert_same(array(''), _eosp_selected($wrap['children'][0]), 'default kept');
}
