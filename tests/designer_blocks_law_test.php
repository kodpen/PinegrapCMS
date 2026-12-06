<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Law Firm block family (assets/js/style_designer_blocks_law.js),
 * run under Node by helpers/designer_family_run.php (skipped on a machine
 * without Node): its own palette group, a section per block with no
 * skipped heading level, no fixed colour or template class, every {var}
 * slot filled, no year or month, every entrance kept by the interaction
 * normalizer; the counsel hero's four promises, the case results' ledger
 * with the note that a result promises nothing, the conflict check's three
 * steps; its rules reaching the block stylesheet.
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

function test_designer_blocks_law_family_registers()
{
	$got = pg_test_designer_family_run('law');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	pg_assert_same('law-', $got['prefix'], 'the family\'s componentType prefix');
	pg_assert_same('Law Firm', $got['group'], 'its own palette group');
	pg_assert_same(array('law-counsel', 'law-results', 'law-conflict'), array_keys($got['blocks']), 'the three blocks');
	pg_assert_same(null, $got['unknown'], 'an unknown type draws nothing');
}

function test_designer_blocks_law_blocks_draw_sound_trees()
{
	$got = pg_test_designer_family_run('law');
	if ($got === null) {
		pg_assert_true(true, 'Node is not installed: the run is skipped');
		return;
	}
	$fixed = array('bg-white', 'bg-light', 'bg-dark', 'bg-black', 'bg-primary', 'bg-secondary', 'text-white', 'text-white-50', 'text-light', 'text-dark', 'text-black', 'text-black-50', 'text-muted', 'text-bg-light', 'text-bg-dark', 'btn-light', 'btn-dark', 'btn-outline-light', 'btn-outline-dark', 'link-light', 'link-dark', 'navbar-dark', 'navbar-light', 'text-warning', 'bg-warning', 'text-bg-warning', 'alert-light');
	foreach ($got['blocks'] as $ctype => $b) {
		pg_assert_same(array('semantic', 'section'), $b['root'], $ctype . ' is a section');
		pg_assert_same(1, count(array_keys($b['headings'], 'h2', true)), $ctype . ' has one h2');
		pg_assert_same(array(), array_values(array_intersect($b['classes'], $fixed)), $ctype . ' writes no fixed colour class');
		pg_assert_same(array(), array_values(preg_grep('/^(plw|lw)-/', $b['classes'])), $ctype . ' writes no template class');
		pg_assert_same(array(), array_values(preg_grep('/^rounded-pill$/', $b['classes'])), $ctype . ' leaves the corners to the look');
		pg_assert_same(array(), array_values(preg_grep('/\\{var/', $b['texts'])), $ctype . ' fills every {var} slot');
		pg_assert_same(array(), array_values(preg_grep('/\\b(19|20)\\d\\d\\b/', $b['texts'])), $ctype . ' names no year');
		pg_assert_same(array(), array_values(preg_grep('/\\b(January|February|March|April|May|June|July|August|September|October|November|December)\\b/', $b['texts'])), $ctype . ' names no month');
		pg_assert_true(count($b['fx']) >= 1, $ctype . ' has an entrance');
		pg_assert_same(array(), array_values(array_diff($b['fx'], array('ok'))), $ctype . '\'s entrances survive the normalizer');
	}

	$hero = $got['blocks']['law-counsel'];
	pg_assert_same(array('h1', 'h2'), $hero['headings'], 'the hero\'s h1, then the card\'s h2');
	pg_assert_true(in_array('pg-law-brief', $hero['classes'], true), 'the promises card');
	foreach (array('Your first consultation', 'Thirty minutes, free of charge', 'A conflict check first', 'Confidential from the first line', 'The fee in writing', 'Book a Consultation', 'Practice Areas') as $text) {
		pg_assert_true(in_array($text, $hero['texts'], true), 'the hero says ' . $text);
	}

	$results = $got['blocks']['law-results'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3', 'h3'), $results['headings'], 'the section title, then a h3 per matter');
	pg_assert_same(4, count(array_keys($results['classes'], 'pg-law-outcome', true)), 'four matters, each with its outcome');
	pg_assert_same(4, count(array_keys($results['classes'], 'pg-law-area', true)), 'each with its area');
	pg_assert_true(in_array('Every matter is different; past results do not promise the outcome of another case.', $results['texts'], true), 'the note that a result promises nothing');

	$conflict = $got['blocks']['law-conflict'];
	pg_assert_same(array('h2', 'h3', 'h3', 'h3'), $conflict['headings'], 'the section title, then a h3 per step');
	pg_assert_true(in_array('pg-law-checks', $conflict['classes'], true), 'the numbered steps');
	pg_assert_true(in_array('text-body-secondary', $conflict['classes'], true), 'the eyebrow on the grey band is the body\'s secondary text');
}

// The note is announced as a note and every entrance is a fade: read read from the file, as the
// run flattens only classes and texts.
function test_designer_blocks_law_note_is_a_note()
{
	$js = pg_test_designer_family_file('law');
	pg_assert_same(1, preg_match_all("/\\{ name: 'role', value: 'note' \\}/", $js), 'the results note is a note');
	preg_match_all("/effect: '([a-z-]+)'/", $js, $m);
	pg_assert_same(array('fade'), array_values(array_unique($m[1])), 'the blocks move only by fading: a firm\'s page stays quiet');
}

// The rules the blocks need are read from the family file by the PHP
// stylesheet reader, so a template can ship them.
function test_designer_blocks_law_rules_reach_the_stylesheet()
{
	$part = _pg_designer_block_css_parse(pg_test_designer_family_file('law'));
	pg_assert_same(array('pg-law-brief', 'pg-law-ledger', 'pg-law-checks'), array_keys($part['rules']), 'the family\'s rules');
	pg_assert_same(array('pg-law-brief'), $part['needs']['law-counsel'], 'the hero needs its card');
	pg_assert_same(array('pg-law-ledger'), $part['needs']['law-results'], 'the results need the ledger');
	pg_assert_same(array('pg-law-checks'), $part['needs']['law-conflict'], 'the check needs its numbered steps');
	$source = _pg_designer_block_css_source();
	pg_assert_true(isset($source['rules']['pg-law-ledger']), 'the block stylesheet holds the family\'s rules');
	foreach (array('pg-law-brief', 'pg-law-ledger', 'pg-law-checks') as $key) {
		pg_assert_true((bool) preg_match('/var\\(--bs-[a-z-]+\\)/', $part['rules'][$key]), 'a rule colours with a theme variable: ' . $key);
	}
	pg_assert_same(0, preg_match('/#[0-9a-f]{3,6}\\b|rgb\\(/i', implode(' ', $part['rules'])), 'no fixed colour in the rules');
}
