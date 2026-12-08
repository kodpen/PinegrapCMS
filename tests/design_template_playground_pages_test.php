<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Playground design template since 1.2.0: the ink outlines
 * that follow the colour mode, the home page's ribbon (Marquee: Big Words)
 * and instant photos (Gallery: Polaroid), the about page's counters (Stats:
 * Counter) and where the pages move. Pure: the template file is read as the
 * template loader reads it, and the trees are walked, with no database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_plpages_tpl()
{
	static $tpl = null;
	if ($tpl === null) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-playground.php');
	}
	return $tpl;
}

function _test_plpages_page($key)
{
	foreach (_test_plpages_tpl()['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

// Every node of a tree, depth first.
function _test_plpages_nodes($node)
{
	$out = array($node);
	if (!empty($node['children'])) {
		foreach ($node['children'] as $child) {
			$out = array_merge($out, _test_plpages_nodes($child));
		}
	}
	return $out;
}

function _test_plpages_attr($node, $name)
{
	if (empty($node['props']['_attrs'])) return null;
	foreach ($node['props']['_attrs'] as $a) {
		if ($a['name'] === $name) return $a['value'];
	}
	return null;
}

function _test_plpages_has_class($node, $class)
{
	$cls = isset($node['props']['cssClass']) ? $node['props']['cssClass'] : '';
	return in_array($class, preg_split('/\s+/', $cls), true);
}

function _test_plpages_find($key, $class)
{
	$out = array();
	foreach (_test_plpages_nodes(_test_plpages_page($key)['tree']) as $n) {
		if (_test_plpages_has_class($n, $class)) $out[] = $n;
	}
	return $out;
}

function test_playground_pages_version_and_styles()
{
	$tpl = _test_plpages_tpl();
	pg_assert_true(version_compare($tpl['version'], '1.2.0', '>='), 'the version moved for the polish');
	$styles = json_decode($tpl['assets']['css'], true);
	$css = $styles[0]['content'];
	foreach (array('.pg-marquee-viewport', '.pg-tilt', '.pg-ratio-1x1', '.pl-ink{border-color:var(--bs-emphasis-color)!important}') as $rule) {
		pg_assert_contains($rule, $css, 'the User Styles carry ' . $rule);
	}
}

function test_playground_pages_ink_follows_the_colour_mode()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-playground.php');
	pg_assert_true(strpos($src, 'border-dark') === false, 'no outline stays black in a dark design');
	pg_assert_true(count(_test_plpages_find('home', 'pl-ink')) > 5, 'the home page outlines are ink');
}

function test_playground_pages_ribbon()
{
	$bands = _test_plpages_find('home', 'pg-marquee');
	pg_assert_same(1, count($bands), 'one ribbon on the home page');
	$groups = array();
	$viewport = null;
	foreach (_test_plpages_nodes($bands[0]) as $n) {
		if (_test_plpages_has_class($n, 'pg-marquee-group')) $groups[] = $n;
		if (_test_plpages_has_class($n, 'pg-marquee-viewport')) $viewport = $n;
	}
	pg_assert_same(2, count($groups), 'a group and its copy');
	pg_assert_true(_test_plpages_attr($groups[0], 'aria-hidden') === null, 'the first group is read');
	pg_assert_same('true', _test_plpages_attr($groups[1], 'aria-hidden'), 'the copy is hidden from screen readers');
	pg_assert_same('region', _test_plpages_attr($viewport, 'role'), 'the viewport is a named region');
	pg_assert_same('0', _test_plpages_attr($viewport, 'tabindex'), 'the viewport scrolls with the keyboard');
	pg_assert_same(1, count(_test_plpages_find('home', 'pg-marquee-pause')), 'the ribbon has its pause control');
}

function test_playground_pages_photos_do_not_play_by_themselves()
{
	pg_assert_same(0, count(_test_plpages_find('home', 'carousel')), 'the autoplaying carousel left');
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-playground.php');
	pg_assert_true(strpos($src, 'data-bs-ride') === false, 'nothing plays by itself');
	$prints = _test_plpages_find('home', 'pg-tilt');
	pg_assert_same(4, count($prints), 'four instant photos');
	foreach ($prints as $p) {
		pg_assert_same('figure', $p['props']['tag'], 'a photo is a figure');
	}
}

function test_playground_pages_counters_and_motion()
{
	$counts = 0;
	foreach (array('home', 'about', 'projects') as $key) {
		$moving = 0;
		foreach (_test_plpages_nodes(_test_plpages_page($key)['tree']) as $n) {
			if (empty($n['props']['_fx'])) continue;
			$moving++;
			pg_assert_true(pg_fx_normalize($n['props']['_fx']) !== null, $key . ': every effect is one the platform plays');
			pg_assert_true($n['type'] !== 'shared_ref', $key . ': no effect sits on a widget or shared component');
			if ($n['props']['_fx']['effect'] === 'count') $counts++;
		}
		pg_assert_true($moving > 0, $key . ' moves');
	}
	pg_assert_same(4, $counts, 'the about page counts four figures up');
}
