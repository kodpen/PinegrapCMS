<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Opens the product group tree of a small shop in SQLite as Edit Featured &
 * New Items and the Catalog Manager do and prints the rows, the counts and
 * how many queries each took, as JSON. A process of its own, because the test
 * runner has the real db_items().
 * Usage: php group_tree_queries_run.php <number of groups under the root>
 *        [loop: the tree asked from inside a loop in the parents too]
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
set_error_handler(function ($level, $message, $file, $line) {
	throw new ErrorException($message, 0, $level, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$pg_shop = new PDO('sqlite::memory:');
$pg_shop->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_shop->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, enabled INT DEFAULT 1, short_description TEXT DEFAULT \'\', price INT, image_name TEXT DEFAULT \'\', address_name TEXT DEFAULT \'\', seo_score INT DEFAULT 0, timestamp INT DEFAULT 0, inventory INT DEFAULT 0, inventory_quantity INT DEFAULT 0, backorder INT DEFAULT 0, recycled INT DEFAULT 0)');
$pg_shop->exec('CREATE TABLE product_groups (id INTEGER PRIMARY KEY, name TEXT, parent_id INT, sort_order INT DEFAULT 0, enabled INT DEFAULT 1, display_type TEXT DEFAULT \'browse\', image_name TEXT DEFAULT \'\', short_description TEXT DEFAULT \'\', address_name TEXT DEFAULT \'\', seo_score INT DEFAULT 0, seo_analysis_current INT DEFAULT 0, featured INT DEFAULT 0, featured_sort_order INT DEFAULT 0, new_date TEXT DEFAULT \'0000-00-00\', timestamp INT DEFAULT 0, user INT DEFAULT 0, recycled INT DEFAULT 0)');
$pg_shop->exec('CREATE TABLE products_groups_xref (product INT, product_group INT, sort_order INT DEFAULT 0, featured INT DEFAULT 0, featured_sort_order INT DEFAULT 0, new_date TEXT DEFAULT \'0000-00-00\')');

// The root 1 and groups 2..n+1 in three levels: 2 to 5 under the root, every
// other one under the group its number divided by three gives.
$pg_shop->exec("INSERT INTO product_groups (id, name, parent_id) VALUES (1, 'All', 0)");
$pg_groups = (int) $argv[1];

for ($id = 2; $id <= $pg_groups + 1; $id++) {
	$pg_shop->exec("INSERT INTO product_groups (id, name, parent_id) VALUES ($id, 'Group " . sprintf('%03d', $id) . "', " . (($id <= 4) ? 1 : (int) ($id / 3)) . ')');
	$pg_shop->exec("INSERT INTO products (id, name, price) VALUES ($id, 'P" . sprintf('%03d', $id) . "', " . ($id * 100) . ')');
	$pg_shop->exec("INSERT INTO products_groups_xref (product, product_group) VALUES ($id, $id)");
}

// Beside the tree: 900 is a choice set, 901 stands under a group that is
// gone, 902 and 903 are each other's parent, 904 is in the Recycle Bin with
// the live group 905 under it.
$pg_shop->exec("INSERT INTO product_groups (id, name, parent_id, sort_order, display_type, recycled) VALUES
	(900, 'Set', 2, 5, 'select', 0), (901, 'Orphan', 777, 0, 'browse', 0), (902, 'Loop A', 903, 0, 'browse', 0),
	(903, 'Loop B', 902, 0, 'browse', 0), (904, 'Binned', 2, 0, 'browse', 1), (905, 'Under binned', 904, 0, 'browse', 0)");
// 500 is sold out and sits in 2 twice, in the set and in the orphan; 501 is
// on back order; 502 is in the bin; 503 is in the loop.
$pg_shop->exec("INSERT INTO products (id, name, price, inventory, backorder, recycled) VALUES
	(500, 'Sold out', 50, 1, 0, 0), (501, 'Back order', 90000, 1, 1, 0), (502, 'Binned', 1, 0, 0, 1), (503, 'Looped', 70, 0, 0, 0)");
$pg_shop->exec('INSERT INTO products_groups_xref (product, product_group, sort_order) VALUES
	(500, 2, 0), (500, 2, 0), (500, 900, 0), (500, 901, 0), (501, 900, 0), (502, 2, 0), (503, 902, 0), (503, 903, 0), (999, 2, 0)');

$pg_queries = 0;

class pg_shop_result
{
	public $rows;
	public function __construct($rows) { $this->rows = $rows; }
}

function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { global $pg_shop, $pg_queries; $pg_queries++; return $pg_shop->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? current($row) : null; }
function db_q($sql, $params = array())
{
	foreach ($params as $value) {
		$sql = preg_replace('/\?/', "'" . e($value) . "'", $sql, 1);
	}

	return new pg_shop_result(db_items($sql));
}
function pg_shop_fetch($result) { return array_shift($result->rows); }
function output_error($text) { throw new Exception($text); }
function pg_schema_has() { return true; }
function pg_recycle_ready() { return true; }
function pg_catalog_bin_live_sql($table) { return pg_catalog_live_filter($table); }
function pg_file_page_address($name) { return ''; }
function pg_list_sort_by_order_and_name($items)
{
	usort($items, function ($a, $b) {
		return array((int) $a['sort_order'], $a['name'], (int) $a['id']) <=> array((int) $b['sort_order'], $b['name'], (int) $b['id']);
	});

	return $items;
}

// A result here is no mysqli result, so the rows are fetched another way.
function pg_shop_load($file, $pattern)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	preg_match_all('/^function &?' . $pattern . '\(.*?^}/ms', $source, $found);

	foreach ($found[0] as $function) {
		eval(str_replace('mysqli_fetch_assoc(', 'pg_shop_fetch(', $function));
	}
}

pg_shop_load('edit_featured_and_new_items.php', '\w*items_that_can_be_featured_and_new');
pg_shop_load('includes/explorer/catalog.php', '(?!pg_catalog_items_pictures_shown)\w+');

// The Catalog Manager's own functions, with respond() handing the answer back.
class pg_shop_answer extends Exception
{
	public $answer;
}

function respond($answer) { $thrown = new pg_shop_answer(); $thrown->answer = $answer; throw $thrown; }
function pg_recycle_purge_if_due() {}
function pg_recycle_retention_days() { return 30; }
function pg_catalog_items_pictures_shown() {}
define('ECOMMERCE_SHOW_PRODUCT_IMAGES', true);
pg_shop_load('includes/explorer/handle_catalog.php', 'pg_explorer_handle_catalog_(?:list|tree)');

function pg_shop_ask($handler, $request)
{
	global $pg_queries;

	$pg_queries = 0;

	try {
		$handler('asked', $request, array('role' => 0, 'manage_ecommerce' => true));
	} catch (pg_shop_answer $thrown) {
		return array('answer' => $thrown->answer, 'queries' => $pg_queries);
	}
}

$out = array();

// The live groups, read before anything is counted, are kept by the request.
pg_catalog_group_map();
pg_catalog_group_map(true);

// What a group asks for by itself, from the tables.
foreach (pg_catalog_group_map() as $id => $row) {
	$out['alone'][$id] = pg_shop_alone($id);
}

function pg_shop_alone($id)
{
	$row = db_item("SELECT COUNT(DISTINCT x.product) AS products, MIN(p.price) AS price_min, MAX(p.price) AS price_max,
		COUNT(DISTINCT CASE WHEN p.inventory = 1 AND p.inventory_quantity <= 0 AND p.backorder = 0 THEN x.product END) AS out_of_stock
		FROM products_groups_xref x INNER JOIN products p ON p.id = x.product
		WHERE p.recycled = 0 AND x.product_group IN (" . implode(',', pg_catalog_subtree_ids($id)) . ')');
	$row = array_map(function ($value) { return ($value === null) ? null : (int) $value; }, $row);
	$row['direct'] = (int) db_value('SELECT COUNT(*) FROM products_groups_xref x INNER JOIN products p ON p.id = x.product WHERE p.recycled = 0 AND x.product_group = ' . (int) $id);

	return $row;
}

$out['tree'] = pg_shop_ask('pg_explorer_handle_catalog_tree', array('node_id' => 1));
$out['list'] = pg_shop_ask('pg_explorer_handle_catalog_list', array('group_id' => 2));
$out['sets'] = pg_shop_ask('pg_explorer_handle_catalog_list', array('view_mode' => 'variant_sets'));
$out['loop'] = pg_shop_ask('pg_explorer_handle_catalog_list', array('group_id' => 902));
$out['orphan'] = pg_shop_ask('pg_explorer_handle_catalog_list', array('group_id' => 901));

$pg_queries = 0;
$out['featured'] = array('rows' => array(), 'queries' => 0);

foreach (get_items_that_can_be_featured_and_new() as $item) {
	$out['featured']['rows'][] = $item['level'] . ' ' . $item['name'] . ' in ' . $item['parent_product_group_id'];
}

$out['featured']['queries'] = $pg_queries;
$out['featured']['loop'] = isset($argv[2]) ? count(get_items_that_can_be_featured_and_new(902)) : null;

echo json_encode($out);
