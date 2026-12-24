<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a site with many records asks of the lists, exports and reports: rows
 * read in parts, and counts read once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/export_products_f.php');

function site_grown_large_hunt_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_grown_large_product_export_reads_a_batch_at_a_time()
{
	$asked = array();
	$read = function ($batch) use (&$asked) {
		$asked[] = $batch;
		$products = array();

		// The database gives them in its own order, and 3 was deleted.
		foreach (array_reverse($batch) as $id) {
			if ($id !== 3) {
				$products[] = array('id' => (string) $id, 'name' => 'p' . $id);
			}
		}

		return $products;
	};
	$row_of = function ($product) {
		return array($product['name']);
	};

	$rows = pg_products_export_rows(array(5, 1, 3, 2, 4), $read, $row_of, 2);
	$rows->rewind();

	pg_assert_same(array(array(5, 1)), $asked, 'only the first batch is read before the first row');

	$names = array();

	foreach ($rows as $row) {
		$names[] = $row[0];
	}

	pg_assert_same(array('p5', 'p1', 'p2', 'p4'), $names, 'the order of the ids is kept');
	pg_assert_same(array(array(5, 1), array(3, 2), array(4)), $asked);
}

function test_grown_large_product_export_counts_without_reading()
{
	pg_assert_same(7, pg_products_export_count(array('count' => 7, 'rows' => null)));
	pg_assert_same(2, pg_products_export_count(array('rows' => array(array('a'), array('b')))));
	pg_assert_contains('pg_products_export_count(', site_grown_large_hunt_source('export_products.php'));
	pg_assert_contains('pg_products_export_count(', site_grown_large_hunt_source('view_products.php'));
}

function test_grown_large_vat_report_reads_a_month_at_a_time()
{
	require_once PG_FUNCTIONS_DIR . '/includes/erp/profit.php';
	require_once PG_FUNCTIONS_DIR . '/includes/erp/vat_report.php';

	pg_assert_same(array(
		array('2025-12-10', '2025-12-31'),
		array('2026-01-01', '2026-01-31'),
		array('2026-02-01', '2026-02-28'),
		array('2026-03-01', '2026-03-05'),
	), erp_vat_month_parts('2025-12-10', '2026-03-05'));
	pg_assert_same(array(array('2026-02-03', '2026-02-04')), erp_vat_month_parts('2026-02-03', '2026-02-04'));
	pg_assert_same(array(array('', '')), erp_vat_month_parts('', ''), 'a period without months is read whole');

	$source = site_grown_large_hunt_source('includes/erp/vat_report.php');
	pg_assert_same(false, strpos($source, 'erp_accountant_documents($from, $to)'), 'the whole period is not read at once');
	pg_assert_contains('unset($documents, $lines);', $source);
}

function test_grown_large_oss_report_reads_the_lines_of_many_orders_at_once()
{
	$source = site_grown_large_hunt_source('includes/fn/tax_oss_report.php');
	$body = substr($source, strpos($source, 'function pg_oss_report_read('));

	pg_assert_contains('array_chunk($orders, 500)', $body);
	pg_assert_contains('foreach ($batch as $order)', $body);
	pg_assert_contains('WHERE order_items.order_id IN (', $body);
	pg_assert_same(false, strpos($body, "WHERE order_items.order_id = '"), 'no query an order');
}

function test_grown_large_refused_selection_says_how_many_rows_one_action_takes()
{
	foreach (array('edit_products.php', 'edit_contacts.php', 'edit_pages.php', 'delete_submitted_forms.php') as $file) {
		$source = site_grown_large_hunt_source($file);
		$at = strpos($source, "output_error(lang('Too many ");

		pg_assert_true($at !== false, $file);
		pg_assert_contains('pg_bulk_result_limit_text()', substr($source, $at, 200), $file);
	}
}

function test_grown_large_profit_reads_the_orders_of_a_year_in_batches()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

	$asked = array();
	$read = function ($batch) use (&$asked) {
		$asked[] = count($batch);
		$found = array();

		// The database gives them in its own order, and 7 was deleted.
		foreach (array_reverse($batch) as $id) {
			if ($id !== 7) {
				$found[$id] = array('order' => array('id' => (string) $id), 'items' => array(array('price' => $id * 3)));
			}
		}

		return $found;
	};
	$ids = range(1203, 1);

	$once = iterator_to_array(erp_profit_order_batches($ids, $read, 5000), false);
	$parts = iterator_to_array(erp_profit_order_batches($ids, $read), false);

	pg_assert_same(array(1203, 500, 500, 203), $asked, 'one read, then batches with a short last one');
	pg_assert_same($once, $parts, 'the same orders in the same order');
	pg_assert_same(1202, count($parts), 'the deleted order is left out');
	pg_assert_same('1203', $parts[0]['order']['id']);
	pg_assert_same(array(), iterator_to_array(erp_profit_order_batches(array(), $read), false), 'no orders');
	pg_assert_contains('erp_profit_order_batches($ids, $read)', site_grown_large_hunt_source('includes/erp/profit.php'));
}
