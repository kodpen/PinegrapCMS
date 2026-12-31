<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Plays the order profit pass over the shop given as JSON in the first
 * argument, on an in-memory SQLite copy of the tables it reads, in a PHP of
 * its own so its stubs meet no other test's functions. $shop['steps'] is a
 * list of SQL statements, the word "run" and the words "forget rates" (a shop
 * from before the pass kept the rates it had seen); prints one JSON list, what
 * each run did and left, for tests/erp_order_profit_cost_later_test.php and
 * tests/erp_profit_service_without_cost_test.php.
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
date_default_timezone_set('UTC');

$shop = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('ERP_ENABLED', true);
define('ECOMMERCE', true);
define('BASE_CURRENCY_CODE', $shop['base']);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$tables = array(
    'products' => 'id INTEGER PRIMARY KEY, name, short_description, tax_rate, start DEFAULT 0, selection_type DEFAULT \'\', gift_card INTEGER DEFAULT 0,'
        . ' shippable INTEGER DEFAULT 1, inventory INTEGER DEFAULT 1, bundle INTEGER DEFAULT 0',
    'orders' => 'id INTEGER PRIMARY KEY, order_number, status DEFAULT \'complete\', order_date INTEGER, subtotal INTEGER DEFAULT 0, discount INTEGER DEFAULT 0,'
        . ' tax INTEGER DEFAULT 0, shipping INTEGER DEFAULT 0, surcharge INTEGER DEFAULT 0, installment_charges INTEGER DEFAULT 0, total INTEGER DEFAULT 0,'
        . ' gift_card_discount INTEGER DEFAULT 0, refunded_amount INTEGER DEFAULT 0, payment_method DEFAULT \'\', erp_invoice_id INTEGER DEFAULT 0,'
        . ' erp_account_id INTEGER DEFAULT 0, contact_id INTEGER DEFAULT 0, charged_currency DEFAULT \'\', charged_rate REAL DEFAULT 0,'
        . ' billing_company DEFAULT \'\', billing_first_name DEFAULT \'\', billing_last_name DEFAULT \'\'',
    'order_items' => 'id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, product_name DEFAULT \'\', quantity INTEGER DEFAULT 1, price INTEGER DEFAULT 0,'
        . ' tax_total INTEGER DEFAULT 0, tax_rate DEFAULT NULL, saved_for_later INTEGER DEFAULT 0, recurring_payment_period DEFAULT \'\', recurring_start_date DEFAULT \'\'',
    'gift_cards' => 'id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER',
    'order_item_components' => 'id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER, product_id INTEGER, quantity INTEGER DEFAULT 1, unit_cost INTEGER DEFAULT 0',
    'supplier_feed_items' => 'id INTEGER PRIMARY KEY, product_id INTEGER, buy_price INTEGER, currency DEFAULT \'\', active INTEGER DEFAULT 1, dismissed INTEGER DEFAULT 0, changed_at INTEGER DEFAULT 0',
    'currencies' => 'id INTEGER PRIMARY KEY, code, exchange_rate REAL',
    'ship_tos' => 'order_id INTEGER, shipping_method_id INTEGER, shipping_cost INTEGER',
    'erp_accounts' => 'id INTEGER PRIMARY KEY, title',
    'erp_invoices' => 'id INTEGER PRIMARY KEY, direction DEFAULT \'sales\', doc_type DEFAULT \'invoice\', status DEFAULT \'issued\', parent_invoice_id INTEGER DEFAULT 0, order_id INTEGER DEFAULT 0,'
        . ' issue_date, currency, exchange_rate REAL DEFAULT 1, grand_total INTEGER DEFAULT 0, grand_total_base INTEGER DEFAULT 0, withholding_total INTEGER DEFAULT 0, account_id INTEGER DEFAULT 0, account_title DEFAULT \'\'',
    'erp_invoice_items' => 'id INTEGER PRIMARY KEY, invoice_id INTEGER, line_no INTEGER DEFAULT 1, product_id INTEGER DEFAULT 0, description DEFAULT \'\', quantity REAL DEFAULT 1,'
        . ' line_total INTEGER DEFAULT 0, discount_amount INTEGER DEFAULT 0, parent_line_id INTEGER DEFAULT 0,'
        . ' tax_rate REAL DEFAULT 0, tax_total INTEGER DEFAULT 0, withholding_code DEFAULT \'\', withholding_rate REAL DEFAULT 0',
    'erp_stock_moves' => 'id INTEGER PRIMARY KEY, invoice_id INTEGER, line_id INTEGER, product_id INTEGER, kind, quantity REAL DEFAULT 1, cost_total INTEGER, unit_cost INTEGER DEFAULT 0, unit_cost_fine INTEGER DEFAULT 0',
    'product_bundle_items' => 'bundle_id INTEGER, product_id INTEGER, quantity INTEGER DEFAULT 1',
    'erp_invoice_item_components' => 'line_id INTEGER, product_id INTEGER, quantity INTEGER DEFAULT 1',
    'erp_product_costs' => 'product_id INTEGER PRIMARY KEY, avg_cost INTEGER, avg_cost_fine INTEGER DEFAULT 0, last_cost INTEGER DEFAULT 0, updated_at INTEGER DEFAULT 0',
    'erp_account_transactions' => 'id INTEGER PRIMARY KEY, kind, direction, doc_date, amount_base INTEGER, doc_type, doc_id INTEGER',
    'erp_cash_transactions' => 'id INTEGER PRIMARY KEY, doc_type, doc_id INTEGER, direction, doc_date, amount_base INTEGER',
    'erp_cost_rates' => 'kind, rate_key, percent REAL, fixed INTEGER',
    'erp_order_costs' => 'id INTEGER PRIMARY KEY, order_id INTEGER, kind, source, source_ref, amount INTEGER, created_at, updated_at, UNIQUE (order_id, kind, source_ref)',
    'erp_order_profit' => 'order_id INTEGER PRIMARY KEY, order_date INTEGER, channel, revenue INTEGER, cost_product INTEGER, cost_payment INTEGER, cost_marketplace INTEGER,'
        . ' cost_shipping INTEGER, cost_other INTEGER, net INTEGER, margin, state, basis DEFAULT \'\', stale INTEGER DEFAULT 0, computed_at',
);

foreach ($tables as $name => $columns) {
    $pdo->exec('CREATE TABLE ' . $name . ' (' . $columns . ')');

    foreach ($shop[$name] ?? array() as $row) {
        $pdo->prepare('INSERT INTO ' . $name . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')
            ->execute(array_values($row));
    }
}

// MySQL's words in SQLite's; SQLite divides two integers as integers.
function pg_test_sql($sql, $params = array())
{
    global $pdo;

    $sql = str_replace(array('LEAST(', 'GREATEST(', ' / NULLIF(', 'ON DUPLICATE KEY UPDATE'), array('MIN(', 'MAX(', ' * 1.0 / NULLIF(', 'ON CONFLICT DO UPDATE SET'), $sql);
    $sql = preg_replace(array('/= VALUES\((\w+)\)/', '/CONCAT\(([\w.]+), \' \', ([\w.]+)\)/', '/CONCAT\(\'item:\', ([\w.]+)\)/'), array('= excluded.$1', '($1 || \' \' || $2)', '(\'item:\' || $1)'), $sql);
    $sql = preg_replace("/DATE_FORMAT\(([\w.]+), ('[^']+')\)/", 'strftime($2, $1)', $sql);
    $statement = $pdo->prepare($sql);
    $statement->execute(array_values((array) $params));

    return $statement;
}
function db($sql) { return pg_test_sql($sql); }
function db_q($sql, $params = array()) { return pg_test_sql($sql, $params); }
// Where each read of the orders never computed starts.
$new_reads = array();
function db_items($sql)
{
    global $new_reads;

    if (strpos($sql, 'erp_order_profit.order_id IS NULL') !== false && strpos($sql, 'LIMIT') !== false) {
        $new_reads[] = preg_match('/orders\.id > (\d+)/', $sql, $found) ? (int) $found[1] : -1;
    }

    return (strpos($sql, 'SHOW COLUMNS') === 0) ? array(array('Type' => "enum('average','supplier')")) : pg_test_sql($sql)->fetchAll(PDO::FETCH_ASSOC);
}
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_value($sql) { $row = pg_test_sql($sql)->fetch(PDO::FETCH_NUM); return $row ? $row[0] : ''; }
function db_values($sql) { return pg_test_sql($sql)->fetchAll(PDO::FETCH_COLUMN); }
function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table, $column = null)
{
    return in_array($table, db_values("SELECT name FROM sqlite_master WHERE type = 'table'"), true)
        && (($column === null) || in_array($column, array_column(pg_test_sql('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC), 'name'), true));
}
function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
$texts = array();
function pg_config_text($key) { global $texts; return $texts[$key] ?? ''; }
function pg_config_text_save($key, $value) { global $texts; $texts[$key] = (string) $value; return true; }
function erp_shipping_taxed() { return false; }
function pg_orders_units_to_send(array $order_ids, $now = null) { return array(); }
function erp_stock_ready() { return true; }
function pg_returns_ready() { return false; }
function pg_stock_ready() { return false; }
function erp_stock_cost($product_id) { return db_item("SELECT avg_cost, avg_cost_fine, last_cost FROM erp_product_costs WHERE product_id = '" . (int) $product_id . "'") ?: null; }
function erp_stock_bundles_ready() { return true; }
function pg_bundle_items($bundle_id) { return db_items("SELECT product_id, quantity FROM product_bundle_items WHERE bundle_id = '" . (int) $bundle_id . "'"); }
function pg_base_move_erp_refusal() { return ''; }
function pg_list_search_fold($text) { return strtolower((string) $text); }
// The report's small remainders, closed on invoices: this shop closed none.
function erp_remainder_profit(&$totals, &$months, $from, $to) {}

foreach (array('fn/ecommerce', 'fn/tax_inside', 'fn/order_discount_donation', 'erp/money', 'erp/fx', 'erp/order_bridge', 'erp/accountant', 'erp/vat_report', 'erp/cash_rounding', 'erp/profit', 'erp/order_profit', 'erp/profitability', 'erp/order_profit_view') as $file) {
    require_once(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php');
}

$out = array();

foreach ($shop['steps'] as $step) {
    if ($step === 'forget rates') {
        pg_config_text_save('erp_order_profit_rates_seen', '');
        continue;
    }

    if ($step !== 'run') {
        pg_test_sql(str_replace('NOW', (string) time(), $step));
        continue;
    }

    $new_reads = array();
    $run = erp_order_profit_run(function () use ($shop) { return $shop['seconds'] ?? 60; });
    $report = erp_profit_report('2026-01-01', '2026-12-31', array('orders' => true));
    $orders = array();

    foreach (db_items('SELECT * FROM erp_order_profit ORDER BY order_id') as $row) {
        $costs = db_items("SELECT source, source_ref, amount FROM erp_order_costs WHERE order_id = '" . (int) $row['order_id'] . "' ORDER BY id");
        $orders[(int) $row['order_id']] = array('cost' => (int) $row['cost_product'], 'net' => (int) $row['net'], 'state' => (string) $row['state'],
            'sources' => array_column($costs, 'source'));
    }

    $groups = erp_profitability_report('2026-01-01', '2026-12-31')['groups'];
    $out[] = array('done' => (int) $run['done'], 'reason' => (string) $run['reason'], 'orders' => $orders, 'new_reads' => $new_reads,
        'report' => array((int) $report['totals']['cogs'], (int) $report['totals']['net'], (int) $report['uncosted_lines']),
        'zero_cost' => (int) ($report['zero_cost_lines'] ?? 0),
        'incomplete' => array_column($groups, 'incomplete', 'product_id'),
        'break_even' => array_map(function ($even) { return $even['price']; }, erp_profitability_break_evens('2026-03-31', null)),
        'profitability' => array(array_sum(array_column($groups, 'cost_product')), array_sum(array_column($groups, 'net'))));
}

echo json_encode($out);
