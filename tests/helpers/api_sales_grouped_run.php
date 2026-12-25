<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Groups the sales of the shop given as JSON in the first argument as
 * GET /reports/sales?group_by=… does (api_reports_sales_grouped()) and as the
 * Order Report's screen files the same orders, on an in-memory SQLite copy of
 * the tables they read, in a PHP of its own so its stubs meet no other test's
 * functions. Prints one JSON object for tests/api_sales_grouped_test.php.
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
date_default_timezone_set('UTC');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_API_ENTRY', true);
define('BASE_CURRENCY_CODE', $shop['base']);
define('ERP_ENABLED', true);
define('ECOMMERCE', true);
define('ECOMMERCE_CREDIT_DEBIT_CARD', true);
define('ECOMMERCE_PAYMENT_GATEWAY', 'ClearCommerce');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$queries = 0;

$text = function ($names) {
    return implode(" DEFAULT '', ", $names) . " DEFAULT ''";
};

$tables = array(
    'orders' => 'id INTEGER PRIMARY KEY, order_number, status DEFAULT \'complete\', order_date INTEGER DEFAULT 100, subtotal INTEGER DEFAULT 0, discount INTEGER DEFAULT 0,'
        . ' tax INTEGER DEFAULT 0, shipping INTEGER DEFAULT 0, surcharge INTEGER DEFAULT 0, installment_charges INTEGER DEFAULT 0, total INTEGER DEFAULT 0,'
        . ' gift_card_discount INTEGER DEFAULT 0, discount_offer_id INTEGER DEFAULT 0, charged_rate REAL DEFAULT 0, '
        . $text(array('charged_currency', 'currency_code', 'special_offer_code', 'referral_source_code', 'payment_method', 'billing_country', 'billing_state',
            'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content')),
    'order_items' => 'id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER DEFAULT 0, product_name DEFAULT \'\', quantity INTEGER DEFAULT 1, price INTEGER DEFAULT 0,'
        . ' offer_id INTEGER DEFAULT 0, ship_to_id INTEGER DEFAULT 0, tax_total INTEGER DEFAULT 0, tax_rate DEFAULT NULL, saved_for_later INTEGER DEFAULT 0,'
        . ' recurring_payment_period DEFAULT \'\', recurring_start_date DEFAULT \'\'',
    'ship_tos' => 'id INTEGER PRIMARY KEY, order_id INTEGER, offer_id INTEGER DEFAULT 0, shipping_cost INTEGER DEFAULT 0',
    'offers' => 'id INTEGER PRIMARY KEY, code, description DEFAULT \'\'',
    'products' => 'id INTEGER PRIMARY KEY, name DEFAULT \'\', short_description DEFAULT \'\', tax_rate, start DEFAULT 0, selection_type DEFAULT \'\', gift_card INTEGER DEFAULT 0',
    'gift_cards' => 'id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER',
    'countries' => 'id INTEGER PRIMARY KEY, code DEFAULT \'\', name DEFAULT \'\', default_selected INTEGER DEFAULT 0',
);

foreach ($tables as $name => $columns) {
    $pdo->exec('CREATE TABLE ' . $name . ' (' . $columns . ')');

    foreach ($shop[$name] ?? array() as $row) {
        $pdo->prepare('INSERT INTO ' . $name . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')
            ->execute(array_values($row));
    }
}

// SQLite compares text byte by byte already, and reads the type BINARY as a
// number.
function db_items($sql)
{
    global $pdo, $queries;

    $queries++;

    return $pdo->query(preg_replace('/CAST\(((?:[^()]|\([^()]*\))+) AS BINARY\)/', '$1', $sql))->fetchAll(PDO::FETCH_ASSOC);
}
function api_rows($sql) { return db_items($sql); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : ''; }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', (string) ($text['vars'] ?? ''), $text['string'] ?? 'en') : $text; }
function pg_schema_has($table, $column = null)
{
    global $tables;

    return isset($tables[$table]) && (($column === null) || (strpos(' ' . $tables[$table], ' ' . $column . ' ') !== false));
}
function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
function pg_config_text($key) { return ''; }
function pg_config_text_save($key, $value) { return true; }
function api_money($amount) { return (int) $amount; }
function get_currency_name_from_code($code) { return $code . ' money'; }
function pg_currency_name_and_code($name, $code) { return $name . ' (' . $code . ')'; }
function pg_payment_method_label($method) { return $method; }
function pg_geo_country_label($name, $code = '') { return $name; }

foreach (array('fn/ecommerce', 'fn/tax_inside', 'fn/order_currency', 'fn/order_discount_donation', 'fn/order_report', 'fn/report_view', 'erp/bootstrap', 'fn/gift_card_sales',
    'api/resources/reports') as $file) {
    require_once(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php');
}

$statuses = $shop['statuses'] ?? array('complete', 'exported');
$carts = ($statuses === array('incomplete'));
$where = api_reports_sales_where($statuses, 0, 1000);
$joins = $carts ? api_reports_sales_cart_joins(0, 1000, pg_order_item_active_sql('cart_items')) : '';
$out = array();

foreach ($shop['ask'] as $group_by => $limit) {
    $queries = 0;
    $sales = pg_gift_card_sales('SELECT orders.id FROM orders ' . $where);
    $answer = api_reports_sales_grouped($group_by, $where, $joins, $carts, $sales, $limit);
    $answer['queries'] = $queries;
    $answer['counted'] = (int) db_value('SELECT COUNT(*) FROM orders ' . $where);

    // The same orders as the screen files them (view_order_report.php).
    $levels = api_reports_sales_levels()[$group_by];
    $by_offer = in_array('offer', $levels, true);
    $marks = array();

    foreach ($by_offer ? db_items(pg_order_report_offer_marks_sql('SELECT orders.id FROM orders ' . $where, pg_order_item_active_sql())) : array() as $mark) {
        $marks[$mark['order_id']][] = $mark['offer_id'];
    }

    $columns = array();

    foreach ($levels as $number => $level) {
        $columns[] = ($by_offer ? "''" : pg_order_report_level_column($level)) . ' AS level_' . $number;
    }

    $groups = array();
    $index = array();

    foreach ($carts ? array() : db_items('SELECT orders.*, ' . implode(', ', $columns) . ' FROM orders ' . $where . ' ORDER BY orders.id') as $row) {
        $names = array();

        foreach (array_keys($levels) as $number) {
            $names[] = trim((string) $row['level_' . $number]);
        }

        pg_order_report_file($groups, $index, pg_order_report_offer_paths($levels, $names, $marks[$row['id']] ?? array()),
            pg_order_report_order($row, null, $sales[(int) $row['id']]['sold'] ?? 0));
    }

    foreach ($groups as $group) {
        foreach ((count($levels) > 1) ? $group['results'] : array($group) as $last) {
            $key = ((count($levels) > 1) ? $group['name'] . '/' : '') . $last['name'];
            $answer['report'][$key] = array($last['count'], $last['total'], $last['net_sales']);
        }
    }

    $out[$group_by] = $answer;
}

echo json_encode($out);
