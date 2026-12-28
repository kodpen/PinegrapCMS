<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a new product takes from the assistant beside its columns
 * (includes/workspace/product_reach.php, bulk.php, assist_record_new.php):
 * options, compare-at price, prices by market and address on one product and
 * on a row of a bulk create, the variant set it is filed into, and the sale
 * that waits for a person whatever a job's box, an agent's tier or a leave
 * allows.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// The answers of the small shop of new_product_variant_run.php, null where
// PHP has no SQLite.
function new_product_test_ask($check, $rows = array())
{
	$output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/new_product_variant_run.php') . ' '
		. escapeshellarg((string) json_encode(array('check' => (object) $check, 'rows' => (object) $rows))) . ' 2>&1');
	$seen = json_decode((string) $output, true);

	pg_assert_true(is_array($seen), (string) $output);

	return empty($seen['skipped']) ? $seen : null;
}

function new_product_test_pairs($options)
{
	$pairs = array();

	foreach ($options as $attribute_id => $option_id) {
		$pairs[] = array('attribute_id' => $attribute_id, 'option_id' => $option_id);
	}

	return $pairs;
}

function test_new_product_takes_options_prices_and_address()
{
	$blue = new_product_test_pairs(array(1 => 12, 2 => 21));
	$seen = new_product_test_ask(array(
		'all'      => array('options' => $blue, 'compare_at_price' => 5000, 'market_prices' => array(3 => 4000), 'address' => 'blue-shirt', 'group_ids' => array(5, 6)),
		'browse'   => array('group_ids' => array(6)),
		'none'     => array('name' => 'X'),
		'market'   => array('market_prices' => array(8 => 4000)),
		'option'   => array('options' => new_product_test_pairs(array(1 => 21))),
		'address'  => array('address' => 'red-mug'),
		'group'    => array('address' => 'linen-shirts'),
	));

	if ($seen === null) {
		return;
	}

	pg_assert_same('', $seen['check']['all'], 'a new product takes every one of them');
	pg_assert_same('', $seen['check']['browse'], 'a browse group asks for no option');
	pg_assert_same('', $seen['check']['none']);
	pg_assert_same('There is no market 8.', $seen['check']['market']);
	pg_assert_same('Option 21 does not belong to attribute 1.', $seen['check']['option']);
	pg_assert_contains('red-mug', $seen['check']['address'], 'an address another product has');
	pg_assert_contains('linen-shirts', $seen['check']['group'], 'or a group');
}

function test_card_names_the_groups_of_a_new_product()
{
	$seen = new_product_test_ask(array());

	if ($seen !== null) {
		pg_assert_same('summer · shirt-set · #77', $seen['groups'], 'by name, a group that is gone by its id');
	}
}

function test_new_product_is_held_against_its_variant_set()
{
	$seen = new_product_test_ask(array(
		'no_options' => array('group_ids' => array(5)),
		'one_axis'   => array('group_ids' => array(5), 'options' => new_product_test_pairs(array(1 => 12))),
		'clash'      => array('group_ids' => array(5), 'options' => new_product_test_pairs(array(1 => 11, 2 => 21))),
	));

	if ($seen === null) {
		return;
	}

	pg_assert_contains('Linen shirt: ', $seen['check']['no_options'], 'the set is named');
	pg_assert_contains('Without an option: Color, Size.', $seen['check']['no_options']);
	pg_assert_contains('Without an option: Size.', $seen['check']['one_axis'], 'only the missing one');
	pg_assert_contains('Linen shirt: ', $seen['check']['clash']);
	pg_assert_contains('SHIRT-RED-S', $seen['check']['clash'], 'the variant that has them');
}

// Two rows of one card are held against each other: the first is no product
// yet when the second is checked.
function test_bulk_rows_are_held_against_each_other()
{
	$row = function ($options, $group = 5) {
		return array('name' => 'X', 'group_ids' => array($group), 'options' => new_product_test_pairs($options));
	};
	$seen = new_product_test_ask(array(), array(
		'apart'  => array($row(array(1 => 12, 2 => 21)), $row(array(1 => 12, 2 => 22))),
		'same'   => array($row(array(1 => 12, 2 => 21)), array('name' => 'Y'), $row(array(1 => 12, 2 => 21))),
		'browse' => array($row(array(1 => 12), 6), $row(array(1 => 12), 6)),
	));

	if ($seen === null) {
		return;
	}

	pg_assert_same('', $seen['rows']['apart']);
	pg_assert_same('rows[2]: Row 0 has the same options in the same variant set.', $seen['rows']['same'], 'both rows are named');
	pg_assert_same('', $seen['rows']['browse'], 'a browse group holds nothing');
}

function test_bulk_rows_do_not_share_an_address()
{
	$types = pg_test_ws_change_types();
	$out = ws_bulk_create_rows('product', array(
		array('name' => 'A', 'address' => 'linen-shirt'),
		array('name' => 'B'),
		array('name' => 'C'),
		array('name' => 'D', 'address' => 'linen-shirt'),
	), $types['product']);

	pg_assert_false($out['ok']);
	pg_assert_same('rows[3]: The address linen-shirt is already on row 0.', $out['error']);
}

function test_new_product_on_sale_is_said_in_plain_words()
{
	pg_assert_true(ws_pr_goes_on_sale('product', 'create', array('enabled' => true)));
	pg_assert_true(ws_pr_goes_on_sale('product_new', 'create', array('enabled' => true)));
	pg_assert_false(ws_pr_goes_on_sale('product_new', 'create', array('enabled' => false)));
	pg_assert_false(ws_pr_goes_on_sale('product', 'update', array('enabled' => true)), 'a product already made has its own row');
	pg_assert_false(ws_pr_goes_on_sale('page', 'create', array('enabled' => true)));

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
	pg_assert_contains('ws_pr_goes_on_sale($type, $action, $values)', pg_test_function_source('ws_change_card_warning'), 'the card asks it');

	$spec = array('type' => 'product', 'action' => 'create', 'field' => '', 'fields' => array(), 'only_empty' => '', 'rows' => array(array('name' => 'A', 'enabled' => true), array('name' => 'B', 'enabled' => false), array('name' => 'C')));
	$said = ws_bulk_summary($spec, 3);
	pg_assert_contains('on sale in the shop at once: 1', $said);

	unset($spec['rows'][0]);
	pg_assert_contains('not on sale', ws_bulk_summary($spec, 2));

	pg_assert_same('120.00 · Address: mug · goes on sale',
		str_replace('Product ID / SKU: M-1 · ', '', ws_bulk_create_sample_row(array('name' => 'M-1', 'short_description' => 'Mug', 'enabled' => true), '120.00', array('Address: mug'))['to']));
}

// A job's box, an agent's tier and a talk's leave each stop at the person.
function test_new_product_on_sale_waits_for_a_person()
{
	pg_assert_true(ws_assist_rn_on_sale('product_new', 'create', array('name', 'enabled')));
	pg_assert_false(ws_assist_rn_on_sale('product_new', 'create', array('name')));
	pg_assert_false(ws_assist_rn_on_sale('product', 'update', array('enabled')), 'a product already made keeps its own rule');

	$all = array('may_read' => true, 'may_change' => true, 'never' => false, 'kind_level' => 'apply', 'action_level' => 'apply', 'inside' => true, 'ceiling' => 'apply', 'action' => 'create', 'publishes' => true, 'may_publish' => true, 'tier3' => true);
	pg_assert_same('apply', ws_assist_gate_answer($all));
	pg_assert_same('propose', ws_assist_gate_answer(array('person' => true) + $all), 'whatever the box allows');
	pg_assert_same('read', ws_assist_gate_answer(array('person' => true, 'never' => true) + $all), 'and never raised');

	$types = ws_change_types();
	pg_assert_true(ws_talk_leave_may('product_new', 'create', array('name'), $types));
	pg_assert_false(ws_talk_leave_may('product_new', 'create', array('name', 'enabled'), $types), 'a leave does not cover it');

	$row = function ($names) {
		return array('record_type' => 'product_new', 'action' => 'create', 'record_id' => 0, 'fields' => json_encode(array_map(function ($name) {
			return array('name' => $name, 'from' => null, 'to' => '1');
		}, $names)));
	};
	pg_assert_true(ws_agent_applies_at_once(array($row(array('name'))), 3, $types));
	pg_assert_false(ws_agent_applies_at_once(array($row(array('name', 'enabled'))), 3, $types), 'the highest tier waits too');
}

// The deciders' approval is a person's; the end of the decision time is not.
function test_new_product_on_sale_at_the_deciders()
{
	pg_assert_same('person', ws_assist_deciding('person'));
	pg_assert_same('person', ws_assist_deciding(), 'kept while the changes are written');
	pg_assert_same(true, ws_assist_deciding(true));
	pg_assert_same(false, ws_assist_deciding(false));

	$apply = pg_test_function_source('ws_assist_decide_apply');
	pg_assert_contains("ws_assist_deciding(((int) \$by > 0) ? 'person' : true)", $apply);

	$refusal = pg_test_function_source('ws_assist_rn_apply_refusal');
	pg_assert_true(strpos($refusal, "ws_assist_deciding() === 'person'") < strpos($refusal, 'ws_assist_rn_on_sale('), 'a person\'s approval passes first');
}
