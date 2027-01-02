<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads what a shop sold in gift cards (includes/fn/gift_card_sales.php) and
 * the same orders' Order Report, API sales report and Profit and loss lines,
 * for the shop given as JSON in the first argument, on an in-memory SQLite
 * copy of the tables they read, in a PHP of its own so its stubs meet no other
 * test's functions. Prints one JSON object for tests/gift_card_sales_test.php
 * and tests/erp_profit_workbook_test.php.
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
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$shop = json_decode((string) $argv[1], true);
date_default_timezone_set($shop['zone']);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ERP_ENABLED', true);
define('ECOMMERCE', true);
define('PG_API_ENTRY', true);
define('PG_DASHBOARD_V2', true);
define('PG_DASHBOARD_WIDGETS', true);
define('BASE_CURRENCY_CODE', $shop['base']);
// The gateway whose recurring lines are told without MySQL's date functions.
define('ECOMMERCE_CREDIT_DEBIT_CARD', true);
define('ECOMMERCE_PAYMENT_GATEWAY', 'ClearCommerce');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$queries = array();

$tables = array(
    'products' => 'id INTEGER PRIMARY KEY, name, short_description, tax_rate, start DEFAULT 0, selection_type DEFAULT \'\', gift_card INTEGER DEFAULT 0, image_name DEFAULT \'\'',
    'orders' => 'id INTEGER PRIMARY KEY, order_number, status DEFAULT \'complete\', order_date INTEGER, subtotal INTEGER DEFAULT 0, discount INTEGER DEFAULT 0,'
        . ' tax INTEGER DEFAULT 0, shipping INTEGER DEFAULT 0, surcharge INTEGER DEFAULT 0, installment_charges INTEGER DEFAULT 0, total INTEGER DEFAULT 0,'
        . ' gift_card_discount INTEGER DEFAULT 0, refunded_amount INTEGER DEFAULT 0, erp_invoice_id INTEGER DEFAULT 0, erp_account_id INTEGER DEFAULT 0,'
        . ' contact_id INTEGER DEFAULT 0, charged_currency DEFAULT \'\', charged_rate REAL DEFAULT 0,'
        . ' billing_company DEFAULT \'\', billing_first_name DEFAULT \'\', billing_last_name DEFAULT \'\'',
    'order_items' => 'id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, product_name DEFAULT \'\', quantity INTEGER DEFAULT 1, price INTEGER DEFAULT 0,'
        . ' tax_total INTEGER DEFAULT 0, tax_rate DEFAULT NULL, saved_for_later INTEGER DEFAULT 0, recurring_payment_period DEFAULT \'\', recurring_start_date DEFAULT \'\'',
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
    global $pdo, $queries;

    $queries[] = $sql;

    return $pdo->query(preg_replace('/CONCAT\(([\w.]+), \' \', ([\w.]+)\)/', '($1 || \' \' || $2)', $sql))->fetchAll(PDO::FETCH_ASSOC);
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
function pg_config_text($key) { return ''; }
function pg_config_text_save($key, $value) { return true; }
function api_money($amount) { return (int) $amount; }
// This shop's refunds name no lines, so no unit was given back before it was sent.
function pg_orders_units_to_send(array $order_ids, $now = null) { return array(); }

foreach (array('fn/ecommerce', 'fn/tax_inside', 'fn/order_currency', 'fn/order_discount_donation', 'fn/order_report', 'erp/bootstrap', 'fn/gift_card_sales',
    'api/resources/reports', 'dashboard/v2/cards/goals', 'dashboard/widgets/widget_3') as $file) {
    require_once(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php');
}

$sales = pg_gift_card_sales("SELECT orders.id FROM orders WHERE orders.status IN ('complete', 'exported')");
$carts = pg_gift_card_sales("SELECT orders.id FROM orders WHERE orders.status = 'incomplete'");
$out = array('queries' => count($queries), 'products' => pg_gift_card_sale_products());
$out['sold'] = array_map(function ($sale) { return $sale['sold']; }, $sales);
$out['carts'] = array_map(function ($sale) { return $sale['sold']; }, $carts);
$out['between'] = pg_gift_card_sales_between($shop['from'], $shop['to']);

// The labels and amounts of the Profit and loss workbook's first sheet, for a
// report of the same days with nothing else in it.
if (class_exists('ZipArchive')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/xlsx_write.php');
    $path = tempnam(sys_get_temp_dir(), 'pgt');
    erp_profit_workbook(array(
        'from' => $shop['from'], 'to' => $shop['to'], 'totals' => erp_profit_finish(erp_profit_blank()), 'months' => array(), 'products' => array(), 'accounts' => array(),
        'orders' => array('included' => false), 'expenses' => array('categories' => array()), 'exchange_rows' => 0, 'rounding_rows' => 0, 'uncosted_lines' => 0, 'zero_cost_lines' => 0, 'supplier_cost_lines' => 0,
        'goods_lost' => array('returns' => array('rows' => 0), 'not_back' => array('rows' => 0), 'counts' => array('rows' => 0), 'picks' => array('rows' => 0)),
        'goods_sent_again' => array('orders' => array()),
    ), $path);
    $zip = new ZipArchive();
    $zip->open($path);
    preg_match_all('/<row [^>]*>(.*?)<\/row>/s', (string) $zip->getFromName('xl/worksheets/sheet1.xml'), $rows);
    $zip->close();
    unlink($path);

    foreach ($rows[1] as $row) {
        preg_match_all('/<(?:v|t xml:space="preserve")>([^<]*)</', $row, $cells);
        $out['workbook'][] = $cells[1];
    }
}

// The Order Report's grand total and the API's days, over the placed orders.
$grand = pg_order_report_bucket('');
$days = array();

foreach (db_items("SELECT * FROM orders WHERE status = 'complete' ORDER BY order_date") as $row) {
    $order = pg_order_report_order($row, null, $sales[(int) $row['id']]['sold'] ?? 0);
    $grand = pg_order_report_add($grand, $order);
    $day = date('Y-m-d', (int) $row['order_date']);
    $days[$day] = $days[$day] ?? array('period' => $day, 'orders' => 0);
    $days[$day]['orders']++;

    foreach (array('subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'installment_charges', 'total') as $name) {
        $days[$day][$name] = ($days[$day][$name] ?? 0) + $order[$name];
    }
}

$out['report'] = $grand;
$out['api'] = api_reports_sales_tally(array_values($days), 400, api_reports_sales_cards($sales, 'day'));

// The goods of Profit and loss, before what was given back; it counts the
// shipping charged as a sale too, on a line without a product.
$out['profit'] = 0;

foreach (erp_profit_order_lines('', '', array_column(db_items("SELECT id FROM orders WHERE status = 'complete'"), 'id')) as $line) {
    $out['profit'] += ($line['gift_card'] || ($line['product_id'] <= 0)) ? 0 : $line['net'];
}

// The goal of one product group and the best sellers.
$base = function ($expr) { return pg_order_base_sql($expr); };
$out['goal'] = (int) db_value(pg_dashboard_v2_goal_sql('revenue', 0, 5, $base, pg_gift_card_sale_products()));
$out['goal_average'] = db_item(pg_dashboard_v2_goal_sql('aov', 0, 5, $base, pg_gift_card_sale_products()));
$out['goal_cards_alone'] = (int) db_value(pg_dashboard_v2_goal_sql('revenue', 0, 6, $base, pg_gift_card_sale_products()));
$out['card_groups'] = pg_dashboard_v2_goal_card_groups(array(
    array('metric' => 'revenue', 'only' => 5),
    array('metric' => 'aov', 'only' => 6),
    array('metric' => 'revenue', 'only' => 7),
    array('metric' => 'orders', 'only' => 8),
    array('metric' => 'revenue'),
));
sort($out['card_groups']);
$out['best'] = array_column(pg_dashboard_best_sellers(0, 6), 'qty', 'name');
$out['best_cards'] = pg_dashboard_best_sellers_gift_cards(0);

echo json_encode($out);
