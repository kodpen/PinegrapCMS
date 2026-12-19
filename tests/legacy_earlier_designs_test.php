<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Designs moved earlier" card: a component holding the page
 * content, the card's rows, a design's dry run entry and its groups, the
 * cursor of a design's run and its two steps, and the wiring of the move
 * screen.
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

function test_lte_state_walks_two_steps()
{
	pg_assert_same(array('page_parts', 'types'), pg_ltd_steps(false, true));
	$state = pg_lte_state_new(array('id' => 9, 'name' => 'home set'), array('id' => 2, 'username' => 'erdal'), 1764000000);
	pg_assert_same(array(9), $state['styles']);
	pg_assert_same(array(9), $state['earlier']);
	pg_assert_same('page_parts', $state['step']);
	pg_assert_same('home set', $state['names']['9']);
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
	pg_assert_same('convert', pg_ltd_type_target('Shop', array('dropped' => array()) + $facts, false)['state'], 'nothing dropped');
	$module = (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/legacy_earlier_designs.php');
	$plan = substr($module, strpos($module, 'function pg_lte_plan('), 2000);
	pg_assert_true(strpos($plan, 'pg_ltd_type_file_dropped(') !== false && strpos($plan, 'pg_ltd_type_file_dropped(') < strpos($plan, 'pg_ltd_type_target('), 'the dry run reads a layout file\'s drops before its target');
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
