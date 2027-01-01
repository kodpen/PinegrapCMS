<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ERP > Stock and cost read a batch at a time
 * (includes/fn/erp_stock_list.php): who gets the list, its place among the
 * server lists, that the database adds up the stock value to the same cent
 * as the products' own arithmetic does, and what each column sorts and is
 * searched by.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

foreach (array('BASE_CURRENCY_SYMBOL' => '$', 'DATE_FORMAT' => 'month_day', 'TIME_FORMAT' => 'twelve_hours') as $erp_stock_list_name => $erp_stock_list_value) {
	if (!defined($erp_stock_list_name)) {
		define($erp_stock_list_name, $erp_stock_list_value);
	}
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_stock_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_levels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');
require_once(__DIR__ . '/helpers/sqlite.php');

/**
 * Costed products: id => tracked, count, average cost, bundle, units closed
 * to sale, a supplier's count, the average in millionths. 9 has no cost at all, 4 one of zero.
 */
function erp_stock_list_test_products()
{
	return array(
		1 => array(1, 3, 3315, 0, 0, false),
		2 => array(1, 7, 1049, 0, 2, false),
		3 => array(0, 50, 9999, 0, 0, false),
		4 => array(1, 12, 0, 0, 1, false),
		5 => array(1, 1234, 250001, 0, 0, true),
		6 => array(1, 0, 777, 0, 5, false),
		7 => array(1, 4, 8888, 1, 0, false),
		8 => array(1, 1, 50, 0, 1, false),
		9 => array(1, 90, null, 0, 0, false),
		10 => array(1, 6, 4330, 0, 3, true),
		// Costs of 0.0085, 0.004 and 33.3333, and a fine one out of date.
		11 => array(1, 10000, 1, 0, 9, false, 8500),
		12 => array(1, 1000, 0, 0, 1, false, 4000),
		13 => array(1, 7, 3333, 0, 2, false, 33333300),
		14 => array(1, 3, 500, 0, 0, false, 8500),
	);
}

/** The products in a database, with the closed location 3. */
function erp_stock_list_test_db()
{
	$db = pg_test_sqlite();
	$db->exec('CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT, inventory INTEGER, inventory_quantity INTEGER, bundle INTEGER)');
	$db->exec('CREATE TABLE erp_product_costs (product_id INTEGER, avg_cost INTEGER, avg_cost_fine INTEGER, last_cost INTEGER, last_cost_date TEXT)');
	$db->exec('CREATE TABLE product_stock (product_id INTEGER, location_id INTEGER, quantity INTEGER)');
	$db->exec('CREATE TABLE held (product_id INTEGER)');

	foreach (erp_stock_list_test_products() as $id => $row) {
		$db->exec('INSERT INTO products VALUES (' . $id . ", 'P" . $id . "', '', " . $row[0] . ', ' . $row[1] . ', ' . $row[3] . ')');
		$db->exec('INSERT INTO product_stock VALUES (' . $id . ', 1, ' . $row[1] . '), (' . $id . ', 3, ' . $row[4] . ')');

		if ($row[2] !== null) {
			$db->exec('INSERT INTO erp_product_costs VALUES (' . $id . ', ' . $row[2] . ', ' . ($row[6] ?? 0) . ", 0, '0000-00-00')");
		}

		if ($row[5]) {
			$db->exec('INSERT INTO held VALUES (' . $id . ')');
		}
	}

	return $db;
}

/** The rows as erp_stock_costed_products() gives them. */
function erp_stock_list_test_rows($closed)
{
	$rows = array();

	foreach (erp_stock_list_test_products() as $id => $row) {
		if (($row[2] !== null) && ($row[3] === 0)) {
			$rows[$id] = array('product_id' => $id, 'inventory' => $row[0], 'inventory_quantity' => $row[1], 'avg_cost' => $row[2], 'avg_cost_fine' => $row[6] ?? 0, 'closed_quantity' => ($closed && ($row[0] === 1)) ? $row[4] : 0, 'supplier_held' => $row[5]);
		}
	}

	return $rows;
}

/** pg_stock_cost_sql('avg_cost', 'c') on a site that has the fine columns. */
function erp_stock_list_test_average()
{
	return '(CASE WHEN c.avg_cost_fine <> 0 AND ROUND(c.avg_cost_fine / 10000.0) = c.avg_cost THEN c.avg_cost_fine / 10000.0 ELSE c.avg_cost END)';
}

function erp_stock_list_test_costs()
{
	return array('avg_cost' => 'c.avg_cost', 'last_cost' => 'c.last_cost');
}

function erp_stock_list_test_held()
{
	return 'EXISTS (SELECT 1 FROM held WHERE held.product_id = c.product_id)';
}

function erp_stock_list_test_own()
{
	return '(CASE WHEN ' . erp_stock_list_test_held() . ' THEN 0 ELSE p.inventory_quantity END)';
}

function erp_stock_list_test_closed_from()
{
	return pg_stock_closed_from_sql(array(array('id' => 1, 'enabled' => 1, 'closed_to_sale' => 0), array('id' => 3, 'enabled' => 1, 'closed_to_sale' => 1)));
}

function test_erp_stock_list_is_a_server_list_behind_the_erp_right()
{
	pg_assert_same('pg_erp_stock_list_source', pg_list_table_definition('erp_stock')['source'] ?? null);
	pg_assert_true(is_file(PG_FUNCTIONS_DIR . '/' . (pg_list_table_definition('erp_stock')['file'] ?? '-')));

	foreach (array(false, array('id' => 5), array('id' => 5, 'role' => 3, 'manage_ecommerce' => true, 'manage_erp' => false)) as $user) {
		pg_assert_same(null, pg_erp_stock_list_source($user, array()), 'no list for ' . json_encode($user));
	}

	pg_assert_same('supplier', pg_erp_stock_list_show('supplier'));

	foreach (array('', null, array('supplier'), "supplier' OR 1=1") as $value) {
		pg_assert_same('', pg_erp_stock_list_show($value));
	}
}

// The value under the list: one query over all products against the sum the
// screen made row by row, on a site with a closed location and without one.
function test_erp_stock_list_value_is_the_sum_of_every_product_to_the_cent()
{
	$db = erp_stock_list_test_db();

	foreach (array('' => false, erp_stock_list_test_closed_from() => true) as $closed_from => $closed) {
		$rows = erp_stock_list_test_rows($closed);
		$total = 0;
		$shut = 0;

		foreach ($rows as $row) {
			$worth = erp_stock_worth($row);
			$total += $worth['total'];
			$shut += $worth['closed'];
		}

		$row = $db->query(pg_erp_stock_list_figures_sql(pg_erp_stock_list_tables(true), erp_stock_list_test_average(), erp_stock_list_test_held(), erp_stock_list_test_own(), $closed_from))->fetch(PDO::FETCH_ASSOC);

		pg_assert_same(count($rows), (int) $row['products'], 'a product without a cost and a bundle are not counted');
		pg_assert_same(2, (int) $row['supplier']);
		pg_assert_same((int) array_sum(array_column($rows, 'closed_quantity')), (int) $row['closed_units']);
		pg_assert_same($total, (int) $row['total'], 'the value');
		pg_assert_same($shut, (int) $row['closed'], 'the part closed to sale');
		pg_assert_true($total > 0);
	}
}

// Each row is made whole on its own, the total only once: in a currency
// without decimals the two differ, and the total is the exact sum's.
function test_erp_stock_list_row_values_are_whole_and_the_total_is_of_the_exact_sum()
{
	$db = erp_stock_list_test_db();
	$rows = erp_stock_list_test_rows(true);
	$closed = pg_stock_closed_units_sql(erp_stock_list_test_closed_from(), 'c.product_id');

	foreach (array(1, 100) as $unit) {
		$sql = pg_erp_stock_list_worth_sql(erp_stock_list_test_average(), erp_stock_list_test_own(), $closed, $unit);
		$tables = pg_erp_stock_list_tables(true);
		$answer = $db->query('SELECT c.product_id, ' . $sql['total'] . ' AS total, ' . $sql['closed'] . ' AS closed, ' . $sql['sale'] . ' AS sale, ' . $sql['closed_units'] . ' AS units FROM ' . $tables['from'] . ' WHERE ' . $tables['where']);
		$seen = 0;
		$exact = 0;
		$whole = 0;

		foreach ($answer->fetchAll(PDO::FETCH_ASSOC) as $row) {
			$own = erp_stock_worth($rows[(int) $row['product_id']]);
			$worth = erp_stock_worth_whole($own, $unit);
			$seen++;
			$exact += $own['total'];
			$whole += $worth['total'];

			foreach (array('total' => 'total', 'closed' => 'closed', 'sale' => 'sale', 'units' => 'closed_units') as $name => $key) {
				pg_assert_same((int) $worth[$key], (int) $row[$name], 'product ' . $row['product_id'] . ', unit ' . $unit . ': ' . $name);
			}
		}

		pg_assert_same(count($rows), $seen);

		if ($unit === 100) {
			pg_assert_true($whole !== erp_stock_worth_whole(array('total' => $exact, 'closed' => 0), $unit)['total'], 'the made-up products tell the two sums apart');
		}
	}

	$body = pg_test_function_source('pg_erp_stock_list_figures');
	pg_assert_contains("\$row['closed'] ?? 0)), erp_home_unit())", $body);
}

function test_erp_stock_list_columns()
{
	$worth = pg_erp_stock_list_worth_sql('c.avg_cost', 'p.inventory_quantity', '0', 1);

	pg_assert_same(array('product', 'stock', 'avg_cost', 'last_cost', 'value'), array_keys(pg_erp_stock_list_columns($worth, erp_stock_list_test_costs(), false)));

	$columns = pg_erp_stock_list_columns($worth, erp_stock_list_test_costs(), true);
	pg_assert_same(array('product', 'stock', 'closed', 'avg_cost', 'last_cost', 'value_sale', 'value_closed', 'value'), array_keys($columns), 'what lies closed to sale has columns of its own');
	pg_assert_same(lang('Open to sale'), $columns['stock']['heading']);
	pg_assert_same(array_keys($columns), array_keys(pg_list_table_sort_columns(pg_list_table_columns($columns))), 'every column sorts');

	// The driver binds with "?": one in the list's own SQL would shift every value.
	foreach ($columns as $key => $column) {
		pg_assert_false(strpos($column['sort'], '?') !== false, $key);
	}
}

function test_erp_stock_list_rows()
{
	$row = array('product_id' => '7', 'product_name' => 'Vazo & <b>', 'product_sku' => 'V-7', 'inventory' => '1', 'inventory_quantity' => '1234', 'closed_quantity' => 2, 'avg_cost' => '333', 'last_cost' => '0', 'last_cost_date' => '0000-00-00', 'supplier_held' => false);
	$cells = pg_erp_stock_list_rows(array($row), false, 1)[0]['cells'];

	pg_assert_same(array('product', 'stock', 'avg_cost', 'last_cost', 'value'), array_keys($cells));
	pg_assert_contains('>Vazo &amp; &lt;b&gt;</a><div class="pg-text-meta font-monospace">V-7</div>', $cells['product']['html']);
	pg_assert_contains('—', $cells['last_cost']['html'], 'never bought');
	pg_assert_same((string) (333 * 1236), $cells['value']['attributes']['data-pg-sort-value']);

	$cells = pg_erp_stock_list_rows(array(array('avg_cost' => '1', 'avg_cost_fine' => '8500', 'inventory_quantity' => '9998') + $row), false, 1)[0]['cells'];
	pg_assert_contains(erp_stock_cost_text(array('avg_cost' => 1, 'avg_cost_fine' => 8500), 'avg_cost'), $cells['avg_cost']['html'], '0.0085 with its decimals');
	pg_assert_same('8500', $cells['value']['attributes']['data-pg-sort-value'], '10,000 screws at 0.0085 are 85.00');

	$cells = pg_erp_stock_list_rows(array(array('supplier_held' => true) + $row), true, 1)[0]['cells'];
	pg_assert_contains(lang('At the supplier'), $cells['stock']['html']);
	pg_assert_same((string) (333 * 2), $cells['value']['attributes']['data-pg-sort-value'], 'a supplier\'s goods are worth nothing here, the ones closed to sale are the shop\'s');

	$cells = pg_erp_stock_list_rows(array(array('inventory' => '0', 'product_name' => ' ') + $row), true, 1)[0]['cells'];
	pg_assert_contains(lang('Stock not tracked'), $cells['stock']['html']);
	pg_assert_contains('>V-7</a>', $cells['product']['html'], 'a product without a name by its code');
}

function test_erp_stock_list_search_finds_what_the_cells_show()
{
	$search = pg_erp_stock_list_search(pg_erp_stock_list_worth_sql('c.avg_cost', 'p.inventory_quantity', '0', 1), erp_stock_list_test_costs(), false, '(0 = 1)', array('symbol' => '$', 'suffix' => ''), array('decimal' => ',', 'thousands' => '.'));
	$where = function ($word) use ($search) {
		$where = pg_list_search_where(array($word), $search['columns'], $search['labels'], '');

		return pg_db_bind($where['sql'], $where['params'], 'addslashes');
	};

	pg_assert_contains("p.name LIKE '%MUG%'", $where('MUG'), 'the code under the name');
	pg_assert_false(strpos($where('MUG'), 'FORMAT(') !== false, 'no figure is written out for a word');
	pg_assert_contains('FORMAT(c.avg_cost / 100, 2)', $where('12,50'), 'a cost as it is written');
	pg_assert_contains('FORMAT(c.avg_cost / 100, ' . ERP_PRICE_DECIMALS . ')', $where('0,0085'), 'and one finer than a hundredth');
	pg_assert_contains('DATE_FORMAT(c.last_cost_date', $where('11/5/2026'), 'the day of the last purchase');
	pg_assert_contains("p.inventory IN ('0')", $where(lang('Stock not tracked')), 'the words of a product without a count');
}

function test_erp_stock_screen_takes_the_list_and_its_figures_apart()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_stock.php');

	pg_assert_contains('$figures = pg_erp_stock_list_figures();', $source, 'the value is of every product');
	pg_assert_contains('pg_list_table_page($list_source, array())', $source, 'the rows are a batch');
	pg_assert_false(strpos($source, 'erp_stock_costed_products(') !== false, 'no read of every product');
}
