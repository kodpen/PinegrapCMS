<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for many variant products on one bulk card
 * (includes/workspace/bulk_variant_sets.php): the rows it takes, the sets
 * held against each other, the order they are made in, what is new said
 * once, the card and its "Compare", and the single create's own functions
 * checking and writing each row.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_whole.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A set of two variants as an assistant sends it.
function workspace_bulk_variant_sets_test_row($name, $more = array())
{
	return $more + array('name' => $name, 'variants' => array(
		array('name' => $name . '-S', 'attributes' => array(array('attribute' => 'Größe', 'option' => 'S')), 'price' => 2490, 'quantity' => 4),
		array('name' => $name . '-M', 'attributes' => array(array('attribute' => 'Größe', 'option' => 'M')), 'price' => 2990),
	));
}

function workspace_bulk_variant_sets_test_rows($rows)
{
	$types = pg_test_ws_change_types();

	return ws_bulk_create_rows('variant_set', $rows, $types['variant_set']);
}

function test_workspace_bulk_variant_sets_rows_and_ceiling()
{
	$rows = array();

	for ($i = 1; $i <= 21; $i++) {
		$rows[] = workspace_bulk_variant_sets_test_row('Hemd ' . $i);
	}

	$checked = workspace_bulk_variant_sets_test_rows(array_slice($rows, 0, 20));
	pg_assert_true($checked['ok'], 'twenty sets: ' . $checked['error']);
	pg_assert_same(2490, $checked['rows'][19]['variants'][0]['price'], 'the variants in the single create\'s shape');
	pg_assert_same($checked['rows'], workspace_bulk_variant_sets_test_rows($checked['rows'])['rows'], 'read again the same at Apply');

	$over = workspace_bulk_variant_sets_test_rows($rows);
	pg_assert_false($over['ok'], 'twenty-one');
	pg_assert_contains((string) WS_BULK_SETS_MAX, $over['error']);

	$bad = workspace_bulk_variant_sets_test_row('Hose');
	$bad['variants'][1]['price'] = '29.90';
	$refused = workspace_bulk_variant_sets_test_rows(array($rows[0], $bad));
	pg_assert_false($refused['ok'], 'a price that is no minor units');
	pg_assert_contains('rows[1]', $refused['error'], 'the row is named');

	$placeholder = workspace_bulk_variant_sets_test_rows(array($rows[0] + array('placeholder' => true)));
	pg_assert_false($placeholder['ok'], 'a placeholder picture is a product\'s');
}

function test_workspace_bulk_variant_sets_held_against_each_other()
{
	$clash = function ($rows) {
		return ws_bulk_sets_clash(workspace_bulk_variant_sets_test_rows($rows)['rows']);
	};
	$shirt = workspace_bulk_variant_sets_test_row('Shirt');
	$hat = workspace_bulk_variant_sets_test_row('Hat');

	pg_assert_same('', $clash(array($shirt, $hat)), 'two sets that share nothing');

	$same = $hat;
	$same['variants'][1]['name'] = 'shirt-s';
	pg_assert_contains('rows[1]', $clash(array($shirt, $same)), 'a SKU twice, whatever its letters');

	$same = $hat;
	$same['variants'][0]['barcode'] = 'SHIRT-M';
	pg_assert_contains('SHIRT-M', $clash(array($shirt, $same)), 'a barcode that is another set\'s SKU');

	$own = $hat;
	$own['variants'][0]['barcode'] = 'Hat-S';
	pg_assert_same('', $clash(array($shirt, $own)), 'a variant\'s barcode may be its own SKU');

	pg_assert_contains('rows[1]', $clash(array($shirt, array('short_description' => 'SHIRT') + $hat)), 'the group\'s name twice, by the name it gets');
	pg_assert_contains('rows[0]', $clash(array(array('parent_name' => 'hat') + $shirt, $hat)), 'a category that is another row\'s set');
	pg_assert_same('', $clash(array(array('parent_name' => 'Autumn') + $shirt, array('parent_name' => 'Autumn') + $hat)), 'one category for both');
}

// The category is on sale as the set it is made with is.
function test_workspace_bulk_variant_sets_on_sale_first()
{
	$rows = array(array('name' => 'a'), array('name' => 'b', 'enabled' => true), array('name' => 'c', 'enabled' => false), array('name' => 'd', 'enabled' => true));

	pg_assert_same(array(1, 3, 0, 2), ws_bulk_sets_order($rows));
	pg_assert_same(array('ids' => array(1, 3, 0, 2), 'total' => 4), ws_bulk_match(array('type' => 'variant_set', 'action' => 'create', 'rows' => $rows)));
}

function test_workspace_bulk_variant_sets_new_said_once()
{
	$plan = function ($options, $made, $new) {
		return array('axes' => array(7 => array('title' => 'Colour', 'options' => $options, 'made' => $made, 'new' => $new)), 'parent_name' => 'Autumn');
	};
	$told = array();
	$first = ws_bulk_sets_untold($plan(array(1 => 'Navy', 2 => 'White'), array(1, 2), true), $told);

	pg_assert_true($first['axes'][7]['new'], 'the first row makes the attribute');
	pg_assert_same('Autumn', $first['parent_name']);

	$second = ws_bulk_sets_untold($plan(array(1 => 'NAVY', 2 => 'Red'), array(1, 2), true), $told);

	pg_assert_false($second['axes'][7]['new'], 'the second finds it');
	pg_assert_same(array(2), array_values($second['axes'][7]['made']), 'and adds one option');
	pg_assert_same('', $second['parent_name']);
	pg_assert_same(1, count(pg_variant_whole_new_lines($second)));

	$third = ws_bulk_sets_untold($plan(array(1 => 'Red'), array(1), true), $told);
	pg_assert_same(array(), pg_variant_whole_new_lines($third), 'nothing left to say');
}

function workspace_bulk_variant_sets_test_change($count, $status = 'pending', $progress = null)
{
	$fields = array();

	for ($i = 1; $i <= $count; $i++) {
		$fields[] = array('label' => 'Set ' . $i, 'from' => '', 'to' => '2 variants', 'html' => '', 'matrix' => array(
			'head' => array('Size', 'SKU', 'Price', 'Stock', 'GTIN'), 'price' => 2, 'manual' => 'Price typed for this variant',
			'rows' => array(
				array('options' => array('S'), 'sku' => $i . '-S', 'price' => '24,90 €', 'manual' => true, 'stock' => '4', 'more' => array('—')),
				array('options' => array('M'), 'sku' => $i . '-M', 'price' => '29,90 €', 'manual' => false, 'stock' => '—', 'more' => array(($i === 1) ? '4006381333931' : '—')),
			),
		));
	}

	return array('id' => 9, 'type' => 'variant_set', 'type_label' => 'Variant set', 'action' => 'bulk', 'status' => $status, 'can_apply' => true, 'fields' => $fields,
		'bulk' => array('total' => $count, 'create' => true, 'sets' => true, 'list' => true, 'progress' => $progress));
}

function test_workspace_bulk_variant_sets_card_in_a_talk()
{
	$card = ws_talk_change_card(workspace_bulk_variant_sets_test_change(20), '');

	pg_assert_same(20, count($card['rows']), 'every set is on the card');
	pg_assert_same(WS_TALK_CARD_ROWS, $card['fold'], 'the ones past the first folded');
	pg_assert_same(0, $card['more']);
	pg_assert_true($card['list'], 'every variant under Compare');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');
	$variants = ws_bulk_compare_variants(workspace_bulk_variant_sets_test_change(1)['fields'][0]['matrix']);
	pg_assert_same(array('S', '1-S · 24,90 € (Price typed for this variant) · Stock: 4'), array($variants[0]['label'], $variants[0]['to']));
	pg_assert_same('1-M · 29,90 € · GTIN: 4006381333931', $variants[1]['to'], 'what a variant has of its own');

	$failed = ws_talk_change_card(workspace_bulk_variant_sets_test_change(2, 'applied', array('done' => 1, 'skipped' => 0, 'failed' => 1, 'total' => 2, 'errors' => array('Set 2: 2-S is taken'))), '');
	pg_assert_contains('Set 2: 2-S is taken', $failed['note'], 'a set that was not made, with its reason');

	$hidden = array('hidden' => true) + workspace_bulk_variant_sets_test_change(2);
	$hidden['bulk']['list'] = false;
	pg_assert_same(false, ws_talk_change_card($hidden, '')['list'], 'nothing for a reader who may not see it');
}

function test_workspace_bulk_variant_sets_card_keeps_every_row()
{
	$sample = array_fill(0, 20, array('label' => 'Set', 'from' => '', 'to' => '2 variants', 'matrix' => array('rows' => array())));
	$row = array('fields' => json_encode(array('type' => 'variant_set', 'action' => 'create', 'field' => '', 'operation' => '', 'rows' => array(array('name' => 'Set', 'enabled' => true)))),
		'snapshot' => json_encode(array('matched' => 20, 'sample' => $sample)));

	pg_assert_same(20, count(ws_bulk_present($row)['sample']));
}

function test_workspace_bulk_variant_sets_pictures_counted_together()
{
	$bare = workspace_bulk_variant_sets_test_row('A', array('enabled' => true));
	$pictured = array('images' => array('a.jpg')) + $bare;
	$one = $bare;
	$one['variants'][0]['images'] = array('b.jpg');

	pg_assert_same(2, count(ws_picture_line_set_bare($bare)));
	pg_assert_same(0, count(ws_picture_line_set_bare($pictured)), 'the set\'s pictures stand for its variants');
	pg_assert_same(1, count(ws_picture_line_set_bare($one)));
	pg_assert_same(null, ws_picture_line_bulk(array('type' => 'variant_set', 'action' => 'create', 'rows' => array($pictured, array('enabled' => false) + $bare))), 'none, or off sale');
}

// Both assistants are told, and a row is written by the single create.
function test_workspace_bulk_variant_sets_told_and_written()
{
	pg_assert_contains('WS_BULK_SETS_MAX', pg_test_function_source('ws_bulk_guide'), 'Pinegrap AI\'s guide');
	pg_assert_contains('WS_BULK_SETS_MAX', pg_test_function_source('ws_api_changes_param'), 'the text Claude and applications read');
	pg_assert_contains('WS_BULK_SETS_STEP', pg_test_function_source('ws_bulk_step'), 'one set a slice');
	pg_assert_contains("ws_change_write(\$viewer, \$type, 'create'", pg_test_function_source('ws_bulk_create_row'), 'the one writer');
	pg_assert_contains("(\$type === 'variant_set') && !\$create", pg_test_function_source('ws_bulk_input'), 'made in bulk, not changed in bulk');
	pg_assert_false(in_array('variant_set', ws_bulk_types(), true));
}
