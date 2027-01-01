<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the WooCommerce reader of the content import framework
 * (includes/import/woocommerce.php) on tests/fixtures/import/woocommerce.csv,
 * and the pure parts of the product writer (includes/import/write_product.php):
 * the product row and the variant set input.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/woocommerce.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/write_product.php');

// Every item of the fixture by source key; the cursor goes through JSON
// between items, as the cursor file takes it.
function pg_test_woocommerce_items()
{
	$cursor = pg_import_woocommerce_open(dirname(__DIR__) . '/tests/fixtures/import/woocommerce.csv');
	$items = array();

	while (true) {
		$cursor = json_decode(json_encode($cursor), true);
		$item = pg_import_woocommerce_next($cursor);

		if ($item === null) {
			break;
		}

		$items[$item['source_key']] = $item;
	}

	return $items;
}

// The file is told as a WooCommerce export.
function test_import_woocommerce_detected()
{
	$head = file_get_contents(dirname(__DIR__) . '/tests/fixtures/import/woocommerce.csv', false, null, 0, 8192);

	pg_assert_same('woocommerce', pg_import_detect_kind($head), 'kind');
	pg_assert_true(pg_import_reader_load('woocommerce'), 'reader loads');
}

// One item per product; variations come inside their parent.
function test_import_woocommerce_counts()
{
	$items = pg_test_woocommerce_items();

	pg_assert_same(array('woo:product:10', 'woo:product:11', 'woo:product:15', 'woo:product:16', 'woo:product:17'), array_keys($items), 'keys');

	foreach ($items as $item) {
		pg_assert_same('product', $item['kind'], 'kind of ' . $item['source_key']);
	}
}

// A simple product: price, stock, categories as paths, tags, pictures.
function test_import_woocommerce_simple()
{
	$data = pg_test_woocommerce_items()['woo:product:10']['data'];

	pg_assert_same('simple', $data['type'], 'type');
	pg_assert_same('MUG-01', $data['sku'], 'sku');
	pg_assert_same('Coffee Mug', $data['name'], 'name');
	pg_assert_same(1250, $data['price'], 'price');
	pg_assert_same(null, $data['compare_at'], 'no compare-at');
	pg_assert_same(25, $data['stock'], 'stock');
	pg_assert_same('0.8818', $data['weight'], 'Weight (kg) in pounds, the unit products.weight holds');
	pg_assert_same(array('4.9213', '3.1496', '3.7402'), array($data['length'], $data['width'], $data['height']), 'sizes (cm) in inches, a decimal comma read');
	pg_assert_same(true, $data['enabled'], 'published');
	pg_assert_same(array(array('Kitchen', 'Mugs'), array('Gifts')), $data['categories'], 'categories');
	pg_assert_same('coffee, mug', $data['keywords'], 'tags');
	pg_assert_same(2, count($data['images']), 'pictures');
	pg_assert_same('', $data['error'], 'no error');
}

// A variable product carries its variations: a sale price under the regular
// one, a typed price, a missing SKU, a price that is no amount left out.
function test_import_woocommerce_variable()
{
	$data = pg_test_woocommerce_items()['woo:product:11']['data'];

	pg_assert_same('variable', $data['type'], 'type');
	pg_assert_same(array('Color', 'Size'), $data['axes'], 'axes');
	pg_assert_same(2, count($data['variants']), 'variants');
	pg_assert_same(1, count($data['notes']), 'one left out');
	pg_assert_true(strpos($data['notes'][0], 'abc') !== false, 'the refused price is named');

	$blue = $data['variants'][0];
	pg_assert_same('TEE-BLUE-S', $blue['sku'], 'blue sku');
	pg_assert_same(1500, $blue['price'], 'sale price is the price');
	pg_assert_same(2000, $blue['compare_at'], 'regular price is compare-at');
	pg_assert_same(5, $blue['stock'], 'blue stock');
	pg_assert_same(array('Color' => 'Blue', 'Size' => 'S'), $blue['options'], 'blue options');
	pg_assert_same('woo:product:12', $blue['source_key'], 'blue key');

	$red = $data['variants'][1];
	pg_assert_same('TEE-13', $red['sku'], 'a variation without SKU takes the parent one and its id');
	pg_assert_same(1800, $red['price'], 'typed price');
	pg_assert_same(0, $red['stock'], 'out of stock');
	pg_assert_same(array('Color' => 'Red', 'Size' => 'M'), $red['options'], 'red options');
}

// Other kinds are skipped, an orphan variation fails, a draft is off.
function test_import_woocommerce_other_rows()
{
	$items = pg_test_woocommerce_items();

	pg_assert_same('other', $items['woo:product:15']['data']['type'], 'grouped');
	pg_assert_same('grouped', $items['woo:product:15']['data']['source_type'], 'grouped named');
	pg_assert_true($items['woo:product:17']['data']['error'] !== '', 'orphan variation');

	$poster = $items['woo:product:16']['data'];
	pg_assert_same('woo-16', $poster['sku'], 'sku from the id');
	pg_assert_same(123450, $poster['price'], 'decimal comma');
	pg_assert_same(false, $poster['enabled'], 'draft');
	pg_assert_same(null, $poster['stock'], 'not tracked');

	pg_assert_same('Variant set with 2 variants', pg_import_woocommerce_plan($items['woo:product:11'])['detail'], 'plan line');
}

// The list cells: a "\," stays in a name; a parent reference by SKU is
// compared case aside.
function test_import_woocommerce_cells()
{
	pg_assert_same(array('Tea, Coffee', 'Gifts'), pg_import_woocommerce_list('Tea\\, Coffee, Gifts'), 'escaped comma');
	pg_assert_same('id:11', pg_import_woocommerce_ref('id: 11'), 'id ref');
	pg_assert_same('tee', pg_import_woocommerce_ref('TEE'), 'sku ref');
	pg_assert_same(null, pg_import_woocommerce_stock(array('stock' => '', 'in stock?' => '1')), 'untracked');
	pg_assert_same(0, pg_import_woocommerce_stock(array('stock' => '-3', 'in stock?' => '1')), 'backorder');
}

// The writer's rows: a simple product's columns and a variant set that
// passes the set writer's own check.
function test_import_woocommerce_writer_rows()
{
	$data = pg_test_woocommerce_items()['woo:product:11']['data'];

	$row = pg_import_product_row(pg_test_woocommerce_items()['woo:product:10']['data'], 4);
	pg_assert_same('MUG-01', $row['name'], 'sku is name');
	pg_assert_same('Coffee Mug', $row['short_description'], 'name is short description');
	pg_assert_same(1250, $row['price'], 'price');
	pg_assert_same('1', $row['inventory'], 'tracked');
	pg_assert_same(25, $row['inventory_quantity'], 'quantity');
	pg_assert_same('1', $row['enabled'], 'enabled');

	$pairs = array(
		array(array('attribute_id' => 1, 'option_id' => 10), array('attribute_id' => 2, 'option_id' => 20)),
		array(array('attribute_id' => 1, 'option_id' => 11), array('attribute_id' => 2, 'option_id' => 21)),
	);
	$set = pg_import_product_variant_set($data, $data['variants'], $pairs, 7, array('tee.jpg'), 4);

	pg_assert_same(array(), pg_catalog_variant_set_check($set), 'set check');
	pg_assert_same('V-Neck T-Shirt', pg_catalog_variant_set_name($set), 'group name');
	pg_assert_same(7, $set['parent_id'], 'parent');
	pg_assert_same(1500, $set['price_base'], 'base is the lowest');
	pg_assert_same(2, count($set['attribute_meta']), 'axes');
	pg_assert_same(true, $set['variants'][0]['price_manual'], 'own prices');
	pg_assert_false(isset($set['common']['price']), 'price is per variant');
}

function test_import_woocommerce_weight_units()
{
	// The unit is the one the header names; WooCommerce's default is kg.
	pg_assert_same('2.2046', pg_import_woocommerce_measures(array('weight (kg)' => '1'))['weight'], 'kg');
	pg_assert_same('2.2046', pg_import_woocommerce_measures(array('weight (kg)' => '1,0'))['weight'], 'decimal comma');
	pg_assert_same('1.5', pg_import_woocommerce_measures(array('weight (lbs)' => '1.5'))['weight'], 'lbs as written');
	pg_assert_same('0.5', pg_import_woocommerce_measures(array('weight (oz)' => '8'))['weight'], 'oz');
	pg_assert_same('0.5512', pg_import_woocommerce_measures(array('weight (g)' => '250'))['weight'], 'g');
	pg_assert_same('2.2046', pg_import_woocommerce_measures(array('weight' => '1'))['weight'], 'no unit is kg');
	pg_assert_same('', pg_import_woocommerce_measures(array('weight (kg)' => ''))['weight'], 'empty');
	pg_assert_same('', pg_import_woocommerce_measures(array('weight (kg)' => 'heavy'))['weight'], 'words');
	pg_assert_same('', pg_import_woocommerce_measures(array('name' => 'x'))['weight'], 'no column');
}

function test_import_measure()
{
	pg_assert_same('2.2046', pg_import_measure(1, 'kg', 'weight'), 'kg');
	pg_assert_same('1', pg_import_measure(453.59237, 'g', 'weight'), 'g');
	pg_assert_same('0.0625', pg_import_measure(1, 'oz', 'weight'), 'oz');
	pg_assert_same('3', pg_import_measure(3, 'lb', 'weight'), 'lb');
	pg_assert_same('', pg_import_measure(0, 'kg', 'weight'), 'zero');
	pg_assert_same('', pg_import_measure(-2, 'kg', 'weight'), 'negative');
	pg_assert_same('', pg_import_measure(2, 'stone', 'weight'), 'an unknown unit is not guessed');
	pg_assert_same('', pg_import_measure(2, 'cm', 'weight'), 'nor one of a size');
	pg_assert_same('', pg_import_measure(2, 'none', 'length'), 'left out');
	pg_assert_same('', pg_import_measure(99999999, 'm', 'length'), 'more than its column holds');

	// The units WooCommerce offers for sizes.
	foreach (array('m' => '39.3701', 'cm' => '0.3937', 'mm' => '0.0394', 'in' => '1', 'yd' => '36') as $unit => $inches) {
		pg_assert_same($inches, pg_import_measure(1, $unit, 'length'), $unit);
	}
}

// A variation keeps its own weight and sizes; a cell it leaves empty is its
// product's, as WooCommerce shows it.
function test_import_woocommerce_variation_measures()
{
	$data = pg_test_woocommerce_items()['woo:product:11']['data'];
	$common = array_merge($data, pg_import_product_measures($data, array()));

	pg_assert_same(array('0.4409', '11.811', '7.874', '0.7874'), array($common['weight'], $common['length'], $common['width'], $common['height']), 'the product');
	pg_assert_same(array('weight' => '0.5512', 'length' => '13.1102', 'width' => '', 'height' => ''), pg_import_product_measures($data['variants'][0], array()), 'its own');

	$own = pg_import_product_variant_measures($data['variants'][0], $common, array());
	pg_assert_same(array('0.5512', '13.1102', '7.874', '0.7874'), array($own['weight'], $own['length'], $own['width'], $own['height']), 'filled from the product');

	$pairs = array(array(array('attribute_id' => 1, 'option_id' => 10)));
	$set = pg_import_product_variant_set($common, array($own), $pairs, 7, array(), 4);
	$product = pg_catalog_variant_set_product($set, $set['variants'][0], 9, null)['product'];

	pg_assert_same(array('0.5512', '13.1102', '7.8740', '0.7874'), array($product['weight'], $product['length'], $product['width'], $product['height']), 'written on its product');
	pg_assert_same('0.4409', $set['common']['weight'], 'the set');
}

// A heading that names a unit nobody knows: its figure is kept as written
// and the plan step asks the unit, naming the heading.
function test_import_woocommerce_unknown_unit()
{
	pg_assert_same(array('weight' => '', 'length' => '', 'width' => '', 'height' => '', 'length_figure' => '3.5'), pg_import_woocommerce_measures(array('length (cubit)' => '3,5')), 'as written');
	pg_assert_same('', pg_import_woocommerce_measures(array('weight (stone)' => '2'))['weight'], 'not kilograms');
	pg_assert_same('4', pg_import_woocommerce_measures(array('weight (lbs.)' => '4'))['weight'], 'a point after the unit');
	pg_assert_same('', pg_import_woocommerce_measures(array('weight class' => '4'))['weight'], 'another column');

	$file = tempnam(sys_get_temp_dir(), 'woo');
	file_put_contents($file, "\xEF\xBB\xBFID,Type,SKU,Name,Weight (stone),Length (cubit),Width (cubit),Height (cm)\n1,simple,A,A,2,3.5,1,2\n");
	$rows = pg_import_woocommerce_mapping($file);
	$cursor = pg_import_woocommerce_open($file);
	$data = pg_import_woocommerce_next($cursor)['data'];
	unlink($file);

	pg_assert_same(array('product_group', 'file_folder', 'weight_unit', 'dimension_unit'), array_keys($rows), 'both are asked');
	pg_assert_same('', $rows['dimension_unit']['default'], 'no unit is chosen for the person');
	pg_assert_true($rows['dimension_unit']['required'], 'an answer is needed');
	pg_assert_contains('length (cubit), width (cubit)', $rows['dimension_unit']['help'], 'the headings are named');
	pg_assert_same(array('weight' => '28', 'length' => '', 'width' => '', 'height' => '0.7874'), pg_import_product_measures(array('weight_figure' => '28') + $data, array('weight_unit' => 'lb', 'dimension_unit' => 'none')), 'left out');
	pg_assert_same('3.5', pg_import_product_measures($data, array('dimension_unit' => 'in'))['length'], 'in the unit chosen');

	pg_assert_same(array('product_group', 'file_folder'), array_keys(pg_import_woocommerce_mapping(dirname(__DIR__) . '/tests/fixtures/import/woocommerce.csv')), 'known units are not asked');
}

// WooCommerce writes a virtual or downloadable variation's type as
// "variation, virtual" (and a parent's as "variable, downloadable"): its
// rows still come with their parent, which keeps them as variants.
function test_import_woocommerce_virtual_variations()
{
	$file = PG_FUNCTIONS_DIR . '/data/temp/import_test_woo_virtual.csv';
	file_put_contents($file, "ID,Type,SKU,Name,Published,Stock,\"Regular price\",Parent,\"Attribute 1 name\",\"Attribute 1 value(s)\"\n"
		. "31,\"variation, downloadable, virtual\",EB-PDF,\"E-book - PDF\",1,,9.00,id:30,Format,PDF\n"
		. "30,\"variable, downloadable\",EB,E-book,1,,,,Format,\"PDF, EPUB\"\n"
		. "32,\"variation, virtual\",EB-EPUB,\"E-book - EPUB\",1,,8.00,EB,Format,EPUB\n");

	$cursor = pg_import_woocommerce_open($file);
	$items = array();

	while (($item = pg_import_woocommerce_next($cursor)) !== null) {
		$items[$item['source_key']] = $item;
	}

	@unlink($file);

	pg_assert_same(array('woo:product:30'), array_keys($items), 'variations come inside their parent only');
	pg_assert_same('variable', $items['woo:product:30']['data']['type'], 'parent type');
	pg_assert_same('', $items['woo:product:30']['data']['error'], 'no error');
	pg_assert_same(array('EB-PDF', 'EB-EPUB'), array_column($items['woo:product:30']['data']['variants'], 'sku'), 'both variants');
	pg_assert_same('variation', pg_import_woocommerce_type('Variation, Virtual'), 'type helper');
	pg_assert_same('simple', pg_import_woocommerce_type('simple, downloadable, virtual'), 'simple');
	pg_assert_same('grouped', pg_import_woocommerce_type('grouped'), 'other kinds as written');
}

// A sale price counts only inside its "Date sale price starts/ends" window:
// a sale scheduled for later is not the price yet.
function test_import_woocommerce_sale_window()
{
	$row = array('regular price' => '20.00', 'sale price' => '15.00', 'date sale price starts' => '2026-12-20', 'date sale price ends' => '2026-12-31');

	pg_assert_same(array('price' => 2000, 'compare_at' => null, 'refused' => ''), pg_import_woocommerce_money($row, '2026-12-04'), 'before the sale');
	pg_assert_same(array('price' => 1500, 'compare_at' => 2000, 'refused' => ''), pg_import_woocommerce_money($row, '2026-12-20'), 'first day');
	pg_assert_same(1500, pg_import_woocommerce_money($row, '2026-12-31')['price'], 'last day');
	pg_assert_same(2000, pg_import_woocommerce_money($row, '2027-01-01')['price'], 'after the sale');
	pg_assert_same(1500, pg_import_woocommerce_money(array('regular price' => '20.00', 'sale price' => '15.00'), '2026-12-04')['price'], 'no dates');
	pg_assert_same(1500, pg_import_woocommerce_money(array('regular price' => '20', 'sale price' => '15', 'date sale price starts' => '2026-12-01 00:00:00'), '2026-12-04')['price'], 'with a time');
}

// A product has no sale days here, so the report says what was lost of them.
function test_import_woocommerce_sale_days_are_named()
{
	$row = function ($starts, $ends, $price = '15.00') {
		return array('sale price' => $price, 'date sale price starts' => $starts, 'date sale price ends' => $ends);
	};
	$note = function ($rows) {
		return pg_import_woocommerce_sale_note($rows, '2027-01-05');
	};

	pg_assert_contains('ends its sale price on 2027-01-20', $note(array($row('', '2027-01-31'), $row('2026-12-01', '2027-01-20 23:59:59'))), 'the first day one of them ends');
	pg_assert_contains('planned from 2027-02-01 on was not taken', $note(array($row('2027-02-01', '2027-02-10'))), 'a sale to come');
	pg_assert_same('', $note(array($row('2026-12-01', '2027-01-04'), $row('2026-12-01', ''), $row('', '0000-00-00'), $row('', '2027-02-01', ''))), 'over already, without an end, without a sale price');

	$day = date('Y-m-d', time() + 864000);
	pg_assert_contains($day, implode(' ', pg_test_woocommerce_one(array('sale price' => '5', 'date sale price ends' => $day))['notes']), 'on the product\'s line');
}

// A row of the export with the given cells, as the reader gives it.
function pg_test_woocommerce_one($cells, $children = array())
{
	$row = function ($cells) {
		return pg_import_woocommerce_row(array_keys($cells), array_values($cells));
	};

	return pg_import_woocommerce_item($row($cells + array('id' => '5', 'type' => 'simple', 'sku' => 'X', 'name' => 'X', 'regular price' => '10')), array_map($row, $children), 2)['data'];
}

// Tax status and the Type cell's flags are the shop's own word.
function test_import_woocommerce_tax_and_shipping()
{
	foreach (array('taxable' => '1', '' => '1', 'none' => '0', 'shipping' => '0') as $status => $taxable) {
		pg_assert_same($taxable, pg_import_product_row(pg_test_woocommerce_one(array('tax status' => (string) $status)), 1)['taxable'], 'Tax status "' . $status . '"');
	}

	pg_assert_same('1', pg_import_product_row(pg_test_woocommerce_one(array()), 1)['taxable'], 'no such column');
	pg_assert_same('0', pg_import_product_row(pg_test_woocommerce_one(array('type' => 'simple, downloadable, virtual')), 1)['shippable'], 'virtual');
	pg_assert_same('1', pg_import_product_row(pg_test_woocommerce_one(array('type' => 'simple, downloadable')), 1)['shippable'], 'WooCommerce ships a download that is not virtual');

	$card = pg_import_product_row(pg_test_woocommerce_one(array('type' => 'simple, virtual', 'tax status' => 'none', 'meta: _gift_card' => 'yes')), 1);
	pg_assert_same(array('1', '0', '0'), array($card['gift_card'], $card['taxable'], $card['shippable']), 'a gift card');
}

// A tax class is kept where this site has a place for it, else named.
function test_import_woocommerce_tax_class()
{
	$data = pg_test_woocommerce_one(array('type' => 'variable', 'tax class' => 'reduced-rate'), array(
		array('id' => '6', 'type' => 'variation', 'sku' => 'X-S', 'regular price' => '10', 'tax class' => 'parent', 'attribute 1 name' => 'Size', 'attribute 1 value(s)' => 'S'),
		array('id' => '7', 'type' => 'variation', 'sku' => 'X-M', 'regular price' => '10', 'tax class' => 'books', 'attribute 1 name' => 'Size', 'attribute 1 value(s)' => 'M'),
	));
	pg_assert_same(array('reduced-rate', 'books'), array_column($data['variants'], 'tax_class'), 'parent is the product\'s');

	pg_assert_same('reduced', pg_import_product_tax_class($data['variants'][0], array('reduced', 'zero')));
	pg_assert_same('', pg_import_product_tax_class($data['variants'][0], array()), 'a site without the Rate Class field');

	$notes = pg_import_product_kind_notes($data, $data['variants'], array('reduced', 'zero'), true);
	pg_assert_same(1, count($notes));
	pg_assert_contains('(books)', $notes[0]);
	pg_assert_contains('(reduced-rate, books)', pg_import_product_kind_notes($data, $data['variants'], array(), true)[0]);
	pg_assert_same(array(), pg_import_product_kind_notes(pg_test_woocommerce_one(array('tax class' => '')), array(), array(), true), 'the standard class');
	pg_assert_same(1, count(pg_import_product_kind_notes(array('gift_card' => true), array(), array(), false)), 'gift cards are off');
}

// The exporter writes a line break as "\n" and an apostrophe before a sign.
function test_import_woocommerce_escaped_text()
{
	$data = pg_test_woocommerce_one(array('name' => "'+5 litre can", 'description' => '<p>One</p>\\n<p>Two</p>'));

	pg_assert_same('+5 litre can', $data['name']);
	pg_assert_same("<p>One</p>\n<p>Two</p>", $data['description']);
	pg_assert_same('C:\\new', pg_import_woocommerce_text('C:\\\\new'), 'those two characters in the text');
	pg_assert_same("'tis", pg_import_woocommerce_cell("'tis"), 'an apostrophe of its own');
}

// What has no place here is named, the rest is kept.
function test_import_woocommerce_brand_search_texts_and_notes()
{
	$data = pg_test_woocommerce_one(array('brands' => 'North Mill, Other', 'gtin, upc, ean, or isbn' => '036000291452', 'backorders allowed?' => 'notify',
		'meta: _yoast_wpseo_title' => '%%title%% %%sep%%', 'meta: _yoast_wpseo_metadesc' => 'By hand', 'visibility in catalog' => 'hidden', 'download 1 url' => 'https://old.example.test/a.pdf'));

	pg_assert_same(array('North Mill', '036000291452', true, '', 'By hand'), array($data['brand'], $data['barcode'], $data['backorder'], $data['title'], $data['meta_description']));
	pg_assert_same(2, count($data['notes']), 'the files and the hidden product');
	pg_assert_same(array(), pg_test_woocommerce_one(array('visibility in catalog' => 'visible'))['notes']);

	$shared = pg_test_woocommerce_one(array('type' => 'variable', 'stock' => '40'), array(array('id' => '6', 'type' => 'variation', 'sku' => 'X-S', 'regular price' => '10', 'stock' => 'parent', 'attribute 1 name' => 'Size', 'attribute 1 value(s)' => 'S')));
	pg_assert_contains('(40)', $shared['notes'][0], 'a shared stock');
}

// The rows of a variable product as the export writes them: the parent lists
// every value, and each child is array(id, SKU, options, other cells).
function pg_test_woocommerce_set($attributes, $children, $cells = array())
{
	$named = function ($attributes) {
		$row = array();
		$number = 0;

		foreach ($attributes as $name => $values) {
			$number++;
			$row['attribute ' . $number . ' name'] = (string) $name;
			$row['attribute ' . $number . ' value(s)'] = $values;
		}

		return $row;
	};
	$rows = array();

	foreach ($children as $child) {
		$rows[] = ($child[3] ?? array()) + array('id' => (string) $child[0], 'type' => 'variation', 'sku' => $child[1], 'published' => '1', 'name' => 'Tee - ' . implode(', ', array_filter($child[2], 'strlen')), 'regular price' => '20', 'in stock?' => '1') + $named($child[2]);
	}

	return pg_test_woocommerce_one($cells + array('type' => 'variable', 'sku' => 'TEE', 'name' => 'Tee', 'published' => '1', 'regular price' => '') + $named($attributes), $rows);
}

// SKU => options joined, of every variant.
function pg_test_woocommerce_codes($data)
{
	$codes = array();

	foreach ($data['variants'] as $variant) {
		$codes[$variant['sku']] = implode('/', $variant['options']);
	}

	return $codes;
}

// Three colours with the size left empty and three sizes on the parent, read
// from a file: nine variants, each with its own code and key, twice the same.
function test_import_woocommerce_any_value()
{
	$file = tempnam(sys_get_temp_dir(), 'woo');
	file_put_contents($file, "ID,Type,SKU,Name,Published,\"Is featured?\",\"In stock?\",Stock,\"Weight (kg)\",\"Sale price\",\"Regular price\",Images,Parent,\"Attribute 1 name\",\"Attribute 1 value(s)\",\"Attribute 1 visible\",\"Attribute 1 global\",\"Attribute 2 name\",\"Attribute 2 value(s)\",\"Attribute 2 visible\",\"Attribute 2 global\"\n"
		. "44,variable,vneck,\"V-Neck Shirt\",1,1,1,,0.5,,,,,Color,\"Blue, Green, Red\",1,1,Size,\"Large, Medium, Small\",1,1\n"
		. "45,variation,vneck-red,\"V-Neck Shirt - Red\",1,0,1,,,,20,https://shop.example.com/red.jpg,id:44,Color,Red,,1,Size,,,1\n"
		. "46,variation,vneck-green,\"V-Neck Shirt - Green\",1,0,1,,,,20,,id:44,Color,Green,,1,Size,,,1\n"
		. "47,variation,vneck-blue,\"V-Neck Shirt - Blue\",1,0,1,,0.6,12,15,,id:44,Color,Blue,,1,Size,,,1\n");

	$read = function () use ($file) {
		$cursor = pg_import_woocommerce_open($file);

		return pg_import_woocommerce_next($cursor);
	};
	$item = $read();
	$again = $read();
	unlink($file);
	$data = $item['data'];

	pg_assert_same('', $data['error'], 'imported');
	pg_assert_same(array(
		'vneck-red-Large' => 'Red/Large', 'vneck-red-Medium' => 'Red/Medium', 'vneck-red-Small' => 'Red/Small',
		'vneck-green-Large' => 'Green/Large', 'vneck-green-Medium' => 'Green/Medium', 'vneck-green-Small' => 'Green/Small',
		'vneck-blue-Large' => 'Blue/Large', 'vneck-blue-Medium' => 'Blue/Medium', 'vneck-blue-Small' => 'Blue/Small',
	), pg_test_woocommerce_codes($data), 'nine variants');
	pg_assert_same(9, count(array_unique(array_column($data['variants'], 'source_key'))), 'a key each');
	pg_assert_same($data, $again['data'], 'the same from run to run');
	pg_assert_same('V-Neck Shirt - Red, Large', $data['variants'][0]['name'], 'named by its values');
	pg_assert_same(array('https://shop.example.com/red.jpg'), $data['variants'][2]['images'], 'the picture of the row');
	pg_assert_same(array(1200, 1500), array($data['variants'][8]['price'], $data['variants'][8]['compare_at']), 'the prices of the row');
	pg_assert_same('1.3228', $data['variants'][8]['weight'], 'the weight of the row');
	pg_assert_same(null, $data['variants'][0]['stock'], 'not tracked');
	pg_assert_same(array('Color', 'Size'), $data['axes'], 'axes');
	pg_assert_same('Variant set with 9 variants', pg_import_woocommerce_plan($item)['detail'], 'the check');
	pg_assert_same(1, count($data['notes']), 'one line');
	pg_assert_contains('3', $data['notes'][0], 'the variations');
	pg_assert_contains('9', $data['notes'][0], 'the variants');
}

// A row that names a value goes before one that leaves it empty, wherever it
// stands; of two that name as many the first does.
function test_import_woocommerce_any_value_order()
{
	$lists = array('Color' => 'Blue, Red', 'Size' => 'S, M');
	$data = pg_test_woocommerce_set($lists, array(
		array(1, 'ANY', array('Color' => '', 'Size' => '')),
		array(2, 'RED', array('Color' => 'red', 'Size' => '')),
		array(3, 'RED-M', array('Color' => 'Red', 'Size' => 'M')),
		array(4, 'M', array('Color' => '', 'Size' => 'm')),
		array(5, 'RED-M2', array('Color' => 'RED', 'Size' => 'M')),
	));

	pg_assert_same(array('ANY-Blue-S' => 'Blue/S', 'RED-S' => 'Red/S', 'RED-M' => 'Red/M', 'M-Blue' => 'Blue/M'), pg_test_woocommerce_codes($data), 'who stands for what');
	pg_assert_same('woo:product:3', $data['variants'][2]['source_key'], 'a full row keeps its key');
	pg_assert_contains('Tee - RED, M', implode(' ', $data['notes']), 'the second row of a combination is named');

	// A row left out for its price keeps its combination: the other row's
	// price is not its own.
	$data = pg_test_woocommerce_set(array('Size' => 'S, M, L'), array(
		array(1, 'ANY', array('Size' => '')),
		array(2, 'L', array('Size' => 'L'), array('regular price' => 'abc')),
	));
	pg_assert_same(array('ANY-S' => 'S', 'ANY-M' => 'M'), pg_test_woocommerce_codes($data), 'L is not sold at the price of the others');

	// No attribute cell at all is an empty one when another row has it.
	$data = pg_test_woocommerce_set($lists, array(
		array(1, 'BLUE', array('Color' => 'Blue')),
		array(2, 'RED-S', array('Color' => 'Red', 'Size' => 'S')),
	));
	pg_assert_same(array('BLUE-S' => 'Blue/S', 'BLUE-M' => 'Blue/M', 'RED-S' => 'Red/S'), pg_test_woocommerce_codes($data), 'a missing attribute');
}

// An attribute the parent lists nothing for, and one only the variation has:
// left out, and the attribute is named.
function test_import_woocommerce_any_value_not_listed()
{
	foreach (array(array('Color' => 'Blue, Red', 'Size' => ''), array('Color' => 'Blue, Red')) as $lists) {
		$data = pg_test_woocommerce_set($lists, array(array(1, 'RED', array('Color' => 'Red', 'Size' => ''))));
		pg_assert_same(array(), $data['variants'], 'none');
		pg_assert_contains('Size', $data['notes'][0], 'the attribute is named');
		pg_assert_true($data['error'] !== '', 'the product fails');
	}
}

// Codes: a comma in a value, values one code cannot tell apart, a code of
// another row, and the 100 characters a code has.
function test_import_woocommerce_any_value_codes()
{
	$data = pg_test_woocommerce_set(array('Taste' => 'Tea\\, green, Extra  Strong'), array(
		array(1, 'A', array('Taste' => '')),
		array(2, 'B', array('Taste' => 'tea\\, Green')),
	));
	pg_assert_same(array('A-Extra-Strong' => 'Extra  Strong', 'B' => 'Tea, green'), pg_test_woocommerce_codes($data), 'an escaped comma, the parent\'s spelling');

	$data = pg_test_woocommerce_set(array('Size' => '1\\,5, 1 5, M', 'Color' => 'Red, Blue'), array(
		array(1, 'A', array('Size' => '', 'Color' => 'Red')),
		array(2, 'A-M', array('Size' => 'M', 'Color' => 'Blue')),
		array(3, str_repeat('x', 98), array('Size' => '', 'Color' => 'Blue')),
	));
	$codes = array_column($data['variants'], 'sku');
	pg_assert_same(6, count($codes), 'variants');
	pg_assert_same(6, count(array_unique(array_map('mb_strtolower', $codes))), 'each its own');
	pg_assert_same(100, max(array_map('mb_strlen', $codes)), 'within the column');
}

// More variants than a set may have: the row is left out, the others stay.
function test_import_woocommerce_any_value_limit()
{
	$values = implode(', ', range(1, 20));
	$data = pg_test_woocommerce_set(array('A' => $values, 'B' => $values), array(
		array(1, 'ALL', array('A' => '', 'B' => '')),
		array(2, 'ONE', array('A' => '1', 'B' => '')),
	));
	pg_assert_same(20, count($data['variants']), 'the row that fits');
	pg_assert_contains((string) PG_IMPORT_VARIANTS_MAX, $data['notes'][0], 'the limit is named');
}

// One stock for several variants is not written on each; none left is none
// for each, and a row that stands for one variant keeps its count.
function test_import_woocommerce_any_value_stock()
{
	$lists = array('Color' => 'Blue, Red', 'Size' => 'S, M');
	$data = pg_test_woocommerce_set($lists, array(
		array(1, 'BLUE', array('Color' => 'Blue', 'Size' => ''), array('stock' => '12', 'gtin, upc, ean, or isbn' => '4006381333931')),
		array(2, 'RED', array('Color' => 'Red', 'Size' => ''), array('stock' => '0')),
	));
	pg_assert_same(array(null, null, 0, 0), array_column($data['variants'], 'stock'), 'stock');
	pg_assert_same(array('', '', '', ''), array_column($data['variants'], 'barcode'), 'one barcode is not two products\'');
	pg_assert_contains('Tee - Blue: 12', implode(' ', $data['notes']), 'the count is told');
	pg_assert_contains('without a limit', implode(' ', $data['notes']), 'and what it means');
	pg_assert_contains('4006381333931', implode(' ', $data['notes']), 'the barcode is told');

	$data = pg_test_woocommerce_set($lists, array(
		array(1, 'BLUE', array('Color' => 'Blue', 'Size' => ''), array('stock' => '12')),
		array(2, 'BLUE-S', array('Color' => 'Blue', 'Size' => 'S'), array('stock' => '5')),
	));
	pg_assert_same(array('BLUE-M' => 12, 'BLUE-S' => 5), array_column($data['variants'], 'stock', 'sku'), 'the rest is one variant\'s');
}

// The codes a row that names every value had while it left one empty.
function test_import_woocommerce_any_value_filled_in()
{
	$data = pg_test_woocommerce_set(array('Color' => 'Blue, Red', 'Size' => 'S, M'), array(array(1, 'RED', array('Color' => 'Red', 'Size' => 'M'))));
	pg_assert_same(array('RED-Red', 'RED-M', 'RED-Red-M'), $data['variants'][0]['opened_skus'], 'codes');
}
