<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the update step 11.0.466 (orders.opt_in) over made-up orders in SQLite
 * and prints what it left, as JSON for tests/order_opt_in_nobody_asked_test.php.
 * A process of its own, because the step stops with an exception to pause and
 * the runner's helpers are stood in for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('INSTALL_OR_UPDATE', true);

class Paused extends Exception {}

class Shop
{
	public static $db;
	public static $changed = 0;
	public static $place = '';
	public static $said = array();
	public static $asked = 0;
	public static $slow = false;
}

function lang($text) { return is_array($text) ? $text['string'] . ' ' . implode(',', (array) $text['vars']) : $text; }
function e($value) { return str_replace("'", "''", (string) $value); }
function db($sql) { return Shop::$changed = Shop::$db->exec($sql); }
function db_items($sql) { return Shop::$db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { return Shop::$db->query($sql)->fetchColumn(); }
function changed_rows($con) { return Shop::$changed; }
function pg_schema_forget($table) {}
function pg_marketing_address_refused($address) { Shop::$asked++; return in_array($address, array('refused@example.com'), true); }
function install_table_exists($table) { return true; }
function install_pass_seconds() { return 0; }
function install_slice_spent($since) { return Shop::$slow; }
function install_pause($text) { throw new Paused($text); }
function install_place($name) { return Shop::$place; }
function install_place_keep($name, $value) { Shop::$place = $value; }
function install_ran($text) { Shop::$said[] = 'ran ' . $text; }
function install_skipped($text) { Shop::$said[] = 'skipped'; }
function install_note($text) {}

// The module with the two parts that need MySQL stood in for.
$module = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_opt_in.php');
$module = str_replace(array('mysqli_affected_rows(db::$con)', "require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketing_refusal.php');"), array('changed_rows(null)', ''), $module, $replaced);

if ($replaced !== 3) {
	throw new Exception('the module reads otherwise now');
}

eval(preg_replace('/^<\?php/', '', $module));

$step = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
preg_match('/^function upgrade_2026_11_0_order_opt_in\(\) \{\n.*?^\}/ms', $step, $found);
eval(str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_opt_in.php');", '', $found[0]));

function shop_open()
{
	Shop::$db = new PDO('sqlite::memory:');
	Shop::$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	Shop::$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, type TEXT, opt_in INT, follows_order_id INT, billing_email_address TEXT);
		CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, order_id INT);
		CREATE TABLE subscription_events (id INTEGER PRIMARY KEY, subscription_id INT, kind TEXT, order_id INT)');

	// id, type, opt_in, the order it follows, address.
	foreach (array(
		array(1, 'online', 0, 0, 'no@example.com'),
		array(2, 'online', 1, 0, 'yes@example.com'),
		array(3, 'online', 1, 0, 'refused@example.com'),
		array(4, 'local', 1, 0, ''),
		array(5, 'online', 1, 0, 'refused@example.com'),
		array(6, 'marketplace', 0, 0, 'market@example.com'),
		array(11, 'online', 1, 1, 'no@example.com'),
		array(12, 'online', 1, 2, 'yes@example.com'),
		array(13, 'online', 1, 3, 'refused@example.com'),
		array(14, 'online', 1, 4, ''),
		array(15, 'online', 1, 999, 'gone@example.com'),
		array(16, 'online', 1, 6, 'market@example.com'),
		// Renewals of 1, 2 and 3, then an exchange of the first one and a
		// renewal of what that exchange sold.
		array(21, 'online', 1, 0, 'no@example.com'),
		array(22, 'online', 1, 0, 'yes@example.com'),
		array(23, 'online', 1, 0, 'refused@example.com'),
		array(24, 'online', 1, 21, 'no@example.com'),
		array(25, 'online', 1, 0, 'no@example.com'),
		array(26, 'online', 1, 25, 'no@example.com'),
		// Past the end of a batch.
		array(7001, 'online', 1, 1, 'no@example.com'),
		array(12001, 'local', 1, 0, ''),
	) as $row) {
		Shop::$db->prepare('INSERT INTO orders VALUES (?, ?, ?, ?, ?)')->execute($row);
	}

	Shop::$db->exec("INSERT INTO subscriptions VALUES (1, 1), (2, 2), (3, 3), (4, 24);
		INSERT INTO subscription_events VALUES (1, 1, 'created', 2), (2, 1, 'renewed', 21), (3, 2, 'renewed', 22), (4, 3, 'renewed', 23), (5, 4, 'renewed', 25), (6, 2, 'renewed', 0)");
}

function shop_says()
{
	return array_map('intval', array_column(db_items('SELECT id FROM orders WHERE opt_in = 1 ORDER BY id'), 'id'));
}

$out = array();

shop_open();
upgrade_2026_11_0_order_opt_in();
$out['once'] = array('yes' => shop_says(), 'place' => Shop::$place, 'said' => Shop::$said);

Shop::$asked = 0;
Shop::$said = array();
upgrade_2026_11_0_order_opt_in();
$out['done'] = array('yes' => shop_says(), 'asked' => Shop::$asked, 'said' => Shop::$said);

// The place lost: all of it runs again and finds nothing to change.
Shop::$place = '';
Shop::$said = array();
upgrade_2026_11_0_order_opt_in();
$out['again'] = array('yes' => shop_says(), 'said' => Shop::$said);

// One batch a pass.
shop_open();
Shop::$place = '';
Shop::$slow = true;
Shop::$said = array();
$passes = 0;

do {
	$paused = false;
	$passes++;

	try {
		upgrade_2026_11_0_order_opt_in();
	} catch (Paused $pause) {
		$paused = true;
	}
} while ($paused && ($passes < 50));

$out['slow'] = array('yes' => shop_says(), 'passes' => $passes, 'said' => Shop::$said);
$out['carried'] = array(
	pg_order_opt_in_carried('1', 'yes@example.com'), pg_order_opt_in_carried(1, 'refused@example.com'),
	pg_order_opt_in_carried('0', 'yes@example.com'), pg_order_opt_in_carried(null, 'yes@example.com'),
);

echo '@@RESULT@@' . json_encode($out);
