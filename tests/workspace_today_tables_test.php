<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Today's "My tables" card: the Data tables the person opened
 * last, kept in the browser by the table's page (assets/js/pg_wtable_head.js),
 * sent with the ws_home call and answered by ws_home_tables()
 * (includes/workspace/home.php) for the ones the person still reaches; drawn
 * by homeTables() in assets/js/workspace.js as dashboard tiles.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// The body of one method of the channel screen in workspace.js, or ''.
function workspace_today_tables_test_method($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/\n        ' . preg_quote($name, '/') . ': function \([^)]*\) \{\n(.*?)\n        \},\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_today_table_ids_kept_whole_and_six_at_most()
{
	pg_assert_same(array(4, 9, 2), ws_home_table_ids(array('4', 9, '2')), 'ids in the order sent, as numbers');
	pg_assert_same(array(4, 2), ws_home_table_ids(array(4, 4, '0', -3, 'x', null, array(5), 2.5, '2')), 'repeats, zero, negatives and what is no whole number are left out');
	pg_assert_same(array(1, 2, 3, 4, 5, 6), ws_home_table_ids(array(1, 2, 3, 4, 5, 6, 7, 8)), 'six at most');
	pg_assert_same(array(), ws_home_table_ids('3,4'), 'only a list is read');
	pg_assert_same(array(), ws_home_table_ids(null), 'nothing sent, nothing read');
}

function test_workspace_today_table_tile_shape()
{
	pg_assert_same(
		array('id' => 7, 'name' => 'Leads', 'rows' => 12),
		ws_home_table_present(array('id' => '7', 'name' => 'Leads', 'row_count' => '12', 'user_id' => '3', 'access' => 'owner')),
		'id, name and row count; nothing else of the row leaves'
	);
}

function test_workspace_today_tables_card_wired()
{
	$home = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/home.php');
	pg_assert_contains("ws_wtable_for(\$viewer, \$id, 'view')", $home, 'only a table the person still reaches is named');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	pg_assert_contains("ws_home(\$viewer, \$request['tables'] ?? array())", $actions, 'the call hands the kept ids over');

	$draw = workspace_today_tables_test_method('drawHome');
	pg_assert_contains('if (data.tables && data.tables.length) {', $draw, 'the card stands only when there is a table to show');
	pg_assert_contains('grid.appendChild(self.homeTables(data));', $draw, 'the card is drawn in the grid');

	$tables = workspace_today_tables_test_method('homeTables');
	pg_assert_contains("todayCard('tables', t('home_tables'), 'bi-table', 'S', 'general', CFG.urls.wtables, t('home_tables_all'))", $tables, 'the card frame with the way to the Data list');
	pg_assert_contains("el('ul', 'pg-dash-tiles ws-today-table-tiles')", $tables, 'the tables are dashboard tiles');
	pg_assert_contains("el('a', 'pg-dash-tile ws-today-table-tile')", $tables, 'each tile opens its table');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_contains("api('ws_home', { tables: homeTablesKept() })", $source, 'Today sends the kept ids');
	pg_assert_contains("'ws-wt-recent:'", $source, 'Today reads the list the table page keeps');

	$head = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_wtable_head.js');
	pg_assert_contains("'ws-wt-recent:'", $head, 'the table page keeps the list under the same key');
	pg_assert_contains('.slice(0, 6)', $head, 'six kept');

	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/ws_today.src.css');
	pg_assert_contains('── My tables ', $css, 'the card has its section');
}
