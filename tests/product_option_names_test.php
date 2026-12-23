<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the names of a product page's option controls: an attribute
 * drawn as a list is labelled, one drawn as radios or buttons is a named
 * radio group (_civ_expand_variant_attr_markers()), no two elements share an
 * id when the design places the attributes twice, and the recipient list
 * has a name (_apply_catalog_item_view_bindings()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The attributes Color and Size in a style, placed $times times, as a DOM.
function product_option_names_test_dom($style, $times = 1)
{
	$marker = '<!--pg-variant-attr:' . base64_encode(json_encode(array('renderStyle' => $style))) . '-->';
	$html = _civ_expand_variant_attr_markers(
		str_repeat($marker, $times),
		array(
			7 => array('label' => 'Color & <finish>', 'options' => array(71 => 'Oak', 72 => 'Walnut')),
			8 => array('label' => 'Size', 'options' => array(81 => 'S')),
		),
		array(7 => 72, 8 => 81)
	);
	$dom = new DOMDocument();
	@$dom->loadHTML('<?xml encoding="utf-8"?><body>' . $html . '</body>');

	return new DOMXPath($dom);
}

// The text of the elements with id $id: one, or the ids clash.
function product_option_names_test_by_id($x, $id)
{
	$found = $x->query('//*[@id="' . $id . '"]');
	pg_assert_same(1, $found->length, 'one element with the id ' . $id);

	return $found->item(0);
}

function test_product_option_names_list_is_labelled()
{
	$x = product_option_names_test_dom('select', 2);
	$lists = $x->query('//select');
	pg_assert_same(4, $lists->length);

	foreach (array('Color & <finish>', 'Size', 'Color & <finish>', 'Size') as $i => $name) {
		$id = $lists->item($i)->getAttribute('id');
		pg_assert_true($id !== '', 'the list has an id');
		product_option_names_test_by_id($x, $id);
		$label = $x->query('//label[@for="' . $id . '"]');
		pg_assert_same(1, $label->length, 'one label for the list');
		pg_assert_same($name, $label->item(0)->textContent);
	}
}

function test_product_option_names_radios_are_a_named_group()
{
	foreach (array('radio', 'button_group', 'button_list', 'checkbox') as $style) {
		$x = product_option_names_test_dom($style, 2);
		$groups = $x->query('//*[@role="radiogroup"]');
		pg_assert_same(4, $groups->length, $style . ': a group for each attribute');
		pg_assert_same(0, $x->query('//*[@role="group"]')->length);

		foreach (array('Color & <finish>', 'Size', 'Color & <finish>', 'Size') as $i => $name) {
			$group = $groups->item($i);
			pg_assert_same($name, product_option_names_test_by_id($x, $group->getAttribute('aria-labelledby'))->textContent, $style);
			pg_assert_same(($i % 2) ? 1 : 2, $x->query('.//input[@type="radio"]', $group)->length, 'the radios are in it');
		}
	}
}

// The attributes placed twice, in any two styles: no id is used twice, each
// copy's radios are a group of their own with their choice checked, and the
// first copy has the ids it has when it stands alone.
function test_product_option_names_copies_are_apart()
{
	$styles = array('select', 'radio', 'button_group', 'button_list');
	// Option ids 2 and 3 are also the numbers of the later copies.
	$attrs = array(4 => array('label' => 'Color', 'options' => array(2 => 'Oak', 3 => 'Walnut')));

	foreach ($styles as $first) {
		foreach ($styles as $later) {
			$markers = array();
			foreach (array($first, $later, $later) as $style) {
				$markers[] = '<!--pg-variant-attr:' . base64_encode(json_encode(array('renderStyle' => $style))) . '-->';
			}
			$html = _civ_expand_variant_attr_markers(implode('', $markers), $attrs, array(4 => 3));
			$alone = _civ_expand_variant_attr_markers($markers[0], $attrs, array(4 => 3));
			pg_assert_same(0, strpos($html, $alone), $first . ': the first copy is as it stands alone');

			preg_match_all('/ id="([^"]+)"/', $html, $ids);
			pg_assert_same(array(), array_diff_assoc($ids[1], array_unique($ids[1])), $first . ' and ' . $later . ': no id twice');
			preg_match_all('/<label [^>]*for="([^"]+)"/', $html, $for);
			pg_assert_same(array(), array_diff($for[1], $ids[1]), 'every label names a control');
			preg_match_all('/ type="radio"[^>]* name="([^"]+)"[^>]* checked/', $html, $checked);
			$groups = ($first === 'select' ? 0 : 1) + ($later === 'select' ? 0 : 2);
			pg_assert_same($groups, count(array_unique($checked[1])), 'one radio checked in each group');
		}
	}
}

// The select a recipient_select binding becomes, for a node's attributes.
function product_option_names_test_recipient($attrs)
{
	$node = array(
		'type'  => 'semantic',
		'props' => array('tag' => 'select', 'cssClass' => 'form-select', '_attrs' => $attrs, '_bindings' => array('value' => 'recipient_select')),
	);
	_apply_catalog_item_view_bindings($node, array('recipient_options' => array('myself' => 'myself')));
	pg_assert_same(1, preg_match('/^<select [^>]*>/', $node['props']['html'], $m));

	return $m[0];
}

function test_product_option_names_recipient_list()
{
	pg_assert_contains(' aria-label="' . h(lang('Recipient')) . '"', product_option_names_test_recipient(array()));

	$own = product_option_names_test_recipient(array(array('name' => 'aria-label', 'value' => 'Send "it" to')));
	pg_assert_contains(' aria-label="Send &quot;it&quot; to"', $own, 'the name the design gives');
	pg_assert_same(1, substr_count($own, 'aria-label='));
}
