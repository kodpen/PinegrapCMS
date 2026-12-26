<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Short Links list read a batch at a time
 * (includes/fn/short_link_list.php): who gets its source, its place among
 * the server lists, its sorts, and that the search finds what the cells
 * show for every link, not only for the rows on screen.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/short_link_list.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_list.php');
}

foreach (array('DATE_FORMAT' => 'month_day', 'TIME_FORMAT' => 'twelve_hours') as $short_link_list_name => $short_link_list_value) {
	if (!defined($short_link_list_name)) {
		define($short_link_list_name, $short_link_list_value);
	}
}

/** The condition of a word, its values written in. */
function short_link_list_test_where($word, $answers = true, $modes = true)
{
	$search = pg_short_link_list_search($answers, $modes, 1798000000);
	$where = pg_list_search_where(array($word), $search['columns'], $search['labels'], '');

	return pg_db_bind($where['sql'], $where['params'], 'addslashes');
}

function test_short_link_list_is_a_server_list()
{
	pg_assert_same('pg_short_link_list_source', pg_list_table_definition('view_short_links')['source'] ?? null, 'its rows are read from the server');
	pg_assert_false(in_array('view_short_links', pg_list_table_printed_lists(), true), 'it is no longer printed whole');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_short_links.php');
	pg_assert_contains('pg_list_table_page(', $screen, 'the screen prints one batch');
	pg_assert_false(strpos($screen, 'pg_list_table_printed(') !== false, 'the screen does not print the list whole');
}

function test_short_link_list_gives_no_source_without_the_right()
{
	foreach (array('no user' => false, 'a basic user' => array('id' => 5, 'role' => 3), 'a user without a role' => array('id' => 5)) as $who => $user) {
		pg_assert_same(null, pg_short_link_list_source($user, array()), $who . ' gets no short links');
	}
}

function test_short_link_list_every_column_but_visit_sorts()
{
	$sorts = pg_short_link_list_sort_sql(true, true);

	pg_assert_same(array('visit'), array_values(array_diff(array_keys(pg_short_link_list_columns(true, true)), array_keys($sorts))), 'the headings that sorted in the browser still sort');
	pg_assert_same(array(), array_diff_key(pg_short_link_list_sort_columns(), $sorts), 'every code of the sort menu has its SQL');
	pg_assert_same(array(), array_diff_key(pg_short_link_list_sort_sql(false, false), pg_short_link_list_columns(false, true)), 'no answer to sort by before its column exists');
	pg_assert_contains("link_mode <> 'permanent'", $sorts['redirect_code'], 'a link that closes answers 302');
}

function test_short_link_list_search_finds_the_cells()
{
	pg_assert_contains("short_links.url", short_link_list_test_where('/blog'), 'the address');
	pg_assert_contains("CONCAT(short_links.token_hint, '…')", short_link_list_test_where('T45'), 'a one-time link by its first characters');
	pg_assert_contains("short_links.destination_type IN ('product_group')", short_link_list_test_where('Group'), 'the type as shown');
	pg_assert_contains("IN ('301')", short_link_list_test_where('301'), 'the answer');
	pg_assert_contains("IN ('301', '302')", short_link_list_test_where('Redirect'), 'both answers');
	pg_assert_contains("short_links.is_pattern IN ('1')", short_link_list_test_where('Wildcard'), 'the badge');
	pg_assert_contains("IN ('expired')", short_link_list_test_where('Expired'), 'the line under a name');
	pg_assert_contains("IN ('timed')", short_link_list_test_where('Valid'), 'an open timed link');
	pg_assert_contains('SUBSTRING(pg_sl_p.page_name', short_link_list_test_where('about'), 'a page in the Recycle Bin by the name it had');
	pg_assert_contains('THEN (SELECT IF((LEFT(pg_sl_p.page_name', short_link_list_test_where('recycle'), 'the Recycle Bin mark');
	pg_assert_contains("LIKE '%yildiz%'", short_link_list_test_where('YILDIZ'), 'a Turkish name on an English panel');
	pg_assert_contains('user_username', short_link_list_test_where('ali'), 'who made it');
}

function test_short_link_list_search_before_the_upgrades()
{
	$where = short_link_list_test_where('Redirect', false, false) . short_link_list_test_where('Expired', false, false);

	foreach (array('redirect_code', 'is_pattern', 'link_mode', 'token_hint', 'expires_at') as $column) {
		pg_assert_false(strpos($where, $column) !== false, $column . ' is not asked for before it exists');
	}
}

function test_short_link_list_state_reads_as_the_cell()
{
	$sql = pg_short_link_list_state_sql(1798000000);

	pg_assert_true(strpos($sql, "THEN 'expired'") < strpos($sql, "THEN 'used'"), 'a closed link reads expired first, as pg_short_link_state()');
	pg_assert_true(strpos($sql, "THEN 'used'") < strpos($sql, "THEN 'once'"), 'then opened, then one-time');
}

function test_short_link_list_rows_are_read_by_id()
{
	pg_assert_contains('short_links.id IN (4, 7)', pg_short_link_list_sql(array('4', '7')), 'a batch');
	pg_assert_contains('short_links.id IN (9)', pg_short_link_list_sql(9), 'one link');
	pg_assert_contains('short_links.id IN (0)', pg_short_link_list_sql(array()), 'none, never every link');
	pg_assert_contains("destination_type <> 'workspace_guest'", pg_short_link_list_where(), 'a guest\'s way in is not listed');
}
