<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Bookshop block family
 * (assets/js/style_designer_blocks_bookshop.js), run under Node by
 * helpers/designer_family_run.php (skipped on a machine without Node): its
 * own palette group, a section per block with one h2, no fixed colour,
 * rounded-pill or template class, every {var} slot filled, no year or
 * month, every entrance kept by the interaction normalizer; the book of
 * the week on the primary panel beside three picks with their shelf
 * talkers, the opening page with its dropped letter and the book's facts,
 * four weekly readings with one marked as this week; its rules reaching
 * the block stylesheet.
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

function test_designer_blocks_bookshop_family_registers()
{
	$got = pg_test_designer_family_run('bookshop');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('bookshop-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Bookshop', $got['group'], 'its own palette group');
	pg_assert_same(array('bookshop-picks', 'bookshop-excerpt', 'bookshop-readalong'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_bookshop_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('bookshop');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning', 'text-success', 'bg-success', 'text-bg-success', 'bg-success-subtle', 'text-danger', 'bg-danger', 'opacity-75', 'opacity-50');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(ps|bk)-[a-z]/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$picks = $got['blocks']['bookshop-picks'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3', 'h3'), $picks['headings'], 'the section title, the book of the week, a h3 a pick');
	foreach (array('text-bg-primary', 'text-bg-secondary', 'btn-secondary', 'btn-link', 'text-reset', 'pg-bookshop-quote') as $class) {
		pg_assert_true(in_array($class, $picks['classes'], true), 'the picks carry ' . $class);
	}
	pg_assert_same(false, in_array('btn-primary', $picks['classes'], true), 'no primary button on the primary panel');
	pg_assert_same(4, count(array_keys($picks['classes'], 'pg-bookshop-cover', true)), 'a cover a book');
	pg_assert_same(3, count(array_keys($picks['classes'], 'pg-bookshop-talker', true)), 'a shelf talker a smaller pick');
	foreach (array('Staff picks of the week', 'Books we cannot stop talking about', 'Book of the week', 'The Lighthouse Year', 'by Jane Cooper', '$18.00', 'Add to basket', 'Read the first page', 'The Salt Orchard', 'Night Trains of the North', 'A Small Book of Big Questions', 'Picked by Alex, stationery') as $text) {
		pg_assert_true(in_array($text, $picks['texts'], true), 'the picks say ' . $text);
	}

	$page = $got['blocks']['bookshop-excerpt'];
	pg_assert_same(array('h2', 'h3'), $page['headings'], 'the section title, then the chapter');
	pg_assert_same(1, count(array_keys($page['classes'], 'pg-bookshop-dropcap', true)), 'one dropped first letter');
	pg_assert_same(1, count(array_keys($page['classes'], 'pg-bookshop-facts', true)), 'the book\'s facts');
	pg_assert_true(in_array('bg-body-tertiary', $page['classes'], true), 'on the grey band');
	pg_assert_same(false, in_array('btn-outline-primary', $page['classes'], true) || in_array('btn-outline-secondary', $page['classes'], true), 'no outline button on the grey band');
	pg_assert_same(false, in_array('text-primary', $page['classes'], true), 'no small primary text on the grey band');
	foreach (array('Before you buy', 'Read the first page', 'Chapter One', 'Author', 'Jane Cooper', 'Format', 'Hardback', 'Pages', '312', 'Reserve a copy') as $text) {
		pg_assert_true(in_array($text, $page['texts'], true), 'the first page says ' . $text);
	}

	$club = $got['blocks']['bookshop-readalong'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3', 'h3'), $club['headings'], 'the club\'s title, then a h3 a week');
	pg_assert_same(4, count(array_keys($club['classes'], 'pg-bookshop-week', true)), 'four weekly readings');
	pg_assert_same(1, count(array_keys($club['classes'], 'pg-bookshop-weeks', true)), 'one line of weeks');
	pg_assert_same(1, count(array_keys($club['texts'], 'This week', true)), 'one week is this week');
	foreach (array('Read along with us', 'Next meeting', 'Join the book club', 'Week 1: chapters 1 to 6', 'Week 4: chapters 20 to the end', 'About 80 pages') as $text) {
		pg_assert_true(in_array($text, $club['texts'], true), 'the read along says ' . $text);
	}
}

// What a screen reader skips: a week's number repeats its heading.
// Attributes read from the file, as the run flattens only classes and
// texts.
function test_designer_blocks_bookshop_numbers_hidden_from_readers()
{
	$js = pg_test_designer_family_file('bookshop');
	pg_assert_same(1, substr_count($js, "[{ name: 'aria-hidden', value: 'true' }]"), 'the week numbers are hidden');
	pg_assert_same(0, preg_match('/data-bs-theme/', $js), 'no block forces a colour mode');
	pg_assert_same(0, preg_match('/style\\s*:/', $js), 'no inline style');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_bookshop_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('bookshop'));
	pg_assert_same(array('pg-bookshop-price', 'pg-bookshop-cover', 'pg-bookshop-talker', 'pg-bookshop-quote', 'pg-bookshop-page', 'pg-bookshop-facts', 'pg-bookshop-weeks', 'pg-bookshop-week'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-bookshop-cover', 'pg-bookshop-quote', 'pg-bookshop-talker', 'pg-bookshop-price'), $part['needs']['bookshop-picks'], 'the picks need covers, notes and prices');
	pg_assert_same(array('pg-bookshop-cover', 'pg-bookshop-page', 'pg-bookshop-facts', 'pg-bookshop-price'), $part['needs']['bookshop-excerpt'], 'the first page needs its cover, page and facts');
	pg_assert_same(array('pg-bookshop-cover', 'pg-bookshop-weeks', 'pg-bookshop-week'), $part['needs']['bookshop-readalong'], 'the read along needs its cover and weeks');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-bookshop-page']), 'the block stylesheet holds the family\'s rules');
	foreach (array('pg-bookshop-cover', 'pg-bookshop-talker', 'pg-bookshop-page', 'pg-bookshop-facts', 'pg-bookshop-weeks', 'pg-bookshop-week') as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule follows the theme: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgba?\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
	$css = pg_designer_block_css(array('bookshop-readalong'));
	pg_assert_true(strpos($css, '.pg-bookshop-weeks') !== false && strpos($css, '.pg-bookshop-talker') === false, 'a template gets only the rules its blocks need');
}
