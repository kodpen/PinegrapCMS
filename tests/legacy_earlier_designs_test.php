<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Designs moved earlier" card: a component holding the page
 * content, the card's rows, a design's dry run entry and its groups (the
 * region nodes of its frame parts among them), the cursor of a design's run
 * and its three steps, a frame part edited by hand, and the wiring of the
 * move screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_earlier_designs.php');

function _lte_region($type, $name = '')
{
	return array('type' => 'region', 'props' => array('regionType' => $type, 'regionName' => $name), 'children' => array());
}

function _lte_root($children)
{
	return array('type' => 'root', 'props' => array(), 'children' => $children);
}

function _lte_census($total, $components = array())
{
	return array('total' => $total, 'kinds' => $total ? array('system' => $total) : array(), 'components' => $components, 'editable' => $total === 0);
}

function test_lte_holds_page_region()
{
	pg_assert_true(pg_lte_holds_page_region(_lte_root(array(array('type' => 'section', 'props' => array(), 'children' => array(_lte_region('page')))))));
	pg_assert_false(pg_lte_holds_page_region(_lte_root(array(_lte_region('designer', 'top')))));
	pg_assert_false(pg_lte_holds_page_region(_lte_root(array(array('type' => 'shared_ref', 'props' => array('sharedId' => 4), 'children' => array(_lte_region('page')))))), 'a placed component is not entered');
	pg_assert_true(pg_lte_holds_page_region(array(_lte_region('page'))), 'a list of nodes');
	pg_assert_false(pg_lte_holds_page_region(null));
}

function test_lte_rows()
{
	$measure = array(
		'censuses' => array(10 => _lte_census(0, array(5)), 11 => _lte_census(2, array(5)), 12 => _lte_census(0, array(7)), 13 => _lte_census(0)),
		'pages' => array(10 => 1, 11 => 1, 12 => 2, 13 => 3),
		'components' => array(5 => _lte_root(array(_lte_region('designer', 'nav'))), 7 => _lte_root(array(_lte_region('page'))), 8 => null),
	);
	$rows = pg_lte_rows(array(2 => 'b set', 1 => 'a set', 3 => 'alone', 4 => 'empty'), $measure, array(1, '2'));
	pg_assert_same(array(
		array('id' => 2, 'name' => 'b set', 'pages' => 1, 'editable' => 1, 'left' => 0, 'before_split' => true, 'back' => true),
		array('id' => 1, 'name' => 'a set', 'pages' => 2, 'editable' => 1, 'left' => 1, 'before_split' => false, 'back' => true),
		array('id' => 3, 'name' => 'alone', 'pages' => 1, 'editable' => 1, 'left' => 0, 'before_split' => false, 'back' => false),
	), $rows, 'by the order given, a design with no page left out');
	pg_assert_same('a set', pg_lte_row($rows, 1)['name']);
	pg_assert_same(null, pg_lte_row($rows, 4));
	pg_assert_same(array(), pg_lte_rows(array(), array(), array()));
}

function test_lte_plan_entry_and_groups()
{
	$row = array('id' => 9, 'name' => 'home set', 'pages' => 3, 'editable' => 0, 'left' => 3, 'before_split' => false, 'back' => true);
	$pages = array(
		array('page_id' => 1, 'page_name' => 'Home', 'holder' => null, 'tree' => _lte_root(array(_lte_region('designer', 'slider'), _lte_region('menu', 'main'), _lte_region('system')))),
		array('page_id' => 2, 'page_name' => 'About', 'holder' => null, 'tree' => _lte_root(array(_lte_region('common', 'footer'), _lte_region('dynamic', 'news'), _lte_region('menu', 'main')))),
		array('page_id' => 3, 'page_name' => 'Held', 'holder' => 'ayse', 'tree' => _lte_root(array(_lte_region('designer', 'held-only')))),
	);
	$types = array(
		array('page_name' => 'Home', 'kind' => 'catalog_listing', 'state' => 'convert', 'held' => array()),
		array('page_name' => 'Shop', 'kind' => 'catalog_item_view', 'state' => 'file', 'held' => array()),
	);
	$entry = pg_lte_plan_entry($row, $pages, $types, array('slider'));
	pg_assert_same('', $entry['skip']);
	pg_assert_same(array('slider'), $entry['parts']['designer'], 'a held page\'s regions are not counted');
	pg_assert_same(array('footer'), $entry['parts']['common']);
	pg_assert_same(1, count($entry['parts']['widgets']), 'one menu across pages');
	pg_assert_same(1, $entry['custom_layouts']);
	pg_assert_same(array('catalog_listing'), pg_ltd_plan_type_kinds(array($entry)));

	$groups = pg_ltd_plan_groups($entry);
	$editable = array();
	foreach ($groups['editable'] as $g) $editable[$g['key']] = $g['names'];
	pg_assert_same(array('common' => array('footer'), 'designer' => array('slider'), 'widgets' => array(pg_ltd_widget_target_label($entry['parts']['widgets'][0])), 'types' => array('Home')), $editable, 'no page content row: it is in the trees');
	pg_assert_true($groups['common']);
	pg_assert_same(1, count($groups['skipped']));
	pg_assert_same('Held', $groups['skipped'][0]['label']);
	$code = array_column($groups['code'], 'count', 'label');
	pg_assert_same(1, $code[lang('Dynamic regions')]);
	pg_assert_same(1, $code[lang('Designer regions with PHP')]);
	pg_assert_same(1, $code[lang('Pages with a custom layout')]);

	$before = pg_lte_plan_entry(array('before_split' => true) + $row, $pages, $types, array());
	pg_assert_same('before_split', $before['skip']);
	pg_assert_same(array(), pg_ltd_plan_type_kinds(array($before)));
	pg_assert_same(array(), pg_ltd_plan_groups($before)['editable']);
}

function test_lte_state_walks_three_steps()
{
	pg_assert_same(array('frame', 'page_parts', 'types'), pg_ltd_steps(false, true), 'the region nodes of its frame parts first');
	$state = pg_lte_state_new(array('id' => 9, 'name' => 'home set'), array('id' => 2, 'username' => 'erdal'), 1764000000);
	pg_assert_same(array(9), $state['styles']);
	pg_assert_same(array(9), $state['earlier']);
	pg_assert_same('frame', $state['step']);
	pg_assert_same('home set', $state['names']['9']);
	pg_assert_true(pg_ltd_state_is_earlier($state, 9));
	pg_assert_false(pg_ltd_state_is_earlier($state, 4));
	$state = pg_ltd_state_next($state);
	pg_assert_same('page_parts', $state['step']);
	$state = pg_ltd_state_next($state);
	pg_assert_same('types', $state['step']);
	pg_assert_false(pg_ltd_state_done($state));
	$state = pg_ltd_state_next($state);
	pg_assert_true(pg_ltd_state_done($state));
	pg_assert_same(array(9), pg_ltd_run_designs($state), 'the design opens when the run ends');

	$plain = pg_ltd_state_new(array(4), array('id' => 2, 'username' => 'erdal'), 1764000000);
	pg_assert_same('regions', $plain['step'], 'a style moving alone keeps its steps');
}

function test_lte_wiring()
{
	pg_assert_true(strpos(pg_ltd_convert_script('ltd_earlier_convert'), '"form":"ltd_earlier_convert"') !== false);
	pg_assert_true(strpos(pg_ltd_convert_script(), '"form":"ltd_convert"') !== false, 'the dry run card\'s form by default');
	$screen = (string)file_get_contents(PG_FUNCTIONS_DIR . '/legacy_to_designer.php');
	pg_assert_true(strpos($screen, 'validate_token_field()') < strpos($screen, 'pg_lte_run_start('), 'the run starts after the form token');
	pg_assert_true(strpos($screen, "id=\"ltd-back-' . (int)\$d['id']") !== false, 'Back to classic rows are reached from the card');
	$module = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legacy_earlier_designs.php');
	pg_assert_true(strpos($module, "if ((int)\$user['role'] > 1)") < strpos($module, 'pg_ltd_state_write($state)'), 'a role above 1 is refused first');
	pg_assert_true(strpos($module, "if (\$row['before_split'])") < strpos($module, 'pg_ltd_state_write($state)'), 'a design moved before the frame split is refused');
	$run = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	pg_assert_true(strpos($run, "lang('The design is not a Legacy design with pages any more.')") !== false, 'a design gone meanwhile is skipped');
}

function test_lte_plan_reads_layout_file_drops()
{
	// A page drawn by its own layout file that the converter takes whole is
	// 'convert' in the run (pg_ltd_run_types() reads its drops first): the
	// dry run reads them too, or the page shows as a custom layout and its
	// kind gets no starter layout, so the run skips it.
	$facts = array('kind' => 'catalog_listing', 'modified' => true, 'held' => array());
	pg_assert_same('file', pg_ltd_type_target('Shop', $facts, false)['state'], 'drops not read');
	pg_assert_same('convert', pg_ltd_type_target('Shop', array('dropped' => array()) + $facts, false, array('catalog_listing'))['state'], 'nothing dropped');
	$module = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legacy_earlier_designs.php');
	$plan = substr($module, strpos($module, 'function pg_lte_plan('), 2000);
	pg_assert_true(strpos($plan, 'pg_ltd_type_targets(') !== false, 'the dry run reads its targets where the run does');
}

// A page its own layout file draws, the file dropping nothing, is one of
// the page types that stay; it takes no place among the layouts with pieces
// that have no element.
function test_lte_layout_file_that_drops_nothing_has_its_own_row()
{
	$row = array('id' => 9, 'name' => 'home set', 'pages' => 2, 'editable' => 0, 'left' => 2, 'before_split' => false, 'back' => true);
	$types = array(
		array('page_name' => 'Shop', 'kind' => 'catalog_listing', 'state' => 'look', 'held' => array(), 'file' => true),
		array('page_name' => 'Item', 'kind' => 'catalog_item_view', 'state' => 'file', 'held' => array()),
	);
	$code = array_column(pg_ltd_plan_groups(pg_lte_plan_entry($row, array(), $types, array()))['code'], 'count', 'label');
	pg_assert_same(array(lang('Page types') => 1, lang('Pages with a custom layout') => 1), $code);
}

function test_lte_running_ids_leave_out_a_design_being_made()
{
	// Between its design and frame steps a style moving alone is already a
	// Legacy design whose page content sits in one shared part: the card
	// must not offer it as moved before the frame split.
	pg_assert_same(array(), pg_lte_running_ids(null), 'no run');
	$state = pg_ltd_state_new(array(4, 6), array('id' => 2, 'username' => 'erdal'), 1764000000,
		array(array('key' => 'abcdef0123456789', 'name' => 'Home set', 'styles' => array(7, 8))));
	pg_assert_same(array(7, 8, 4, 6), pg_lte_running_ids($state), 'the styles it moves, the set design not made yet');
	$state['sets'][0]['design'] = 31;
	pg_assert_same(array(7, 8, 4, 6, 31), pg_lte_running_ids($state), 'and the set design once made');
	$earlier = pg_lte_state_new(array('id' => 9, 'name' => 'home set'), array('id' => 2, 'username' => 'erdal'), 1764000000);
	pg_assert_same(array(), pg_lte_running_ids($earlier), 'a design converted as an earlier design stays listed');
	$module = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legacy_earlier_designs.php');
	$designs = substr($module, strpos($module, 'function pg_lte_designs('), 900);
	pg_assert_true(strpos($designs, 'pg_lte_running_ids(pg_ltd_state_read())') !== false, 'the card leaves them out');
}

function test_lte_convert_is_pressed_once()
{
	// A dry run with no page type to convert posted the form without the
	// script: a second press posted again and came back with "A move is
	// already under way." although the run had started.
	$row = array('id' => 3, 'name' => 'Main', 'pages' => 2, 'editable' => 1, 'left' => 1, 'before_split' => false, 'back' => false);
	$entry = pg_lte_plan_entry($row, array(array('page_id' => 10, 'page_name' => 'Home', 'tree' => _lte_root(array(_lte_region('designer', 'nav'))), 'holder' => null)), array(), array());
	$html = pg_lte_drawer_html($row, $entry, false);
	pg_assert_true(strpos($html, 'id="ltd_earlier_convert"') !== false, 'Convert is offered');
	pg_assert_true(strpos($html, '"form":"ltd_earlier_convert"') !== false, 'the form gets its script with no page type to convert');
	pg_assert_true(strpos(pg_lte_drawer_html($row, $entry, true), '"form":"ltd_earlier_convert"') === false, 'no script while a move runs');
	$script = pg_ltd_convert_script('ltd_earlier_convert');
	$send = substr($script, strpos($script, 'var send = function'), 300);
	pg_assert_true(strpos($send, 'button.disabled = true;') !== false && strpos($send, 'button.disabled = true;') < strpos($send, 'form.submit();'), 'the button is disabled before the form is sent');
}

function _lte_component($name, $category, $tree, $widget = false)
{
	return array('name' => $name, 'category' => $category, 'widget' => $widget, 'tree' => $tree);
}

function _lte_ref($id)
{
	return array('type' => 'shared_ref', 'props' => array('sharedId' => $id), 'children' => array());
}

function test_lte_frame_category()
{
	pg_assert_true(pg_ltd_frame_category('classic_style:12:top:1'), 'a frame part');
	pg_assert_true(pg_ltd_frame_category('classic_style:12:bottom:2'));
	pg_assert_true(pg_ltd_frame_category('classic_style:12'), 'a whole frame');
	pg_assert_false(pg_ltd_frame_category('classic_style:0:top:1'));
	pg_assert_false(pg_ltd_frame_category('cregion:12'));
	pg_assert_false(pg_ltd_frame_category('common_region:3'));
	pg_assert_false(pg_ltd_frame_category(''));
	pg_assert_false(pg_ltd_frame_category('xclassic_style:12'));
}

function test_lte_plan_entry_counts_frame_parts()
{
	// The census counts the region nodes inside the frame parts a page
	// places ("Main top"); the dry run lists the same ones the run's frame
	// step converts, and every other counted node is under Skipped or code.
	$row = array('id' => 9, 'name' => 'Main', 'pages' => 2, 'editable' => 0, 'left' => 2, 'before_split' => false, 'back' => false);
	$components = array(
		40 => _lte_component('Main top', 'classic_style:9:top:1', _lte_root(array(_lte_region('designer', 'nav'), _lte_region('menu', 'main'), _lte_region('common', 'header'), _lte_region('dynamic', 'clock'), _lte_ref(60)))),
		41 => _lte_component('Main bottom', 'classic_style:9:bottom:1', _lte_root(array(_lte_region('login'), _lte_ref(61)))),
		60 => _lte_component('Old banner', 'cregion:5', _lte_root(array(_lte_region('ad', 'banner')))),
		61 => _lte_component('Footer menu', '', _lte_root(array()), true),
		62 => _lte_component('Only held', 'classic_style:9:top:2', _lte_root(array(_lte_region('designer', 'held-frame')))),
	);
	$pages = array(
		array('page_id' => 1, 'page_name' => 'Home', 'holder' => null, 'tree' => _lte_root(array(_lte_ref(40), _lte_region('designer', 'slider'), _lte_ref(41)))),
		array('page_id' => 2, 'page_name' => 'Held', 'holder' => 'ayse', 'tree' => _lte_root(array(_lte_ref(62), _lte_region('designer', 'held-only')))),
	);
	$entry = pg_lte_plan_entry($row, $pages, array(), array(), $components);
	pg_assert_same(array(40, 41, 62), $entry['frames'], 'the frame parts every page places, a held page\'s too: a part is shared');
	pg_assert_same(array('slider', 'nav', 'held-frame'), $entry['parts']['designer'], 'the page\'s and the frame parts\' designer regions');
	pg_assert_same(array('header'), $entry['parts']['common'], 'a common region left in a frame part');
	$widgets = array();
	foreach ($entry['parts']['widgets'] as $w) $widgets[] = $w['type'] . ':' . $w['name'];
	pg_assert_same(array('menu:main', 'login:'), $widgets);
	pg_assert_same(array(array('type' => 'dynamic', 'name' => 'clock')), $entry['stays'], 'a frame part\'s Dynamic region stays code');

	$groups = pg_ltd_plan_groups($entry);
	$editable = array();
	foreach ($groups['editable'] as $g) $editable[$g['key']] = $g['names'];
	pg_assert_same(array('slider', 'nav', 'held-frame'), $editable['designer']);
	$skipped = array_column($groups['skipped'], 'reason', 'label');
	pg_assert_true(isset($skipped['Held']), 'the held page');
	pg_assert_true(isset($skipped['Old banner']), 'a component made before the run, holding a region, is listed with its reason');
	pg_assert_false(isset($skipped['Footer menu']), 'a widget with no region is not');
	pg_assert_same(2, count($groups['skipped']));

	// Every node the census counts on the pages not held is in one group.
	$census = pg_classic_closed_census($pages[0]['tree'], array_map(function ($c) { return $c['tree']; }, $components));
	$listed = count($entry['parts']['designer']) - 1 + count($entry['parts']['common']) + count($entry['parts']['widgets']) + count($entry['stays']) + 1;
	pg_assert_same($census['total'], $listed, 'targets (less the held part), the code row and the component under Skipped');

	$no_frames = pg_lte_plan_entry($row, $pages, array(), array());
	pg_assert_same(array(), $no_frames['frames'], 'no components given: the pages alone, as before');
	pg_assert_same(array('slider'), $no_frames['parts']['designer']);
}

function test_lte_plan_entry_before_split_unchanged()
{
	$row = array('id' => 9, 'name' => 'Old', 'pages' => 1, 'editable' => 0, 'left' => 1, 'before_split' => true, 'back' => true);
	$components = array(40 => _lte_component('Main', 'classic_style:9', _lte_root(array(_lte_region('page'), _lte_region('designer', 'nav')))));
	$pages = array(array('page_id' => 1, 'page_name' => 'Home', 'holder' => null, 'tree' => _lte_root(array(_lte_ref(40)))));
	$entry = pg_lte_plan_entry($row, $pages, array(), array(), $components);
	pg_assert_same('before_split', $entry['skip']);
	pg_assert_same(array(), $entry['frames']);
	pg_assert_same(array(), $entry['parts']['designer']);
	pg_assert_same(array(), pg_ltd_plan_groups($entry)['editable']);
	$html = pg_lte_drawer_html($row, $entry, false);
	pg_assert_true(strpos($html, 'id="ltd_earlier_convert"') === false, 'no Convert');
}

function test_lte_frame_part_edited_by_hand_keeps_all_but_its_regions()
{
	// A design moved before may have its frame parts edited in the designer:
	// the earlier run's frame step only puts a component or widget in each
	// region node's place; everything else in the part stays as stored.
	$edited = array('type' => 'root', 'props' => array('className' => 'hand-made'), 'children' => array(
		array('type' => 'section', '_id' => 'sd_3', 'props' => array('className' => 'container py-5', 'style' => array('background' => '#123')), 'children' => array(
			array('type' => 'heading', '_id' => 'sd_9', 'props' => array('text' => 'Added by hand', 'level' => 2), 'children' => array()),
			array('type' => 'region', '_id' => 'sd_4', 'props' => array('regionType' => 'designer', 'regionName' => 'nav'), 'children' => array()),
			array('type' => 'region', '_id' => 'sd_5', 'props' => array('regionType' => 'menu', 'regionName' => 'main'), 'children' => array()),
			array('type' => 'region', '_id' => 'sd_6', 'props' => array('regionType' => 'system', 'regionName' => ''), 'children' => array()),
		)),
		array('type' => 'shared_ref', '_id' => 'sd_7', 'props' => array('sharedId' => 77), 'children' => array(_lte_region('designer', 'inside'))),
		array('type' => 'custom_html', '_id' => 'sd_8', 'props' => array('html' => '<p>kept</p>'), 'children' => array()),
	));
	$targets = pg_ltd_part_targets($edited);
	pg_assert_same(array('nav'), $targets['designer'], 'a placed component is not entered');
	$made = array("designer\nnav" => array('id' => 31, 'name' => 'nav'), "menu\nmain" => array('id' => 32, 'name' => 'Main Menu'));
	$count = 0;
	$out = pg_ltd_frame_splice($edited, $made, $count);
	pg_assert_same(2, $count);
	$want = $edited;
	$want['children'][0]['children'][1] = array('type' => 'shared_ref', 'props' => array('sharedId' => 31, 'sharedName' => 'nav'), 'children' => array(), '_id' => 'sd_4');
	$want['children'][0]['children'][2] = array('type' => 'shared_ref', 'props' => array('sharedId' => 32, 'sharedName' => 'Main Menu'), 'children' => array(), '_id' => 'sd_5');
	pg_assert_same($want, $out, 'only the region nodes change');

	// A second run finds nothing left to make.
	$again = pg_ltd_part_targets($out);
	pg_assert_same(array(), array_merge($again['common'], $again['designer'], $again['widgets']), 'a second run makes no second row');

	// The step writes the stored part's own tree back, never a tree rebuilt
	// from the classic style, and never the design row.
	$run = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_run.php');
	$frame = substr($run, strpos($run, 'function pg_ltd_run_frame('), strpos($run, 'function pg_ltd_run_widgets(') - strpos($run, 'function pg_ltd_run_frame('));
	pg_assert_true(strpos($frame, "json_decode((string)\$frame_row['tree_json'], true)") !== false, 'the stored tree is read');
	pg_assert_true(strpos($frame, 'pg_ltd_frame_splice(') !== false);
	pg_assert_same(false, strpos($frame, 'pg_classic_style_frame'), 'no tree from the classic style');
	pg_assert_same(false, strpos($frame, 'UPDATE style'), 'the design row is not touched');
	pg_assert_true(strpos($frame, 'pg_ltd_run_part_rows(') !== false, 'an earlier design\'s widgets go through pg_ltd_widget_row(): one per region and style');
	$step = substr($run, strpos($run, "case 'frame':"), 300);
	pg_assert_true(strpos($step, 'pg_ltd_placed_frame_rows(') !== false, 'an earlier design works the frame parts its pages place');
	$parts = substr($run, strpos($run, 'function pg_ltd_run_page_parts('), 1200);
	pg_assert_true(strpos($parts, 'pg_ltd_placed_frame_rows(') !== false, 'page_parts enters what the frame parts place');
}
