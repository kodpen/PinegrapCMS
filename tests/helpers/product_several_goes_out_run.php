<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What leaves the shop of a gasket (product 7) that has the plain attribute
 * Color and the marked attribute Fits with three options, out of a small shop
 * in SQLite: the feed's values, the pack and pick sheets' texts, the facts an
 * assistant writes from and a marketplace listing's attributes, as JSON. A
 * process of its own, because the test runner has the real db_items().
 * Usage: php product_several_goes_out_run.php <json: marked (attribute ids),
 *        definitions (a marketplace category's), chosen (the article's answers)>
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attributes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_several.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_several_options.php');

$pg_shop = new PDO('sqlite::memory:');
$pg_shop->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pg_shop->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT)');
$pg_shop->exec('CREATE TABLE product_groups (id INTEGER PRIMARY KEY, name TEXT, display_type TEXT)');
$pg_shop->exec('CREATE TABLE product_attributes (id INTEGER PRIMARY KEY, name TEXT, label TEXT, several INT)');
$pg_shop->exec('CREATE TABLE product_attribute_options (id INTEGER PRIMARY KEY, product_attribute_id INT, label TEXT, no_value INT, sort_order INT)');
$pg_shop->exec('CREATE TABLE products_groups_xref (product INT, product_group INT, sort_order INT)');
$pg_shop->exec('CREATE TABLE products_attributes_xref (product_id INT, attribute_id INT, option_id INT, sort_order INT)');
$pg_shop->exec("INSERT INTO products VALUES (7, 'GASKET'), (8, 'PLAIN')");
$pg_shop->exec("INSERT INTO product_attributes VALUES (1, 'color-code', 'Color:', 0), (9, 'Fits', '', 0)");
$pg_shop->exec("INSERT INTO product_attribute_options VALUES (10, 1, 'Red', 0, 1), (91, 9, 'A', 0, 1), (92, 9, 'B', 0, 2), (93, 9, 'C', 0, 3), (94, 9, 'None', 1, 4)");
// Written by another hand: neither in the attribute's order nor after the color.
$pg_shop->exec('INSERT INTO products_attributes_xref VALUES (7, 9, 93, 1), (7, 9, 91, 2), (7, 1, 10, 3), (7, 9, 92, 4), (7, 9, 94, 5), (8, 1, 10, 1)');

function pg_schema_has() { return true; }
function pg_catalog_bin_ready() { return false; }
function pg_tr_active() { return false; }
function pg_tr_source_language() { return 'en'; }
function pg_tr_data_text($text) { return $text; }
function mp_match_text_pick($texts, $wanted) { $at = array_search(mb_strtolower(trim((string) $wanted)), array_map('mb_strtolower', array_values($texts)), true); return ($at === false) ? null : $at; }
function e($value) { return str_replace("'", "''", (string) $value); }
function db_items($sql) { global $pg_shop; return $pg_shop->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return array_map('current', db_items($sql)); }

// The readers asked, without the files' other needs.
foreach (array('fn/pack' => array('pg_pack_product_facts'), 'fn/ai_write' => array('pg_ai_write_facts'),
	'api/outbound/listings' => array('mp_listing_attributes', 'mp_listing_attributes_of', 'mp_listing_variant_value', 'mp_listing_value')) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php'));

	foreach ($names as $name) {
		if (!preg_match('/^function ' . $name . '\\(.*?^}/ms', $source, $found)) {
			echo $name . ' is not in ' . $file . '.php';
			exit;
		}

		eval($found[0]);
	}
}

$input = json_decode((string) $argv[1], true);

if ($input['marked']) {
	$pg_shop->exec('UPDATE product_attributes SET several = 1 WHERE id IN (' . implode(',', array_map('intval', $input['marked'])) . ')');
}

$rows = pg_product_several_rows(array(7, 8));
$pack = pg_pack_product_facts(array(7, 8));
$facts = pg_ai_write_facts('product', 7);

echo json_encode(array(
	'feed'    => array_map('pg_product_option_values', $rows),
	'pack'    => array(7 => $pack[7]['options'], 8 => $pack[8]['options']),
	'facts'   => $facts['attributes'],
	'listing' => mp_listing_attributes($input['definitions'], $input['chosen'], 7),
));
