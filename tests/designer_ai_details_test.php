<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page's and a design's details as an Assistant proposal
 * (includes/fn/designer_ai_details.php): the operations page_details and
 * design_details checked, merged over what the settings hold, shown as a
 * proposal's lines, and refused for a shared component or, for the design,
 * a content-level request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');

function test_designer_ai_details_page_fields_are_read()
{
	$check = pg_design_ai_details_check(array(
		'op'          => 'page_details',
		'title'       => "  Autumn \n showreel ",
		'description' => 'Films people finish.',
		'search'      => 'false',
		'noindex'     => true,
		'meta_tags'   => array(array('name' => 'og:title', 'content' => 'Autumn')),
	));

	pg_assert_true($check['ok'], $check['error']);
	pg_assert_same('page', $check['kind']);
	pg_assert_same('Autumn showreel', $check['fields']['title'], 'one line');
	pg_assert_same(0, $check['fields']['search']);
	pg_assert_same(1, $check['fields']['noindex']);
	pg_assert_same(array(array('name' => 'og:title', 'content' => 'Autumn')), $check['fields']['meta_tags']);
	pg_assert_same('page_details: title, description, search, noindex, meta_tags', pg_design_ai_details_step($check));
}

function test_designer_ai_details_refuses_what_it_does_not_know()
{
	$cases = array(
		array('op' => 'page_details'),
		array('op' => 'page_details', 'colour' => 'red'),
		array('op' => 'page_details', 'title' => str_repeat('x', 256)),
		array('op' => 'page_details', 'address' => 'a/b'),
		array('op' => 'page_details', 'address' => 'about?x'),
		array('op' => 'page_details', 'address' => ' '),
		array('op' => 'page_details', 'search' => 'maybe'),
		array('op' => 'page_details', 'title' => array('x')),
		array('op' => 'page_details', 'meta_tags' => array(array('name' => 'description', 'content' => 'x'))),
		array('op' => 'page_details', 'meta_tags' => 'og:title'),
		array('op' => 'design_details', 'title' => 'x'),
		array('op' => 'design_details', 'name' => ''),
	);

	foreach ($cases as $i => $op) {
		$check = pg_design_ai_details_check($op);
		pg_assert_false($check['ok'], 'case ' . $i);
		pg_assert_true($check['error'] !== '', 'case ' . $i . ' says why');
	}
}

function test_designer_ai_details_are_operations_that_keep_the_tree()
{
	$tree = pg_design_ai_tree(array('type' => 'root', 'props' => array(), 'children' => array(
		array('type' => 'content', 'tag' => 'h1', 'props' => array('text' => 'Hello'), 'children' => array()),
	)));

	pg_assert_true(in_array('page_details', pg_design_ai_op_names(), true));
	pg_assert_true(in_array('design_details', pg_design_ai_op_names(), true));

	$result = pg_design_ai_apply_ops($tree, array(
		array('op' => 'page_details', 'title' => 'Home'),
		array('op' => 'design_details', 'name' => 'Northwind Studio'),
	));

	pg_assert_true($result['ok'], $result['error']);
	pg_assert_same(pg_design_ai_hash($tree), pg_design_ai_hash($result['tree']), 'the tree is as it was');
	pg_assert_same(array('page_details: title', 'design_details: name'), $result['lines']);

	$bad = pg_design_ai_apply_ops($tree, array(array('op' => 'page_details', 'colour' => 'red')));
	pg_assert_false($bad['ok']);
	pg_assert_same(0, $bad['op']);
}

function test_designer_ai_details_merge_writes_only_what_changes()
{
	$current = array(
		'page'   => array('page_title' => 'Home', 'page_meta_description' => 'Old', 'page_search' => 1,
			'page_meta_tags' => '[{"name":"og:title","content":"Old"},{"name":"og:type","content":"website"}]'),
		'design' => array('name' => 'Studio', 'style_meta_tags' => ''),
	);

	$merged = pg_design_ai_details_merge(array(
		array('op' => 'update', 'node' => '3', 'text' => 'x'),
		array('op' => 'page_details', 'title' => 'Home', 'description' => 'New', 'search' => true,
			'meta_tags' => array(array('name' => 'OG:TITLE', 'content' => 'New'), array('name' => 'og:type', 'content' => ''))),
		array('op' => 'page_details', 'meta_tags' => array('og:image' => '/files/a.jpg')),
		array('op' => 'design_details', 'name' => 'Northwind'),
	), $current);

	pg_assert_same(array('page_meta_description', 'page_meta_tags'), array_keys($merged['page']), 'the title and search as they were are left out');
	pg_assert_same('New', $merged['page']['page_meta_description']);
	pg_assert_same(array(array('name' => 'og:title', 'content' => 'New'), array('name' => 'og:image', 'content' => '/files/a.jpg')),
		pg_meta_tags_normalize($merged['page']['page_meta_tags']), 'set by name, emptied one taken away, later one added');
	pg_assert_same(array('name' => 'Northwind'), $merged['design']);
}

function test_designer_ai_details_present_lines_and_values()
{
	$shown = pg_design_ai_details_present(array(
		array('op' => 'page_details', 'title' => 'Home', 'description' => 'Films', 'sitemap' => false),
		array('op' => 'css', 'css' => ''),
		array('op' => 'design_details', 'meta_tags' => array(array('name' => 'theme-color', 'content' => '#123456'))),
	));

	pg_assert_same(2, count($shown));
	pg_assert_same('page', $shown[0]['kind']);
	pg_assert_same('Page details: title, description, site map', $shown[0]['line']);
	pg_assert_same(array('label' => 'title', 'value' => 'Home'), $shown[0]['values'][0]);
	pg_assert_same('off', $shown[0]['values'][2]['value']);
	pg_assert_same('Design details: meta tags', $shown[1]['line']);
	pg_assert_same('theme-color = #123456', $shown[1]['values'][0]['value']);
}

function test_designer_ai_details_refusal_for_components_and_content_users()
{
	$page = array(array('op' => 'page_details', 'title' => 'x'));
	$design = array(array('op' => 'design_details', 'name' => 'x'));

	pg_assert_same('', pg_design_ai_details_refusal($page, false, false), 'a page\'s details for anybody who asks');
	pg_assert_same('', pg_design_ai_details_refusal($design, false, true), 'a designer\'s design details');
	pg_assert_true(pg_design_ai_details_refusal($design, false, false) !== '', 'a content-level request gets no design details');
	pg_assert_true(pg_design_ai_details_refusal($page, true, true) !== '', 'a shared component has no page details');
	pg_assert_same('', pg_design_ai_details_refusal(array(array('op' => 'css', 'css' => '')), true, false));
}

function test_designer_ai_details_tools_make_the_operations()
{
	pg_assert_true(in_array('page_details', pg_design_ai_tool_names(), true));
	pg_assert_true(in_array('design_details', pg_design_ai_tool_names(), true));
	pg_assert_same(array('op' => 'page_details', 'title' => 'Home', 'noindex' => false),
		pg_design_ai_tool_op('page_details', array('page_id' => 4, 'title' => 'Home', 'noindex' => false, 'description' => null)));
	pg_assert_same(array('op' => 'design_details', 'name' => 'Studio'),
		pg_design_ai_tool_op('design_details', array('page_id' => 4, 'name' => 'Studio', 'title' => 'ignored')));

	$names = array();

	foreach (pg_design_ai_tools() as $tool) {
		$names[] = $tool['function']['name'];
	}

	pg_assert_same(pg_design_ai_tool_names(), $names, 'one tool a name, in order');
}

function test_designer_ai_details_view_reads_a_page_row()
{
	pg_assert_same(
		array('title' => 'Home', 'search' => true, 'noindex' => false, 'meta_tags' => array()),
		pg_design_ai_details_view('page', array('page_title' => 'Home', 'page_search' => 1, 'page_noindex' => '0', 'page_meta_tags' => '', 'tree_json' => '{}'))
	);
	pg_assert_same(array('name' => 'Studio'), pg_design_ai_details_view('design', array('name' => 'Studio')));
}
