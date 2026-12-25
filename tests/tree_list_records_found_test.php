<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the records only a list "Records that point at the record"
 * leads to (includes/fn/widgets_lists_tree_reach.php): which lists of a
 * design count, how far they are followed, and that sitemap.xml and the site
 * search ask the same reader. The reads need a database; what they fill is
 * given here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_tree_reach.php');

function _tree_reach_node($type, $props = array(), $children = array())
{
	return array('type' => $type, 'props' => $props, 'children' => $children);
}

function _tree_reach_list($arg, $children = array(), $props = array())
{
	$children[] = _tree_reach_node('semantic', array('tag' => 'a', '_bindings' => array('href' => '__record_url')));
	return _tree_reach_node('loop_area', $props + array('source' => 'form_record.children', 'sourceArg' => $arg), $children);
}

function _tree_reach_when($token, $op = 'not_empty', $value = '')
{
	return array('tag' => 'div', '_bindings' => array('show_if' => $token), '_bindParams' => array('show_if' => array('op' => $op, 'value' => $value)));
}

// A form 5 of categories: 1 and 2 on top, 3 and 4 under 1, 5 under 3, 6
// under 5, 7 under 6, 8 under 7; 9 and 10 name each other, 9 also 2; 11
// names itself.
function _tree_reach_state()
{
	$names = array(1 => 'account', 2 => 'billing', 3 => 'signin', 4 => 'profile', 5 => 'password', 6 => 'reset', 7 => 'mail', 8 => 'spam', 9 => 'one', 10 => 'two', 11 => 'self');
	$parents = array(3 => 'account', 4 => 'C1', 5 => 'signin', 6 => 'password', 7 => 'reset', 8 => 'mail', 9 => 'billing, two', 10 => 'one', 11 => 'self');
	$records = array();
	foreach ($names as $id => $name) {
		$records[$id] = array('form' => 5, 'id' => $id, 'reference_code' => 'C' . $id, 'address_name' => $name, 'title' => ucfirst($name));
	}
	$index = array();
	foreach ($parents as $id => $ref) {
		foreach (pg_coll_ref_codes($ref) as $name) $index[$name][$id] = $id;
	}
	return array('records' => $records, 'titles' => true, 'fields' => array(5 => array('parent' => array(70))), 'indexes' => array(70 => $index), 'values' => array(), 'drawn' => array());
}

function _tree_reach_drawn($nodes, $groups, $values = array())
{
	$reach = _tree_reach_state();
	$reach['values'] = $values;
	_pg_sw_tree_reach_walk($reach, pg_sw_tree_reach_lists($nodes), $groups);
	$drawn = array_values($reach['drawn']);
	sort($drawn);
	return $drawn;
}

function test_tree_reach_lists_of_a_design()
{
	$lists = pg_sw_tree_reach_lists(array(_tree_reach_node('root', array(), array(
		_tree_reach_node('semantic', array('tag' => 'ul'), array(_tree_reach_list('parent', array(_tree_reach_list('category', array(), array('limit' => 5, 'order' => 'az')))))),
		_tree_reach_node('loop_area', array('source' => 'form_record.crumbs', 'sourceArg' => 'parent'), array(_tree_reach_node('content'))),
		_tree_reach_node('loop_area', array('source' => 'form_record.children'), array(_tree_reach_node('content'))),
		_tree_reach_node('loop_area', array('source' => 'form_record.children', 'sourceArg' => 'parent')),
		_tree_reach_node('semantic', _tree_reach_when('status', 'eq', ''), array(_tree_reach_list('hidden'))),
	))));
	pg_assert_same(1, count($lists), 'not the path, a list without its field, an empty row or a node whose condition cannot be read');
	pg_assert_same('parent', $lists[0]['arg']);
	pg_assert_same(array('category', 5, 'az'), array($lists[0]['nodes'][0]['arg'], $lists[0]['nodes'][0]['limit'], $lists[0]['nodes'][0]['order']), 'the list in its row');
	pg_assert_true(pg_sw_tree_reach_reads_titles($lists), 'a cut order by title reads titles');
	pg_assert_false(pg_sw_tree_reach_reads_titles(pg_sw_tree_reach_lists(array(_tree_reach_list('parent', array(), array('order' => 'az'))))), 'an order that cuts nothing does not');
}

function test_tree_reach_every_level_drawn()
{
	$one = array(array(array('id' => 1)));
	pg_assert_same(array(3, 4), _tree_reach_drawn(array(_tree_reach_list('parent')), $one), 'the first level, by name and by code');
	pg_assert_same(array(3, 4, 5), _tree_reach_drawn(array(_tree_reach_list('parent', array(_tree_reach_list('parent')))), $one), 'the list in its row');
	$deep = _tree_reach_list('parent');
	for ($i = 0; $i < 5; $i++) $deep = _tree_reach_list('parent', array($deep));
	pg_assert_same(array(3, 4, 5, 6, 7), _tree_reach_drawn(array($deep), $one), 'four levels, as a page draws them');
}

function test_tree_reach_circles_end()
{
	$deep = _tree_reach_list('parent', array(_tree_reach_list('parent', array(_tree_reach_list('parent')))));
	pg_assert_same(array(9, 10), _tree_reach_drawn(array($deep), array(array(array('id' => 2)))), 'two that name each other are found once each');
	pg_assert_same(array(), _tree_reach_drawn(array($deep), array(array(array('id' => 11)))), 'a record is never its own child');
}

function test_tree_reach_limits()
{
	$one = array(array(array('id' => 1)));
	pg_assert_same(array(3, 5), _tree_reach_drawn(array(_tree_reach_list('parent', array(_tree_reach_list('parent')), array('limit' => 1))), $one), 'the first row alone');
	pg_assert_same(array(4), _tree_reach_drawn(array(_tree_reach_list('parent', array(_tree_reach_list('parent')), array('limit' => 1, 'order' => 'az'))), $one), 'by title, and nothing under a row not drawn');

	// What one page reads together is cut together.
	$records = array(1 => array('reference_code' => 'A', 'address_name' => ''), 2 => array('reference_code' => 'B', 'address_name' => ''));
	$index = array('A' => array(12 => 12, 14 => 14), 'B' => array(11 => 11, 13 => 13));
	pg_assert_same(array(2 => array(11 => 11), 1 => array(12 => 12)), array_reverse(pg_sw_tree_reach_children(array(1, 2), $records, array($index), 2), true));
	pg_assert_same(array(1 => array(12 => 12, 14 => 14)), pg_sw_tree_reach_children(array(1), $records, array($index), 2));
}

function test_tree_reach_conditions()
{
	$box = array(_tree_reach_node('semantic', _tree_reach_when('kind', 'eq', 'guide'), array(_tree_reach_list('parent'))));
	$one = array(array(array('id' => 1)));
	pg_assert_same(array(3, 4), _tree_reach_drawn($box, $one, array(1 => array('kind' => array('data' => 'Guide', 'type' => 'text box')))), 'the record\'s field holds');
	pg_assert_same(array(), _tree_reach_drawn($box, $one, array(1 => array('kind' => array('data' => 'News', 'type' => 'text box')))), 'it does not');
	pg_assert_same(array(), _tree_reach_drawn($box, $one), 'an empty field');

	$views = array(_tree_reach_node('semantic', _tree_reach_when('number_of_views', 'gt', '5'), array(_tree_reach_list('parent'))));
	pg_assert_same(array(), _tree_reach_drawn($views, $one), 'a value not known here: left out');
	$date = array(_tree_reach_node('semantic', _tree_reach_when('day', 'contains', '20'), array(_tree_reach_list('parent'))));
	pg_assert_same(array(), _tree_reach_drawn($date, $one, array(1 => array('day' => array('data' => '2026-01-01', 'type' => 'date')))), 'a date as the page writes it is not known');

	$cond = array(array('join' => 'any', 'conds' => array(array('token' => 'x', 'op' => 'not_empty', 'operand' => ''), array('token' => 'y', 'op' => 'not_empty', 'operand' => ''))));
	pg_assert_true(pg_sw_tree_reach_holds($cond, function ($token) { return ($token === 'y') ? 'yes' : null; }), 'any: one known to hold is enough');
	pg_assert_false(pg_sw_tree_reach_holds($cond, function () { return null; }));
}

function test_tree_reach_parts_outside_the_view()
{
	$part = _tree_reach_node('semantic', array('tag' => 'aside', 'partOf' => 12), array(_tree_reach_list('category')));
	$form = _tree_reach_node('semantic', array('tag' => 'form', 'partOf' => 12), array(_tree_reach_list('category')));
	$found = pg_sw_tree_reach_parts(_tree_reach_node('root', array(), array(_tree_reach_node('row', array(), array($part)), $form)));
	pg_assert_same(array(12), array_keys($found));
	pg_assert_same(1, count($found[12]), 'a part that sends something is not drawn');
	pg_assert_same('category', pg_sw_tree_reach_lists($found[12])[0]['arg']);
}

function test_tree_reach_search_hosts()
{
	$page = array('page_id' => 9, 'page_name' => 'help', 'page_title' => 'Help', 'page_folder' => 3);
	$hosts = pg_search_index_tree_hosts(array(
		array('page' => $page, 'page_id' => 9, 'form' => 5, 'list' => array('detail_page_id' => 9), 'view' => array()),
		array('page' => $page, 'page_id' => 9, 'form' => 5, 'list' => array(), 'view' => array(), 'ids' => array(4, 7)),
	));
	pg_assert_same(1, count($hosts), 'the lists are the page loop\'s own');
	pg_assert_same(3, $hosts[0]['page']['folder_id'], 'filed in the record page\'s folder');
	pg_assert_same(array(array('custom_form_page_id' => 5, 'detail_page_id' => 9, 'record_ids' => array(4, 7))), $hosts[0]['lists']);
	pg_assert_same(array(9), pg_search_index_host_pages($hosts[0]), 'a skipped host keeps its rows');
	pg_assert_same(' AND (forms.id IN (0, 4, 7))', pg_search_record_ids_sql(array(4, '7')));
	pg_assert_same(' AND (forms.id IN (0))', pg_search_record_ids_sql(array()), 'none is none, never all');
}

// One reader for both; a page that is closed, in the bin or a draft adds
// nothing, and no query stands in a loop over records.
function test_tree_reach_one_reader()
{
	pg_assert_contains('pg_sw_tree_reach($listed_standard_pages, $indexable_pages, $record_lists)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_sitemap_info.php'));
	pg_assert_contains('pg_sw_tree_reach($pages, $pages, $lists)', pg_test_function_source('pg_search_open_lists'));
	$index = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/update_search_index.php');
	pg_assert_same(2, substr_count($index, 'array_merge($designer_hosts, $search_index_tree_hosts())'), 'the full pass and the quick one');
	pg_assert_contains("pg_search_record_ids_sql(\$list_cfg['record_ids'])", $index);

	$reader = pg_test_function_source('pg_sw_tree_reach');
	foreach (array('pg_page_off_site_folder_ids()', "=== 'public'", 'pg_sw_form_widget_public($cfg)', 'pg_sw_filters_compare_viewer(') as $needle) {
		pg_assert_contains($needle, $reader);
	}
	pg_assert_same(false, strpos(pg_test_function_source('_pg_sw_tree_reach_walk'), 'db_'));
}

// A page may carry two lists (categories, then articles): each is read.
function test_sitemap_reads_every_list_of_a_page()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_sitemap_info.php');
	pg_assert_contains('pg_sitemap_list_widgets($list_type, $listed_standard_pages)', $source);
	pg_assert_same(false, strpos($source, 'pg_sw_page_widget($host_id, $list_type)'));
}
