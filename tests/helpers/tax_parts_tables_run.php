<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the reads and writes of includes/fn/tax_parts.php against an in-memory
 * SQLite database, in a PHP of its own so its stubs meet no other test's
 * functions: first without the two tables, as on a site whose update has not
 * run, then with them. Prints one JSON object for tests/tax_parts_test.php.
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

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
$has_tables = false;
$statements = 0;

function pg_schema_has($table, $column = null)
{
    global $has_tables;

    return $has_tables && in_array($table, array('tax_zone_taxes', 'order_tax_parts'), true);
}

function db_items($query)
{
    global $pdo, $statements;

    $statements++;

    return $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
}

function db_q($query, array $params = array())
{
    global $pdo, $statements;

    $statements++;

    return $pdo->prepare($query)->execute($params);
}

function pg_decimal_units($value, $places)
{
    return round((float) $value * pow(10, $places));
}

require PG_FUNCTIONS_DIR . '/includes/fn/tax_parts.php';

$taxes = array(array('name' => 'GST', 'rate' => '5'), array('name' => "Q'ST", 'rate' => '9.975'));
$parts = array(
    array('name' => 'GST', 'rate' => '5.000', 'amount' => 500, 'position' => 0),
    array('name' => "Q'ST", 'rate' => '9.975', 'amount' => 998, 'position' => 1),
);
$charges = $parts;
$charges[0]['amount'] = 50;
$charges[1]['amount'] = 100;

$out = array('no tables' => array(
    'zone' => pg_zone_taxes(3),
    'order' => pg_order_tax_parts(9),
    'writes' => array(pg_zone_taxes_save(3, $taxes), pg_zone_taxes_delete(3), pg_order_tax_parts_save(9, 7, $parts), pg_order_tax_parts_delete(9)),
));
$out['no tables']['statements'] = $statements;

$pdo->exec('CREATE TABLE tax_zone_taxes (id INTEGER PRIMARY KEY, tax_zone_id INTEGER NOT NULL, name TEXT NOT NULL, rate TEXT NOT NULL, position INTEGER NOT NULL)');
$pdo->exec('CREATE TABLE order_tax_parts (id INTEGER PRIMARY KEY, order_id INTEGER NOT NULL, order_item_id INTEGER NULL, name TEXT NOT NULL, rate TEXT NOT NULL, amount INTEGER NOT NULL, position INTEGER NOT NULL)');
$has_tables = true;

// Saved twice: the second save replaces the first.
pg_zone_taxes_save(3, array_reverse($taxes));
pg_zone_taxes_save(3, $taxes);
pg_zone_taxes_save(4, $taxes);
$out['zone'] = pg_zone_taxes(3);

pg_zone_taxes_save(5, $taxes);
pg_zone_taxes_save(5, array(array('name' => ' ', 'rate' => '18')));
$out['zone one unnamed'] = pg_zone_taxes(5);

pg_order_tax_parts_save(9, 7, $parts);
pg_order_tax_parts_save(9, 7, $parts);
pg_order_tax_parts_save(9, null, $charges);
pg_order_tax_parts_save(9, null, $charges);
pg_order_tax_parts_save(10, 8, array($parts[0]));

$out['order'] = array_map(function ($part) {
    return array($part['order_item_id'], $part['name'], $part['rate'], $part['amount'], $part['position']);
}, pg_order_tax_parts(9));

pg_order_tax_parts_save(9, 7, array());
$out['order line emptied'] = array_map(function ($part) {
    return array($part['order_item_id'], $part['amount']);
}, pg_order_tax_parts(9));

pg_order_tax_parts_delete(9);
$out['order deleted'] = array(count(pg_order_tax_parts(9)), count(pg_order_tax_parts(10)));

pg_zone_taxes_delete(3);
$out['zone deleted'] = count(pg_zone_taxes(3));
$out['other zone'] = array_map(function ($tax) {
    return array($tax['name'], 1);
}, pg_zone_taxes(4));

echo json_encode($out);
