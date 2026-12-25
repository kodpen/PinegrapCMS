<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a box bound to one of the Catalog Item Detail widget's sections
 * (pg_cart_fill_section_box()): it keeps its classes, "Hide on" and
 * conditions, and goes only with an empty section.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function section_box_node($section, array $props = array())
{
	return array('type' => 'semantic', 'children' => array(array('type' => 'content', 'props' => array('contentType' => 'text', 'text' => 'sample'), 'children' => array())),
		'props' => array_replace_recursive(array('tag' => 'div', 'id' => 'side', 'cssClass' => 'card p-3 d-none d-md-block', 'text' => 'sample',
			'_bindings' => array('section' => $section, 'show_if' => '__code', 'eo_visible_if' => 'many_products'),
			'_bindParams' => array('show_if' => array('op' => 'eq', 'value' => 'A1'))), $props));
}

function test_catalog_item_section_box_keeps_its_own()
{
	foreach (array('product_lines' => '^^__product_lines_html^^', 'group_tree' => '^^__group_tree_inner_html^^', 'keywords' => '^^__keywords_html^^') as $section => $token) {
		$node = section_box_node($section);
		$before = $node['props'];
		_apply_catalog_item_view_bindings($node, array());
		$html = _render_tree_node($node, 0, 0);
		pg_assert_true((bool)preg_match('/<div id="side" class="card p-3 d-none d-md-block pg-hide-if-empty"[^>]*>\s*' . preg_quote($token, '/') . '\s*<\/div>/', $html), $section . ': the box around the section');
		pg_assert_false(strpos($html, 'sample') !== false, $section . ': nothing of the sample');
		pg_assert_same($before['_bindings'], $node['props']['_bindings'], $section . ': its conditions');
		pg_assert_same($before['_bindParams'], $node['props']['_bindParams'], $section . ': what they compare with');
		// The renderer reads the category tree only where the tree names it.
		pg_assert_contains('"' . $section . '"', json_encode($node), $section . ': still named');
	}
}

// A section with nothing to show takes its box along, also where the variant
// picker keeps empty elements waiting: no variant fills a section.
function test_catalog_item_section_box_empty()
{
	foreach (array('product_lines', 'group_tree', 'keywords') as $section) {
		foreach (array('', '<script>window.pgCivVariants.push({});</script>') as $picker) {
			$node = section_box_node($section, array('_bindings' => array('show_if' => '', 'eo_visible_if' => '')));
			_apply_catalog_item_view_bindings($node, array());
			$html = _render_tree_node($node, 0, 0);
			$empty = pg_sw_finish_hide_empty(preg_replace('/\^\^\w+\^\^/', '', $html) . $picker, 'catalog_item_view');
			pg_assert_false(strpos($empty, 'id="side"') !== false, $section . ': empty, no box');
			$full = pg_sw_finish_hide_empty(preg_replace('/\^\^\w+\^\^/', '<ul><li>A</li></ul>', $html) . $picker, 'catalog_item_view');
			pg_assert_true((bool)preg_match('/<div id="side"[^>]*>\s*<ul><li>A/', $full) && strpos($full, ' hidden') === false, $section . ': filled, shown');
		}
	}
}

// The two lists the server fills stay the design's own <select>: its classes,
// its attributes and its conditions, "Show only when" too.
function test_catalog_item_filled_lists_keep_their_own()
{
	$lists = array(
		'recipient_select' => array('ship_to', '^^__recipient_options_inner_html^^'),
		'product_choice'   => array('product_id', '^^__product_choice_options^^'),
	);
	foreach ($lists as $value => list($name, $token)) {
		$node = section_box_node('', array('tag' => 'select', '_bindings' => array('section' => '', 'value' => $value),
			'_attrs' => array(array('name' => 'data-own', 'value' => 'x'), array('name' => 'name', 'value' => 'other'), array('name' => 'disabled', 'value' => ''), array('name' => 'required', 'value' => ''))));
		$before = $node['props'];
		_apply_catalog_item_view_bindings($node, array());
		$html = _render_tree_node($node, 0, 0);
		pg_assert_true((bool)preg_match('/<select id="side" class="card p-3 d-none d-md-block pg-hide-if-empty"[^>]*>\s*' . preg_quote($token, '/') . '\s*<\/select>/', $html), $value . ': the list with its classes');
		pg_assert_contains(' data-own="x"', $html, $value . ': its own attribute');
		pg_assert_contains(' name="' . $name . '"', $html, $value . ': the name the form is read by');
		pg_assert_false(strpos($html, 'other') !== false || strpos($html, ' disabled') !== false || strpos($html, 'sample') !== false, $value . ': nothing that would stop it');
		// A node that holds a required control is drawn whatever its conditions
		// say, and a box around it too.
		pg_assert_false(pg_sw_cond_holds_required($node), $value . ': its conditions are asked');
		pg_assert_same($before['_bindings']['eo_visible_if'], $node['props']['_bindings']['eo_visible_if'] ?? null, $value . ': Show only when');
		pg_assert_same($before['_bindings']['show_if'], $node['props']['_bindings']['show_if'] ?? null, $value . ': Show if');
		pg_assert_same($before['_bindParams'], $node['props']['_bindParams'] ?? null, $value . ': what it compares with');
		foreach (array('' => false, '<option value="1">A</option>' => true) as $options => $shown) {
			$out = pg_sw_finish_hide_empty(str_replace($token, $options, $html), 'catalog_item_view');
			pg_assert_same($shown, strpos($out, '<select') !== false, $value . ($shown ? ': filled, shown' : ': empty, gone'));
		}
	}
}

// The recipients to pick from: the first is chosen, the prompt cannot be, and
// the entry for a new name is marked for the script that opens its box.
function test_catalog_item_recipient_options()
{
	pg_assert_same('', pg_civ_recipient_options_html(array()), 'none');
	$add = lang('- add name below -');
	$html = pg_civ_recipient_options_html(array('' => '', 'myself' => 'myself', 'A "B"' => 'A <B>', $add => $add));
	pg_assert_same(1, substr_count($html, ' selected'), 'one is chosen');
	pg_assert_contains('<option value="myself" selected>myself</option>', $html);
	pg_assert_contains('<option value="A &quot;B&quot;">A &lt;B&gt;</option>', $html);
	pg_assert_contains('<option value="" disabled>', $html, 'the prompt');
	pg_assert_contains('<option value="' . h($add) . '" data-pg-recipient-add="1">', $html, 'a new recipient');
}
