<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Bind this list to …" as an Assistant operation
 * (includes/fn/designer_ai_bind.php): bind_list checked against a page's
 * list and the site's collections, what the Studio is handed to build, its
 * refusals, the card's lines, the tools find_collections and bind_list, and
 * that only the Studio applies it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

// A row of two cards (heading, text, picture, link, a table cell) and a
// widget placement.
function _designer_ai_bind_tree()
{
	$card = function ($n) {
		return array('type' => 'col', '_id' => 'sd_' . $n, 'props' => array('md' => '6'), 'children' => array(
			array('type' => 'semantic', '_id' => 'sd_' . ($n + 1), 'props' => array('tag' => 'div', 'cssClass' => 'card'), 'children' => array(
				array('type' => 'content', '_id' => 'sd_' . ($n + 2), 'props' => array('contentType' => 'heading', 'tag' => 'h5', 'text' => 'First post'), 'children' => array()),
				array('type' => 'semantic', '_id' => 'sd_' . ($n + 3), 'props' => array('tag' => 'p', 'text' => 'A few words'), 'children' => array()),
				array('type' => 'content', '_id' => 'sd_' . ($n + 4), 'props' => array('contentType' => 'image', 'src' => '/a.jpg'), 'children' => array()),
				array('type' => 'content', '_id' => 'sd_' . ($n + 5), 'props' => array('contentType' => 'link', 'text' => 'Read', 'href' => '#'), 'children' => array()),
				array('type' => 'semantic', '_id' => 'sd_' . ($n + 6), 'props' => array('tag' => 'td', 'text' => 'cell'), 'children' => array()),
			)),
		));
	};

	return pg_design_ai_tree(array(
		'type' => 'root', '_id' => 'sd_1', 'props' => array(), 'children' => array(
			array('type' => 'row', '_id' => 'sd_2', 'props' => array('gutter' => '4'), 'children' => array($card(10), $card(20))),
			array('type' => 'semantic', '_id' => 'sd_3', 'props' => array('tag' => 'div'), 'children' => array()),
			array('type' => 'loop_area', '_id' => 'sd_4', 'props' => array(), 'children' => array(
				array('type' => 'row', '_id' => 'sd_5', 'props' => array(), 'children' => array($card(30))),
			)),
		),
	));
}

function _designer_ai_bind_catalog()
{
	return array(
		'collections' => array(
			array('page_id' => 12, 'name' => 'Blog posts', 'items' => 4, 'fields' => array(
				array('name' => 'title', 'label' => 'Title', 'kind' => 'text box'),
				array('name' => 'summary', 'label' => 'Summary', 'kind' => 'text area'),
				array('name' => 'cover', 'label' => 'Cover', 'kind' => 'image'),
				array('name' => 'category', 'label' => 'Category', 'kind' => 'reference'),
			)),
			array('page_id' => 15, 'name' => 'Team', 'items' => 2, 'fields' => array(
				array('name' => 'name', 'label' => 'Name', 'kind' => 'text box'),
			)),
		),
		'standard' => array('submitted_date_and_time' => 'Date', 'form_item_view' => 'Form Item View URL', 'address_name' => 'Address Name'),
	);
}

function _designer_ai_bind_run($op)
{
	$tree = _designer_ai_bind_tree();

	return pg_design_ai_bind_list_op($tree, pg_design_ai_index($tree), $op + array('op' => 'bind_list'), _designer_ai_bind_catalog());
}

function _designer_ai_bind_good()
{
	return array(
		'node'        => 'sd_2',
		'collection'  => 'blog POSTS',
		'fields'      => array('sd_12' => 'Title', 'sd_13' => 'summary', 'sd_14' => 'cover', 'sd_15' => array('field' => 'form_item_view', 'as' => 'href')),
		'filters'     => array(array('field' => 'Category', 'operator' => 'Is Equal To', 'value' => 'news')),
		'order'       => array('field' => 'submitted_date_and_time', 'direction' => 'asc'),
		'max_results' => 6,
	);
}

function test_designer_ai_bind_list_is_an_operation_and_a_tool()
{
	pg_assert_true(in_array('bind_list', pg_design_ai_op_names(), true), 'operation listed');
	pg_assert_true(isset(pg_design_ai_ops_guide()['bind_list']), 'the guide has its line');

	foreach (array('find_collections', 'bind_list') as $name) {
		pg_assert_true(in_array($name, pg_design_ai_tool_names(), true), $name . ' is a tool');
	}

	$names = array_map(function ($t) { return $t['function']['name']; }, pg_design_ai_tools());
	pg_assert_true(in_array('bind_list', $names, true) && in_array('find_collections', $names, true), 'both offered');

	$op = pg_design_ai_tool_op('bind_list', array('page_id' => 3, 'node' => 'sd_2', 'collection' => 12, 'fields' => array('sd_12' => 'title'), 'order' => array('field' => 'title'), 'max_results' => 3, 'filters' => array()));
	pg_assert_same(array('op' => 'bind_list', 'node' => 'sd_2', 'collection' => 12, 'fields' => array('sd_12' => 'title'), 'order' => array('field' => 'title'), 'max_results' => 3), $op, 'the tool maps to the operation');
}

function test_designer_ai_bind_list_hands_the_studio_the_list_widget()
{
	$tree = _designer_ai_bind_tree();
	$r = _designer_ai_bind_run(_designer_ai_bind_good());

	pg_assert_true($r['ok'], $r['error']);
	pg_assert_same(pg_design_ai_hash($tree), pg_design_ai_hash($r['tree']), 'the tree is left as it is');
	pg_assert_same('list', $r['place']['kind']);
	pg_assert_same('sd_2', $r['place']['node']);
	pg_assert_same('sd_10', $r['place']['item'], 'the first item by default');
	pg_assert_same(12, $r['place']['collection']);
	pg_assert_same(array('sd_12' => array('text' => 'title'), 'sd_13' => array('text' => 'summary'), 'sd_14' => array('src' => 'cover'), 'sd_15' => array('href' => 'form_item_view')), $r['place']['bindings']);

	$cfg = (array) $r['place']['cfg'];
	pg_assert_same(array(array('field' => 'category', 'operator' => 'is equal to', 'value' => 'news', 'dynamic_value' => '', 'dynamic_value_attribute' => '')), $cfg['filters']);
	pg_assert_same('submitted_date_and_time', $cfg['order_by_field']);
	pg_assert_same('ASC', $cfg['order_by_direction']);
	pg_assert_same(6, $cfg['max_results']);
	pg_assert_same(1, $r['bound']['others'], 'the second card gives way');
	pg_assert_contains('bind_list: sd_2 to "Blog posts", 4 elements bound, 1 filter, by submitted_date_and_time asc, at most 6', $r['line']);

	// Another item, by id; no filter, order or cap writes none.
	$r = _designer_ai_bind_run(array('node' => 'sd_2', 'item' => 'sd_20', 'collection' => 12, 'fields' => array('sd_22' => 'title')));
	pg_assert_true($r['ok'], $r['error']);
	pg_assert_same('sd_20', $r['place']['item']);
	pg_assert_same(array(), (array) $r['place']['cfg']);
	pg_assert_same(array('sd_22' => array('text' => 'title')), $r['place']['bindings']);
}

function test_designer_ai_bind_list_refusals()
{
	$cases = array(
		'no list'         => array(array('node' => 'sd_99') + _designer_ai_bind_good(), 'no node sd_99'),
		'no items'        => array(array('node' => 'sd_3') + _designer_ai_bind_good(), 'holds no items'),
		'in a loop'       => array(array('node' => 'sd_5', 'fields' => array('sd_32' => 'title')) + _designer_ai_bind_good(), 'inside a loop_area'),
		'item not child'  => array(array('item' => 'sd_11') + _designer_ai_bind_good(), 'is not an item of sd_2'),
		'no collection'   => array(array('collection' => 'Recipes') + _designer_ai_bind_good(), 'one of Blog posts (12), Team (15)'),
		'no fields'       => array(array('fields' => array()) + _designer_ai_bind_good(), 'fields: an object'),
		'other card'      => array(array('fields' => array('sd_22' => 'title')) + _designer_ai_bind_good(), 'sd_22 is not an element of the item sd_10'),
		'unknown field'   => array(array('fields' => array('sd_12' => 'price')) + _designer_ai_bind_good(), '"price" is no field of Blog posts'),
		'table cell'      => array(array('fields' => array('sd_16' => 'title')) + _designer_ai_bind_good(), 'sd_16 (td “cell”) shows no value'),
		'card itself'     => array(array('fields' => array('sd_11' => 'title')) + _designer_ai_bind_good(), 'shows no value'),
		'picture as text' => array(array('fields' => array('sd_14' => array('field' => 'title', 'as' => 'text'))) + _designer_ai_bind_good(), 'sd_14 takes src or alt'),
		'operator'        => array(array('filters' => array(array('field' => 'title', 'operator' => 'starts with', 'value' => 'a'))) + _designer_ai_bind_good(), 'filters[0] operator'),
		'filter field'    => array(array('filters' => array(array('field' => 'price', 'value' => 'a'))) + _designer_ai_bind_good(), 'filters[0] field'),
		'order field'     => array(array('order' => 'price') + _designer_ai_bind_good(), 'order: '),
		'direction'       => array(array('order' => array('field' => 'title', 'direction' => 'up')) + _designer_ai_bind_good(), 'order direction'),
		'max'             => array(array('max_results' => 0) + _designer_ai_bind_good(), 'max_results'),
	);

	foreach ($cases as $name => $case) {
		$r = _designer_ai_bind_run($case[0]);

		pg_assert_false($r['ok'], $name . ' is refused');
		pg_assert_contains($case[1], $r['error'], $name);
	}
}

function test_designer_ai_bind_list_runs_as_an_operation_and_only_in_the_studio()
{
	pg_design_ai_bind_catalog(_designer_ai_bind_catalog());

	$ops = array(array('op' => 'bind_list') + _designer_ai_bind_good());
	// A page as it is saved: no loop area outside a widget.
	$tree = _designer_ai_bind_tree();
	array_pop($tree['children']);
	$result = pg_design_ai_apply_ops($tree, $ops);

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(1, count($result['place']), 'the Studio builds it');
	pg_assert_same('list', $result['place'][0]['kind']);
	pg_assert_same('Blog posts', $result['bound'][0]['collection']);
	pg_assert_true(pg_design_ai_place_in_studio($ops), 'applied in the Studio only');
	pg_assert_true(pg_design_ai_binds_any($ops));
	pg_assert_false(pg_design_ai_binds_any(array(array('op' => 'remove', 'node' => 'sd_3'))));
}

function test_designer_ai_bind_list_card_lines()
{
	$r = _designer_ai_bind_run(_designer_ai_bind_good());
	$lines = pg_design_ai_bind_present(array($r['bound']));

	pg_assert_same('List bound to “Blog posts”', $lines[0]['line']);
	pg_assert_same(array('label' => 'heading “First post”', 'value' => 'Title'), $lines[0]['values'][0]);
	pg_assert_same(array('label' => 'link “Read”', 'value' => 'Form Item View URL'), $lines[0]['values'][3]);
	pg_assert_same('Only records whose Category is equal to “news”', $lines[1]['line']);
	pg_assert_same('Ordered by Date, ascending', $lines[2]['line']);
	pg_assert_same('At most 6 records', $lines[3]['line']);
	pg_assert_same('The 1 other item gives way to the records.', $lines[4]['line']);
}

function test_designer_ai_find_collections()
{
	$all = pg_design_ai_find_collections_in('', _designer_ai_bind_catalog());

	pg_assert_same(2, count($all['collections']));
	pg_assert_same(array('collection' => 12, 'name' => 'Blog posts', 'records' => 4,
		'fields' => array('title (Title, text box)', 'summary (Summary, text area)', 'cover (Cover, image)', 'category (Category, reference)')), $all['collections'][0]);
	pg_assert_same(array('submitted_date_and_time (Date)', 'form_item_view (Form Item View URL)', 'address_name (Address Name)'), $all['own_fields']);

	$some = pg_design_ai_find_collections_in('BLOG', _designer_ai_bind_catalog());
	pg_assert_same(array('Blog posts'), array_map(function ($c) { return $c['name']; }, $some['collections']));
}

// The Studio's layout of the widget a bound list becomes
// (_swBoundListTree() in style_designer.src.js): the list with one loop area
// holding a copy of the item, its elements bound, every id new; the page's
// own list untouched.
function test_designer_ai_bind_list_studio_layout()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, "\n    function _swBoundListTree(");
	pg_assert_true($from !== false, 'the designer has _swBoundListTree()');
	$to = strpos($source, "\n    }\n", $from + 1);
	$list = array('_id' => 'sd_2', 'type' => 'row', 'props' => array('gutter' => '4'), 'children' => array(
		array('_id' => 'sd_10', 'type' => 'col', 'props' => array(), 'children' => array(
			array('_id' => 'sd_12', 'type' => 'content', 'props' => array('contentType' => 'heading', 'text' => 'First', '_bindings' => array('alt' => 'x')), 'children' => array()),
			array('_id' => 'sd_14', 'type' => 'content', 'props' => array('contentType' => 'image'), 'children' => array()),
		)),
		array('_id' => 'sd_20', 'type' => 'col', 'props' => array(), 'children' => array()),
	));
	$script = 'var n = 100; function gid() { return "sd_" + (++n); }'
		. 'function cloneTree(x) { return JSON.parse(JSON.stringify(x)); }'
		. 'function createNode(type, props, children) { return { _id: gid(), type: type, props: props || {}, children: children || [] }; }'
		. substr($source, $from, $to + 7 - $from)
		. 'var list = ' . json_encode($list) . ', before = JSON.stringify(list);'
		. 'var t = _swBoundListTree(list, "sd_10", { sd_12: { text: "title" }, sd_14: { src: "cover" } });'
		. 'console.log(JSON.stringify({ t: t, kept: JSON.stringify(list) === before, none: _swBoundListTree(list, "sd_12", {}) }));';
	$file = tempnam(sys_get_temp_dir(), 'pgbindlist');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$r = json_decode(implode("\n", $out), true);

	pg_assert_same(0, $code, implode("\n", $out));
	pg_assert_true($r['kept'], 'the page\'s list is left as it is');
	pg_assert_same(null, $r['none'], 'an element that is no item');

	$shell = $r['t']['children'][0];
	pg_assert_same('root', $r['t']['type']);
	pg_assert_same(array('row', array('gutter' => '4')), array($shell['type'], $shell['props']), 'the list itself');
	pg_assert_same(1, count($shell['children']), 'one loop area');
	pg_assert_same('loop_area', $shell['children'][0]['type']);

	$item = $shell['children'][0]['children'][0];
	pg_assert_same(array('alt' => 'x', 'text' => 'title'), $item['children'][0]['props']['_bindings'], 'bound, as the panel binds');
	pg_assert_same(array('src' => 'cover'), $item['children'][1]['props']['_bindings']);

	$ids = array();
	array_walk_recursive($r['t'], function ($v, $k) use (&$ids) {
		if ($k === '_id') {
			$ids[] = $v;
		}
	});
	pg_assert_same(array(), array_values(array_intersect($ids, array('sd_2', 'sd_10', 'sd_12', 'sd_14'))), 'every id new');
}
