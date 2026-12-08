<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the look a design wears giving its fonts and its button corner:
 * the look's key on <html> (pg_design_worn_look(), pg_design_look_attr_apply()
 * in includes/fn/design_themes.php), and in every shipped design template no
 * btn node with a fixed corner (rounded-pill, rounded-0) and no font token
 * declared outside a [data-pg-look] rule, but for the templates not moved
 * yet, whose list may only shrink.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_themes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');

// The templates whose buttons or fonts do not follow the look yet. A theme
// step takes its templates off; nothing is added.
function _tlw_pending()
{
	return array(
		'pinegrap-appstudio', 'pinegrap-architecture', 'pinegrap-bakery', 'pinegrap-brewery',
		'pinegrap-campsite', 'pinegrap-carrental', 'pinegrap-charity', 'pinegrap-cityhall',
		'pinegrap-clinic', 'pinegrap-construction', 'pinegrap-courses', 'pinegrap-coworking',
		'pinegrap-dealership', 'pinegrap-drivingschool', 'pinegrap-events', 'pinegrap-ferry',
		'pinegrap-filmstudio', 'pinegrap-florist', 'pinegrap-forum', 'pinegrap-gallery',
		'pinegrap-gym', 'pinegrap-homeservices', 'pinegrap-hotel', 'pinegrap-launch',
		'pinegrap-law', 'pinegrap-library', 'pinegrap-magazine', 'pinegrap-marina',
		'pinegrap-market', 'pinegrap-museum', 'pinegrap-music', 'pinegrap-news',
		'pinegrap-pharmacy', 'pinegrap-photo', 'pinegrap-planetarium', 'pinegrap-playground',
		'pinegrap-podcast', 'pinegrap-portfolio', 'pinegrap-realestate', 'pinegrap-recruitment',
		'pinegrap-restaurant', 'pinegrap-salon', 'pinegrap-school', 'pinegrap-skiresort',
		'pinegrap-social', 'pinegrap-sportsclub', 'pinegrap-theatre', 'pinegrap-travel',
		'pinegrap-veterinary', 'pinegrap-wedding', 'pinegrap-zoo',
	);
}

// The class lists of the btn nodes in $node that fix a corner.
function _tlw_fixed_corner_buttons($node, &$out)
{
	if (!is_array($node)) return;
	$props = (isset($node['props']) && is_array($node['props'])) ? $node['props'] : array();
	foreach (array('cssClass', 'class', 'className') as $k) {
		if (!isset($props[$k]) || !is_string($props[$k])) continue;
		$classes = preg_split('/\s+/', trim($props[$k]));
		if (in_array('btn', $classes, true) && (in_array('rounded-pill', $classes, true) || in_array('rounded-0', $classes, true))) {
			$out[] = $props[$k];
		}
	}
	foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $child) {
		_tlw_fixed_corner_buttons($child, $out);
	}
}

// The font tokens a stylesheet declares outside a rule under [data-pg-look]:
// one "selector: --pg-font-x" line each.
function _tlw_loose_font_tokens($css)
{
	$css = preg_replace('~/\*.*?\*/~s', '', (string)$css);
	$out = array();
	// Each declaration of a font token, with the selectors open around it.
	if (!preg_match_all('/--pg-font-[a-z0-9-]+\s*:/i', $css, $m, PREG_OFFSET_CAPTURE)) return $out;
	foreach ($m[0] as $hit) {
		$stack = array();
		$start = 0;
		for ($i = 0; $i < $hit[1]; $i++) {
			$c = $css[$i];
			if ($c === '{') {
				$stack[] = trim(substr($css, $start, $i - $start));
				$start = $i + 1;
			} elseif ($c === '}') {
				array_pop($stack);
				$start = $i + 1;
			} elseif ($c === ';') {
				$start = $i + 1;
			}
		}
		$scoped = false;
		foreach ($stack as $sel) {
			if (stripos($sel, '[data-pg-look') !== false) $scoped = true;
		}
		if (!$scoped) $out[] = implode(' > ', $stack) . ': ' . rtrim(trim($hit[0]), ': ');
	}
	return $out;
}

// What does not follow the look in one template: array of lines.
function _tlw_template_faults($tpl)
{
	$faults = array();
	$email = pg_design_template_email_pages($tpl);
	foreach ((isset($tpl['pages']) && is_array($tpl['pages'])) ? $tpl['pages'] : array() as $p) {
		if (isset($email[(string)$p['key']])) continue;
		$hits = array();
		_tlw_fixed_corner_buttons(isset($p['tree']) ? $p['tree'] : null, $hits);
		foreach ($hits as $h) $faults[] = 'page ' . $p['key'] . ': ' . $h;
	}
	foreach ((isset($tpl['shared']) && is_array($tpl['shared'])) ? $tpl['shared'] : array() as $key => $s) {
		if (strpos((string)$key, 'email_') === 0) continue;
		$hits = array();
		_tlw_fixed_corner_buttons(isset($s['tree']) ? $s['tree'] : null, $hits);
		foreach ($hits as $h) $faults[] = 'shared ' . $key . ': ' . $h;
	}
	foreach ((isset($tpl['widgets']) && is_array($tpl['widgets'])) ? $tpl['widgets'] : array() as $key => $w) {
		$hits = array();
		_tlw_fixed_corner_buttons(isset($w['tree']) ? $w['tree'] : null, $hits);
		foreach ($hits as $h) $faults[] = 'widget ' . $key . ': ' . $h;
	}
	$css = (isset($tpl['assets']['css']) && is_string($tpl['assets']['css'])) ? json_decode($tpl['assets']['css'], true) : null;
	foreach (is_array($css) ? $css : array() as $sheet) {
		if (!is_array($sheet) || !isset($sheet['content'])) continue;
		foreach (_tlw_loose_font_tokens($sheet['content']) as $line) $faults[] = 'css: ' . $line;
	}
	return $faults;
}

function test_design_template_look_wins_shipped_templates()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	pg_assert_true(is_array($files) && count($files) > 0, 'the shipped templates are found');
	$pending = array_flip(_tlw_pending());
	$seen = array();
	foreach ($files ? $files : array() as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl) || empty($tpl['pages'])) continue;
		$id = basename($file, '.php');
		$seen[$id] = true;
		$faults = _tlw_template_faults($tpl);
		if (isset($pending[$id])) {
			// A pending template that follows the look leaves the list.
			pg_assert_true(count($faults) > 0, $id . ': follows the look; take it off the pending list');
		} else {
			pg_assert_same(array(), array_slice($faults, 0, 5), $id . ': no fixed button corner and no font token outside [data-pg-look]');
		}
	}
	foreach (array_keys($pending) as $id) {
		pg_assert_true(isset($seen[$id]), $id . ': a pending template is a shipped one');
	}
	pg_assert_true(count($pending) <= 51, 'the pending list only shrinks');
}

function test_design_template_look_wins_finders()
{
	$hits = array();
	_tlw_fixed_corner_buttons(array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'link', 'props' => array('cssClass' => 'btn btn-primary rounded-pill px-4')),
		array('type' => 'link', 'props' => array('cssClass' => 'btn btn-outline-dark rounded-0')),
		array('type' => 'semantic', 'props' => array('cssClass' => 'badge rounded-pill')),
		array('type' => 'link', 'props' => array('cssClass' => 'btn btn-primary rounded-3')),
		array('type' => 'link', 'props' => array('cssClass' => 'btn-close rounded-pill')),
	)), $hits);
	pg_assert_same(array('btn btn-primary rounded-pill px-4', 'btn btn-outline-dark rounded-0'), $hits, 'only btn nodes with a fixed corner');

	pg_assert_same(array(':root,[data-bs-theme]: --pg-font-heading', '@media (min-width: 1px) > .x: --pg-font-body'),
		_tlw_loose_font_tokens(':root,[data-bs-theme]{--pg-font-heading:"A";color:red}'
			. '/* [data-pg-look] */ @media (min-width: 1px){.x{--pg-font-body:"B"}}'),
		'a font token outside [data-pg-look] is found, with its selectors');
	pg_assert_same(array(),
		_tlw_loose_font_tokens('[data-pg-look="organic"],[data-pg-look=""]{--pg-font-heading:"A"}'
			. '@media (min-width: 1px){[data-pg-look=""] [data-bs-theme]{--pg-font-body:"B"}} h1{font-family:var(--pg-font-heading)}'),
		'scoped declarations and uses of a token pass');
}

function test_design_template_look_wins_worn_look()
{
	pg_assert_same('organic', pg_design_worn_look('organic', 'bootstrap5'), 'a built-in look is worn');
	pg_assert_same('organic', pg_design_worn_look(' Organic ', ''), 'the key is read as stored; an empty framework is Bootstrap');
	pg_assert_same('', pg_design_worn_look('', 'bootstrap5'), 'no look');
	pg_assert_same('', pg_design_worn_look('nope', 'bootstrap5'), 'an unknown key is none');
	pg_assert_same('', pg_design_worn_look('organic', 'custom'), 'a design without Bootstrap wears no look');
}

function test_design_template_look_wins_attr_apply()
{
	pg_assert_same('<!DOCTYPE html><html data-pg-look="organic" lang="en"><head></head></html>',
		pg_design_look_attr_apply('<!DOCTYPE html><html lang="en"><head></head></html>', 'organic'), 'the key goes on <html>');
	pg_assert_same('<html data-pg-look="" lang="en" data-bs-theme="dark">',
		pg_design_look_attr_apply('<html lang="en" data-pg-look="paper" data-bs-theme="dark">', ''), 'an empty key replaces one already there');
	pg_assert_same('<html data-pg-look="pill"><body><html data-pg-look="x"></body>',
		pg_design_look_attr_apply('<html><body><html data-pg-look="x"></body>', 'pill'), 'only the first <html>');
	pg_assert_same('<div>no page</div>', pg_design_look_attr_apply('<div>no page</div>', 'pill'), 'markup without <html> is unchanged');
	pg_assert_same('<html data-pg-look="&quot;x">', pg_design_look_attr_apply('<html>', '"x'), 'the value is escaped');
}
