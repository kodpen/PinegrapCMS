<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line of a shop card that holds the price and Add to cart in
 * the shipped design templates: a button on one line beside a long price
 * does not fit a narrow card, so the line lets it go under the price.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');

// Whether a node is an Add to cart button that stays on one line.
function _test_tpl_buy_line_button($node)
{
	$props = isset($node['props']) ? $node['props'] : array();
	return isset($props['_bindings']['action']) && $props['_bindings']['action'] === 'catalog_add_to_cart'
		&& in_array('text-nowrap', explode(' ', isset($props['cssClass']) ? (string)$props['cssClass'] : ''), true);
}

function test_design_template_buy_line_lets_the_button_wrap()
{
	$faults = array();
	// Lines in cards wide enough for the longest sample price on every window.
	$wide = array('pinegrap-news subscription_plans', 'pinegrap-charity donate_catalog');
	$lines = 0;
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		foreach (_tpl_threads_tpl($id)['widgets'] as $key => $w) {
			if (!isset($w['tree']) || !is_array($w['tree'])) continue;
			foreach (_tpl_threads_nodes($w['tree']) as $node) {
				if (empty($node['children']) || count($node['children']) < 2) continue;
				$class = explode(' ', isset($node['props']['cssClass']) ? (string)$node['props']['cssClass'] : '');
				if (!in_array('d-flex', $class, true) || !in_array('justify-content-between', $class, true)) continue;
				if (!array_filter($node['children'], '_test_tpl_buy_line_button')) continue;
				$lines++;
				if (!in_array('flex-wrap', $class, true) && !in_array($id . ' ' . $key, $wide, true)) $faults[] = $id . ' ' . $key . ': ' . implode(' ', $class);
			}
		}
	}
	pg_assert_same(array(), $faults, 'the price and the button may stand under each other');
	pg_assert_true($lines > 20, 'the buy lines were found: ' . $lines);
}
