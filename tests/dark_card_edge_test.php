<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card edge of the built-in looks on a dark page
 * (assets/css/themes/looks): a look whose cards have no border draws a thin
 * light ring in front of its card, list and menu shadows in dark mode, a
 * light section inside a dark page keeps the look's own shadows, and a
 * custom look or a design's variables start from those. A custom look keeps
 * the ring of its base look while its lines and shadows are the look's, and a
 * line chosen for it is seen whatever its base look's line colour is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once PG_FUNCTIONS_DIR . '/includes/fn/design_themes.php';

// The --pg-* tokens of a look's block, by its selector; empty when the look
// has no such block. $where receives the block's place in the file.
function dark_card_edge_test_block($key, $selector, &$where = null)
{
	return dark_card_edge_test_css_block(pg_test_read_source(pg_design_theme_dir() . '/looks/' . $key . '.css'), $selector, $where);
}

// The same, out of a stylesheet.
function dark_card_edge_test_css_block($css, $selector, &$where = null)
{
	$where = strpos($css, "\n" . $selector . " {\n");
	if ($where === false) return array();
	$block = substr($css, $where, strpos($css, "\n}", $where) - $where);
	preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/', $block, $m);
	return array_combine($m[1], $m[2]);
}

// A token's value with the look's own tokens put in place.
function dark_card_edge_test_value($tokens, $name)
{
	$value = $tokens[$name];
	for ($i = 0; $i < 5; $i++) {
		$value = preg_replace_callback('/var\((--pg-[a-z0-9-]+)\)/', function ($m) use ($tokens) {
			return isset($tokens[$m[1]]) ? $tokens[$m[1]] : $m[0];
		}, $value);
	}
	return $value;
}

function dark_card_edge_test_looks()
{
	return array('pill', 'layered', 'display', 'glass', 'organic', 'playful');
}

// Looks without a card border whose card was measured and shows on a dark
// page without the ring: none today.
function dark_card_edge_test_seen_without()
{
	return array();
}

// The ring in front of each shadow of a look in dark mode. A list's rows
// cover an inner ring: Pill and Layered, whose list lines are transparent,
// draw it around the list. The lists of the others have a line that shows
// (Playful's reads the card's shadow, ring and all).
function dark_card_edge_test_rings($key)
{
	$line  = '0 0 0 1px var(--bs-border-color-translucent), ';
	$lists = array('pill' => $line, 'layered' => $line, 'playful' => 'inset ' . $line);
	return array(
		'--pg-card-shadow'       => 'inset ' . $line,
		'--pg-card-shadow-hover' => 'inset ' . $line,
		'--pg-menu-shadow'       => 'inset ' . $line,
		'--pg-list-shadow'       => isset($lists[$key]) ? $lists[$key] : '',
	);
}

function test_dark_card_edge_borderless_looks_draw_a_ring_in_dark_mode()
{
	foreach (dark_card_edge_test_looks() as $key) {
		$own  = dark_card_edge_test_block($key, ":root,\n[data-bs-theme]");
		$dark = array_merge($own, dark_card_edge_test_block($key, '[data-bs-theme=dark]'));
		foreach (dark_card_edge_test_rings($key) as $name => $ring) {
			pg_assert_same($ring . dark_card_edge_test_value($own, $name), dark_card_edge_test_value($dark, $name), $key . ': ' . $name . ' in dark mode');
		}
		$own  = array_diff_key($own, dark_card_edge_test_rings($key));
		$dark = array_diff_key($dark, dark_card_edge_test_rings($key));
		pg_assert_same($own, $dark, $key . ': the dark block changes nothing beside the four shadows');
		if (dark_card_edge_test_rings($key)['--pg-list-shadow'] === '') {
			pg_assert_true(strpos($own['--pg-card-border-color'], 'rgba(var(--bs-emphasis-color-rgb)') === 0, $key . ': a list without a ring has a line of its own');
		}
	}
}

function test_dark_card_edge_a_light_section_keeps_the_looks_own_shadows()
{
	foreach (dark_card_edge_test_looks() as $key) {
		$own  = dark_card_edge_test_block($key, ":root,\n[data-bs-theme]", $own_at);
		$dark = dark_card_edge_test_block($key, '[data-bs-theme=dark]', $dark_at);
		$light = dark_card_edge_test_block($key, '[data-bs-theme=light]', $light_at);
		pg_assert_same(array_keys($dark), array_keys($light), $key . ': the light block restores what the dark block sets');
		ksort($light);
		$kept = array_intersect_key($own, $dark);
		ksort($kept);
		pg_assert_same($kept, $light, $key . ': the light block holds the look\'s own shadows');
		pg_assert_true($own_at < $dark_at && $dark_at < $light_at, $key . ': the light block stands last');
	}
}

// pg_design_look_tokens() reads a whole look file and the last value wins: a
// custom look or a design's variables made from the look must not start from
// the dark shadows, which would draw the ring on a light page too.
function test_dark_card_edge_tokens_are_the_light_ones()
{
	foreach (dark_card_edge_test_looks() as $key) {
		$own = dark_card_edge_test_block($key, ":root,\n[data-bs-theme]");
		pg_assert_same($own, pg_design_look_tokens($key), $key . ': the tokens read from the file are the first block\'s');
	}
}

function test_dark_card_edge_no_borderless_look_is_left_out()
{
	foreach (array_keys(pg_design_looks()) as $key) {
		$tokens = pg_design_look_tokens($key);
		$borderless = isset($tokens['--pg-card-border-width']) && (float)$tokens['--pg-card-border-width'] == 0;
		$ringed = isset(dark_card_edge_test_block($key, '[data-bs-theme=dark]')['--pg-card-shadow']);
		if ($borderless) {
			pg_assert_true($ringed || in_array($key, dark_card_edge_test_seen_without(), true), $key . ': a card without a border has an edge on a dark page');
		} else {
			pg_assert_false($ringed, $key . ': a card with a border needs no ring');
		}
	}
}

function test_dark_card_edge_a_custom_look_keeps_the_ring_of_its_base()
{
	// Every control that leaves the lines and the shadows as in the look.
	$controls = array('font_body' => 'serif', 'font_heading' => 'mono', 'heading_weight' => '800', 'radius' => 'round', 'button_shape' => 'square', 'button_case' => 'upper', 'density' => 'compact');
	foreach (dark_card_edge_test_looks() as $key) {
		foreach (array(array(), $controls, array('border' => '', 'shadow' => 'unknown')) as $picked) {
			$css   = pg_test_lf(pg_design_custom_look_css($key, $picked, 'Ours'));
			$own   = dark_card_edge_test_css_block($css, ":root,\n[data-bs-theme]", $own_at);
			$dark  = dark_card_edge_test_css_block($css, '[data-bs-theme=dark]', $dark_at);
			$light = dark_card_edge_test_css_block($css, '[data-bs-theme=light]', $light_at);
			pg_assert_same(dark_card_edge_test_block($key, '[data-bs-theme=dark]'), $dark, $key . ': the dark block of the base look');
			pg_assert_same(dark_card_edge_test_block($key, '[data-bs-theme=light]'), $light, $key . ': the light block of the base look');
			pg_assert_true($own_at < $dark_at && $dark_at < $light_at, $key . ': the light block stands last');
			foreach ($light as $name => $value) {
				pg_assert_same($own[$name], $value, $key . ': a light section has the ' . $name . ' of the light page');
			}
		}
	}
}

function test_dark_card_edge_a_changed_line_or_shadow_stays_as_chosen()
{
	foreach (dark_card_edge_test_looks() as $key) {
		foreach (array('border' => array('0', '1', '2'), 'shadow' => array('none', 'soft', 'hard')) as $control => $options) {
			foreach ($options as $option) {
				$css = pg_design_custom_look_css($key, array($control => $option), 'Ours');
				pg_assert_same(1, substr_count($css, '{') - substr_count(strstr($css, "\n", true), '{'), $key . ': one block with ' . $control . ' ' . $option);
				pg_assert_false(strpos($css, 'inset 0 0 0 1px var(--bs-border-color-translucent)') !== false, $key . ': no ring with ' . $control . ' ' . $option);
			}
		}
	}
}

function test_dark_card_edge_a_custom_look_of_another_base_is_one_block()
{
	foreach (array_diff(array_keys(pg_design_looks()), dark_card_edge_test_looks()) as $key) {
		$css = pg_design_custom_look_css($key, array(), 'Ours');
		pg_assert_same(array(), dark_card_edge_test_css_block($css, '[data-bs-theme=dark]'), $key . ': no dark block');
		pg_assert_same(array(), dark_card_edge_test_css_block($css, '[data-bs-theme=light]'), $key . ': no light block');
	}
}

// The colour of the card's, the hovered card's and the menu's line. Pill and
// Layered leave all three transparent, five more looks the menu's.
function test_dark_card_edge_a_chosen_line_has_a_colour()
{
	$colours = array(
		'--pg-card-border-color'       => 'var(--bs-border-color-translucent)',
		'--pg-card-hover-border-color' => 'var(--pg-card-border-color)',
		'--pg-menu-border-color'       => 'var(--pg-card-border-color)',
	);
	foreach (array_keys(pg_design_looks()) as $key) {
		$base = pg_design_look_tokens($key);
		foreach (array('0', '1', '2') as $option) {
			$own = dark_card_edge_test_css_block(pg_design_custom_look_css($key, array('border' => $option), 'Ours'), ":root,\n[data-bs-theme]");
			pg_assert_same($option . 'px', $own['--pg-card-border-width'], $key . ': the width of line ' . $option);
			foreach ($colours as $name => $colour) {
				$was  = isset($base[$name]) ? $base[$name] : null;
				$want = ($was === 'transparent' && $option !== '0') ? $colour : $was;
				pg_assert_same($want, isset($own[$name]) ? $own[$name] : null, $key . ': ' . $name . ' with line ' . $option);
			}
		}
	}
}
