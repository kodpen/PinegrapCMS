<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the orders given as JSON in the first argument in every place the
 * books read one, on an in-memory SQLite copy of the tables, in a PHP of its
 * own so its stubs meet no other test's functions. Prints one JSON object for
 * tests/prices_with_tax_books_test.php.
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
define('ERP_ENABLED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_TAX', true);
define('PG_API_ENTRY', true);
define('PG_DASHBOARD_V2', true);
define('PG_DASHBOARD_WIDGETS', true);
define('BASE_CURRENCY_CODE', 'EUR');
// The gateway whose recurring lines are told without MySQL's date functions.
define('ECOMMERCE_CREDIT_DEBIT_CARD', true);
define('ECOMMERCE_PAYMENT_GATEWAY', 'ClearCommerce');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$tables = array(
    'products' => 'id INTEGER PRIMARY KEY, name, short_description, tax_rate, start DEFAULT 0, selection_type DEFAULT \'\', gift_card INTEGER DEFAULT 0, shippable INTEGER DEFAULT 1, image_name DEFAULT \'\'',
    'orders' => 'id INTEGER PRIMARY KEY, order_number, status DEFAULT \'complete\', order_date INTEGER, subtotal INTEGER DEFAULT 0, discount INTEGER DEFAULT 0,'
        . ' tax INTEGER DEFAULT 0, tax_exempt INTEGER DEFAULT 0, shipping INTEGER DEFAULT 0, surcharge INTEGER DEFAULT 0, installment_charges INTEGER DEFAULT 0, total INTEGER DEFAULT 0,'
        . ' gift_card_discount INTEGER DEFAULT 0, refunded_amount INTEGER DEFAULT 0, erp_invoice_id INTEGER DEFAULT 0, erp_account_id INTEGER DEFAULT 0,'
        . ' contact_id INTEGER DEFAULT 0, charged_currency DEFAULT \'\', charged_rate REAL DEFAULT 0, prices_include_tax INTEGER DEFAULT 0,'
        . ' billing_company DEFAULT \'\', billing_first_name DEFAULT \'\', billing_last_name DEFAULT \'\', billing_country DEFAULT \'\'',
    'order_items' => 'id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, product_name DEFAULT \'\', quantity INTEGER DEFAULT 1, price INTEGER DEFAULT 0, tax INTEGER DEFAULT 0,'
        . ' tax_total INTEGER DEFAULT 0, tax_rate DEFAULT NULL, tax_country DEFAULT NULL, ship_to_id INTEGER DEFAULT 0, saved_for_later INTEGER DEFAULT 0, recurring_payment_period DEFAULT \'\', recurring_start_date DEFAULT \'\'',
    'ship_tos' => 'id INTEGER PRIMARY KEY, order_id INTEGER, country DEFAULT \'\'',
    'gift_cards' => 'id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER',
    'countries' => 'id INTEGER PRIMARY KEY, code DEFAULT \'\', default_selected INTEGER DEFAULT 0',
    'products_groups_xref' => 'product INTEGER, product_group INTEGER',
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

    $sql = str_replace(array('LEAST(', 'GREATEST(', ' AS SIGNED)'), array('MIN(', 'MAX(', ' AS INTEGER)'), $sql);

    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : ''; }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function lang($text) { return is_array($text) ? ($text['string'] ?? 'en') : $text; }
function pg_schema_has($table, $column = null)
{
    global $tables;

    return isset($tables[$table]) && (($column === null) || (strpos(' ' . $tables[$table], ' ' . $column . ' ') !== false));
}
function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
// Donations were spared from an order discount from the start.
function pg_config_text($key) { return ($key === 'order_discount_donation_since') ? '1' : ''; }
function pg_config_text_save($key, $value) { return true; }
function api_money($amount) { return (int) $amount; }

foreach (array('fn/ecommerce', 'fn/tax_inside', 'fn/tax_eu_rates', 'fn/order_list', 'fn/order_currency', 'fn/order_discount_donation', 'fn/order_report', 'fn/tax_oss_report', 'erp/bootstrap', 'fn/gift_card_sales',
    'api/resources/reports', 'dashboard/v2/cards/goals', 'dashboard/widgets/widget_3', 'erp/order_profit') as $file) {
    require_once(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php');
}

$out = array();
$base = function ($expr) { return pg_order_base_sql($expr); };

// The Order Report's grand total.
$grand = pg_order_report_bucket('');

foreach (db_items('SELECT * FROM orders ORDER BY id') as $row) {
    $grand = pg_order_report_add($grand, pg_order_report_order($row));
}

$out['report'] = $grand;

// GET /reports/sales over the same orders.
$columns = array();

foreach (api_reports_sales_figures(false) as $name => $expr) {
    $columns[] = 'SUM(' . pg_order_base_sql($expr) . ') AS ' . $name;
}

$out['api'] = api_reports_sales_tally(array(array('period' => 'all', 'orders' => 0) + db_item('SELECT ' . implode(', ', $columns) . ' FROM orders')), 1)['totals'];

// The lines Profit and loss counts, the order's own profit and what a
// marketplace takes its commission on.
$out['profit'] = array('goods' => 0, 'charges' => 0);

foreach (erp_profit_order_lines('', '', db_values('SELECT id FROM orders')) as $line) {
    $out['profit'][($line['product_id'] > 0) ? 'goods' : 'charges'] += $line['net'];
}

$out['revenue'] = 0;

foreach (db_items('SELECT * FROM orders') as $row) {
    $out['revenue'] += pg_order_base_amount(erp_order_profit_revenue($row), $row);
}

$out['commission_base'] = array_sum(array_map('erp_order_profit_line_gross', db_items('SELECT order_items.*' . pg_line_include_tax_select_sql() . ' FROM order_items')));

$out['goal'] = (int) db_value(pg_dashboard_v2_goal_sql('revenue', 0, 5, $base));
$out['best'] = (int) array_sum(array_column(pg_dashboard_best_sellers(0, 50), 'revenue'));

$oss = pg_oss_report_read('2026-01-01', '2026-12-31');
$out['oss'] = array();

foreach ($oss['stored'] as $group) {
    $out['oss'][$group['country'] . ' ' . pg_oss_rate_text($group['rate'])] = array($group['taxable'], $group['tax']);
}

echo json_encode($out);
