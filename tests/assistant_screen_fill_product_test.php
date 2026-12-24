<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the filling of Add Product and Edit Product by an assistant
 * (includes/workspace/ai_screen_fill.php, assets/js/pg_assistant_fill.js,
 * assets/js/product_builder.js): the variants as one field, the pictures,
 * the fields behind a switch and those never filled.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

function assistant_screen_fill_product_test_look($single = false)
{
	return ws_ai_fill_look_clean(json_encode(array('look' => 'abcdef12-1', 'screen' => $single ? 'edit_product.php' : 'add_product.php', 'title' => 'Create Product', 'fields' => array(
		array('key' => 'price', 'label' => 'Unit Price', 'type' => 'money'),
		array('key' => 'inventory', 'label' => 'Inventory Tracking', 'type' => 'checkbox'),
		array('key' => 'inventory_quantity', 'label' => 'Inventory Quantity', 'type' => 'number', 'after' => array('inventory', 'on')),
		array('key' => 'pictures', 'label' => 'Pictures', 'type' => 'pictures', 'now' => 'a.jpg; b.jpg'),
		array('key' => 'private_folder', 'label' => 'Folder', 'type' => 'select'),
		array('key' => 'grant_private_access', 'label' => 'Access', 'type' => 'checkbox'),
		array('key' => 'variants', 'label' => 'Variants', 'type' => 'variants', 'single' => $single, 'axes' => array(
			array('Renk', array('Kırmızı', 'Mavi', 'Yeşil')),
			array('Beden', array('S', 'M', 'L')),
			array('', array('x')),
			'junk',
		)),
	))));
}

function assistant_screen_fill_product_test_value($value, $single = false)
{
	$look = assistant_screen_fill_product_test_look($single);

	return ws_ai_fill_variants_value($value, $look['fields']['variants']);
}

// What gives the buyers access to a folder is never filled; the rest is told
// with the switch it stands behind and what it holds.
function test_assistant_screen_fill_product_look()
{
	$look = assistant_screen_fill_product_test_look();
	pg_assert_same(array('price', 'inventory', 'inventory_quantity', 'pictures', 'variants'), array_keys($look['fields']));
	pg_assert_same(array('Renk', 'Beden'), array_column($look['fields']['variants']['axes'], 'name'));

	$text = ws_ai_fill_look_text($look);
	pg_assert_contains('inventory_quantity | number | Inventory Quantity | only with inventory = on', $text);
	pg_assert_contains('pictures | pictures | Pictures | now: a.jpg; b.jpg', $text);
	pg_assert_contains('attributes: Renk: Kırmızı, Mavi, Yeşil; Beden: S, M, L', $text);
	pg_assert_contains('one option an attribute and no rows', ws_ai_fill_look_text(assistant_screen_fill_product_test_look(true)));
}

function test_assistant_screen_fill_product_behind_a_switch()
{
	$look = assistant_screen_fill_product_test_look();

	$got = ws_ai_fill_check($look, array('inventory_quantity' => 5));
	pg_assert_same(array('inventory_quantity'), array_keys($got['unsure']));
	$got = ws_ai_fill_check($look, array('inventory_quantity' => 5, 'inventory' => false));
	pg_assert_same(array('inventory_quantity'), array_keys($got['unsure']));
	$got = ws_ai_fill_check($look, array('inventory_quantity' => 5, 'inventory' => true));
	pg_assert_same(array(), $got['unsure']);
}

function test_assistant_screen_fill_product_variants_value()
{
	$got = assistant_screen_fill_product_test_value('{"axes": [{"name": "renk", "options": ["KIRMIZI", "Mavi", "mavi"]}, {"name": "Beden", "options": ["S"]}], "rows": [{"options": ["Mavi", "S"], "price": 199.9, "stock": 5, "pictures": [12, "12"]}, {"options": {"Renk": "Mavi"}, "sku": "X"}]}');
	pg_assert_same('', $got['error']);
	pg_assert_same(2, count($got['value']['axes'][0]['options']), 'one option once');
	pg_assert_same(array('options' => array(array('axis' => '', 'option' => 'Mavi'), array('axis' => '', 'option' => 'S')), 'price' => '199.9', 'stock' => '5', 'pictures' => array('12')), $got['value']['rows'][0]);
	pg_assert_same('Renk', $got['value']['rows'][1]['options'][0]['axis']);
	pg_assert_same(array('Mavi'), assistant_screen_fill_product_test_value(array('axes' => array('Renk' => array('Mavi'))))['value']['axes'][0]['options'], 'a map of names');

	// An attribute or option the shop does not have is refused, never made.
	pg_assert_contains('"Mor" of Renk', assistant_screen_fill_product_test_value('{"axes": [{"name": "Renk", "options": ["Mor"]}]}')['error']);
	pg_assert_contains('"Kumaş"', assistant_screen_fill_product_test_value('{"axes": [{"name": "Kumaş", "options": ["Keten"]}]}')['error']);
	foreach (array('junk', '{}', '{"axes": [], "rows": []}', '{"rows": [{"price": 1}]}', '{"rows": [{"options": ["S"], "price": [1]}]}') as $bad) {
		pg_assert_false(assistant_screen_fill_product_test_value($bad)['ok'], $bad);
	}
}

// Edit Product holds one product.
function test_assistant_screen_fill_product_single()
{
	pg_assert_true(assistant_screen_fill_product_test_value('{"axes": [{"name": "Renk", "options": ["Mavi"]}]}', true)['ok']);
	pg_assert_false(assistant_screen_fill_product_test_value('{"axes": [{"name": "Renk", "options": ["Mavi", "Yeşil"]}]}', true)['ok']);
	pg_assert_false(assistant_screen_fill_product_test_value('{"rows": [{"options": ["Mavi"], "price": 1}]}', true)['ok']);
}

// The two ceilings are one, and a fill neither makes an option nor writes
// the hidden list the save posts.
function test_assistant_screen_fill_product_builder_side()
{
	$builder = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');
	pg_assert_contains('var FILL_COMBINATIONS = ' . WS_AI_FILL_VARIANTS . ';', $builder);

	$from = strpos($builder, 'filled by an assistant */');
	$part = substr($builder, (int) $from, (int) strpos($builder, 'unsaved changes */', (int) $from) - (int) $from);
	pg_assert_contains('window.pgProductFill', $part);
	pg_assert_contains('renderMatrix();', $part);
	pg_assert_true(strpos($part, 'postAction(') === false);
	pg_assert_true(strpos($part, 'variants_json') === false);
}

function test_assistant_screen_fill_product_text_under_node()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		pg_assert_true(true, 'node is not available');
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgfill');
	file_put_contents($file, 'global.window = {}; global.document = {documentElement: {lang: "en"}};'
		. 'require(' . json_encode(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_fill.js') . ');'
		. 'function state(price) { return {axes: [{name: "Size", options: ["S", "M"]}], drawn: [{key: "1", label: "S"}, {key: "2", label: "M"}], rows: {1: {name: "A-S", price: "10.00", inventory_quantity: "", short_description: "Shirt S"}, 2: {name: "A-M", price: price, inventory_quantity: "4", short_description: "Large"}}}; }'
		. 'var text = window.pgAssistantFill.told.variants;'
		. 'console.log(JSON.stringify([text(state("10.00"), null), text(state("12.00"), state("10.00")), text(state("1"), state("1"))]));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	pg_assert_same(0, $code, implode("\n", $out));
	pg_assert_same(array("Size: S, M; S: A-S \u{00B7} 10.00; M: A-M \u{00B7} 10.00 \u{00B7} 4 \u{00B7} Large", "M: A-M \u{00B7} 12.00 \u{00B7} 4 \u{00B7} Large", ''), json_decode(implode("\n", $out), true), 'only what differs');
}
