<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Charity block family
 * (assets/js/style_designer_blocks_charity.js), run under Node by
 * helpers/designer_family_run.php (skipped on a machine without Node): its
 * own palette group, a section per block with one h2 and no skipped
 * heading level, no fixed colour, rounded-pill or template class, every
 * {var} slot filled, no year or month, every entrance kept by the
 * interaction normalizer; the appeal's progress, four gift amounts and
 * Donate button, three campaign cards each with its progress, four gift
 * amounts with one marked; its rules reaching the block stylesheet.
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

function test_designer_blocks_charity_family_registers()
{
	$got = pg_test_designer_family_run('charity');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('charity-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Charity', $got['group'], 'its own palette group');
	pg_assert_same(array('charity-appeal', 'charity-campaigns', 'charity-gifts'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_charity_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('charity');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning', 'text-success', 'bg-success', 'text-bg-success', 'text-danger', 'bg-danger');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(pch|ch)-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$appeal = $got['blocks']['charity-appeal'];
	pg_assert_same(array('h1', 'h2'), $appeal['headings'], 'the campaign\'s h1, then the gift card\'s h2');
	foreach (array('pg-charity-progress', 'pg-charity-amounts', 'pg-charity-tag', 'btn-primary') as $class) {
		pg_assert_true(in_array($class, $appeal['classes'], true), 'the appeal carries ' . $class);
	}
	pg_assert_same(1, count(array_keys($appeal['classes'], 'pg-charity-progress', true)), 'one progress bar');
	pg_assert_same(4, count(array_keys($appeal['classes'], 'btn-outline-primary', true)), 'four gift amounts');
	foreach (array('Ten Wells for the Dry Valley', '$43,200', 'of a goal of', '$60,000', '72% of the goal', '318 donors', '$25', '$250', 'Donate', 'Clean Water', 'The Dry Valley') as $text) {
		pg_assert_true(in_array($text, $appeal['texts'], true), 'the appeal says ' . $text);
	}

	$campaigns = $got['blocks']['charity-campaigns'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $campaigns['headings'], 'the section title, then a h3 a campaign');
	pg_assert_same(3, count(array_keys($campaigns['classes'], 'pg-charity-progress', true)), 'a progress bar a campaign');
	pg_assert_true(in_array('bg-body-tertiary', $campaigns['classes'], true) && in_array('text-body-secondary', $campaigns['classes'], true), 'the grey band, its eyebrow in the second text colour');
	foreach (array('Campaigns that need you now', 'A Hot Meal at School', '88% of the goal', 'A Classroom for Every Grade', '$18,000', 'All Campaigns', 'Give to This Campaign') as $text) {
		pg_assert_true(in_array($text, $campaigns['texts'], true), 'the campaign cards say ' . $text);
	}

	$gifts = $got['blocks']['charity-gifts'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3', 'h3'), $gifts['headings'], 'the section title, then a h3 an amount');
	pg_assert_same(1, count(array_keys($gifts['classes'], 'text-bg-primary', true)), 'one amount marked');
	foreach (array('What your gift does', '$50', 'Most given', 'A water filter for a family of six.', 'Give $100', 'Give another amount') as $text) {
		pg_assert_true(in_array($text, $gifts['texts'], true), 'the gift amounts say ' . $text);
	}
}

// The progress bars are <progress> elements named by their campaign:
// attributes read from the file, as the run flattens only classes and
// texts.
function test_designer_blocks_charity_progress_named()
{
	$js = pg_test_designer_family_file('charity');
	pg_assert_true(strpos($js, "kit.tag('progress', 'pg-charity-progress'") !== false, 'the bar is a progress element');
	pg_assert_true(strpos($js, "{ name: 'max', value: '100' }") !== false && strpos($js, "{ name: 'aria-label', value: name }") !== false, 'a percent, named by its campaign');
	pg_assert_same(0, preg_match("/data-bs-theme|style:/", $js), 'no block forces a colour mode or writes an inline style');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_charity_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('charity'));
	pg_assert_same(array('pg-charity-figure', 'pg-charity-progress', 'pg-charity-amounts', 'pg-charity-tag'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-charity-figure', 'pg-charity-progress', 'pg-charity-amounts', 'pg-charity-tag'), $part['needs']['charity-appeal'], 'the appeal needs its figures, bar, amounts and tag');
	pg_assert_same(array('pg-charity-figure', 'pg-charity-progress'), $part['needs']['charity-campaigns'], 'the campaign cards need their figures and bars');
	pg_assert_same(array('pg-charity-figure'), $part['needs']['charity-gifts'], 'the gift amounts need their figures');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-charity-progress']), 'the block stylesheet holds the family\'s rules');
	foreach (array('pg-charity-progress', 'pg-charity-tag') as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule follows the theme: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgb\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
	$css = pg_designer_block_css(array('charity-gifts'));
	pg_assert_true(strpos($css, '.pg-charity-figure') !== false && strpos($css, '.pg-charity-progress') === false, 'a template gets only the rules its blocks need');
}
