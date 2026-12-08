<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hello design template since 2.7.0: the home page's tile grid
 * on the Bento: Features block's structure, and the motion of the home,
 * about and services pages. Pure: the template file is read as the template
 * loader reads it, and the trees are walked, with no database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _test_hellomotion_tpl()
{
	static $tpl = null;
	if ($tpl === null) {
		$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/hello-pinegrap.php');
	}
	return $tpl;
}

function _test_hellomotion_page($key)
{
	foreach (_test_hellomotion_tpl()['pages'] as $p) {
		if ($p['key'] === $key) return $p;
	}
	return null;
}

// Every node of a tree, depth first.
function _test_hellomotion_nodes($node)
{
	$out = array($node);
	if (!empty($node['children'])) {
		foreach ($node['children'] as $child) {
			$out = array_merge($out, _test_hellomotion_nodes($child));
		}
	}
	return $out;
}

function _test_hellomotion_classes($node)
{
	$cls = isset($node['props']['cssClass']) ? $node['props']['cssClass'] : '';
	return preg_split('/\s+/', trim($cls));
}

function _test_hellomotion_named($tree, $name)
{
	foreach (_test_hellomotion_nodes($tree) as $n) {
		if (isset($n['props']['customName']) && $n['props']['customName'] === $name) return $n;
	}
	return null;
}

function test_hello_motion_version_and_pages()
{
	$tpl = _test_hellomotion_tpl();
	pg_assert_true(version_compare($tpl['version'], '2.7.0', '>='), 'the version moved for the polish');

	foreach (array('home', 'about', 'services') as $key) {
		$page = _test_hellomotion_page($key);
		pg_assert_true(is_array($page), "$key is a page");
		$effects = 0;
		foreach (_test_hellomotion_nodes($page['tree']) as $n) {
			if (!isset($n['props']['_fx'])) continue;
			$effects++;
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: $field is kept as written");
			}
			// A widget's tree is the widget's: its list moves on a wrapper.
			pg_assert_false($n['type'] === 'shared_ref', "$key: no motion on a widget or shared node");
		}
		pg_assert_true($effects > 0, "$key: the page moves");
	}

	// Only the open pages move: the account, shop, staff and e-mail pages
	// and every widget stay still.
	foreach ($tpl['pages'] as $p) {
		if (in_array($p['key'], array('home', 'about', 'services'), true)) continue;
		foreach (_test_hellomotion_nodes($p['tree']) as $n) {
			pg_assert_false(isset($n['props']['_fx']), $p['key'] . ' stays still');
		}
	}
	foreach ($tpl['widgets'] as $wkey => $w) {
		if (!isset($w['tree']) || !is_array($w['tree'])) continue;
		foreach (_test_hellomotion_nodes($w['tree']) as $n) {
			pg_assert_false(isset($n['props']['_fx']), "widget $wkey stays still");
		}
	}
}

function test_hello_motion_hero_and_counts()
{
	$home = _test_hellomotion_page('home')['tree'];
	$hero = _test_hellomotion_named($home, lang('Hero'));
	pg_assert_true($hero !== null, 'the home page has its hero');
	$fx = $hero['children'][0]['props']['_fx'];
	pg_assert_same('fade', $fx['effect'], 'the hero fades in');
	pg_assert_same('load', $fx['trigger'], 'on load, not on view: it is on the first screen');

	// Counts only where the figure is an amount: a year or 24/7 stays as written.
	$counted = array();
	foreach (array('home', 'about') as $key) {
		foreach (_test_hellomotion_nodes(_test_hellomotion_page($key)['tree']) as $n) {
			if (isset($n['props']['_fx']['effect']) && $n['props']['_fx']['effect'] === 'count') $counted[] = $n['props']['text'];
		}
	}
	pg_assert_true(in_array('350+', $counted, true), 'a number of projects counts up');
	pg_assert_false(in_array('2015', $counted, true), 'the founding year does not count up');
	pg_assert_false(in_array('24/7', $counted, true), 'a time span does not count up');
}

// The features are tiles of the Bento: Features block's structure, drawn in
// the theme's colours only.
function test_hello_motion_feature_tiles()
{
	$home = _test_hellomotion_page('home')['tree'];
	$features = _test_hellomotion_named($home, lang('Features'));
	pg_assert_true($features !== null, 'the home page keeps its Features section');

	$row = null;
	foreach (_test_hellomotion_nodes($features) as $n) {
		if ($n['type'] === 'row') $row = $n;
	}
	pg_assert_true($row !== null, 'the tiles are a row');
	pg_assert_same('slide-up', $row['props']['_fx']['effect'], 'the tiles rise');
	pg_assert_true($row['props']['_fx']['stagger'] > 0, 'one after another');

	$names = array();
	foreach ($row['children'] as $c) $names[] = $c['props']['customName'];
	pg_assert_same(array(lang('Wide Tile'), lang('Stat Tile'), lang('Icon Tile'), lang('Picture Tile')), $names, 'the block\'s tiles, in its order');

	$wide = $row['children'][0];
	pg_assert_same(array('8', '7'), array($wide['props']['md'], $wide['props']['lg']), 'the wide tile takes the wider column');
	pg_assert_true(in_array('text-bg-primary', _test_hellomotion_classes($wide['children'][0]), true), 'the wide tile is in the palette\'s main colour, with its readable text');

	$fixed = array('text-white', 'text-black', 'text-dark', 'text-light', 'bg-white', 'bg-black', 'bg-dark', 'bg-light');
	foreach (_test_hellomotion_nodes($row) as $n) {
		pg_assert_same(array(), array_values(array_intersect($fixed, _test_hellomotion_classes($n))), 'no fixed colour in the tiles');
		pg_assert_false(isset($n['props']['_attrs']) && in_array('data-bs-theme', array_column($n['props']['_attrs'], 'name'), true), 'no tile forces a colour mode');
		if (in_array('text-primary', _test_hellomotion_classes($n), true)) {
			pg_assert_true(false, 'a figure on a tinted tile uses the -emphasis shade, readable in light and dark');
		}
	}
	$h2 = 0;
	foreach (_test_hellomotion_nodes($features) as $n) {
		if ((isset($n['props']['tag']) ? $n['props']['tag'] : '') === 'h2') $h2++;
	}
	pg_assert_same(1, $h2, 'one h2 heads the tiles');
}

// The services page's cards are h3 under a heading of their own.
function test_hello_motion_services_outline()
{
	$tree = _test_hellomotion_page('services')['tree'];
	$section = _test_hellomotion_named($tree, lang('Our Services'));
	$tags = array();
	foreach (_test_hellomotion_nodes($section) as $n) {
		if (isset($n['props']['contentType']) && $n['props']['contentType'] === 'heading') $tags[] = $n['props']['tag'];
	}
	pg_assert_same('h2', $tags[0], 'an h2 comes before the cards');
}
