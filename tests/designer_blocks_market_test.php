<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Marketplace block family
 * (assets/js/style_designer_blocks_market.js), run under Node by
 * helpers/designer_family_run.php (skipped on a machine without Node): its
 * own palette group, a section per block with one h2 and no skipped
 * heading level, no fixed colour, rounded-pill or template class, every
 * {var} slot filled, no year or month, every entrance kept by the
 * interaction normalizer; the hero's pieces tagged with their makers, the
 * maker spotlight with its rating read out in words and three pieces, the
 * one cart's basket grouped by maker with one total; its rules reaching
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

function test_designer_blocks_market_family_registers()
{
	$got = pg_test_designer_family_run('market');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('market-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Marketplace', $got['group'], 'its own palette group');
	pg_assert_same(array('market-hero', 'market-maker', 'market-basket'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_market_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('market');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning', 'text-success', 'bg-success', 'text-bg-success', 'text-danger', 'bg-danger');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(pmk|mk)-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$hero = $got['blocks']['market-hero'];
	pg_assert_same(array('h1', 'h2'), $hero['headings'], 'the hero\'s h1, then the one cart note\'s h2');
	foreach (array('pg-market-collage', 'pg-market-tag', 'btn-primary', 'btn-secondary') as $class) {
		pg_assert_true(in_array($class, $hero['classes'], true), 'the hero carries ' . $class);
	}
	pg_assert_same(3, count(array_keys($hero['classes'], 'pg-market-tag', true)), 'a maker named on each piece');
	pg_assert_same(6, count(array_keys($hero['classes'], 'btn-secondary', true)), 'a link a category, and the second button');
	foreach (array('Things made by people you can name', 'Tide and Clay Studio', 'Lisbon', 'Inkwell Press', 'Pantry', 'One cart for every shop') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'the hero says ' . $text);
	}

	$maker = $got['blocks']['market-maker'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $maker['headings'], 'the maker\'s shop, then a h3 a piece');
	foreach (array('pg-market-avatar', 'pg-market-pieces', 'pg-market-facts', 'pg-market-price', 'bg-body-tertiary', 'text-body-secondary') as $class) {
		pg_assert_true(in_array($class, $maker['classes'], true), 'the spotlight carries ' . $class);
	}
	pg_assert_same(3, count(array_keys($maker['classes'], 'pg-market-price', true)), 'a price a piece');
	foreach (array('Tide and Clay Studio', 'Inês Duarte · Lisbon', '4.9', '128 reviews', '2 days', 'Visit the shop', 'Read the reviews', '$34', 'Pair of Tide Cups') as $text) {
		pg_assert_true(in_array($text, $maker['texts'], true), 'the spotlight says ' . $text);
	}

	$cart = $got['blocks']['market-basket'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $cart['headings'], 'the section title, then a h3 a point');
	pg_assert_same(3, count(array_keys($cart['classes'], 'pg-market-group', true)), 'three makers in the basket');
	pg_assert_same(1, count(array_keys($cart['classes'], 'pg-market-sum', true)), 'one summary');
	pg_assert_true(in_array('text-bg-primary', $cart['classes'], true), 'the makers\' count is a primary badge with its own text colour');
	foreach (array('Many makers, one order', 'Little Silver Works', 'Olive Grove Pantry', '3 makers', 'Subtotal', 'One delivery', 'Total', '$129', 'Checkout') as $text) {
		pg_assert_true(in_array($text, $cart['texts'], true), 'the one cart says ' . $text);
	}
}

// The stars are one picture named in words: attributes read from the
// file, as the run flattens only classes and texts.
function test_designer_blocks_market_rating_named()
{
	$js = pg_test_designer_family_file('market');
	pg_assert_true(strpos($js, "{ name: 'role', value: 'img' }") !== false, 'the stars are one picture');
	pg_assert_same(1, preg_match_all("/_sdT\\('\\{var\\} out of 5 stars', score\\)/", $js), 'named by the score');
	pg_assert_same(0, preg_match("/data-bs-theme/", $js), 'no block forces a colour mode');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_market_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('market'));
	pg_assert_same(array('pg-market-price', 'pg-market-collage', 'pg-market-tag', 'pg-market-avatar', 'pg-market-pieces', 'pg-market-facts', 'pg-market-basket'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-market-collage', 'pg-market-tag'), $part['needs']['market-hero'], 'the hero needs its collage and tags');
	pg_assert_same(array('pg-market-avatar', 'pg-market-pieces', 'pg-market-facts', 'pg-market-price'), $part['needs']['market-maker'], 'the spotlight needs its portrait, pieces, facts and prices');
	pg_assert_same(array('pg-market-basket', 'pg-market-price'), $part['needs']['market-basket'], 'the one cart needs its basket and prices');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-market-basket']), 'the block stylesheet holds the family\'s rules');
	foreach (array('pg-market-collage', 'pg-market-tag', 'pg-market-avatar', 'pg-market-facts', 'pg-market-basket') as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule follows the theme: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgb\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
	$css = pg_designer_block_css(array('market-basket'));
	pg_assert_true(strpos($css, '.pg-market-basket') !== false && strpos($css, '.pg-market-collage') === false, 'a template gets only the rules its blocks need');
}

// Each price is a translation key of its own, so a Turkish basket adds up
// only when its keys are written to match.
function test_designer_blocks_market_turkish_prices_add_up()
{
	$got = pg_test_designer_family_run('market');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$words = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/_.json'), true);
	$lira = array();
	foreach (array('market-maker', 'market-basket') as $block) {
		$lira[$block] = array();
		foreach ($got['blocks'][$block]['texts'] as $text) {
			if (!preg_match('/^\$[0-9]+$/', $text)) {
				continue;
			}
			$shown = isset($words[$text]) ? $words[$text] : $text;
			pg_assert_same(1, preg_match('/^₺[0-9.]+$/u', $shown), $block . ' shows ' . $text . ' in lira: ' . $shown);
			$lira[$block][] = (int) preg_replace('/[^0-9]/', '', $shown);
		}
	}
	pg_assert_same(3, count($lira['market-maker']), 'three pieces in the spotlight');
	pg_assert_same(6, count($lira['market-basket']), 'three pieces and three sums in the basket');
	list($first, $second, $third, $subtotal, $delivery, $total) = array_pad($lira['market-basket'], 6, 0);
	pg_assert_same($first + $second + $third, $subtotal, 'the pieces make the subtotal');
	pg_assert_same($subtotal + $delivery, $total, 'the delivery makes the total');
	pg_assert_same($first, $lira['market-maker'][0], 'the bowl costs the same in both blocks');
}
