<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page type settings a converted page keeps: each is carried
 * into its widget (pg_layout_widget_seed(), pg_layout_widget_tree_seed()) or
 * the page is not converted (pg_layout_widget_held()), and the checkout's two
 * tax boxes are drawn when the classic page draws them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/legacy_to_designer_plan.php');

function test_converted_record_page_keeps_its_settings()
{
	pg_assert_same(array('classic_row' => true, 'form_page_id' => 5, 'access_control' => 'submitter_only'),
		pg_layout_widget_seed('form item view', array('custom_form_page_id' => '5', 'submitter_security' => '1')), 'the setting is carried');
	pg_assert_same(array('classic_row' => true, 'form_page_id' => 5),
		pg_layout_widget_seed('form item view', array('custom_form_page_id' => '5', 'submitter_security' => '0')), 'without it the widget\'s own: public');
	pg_assert_same(array('classic_row' => true, 'form_page_id' => 5, 'edit_by_members' => true, 'edit_by_submitter' => true),
		pg_layout_widget_seed('form item view', array('custom_form_page_id' => '5', 'submitted_form_editable_by_registered_user' => '1', 'submitted_form_editable_by_submitter' => '1')), 'who may edit is carried');

	$off = array('submitter_security' => '1', 'submitted_form_editable_by_registered_user' => '0', 'submitted_form_editable_by_submitter' => '0', 'hook_code' => '');
	pg_assert_same(array(), pg_layout_widget_held('form item view', $off));
	pg_assert_same(array('hook_code'), pg_layout_widget_held('form item view',
		array('submitted_form_editable_by_registered_user' => '1', 'submitted_form_editable_by_submitter' => '1', 'hook_code' => '$a = 1;') + $off));

	$facts = array('kind' => 'form_item_view', 'held' => array('hook_code'));
	pg_assert_same('held', pg_ltd_type_target('record', $facts, false, array('form_item_view'))['state'], 'the page is not converted, whatever kinds are');
}

function test_converted_list_keeps_its_filters()
{
	$names = array(31 => 'publish', 32 => 'Submitter');
	$filter = function ($standard, $field, $operator, $value, $dynamic = '', $attribute = '0') {
		return array('standard_field' => $standard, 'form_field_id' => $field, 'operator' => $operator, 'value' => $value,
			'dynamic_value' => $dynamic, 'dynamic_value_attribute' => $attribute);
	};
	$row = array('custom_form_page_id' => '7', 'filters' => array(
		$filter('', '31', 'is equal to', 'Yes'),
		$filter('submitted_date_and_time', '0', 'is greater than', '', 'days ago', '90'),
		$filter('', '0', 'contains', ''),
	));
	pg_assert_same(array(
		array('field' => 'publish', 'operator' => 'is equal to', 'value' => 'Yes', 'dynamic_value' => '', 'dynamic_value_attribute' => 0),
		array('field' => 'submitted_date_and_time', 'operator' => 'is greater than', 'value' => '', 'dynamic_value' => 'days ago', 'dynamic_value_attribute' => 90),
	), pg_layout_widget_seed('form list view', $row, $names)['filters'], 'the widget\'s own shape; a blank row is none');
	pg_assert_same(array(), pg_layout_widget_held('form list view', $row, $names));
	pg_assert_false(isset(pg_layout_widget_seed('form list view', array('filters' => array()), $names)['filters']), 'no filter, no setting');

	$row['filters'] = array($filter('', '99', 'is equal to', 'Yes'));
	pg_assert_same(array('filters'), pg_layout_widget_held('form list view', $row, $names), 'a field the form no longer has');
	$row['filters'] = array($filter('submitter', '0', 'is equal to', 'ada'));
	pg_assert_same(array('filters'), pg_layout_widget_held('form list view', $row, $names), 'a form field of the same name: the widget may compare the other');
	$row['filters'] = array_fill(0, 51, $filter('', '31', 'is equal to', 'Yes'));
	pg_assert_same(array('filters'), pg_layout_widget_held('form list view', $row, $names), 'more than the widget applies');
}

function test_converted_list_that_waits_for_a_search_is_held()
{
	pg_assert_same(array('results_on_search'), pg_layout_widget_held('form list view', array('search' => '1', 'show_results_by_default' => '0')));
	pg_assert_same(array('browse', 'results_on_search'), pg_layout_widget_held('form list view', array('browse' => '1', 'show_results_by_default' => '0')));
	pg_assert_same(array(), pg_layout_widget_held('form list view', array('search' => '1', 'show_results_by_default' => '1')));
	pg_assert_same(array(), pg_layout_widget_held('form list view', array('search' => '0', 'browse' => '0', 'show_results_by_default' => '0')), 'nothing to search by: it always lists');
}

function test_converted_calendars_keep_their_calendars()
{
	$row = array('calendar_ids' => array('3', '5'), 'default_view' => 'upcoming', 'number_of_upcoming_events' => '4', 'calendar_event_view_page_id' => '191');
	pg_assert_same(array('calendar_ids' => array(3, 5), 'default_view' => 'upcoming', 'number_of_upcoming_events' => 4, 'event_page_id' => 191),
		pg_layout_widget_seed('calendar view', $row));
	pg_assert_same(array('calendar_ids' => array(3)), pg_layout_widget_seed('calendar view',
		array('calendar_ids' => array('3'), 'default_view' => '', 'number_of_upcoming_events' => '0', 'calendar_event_view_page_id' => '0')), 'nothing set: the widget\'s own');
	pg_assert_same(array('calendar_ids' => array(3)), pg_layout_widget_seed('calendar event view', array('calendar_ids' => array('3'), 'notes' => '0')));
	foreach (array('calendar view', 'calendar event view') as $type) {
		pg_assert_same(array(), pg_layout_widget_held($type, array('calendar_ids' => array('3'))));
		pg_assert_same(array('calendars'), pg_layout_widget_held($type, array('calendar_ids' => array())), $type . ': no calendar shows none, in the widget every one');
	}
}

function test_converted_event_page_leaves_the_notes_out()
{
	$tree = array('type' => 'root', 'children' => array(
		array('type' => 'semantic', 'props' => array('_bindings' => array('eo_visible_if' => 'has_notes')), 'children' => array()),
		array('type' => 'semantic', 'props' => array('_bindings' => array('eo_visible_if' => 'has_location')), 'children' => array()),
	));
	$off = pg_layout_widget_tree_seed('calendar event view', array('notes' => '0'));
	$kept = pg_layout_widget_tree_apply($tree, $off);
	pg_assert_same(1, count($kept['children']));
	pg_assert_same('has_location', $kept['children'][0]['props']['_bindings']['eo_visible_if']);
	pg_assert_same($tree, pg_layout_widget_tree_apply($tree, pg_layout_widget_tree_seed('calendar event view', array('notes' => '1'))));
	pg_assert_same(array(), pg_layout_widget_tree_seed('calendar event view', array()), 'a page without its row');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0 || !pg_assert_same(1, preg_match('/\n    function _sdClassicTreeSeed\(.*?\n    }\n/s', $js, $m), 'the editor\'s twin')) {
		return;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgcps');
	file_put_contents($file, $m[0] . 'console.log(JSON.stringify(_sdClassicTreeSeed(' . json_encode($tree) . ', ' . json_encode($off) . ')));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same($kept, json_decode(implode("\n", $out), true), 'the editor leaves them out too');
}

function test_converted_search_keeps_its_scope()
{
	$row = array('search_folder_id' => '0', 'search_catalog_items' => '1', 'product_group_id' => '37', 'catalog_detail_page_id' => '986');
	pg_assert_same(array('search_scope' => 'all', 'product_group_id' => 37, 'catalog_detail_page_id' => 986), pg_layout_widget_seed('search results', $row));
	pg_assert_same(array(), pg_layout_widget_held('search results', $row));
	$row['search_catalog_items'] = '0';
	pg_assert_same('pages', pg_layout_widget_seed('search results', $row)['search_scope'], 'products only where the page searches them');
	$row['search_folder_id'] = '12';
	pg_assert_same(array('search_scope' => 'pages', 'search_folder_id' => 12), pg_layout_widget_seed('search results', $row));
	$row['search_catalog_items'] = '1';
	pg_assert_same(array('search_folder'), pg_layout_widget_held('search results', $row), 'the widget leaves the catalog out of a folder\'s search');
}

function test_converted_shop_pages_keep_their_settings()
{
	pg_assert_same(array('ordering_off'), pg_layout_widget_held('catalog detail', array('allow_customer_to_add_product_to_order' => '0')));
	pg_assert_same(array(), pg_layout_widget_held('catalog detail', array('allow_customer_to_add_product_to_order' => '1')));
	pg_assert_same(array('hook_code'), pg_layout_widget_held('shopping cart', array('hook_code' => '$a = 1;')));
	pg_assert_same(array(), pg_layout_widget_held('shopping cart', array('hook_code' => '')));

	$row = array('custom_field_1_label' => 'Note', 'custom_field_2_label' => '', 'po_number' => '1', 'form' => '1', 'shipping_form' => '1', 'quick_add_product_group_id' => '4');
	pg_assert_same(array('custom_fields', 'po_number', 'quick_add', 'billing_form', 'shipping_form'), pg_layout_widget_held('express order', $row));
	pg_assert_same(array('quick_add', 'billing_form', 'shipping_form'), pg_layout_widget_held('express order', $row, array(), true), 'the page\'s own layout file draws the fields');
	pg_assert_same(array(), pg_layout_widget_held('express order', array('custom_field_1_label' => '', 'po_number' => '0', 'form' => '0', 'shipping_form' => '0')));
}

function test_converted_page_held_settings_have_words()
{
	foreach (array('filters', 'browse', 'results_on_search', 'hook_code', 'calendars', 'search_folder',
		'ordering_off', 'custom_fields', 'po_number', 'quick_add', 'billing_form', 'shipping_form') as $code) {
		pg_assert_true(pg_layout_held_label($code) !== $code, $code . ' is named on the screens');
	}
}

// The layouts of the checkout put the boxes under pg_vat_tax_boxes_offered():
// converted, they stand under the widget's flag of the same answer.
function test_converted_tax_boxes_follow_the_store()
{
	$box = '<?php if (pg_vat_tax_boxes_offered()): ?><div class="row"><input type="text" name="tax_number"></div><?php endif ?>';
	foreach (array('billing information', 'express order') as $type) {
		$r = pg_layout_convert($type, $box, array('state' => pg_layout_convert_state($type, array())));
		pg_assert_same(array(), $r['dropped'], $type);
		pg_assert_contains('"eo_visible_if":"asks_tax_number"', json_encode($r['tree']), $type);
	}

	pg_widget_load('billing_information');
	pg_widget_load('express_order');
	$bi = 'pg_bi_flags';
	pg_assert_true($bi(array(), false, false, false, false, false, true)['asks_tax_number'], 'billing: asked');
	pg_assert_false($bi(array(), false, false, false, false)['asks_tax_number'], 'billing: not asked');
	pg_assert_true(pg_eo_layout_flags(array(), array('tax_number' => true))['asks_tax_number'], 'express order: asked');
	pg_assert_false(pg_eo_layout_flags(array(), array())['asks_tax_number'], 'express order: not asked');
	pg_assert_contains("'tax_number' => pg_vat_tax_boxes_offered()", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php'));

	$tree = array('type' => 'root', 'children' => array(array('type' => 'semantic', 'props' => array('_bindings' => array('eo_visible_if' => 'asks_tax_number')), 'children' => array())));
	$shown = $tree;
	_eo_apply_visibility_bindings($shown, array('asks_tax_number' => true));
	pg_assert_same(1, count($shown['children']), 'a store that asks draws them');
	_eo_apply_visibility_bindings($tree, array('asks_tax_number' => false));
	pg_assert_same(0, count($tree['children']), 'another does not');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_same(2, substr_count($js, "['asks_tax_number',"), 'the editor offers the condition on both widgets');
}

// A setting whose loss would let more people see or do something refuses the
// conversion by hand too; any other is named in the confirm.
function test_converted_page_by_hand_is_refused_where_it_would_open_more()
{
	$offer = function ($held) {
		return _pg_widget_offers_of(array(7 => array('kind' => 'form_list_view', 'cfg' => array(), 'tree' => array(), 'held' => $held)))[7];
	};
	foreach (array('filters', 'calendars', 'ordering_off') as $code) {
		pg_assert_same(array(pg_layout_held_label($code)), $offer(array('columns', $code))['refused'], $code);
	}
	$narrows = array('featured_items', 'new_items', 'columns', 'advanced_search', 'sort', 'sort_3', 'header', 'footer', 'browse', 'results_on_search',
		'hook_code', 'search_folder', 'custom_fields', 'po_number', 'quick_add', 'billing_form', 'shipping_form');
	pg_assert_same(array(), $offer($narrows)['refused'], 'the designer decides');
	pg_assert_same(count($narrows), count($offer($narrows)['held']), 'and is told');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	foreach (array('_sdLayoutWidgetPlace', '_sdClassicConvert') as $name) {
		pg_assert_same(1, preg_match('/\n    function ' . $name . '\(.*?\n    }\n/s', $js, $m), $name);
		$asked = strpos($m[0], 'if (_sdClassicRefused(o)) return;');
		pg_assert_true($asked !== false, $name . ' asks');
		foreach (array('window.confirm(', '_swCreateRow(', '_sdRegionToWidget(', '_sdClassicFileConvert(') as $step) {
			pg_assert_true((strpos($m[0], $step) === false) || ($asked < strpos($m[0], $step)), $name . ': before ' . $step);
		}
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0 || !pg_assert_same(1, preg_match('/\n    function _sdClassicRefused\(.*?\n    }\n/s', $js, $m))) {
		return;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgcps');
	file_put_contents($file, 'var said = []; function esc(s) { return s; } function _sdT(s, v) { return s.replace("{var}", v); } function sdToast(s) { said.push(s); }'
		. $m[0] . 'console.log(JSON.stringify([_sdClassicRefused({refused: ["Filters"]}), _sdClassicRefused({refused: []}), _sdClassicRefused({}), said]));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	$res = json_decode(implode("\n", $out), true);
	pg_assert_same(array(true, false, false), array_slice((array) $res, 0, 3));
	pg_assert_same(1, count($res[3] ?? array()), 'said once');
	pg_assert_contains('Filters', $res[3][0] ?? '');
}
