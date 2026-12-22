<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card edge of the built-in looks on a dark page
 * (assets/css/themes/looks): a look whose cards have no border draws a thin
 * light ring in front of its card, list and menu shadows in dark mode, a
 * light section inside a dark page keeps the look's own shadows, and a
 * custom look or a design's variables start from those.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/design_themes.php';

// The --pg-* tokens of a look's block, by its selector; empty when the look
// has no such block. $where receives the block's place in the file.
function dark_card_edge_test_block($key, $selector, &$where = null)
{
	$css = file_get_contents(pg_design_theme_dir() . '/looks/' . $key . '.css');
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

function dark_card_edge_test_shadows()
{
	return array('--pg-card-shadow', '--pg-card-shadow-hover', '--pg-list-shadow', '--pg-menu-shadow');
}

function test_dark_card_edge_borderless_looks_draw_a_ring_in_dark_mode()
{
	$ring = 'inset 0 0 0 1px var(--bs-border-color-translucent), ';
	foreach (dark_card_edge_test_looks() as $key) {
		$own  = dark_card_edge_test_block($key, ":root,\n[data-bs-theme]");
		$dark = array_merge($own, dark_card_edge_test_block($key, '[data-bs-theme=dark]'));
		foreach (dark_card_edge_test_shadows() as $name) {
			pg_assert_same($ring . dark_card_edge_test_value($own, $name), dark_card_edge_test_value($dark, $name), $key . ': the ring stands once in front of ' . $name . ' in dark mode');
			unset($own[$name], $dark[$name]);
		}
		pg_assert_same($own, $dark, $key . ': the dark block changes nothing beside the four shadows');
	}
}

function test_dark_card_edge_a_light_section_keeps_the_looks_own_shadows()
{
	foreach (dark_card_edge_test_looks() as $key) {
		$own  = dark_card_edge_test_block($key, ":root,\n[data-bs-theme]", $own_at);
		$dark = dark_card_edge_test_block($key, '[data-bs-theme=dark]', $dark_at);
		$light = dark_card_edge_test_block($key, '[data-bs-theme=light]', $light_at);
		pg_assert_same(array_keys($dark), array_keys($light), $key . ': the light block restores what the dark block sets');
		pg_assert_same(array_intersect_key($own, $dark), $light, $key . ': the light block holds the look\'s own shadows');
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
