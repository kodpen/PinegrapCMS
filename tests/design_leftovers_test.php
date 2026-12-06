<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a deleted design takes to the Recycle Bin besides its pages
 * (includes/fn/design_leftovers.php): which components and folders its
 * template made go, which stay because something else uses them, and the
 * ids changed when a component comes back under a new one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/design_leftovers.php');

function _dl_tree($ids)
{
	$children = array();
	foreach ((array)$ids as $id) $children[] = array('type' => 'shared_ref', 'props' => array('sharedId' => $id), 'children' => array());
	return json_encode(array('type' => 'root', 'props' => array(), 'children' => $children));
}

function _dl_shared($id, $origin, $places = array())
{
	return array('id' => $id, 'category' => $origin === '' ? '' : 'template:' . $origin, 'system_region_config' => '', 'tree_json' => _dl_tree($places));
}

function _dl_widget($id, $origin)
{
	return array('id' => $id, 'category' => '', 'system_region_config' => json_encode(array('template_origin' => $origin)), 'tree_json' => _dl_tree(array()));
}

function test_design_leftovers_marked_reads_both_markers_of_its_own_template()
{
	pg_assert_true(pg_design_leftover_marked(_dl_shared(1, 'pinegrap-salon/header'), 'pinegrap-salon'), 'a shared component by its category');
	pg_assert_true(pg_design_leftover_marked(_dl_widget(2, 'pinegrap-salon/login'), 'pinegrap-salon'), 'a widget by its template_origin');
	pg_assert_false(pg_design_leftover_marked(_dl_shared(3, 'pinegrap-salon-x/header'), 'pinegrap-salon'), 'another template whose id starts the same');
	pg_assert_false(pg_design_leftover_marked(_dl_shared(4, ''), 'pinegrap-salon'), 'the operator\'s own component');
	pg_assert_false(pg_design_leftover_marked(array('category' => 'import:site', 'system_region_config' => ''), 'pinegrap-salon'), 'an import\'s block');
	pg_assert_false(pg_design_leftover_marked(_dl_shared(1, 'pinegrap-salon/header'), ''), 'a design not made from a template');
}

function test_design_leftovers_components_go_with_the_design_unless_used_elsewhere()
{
	$rows = array(
		10 => _dl_shared(10, 'pinegrap-salon/header', array(11)),
		11 => _dl_widget(11, 'pinegrap-salon/login'),
		12 => _dl_shared(12, 'pinegrap-salon/footer'),
		13 => _dl_shared(13, 'pinegrap-salon/band'),
		14 => _dl_shared(14, ''),
		15 => _dl_shared(15, 'pinegrap-salon/unused'),
	);
	$design = array(_dl_tree(array(10, 12, 14)), _dl_tree(array(13)));
	$other = array(_dl_tree(array(13)));
	pg_assert_same(array(10, 11, 12), pg_design_leftover_components('pinegrap-salon', $design, $other, $rows),
		'the header, the widget inside it and the footer go; the band another page places, the own and the unplaced one stay');
	pg_assert_same(array(), pg_design_leftover_components('', $design, $other, $rows), 'no template, nothing more');
}

function test_design_leftovers_a_component_held_by_one_that_stays_stays()
{
	$rows = array(
		10 => _dl_shared(10, 'pinegrap-salon/header', array(11)),
		11 => _dl_widget(11, 'pinegrap-salon/login'),
		20 => _dl_shared(20, '', array(11)),
		30 => _dl_shared(30, 'pinegrap-salon/strip', array(31)),
		31 => _dl_shared(31, 'pinegrap-salon/card'),
	);
	pg_assert_same(array(10, 30, 31), pg_design_leftover_components('pinegrap-salon', array(_dl_tree(array(10, 30))), array(), $rows),
		'the widget the operator\'s own component places stays');

	// The strip is placed on another page: it stays, and the card inside it
	// with it, even though the design places the card too.
	pg_assert_same(array(10), pg_design_leftover_components('pinegrap-salon', array(_dl_tree(array(10, 30, 31))), array(_dl_tree(array(30))), $rows),
		'a row inside a row that stays stays');
}

function test_design_leftovers_components_of_another_design_from_the_same_template_stay()
{
	$rows = array(
		10 => _dl_shared(10, 'pinegrap-salon/header'),
		40 => _dl_shared(40, 'pinegrap-salon/header'),
	);
	pg_assert_same(array(10), pg_design_leftover_components('pinegrap-salon', array(_dl_tree(array(10))), array(_dl_tree(array(40))), $rows),
		'each design takes only the rows its pages place');
}

function _dl_defs()
{
	return array(
		'root'         => array('name' => 'pinegrap_salon'),
		'public'       => array('name' => 'public', 'parent' => 'root'),
		'registration' => array('name' => 'registration', 'parent' => 'root'),
		'private'      => array('name' => 'private', 'parent' => 'root'),
	);
}

function _dl_folders()
{
	return array(
		1  => array('name' => 'root', 'parent' => 0),
		5  => array('name' => 'pinegrap_salon', 'parent' => 1),
		6  => array('name' => 'public', 'parent' => 5),
		7  => array('name' => 'registration', 'parent' => 5),
		8  => array('name' => 'private', 'parent' => 5),
		9  => array('name' => 'pinegrap_salon-2', 'parent' => 1),
		10 => array('name' => 'public', 'parent' => 9),
		11 => array('name' => 'My pages', 'parent' => 1),
	);
}

function test_design_leftovers_folders_left_empty_go_as_one_subtree()
{
	$f = pg_design_leftover_folders(_dl_defs(), _dl_folders(), 1, array(6, 7), array());
	pg_assert_same(array(5), $f['top'], 'the template\'s top folder carries its subfolders');
	pg_assert_same(array(5, 6, 7, 8), $f['all'], 'all four');
}

function test_design_leftovers_a_folder_with_something_left_stays()
{
	$f = pg_design_leftover_folders(_dl_defs(), _dl_folders(), 1, array(6, 7), array(7 => true));
	pg_assert_same(array(6, 8), $f['top'], 'the folder with a file or another page stays, and its parent with it');
	pg_assert_same(array(6, 8), $f['all'], 'the empty siblings go');

	$folders = _dl_folders();
	$folders[12] = array('name' => 'Extra', 'parent' => 6);
	$f = pg_design_leftover_folders(_dl_defs(), $folders, 1, array(6, 7), array());
	pg_assert_same(array(7, 8), $f['top'], 'a folder the operator made inside keeps the template\'s folder around it');
}

function test_design_leftovers_only_the_folders_that_held_the_design()
{
	$f = pg_design_leftover_folders(_dl_defs(), _dl_folders(), 1, array(10), array());
	pg_assert_same(array(9), $f['top'], 'the "-2" folder of a second design from the template');
	pg_assert_same(array(9, 10), $f['all'], 'with its one subfolder');

	$f = pg_design_leftover_folders(_dl_defs(), _dl_folders(), 1, array(11), array());
	pg_assert_same(array(), $f['all'], 'pages in the operator\'s own folder: no folder goes');

	$f = pg_design_leftover_folders(array(), _dl_folders(), 1, array(6), array());
	pg_assert_same(array(), $f['all'], 'a template without folders');
}

function test_design_leftovers_a_draft_counts_in_the_folder_it_returns_to()
{
	// Folder 20 holds the drafts; page_drafts says where each goes back.
	$rows = array(
		array('page_style' => 3, 'page_folder' => 6, 'draft_target' => null),
		array('page_style' => 3, 'page_folder' => 20, 'draft_target' => 7),
		array('page_style' => 4, 'page_folder' => 20, 'draft_target' => 8),
		array('page_style' => 0, 'page_folder' => 11, 'draft_target' => null),
	);
	$p = pg_design_leftover_page_folders($rows, 3, 20);
	pg_assert_same(array(6, 7), $p['design'], 'the design\'s draft is in the template folder it returns to');
	pg_assert_same(array(8 => true, 11 => true), $p['occupied'], 'another design\'s draft keeps its folder');

	$f = pg_design_leftover_folders(_dl_defs(), _dl_folders(), 1, $p['design'], $p['occupied']);
	pg_assert_same(array(6, 7), $f['all'], 'the folder that held only the design\'s drafts goes; the one another draft returns to stays');

	$p = pg_design_leftover_page_folders(array(array('page_style' => 3, 'page_folder' => 20, 'draft_target' => 0)), 3, 20);
	pg_assert_same(array(20), $p['design'], 'a draft moved there by hand has no folder to return to');
	$p = pg_design_leftover_page_folders(array(array('page_style' => 3, 'page_folder' => 6, 'draft_target' => 9)), 3, 0);
	pg_assert_same(array(6), $p['design'], 'no drafts folder: the page\'s own folder');
}

function test_design_leftovers_remap_changes_whole_ids_only()
{
	$map = array(12 => 40);
	pg_assert_same('{"sharedId":40},{"sharedId":"40"},{"sharedId":120},{"sharedId":1}',
		pg_design_leftover_remap('{"sharedId":12},{"sharedId":"12"},{"sharedId":120},{"sharedId":1}', $map), 'tree ids');
	pg_assert_same('<!--pg-shared-ref:40--><!--pg-shared-ref:121-->',
		pg_design_leftover_remap('<!--pg-shared-ref:12--><!--pg-shared-ref:121-->', $map), 'code markers');
	pg_assert_same('{"sharedId":12}', pg_design_leftover_remap('{"sharedId":12}', array()), 'nothing to change');
}

function test_design_leftovers_a_component_a_pop_up_shows_stays()
{
	// A pop-up (auto_dialogs.component_id) draws the template's band and,
	// through it, the band's widget: neither may go with the design.
	$rows = array(
		10 => _dl_shared(10, 'pinegrap-salon/header'),
		13 => _dl_shared(13, 'pinegrap-salon/band', array(11)),
		11 => _dl_widget(11, 'pinegrap-salon/login'),
	);
	$design = array(_dl_tree(array(10, 13)));
	pg_assert_same(array(10, 11, 13), pg_design_leftover_components('pinegrap-salon', $design, array(), $rows), 'nothing else uses them');
	pg_assert_same(array(10), pg_design_leftover_components('pinegrap-salon', $design, array(), $rows, array(13)),
		'the pop-up\'s component and the widget inside it stay');
}

function test_design_leftovers_components_take_trees_read_once()
{
	// The designs home asks for every design at once: each page tree is read
	// once (pg_design_leftover_refs()) and handed in as its id set.
	$rows = array(
		10 => _dl_shared(10, 'pinegrap-salon/header', array(11)),
		11 => _dl_widget(11, 'pinegrap-salon/login'),
		13 => _dl_shared(13, 'pinegrap-salon/band'),
	);
	$design = array(_dl_tree(array(10, 13)));
	$other = array(_dl_tree(array(13)));
	$read = function ($trees) {
		return array_map('pg_design_leftover_refs', $trees);
	};
	pg_assert_same(array(10, 11), pg_design_leftover_components('pinegrap-salon', $design, $other, $rows), 'from the JSON');
	pg_assert_same(array(10, 11), pg_design_leftover_components('pinegrap-salon', $read($design), $read($other), $rows), 'from the id sets');
}
