<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the pure parts of the list_table_export action ("Export this view
 * to Excel" on a server list, includes/panel/lists.php): the request read
 * from the hidden form, the selection joined to the list's own condition,
 * the row limit, the walk of the batches, the button and the action's row.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');

// A server list on the driver: pages with a name and a status.
function list_view_export_action_test_source(array $spec = array())
{
	return pg_list_table_source($spec + array(
		'list' => 'view_pages',
		'columns' => array(
			'name' => array('heading' => 'Name', 'sort' => 'page_name'),
			'status' => array('heading' => 'Status', 'sort' => 'page_status'),
		),
		'from' => 'page',
		'where' => 'page_folder IN (?)',
		'params' => array(4),
		'id' => 'page_id',
		'created' => 'page_timestamp',
	));
}

function test_list_view_export_request_from_the_form()
{
	$asked = pg_list_view_export_request(array(
		'list' => 'view_pages',
		'params' => '{"folder":"7"}',
		'sort' => 'name:asc',
		'search' => 'blue',
		'columns' => '["status","name"]',
		'selection' => '',
		'title' => "  All   Pages\n",
	), 1000);

	pg_assert_same('view_pages', $asked['list']);
	pg_assert_same(array('folder' => '7'), $asked['params'], 'the parameters decoded from the form');
	pg_assert_same(array('status', 'name'), $asked['columns'], 'the shown columns decoded');
	pg_assert_same('blue', $asked['search']);
	pg_assert_same('name:asc', $asked['sort']);
	pg_assert_same(null, $asked['selection'], 'no selection: the whole view');
	pg_assert_same('All Pages', $asked['title'], 'the title as plain text');

	$body = pg_list_view_export_request(array('list' => 'view_pages', 'params' => array('folder' => '7'), 'columns' => array('name')), 1000);

	pg_assert_same(array('folder' => '7'), $body['params'], 'a JSON body sends the values themselves');
	pg_assert_same(array('name'), $body['columns']);
	pg_assert_same('name,status', pg_list_view_export_request(array('list' => 'view_pages', 'columns' => 'name,status'), 1000)['columns'], 'a comma list kept for the columns');
}

function test_list_view_export_request_refused()
{
	pg_assert_same(null, pg_list_view_export_request(array(), 1000), 'no list');
	pg_assert_same(null, pg_list_view_export_request(array('list' => array('x')), 1000), 'a list that is no name');
	pg_assert_same(null, pg_list_view_export_request(array('list' => 'view_pages', 'params' => '"x"'), 1000), 'parameters that are no object');
	pg_assert_same(null, pg_list_view_export_request(array('list' => 'view_pages', 'selection' => '{"nothing":1}'), 1000), 'a selection that cannot be read is no whole view');
	pg_assert_same(null, pg_list_view_export_request(array('list' => 'view_pages', 'selection' => 'not json'), 1000), 'a selection that is no JSON');
}

function test_list_view_export_request_selection()
{
	$ids = pg_list_view_export_request(array('list' => 'view_pages', 'params' => '{"folder":"7"}', 'search' => 'blue', 'selection' => '{"ids":["3","9"]}'), 1000);

	pg_assert_same(array('mode' => 'ids', 'ids' => array(3, 9)), $ids['selection'], 'rows picked one by one');
	pg_assert_same(array('folder' => '7'), $ids['params'], 'the list parameters kept');

	$all = pg_list_view_export_request(array(
		'list' => 'view_pages',
		'params' => '{"folder":"7"}',
		'search' => 'red',
		'selection' => '{"condition":{"search":"blue","params":{"folder":"2"}},"except":[5],"as_of":2000}',
	), 1000);

	pg_assert_same('condition', $all['selection']['mode']);
	pg_assert_same(array('folder' => '2'), $all['params'], 'a whole-list selection brings its parameters');
	pg_assert_same('blue', $all['search'], 'and its search');
	pg_assert_same(1000, $all['selection']['as_of'], 'its moment held to now');
}

function test_list_view_export_scope_joins_the_selection()
{
	$source = list_view_export_action_test_source();

	$none = pg_list_view_export_scope($source, null, 'blue shirt');
	pg_assert_same($source, $none['source'], 'no selection: the list as it is');
	pg_assert_same(array('blue', 'shirt'), $none['terms'], 'and the search words');

	$ids = pg_list_view_export_scope($source, array('mode' => 'ids', 'ids' => array(3, 9)), 'blue');
	pg_assert_same('(page_folder IN (?)) AND page_id IN (?, ?)', $ids['source']['where'], 'the rights first, then the ids');
	pg_assert_same(array(4, 3, 9), $ids['source']['params'], 'their values in that order');
	pg_assert_same(array(), $ids['terms'], 'picked rows are those rows, whatever the search');

	$nothing = pg_list_view_export_scope($source, array('mode' => 'ids', 'ids' => array()), '');
	pg_assert_same('(page_folder IN (?)) AND (1 = 0)', $nothing['source']['where'], 'an empty pick is no row, never the whole list');

	$all = pg_list_view_export_scope($source, array('mode' => 'condition', 'search' => '', 'params' => array(), 'except' => array(5), 'as_of' => 1000), '');
	pg_assert_same('(page_folder IN (?)) AND page_id NOT IN (?) AND (page_timestamp <= ?)', $all['source']['where'], 'the whole list less its exceptions, up to its moment');
	pg_assert_same(array(4, 5, 1000), $all['source']['params']);
}

function test_list_view_export_row_limit()
{
	pg_assert_same(100000, pg_list_view_export_max_rows());
	pg_assert_same(1000, pg_list_view_export_batch(), 'the walk reads 1,000 rows a batch');
	pg_assert_same(100, pg_list_table_batch(), 'the screen keeps its batch of 100');
	pg_assert_same(null, pg_list_view_export_too_many(100000, 100000), 'the limit itself fits');
	pg_assert_same(null, pg_list_view_export_too_many(0, 100000), 'an empty view fits');

	$refusal = pg_list_view_export_too_many(100001, 100000);

	pg_assert_true(is_string($refusal) && ($refusal !== ''), 'one row more is refused');
	pg_assert_contains('100,001', $refusal, 'the refusal names the count');
	pg_assert_contains('100,000', $refusal, 'and the limit');
}

function test_list_view_export_walk_of_one_batch()
{
	$source = list_view_export_action_test_source();
	$first = array('rows' => array(array('id' => 1), array('id' => 2)), 'next' => null, 'total' => 2);
	$read = 0;
	$ids = array();

	foreach (pg_list_view_export_rows($source, array(), $first, 1000, 10, $read) as $row) {
		$ids[] = $row['id'];
	}

	pg_assert_same(array(1, 2), $ids, 'the first batch handed out in its order');
	pg_assert_same(2, $read, 'the rows read counted');

	$thrown = false;

	try {
		foreach (pg_list_view_export_rows($source, array(), $first, 1000, 1, $read) as $row) {
			// Read until the limit stops it.
		}
	} catch (RuntimeException $e) {
		$thrown = true;
	}

	pg_assert_true($thrown, 'more rows than the limit stop the walk, never a short file');
}

function test_list_view_export_button_on_server_lists_only()
{
	$page = array('rows' => array(), 'next' => null, 'total' => 0);
	$server = pg_list_table_html(list_view_export_action_test_source(), $page, 'Pages');
	$browser = pg_list_table_html(list_view_export_action_test_source(array('all' => true)), $page, 'Pages');
	$unknown = pg_list_table_html(list_view_export_action_test_source(array('list' => 'nowhere')), $page, 'Pages');

	pg_assert_same(class_exists('ZipArchive'), strpos($server, 'pg-list-table-export') !== false, 'a server list has the button where PHP writes workbooks');
	pg_assert_false(strpos($browser, 'pg-list-table-export') !== false, 'a list printed whole waits for its own step');
	pg_assert_false(strpos($unknown, 'pg-list-table-export') !== false, 'a list the action does not know has none');

	if (class_exists('ZipArchive')) {
		pg_assert_true(strpos($server, 'pg-list-table-export') < strpos($server, 'pg-list-table-columns'), 'before the columns menu');
		pg_assert_contains('bi-file-earmark-excel', $server);
	}
}

function test_list_view_export_action_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

	$entry = pg_panel_action('list_table_export');

	pg_assert_true(is_array($entry), 'the action is listed');
	pg_assert_same('lists.php', $entry['file']);
	pg_assert_same('pg_panel_list_table_export', $entry['handler']);
	pg_assert_false($entry['exempt'], 'behind the general gate');
	pg_assert_true(!empty($entry['any_role']), 'every signed-in role; the list decides');
	pg_assert_true($entry['token'], 'the form token checked');
	pg_assert_false($entry['write'], 'it changes nothing');
}
