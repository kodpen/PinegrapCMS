<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which part of a one-line row gives way on a tablet: a note's
 * name keeps a smallest width in the document head and the save state's words
 * are cut before it, the sparkline of a figure strip goes under its figure,
 * and a task's number on a Board card stays on one line.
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

// The declarations of the first rule whose selector is exactly $selector.
function tablet_row_room_test_rule($selector)
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');

	if (!preg_match('/(?:^|\n|\}|\*\/)\s*' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $m)) {
		return '';
	}

	return $m[1];
}

// The flex-shrink of a rule: from "flex: g s b" or "flex-shrink: s".
function tablet_row_room_test_shrink($rule)
{
	if (preg_match('/flex-shrink:\s*(\d+)/', $rule, $m) || preg_match('/flex:\s*\d+\s+(\d+)\s/', $rule, $m)) {
		return (int) $m[1];
	}

	return 0;
}

function test_note_name_keeps_a_smallest_width_in_the_document_head()
{
	$rule = tablet_row_room_test_rule(".ws-nb-page .pg-doc-head-name,\n  .ws-cn-head-window .pg-doc-head-name");

	pg_assert_contains('min-width: 7.5rem;', $rule, 'a width the name is read at, for a browser without calc-size()');
	pg_assert_contains('min-width: calc-size(max-content, min(size, 7.5rem));', $rule, 'a shorter name keeps its own width');
}

function test_document_head_gives_way_in_order()
{
	$meta = tablet_row_room_test_shrink(tablet_row_room_test_rule('.ws-nb-page > .ws-nb-doc-head .pg-doc-head-meta'));
	$name = tablet_row_room_test_shrink(tablet_row_room_test_rule('.pg-doc-head-name'));
	$state = tablet_row_room_test_shrink(tablet_row_room_test_rule('.pg-doc-head-state'));

	pg_assert_true($state > 0, 'the save state shrinks');
	pg_assert_true($name >= $state * 10000, 'the name goes down to its smallest width first');
	pg_assert_true($meta >= $name * 10000, 'who changed the note goes before both');

	pg_assert_contains('text-overflow: ellipsis', tablet_row_room_test_rule('.pg-doc-head-state-text'), 'the state is cut from its end, the time');
	pg_assert_contains('flex: none', tablet_row_room_test_rule('.pg-doc-head-dot'), 'the state\'s dot stays');
}

function test_figure_strip_sparkline_goes_under_its_figure()
{
	pg_assert_contains('flex-wrap: wrap', tablet_row_room_test_rule('.pg-figure-strip-line'), 'at every window width, not on a phone alone');
}

function test_board_card_number_stays_on_one_line()
{
	$number = tablet_row_room_test_rule('.ws-cb-number');

	pg_assert_contains('white-space: nowrap', $number);
	pg_assert_contains('flex: none', $number);
	pg_assert_contains('flex-wrap: wrap', tablet_row_room_test_rule('.ws-cb-card-top'), 'the chip goes under a number that is too long');
}
