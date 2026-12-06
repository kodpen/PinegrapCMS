<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Theatre block family (assets/js/style_designer_blocks_
 * theatre.js), run under Node by helpers/designer_family_run.php (skipped
 * on a machine without Node): its own palette group, a section per block
 * with one top heading and no skipped level, no fixed colour or template
 * class, every {var} slot filled, no year or month, every interaction kept
 * by the normalizer; the curtain up's stage and running order, the season
 * playbill's productions, the seat plan's bands and rows, the cast and
 * creatives' credits; its rules reaching the block stylesheet.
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

function test_designer_blocks_theatre_family_registers()
{
	$got = pg_test_designer_family_run('theatre');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('theatre-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Theatre', $got['group'], 'its own palette group');
	pg_assert_same(array('theatre-curtain', 'theatre-season', 'theatre-seats', 'theatre-cast'), array_keys($got['blocks']), 'the four blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_theatre_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('theatre');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark');
	foreach ($got['blocks'] as $ctype => $b) {
		// Curtain up is a page's way in, so its title is the h1; the others
		// are sections under a page's own h1.
		$top = $ctype === 'theatre-curtain' ? 1 : 2;
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h' . $top, true)), $ctype . ' has one h' . $top);
		$levels = array_values(array_unique(array_map(function ($h) { return (int) substr($h, 1); }, $b['headings'])));
		sort($levels);
		pg_assert_same(range($top, max($levels)), $levels, $ctype . ' skips no heading level');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(pth|th)-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s interactions survive the normalizer');
		// Small text in the theme's colour is under 4.5:1 on a dark band or
		// a tinted surface with some of the theatre's palettes.
		pg_assert_same(array(), array_values(array_intersect(array('text-primary', 'link-primary', 'btn-outline-primary', 'btn-outline-secondary'), $b['classes'])), $ctype . ' writes no light primary text or outline button');
		pg_assert_true(in_array('text-body-secondary', $b['classes'], true), $ctype . '\'s eyebrow is in the body\'s second colour');
		pg_assert_true(in_array('pg-theatre-second', $b['classes'], true) && in_array('link-body-emphasis', $b['classes'], true), $ctype . ' has a second button with a focus ring');
	}

	$hero = $got['blocks']['theatre-curtain'];
	pg_assert_same(array(array('name' => 'data-bs-theme', 'value' => 'dark')), $hero['attrs'], 'curtain up is a dark band');
	foreach (array('btn-primary', 'pg-display-xl', 'pg-theatre-stage', 'pg-theatre-pelmet', 'pg-theatre-drape-start', 'pg-theatre-drape-end', 'pg-theatre-lights', 'pg-theatre-running') as $class) {
		pg_assert_true(in_array($class, $hero['classes'], true), 'curtain up writes ' . $class);
	}
	pg_assert_same(9, count(array_keys($hero['classes'], 'pg-theatre-lamp', true)), 'nine footlights');
	foreach (array('Now Playing', 'The Lighthouse Keeper', 'Written by Elif Tan, directed by Kerem Aksoy', '2 hours 20 minutes, with one interval', 'Ages 12 and over', 'Book Tickets', 'Tonight', '18:45', 'Curtain up', '20:40', 'Curtain down') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'curtain up says ' . $text);
	}
	pg_assert_same(array('h1', 'h2'), $hero['headings'], 'the production, then tonight');
	pg_assert_same(6, count($hero['fx']), 'the words rise, the stage fades in, the scene is revealed, two drapes draw back, tonight follows');

	$season = $got['blocks']['theatre-season'];
	foreach (array('bg-body-tertiary', 'pg-theatre-bill', 'pg-theatre-poster', 'pg-theatre-no') as $class) {
		pg_assert_true(in_array($class, $season['classes'], true), 'the playbill writes ' . $class);
	}
	pg_assert_same(4, count(array_keys($season['classes'], 'pg-theatre-play', true)), 'four productions on the bill');
	pg_assert_same(array('h2', 'h3', 'h3', 'h3', 'h3'), $season['headings'], 'the season, then a heading per production');
	pg_assert_same(array('01', '02', '03', '04'), array_values(array_intersect($season['texts'], array('01', '02', '03', '04'))), 'numbered in order');
	pg_assert_same(array('icon+heading', 'icon+heading', 'icon+heading', 'icon+heading'), $season['badges'], 'each state is an icon and a word');
	foreach (array('The Season', 'The Lighthouse Keeper', 'Salt and Honey', 'A Comedy of Neighbours', 'Winter Swans', 'Now Playing', 'Coming to the Stage', 'The Studio', 'Dates and Tickets', 'See the whole season') as $text) {
		pg_assert_true(in_array($text, $season['texts'], true), 'the playbill says ' . $text);
	}

	$plan = $got['blocks']['theatre-seats'];
	foreach (array('pg-theatre-plan', 'pg-theatre-edge', 'pg-theatre-band-1', 'pg-theatre-band-2', 'pg-theatre-band-3', 'pg-theatre-swatch', 'btn-primary') as $class) {
		pg_assert_true(in_array($class, $plan['classes'], true), 'the seat plan writes ' . $class);
	}
	pg_assert_same(3, count(array_keys($plan['classes'], 'pg-theatre-tier', true)), 'three levels');
	pg_assert_same(10, count(array_keys($plan['classes'], 'pg-theatre-seats', true)), 'ten rows of seats');
	pg_assert_same(3, count(array_keys($plan['classes'], 'pg-theatre-swatch', true)), 'a swatch a band');
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $plan['headings'], 'the title, then a heading per band');
	foreach (array('Choose where you sit', 'Stalls', 'Dress Circle', 'Upper Circle', '$45', '$38', '$20', 'a seat', 'The stage', 'Concessions and Under 26') as $text) {
		pg_assert_true(in_array($text, $plan['texts'], true), 'the seat plan says ' . $text);
	}

	$cast = $got['blocks']['theatre-cast'];
	pg_assert_same(9, count(array_keys($cast['classes'], 'pg-theatre-credit', true)), 'four parts and five creatives');
	pg_assert_same(array('h2', 'h3', 'h3'), $cast['headings'], 'the title, then cast and creative team');
	foreach (array('Cast and Creatives', 'Cast', 'Creative Team', 'The Keeper', 'Can Yıldız', 'Directed by', 'Kerem Aksoy', 'Buy a Programme') as $text) {
		pg_assert_true(in_array($text, $cast['texts'], true), 'the cast says ' . $text);
	}
}

// The lists, times and hidden drawings are read from the file, as the run
// flattens only classes and texts.
function test_designer_blocks_theatre_markup_from_the_file()
{
	$js = pg_test_designer_family_file('theatre');
	pg_assert_same(4, substr_count($js, "                moment('"), 'four moments of tonight');
	pg_assert_true(strpos($js, "kit.time(time, time, '', _sdT('Time')),") !== false, 'each moment starts with a time');
	pg_assert_true(strpos($js, "kit.tag('ol', 'pg-theatre-running', _sdT('Running Order'), [") !== false, 'the running order is an ordered list');
	pg_assert_true(strpos($js, "fx(kit.tag('ol', 'pg-theatre-bill', _sdT('Productions'), [") !== false, 'the playbill is an ordered list');
	pg_assert_true(strpos($js, "kit.tag('dl', 'pg-theatre-credits', _sdT('Credits'), [") !== false && strpos($js, "kit.tag('dt', '', _sdT('Role'),") !== false, 'the credits are a description list');
	// The drawings say nothing a reader needs: the words beside them do.
	pg_assert_true(strpos($js, "kit.div('pg-theatre-pelmet', _sdT('Pelmet'), [], hidden)") !== false, 'the pelmet is hidden');
	pg_assert_true(strpos($js, "kit.div('pg-theatre-lights', _sdT('Footlights'), lamps, hidden)") !== false, 'the footlights are hidden');
	pg_assert_true(strpos($js, "            tier(_sdT('Upper Circle'), 3, [6, 6])\n        ], hidden)") !== false, 'the seat plan drawing is hidden');
	pg_assert_true(strpos($js, "_sdT('Colour'), [], hidden)") !== false, 'the legend\'s swatches are hidden');
	// The drapes draw back to the sides: the left one moves left, the right
	// one right, while the scene is revealed.
	pg_assert_true(strpos($js, "{ effect: 'slide-left', trigger: 'load'") !== false && strpos($js, "{ effect: 'slide-right', trigger: 'load'") !== false
		&& strpos($js, "{ effect: 'reveal', trigger: 'load'") !== false, 'the curtain opens on load');
	pg_assert_same(0, preg_match('/kit\.(p|time)\([^;\n]*text-primary-emphasis/', $js), 'no paragraph or time in the theme colour');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_theatre_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('theatre'));
	pg_assert_same(array('pg-theatre-stage', 'pg-theatre-running', 'pg-theatre-bill', 'pg-theatre-plan', 'pg-theatre-band', 'pg-theatre-credits', 'pg-theatre-second'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-display-xl', 'pg-theatre-stage', 'pg-theatre-running', 'pg-theatre-second'), $part['needs']['theatre-curtain'], 'curtain up needs the giant type, the stage, the running order and the second button ring');
	pg_assert_same(array('pg-theatre-bill', 'pg-theatre-second'), $part['needs']['theatre-season'], 'the playbill needs its bill');
	pg_assert_same(array('pg-theatre-plan', 'pg-theatre-band', 'pg-theatre-second'), $part['needs']['theatre-seats'], 'the seat plan needs its plan and bands');
	pg_assert_same(array('pg-theatre-credits', 'pg-theatre-second'), $part['needs']['theatre-cast'], 'the cast needs its credits');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-theatre-plan']), 'the block stylesheet holds the family\'s rules');
	foreach ($part['rules'] as $name => $css) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $css), 'a rule colours with a theme variable: ' . $name);
		pg_assert_same(false, strpos($css, '!important'), 'a rule never forces: ' . $name);
		// The canvas wraps every node in an .sd-wrap, so a child or sibling
		// selector would miss there what it matches on the page.
		pg_assert_same(0, preg_match('/[>+~]\s*[.a-z]/', $css), 'no child or sibling selector: ' . $name);
		pg_assert_same(0, preg_match('/#[0-9a-f]{3,8}\b|rgba?\(/i', $css), 'no fixed colour: ' . $name);
	}
	// The lighter bands mix the theme's colour only where the browser can.
	pg_assert_true(strpos($part['rules']['pg-theatre-band'], '@supports (color: color-mix(in srgb, red 50%, blue))') !== false, 'the band tints are behind @supports');
	pg_assert_same('.pg-theatre-second { --bs-btn-focus-shadow-rgb: var(--bs-emphasis-color-rgb); }', $part['rules']['pg-theatre-second'], 'the second button has a focus ring colour');
	// The rows of seats fit a 320 px phone: the widest is 19rem, inside the
	// plan's padding and never wider than it.
	pg_assert_true(strpos($part['rules']['pg-theatre-plan'], 'max-width: 100%;') !== false, 'a row never runs past the plan');
}
