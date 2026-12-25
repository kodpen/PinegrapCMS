<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the shop's "prices include tax" setting (pg_prices_include_tax() in
 * includes/fn/tax_inside.php) from an in-memory SQLite config_text, in a PHP
 * of its own so its stubs meet no other test's functions: without the table,
 * without the row, and after each value written in the same request. Prints one
 * JSON object for tests/tax_inside_test.php.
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
$has_table = false;

function pg_schema_has($table, $column = null)
{
    global $has_table;

    return $has_table && ($table === 'config_text');
}

function db_value($query)
{
    global $pdo;

    $value = $pdo->query($query)->fetchColumn();

    return ($value === false) ? null : $value;
}

function e($value)
{
    return str_replace("'", "''", (string) $value);
}

require PG_FUNCTIONS_DIR . '/includes/fn/config_text.php';
require PG_FUNCTIONS_DIR . '/includes/fn/tax_inside.php';

$out = array('no table' => pg_prices_include_tax());

$pdo->exec('CREATE TABLE config_text (name TEXT PRIMARY KEY, value TEXT)');
$has_table = true;

$out['no row'] = pg_prices_include_tax();
$out['kept text'] = pg_config_text('ecommerce_prices_include_tax');

foreach (array('1', '0', '1', '') as $number => $value) {
    $pdo->exec("REPLACE INTO config_text (name, value) VALUES ('ecommerce_prices_include_tax', '" . $value . "')");
    $out['write ' . $number . ' of "' . $value . '"'] = pg_prices_include_tax();
}

$pdo->exec("REPLACE INTO config_text (name, value) VALUES ('ecommerce_prices_include_tax', '1')");
$out['kept text after a write'] = pg_config_text('ecommerce_prices_include_tax');
$pdo->exec('DELETE FROM config_text');
$out['row removed'] = pg_prices_include_tax();

echo json_encode($out);
