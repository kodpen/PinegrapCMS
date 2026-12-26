<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the kept rows of pg_stock_locations()
 * (includes/fn/stock_locations.php): one query however many lines ask, the
 * same rows as a query of its own gives, dropped by every write of a
 * location, read again after a second and by the writer of stock.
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

// The modules' functions in a namespace of their own over an SQLite database
// and a clock the test moves.
class PgTestStockKept
{
	public static $db;
	public static $queries = array();
	public static $clock = 1000.0;

	public static function start()
	{
		self::load();
		self::$db = new PDO('sqlite::memory:');
		self::$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		self::$db->exec("CREATE TABLE stock_locations (id INTEGER PRIMARY KEY, name TEXT, address TEXT DEFAULT '', enabled INT DEFAULT 1, is_default INT DEFAULT 0,
			sort_order INT DEFAULT 1, closed_to_sale INT DEFAULT 0, created_at INT DEFAULT 0, updated_at INT DEFAULT 0)");
		self::$db->exec('CREATE TABLE product_stock (product_id INT, location_id INT, quantity INT, updated_at INT, PRIMARY KEY (product_id, location_id))');
		self::$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, inventory INT, inventory_quantity INT)');
		self::$db->exec("INSERT INTO stock_locations (id, name, enabled, is_default, sort_order) VALUES (1, 'Shop', 1, 0, 1), (2, 'Warehouse', 1, 1, 9), (3, 'Attic', 0, 0, 2), (4, 'Van', 1, 0, 1)");
		self::$db->exec('INSERT INTO products VALUES (7, 1, 5)');
		self::$db->exec('INSERT INTO product_stock VALUES (7, 1, 2, 0), (7, 2, 3, 0)');
		PgTestStockKeptRun\pg_stock_has_locations(true);
		self::$queries = array();
	}

	public static function run($sql, $values = array())
	{
		if (preg_match('/^\s*(START TRANSACTION|COMMIT|ROLLBACK)/', $sql)) {
			return self::$db->query('SELECT 1');
		}

		self::$queries[] = $sql;
		$sql = str_replace(array('IF(', 'INSERT IGNORE'), array('IIF(', 'INSERT OR IGNORE'), $sql);
		$statement = self::$db->prepare(preg_replace('/ (LOCK IN SHARE MODE|FOR UPDATE)\s*$/', '', $sql));
		$statement->execute($values);

		return $statement;
	}

	// How often the list was read since the last time this was asked.
	public static function reads()
	{
		$reads = count(preg_grep('/SELECT id, name, address.*FROM stock_locations/s', self::$queries));
		self::$queries = array();

		return $reads;
	}

	// What a query of its own answers, as a request that keeps nothing reads.
	public static function stored($enabled_only = false)
	{
		return self::$db->query('SELECT id, name, address, enabled, is_default, sort_order, closed_to_sale FROM stock_locations '
			. ($enabled_only ? "WHERE enabled = '1' " : '') . 'ORDER BY is_default DESC, sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
	}

	// Both ways of asking answer what is stored.
	public static function same($message)
	{
		pg_assert_same(self::stored(), PgTestStockKeptRun\pg_stock_locations(), $message);
		pg_assert_same(self::stored(true), PgTestStockKeptRun\pg_stock_locations(true), $message . ', the ones that are on');
	}

	private static function load()
	{
		static $loaded = false;

		if ($loaded) {
			return;
		}

		$loaded = true;
		$code = 'namespace PgTestStockKeptRun;
			const PG_STOCK_LOCATIONS_KEEP_SECONDS = ' . (defined('PG_STOCK_LOCATIONS_KEEP_SECONDS') ? PG_STOCK_LOCATIONS_KEEP_SECONDS : 1) . ';
			class db { public static $con; }
			function microtime($float) { return \PgTestStockKept::$clock; }
			function db($sql) { return \PgTestStockKept::run($sql); }
			function db_q($sql, $values = array()) { return \PgTestStockKept::run($sql, $values); }
			function db_items($sql) { return \PgTestStockKept::run($sql)->fetchAll(\PDO::FETCH_ASSOC); }
			function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
			function db_values($sql) { return \PgTestStockKept::run($sql)->fetchAll(\PDO::FETCH_COLUMN); }
			function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
			function mysqli_insert_id($con) { return (int) \PgTestStockKept::$db->lastInsertId(); }
			function mysqli_fetch_assoc($result) { return $result->fetch(\PDO::FETCH_ASSOC); }
			function pg_stock_ready() { return true; }
			function pg_stock_closed_ready() { return true; }
			function pg_bundles_ready() { return false; }
			function pg_stock_location_methods() { return array(); }
			function pg_stock_web_asked() {}
			function pg_stock_web_places_changed() {}
			function pg_stock_closed_serve_waiting() {}
			function pg_stock_closed_refresh_bundles() {}
			function pg_stock_closed_announce() {}
			function pg_config_text_save() { return true; }
			function pg_stock_recount() { return true; }
			';

		foreach (array('pg_stock_locations', 'pg_stock_locations_kept', 'pg_stock_locations_forget', 'pg_stock_has_locations', 'pg_stock_default_location',
			'pg_stock_location_add', 'pg_stock_locations_save', 'pg_stock_location_set_closed', 'pg_stock_closed_hold', 'pg_stock_change', 'pg_stock_set',
			'pg_stock_seed_product') as $function) {
			$code .= function_exists($function) ? pg_test_function_source($function) : '';
		}

		eval($code);
	}
}

function test_stock_locations_read_once_for_forty_lines()
{
	PgTestStockKept::start();

	for ($line = 0; $line < 40; $line++) {
		PgTestStockKeptRun\pg_stock_locations();
		PgTestStockKeptRun\pg_stock_locations(true);
		pg_assert_same(2, PgTestStockKeptRun\pg_stock_default_location());
	}

	pg_assert_same(1, PgTestStockKept::reads(), 'one query, however many lines ask');
	PgTestStockKept::same('the rows as they are stored');
	pg_assert_same(array(2, 1, 4), array_map('intval', array_column(PgTestStockKeptRun\pg_stock_locations(true), 'id')), 'the default first, no hole in the keys');
	pg_assert_same(array(0, 1, 2), array_keys(PgTestStockKeptRun\pg_stock_locations(true)));
}

function test_stock_locations_read_once_dropped_by_every_write()
{
	PgTestStockKept::start();
	$plan = array('closed' => array(), 'updates' => array(), 'default' => 0, 'add' => null);
	$row = array('name' => 'Corner shop', 'address' => 'High Street 1', 'enabled' => 1, 'sort_order' => 1);

	PgTestStockKept::same('before');
	pg_assert_true(PgTestStockKeptRun\pg_stock_location_add('Depot')['ok']);
	PgTestStockKept::same('a location made');
	pg_assert_same(5, count(PgTestStockKeptRun\pg_stock_locations()));

	PgTestStockKeptRun\pg_stock_locations_save(array('updates' => array(1 => $row)) + $plan);
	PgTestStockKept::same('renamed');
	pg_assert_true(in_array('Corner shop', array_column(PgTestStockKeptRun\pg_stock_locations(), 'name'), true));

	PgTestStockKeptRun\pg_stock_locations_save(array('updates' => array(1 => array('enabled' => 0) + $row)) + $plan);
	PgTestStockKept::same('turned off');

	PgTestStockKeptRun\pg_stock_locations_save(array('default' => 4) + $plan);
	PgTestStockKept::same('another default');
	pg_assert_same(4, PgTestStockKeptRun\pg_stock_default_location());

	foreach (array(true, false) as $closed) {
		pg_assert_true(PgTestStockKeptRun\pg_stock_location_set_closed(1, $closed)['changed']);
		PgTestStockKept::same($closed ? 'closed to sale' : 'opened');
	}

	// No screen deletes one; what does so drops the rows itself.
	PgTestStockKept::$db->exec('DELETE FROM stock_locations WHERE id = 5');
	PgTestStockKeptRun\pg_stock_locations_forget();
	PgTestStockKept::same('deleted');
}

// Another request's change is seen after a second at the latest, and at once
// by the writer of stock.
function test_stock_locations_read_once_lives_a_second()
{
	PgTestStockKept::start();
	PgTestStockKeptRun\pg_stock_locations();
	PgTestStockKept::$db->exec("UPDATE stock_locations SET name = 'Hall' WHERE id = 1");
	PgTestStockKept::$clock += 0.9;
	PgTestStockKeptRun\pg_stock_locations();
	pg_assert_same(1, PgTestStockKept::reads(), 'within the second');

	PgTestStockKept::$clock += 0.1;
	PgTestStockKept::same('after a second');
	pg_assert_same(1, PgTestStockKept::reads());

	PgTestStockKept::$db->exec("UPDATE stock_locations SET name = 'Yard' WHERE id = 1");
	PgTestStockKept::$clock -= 3600;
	PgTestStockKept::same('a clock set back');

	PgTestStockKept::$db->exec('DELETE FROM stock_locations WHERE id = 1');
	pg_assert_same('location', PgTestStockKeptRun\pg_stock_change(7, 1, 1, 'panel')['error'], 'the writer finds the location gone');
	PgTestStockKept::same('and what it read is kept');
}

function test_stock_locations_read_once_no_rows_are_not_kept()
{
	PgTestStockKept::start();
	PgTestStockKept::$db->exec('DELETE FROM stock_locations');
	pg_assert_same(array(), PgTestStockKeptRun\pg_stock_locations());
	pg_assert_same(array(), PgTestStockKeptRun\pg_stock_locations());
	pg_assert_same(2, PgTestStockKept::reads(), 'a failed read answers nothing too');
}

// Whatever file writes the table drops the rows after it.
function test_stock_locations_read_once_every_writer_drops()
{
	$writers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (($file->getExtension() !== 'php') || strpos($file->getPathname(), DIRECTORY_SEPARATOR . 'languages' . DIRECTORY_SEPARATOR)) {
			continue;
		}

		$source = file_get_contents($file->getPathname());

		if (preg_match('/(UPDATE|INTO|DELETE FROM|TRUNCATE( TABLE)?)\s+`?stock_locations\b/i', $source)) {
			$writers[$file->getFilename()] = (bool) preg_match('/pg_stock_locations_forget\(\)|pg_stock_has_locations\(true\)/', $source);
		}
	}

	ksort($writers);
	pg_assert_same(array('stock_locations.php' => true, 'stock_locations_closed.php' => true, 'stock_moves.php' => true), $writers);
}
