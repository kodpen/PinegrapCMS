<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks api_order_parasut_invoice_total() for the orders given as JSON in the
 * first argument, on an in-memory SQLite copy of the tables, in a PHP of its
 * own so its stubs meet no other test's functions. Prints one JSON object
 * (totals by order id, queries by order id) for
 * tests/prices_with_tax_setting_test.php.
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
date_default_timezone_set('UTC');

$shop = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_API_ENTRY', true);
define('PG_INIT_LOADED', true);
define('ERP_ENABLED', false);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', true);
define('BASE_CURRENCY_CODE', 'TRY');
define('ENABLE_PARASUT', 1);
define('PARASUT_COMPANY_ID', '1');
define('PARASUT_CLIENT_ID', 'client');
define('ECOMMERCE_CREDIT_DEBIT_CARD', true);
define('ECOMMERCE_PAYMENT_GATEWAY', 'ClearCommerce');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$queries = 0;

$tables = array(
    'products' => 'id INTEGER PRIMARY KEY, name, short_description, tax_rate, start DEFAULT 0, selection_type DEFAULT \'\'',
    'orders' => 'id INTEGER PRIMARY KEY, erp_invoice_id INTEGER DEFAULT 0, order_number DEFAULT \'1\', status DEFAULT \'complete\', order_date INTEGER DEFAULT 1798200000, subtotal INTEGER DEFAULT 0, discount INTEGER DEFAULT 0,'
        . ' tax INTEGER DEFAULT 0, tax_exempt INTEGER DEFAULT 0, shipping INTEGER DEFAULT 0, surcharge INTEGER DEFAULT 0, installment_charges INTEGER DEFAULT 0, total INTEGER DEFAULT 0,'
        . ' gift_card_discount INTEGER DEFAULT 0, prices_include_tax INTEGER DEFAULT 0, parasut_invoice_id DEFAULT \'\', erp_invoiced_outside INTEGER DEFAULT 0, billing_country DEFAULT \'TR\'',
    'order_items' => 'id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, product_name DEFAULT \'\', quantity INTEGER DEFAULT 1, price INTEGER DEFAULT 0, tax INTEGER DEFAULT 0,'
        . ' tax_total INTEGER DEFAULT 0, tax_rate DEFAULT NULL, saved_for_later INTEGER DEFAULT 0, recurring_payment_period DEFAULT \'\', recurring_start_date DEFAULT \'\'',
    'erp_invoices' => 'id INTEGER PRIMARY KEY, parent_invoice_id INTEGER DEFAULT 0, grand_total INTEGER DEFAULT 100, order_id INTEGER, direction DEFAULT \'sales\', doc_type DEFAULT \'invoice\', status DEFAULT \'issued\', full_number DEFAULT \'\','
        . ' edoc_provider DEFAULT \'\', edoc_external_id DEFAULT \'\', parasut_invoice_id DEFAULT \'\', edoc_status DEFAULT \'\'',
);

foreach ($tables as $name => $columns) {
    $pdo->exec('CREATE TABLE ' . $name . ' (' . $columns . ')');

    foreach ($shop[$name] ?? array() as $row) {
        $pdo->prepare('INSERT INTO ' . $name . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')
            ->execute(array_values($row));
    }
}

function db_items($sql)
{
    global $pdo, $queries;

    $queries++;

    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : ''; }
function api_row($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function api_money($amount) { return (int) $amount; }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function lang($text) { return is_array($text) ? ($text['string'] ?? 'en') : $text; }
function pg_schema_has($table, $column = null)
{
    global $tables;

    return isset($tables[$table]) && (($column === null) || (strpos(' ' . $tables[$table], ' ' . $column . ' ') !== false));
}
function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
function pg_config_text($key) { return ($key === 'order_discount_donation_since') ? '1' : ''; }

foreach (array('fn/ecommerce', 'fn/tax_inside', 'fn/cart_tax_inside', 'fn/order_currency', 'fn/order_discount_donation', 'fn/parasut', 'api/resources/orders') as $file) {
    require_once(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php');
}

$out = array('totals' => array(), 'queries' => array());

foreach (array_column($shop['orders'], 'id') as $id) {
    $queries = 0;
    $out['totals'][$id] = api_order_parasut_invoice_total($id);
    $out['queries'][$id] = $queries;
}

echo json_encode($out);
