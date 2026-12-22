<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the Real Estate, Portfolio, App Studio and Launch design
 * templates hold together under any look and palette: a badge takes the
 * look's corner, a filled card the look's edge and a frameless one no
 * shadow, a solid button keeps an edge on a dark ground, the sample
 * pictures are neutral and the body font has the weights the looks set.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');

// The class lists of the nodes under $node, e-mail parts left to the caller.
function _tce_classes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props']['cssClass']) && is_string($node['props']['cssClass'])) {
		$out[] = preg_split('/\s+/', trim($node['props']['cssClass']));
	}
	foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
		_tce_classes($child, $out);
	}
}

// What a class list fixes that the look should give, or ''.
function _tce_fault($c)
{
	$has = function ($name) use ($c) { return in_array($name, $c, true); };
	if ($has('badge') && ($has('rounded-pill') || $has('rounded-0'))) return 'badge corner';
	if ($has('card') && $has('border-0')) {
		if ($has('bg-transparent')) return $has('shadow-none') ? '' : 'shadow of a frameless card';
		if (!$has('bg-body-tertiary')) return 'card edge';
	}
	return '';
}

function test_design_template_card_edges_finder()
{
	pg_assert_same('badge corner', _tce_fault(array('badge', 'rounded-pill')), 'a pill badge');
	pg_assert_same('card edge', _tce_fault(array('card', 'border-0', 'shadow-sm')), 'a filled card without the look\'s border');
	pg_assert_same('shadow of a frameless card', _tce_fault(array('card', 'border-0', 'bg-transparent')), 'a frameless card with the look\'s shadow');
	pg_assert_same('', _tce_fault(array('card', 'border-0', 'bg-body-tertiary')), 'a grey panel stands on its fill');
	pg_assert_same('', _tce_fault(array('card', 'shadow-sm')), 'a card with its border');
}

function test_design_template_card_edges_templates()
{
	foreach (array('realestate', 'portfolio', 'appstudio', 'launch') as $name) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-' . $name . '.php');
		$email = pg_design_template_email_pages($tpl);
		$classes = array();
		foreach ($tpl['pages'] as $p) {
			if (!isset($email[(string)$p['key']])) _tce_classes($p['tree'], $classes);
		}
		foreach (array('shared', 'widgets') as $set) {
			foreach ($tpl[$set] as $key => $item) {
				if (strpos((string)$key, 'email_') !== 0 && isset($item['tree'])) _tce_classes($item['tree'], $classes);
			}
		}
		pg_assert_true(count($classes) > 500, $name . ': the trees were walked');
		$faults = array();
		foreach ($classes as $c) {
			$fault = _tce_fault($c);
			if ($fault !== '') $faults[] = $fault . ': ' . implode(' ', $c);
		}
		pg_assert_same(array(), array_values(array_unique($faults)), $name . ': the look gives badge corners and card edges');

		$styles = json_decode($tpl['assets']['css'], true);
		pg_assert_true(strpos(json_encode($styles), '[data-bs-theme=dark] :is(.btn-primary,.btn-secondary){--bs-btn-border-color:') !== false, $name . ': a solid button has an edge on a dark ground');

		$inter = array();
		foreach (json_decode($tpl['assets']['fonts'], true) as $f) {
			if ($f['family'] === 'Inter') $inter = $f['weights'];
		}
		pg_assert_true(in_array('700', $inter, true) && in_array('800', $inter, true), $name . ': Inter has the weights Layered and Pill set');

		preg_match_all('~placehold\.co\\\\?/\d+x\d+\\\\?/([0-9a-f]{6})\\\\?/([0-9a-f]{6})~', json_encode(array($tpl['pages'], $tpl['shared'], $tpl['widgets'])), $m);
		$tones = array_values(array_unique(array_map(function ($a, $b) { return $a . '/' . $b; }, $m[1], $m[2])));
		pg_assert_same(array('f1f5f9/334155'), $tones, $name . ': neutral sample pictures');
	}
}
