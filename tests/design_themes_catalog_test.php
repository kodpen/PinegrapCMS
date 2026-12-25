<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the built-in looks and colour palettes of the visual editor
 * (includes/fn/design_themes.php): every look has its stylesheet and a card
 * preview the editor can draw, every palette has a current stylesheet, and
 * the generator keeps text readable on both colours in light and dark mode,
 * and a colour too pale to be seen on a white page still gives its controls
 * an outline, a focus ring and a mark that can be seen there, and a colour
 * too dark to be seen on the dark surfaces draws its lines lifted there, and
 * the subtle background of a colour is lighter than the dark page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The colour a palette stylesheet gives $var in the block that starts with
// $selector, as an RGB triple; null when it is missing.
function design_themes_catalog_test_var($css, $selector, $var)
{
	$start = strpos($css, $selector . ' {');
	if ($start === false) return null;
	$end = strpos($css, '}', $start);
	$block = substr($css, $start, $end - $start);
	if (!preg_match('/\s' . preg_quote($var, '/') . ':\s*(#[0-9a-f]{6});/i', $block, $m)) return null;
	return _pg_theme_rgb($m[1]);
}

function test_design_themes_catalog_new_looks_are_listed()
{
	$looks = pg_design_looks();
	foreach (array('display', 'precision') as $key) {
		pg_assert_true(isset($looks[$key]), 'look ' . $key . ' is listed');
	}
	pg_assert_same('modern-soft', pg_design_default_look(), 'the default look stays');
}

function test_design_themes_catalog_every_look_has_its_stylesheet()
{
	foreach (pg_design_looks() as $key => $look) {
		$file = pg_design_theme_dir() . '/looks/' . $key . '.css';
		pg_assert_true(is_file($file), 'looks/' . $key . '.css exists');
		$css = (string)@file_get_contents($file);
		pg_assert_contains('/*!' . "\n" . ' * Pinegrap look: ', $css, 'looks/' . $key . '.css starts with its header comment');
		pg_assert_contains(":root,\n[data-bs-theme] {", $css, 'looks/' . $key . '.css declares on :root and [data-bs-theme]');
		$tokens = pg_design_look_tokens($key);
		foreach (array('--pg-heading-weight', '--pg-heading-tracking', '--pg-display-weight', '--pg-radius', '--pg-shadow', '--pg-card-shadow') as $token) {
			pg_assert_true(isset($tokens[$token]), 'looks/' . $key . '.css sets ' . $token);
		}
		pg_assert_true(is_string($look['name']) && $look['name'] !== '', 'look ' . $key . ' has a name');
		pg_assert_true(is_string($look['description']) && $look['description'] !== '', 'look ' . $key . ' has a description');
	}
}

function test_design_themes_catalog_previews_use_known_keys()
{
	// The keys the look card (_sdThemeLookDemo()) and the design thumbnail
	// (pg_design_thumb_vars()) draw; anything else falls back to none / sans.
	$shadows  = array('none', 'soft', 'crisp', 'glow', 'hard', 'deep');
	$headings = array('sans', 'serif', 'rounded', 'mono', 'grotesk');
	foreach (pg_design_looks() as $key => $look) {
		$pv = $look['preview'];
		foreach (array('radius', 'btn_radius', 'shadow', 'border', 'heading', 'weight', 'caps') as $field) {
			pg_assert_true(array_key_exists($field, $pv), 'preview of ' . $key . ' has ' . $field);
		}
		pg_assert_true(in_array($pv['shadow'], $shadows, true), 'preview shadow of ' . $key . ' is known');
		pg_assert_true(in_array($pv['heading'], $headings, true), 'preview heading of ' . $key . ' is known');
		pg_assert_true(is_int($pv['weight']) && $pv['weight'] >= 100 && $pv['weight'] <= 900, 'preview weight of ' . $key . ' is a font weight');
		pg_assert_true(is_bool($pv['caps']), 'preview caps of ' . $key . ' is a boolean');
	}
}

function test_design_themes_catalog_new_looks_keep_their_character()
{
	$display = pg_design_look_tokens('display');
	pg_assert_true((int)$display['--pg-display-weight'] <= 300, 'display: light display type');
	pg_assert_true(strpos($display['--pg-heading-tracking'], '-') === 0, 'display: tight heading tracking');
	pg_assert_true($display['--pg-card-shadow'] !== 'none', 'display: soft depth on cards');

	$precision = pg_design_look_tokens('precision');
	foreach (array('--pg-radius', '--pg-radius-card', '--pg-radius-btn', '--pg-radius-input') as $token) {
		pg_assert_same('0', $precision[$token], 'precision: square ' . $token);
	}
	foreach (array('--pg-shadow-sm', '--pg-shadow', '--pg-shadow-lg', '--pg-card-shadow', '--pg-btn-shadow') as $token) {
		pg_assert_same('none', $precision[$token], 'precision: flat ' . $token);
	}
	pg_assert_true((int)$precision['--pg-heading-weight'] <= 400, 'precision: thin heading weight');
	// base.css paints the alert's leading edge in --pg-alert-accent-color
	// whatever the accent's width: with no accent the token stays unset, or
	// that one edge is drawn in the text colour and the other three are not.
	pg_assert_same('0px', $precision['--pg-alert-accent'], 'precision: no accent bar on alerts');
	pg_assert_false(isset($precision['--pg-alert-accent-color']), 'precision: an alert without an accent has four like edges');
}

function test_design_themes_catalog_new_palettes_are_listed()
{
	$palettes = pg_design_palettes();
	foreach (array('onyx', 'silver', 'electric') as $key) {
		pg_assert_true(isset($palettes[$key]), 'palette ' . $key . ' is listed');
	}
	// No palette repeats another's pair of colours.
	$seen = array();
	foreach ($palettes as $key => $p) {
		$pair = strtolower($p['primary'] . '/' . $p['secondary']);
		pg_assert_false(isset($seen[$pair]), 'palette ' . $key . ' is not a copy of ' . (isset($seen[$pair]) ? $seen[$pair] : ''));
		$seen[$pair] = $key;
	}
}

function test_design_themes_catalog_every_palette_file_is_current()
{
	foreach (pg_design_palettes() as $key => $p) {
		$file = pg_design_theme_dir() . '/palettes/' . $key . '.css';
		pg_assert_true(is_file($file), 'palettes/' . $key . '.css exists (php tools/build_theme_palettes.php)');
		$css = pg_design_palette_css($p['primary'], $p['secondary'], $p['name'], isset($p['paper']) ? $p['paper'] : '', isset($p['accent']) ? $p['accent'] : '');
		pg_assert_same($css, (string)@file_get_contents($file),
			'palettes/' . $key . '.css is current (php tools/build_theme_palettes.php)');
	}
}

function test_design_themes_catalog_palette_text_reads_in_light_and_dark()
{
	$white   = array(255, 255, 255);
	$dark_bg = array(33, 37, 41);
	// bg-body-tertiary in dark mode: the store's account bar, light bands.
	$dark_tertiary = array(43, 48, 53);
	foreach (pg_design_palettes() as $key => $p) {
		$css = pg_design_palette_css($p['primary'], $p['secondary'], $p['name']);
		foreach (array('primary', 'secondary') as $role) {
			$c  = _pg_theme_rgb($p[$role]);
			$on = design_themes_catalog_test_var($css, ":root,\n[data-bs-theme=light]", '--pg-on-' . $role);
			pg_assert_true(_pg_theme_contrast($c, $on) >= 4.5, $key . ': text on ' . $role . ' reads at 4.5:1');
			$fg = design_themes_catalog_test_var($css, ":root,\n[data-bs-theme=light]", '--pg-' . $role . '-fg');
			pg_assert_true(_pg_theme_contrast($fg, $white) >= 4.5, $key . ': ' . $role . ' as text reads at 4.5:1 on white');
			$fg = design_themes_catalog_test_var($css, '[data-bs-theme=dark]', '--pg-' . $role . '-fg');
			pg_assert_true(_pg_theme_contrast($fg, $dark_bg) >= 4.5, $key . ': ' . $role . ' as text reads at 4.5:1 on the dark body');
			pg_assert_true(_pg_theme_contrast($fg, $dark_tertiary) >= 4.5, $key . ': ' . $role . ' as text reads at 4.5:1 on the dark tertiary surface');
		}
	}
}

// The text a palette stylesheet gives $var in the block that starts with
// $selector; null when it is missing.
function design_themes_catalog_test_raw($css, $selector, $var)
{
	$start = strpos($css, $selector . ' {');
	if ($start === false) return null;
	$end = strpos($css, "\n}", $start);
	$block = substr($css, $start, $end - $start);
	if (!preg_match('/\s' . preg_quote($var, '/') . ':\s*([^\n]+);/', $block, $m)) return null;
	return $m[1];
}

// The body of the first rule with exactly this selector.
function design_themes_catalog_test_rule($css, $selector)
{
	return preg_match('~(?:^|[}/]\s*\n)' . preg_quote($selector, '~') . ' \{([^}]*)\}~', $css, $m) ? $m[1] : '';
}

function test_design_themes_catalog_pale_colour_draws_its_lines_in_the_readable_shade()
{
	$white   = array(255, 255, 255);
	$dark_bg = array(33, 37, 41);
	$light   = ":root,\n[data-bs-theme=light]";
	$pale    = array();
	foreach (pg_design_palettes() as $key => $p) {
		$css = pg_design_palette_css($p['primary'], $p['secondary'], $p['name']);
		foreach (array('primary', 'secondary') as $role) {
			$c    = _pg_theme_rgb($p[$role]);
			$line = design_themes_catalog_test_var($css, $light, '--pg-' . $role . '-line');
			if (_pg_theme_contrast($c, $white) >= 3) {
				// The colour is its own line on white; a dark line of its own,
				// if any, is the dark-surface test's.
				pg_assert_true(($line === null) || ($line === $c), $key . ': ' . $role . ' is seen on white and is its own line there');
				continue;
			}
			$pale[] = $key . '/' . $role;
			pg_assert_true($line !== null, $key . ': pale ' . $role . ' sets a line colour for the white page');
			pg_assert_same(design_themes_catalog_test_var($css, $light, '--pg-' . $role . '-fg'), $line, $key . ': the line of pale ' . $role . ' is its readable shade');
			pg_assert_true(_pg_theme_contrast($line, $white) >= 3, $key . ': the line of pale ' . $role . ' is seen at 3:1 on white');
			pg_assert_same(_pg_theme_rgb_list($line), design_themes_catalog_test_raw($css, $light, '--pg-' . $role . '-line-rgb'), $key . ': the line of pale ' . $role . ' comes as an RGB list too');
			// On the dark body the colour itself is seen again.
			$dark = design_themes_catalog_test_var($css, '[data-bs-theme=dark]', '--pg-' . $role . '-line');
			pg_assert_same($c, $dark, $key . ': on the dark body the line of ' . $role . ' is the colour itself');
			pg_assert_same(_pg_theme_rgb_list($c), design_themes_catalog_test_raw($css, '[data-bs-theme=dark]', '--pg-' . $role . '-line-rgb'), $key . ': and its RGB list');
			pg_assert_true(_pg_theme_contrast($dark, $dark_bg) >= 3, $key . ': ' . $role . ' is seen at 3:1 on the dark body');
		}
	}
	pg_assert_same(array('silver/primary', 'electric/secondary'), $pale, 'the pale colours of the built-in palettes');
}

// Most palette colours are too dark to be seen as a line on the dark
// surfaces (Fuchsia's secondary #312e81 measured 1.17:1 on bg-body-tertiary):
// the outline of an outline button vanished in dark mode. Such a colour
// draws its lines lifted to 3:1 there, and keeps itself as the line of the
// light block, so a light section inside a dark page does not inherit it.
function test_design_themes_catalog_dark_colour_draws_its_lines_lifted_on_dark_surfaces()
{
	$dark_bg       = array(33, 37, 41);
	$dark_tertiary = array(43, 48, 53);
	$light         = ":root,\n[data-bs-theme=light]";
	$lifted        = 0;
	foreach (pg_design_palettes() as $key => $p) {
		$css = pg_design_palette_css($p['primary'], $p['secondary'], $p['name']);
		foreach (array('primary', 'secondary') as $role) {
			$c    = _pg_theme_rgb($p[$role]);
			$dark = design_themes_catalog_test_var($css, '[data-bs-theme=dark]', '--pg-' . $role . '-line');
			$seen = ($dark !== null) ? $dark : $c;
			pg_assert_true(_pg_theme_contrast($seen, $dark_tertiary) >= 3, $key . ': the line of ' . $role . ' is seen at 3:1 on the dark tertiary surface');
			pg_assert_true(_pg_theme_contrast($seen, $dark_bg) >= 3, $key . ': and on the dark body');
			if (_pg_theme_contrast($c, $dark_tertiary) >= 3) {
				pg_assert_true(($dark === null) || ($dark === $c), $key . ': ' . $role . ' seen on the dark surfaces is its own line there');
				continue;
			}
			$lifted++;
			pg_assert_same(_pg_theme_rgb_list($dark), design_themes_catalog_test_raw($css, '[data-bs-theme=dark]', '--pg-' . $role . '-line-rgb'), $key . ': the lifted line of ' . $role . ' comes as an RGB list too');
			pg_assert_same($c, design_themes_catalog_test_var($css, $light, '--pg-' . $role . '-line'), $key . ': the light block keeps ' . $role . ' itself as its line');
			pg_assert_same(_pg_theme_rgb_list($c), design_themes_catalog_test_raw($css, $light, '--pg-' . $role . '-line-rgb'), $key . ': with its RGB list');
		}
	}
	pg_assert_true($lifted > 30, 'most built-in colours are lifted on the dark surfaces');

	// A palette whose colours are seen everywhere writes no line at all.
	$css = pg_design_palette_css('#d97706', '#a1a6b0');
	pg_assert_false(strpos($css, '--pg-primary-line') !== false, 'amber is its own line in both modes');
}

// The subtle background of a colour (alerts, soft bands and badges, coloured
// table rows) stands out of the dark page by being lighter than it, as it does
// on a light page by being darker, and every text drawn on it reads there.
function test_design_themes_catalog_subtle_background_is_lighter_than_the_dark_page()
{
	$body = array(33, 37, 41);
	$text = array(222, 226, 230);
	$dark = '[data-bs-theme=dark]';
	$seen = 0;
	foreach (pg_design_palettes() as $key => $p) {
		$css = pg_design_palette_css($p['primary'], $p['secondary'], $p['name']);
		foreach (array('primary', 'secondary') as $role) {
			$seen++;
			$name = $key . '/' . $role;
			$bg   = design_themes_catalog_test_var($css, $dark, '--bs-' . $role . '-bg-subtle');
			pg_assert_true(_pg_theme_luminance($bg) > _pg_theme_luminance($body), $name . ': the subtle background is lighter than the dark body');
			// Two decimals: Coral, the closest, is 1.195:1.
			pg_assert_true(round(_pg_theme_contrast($bg, $body), 2) >= 1.2, $name . ': and stands out of it by 1.2:1');
			pg_assert_true(_pg_theme_contrast($text, $bg) >= 7, $name . ': body text reads at 7:1 on it');
			$emphasis = design_themes_catalog_test_var($css, $dark, '--bs-' . $role . '-text-emphasis');
			pg_assert_true(_pg_theme_contrast($emphasis, $bg) >= 4.5, $name . ': the emphasis text reads at 4.5:1 on it');
			$fg = design_themes_catalog_test_var($css, $dark, '--pg-' . $role . '-fg');
			pg_assert_true(_pg_theme_contrast($fg, $bg) >= 4.5, $name . ': the colour as text reads at 4.5:1 on it');
			pg_assert_same(_pg_theme_rgb_list($fg), design_themes_catalog_test_raw($css, $dark, '--pg-' . $role . '-fg-rgb'), $name . ': and its RGB list is the same colour');
			$border = design_themes_catalog_test_var($css, $dark, '--bs-' . $role . '-border-subtle');
			pg_assert_true(_pg_theme_luminance($border) > _pg_theme_luminance($bg), $name . ': the subtle border is lighter than the background');
			pg_assert_true(_pg_theme_contrast($border, $bg) >= 1.25, $name . ': and is seen on it');
		}
		pg_assert_same(design_themes_catalog_test_var($css, $dark, '--pg-primary-fg'), design_themes_catalog_test_var($css, $dark, '--bs-link-color'), $key . ': a link is the readable shade of the primary');
	}
	pg_assert_same(68, $seen, 'every colour of the built-in palettes is measured');
}

// The dark side never moves a colour of a light page: the light blocks of all
// built-in palettes and of a few extreme pairs are held to the byte. The shade
// for a soft band stands beside them in a variable of its own.
function test_design_themes_catalog_light_blocks_do_not_change()
{
	$pairs = array(array('#000000', '#ffffff'), array('#ffff00', '#0000ff'), array('#777777', '#abc'));
	foreach (pg_design_palettes() as $p) {
		$pairs[] = array($p['primary'], $p['secondary'], isset($p['paper']) ? $p['paper'] : '', isset($p['accent']) ? $p['accent'] : '');
	}
	$light = '';
	foreach ($pairs as $pair) {
		$css = pg_design_palette_css($pair[0], $pair[1], '', isset($pair[2]) ? $pair[2] : '', isset($pair[3]) ? $pair[3] : '');
		$light .= substr($css, 0, strpos($css, '[data-bs-theme=dark] {'));
	}
	$light = preg_replace('/^    --pg-(?:primary|secondary)-on-subtle-rgb: [0-9, ]+;\n/m', '', $light);
	pg_assert_same('82758872b193658916df30a2c3e22738', md5($light), 'the light blocks are the same, byte for byte');
}

// In light mode a link, the colour's text class and their hover and focus
// shades read at 4.5:1 on the colour's own soft band. A colour whose readable
// shade does so already keeps it and writes nothing for the band.
function test_design_themes_catalog_text_reads_on_its_own_soft_band()
{
	$light = ":root,\n[data-bs-theme=light]";
	$dark  = '[data-bs-theme=dark]';
	$kept  = 0;
	$own   = 0;
	foreach (pg_design_palettes() as $key => $p) {
		$css = pg_design_palette_css($p['primary'], $p['secondary'], $p['name']);
		foreach (array('primary', 'secondary') as $role) {
			$name  = $key . '/' . $role;
			$bg    = design_themes_catalog_test_var($css, $light, '--bs-' . $role . '-bg-subtle');
			$fg    = design_themes_catalog_test_var($css, $light, '--pg-' . $role . '-fg');
			$list  = design_themes_catalog_test_raw($css, $light, '--pg-' . $role . '-on-subtle-rgb');
			$shade = ($list === null) ? $fg : array_map('intval', explode(', ', $list));
			pg_assert_true(_pg_theme_contrast($shade, $bg) >= 4.5, $name . ': the text reads at 4.5:1 on its soft band');
			$hover = array_map('intval', explode(', ', (string)design_themes_catalog_test_raw($css, $light, '--pg-' . $role . '-hover-rgb')));
			pg_assert_true(_pg_theme_contrast($hover, $bg) >= 4.5, $name . ': and so does its hover and focus shade');
			pg_assert_true(design_themes_catalog_test_raw($css, $dark, '--pg-' . $role . '-on-subtle-rgb') === null, $name . ': the dark block has no shade for the band');
			if (_pg_theme_contrast($fg, $bg) >= 4.5) {
				$kept++;
				pg_assert_true($list === null, $name . ': a shade that reads there is not written again');
				continue;
			}
			$own++;
			pg_assert_true(_pg_theme_luminance($shade) < _pg_theme_luminance($fg), $name . ': the shade for the band is a darker one');
			// The first of the steps of 5% that reads, not a darker one.
			$exact = _pg_theme_readable(_pg_theme_rgb($p[$role]), array(255, 255, 255), 4.5, false);
			for ($i = 1; $i <= 20; $i++) {
				$step = _pg_theme_rgb(_pg_theme_hex(_pg_theme_shade($exact, $i * 0.05)));
				if (_pg_theme_contrast($step, $bg) >= 4.5) break;
			}
			pg_assert_same(implode(', ', $step), $list, $name . ': it is the first shade that reads');
		}
	}
	pg_assert_same(42, $kept, 'colours that keep their shade');
	pg_assert_same(26, $own, 'colours with a shade for their soft band');
}

// The bridge draws that shade inside the colour's own band or alert only: a
// surface of another background and a dark section take the usual shade back.
function test_design_themes_catalog_bridge_reads_the_shade_of_a_soft_band()
{
	$bridge = (string)@file_get_contents(pg_design_theme_dir() . '/bridge.css');
	$light  = design_themes_catalog_test_rule($bridge, ":root,\n[data-bs-theme=light]");
	$dark   = strpos($bridge, "    --pg-primary-soft-rgb: initial;\n    --pg-secondary-soft-rgb: initial;");
	pg_assert_true($dark !== false && $dark > strpos($bridge, '--pg-primary-soft-rgb: var('), 'dark mode has no shade for the band, and comes after the light rule');
	$reset = strpos($bridge, '    --pg-primary-band-rgb: initial;');
	foreach (array('primary', 'secondary') as $role) {
		pg_assert_contains('--pg-' . $role . '-soft-rgb: var(--pg-' . $role . '-on-subtle-rgb);', $light, 'the light block reads the palette for ' . $role);
		$band = design_themes_catalog_test_rule($bridge, ':where(.bg-' . $role . '-subtle, .alert-' . $role . ':not([class*="bg-"]))');
		pg_assert_contains('--pg-' . $role . '-band-rgb: var(--pg-' . $role . '-soft-rgb);', $band, 'the band and the alert of ' . $role . ' take it');
		pg_assert_true(strpos($bridge, ':where(.bg-' . $role . '-subtle, ') > $reset, 'the band of ' . $role . ' comes after the surfaces that take it back');
		$usual = 'var(--pg-' . $role . '-band-rgb, var(--pg-' . $role . '-fg-rgb, var(--bs-' . $role . '-rgb)))';
		$text = ($role === 'primary') ? str_replace('var(--bs-primary-rgb)', 'var(--pg-primary-ink-rgb, var(--bs-primary-rgb))', $usual) : $usual;
		pg_assert_contains('color: RGBA(' . $text . ', var(--bs-text-opacity, 1)) !important;', $bridge, '.text-' . $role . ' reads it first');
		pg_assert_contains('color: RGBA(' . $usual . ', var(--bs-link-opacity, 1)) !important;', $bridge, '.link-' . $role . ' reads it first');
	}
	pg_assert_contains('color: rgba(var(--pg-primary-band-rgb, var(--bs-link-color-rgb)), var(--bs-link-opacity, 1));', design_themes_catalog_test_rule($bridge, 'a'), 'a link reads it first');
	pg_assert_contains('color: rgba(var(--bs-link-color-rgb), var(--bs-link-opacity, 1));', design_themes_catalog_test_rule($bridge, 'a:where(:hover)'), 'a hovered link keeps its hover shade');
	pg_assert_contains('--bs-btn-color: var(--pg-primary-band, var(--bs-link-color));', $bridge, 'a link button reads it');
	pg_assert_contains('--bs-nav-link-color: var(--pg-primary-band, var(--bs-link-color));', $bridge, 'a nav link reads it');
}

function test_design_themes_catalog_focus_is_seen_on_white()
{
	$white = array(255, 255, 255);
	$light = ":root,\n[data-bs-theme=light]";
	foreach (pg_design_palettes() as $key => $p) {
		$css    = pg_design_palette_css($p['primary'], $p['secondary'], $p['name']);
		$border = design_themes_catalog_test_var($css, $light, '--pg-primary-focus-border');
		// Bootstrap's own focused border (#86b7fe) stands at 2:1 on white.
		pg_assert_true(_pg_theme_contrast($border, $white) >= 1.6, $key . ': the border of a focused field is seen on white');
		// The ring is the colour at a quarter strength: seen only when the
		// colour it is mixed from is.
		$ring = design_themes_catalog_test_raw($css, $light, '--bs-focus-ring-color');
		pg_assert_true((bool)preg_match('/^rgba\((\d+), (\d+), (\d+), 0\.25\)$/', (string)$ring, $m), $key . ': the focus ring is the colour at a quarter strength');
		pg_assert_true(_pg_theme_contrast(array((int)$m[1], (int)$m[2], (int)$m[3]), $white) >= 3, $key . ': the focus ring is mixed from a colour seen on white');
	}
}

function test_design_themes_catalog_pale_primary_carries_dark_marks()
{
	$white = array(255, 255, 255);
	$light = ":root,\n[data-bs-theme=light]";
	$marks = array('--pg-check-mark', '--pg-radio-mark', '--pg-dash-mark', '--pg-switch-mark');
	foreach (pg_design_palettes() as $key => $p) {
		$css = pg_design_palette_css($p['primary'], $p['secondary'], $p['name']);
		$c   = _pg_theme_rgb($p['primary']);
		foreach ($marks as $mark) {
			$image = design_themes_catalog_test_raw($css, $light, $mark);
			if (_pg_theme_contrast($c, $white) >= 3) {
				// Bootstrap's white tick is seen on the colour.
				pg_assert_true($image === null, $key . ': ' . $mark . ' stays Bootstrap\'s white');
				continue;
			}
			$on = design_themes_catalog_test_var($css, $light, '--pg-on-primary');
			pg_assert_true(_pg_theme_contrast($c, $on) >= 3, $key . ': the text colour on the primary is seen on it');
			pg_assert_true($image !== null && strpos($image, 'url("data:image/svg+xml,') === 0, $key . ': ' . $mark . ' is an image');
			pg_assert_contains('%23' . ltrim(_pg_theme_hex($on), '#'), (string)$image, $key . ': ' . $mark . ' is drawn in the text colour on the primary');
			pg_assert_false(strpos((string)$image, '%23fff') !== false, $key . ': ' . $mark . ' is not white');
			// Nothing in it can end the declaration or the rule.
			pg_assert_false((bool)preg_match('/[;{}<>]/', (string)$image), $key . ': ' . $mark . ' is one declaration');
		}
	}
}

function test_design_themes_catalog_bridge_reads_what_a_pale_colour_sets()
{
	$bridge = (string)@file_get_contents(pg_design_theme_dir() . '/bridge.css');
	foreach (array('primary', 'secondary') as $role) {
		pg_assert_contains('--bs-btn-border-color: var(--pg-' . $role . '-line, var(--pg-' . $role . '-ink, var(--bs-' . $role . ')));', $bridge, 'the outline button of ' . $role . ' takes the line colour');
		pg_assert_contains('--bs-btn-focus-shadow-rgb: var(--pg-' . $role . '-line-rgb, var(--bs-' . $role . '-rgb));', $bridge, 'the focus ring of a ' . $role . ' button takes the line colour');
	}
	foreach (array('--pg-check-mark', '--pg-radio-mark', '--pg-dash-mark', '--pg-switch-mark') as $mark) {
		pg_assert_contains('var(' . $mark . ', url("data:image/svg+xml,', $bridge, 'the bridge draws ' . $mark . ', Bootstrap\'s white image without it');
	}
	// Without a palette every fallback is Bootstrap's own white mark.
	pg_assert_same(4, substr_count($bridge, "%23fff'"), 'four white fallbacks');
}

// A solid button keeps the brand colour as its fill, so a dark one is found on
// a dark page by its border: every state draws it in the line colour there, and
// so does the filled hover of the outline button. On a light page, and in a
// light section inside a dark one, the border is the fill's own colour.
function test_design_themes_catalog_bridge_draws_the_filled_button_border_in_the_line_colour()
{
	$bridge = (string)@file_get_contents(pg_design_theme_dir() . '/bridge.css');
	foreach (array('primary', 'secondary') as $role) {
		$edge = '--pg-' . $role . '-edge';
		$fill = 'var(--bs-' . $role . ')';
		$solid = '.btn-' . $role;
		$outline = '.btn-outline-' . $role;
		pg_assert_same('var(--pg-' . $role . '-line)', design_themes_catalog_test_raw($bridge, '[data-bs-theme=dark]', $edge), 'the dark page draws the edge of ' . $role . ' in the line colour');
		pg_assert_same('initial', design_themes_catalog_test_raw($bridge, '[data-bs-theme=light]', $edge), 'a light section takes the edge of ' . $role . ' away');
		foreach (array('bg', 'disabled-bg') as $part) {
			pg_assert_same($fill, design_themes_catalog_test_raw($bridge, $solid, '--bs-btn-' . $part), $solid . ': ' . $part . ' stays the brand colour');
		}
		foreach (array('border-color', 'disabled-border-color') as $part) {
			pg_assert_same('var(' . $edge . ', ' . $fill . ')', design_themes_catalog_test_raw($bridge, $solid, '--bs-btn-' . $part), $solid . ': ' . $part . ' is the edge, the fill without one');
		}
		foreach (array('hover', 'active') as $state) {
			$var = '--bs-btn-' . $state . '-border-color';
			pg_assert_same(1, preg_match('/^var\(' . $edge . ', var\(--pg-' . $role . '-' . $state . ', #[0-9a-f]{6}\)\)$/', (string)design_themes_catalog_test_raw($bridge, $solid, $var)), $solid . ': ' . $var . ' is the edge, the state colour without one');
			pg_assert_same('var(' . $edge . ', ' . $fill . ')', design_themes_catalog_test_raw($bridge, $outline, $var), $outline . ': ' . $var . ' is the edge, the fill without one');
		}
	}
}

// The other parts filled with the brand colour are found on a dark page the same
// way. A part with a border draws it in the edge colour; a part without one takes
// an inner ring, which has no fallback on purpose: without an edge (a light page,
// a palette without a line) the declaration is void and no shadow is drawn.
function test_design_themes_catalog_bridge_outlines_the_other_filled_parts_in_the_line_colour()
{
	$bridge = (string)@file_get_contents(pg_design_theme_dir() . '/bridge.css');
	$edge = 'var(--pg-primary-edge, var(--bs-primary))';
	$checked = ".form-check-input:checked,\n.form-check-input[type=checkbox]:indeterminate";
	pg_assert_same('var(--bs-primary)', design_themes_catalog_test_raw($bridge, $checked, 'background-color'), 'a checked control stays the brand colour');
	pg_assert_same($edge, design_themes_catalog_test_raw($bridge, $checked, 'border-color'), 'a checked checkbox, radio and switch draws its border in the edge');
	foreach (array('.pagination' => '--bs-pagination-active', '.list-group' => '--bs-list-group-active') as $part => $var) {
		pg_assert_same('var(--bs-primary)', design_themes_catalog_test_raw($bridge, $part, $var . '-bg'), $part . ': the active fill stays the brand colour');
		pg_assert_same($edge, design_themes_catalog_test_raw($bridge, $part, $var . '-border-color'), $part . ': the active border is the edge, the fill without one');
	}
	foreach (array('primary', 'secondary') as $role) {
		$ring = 'inset 0 0 0 1px var(--pg-' . $role . '-edge)';
		pg_assert_same($ring, design_themes_catalog_test_raw($bridge, '.bg-' . $role . ':where(.badge:not([class*="bg-opacity-"]))', 'box-shadow'), 'a ' . $role . ' badge takes the inner ring');
		pg_assert_contains('.text-bg-' . $role . ':where(.badge:not([class*="bg-opacity-"])),' . "\n", $bridge, 'so does .text-bg-' . $role);
		pg_assert_same($ring, design_themes_catalog_test_raw($bridge, $role === 'primary' ? '.progress-bar:where(.bg-primary, .text-bg-primary, :not([class*="bg-"]))' : '.progress-bar:where(.bg-secondary, .text-bg-secondary)', 'box-shadow'), 'a ' . $role . ' progress bar takes the inner ring');
	}
	foreach (array('.nav-link:where(.nav-pills .active, .nav-pills .show > *)', '.dropdown-item:where(.active, :active)') as $part) {
		pg_assert_same('inset 0 0 0 1px var(--pg-primary-edge)', design_themes_catalog_test_raw($bridge, $part, 'box-shadow'), $part . ' takes the inner ring');
	}
	// A look may give the page numbers no border: the ring makes up what the
	// border lacks of one pixel, and nothing beside a border of its own.
	pg_assert_same('inset 0 0 0 max(0px, 1px - var(--bs-pagination-border-width)) var(--pg-primary-edge)', design_themes_catalog_test_raw($bridge, '.page-link:where(.active, .active > *)', 'box-shadow'), 'the active page number is outlined in a look without borders');
	// A ring with a fallback would put a shadow on the parts of a light page.
	pg_assert_false((bool)preg_match('/box-shadow:[^;]*var\(--pg-(primary|secondary)-edge,/', $bridge), 'no ring falls back to a colour');
}

// Success text reads 4.5:1 in dark mode, where Bootstrap keeps its light green
// (3.4:1), and so do the primary and secondary of a look without a palette.
function test_design_themes_catalog_bridge_gives_dark_mode_the_other_inks()
{
	$bridge = preg_replace('/\s+/', ' ', (string)@file_get_contents(pg_design_theme_dir() . '/bridge.css'));
	pg_assert_true(preg_match('/@media screen \{ :where\(\[data-bs-theme=dark\]\) \{([^}]*)\}/', $bridge, $dark) === 1, 'the inks of dark mode, for the screen, weigh nothing');
	foreach (array('--pg-success-ink-rgb: 117, 183, 152;', '--pg-primary-ink: #6ea8fe;', '--pg-primary-ink-rgb: 110, 168, 254;', '--pg-secondary-ink: #adb5bd;') as $ink) {
		pg_assert_contains($ink, $dark[1], $ink);
	}
	foreach (array(array(117, 183, 152), array(110, 168, 254), array(173, 181, 189)) as $shade) {
		foreach (array(array(33, 37, 41), array(43, 48, 53)) as $ground) {
			pg_assert_true(_pg_theme_contrast($shade, $ground) >= 4.5, implode(', ', $shade) . ' reads on ' . implode(', ', $ground));
		}
	}

	// The shade of a palette or of the variables is asked first.
	pg_assert_contains('.text-success { color: rgba(var(--pg-success-fg-rgb, var(--pg-success-ink-rgb, var(--bs-success-rgb))), var(--bs-text-opacity)) !important;', $bridge, '.text-success');
	pg_assert_contains('var(--pg-primary-fg-rgb, var(--pg-primary-ink-rgb, var(--bs-primary-rgb)))', $bridge, '.text-primary');
	foreach (array('primary', 'secondary') as $role) {
		pg_assert_contains('--bs-btn-color: var(--pg-' . $role . '-fg, var(--pg-' . $role . '-ink, var(--bs-' . $role . ')));', $bridge, 'the outline ' . $role . ' button');
	}
	pg_assert_true(strpos($bridge, '--bs-success-rgb: 1') === false, 'the success fill itself is left alone');
	list(, $chosen) = _pg_design_variable_color_tokens('success', '#0a7d3c', '#0a7d3c');
	pg_assert_true(isset($chosen['--pg-success-fg-rgb']), 'a chosen success colour writes its own shade');
}

// Danger text and the outline danger button read 4.5:1 in dark mode (#9097):
// Bootstrap keeps its light red there. Light mode and fills stay Bootstrap's.
function test_design_themes_catalog_bridge_gives_dark_mode_a_readable_danger()
{
	$bridge = (string)@file_get_contents(pg_design_theme_dir() . '/bridge.css');
	pg_assert_true(preg_match('/^\[data-bs-theme=dark\] \{\s*--pg-danger-fg-rgb: 234, 134, 143;\s*\}/m', $bridge) === 1, 'dark mode sets the danger text shade');
	pg_assert_true(preg_match('/^\[data-bs-theme=light\] \{\s*--pg-danger-fg-rgb: 220, 53, 69;\s*\}/m', $bridge) === 1, 'a light section inside a dark page takes the red back');
	pg_assert_contains('color: rgba(var(--pg-danger-fg-rgb, var(--bs-danger-rgb)), var(--bs-text-opacity)) !important;', $bridge, '.text-danger reads the shade');
	foreach (array('--bs-btn-color', '--bs-btn-border-color', '--bs-btn-disabled-color', '--bs-btn-disabled-border-color') as $var) {
		pg_assert_contains($var . ': rgb(var(--pg-danger-fg-rgb, var(--bs-danger-rgb)));', $bridge, 'the outline danger button takes the shade for ' . $var);
	}
	pg_assert_true(strpos($bridge, '--bs-danger-rgb:') === false, 'the danger fill itself is left alone');
	$shade = array(234, 134, 143);
	pg_assert_true(_pg_theme_contrast($shade, array(33, 37, 41)) >= 4.5, 'the shade reads 4.5:1 on the dark body');
	pg_assert_true(_pg_theme_contrast($shade, array(43, 48, 53)) >= 4.5, 'the shade reads 4.5:1 on the dark tertiary surface');
}
