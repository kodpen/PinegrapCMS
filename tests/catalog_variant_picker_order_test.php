<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order of the catalog detail widget's variant picker
 * (includes/fn/widgets_catalog.php): the attributes in the set's own order,
 * the options in their attribute's order, as on the classic product page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_catalog_variant_picker_order()
{
	// Built from the products in their group order: Colour (id 1) met
	// first, Size options in the order the products named them.
	$attrs = array(
		1 => array('label' => 'Colour', 'options' => array(12 => 'Blue', 11 => 'Red')),
		2 => array('label' => 'Size', 'options' => array(23 => 'L', 21 => 'S', 22 => 'M')),
	);

	// The set lists Size before Colour.
	$attribute_sort = array(2 => 1, 1 => 2);
	$option_sort = array(11 => 1, 12 => 2, 21 => 1, 22 => 2, 23 => 3);

	$out = _civ_variant_attr_order($attrs, $attribute_sort, $option_sort);

	pg_assert_same(array(2, 1), array_keys($out), 'the attributes in the set\'s order');
	pg_assert_same(array(21 => 'S', 22 => 'M', 23 => 'L'), $out[2]['options'], 'the options in the attribute\'s order');
	pg_assert_same(array(11 => 'Red', 12 => 'Blue'), $out[1]['options'], 'every attribute\'s options sorted');
	pg_assert_same('Size', $out[2]['label'], 'the label stays');
}

function test_catalog_variant_picker_order_unlisted_attribute_last()
{
	$attrs = array(
		5 => array('label' => 'Gift wrap', 'options' => array(51 => 'Yes')),
		3 => array('label' => 'Material', 'options' => array(31 => 'Wood')),
		4 => array('label' => 'Colour', 'options' => array(41 => 'Red')),
	);

	// Only Colour is in the set's list; the other two follow by id.
	$out = _civ_variant_attr_order($attrs, array(4 => 7), array());

	pg_assert_same(array(4, 3, 5), array_keys($out), 'an attribute the set does not list comes last, by id');
}

function test_catalog_variant_picker_order_ties_by_id()
{
	$attrs = array(
		9 => array('label' => 'B', 'options' => array(92 => 'y', 91 => 'x')),
		8 => array('label' => 'A', 'options' => array(81 => 'z')),
	);

	$out = _civ_variant_attr_order($attrs, array(9 => 0, 8 => 0), array(91 => 0, 92 => 0));

	pg_assert_same(array(8, 9), array_keys($out), 'one sort order: by id');
	pg_assert_same(array(91 => 'x', 92 => 'y'), $out[9]['options'], 'options of one sort order: by id');
}
