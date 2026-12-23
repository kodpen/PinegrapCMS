<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the express order widget's accessible names: when the field
 * walker renames a recipient's shipping controls (shipping_first_name to
 * shipping_<rid>_first_name), the labels pointing at them follow; the
 * quantity box, the offer code box and the custom arrival date box get a
 * name when no label points at them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _eo_labels_test_node($tag, $attrs, $bindings = array(), $children = array())
{
	$props = array('tag' => $tag, '_attrs' => array());
	foreach ($attrs as $name => $value) {
		$props['_attrs'][] = array('name' => $name, 'value' => $value);
	}
	if ($bindings) $props['_bindings'] = $bindings;
	return array('type' => 'semantic', 'props' => $props, 'children' => $children);
}

function _eo_labels_test_attr($node, $name)
{
	foreach ($node['props']['_attrs'] as $a) {
		if ($a['name'] === $name) return $a['value'];
	}
	return null;
}

function _eo_labels_test_tree()
{
	return array('type' => 'root', 'props' => array(), 'children' => array(
		_eo_labels_test_node('label', array('for' => 'shipping_first_name')),
		_eo_labels_test_node('input', array('type' => 'text'), array('eo_field' => 'shipping_first_name')),
		_eo_labels_test_node('div', array(), array(), array(
			_eo_labels_test_node('label', array('for' => 'shipping_zip_code')),
		)),
		_eo_labels_test_node('input', array('type' => 'text'), array('eo_field' => 'shipping_zip_code')),
		_eo_labels_test_node('label', array('for' => 'billing_first_name')),
		_eo_labels_test_node('input', array('type' => 'text'), array('eo_field' => 'billing_first_name')),
		_eo_labels_test_node('label', array('for' => 'shipping_note')),
		_eo_labels_test_node('input', array('type' => 'text', 'id' => 'shipping_note', 'name' => 'shipping_note')),
		_eo_labels_test_node('input', array('type' => 'number', 'name' => 'quantity[^^__item_id^^]')),
		_eo_labels_test_node('input', array('type' => 'text', 'placeholder' => 'Enter your code if you have one'), array('eo_field' => 'special_offer_code')),
	));
}

function test_express_order_shipping_labels_follow_the_renamed_fields()
{
	$tree = _eo_labels_test_tree();
	_eo_apply_field_bindings($tree, null, 412);
	$kids = $tree['children'];

	pg_assert_same('shipping_412_first_name', $kids[1]['props']['id'], 'the field is renamed');
	pg_assert_same('shipping_412_first_name', _eo_labels_test_attr($kids[0], 'for'), 'its label follows');
	pg_assert_same('shipping_412_zip_code', _eo_labels_test_attr($kids[2]['children'][0], 'for'), 'a label before its field, nested');
	pg_assert_same('billing_first_name', _eo_labels_test_attr($kids[4], 'for'), 'a billing label stays');
	pg_assert_same('shipping_note', _eo_labels_test_attr($kids[6], 'for'), 'a label of an unbound control stays');
}

function test_express_order_labels_stay_without_a_recipient()
{
	$tree = _eo_labels_test_tree();
	_eo_apply_field_bindings($tree, null, 0);

	pg_assert_same('shipping_first_name', _eo_labels_test_attr($tree['children'][0], 'for'), 'no recipient, no rename');
	pg_assert_same('shipping_first_name', $tree['children'][1]['props']['id'], 'the field keeps its name');
}

function test_express_order_unlabelled_controls_get_a_name()
{
	$tree = _eo_labels_test_tree();
	_eo_apply_field_bindings($tree, null, 412);
	$kids = $tree['children'];

	pg_assert_same('^^__item_qty_label^^', _eo_labels_test_attr($kids[8], 'aria-label'), 'quantity box: the row\'s token');
	pg_assert_same(lang('Special Offer Code'), _eo_labels_test_attr($kids[9], 'aria-label'), 'offer code box');
	pg_assert_same(null, _eo_labels_test_attr($kids[1], 'aria-label'), 'a labelled field gets none');
}

function test_express_order_named_controls_keep_their_name()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(
		_eo_labels_test_node('input', array('type' => 'number', 'name' => 'quantity[^^__item_id^^]', 'aria-label' => 'Adet')),
		_eo_labels_test_node('label', array('for' => 'special_offer_code')),
		_eo_labels_test_node('input', array('type' => 'text'), array('eo_field' => 'special_offer_code')),
		_eo_labels_test_node('input', array('type' => 'number', 'name' => 'quantity[^^__item_id^^]', 'aria-labelledby' => 'qty_head')),
	));
	_eo_apply_field_bindings($tree, null, 412);
	$kids = $tree['children'];

	pg_assert_same('Adet', _eo_labels_test_attr($kids[0], 'aria-label'), 'own aria-label kept');
	pg_assert_same(null, _eo_labels_test_attr($kids[2], 'aria-label'), 'a label points at it');
	pg_assert_same(null, _eo_labels_test_attr($kids[3], 'aria-label'), 'aria-labelledby');
}

function test_express_order_custom_arrival_box_is_named()
{
	$html = _eo_custom_arrival_input('shipping_412_custom_arrival_date_2', '2026-11-20', '', '2026-11-01', true, 'Talep Edilen Varış Tarihi');

	pg_assert_contains('aria-label="Talep Edilen Varış Tarihi"', $html, 'named after its arrival choice');
	pg_assert_contains('name="shipping_412_custom_arrival_date_2" value="2026-11-20" min="2026-11-01"', $html, 'name, value and bounds');
	pg_assert_true(strpos($html, ' disabled') === false, 'the chosen box is enabled');

	$hidden = _eo_custom_arrival_input('shipping_412_custom_arrival_date_3', '', '2026-12-31', '2026-11-01', false, '');
	pg_assert_contains('aria-label="' . h(lang('Requested Arrival Date')) . '"', $hidden, 'a choice without a name');
	pg_assert_contains(' max="2026-12-31" disabled', $hidden, 'a hidden box is disabled');
}

function _eo_labels_test_item($id, $name, $more = array())
{
	return $more + array('item_id' => $id, 'product_id' => $id, 'product_name' => 'SKU-' . $id, 'short_description' => $name,
		'full_description' => '', 'quantity' => 1, 'price' => 1000, 'image_name' => '', 'address_name' => '', 'selection_type' => 'quantity');
}

function _eo_labels_test_money($cents)
{
	return (string) $cents;
}

function test_express_order_cart_rows_name_the_quantity_box()
{
	$html = _eo_render_cart_summary(array(_eo_labels_test_item(7, 'Mug "Blue" & co'), _eo_labels_test_item(8, '')), 1, 'f', '_eo_labels_test_money');

	pg_assert_contains('name="quantity[7]" value="1" form="f" aria-label="Quantity of Mug &quot;Blue&quot; &amp; co"', $html, 'the product, escaped once');
	pg_assert_contains('name="quantity[8]" value="1" form="f" aria-label="Quantity of SKU-8"', $html, 'the stored name without a description');
}

function test_express_order_designed_rows_say_their_product()
{
	$row = '<input name="quantity[^^__item_id^^]" value="^^__item_qty^^" aria-label="^^__item_qty_label^^">';
	$draw = function ($item) use ($row) {
		return _eo_replace_tokens($row, _eo_compute_item_tokens($item, 1, 'f', '_eo_labels_test_money', null, array(), '/', 'pinegrap', '', ''));
	};

	pg_assert_same('<input name="quantity[7]" value="1" aria-label="Quantity of Mug &quot;Blue&quot; &amp; co">', $draw(_eo_labels_test_item(7, 'Mug "Blue" & co')));

	// The donation's box becomes an amount box and keeps the name it has.
	$donation = $draw(_eo_labels_test_item(9, 'One-Time Donation', array('selection_type' => 'donation')));
	$donation = _pg_cart_retarget_qty_box($donation, 'quantity[9]', 9, '10.00');
	pg_assert_contains('name="donations[9]"', $donation);
	pg_assert_contains('aria-label="Amount: One-Time Donation"', $donation, 'a donation is asked for its amount');
}

// Between its − and + the box may shrink to nothing in a narrow cell, so it
// carries a floor that grows with the text. Saved layouts get it as they are
// drawn; a floor or a fixed width of the layout's own stays.
function test_express_order_quantity_box_keeps_room_for_its_number()
{
	$box = function ($id, $style = null) {
		return _eo_labels_test_node('input', array('type' => 'number', 'name' => 'quantity[' . $id . ']') + ($style === null ? array() : array('style' => $style)));
	};
	$set_in_panel = $box(6);
	$set_in_panel['props']['inlineStyle'] = 'width: 5rem';
	$tree = _eo_labels_test_node('div', array(), array(), array(
		$box(1), $box(2, 'min-width:6rem'), $box(3, 'color:red; '), $box(4, 'color:red;width:4rem'), $box(5, 'width:100%;max-width:9rem'), $set_in_panel,
		_eo_labels_test_node('input', array('type' => 'text', 'name' => 'special_offer_code')),
	));
	_eo_apply_field_bindings($tree, null, 0);
	$kids = $tree['children'];

	pg_assert_same('min-width:4em', _eo_labels_test_attr($kids[0], 'style'), 'a floor in the box\'s own text size');
	pg_assert_same('min-width:6rem', _eo_labels_test_attr($kids[1], 'style'), 'own floor kept');
	pg_assert_same('color:red;min-width:4em', _eo_labels_test_attr($kids[2], 'style'), 'own style kept beside the floor');
	pg_assert_same('color:red;width:4rem', _eo_labels_test_attr($kids[3], 'style'), 'own width kept');
	pg_assert_same('width:100%;max-width:9rem;min-width:4em', _eo_labels_test_attr($kids[4], 'style'), 'a share of the cell is no floor');
	pg_assert_same(null, _eo_labels_test_attr($kids[5], 'style'), 'a width set in the Style panel kept');
	pg_assert_same(null, _eo_labels_test_attr($kids[6], 'style'), 'other boxes untouched');
}

function test_express_order_built_in_rows_keep_room_for_the_number()
{
	$html = _eo_render_cart_summary(array(_eo_labels_test_item(7, 'Mug')), 1, 'f', '_eo_labels_test_money');

	pg_assert_contains('style="min-width:4em" name="quantity[7]"', $html, 'built-in cart rows');
}
