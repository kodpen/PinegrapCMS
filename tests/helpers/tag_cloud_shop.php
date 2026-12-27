<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An empty shop in SQLite with the tag cloud functions of includes/fn/seo.php,
 * includes/fn/tag_cloud_products.php and includes/fn/widgets_tag_cloud.php,
 * for the runs that build tag clouds. Each run is a process of its own,
 * because the test runner has the real db_q().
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
$pg_shop->exec('CREATE TABLE search_results_pages (page_id INT, search_catalog_items INT, product_group_id INT)');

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
	'pg_tag_cloud_groups',
	'delete_tag_cloud_keywords_for_search_results_page',
	'pg_tag_cloud_insert_rows',
	'update_tag_cloud_keywords_for_search_results_page_product_group',
	'update_tag_cloud_keywords_for_search_results_page_type',
) as $function) {
	if (preg_match('/^function ' . $function . '\(.*?^}/ms', $source, $found)) {
		eval(str_replace(array('mysqli_query(db::$con, ', 'mysqli_fetch_assoc('), array('pg_shop_query(', 'pg_shop_fetch('), $found[0]));
	}
}

if (preg_match('/^function pg_product_group_covers\(.*?^}/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/content.php')), $found)) {
	eval($found[0]);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/tag_cloud_products.php');

foreach (array('pg_tcw_keywords', 'pg_tcw_widget_keywords', 'pg_tcw_merge_keywords') as $function) {
	if (preg_match('/^function ' . $function . '\(.*?^}/ms', str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_tag_cloud.php')), $found)) {
		eval($found[0]);
	}
}

define('ECOMMERCE', true);

function db($sql) { return pg_shop_query($sql); }
function db_items($sql) { return pg_shop_query($sql)->rows; }
function db_item($sql) { $rows = pg_shop_query($sql)->rows; return $rows ? $rows[0] : null; }
function db_value($sql) { $rows = pg_shop_query($sql)->rows; return $rows ? reset($rows[0]) : ''; }
function pg_catalog_bin_live_sql($table) { return ''; }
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
