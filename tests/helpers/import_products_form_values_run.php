<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the submit form write of Import Products
 * (pg_products_import_submit_form_write()) over values held in an array.
 * Prints the values each row leaves as JSON after @@RESULT@@.
 *
 * Not a test file: tests/import_products_keywords_form_values_test.php runs it
 * as a process of its own, because it declares its own database helpers.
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
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

// Field id => (form page, name). Form 10 is the product's; 20 is another.
$GLOBALS['run_fields'] = array(
	1 => array(10, 'subject'), 2 => array(10, 'notes'), 3 => array(10, 'company'),
	4 => array(20, 'subject'),
);
$GLOBALS['run_page'] = 10;
$GLOBALS['run_values'] = array();

function e($value)
{
	return addslashes((string) $value);
}

function db_value($sql)
{
	if (preg_match("/SELECT submit_form_custom_form_page_id FROM products WHERE id = '7'/", $sql)) {
		return (string) $GLOBALS['run_page'];
	}

	if (!preg_match("/FROM form_fields\s+WHERE\s+\(name = '([^']*)'\)\s+AND \(page_id = '(\d+)'\)/", $sql, $match)) {
		throw new Exception('Unexpected query: ' . $sql);
	}

	foreach ($GLOBALS['run_fields'] as $id => $field) {
		if ($field === array((int) $match[2], $match[1])) {
			return (string) $id;
		}
	}

	return '';
}

// A row's id is its place in the array.
function test_insert_id()
{
	return run_last_key($GLOBALS['run_values']) + 1;
}

function run_last_key($values)
{
	end($values);

	return key($values);
}

function output_error($text)
{
	throw new Exception($text);
}

function db_q($sql, $values = array())
{
	return db(preg_replace_callback('/\?/', function () use (&$values) {
		return "'" . e(array_shift($values)) . "'";
	}, $sql));
}

function db($sql)
{
	$values = &$GLOBALS['run_values'];

	if (preg_match("/^INSERT INTO product_submit_form_fields .*VALUES \(\s*'7',\s*'(\w+)',\s*'(\d+)',\s*'(.*)'\)$/s", $sql, $match)) {
		$values[] = array($match[1], (int) $match[2], stripslashes($match[3]));
		return true;
	}

	if (!preg_match("/^DELETE FROM product_submit_form_fields\s+WHERE\s+\(product_id = '7'\)\s+AND (.*)$/s", $sql, $match)) {
		throw new Exception('Unexpected query: ' . $sql);
	}

	if (preg_match("/^\(form_field_id NOT IN \(SELECT id FROM form_fields WHERE page_id = '(\d+)'\)\)$/", $match[1], $page)) {
		$drop = function ($value, $key) use ($page) {
			return $GLOBALS['run_fields'][$value[1]][0] !== (int) $page[1];
		};
	} elseif (preg_match("/^\(action = '(\w+)'\)\s+AND \(form_field_id = '(\d+)'\) AND \(id < (\d+)\)$/", $match[1], $one)) {
		$drop = function ($value, $key) use ($one) {
			return ($value[0] === $one[1]) && ($value[1] === (int) $one[2]) && ($key + 1 < (int) $one[3]);
		};
	} else {
		throw new Exception('Unexpected query: ' . $sql);
	}

	foreach ($values as $key => $value) {
		if ($drop($value, $key)) {
			unset($values[$key]);
		}
	}

	return true;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
require_once(__DIR__ . '/list_rows_load.php');
eval('?>' . test_list_rows_source('import_products_f.php'));

$columns = array(
	array('column' => 1, 'action' => 'create', 'name' => 'subject'),
	array('column' => 2, 'action' => 'update', 'name' => 'notes'),
);

// Name => (the file's submit form columns, the row, the product's form page).
$cases = array(
	'one column' => array(array($columns[0]), array('A1', ' New '), 10),
	'empty cell' => array($columns, array('A1', '', 'New note'), 10),
	'short row' => array($columns, array('A1'), 10),
	'zero' => array(array($columns[0]), array('A1', '0'), 10),
	'no column' => array(array(), array('A1'), 10),
	'unknown field' => array(array(array('column' => 1, 'action' => 'create', 'name' => 'nosuch')), array('A1', 'New'), 10),
	'another form' => array(array($columns[0]), array('A1', 'New'), 20),
	'no form' => array(array($columns[0]), array('A1', 'New'), 0),
	'quote' => array(array($columns[0]), array('A1', "Tea 'n' cake"), 10),
);
$result = array();

foreach ($cases as $name => $case) {
	$GLOBALS['run_page'] = $case[2];
	$GLOBALS['run_values'] = array(
		array('create', 1, 'subject'), array('create', 3, 'company'),
		array('update', 1, 'subject'), array('update', 2, 'notes'),
	);

	pg_products_import_submit_form_write(7, $case[0], $case[1]);

	$left = array();

	foreach ($GLOBALS['run_values'] as $value) {
		$left[] = $value[0] . ' ' . $value[1] . ' ' . $value[2];
	}

	sort($left);
	$result[$name] = $left;
}

echo '@@RESULT@@' . json_encode($result);
