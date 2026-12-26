<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the products of Edit Offer (edit_offer.php): the page carries
 * those the offer names, a deleted one left out and a binned or disabled one
 * by its name, and its product lists search the others on the server.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// Runs $body against six products; the shared search is stood in for by a
// match on the name, the code DISK ranked first. "read" counts the rows read.
function offer_product_search_run($body)
{
	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/../tests/helpers/sqlite.php';
$GLOBALS['pdo'] = pg_test_sqlite();
$GLOBALS['pdo']->exec("CREATE TABLE products (id INTEGER, name TEXT, short_description TEXT, enabled INTEGER, recycled INTEGER, price INTEGER)");
foreach (array("1,'DISK','Zebra lamp',1,0,100", "2,'LMP-2','Amber lamp',1,0,200", "3,'LMP-3','',0,0,300", "4,'LMP-4','Lamp in the bin',1,1,400", "5,'CHR','Aa chair',1,1,500", "6,'TBL','Table',1,0,600") as $row) {
	$GLOBALS['pdo']->exec("INSERT INTO products VALUES ($row)");
}
$GLOBALS['read'] = 0;
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) { $rows = $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); $GLOBALS['read'] += count($rows); return $rows; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function pg_catalog_bin_ready() { return true; }
function pg_catalog_bin_live_sql($table) { return " AND ($table.recycled = '0')"; }
function pg_product_search_sql($q) { return "(name LIKE '%" . e($q) . "%' OR short_description LIKE '%" . e($q) . "%')"; }
function pg_product_search_order_sql($q) { return "CASE WHEN name = 'DISK' THEN 0 ELSE 1 END, "; }
define('BASE_CURRENCY_SYMBOL', '$');
require $pg_dir . '/edit_offer_f.php';
PHP
	. "\n" . $body);
}

function test_offer_product_search_finds_live_products_best_first()
{
	$r = offer_product_search_run('echo json_encode(array(
		"found" => _pg_offer_product_search(" lamp "),
		"codes" => array_column(_pg_offer_product_search("LMP"), "text"),
		"none" => array(_pg_offer_product_search(""), _pg_offer_product_search(null), _pg_offer_product_search(array("a")), _pg_offer_product_search("nothing"))));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(1, 2), array_column($r['found'], 'id'), 'the best match first, the one in the Recycle Bin left out');
	pg_assert_same(array('id' => 2, 'code' => 'LMP-2', 'label' => 'Amber lamp', 'enabled' => 1, 'recycled' => 0, 'price' => 200, 'text' => 'Amber lamp · LMP-2'), $r['found'][1], 'what the editor keeps of a product and the line the list shows');
	pg_assert_same(array('LMP-3 · LMP-3 [DISABLED]', 'Amber lamp · LMP-2'), $r['codes'], 'a product off sale is offered and says so; one without a name shows its code');
	pg_assert_same(array(array(), array(), array(), array()), $r['none'], 'nothing typed, nothing found');
}

function test_offer_page_carries_only_the_products_it_names()
{
	$r = offer_product_search_run('$state = array(
			"conditions" => array(array("type" => "subtotal", "amount" => 5), array("type" => "products", "product_ids" => array(6, 3, 99), "quantity" => 1)),
			"actions" => array(array("type" => "discount product", "product_id" => 4), array("type" => "discount order", "product_id" => 0), array("type" => "add product", "product_id" => 6)));
		$ids = _pg_offer_named_product_ids($state);
		$named = _pg_offer_products($ids);
		$read = $GLOBALS["read"];
		echo json_encode(array("ids" => $ids, "named" => $named, "read" => $read,
			"nothing" => _pg_offer_products(array()), "read_nothing" => $GLOBALS["read"] - $read,
			"all" => count(_pg_offer_products()), "first" => _pg_offer_first_product_id()));');

	if ($r === null) {
		return;
	}

	pg_assert_false(isset($r['error']), isset($r['error']) ? $r['error'] : 'ran');
	pg_assert_same(array(6, 3, 99, 4), $r['ids'], 'each product of the conditions and the results once');
	pg_assert_same(array(3, 4, 6), array_column($r['named'], 'id'), 'only these are read; a deleted one is not there');
	pg_assert_same(array('LMP-3', 'Lamp in the bin', 'Table'), array_column($r['named'], 'label'), 'one off sale and one in the bin keep their names');
	pg_assert_same(array(0, 1, 0), array_column($r['named'], 'recycled'), 'the bin is flagged');
	pg_assert_same(array(3, array(), 0), array($r['read'], $r['nothing'], $r['read_nothing']), 'no other product is read');
	pg_assert_same(6, $r['all'], 'the callers that ask for all still get all');
	pg_assert_same(3, $r['first'], 'the gift template starts with the first live product by name');
}

function test_offer_product_search_asks_for_the_screens_right()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_offer.php');
	$branch = substr($screen, strpos($screen, "if ((\$_GET['request'] ?? '') === 'products') {"));
	$branch = substr($branch, 0, strpos($branch, '$user = validate_user();'));

	pg_assert_contains("(USER_MANAGE_ECOMMERCE !== true)", $branch, 'the right of validate_ecommerce_access()');
	pg_assert_true(strpos($branch, 'http_response_code(403);') < strpos($branch, '_pg_offer_product_search('), 'refused before anything is searched');
	pg_assert_contains('_pg_offer_products(array_merge(_pg_offer_named_product_ids($state)', $screen, 'the page carries the named products');

	$editor = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/offer_editor.js');
	pg_assert_contains('?request=products" data-pg-min-length="2"', $editor, 'the lists search the server');
	pg_assert_contains("return held.indexOf(p.id) < 0;", $editor, 'a product the condition holds is not offered again');
}
