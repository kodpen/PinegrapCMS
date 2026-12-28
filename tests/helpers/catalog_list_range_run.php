<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the range and the tick of a designed Catalog List
 * (includes/fn/catalog_list_range.php) of a shop in an in-memory SQLite
 * database and prints the answers as JSON. A process of its own, because the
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

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	echo json_encode(array('skipped' => true));
	exit;
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$ran = 0;
$comma = false;

function db_items($sql)
{
	$GLOBALS['ran']++;

	return array_map(function ($row) {
		return array_map(function ($value) { return ($value === null) ? null : (string) $value; }, $row);
	}, $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC));
}

function pg_product_attribute_title($label, $name) { return ((string) $label !== '') ? $label : $name; }
function pg_product_attribute_title_alone($title) { return rtrim($title, ': '); }
function db_values($sql) { return array_map('current', db_items($sql)); }
function pg_catalog_reach_visitor() { return array('any' => true); }
function pg_catalog_closed_products(array $ids) { return array_intersect_key(array(10 => true), array_flip($ids)); }
function pg_product_attribute_settings() { return $GLOBALS['settings']; }
function pg_number_separators() { return $GLOBALS['comma'] ? array('decimal' => ',', 'thousands' => '.') : array('decimal' => '.', 'thousands' => ','); }

// The functions $names of a file, from its own text.
function range_load($file, array $names)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		if (!preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $found)) {
			throw new RuntimeException($name . '() is not in ' . $file);
		}

		eval($found[0]);
	}
}

function h($text)
{
	return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

foreach (file(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_kinds.php') as $line) {
	if (preg_match("/^define\('PG_ATTRIBUTE_\w+', '\w+'\);/", $line)) {
		eval($line);
	}
}

range_load('includes/fn/text_direction.php', array('pg_posted_digits'));
range_load('includes/fn/catalog_reach.php', array('pg_catalog_open_holders_sql'));
range_load('includes/fn/order_currency.php', array('pg_amount_typed_figure', 'pg_amount_typed_unreadable'));
range_load('includes/fn/designer.php', array('_pg_once_state'));
range_load('includes/fn/product_attribute_kinds_write.php', array('pg_product_attribute_amount_text'));
eval(preg_replace('/^(<\?php|require_once\(.*)$/m', '', str_replace("\r\n", "\n", file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/catalog_list_range.php'))));

$settings = array(
	1 => array('kind' => 'color', 'role' => 'choice'),
	5 => array('kind' => 'number', 'role' => 'choice'),
	6 => array('kind' => 'number', 'role' => 'view'),
	7 => array('kind' => 'yesno', 'role' => 'quality'),
);
$kinds = pg_catalog_range_kinds();

$pdo->exec('CREATE TABLE products (id INTEGER, enabled INTEGER)');
$pdo->exec('CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER)');
$pdo->exec('CREATE TABLE products_attributes_xref (product_id INTEGER, attribute_id INTEGER, option_id INTEGER)');
$pdo->exec('CREATE TABLE product_attributes (id INTEGER, name, label)');
$pdo->exec('CREATE TABLE product_attribute_options (id INTEGER, product_attribute_id INTEGER, label, no_value INTEGER, amount NUMERIC)');
$pdo->exec("INSERT INTO product_attributes VALUES (5, 'Length', ''), (7, 'dish', 'Dishwasher safe'), (8, 'Secret', '')");
$pdo->exec("INSERT INTO product_attribute_options VALUES (51, 5, '9', 0, 9), (52, 5, '10', 0, 10), (53, 5, '100', 0, 100), (54, 5, '2,5', 0, 2.5),
	(55, 5, '-4', 0, -4), (56, 5, 'Custom', 0, 0), (57, 5, '0', 0, 0), (58, 5, 'No Thanks', 1, 0), (59, 5, '900', 0, 900), (71, 7, 'Yes', 0, 0), (72, 7, 'No', 1, 0)");

// Products 1 to 8 have the options 51 to 58; 9 is switched off and 10 stands
// in a group closed to the visitor, both 900 long.
foreach (array(51, 52, 53, 54, 55, 56, 57, 58, 59, 59) as $at => $option) {
	$id = $at + 1;
	$pdo->exec("INSERT INTO products VALUES ($id, " . (($id === 9) ? 0 : 1) . ')');
	$pdo->exec("INSERT INTO products_groups_xref VALUES ($id, " . (($id === 10) ? 4 : 3) . ')');
	$pdo->exec("INSERT INTO products_attributes_xref VALUES ($id, 5, $option), ($id, 7, " . (($id < 3) ? 71 : 72) . ')');
}

$found = function ($id, $value) use ($kinds) {
	return array_map('intval', array_column(db_items('SELECT products.id FROM products WHERE products.enabled = 1 AND products.id < 10' . pg_catalog_range_sql($id, $kinds[$id], $value) . 'ORDER BY products.id'), 'id'));
};
$read = function ($value, $comma = false) use ($kinds) {
	$GLOBALS['comma'] = $comma;
	$query = array('sort' => 'x', 'pg_attr_5' => $value);
	$filters = pg_catalog_range_filters(array(1 => 11, 5 => 1), $query, $kinds);

	return array($filters[5] ?? null, $query['pg_attr_5'] ?? null, $filters[1], $query['sort']);
};

$answer = array('kinds' => $kinds, 'found' => array(), 'read' => array());

foreach (array('9..100', '10..', '..9', '2.5..2.5', '-5..-1', '0..0', '..', '200..300') as $value) {
	$answer['found'][$value] = $found(5, $value);
}

$answer['found']['tick'] = $found(7, 1);

foreach (array(
	'10..25', '10..', '..25', '25..10', '2.50..', '-3..-1', '..', 'abc', '1..2..3', "10..25'", '10..x', '123456789012..', '..99999999999999999999', '1e5..', '0x1..',
	'52', '56', '59', '777', '99999999999999999999', '', '-1',
) as $value) {
	$answer['read'][$value] = $read($value);
}

$answer['typed'] = array(
	'comma'   => $read(array('min' => '2,5', 'max' => '1.000'), true),
	'point'   => $read(array('min' => '2.5', 'max' => '1,000')),
	'unit'    => $read(array('min' => ' 10 cm', 'max' => '')),
	'turned'  => $read(array('min' => '30', 'max' => '20')),
	'arabic'  => $read(array('min' => '١٢', 'max' => '')),
	'long'    => $read(array('min' => '1.234567', 'max' => '')),
	'words'   => $read(array('min' => 'abc', 'max' => array('1'))),
	'huge'    => $read(array('min' => '5', 'max' => '99999999999999')),
	'empty'   => $read(array()),
	'other'   => $read(array('x' => '5')),
);

$tick = array('pg_attr_7' => '71', 'pg_attr_5' => array('min' => '1'));
$answer['tick'] = array(pg_catalog_range_filters(array(), $tick, $kinds), $tick);
$tick = array('pg_attr_7' => '1..2');
$answer['no_tick'] = pg_catalog_range_filters(array(), $tick, $kinds);

$answer['facts'] = pg_catalog_range_facts($kinds, '3,4', 'products.id NOT IN (10)');
$answer['facts_open'] = pg_catalog_range_facts($kinds, '', '')[5]['high'];
$answer['facts_group'] = pg_catalog_range_facts($kinds, '99', '');
$answer['names'] = pg_catalog_range_names(array(5, 7, 8));

$pdo->exec('INSERT INTO products_attributes_xref VALUES (10, 8, 81)');
$answer['closed_name'] = pg_catalog_range_names(array(8));

$ran = 0;
$query = array('pg_attr_1' => '11', 'pg_attr_2' => 'x..y');
$were = $query;
$answer['none'] = array(pg_catalog_range_filters(array(1 => 11), $query, array()), $query === $were, $ran, pg_catalog_range_assets('<div class="pg-sw-attr-filters"></div>'));
// One page: a list with only the tick, then one with a range, then another.
$answer['assets'] = array();

foreach (array('pg-sw-yesno-filter', 'pg-sw-range-filter pg-range-slider', 'pg-sw-range-filter pg-range-slider') as $classes) {
	$answer['assets'][] = pg_catalog_range_assets('<form class="' . $classes . '"></form>');
}

echo json_encode($answer);
