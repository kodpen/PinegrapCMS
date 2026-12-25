<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The design's header and footer round the pages of "New collection with
 * pages" (includes/fn/collection_pages.php): what the list page and the
 * detail page hold in a design with a frame and in one without.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');

function collection_pages_frame_node($type, $props, $children = array())
{
	return array('type' => $type, 'props' => $props, 'children' => $children);
}

// The frame of a design whose pages carry a header (1) and a footer (2).
function collection_pages_frame_of_design()
{
	$ref = function ($id) { return collection_pages_frame_node('shared_ref', array('sharedId' => $id, 'sharedName' => 'old')); };
	$page = collection_pages_frame_node('root', array('cssClass' => 'shop'),
		array($ref(1), collection_pages_frame_node('semantic', array('tag' => 'main')), $ref(2)));

	return pg_design_frame_of(array($page, $page), 3, array(1 => 'Header', 2 => 'Footer'));
}

// A widget's own tree: with a container, as the editor's layouts bring it,
// or without one, as a form converted from its fields may.
function collection_pages_frame_widget($contained)
{
	$row = collection_pages_frame_node('row', array());

	return collection_pages_frame_node('root', array(),
		array($contained ? collection_pages_frame_node('container', array('fluid' => false), array($row)) : $row));
}

// The tree in short: each node by its component, tag or type.
function collection_pages_frame_short($node)
{
	$props = $node['props'];
	$name = isset($props['sharedId']) ? $props['sharedId'] : (isset($props['tag']) ? $props['tag'] : $node['type']);

	return $node['children'] ? array($name => array_map('collection_pages_frame_short', $node['children'])) : $name;
}

function collection_pages_frame_ids($node)
{
	$ids = array(isset($node['_id']) ? $node['_id'] : '');

	foreach ($node['children'] as $child) {
		$ids = array_merge($ids, collection_pages_frame_ids($child));
	}

	return $ids;
}

// Both pages start with the design's header and end with its footer.
function test_collection_pages_frame_round_the_pages()
{
	$frame = collection_pages_frame_of_design();
	$make = function ($what, $contained) use ($frame) {
		return pg_coll_pages_framed_tree($frame, $what, 41, 'widget', 'Teachers', collection_pages_frame_widget($contained));
	};
	$heading = array('container' => array('h1'));

	pg_assert_same(array('root' => array(1, array('main' => array($heading, 41)), 2)), collection_pages_frame_short($make('list', true)),
		'the list: a widget with a container of its own gets no second one');
	pg_assert_same(array('root' => array(1, array('main' => array($heading, array('container' => array(41)))), 2)), collection_pages_frame_short($make('list', false)),
		'the list: one without stands in a container, off the screen\'s edge');
	pg_assert_same(array('root' => array(1, array('main' => array(41)), 2)), collection_pages_frame_short($make('detail', true)), 'the detail page');
	pg_assert_same(array('root' => array(1, array('main' => array(array('container' => array(41)))), 2)), collection_pages_frame_short($make('detail', false)));

	$list = $make('list', true);
	pg_assert_same('shop', $list['props']['cssClass'], 'the class most pages have');
	pg_assert_same('shared_ref', $list['children'][0]['type'], 'the header stays shared');
	pg_assert_same(array(), $list['children'][0]['children']);
	$ids = collection_pages_frame_ids($make('list', false));
	pg_assert_same('root', $ids[0]);
	pg_assert_true(!in_array('', $ids, true), 'every node has an id');
	pg_assert_same(count($ids), count(array_unique($ids)), 'and no two the same');
}

// A design whose pages share nothing: the page stays as it was made.
function test_collection_pages_frame_without_one()
{
	$none = pg_design_frame_of(array(), 3, array());

	foreach (array('list', 'detail', 'collection') as $what) {
		foreach (array(true, false) as $contained) {
			pg_assert_same(pg_coll_pages_page_tree($what, 41, 'widget', 'Teachers'),
				pg_coll_pages_framed_tree($none, $what, 41, 'widget', 'Teachers', collection_pages_frame_widget($contained)), $what . ': the page as it was made');
		}
	}
}

// The Pages window and the Workspace assistant build a page by one function.
function test_collection_pages_frame_both_doors()
{
	$editor = pg_test_function_source('pg_coll_pages_make');
	pg_assert_true(preg_match('/\$frame = \(\$what === \'collection\'\) \? array\(\) : pg_design_frame\(\$style_id\);.*pg_coll_pages_framed_tree\(\$frame, \$what, .*\$check\[\'tree\'\]\).*pg_designer_save_page\(/s', $editor) === 1,
		'the list and the detail page are framed, the collection\'s own page is not');
	$assistant = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/assist_form_new.php');
	pg_assert_true(preg_match('/pg_coll_pages_framed_tree\(pg_design_frame\(\$style_id\), \'collection\', .*\$tree\).*pg_designer_save_page\(/s', $assistant) === 1, 'the assistant\'s form page too');

	foreach (array($editor, $assistant) as $src) {
		pg_assert_true(strpos($src, 'pg_coll_pages_page_tree(') === false && strpos($src, 'pg_design_frame_around(') === false, 'no page is put together beside it');
	}

	// A page that holds its widget alone is the same from either door.
	$frame = collection_pages_frame_of_design();
	$widget = collection_pages_frame_widget(false);
	pg_assert_same(pg_coll_pages_framed_tree($frame, 'detail', 41, 'widget', '', $widget),
		pg_coll_pages_framed_tree($frame, 'collection', 41, 'widget', '', $widget));
}
