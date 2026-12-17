<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Checks the pages tools/prototype_speed/fill.php puts into the sandbox
 * designs the Prototype view's speed is measured on (20, 50 and 100 pages):
 * the names, that every page links to pages of the same design so the view
 * draws arrows, that the links are kept by name (not by page id, which the
 * pages do not have yet when their trees are built) and that a page is
 * taller than the picture's cut, as a real page is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once dirname(__DIR__) . '/tools/prototype_speed/pages.php';

/**
 * Every href of a tree, in document order.
 *
 * @param array $node
 * @return string[]
 */
function _proto_speed_test_hrefs($node)
{
	$out = array();
	if (isset($node['props']['href'])) {
		$out[] = (string) $node['props']['href'];
	}
	foreach (isset($node['children']) ? $node['children'] : array() as $child) {
		$out = array_merge($out, _proto_speed_test_hrefs($child));
	}
	return $out;
}

/**
 * How many nodes of a content type a tree holds.
 *
 * @param array  $node
 * @param string $type
 * @return int
 */
function _proto_speed_test_count($node, $type)
{
	$n = (isset($node['props']['contentType']) && $node['props']['contentType'] === $type) ? 1 : 0;
	foreach (isset($node['children']) ? $node['children'] : array() as $child) {
		$n += _proto_speed_test_count($child, $type);
	}
	return $n;
}

function test_prototype_speed_fill_names_are_unique_and_numbered()
{
	$names = pg_proto_speed_page_names(100);
	pg_assert_same(100, count($names), 'one name a page');
	pg_assert_same(100, count(array_unique($names)), 'names are unique');
	pg_assert_same('proto-speed-100-001', $names[0], 'the first name');
	pg_assert_same('proto-speed-100-100', $names[99], 'the last name');
	pg_assert_same('proto-speed-20-020', pg_proto_speed_page_names(20)[19], 'the size is in the name, so the three designs never share a page name');
}

function test_prototype_speed_fill_sizes_are_twenty_fifty_and_a_hundred()
{
	pg_assert_same(array(20, 50, 100), pg_proto_speed_sizes(), 'the view is measured with 20, 50 and 100 pages');
	pg_assert_same('Prototype speed 50', pg_proto_speed_design_name(50), 'the design name');
}

function test_prototype_speed_fill_every_page_links_to_pages_of_the_design()
{
	$names = pg_proto_speed_page_names(50);
	$known = array();
	foreach ($names as $name) {
		$known['/' . $name] = true;
	}

	foreach (array(0, 1, 24, 49) as $i) {
		$tree = pg_proto_speed_page_tree($i, $names, array());
		pg_assert_same('root', $tree['type'], 'a root node');
		$hrefs = _proto_speed_test_hrefs($tree);
		pg_assert_true(count($hrefs) >= 8, 'at least eight links on page ' . $i);
		$inside = array_filter($hrefs, function ($href) use ($known) { return isset($known[$href]); });
		pg_assert_same(count($hrefs), count($inside), 'every link leads to a page of the design: page ' . $i);
		pg_assert_false(in_array('/' . $names[$i], $hrefs, true), 'no page links to itself: page ' . $i);
	}
}

function test_prototype_speed_fill_the_next_page_is_linked_so_every_page_is_reached()
{
	$names = pg_proto_speed_page_names(20);
	foreach (array(0, 7, 19) as $i) {
		$hrefs = _proto_speed_test_hrefs(pg_proto_speed_page_tree($i, $names, array()));
		pg_assert_true(in_array('/' . $names[($i + 1) % 20], $hrefs, true), 'page ' . $i . ' links to the next');
	}
}

function test_prototype_speed_fill_a_page_is_long_and_carries_pictures_when_given()
{
	$names = pg_proto_speed_page_names(20);
	$images = array('/a.jpg', '/b.jpg');
	$tree = pg_proto_speed_page_tree(3, $names, $images);
	pg_assert_true(_proto_speed_test_count($tree, 'paragraph') >= 12, 'enough text to pass the 1,600 px cut');
	pg_assert_same(4, _proto_speed_test_count($tree, 'image'), 'a hero picture and three cards');
	pg_assert_same(0, _proto_speed_test_count(pg_proto_speed_page_tree(3, $names, array()), 'image'), 'no pictures without files');
	pg_assert_true(is_string(json_encode($tree)), 'the tree encodes as JSON');
}

function test_prototype_speed_fill_trees_are_the_same_each_run()
{
	$names = pg_proto_speed_page_names(20);
	pg_assert_same(json_encode(pg_proto_speed_page_tree(5, $names, array('/x.jpg'))), json_encode(pg_proto_speed_page_tree(5, $names, array('/x.jpg'))), 'no randomness: runs compare');
}
