<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the pasted list of Create Order
 * (includes/fn/counter_sale_list.php): barcodes beside the codes, the order
 * the products go in, what the window prints and that the till's own rules
 * decide.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale_list.php');

function _counter_list_read($text, array $products)
{
	return pg_pasted_list_read(pg_pasted_list_clean($text), function () use ($products) {
		return $products;
	}, array('decimal' => ',', 'thousands' => '.'));
}

function _counter_list_product($id, $code, array $barcodes = array())
{
	return array('id' => (string) $id, 'name' => $code, 'mpn' => '', 'gtin' => '', 'short_description' => 'Part <' . $id . '>', 'form' => '0', 'barcodes' => $barcodes);
}

function test_counter_list_reads_barcodes()
{
	$products = array(1 => _counter_list_product(1, 'AB-1', array('8690000000012', '036000291452')), 2 => _counter_list_product(2, 'AB-2'));
	pg_assert_same(array(1 => 5, 2 => 1), _counter_list_read("8690000000012 3\nAB-2\nab1;1\n0036000291452\t1", $products)['items'], 'a UPC with its zeros too');
}

// One code, two products: named with both, never guessed.
function test_counter_list_code_of_one_and_barcode_of_another()
{
	$products = array(1 => _counter_list_product(1, '10025'), 2 => _counter_list_product(2, 'AB-2', array('10025')));
	$read = _counter_list_read('10025;2', $products);
	pg_assert_same('several', $read['lines'][0]['state']);
	pg_assert_same(array(), $read['items']);
	$text = pg_pasted_list_line_text($read['lines'][0], $read['products']);
	pg_assert_contains('10025 - Part <1>', $text);
	pg_assert_contains('AB-2 - Part <2>', $text);

	$own = array(1 => _counter_list_product(1, '10025', array('10025')));
	pg_assert_same(array(1 => 2), _counter_list_read('10025;2', $own)['items'], 'its own code as its barcode is one product');
}

function test_counter_list_query_asks_barcodes_for_staff_only()
{
	pg_assert_contains('products.id IN (SELECT product_barcodes.product_id FROM product_barcodes WHERE product_barcodes.barcode IN (', pg_pasted_list_codes_sql(array('8690000000012'), 'utf8mb4', true));
	pg_assert_same(false, strpos(pg_pasted_list_codes_sql(array('8690000000012'), 'utf8mb4'), 'barcode'), 'never on the site');
}

// The till adds one unit of a required product the cart does not hold.
function test_counter_list_required_product_goes_first()
{
	pg_assert_same(array(2, 1, 3), pg_counter_list_order(array(1, 2, 3), array(1 => array('id' => 2, 'name' => 'Deposit'))));
	pg_assert_same(array(3, 2, 1), pg_counter_list_order(array(1, 2, 3), array(1 => array('id' => 2, 'name' => ''), 2 => array('id' => 3, 'name' => ''))), 'a chain');
	pg_assert_same(array(1, 2), pg_counter_list_order(array(1, 2), array(1 => array('id' => 9, 'name' => ''))), 'one the list does not hold');
	$circle = pg_counter_list_order(array(1, 2), array(1 => array('id' => 2, 'name' => ''), 2 => array('id' => 1, 'name' => '')));
	sort($circle);
	pg_assert_same(array(1, 2), $circle, 'a circle ends, each once');
}

function test_counter_list_html()
{
	$product = array('form' => '1') + _counter_list_product(4, 'AB-<4>');
	$state = array('problem' => '', 'products' => array(4 => $product), 'items' => array(4 => 3), 'heading' => '<u>', 'key' => 'k',
		'left' => array(array('text' => '<i>', 'product' => 0, 'reason' => 'a & b')));
	$html = pg_counter_list_html($state);
	pg_assert_contains('Part &lt;4&gt;', $html);
	pg_assert_contains('a &amp; b', $html);
	pg_assert_contains(h(lang('Has a product form, which is not filled in here.')), $html);

	foreach (array('<i>', '<u>', 'AB-<4>') as $raw) {
		pg_assert_same(false, strpos($html, $raw), 'escaped: ' . $raw);
	}

	pg_assert_contains('theme-danger', pg_counter_list_html(array('problem' => 'x<') + $state));
}

// The till's rules, asked and not copied; reading writes nothing.
function test_counter_list_the_till_decides()
{
	$read = pg_test_function_source('pg_counter_list_read');
	pg_assert_contains('local_sale_product_refusal($product)', $read);
	pg_assert_contains('local_sale_add_quantity_error($product, $in_cart[$id] ?? 0, $quantity)', $read);
	pg_assert_contains("local_sale_add_item('', \$id, (string) \$state['items'][\$id])", pg_test_function_source('pg_counter_list_add'));
	pg_assert_contains('local_sale_add_quantity_error($product, $in_cart, $quantity)', pg_test_function_source('local_sale_add_item'));

	foreach (array($read, pg_test_function_source('pg_counter_list_check'), pg_test_function_source('pg_counter_list_products')) as $source) {
		pg_assert_same(0, preg_match('/local_sale_add_item|INSERT|UPDATE/', $source));
	}

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_order.php');
	pg_assert_true(strpos($screen, "case 'read_list':") > strpos($screen, 'hash_equals($session_token, $post_token)'), 'after the rights and the token');
}
