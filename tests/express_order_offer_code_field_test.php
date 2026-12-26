<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the field style of the checkout's default layout
 * (_eo_default_designer_tree()): every field carries Bootstrap's field
 * class, and a layout saved while the Special Offer Code field had none
 * gets it as the page is drawn. Also that the older cart and express order
 * layouts read form_fields.rules only where the column exists.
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

// Every input, select and textarea of a tree, in document order.
function _test_eo_offer_controls($node, array &$out)
{
	if (isset($node['props']['tag']) && in_array($node['props']['tag'], array('input', 'select', 'textarea'), true)) {
		$out[] = $node['props'];
	}
	foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
		_test_eo_offer_controls($child, $out);
	}
}

function _test_eo_offer_drawn($css_class)
{
	$tree = array('type' => 'semantic', 'props' => array('tag' => 'div'), 'children' => array(
		array('type' => 'semantic', 'props' => array('tag' => 'input', 'cssClass' => $css_class,
			'_attrs' => array(array('name' => 'type', 'value' => 'text')),
			'_bindings' => array('eo_field' => 'special_offer_code')), 'children' => array()),
	));
	_eo_apply_field_bindings($tree, null);
	return $tree['children'][0]['props']['cssClass'];
}

function test_express_order_default_tree_fields_have_a_field_class()
{
	$controls = array();
	_test_eo_offer_controls(_eo_default_designer_tree(), $controls);
	pg_assert_true(count($controls) > 20, 'the fields are found');

	$bare = array();
	foreach ($controls as $props) {
		$class = isset($props['cssClass']) ? $props['cssClass'] : '';
		if (!is_string($class) || (preg_match('/(^| )form-(control|select|check-input)( |$)/', $class) !== 1)) {
			$bare[] = isset($props['_bindings']['eo_field']) ? $props['_bindings']['eo_field'] : json_encode($props);
		}
	}
	pg_assert_same(array(), $bare, 'no field without a field class');
}

function test_express_order_saved_offer_code_field_gets_its_class()
{
	pg_assert_same('form-control', _test_eo_offer_drawn(false), 'saved from the default layout without a class');
	pg_assert_same('', _test_eo_offer_drawn(''), 'a class emptied by hand stays empty');
	pg_assert_same('my-code', _test_eo_offer_drawn('my-code'), 'a class of the layout stays');
}

function test_order_layouts_read_field_rules_only_where_the_column_is()
{
	// The classic pages read the fields in cart_form_reads.php, the designed
	// ones in widgets_catalog.php.
	foreach (array('includes/fn/cart_form_reads.php', 'includes/fn/widgets_catalog.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, "(pg_schema_has('form_fields', 'rules') ? 'rules' : 'NULL AS rules')") !== false, $file . ' asks for the column');
		pg_assert_same(0, preg_match('/information,\s+rules\s+FROM form_fields/', $source), $file . ' does not name the column unasked');
	}
}
