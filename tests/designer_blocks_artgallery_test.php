<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Art Gallery block family (assets/js/style_designer_blocks_
 * artgallery.js), run under Node by helpers/designer_family_run.php
 * (skipped on a machine without Node): its own palette group under a
 * prefix the core does not own, a section per block with one top heading
 * and no skipped level, no fixed colour or template class, every {var}
 * slot filled, no year or month, every interaction kept by the
 * normalizer; the hang's five framed works with their wall labels and a
 * state each, an enquiry link on every work not sold; the roster's five
 * artists as linked names with a decorative picture each; the invitation's
 * card with the evening's three facts; its rules reaching the block
 * stylesheet with no colour or motion of their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/designer_family_run.php');

function test_designer_blocks_artgallery_family_registers()
{
	$got = pg_test_designer_family_run('artgallery');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('artgallery-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Art Gallery', $got['group'], 'its own palette group');
	pg_assert_same(array('artgallery-wall', 'artgallery-roster', 'artgallery-invitation'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

// The core's Creative group matches gallery- (gallery-polaroid), so a
// family of its own needs another prefix to reach its own group.
function test_designer_blocks_artgallery_prefix_is_not_a_core_one()
{
	$core = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($core, "match: ['bento-', 'marquee-', 'showcase-', 'quote-', 'gallery-', 'scroller-']") !== false, 'Creative owns gallery-');
	pg_assert_same(0, preg_match("/'artgallery-/", $core), 'the core names no artgallery- type');
}

function test_designer_blocks_artgallery_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('artgallery');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-muted', 'text-black', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'border-white', 'border-dark');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_diff($b['headings'], array('h2', 'h3'))), $ctype . ' skips no level');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(pgl|gl|pinegrap)-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^opacity-/', $b['classes'])), $ctype . ' fades no text with opacity');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s interactions survive the normalizer');
		pg_assert_same(array(), $b['attrs'], $ctype . ' follows the colour mode');
	}

	$wall = $got['blocks']['artgallery-wall'];
	pg_assert_same(5, count(array_keys($wall['classes'], 'pg-ag-work', true)), 'five works on the wall');
	pg_assert_same(5, count(array_keys($wall['classes'], 'pg-ag-canvas', true)), 'each in its frame');
	pg_assert_same(5, count(array_keys($wall['classes'], 'pg-ag-label', true)), 'each with its wall label');
	pg_assert_same(5, count(array_keys($wall['classes'], 'pg-ag-dot', true)), 'each with its state dot');
	pg_assert_same(1, count(array_keys($wall['classes'], 'pg-ag-large', true)), 'one large work');
	pg_assert_same(1, count(array_keys($wall['classes'], 'pg-ag-small', true)), 'one small work');
	pg_assert_same(3, count(array_keys($wall['texts'], 'Available', true)), 'three available works');
	pg_assert_same(1, count(array_keys($wall['texts'], 'Reserved', true)), 'one reserved');
	pg_assert_same(1, count(array_keys($wall['texts'], 'Sold', true)), 'one sold');
	pg_assert_same(4, count(array_keys($wall['texts'], 'Enquire', true)), 'every work not sold can be asked about');
	foreach (array('text-success', 'text-warning', 'text-danger') as $class) {
		pg_assert_true(in_array($class, $wall['classes'], true), 'a state dot takes the theme colour ' . $class);
	}
	foreach (array('Lena Varga', 'The Last Table', 'Oil on linen, 120 × 150 cm', 'Browse the Works') as $text) {
		pg_assert_true(in_array($text, $wall['texts'], true), 'the hang says ' . $text);
	}
	pg_assert_same(2, count($wall['fx']), 'the header and the works move');

	$roster = $got['blocks']['artgallery-roster'];
	pg_assert_same(5, count(array_keys($roster['headings'], 'h3', true)), 'five artists, a name each');
	pg_assert_same(5, count(array_keys($roster['classes'], 'stretched-link', true)), 'each name links the whole line');
	pg_assert_same(5, count(array_keys($roster['classes'], 'pg-ag-peek', true)), 'each with a work beside the name');
	foreach (array('Lena Varga', 'Sculpture', 'Lives and works in Ankara', 'All artists') as $text) {
		pg_assert_true(in_array($text, $roster['texts'], true), 'the roster says ' . $text);
	}
	pg_assert_same(2, count($roster['fx']), 'the header and the names move');

	$card = $got['blocks']['artgallery-invitation'];
	pg_assert_same(1, count(array_keys($card['classes'], 'pg-ag-card', true)), 'one invitation card');
	foreach (array('Private View', 'Night Lines', 'Opening night', 'Thursday, 6 to 9 pm', 'On view', 'Where', 'Request a Private Viewing', 'Read the Press Release') as $text) {
		pg_assert_true(in_array($text, $card['texts'], true), 'the invitation says ' . $text);
	}
	pg_assert_true(in_array('bg-body-tertiary', $card['classes'], true), 'the card lies on a tinted band');
	pg_assert_same(1, count($card['fx']), 'the card moves, once');
}

// What the run does not flatten, read from the file: the dots and the
// rule are decoration hidden from screen readers (the words say it), the
// roster's pictures have no text of their own, the hang scrolls in a named
// region, each enquiry link names its work, and nothing plays by itself.
function test_designer_blocks_artgallery_markup_from_the_file()
{
	$js = pg_test_designer_family_file('artgallery');
	pg_assert_true(strpos($js, "var hidden = [{ name: 'aria-hidden', value: 'true' }];") !== false, 'one hidden attribute for the decoration');
	pg_assert_true(strpos($js, "kit.tag('span', 'pg-ag-dot ' + dots[state], _sdT('Dot'), [], hidden)") !== false, 'the state dot is hidden from screen readers');
	pg_assert_true(strpos($js, "sized(kit.img(seed, w, h, alt, 'w-100'), w, h)") !== false, 'a hung picture keeps its frame\'s height while it loads');
	pg_assert_true(strpos($js, "kit.img(seed, 240, 240, '', 'pg-ag-peek')") !== false, 'the roster\'s picture is decoration');
	pg_assert_true(strpos($js, "kit.region(_sdT('Works on the walls'))") !== false, 'the hang is a named region that scrolls sideways');
	pg_assert_true(strpos($js, "{ name: 'aria-label', value: _sdT('Enquire about {var}', title) }") !== false, 'each enquiry link names its work');
	pg_assert_true(strpos($js, "kit.tag('dl', 'row row-cols-1 row-cols-md-3 g-3 mb-4'") !== false, 'the evening is a description list');
	pg_assert_same(0, preg_match('/autoplay|<script|setInterval|data-bs-ride/i', $js), 'nothing plays by itself');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them; they take every colour
// from the palette and leave all motion to the interactions.
function test_designer_blocks_artgallery_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('artgallery'));
	pg_assert_same(array('pg-ag-wall', 'pg-ag-label', 'pg-ag-dot', 'pg-ag-roster', 'pg-ag-card'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-ag-wall', 'pg-ag-label', 'pg-ag-dot'), $part['needs']['artgallery-wall'], 'the hang\'s rules');
	pg_assert_same(array('pg-ag-roster'), $part['needs']['artgallery-roster'], 'the roster\'s rule');
	pg_assert_same(array('pg-ag-card'), $part['needs']['artgallery-invitation'], 'the invitation\'s rule');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-ag-wall'], $source['rules']['pg-ag-card']), 'the block stylesheet holds the family\'s rules');
	foreach ($part['rules'] as $key => $css) {
		pg_assert_same(0, preg_match('/#[0-9a-f]{3,8}\\b|\\brgba?\\(|\\bhsla?\\(|!important/i', $css), $key . ' has no colour of its own and no !important');
		pg_assert_same(0, preg_match('/transition|animation|@keyframes/i', $css), $key . ' leaves motion to the interactions');
		pg_assert_same(0, preg_match('/[>+~]\\s*\\.|:first-child|:last-child|:nth-/', $css), $key . ' uses descendant selectors only, which hold inside the canvas\'s wrappers');
	}
	pg_assert_true(strpos($part['rules']['pg-ag-wall'], 'max-width: 78vw') !== false, 'no work is wider than most of a phone screen');
	pg_assert_true(strpos($part['rules']['pg-ag-roster'], 'visibility: hidden') !== false, 'the roster keeps the picture\'s place, so the line does not move');
}
