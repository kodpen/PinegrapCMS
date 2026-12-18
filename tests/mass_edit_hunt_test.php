<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Mass Edit faults found in its bug hunt: a rename refused
 * because a page later in the same save held the name, the grid's paging
 * order, and typed changes lost when the screen is left without saving.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_bulk.php');

function _test_mass_edit_hunt_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/mass_edit.php');
}

// A small name table: page id => name, as check_name_availability() reads it.
function _test_mass_edit_hunt_run(array $names, array $pending)
{
	$available = function ($name, $page_id) use (&$names) {
		foreach ($names as $id => $held) {
			if (($id != $page_id) && (strtolower($held) === strtolower($name))) {
				return false;
			}
		}
		return true;
	};
	$apply = function ($page_id, $name) use (&$names) {
		$names[$page_id] = $name;
	};
	$left = pg_page_bulk_retry_renames($pending, $available, $apply);

	return array('names' => $names, 'left' => $left);
}

// Page 1 (read first) asks for "contact", which page 2 gives up later in
// the same save: the retry renames page 1 once page 2 has moved.
function test_mass_edit_rename_waits_for_a_name_freed_later_in_the_save()
{
	// Before page 2 moves, page 2 holds the name: refused, and page 3,
	// waiting for page 1's old name, with it.
	$run = _test_mass_edit_hunt_run(array(1 => 'contact-new', 2 => 'contact', 3 => 'a'), array(1 => 'contact', 3 => 'contact-new'));
	pg_assert_same(array(1 => 'contact', 3 => 'contact-new'), $run['left'], 'page 2 still holds the name');
	pg_assert_same('a', $run['names'][3], 'page 3 not renamed');

	pg_assert_same(array(), _test_mass_edit_hunt_run(array(1 => 'x'), array())['left'], 'nothing pending, nothing refused');

	// A chain: 3 waits for 1, which waits for 2's name freed in the loop.
	$run = _test_mass_edit_hunt_run(array(1 => 'contact-new', 2 => 'contact-old', 3 => 'a'), array(3 => 'contact-new', 1 => 'contact'));
	pg_assert_same(array(), $run['left'], 'the chain goes through');
	pg_assert_same('contact', $run['names'][1], 'page 1 renamed');
	pg_assert_same('contact-new', $run['names'][3], 'page 3 renamed after it');
}

// Two pages trading names each hold the other's: both stay refused, and no
// two pages end with one name.
function test_mass_edit_rename_swap_stays_refused()
{
	$run = _test_mass_edit_hunt_run(array(1 => 'a', 2 => 'b'), array(1 => 'b', 2 => 'a'));
	pg_assert_same(array(1 => 'b', 2 => 'a'), $run['left'], 'both refused');
	pg_assert_same(array(1 => 'a', 2 => 'b'), $run['names'], 'names unchanged');
}

function test_mass_edit_rename_conflicts_go_through_the_retry()
{
	$source = _test_mass_edit_hunt_source();

	pg_assert_contains('$page_name_pending[$page_id] = $new_page_name;', $source, 'a held name is put aside');
	pg_assert_contains('$page_name_left = pg_page_bulk_retry_renames($page_name_pending,', $source, 'tried again after the loop');
	pg_assert_contains('$page_name_conflicts[] = h($name);', $source, 'what stays refused is named');
}

// Pages that sort alike (names equal under the column's collation) had no
// fixed order across LIMIT screens: one could show on two screens, another
// on none.
function test_mass_edit_grid_order_is_stable_across_screens()
{
	pg_assert_contains('ORDER BY page_name ASC, page_id ASC', _test_mass_edit_hunt_source(), 'page id breaks ties');
}

// The pager links, Clear and Find & Replace load another page: typed
// changes were dropped without a word.
function test_mass_edit_asks_before_leaving_with_typed_changes()
{
	$source = _test_mass_edit_hunt_source();

	pg_assert_contains('window.addEventListener("beforeunload", function (event) {', $source, 'leaving is checked');
	pg_assert_contains('if (mass_edit_saving || !mass_edit_changed()) {', $source, 'only with a change, never on Apply Changes');
	pg_assert_contains('mass_edit_saving = true;', $source, 'the save itself does not ask');
	pg_assert_contains("lang('You have unsaved changes.')", $source, 'the question is translated');
}
