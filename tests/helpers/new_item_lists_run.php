<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/fn/new_item_lists.php against stored rows in SQLite, in a
 * process of its own, for tests/new_item_lists_test.php. The answer is one
 * JSON object.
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
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function e($value) { return str_replace("'", "''", (string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ((array) $text['vars'] as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return preg_replace('/\{suffix:\d\}/', '', $text['string']);
}

function db_items($sql)
{
	global $pdo;

	// SQLite's LIKE has no escape character of its own.
	return $pdo->query(str_replace('\\_', '_', $sql))->fetchAll(PDO::FETCH_ASSOC);
}

function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function pg_catalog_bin_live_sql($table) { return ' AND (' . $table . ".recycled = '0')"; }
function pg_sw_feature_off($type) { return ''; }
function pg_page_off_site_folder_ids() { return array(9); }
function pg_page_tree_json($page_id) { return db_value("SELECT tree FROM page WHERE page_id = '" . (int) $page_id . "'"); }

function pg_sw_tree_shared_ids($json)
{
	preg_match_all('/"sharedId":([0-9]+)/', $json, $found);

	return array_map('intval', $found[1]);
}

function pg_sw_widget_page_index()
{
	$index = array('pages' => array(), 'by_sid' => array());

	foreach (db_items('SELECT page_id, page_name, page_folder, tree FROM page ORDER BY page_id') as $position => $page) {
		$index['pages'][$position] = $page;

		foreach (pg_sw_tree_shared_ids((string) $page['tree']) as $sid) {
			$index['by_sid'][$sid][] = $position;
		}
	}

	return $index;
}

$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT, enabled TEXT, recycled TEXT DEFAULT '0')");
$pdo->exec("CREATE TABLE product_groups (id INTEGER PRIMARY KEY, name TEXT, parent_id INTEGER, enabled TEXT, display_type TEXT, recycled TEXT DEFAULT '0')");
$pdo->exec('CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER, sort_order INTEGER DEFAULT 0)');
$pdo->exec('CREATE TABLE page (page_id INTEGER PRIMARY KEY, page_name TEXT, page_folder INTEGER, page_type TEXT, tree TEXT)');
$pdo->exec('CREATE TABLE catalog_pages (page_id INTEGER, product_group_id INTEGER)');
$pdo->exec("CREATE TABLE folder (folder_id INTEGER, folder_name TEXT, folder_parent TEXT, folder_archived TEXT DEFAULT '0')");
$pdo->exec('CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT, folder INTEGER)');
$pdo->exec('CREATE TABLE shared_components (id INTEGER PRIMARY KEY, system_region_config TEXT, tree_json TEXT)');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_placement.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_line.php');

function ws_bulk_sets_is($spec) { return false; }
function pg_recycle_bin_folder_ids() { return array(9); }

// The shop: 1 the top group, 10 Merch, 20 Plans, 30 Shirts under a category
// 3, 40 on a classic page, 50 in a list on a drafted page alone, 60 in a list
// inside another component, 70 narrowed to one product by its placement, 90 and
// 91 in lists from the highest number down: 90 without numbers, 91 with them.
foreach (array(array(1, 0), array(10, 1), array(20, 1), array(3, 1), array(30, 3), array(40, 1), array(50, 1), array(60, 1), array(70, 1), array(90, 1), array(91, 1)) as $group) {
	$pdo->exec("INSERT INTO product_groups VALUES (" . $group[0] . ", 'G" . $group[0] . "', " . $group[1] . ", '1', 'browse', '0')");
}

$ref = function ($sid, $placement = null) {
	return array('type' => 'shared_ref', 'props' => array('sharedId' => $sid) + ($placement ? array('placement' => $placement) : array()));
};
$list = function ($id, $group, $settings) use ($pdo) {
	$pdo->prepare('INSERT INTO shared_components VALUES (?, ?, NULL)')->execute(array($id, json_encode(array('regionType' => 'catalog_listing', 'product_group_id' => $group) + $settings)));
};
$page = function ($id, $name, $children, $folder = 2, $type = 'standard') use ($pdo) {
	$pdo->prepare('INSERT INTO page VALUES (?, ?, ?, ?, ?)')->execute(array($id, $name, $folder, $type, json_encode(array('type' => 'root', 'children' => $children))));
};
$first = array('group_navigation' => 'none', 'max_results' => 1, 'order_by_field' => 'sort_order', 'order_by_direction' => 'ASC');

$list(101, 10, array('group_navigation' => 'none'));
$list(102, 20, $first);
$list(103, 3, array());
$list(104, 30, array('group_navigation' => 'none'));
$list(105, 50, $first);
$list(106, 60, array('group_navigation' => 'none'));
$list(107, 70, array('max_results' => 12) + $first);
$list(109, 90, array('order_by_direction' => '') + $first);
$list(111, 91, array('order_by_direction' => 'DESC') + $first);
$list(112, 90, $first);
$list(108, 20, array('order_by_field' => 'price') + $first);
$pdo->prepare('INSERT INTO shared_components VALUES (110, NULL, ?)')->execute(array(json_encode($ref(106))));
$page(201, 'merch', array($ref(101)));
$page(202, 'subscribe', array(array('type' => 'section', 'children' => array($ref(102)))));
$page(203, 'shop', array($ref(103)));
$page(204, 'home', array($ref(104), $ref(108)));
$page(205, 'old-offer', array($ref(105)), 9);
$page(206, 'band', array($ref(110)));
$page(207, 'week', array($ref(107, array('max_results' => 1))));
$page(208, 'classic', array(), 2, 'catalog');
$page(209, 'membership', array($ref(102)));
$page(210, 'offer', array($ref(109)));
$page(211, 'top', array($ref(111)));
$page(212, 'offer-up', array($ref(112)));
$pdo->exec('INSERT INTO catalog_pages VALUES (208, 40)');

// Plans: one shown by its number, one behind it, one off sale.
$pdo->exec("INSERT INTO products VALUES (1, 'P-1', 'Monthly', '1', '0'), (2, 'P-2', 'Yearly', '1', '0'), (3, 'P-3', 'Old', '0', '0'), (4, 'P-4', '', '1', '0'), (5, 'NEW', 'New plan', '1', '0'), (6, 'OFF', 'Draft', '0', '0'), (7, 'P-7', 'Small box', '1', '0'), (8, 'P-8', 'Big box', '1', '0')");
$pdo->exec('INSERT INTO products_groups_xref VALUES (1, 20, 1), (2, 20, 2), (3, 20, 0), (4, 70, 5), (5, 20, 0), (6, 20, 0), (7, 90, 0), (8, 90, 0), (7, 91, 3), (8, 91, 1)');
$pdo->exec("INSERT INTO product_groups VALUES (80, 'Shirt', 10, '1', 'select', '0'), (81, 'Off shirt', 10, '0', 'select', '0')");

$set = array('enabled' => 1, 'images' => array('a.jpg'), 'variants' => array(array(), array()));
$line = function ($line) { return $line ? $line['text'] : ''; };

echo json_encode(array(
	'set_none'       => pg_new_variant_set_text(10),
	'set_drill'      => pg_new_variant_set_text(30),
	'set_classic'    => pg_new_variant_set_text(40),
	'set_drafted'    => pg_new_variant_set_text(50),
	'set_nested'     => pg_new_variant_set_text(60),
	'set_no_list'    => pg_new_variant_set_text(1),
	'set_no_group'   => pg_new_variant_set_text(0),
	'set_made'       => pg_new_item_text(0, 80),
	'set_made_off'   => pg_new_item_text(0, 81),
	'product_group'  => pg_new_item_text(0, 10),
	'product'        => pg_new_product_text(array(20), 5),
	'product_made'   => pg_new_item_text(5),
	'product_off'    => pg_new_item_text(6),
	'product_many'   => pg_new_product_text(array(10, 30)),
	'product_placed' => pg_new_product_text(array(70)),
	'product_draft'  => pg_new_product_text(array(50)),
	'product_no_dir' => pg_new_product_text(array(90)),
	'product_top'    => pg_new_product_text(array(91)),
	'card_set'       => $line(ws_picture_line_change('variant_set', 'create', 0, $set + array('parent_id' => array(10)))),
	'card_set_off'   => $line(ws_picture_line_change('variant_set', 'create', 0, array('enabled' => 0, 'parent_id' => array(10)) + $set)),
	'card_product'   => $line(ws_picture_line_change('product', 'create', 0, array('enabled' => 1, 'group_ids' => array(20)))),
	'card_products'  => $line(ws_picture_line_bulk(array('type' => 'product', 'action' => 'create', 'rows' => array(array('enabled' => 1, 'group_ids' => array(20)), array('enabled' => 1, 'group_ids' => array(10)))))),
	'card_update'    => $line(ws_picture_line_change('product', 'update', 5, array('enabled' => 1, 'images' => array()))),
), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
