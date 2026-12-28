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
			class Shop { public static $queries = 0; }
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
				return array(
					array("id" => "3", "name" => "MUG-3", "short_description" => "Mug <big>", "price" => "123450", "image_name" => "front.jpg"),
					array("id" => "4", "name" => "MUG-4", "short_description" => null, "price" => "0", "image_name" => "gone.jpg"),
					array("id" => "5", "name" => "MUG-5", "short_description" => "", "price" => "100", "image_name" => null),
					array("id" => "6", "name" => "MUG-6", "short_description" => "", "price" => "100", "image_name" => "tile.png"),
				);
			}
			' . pg_test_function_source('pg_product_pictures_missing') . pg_test_function_source('pg_product_picture_shown')
			. pg_test_function_source('pg_product_label_data') . pg_test_function_source('pg_product_label_price'));
	}

	\PgProductLabel\Shop::$queries = 0;

	return array(\PgProductLabel\pg_product_label_data($ids), \PgProductLabel\Shop::$queries);
}

function test_product_label_data_of_some_products()
{
	list($labels, $queries) = product_label_test_data(array('3', 4, 5, 6, 0, 'x'));

	pg_assert_same(array(3, 4, 5, 6), array_keys($labels), 'by product id');
	pg_assert_same(array('sku', 'short_description', 'price', 'attributes', 'productImageSrc'), array_keys($labels[3]));
	pg_assert_same('Red, 12 cm', $labels[3]['attributes'], 'the options in their order, a number with its unit');
	pg_assert_same('', $labels[4]['attributes'], 'none of another product');
	pg_assert_same('Mug <big>', $labels[3]['short_description'], 'the label escapes it');
	pg_assert_same('', $labels[4]['short_description'], 'an empty name is text');
	pg_assert_same(array('/front.jpg', '', '', '/tile.png'), array_column($labels, 'productImageSrc'), 'no address of a deleted picture');
	pg_assert_same(3, $queries, 'read once for all');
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
	$label = array('sku' => 'MUG-1', 'short_description' => 'Mug', 'price' => '$12.50', 'attributes' => 'Red', 'productImageSrc' => '');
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
