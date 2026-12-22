<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product attribute and a new offer proposed in the Workspace
 * (includes/workspace/ai_store_kinds.php): the attribute's writes shared
 * with the product_attributes routes (includes/fn/product_attribute_write.php),
 * its option lines and removals, the leave and tiers it passes, a new
 * offer read and checked as POST /offers reads and checks it, and the list
 * of objects its conditions and results are carried in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/product_attributes.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_ai_store_attribute_offer_test_current()
{
	return array(
		array('id' => 11, 'label' => 'S', 'no_value' => '0'),
		array('id' => 12, 'label' => 'M', 'no_value' => '0'),
		array('id' => 13, 'label' => 'Kırmızı', 'no_value' => '0'),
	);
}

// The route and the Workspace's writer call the same writes; the route
// keeps no INSERT, UPDATE or DELETE of its own.
function test_product_attribute_writes_are_shared()
{
	foreach (array('api_product_attributes_create' => 'pg_product_attribute_create(', 'api_product_attributes_update' => 'pg_product_attribute_update(',
		'api_product_attributes_delete' => 'pg_product_attribute_delete(') as $route => $call) {
		$source = pg_test_function_source($route);
		pg_assert_contains($call, $source, $route . ' writes through the shared module');
		pg_assert_false((bool) preg_match('/\b(INSERT|UPDATE|DELETE)\b/', $source), $route . ' writes no SQL of its own');
	}

	$writer = pg_test_function_source('ws_change_write_product_attribute');

	foreach (array('pg_product_attribute_create(', 'pg_product_attribute_update(', 'pg_product_attribute_delete(') as $call) {
		pg_assert_contains($call, $writer, 'the Workspace writes with ' . $call);
	}

	pg_assert_contains('pg_product_attribute_option_plan(', pg_test_function_source('ws_ai_store_attribute_plan'), 'and plans the options as the route does');
}

// The shared checks answer what the route answered: an option's problem and
// a plan's problem in the route's words.
function test_product_attribute_problem_words()
{
	$read = pg_product_attribute_options_from(array(array('label' => 'Red'), array('label' => 'RED')), false);
	pg_assert_same(lang(array('string' => 'The option {var:1} is given more than once.', 'vars' => array('RED'))), pg_product_attribute_options_problem_text($read['problem'], false));

	$plan = pg_product_attribute_option_plan(workspace_ai_store_attribute_offer_test_current(), array(array('id' => 0, 'label' => 'KIRMIZI')), array());
	pg_assert_same('taken', $plan['problem']['kind']);
	pg_assert_contains('Kırmızı', pg_product_attribute_plan_problem_text($plan['problem'], 4, workspace_ai_store_attribute_offer_test_current()), 'the option it meets is named');

	$plan = pg_product_attribute_option_plan(workspace_ai_store_attribute_offer_test_current(), array(), array(99));
	pg_assert_same(lang(array('string' => 'Option {var:1} does not belong to attribute {var:2}.', 'vars' => array(99, 4))),
		pg_product_attribute_plan_problem_text($plan['problem'], 4, workspace_ai_store_attribute_offer_test_current()));
}

// "label" adds an option, "id: label" renames one, only where ids are taken.
function test_ws_ai_store_attribute_option_lines()
{
	pg_assert_same(array(array('label' => 'XL'), array('id' => 12, 'label' => 'Medium'), array('id' => 11, 'label' => 'Small')),
		ws_ai_store_attribute_options(array('XL', '12: Medium', '#11=Small'), true), 'three lines of an update');
	pg_assert_same(array(array('label' => '12: Medium')), ws_ai_store_attribute_options(array('12: Medium'), false), 'a new attribute takes labels only');
}

// An option is removed by its label, folded as the screen folds it, or by
// its id with its label; one the attribute does not have is refused, not
// dropped, and so is an id alone: the card would show a number.
function test_ws_ai_store_attribute_removals()
{
	$current = workspace_ai_store_attribute_offer_test_current();

	pg_assert_same(array(12, 13), ws_ai_store_attribute_removals(array('#12: M', 'KIRMIZI'), $current), 'by id with its label, by label');
	pg_assert_same(lang(array('string' => 'Name the option to remove with its label: {var:1}.', 'vars' => '11: S')), ws_ai_store_attribute_removals(array('11'), $current), 'an id alone');
	pg_assert_same(lang(array('string' => 'The attribute has no option {var:1}.', 'vars' => '12: L')), ws_ai_store_attribute_removals(array('12: L'), $current), 'an option renamed since');
	pg_assert_same(lang(array('string' => 'The attribute has no option {var:1}.', 'vars' => 'XL')), ws_ai_store_attribute_removals(array('XL'), $current), 'an option it lacks');
}

// A label that is a number (a shoe size) is that option, whatever other
// option has the number as its id.
function test_ws_ai_store_attribute_removals_by_a_number_label()
{
	$sizes = array(array('id' => 38, 'label' => '40'), array('id' => 39, 'label' => '38'), array('id' => 40, 'label' => '39'));

	pg_assert_same(array(39), ws_ai_store_attribute_removals(array('38'), $sizes), 'size 38, not the option with the id 38');
	pg_assert_same(array(38), ws_ai_store_attribute_removals(array('38: 40'), $sizes), 'the option with the id 38');
}

// An update's plan, without a name to look up: options renamed, added and
// removed as the route plans them; a new attribute needs an option and
// takes no removal.
function test_ws_ai_store_attribute_plan()
{
	$record = array('id' => 4, 'name' => 'size', 'label' => 'Size');
	$made = ws_ai_store_attribute_plan('update', $record, array('options' => array('12: Medium', 'XL'), 'remove_options' => array('S')), workspace_ai_store_attribute_offer_test_current());

	pg_assert_same('', $made['error']);
	pg_assert_same(array(12), array_column($made['plan']['update'], 'id'), 'M renamed');
	pg_assert_same(array('XL'), array_column($made['plan']['insert'], 'label'), 'XL added');
	pg_assert_same(array(11), $made['plan']['remove'], 'S removed');

	$made = ws_ai_store_attribute_plan('update', $record, array('options' => array('12: S')), workspace_ai_store_attribute_offer_test_current());
	pg_assert_contains('S', $made['error'], 'a rename onto a label it has is refused');

	pg_assert_same(lang('Please add an option.'), ws_ai_store_attribute_plan('create', null, array('label' => 'Colour'), array())['error'], 'a new attribute needs an option');
	pg_assert_contains('remove_options', ws_ai_store_attribute_plan('create', null, array('options' => array('Red'), 'remove_options' => array('1')), array())['error'], 'and removes none');
	pg_assert_same(array(array('id' => 0, 'label' => 'Red')), ws_ai_store_attribute_plan('create', null, array('options' => array('Red')), array())['options']);
}

// The attribute's fields as ws_ai_store_kinds() gives them, read from its
// source: the kind itself is offered only where the tables are.
function workspace_ai_store_attribute_offer_test_fields()
{
	$fields = array();
	$source = pg_test_function_source('ws_ai_store_kinds');
	$source = substr($source, (int) strpos($source, "\$kinds['product_attribute']"));

	preg_match_all("/'(name|label|options|remove_options)'\s*=> array\('(\w+)', (?:array\((\d+), (\d+)\)|(\d+)), lang\('([^']+)'\), '(\w*)'\)/", $source, $found, PREG_SET_ORDER);

	foreach ($found as $field) {
		$fields[$field[1]] = array($field[2], ($field[5] !== '') ? (int) $field[5] : array((int) $field[3], (int) $field[4]), $field[6], $field[7]);
	}

	return $fields;
}

// An update that names only options is a change: a field the record keeps no
// column for is a remark to ws_changes_input(), which refuses an update of
// remarks alone, so "add XL to Size" was never proposed.
function test_ws_ai_store_attribute_options_alone_are_a_change()
{
	$fields = workspace_ai_store_attribute_offer_test_fields();
	$record = ws_ai_setting_record_of('product_attribute', array('id' => 4, 'name' => 'size', 'label' => 'Size'));

	pg_assert_same(array('name', 'label', 'options', 'remove_options'), array_keys($fields));

	foreach (array('options' => 'XL', 'remove_options' => '12: M') as $name => $line) {
		pg_assert_true($fields[$name][3] !== '', $name . ' is no remark');
		$from = ws_change_current_value($fields[$name], $record);
		pg_assert_same(array(), $from, $name . ': none changed yet, before and after the proposal');
		pg_assert_true($from !== ws_change_value($fields[$name], array($line)), $name . ': a line is a change');
		pg_assert_same($from, ws_change_value($fields[$name], array()), $name . ': no line is none');
		pg_assert_same('—', ws_ai_setting_show('product_attribute', $name, $from), $name . ' reads as none');
		pg_assert_same(null, ws_ai_setting_show('product_attribute', $name, array($line)), 'a line as it stands');
	}
}

// Its name and label go back as they came and may go under a leave; its
// options and a delete reach every product in them and are asked. It is
// asked under the products scope, as its routes are.
function test_ws_ai_store_attribute_leave_and_tiers()
{
	pg_assert_same('may', ws_talk_leave_kinds()['product_attribute'] ?? '', 'classed may');
	pg_assert_same(array('read' => 'products:read', 'write' => 'products:write'), ws_ai_store_scopes()['product_attribute']);
	pg_assert_contains('products:write', ws_ai_store_scope_refusal('product_attribute', array('products:read')), 'the write is asked');

	$source = pg_test_function_source('ws_ai_store_kinds');
	pg_assert_contains("'tier3'    => array('options', 'remove_options')", $source, 'its options are tier 3');

	$types = array('product_attribute' => array('actions' => array('create', 'update', 'delete'), 'tier3' => array('options', 'remove_options'),
		'fields' => array('name' => array('text', 100, 'Name', 'name'), 'label' => array('text', 255, 'Label', 'label'),
			'options' => array('lines', array(100, 270), 'Options', ''), 'remove_options' => array('lines', array(100, 270), 'Removed', ''))));

	pg_assert_true(ws_talk_leave_may('product_attribute', 'update', array('label'), $types), 'a label goes under a leave');
	pg_assert_false(ws_talk_leave_may('product_attribute', 'update', array('options'), $types), 'an option is asked');
	pg_assert_false(ws_talk_leave_may('product_attribute', 'delete', array(), $types), 'a delete is asked');
	pg_assert_contains("case 'product_attribute':", pg_test_function_source('ws_change_check'), 'ws_change_check() checks it');
}

// A new offer is a create of the offer kind, with POST /offers' fields; its
// create-only fields keep it tier 3, so it is asked.
function test_offer_kind_takes_a_create()
{
	$offer = pg_test_ws_change_types()['offer'];

	pg_assert_true(in_array('create', $offer['actions'], true), 'an offer is made new');
	pg_assert_same(array('code'), $offer['required']);
	pg_assert_same(array('code', 'require_code', 'conditions', 'actions'), array_keys($offer['create']));
	pg_assert_same('objects', $offer['create']['actions'][0], 'its results are objects');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('offer', 'create', array('code', 'actions'), array('offer' => $offer)), 'a new offer is asked');
	pg_assert_contains('ws_ai_store_offer_check(', pg_test_function_source('ws_change_check'), 'checked as POST /offers checks it');
	pg_assert_contains('ws_ai_store_offer_create(', pg_test_function_source('ws_change_write_offer'), 'and written by the editor\'s save');
	pg_assert_contains('_pg_offer_save(', pg_test_function_source('ws_ai_store_offer_create'));
	pg_assert_same(array(), ws_change_audit_target('offer', 'create', array('ok' => true, 'id' => 5)), 'its save records the audit line once');
}

// The Workspace's fields as POST /offers names them, and its checks are the
// route's: api_offer_create_checked() wraps the same api_offer_create_check().
function test_offer_create_goes_through_the_route_check()
{
	pg_assert_same(array('code' => 'SPRING', 'enabled' => false, 'description' => 'x', 'actions' => array(array('type' => 'discount_order', 'percentage' => 10))),
		ws_ai_store_offer_params(array('code' => 'SPRING', 'status' => 'disabled', 'description' => 'x', 'actions' => array(array('type' => 'discount_order', 'percentage' => 10)))));

	pg_assert_contains('api_offer_create_check(', pg_test_function_source('ws_ai_store_offer_checked'));
	pg_assert_contains('api_offer_payload(', pg_test_function_source('ws_ai_store_offer_checked'));

	ws_ai_store_offer_library();
	pg_assert_contains('api_offer_create_check(', pg_test_function_source('api_offer_create_checked'), 'the route answers from the same check');

	$checked = ws_ai_store_offer_checked(array('code' => 'A', 'actions' => array(array('type' => 'discount_order', 'amount' => 500, 'percentage' => 10))));
	pg_assert_same(null, $checked['clean']);
	pg_assert_true($checked['error'] !== '', 'the route\'s refusal is the change\'s');
}

// Conditions and results are a list of objects, at most so many and so long.
function test_ws_change_objects()
{
	$limit = array(2, 200);

	pg_assert_same(array(array('type' => 'subtotal', 'amount' => 5000)), ws_change_objects('[{"type":"subtotal","amount":5000}]', $limit), 'JSON text');
	pg_assert_same(array(), ws_change_objects('', $limit), 'none');
	pg_assert_same(null, ws_change_objects(array('subtotal'), $limit), 'a word is no object');
	pg_assert_same(null, ws_change_objects(array('a' => array('type' => 'x')), $limit), 'an object is no list');
	pg_assert_same(null, ws_change_objects(array(array('type' => 'a'), array('type' => 'b'), array('type' => 'c')), $limit), 'too many');
	pg_assert_same(null, ws_change_objects(array(array('type' => str_repeat('x', 300))), $limit), 'too long');
	pg_assert_same('type discount_shipping, percentage 100, shipping_method_ids 2, 5',
		ws_change_object_text(array('type' => 'discount_shipping', 'percentage' => 100, 'shipping_method_ids' => array(2, 5))), 'as a card reads it');
}
