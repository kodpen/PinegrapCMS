<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Saves the named taxes of typed documents (erp_typed_tax_parts_save()) on an
 * in-memory SQLite copy of the tables, in a PHP of its own, and prints the
 * rows each document has after each save, for
 * tests/erp_typed_document_taxes_test.php.
 *
 * First argument, JSON: a list of saves, each
 *   array(document id, direction, account id, currency, lines)
 * A line: [product id, rate, tax] and, where it has one, the second tax's rate.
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
define('PG_ERP_ENTRY', true);
define('DB_CONNECTED', true);
define('ORGANIZATION_STATE', 'Quebec');

require __DIR__ . '/sqlite.php';
require __DIR__ . '/function_text.php';

$pdo = pg_test_sqlite();

// The store stands in Quebec. Ontario has a zone of one tax without a name,
// India one of two names at one rate, whose products have rates of their own.
foreach (array(
	"CREATE TABLE countries (id INTEGER, code, name)",
	"INSERT INTO countries VALUES (1, 'CA', 'Canada'), (2, 'IN', 'India'), (3, 'FR', 'France')",
	"CREATE TABLE states (id INTEGER, code, name, country_id INTEGER)",
	"INSERT INTO states VALUES (1, 'QC', 'Quebec', 1), (2, 'ON', 'Ontario', 1), (3, 'AB', 'Alberta', 1)",
	"CREATE TABLE tax_zones (id INTEGER, name, tax_rate)",
	"INSERT INTO tax_zones VALUES (1, 'Quebec', '14.975'), (2, 'Ontario', '13.000'), (3, 'India', '18.000')",
	"CREATE TABLE tax_zones_countries_xref (tax_zone_id INTEGER, country_id INTEGER)",
	"INSERT INTO tax_zones_countries_xref VALUES (1, 1), (2, 1), (3, 2)",
	"CREATE TABLE tax_zones_states_xref (tax_zone_id INTEGER, state_id INTEGER)",
	"INSERT INTO tax_zones_states_xref VALUES (1, 1), (2, 2)",
	"CREATE TABLE tax_zone_taxes (id INTEGER PRIMARY KEY, tax_zone_id INTEGER, name, rate, position INTEGER)",
	"INSERT INTO tax_zone_taxes (tax_zone_id, name, rate, position) VALUES (1, 'GST', '5.000', 0), (1, 'QST', '9.975', 1), (3, 'CGST', '9.000', 0), (3, 'SGST', '9.000', 1)",
	"CREATE TABLE products (id INTEGER, taxable INTEGER, tax_rate)",
	"INSERT INTO products VALUES (1, 1, NULL), (2, 1, '5.000')",
	"CREATE TABLE erp_invoice_items (id INTEGER PRIMARY KEY, line_no INTEGER)",
	"CREATE TABLE erp_invoice_tax_parts (id INTEGER PRIMARY KEY, invoice_id INTEGER, invoice_item_id INTEGER, name, rate, amount INTEGER, position INTEGER)",
) as $sql) {
	$pdo->exec($sql);
}

function db_q($sql, $params = array())
{
	$query = $GLOBALS['pdo']->prepare($sql);
	$query->execute($params);

	return $query;
}
function db_q_rows($sql, $params = array()) { return db_q($sql, $params)->fetchAll(PDO::FETCH_ASSOC); }
function db_items($sql) { return db_q_rows($sql); }
function db_value($sql) { return db_q($sql)->fetchColumn(); }
function erp_query($sql) { return db_q($sql); }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function pg_schema_has($table, $column = null) { return $column === null; }
function pg_country_taxed_as($country) { return ''; }
function pg_catalog_bin_live_sql($table) { return ''; }
function erp_on_behalf_ready($table) { return false; }
function erp_default_country_code() { return 'CA'; }
function pg_erp_store_country() { return 'CA'; }
function pg_currency_minor_step($currency) { return ($currency === 'JPY') ? 100 : 1; }
function erp_account($id)
{
	$places = array(1 => array('CA', 'Quebec'), 2 => array('CA', 'ON'), 3 => array('IN', ''), 4 => array('', ''), 5 => array('CA', ''), 6 => array('CA', 'Nowhere'), 7 => array('FR', ''), 8 => array('CA', 'AB'));

	return isset($places[$id]) ? array('id' => $id, 'country_code' => $places[$id][0], 'state' => $places[$id][1]) : null;
}

require PG_FUNCTIONS_DIR . '/includes/fn/country_states.php';
pg_test_functions_define(array(
	'includes/fn/ecommerce.php' => array('pg_decimal_units', 'pg_tax_spread'),
	'includes/fn/forms.php' => array('pg_zone_address_zone_ids', 'get_tax_rate_for_address'),
	'includes/erp/accounts.php' => array('erp_state_code'),
));
require PG_FUNCTIONS_DIR . '/includes/erp/products.php';
require PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php';

$answers = array();
$line_id = 0;

foreach (json_decode((string) $argv[1], true) as $save) {
	list($invoice_id, $direction, $account_id, $currency, $typed) = $save;
	$lines = array();

	foreach ($typed as $line) {
		$lines[++$line_id] = array('product_id' => $line[0], 'tax_rate' => $line[1], 'tax_total' => $line[2], 'tax2_rate' => $line[3] ?? 0);
	}

	$done = erp_document_tax_parts_delete($invoice_id) && erp_typed_tax_parts_save($invoice_id, $direction, $account_id, $currency, $lines);
	$stored = erp_document_tax_parts($invoice_id)[$invoice_id] ?? array();
	$answer = array('done' => $done, 'rate' => erp_account_zone_rate($account_id), 'rows' => (int) db_value('SELECT COUNT(*) FROM erp_invoice_tax_parts'), 'lines' => array());

	foreach (array_keys($lines) as $id) {
		$answer['lines'][] = array_map(function ($part) {
			return $part['name'] . ' ' . $part['rate'] . ': ' . $part['amount'];
		}, $stored[$id] ?? array());
	}

	$answers[] = $answer;
}

echo json_encode($answers);
