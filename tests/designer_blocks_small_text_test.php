<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the text colours of the designer's ready-made blocks: every
 * family file (assets/js/style_designer_blocks_<family>.js) and the general
 * blocks of style_designer.src.js are read, and small text or a text link in
 * the bare primary colour fails. In dark mode without a colour palette that
 * colour is 3.43:1 on the page, enough for an icon or a large figure and too
 * little for small text. In the family files the grey outline button (3.29:1
 * there) fails too.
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

// The class lists of a block file that colour something other than an icon
// or a large figure in the bare primary colour, as 'line: class list'.
function pg_test_small_text_faults($js)
{
	// An icon's own class list may be primary; its newlines are kept so the
	// line numbers stay true.
	$js = preg_replace_callback('/(?:kit\.icon|_bkIcon|_bkIconLink)(\((?:[^()]++|(?1))*\))/', function ($m) {
		return str_repeat("\n", substr_count($m[0], "\n"));
	}, $js);
	// Drawings and icons in a wrapper that gives them their colour.
	$drawings = array('pg-map-picture', 'pg-carrental-car', 'spinner-border', 'spinner-grow');
	// The general blocks' icons: a node of its own, a step's icon, the boxes
	// that give an icon its colour.
	$icons = '/contentType: \'icon\'|_mnStep\(\d+, \'bi-|_sdT\(\'(?:Stamp|Feature Icon)\'\)/';

	$faults = array();
	foreach (explode("\n", $js) as $i => $line) {
		if (preg_match('/^\s*\/\//', $line)) continue;
		preg_match_all('/\'((?:[^\'\\\\]|\\\\.)*)\'/', $line, $m);
		foreach ($m[1] as $text) {
			$classes = preg_split('/\s+/', trim($text));
			if (in_array('link-primary', $classes, true)) {
				$faults[] = ($i + 1) . ': ' . $text;
				continue;
			}
			if (!in_array('text-primary', $classes, true)) continue;
			if (array_intersect($classes, $drawings)) continue;
			if (preg_match($icons, $line)) continue;
			// The brand of a navigation bar is the block's one accent.
			if (in_array('navbar-brand', $classes, true) && in_array('fw-bold', $classes, true)) continue;
			// The star rating: a row of icons read out by its aria-label.
			if (strpos($line, "_sdT('Stars'), stars") !== false) continue;
			// 18.66 px bold and up is large text.
			$large = preg_grep('/^(h[1-4]|fs-[1-4]|display-[1-6])$/', $classes);
			if ($large && in_array('fw-bold', $classes, true)) continue;
			$faults[] = ($i + 1) . ': ' . $text;
		}
	}
	return $faults;
}

function test_designer_blocks_small_text_is_never_the_bare_primary()
{
	$files = glob(PG_FUNCTIONS_DIR . '/assets/js/style_designer_blocks_*.js');
	pg_assert_true(count($files) > 50, 'the family files are found');
	$faults = array();
	foreach ($files as $file) {
		foreach (pg_test_small_text_faults(pg_test_read_source($file)) as $fault) {
			$faults[] = preg_replace('/^.*_blocks_/', '', $file) . ':' . $fault;
		}
	}
	pg_assert_same(array(), $faults, 'small text is text-body-secondary, a text link link-body-emphasis');
}

function test_designer_general_blocks_small_text_is_never_the_bare_primary()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($js, 'function createFromPalette(');
	$to = strpos($js, 'function _blockDeleteWithToast(', (int) $from);
	pg_assert_true($from && $to, 'the general blocks are found');
	$blocks = substr($js, $from, $to - $from);
	pg_assert_contains("_sdT('About the author')", $blocks, 'the author block is among them');
	pg_assert_same(array(), pg_test_small_text_faults($blocks), 'small text is text-body-secondary, a text link link-body-emphasis');
}

function test_designer_block_families_write_no_outline_button()
{
	$faults = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/assets/js/style_designer_blocks_*.js') as $file) {
		foreach (explode("\n", pg_test_read_source($file)) as $i => $line) {
			if (preg_match('/^\s*\/\//', $line) || !preg_match('/\boutline-(primary|secondary)\b/', $line)) continue;
			$faults[] = preg_replace('/^.*_blocks_/', '', $file) . ':' . ($i + 1);
		}
	}
	pg_assert_same(array(), $faults, 'a button is btn-primary or btn-secondary');
}

function test_designer_blocks_small_text_check_tells_text_from_icons_and_figures()
{
	$bad = array(
		"return kit.p(text, 'small text-uppercase fw-semibold text-primary ' + (cls || 'mb-2'));",
		"return kit.p(text, 'small text-uppercase fw-semibold ' + (cls || 'text-primary'));",
		"kit.link(_sdT('Rules'), '#', 'link-primary fw-semibold', _sdT('Link'))",
		"kit.p('01', 'fs-5 fw-semibold text-primary mb-2')",
		"_bkP(role, 'text-primary fw-semibold small mb-2'),",
	);
	foreach ($bad as $line) {
		pg_assert_same(1, count(pg_test_small_text_faults($line)), $line);
	}
	$good = array(
		"kit.icon('bi-key', 'text-primary flex-shrink-0'), kit.h('span', word)",
		"kit.icon(on ? 'bi-play' : 'bi-lock', (on ? 'text-primary' : 'text-body-secondary') + ' me-1')",
		"kit.h('span', figure, 'display-6 fw-bold text-primary lh-1')",
		"kit.div('badge bg-primary-subtle text-primary-emphasis', word)",
		"_bkIconLink('bi-envelope', _sdT('Email {var}', name), 'link-primary fs-5')",
		"createNode('content', { contentType: 'icon', iconName: icon, cssClass: 'text-primary', fontSize: '40' })",
		"// Small text-primary keeps its contrast",
	);
	foreach ($good as $line) {
		pg_assert_same(array(), pg_test_small_text_faults($line), $line);
	}
}
