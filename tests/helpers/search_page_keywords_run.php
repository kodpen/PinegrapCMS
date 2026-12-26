<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Builds and takes down the tag cloud rows of search results pages over a
 * small and a larger shop in SQLite, with the functions of
 * includes/fn/seo.php, and prints the rows and the number of statements as
 * JSON. A process of its own, because the test runner has the real db_q().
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
$pg_shop->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, enabled INT, keywords TEXT)');
$pg_shop->exec("CREATE TABLE product_groups (id INTEGER PRIMARY KEY, name TEXT, parent_id INT, sort_order INT DEFAULT 0, display_type TEXT, keywords TEXT DEFAULT '')");
$pg_shop->exec('CREATE TABLE products_groups_xref (product INT, product_group INT)');
$pg_shop->exec('CREATE TABLE tag_cloud_keywords (id INTEGER PRIMARY KEY, keyword TEXT, item_id INT, item_type TEXT)');
$pg_shop->exec('CREATE TABLE tag_cloud_keywords_xref (search_results_page_id INT, item_id INT, item_type TEXT)');

$pg_statements = 0;

class pg_shop_result
{
	public $rows;
	public function __construct($rows) { $this->rows = $rows; }
}

function lang($text) { return $text; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function output_error($text) { throw new Exception($text); }
function pg_shop_fetch($result) { return array_shift($result->rows); }
function pg_shop_query($sql)
{
	global $pg_shop, $pg_statements;

	$pg_statements++;

	return new pg_shop_result($pg_shop->query($sql)->fetchAll(PDO::FETCH_ASSOC));
}
function db_q($sql, $params = array())
{
	$pieces = explode('?', $sql);
	$bound = array_shift($pieces);

	foreach ($pieces as $index => $piece) {
		$bound .= "'" . escape($params[$index]) . "'" . $piece;
	}

	return pg_shop_query($bound);
}

// A result here is no mysqli result, so the rows are asked and fetched
// another way.
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/seo.php'));

foreach (array(
	'get_product_groups_in_product_group_tree',
	'delete_tag_cloud_keywords_for_search_results_page',
	'pg_tag_cloud_insert_rows',
	'update_tag_cloud_keywords_for_search_results_page_product_group',
) as $function) {
	if (preg_match('/^function ' . $function . '\(.*?^}/ms', $source, $found)) {
		eval(str_replace(array('mysqli_query(db::$con, ', 'mysqli_fetch_assoc('), array('pg_shop_query(', 'pg_shop_fetch('), $found[0]));
	}
}

if (preg_match('/^function pg_tcw_keywords\(.*?^}/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_tag_cloud.php')), $found)) {
	eval($found[0]);
}

function db_items($sql) { return pg_shop_query($sql)->rows; }
function pg_catalog_bin_ready() { return false; }
function pg_tcw_binned_item_sql($ready) { return ''; }

function pg_shop_rows()
{
	global $pg_shop;

	return array(
		'keywords' => $pg_shop->query("SELECT item_type || ' ' || item_id || ' ' || keyword FROM tag_cloud_keywords ORDER BY id")->fetchAll(PDO::FETCH_COLUMN),
		'members'  => $pg_shop->query("SELECT search_results_page_id || ' ' || item_type || ' ' || item_id FROM tag_cloud_keywords_xref ORDER BY rowid")->fetchAll(PDO::FETCH_COLUMN),
	);
}

$pg_shop->exec("INSERT INTO product_groups (id, name, parent_id, display_type, keywords) VALUES
	(1, 'All', 0, 'browse', ''), (2, 'Shoes', 1, 'browse', 'not read'), (3, 'Hats', 1, 'browse', ''), (4, 'Set', 3, 'select', 'set, ,hat')");
$pg_shop->exec("INSERT INTO products (id, name, enabled, keywords) VALUES
	(11, 'A', 1, ' Ayakkabı,ayakkabı , İstanbul,,Ayakkabı'),
	(12, 'B', 1, '10,10.0,010,ten'),
	(13, 'C', 0, 'off sale'),
	(14, 'D', 1, ''),
	(15, 'E', 1, 'hat,it''s')");
$pg_shop->exec('INSERT INTO products_groups_xref (product, product_group) VALUES (11, 2), (12, 2), (13, 2), (12, 3), (14, 3), (15, 3), (15, 4), (77, 3)');
// 77 is a product that is gone. A page's own keyword under the number of a product, and one kept from before.
$pg_shop->exec("INSERT INTO tag_cloud_keywords (keyword, item_id, item_type) VALUES ('page word', 11, 'page')");

$out = array();

update_tag_cloud_keywords_for_search_results_page_product_group(100, 1);
$out['built'] = pg_shop_rows();

update_tag_cloud_keywords_for_search_results_page_product_group(200, 3);
$out['second_page'] = pg_shop_rows();

// A second build of one save, and the words the Tag Cloud widget reads.
update_tag_cloud_keywords_for_search_results_page_product_group(200, 3);
$out['built_again'] = pg_shop_rows();
$out['cloud'] = pg_tcw_keywords(array('page_id' => 100, 'search_catalog_items' => 1));

// Membership rows an earlier version wrote more than once.
$pg_shop->exec('INSERT INTO tag_cloud_keywords_xref SELECT * FROM tag_cloud_keywords_xref WHERE search_results_page_id = 100');
$out['cloud_of_repeats'] = pg_tcw_keywords(array('page_id' => 100, 'search_catalog_items' => 1));

delete_tag_cloud_keywords_for_search_results_page(100);
$out['first_down'] = pg_shop_rows();

$pg_statements = 0;
delete_tag_cloud_keywords_for_search_results_page(999);
$out['no_search_page'] = array('statements' => $pg_statements, 'same' => (pg_shop_rows() === $out['first_down']));

delete_tag_cloud_keywords_for_search_results_page(200);
$out['both_down'] = pg_shop_rows();

// 1,201 products more, three keywords each.
$pg_shop->beginTransaction();

for ($id = 1000; $id <= 2200; $id++) {
	$pg_shop->exec("INSERT INTO products (id, name, enabled, keywords) VALUES ($id, 'P$id', 1, 'a$id,b$id,shared')");
	$pg_shop->exec("INSERT INTO products_groups_xref (product, product_group) VALUES ($id, 2)");
}

$pg_shop->commit();

$pg_statements = 0;
update_tag_cloud_keywords_for_search_results_page_product_group(100, 2);
$rows = pg_shop_rows();
$expected = array();

for ($id = 1000; $id <= 2200; $id++) {
	array_push($expected, "product $id a$id", "product $id b$id", "product $id shared");
}

$out['large'] = array(
	'statements' => $pg_statements,
	'in_order'   => (array_slice($rows['keywords'], -count($expected)) === $expected),
	'members'    => count($rows['members']),
);

$pg_statements = 0;
delete_tag_cloud_keywords_for_search_results_page(100);
$rows = pg_shop_rows();
$out['large_down'] = array('statements' => $pg_statements, 'keywords' => $rows['keywords'], 'members' => count($rows['members']));

echo json_encode($out);
