<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the marketplace queue (includes/api/outbound/sync.php and
 * connectors/base.php) on an SQLite database, with every marketplace played
 * by a stand-in connector, through the scenario named by the first argument,
 * and prints what each marketplace was told and the rows left as JSON.
 * A process of its own, because the test runner has the real db_items().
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
define('PG_INIT_LOADED', true);
define('DB_CONNECTED', true);

require_once(__DIR__ . '/sqlite.php');
$pdo = pg_test_sqlite();

// The queue's clock: a scenario moves it on between two passes. It starts at
// PHP's own time, which the code reads beside it, and never stands behind it.
$clock = time();
pg_test_sqlite_function($pdo, 'UNIX_TIMESTAMP', function () {
	global $clock;
	return $clock;
}, 0);

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return (string) $value; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = '') { return false; }
function pg_base_move_waits($part) { return false; }
function pg_shop_off() { return false; }

function db($sql)
{
	global $pdo;
	return $pdo->query(preg_replace('/\sLIMIT 5000$/', '', $sql));
}

function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }

$pdo->exec("CREATE TABLE config (marketplace_sync_last_run INT)");
$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, inventory_quantity INT, name TEXT DEFAULT 'Mug', title TEXT DEFAULT 'Mug',
	short_description TEXT DEFAULT 'Mug', full_description TEXT DEFAULT '', image_name TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE product_groups (id INTEGER PRIMARY KEY, title TEXT, full_description TEXT)");
$pdo->exec("CREATE TABLE products_groups_xref (product INT, product_group INT)");
$pdo->exec("CREATE TABLE marketplace_category_map (account_id INT, group_id INT, remote_category_id TEXT DEFAULT '9', last_error TEXT DEFAULT '', updated_timestamp INT DEFAULT 0)");
$pdo->exec("CREATE TABLE marketplace_accounts (id INTEGER PRIMARY KEY, provider TEXT, name TEXT, credentials TEXT DEFAULT '',
	status TEXT DEFAULT 'active', push_stock INT DEFAULT 1, push_price INT DEFAULT 0, pull_orders INT DEFAULT 1, auto_approve INT DEFAULT 0,
	last_order_pull INT DEFAULT 0, last_success INT DEFAULT 0, last_failure INT DEFAULT 0, last_error TEXT DEFAULT '', updated_timestamp INT DEFAULT 0)");
$pdo->exec("CREATE TABLE marketplace_product_map (id INTEGER PRIMARY KEY, account_id INT, product_id INT, remote_code TEXT, remote_id TEXT DEFAULT '',
	status TEXT DEFAULT 'active', last_pushed INT DEFAULT 0, last_error TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE marketplace_sync_queue (id INTEGER PRIMARY KEY AUTOINCREMENT, account_id INT, product_id INT, operation TEXT DEFAULT 'stock_price',
	priority INT DEFAULT 5, status TEXT DEFAULT 'waiting', attempts INT DEFAULT 0, run_after INT DEFAULT 0, remote_task_id TEXT DEFAULT '',
	last_error TEXT DEFAULT '', created_timestamp INT DEFAULT 0, updated_timestamp INT DEFAULT 0)");

// The job looks here first for imports a stopped run left; none is.
$pdo->exec("CREATE TABLE marketplace_order_map (id INTEGER PRIMARY KEY, order_id INT, status TEXT, updated_timestamp INT)");

$pdo->exec("CREATE TABLE dual (x INT)");
$pdo->exec("INSERT INTO dual VALUES (1)");

// The code under test, copied beside the stand-in connectors: a connector's
// file is found next to base.php. mp_product_row() reads the catalogue, the
// tax and the price rules, so it is replaced by the stock alone; listing
// changes, acceptances and parcels are left out.
$dir = sys_get_temp_dir() . '/pg_mp_queue_' . getmypid();
mkdir($dir . '/connectors', 0700, true);
register_shutdown_function(function () use ($dir) {
	array_map('unlink', array_merge(glob($dir . '/connectors/*.php'), glob($dir . '/*.php')));
	rmdir($dir . '/connectors');
	rmdir($dir);
});

$outbound = PG_FUNCTIONS_DIR . '/includes/api/outbound/';
$replaced = '/^function (mp_product_row|mp_log|mp_listing_items|mp_listing_images|mp_sync_approve_pending|mp_sync_ship_pending)\(/m';
foreach (array('sync.php', 'orders.php', 'listings.php', 'product_matches.php', 'remote_products.php', 'matching.php', 'http.php', 'webhooks.php', 'webhook_permissions.php', 'connectors/base.php') as $file) {
	// webhooks.php loads app_access.php from the folder above its own.
	$code = str_replace("dirname(__FILE__) . '/../app_access.php'", "PG_FUNCTIONS_DIR . '/includes/api/app_access.php'", (string) file_get_contents($outbound . $file));
	file_put_contents($dir . '/' . $file, preg_replace($replaced, 'function _real_$1(', $code));
}
foreach (array('n11', 'trendyol', 'etsy') as $provider) {
	file_put_contents($dir . '/connectors/' . $provider . '.php', "<?php\nfunction mp_" . $provider . "_connector() { return array("
		. "'push_stock_price' => 'double_push', 'read_task' => 'double_read', 'pull_orders' => 'double_orders'); }\n");
}

// A marketplace that takes new listings and changes to them as well.
file_put_contents($dir . '/connectors/ebay.php', "<?php\nfunction mp_ebay_connector() { return array("
	. "'push_stock_price' => 'double_push', 'read_task' => 'double_read', 'pull_orders' => 'double_orders', "
	. "'create_listings' => 'double_create', 'update_listings' => 'double_update'); }\n");

// A marketplace whose listings wait for an approval: the listing's id is
// written once it is approved.
file_put_contents($dir . '/connectors/amazon.php', "<?php\nfunction mp_amazon_connector() { return array("
	. "'push_stock_price' => 'double_push', 'read_task' => 'double_read', 'pull_orders' => 'double_orders', 'listing_status' => 'double_listings'); }\n");

function mp_log() { }
// A listing is its code alone here.
function mp_listing_items($account, $group_id) { return array('ok' => true, 'items' => array(array('product_id' => 1, 'code' => 'C1'))); }
function mp_listing_images($product_id, $image) { return array(); }
function pg_catalog_bin_live_sql($alias) { return ''; }
function mp_sync_approve_pending($account) { }
function mp_sync_ship_pending($account) { }

function mp_product_row($account, $map)
{
	return array('product_id' => (int) $map['product_id'],
		'quantity' => (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $map['product_id'] . "'"),
		'tracked' => true);
}

require $dir . '/sync.php';
require $dir . '/product_matches.php';

// What the marketplaces do: 'silent' ones answer nothing and use up the
// pass, $answers holds a task's verdicts ('running' while it is not done).
$silent = array();
$answers = array();
$told = array();
$asked = array();
$tasks = 0;

function double_silent($account)
{
	global $silent;

	if (!in_array($account['provider'], $silent, true)) {
		return false;
	}

	usleep(120000);
	return true;
}

// What a call answers instead of taking the batch: null for nothing special,
// 'killed' when the process ends inside it.
$instead = null;

function double_instead($what)
{
	global $instead, $told;

	if ($instead !== null) {
		$told[] = $what;
	}

	if ($instead === 'killed') {
		throw new DomainException('killed');
	}

	return $instead;
}

function double_create($account, $items)
{
	return double_instead('create') ?? mp_ok(array('task_id' => 'c1'));
}

function double_update($account, $items)
{
	return double_instead('update') ?? mp_ok(array('task_id' => 'u1'));
}

function double_push($account, $rows)
{
	global $told, $tasks;

	if (($other = double_instead('push')) !== null) {
		return $other;
	}

	if (double_silent($account)) {
		return mp_error('no answer', true);
	}

	foreach ($rows as $row) {
		$told[] = $account['provider'] . ' ' . $row['product_id'] . '=' . $row['quantity']
			. (empty($account['push_price']) ? '' : ' and price');
	}

	return mp_ok(array('task_id' => 't' . (++$tasks), 'sent' => count($rows)));
}

function double_read($account, $task_id)
{
	global $answers;

	if (double_silent($account)) {
		return mp_error('no answer', true);
	}

	$answer = isset($answers[$task_id]) ? $answers[$task_id] : array();

	return mp_ok(array('finished' => $answer !== 'running', 'results' => is_array($answer) ? $answer : array()));
}

function double_orders($account, $since)
{
	global $asked;

	$asked[] = $account['provider'];

	return double_silent($account) ? mp_error('no answer', true) : mp_ok(array('packages' => array(), 'complete' => true));
}

function double_listings($account, $codes)
{
	return mp_ok(array('listings' => array()));
}

function shop($providers, $stock)
{
	db("INSERT INTO products (id, inventory_quantity) VALUES (1, " . (int) $stock . "), (2, 9)");

	foreach ($providers as $index => $provider) {
		db("INSERT INTO marketplace_accounts (id, provider, name) VALUES (" . ($index + 1) . ", '" . $provider . "', '" . $provider . "')");
		db("INSERT INTO marketplace_product_map (account_id, product_id, remote_code) VALUES (" . ($index + 1) . ", 1, 'C1')");
	}
}

function stock($quantity, $product_id = 1)
{
	db("UPDATE products SET inventory_quantity = " . (int) $quantity . " WHERE id = " . (int) $product_id);
	mp_enqueue($product_id);
}

// One run of the job, then the $minutes until the next.
function pass($minutes = 5, $seconds = 0.1)
{
	global $clock;

	try {
		$summary = mp_sync_run($seconds);
	} catch (DomainException $killed) {
		$summary = array();
	}

	$clock += $minutes * 60;

	return $summary;
}

$out = array();

require __DIR__ . '/marketplace_queue_scenarios.php';

$scenario = 'scenario_' . (isset($argv[1]) ? $argv[1] : '');
$scenario($out);

echo json_encode($out + array(
	'told'  => $told,
	'asked' => $asked,
	'queue' => db_items("SELECT account_id, product_id, status, attempts, last_error FROM marketplace_sync_queue ORDER BY id"),
	'map'   => db_items("SELECT account_id, product_id, status, last_error FROM marketplace_product_map ORDER BY id"),
));
