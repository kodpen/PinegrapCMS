<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shippable product in no shipping zone on the products list
 * (includes/fn/product_list.php): the view that lists them, its condition
 * against stored rows, the pill of a row and the sentence of a store
 * without any zone.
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

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

foreach (array('PATH' => '/', 'OUTPUT_PATH' => '/', 'OUTPUT_SOFTWARE_DIRECTORY' => 'pinegrap', 'BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'month_day', 'TIME_FORMAT' => 'twelve_hours') as $product_list_no_zone_name => $product_list_no_zone_value) {
	if (!defined($product_list_no_zone_name)) {
		define($product_list_no_zone_name, $product_list_no_zone_value);
	}
}

function product_list_no_zone_test_row($context)
{
	$view = pg_product_list_view('all_products', true, false, true, array(1 => '', 2 => '', 3 => '', 4 => ''), true);
	$product = array(
		'id' => '12', 'name' => 'MUG-1', 'enabled' => '1', 'image_name' => '', 'inventory' => '0', 'inventory_quantity' => '0',
		'short_description' => 'Mug', 'price' => '1250', 'taxable' => '1', 'form_name' => '', 'seo_score' => '0',
		'seo_flags' => '0', 'seo_checked_at' => '0', 'seo_analysis_current' => '0', 'seo_impact' => null, 'seo_views' => '0',
		'shippable' => '1', 'selection_type' => 'quantity', 'default_quantity' => '1', 'custom_field_1' => '',
		'custom_field_2' => '', 'custom_field_3' => '', 'custom_field_4' => '', 'recurring' => '0', 'barcode_count' => '0',
		'user' => 'sam', 'out_of_stock' => '0', 'out_of_stock_timestamp' => '0', 'timestamp' => (string) time());

	return pg_product_list_row($product, $view, $context + array('quick_edit' => array(), 'more_images' => array(), 'zones' => array()));
}

function test_product_no_zone_view_is_offered_while_the_store_ships()
{
	pg_assert_false(isset(pg_product_list_filters(false)['no_zone_products']), 'not with the Shipping switch off');

	$filters = pg_product_list_filters(true);
	pg_assert_same(pg_product_no_zone_where(), $filters['no_zone_products']['where'], 'the one condition');
	pg_assert_contains(lang('Modify Selected'), $filters['no_zone_products']['description'], 'the way to set the zones of many');

	$keys = array_keys($filters);
	pg_assert_same('no_zone_products', $keys[array_search('no_picture_products', $keys, true) + 1], 'beside the products without a picture');
}

function test_product_no_zone_view_columns()
{
	$labels = array(1 => 'Colour', 2 => '', 3 => '', 4 => '');
	$codes = pg_product_list_column_codes('no_zone_products', true, true, $labels);

	pg_assert_same(
		pg_product_list_column_codes('all_products', true, true, $labels),
		array_values(array_diff($codes, array('allowed_zones'))),
		'the columns of all products');
	pg_assert_same('allowed_zones', $codes[array_search('shippable', $codes, true) + 1], 'the zones are chosen in place, beside Shippable');
}

function test_product_no_zone_condition_on_stored_rows()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE products (id INTEGER, shippable TEXT)');
	$db->exec('CREATE TABLE zones (id INTEGER, name TEXT)');
	$db->exec('CREATE TABLE products_zones_xref (product_id INTEGER, zone_id INTEGER)');
	$db->exec('CREATE TABLE countries (id INTEGER)');
	$db->exec('CREATE TABLE zones_countries_xref (zone_id INTEGER, country_id INTEGER)');
	// 1 in a zone, 2 in none, 3 in a deleted one, 4 not shipped, 5 in a deleted
	// and a real one, 6 in a zone without a country, 7 in that and a real one,
	// 8 in a zone whose only country was deleted.
	$db->exec("INSERT INTO products VALUES (1, '1'), (2, '1'), (3, '1'), (4, '0'), (5, '1'), (6, '1'), (7, '1'), (8, '1')");
	$db->exec("INSERT INTO zones VALUES (7, 'Contiguous US'), (8, 'Alaska and Hawaii'), (10, 'Emptied'), (11, 'Old')");
	$db->exec('INSERT INTO countries VALUES (840)');
	$db->exec('INSERT INTO zones_countries_xref VALUES (7, 840), (8, 840), (99, 840), (11, 555)');
	$db->exec('INSERT INTO products_zones_xref VALUES (1, 7), (1, 8), (3, 99), (5, 99), (5, 8), (6, 10), (7, 10), (7, 8), (8, 11)');

	$ids = array_map('intval', $db->query('SELECT products.id FROM products WHERE ' . pg_product_no_zone_where() . ' ORDER BY products.id')->fetchAll(PDO::FETCH_COLUMN));

	// Asked about some products, the condition reads their zones alone and
	// finds the same ones among them.
	$among = array_map('intval', $db->query('SELECT products.id FROM products ORDER BY products.id')->fetchAll(PDO::FETCH_COLUMN));
	$found = array_map('intval', $db->query('SELECT products.id FROM products WHERE ' . pg_product_no_zone_where($among) . ' ORDER BY products.id')->fetchAll(PDO::FETCH_COLUMN));
	pg_assert_same($ids, $found, 'the same products');
	pg_assert_contains('product_id IN (' . implode(', ', $among) . '))', pg_product_no_zone_where($among));
	pg_assert_same(array(2, 3, 6, 8), $ids, 'a zone that is gone or matches no address is no zone');
}

function test_product_no_zone_pill_of_a_row()
{
	$row = product_list_no_zone_test_row(array('no_zone' => array(12 => true)));
	$cell = $row['cells']['id'];

	pg_assert_contains('pg-pill pg-tone-amber', $cell['html']);
	pg_assert_contains('>' . h(lang('No zone')) . '<', $cell['html']);
	pg_assert_contains('title="' . h(pg_product_no_zone_text()) . '"', $cell['html'], 'what it means');
	pg_assert_true(strpos($cell['html'], 'pg-pill') > strpos($cell['html'], '</a>'), 'under the name, not inside its link');

	pg_assert_same(array('type' => 'text', 'value' => 'MUG-1'), $cell['export'] ?? null, 'the exported code is the code alone');

	foreach (array(array('no_zone' => array()), array('no_zone' => array(13 => true)), array()) as $context) {
		pg_assert_false(strpos(product_list_no_zone_test_row($context)['cells']['id']['html'], 'pg-pill') !== false, 'no pill');
	}
}

function test_store_without_a_zone_is_told_once()
{
	pg_assert_same('', pg_product_list_store_no_zone_html(false, false, 40), 'Shipping off');
	pg_assert_same('', pg_product_list_store_no_zone_html(true, true, 40), 'a store with a zone has the pills');
	pg_assert_same('', pg_product_list_store_no_zone_html(true, false, 0), 'nothing is shipped');

	$html = pg_product_list_store_no_zone_html(true, false, 40);
	pg_assert_contains('href="add_zone.php"', $html);
	pg_assert_contains(h(lang('Create a zone')), $html);

	$emptied = pg_product_list_store_no_zone_html(true, false, 40, true);
	pg_assert_contains('href="view_zones.php"', $emptied, 'zones without a country are given one, a new zone goes to no product');
	pg_assert_false(strpos($emptied, 'add_zone.php') !== false);
}

// The cells an edit draws again: the mark's cell with the three values that
// decide it, and the edited cell itself when the product left the view.
function test_product_no_zone_mark_is_drawn_again()
{
	$row = array('cells' => array(
		'id' => array('html' => '<a>MUG-1</a><div>pill</div>', 'class' => 'x'),
		'allowed_zones' => array('html' => 'Ontario', 'class' => 'y'),
		'price' => array('html' => '$1', 'class' => 'z')));

	$answer = pg_product_list_edit_redrawn(array('ok' => true, 'value' => '7'), 'allowed_zones', $row);
	pg_assert_same('Ontario', $answer['html'], 'the product left the view: its cell is drawn all the same');
	pg_assert_same(array('html' => '<a>MUG-1</a><div>pill</div>', 'class' => 'x'), $answer['cells']['name'], 'under the name the row knows it by');

	$kept = pg_product_list_edit_redrawn(array('ok' => true, 'html' => 'kept', 'cells' => array('last_modified' => array('html' => 'now'))), 'shippable', $row);
	pg_assert_same('kept', $kept['html']);
	pg_assert_same(array('last_modified', 'name'), array_keys($kept['cells']));

	$price = array('ok' => true, 'html' => '$2');
	pg_assert_same($price, pg_product_list_edit_redrawn($price, 'price', $row), 'a price decides no zone');
	pg_assert_same($price, pg_product_list_edit_redrawn($price, 'shippable', null), 'a row that cannot be read');
	pg_assert_same(array('ok' => false), pg_product_list_edit_redrawn(array('ok' => false), 'shippable', $row), 'a refused edit');
}
