<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the products list reads on a large shop: the visits
 * behind its Impact column (pg_product_list_joins(),
 * pg_product_list_impacts()), summed over every product for the sort alone
 * and read for the drawn batch otherwise, the same figure either way, and
 * the counts of the filter menu in one read.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Every batch of the list in a sort; null where the run is not possible.
function product_list_traffic_test_run($sort, $order)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/product_list_traffic_run.php') . ' '
		. escapeshellarg(json_encode(array('sort' => $sort, 'order' => $order))) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	return is_array($answer) ? $answer : null;
}

// The queries that sum the visits of every product.
function product_list_traffic_test_sums(array $queries)
{
	return array_values(array_filter($queries, function ($query) {
		return strpos($query, 'visitor_content_hourly') !== false && strpos($query, 'item_id IN (?') === false;
	}));
}

function test_product_list_reads_the_visits_of_the_batch_alone()
{
	$answer = product_list_traffic_test_run('last_modified', 'desc');

	if ($answer === null) {
		return;
	}

	foreach ($answer['queries'] as $queries) {
		pg_assert_same(array(), product_list_traffic_test_sums($queries), 'no sum over every product');
		pg_assert_contains('(item_id IN (?, ?', end($queries), 'the visits of the rows drawn');
	}

	pg_assert_same('SELECT COUNT(*), MAX(products.id) FROM products WHERE (1 = 1)', $answer['queries'][0][1], 'the count joins nothing');
	pg_assert_same(23, $answer['totals'][0]);
}

function test_product_list_sums_the_visits_once_for_the_impact_sort()
{
	$answer = product_list_traffic_test_run('impact', 'desc');

	if ($answer === null) {
		return;
	}

	foreach ($answer['queries'] as $queries) {
		$sums = product_list_traffic_test_sums($queries);
		pg_assert_same(1, count($sums), 'one read needs the sum');
		pg_assert_same($queries[0], $sums[0], 'the one that picks the batch');
		pg_assert_contains("CONCAT(item_type) = 'product'", $sums[0], 'not walked product by product');
	}
}

function test_product_list_impact_printed_is_the_impact_sorted_by()
{
	foreach (array('desc', 'asc') as $order) {
		$answer = product_list_traffic_test_run('impact', $order);

		if ($answer === null) {
			return;
		}

		pg_assert_same(23, count(array_unique(array_column($answer['rows'], 'id'))), 'every product once');
		pg_assert_same(23, count($answer['rows']));

		foreach ($answer['rows'] as $row) {
			$sorted = ($row['pg_lt_k0'] === null) ? null : (int) $row['pg_lt_k0'];
			pg_assert_same($sorted, $row['seo_impact'], 'product ' . $row['id']);
			pg_assert_same(((int) $row['id'] % 4) ? 41 + (int) $row['id'] % 3 : 0, $row['seo_views'], 'its own visits of the period');
		}

		pg_assert_same(null, $answer['rows'][($order === 'desc') ? 22 : 0]['seo_impact'], 'no figure sorts lowest');
	}
}

function test_product_list_counts_every_view_in_one_read()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

	$views = array(
		'all_products' => array('where' => ''),
		'shippable_products' => array('where' => "products.shippable = '1'"),
		'grant_access_products' => array('where' => "products.private_folder != '0' OR products.send_to_page != '0'"),
	);

	pg_assert_same("SELECT COUNT(*) AS all_products, COUNT(CASE WHEN products.shippable = '1' THEN 1 END) AS shippable_products,"
		. " COUNT(CASE WHEN products.private_folder != '0' OR products.send_to_page != '0' THEN 1 END) AS grant_access_products"
		. " FROM products WHERE 1 = 1 AND (products.recycled = '0')", pg_product_list_counts_sql($views, " AND (products.recycled = '0')"));

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, shippable TEXT, private_folder TEXT, send_to_page TEXT, recycled TEXT)');
	$db->exec("INSERT INTO products VALUES (1, '1', '0', '0', '0'), (2, '1', '3', '0', '0'), (3, '0', NULL, '0', '0'), (4, NULL, '0', '7', '0'), (5, '1', '3', '7', '1')");

	foreach (array(" AND (products.recycled = '0')", '') as $live) {
		$counts = $db->query(pg_product_list_counts_sql($views, $live))->fetch(PDO::FETCH_ASSOC);

		foreach ($views as $name => $view) {
			$one = $db->query('SELECT COUNT(id) FROM products WHERE (' . (($view['where'] !== '') ? $view['where'] : '1 = 1') . ')' . $live)->fetchColumn();
			pg_assert_same((int) $one, (int) $counts[$name], $name . ' as its own query counts it');
		}
	}
}
