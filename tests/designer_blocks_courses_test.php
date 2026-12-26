<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Online Courses block family
 * (assets/js/style_designer_blocks_courses.js), run under Node by
 * helpers/designer_family_run.php (skipped on a machine without Node): its
 * own palette group beside the Courses group of the member's blocks, a
 * section per block with no skipped heading level, no fixed colour or
 * template class, every {var} slot filled, no year or month, every
 * entrance kept by the interaction normalizer; the classroom hero's lesson
 * with its watched bar; the syllabus's modules, its one free preview and
 * locked lessons, and its enrol card; its rules reaching the block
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

function test_designer_blocks_courses_family_registers()
{
	$got = pg_test_designer_family_run('courses');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('courses-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Online Courses', $got['group'], 'its own palette group, not the member blocks\' Courses group');
	pg_assert_same(array('courses-hero', 'courses-syllabus'), array_keys($got['blocks']), 'the two blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
	pg_assert_same('course-', pg_test_designer_family_run('course')['prefix'], 'the member blocks keep their own prefix');
}

function test_designer_blocks_courses_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('courses');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'bg-success', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'text-bg-success', 'btn-light', 'btn-dark', 'btn-success', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning', 'text-success');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(pco|course)-/', $b['classes'])), $ctype . ' writes no template or member-block class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$hero = $got['blocks']['courses-hero'];
	pg_assert_same(array('h1', 'h2'), $hero['headings'], 'the hero\'s h1, then the lesson\'s h2');
	foreach (array('pg-courses-play', 'pg-courses-time', 'progress', 'pg-progress-12', 'progress-bar', 'ratio-16x9') as $class) {
		pg_assert_true(in_array($class, $hero['classes'], true), 'the hero carries ' . $class);
	}
	foreach (array('Browse courses', 'Watch a free lesson', 'Lesson 3 of 12', 'Up next') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'the hero says ' . $text);
	}

	$syl = $got['blocks']['courses-syllabus'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3', 'h3'), $syl['headings'], 'the section title, a h3 per module, then the card\'s h3');
	pg_assert_same(3, count(array_keys($syl['classes'], 'pg-courses-module', true)), 'three modules');
	pg_assert_same(1, count(array_keys($syl['texts'], 'Free preview', true)), 'one free preview');
	pg_assert_true(in_array('pg-courses-enrol', $syl['classes'], true), 'the enrol card stays in view');
	foreach (array('Curriculum', 'This course includes', 'Enrol now', 'Watch the free lesson', 'Send your project and get written feedback') as $text) {
		pg_assert_true(in_array($text, $syl['texts'], true), 'the syllabus says ' . $text);
	}
}

// The watched bar is a named progress bar and the play button is a picture
// only: attributes read from the file, as the run flattens only classes and
// texts. The locked lessons are four, the preview's icon one.
function test_designer_blocks_courses_bar_and_locks()
{
	$js = pg_test_designer_family_file('courses');
	pg_assert_same(1, preg_match_all("/\\{ name: 'role', value: 'progressbar' \\}/", $js), 'the watched bar is a progress bar');
	pg_assert_true(strpos($js, "{ name: 'aria-label', value: _sdT('Lesson watched') }") !== false, 'the bar is named');
	pg_assert_true(strpos($js, "{ name: 'aria-hidden', value: 'true' }") !== false, 'the play button is not read out');
	pg_assert_same(4, preg_match_all('/, false\\)/', $js), 'four locked lessons in the modules');
	pg_assert_same(1, preg_match_all('/, true\\)/', $js), 'one preview');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_courses_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('courses'));
	pg_assert_same(array('pg-courses-play', 'pg-courses-time', 'pg-courses-module', 'pg-courses-enrol'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-courses-play', 'pg-courses-time', 'pg-progress-12'), $part['needs']['courses-hero'], 'the hero needs its play button, figures and bar');
	pg_assert_same(array('pg-courses-module', 'pg-courses-time', 'pg-courses-enrol'), $part['needs']['courses-syllabus'], 'the syllabus needs its modules, figures and card');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-courses-module']), 'the block stylesheet holds the family\'s rules');
	foreach (array('pg-courses-play', 'pg-courses-module') as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule colours with a theme variable: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgb\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
}
