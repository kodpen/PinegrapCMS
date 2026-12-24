<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for exports whose rows are read a portion at a time
 * (includes/fn/export_rows.php): the file is byte for byte the one a single
 * read of the whole list gave, and a portion that cannot be read sends none.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/export_rows.php');
require_once(PG_FUNCTIONS_DIR . '/export_products_f.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/export.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A shop in the United Kingdom that also sells in euros: seven products with
// two stock locations, two markets and two form fields, in no order of id.
function export_rows_test_shop()
{
	$shop = array('products' => array(), 'fields' => array(), 'stock' => array(), 'prices' => array());

	foreach (array(9, 4, 12, 1, 7, 3, 20) as $id) {
		$shop['products'][$id] = array('id' => (string) $id, 'name' => ($id % 2) ? '=Tea "' . $id . '"' : 'Café, ' . $id . "\nsecond line",
			'price' => (string) (1999 * $id), 'compare_at' => ($id === 4) ? '900' : null, 'inventory' => (string) ($id % 2), 'inventory_quantity' => '-3');

		if ($id !== 7) {
			$shop['stock'][] = array('product_id' => $id, 'location_id' => 1 + $id % 2, 'quantity' => $id);
			$shop['prices'][] = array('product_id' => $id, 'market_id' => 5, 'price' => $id * 101);
			$shop['fields'][] = array('product_id' => $id, 'action' => ($id > 5) ? 'create' : 'update', 'name' => ($id % 3) ? 'serial' : '01', 'value' => '+' . $id);
		}
	}

	return $shop;
}

function export_rows_test_parts()
{
	return array(
		'columns' => array(
			array('column' => 'name', 'kind' => 'text'),
			array('column' => 'price', 'kind' => 'money'),
			array('column' => 'compare_at', 'kind' => 'money_optional'),
			array('column' => 'inventory_quantity', 'kind' => 'number')),
		'create' => array('serial', '01'),
		'update' => array('serial', '01'),
		'locations' => array(1 => array('id' => 1, 'name' => 'Leeds', 'is_default' => 1, 'enabled' => 1), 2 => array('id' => 2, 'name' => 'Bath', 'is_default' => 0, 'enabled' => 1)),
		'bundles' => array(3 => 3),
		'markets' => array(5 => array('id' => 5, 'name' => 'Eurozone'), 6 => array('id' => 6, 'name' => 'Canada')));
}

// The rows of $rows that belong to $ids.
function export_rows_test_of($rows, $ids)
{
	return array_values(array_filter($rows, function ($row) use ($ids) {
		return in_array((int) $row['product_id'], $ids, true);
	}));
}

function export_rows_test_by($rows, $key, $value)
{
	$by_product = array();

	foreach ($rows as $row) {
		$by_product[(int) $row['product_id']][(int) $row[$key]] = (int) $row[$value];
	}

	return $by_product;
}

// The products file as it was written from side tables read whole.
function export_rows_test_products_before($shop, $parts)
{
	$by_product = pg_products_export_submit_form_fields($shop['fields'])['by_product'];
	$stock = export_rows_test_by($shop['stock'], 'location_id', 'quantity');
	$prices = export_rows_test_by($shop['prices'], 'market_id', 'price');
	$file = '';

	foreach ($shop['products'] as $product) {
		$row = array();

		foreach ($parts['columns'] as $column) {
			$row[] = pg_products_export_value($product, $column);
		}

		foreach ($parts['create'] as $field) {
			$row[] = isset($by_product[$product['id']]['create'][$field]) ? $by_product[$product['id']]['create'][$field] : '';
		}

		foreach ($parts['update'] as $field) {
			$row[] = isset($by_product[$product['id']]['update'][$field]) ? $by_product[$product['id']]['update'][$field] : '';
		}

		$stock_product = array('bundle' => isset($parts['bundles'][(int) $product['id']]) ? '1' : '0') + $product;
		$row = array_merge($row, pg_stock_export_cells($parts['locations'], isset($stock[(int) $product['id']]) ? $stock[(int) $product['id']] : array(), $stock_product));
		$row = array_merge($row, pg_market_price_export_cells($parts['markets'], isset($prices[(int) $product['id']]) ? $prices[(int) $product['id']] : array()));
		$file .= pg_products_export_csv_line($row, array(true));
	}

	return $file;
}

function test_export_rows_products_file_is_the_same_byte_for_byte()
{
	$shop = export_rows_test_shop();
	$parts = export_rows_test_parts();
	$before = export_rows_test_products_before($shop, $parts);

	pg_assert_same(7, substr_count($before, "\"\n"), 'every product is in the file');
	pg_assert_contains("\"'=Tea \"\"9\"\"\"", $before);

	foreach (array(1, 2, 3, 200) as $at_once) {
		$after = '';
		$read = function ($ids) use ($shop, $parts) {
			// The database gives the rows in its own order.
			$products = array_intersect_key($shop['products'], array_flip($ids));
			ksort($products);

			return pg_products_export_portion($products, $parts, array(
				'fields' => export_rows_test_of($shop['fields'], $ids),
				'stock' => export_rows_test_by(export_rows_test_of($shop['stock'], $ids), 'location_id', 'quantity'),
				'prices' => export_rows_test_by(export_rows_test_of($shop['prices'], $ids), 'market_id', 'price')));
		};

		foreach (pg_export_rows(array_keys($shop['products']), $read, $at_once) as $row) {
			$after .= pg_products_export_csv_line($row, array(true));
		}

		pg_assert_same($before, $after, $at_once . ' products at a time');
	}
}

function test_export_rows_key_codes_file_is_the_same_byte_for_byte()
{
	$key_codes = array();

	foreach (array(8, 2, 5, 11, 3) as $id) {
		$key_codes[$id] = array('id' => (string) $id, 'code' => 'KEY"' . $id, 'offer_code' => '=SUM(' . $id . ')', 'enabled' => '1', 'expiration_date' => ($id % 2) ? '0000-00-00' : '2027-06-30',
			'notes' => 'Spring, first', 'single_use' => '0', 'report' => 'key_code', 'last_modified_timestamp' => (string) (1700000000 + $id), 'last_modified_username' => null);
	}

	$before = implode('', array_map('pg_key_code_export_line', $key_codes));
	$after = '';

	foreach (pg_export_rows(array_keys($key_codes), function ($ids) use ($key_codes) {
		return array_reverse(array_intersect_key($key_codes, array_flip($ids)), true);
	}, 2) as $key_code) {
		$after .= pg_key_code_export_line($key_code);
	}

	pg_assert_same($before, $after);
}

function test_export_rows_nothing_to_read_asks_nothing()
{
	$asked = 0;
	$rows = pg_export_rows(array(), function () use (&$asked) {
		$asked++;

		return array();
	});

	pg_assert_same(array(), iterator_to_array($rows, false));
	pg_assert_same(0, $asked);
}

function test_export_rows_erp_part_keeps_the_order_and_misses_nothing()
{
	$rows = array(3 => array('id' => '3'), 8 => array('id' => '8'), 9 => array('id' => '9'));

	pg_assert_same(array($rows[8], $rows[3], $rows[9]), erp_export_in_order(array(8, 3, 9), $rows));
	pg_assert_same(null, erp_export_in_order(array(8, 4, 9), $rows), 'a record that was not read fails the file');
	pg_assert_same(array(), erp_export_in_order(array(), $rows));
}

// The products CSV printed its rows straight into the download: a read that
// failed ended the file early, and it passed for the whole catalog.
function test_export_rows_products_portion_that_fails_sends_no_file()
{
	if (!function_exists('exec') || (PHP_BINARY === '')) {
		return;
	}

	$code = '<?php error_reporting(0); class db { public static $con = null; } require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ';'
		. ' require_once(PG_FUNCTIONS_DIR . "/export_products_f.php");'
		. ' $rows = pg_export_rows(range(1, 4), function ($ids) { if ($ids[0] > 2) { output_error("lost"); } return array_combine($ids, array_map(function ($id) { return array("Tea" . $id); }, $ids)); }, 2);'
		. ' pg_products_export_csv(array("headings" => array("name"), "rows" => $rows, "count" => 4));';
	$path = tempnam(sys_get_temp_dir(), 'pg_test_');
	file_put_contents($path, $code);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($path), $lines);
	unlink($path);
	$body = implode("\n", $lines);

	pg_assert_same(false, strpos($body, 'Tea1'), 'no row is sent');
	pg_assert_contains(lang('The export file could not be created. Please try again.'), $body, 'the error page');
}

// A list with equal names or times ends its order in the id, and its rows
// are read by id.
function test_export_rows_screens_read_by_portion()
{
	$screens = array(
		'view_contacts.php' => array('contacts.first_name, contacts.id"', 'WHERE contacts.id IN ('),
		'view_gift_cards.php' => array('$order_by, gift_cards.id"', 'WHERE gift_cards.id IN ('),
		'view_key_codes.php' => array('$export_order_by, key_codes.id"', 'WHERE key_codes.id IN ('),
	);

	foreach ($screens as $file => $parts) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$start = (int) strpos($source, 'pg_export_hold_start();');
		$block = substr($source, $start, strpos($source, 'pg_export_hold_send(', $start) - $start);

		foreach (array_merge($parts, array("db('START TRANSACTION WITH CONSISTENT SNAPSHOT');", "db('COMMIT');")) as $part) {
			pg_assert_contains($part, $block, $file);
		}
	}
}

function test_export_rows_products_are_logged_after_the_file()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/export_products.php');

	foreach (array('pg_products_export_xlsx($table', 'pg_products_export_csv($table') as $call) {
		$at = strpos($source, $call);
		pg_assert_true(($at !== false) && ($at < strpos($source, 'log_activity(')), $call . ' comes before the log line');
	}
}
