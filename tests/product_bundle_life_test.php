<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a sold bundle says of itself after the shop changed or
 * deleted it: a cancel gives the components back, the ERP invoice moves
 * them, the profit report costs what was sold, View Order names it, Pack and
 * the pick list name a component deleted since, and the digest counts the
 * pieces sold inside bundles.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_sheet_ahead.php');

function product_bundle_life_test_db()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	return $db;
}

// Product 81 was a bundle and is deleted; 90 a plain product, deleted too.
function test_product_bundle_life_put_back_reads_a_deleted_bundle()
{
	$db = product_bundle_life_test_db();
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, inventory INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, saved_for_later INT)');
	$db->exec('INSERT INTO products VALUES (76, 1)');
	$db->exec('INSERT INTO order_items VALUES (1, 4, 81, 0), (2, 4, 76, 0), (3, 5, 76, 0), (4, 4, 76, 1), (5, 6, 90, 0)');

	$read = function ($orders) use ($db) {
		return $db->query('SELECT order_items.id, products.inventory ' . pg_stock_put_back_lines_sql($orders, ' AND (order_items.saved_for_later = 0)') . ' ORDER BY order_items.id')->fetchAll(PDO::FETCH_KEY_PAIR);
	};

	$rows = $read(array(4));
	pg_assert_same(array(1, 2), array_keys($rows), 'the deleted bundle\'s line is read, the saved line and the other order\'s are not');
	pg_assert_same(null, $rows[1], 'with no product to put its own stock on');
	pg_assert_same(array(1, 2, 5), array_keys($read(array('4', '6'))), 'several orders');

	// Both the cancel and the count shown before it read these lines.
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/stock_sales.php');
	pg_assert_same(3, substr_count($source, 'pg_stock_put_back_lines_sql('), 'the function and its two readers');
	pg_assert_same(0, pg_order_stock_put_back_preview(array(array('inventory' => pg_stock_row_moves_stock(null, null) ? '1' : '0', 'stock_taken' => 2, 'asked' => 2))), 'a deleted plain product gives nothing');
}

function test_product_bundle_life_invoice_moves_a_deleted_bundle()
{
	$db = product_bundle_life_test_db();
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, inventory INT, bundle INT)');
	$db->exec('CREATE TABLE erp_invoice_items (id INTEGER PRIMARY KEY, invoice_id INT, product_id INT, quantity REAL, line_total INT, discount_amount INT, line_no INT)');
	$db->exec('CREATE TABLE erp_invoice_item_components (id INTEGER PRIMARY KEY, line_id INT, product_id INT, quantity INT)');
	$db->exec('INSERT INTO products VALUES (76, 1, 0)');
	$db->exec('INSERT INTO erp_invoice_items VALUES (1, 3, 81, 2, 100, 0, 1), (2, 3, 76, 1, 100, 0, 2), (3, 3, 90, 1, 100, 0, 3), (4, 3, 0, 1, 100, 0, 4)');
	$db->exec('INSERT INTO erp_invoice_item_components VALUES (1, 1, 76, 1)');

	$read = function ($bundles) use ($db) {
		return array_map('intval', $db->query(erp_stock_invoice_lines_sql(3, $bundles))->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(1, 2), $read(true), 'the deleted bundle by its kept components, a deleted plain product not');
	pg_assert_same(array(2), $read(false), 'before the bundle tables');
}

function test_product_bundle_life_profit_costs_what_was_sold()
{
	$costs = array(11 => 100, 12 => 700);
	$unit_of = function ($id) use ($costs) {
		// The bundle, as it stands today, costs 9999.
		return ($id === 81) ? 9999 : ($costs[$id] ?? null);
	};

	pg_assert_same(900, erp_profit_line_unit(81, array(array('product_id' => 11, 'quantity' => 2), array('product_id' => 12, 'quantity' => 1)), $unit_of), 'the line\'s own components');
	pg_assert_same(null, erp_profit_line_unit(81, array(array('product_id' => 13, 'quantity' => 1)), $unit_of), 'a component without a cost leaves none');
	pg_assert_same(9999, erp_profit_line_unit(81, array(), $unit_of), 'a line that kept none: the bundle today');
	pg_assert_same(700, erp_profit_line_unit(12, array(), $unit_of), 'a plain line');
	pg_assert_contains('$holds = $contents[(int) $line[\'id\']] ??', file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/profit.php'), 'its own components first');
	pg_assert_contains('erp_profit_line_unit($product_id, $holds,', file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/profit.php'), 'the report asks it');
}

function test_product_bundle_life_view_order_names_the_contents()
{
	$parts = array(
		array('quantity' => 1, 'catalog_id' => 76, 'code' => 'OIL', 'short_description' => 'Olive <b>oil</b>', 'stock_taken' => 1, 'stock_tracked' => 1),
		array('quantity' => 3, 'catalog_id' => 79, 'code' => 'N&S', 'short_description' => '', 'stock_taken' => 6, 'stock_tracked' => 1),
		array('quantity' => 1, 'catalog_id' => null, 'code' => null, 'short_description' => null, 'stock_taken' => 0, 'stock_tracked' => null),
	);

	$short = pg_order_view_stock_taken_fact(1, 2);
	pg_assert_same(h(lang('Contents')) . ': 2 × Olive oil (OIL) (' . $short . '), 6 × N&amp;S, 2 × ' . h(lang('A removed product')), pg_order_view_contents_fact($parts, 2), 'whole line, a short part says so');
	pg_assert_true(strpos(pg_order_view_contents_fact($parts, 2, false), $short) === false, 'a cancelled order: no stock note');
	pg_assert_same('', pg_order_view_contents_fact(array(), 2), 'not a bundle');

	pg_assert_same(2, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php'), 'pg_order_view_contents_fact($lines_read['), 'both kinds of line');
	pg_assert_same(2, substr_count(file_get_contents(PG_FUNCTIONS_DIR . '/print_order.php'), 'pg_order_view_contents_fact($lines_read['), 'the printed order too');
}

function test_product_bundle_life_pick_and_pack_name_a_deleted_part()
{
	$gone = array('catalog_id' => null, 'code' => null, 'short_description' => null, 'product_name' => '');
	pg_assert_same(array('name' => lang('A removed product'), 'code' => ''), pg_pick_line_names($gone), 'a deleted component');
	pg_assert_same(array('name' => 'Tea', 'code' => ''), pg_pick_line_names(array('short_description' => 'Tea') + $gone), 'a deleted component sold with its name');
	pg_assert_same(array('name' => 'MUG', 'code' => 'MUG'), pg_pick_line_names(array('product_name' => 'MUG') + $gone), 'a deleted plain product: the line\'s own name');
	pg_assert_same(array('name' => 'Blue mug', 'code' => 'MUG'), pg_pick_line_names(array('catalog_id' => 7, 'code' => 'MUG', 'short_description' => 'Blue mug', 'product_name' => 'OLD')), 'the product today');
	pg_assert_same(array('name' => 'OLD', 'code' => 'MUG'), pg_pick_line_names(array('catalog_id' => 7, 'code' => 'MUG', 'short_description' => '', 'product_name' => 'OLD')), 'no description');

	foreach (array('pack.php', 'pick_waves.php') as $file) {
		pg_assert_contains('pg_pick_line_names($item)', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $file);
	}
}

function test_product_bundle_life_digest_counts_pieces_sold_in_bundles()
{
	$now = mktime(10, 0, 0, 12, 21, 2026);
	$db = product_bundle_life_test_db();
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, enabled INT, inventory INT, inventory_quantity INT, recycled INT)');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, cancelled_at INT, order_date INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, quantity INT)');
	$db->exec('CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_item_id INT, product_id INT, quantity INT)');
	$db->exec("INSERT INTO orders VALUES (1, 'complete', NULL, " . ($now - 86400) . "), (2, 'complete', 5, " . ($now - 86400) . "), (3, 'complete', NULL, " . ($now - 40 * 86400) . ')');
	// 4 alone and 20 × 3 in bundles: 64 sold, 14 left are 6.6 days.
	$db->exec("INSERT INTO products VALUES (79, 'Nuts', 1, 1, 14, 0), (80, 'Oil', 1, 1, 14, 0)");
	$db->exec('INSERT INTO order_items VALUES (1, 1, 79, 4), (2, 1, 81, 20), (3, 2, 81, 90), (4, 3, 81, 90)');
	$db->exec('INSERT INTO order_item_components VALUES (1, 2, 79, 3), (2, 3, 80, 3), (3, 4, 80, 3)');

	$sql = ws_digest_sheet_stock_sql($now, true, true, true);
	$rows = $db->query($sql['rows'])->fetchAll(PDO::FETCH_ASSOC);
	pg_assert_same(array(array(79, 64)), array_map(function ($row) { return array((int) $row['id'], (int) $row['sold']); }, $rows), 'the pieces in bundles count, a cancelled or an old order\'s do not');
	pg_assert_same(1, (int) $db->query($sql['count'])->fetchColumn(), 'and in the count');
	pg_assert_same(array(), $db->query(ws_digest_sheet_stock_sql($now, true, true)['rows'])->fetchAll(PDO::FETCH_ASSOC), 'before the bundle tables: the lines alone');
}

// The shop swapped a shade in the set after order 4 was sent: a set sent
// again for it holds what order 4 was sold with.
function test_product_bundle_life_sent_again_as_it_was_sold()
{
	$db = product_bundle_life_test_db();
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT, price INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT)');
	$db->exec('CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_item_id INT, product_id INT, quantity INT, product_title TEXT)');
	$db->exec("INSERT INTO products VALUES (11, 'LIP-1', 'Rose', 1999), (12, 'LIP-2', 'Plum', 1999), (13, 'LIP-9', 'Coral', 1999)");
	$db->exec('INSERT INTO order_items VALUES (1, 4, 81), (2, 4, 81), (3, 4, 82), (4, 5, 81)');
	$db->exec("INSERT INTO order_item_components VALUES (1, 1, 11, 1, 'Old rose'), (2, 1, 14, 2, 'Nude'), (3, 2, 11, 1, 'Old rose'), (4, 2, 14, 2, 'Nude'), (5, 3, 12, 1, 'Plum'), (6, 4, 13, 1, 'Coral')");

	$read = function ($order_id, $bundle_id, $titled = true) use ($db) {
		return array_map(function ($row) {
			return $row['product_id'] . ' x' . $row['quantity'] . ' ' . $row['short_description'];
		}, $db->query(pg_bundle_sold_items_sql($order_id, $bundle_id, $titled))->fetchAll(PDO::FETCH_ASSOC));
	};

	pg_assert_same(array('11 x1 Old rose', '14 x2 Nude'), $read(4, 81), 'one set of the order, a part deleted since with it');
	pg_assert_same(array('12 x1 Plum'), $read(4, 82), 'another set of the same order');
	pg_assert_same(array('11 x1 Rose', '14 x2 '), $read(4, 81, false), 'before the names were kept');
	pg_assert_same(array(), $read(6, 81), 'an order that kept none');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/bundles.php');
	$take = (int) strpos($source, 'function pg_bundle_take_stock(');
	pg_assert_contains('foreach (pg_bundle_items_to_send($order, $bundle_id) as $component)', substr($source, $take, 4000), 'every sale asks it');
	pg_assert_contains("', orders.follows_order_id, orders.follows_kind'", substr($source, $take, 1200));
	pg_assert_contains('!pg_order_gave($order)', substr($source, (int) strpos($source, 'function pg_bundle_items_to_send('), 900), 'an exchange is a new sale: the set of today');
}
