<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks a new product's check and a bulk create's (product_reach.php and
 * bulk.php of the Workspace) over a small shop in SQLite and prints their
 * answers as JSON, with the groups' names as a card shows them. A process of its own, because the test runner has the
 * real db_items().
 * Usage: php new_product_variant_run.php <json: check (values of one
 *        product, name => values), rows (lists of rows, name => rows)>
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/variant_set_members.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_several.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_several_options.php');

$pg_shop = new PDO('sqlite::memory:');
$pg_shop->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_shop->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, address_name TEXT)');
$pg_shop->exec('CREATE TABLE product_groups (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT, display_type TEXT, address_name TEXT)');
$pg_shop->exec('CREATE TABLE product_attributes (id INTEGER PRIMARY KEY, name TEXT)');
$pg_shop->exec('CREATE TABLE product_attribute_options (id INTEGER PRIMARY KEY, product_attribute_id INT)');
$pg_shop->exec('CREATE TABLE product_groups_attributes_xref (product_group_id INT, attribute_id INT)');
$pg_shop->exec('CREATE TABLE products_groups_xref (product INT, product_group INT)');
$pg_shop->exec('CREATE TABLE products_attributes_xref (product_id INT, attribute_id INT, option_id INT)');
// The set 5 varies on Color (1: 11 red, 12 blue) and Size (2: 21 small,
// 22 large) and has one variant, red and small; 6 is a browse group.
$pg_shop->exec("INSERT INTO products VALUES (9, 'SHIRT-RED-S', 'red-mug')");
$pg_shop->exec("INSERT INTO product_groups VALUES (5, 'shirt-set', 'Linen shirt', 'select', 'linen-shirts'), (6, 'summer', 'Summer', 'browse', 'summer')");
$pg_shop->exec("INSERT INTO product_attributes VALUES (1, 'Color'), (2, 'Size')");
$pg_shop->exec('INSERT INTO product_attribute_options VALUES (11, 1), (12, 1), (21, 2), (22, 2)');
$pg_shop->exec('INSERT INTO product_groups_attributes_xref VALUES (5, 1), (5, 2)');
$pg_shop->exec('INSERT INTO products_groups_xref VALUES (9, 5), (9, 6)');
$pg_shop->exec('INSERT INTO products_attributes_xref VALUES (9, 1, 11), (9, 2, 21)');

function pg_schema_has() { return false; }
function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { global $pg_shop; return $pg_shop->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function pg_market_list() { return array(3 => array('id' => 3)); }
function ws_pr_load() {}

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) $text['vars']) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}

// The functions asked, without the files' other needs.
foreach (array('product_reach' => array('ws_pr_field_names', 'ws_pr_fit_sentence', 'ws_pr_address_taken_sql', 'ws_pr_check'), 'product_reach_fields' => array('ws_pf_show'), 'bulk' => array('ws_bulk_create_variants')) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php'));

	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\\(.*?^}/ms', $source, $found)) {
			echo $name . ' is not in ' . $file . '.php';
			exit;
		}

		eval($found[0]);
	}
}

$input = json_decode((string) $argv[1], true);
$out = array('check' => array(), 'rows' => array(), 'groups' => ws_pf_show('product', 'group_ids', array(6, 5, 77)));

foreach ($input['check'] as $name => $values) {
	$out['check'][$name] = ws_pr_check(array('id' => 1), 'create', null, $values);
}

foreach ($input['rows'] as $name => $rows) {
	$out['rows'][$name] = ws_bulk_create_variants($rows);
}

echo json_encode($out);
