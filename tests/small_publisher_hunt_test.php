<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a publisher's titles say of themselves outside the shop's
 * own pages: the book's number in the Product block and the catalog pages'
 * feeds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// An ISBN is stored as it is printed, with its dashes; a search engine and a
// shopping service read digits only, and the ten-digit one as its 978 number.
function test_publisher_page_feed_gives_the_isbn_as_digits()
{
	$item = function ($gtin) {
		return _pg_build_product_rss_item(array('id' => 7, 'name' => 'BOOK', 'title' => 'Book', 'price' => 1000, 'selection_type' => 'checkbox',
			'inventory' => '0', 'inventory_quantity' => '0', 'backorder' => '0', 'gtin' => $gtin), 'https://example.com/book');
	};

	pg_assert_contains('<g:gtin>9783161484100</g:gtin>', $item('978-3-16-148410-0'), 'dashes');
	pg_assert_contains('<g:gtin>9783161484100</g:gtin>', $item(' 3-16-148410-X '), 'the ten-digit number');
	pg_assert_contains('<g:gtin>9783161484100</g:gtin>', $item('9783161484100'), 'digits stay');
	pg_assert_true(strpos($item('978-3-16-148410-1'), 'g:gtin') === false, 'a number with a wrong check digit names no book');
}

function test_publisher_every_product_block_and_feed_reads_the_number_as_the_shopping_feed()
{
	$root = dirname(__DIR__) . '/pinegrap/';

	pg_assert_contains("pg_product_feed_gtin(", pg_test_function_source('_pg_build_product_jsonld'), 'the product page\'s block');
	pg_assert_contains("\$jsonld_gtin = pg_product_feed_gtin(\$item['gtin'])", pg_test_read_source($root . 'get_page_content.php'), 'the classic page\'s block');
	pg_assert_contains("\$product_gtin = pg_product_feed_gtin(\$product['gtin'])", pg_test_read_source($root . 'get_page.php'), 'the classic page\'s feed');
}

// A pre-order whose limit is reached cannot be ordered: the product page says
// "The pre-order is full", and so do its Product block and the page's feed.
function test_publisher_full_preorder_is_not_offered_to_search_engines()
{
	$today = pg_preorder_today();
	$day = date('Y-m-d', strtotime($today . ' +20 days'));
	$book = array('inventory' => '1', 'inventory_quantity' => '0', 'backorder' => '1', 'preorder' => '1', 'preorder_date' => $day);

	pg_assert_same(array('availability' => 'https://schema.org/OutOfStock'), pg_product_jsonld_stock($book, $today, true));
	pg_assert_same('https://schema.org/PreOrder', pg_product_jsonld_stock($book, $today, false)['availability']);
	pg_assert_same('<g:availability>out of stock</g:availability>', _pg_product_rss_stock_xml($book, $today, true));
	pg_assert_contains('<g:availability>preorder</g:availability>', _pg_product_rss_stock_xml($book, $today, false));
	pg_assert_contains('pg_preorder_full(', pg_test_function_source('pg_product_jsonld_stock'), 'left out, the limit is asked');
	pg_assert_contains('pg_preorder_full(', pg_test_function_source('_pg_product_rss_stock_xml'), 'left out, the limit is asked');
	pg_assert_contains("'preorder_limit' => 0, 'preorder_product_id' => 0", pg_test_function_source('get_catalog_item_from_url'), 'the classic page hands the limit on');
}

// The feed of a classic catalog page names a pre-order and its day, as the
// designed page's and the shopping feed do.
function test_publisher_classic_page_feed_names_a_preorder()
{
	$today = pg_preorder_today();
	$day = date('Y-m-d', strtotime($today . ' +20 days'));
	$stock = array('inventory' => '1', 'inventory_quantity' => '0', 'backorder' => '0');

	pg_assert_same('<g:availability>preorder</g:availability><g:availability_date>' . pg_preorder_moment($day) . '</g:availability_date>',
		_pg_product_rss_stock_xml(array('inventory' => '0', 'preorder' => '1', 'preorder_date' => $day) + $stock, $today, false));
	pg_assert_same('<g:availability>out of stock</g:availability>', _pg_product_rss_stock_xml($stock, $today, false));
	pg_assert_same('<g:availability>in stock</g:availability>', _pg_product_rss_stock_xml(array('backorder' => '1') + $stock, $today, false), 'a back order without a day');
	pg_assert_same('<g:availability>in stock</g:availability>', _pg_product_rss_stock_xml(array('inventory_quantity' => '4') + $stock, $today, false));

	$classic = pg_test_read_source(dirname(__DIR__) . '/pinegrap/get_page.php');
	pg_assert_contains("_pg_product_rss_stock_xml(\$product, pg_preorder_today())", $classic);
	pg_assert_contains("backorder\" . pg_preorder_select_sql('products', pg_product_preorder_ready()) . \"", $classic, 'the columns are read with the product');
}

function _small_publisher_set_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/preorder_set_access_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

// Print and e-book in one set, the print on pre-order: the set has no day of
// its own, and its file opens on the print's. Until then the receipt e-mail
// does not say "Download now", and every place names the day.
function test_publisher_set_file_names_the_day_of_the_print()
{
	$run = _small_publisher_set_run();
	$opens = 'Opens on ' . $run['day'];

	pg_assert_same(array('81' => '<p>Print and e-book: ' . $opens . '</p>'), $run['mail'], 'the receipt e-mail');
	pg_assert_same(array('81' => '<p>Print and e-book: ' . $opens . '</p>'), $run['page'], 'the order page');
	pg_assert_same($opens, $run['bought'][0]['opens'], 'My Account');
	pg_assert_same(array(), $run['mail out'], 'a set whose print is out keeps its own message');
}

// A set that sold out, or takes no more orders, still owes its buyers the day.
function test_publisher_set_sold_out_keeps_the_day_of_its_orders()
{
	$run = _small_publisher_set_run();
	$opens = 'Opens on ' . $run['day'];

	pg_assert_same(array('81' => '<p>Print and e-book: ' . $opens . '</p>'), $run['page sold out'], 'the order page');
	pg_assert_same($opens, $run['bought sold out'][0]['opens'], 'My Account and the closed page');
	pg_assert_same(array('81' => '<p>Print and e-book: Opens when it is released</p>'), $run['page out'], 'nothing is waited for');
}

// A folder added to a product after its day is for the buyers from then on.
// The hourly pass finds a set by the products inside it that came out.
function test_publisher_folder_added_to_a_set_later_opens_nothing_for_old_orders()
{
	$run = _small_publisher_set_run();

	pg_assert_same(2, count($run['closed hourly']), 'the products that came out, and the sets that hold one');
	pg_assert_contains("(products.preorder_date >= '", $run['closed hourly'][0]);
	pg_assert_contains('(products.id IN (81))', $run['closed hourly'][1]);

	foreach ($run['closed hourly'] as $sql) {
		pg_assert_contains(pg_preorder_access_none_sql(), $sql, 'only what gives no access');
		pg_assert_contains('AND NOT (order_items.preorder_date IS NOT NULL', $sql, 'a line that still waits stays');
	}

	pg_assert_same(1, count($run['closed by a save']), 'a save closes its own product\'s lines');
	pg_assert_contains("(products.id = '12')", $run['closed by a save'][0]);
}

// Who ordered the book and waits for its day reads that day on its page, and
// is not offered the book again.
function test_publisher_reader_who_ordered_is_not_sent_to_buy_again()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_access_sale.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');

	$sales = array(array('name' => 'Novel', 'price' => '9.99', 'url' => '/shop/novel'));
	$ordered = array(array('name' => 'Novel <1>', 'opens' => 'Opens on 1/20/2027', 'folder' => 5));
	$text = h(lang('You have ordered this already, and it is not open yet.')) . ' Novel &lt;1&gt;: Opens on 1/20/2027.';

	pg_assert_same($text, pg_order_access_refused_html($sales, $ordered), 'the page');
	pg_assert_same($text, pg_order_access_came_for_html($sales, $ordered), 'My Account after signing in from it');
	pg_assert_contains('/shop/novel', pg_order_access_refused_html($sales, array()), 'nothing ordered: the product');
	pg_assert_same('', pg_order_access_ordered_html(array()));

	pg_assert_contains('pg_order_access_ordered($folder_id, USER_ID)', pg_test_read_source(dirname(__DIR__) . '/pinegrap/get_page.php'));
	pg_assert_contains('pg_order_access_ordered($folder_id, $user_id)', pg_test_function_source('pg_sign_in_landing'));
	pg_assert_same(5, _small_publisher_set_run()['bought'][0]['folder'], 'the row names the folder it opens');
}
