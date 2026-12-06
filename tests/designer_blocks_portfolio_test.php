<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Portfolio block family
 * (assets/js/style_designer_blocks_portfolio.js), run under Node by
 * helpers/designer_family_run.php (skipped on a machine without Node): its
 * own palette group, a section per block with no skipped heading level, no
 * fixed colour or template class, every {var} slot filled, no year or
 * month, every entrance kept by the interaction normalizer; the studio
 * hero's browser, phone and next-opening card; the case study's three
 * numbered parts and its three figures; its rules reaching the block
 * stylesheet in theme colours.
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

function test_designer_blocks_portfolio_family_registers()
{
	$got = pg_test_designer_family_run('portfolio');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('portfolio-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Portfolio', $got['group'], 'its own palette group');
	pg_assert_same(array('portfolio-studio', 'portfolio-case'), array_keys($got['blocks']), 'the two blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_portfolio_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('portfolio');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^pdp-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$hero = $got['blocks']['portfolio-studio'];
	pg_assert_same(array('h1', 'h2'), $hero['headings'], 'the hero\'s h1, then the card\'s h2');
	foreach (array('pg-portfolio-stage', 'pg-portfolio-browser', 'pg-portfolio-phone', 'pg-portfolio-slot', 'bg-body', 'text-body') as $class) {
		pg_assert_true(in_array($class, $hero['classes'], true), 'the hero carries ' . $class);
	}
	pg_assert_same(3, count(array_keys($hero['classes'], 'pg-portfolio-dot', true)), 'the browser bar\'s three dots');
	foreach (array('Next opening', 'See my work', 'Start a Project', 'Online shops') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'the hero says ' . $text);
	}

	$case = $got['blocks']['portfolio-case'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $case['headings'], 'the project\'s title, then a h3 per part');
	pg_assert_same(1, count(array_keys($case['classes'], 'pg-portfolio-phases', true)), 'one numbered story');
	pg_assert_same(1, count(array_keys($case['classes'], 'pg-portfolio-results', true)), 'one list of figures');
	pg_assert_same(4, count(array_keys($case['classes'], 'badge', true)), 'four deliverables');
	foreach (array('Challenge', 'The approach', 'Result', '+64%', 'Page load time', 'Accessibility score', 'Read the case study') as $text) {
		pg_assert_true(in_array($text, $case['texts'], true), 'the case study says ' . $text);
	}
}

// The browser bar is decoration, read from the file as the run flattens
// only classes and texts; the phone takes its shape from the rule, not
// from a ratio class Bootstrap does not ship.
function test_designer_blocks_portfolio_frames()
{
	$js = pg_test_designer_family_file('portfolio');
	pg_assert_same(1, preg_match_all("/\\{ name: 'aria-hidden', value: 'true' \\}/", $js), 'the browser bar is hidden from screen readers');
	pg_assert_same(0, preg_match('/ratio-9x16/', $js), 'no ratio class Bootstrap lacks');
	pg_assert_true(strpos($js, '--bs-aspect-ratio: 177.78%') !== false, 'the phone is tall through the ratio variable');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_portfolio_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('portfolio'));
	pg_assert_same(array('pg-portfolio-browser', 'pg-portfolio-stage', 'pg-portfolio-phases', 'pg-portfolio-results'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-portfolio-browser', 'pg-portfolio-stage'), $part['needs']['portfolio-studio'], 'the hero needs its browser and stage');
	pg_assert_same(array('pg-portfolio-browser', 'pg-portfolio-phases', 'pg-portfolio-results'), $part['needs']['portfolio-case'], 'the case study needs its browser, story and figures');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-portfolio-phases']), 'the block stylesheet holds the family\'s rules');
	foreach (array_keys($part['rules']) as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule colours with a theme variable: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgb\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
}
