<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the walk of GET /workspace/inbox?changed_since=
 * (includes/workspace/api_inbox.php: ws_api_inbox_changed_walk()) on an
 * inbox held in memory: where the next read starts (next_since_id) when the
 * walk stops at its bound over rows the application Claude works through may
 * not hear of, or over marks of lines taken away, and that following it
 * reaches every line once. A person who is not Claude gets the same pages
 * as before.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_inbox.php');

// One read of the walk over an inbox in memory: $live and $gone map a row's
// id to whether the caller may hear of it, as the SQL reads them (id after
// since_id, oldest first, a bounded number).
function ws_inbox_walk_test_read($live, $gone, $after_id, $limit)
{
	ksort($live);
	ksort($gone);

	$read_live = function ($after, $chunk) use ($live) {
		$read = 0;
		$last = 0;
		$kept = array();

		foreach ($live as $id => $heard) {
			if ($id <= $after) {
				continue;
			}

			if ($read >= $chunk) {
				break;
			}

			$read++;
			$last = $id;

			if ($heard) {
				$kept[] = array('id' => $id);
			}
		}

		return array('read' => $read, 'last' => $last, 'kept' => $kept);
	};

	$read_gone = function ($upto) use ($gone, $after_id) {
		$read = 0;
		$last = 0;
		$lines = array();

		foreach ($gone as $id => $heard) {
			if (($id <= $after_id) || (($upto > 0) && ($id > $upto))) {
				continue;
			}

			if ($read >= WS_API_INBOX_DELETED_READ) {
				break;
			}

			$read++;
			$last = $id;

			if ($heard) {
				$lines[$id] = array('id' => $id, 'deleted' => true);
			}
		}

		return array('lines' => $lines, 'upto' => ($read >= WS_API_INBOX_DELETED_READ) ? $last : 0);
	};

	$present = function ($item) {
		return array('id' => $item['id']);
	};

	return ws_api_inbox_changed_walk($after_id, $limit, $read_live, $read_gone, $present);
}

// Follows next_since_id from the start until it is 0; answers the ids read
// in order and the number of reads.
function ws_inbox_walk_test_follow($live, $gone, $limit)
{
	$ids = array();
	$after = 0;

	for ($reads = 1; $reads <= 1000; $reads++) {
		$page = ws_inbox_walk_test_read($live, $gone, $after, $limit);

		pg_assert_true(count($page['lines']) <= $limit, 'a page holds at most limit lines');

		foreach ($page['lines'] as $line) {
			$ids[] = $line['id'];
		}

		if ($page['next_since_id'] < 1) {
			break;
		}

		pg_assert_true($page['next_since_id'] > $after, 'the next read starts further on');
		$after = $page['next_since_id'];
	}

	return array('ids' => $ids, 'reads' => $reads);
}

function ws_inbox_walk_test_heard($rows)
{
	ksort($rows);

	return array_keys(array_filter($rows));
}

// Claude may hear none of the first 2,000 changed rows and some after them:
// the first read stops at its bound with a short page that says to go on,
// and following it brings every line once, in order.
function test_ws_inbox_changed_walk_goes_past_unheard_rows()
{
	$live = array();

	for ($id = 1; $id <= 2000; $id++) {
		$live[$id] = false;
	}

	for ($id = 2001; $id <= 2050; $id++) {
		$live[$id] = true;
	}

	$first = ws_inbox_walk_test_read($live, array(), 0, 30);
	pg_assert_true(count($first['lines']) < 30, 'the first page is short');
	pg_assert_true($first['next_since_id'] > 0, 'and says more follows');

	$all = ws_inbox_walk_test_follow($live, array(), 30);
	pg_assert_same(range(2001, 2050), $all['ids'], 'every line once, none twice');
}

// 500 marks of lines taken away Claude may not hear of, ahead of live lines:
// the page ends at the last mark read and says to go on from there.
function test_ws_inbox_changed_walk_goes_past_unheard_marks()
{
	$gone = array();

	for ($id = 1; $id <= 600; $id++) {
		$gone[$id * 2] = false;
	}

	$live = array();

	for ($id = 1201; $id <= 1240; $id++) {
		$live[$id] = true;
	}

	$live[3] = true;

	$first = ws_inbox_walk_test_read($live, $gone, 0, 30);
	pg_assert_same(array(array('id' => 3)), $first['lines'], 'the first page holds the line before the last mark read');
	pg_assert_same(1000, $first['next_since_id'], 'and starts the next read at the last mark read');

	$all = ws_inbox_walk_test_follow($live, $gone, 30);
	pg_assert_same(ws_inbox_walk_test_heard($live), $all['ids'], 'every line once, none twice');
}

// Both stopped: the lower of the two bounds.
function test_ws_inbox_changed_walk_both_bounds()
{
	$live = array();

	for ($id = 1; $id <= 5000; $id++) {
		$live[$id] = ($id > 4990);
	}

	$gone = array();

	for ($id = 1; $id <= 600; $id++) {
		$gone[5000 + $id] = false;
	}

	for ($id = 1; $id <= 600; $id++) {
		$gone[$id * 3] = false;
	}

	$first = ws_inbox_walk_test_read($live, $gone, 0, 30);
	pg_assert_same(array(), $first['lines'], 'nothing heard yet');
	pg_assert_same(1500, $first['next_since_id'], 'the last mark read, lower than the last row read');

	$all = ws_inbox_walk_test_follow($live, $gone, 30);
	pg_assert_same(ws_inbox_walk_test_heard($live), $all['ids'], 'every line once, none twice');
}

// A full page goes on from its last line; the last page says 0.
function test_ws_inbox_changed_walk_full_and_last_page()
{
	$live = array();

	for ($id = 1; $id <= 45; $id++) {
		$live[$id] = true;
	}

	$full = ws_inbox_walk_test_read($live, array(), 0, 30);
	pg_assert_same(30, count($full['lines']), 'a full page');
	pg_assert_same(30, $full['next_since_id'], 'goes on from its last line');

	$last = ws_inbox_walk_test_read($live, array(), 30, 30);
	pg_assert_same(15, count($last['lines']), 'the rest');
	pg_assert_same(0, $last['next_since_id'], 'the last page says nothing more follows');

	$empty = ws_inbox_walk_test_read(array(), array(), 0, 30);
	pg_assert_same(array(), $empty['lines'], 'an empty inbox');
	pg_assert_same(0, $empty['next_since_id'], 'says 0');
}

// Marks of lines taken away that fill the page with the live lines go on
// from the page's last line, wherever each kind's read stopped.
function test_ws_inbox_changed_walk_cut_page()
{
	$live = array();
	$gone = array();

	for ($id = 1; $id <= 40; $id++) {
		$live[$id * 2] = true;
		$gone[$id * 2 - 1] = true;
	}

	$first = ws_inbox_walk_test_read($live, $gone, 0, 30);
	pg_assert_same(range(1, 30), array_column($first['lines'], 'id'), 'both kinds by id');
	pg_assert_same(30, $first['next_since_id'], 'goes on from the last line');

	$all = ws_inbox_walk_test_follow($live, $gone, 30);
	pg_assert_same(range(1, 80), $all['ids'], 'every line once, none twice');
}

// A person who is not Claude hears every row: each page is the first limit
// of the live lines and the marks after since_id by id, as before.
function test_ws_inbox_changed_walk_person_same_pages()
{
	$live = array();
	$gone = array();

	for ($id = 1; $id <= 300; $id++) {
		if ($id % 7 === 0) {
			$gone[$id] = true;
		} else {
			$live[$id] = true;
		}
	}

	foreach (array(0, 29, 100, 250, 290) as $after) {
		$page = ws_inbox_walk_test_read($live, $gone, $after, 30);
		$expected = array_slice(array_values(array_filter(range(1, 300), function ($id) use ($after) {
			return $id > $after;
		})), 0, 30);

		pg_assert_same($expected, array_column($page['lines'], 'id'), 'the page after ' . $after);
	}

	$all = ws_inbox_walk_test_follow($live, $gone, 30);
	pg_assert_same(range(1, 300), $all['ids'], 'every line once');
	pg_assert_same(11, $all['reads'], 'ten full pages and an empty last one');
}
