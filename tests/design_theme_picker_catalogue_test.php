<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the theme picker's catalogue (includes/fn/design_themes.php and
 * pg_design_template_pairs() in includes/fn/designer.php): every look has a
 * known family and every palette a known tone, the twelve ready pairs keep
 * their order with no look and no palette twice, a template's pairs run its
 * first look with each palette then its second, the first pair is the one
 * the template wears, and a palette's dark colours are those of its
 * stylesheet's dark block.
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

// The families' keys in the order of their chips.
function test_design_theme_picker_families_in_order()
{
	pg_assert_same(array('soft', 'sharp', 'serif', 'plain'), array_keys(pg_design_look_families()), 'the families in order');
	pg_assert_same(array('warm', 'nature', 'cool', 'purple', 'neutral'), array_keys(pg_design_palette_tones()), 'the tones in order');
	pg_assert_same(array('family' => 'plain', 'tone' => 'cool'), pg_design_theme_empty_places(), 'No theme is Plain, Bootstrap is Cool');
}

function test_design_theme_picker_every_look_has_a_family()
{
	$families = pg_design_look_families();
	foreach (pg_design_looks() as $key => $look) {
		pg_assert_true(isset($look['family']) && isset($families[$look['family']]), 'look ' . $key . ' has a known family');
	}
	$expect = array(
		'soft'  => array('modern-soft', 'organic', 'pill', 'playful', 'layered', 'glass', 'display'),
		'sharp' => array('modern-sharp', 'technical', 'precision', 'bold'),
		'serif' => array('elegant', 'editorial', 'luxe', 'paper'),
		'plain' => array('minimal', 'corporate'),
	);
	foreach ($expect as $family => $keys) {
		$got = array();
		foreach (pg_design_looks() as $key => $look) {
			if ($look['family'] === $family) $got[] = $key;
		}
		sort($keys);
		sort($got);
		pg_assert_same($keys, $got, 'the looks of ' . $family);
	}
}

function test_design_theme_picker_every_palette_has_a_tone()
{
	$tones = pg_design_palette_tones();
	foreach (pg_design_palettes() as $key => $palette) {
		pg_assert_true(isset($palette['tone']) && isset($tones[$palette['tone']]), 'palette ' . $key . ' has a known tone');
	}
	$expect = array(
		'warm'    => array('terracotta', 'clay-sky', 'sunset', 'amber', 'cocoa', 'crimson', 'rosewood', 'berry', 'coral', 'burgundy'),
		'nature'  => array('olive', 'pine', 'emerald', 'forest', 'sage'),
		'cool'    => array('deep-teal', 'nordic', 'royal', 'classic', 'ocean', 'midnight', 'sky', 'aurora', 'cobalt', 'steel', 'electric'),
		'purple'  => array('plum', 'lavender', 'fuchsia'),
		'neutral' => array('ink-sand', 'warm-mono', 'graphite', 'onyx', 'silver'),
	);
	foreach ($expect as $tone => $keys) {
		$got = array();
		foreach (pg_design_palettes() as $key => $palette) {
			if ($palette['tone'] === $tone) $got[] = $key;
		}
		sort($keys);
		sort($got);
		pg_assert_same($keys, $got, 'the palettes of ' . $tone);
	}
}

function test_design_theme_picker_twelve_pairs_in_order()
{
	$pairs = pg_design_theme_pairs();
	$flat = array();
	foreach ($pairs as $pair) $flat[] = $pair['look'] . '+' . $pair['palette'];
	pg_assert_same(array(
		'modern-soft+classic', 'organic+pine', 'display+onyx', 'luxe+plum', 'bold+amber', 'minimal+nordic',
		'elegant+terracotta', 'editorial+ink-sand', 'technical+graphite', 'playful+coral', 'corporate+steel', 'glass+aurora',
	), $flat, 'the twelve ready pairs in order');
	$looks    = array_column($pairs, 'look');
	$palettes = array_column($pairs, 'palette');
	pg_assert_same(count($looks), count(array_unique($looks)), 'no look twice');
	pg_assert_same(count($palettes), count(array_unique($palettes)), 'no palette twice');
	$all_looks    = pg_design_looks();
	$all_palettes = pg_design_palettes();
	foreach ($pairs as $pair) {
		pg_assert_true(isset($all_looks[$pair['look']]) && isset($all_palettes[$pair['palette']]), $pair['look'] . '+' . $pair['palette'] . ' are built in');
	}
}

function test_design_theme_picker_catalog_lists()
{
	$lists = pg_design_theme_picker_lists();
	pg_assert_same(array('key' => 'soft', 'name' => 'Soft'), $lists['families'][0], 'the first family chip');
	pg_assert_same(array('soft', 'sharp', 'serif', 'plain'), array_column($lists['families'], 'key'), 'the family chips in order');
	pg_assert_same(array('warm', 'nature', 'cool', 'purple', 'neutral'), array_column($lists['tones'], 'key'), 'the tone chips in order');
	pg_assert_same(pg_design_theme_pairs(), $lists['pairs'], 'the ready pairs');
	pg_assert_same(pg_design_theme_empty_places(), $lists['emptyPlaces'], 'where the empty keys sit');
	pg_assert_same(array('primary', 'secondary', 'paper', 'accent'), array_keys($lists['bootstrapDark']), 'Bootstrap carries its dark colours');
}

// Each dark colour is the one the palette's dark block writes.
function test_design_theme_picker_dark_colours_match_the_stylesheet()
{
	foreach (pg_design_palettes() as $key => $p) {
		$paper  = isset($p['paper']) ? $p['paper'] : '';
		$accent = isset($p['accent']) ? $p['accent'] : '';
		$dark = pg_design_palette_dark_colors($p['primary'], $p['secondary'], $paper, $accent);
		$css  = (string)pg_design_palette_css($p['primary'], $p['secondary'], $p['name'], $paper, $accent);
		$block = substr($css, strpos($css, '[data-bs-theme=dark] {'));
		pg_assert_contains('--pg-primary-fg: ' . $dark['primary'] . ';', $block, $key . ': the dark primary');
		pg_assert_contains('--pg-secondary-fg: ' . $dark['secondary'] . ';', $block, $key . ': the dark secondary');
		if ($accent !== '') {
			pg_assert_contains('--bs-highlight-bg: ' . $dark['accent'] . ';', $block, $key . ': the dark accent');
			pg_assert_contains('--pg-paper: var(--bs-body-bg);', $block, $key . ': the dark paper is the body');
			pg_assert_same('#212529', $dark['paper'], $key . ': the dark paper is Bootstrap\'s dark body');
		} else {
			pg_assert_same('', $dark['accent'], $key . ': no accent');
			pg_assert_same('', $dark['paper'], $key . ': no paper');
		}
	}
	pg_assert_false(pg_design_palette_dark_colors('nope', '#000000'), 'a colour that is not a hex');
}

function test_design_theme_picker_restaurant_pairs()
{
	$tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-restaurant.php');
	pg_assert_true(is_array($tpl), 'the Restaurant template loads');
	pg_assert_same(array(
		array('look' => 'elegant', 'palette' => 'terracotta'),
		array('look' => 'elegant', 'palette' => 'olive'),
		array('look' => 'elegant', 'palette' => 'burgundy'),
		array('look' => 'paper', 'palette' => 'terracotta'),
		array('look' => 'paper', 'palette' => 'olive'),
		array('look' => 'paper', 'palette' => 'burgundy'),
	), pg_design_template_pairs($tpl), 'Restaurant: the first look with each palette, then the second');
}

function test_design_theme_picker_single_and_no_template()
{
	pg_assert_same(array(array('look' => 'bold', 'palette' => 'amber')),
		pg_design_template_pairs(array('look' => 'bold', 'palette' => 'amber')), 'a single look and palette: one pair');
	pg_assert_same(array(array('look' => '', 'palette' => '')),
		pg_design_template_pairs(array('look' => '', 'palette' => '')), 'plain Bootstrap: one pair of empty keys');
	pg_assert_same(array(), pg_design_template_pairs(null), 'no template: none');
	pg_assert_same(array(), pg_design_template_pairs(array('palette' => 'amber')), 'no look named: none');
}

// The first pair of every shipped template is the theme it wears.
function test_design_theme_picker_first_pair_is_worn()
{
	$files = glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php');
	$seen = 0;
	foreach ($files ? $files : array() as $file) {
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl)) continue;
		$id    = basename($file, '.php');
		$pairs = pg_design_template_pairs($tpl);
		$theme = pg_design_template_theme($tpl);
		if ($theme['look'] === null || $theme['palette'] === null) {
			pg_assert_same(array(), $pairs, $id . ': a template leaving its theme to the default has no pairs');
			continue;
		}
		pg_assert_same(array('look' => $theme['look'], 'palette' => $theme['palette']), $pairs[0], $id . ': the first pair is worn');
		$sug = pg_design_template_suggestions($tpl);
		pg_assert_same(max(1, count($sug['looks'])) * max(1, count($sug['palettes'])), count($pairs), $id . ': one pair for each look and palette');
		$seen++;
	}
	pg_assert_true($seen >= 55, 'the shipped templates have pairs');
}
