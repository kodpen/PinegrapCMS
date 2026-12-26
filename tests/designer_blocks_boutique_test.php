<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Boutique block family
 * (assets/js/style_designer_blocks_boutique.js), run under Node by
 * helpers/designer_family_run.php (skipped on a machine without Node): its
 * own palette group, a section per block with one h2, no fixed colour,
 * rounded-pill or template class, every {var} slot filled, no year or
 * month, every entrance kept by the interaction normalizer; the edit's
 * picture stack and numbered index, three wraps beside the parcel's
 * contents, six rings matching their sizes and measurements; its rules
 * reaching the block stylesheet.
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

function test_designer_blocks_boutique_family_registers()
{
	$got = pg_test_designer_family_run('boutique');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('boutique-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Boutique', $got['group'], 'its own palette group');
	pg_assert_same(array('boutique-edit', 'boutique-wrap', 'boutique-sizes'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_boutique_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('boutique');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning', 'text-success', 'bg-success', 'text-bg-success', 'text-danger', 'bg-danger');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(pbq|bq)-[a-z]/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$edit = $got['blocks']['boutique-edit'];
	pg_assert_same(array('h1', 'h2', 'h3', 'h3', 'h3', 'h3'), $edit['headings'], 'the edit\'s h1, the index\'s h2, a h3 a piece');
	foreach (array('pg-boutique-stack', 'pg-boutique-tall', 'pg-boutique-small', 'pg-boutique-index', 'btn-primary') as $class) {
		pg_assert_true(in_array($class, $edit['classes'], true), 'the edit carries ' . $class);
	}
	pg_assert_same(4, count(array_keys($edit['classes'], 'pg-boutique-no', true)), 'a number a piece');
	foreach (array('The autumn edit', 'Small pieces, chosen to be kept for years', 'Shop the edit', 'In this edit', '01', '04', 'Moonstone Pendant', 'Made by Ana Ruiz, Lisbon', '$84.00', 'Hand-poured Candle') as $text) {
		pg_assert_true(in_array($text, $edit['texts'], true), 'the edit says ' . $text);
	}

	$wrap = $got['blocks']['boutique-wrap'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $wrap['headings'], 'the section title, then a h3 a wrap');
	pg_assert_true(in_array('bg-body-tertiary', $wrap['classes'], true), 'on the grey band');
	pg_assert_same(1, count(array_keys($wrap['classes'], 'text-bg-primary', true)), 'one wrap marked as the most chosen');
	pg_assert_same(false, in_array('text-primary', $wrap['classes'], true), 'no primary text on the grey band');
	pg_assert_same(3, count(array_keys($wrap['classes'], 'pg-boutique-wrap-pic', true)), 'a picture a wrap, beside its words on a phone');
	foreach (array('Every piece, wrapped by hand', 'Paper and twine', 'Free', 'Gift box and ribbon', '$5.00', 'Linen pouch', '$8.00', 'Most chosen', 'A gift receipt without the prices', 'Send as a gift') as $text) {
		pg_assert_true(in_array($text, $wrap['texts'], true), 'the wrapping says ' . $text);
	}

	$sizes = $got['blocks']['boutique-sizes'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3', 'h3', 'h3', 'h3'), $sizes['headings'], 'the guide\'s title, then a h3 a size');
	pg_assert_same(6, count(array_keys($sizes['classes'], 'pg-boutique-ring', true)), 'six rings');
	foreach (array('5' => '49', '6' => '52', '7' => '54', '8' => '57', '9' => '60', '10' => '62') as $us => $eu) {
		pg_assert_true(in_array('pg-boutique-ring-' . $us, $sizes['classes'], true), 'ring ' . $us . ' has its width');
		pg_assert_true(in_array('Size ' . $us, $sizes['texts'], true), 'size ' . $us . ' is named');
		pg_assert_true(in_array('EU ' . $eu, $sizes['texts'], true), 'size ' . $us . ' has its EU size');
	}
	foreach (array('Find your ring size', '15.7 mm', '49.3 mm', '19.8 mm', '62.2 mm', 'No ring to hand?', 'Ask for a free ring sizer') as $text) {
		pg_assert_true(in_array($text, $sizes['texts'], true), 'the guide says ' . $text);
	}

	// A phone draws a CSS millimetre at about two thirds of a real one, so
	// the reader checks the scale against a bank card before trusting a ring.
	pg_assert_true(in_array('pg-boutique-ring-check', $sizes['classes'], true), 'a line to check the scale with');
	pg_assert_contains('.pg-boutique-ring-check { display: block; width: 54mm;', pg_test_designer_family_file('boutique'), 'as long as the short side of a bank card');
	pg_assert_contains('bank card', implode(' ', $sizes['texts']), 'and what to lay on it');
	pg_assert_false(strpos(implode(' ', $sizes['texts']), 'true size on most screens') !== false, 'no promise a phone breaks');
}

// The rings are drawn at their inside diameter, and each circumference is
// that diameter times pi, so a strip of paper finds the same size as a ring.
function test_designer_blocks_boutique_rings_add_up()
{
	$js = pg_test_designer_family_file('boutique');
	pg_assert_same(6, preg_match_all("/ring\\('(\\d+)', '(\\d+)', _sdT\\('([\\d.]+) mm'\\), _sdT\\('([\\d.]+) mm'\\)\\)/", $js, $m, PREG_SET_ORDER), 'six sizes');
	foreach ($m as $row) {
		pg_assert_true(abs((float) $row[3] * M_PI - (float) $row[4]) < 0.06, 'size ' . $row[1] . ': circumference is diameter times pi');
		pg_assert_same((int) round((float) $row[4]), (int) $row[2], 'size ' . $row[1] . ': the EU size is the circumference');
		pg_assert_true(preg_match('/\\.pg-boutique-ring-' . $row[1] . ' \\{ width: ' . preg_quote(rtrim(rtrim($row[3], '0'), '.'), '/') . 'mm; \\}/', $js) === 1, 'ring ' . $row[1] . ' is drawn ' . $row[3] . ' mm across');
	}
	pg_assert_same(2, substr_count($js, "[{ name: 'aria-hidden', value: 'true' }]"), 'the ring drawings and the check line are hidden from readers');
	pg_assert_same(0, preg_match('/data-bs-theme/', $js), 'no block forces a colour mode');
	pg_assert_same(0, preg_match('/(?<![-\\w])style\\s*:/', $js), 'no inline style (list-style in a rule is not one)');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_boutique_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('boutique'));
	pg_assert_same(array('pg-boutique-price', 'pg-boutique-stack', 'pg-boutique-wrap-pic', 'pg-boutique-index', 'pg-boutique-ring'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-boutique-stack', 'pg-boutique-index', 'pg-boutique-price'), $part['needs']['boutique-edit'], 'the edit needs its pictures, index and prices');
	pg_assert_same(array('pg-boutique-wrap-pic', 'pg-boutique-price'), $part['needs']['boutique-wrap'], 'the wrapping needs its pictures and prices');
	pg_assert_same(array('pg-boutique-ring', 'pg-boutique-price'), $part['needs']['boutique-sizes'], 'the guide needs its rings');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-boutique-ring']), 'the block stylesheet holds the family\'s rules');
	foreach (array('pg-boutique-stack', 'pg-boutique-index', 'pg-boutique-ring') as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule follows the theme: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgba?\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
	$css = pg_designer_block_css(array('boutique-sizes'));
	pg_assert_true(strpos($css, '.pg-boutique-ring') !== false && strpos($css, '.pg-boutique-stack') === false, 'a template gets only the rules its blocks need');
}
