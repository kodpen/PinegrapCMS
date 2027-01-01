<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Saves that move units between a product's locations, run over a product
 * kept in memory: what the waiting orders get and who is told. Prints JSON. A
 * process of its own, because the stand-ins take names the test runner has.
 * Usage: php stock_moved_between_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('DB_CONNECTED', true);

// Location 4 is closed to sale: its units are in no total.
class Shop { public static $rows; public static $waits; public static $told; }

function total() { return array_sum(array_diff_key(Shop::$rows, array(4 => 0))); }
function db_item($sql) { return array('inventory' => '1', 'inventory_quantity' => (string) total()); }
function db_value($sql) { return (string) total(); }
function pg_stock_taken_ready($table) { return true; }
function pg_stock_refresh_out_of_stock($product_id) {}
function pg_stock_rows($product_id) { return Shop::$rows; }
function pg_stock_location_name($id) { return 'Location ' . $id; }
function pg_stock_web_moved($product_id) { Shop::$told[] = 'moved'; }
function pg_product_stock_changed($product_id, $before, $after, $source, $location = null) { Shop::$told[] = $before . ' to ' . $after; }

// The orders that wait at a location take what lies there.
function pg_stock_waiting_serve($product_id, $was_out)
{
	$given = 0;

	foreach (Shop::$waits as $location => $units) {
		$units = min($units, Shop::$rows[$location]);
		Shop::$rows[$location] -= $units;
		Shop::$waits[$location] -= $units;
		$given += $units;
	}

	return $given;
}

function pg_stock_change($product_id, $location_id, $delta, $reason, $ref = '', array $options = array())
{
	$before = total();

	if (Shop::$rows[$location_id] + $delta < 0) {
		return array('ok' => false, 'error' => 'not_enough', 'total_before' => null, 'total' => null);
	}

	Shop::$rows[$location_id] += $delta;

	return array('ok' => true, 'error' => '', 'total_before' => $before, 'total' => total());
}

$code = '';

foreach (array(
	'stock_waiting'          => array('pg_stock_give_waiting', 'pg_stock_moved_between'),
	'returns_stock'          => array('pg_return_stock_announce'),
	'stock_location_screens' => array('pg_stock_apply_changes'),
	'product_import_run'     => array('pg_product_run_give'),
) as $module => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'));

	foreach ($names as $name) {
		$code .= preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found) ? preg_replace('/^\s*require_once\(.*\);$/m', '', $found[0]) . "\n" : '';
	}
}

eval($code);

function shop(array $rows, array $waits = array())
{
	Shop::$rows = $rows + array(1 => 0, 2 => 0, 3 => 0, 4 => 0);
	Shop::$waits = $waits;
	Shop::$told = array();
}

function said()
{
	return array('rows' => array_values(Shop::$rows), 'waits' => array_sum(Shop::$waits), 'told' => Shop::$told);
}

// A return's goods put right: the changes one after the other, then told.
function put_right(array $changes)
{
	$done = array();

	foreach ($changes as $location => $delta) {
		$done[] = array('product_id' => 7, 'location_id' => $location, 'delta' => $delta) + pg_stock_change(7, $location, $delta, 'return');
	}

	pg_return_stock_announce($done);

	return said();
}

$out = array();
shop(array(1 => 2, 3 => 1));
$out['to another location'] = put_right(array(3 => -1, 1 => 1));
shop(array(1 => 0, 3 => 1), array(1 => 1));
$out['to where an order waits'] = put_right(array(3 => -1, 1 => 1));
shop(array(1 => 0, 3 => 3), array(1 => 2));
$out['fewer fit, one where an order waits'] = put_right(array(3 => -3, 1 => 1, 4 => 2));
shop(array(1 => 2), array(2 => 1));
$out['only the closed location'] = put_right(array(4 => 2));
shop(array(1 => 2), array(1 => 1));
$out['taken out'] = put_right(array(1 => -1));

shop(array(1 => 5));
$out['two boxes'] = pg_stock_apply_changes(7, array(1 => array('delta' => -3), 2 => array('delta' => 3)), 'panel');
$out['one box down'] = pg_stock_apply_changes(7, array(1 => array('delta' => -1)), 'panel');
$out['the closed one up'] = pg_stock_apply_changes(7, array(4 => array('delta' => 2)), 'panel');

if (function_exists('pg_stock_moved_between')) {
	shop(array(1 => 2, 2 => 3));
	$out['saved'] = array(pg_stock_moved_between(7, 5)) + said();
	shop(array(1 => 2, 2 => 3), array(2 => 2));
	$out['saved, an order waits'] = array(pg_stock_moved_between(7, 5)) + said();
}

foreach (array('import, a location got units' => array(7, 5, 1), 'import, none did' => array(7, 5, 0), 'import, a mark from before' => array(7, 5)) as $name => $give) {
	shop(array(1 => 2, 2 => 3), array(2 => 2));
	pg_product_run_give($give);
	$out[$name] = Shop::$waits[2];
}

echo json_encode($out);
