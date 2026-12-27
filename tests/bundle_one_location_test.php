<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a bundle's stock on a site with stock locations: the most sets
 * that any one location open to sale can give (pg_bundle_stock_now()). The
 * pure counts; the stored figure on an SQLite copy of the tables after a
 * transfer, a location turned off, closed or opened, with what is announced;
 * the reads for a large catalogue; and the list of who reads a bundle's
 * stock.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_moves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/inventory.php');
require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_methods.php');

function bundle_one_location_test_locations($changes = array())
{
	$locations = array(
		7 => array('id' => 7, 'name' => 'Warehouse', 'enabled' => 1, 'is_default' => 1, 'closed_to_sale' => 0),
		9 => array('id' => 9, 'name' => 'Store', 'enabled' => 1, 'is_default' => 0, 'closed_to_sale' => 0),
	);

	foreach ($changes as $id => $change) {
		$locations[$id] = $change + $locations[$id];
	}

	return array_values($locations);
}

// Two mugs and a box make a set.
function bundle_one_location_test_parts($changes = array())
{
	$parts = array(
		1 => array('product_id' => '1', 'quantity' => '2', 'inventory' => '1', 'inventory_quantity' => '12', 'backorder' => '0', 'name' => 'MUG', 'short_description' => ''),
		2 => array('product_id' => '2', 'quantity' => '1', 'inventory' => '1', 'inventory_quantity' => '6', 'backorder' => '0', 'name' => 'BOX', 'short_description' => ''),
	);

	foreach ($changes as $id => $change) {
		$parts[$id] = $change + $parts[$id];
	}

	return array_values($parts);
}

function test_bundle_one_location_never_adds_two_locations_up()
{
	$sets = function ($rows, $locations = null, $parts = null) {
		return pg_bundle_stock_of_one_location($parts ?: bundle_one_location_test_parts(), ($locations === null) ? bundle_one_location_test_locations() : $locations, $rows);
	};
	$apart = array(1 => array(7 => 12, 9 => 0), 2 => array(7 => 0, 9 => 6));

	pg_assert_same(0, $sets($apart)['inventory_quantity'], 'every part of one kind elsewhere: no order can take a set');
	pg_assert_same(1, $sets($apart)['inventory'], 'and its stock is counted, so it is sold out');
	pg_assert_same(6, $sets($apart, array())['inventory_quantity'], 'without locations the totals, as before');

	$both = array(1 => array(7 => 4, 9 => 8), 2 => array(7 => 3, 9 => 3));
	pg_assert_same(3, $sets($both)['inventory_quantity'], 'the location that gives the most, not 2 + 3');
	pg_assert_same(2, $sets($both, pg_stock_web_places_of(bundle_one_location_test_locations(array(9 => array('enabled' => 0))), array(9)))['inventory_quantity'], 'one turned off gives none');
	pg_assert_same(2, $sets($both, pg_stock_web_places_of(bundle_one_location_test_locations(array(9 => array('closed_to_sale' => 1))), array(9)))['inventory_quantity'], 'nor one closed to sale');
	pg_assert_same(2, $sets($both, pg_stock_web_places_of(bundle_one_location_test_locations(), array()))['inventory_quantity'], 'nor one no web order can use');

	pg_assert_same(6, $sets(array())['inventory_quantity'], 'parts without rows stand at the default location');
	pg_assert_same(0, $sets(array(2 => array(9 => 6)))['inventory_quantity'], 'so a part elsewhere does not meet them');
}

function test_bundle_one_location_parts_as_before()
{
	$locations = bundle_one_location_test_locations();
	$rows = array(1 => array(7 => 12));

	$untracked = bundle_one_location_test_parts(array(2 => array('inventory' => '0')));
	pg_assert_same(6, pg_bundle_stock_of_one_location($untracked, $locations, $rows)['inventory_quantity'], 'a part whose stock is not tracked limits nowhere');

	$none = bundle_one_location_test_parts(array(1 => array('inventory' => '0'), 2 => array('inventory' => '0')));
	pg_assert_same(array('inventory' => 0, 'inventory_quantity' => 0, 'backorder_allowed' => true), pg_bundle_stock_of_one_location($none, $locations, $rows), 'no part tracked, no stock counted');

	$early = bundle_one_location_test_parts(array(1 => array('backorder' => '1'), 2 => array('backorder' => '1')));
	$stock = pg_bundle_stock_of_one_location($early, $locations, array(1 => array(7 => 12), 2 => array(9 => 6)));
	pg_assert_same(array(0, true), array($stock['inventory_quantity'], $stock['backorder_allowed']), 'parts sold before they come: still sold past the figure');

	pg_assert_same(array('inventory' => 1, 'inventory_quantity' => 0, 'backorder_allowed' => false), pg_bundle_stock_of_one_location(array(), $locations, array()), 'an empty bundle sells none');
	pg_assert_same(array(array('product_id' => 1, 'quantity' => 5)), pg_bundle_items_normalize(array(array('product_id' => 1, 'quantity' => 2), array('product_id' => 1, 'quantity' => 3))), 'the same product twice is one part');
}

// The cart counts at the order's own location: what it takes there is what
// that location can give, and never more than the stored figure.
function test_bundle_one_location_cart_at_each_pickup_place()
{
	$parts = bundle_one_location_test_parts();
	$rows = array(1 => array(7 => 2, 9 => 12), 2 => array(7 => 6, 9 => 4));
	$figure = pg_bundle_stock_of_one_location($parts, bundle_one_location_test_locations(), $rows)['inventory_quantity'];
	$taken = array();

	foreach (array(7, 9) as $location_id) {
		$stock = array();
		$at = array();

		foreach ($parts as $part) {
			$id = (int) $part['product_id'];
			$stock[$id] = array('tracked' => true, 'quantity' => (int) $part['inventory_quantity'], 'backorder' => false);
			$at[$id] = pg_stock_available_at($rows[$id], $location_id, 7, $part['inventory_quantity']);
		}

		$line = array('id' => 1, 'product_id' => 50, 'quantity' => $figure, 'components' => $parts, 'backorder' => false);
		$taken[$location_id] = pg_bundle_cart_allowance(array($line), pg_bundle_stock_at_location($stock, $at))[1]['allowed'];
	}

	pg_assert_same(4, $figure);
	pg_assert_same(array(7 => 1, 9 => 4), $taken, 'the whole figure where the set is whole, what is there at the other');
	pg_assert_same($taken, pg_bundle_stock_by_location($parts, $rows, array(7, 9), 7), 'and the location list of the API says the same');
	pg_assert_same($taken, api_inventory_bundle_rows($parts, $rows, array(7, 9), 7));
}

function test_bundle_one_location_parts_apart_names_what_lacks()
{
	$parts = bundle_one_location_test_parts();
	$locations = bundle_one_location_test_locations();
	$apart = pg_bundle_parts_apart($parts, $locations, array(1 => array(7 => 12), 2 => array(7 => 1, 9 => 5)));

	pg_assert_same(array(5, 7, array(2 => 5)), array($apart['more'], $apart['location']['id'], $apart['missing']), 'fewest units to carry: the boxes to the mugs');

	$apart = pg_bundle_parts_apart($parts, $locations, array(1 => array(9 => 12), 2 => array(7 => 6)));
	pg_assert_same(array(9, array(2 => 6)), array($apart['location']['id'], $apart['missing']), 'also away from the default location');

	pg_assert_same(array(), pg_bundle_parts_apart($parts, $locations, array(1 => array(7 => 12), 2 => array(7 => 6))), 'together: nothing to say');
	pg_assert_same(array(), pg_bundle_parts_apart($parts, $locations, array(1 => array(7 => 12, 9 => 0), 2 => array(7 => 6, 9 => 0))));
	pg_assert_same(array(), pg_bundle_parts_apart($parts, array(), array()), 'without locations neither');

	$apart = pg_bundle_parts_apart($parts, pg_stock_web_places_of($locations, array()), array(1 => array(9 => 12), 2 => array(7 => 6)));
	pg_assert_same(array(7, array(1 => 12)), array($apart['location']['id'], $apart['missing']), 'only to a place the shop sells from');

	$whole = array(1 => array(9 => 12), 2 => array(9 => 6));
	$unsold = pg_bundle_sets_unsold($parts, $locations, pg_stock_web_places_of($locations, array()), $whole);
	pg_assert_same(array(6, 'Store'), array($unsold['sets'], $unsold['location']['name']), 'whole sets where no method sells from');
	pg_assert_same(array(), pg_bundle_sets_unsold($parts, $locations, $locations, $whole), 'none once a method names it');
	pg_assert_same(array(), pg_bundle_sets_unsold($parts, bundle_one_location_test_locations(array(9 => array('enabled' => 0))), pg_stock_web_places_of($locations, array()), $whole), 'nor at one turned off');

	$card = pg_test_function_source('pg_pb_render_bundle_card');
	pg_assert_contains('pg_bundle_parts_apart_note($items)', $card, 'the Bundle card says it');
}

/**
 * The refresh, the transfer and the save of the locations on an SQLite copy
 * of the tables, in a namespace whose query functions run there.
 */
class PgTestOneLocation
{
	/** @var PDO */
	public static $db;
	public static $reads = 0;
	public static $changed = 0;
	public static $told = array();
	public static $overtaken = null;

	public static function start(array $rows, $products = array())
	{
		self::load();
		self::$db = new PDO('sqlite::memory:');
		self::$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		self::$db->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, timestamp INT DEFAULT 0, name TEXT, short_description TEXT DEFAULT '', price INT DEFAULT 100, inventory INT DEFAULT 1,
			inventory_quantity INT DEFAULT 0, out_of_stock INT DEFAULT 0, out_of_stock_timestamp INT DEFAULT 0, backorder INT DEFAULT 0, bundle INT DEFAULT 0,
			bundle_backorder INT DEFAULT 0, bundle_pricing TEXT DEFAULT 'fixed', bundle_discount_bp INT DEFAULT 0, selection_type TEXT DEFAULT '', gift_card INT DEFAULT 0, recurring INT DEFAULT 0)");
		self::$db->exec('CREATE TABLE product_bundle_items (id INTEGER PRIMARY KEY, bundle_id INT, product_id INT, quantity INT, sort_order INT)');
		self::$db->exec("CREATE TABLE stock_locations (id INTEGER PRIMARY KEY, name TEXT, address TEXT DEFAULT '', enabled INT DEFAULT 1, is_default INT DEFAULT 0, sort_order INT DEFAULT 1, closed_to_sale INT DEFAULT 0, updated_at INT)");
		self::$db->exec('CREATE TABLE product_stock (product_id INT, location_id INT, quantity INT, updated_at INT, PRIMARY KEY (product_id, location_id))');
		self::$db->exec("CREATE TABLE shipping_methods (id INTEGER PRIMARY KEY, name TEXT, status TEXT DEFAULT 'enabled', protected INT DEFAULT 0, stock_location_id INT DEFAULT 0,
			start_time TEXT DEFAULT '2020-01-01', end_time TEXT DEFAULT '2099-01-01', user INT, timestamp INT)");
		foreach (array('shipping_methods_zones_xref', 'excluded_transit_dates', 'offer_actions_shipping_methods_xref', 'shipping_cutoffs', 'ship_date_adjustments') as $table) {
			self::$db->exec('CREATE TABLE ' . $table . ' (shipping_method_id INT)');
		}

		self::$db->exec("INSERT INTO shipping_methods (id, name, stock_location_id) VALUES (3, 'Collect', 9)");
		self::$db->exec('CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)');
		self::$db->exec("INSERT INTO products (id, name) VALUES (1, 'MUG'), (2, 'BOX')");
		self::$db->exec("INSERT INTO products (id, name, bundle, out_of_stock) VALUES (50, 'SET', 1, 1)");
		self::$db->exec('INSERT INTO product_bundle_items (bundle_id, product_id, quantity, sort_order) VALUES (50, 1, 2, 0), (50, 2, 1, 1)');
		self::$db->exec("INSERT INTO stock_locations (id, name, is_default) VALUES (7, 'Warehouse', 1), (9, 'Store', 0)");

		foreach ($rows as $product_id => $places) {
			foreach ($places as $location_id => $quantity) {
				self::$db->exec("INSERT INTO product_stock VALUES ($product_id, $location_id, $quantity, 0)");
			}
			self::$db->exec("UPDATE products SET inventory_quantity = " . array_sum($places) . " WHERE id = $product_id");
		}

		self::$told = array();
		PgTestOneLocationRun\pg_stock_locations_forget();
	}

	// A location written past the modules, as another request writes it, and
	// read as a new request reads it.
	public static function place($sql)
	{
		self::$db->exec($sql);
		PgTestOneLocationRun\pg_stock_locations_forget();
	}

	public static function run($sql, $values = array())
	{
		if (preg_match('/^\s*(START TRANSACTION|COMMIT|ROLLBACK)/', $sql)) {
			return self::$db->query('SELECT 1');
		}

		if (preg_match('/^\s*SELECT/', $sql)) {
			self::$reads++;
		} else {
			$sql = preg_replace('/\sLIMIT 1\s*$/', '', $sql);
		}

		if ((self::$overtaken !== null) && preg_match('/^\s*UPDATE products/', $sql)) {
			$other = self::$overtaken;
			self::$overtaken = null;
			$other();
		}

		$sql = str_replace(array('UNIX_TIMESTAMP()', 'IF(', 'NOW()'), array('1', 'IIF(', "'2026-12-24'"), $sql);
		$statement = self::$db->prepare($sql);
		$statement->execute($values);
		self::$changed = $statement->rowCount();

		return $statement;
	}

	public static function figure()
	{
		return array_map('intval', self::$db->query('SELECT inventory_quantity, out_of_stock FROM products WHERE id = 50')->fetch(PDO::FETCH_NUM));
	}

	// What the last act announced: bundle figures as before > after.
	public static function told()
	{
		$told = self::$told;
		self::$told = array();

		return $told;
	}

	public static function load()
	{
		static $loaded = false;

		if ($loaded) {
			return;
		}

		$loaded = true;
		$code = 'namespace PgTestOneLocationRun;
			const PG_BUNDLE_REFRESH_BATCH = 200;
			const PG_BUNDLE_COUNTED = "bundle_stock_by_location";
			const PG_STOCK_WEB_PLACES = "stock_web_places";
			function pg_config_text_save($name, $value) { db_q("INSERT OR REPLACE INTO config_text VALUES (?, ?)", array($name, $value)); }
			class db { public static $con; }
			function db($sql) { return \PgTestOneLocation::run($sql); }
			function db_q($sql, $values = array()) { return \PgTestOneLocation::run($sql, $values); }
			function db_items($sql, $key = "") { $rows = \PgTestOneLocation::run($sql)->fetchAll(\PDO::FETCH_ASSOC); return ($key === "") ? $rows : array_column($rows, null, $key); }
			function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
			function db_values($sql) { return \PgTestOneLocation::run($sql)->fetchAll(\PDO::FETCH_COLUMN); }
			function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : null; }
			function mysqli_affected_rows($con) { return \PgTestOneLocation::$changed; }
			function pg_schema_has($table, $column = "") { return $column !== "recycled"; }
			function pg_product_gift_select_sql($table) { return ""; }
			function pg_stock_ready() { return true; }
			function pg_stock_closed_ready() { return true; }
			function pg_stock_has_locations($reset = false) { if ($reset) { pg_stock_locations_forget(); } return true; }
			function pg_bundles_ready() { return true; }
			function pg_bundle_backorder_ready() { return true; }
			function pg_audit() {}
			function pg_announce() {}
			function mysqli_insert_id($con) { return (int) \PgTestOneLocation::$db->lastInsertId(); }
			function pg_shipping_method_link_save_columns($id, $columns) { return $columns; }
			function pg_shipping_method_save_links($id, $zones, $dates) { return true; }
			function function_exists($name) { return strpos($name, "pg_tr_") !== 0; }
			function pg_price_history_record() {}
			function pg_page_cache_mark_dirty() {}
			function is_file($path) { return false; }
			function pg_catalog_product_binned($id) { return false; }
			function pg_stock_waiting_serve($product_id, $was_out) { return 0; }
			function pg_stock_location_name($id) { return (string) $id; }
			function pg_stock_refresh_out_of_stock($id) {}
			function pg_stock_location_add($name, $address) { return array("ok" => true); }
			function pg_stock_change($product_id, $location_id, $delta, $reason, $ref, $options) {
				$total = function () use ($product_id) { return (int) db_value("SELECT inventory_quantity FROM products WHERE id = " . $product_id); };
				$before = $total();
				db("INSERT OR IGNORE INTO product_stock VALUES ($product_id, $location_id, 0, 0)");
				db("UPDATE product_stock SET quantity = quantity + ($delta) WHERE product_id = $product_id AND location_id = $location_id");
				db("UPDATE products SET inventory_quantity = (SELECT SUM(quantity) FROM product_stock WHERE product_id = $product_id AND location_id NOT IN (SELECT id FROM stock_locations WHERE closed_to_sale = 1)) WHERE id = $product_id");
				return array("ok" => true, "error" => "", "location_id" => $location_id, "before" => 0, "after" => 0, "total_before" => $before, "total" => $total());
			}
			function pg_product_stock_changed($product_id, $before, $after, $source, $location = null) {
				\PgTestOneLocation::$told[] = $product_id . ": " . $before . " > " . $after;
				pg_bundle_refresh_for($product_id);
				return $after;
			}
			function pg_marketplace_product_changed($product_id) { pg_bundle_refresh_for($product_id); }
			';

		foreach (array(
			'pg_bundle_backorder', 'pg_bundle_stock', 'pg_bundle_price', 'pg_bundle_items', 'pg_bundle_items_of', 'pg_bundle_ids_among', 'pg_bundle_ids_containing',
			'pg_bundle_part_rows', 'pg_bundle_stock_now', 'pg_bundle_quantity_at', 'pg_bundles_quantity_at', 'pg_bundle_rows_now', 'pg_bundle_refresh', 'pg_bundle_refresh_many',
			'pg_bundle_refresh_for', 'pg_bundle_refresh_all', 'pg_bundle_refresh_due', 'pg_stock_web_places', 'pg_stock_web_places_changed', 'pg_shipping_method_save', 'pg_shipping_method_delete', 'pg_stock_rows_by_product', 'pg_stock_locations', 'pg_stock_locations_kept', 'pg_stock_locations_forget', 'pg_stock_default_location',
			'pg_stock_transfer', 'pg_stock_locations_save', 'pg_stock_closed_refresh_bundles', 'pg_stock_web_moved', 'pg_stock_web_asked', 'pg_stock_web_row_quantity', 'pg_stock_web_quantities', 'pg_stock_web_sql', 'pg_stock_web_places_due',
		) as $function) {
			$code .= pg_test_function_source($function);
		}

		eval($code);
	}
}

function test_bundle_one_location_transfer_tells_the_bundle_once()
{
	PgTestOneLocation::load();
	PgTestOneLocation::start(array(1 => array(7 => 12, 9 => 0), 2 => array(7 => 0, 9 => 6)));
	PgTestOneLocationRun\pg_bundle_refresh(50);
	pg_assert_same(array(0, 1), PgTestOneLocation::figure(), 'the parts lie apart: sold out');
	pg_assert_same(array(), PgTestOneLocation::told());

	pg_assert_true(PgTestOneLocationRun\pg_stock_transfer(2, 9, 7, 4)['ok']);
	pg_assert_same(array(4, 0), PgTestOneLocation::figure(), 'four boxes brought to the mugs');
	pg_assert_same(array('50: 0 > 4'), PgTestOneLocation::told(), 'the bundle is back once, the box itself moved no total');

	PgTestOneLocationRun\pg_stock_transfer(1, 7, 9, 12);
	pg_assert_same(array(2, 0), PgTestOneLocation::figure(), 'the mugs moved to the boxes that stayed');
	pg_assert_same(array('50: 4 > 2'), PgTestOneLocation::told());

	PgTestOneLocationRun\pg_stock_transfer(2, 7, 9, 4);
	PgTestOneLocation::told();
	PgTestOneLocationRun\pg_bundle_refresh_all();
	pg_assert_same(array(), PgTestOneLocation::told(), 'nothing moved: nothing told');
	pg_assert_same(array(6, 0), PgTestOneLocation::figure());
	pg_assert_same(array(0, 6), array(PgTestOneLocationRun\pg_bundle_quantity_at(50, 7), PgTestOneLocationRun\pg_bundle_quantity_at(50, 9)), 'the till at one location');
	pg_assert_same(null, PgTestOneLocationRun\pg_bundle_quantity_at(1, 7), 'a plain product is counted by its own rows');
	pg_assert_same(array(50 => 6), PgTestOneLocationRun\pg_bundles_quantity_at(array(1, 50, 2, 50), 9), 'a list of products: only its bundles are answered');
	pg_assert_same(array(), PgTestOneLocationRun\pg_bundles_quantity_at(array(1, 2), 9));
}

function test_bundle_one_location_transfer_to_a_closed_shelf_tells_it_once()
{
	PgTestOneLocation::load();
	PgTestOneLocation::start(array(1 => array(7 => 12), 2 => array(7 => 6)));
	PgTestOneLocation::place('UPDATE stock_locations SET closed_to_sale = 1 WHERE id = 9');
	PgTestOneLocationRun\pg_bundle_refresh(50);
	PgTestOneLocation::told();

	PgTestOneLocationRun\pg_stock_transfer(2, 7, 9, 6);
	pg_assert_same(array('2: 6 > 0', '50: 6 > 0'), PgTestOneLocation::told(), 'the part and the bundle, each once');
	pg_assert_same(array(0, 1), PgTestOneLocation::figure());
}

function test_bundle_one_location_follows_the_locations()
{
	PgTestOneLocation::load();
	PgTestOneLocation::start(array(1 => array(7 => 2, 9 => 10), 2 => array(7 => 3, 9 => 3)));
	PgTestOneLocationRun\pg_bundle_refresh(50);
	pg_assert_same(3, PgTestOneLocation::figure()[0]);
	PgTestOneLocation::told();

	$save = function ($enabled) {
		PgTestOneLocationRun\pg_stock_locations_save(array('closed' => array(), 'default' => 0, 'add' => null,
			'updates' => array(9 => array('name' => 'Store', 'address' => '', 'enabled' => $enabled, 'sort_order' => 2))));
	};

	$save(0);
	pg_assert_same(array('50: 3 > 1'), PgTestOneLocation::told(), 'a location turned off');
	$save(1);
	pg_assert_same(array('50: 1 > 3'), PgTestOneLocation::told(), 'and on again');

	PgTestOneLocation::place('UPDATE stock_locations SET closed_to_sale = 1 WHERE id = 9');
	PgTestOneLocationRun\pg_stock_closed_refresh_bundles(9);
	pg_assert_same(array('50: 3 > 1'), PgTestOneLocation::told(), 'closed to sale');
}

// Two requests refresh a bundle at the same moment: the second finds the row
// moved, reads again and has nothing left to tell.
function test_bundle_one_location_two_refreshes_tell_it_once()
{
	PgTestOneLocation::load();
	PgTestOneLocation::start(array(1 => array(7 => 12), 2 => array(7 => 6)));
	PgTestOneLocation::$overtaken = function () {
		PgTestOneLocationRun\pg_bundle_refresh(50);
	};

	pg_assert_false(PgTestOneLocationRun\pg_bundle_refresh(50), 'the other one wrote it');
	pg_assert_same(array('50: 0 > 6'), PgTestOneLocation::told());
	pg_assert_same(array(6, 0), PgTestOneLocation::figure());
}

// A figure stored before the software counted by location: one pass of the
// general job corrects it, and the mark it leaves ends the passes.
function test_bundle_one_location_one_pass_after_the_update()
{
	PgTestOneLocation::load();
	PgTestOneLocation::start(array(1 => array(7 => 12), 2 => array(9 => 6)));
	PgTestOneLocation::$db->exec('UPDATE products SET inventory_quantity = 6, out_of_stock = 0 WHERE id = 50');

	pg_assert_same(1, PgTestOneLocationRun\pg_bundle_refresh_due());
	pg_assert_same(array(0, 1), PgTestOneLocation::figure());
	pg_assert_same(array('50: 6 > 0'), PgTestOneLocation::told());

	// The next pass is a request of its own.
	PgTestOneLocationRun\pg_stock_locations_forget();
	PgTestOneLocation::$reads = 0;
	pg_assert_same(0, PgTestOneLocationRun\pg_bundle_refresh_due());
	pg_assert_same(3, PgTestOneLocation::$reads, 'the next ones read the locations, the methods and the mark alone');
	pg_assert_contains('pg_bundle_refresh_due();', (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php'));

	// The only pickup at the Store ends by its date, which no writer sees.
	PgTestOneLocation::$db->exec('UPDATE product_stock SET location_id = 9 WHERE product_id = 1');
	PgTestOneLocationRun\pg_bundle_refresh(50);
	pg_assert_same(array('50: 0 > 6'), PgTestOneLocation::told());
	PgTestOneLocation::$db->exec("UPDATE shipping_methods SET end_time = '2026-12-01'");
	pg_assert_same(1, PgTestOneLocationRun\pg_bundle_refresh_due());
	pg_assert_same(array('50: 6 > 0'), PgTestOneLocation::told());
}

// What the public can choose at the checkout says which locations sell.
function test_bundle_one_location_follows_the_shipping_methods()
{
	PgTestOneLocation::load();
	PgTestOneLocation::start(array(1 => array(9 => 12), 2 => array(9 => 6)));
	PgTestOneLocationRun\pg_bundle_refresh(50);
	pg_assert_same(array('50: 0 > 6'), PgTestOneLocation::told(), 'a method names the Store');

	$save = function ($id, $columns) {
		return PgTestOneLocationRun\pg_shipping_method_save($id, $columns, array(), array(), 1);
	};

	foreach (array(
		'switched'  => array(array('status' => 'disabled'), array('status' => 'enabled')),
		'protected' => array(array('protected' => 1), array('protected' => 0)),
		'located'   => array(array('stock_location_id' => 0), array('stock_location_id' => 9)),
	) as $what => $columns) {
		$save(3, $columns[0]);
		pg_assert_same(array('50: 6 > 0'), PgTestOneLocation::told(), $what . ' away');
		$save(3, $columns[1]);
		pg_assert_same(array('50: 0 > 6'), PgTestOneLocation::told(), $what . ' back');
	}

	PgTestOneLocationRun\pg_shipping_method_delete(3);
	pg_assert_same(array('50: 6 > 0'), PgTestOneLocation::told(), 'deleted');
	$save(0, array('name' => 'Delivery from the Store', 'status' => 'enabled', 'protected' => 0, 'stock_location_id' => 9));
	pg_assert_same(array('50: 0 > 6'), PgTestOneLocation::told(), 'added');

	pg_assert_contains('pg_stock_web_places_changed();', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/shipping_method_list_edit.php'), 'the list\'s quick edit writes the switches too');
}

function test_stock_web_places_names_what_a_web_order_can_use()
{
	$ids = function ($locations, $named) {
		return array_map('intval', array_column(pg_stock_web_places_of($locations, $named), 'id'));
	};
	$locations = bundle_one_location_test_locations();

	pg_assert_same(array(7), $ids($locations, array()), 'the default alone');
	pg_assert_same(array(7, 9), $ids($locations, array('9', '99')), 'and one a method names');
	pg_assert_same(array(7), $ids(bundle_one_location_test_locations(array(9 => array('closed_to_sale' => 1))), array(9)));
	pg_assert_same(array(), $ids(array(), array()));
	pg_assert_contains("AND (protected = '0')", pg_test_function_source('pg_stock_web_places'), 'the public\'s methods, whoever asks');
}

// 200 bundles of 5 products and 5 locations: the reads do not grow with them.
function test_bundle_one_location_reads_do_not_grow_with_the_catalogue()
{
	PgTestOneLocation::load();
	$reads = array();

	foreach (array(1, 200) as $bundles) {
		PgTestOneLocation::start(array());
		$db = PgTestOneLocation::$db;
		$db->exec('DELETE FROM products');
		$db->exec('DELETE FROM product_bundle_items');
		PgTestOneLocation::place("INSERT INTO stock_locations (id, name) VALUES (11, 'A'), (12, 'B'), (13, 'C')");
		$db->beginTransaction();

		for ($part = 1; $part <= 50; $part++) {
			$db->exec("INSERT INTO products (id, name, inventory_quantity) VALUES ($part, 'P', 50)");

			foreach (array(7, 9, 11, 12, 13) as $location_id) {
				$db->exec("INSERT INTO product_stock VALUES ($part, $location_id, 10, 0)");
			}
		}

		for ($bundle = 1000; $bundle < 1000 + $bundles; $bundle++) {
			$db->exec("INSERT INTO products (id, name, bundle, inventory_quantity) VALUES ($bundle, 'B', 1, 10)");

			for ($n = 0; $n < 5; $n++) {
				$db->exec("INSERT INTO product_bundle_items (bundle_id, product_id, quantity, sort_order) VALUES ($bundle, " . (1 + ($bundle + $n) % 50) . ", 1, $n)");
			}
		}

		$db->commit();
		PgTestOneLocation::$reads = 0;
		pg_assert_same(0, PgTestOneLocationRun\pg_bundle_refresh_all(), 'every figure stands: 10 at each location');
		$reads[] = PgTestOneLocation::$reads;
	}

	pg_assert_same(array(6, 6), $reads, 'the bundles, their rows, contents, the locations, the shipping methods, the units');
}

/**
 * Every file that asks what a bundle's parts allow. Any other reader (page,
 * catalogue, search, cart buttons, feeds, marketplaces, API, notices) takes
 * the stored products.inventory_quantity, which pg_bundle_stock_now() alone
 * works out; a new count of its own fails here.
 */
function test_bundle_one_location_source_pin_of_every_reader()
{
	$counts = array();
	$root = str_replace('\\', '/', PG_FUNCTIONS_DIR);

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if ((substr($path, -4) !== '.php') || (strpos($path, '/vendor/') !== false) || (strpos($path, '/data/') !== false)) {
			continue;
		}

		$source = (string) file_get_contents($path);

		if ((strpos($source, 'pg_bundle_stock') === false) && (strpos($source, '_quantity_at') === false)) {
			continue;
		}

		foreach (pg_test_source_tokens(preg_replace('/^<\?php/', '', $source)) as $token) {
			if (is_array($token) && ($token[0] === T_STRING) && preg_match('/^(pg_bundle_stock(_now|_by_location|_of_one_location)?|pg_bundles?_quantity_at)$/', $token[1])) {
				$counts[$token[1]][substr($path, strlen($root) + 1)] = true;
			}
		}
	}

	$readers = array_map(function ($files) {
		ksort($files);

		return array_keys($files);
	}, $counts);
	ksort($readers);

	pg_assert_same(array(
		// The till and a saved line that comes back sell from one place.
		'pg_bundle_quantity_at'           => array('includes/fn/bundles.php', 'includes/fn/ecommerce.php'),
		'pg_bundle_stock'                 => array('includes/fn/bundles.php'),
		// GET /inventory, the sets at each location beside the figure.
		'pg_bundle_stock_by_location'     => array('includes/api/resources/inventory.php', 'includes/fn/bundles.php'),
		'pg_bundle_stock_now'             => array('includes/fn/bundles.php'),
		'pg_bundle_stock_of_one_location' => array('includes/fn/bundles.php'),
		'pg_bundles_quantity_at'          => array('includes/fn/bundles.php', 'includes/local_sale.php'),
	), $readers);

	// Who reads the stored figure.
	foreach (array(
		'includes/fn/widgets_catalog.php'     => 'the page, the catalogue and its "only n left"',
		'catalog_detail.php'                  => 'the classic product page',
		'includes/workspace/search_ai.php'    => 'the search\'s answers',
		'includes/fn/widgets_cart.php'        => 'the cart and its quantity box',
		'includes/fn/order_reorder.php'       => 'an order bought again',
		'includes/fn/stock_notify.php'        => 'the back in stock notice',
		'includes/fn/preorder.php'            => 'ordering before the stock comes',
		'includes/fn/product_feeds.php'       => 'the feeds',
		'includes/api/outbound/listings.php'  => 'the marketplaces',
		'includes/api/product_fields.php'     => 'GET /products',
		'includes/api/resources/inventory.php' => 'GET /inventory',
		'includes/workspace/ai.php'           => 'the Workspace\'s answers',
		'includes/dashboard/widgets/widget_9.php' => 'the low stock notice',
	) as $relative => $reader) {
		pg_assert_contains('inventory_quantity', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative), $reader);
	}
}
