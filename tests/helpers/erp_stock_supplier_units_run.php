<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Answers erp_stock_basis() for each product of the shop given as JSON in the
 * first argument (tables of rows, and what pg_orders_units_refunded() and
 * pg_orders_units_to_send() answer), on an in-memory SQLite copy of the tables
 * it reads; prints product id => units, for
 * tests/erp_stock_supplier_units_test.php.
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

$shop = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);

// PHP 8.5 deprecates the function PDO had for it.
$sqlite = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pdo = new $sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->{($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction'}('IF', function ($condition, $yes, $no) {
    return $condition ? $yes : $no;
}, 3);

$tables = array(
    'products' => 'id INTEGER PRIMARY KEY, inventory INTEGER DEFAULT 1, inventory_quantity INTEGER DEFAULT 0',
    'supplier_feed_items' => 'product_id INTEGER, active INTEGER DEFAULT 1, dismissed INTEGER DEFAULT 0',
    'orders' => 'id INTEGER PRIMARY KEY, status DEFAULT \'complete\'',
    'order_items' => 'id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, quantity INTEGER, saved_for_later INTEGER DEFAULT 0',
    'order_item_components' => 'order_item_id INTEGER, product_id INTEGER, quantity INTEGER',
    'order_refunds' => 'order_id INTEGER',
    'order_returns' => 'order_id INTEGER',
    'erp_invoices' => 'id INTEGER PRIMARY KEY, order_id INTEGER DEFAULT 0',
    'erp_invoice_items' => 'id INTEGER PRIMARY KEY, invoice_id INTEGER, order_id INTEGER DEFAULT 0',
    'erp_stock_moves' => 'id INTEGER PRIMARY KEY, product_id INTEGER, invoice_id INTEGER, kind, direction, quantity REAL, reverses_id INTEGER DEFAULT 0, stock_wanted INTEGER DEFAULT 1, stock_applied INTEGER DEFAULT 1',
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
    global $pdo;

    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function db_values($sql)
{
    global $pdo;

    return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

function db_value($sql)
{
    $values = db_values($sql);

    return $values[0] ?? '';
}

function pg_schema_has()
{
    return true;
}

function pg_bundles_ready()
{
    return true;
}

function pg_returns_ready()
{
    return true;
}

function pg_stock_has_locations()
{
    return false;
}

function pg_order_item_active_sql($table)
{
    return ' AND (' . $table . '.saved_for_later = 0)';
}

function pg_orders_units_refunded(array $order_ids)
{
    global $shop;

    return array_intersect_key($shop['given_back'] ?? array(), array_flip($order_ids));
}

function pg_orders_units_to_send(array $order_ids)
{
    global $shop;

    return array_intersect_key($shop['to_send'] ?? array(), array_flip($order_ids));
}

require __DIR__ . '/file_alone.php';
require PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php';
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/erp/stock.php', array('units_to_send.php'));

$out = array();

foreach (db_items('SELECT * FROM products') as $product) {
    $out[(int) $product['id']] = erp_stock_basis($product, array('costed_quantity' => 0));
}

echo json_encode($out);
