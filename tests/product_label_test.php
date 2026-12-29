<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a product's barcode label prints beside the code
 * (includes/fn/product_label.php): one answer for Edit Product's Barcode
 * card and the products list's Print Barcode, no deleted picture, and the
 * price in the shop's own form of money. The label's page
 * (PgBarcode.LabelEditor, assets/js/backend.src.js) runs in Node and prints
 * nothing where there is no picture; skipped where Node cannot run.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Behind their gates these files only declare functions.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/barcode_label_print_escape_test.php');
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'day_month', 'TIME_FORMAT' => 'twenty_four_hours') as $product_label_test_name => $product_label_test_value) {
	if (!defined($product_label_test_name)) {
		define($product_label_test_name, $product_label_test_value);
	}
}

// The label functions in a namespace whose database answers from arrays and
// counts what it is asked; front.jpg is in the File Manager, gone.jpg not.
function product_label_test_data($ids)
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_label.php');

	if (!class_exists('PgProductLabel\\Shop', false)) {
		eval('namespace PgProductLabel;
			class Shop { public static $queries = 0; public static $offer_reads = 0; public static $offers = array(); public static $ready = true; public static $rows = null; public static $step = 1; }
			function pg_product_content_ready() { return Shop::$ready; }
			function get_discounted_product_prices($for_member = true) {
				\pg_assert_same(false, $for_member, "the prices everybody gets, never the signed-in person\'s");
				Shop::$offer_reads++;
				return Shop::$offers;
			}
			function pg_shop_money_step() { return Shop::$step; }
			function pg_site_lang(callable $build) { return $build(); }
			function pg_file_page_address($name) { return ($name === "") ? "" : "/" . $name; }
			function pg_product_attribute_value_text($attribute_id, $label) { return $label . (($attribute_id == 2) ? " cm" : ""); }
			function pg_product_attribute_several_sql($column) { return " AND " . $column . " NOT IN (9)"; }
			function pg_product_pictures_read($names) { Shop::$queries++; return array("own" => array("front.jpg" => true), "tiles" => array("tile.png" => true)); }
			function db_items($sql) {
				Shop::$queries++;
				if (strpos($sql, "FROM products_attributes_xref") !== false) {
					\pg_assert_contains("sort_order", $sql);
					\pg_assert_contains("products_attributes_xref.attribute_id NOT IN (9)", $sql, "no attribute a product can have several of");
					\pg_assert_contains("product_attribute_options.no_value = 0", $sql, "no option that says there is none");
					return array(array("product_id" => "3", "attribute_id" => "1", "label" => "Red"), array("product_id" => "3", "attribute_id" => "2", "label" => "12"));
				}
				\pg_assert_same(Shop::$ready, strpos($sql, "content_amount") !== false, "the columns are named only where the upgrade added them");
				if (Shop::$rows !== null) {
					return Shop::$rows;
				}
				return array(
					array("id" => "3", "name" => "MUG-3", "short_description" => "Mug <big>", "price" => "123450", "image_name" => "front.jpg"),
					array("id" => "4", "name" => "MUG-4", "short_description" => null, "price" => "0", "image_name" => "gone.jpg"),
					array("id" => "5", "name" => "MUG-5", "short_description" => "", "price" => "100", "image_name" => null),
					array("id" => "6", "name" => "MUG-6", "short_description" => "", "price" => "100", "image_name" => "tile.png"),
				);
			}
			' . pg_test_function_source('pg_product_pictures_missing') . pg_test_function_source('pg_product_picture_shown')
			. pg_test_function_source('pg_product_label_data') . pg_test_function_source('pg_product_label_price')
			. pg_test_function_source('pg_product_label_notes'));
	}

	\PgProductLabel\Shop::$queries = 0;
	\PgProductLabel\Shop::$offer_reads = 0;

	return array(\PgProductLabel\pg_product_label_data($ids), \PgProductLabel\Shop::$queries);
}

function test_product_label_data_of_some_products()
{
	list($labels, $queries) = product_label_test_data(array('3', 4, 5, 6, 0, 'x'));

	pg_assert_same(array(3, 4, 5, 6), array_keys($labels), 'by product id');
	pg_assert_same(array('sku', 'short_description', 'price', 'attributes', 'unit_price', 'content', 'productImageSrc'), array_keys($labels[3]));
	pg_assert_same('Red, 12 cm', $labels[3]['attributes'], 'the options in their order, a number with its unit');
	pg_assert_same('', $labels[4]['attributes'], 'none of another product');
	pg_assert_same('Mug <big>', $labels[3]['short_description'], 'the label escapes it');
	pg_assert_same('', $labels[4]['short_description'], 'an empty name is text');
	pg_assert_same(array('/front.jpg', '', '', '/tile.png'), array_column($labels, 'productImageSrc'), 'no address of a deleted picture');
	pg_assert_same(3, $queries, 'read once for all');
	pg_assert_same(array(''), array_values(array_unique(array_merge(array_column($labels, 'unit_price'), array_column($labels, 'content')))), 'no product has a content');
	pg_assert_same(0, \PgProductLabel\Shop::$offer_reads, 'so no offer is read');
	pg_assert_same(array(array(), 0), product_label_test_data(array()), 'nothing is asked for no product');
}

function test_product_label_price_is_the_shops_own_money()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_label.php');

	$figure = function ($minor, $code) {
		return pg_money_figure($minor / 100, $code);
	};

	pg_assert_contains($figure(123450, 'EUR'), pg_product_label_price('123450', '&#8364;', 'EUR'), 'the site\'s separators');
	pg_assert_contains("\u{20ac}", pg_product_label_price('123450', '&#8364;', 'EUR'), 'the sign, not its entity');
	pg_assert_contains(pg_format_number(1200, 0), pg_product_label_price('120000', "\u{a5}", 'JPY'), 'yen has no decimals');
	pg_assert_false(strpos(pg_product_label_price('120000', "\u{a5}", 'JPY'), pg_format_number(1200, 2)) !== false, 'none is added');
	pg_assert_contains($figure(1250, 'KWD'), pg_product_label_price(1250, 'KD ', 'KWD'), 'the dinar as the panel writes it');
}

function test_product_label_is_the_same_on_both_screens()
{
	$_SESSION['software']['list_state']['view_products'] = array();
	$label = array('sku' => 'MUG-1', 'short_description' => 'Mug', 'price' => '$12.50', 'attributes' => 'Red', 'unit_price' => '$50.00 / kg', 'content' => 'Content: 250 g', 'productImageSrc' => '');
	$view = pg_product_list_view('all_products', true, false, true, array(1 => '', 2 => '', 3 => '', 4 => ''), true);
	$product = array(
		'id' => '12', 'name' => 'MUG-1', 'enabled' => '1', 'image_name' => 'gone.jpg', 'inventory' => '0', 'inventory_quantity' => '0',
		'short_description' => 'Mug', 'price' => '1250', 'taxable' => '1', 'form_name' => '', 'seo_score' => '0',
		'seo_flags' => '0', 'seo_checked_at' => '0', 'seo_analysis_current' => '0', 'seo_impact' => null, 'seo_views' => '0',
		'shippable' => '1', 'selection_type' => 'quantity', 'default_quantity' => '1', 'recurring' => '0', 'barcode_count' => '1',
		'user' => 'ali', 'out_of_stock' => '0', 'out_of_stock_timestamp' => '0', 'timestamp' => (string) time(),
	);

	if (!defined('BARCODE_ENABLED')) {
		define('BARCODE_ENABLED', true);
	}

	if (BARCODE_ENABLED) {
		$row = pg_product_list_row($product, $view, array('quick_edit' => pg_pb_quick_edit_columns(), 'labels' => array(12 => $label)));
		$html = $row['cells']['actions']['html'];

		pg_assert_same(1, preg_match('/data-pg-barcode-product="([^"]*)"/', $html, $match), 'Print Barcode carries the label');
		pg_assert_same($label, json_decode(html_entity_decode($match[1], ENT_QUOTES), true), 'as the label function gives it');
	}

	foreach (array('pg_product_list_rows', 'pg_pb_render_product_screen') as $function) {
		pg_assert_contains('pg_product_label_data(', pg_test_function_source($function), $function . '() asks the label function');
	}
}

function test_product_label_prints_nothing_without_a_picture()
{
	$template = array('label' => array('width' => 50, 'height' => 30), 'elements' => array(
		// A template designed on another product kept that product's picture.
		array('id' => 'a', 'type' => 'image', 'field' => 'product_image', 'src' => '/other.jpg', 'x' => 1, 'y' => 1, 'width' => 15, 'height' => 12),
		array('id' => 'b', 'type' => 'image', 'src' => '', 'x' => 1, 'y' => 1, 'width' => 15, 'height' => 12),
	));
	$none = barcode_label_print_escape_run($template, array('barcode' => '1', 'productImageSrc' => ''));

	if ($none === null) {
		return;
	}

	pg_assert_same(0, substr_count($none, '<img'), 'no picture, no element');

	$template['elements'][1]['src'] = '/logo.png';
	$html = barcode_label_print_escape_run($template, array('barcode' => '1', 'productImageSrc' => '/front.jpg'));

	pg_assert_same(1, substr_count($html, 'src="/front.jpg"'), 'the product\'s own picture');
	pg_assert_same(1, substr_count($html, 'src="/logo.png"'), 'a picture of the template stays');
	pg_assert_same(0, substr_count($html, '/other.jpg'), 'never another product\'s');
	pg_assert_same(2, substr_count($html, ' alt=""'), 'a picture that does not load shows no broken mark');
}

function test_product_label_editor_keeps_no_products_picture()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_same(0, preg_match('/productImageSrc \|\| el\.src/', $source), 'the canvas and the print take the product\'s picture alone');
	pg_assert_same(0, preg_match('/\n\s+src: this\.options\.productImageSrc/', $source), 'the template stores none');
	pg_assert_same(1, preg_match('/\nfunction pgPrintProductBarcode\(.*?\n\}\n/s', $source, $match));
	pg_assert_contains("attributes: p.attributes || ''", $match[0], 'the list prints the attributes too');
}

// Products with these contents, priced by the label function; keyed by id.
function product_label_test_contents($rows, $offers = array(), $step = 1, $ready = true)
{
	product_label_test_data(array());
	$shop = 'PgProductLabel\\Shop';
	$shop::$rows = array();

	foreach ($rows as $id => $row) {
		$shop::$rows[] = $row + array('id' => (string) $id, 'name' => 'P' . $id, 'short_description' => '', 'price' => '5400', 'image_name' => '',
			'gift_card' => '0', 'selection_type' => 'quantity', 'content_amount' => null, 'content_unit' => '');
	}

	$shop::$offers = $offers;
	$shop::$step = $step;
	$shop::$ready = $ready;

	try {
		list($labels, $queries) = product_label_test_data(array_keys($rows));
	} finally {
		$shop::$rows = null;
		$shop::$offers = array();
		$shop::$step = 1;
		$shop::$ready = true;
	}

	return array($labels, $queries, $shop::$offer_reads);
}

function test_product_label_unit_price_and_content()
{
	list($labels, $queries, $offers) = product_label_test_contents(array(
		11 => array('content_amount' => '2.5000', 'content_unit' => 'l'),
		12 => array('content_amount' => '250.0000', 'content_unit' => 'g', 'price' => '8990'),
		13 => array('content_amount' => '1.0000', 'content_unit' => 'kg'),
		14 => array('content_amount' => '250.0000', 'content_unit' => 'g', 'price' => '0'),
		15 => array('content_amount' => '250.0000', 'content_unit' => 'g', 'gift_card' => '1'),
		16 => array('content_amount' => '250.0000', 'content_unit' => 'g', 'selection_type' => 'donation'),
		17 => array(),
	), array(12 => 5000, 17 => 100));
	$money = function ($minor) {
		return pg_money_text($minor / 100, BASE_CURRENCY_SYMBOL, '', defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
	};

	pg_assert_same($money(2160) . ' / l', $labels[11]['unit_price']);
	pg_assert_same($money(20000) . ' / kg', $labels[12]['unit_price'], 'at the offer price, as the product page');
	pg_assert_same($money(8990), $labels[12]['price'], 'the Price field stays the stored price');
	pg_assert_same(pg_product_content_text(array('content_amount' => '250', 'content_unit' => 'g')), $labels[12]['content']);

	foreach (array(13 => 'the price is already for a kilo', 14 => 'no price', 15 => 'a gift card', 16 => 'a donation', 17 => 'no content') as $id => $why) {
		pg_assert_same('', $labels[$id]['unit_price'], $why);
	}

	pg_assert_same(array(true, true, false, false, false), array($labels[13]['content'] !== '', $labels[14]['content'] !== '', $labels[15]['content'] !== '', $labels[16]['content'] !== '', $labels[17]['content'] !== ''));
	pg_assert_same(array(3, 1), array($queries, $offers), 'as many questions as before and the offers once, for any number of products');
}

function test_product_label_unit_price_is_the_pages_figure()
{
	// The same steps as pg_product_price_shown() and pg_unit_price_of().
	list($labels) = product_label_test_contents(array(21 => array('content_amount' => '300', 'content_unit' => 'g', 'price' => '99999')), array(), 100);

	pg_assert_same(pg_unit_price_text(pg_product_label_price(pg_unit_price(100000, array('content_amount' => '300', 'content_unit' => 'g'), 100), '$', defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : ''), 'g'), $labels[21]['unit_price'], 'a currency without decimals: the price and the figure are whole');
}

function test_product_label_before_the_upgrade_adds_the_content()
{
	list($labels, , $offers) = product_label_test_contents(array(31 => array()), array(), 1, false);

	pg_assert_same(array('', '', 0), array($labels[31]['unit_price'], $labels[31]['content'], $offers));
}

// The shipped label with this data; null when Node cannot run.
function product_label_test_shipped($data)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_same(1, preg_match('/const DEFAULT_TEMPLATE = (\{.*?\n    \});\n/s', $source, $match));
	$json = preg_replace(array('/^\s*\/\/.*$/m', "/'/", '/([{,]\s*)([a-zA-Z]+):/'), array('', '"', '$1"$2":'), $match[1]);
	$template = json_decode($json, true);

	pg_assert_true(is_array($template), 'the shipped template is read');

	return array($template, barcode_label_print_escape_run($template, $data));
}

function test_product_label_shipped_line_prints_only_with_a_unit_price()
{
	list($template, $with) = product_label_test_shipped(array('barcode' => '1', 'short_description' => 'Olive oil', 'sku' => 'OIL', 'unit_price' => '$21.60 / l', 'content' => 'Content: 2.5 l'));

	pg_assert_same(array('short_description', 'sku', 'unit_price'), array_values(array_filter(array_map(function ($el) {
		return $el['field'] ?? '';
	}, $template['elements']))));

	foreach ($template['elements'] as $el) {
		pg_assert_true(($el['x'] + $el['width'] <= $template['label']['width']) && ($el['y'] + $el['height'] <= $template['label']['height']), $el['id'] . ' is inside the label');
	}

	if ($with === null) {
		return;
	}

	pg_assert_same(1, substr_count($with, '$21.60 / l'));
	pg_assert_same(3, substr_count($with, '<span'));

	list(, $without) = product_label_test_shipped(array('barcode' => '1', 'short_description' => 'Mug', 'sku' => 'MUG', 'unit_price' => '', 'content' => ''));

	pg_assert_same(2, substr_count($without, '<span'), 'no element is left for a product without one');
	pg_assert_same(3, substr_count($without, 'position:absolute'), 'the barcode, the name and the SKU');
}

function test_product_label_content_field_prints_or_leaves_nothing()
{
	$template = array('label' => array('width' => 50, 'height' => 30), 'elements' => array(
		array('id' => 'a', 'type' => 'text', 'field' => 'content', 'x' => 1, 'y' => 1, 'width' => 15, 'height' => 5, 'fontSize' => 11, 'align' => 'right'),
	));
	$html = barcode_label_print_escape_run($template, array('barcode' => '1', 'content' => 'Content: <250> g'));

	if ($html === null) {
		return;
	}

	pg_assert_contains('Content: &lt;250&gt; g', $html);
	pg_assert_contains('font-size:11px', $html);
	pg_assert_contains('justify-content:flex-end', $html);
	pg_assert_same(0, substr_count(barcode_label_print_escape_run($template, array('barcode' => '1')), '<span'));
}

function test_product_label_both_screens_hand_over_the_new_fields()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');

	pg_assert_same(1, preg_match('/\nfunction pgPrintProductBarcode\(.*?\n\}\n/s', $source, $match));
	pg_assert_contains("unit_price: p.unit_price || ''", $match[0]);
	pg_assert_contains("content: p.content || ''", $match[0]);
	pg_assert_same(3, substr_count($source, "unit_price: opts.unitPrice || ''"), 'the designer, the card\'s canvas and its print');
	pg_assert_same(3, substr_count($source, "content: opts.content || ''"));

	$screen = pg_test_function_source('pg_pb_render_product_screen');

	pg_assert_contains("\$bc_label['unit_price'] ?? ''", $screen);
	pg_assert_contains("\$bc_label['content'] ?? ''", $screen);
}
