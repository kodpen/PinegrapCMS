<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the palettes of four colours and the looks Pill, Layered and
 * Paper (includes/fn/design_themes.php): pg_design_palette_css() writes the
 * two-colour stylesheet byte for byte without a paper and an accent, the
 * paper reaches the page and the soft surfaces in light mode only, the
 * accent carries the text that reads on it, the new palettes are listed
 * first with the drawn values, and the new looks keep their character.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The text of $var in the block that starts with $selector; null when the
// block or the variable is missing.
function design_theme_paper_accent_test_var($css, $selector, $var)
{
	$start = strpos($css, $selector . ' {');
	if ($start === false) return null;
	$end = strpos($css, "\n}", $start);
	$block = substr($css, $start, $end - $start);
	if (!preg_match('/\s' . preg_quote($var, '/') . ':\s*([^\n]+);/', $block, $m)) return null;
	return $m[1];
}

function test_design_theme_paper_accent_without_them_is_the_two_colour_stylesheet()
{
	foreach (pg_design_palettes() as $key => $p) {
		$two = pg_design_palette_css($p['primary'], $p['secondary'], $p['name']);
		pg_assert_same($two, pg_design_palette_css($p['primary'], $p['secondary'], $p['name'], '', ''), $key . ': empty paper and accent change nothing');
		pg_assert_false(strpos($two, '--pg-paper') !== false || strpos($two, '--pg-accent') !== false, $key . ': no paper or accent written without them');
	}
	pg_assert_contains('Generated from #2563eb and #475569. */', pg_design_palette_css('#2563eb', '#475569'), 'the comment line of two colours stays');
}

function test_design_theme_paper_accent_refuses_a_colour_that_is_not_hex()
{
	pg_assert_same(false, pg_design_palette_css('#a8492a', '#2f3e46', '', 'cream'), 'a paper that is not a colour');
	pg_assert_same(false, pg_design_palette_css('#a8492a', '#2f3e46', '', '', '#12345'), 'an accent that is not a colour');
	pg_assert_true(is_string(pg_design_palette_css('#a8492a', '#2f3e46', '', '#fff')), 'a three-digit paper is a colour');
}

function test_design_theme_paper_accent_paper_is_the_light_page_only()
{
	$light = ":root,\n[data-bs-theme=light]";
	$css = pg_design_palette_css('#a8492a', '#2f3e46', 'Terracotta', '#fbf6f0');
	pg_assert_contains('Generated from #a8492a, #2f3e46 and paper #fbf6f0. */', $css, 'the comment names the paper');
	pg_assert_same('#fbf6f0', design_theme_paper_accent_test_var($css, $light, '--pg-paper'), 'the page wears the paper');
	pg_assert_same('251, 246, 240', design_theme_paper_accent_test_var($css, $light, '--pg-paper-rgb'), 'and its RGB list');
	// Cards, fields and menus are drawn on the body colour: it stays white.
	pg_assert_same(null, design_theme_paper_accent_test_var($css, $light, '--bs-body-bg'), 'the body colour is left to Bootstrap');
	// The soft surfaces are the paper a step darker, so a band still shows.
	$tertiary = _pg_theme_rgb(design_theme_paper_accent_test_var($css, $light, '--bs-tertiary-bg'));
	$secondary = _pg_theme_rgb(design_theme_paper_accent_test_var($css, $light, '--bs-secondary-bg'));
	pg_assert_true(_pg_theme_luminance($tertiary) < _pg_theme_luminance(_pg_theme_rgb('#fbf6f0')), 'the tertiary surface is darker than the paper');
	pg_assert_true(_pg_theme_luminance($secondary) < _pg_theme_luminance($tertiary), 'the secondary surface is darker again');
	// A dark page matches :root too: the dark block puts Bootstrap's back.
	pg_assert_same('var(--bs-body-bg)', design_theme_paper_accent_test_var($css, '[data-bs-theme=dark]', '--pg-paper'), 'a dark page is its body colour');
	pg_assert_same('#2b3035', design_theme_paper_accent_test_var($css, '[data-bs-theme=dark]', '--bs-tertiary-bg'), 'Bootstrap\'s dark tertiary surface');
	pg_assert_same('#343a40', design_theme_paper_accent_test_var($css, '[data-bs-theme=dark]', '--bs-secondary-bg'), 'Bootstrap\'s dark secondary surface');
}

function test_design_theme_paper_accent_accent_carries_its_text()
{
	$light = ":root,\n[data-bs-theme=light]";
	$css = pg_design_palette_css('#a8492a', '#2f3e46', '', '', '#e9c46a');
	pg_assert_contains('Generated from #a8492a, #2f3e46 and accent #e9c46a. */', $css, 'the comment names the accent');
	pg_assert_same('#e9c46a', design_theme_paper_accent_test_var($css, $light, '--pg-accent'), 'the accent');
	pg_assert_same('#1c1d22', design_theme_paper_accent_test_var($css, $light, '--pg-on-accent'), 'dark text on a light accent');
	pg_assert_same('#e9c46a', design_theme_paper_accent_test_var($css, '[data-bs-theme=dark]', '--bs-highlight-bg'), 'the highlight in a dark section too');
	$css = pg_design_palette_css('#a8492a', '#2f3e46', '', '', '#7a1f3d');
	pg_assert_same('#ffffff', design_theme_paper_accent_test_var($css, $light, '--pg-on-accent'), 'white text on a dark accent');
	$css = pg_design_palette_css('#a8492a', '#2f3e46', '', '#fbf6f0', '#e9c46a');
	pg_assert_contains('Generated from #a8492a, #2f3e46, paper #fbf6f0 and accent #e9c46a. */', $css, 'the comment names both');
	// The accent is never a button's or a link's colour.
	pg_assert_same(design_theme_paper_accent_test_var(pg_design_palette_css('#a8492a', '#2f3e46'), $light, '--bs-link-color'),
		design_theme_paper_accent_test_var($css, $light, '--bs-link-color'), 'the link colour is the primary\'s');
}

function test_design_theme_paper_accent_new_palettes_come_first_as_drawn()
{
	$drawn = array(
		'terracotta' => array('#a8492a', '#2f3e46', '#fbf6f0', '#e9c46a'), 'olive'     => array('#5a6b2f', '#3a2e25', '#f8f6ec', '#d9a441'),
		'ink-sand'   => array('#1f2933', '#946026', '#f7f3ea', '#d1495b'), 'deep-teal' => array('#0b5563', '#a84a1a', '#f1f8f8', '#f4b942'),
		'plum'       => array('#6d2e5b', '#2d3047', '#faf5f8', '#e0a458'), 'nordic'    => array('#2e4a62', '#4f6f66', '#f3f7f9', '#e07a5f'),
		'rosewood'   => array('#a23b4a', '#3d405b', '#fdf6f4', '#81b29a'), 'royal'     => array('#3a3fa8', '#111827', '#f5f6fd', '#f2a65a'),
		'clay-sky'   => array('#96553a', '#2f6690', '#faf6f2', '#86bbd8'), 'warm-mono' => array('#262220', '#7a6f66', '#f8f5f1', '#c8553d'),
		'berry'      => array('#b0224f', '#1b3a4b', '#fdf5f7', '#f6ae2d'),
	);
	$palettes = pg_design_palettes();
	pg_assert_same(array_keys($drawn), array_slice(array_keys($palettes), 0, count($drawn)), 'the new palettes are listed first, in the drawn order');
	$ink = _pg_theme_rgb('#1c1d22');
	foreach ($drawn as $key => $c) {
		$p = $palettes[$key];
		pg_assert_same($c, array($p['primary'], $p['secondary'], $p['paper'], $p['accent']), $key . ': the drawn colours');
		pg_assert_true(_pg_theme_contrast(_pg_theme_rgb($p['primary']), array(255, 255, 255)) >= 5.7, $key . ': white on the primary reads at 5.7:1');
		pg_assert_true(_pg_theme_contrast(_pg_theme_rgb($p['secondary']), _pg_theme_rgb($p['paper'])) >= 4.5, $key . ': the secondary reads on its paper');
		pg_assert_true(_pg_theme_contrast($ink, _pg_theme_rgb($p['paper'])) >= 15, $key . ': dark text reads on the paper');
	}
	// The 22 palettes of today follow, two colours each.
	$today = array_slice($palettes, count($drawn), null, true);
	pg_assert_same(22, count($today), 'the 22 palettes of today stay');
	pg_assert_same('classic', key($today), 'starting with Classic Blue');
	foreach ($today as $key => $p) {
		pg_assert_false(isset($p['paper']) || isset($p['accent']), $key . ': a palette of today carries no paper or accent');
	}
}

function test_design_theme_paper_accent_new_looks_keep_their_character()
{
	$looks = pg_design_looks();
	foreach (array('pill', 'layered', 'paper') as $key) {
		pg_assert_true(isset($looks[$key]), 'look ' . $key . ' is listed');
	}
	pg_assert_same(99, $looks['pill']['preview']['btn_radius'], 'pill: the drawing\'s button is a pill');
	pg_assert_same('deep', $looks['layered']['preview']['shadow'], 'layered: the drawing\'s two-step shadow');
	pg_assert_same('serif', $looks['paper']['preview']['heading'], 'paper: the drawing\'s serif heading');

	$pill = pg_design_look_tokens('pill');
	foreach (array('--pg-radius-btn', '--pg-radius-btn-sm', '--pg-radius-btn-lg', '--pg-radius-input') as $token) {
		pg_assert_same('50rem', $pill[$token], 'pill: fully rounded ' . $token);
	}
	pg_assert_same('1.375rem', $pill['--pg-radius-card'], 'pill: 22 px cards');
	pg_assert_same('0px', $pill['--pg-card-border-width'], 'pill: no lines');
	pg_assert_same('0 6px 18px rgba(20, 30, 50, 0.08)', $pill['--pg-card-shadow'], 'pill: one soft wide shadow');
	pg_assert_same('700', $pill['--pg-heading-weight'], 'pill: headings 700');

	$layered = pg_design_look_tokens('layered');
	pg_assert_same('1.125rem', $layered['--pg-radius-card'], 'layered: 18 px cards');
	pg_assert_same('0.875rem', $layered['--pg-radius-btn'], 'layered: 14 px buttons');
	pg_assert_same('0 1px 2px rgba(20, 30, 50, 0.08), 0 12px 32px rgba(20, 30, 50, 0.14)', $layered['--pg-shadow'], 'layered: the two-step shadow');
	pg_assert_same('800', $layered['--pg-heading-weight'], 'layered: headings 800');

	$paper = pg_design_look_tokens('paper');
	pg_assert_same('0.625rem', $paper['--pg-radius-card'], 'paper: 10 px cards');
	pg_assert_same('0.5rem', $paper['--pg-radius-btn'], 'paper: 8 px buttons');
	foreach (array('--pg-shadow', '--pg-card-shadow', '--pg-btn-shadow', '--pg-menu-shadow') as $token) {
		pg_assert_same('none', $paper[$token], 'paper: flat ' . $token);
	}
	pg_assert_same('1.5px', $paper['--pg-card-border-width'], 'paper: 1.5 px lines on cards');
	pg_assert_same('600', $paper['--pg-heading-weight'], 'paper: headings 600');
	pg_assert_contains('serif', $paper['--pg-font-heading'], 'paper: serif headings');
}
