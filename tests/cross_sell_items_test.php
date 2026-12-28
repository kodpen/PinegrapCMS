<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cross-sell items: the cards of products bought together on
 * a catalog detail page (_civ_get_cross_sell_items(),
 * _civ_normalize_xsell_item() in includes/fn/widgets_catalog.php) and the
 * public get_cross_sell_items action (get_cross_sell_items.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A percentage offer leaves half a minor unit (29995 * 0.9 = 26995.5): the
// card rounds it as the product page and the listing do, never cuts it.
function test_cross_sell_offer_price_is_rounded_not_cut()
{
	$item = _civ_normalize_xsell_item(array('id' => 7, 'price_cents' => 29995, 'address_name' => 'mug'), '/shop/', array(7 => 26995.5));
	pg_assert_same(26996, $item['price_cents'], 'half a kurus rounds up');
	pg_assert_same('269.96', $item['price'], 'the decimal price');
	pg_assert_same('1', $item['has_discount'], 'still a discount');
	pg_assert_same(29995, $item['original_price_cents'], 'the sticker price');
}

// A product bought together that sits in a select (variant) group comes as
// its group (get_catalog_item(): price_range in major units, no price):
// the card shows the group's lowest price, never 0, and an offer on a
// product whose id matches the group's id is not the group's discount.
function test_cross_sell_group_item_shows_its_lowest_price()
{
	$range = array('smallest_price' => 49.5, 'largest_price' => 80, 'number_of_products' => 3, 'discounted_products_exist' => false, 'original_price' => 0);
	$item = _civ_normalize_xsell_item(array('id' => 12, 'type' => 'product group', 'address_name' => 'chair', 'price_range' => $range), '/shop/', array(12 => 100));
	pg_assert_same(4950, $item['price_cents'], 'the lowest price of the group');
	pg_assert_same('0', $item['has_discount'], 'no discount from a product with the same id');

	// One product, discounted: the sticker and the offer price, as the
	// classic catalog shows it.
	$one = array('smallest_price' => 45, 'largest_price' => 45, 'number_of_products' => 1, 'discounted_products_exist' => true, 'original_price' => 50);
	$item = _civ_normalize_xsell_item(array('id' => 12, 'type' => 'product group', 'address_name' => 'chair', 'price_range' => $one), '/shop/', array());
	pg_assert_same(4500, $item['price_cents'], 'the offer price');
	pg_assert_same(5000, $item['original_price_cents'], 'the sticker price');
	pg_assert_same('1', $item['has_discount'], 'a discount');
}

// A card links to the detail page the widget names; without one it links
// nowhere ('#'). get_cross_sell_items() wrote PATH + '' + '/' + address
// without a page, '//mug', which a browser opens as the host "mug".
function test_cross_sell_card_link_without_detail_page()
{
	$item = _civ_normalize_xsell_item(array('id' => 7, 'price' => 10, 'address_name' => 'mug', 'url' => '//mug'), '', array());
	pg_assert_same('#', $item['url'], 'no detail page: no link');
	$item = _civ_normalize_xsell_item(array('id' => 7, 'price' => 10, 'address_name' => 'red mug', 'url' => '//red mug'), '/shop/', array());
	pg_assert_same('/shop/red%20mug', $item['url'], 'the detail page and the address');
}

// Runs get_cross_sell_items() on $request in a fresh PHP with every warning
// a failure and a database answering from $db: 'together' (the products
// ordered with the sources, id and number), 'products' (id => row of
// products), 'page_name' (the detail page's name). Every product is in the
// root group, a browse group. Returns array('response', 'queries'),
// array('error' => output), or null when PHP cannot be started again.
function cross_sell_items_run($request, $db)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}
	$file = @tempnam(sys_get_temp_dir(), 'pgxsell');
	if ($file === false) {
		return null;
	}
	$script = <<<'PHP'
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});
define('PATH', '/');
$GLOBALS['queries'] = array();
function db_items($sql) {
	$GLOBALS['queries'][] = $sql;
	if (strpos($sql, 'order_items_2.product_id AS id') !== false) return $GLOBALS['db']['together'];
	return array();
}
function db_item($sql) {
	$GLOBALS['queries'][] = $sql;
	if (strpos($sql, "parent_id = '0'") !== false) return array('id' => '1', 'display_type' => 'browse');
	if (preg_match("/FROM products\s+WHERE id = '(\d+)'/", $sql, $m) && isset($GLOBALS['db']['products'][$m[1]])) return $GLOBALS['db']['products'][$m[1]];
	return array();
}
function db($sql) {
	$GLOBALS['queries'][] = $sql;
	if (strpos($sql, 'FROM products_groups_xref') !== false) return empty($GLOBALS['db']['in_no_group']) ? '1' : '';
	return '';
}
function e($value) { return addslashes((string) $value); }
function lang($text) { return $text; }
function error_response($message = '') { return array('status' => 'error', 'message' => $message); }
function get_discounted_product_prices() { return array(); }
function pg_market_prices_read($products) {}
function get_page_name($id) { return $GLOBALS['db']['page_name']; }
function encode_url_path($path) { return str_replace('%2F', '/', rawurlencode((string) $path)); }
function get_price_info($properties) { return ''; }
// Staff: no page is closed to them, so the pages are not asked for.
function pg_session_view_person() { return array('signed_in' => true, 'id' => 1, 'role' => 0, 'member' => false, 'guest' => false); }
// The orders have their columns; no other table is asked for more.
function pg_schema_has($table, $column = '') { return $table === 'orders'; }
function pg_tr_active() { return false; }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }

// The products have no picture, so no file is asked for.
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/includes/fn/shop_pictures.php';
require $pg_dir . '/get_cross_sell_items.php';

try {
	$response = get_cross_sell_items($request);
} catch (Throwable $error) {
	echo get_class($error) . ': ' . $error->getMessage() . ' at line ' . $error->getLine();
	exit(1);
}

echo json_encode(array('response' => $response, 'queries' => $GLOBALS['queries']));
PHP;
	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$request = ' . var_export($request, true) . ";\n"
		. '$GLOBALS[\'db\'] = ' . var_export($db, true) . ";\n"
		. $script . "\n");
	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	$result = json_decode(implode("\n", $lines), true);
	if (($code !== 0) || !is_array($result) || !isset($result['response'])) {
		return array('error' => implode("\n", $lines));
	}
	return $result;
}

function cross_sell_items_db($page_name = 'shop')
{
	$row = array('name' => 'MUG-1', 'short_description' => 'Mug', 'image_name' => '', 'price' => '1000', 'selection_type' => 'checkbox', 'address_name' => 'mug', 'inventory' => '0', 'inventory_quantity' => '0');
	return array(
		'together'  => array(array('id' => '7', 'number' => '3')),
		'products'  => array('7' => $row),
		'page_name' => $page_name,
	);
}

// The public action without a catalog detail page answered '//mug': a
// link to the host "mug". It answers '#' now; with a page, the page's
// address and the product's.
function test_cross_sell_items_link_without_detail_page()
{
	$run = cross_sell_items_run(array('products' => array(array('id' => 3))), cross_sell_items_db(''));
	if ($run === null) return;
	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : 'runs');
	pg_assert_same('#', $run['response']['items'][0]['url'], 'no page: no link');

	$run = cross_sell_items_run(array('products' => array(array('id' => 3)), 'catalog_detail_page' => array('id' => 5)), cross_sell_items_db('shop'));
	pg_assert_same('/shop/mug', $run['response']['items'][0]['url'], 'the page and the address');
}

// The products ordered with the sources are read with a limit: each one
// read costs a walk of the group tree and an item query, so a popular
// product no longer reads every product ever ordered with it.
function test_cross_sell_items_together_read_has_a_limit()
{
	$run = cross_sell_items_run(array('products' => array(array('id' => 3)), 'catalog_detail_page' => array('id' => 5)), cross_sell_items_db());
	if ($run === null) return;
	$together = '';
	foreach ($run['queries'] as $sql) {
		if (strpos($sql, 'order_items_2.product_id AS id') !== false) $together = $sql;
	}
	pg_assert_true(preg_match('/ORDER BY number DESC\s+LIMIT 100\s*$/', $together) === 1, 'LIMIT 100 on the ordered-together read');
}

// The fallback (products of the same groups) reads only groups the
// visitor can open and that are not the product's own variant group: a
// select group's products are the product itself in another colour, and a
// switched-off or binned group is not in the catalog.
function test_cross_sell_siblings_only_from_open_browse_groups()
{
	$sql = _civ_xsell_sibling_sql(9, 4);
	pg_assert_contains("g.enabled = '1'", $sql, 'switched-off and binned groups left out');
	pg_assert_contains("g.display_type != 'select'", $sql, 'the variant group left out');
	pg_assert_contains("p.id != '9'", $sql, 'not the product itself');
	pg_assert_contains('LIMIT 4', $sql, 'the count');
}

// A product already in the visitor's cart is not offered again: the
// ordered-together items drop it (a variant group's card stays, it is a
// group), and the fallback's query leaves it out.
function test_cross_sell_leaves_out_cart_products()
{
	$items = array(
		array('id' => 4, 'type' => 'product'),
		array('id' => 5, 'type' => 'product'),
		array('id' => 4, 'type' => 'product group'),
		array('id' => 6, 'type' => 'product'),
	);
	$kept = _civ_xsell_drop_in_cart($items, array(4 => true), 2);
	pg_assert_same(array(array(5, 'product'), array(4, 'product group')), array_map(function ($it) { return array($it['id'], $it['type']); }, $kept), 'the cart product dropped, then the count');
	pg_assert_same(3, count(_civ_xsell_drop_in_cart($items, array(), 3)), 'an empty cart drops nothing');

	pg_assert_contains("p.id NOT IN (4,8)", _civ_xsell_sibling_sql(9, 4, array(4 => true, 8 => true)), 'the fallback leaves the cart out');
	pg_assert_false(strpos(_civ_xsell_sibling_sql(9, 4), 'NOT IN') !== false, 'no clause without a cart');
}

// The cards' reference read takes each product's price shown and whether an
// offer lowers it; a group's card is left out.
function test_cross_sell_reference_items()
{
	$items = array(
		_civ_normalize_xsell_item(array('id' => 7, 'price_cents' => 2000, 'address_name' => 'mug'), '/shop/', array(7 => 1500)),
		_civ_normalize_xsell_item(array('id' => 8, 'price_cents' => 900, 'address_name' => 'pen'), '/shop/', array()),
		_civ_normalize_xsell_item(array('id' => 12, 'type' => 'product group', 'address_name' => 'chair', 'price_range' => array('smallest_price' => 10)), '/shop/', array()),
	);
	pg_assert_same(array(7 => array('price' => 1500, 'reduced' => true), 8 => array('price' => 900, 'reduced' => false)), _civ_xsell_reference_items($items));
}

// A card with a reference gets its amount, its words and the line after the
// price block; one without keeps its block as it was.
function test_cross_sell_with_references()
{
	$items = array(
		_civ_normalize_xsell_item(array('id' => 7, 'price_cents' => 2000, 'address_name' => 'mug'), '/shop/', array(7 => 1500)),
		_civ_normalize_xsell_item(array('id' => 8, 'price_cents' => 900, 'address_name' => 'pen'), '/shop/', array()),
	);
	$block = $items[1]['price_block_html'];
	$out = _civ_xsell_with_references($items, array(7 => array('price' => 1800, 'kind' => 'manual', 'days' => 0)), '$');
	pg_assert_same(lang('Regular price'), $out[0]['reference_label']);
	pg_assert_true($out[0]['reference_price'] !== '', 'the amount');
	pg_assert_contains('<span class="pg-price-reference">', $out[0]['price_block_html'], 'the block carries the line');
	pg_assert_contains(h($out[0]['reference_price']), $out[0]['price_block_html'], 'the amount in the line');
	pg_assert_same('', $out[1]['reference_label'], 'none');
	pg_assert_same('', $out[1]['reference_price']);
	pg_assert_same($block, $out[1]['price_block_html'], 'the block as it was');
}

// A product in no product group (the place of an event is sold from the
// event's page) has no group to leave out: every cart that held one wrote a
// PHP warning into the error log.
function test_cross_sell_items_of_a_product_in_no_group()
{
	$run = cross_sell_items_run(array('products' => array(array('id' => 3)), 'catalog_detail_page' => array('id' => 5)), array('in_no_group' => true) + cross_sell_items_db());
	if ($run === null) return;
	pg_assert_false(isset($run['error']), isset($run['error']) ? $run['error'] : 'runs');
}

// The free sample of every order was not put beside the cream by its buyers:
// it is no product bought together with it. A gift paid in part is.
function test_cross_sell_items_leave_out_free_gifts()
{
	$run = cross_sell_items_run(array('products' => array(array('id' => 3)), 'catalog_detail_page' => array('id' => 5)), cross_sell_items_db());
	if ($run === null) return;
	$together = '';
	foreach ($run['queries'] as $sql) {
		if (strpos($sql, 'order_items_2.product_id AS id') !== false) $together = $sql;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE products (id INTEGER, enabled INT)');
	$db->exec('CREATE TABLE orders (id INTEGER, status TEXT, order_date INT, follows_kind TEXT)');
	$db->exec('CREATE TABLE order_items (id INTEGER, order_id INT, ship_to_id INT, product_id INT, price INT, added_by_offer INT)');
	$db->exec('INSERT INTO products VALUES (3, 1), (4, 1), (5, 1), (6, 1)');
	$db->exec("INSERT INTO orders VALUES (1, 'complete', 1, ''), (2, 'complete', 1, '')");
	$db->exec('INSERT INTO order_items VALUES (1, 1, 1, 3, 6000, 0), (2, 1, 1, 5, 0, 1), (3, 1, 1, 4, 900, 0), (4, 2, 2, 3, 6000, 0), (5, 2, 2, 5, 0, 1), (6, 2, 2, 4, 900, 0), (7, 2, 2, 6, 500, 1)');

	pg_assert_same(array(4, 6), array_map('intval', $db->query($together)->fetchAll(PDO::FETCH_COLUMN, 0)));
}
