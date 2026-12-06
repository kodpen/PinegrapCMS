<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Online Store block family
 * (assets/js/style_designer_blocks_store.js), run under Node by
 * helpers/designer_family_run.php (skipped on a machine without Node): its
 * own palette group, a section per block with one h2, no fixed colour,
 * rounded-pill or template class, every {var} slot filled, no year or
 * month, every entrance kept by the interaction normalizer; the campaign
 * on the primary panel beside two offers, the look's pins matching its
 * numbered list and total, the set of three joined by plus signs with its
 * price together and apart; its rules reaching the block stylesheet.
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

function test_designer_blocks_store_family_registers()
{
	$got = pg_test_designer_family_run('store');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('store-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Online Store', $got['group'], 'its own palette group');
	pg_assert_same(array('store-campaign', 'store-look', 'store-bundle'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_store_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('store');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning', 'text-success', 'bg-success', 'text-bg-success', 'text-danger', 'bg-danger');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^ps-[a-z]/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$hero = $got['blocks']['store-campaign'];
	pg_assert_same(array('h1', 'h2', 'h3', 'h3'), $hero['headings'], 'the campaign\'s h1, the offers\' h2, a h3 an offer');
	foreach (array('text-bg-primary', 'text-bg-secondary', 'btn-secondary', 'btn-link', 'text-reset', 'bg-secondary-subtle', 'bg-body-tertiary') as $class) {
		pg_assert_true(in_array($class, $hero['classes'], true), 'the campaign carries ' . $class);
	}
	pg_assert_same(2, count(array_keys($hero['classes'], 'pg-store-offer-pic', true)), 'a picture an offer');
	pg_assert_same(false, in_array('btn-primary', $hero['classes'], true), 'no primary button on the primary panel');
	foreach (array('New season', 'Everything you love, delivered to your door', 'Shop Now', 'Free shipping', 'Easy returns', 'Secure payment', 'Up to 30% off fashion', 'Make your home yours') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'the campaign says ' . $text);
	}

	$look = $got['blocks']['store-look'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3', 'h3'), $look['headings'], 'the look\'s title, then a h3 a piece');
	pg_assert_same(4, count(array_keys($look['classes'], 'pg-store-pin', true)), 'four pins');
	pg_assert_same(4, count(array_keys($look['classes'], 'pg-store-num', true)), 'a number a piece in the list');
	foreach (array(1, 2, 3, 4) as $n) {
		pg_assert_true(in_array('pg-store-pin-' . $n, $look['classes'], true), 'pin ' . $n . ' has its place');
	}
	foreach (array('Shop the look', 'A corner for slow Sundays', 'Brass Reading Lamp', 'Ceramic Plant Pot', '$59.00', 'The whole look', '$138.00', 'Add the whole look') as $text) {
		pg_assert_true(in_array($text, $look['texts'], true), 'the look says ' . $text);
	}

	$set = $got['blocks']['store-bundle'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $set['headings'], 'the section title, then a h3 a product');
	pg_assert_same(2, count(array_keys($set['classes'], 'pg-store-plus', true)), 'two plus signs between three products');
	pg_assert_same(1, count(array_keys($set['classes'], 'pg-store-bundle', true)), 'one set');
	pg_assert_true(in_array('text-decoration-line-through', $set['classes'], true), 'the price apart is struck through');
	pg_assert_true(in_array('bg-body-tertiary', $set['classes'], true), 'on the grey band');
	foreach (array('Complete the set', 'Wireless Headphones', 'Travel Case', 'Bluetooth Speaker', 'Bought apart', '$167.00', 'Together', '$149.00', 'You save $18.00', 'Add all three to cart') as $text) {
		pg_assert_true(in_array($text, $set['texts'], true), 'the set says ' . $text);
	}
}

// What a screen reader skips: the pins and plus signs repeat what the list
// says. Attributes read from the file, as the run flattens only classes
// and texts.
function test_designer_blocks_store_pins_hidden_from_readers()
{
	$js = pg_test_designer_family_file('store');
	pg_assert_same(2, substr_count($js, "[{ name: 'aria-hidden', value: 'true' }]"), 'the pins and the plus signs are hidden');
	pg_assert_same(0, preg_match('/data-bs-theme/', $js), 'no block forces a colour mode');
	pg_assert_same(0, preg_match('/style\\s*:/', $js), 'no inline style');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_store_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('store'));
	pg_assert_same(array('pg-store-price', 'pg-store-offer-pic', 'pg-store-look', 'pg-store-pin', 'pg-store-num', 'pg-store-thumb', 'pg-store-bundle', 'pg-store-sum'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-store-offer-pic'), $part['needs']['store-campaign'], 'the campaign needs its offers\' pictures');
	pg_assert_same(array('pg-store-look', 'pg-store-pin', 'pg-store-num', 'pg-store-thumb', 'pg-store-price', 'pg-store-sum'), $part['needs']['store-look'], 'the look needs its photo, pins, list and total');
	pg_assert_same(array('pg-store-bundle', 'pg-store-price', 'pg-store-sum'), $part['needs']['store-bundle'], 'the set needs its line and prices');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-store-bundle']), 'the block stylesheet holds the family\'s rules');
	foreach (array('pg-store-offer-pic', 'pg-store-look', 'pg-store-pin', 'pg-store-thumb', 'pg-store-bundle', 'pg-store-sum') as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule follows the theme: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgba?\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
	$css = pg_designer_block_css(array('store-bundle'));
	pg_assert_true(strpos($css, '.pg-store-bundle') !== false && strpos($css, '.pg-store-pin') === false, 'a template gets only the rules its blocks need');
}
