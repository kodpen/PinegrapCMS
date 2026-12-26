<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The 404 log on the list table driver (includes/fn/not_found_log_list.php):
 * its gate, its filters and condition, its sort and the row of each state.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/not_found_log_list.php');

function test_not_found_log_list_is_a_server_list_with_the_screens_gate()
{
	$definition = pg_list_table_definition('view_not_found_log');

	pg_assert_same('includes/fn/not_found_log_list.php', $definition['file'], 'the rows action finds the list');
	pg_assert_same('pg_not_found_log_list_source', $definition['source'], 'and its source');
	pg_assert_false(in_array('view_not_found_log', pg_list_table_printed_lists(), true), 'it is not printed whole any more');

	foreach (array(array('role' => 3), array('role' => 'x'), array()) as $user) {
		pg_assert_same(null, pg_not_found_log_list_source($user, array()), 'no manager, no rows');
	}

	pg_assert_contains("((int) \$user['role'] > 2) || !pg_not_found_log_ready()", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/not_found_log_list.php'), 'asked on every batch');
}

function test_not_found_log_list_filters_and_address()
{
	pg_assert_same(array('who' => 'visitors', 'q' => '/a b'), pg_not_found_log_list_filters(array('who' => 'visitors', 'q' => ' /a b ')), 'both kept');
	pg_assert_same(array('who' => '', 'q' => ''), pg_not_found_log_list_filters(array('who' => array('visitors'), 'q' => array('x'))), 'a list counts as not given');
	pg_assert_same(array('who' => '', 'q' => ''), pg_not_found_log_list_filters(array('who' => 'nobody')), 'nor a choice the screen does not offer');
}

// In a process of its own: SOFTWARE_DIRECTORY defined here would decide what
// the tests after this one expect of it.
function test_not_found_log_list_address_carries_the_filters()
{
	$code = 'define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("PATH", "/"); define("SOFTWARE_DIRECTORY", "pinegrap");'
		. ' require PG_FUNCTIONS_DIR . "/includes/fn/not_found_log_list.php";'
		. ' echo pg_not_found_log_list_url(array("who" => "", "q" => "")), "\n", pg_not_found_log_list_url(array("who" => "crawlers", "q" => "/wp-"));';

	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $lines);

	pg_assert_same(array('/pinegrap/view_not_found_log.php', '/pinegrap/view_not_found_log.php?who=crawlers&q=%2Fwp-'), $lines, 'the bare address, and the filtered one');
}

function test_not_found_log_condition_binds_what_is_searched()
{
	$condition = pg_not_found_log_condition(array('since' => 1000, 'who' => 'crawlers', 'search' => '/a%3Fb/'));

	pg_assert_same("last_seen >= '1000' AND crawler_hits > 0 AND (path LIKE ?)", $condition['sql'], 'the search is a placeholder');
	pg_assert_same(array('%a?b%'), $condition['params'], 'in the stored form of the address');
	pg_assert_same(array('sql' => "last_seen >= '0'", 'params' => array()), pg_not_found_log_condition(array()), 'no filter');
}

function test_not_found_log_list_sorts_by_the_menus_codes()
{
	unset($_SESSION['software']['list_state']['view_not_found_log']);

	$sort = pg_not_found_log_list_sort();
	$columns = pg_list_table_columns(pg_not_found_log_list_columns());

	pg_assert_same(array_keys($sort['sort_columns']), array_keys(pg_list_table_sort_columns($columns)), 'the headings sort by the codes of the menu');
	pg_assert_same(array('hits', 'desc'), array($sort['sort_levels'][0]['sort'], $sort['sort_levels'][0]['order']), 'most asked first');
}

function test_not_found_log_list_row_of_each_state()
{
	$states = array(
		'none' => null,
		'link' => array('state' => 'redirect', 'id' => 5),
		'page' => array('state' => 'page', 'id' => 0),
		'gone' => array('state' => 'gone', 'id' => 6),
		'bin' => array('state' => 'binned', 'id' => 7),
	);
	$records = array();

	foreach (array_keys($states) as $i => $path) {
		$records[] = array('id' => (string) ($i + 1), 'path' => $path, 'referrer' => str_repeat('r', 95), 'hit_count' => '3', 'crawler_hits' => '0', 'first_seen' => '1', 'last_seen' => '2');
	}

	$rows = pg_not_found_log_list_rows($records, array_filter($states), '/x/view_not_found_log.php?who=visitors');
	$actions = array();

	foreach ($rows as $row) {
		$html = $row['cells']['actions']['html'];
		$actions[] = (strpos($html, 'add_short_link.php') !== false) ? 'create' : ((strpos($html, 'edit_short_link.php') !== false) ? 'edit' : '');
		pg_assert_contains('pg-404-delete" data-id="' . $row['id'] . '"', $html, 'every row can be deleted');
	}

	pg_assert_same(array('create', 'edit', '', 'edit', ''), $actions, 'the button of each state');
	pg_assert_contains('send_to=%2Fx%2Fview_not_found_log.php%3Fwho%3Dvisitors', $rows[1]['cells']['actions']['html'], 'and it comes back to the filtered log');
	pg_assert_contains(str_repeat('r', 90) . '…', $rows[0]['cells']['referrer']['html'], 'a long referrer is cut in the cell');
}
