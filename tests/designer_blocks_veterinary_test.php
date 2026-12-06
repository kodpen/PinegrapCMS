<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Veterinary block family (assets/js/style_designer_blocks_
 * veterinary.js), run under Node by helpers/designer_family_run.php
 * (skipped on a machine without Node): its own palette group, a section
 * per block with one top heading and no skipped level, no fixed colour or
 * template class, every {var} slot filled, no year or month, every
 * interaction kept by the normalizer; the hero's tile per pet and the next
 * free time; the passport's facts and vaccinations; the age chart's table,
 * a row head per age and a life stage for each; its rules reaching the
 * block stylesheet with no colour or motion of their own.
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

function test_designer_blocks_veterinary_family_registers()
{
	$got = pg_test_designer_family_run('veterinary');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('veterinary-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Veterinary', $got['group'], 'its own palette group');
	pg_assert_same(array('veterinary-hero', 'veterinary-passport', 'veterinary-ages'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_veterinary_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('veterinary');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark');
	$levels = array('h1', 'h2', 'h3', 'h4', 'h5', 'h6');
	foreach ($got['blocks'] as $ctype => $b) {
		$top = $ctype === 'veterinary-hero' ? 'h1' : 'h2';
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], $top, true)), $ctype . ' has one ' . $top);
		$used = array_values(array_unique(array_map(function ($h) use ($levels) { return array_search($h, $levels, true); }, $b['headings'])));
		sort($used);
		pg_assert_same(range($used[0], $used[0] + count($used) - 1), $used, $ctype . ' skips no level');
		pg_assert_same(array_search($top, $levels, true), $used[0], $ctype . '\'s top heading comes first in rank');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(pvt|vt|pinegrap)-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^(opacity-|text-danger|bg-danger|btn-danger|text-warning)/', $b['classes'])), $ctype . ' uses no status colour and fades no text');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s interactions survive the normalizer');
		pg_assert_same(array(), $b['attrs'], $ctype . ' sets no colour mode of its own');
	}

	$hero = $got['blocks']['veterinary-hero'];
	pg_assert_same(array('h1', 'h2', 'h3', 'h3', 'h3', 'h3'), $hero['headings'], 'the page title, the question and a heading per pet');
	pg_assert_same(4, count(array_keys($hero['classes'], 'pg-veterinary-pet', true)), 'a tile per kind of pet');
	pg_assert_same(4, count(array_keys($hero['classes'], 'stretched-link', true)), 'each opened by its name');
	foreach (array('Dogs', 'Cats', 'Rabbits', 'Birds', 'Call the emergency line', 'Next free time') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'the hero says ' . $text);
	}
	pg_assert_same(1, count(array_keys($hero['classes'], 'pg-veterinary-float', true)), 'one floating free time');
	pg_assert_same(3, count($hero['fx']), 'words, pets and the free time move');

	$passport = $got['blocks']['veterinary-passport'];
	pg_assert_same(array('h2', 'h3', 'h4'), $passport['headings'], 'the title, the pet and its vaccinations');
	pg_assert_true(in_array('text-bg-primary', $passport['classes'], true), 'the passport\'s head wears the palette\'s primary');
	pg_assert_same(1, count(array_keys($passport['classes'], 'pg-veterinary-facts', true)), 'one list of facts');
	foreach (array('Age', 'Weight', 'Ideal: 27–31 kg', 'Microchip', 'Vet', 'Up to date') as $text) {
		pg_assert_true(in_array($text, $passport['texts'], true), 'the passport says ' . $text);
	}
	pg_assert_same(array('th:col', 'th:col', 'th:col'), array_slice($passport['cells'], 0, 3), 'a head per column');
	pg_assert_same(3, count(array_keys($passport['cells'], 'th:row', true)), 'a row head per vaccine');
	pg_assert_same(array('icon+heading'), $passport['badges'], 'the state is an icon and a word, never colour alone');
	pg_assert_same(3, count($passport['fx']), 'words, card and vaccinations move');

	$ages = $got['blocks']['veterinary-ages'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $ages['headings'], 'the title and a heading per life stage');
	pg_assert_same(5, count(array_keys($ages['cells'], 'th:col', true)), 'a head per column');
	pg_assert_same(6, count(array_keys($ages['cells'], 'th:row', true)), 'a row head per age');
	pg_assert_same(24, count(array_keys($ages['cells'], 'td:', true)), 'three ages in human years and a life stage for each');
	pg_assert_same(array_fill(0, 6, 'icon+heading'), $ages['badges'], 'each life stage is an icon and a word');
	pg_assert_true(in_array('table-responsive', $ages['classes'], true) && in_array('position-relative', $ages['classes'], true), 'the table scrolls sideways inside a positioned box');
	pg_assert_same(2, count($ages['fx']), 'header and rows move');
}

// What the run does not flatten, read from the file: the tables have a
// caption, the age chart's wrap is a named region, the emergency line is a
// phone link, and nothing plays by itself.
function test_designer_blocks_veterinary_markup_from_the_file()
{
	$js = pg_test_designer_family_file('veterinary');
	pg_assert_same(2, substr_count($js, "kit.tag('caption', 'visually-hidden'"), 'both tables have a caption');
	pg_assert_true(strpos($js, "kit.region(_sdT('A pet\\'s age in human years'))") !== false, 'the age chart\'s scrolling wrap is a named region a keyboard reaches');
	pg_assert_true(strpos($js, "'tel:+905550000011'") !== false, 'the emergency line calls');
	pg_assert_same(0, preg_match('/autoplay|<script|setInterval|data-bs-ride/i', $js), 'nothing plays by itself');
}

function test_designer_blocks_veterinary_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('veterinary'));
	pg_assert_same(array('pg-veterinary-pet', 'pg-veterinary-round', 'pg-veterinary-float', 'pg-veterinary-avatar', 'pg-veterinary-facts', 'pg-veterinary-figure'),
		array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-veterinary-pet', 'pg-veterinary-round', 'pg-veterinary-float'), $part['needs']['veterinary-hero'], 'the hero\'s rules');
	pg_assert_same(array('pg-veterinary-avatar', 'pg-veterinary-facts', 'pg-veterinary-figure'), $part['needs']['veterinary-passport'], 'the passport\'s rules');
	pg_assert_same(array('pg-veterinary-round', 'pg-veterinary-figure'), $part['needs']['veterinary-ages'], 'the age chart\'s rules');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-veterinary-pet'], $source['rules']['pg-veterinary-facts']), 'the block stylesheet holds the family\'s rules');
	foreach ($part['rules'] as $key => $css) {
		pg_assert_same(0, preg_match('/#[0-9a-f]{3,8}\\b|\\brgba?\\(|\\bhsla?\\(|!important/i', $css), $key . ' has no colour of its own and no !important');
		pg_assert_same(0, preg_match('/transition|animation|@keyframes/i', $css), $key . ' leaves motion to the interactions');
		pg_assert_same(0, preg_match('/[>+~]\\s*\\.|:first-child|:last-child|:nth-/', $css), $key . ' uses descendant selectors only, which hold inside the canvas\'s wrappers');
	}
	pg_assert_true(strpos($part['rules']['pg-veterinary-pet'], '.pg-veterinary-pet:hover, .pg-veterinary-pet:focus-within') !== false, 'hover and keyboard focus mark a pet alike');
	pg_assert_true(strpos($part['rules']['pg-veterinary-float'], '@media (min-width: 992px)') !== false, 'the free time floats only on a wide screen');
}
