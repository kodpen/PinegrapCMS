<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how many queries a menu's items cost in the panel: the rows of
 * the menu items screen and the parent pick list of the menu item form are
 * drawn from one read of the menu, whatever its size, and show what they
 * showed when each item asked for its page, the drafts folder and its
 * sub-items. Both run in tests/helpers/menu_items_queries_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Null when there is no SQLite to run on.
function menu_items_queries_test_run($items, $drafts)
{
	if (!in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : array(), true)) {
		return null;
	}

	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/menu_items_queries_run.php') . ' ' . (int) $items . ' ' . (int) $drafts . ' 2>&1', $output);
	$answer = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($answer), 'the menu is drawn: ' . (is_array($answer) ? '' : implode("\n", $output)));

	return $answer;
}

function test_menu_items_queries_do_not_grow_with_the_items()
{
	foreach (array(0, 7) as $drafts) {
		$few = menu_items_queries_test_run(1, $drafts);

		if ($few === null) {
			return;
		}

		$many = menu_items_queries_test_run(60, $drafts);

		pg_assert_same(count($few['rows_ran']), count($many['rows_ran']), 'the list asks as much for 60 items as for one, drafts folder ' . $drafts);
		pg_assert_same(count($few['options_ran']), count($many['options_ran']), 'so does the parent list, drafts folder ' . $drafts);
		pg_assert_same(2, count($many['options_ran']), 'the parent list reads the menu tree');
		pg_assert_same(65, count($many['rows']), 'every item under the top level is listed');
	}
}

// Each item with its link and what the site makes of it: a published page, a
// draft, one in the bin, one deleted, an address.
function test_menu_items_queries_keep_the_rows()
{
	$menu = menu_items_queries_test_run(0, 7);

	if ($menu === null) {
		return;
	}

	pg_assert_same(array(
		array('First', 'draft Page not published'),
		array('One &amp; only', 'about'),
		array('Under one', 'binned Page not published'),
		array('Deep', '/x'),
		array('Same place', 'Page deleted'),
	), $menu['rows'], 'the rows, depth first');

	$none = menu_items_queries_test_run(0, 0);

	pg_assert_same(array('First', 'draft'), $none['rows'][0], 'with no drafts folder no page is a draft');
}

// The item edited and what is under it are no parent for it; an item reached
// only through another menu, a loop or a parent that is gone is not offered.
function test_menu_items_queries_keep_the_parent_list()
{
	$menu = menu_items_queries_test_run(0, 7);

	if ($menu === null) {
		return;
	}

	$indent = '&nbsp;&nbsp;&nbsp;&nbsp;';

	pg_assert_same('<option value="0">-None-</option><option value="2">First</option><option value="1">One &amp; only</option>'
		. '<option value="4" selected="selected">' . $indent . 'Same place</option>', $menu['options'], 'item 3 edited, 4 its parent');
	pg_assert_same('<option value="0">-None-</option><option value="2">First</option><option value="1">One &amp; only</option>'
		. '<option value="3">' . $indent . 'Under one</option><option value="5">' . $indent . $indent . 'Deep</option>'
		. '<option value="4">' . $indent . 'Same place</option>', $menu['options_new'], 'a new item may go under any');
}
