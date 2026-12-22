<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Photography Studio, Wedding, Construction Firm and Community
 * Forum design templates following the look and the palette a design wears:
 * the corner of badges, the edge of cards, the sample portraits, the
 * breadcrumb, the dark theme's lines, and the parts that had lost their
 * place (the wedding's invitation card, the photographer's step marks).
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

// Every class list of a template, its e-mail pages and parts left out.
function _ttp_classes($tpl)
{
	$out = array();
	$walk = function ($node) use (&$walk, &$out) {
		if (!is_array($node)) return;
		foreach (array('cssClass', 'class', 'className') as $k) {
			if (isset($node['props'][$k]) && is_string($node['props'][$k])) $out[] = $node['props'][$k];
		}
		foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $c) $walk($c);
	};
	$email = pg_design_template_email_pages($tpl);
	foreach ($tpl['pages'] as $p) {
		if (!isset($email[(string)$p['key']])) $walk($p['tree']);
	}
	foreach ($tpl['shared'] as $key => $s) {
		if (strpos((string)$key, 'email_') !== 0) $walk($s['tree']);
	}
	foreach ($tpl['widgets'] as $key => $w) {
		if ($key !== 'email_comment' && isset($w['tree'])) $walk($w['tree']);
	}
	return $out;
}

function _ttp_css($tpl)
{
	$css = '';
	foreach (json_decode($tpl['assets']['css'], true) as $sheet) {
		$css .= is_array($sheet) ? implode("\n", array_filter($sheet, 'is_string')) : (string)$sheet;
	}
	return $css;
}

function test_theme_pass_corners_and_edges_follow_the_look()
{
	foreach (array('photo' => '2.1.1', 'wedding' => '2.1.1', 'construction' => '2.1.1', 'forum' => '1.4.1') as $t => $version) {
		$tpl = pg_design_template('pinegrap-' . $t);
		pg_assert_true(version_compare($tpl['version'], $version, '>='), $t . ': the version is raised');
		foreach (_ttp_classes($tpl) as $class) {
			$list = preg_split('/\s+/', trim($class));
			if (in_array('badge', $list, true)) {
				pg_assert_true(!array_intersect(array('rounded-pill', 'rounded-0'), $list), $t . ': a badge takes the look\'s corner: ' . $class);
			}
			if (in_array('card', $list, true) && in_array('shadow-sm', $list, true)) {
				pg_assert_true(!in_array('border-0', $list, true), $t . ': a card takes the look\'s edge: ' . $class);
			}
			pg_assert_true(!in_array('text-bg-warning', $list, true), $t . ': no fixed yellow badge: ' . $class);
		}
	}
}

function test_theme_pass_no_palette_colour_is_written_out()
{
	foreach (array('photo', 'wedding', 'construction', 'forum') as $t) {
		$json = json_encode(pg_design_template('pinegrap-' . $t), JSON_UNESCAPED_SLASHES);
		preg_match_all('~placehold\.co/\d+x\d+/([0-9a-f]{6}/[0-9a-f]{6})~', $json, $m);
		pg_assert_same(array(), array_values(array_diff(array_unique($m[1]), array('f1f5f9/334155'))), $t . ': the sample portraits are neutral');
		pg_assert_true(strpos($json, 'link-secondary text-decoration-none') === false, $t . ': the breadcrumb is not the second colour');
	}
}

function test_theme_pass_dark_theme_keeps_its_shapes()
{
	foreach (array('photo', 'wedding', 'construction', 'forum') as $t) {
		$css = _ttp_css(pg_design_template('pinegrap-' . $t));
		pg_assert_true(strpos($css, '[data-bs-theme=dark] .btn-primary{--bs-btn-border-color:var(--pg-primary-line') !== false, $t . ': a filled button has an edge in the dark theme');
	}
	$photo = pg_design_template('pinegrap-photo');
	pg_assert_true(strpos(_ttp_css($photo), '[data-bs-theme=dark] .pph-film{') !== false, 'the filmstrip has its dark rule');
	$film = 0;
	$steps = 0;
	foreach (_ttp_classes($photo) as $class) {
		if (strpos($class, 'pg-photo-strip') !== false && strpos($class, 'pph-film') !== false) $film++;
		if (strpos($class, 'pph-step') !== false && strpos($class, 'rounded-circle') !== false) $steps++;
	}
	pg_assert_same(1, $film, 'the filmstrip wears it');
	pg_assert_true($steps >= 3, 'the step numbers have one size');
}

function test_theme_pass_wedding_invitation_lies_over_the_photo()
{
	$found = 0;
	foreach (_ttp_classes(pg_design_template('pinegrap-wedding')) as $class) {
		if (strpos($class, 'pg-wedding-invite') === false) continue;
		$found++;
		// A margin utility is !important and undoes the block's overlap.
		pg_assert_true(!preg_match('/(^|\s)(m|mt|my)-(lg-)?\d/', $class), 'no top margin utility on the invitation card');
	}
	pg_assert_same(1, $found, 'one invitation card');
}
