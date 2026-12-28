<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what the shop's catalog, product and search pages read for their rows
 * over a shop in an in-memory SQLite database and prints the answers with the
 * number of statements they took as JSON: the group menu, the designed
 * Catalog's group tree, the addresses and price ranges of a list, and the
 * simple site search. argv[1] groups, some switched off, in the Recycle Bin,
 * shown on the product page, or without an address name, and a parent_id ring;
 * as many products and pages. The functions are the product's own, read from
 * its files; only mysqli_*() is replaced. A process of its own, because the
 * test runner has the real db_*().
 *
 * Not a test file.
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

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PATH', '/');

class db { public static $con = true; }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ran = array();

function groups_query($connection, $sql)
{
	global $pdo, $ran;

	$ran[] = (string) preg_replace('/\s+/', ' ', trim($sql));

	return new ArrayIterator(array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)));
}

function groups_assoc($rows)
{
	$row = $rows->current();
	$rows->next();

	return $row;
}

function groups_row($rows)
{
	$row = groups_assoc($rows);

	return is_array($row) ? array_values($row) : $row;
}

function pg_widget_load($family) {}
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function output_error($message) { throw new RuntimeException($message); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
// Without the page's memory: what a page asks twice is counted twice here.
function db_page_items($query) { return db_items($query); }
function pg_catalog_bin_live_sql($table) { return " AND ($table.recycled = '0')"; }
function encode_url_path($path) { return implode('/', array_map('rawurlencode', explode('/', $path))); }
// Keeps the rows whose prices, tax note and content are read together.
function pg_market_prices_read($products) { $GLOBALS['prices_read'][] = $products; }
function pg_market_pricing() { return false; }
function pg_tax_note_due($product_ids) { return false; }
function pg_product_price_shown($id, $base, $offer = null) { return array('list' => (int) $base, 'price' => (int) ($offer ?? $base), 'market' => false); }
function pg_unit_price_of($id, $minor) { return ''; }
function pg_page_region_read_sql() { return '1'; }
function pg_page_tree_sql_expr() { return "COALESCE(NULLIF(page.page_tree_json, ''), style.style_tree_json)"; }
function pg_tree_search_components() { return array(); }
function pg_tree_search_plain_text($tree, array $components = array()) { return implode("\n", (array) $tree); }
// What the visitor may open: no page lists group 1, and the groups named here
// are listed by pages closed to them (false) or open (true).
function pg_catalog_reach_visitor() { return $GLOBALS['reach']; }

require_once(__DIR__ . '/function_text.php');
pg_test_functions_define(array(
	'includes/fn/core.php' => array('pg_db_counters', 'pg_db_run', 'pg_db_bind', 'db_q', 'pg_db_kept', 'pg_db_is_keeping',
		'pg_db_keepable', 'pg_db_written_words', 'pg_db_kept_drop', 'pg_db_keep', 'pg_db_kept_answer', 'db_item', 'db_items', 'db_values'),
	'includes/fn/ecommerce.php' => array('get_product_groups', 'get_price_range'),
	'includes/fn/unit_price.php' => array('pg_unit_price_lowest'),
	'includes/fn/content.php' => array('get_catalog_item_address_name_from_id'),
	'includes/fn/classic_catalog.php' => array('pg_catalog_items_read', 'pg_catalog_items_address', 'pg_catalog_set_on_sale_sql'),
	'includes/fn/widgets.php' => array('_pg_sw_search_groups_read', 'pg_search_page_collections'),
	'includes/fn/widgets_catalog.php' => array('pg_catalog_child_groups_sql', '_pg_render_catalog_group_tree', '_pg_catalog_group_tree_read',
		'pg_catalog_group_tree_level', 'pg_catalog_group_link', '_pg_catalog_group_subtree_ids'),
	'includes/fn/catalog_reach.php' => array('pg_catalog_open_below_sql', 'pg_catalog_closed_below', 'pg_catalog_group_closed', 'pg_catalog_closed_products'),
	'includes/fn/page_list.php' => array('pg_page_list_folder_styles'),
	'get_search_results.php' => array('pg_search_simple_matches'),
), '', function ($code) {
	return str_replace(array('mysqli_query(', 'mysqli_fetch_assoc(', 'mysqli_fetch_row('), array('groups_query(', 'groups_assoc(', 'groups_row('), preg_replace('/^\s*require_once\(.*$/m', '', $code));
});

// Group 1 is the top. Each group hangs under one of the ten before the
// middle, so that a tree of any size is as deep; the sort orders repeat, and
// so do some names.
$pdo->exec('CREATE TABLE product_groups (id INTEGER, parent_id INTEGER, name, address_name, sort_order INTEGER, display_type, enabled INTEGER, recycled INTEGER)');
$pdo->exec("INSERT INTO product_groups VALUES (1, 0, 'All', 'all', 0, 'browse', 1, 0)");

for ($i = 2; $i <= (int) $argv[1]; $i++) {
	$pdo->exec("INSERT INTO product_groups VALUES ($i, " . (($i < 12) ? max(1, $i - 3) : (2 + $i % 10)) . ", 'Group " . ($i % 7) . "', "
		. (($i % 5) ? "'group-$i'" : "''") . ', ' . ($i % 3) . ", '" . (($i % 13) ? 'browse' : 'select') . "', " . (($i % 17) ? 1 : 0) . ', ' . (($i % 11) ? 0 : 1) . ')');
}

// A ring of two groups, below no other.
$pdo->exec("INSERT INTO product_groups VALUES (9001, 9002, 'One', 'one', 0, 'browse', 1, 0), (9002, 9001, 'Two', 'two', 0, 'browse', 1, 0)");

// The same walk asked group by group, straight from the table.
function groups_by_one($id, $and, $columns, $level = 0, array $above = array())
{
	global $pdo;

	$above[$id] = true;
	$own = $pdo->query("SELECT $columns FROM product_groups WHERE id = $id")->fetch(PDO::FETCH_ASSOC) ?: array();
	$list = array(array_map('strval', $own) + array('level' => $level));

	foreach ($pdo->query("SELECT id FROM product_groups WHERE parent_id = $id $and ORDER BY sort_order, name, id")->fetchAll(PDO::FETCH_COLUMN) as $child) {
		if (!isset($above[$child])) {
			$list = array_merge($list, groups_by_one((int) $child, $and, $columns, $level + 1, $above));
		}
	}

	return $list;
}

$answer = array();

foreach (array(
	'menu' => array(1, array('display_type' => 'browse', 'status' => 'enabled', 'address' => true), "AND enabled = 1 AND display_type = 'browse'"),
	'live' => array(1, array('live' => true), 'AND recycled = 0'),
	'off' => array(1, array('status' => 'disabled'), 'AND enabled = 0'),
	'whole' => array(1, array(), ''),
	'middle' => array(5, array('live' => true), 'AND recycled = 0'),
	'ring' => array(9001, array(), ''),
	'gone' => array(777777, array('address' => true), ''),
	'none' => array(0, array(), ''),
) as $name => $case) {
	$ran = array();
	$list = get_product_groups(array('id' => $case[0]) + $case[1]);
	$answer[$name] = array('list' => $list, 'ran' => count($ran),
		'expected' => groups_by_one($case[0], $case[2], isset($case[1]['address']) ? 'id, name, address_name' : 'id, name'));
}

// A list of groups and products, one of each gone.
$pdo->exec('CREATE TABLE products (id INTEGER, address_name, price INTEGER, enabled INTEGER, selection_type)');
$pdo->exec('CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER)');
$items = array(array('type' => 'product group', 'id' => '888888'), array('type' => 'product', 'id' => '888888'));

for ($i = 1; $i <= (int) $argv[1]; $i++) {
	$pdo->exec("INSERT INTO products VALUES ($i, " . (($i % 9) ? "'product-$i'" : "''") . ', ' . (1000 + $i * 37 % 501) . ', ' . (($i % 10) ? 1 : 0) . ", '" . (($i % 7) ? 'quantity' : 'donation') . "')");
	$pdo->exec("INSERT INTO products_groups_xref VALUES ($i, $i), ($i, " . (1 + $i % 20) . ')');
	$items[] = array('type' => 'product group', 'id' => (string) $i);
	$items[] = array('type' => 'product', 'id' => (string) $i);
}

// The designed Catalog's tree, and the same drawn with a query a group. The
// ring is drawn from inside, down to the depth the tree stops at.
function groups_tree_by_one($parent_id, $depth = 0)
{
	$rows = ($depth > 6) ? array() : db_items(pg_catalog_child_groups_sql($parent_id, 'id, name, address_name, display_type', pg_catalog_open_below_sql($parent_id)['groups']));

	return $rows ? pg_catalog_group_tree_level($rows, '/shop/', 5, '/item/', $depth, 'groups_tree_by_one', 'stock=1') : '';
}

$everything = array('any' => false, 'all' => false, 'groups' => array());
$some = array('any' => true, 'all' => false, 'groups' => array(4 => false, 7 => true, 8 => false, 30 => false));

foreach (array('tree' => array(1, $everything), 'tree of the shop' => array(0, $everything), 'tree with closed groups' => array(1, $some), 'tree of a ring' => array(9001, $everything)) as $name => $case) {
	$reach = $case[1];
	$expected = groups_tree_by_one($case[0]);
	$ran = array();
	$answer[$name] = array('list' => _pg_render_catalog_group_tree($case[0], '/shop/', '/shop', 5, '/item/', 0, 'stock=1'), 'ran' => count($ran), 'expected' => $expected);
}

$discounted = array(3 => 900, 22 => 800, 41 => 5);
$expected = array();
$list = array();

foreach ($items as $item) {
	$expected[] = array(get_catalog_item_address_name_from_id($item['id'], $item['type']), ($item['type'] === 'product') ? null : get_price_range($item['id'], $discounted));
}

// The products of the groups come first, with the groups' own read.
$prices_read = array();
$ran = array();
$read = pg_catalog_items_read($items);
$list_prices = array_slice($prices_read, -1);

foreach ($items as $item) {
	$list[] = array(pg_catalog_items_address($read, $item), ($item['type'] === 'product') ? null : get_price_range($item['id'], $discounted, $read['groups']));
}

$answer['prices of the list'] = array('list' => $list_prices, 'ran' => 0, 'expected' => array($items));
$answer['list'] = array('list' => $list, 'ran' => count($ran), 'expected' => $expected);

// The simple search over as many pages: a style of their own with its
// collection, one from the folder above, or none; words in the regions of the
// collection shown, of the other one, and in a design.
foreach (array(
	'CREATE TABLE folder (folder_id INTEGER, folder_parent INTEGER, folder_level INTEGER, folder_style INTEGER)',
	'INSERT INTO folder VALUES (1, 0, 0, 0), (2, 1, 1, 12), (3, 2, 2, 0)',
	'CREATE TABLE style (style_id INTEGER, collection, style_tree_json)',
	"INSERT INTO style VALUES (11, 'a', NULL), (12, 'b', NULL), (13, '', '[\"Lemon in the style\"]')",
	'CREATE TABLE page (page_id INTEGER, page_style INTEGER, page_tree_json)',
	'CREATE TABLE pregion (pregion_page INTEGER, collection, pregion_content)',
) as $sql) {
	$pdo->exec($sql);
}

$pages = array();
$expected = array();

for ($i = (int) $argv[1]; $i >= 1; $i--) {
	$style = array(0, 11, 12, 13)[$i % 4];
	$folder = 1 + $i % 3;
	$pages[$i] = array('style' => $style, 'folder' => $folder);
	$pdo->exec("INSERT INTO page VALUES ($i, $style, " . (($i % 5) ? 'NULL' : "'[\"lemon LEMON\", \"tea\"]'") . ')');
	$pdo->exec("INSERT INTO pregion VALUES ($i, 'a', '" . str_repeat('Lemon ', $i % 3) . "'), ($i, 'a', 'lemonade'), ($i, 'b', '" . str_repeat('LEMON ', $i % 6) . "')");
	$shows_b = ($style === 12) || (($style === 0) && ($folder > 1));
	$found = ($shows_b ? $i % 6 : $i % 3 + 1) + (($style === 0) ? 0 : (($i % 5) ? (($style === 13) ? 1 : 0) : 2));

	if ($found) {
		$expected[] = array($i, $found);
	}
}

$ran = array();
$found = pg_search_simple_matches($pages, 'Lemon');
$answer['search'] = array('list' => array_map(null, array_keys($found), array_values($found)), 'ran' => count($ran), 'expected' => $expected);

echo json_encode($answer);
