<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Select all in a list table driver list stands for the rows the list
 * counted: a row made while the list was open is in neither the count on the
 * bar nor the action, also in a list that cannot say when a row was made
 * (contacts, products, pages), which is held to the highest id counted.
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
require_once(__DIR__ . '/list_table_js_test.php');

function test_list_selection_counted_stops_at_the_highest_id()
{
	$source = pg_list_table_source(array('list' => 'items', 'id' => 'item.id', 'from' => 'item'));
	$selection = pg_list_table_selection_parse(array('condition' => array(), 'as_of' => 1000, 'up_to' => 41), 2000);

	pg_assert_same(41, $selection['up_to'] ?? null);
	pg_assert_same(array('sql' => '(item.id <= ?)', 'params' => array(41)), pg_list_table_selection_where($source, $selection));

	$dated = pg_list_table_source(array('list' => 'items', 'id' => 'item.id', 'from' => 'item', 'created' => 'item.made'));
	pg_assert_same(array('sql' => '(item.made <= ?)', 'params' => array(1000)), pg_list_table_selection_where($dated, $selection), 'a creation time is the exact rule');

	foreach (array(null, '', 'x', -3, 0, array(5)) as $up_to) {
		pg_assert_false(array_key_exists('up_to', pg_list_table_selection_parse(array('condition' => array(), 'as_of' => 1000, 'up_to' => $up_to), 2000)), 'no id: as before');
	}
}

function test_list_selection_counted_is_handed_to_the_browser()
{
	$source = pg_list_table_source(array('list' => 'items', 'id' => 'item.id', 'from' => 'item'));
	$page = array('rows' => array(), 'next' => null, 'total' => 3, 'restarted' => false, 'counted' => 1700000000, 'newest' => 41);
	$answer = pg_list_table_answer($page, $source['columns']);

	pg_assert_same(1700000000, $answer['now'] ?? null);
	pg_assert_same(41, $answer['newest'] ?? null);

	$html = pg_list_table_html($source, $page, 'Items');
	pg_assert_contains(' data-pg-list-now="1700000000"', $html);
	pg_assert_contains(' data-pg-list-newest="41"', $html);
}

function test_list_selection_counted_in_the_browser()
{
	$result = list_table_js_test_node(<<<'JS'
var out = {};
var list = { browser: false, counted: 1700000000.9, newest: 41, total: 3, selection: new T.Selection(),
    replace: function (change) { change.call(this.selection); } };
T.Driver.prototype.selectAll.call(list);
out.payload = list.selection.payload({ search: '' });
var copy = new T.Selection();
copy.restore(list.selection.snapshot());
out.undone = copy.payload({ search: '' });
copy.only('7');
out.one = copy.payload({});
console.log(JSON.stringify(out));
JS
	);

	if ($result === null) {
		return;
	}

	$payload = array('condition' => array('search' => ''), 'except' => array(), 'as_of' => 1700000000, 'up_to' => 41);

	pg_assert_same($payload, $result['payload'], 'the moment of the count, not of the press');
	pg_assert_same($payload, $result['undone'], 'the undo brings the same rows back');
	pg_assert_same(array('ids' => array('7')), $result['one']);
}
