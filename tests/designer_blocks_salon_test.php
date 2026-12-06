<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Salon block family (assets/js/style_designer_blocks_
 * salon.js), run under Node by helpers/designer_family_run.php (skipped on
 * a machine without Node): its own palette group, a section per block with
 * one top heading and no skipped level, no fixed colour or template class,
 * every {var} slot filled, no year or month, every interaction kept by the
 * normalizer; the hero's stylists in today; the timeline's stages as wide
 * as their minutes; the aftercare table's head cells and a row head per
 * treatment; its rules reaching the block stylesheet with no colour or
 * motion of their own.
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

function test_designer_blocks_salon_family_registers()
{
	$got = pg_test_designer_family_run('salon');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('salon-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Salon', $got['group'], 'its own palette group');
	pg_assert_same(array('salon-hero', 'salon-ritual', 'salon-aftercare'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_salon_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('salon');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark');
	$levels = array('h1', 'h2', 'h3', 'h4', 'h5', 'h6');
	foreach ($got['blocks'] as $ctype => $b) {
		$top = $ctype === 'salon-hero' ? 'h1' : 'h2';
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], $top, true)), $ctype . ' has one ' . $top);
		$used = array_values(array_unique(array_map(function ($h) use ($levels) { return array_search($h, $levels, true); }, $b['headings'])));
		sort($used);
		pg_assert_same(range($used[0], $used[0] + count($used) - 1), $used, $ctype . ' skips no level');
		pg_assert_same(array_search($top, $levels, true), $used[0], $ctype . '\'s top heading comes first in rank');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(psl|sl|pinegrap)-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^(opacity-|text-danger|bg-danger|btn-danger|text-warning)/', $b['classes'])), $ctype . ' uses no status colour and fades no text');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s interactions survive the normalizer');
		pg_assert_same(array(), $b['attrs'], $ctype . ' sets no colour mode of its own');
	}

	$hero = $got['blocks']['salon-hero'];
	pg_assert_same(array('h1', 'h2', 'h3', 'h3', 'h3'), $hero['headings'], 'the page title, who is in today and a heading per stylist');
	pg_assert_same(3, count(array_keys($hero['classes'], 'pg-salon-avatar', true)), 'a portrait per stylist');
	foreach (array('Selin', 'Deniz', 'Leyla', 'Free at 14:30', 'In the studio today') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'the hero says ' . $text);
	}
	pg_assert_true(in_array('pg-salon-tall', $hero['classes'], true) && in_array('ratio', $hero['classes'], true), 'the picture stands in a tall ratio box');
	pg_assert_same(1, count(array_keys($hero['classes'], 'pg-salon-float', true)), 'one floating card');
	pg_assert_same(2, count($hero['fx']), 'the words and the stylists move');

	$ritual = $got['blocks']['salon-ritual'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3', 'h3', 'h3'), $ritual['headings'], 'the title and a heading per stage');
	pg_assert_same(5, count(array_keys($ritual['classes'], 'pg-salon-seg', true)), 'a time bar per stage');
	pg_assert_same(1, count(array_keys($ritual['classes'], 'text-bg-primary', true)), 'only the longest stage wears the primary');
	foreach (array('Consultation', 'Colour', 'Cut & finish', 'About 2 hours', 'From $180') as $text) {
		pg_assert_true(in_array($text, $ritual['texts'], true), 'the timeline says ' . $text);
	}
	pg_assert_same(2, count($ritual['fx']), 'the header and the stages move');

	$after = $got['blocks']['salon-aftercare'];
	pg_assert_same(array('h2', 'h3'), $after['headings'], 'the title and the rebooking card');
	pg_assert_same(array('th:col', 'th:col', 'th:col', 'th:col'), array_slice($after['cells'], 0, 4), 'a head per column');
	pg_assert_same(5, count(array_keys($after['cells'], 'th:row', true)), 'a row head per treatment');
	pg_assert_same(15, count(array_keys($after['cells'], 'td:', true)), 'how long, when and the care at home for each');
	pg_assert_true(in_array('table-responsive', $after['classes'], true) && in_array('position-relative', $after['classes'], true), 'the table scrolls sideways inside a positioned box');
	pg_assert_true(in_array('bg-primary-subtle', $after['classes'], true) && in_array('text-primary-emphasis', $after['classes'], true), 'the rebooking card wears the palette\'s soft tint with its text pair');
	pg_assert_same(2, count($after['fx']), 'the header and the rows move');
}

// What the run does not flatten, read from the file: the stages' columns
// add up to twelve, ten minutes each; the table has a caption and its wrap
// is a named region; nothing plays by itself.
function test_designer_blocks_salon_markup_from_the_file()
{
	$js = pg_test_designer_family_file('salon');
	pg_assert_same(5, preg_match_all('/_srStage\\((\\d+), _sdT\\(\'(\\d+) min\'\\)/', $js, $m), 'five stages');
	pg_assert_same(12, array_sum($m[1]), 'the stages fill the row\'s twelve columns');
	foreach ($m[1] as $i => $cols) {
		pg_assert_same((int) $m[2][$i], (int) $cols * 10, 'a stage\'s width is its minutes, ten to a column');
	}
	pg_assert_same(1, substr_count($js, "kit.tag('caption', 'visually-hidden'"), 'the table has a caption');
	pg_assert_true(strpos($js, "kit.region(_sdT('How long each treatment lasts'))") !== false, 'the table\'s scrolling wrap is a named region a keyboard reaches');
	pg_assert_same(0, preg_match('/autoplay|<script|setInterval|data-bs-ride/i', $js), 'nothing plays by itself');
}

function test_designer_blocks_salon_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('salon'));
	pg_assert_same(array('pg-salon-tall', 'pg-salon-float', 'pg-salon-avatar', 'pg-salon-seg', 'pg-salon-figure'),
		array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-salon-tall', 'pg-salon-float', 'pg-salon-avatar', 'pg-salon-figure'), $part['needs']['salon-hero'], 'the hero\'s rules');
	pg_assert_same(array('pg-salon-seg', 'pg-salon-figure'), $part['needs']['salon-ritual'], 'the timeline\'s rules');
	pg_assert_same(array('pg-salon-figure'), $part['needs']['salon-aftercare'], 'the aftercare table\'s rules');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-salon-tall'], $source['rules']['pg-salon-seg']), 'the block stylesheet holds the family\'s rules');
	foreach ($part['rules'] as $key => $css) {
		pg_assert_same(0, preg_match('/#[0-9a-f]{3,8}\\b|\\brgba?\\(|\\bhsla?\\(|!important/i', $css), $key . ' has no colour of its own and no !important');
		pg_assert_same(0, preg_match('/transition|animation|@keyframes/i', $css), $key . ' leaves motion to the interactions');
		pg_assert_same(0, preg_match('/[>+~]\\s*\\.|:first-child|:last-child|:nth-/', $css), $key . ' uses descendant selectors only, which hold inside the canvas\'s wrappers');
	}
	pg_assert_true(strpos($part['rules']['pg-salon-float'], '@media (min-width: 992px)') !== false, 'the stylists float only on a wide screen');
}
