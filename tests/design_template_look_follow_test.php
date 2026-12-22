<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the Theatre, Restaurant, Driving School and Sports Club
 * templates follow the look and the palette beyond the fonts and the button
 * corner (tests/design_template_look_wins_test.php): badges without a fixed
 * corner, cards whose edge the look draws, titles in the look's weight,
 * edges on a dark page, neutral sample portraits, and no block element in a
 * paragraph, which a browser closes before it.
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

// Each template: the prefix of its own classes and the look it was drawn for.
function _tlf_templates()
{
	return array(
		'pinegrap-theatre'       => array('pth', 'luxe'),
		'pinegrap-restaurant'    => array('prt', 'elegant'),
		'pinegrap-drivingschool' => array('pdr', 'bold'),
		'pinegrap-sportsclub'    => array('psp', 'bold'),
	);
}

// Walks a tree: badges with a fixed corner, shadowed cards without the
// look's border, block elements in a paragraph and tinted sample portraits.
function _tlf_walk($node, $in_p, &$out)
{
	if (!is_array($node)) return;
	$props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
	$class = isset($props['cssClass']) && is_string($props['cssClass']) ? $props['cssClass'] : '';
	$classes = preg_split('/\s+/', trim($class));
	$tag = isset($props['tag']) ? strtolower((string)$props['tag']) : '';
	if (in_array('badge', $classes, true) && array_intersect(array('rounded-pill', 'rounded-0'), $classes)) $out[] = 'badge: ' . $class;
	if (in_array('card', $classes, true) && in_array('border-0', $classes, true) && in_array('shadow-sm', $classes, true)) $out[] = 'card: ' . $class;
	if ($in_p && in_array($tag, array('div', 'p', 'ul', 'ol', 'table', 'section'), true)) $out[] = 'in a paragraph: ' . $tag . ' ' . $class;
	if (isset($props['src']) && is_string($props['src']) && strpos($props['src'], 'placehold.co') !== false
		&& strpos($props['src'], '/f1f5f9/334155') === false) $out[] = 'portrait: ' . $props['src'];
	foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
		_tlf_walk($child, $in_p || $tag === 'p', $out);
	}
}

function test_design_template_look_follow_trees()
{
	foreach (array_keys(_tlf_templates()) as $id) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php');
		$email = pg_design_template_email_pages($tpl);
		$out = array();
		foreach ($tpl['pages'] as $p) {
			if (!isset($email[(string)$p['key']])) _tlf_walk($p['tree'], false, $out);
		}
		foreach ($tpl['shared'] as $key => $s) {
			if (strpos((string)$key, 'email_') !== 0) _tlf_walk($s['tree'], false, $out);
		}
		foreach ($tpl['widgets'] as $w) {
			if (isset($w['tree']) && is_array($w['tree'])) _tlf_walk($w['tree'], false, $out);
		}
		pg_assert_same(array(), array_slice(array_values(array_unique($out)), 0, 5), $id . ': the look and the palette reach every part');
	}
}

function test_design_template_look_follow_styles()
{
	foreach (_tlf_templates() as $id => $t) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/' . $id . '.php');
		$css = '';
		foreach (json_decode($tpl['assets']['css'], true) as $sheet) $css .= $sheet['content'] . "\n";
		pg_assert_contains('.' . $t[0] . '-display{font-family:var(--pg-font-heading);font-weight:var(--pg-heading-weight)', $css, $id . ': titles take the look\'s weight');
		pg_assert_contains(':is([data-pg-look="' . $t[1] . '"],[data-pg-look=""]) .' . $t[0] . '-display{', $css, $id . ': their own weight only under the own look');
		pg_assert_contains('[data-bs-theme=dark] :is(.btn-primary,.btn-secondary){--bs-btn-border-color:', $css, $id . ': a solid button keeps an edge on a dark page');
		pg_assert_contains('.card:not(.border-0),.list-group:not(.list-group-flush),.accordion:not(.accordion-flush)', $css, $id . ': cards, lists and accordions too');
		foreach (json_decode($tpl['assets']['fonts'], true) as $font) {
			if ($font['family'] !== 'Inter') continue;
			pg_assert_true(!array_diff(array('700', '800'), $font['weights']), $id . ': Inter in the weights other looks set');
		}
	}
}
