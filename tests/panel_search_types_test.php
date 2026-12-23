<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the kinds a caller may ask the panel search for (`types` of
 * backend_search, includes/panel/search.php): the first page holds records of
 * those kinds alone, and a kind the search does not know is left out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');

function test_panel_search_types_other_kinds_do_not_fill_the_first_page()
{
	$rows = array(array('type' => 'product_group', 'id' => 4, 'score' => 30));

	for ($id = 1; $id <= 25; $id++) {
		$rows[] = array('type' => 'product', 'id' => $id, 'score' => 60);
	}

	$all = pg_panel_search_page(pg_panel_search_of_types($rows, null), 0, 20);
	pg_assert_false(in_array('product_group', array_column($all['results'], 'type'), true), 'behind twenty products');

	$asked = pg_panel_search_page(pg_panel_search_of_types($rows, array('product_group')), 0, 20);
	pg_assert_same(array($rows[0]), $asked['results']);
	pg_assert_false($asked['has_more'], 'the other kinds do not count as more');
}

function test_panel_search_types_asked()
{
	pg_assert_same(null, pg_panel_search_asked_types(array('search' => 'shoe')), 'not asked: every kind');
	pg_assert_same(array('page', 'form'), pg_panel_search_asked_types(array('types' => array('form', 'page'))));
	pg_assert_same(array('page'), pg_panel_search_asked_types(array('types' => array('page', 'invoice', array('user'), 0, true, null))), 'unknown kinds are left out');
	pg_assert_same(array(), pg_panel_search_asked_types(array('types' => array('invoice'))), 'only unknown kinds: nothing, not everything');
	pg_assert_same(array(), pg_panel_search_asked_types(array('types' => 'page')), 'not a list');
}

function test_panel_search_types_reach_the_answer()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/search.php');
	pg_assert_contains('pg_panel_search_page(pg_panel_search_of_types($results, pg_panel_search_asked_types($request)), $offset, 20)', $php);
}

// Every kind the search adds is one a caller can ask for, and so is every
// kind a goal narrows to and a pin opens.
function test_panel_search_types_name_every_kind()
{
	if (!defined('PG_DASHBOARD_V2')) {
		define('PG_DASHBOARD_V2', true);
	}
	require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/personal.php');

	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/search.php');
	preg_match_all('/\$add\(\s*\'(\w+)\'/', $php, $found);
	$added = array_values(array_unique(array_merge($found[1], array_keys(ws_panel_record_kinds()))));
	$known = pg_panel_search_types();
	pg_assert_same(18, count($added), 'the kinds read from the file');
	pg_assert_same(array(), array_values(array_diff($added, $known)), 'added');
	pg_assert_same(array(), array_values(array_diff(pg_dashboard_v2_goal_narrowing(), $known)), 'narrowed to');
	pg_assert_same(array(), array_values(array_diff(array_keys(pg_dashboard_v2_pin_types()), $known)), 'pinned');
}
