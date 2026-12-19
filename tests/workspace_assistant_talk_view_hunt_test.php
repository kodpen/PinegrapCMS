<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the talk with an assistant as a screen draws it: a page read
 * back past rows that are all left out, so "Show earlier" always has a line
 * to read before, and a day line of another year that says its year.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * A talk of rows 1..$count, read as ws_messages_page() reads it.
 */
function talk_view_hunt_reader($count)
{
	return function ($before) use ($count) {
		$top = ($before > 0) ? min($count, $before - 1) : $count;
		$rows = array();

		for ($id = max(1, $top - WS_TALK_LINES); $id <= $top; $id++) {
			$rows[] = array('id' => $id);
		}

		return $rows;
	};
}

/**
 * Lines of the rows not in $left_out.
 */
function talk_view_hunt_view($left_out)
{
	return function ($rows) use ($left_out) {
		$lines = array();

		foreach ($rows as $row) {
			if (!in_array($row['id'], $left_out, true)) {
				$lines[] = array('id' => $row['id']);
			}
		}

		return $lines;
	};
}

function talk_view_hunt_ids($page)
{
	return array_map(function ($line) { return $line['id']; }, $page['lines']);
}

function test_talk_view_hunt_pages_join_without_gap_or_repeat()
{
	$count = 2 * WS_TALK_LINES + 5;
	$read = talk_view_hunt_reader($count);
	$view = talk_view_hunt_view(array());
	$seen = array();
	$before = 0;

	do {
		$page = ws_talk_read_back($read, $view, $before);
		$ids = talk_view_hunt_ids($page);
		$seen = array_merge($ids, $seen);
		$before = $ids ? $ids[0] : 0;
	} while ($page['earlier']);

	pg_assert_same(range(1, $count), $seen, 'every line once, oldest first, across "Show earlier"');
}

function test_talk_view_hunt_exactly_one_page_has_nothing_earlier()
{
	$page = ws_talk_read_back(talk_view_hunt_reader(WS_TALK_LINES), talk_view_hunt_view(array()), 0);

	pg_assert_false($page['earlier'], 'a talk of exactly one page offers no "Show earlier"');
	pg_assert_same(WS_TALK_LINES, count($page['lines']));

	$page = ws_talk_read_back(talk_view_hunt_reader(WS_TALK_LINES + 1), talk_view_hunt_view(array()), 0);
	pg_assert_true($page['earlier'], 'one line more offers it');
}

function test_talk_view_hunt_reads_back_past_left_out_rows()
{
	// The newest 40 rows are all left out (a run of card decisions): the
	// page reads on to the lines before them instead of coming empty with
	// "Show earlier", which would read the same rows again for ever.
	$count = 100;
	$page = ws_talk_read_back(talk_view_hunt_reader($count), talk_view_hunt_view(range(61, 100)), 0);
	$ids = talk_view_hunt_ids($page);

	pg_assert_true(count($ids) > 0, 'the page has lines');
	pg_assert_same(60, end($ids), 'the newest drawn line is the one before the left-out run');
	pg_assert_true($page['earlier'], 'the lines before it are still offered');

	// A talk whose rows are all left out: no line and nothing earlier.
	$page = ws_talk_read_back(talk_view_hunt_reader(70), talk_view_hunt_view(range(1, 70)), 0);
	pg_assert_same(array(), $page['lines']);
	pg_assert_false($page['earlier'], 'no "Show earlier" over a talk with nothing to draw');
}

function test_talk_view_hunt_callers_read_back()
{
	foreach (array('ws_talk_page', 'ws_talk_past_page') as $function) {
		pg_assert_contains('ws_talk_read_back(', pg_test_function_source($function), $function . ' reads back past left-out rows');
	}

	pg_assert_contains('ws_talk_page(', pg_test_function_source('ws_talk_last_line'), 'the dashboard card\'s last line reads back too');
}

function test_talk_view_hunt_day_label_says_another_year()
{
	$now = mktime(12, 0, 0, 1, 3, 2027);

	pg_assert_same('Today', ws_talk_day_label($now, $now));
	pg_assert_same('Yesterday', ws_talk_day_label(mktime(23, 59, 0, 1, 2, 2027), $now));
	pg_assert_same(ws_day_label('2027-01-01'), ws_talk_day_label(mktime(9, 0, 0, 1, 1, 2027), $now), 'this year: no year');
	pg_assert_same(ws_day_label('2026-12-31') . '.2026', ws_talk_day_label(mktime(9, 0, 0, 12, 31, 2026), $now), 'last year says its year');
	pg_assert_same(ws_day_label('2025-01-03') . '.2025', ws_talk_day_label(mktime(9, 0, 0, 1, 3, 2025), $now));
}
