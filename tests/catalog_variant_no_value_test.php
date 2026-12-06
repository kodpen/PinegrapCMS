<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "No Thanks" option of the catalog detail widget's variant
 * picker (includes/fn/widgets_catalog.php): a product of the set without an
 * option of an attribute is reached through that attribute's no-value
 * option, as on the classic product page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_catalog_variant_no_value_fill()
{
	$products = array(
		10 => array('attrs' => array(1 => 11, 2 => 21)),
		20 => array('attrs' => array(1 => 12)),
	);
	$attrs = array(
		1 => array('label' => 'Color', 'options' => array(11 => 'Red', 12 => 'Blue')),
		2 => array('label' => 'Gift wrap', 'options' => array(21 => 'Gift wrap')),
	);
	$no_value = array(
		1 => array('id' => 13, 'label' => 'No colour'),
		2 => array('id' => 22, 'label' => 'No gift wrap'),
	);

	list($products_out, $attrs_out) = _civ_variant_no_value_fill($products, $attrs, $no_value);

	pg_assert_same(array(1 => 12, 2 => 22), $products_out[20]['attrs'], 'a product without the attribute stands for its No Thanks option');
	pg_assert_same(array(1 => 11, 2 => 21), $products_out[10]['attrs'], 'a product with every attribute keeps its options');
	pg_assert_same(array(21 => 'Gift wrap', 22 => 'No gift wrap'), $attrs_out[2]['options'], 'the picker offers No Thanks where a product lacks the attribute');
	pg_assert_same(array(11 => 'Red', 12 => 'Blue'), $attrs_out[1]['options'], 'no No Thanks where every product has the attribute');

	list($products_out, $attrs_out) = _civ_variant_no_value_fill($products, $attrs, array());
	pg_assert_same(array(1 => 12), $products_out[20]['attrs'], 'without a No Thanks option nothing is added');
	pg_assert_same($attrs, $attrs_out, 'and the picker stays as it was');
}
