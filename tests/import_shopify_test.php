<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Shopify reader (includes/import/shopify.php) on
 * tests/fixtures/import/shopify_products.csv and shopify_customers.csv:
 * rows grouped by handle, a variable product with options, a simple one, a
 * refused price, the cursor across requests, and customers as contacts.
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
require_once(PG_FUNCTIONS_DIR . '/includes/import/shopify.php');

function pg_test_import_shopify_file($name)
{
	return dirname(__FILE__) . '/fixtures/import/shopify_' . $name . '.csv';
}

function pg_test_import_shopify_items($name, $cursor = null)
{
	$cursor = ($cursor !== null) ? $cursor : pg_import_shopify_open(pg_test_import_shopify_file($name));
	$items = array();

	while (($item = pg_import_shopify_next($cursor)) !== null) {
		$items[$item['source_key']] = $item;
	}

	return $items;
}

function test_import_shopify_detected()
{
	foreach (array('products', 'customers') as $name) {
		pg_assert_same('shopify', pg_import_detect_kind((string) file_get_contents(pg_test_import_shopify_file($name))), $name);
	}
}

// One item per handle, the picture-only and variant rows read with it.
function test_import_shopify_products_grouped_by_handle()
{
	pg_assert_same(array('shopify:product:linen-shirt', 'shopify:product:gift-mug', 'shopify:product:old-poster'), array_keys(pg_test_import_shopify_items('products')));
}

function test_import_shopify_variable_product()
{
	$data = pg_test_import_shopify_items('products')['shopify:product:linen-shirt']['data'];

	pg_assert_same('variable', $data['type'], 'type');
	pg_assert_same(array('Size', 'Colour'), $data['axes'], 'axes');
	pg_assert_same(3, count($data['variants']), 'variants');
	pg_assert_same(array('Size' => 'M', 'Colour' => 'Blue'), $data['variants'][2]['options'], 'options of the third');
	pg_assert_same(4990, $data['variants'][0]['price'], 'price');
	pg_assert_same(5990, $data['variants'][0]['compare_at'], 'compare at');
	pg_assert_same(null, $data['variants'][2]['compare_at'], 'no compare at');
	pg_assert_same(0, $data['variants'][2]['stock'], 'oversold is 0');
	pg_assert_same(array('https://cdn.example.com/files/shirt-blue.jpg'), $data['variants'][2]['images'], 'variant picture');
	pg_assert_same(array('https://cdn.example.com/files/shirt-front.jpg', 'https://cdn.example.com/files/shirt-back.jpg'), $data['images'], 'pictures in order');
	pg_assert_same(array(array('Shirts')), $data['categories'], 'type as category');
	pg_assert_same('summer, linen', $data['keywords'], 'tags');
	pg_assert_same('0.5512', $data['weight'], 'grams in pounds, the unit products.weight holds');
	pg_assert_true($data['enabled'], 'published');
}

function test_import_shopify_simple_and_refused()
{
	$items = pg_test_import_shopify_items('products');
	$mug = $items['shopify:product:gift-mug']['data'];
	$poster = $items['shopify:product:old-poster']['data'];

	pg_assert_same('simple', $mug['type'], 'Default Title is simple');
	pg_assert_same('MUG-1', $mug['sku'], 'sku');
	pg_assert_same(129900, $mug['price'], 'typed price');
	pg_assert_same(null, $mug['stock'], 'untracked');
	pg_assert_same('', $mug['error'], 'no error');

	pg_assert_false($poster['enabled'], 'draft');
	pg_assert_contains('abc', $poster['error'], 'refused price');
	pg_assert_same('old-poster-1', $poster['sku'], 'sku from the handle');
}

// A cursor saved after the first product and read back gives the rest.
function test_import_shopify_cursor_resumes()
{
	$cursor = pg_import_shopify_open(pg_test_import_shopify_file('products'));
	pg_import_shopify_next($cursor);
	$saved = json_decode(json_encode($cursor), true);

	pg_assert_same(array('shopify:product:gift-mug', 'shopify:product:old-poster'), array_keys(pg_test_import_shopify_items('products', $saved)));
}

function test_import_shopify_customers()
{
	$items = pg_test_import_shopify_items('customers');

	pg_assert_same(array('shopify:customer:7001', 'shopify:customer:7002', 'shopify:customer:7003'), array_keys($items), 'keys');

	$ayse = $items['shopify:customer:7001'];
	pg_assert_same('contact', $ayse['kind'], 'kind');
	pg_assert_same('Ayşe Demir', $ayse['title'], 'title');
	pg_assert_same('İstanbul', $ayse['data']['business_city'], 'city');
	pg_assert_same('TR', $ayse['data']['business_country'], 'country');
	pg_assert_true($ayse['data']['opt_in'], 'accepts marketing');
	pg_assert_same(array('vip', 'wholesale'), $ayse['data']['tags'], 'tags');

	pg_assert_same('john@example.com', $items['shopify:customer:7002']['data']['email_address'], 'address in lower case');
	pg_assert_false($items['shopify:customer:7002']['data']['opt_in'], 'no consent');
	pg_assert_same(array('title' => 'Ayşe Demir', 'detail' => 'ayse@example.com'), pg_import_shopify_plan($ayse), 'plan');
}

function test_import_shopify_weight()
{
	// products.weight is in pounds whatever unit the shop showed: before,
	// 1500 g in a kg shop was stored as 1.5 (lb), 250 g in a g shop as 250.
	pg_assert_same('3.3069', pg_import_shopify_weight(array('variant grams' => '1500', 'variant weight unit' => 'kg')), 'kg shop');
	pg_assert_same('0.5512', pg_import_shopify_weight(array('variant grams' => '250', 'variant weight unit' => 'g')), 'g shop');
	pg_assert_same('1', pg_import_shopify_weight(array('variant grams' => '453.59237', 'variant weight unit' => 'lb')), 'lb shop');
	pg_assert_same('0.0022', pg_import_shopify_weight(array('variant grams' => '1')), 'one gram');
	pg_assert_same('', pg_import_shopify_weight(array('variant grams' => '0')), 'none');
}

// The contact writer keeps known columns, cuts to the column, drops a bad address.
function test_import_shopify_contact_values()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/import/write_contact.php');

	$values = pg_import_contact_values(array('first_name' => ' Ayşe ', 'email_address' => 'not-an-address', 'business_zip_code' => '1234567890', 'user' => 9), array('business_zip_code' => 5));

	pg_assert_same('Ayşe', $values['first_name'], 'trimmed');
	pg_assert_same('', $values['email_address'], 'bad address dropped');
	pg_assert_same('12345', $values['business_zip_code'], 'cut to the column');
	pg_assert_false(isset($values['user']), 'unknown column left out');
}

// A shop with more than one location exports no Variant Inventory Qty
// column: the count is unknown, never read as 0 (sold out).
function test_import_shopify_stock_without_quantity_column()
{
	pg_assert_same(null, pg_import_shopify_stock(array('variant inventory tracker' => 'shopify')), 'no quantity column');
	pg_assert_same(0, pg_import_shopify_stock(array('variant inventory tracker' => 'shopify', 'variant inventory qty' => '')), 'empty cell is 0');
	pg_assert_same(7, pg_import_shopify_stock(array('variant inventory tracker' => 'shopify', 'variant inventory qty' => '7')), 'count');
}

// One product of the given cells, beside a full row's others.
function pg_test_import_shopify_one($cells, $more = array())
{
	$rows = array();

	foreach (array_merge(array($cells), $more) as $row) {
		$rows[] = $row + array('handle' => 'x', 'title' => 'X', 'option1 name' => 'Title', 'option1 value' => 'Default Title', 'variant sku' => 'X-1', 'variant price' => '10.00');
	}

	return pg_import_shopify_product($rows)['data'];
}

// Untaxed goods, a gift card and a download keep what the shop said of them;
// an empty cell is Shopify's default, a missing column is this shop's.
function test_import_shopify_tax_gift_card_shipping()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/import/write_product.php');

	$food = pg_import_product_row(pg_test_import_shopify_one(array('variant taxable' => 'false', 'variant requires shipping' => 'true')), 1);
	pg_assert_same(array('0', '1'), array($food['taxable'], $food['shippable']), 'untaxed goods');

	$ebook = pg_import_product_row(pg_test_import_shopify_one(array('variant taxable' => 'TRUE', 'variant requires shipping' => 'FALSE')), 1);
	pg_assert_same(array('1', '0'), array($ebook['taxable'], $ebook['shippable']), 'a download');

	$empty = pg_import_product_row(pg_test_import_shopify_one(array('variant taxable' => '', 'variant requires shipping' => '', 'gift card' => '')), 1);
	pg_assert_same(array('1', '1'), array($empty['taxable'], $empty['shippable']), 'empty cells');
	pg_assert_false(isset($empty['gift_card']), 'no gift card');

	$card = pg_import_product_row(pg_test_import_shopify_one(array('variant taxable' => '', 'variant requires shipping' => '', 'gift card' => 'true')), 1);
	pg_assert_same(array('1', '0', '0'), array($card['gift_card'], $card['taxable'], $card['shippable']), 'a gift card');
	pg_assert_same('1', pg_import_product_row(pg_test_import_shopify_one(array('variant taxable' => 'true', 'gift card' => 'true')), 1)['taxable'], 'a card the shop taxes stays taxed');
	pg_assert_true(pg_test_import_shopify_one(array('variant fulfillment service' => 'gift_card'))['gift_card'], 'told by its fulfilment service');

	$none = pg_import_product_row(pg_test_import_shopify_one(array()), 1);
	pg_assert_same(array('1', '1'), array($none['taxable'], $none['shippable']), 'no such columns');
}

// Each variant row says its own, and the set's products keep it.
function test_import_shopify_variants_keep_their_own_tax()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/import/write_product.php');

	$data = pg_test_import_shopify_one(
		array('option1 name' => 'Size', 'option1 value' => 'S', 'variant taxable' => 'true', 'variant inventory policy' => 'deny'),
		array(array('option1 value' => 'M', 'variant sku' => 'X-2', 'variant taxable' => 'false', 'variant inventory policy' => 'continue')));
	$pairs = array(array(array('attribute_id' => 1, 'option_id' => 1)), array(array('attribute_id' => 1, 'option_id' => 2)));
	$set = pg_import_product_variant_set($data, $data['variants'], $pairs, 0, array(), 1);

	pg_assert_same(array('1', '0'), array_column($set['variants'], 'taxable'), 'tax');
	pg_assert_same(array('0', '1'), array_column($set['variants'], 'backorder'), 'sold past its stock');
	pg_assert_contains("'taxable', 'tax_class', 'shippable', 'backorder'", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'), 'a variant\'s own stands before the set\'s');
}

// Shopify renamed its columns; a file with the new names was refused.
function test_import_shopify_renamed_columns()
{
	$new = "URL handle,Title,Description,Vendor,Published on online store,Status,SKU,Barcodes,Option1 name,Option1 value,Price,Compare-at price,Charge tax,Inventory tracker,Inventory quantity,Weight value (grams),Requires shipping,Product image URL,Image position,Gift card,SEO title,SEO description\n"
		. "bread,Bread,<p>Rye.</p>,North Mill,TRUE,Active,BR-1,ean:4006381333931; upc:036000291452,Title,Default Title,4.00,5.00,FALSE,shopify,7,500,TRUE,https://cdn.example.com/b.jpg,1,FALSE,Rye bread,Baked daily\n";
	pg_assert_same('shopify', pg_import_detect_kind($new), 'told');

	$file = tempnam(sys_get_temp_dir(), 'pgshop');
	file_put_contents($file, $new);
	$items = pg_test_import_shopify_items('', pg_import_shopify_open($file));
	unlink($file);

	$data = $items['shopify:product:bread']['data'];
	pg_assert_same(array('BR-1', 400, 500, 7, '1.1023'), array($data['sku'], $data['price'], $data['compare_at'], $data['stock'], $data['weight']));
	pg_assert_same(false, $data['taxable']);
	pg_assert_same(array('<p>Rye.</p>', array('https://cdn.example.com/b.jpg')), array($data['description'], $data['images']));
	pg_assert_true($data['enabled']);
	pg_assert_same(array('North Mill', '4006381333931', 'Rye bread', 'Baked daily'), array($data['brand'], $data['barcode'], $data['title'], $data['meta_description']));
}

// Brand, barcode and the search texts reach the product's row; what has no
// place here is named.
function test_import_shopify_brand_barcode_search_texts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/import/write_product.php');

	$data = pg_test_import_shopify_one(array('vendor' => 'North Mill', 'seo title' => 'Buy X', 'seo description' => 'X by hand', 'variant barcode' => "'4006381333931", 'variant inventory tracker' => 'shopify', 'published' => ''));
	$row = pg_import_product_row($data, 1);

	pg_assert_same(array('North Mill', 'Buy X', 'X by hand'), array($row['brand'], $row['title'], $row['meta_description']));
	pg_assert_same('4006381333931', $data['barcode']);
	pg_assert_same('A;1', pg_import_shopify_barcode('gtin:A\\;1; B'), 'an escaped separator');
	pg_assert_true($data['enabled'], 'an empty Published cell is a yes');
	pg_assert_same(1, count($data['notes']), 'a tracked stock without a count is named');
	pg_assert_same(array(), pg_test_import_shopify_one(array())['notes'], 'nothing to name');
}
