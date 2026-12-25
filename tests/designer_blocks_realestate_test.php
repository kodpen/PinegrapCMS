<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Real Estate block family
 * (assets/js/style_designer_blocks_realestate.js), run under Node by
 * helpers/designer_family_run.php (skipped on a machine without Node): its
 * own palette group, a section per block with one h2 and no skipped
 * heading level, no fixed colour, rounded-pill or template class, every
 * {var} slot filled, no year or month, every entrance kept by the
 * interaction normalizer; the search hero's newest listing, the key facts
 * with the energy scale read out in words, the neighbourhood guide's
 * prices and walking times; its rules reaching the block stylesheet.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/designer_family_run.php');

function test_designer_blocks_realestate_family_registers()
{
	$got = pg_test_designer_family_run('realestate');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('realestate-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Real Estate Agency', $got['group'], 'its own palette group');
	pg_assert_same(array('realestate-search', 'realestate-facts', 'realestate-areas'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_realestate_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('realestate');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning', 'text-success', 'bg-success', 'text-bg-success', 'text-danger', 'bg-danger');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(pre|re)-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$hero = $got['blocks']['realestate-search'];
	pg_assert_same(array('h1', 'h2'), $hero['headings'], 'the hero\'s h1, then the newest listing\'s h2');
	foreach (array('pg-realestate-pin', 'pg-realestate-price', 'pg-realestate-specs', 'text-bg-primary') as $class) {
		pg_assert_true(in_array($class, $hero['classes'], true), 'the hero carries ' . $class);
	}
	foreach (array('Homes to Buy', 'Homes to Rent', 'Newly listed', '$385,000', '95 m²', 'Seafront', 'Villa') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'the hero says ' . $text);
	}
	pg_assert_same(6, count(array_keys($hero['classes'], 'btn-secondary', true)), 'a link a kind of home, and the second button');

	$facts = $got['blocks']['realestate-facts'];
	pg_assert_same(array('h2', 'h3', 'h3'), $facts['headings'], 'the listing\'s title, then the energy rating and the price');
	pg_assert_same(8, count(array_keys($facts['classes'], 'pg-realestate-fact', true)), 'eight facts');
	pg_assert_same(1, count(array_keys($facts['classes'], 'pg-realestate-here', true)), 'one energy class marked');
	foreach (array('Bedrooms', 'Floor Area', '4 of 6', '8 years', 'Asking price', '$4,050 per m²', 'Ask for a viewing', 'Book a Viewing Online', 'A', 'G') as $text) {
		pg_assert_true(in_array($text, $facts['texts'], true), 'the key facts say ' . $text);
	}

	$areas = $got['blocks']['realestate-areas'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $areas['headings'], 'the section title, then a h3 a neighbourhood');
	pg_assert_same(3, count(array_keys($areas['classes'], 'pg-realestate-area', true)), 'three neighbourhoods');
	pg_assert_same(3, count(array_keys($areas['classes'], 'pg-realestate-costs', true)), 'each with its two prices');
	pg_assert_true(in_array('text-body-secondary', $areas['classes'], true), 'the eyebrow on the grey band is the second text colour');
	foreach (array('To buy, per m²', 'To rent, a month', 'Sea 3 min', 'Metro 6 min', 'Homes here', 'All neighbourhoods') as $text) {
		pg_assert_true(in_array($text, $areas['texts'], true), 'the guide says ' . $text);
	}
}

// The energy scale is one picture named in words: attributes read from the
// file, as the run flattens only classes and texts.
function test_designer_blocks_realestate_energy_scale_named()
{
	$js = pg_test_designer_family_file('realestate');
	pg_assert_true(strpos($js, "{ name: 'role', value: 'img' }") !== false, 'the energy scale is one picture');
	pg_assert_same(1, preg_match_all("/_sdT\\('Energy rating: \\{var\\}', here\\)/", $js), 'named by the home\'s class');
	pg_assert_same(0, preg_match("/data-bs-theme/", $js), 'no block forces a colour mode');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_realestate_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('realestate'));
	pg_assert_same(array('pg-realestate-price', 'pg-realestate-pin', 'pg-realestate-specs', 'pg-realestate-facts', 'pg-realestate-energy', 'pg-realestate-aside', 'pg-realestate-area'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-realestate-price', 'pg-realestate-pin', 'pg-realestate-specs'), $part['needs']['realestate-search'], 'the hero needs its pin, prices and facts');
	pg_assert_same(array('pg-realestate-price', 'pg-realestate-facts', 'pg-realestate-energy', 'pg-realestate-aside'), $part['needs']['realestate-facts'], 'the key facts need their grid, scale and card');
	pg_assert_same(array('pg-realestate-area', 'pg-realestate-specs', 'pg-ratio-16x9'), $part['needs']['realestate-areas'], 'the guide needs its cards and the core picture ratio');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-realestate-facts']), 'the block stylesheet holds the family\'s rules');
	pg_assert_true(isset($source['rules']['pg-ratio-16x9']), 'the core picture ratio is there too');
	foreach (array('pg-realestate-facts', 'pg-realestate-energy', 'pg-realestate-area') as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule colours with a theme variable: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgb\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
	$css = pg_designer_block_css(array('realestate-facts'));
	pg_assert_true(strpos($css, '.pg-realestate-energy') !== false && strpos($css, '.pg-realestate-area') === false, 'a template gets only the rules its blocks need');
}
