<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Cafe block family (assets/js/style_designer_blocks_cafe.js),
 * run under Node by helpers/designer_family_run.php (skipped on a machine
 * without Node): its own palette group, a section per block with no
 * skipped heading level, no fixed colour or template class, every {var}
 * slot filled, no year or month, every entrance kept by the interaction
 * normalizer; the counter hero's dark board on the palette's own dark
 * colours; the brew guide's four methods, each with a four-fact recipe
 * and the body read out in words; its rules reaching the block
 * stylesheet.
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

function test_designer_blocks_cafe_family_registers()
{
	$got = pg_test_designer_family_run('cafe');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('cafe-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Cafe', $got['group'], 'its own palette group');
	pg_assert_same(array('cafe-counter', 'cafe-brew'), array_keys($got['blocks']), 'the two blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_cafe_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('cafe');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(cf|pcf)-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$hero = $got['blocks']['cafe-counter'];
	pg_assert_same(array('h1', 'h2'), $hero['headings'], 'the hero\'s h1, then the board\'s h2');
	foreach (array('pg-cafe-tall', 'pg-cafe-board', 'pg-cafe-figure', 'bg-body', 'text-body') as $class) {
		pg_assert_true(in_array($class, $hero['classes'], true), 'the hero carries ' . $class);
	}
	foreach (array('Today at the counter', 'Filter of the day', 'Soup of the day', 'Cake of the day', 'See the Menu', 'Book a Table') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'the hero says ' . $text);
	}

	$brew = $got['blocks']['cafe-brew'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3', 'h3'), $brew['headings'], 'the section title, then a h3 per method');
	pg_assert_same(4, count(array_keys($brew['classes'], 'pg-cafe-brew', true)), 'four methods');
	pg_assert_same(4, count(array_keys($brew['classes'], 'pg-cafe-recipe', true)), 'each with its recipe');
	pg_assert_same(20, count(array_keys($brew['classes'], 'pg-cafe-dot', true)), 'five dots a method');
	pg_assert_same(14, count(array_keys($brew['classes'], 'pg-cafe-on', true)), 'filled as 5, 2, 3 and 4');
	foreach (array('Espresso', 'Pour-over', 'AeroPress', 'Cold Brew', 'Dose', 'Water', 'Brew time', 'Grind', 'See the coffee menu') as $text) {
		pg_assert_true(in_array($text, $brew['texts'], true), 'the brew guide says ' . $text);
	}
}

// The board wears the palette's dark colours and the body scale is read
// out: attributes read from the file, as the run flattens only classes and
// texts.
function test_designer_blocks_cafe_board_and_scale()
{
	$js = pg_test_designer_family_file('cafe');
	pg_assert_same(1, preg_match_all("/\\{ name: 'data-bs-theme', value: 'dark' \\}/", $js), 'the board is dark through the theme');
	pg_assert_true(strpos($js, "{ name: 'role', value: 'img' }") !== false, 'the body scale is one picture');
	pg_assert_same(4, preg_match_all("/_sdT\\('Body: \\d of 5'\\)/", $js), 'each scale is named in words');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_cafe_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('cafe'));
	pg_assert_same(array('pg-cafe-tall', 'pg-cafe-board', 'pg-cafe-figure', 'pg-cafe-brew'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-cafe-tall', 'pg-cafe-board', 'pg-cafe-figure'), $part['needs']['cafe-counter'], 'the hero needs its frame, board and figures');
	pg_assert_same(array('pg-cafe-brew'), $part['needs']['cafe-brew'], 'the guide needs its cards');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-cafe-brew']), 'the block stylesheet holds the family\'s rules');
	foreach (array('pg-cafe-board', 'pg-cafe-brew') as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule colours with a theme variable: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgb\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
}
