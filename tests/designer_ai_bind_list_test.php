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

require_once(__DIR__ . '/helpers/source_reader.php');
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
	pg_assert_same(array('label' => 'Heading “First post”', 'value' => 'Title'), $lines[0]['values'][0]);
	pg_assert_same(array('label' => 'Link “Read”', 'value' => 'Form Item View URL'), $lines[0]['values'][3]);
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

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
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

// The catalogue with a detail page for Blog posts and more of the record's
// own fields.
function _designer_ai_bind_catalog_more()
{
	$catalog = _designer_ai_bind_catalog();
	$catalog['collections'][0]['detail'] = array(array('page_id' => 40, 'name' => 'Post'), array('page_id' => 41, 'name' => 'Post (old)'));
	$catalog['standard'] += array('submitted_form_id' => 'Submitted Form ID', 'last_modified_date_and_time' => 'Last Modified', 'number_of_views' => 'Views');

	return $catalog;
}

function _designer_ai_bind_run_more($op, $catalog = null)
{
	$tree = _designer_ai_bind_tree();

	return pg_design_ai_bind_list_op($tree, pg_design_ai_index($tree), $op + array('op' => 'bind_list'), $catalog ?: _designer_ai_bind_catalog_more());
}

// A field is found by its exact name before another field's label: "name"
// is the field named name, not the one labelled "Name".
function test_designer_ai_bind_list_field_name_before_label()
{
	$catalog = _designer_ai_bind_catalog_more();
	$catalog['collections'][0]['fields'] = array(
		array('name' => 'title', 'label' => 'Name', 'kind' => 'text box'),
		array('name' => 'name', 'label' => 'Author', 'kind' => 'text box'),
	);
	$r = _designer_ai_bind_run_more(array('node' => 'sd_2', 'collection' => 12, 'fields' => array('sd_12' => 'name', 'sd_13' => 'NAME')), $catalog);

	pg_assert_true($r['ok'], $r['error']);
	pg_assert_same(array('sd_12' => array('text' => 'name'), 'sd_13' => array('text' => 'name')), $r['place']['bindings'], 'the name wins over a label');

	$r = _designer_ai_bind_run_more(array('node' => 'sd_2', 'collection' => 12, 'fields' => array('sd_12' => 'author', 'sd_13' => 'Submitted_Date_And_Time')), $catalog);
	pg_assert_true($r['ok'], $r['error']);
	pg_assert_same(array('sd_12' => array('text' => 'name'), 'sd_13' => array('text' => 'submitted_date_and_time')), $r['place']['bindings'], 'a label, and a record\'s own field in any case');
}

// A link to the record opens the collection's detail page: the widget is
// handed it, and the card names it; with none the card says the links open
// nothing yet.
function test_designer_ai_bind_list_record_link_has_a_detail_page()
{
	$r = _designer_ai_bind_run_more(_designer_ai_bind_good());

	pg_assert_true($r['ok'], $r['error']);
	pg_assert_same(40, ((array) $r['place']['cfg'])['detail_page_id'], 'the first detail page');
	pg_assert_same('Post', $r['bound']['detail']);
	$lines = pg_design_ai_bind_present(array($r['bound']));
	pg_assert_same('Links open the record on the page “Post”', $lines[count($lines) - 1]['line']);

	// No link to the record: no detail page is handed over.
	$r = _designer_ai_bind_run_more(array('node' => 'sd_2', 'collection' => 12, 'fields' => array('sd_12' => 'title')));
	pg_assert_false(isset(((array) $r['place']['cfg'])['detail_page_id']), 'no detail page without a record link');
	pg_assert_false(isset($r['bound']['detail']), 'nothing on the card');

	// A collection no page shows.
	$r = _designer_ai_bind_run(_designer_ai_bind_good());
	pg_assert_true($r['ok'], $r['error']);
	pg_assert_false(isset(((array) $r['place']['cfg'])['detail_page_id']));
	$lines = pg_design_ai_bind_present(array($r['bound']));
	pg_assert_same('No page shows these records yet: the links open nothing until a detail page is chosen in the list\'s settings.', $lines[count($lines) - 1]['line']);
}

// Only a field the list can order by is taken as the order: a form field,
// the date or the record's number; a counter only with a detail page.
function test_designer_ai_bind_list_order_the_list_can_read()
{
	foreach (array('last_modified_date_and_time', 'address_name', 'form_item_view') as $field) {
		$r = _designer_ai_bind_run_more(array('order' => array('field' => $field, 'direction' => 'asc')) + _designer_ai_bind_good());
		pg_assert_false($r['ok'], $field . ' gives no order');
		pg_assert_contains('order: a list cannot be ordered by ' . $field, $r['error']);
	}

	$r = _designer_ai_bind_run_more(array('order' => array('field' => 'submitted_form_id', 'direction' => 'asc')) + _designer_ai_bind_good());
	pg_assert_true($r['ok'], $r['error']);

	// The views are counted on the detail page.
	$r = _designer_ai_bind_run_more(array('order' => array('field' => 'number_of_views'), 'fields' => array('sd_12' => 'title')) + _designer_ai_bind_good());
	pg_assert_true($r['ok'], $r['error']);
	pg_assert_same(40, ((array) $r['place']['cfg'])['detail_page_id'], 'the counter reads the detail page');

	// The star rating is an order, never a field to show.
	$r = _designer_ai_bind_run_more(array('order' => 'comment_rating_average', 'fields' => array('sd_12' => 'title')) + _designer_ai_bind_good());
	pg_assert_true($r['ok'], $r['error']);
	pg_assert_same('comment_rating_average', ((array) $r['place']['cfg'])['order_by_field']);
	pg_assert_same(array_values(array_diff(pg_sw_form_order_counters(), array('recent_views'))), pg_design_ai_bind_orderable()['counted'], 'one list of statistics');
	$r = _designer_ai_bind_run_more(array('fields' => array('sd_12' => 'comment_rating_average')) + _designer_ai_bind_good());
	pg_assert_false($r['ok'], 'no field to show');

	$catalog = _designer_ai_bind_catalog_more();
	unset($catalog['collections'][0]['detail']);
	$r = _designer_ai_bind_run_more(array('order' => array('field' => 'number_of_views')) + _designer_ai_bind_good(), $catalog);
	pg_assert_false($r['ok'], 'no detail page, no counter');
	pg_assert_contains('order: number_of_views is counted on a detail page', $r['error']);
}

// A filter on a record's own field with nothing to compare would close the
// list: it is refused.
function test_designer_ai_bind_list_filter_the_list_can_read()
{
	foreach (array('form_item_view', 'submitted_form_id') as $field) {
		$r = _designer_ai_bind_run_more(array('filters' => array(array('field' => $field, 'value' => '3'))) + _designer_ai_bind_good());
		pg_assert_false($r['ok'], $field . ' is not filtered');
		pg_assert_contains('filters[0] field: a list cannot be filtered by ' . $field, $r['error']);
	}

	$r = _designer_ai_bind_run_more(array('filters' => array(array('field' => 'address_name', 'value' => 'x'))) + _designer_ai_bind_good());
	pg_assert_true($r['ok'], $r['error']);
}

// The card names each element in the person's language, by what it is.
function test_designer_ai_bind_list_card_names_translated()
{
	$r = _designer_ai_bind_run(_designer_ai_bind_good());
	$values = pg_design_ai_bind_present(array($r['bound']))[0]['values'];

	pg_assert_same(array('Heading “First post”', 'Paragraph “A few words”', 'Image', 'Link “Read”'), array_column($values, 'label'));

	// A proposal stored before keeps its own name.
	$old = $r['bound'];
	$old['fields'] = array(array('node' => 'sd_12', 'name' => 'heading “First post”', 'as' => 'text', 'field' => 'Title'));
	pg_assert_same('heading “First post”', pg_design_ai_bind_present(array($old))[0]['values'][0]['label']);
}

// One list is bound once in a proposal: a second bind_list of it, of a list
// inside it or of one holding it is refused.
function test_designer_ai_bind_list_once_per_proposal()
{
	pg_design_ai_bind_catalog(_designer_ai_bind_catalog());
	$tree = _designer_ai_bind_tree();
	array_pop($tree['children']);
	$tree['children'][] = array('type' => 'row', '_id' => 'sd_6', 'props' => array(), 'children' => array(
		array('type' => 'col', '_id' => 'sd_7', 'props' => array(), 'children' => array(
			array('type' => 'content', '_id' => 'sd_8', 'props' => array('contentType' => 'heading', 'text' => 'X'), 'children' => array()),
		)),
	));
	$tree = pg_design_ai_tree($tree);
	$good = array('op' => 'bind_list') + _designer_ai_bind_good();

	$r = pg_design_ai_apply_ops($tree, array($good, $good));
	pg_assert_false($r['ok'], 'the same list twice');
	pg_assert_same(1, $r['op']);
	pg_assert_contains('node: sd_2 is already bound by this proposal', $r['error']);

	$inner = array('op' => 'bind_list', 'node' => 'sd_11', 'collection' => 12, 'fields' => array('sd_12' => 'title'));
	$r = pg_design_ai_apply_ops($tree, array($good, $inner));
	pg_assert_false($r['ok'], 'a list inside a bound one');
	pg_assert_contains('node: sd_11 is inside sd_2, which this proposal already binds', $r['error']);

	$r = pg_design_ai_apply_ops($tree, array($inner, $good));
	pg_assert_false($r['ok'], 'a list holding a bound one');
	pg_assert_contains('node: sd_2 holds sd_11, which this proposal already binds', $r['error']);

	$other = array('op' => 'bind_list', 'node' => 'sd_6', 'collection' => 15, 'fields' => array('sd_8' => 'name'));
	$r = pg_design_ai_apply_ops($tree, array($good, $other));
	pg_assert_true($r['ok'], $r['error']);
	pg_assert_same(2, count($r['place']), 'two lists of their own');
}

// A node whose words are a list, as a tree written over the API may carry,
// is read without a PHP warning.
function test_designer_ai_bind_list_list_values_no_warning()
{
	$tree = _designer_ai_bind_tree();
	$tree['children'][0]['children'][0]['children'][0]['children'][0]['props']['text'] = array('a');
	$tree['children'][0]['children'][0]['children'][0]['children'][1]['props']['tag'] = array('p');
	$tree['children'][0]['children'][0]['children'][0]['children'][2]['props']['contentType'] = array('image');
	$warned = array();
	set_error_handler(function ($no, $msg) use (&$warned) {
		$warned[] = $msg;
		return true;
	});
	$r = pg_design_ai_bind_list_op($tree, pg_design_ai_index($tree), array('op' => 'bind_list', 'node' => 'sd_2', 'collection' => 12,
		'fields' => array('sd_12' => 'title', 'sd_13' => 'title')), _designer_ai_bind_catalog());
	restore_error_handler();

	pg_assert_same(array(), $warned, 'no warning');
	pg_assert_false($r['ok'], 'a tag that is a list shows no value');
	pg_assert_contains('sd_13', $r['error']);
}

// The guide's line of the operation reads as a sentence.
function test_designer_ai_bind_list_guide_line()
{
	$line = pg_design_ai_ops_guide()['bind_list'];

	pg_assert_same(0, substr_count($line, '"') % 2, 'every quote closed');
	pg_assert_contains('the Studio applies it', $line);
}

// The Studio hands the widget the detail page the proposal names
// (_swBoundListConfig()).
function test_designer_ai_bind_list_studio_config()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$script = 'function _swTypeDefaults(c, t) { return { regionType: t }; }';

	foreach (array('_swBoundListConfig', '_swNewRecordWidget') as $name) {
		$from = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($from !== false, 'the designer has ' . $name . '()');
		$script .= substr($source, $from, strpos($source, "\n    }\n", $from + 1) + 7 - $from);
	}

	$script .= 'console.log(JSON.stringify(_swBoundListConfig(12, { detail_page_id: 40, max_results: 6, regionType: "x" })));';
	$file = tempnam(sys_get_temp_dir(), 'pgbindcfg');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));
	pg_assert_same(array('regionType' => 'form_list_view', 'custom_form_page_id' => 12, 'max_results' => 6, 'detail_page_id' => 40, 'translate_records' => true), json_decode(implode("\n", $out), true));
}
