<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a product page made from the editor's layout lists what a bundle
 * holds, for a bundle alone: the shared layout, the gallery's two layouts, and
 * every shipped design template that has a product page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_starters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
require_once(__DIR__ . '/helpers/template_threads.php');

function design_template_bundle_contents_test_boxes($nodes, &$found = array())
{
	foreach ((array) $nodes as $node) {
		if (isset($node['props']['_bindings']['eo_visible_if']) && ($node['props']['_bindings']['eo_visible_if'] === 'is_bundle')) $found[] = $node;
		if (!empty($node['children'])) design_template_bundle_contents_test_boxes($node['children'], $found);
	}
	return $found;
}

function test_design_template_bundle_contents_in_the_shared_layout()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($js, "case 'catalog_item_view': {", strpos($js, 'function _buildStarterTree('));
	$case = substr($js, $from, strpos($js, "\n            case '", $from + 10) - $from);

	pg_assert_same(1, substr_count($case, "source: 'product.bundle_items'"), 'the list');
	pg_assert_same(1, substr_count($case, "eo_visible_if: 'is_bundle'"), 'a plain product draws none of it');
	foreach (array('__bundle_item_quantity', '__bundle_item_url', '__bundle_item_short_description') as $token) {
		pg_assert_contains("'" . $token . "'", $case);
	}
}

function test_design_template_bundle_contents_in_the_gallery_layouts()
{
	foreach (pg_sw_starters('catalog_item_view') as $starter) {
		$boxes = design_template_bundle_contents_test_boxes($starter['body']);
		pg_assert_same(1, count($boxes), $starter['key']);
		pg_assert_contains('product.bundle_items', json_encode($boxes));
		pg_assert_contains('pg-hide-if-empty', $boxes[0]['props']['cssClass'], 'no heading over an empty list');
	}
}

// Every template that sells opens its product page with the shared layout.
function test_design_template_bundle_contents_in_every_shop()
{
	$pages = 0;
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		foreach (_tpl_threads_tpl($id)['widgets'] as $key => $w) {
			if (pg_sw_widget_kind(isset($w['config']) ? $w['config'] : null) !== 'catalog_item_view') continue;
			$pages++;
			pg_assert_same('starter', $w['tree'], $id . '/' . $key);
		}
	}
	pg_assert_true($pages >= 36);
}
