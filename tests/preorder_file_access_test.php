<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a file bought as a pre-order (includes/fn/order_completion.php,
 * includes/fn/preorder.php): the order that sells it opens no folder before
 * the pre-order ends, and every other line opens at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _preorder_file_access_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/preorder_file_access_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_preorder_file_access_waits_for_its_day()
{
	$orders = _preorder_file_access_run()['orders'];

	foreach (array('pre-order', 'free pre-order', 'no end date') as $name) {
		pg_assert_same(array(), $orders[$name], $name);
	}
}

function test_preorder_file_access_other_line_opens_at_once()
{
	$run = _preorder_file_access_run();

	pg_assert_same(array(3 => $run['from_today']), $run['orders']['one of each'], 'only the file that is out');
}

function test_preorder_file_access_ended_preorder_opens_with_the_order()
{
	$run = _preorder_file_access_run();

	pg_assert_same(array(3 => $run['from_today']), $run['orders']['out now'], 'no pre-order');
	pg_assert_same(array(4 => $run['from_today']), $run['orders']['stock is in'], 'stock came early');
	pg_assert_same(array(4 => $run['from_today']), $run['orders']['day has come'], 'the day itself');
}

function test_preorder_file_access_before_the_upgrade()
{
	$run = _preorder_file_access_run();

	pg_assert_same(array(4 => $run['from_today']), $run['orders']['before the upgrade']);
}

function _preorder_file_access_source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

// The completion asks with the day the line itself was sold with.
function test_preorder_file_access_gate_in_the_completion()
{
	pg_assert_true(preg_match('/if \(!pg_preorder_line_access_waits\(\$preorder_date\)\) \{\s+pg_order_complete_line_folder_access\(\$product, \$user_id\);/',
		_preorder_file_access_source('includes/fn/order_completion.php')) === 1);
}

function test_preorder_file_access_day_counted_from()
{
	$placed = strtotime('2026-12-24 10:00:00');

	pg_assert_same('2027-01-14', pg_preorder_access_day(array('access_from' => '2027-01-14', 'order_date' => $placed)));
	pg_assert_same('2026-12-24', pg_preorder_access_day(array('access_from' => null, 'order_date' => $placed)));
	pg_assert_same('2026-12-24', pg_preorder_access_day(array('order_date' => $placed)), 'before the upgrade');
}

// Two orders of one folder: the pre-order placed first opened last, so its
// days are added after the other's.
function test_preorder_file_access_days_add_up_by_the_opening()
{
	$lines = pg_order_folder_access_by_day(array(
		array('day' => '2027-01-14', 'order_item_id' => 1, 'private_days' => 30, 'quantity' => 1),
		array('day' => '2027-01-01', 'order_item_id' => 2, 'private_days' => 30, 'quantity' => 1),
		array('day' => '2027-01-01', 'order_item_id' => 3, 'private_days' => 0, 'quantity' => 0),
	));

	pg_assert_same(array(2, 3, 1), array_column($lines, 'order_item_id'), 'one day keeps its order');
	pg_assert_same('2027-03-02', pg_order_folder_access_bought_until($lines));
	pg_assert_same(array(), pg_order_folder_access_by_day(array()));
}

function test_preorder_file_access_opens_text()
{
	$product = array('preorder' => '1', 'preorder_date' => '2027-01-14', 'inventory' => '0', 'inventory_quantity' => '0');

	pg_assert_contains(pg_preorder_date_text('2027-01-14'), pg_preorder_opens_text($product, '2026-12-24'));
	pg_assert_same(lang('Opens when it is released'), pg_preorder_opens_text($product, '2027-01-14'));
	pg_assert_same(lang('Opens when it is released'), pg_preorder_opens_text(array('preorder' => '0') + $product, '2026-12-24'));
}

function test_preorder_file_access_mail_body()
{
	$html = pg_preorder_open_mail_body(array(
		'customer' => 'Ann <Reader>', 'order_number' => '1042', 'from_name' => 'Shop & Co',
		'files' => array(
			array('name' => 'Book <1>', 'until' => 'Open until 2/13/2027', 'url' => 'https://shop.example/book?a=1&b=2'),
			array('name' => 'Song', 'until' => 'No end date', 'url' => ''),
		)));

	pg_assert_contains('Ann &lt;Reader&gt;', $html);
	pg_assert_contains('<a href="https://shop.example/book?a=1&amp;b=2" style="color:#0b57d0;">Book &lt;1&gt;</a><br>Open until 2/13/2027', $html);
	pg_assert_contains('<strong>Song</strong><br>No end date', $html, 'no address, no link');
	pg_assert_contains('1042', $html);
}

// The hourly read starts at the products and only takes lines that wait.
function test_preorder_file_access_open_orders_query()
{
	$sql = pg_preorder_open_orders_sql('2027-01-14', 0, 0, ' AND (order_items.saved_for_later = 0)');

	pg_assert_true(preg_match('/FROM products\s+STRAIGHT_JOIN order_items ON order_items\.product_id = products\.id/', $sql) === 1);
	pg_assert_contains("> '2027-01-14'", $sql);
	pg_assert_contains('(order_items.access_from IS NULL)', $sql);
	pg_assert_contains("orders.status IN ('complete', 'exported')", $sql);
	pg_assert_false(strpos($sql, "products.id = '") !== false);
	pg_assert_contains("(products.id = '37')", pg_preorder_open_orders_sql('2027-01-14', 37, 0, ''));
}

// The column came before its reader: files opened in between are open and take
// their order's day once; a line that waits is never taken by a later run.
function test_preorder_file_access_gap_step()
{
	$source = _preorder_file_access_source('includes/migrations/2026.11.0.php');
	$name = 'upgrade_2026_11_0_order_item_access_gap(';
	$start = strpos($source, "\nfunction " . $name);
	$step = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_same(1, preg_match_all('/\t' . preg_quote($name, '/') . '\);\s+\/\/ 11\.0\.\d+\n/', $source), 'called once with its label');
	pg_assert_true(strpos($step, 'SELECT value FROM config_text') < strpos($step, 'UPDATE order_items'), 'asks first whether it ran');
	pg_assert_true(strpos($step, 'UPDATE order_items') < strpos($step, 'INSERT IGNORE INTO config_text'), 'marked after the fill');
	pg_assert_contains('AND EXISTS (', $step);
	pg_assert_contains('FROM aclfolder', $step);
	pg_assert_same(0, preg_match('/install_add_|ALTER /', $step), 'no schema');
}

// The course gate and the learners list show one enrolment day.
function test_preorder_course_readers_count_from_the_opening()
{
	foreach (array('courses.php' => 'pg_course_member_orders', 'courses_admin.php' => 'pg_course_first_orders') as $file => $name) {
		$source = _preorder_file_access_source('includes/fn/' . $file);
		$start = strpos($source, "\nfunction " . $name . '(');
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

		pg_assert_contains('pg_preorder_access_at_sql()', $body, $name);
		pg_assert_contains('pg_preorder_access_open_sql()', $body, $name);
	}
}

function test_preorder_access_from_is_null_until_it_opens()
{
	$order = array('status' => 'complete', 'order_date' => strtotime('2026-03-05 10:00:00'));
	$line = array('gives_access' => '1', 'access_waits' => '0', 'access_from' => null);

	pg_assert_same('2026-03-05', pg_preorder_access_from($line, $order), 'a line sold from stock');
	pg_assert_same('2026-04-01', pg_preorder_access_from(array('access_from' => '2026-04-01') + $line, $order), 'opened later');
	pg_assert_same(null, pg_preorder_access_from(array('access_waits' => '1') + $line, $order), 'waits');
	pg_assert_same(null, pg_preorder_access_from(array('gives_access' => '0', 'access_from' => '2026-04-01') + $line, $order), 'a T-shirt');
	pg_assert_same(null, pg_preorder_access_from($line, array('status' => 'cancelled') + $order), 'cancelled');
}

// Read from the order lines first, every hour would go through the whole
// table: the products that give access come first, the lines by their index.
function test_preorder_open_orders_are_read_from_the_products()
{
	$sql = preg_replace('/\s+/', ' ', pg_preorder_open_orders_sql('2026-12-24', 0, 0, ''));

	pg_assert_contains('FROM products STRAIGHT_JOIN order_items ON order_items.product_id = products.id STRAIGHT_JOIN orders FORCE INDEX (PRIMARY)', $sql, 'the order of the tables');
}

// An access column that is not set counts as no.
function test_preorder_access_none_reads_unset_columns_as_no()
{
	if (!extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$pdo = pg_test_sqlite(array());
	$pdo->exec('CREATE TABLE products (id INT, grant_private_access INT, private_folder INT, send_to_page INT)');
	$pdo->exec('INSERT INTO products VALUES (1, NULL, NULL, NULL), (2, 0, 0, 0), (3, 1, NULL, NULL), (4, 1, 0, 0), (5, 1, 7, NULL), (6, 1, NULL, 9), (7, 0, 7, 0), (8, NULL, 7, 0)');
	$ids = $pdo->query('SELECT id FROM products WHERE ' . pg_preorder_access_none_sql() . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

	pg_assert_same(array(1, 2, 3, 4, 7, 8), array_map('intval', $ids), 'every product that gives no access');
	pg_assert_contains('pg_preorder_access_none_sql()', pg_test_function_source('pg_preorder_access_none_close'), 'the closing asks it');
}
