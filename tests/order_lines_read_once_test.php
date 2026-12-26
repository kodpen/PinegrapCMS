<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * View Order, the printed order and the packing slip read the bundles'
 * components, the gift cards and the product forms of an order's lines once
 * for all lines (includes/fn/order_view.php): each line gets what a read of
 * that line alone gives. Runs on SQLite.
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
require_once(__DIR__ . '/helpers/sqlite.php');

class PgTestOrderLinesRead
{
	public static $pdo;
	public static $queries = array();

	public static function rows($sql)
	{
		self::$queries[] = $sql;

		return self::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	}

	public static function load()
	{
		self::$queries = array();

		if (self::$pdo) {
			return;
		}

		self::$pdo = pg_test_sqlite();
		self::$pdo->exec("
			CREATE TABLE order_items (id INTEGER, order_id INTEGER);
			CREATE TABLE form_data (order_item_id INTEGER, quantity_number INTEGER);
			CREATE TABLE order_item_gift_cards (order_item_id INTEGER, quantity_number INTEGER);
			CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT, image_name TEXT, inventory INTEGER);
			CREATE TABLE order_item_components (id INTEGER, order_item_id INTEGER, product_id INTEGER, quantity INTEGER, stock_taken INTEGER);
			INSERT INTO order_items VALUES (1, 9), (2, 9), (3, 9), (4, 9), (5, 8);
			INSERT INTO form_data VALUES (1, 1), (1, 3), (1, 2), (5, 7), (0, 4);
			INSERT INTO order_item_gift_cards VALUES (2, 1), (2, 2), (5, 6);
			INSERT INTO products VALUES (70, 'CUP', 'Cup', '', 1), (71, 'BOX', 'Box', '', 1);
			INSERT INTO order_item_components VALUES (3, 3, 71, 2, 1), (1, 3, 70, 1, 2), (2, 4, 72, 1, 0), (4, 5, 70, 5, 5);");
		$code = 'namespace PgTestOrderLinesRun;
			function db_items($sql) { return \PgTestOrderLinesRead::rows($sql); }
			function db_values($sql) { return array_column(\PgTestOrderLinesRead::rows($sql), "id"); }
			function pg_schema_has($table, $column = "") { return true; }
			';

		foreach (array('pg_order_view_lines_read', 'pg_order_view_line_pieces', 'pg_pick_pack_bundle_components') as $function) {
			$code .= pg_test_function_source($function);
		}

		eval($code);
	}
}

function test_order_lines_read_once_as_each_line_alone()
{
	PgTestOrderLinesRead::load();
	$read = PgTestOrderLinesRun\pg_order_view_lines_read(9);
	pg_assert_same(4, count(PgTestOrderLinesRead::$queries), 'the lines, then one read of each kind');

	foreach (array(1, 2, 3, 4) as $id) {
		$forms = PgTestOrderLinesRead::rows("SELECT MAX(quantity_number) AS n FROM form_data WHERE order_item_id = '" . $id . "'")[0]['n'];
		$cards = PgTestOrderLinesRead::rows("SELECT MAX(quantity_number) AS n FROM order_item_gift_cards WHERE order_item_id = '" . $id . "'")[0]['n'];
		pg_assert_same((int) $forms, (int) ($read['forms'][$id] ?? 0), 'forms of line ' . $id);
		pg_assert_same((int) $cards, (int) ($read['gift_cards'][$id] ?? 0), 'gift cards of line ' . $id);
		pg_assert_same(PgTestOrderLinesRun\pg_pick_pack_bundle_components(array($id))[$id] ?? array(), $read['components'][$id] ?? array(), 'components of line ' . $id);
	}

	pg_assert_same(array(70, 71), array_map('intval', array_column($read['components'][3], 'product_id')), 'in the order they were stored');
	pg_assert_false(isset($read['forms'][5]) || isset($read['components'][5]), 'another order is not read');
}

function test_order_lines_read_once_nothing_to_read()
{
	PgTestOrderLinesRead::load();
	pg_assert_same(array('components' => array(), 'gift_cards' => array(), 'forms' => array()), PgTestOrderLinesRun\pg_order_view_lines_read(77));
	PgTestOrderLinesRead::$queries = array();
	pg_assert_same(array(), PgTestOrderLinesRun\pg_order_view_line_pieces('form_data', array(0)), 'answers of no line are nobody\'s');
	pg_assert_same(array(), PgTestOrderLinesRun\pg_order_view_line_pieces('orders', array(1)));
	pg_assert_same(array(), PgTestOrderLinesRead::$queries);
}

function test_order_lines_read_once_by_the_screens()
{
	foreach (array('view_order.php', 'print_order.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(1, substr_count($source, 'pg_order_view_lines_read($id)'), $file);
		pg_assert_same(0, substr_count($source, 'SELECT MAX(quantity_number)'), $file . ' asks no line alone');
	}
}
