<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Works out Profit and loss, Profitability and the orders' own profit for the
 * shop given as JSON in the first argument, on an in-memory SQLite copy of the
 * tables they read, in a PHP of its own so its stubs meet no other test's
 * functions. Prints one JSON object for tests/erp_profit_gift_card_test.php,
 * tests/erp_profit_exchange_difference_test.php,
 * tests/erp_profit_goods_lost_test.php, tests/erp_profit_unsent_units_test.php,
 * tests/erp_profit_goods_sent_again_test.php, tests/erp_profit_few_queries_test.php
 * and tests/erp_on_behalf_reports_test.php.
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
// The files of the ERP it reads are named below, the rest is stood in for.
require __DIR__ . '/stand_in_files.php';
pg_test_stand_in_files(array('/includes/erp/bootstrap.php'));
define('PG_API_PANEL', true);
define('ERP_ENABLED', true);
define('ECOMMERCE', true);
define('BASE_CURRENCY_CODE', $shop['base']);
define('BASE_CURRENCY_SYMBOL', '');

// PHP 8.4 gave SQLite a class of its own, and 8.5 deprecates the old method.
$sqlite = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pdo = new $sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->{($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction'}('IF', function ($condition, $yes, $no) { return $condition ? $yes : $no; }, 3);
$pdo->{($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction'}('UNIX_TIMESTAMP', function ($time) { return (int) strtotime($time . ' UTC'); }, 1);

$tables = array(
    'products' => 'id INTEGER PRIMARY KEY, name, short_description, tax_rate, start DEFAULT 0, selection_type DEFAULT \'\', gift_card INTEGER DEFAULT 0,'
        . ' inventory INTEGER DEFAULT 1, inventory_quantity INTEGER DEFAULT 0, shippable INTEGER DEFAULT 1, bundle INTEGER DEFAULT 0',
    'orders' => 'id INTEGER PRIMARY KEY, order_number, po_number DEFAULT \'\', status DEFAULT \'complete\', order_date INTEGER, subtotal INTEGER DEFAULT 0, discount INTEGER DEFAULT 0,'
        . ' tax INTEGER DEFAULT 0, shipping INTEGER DEFAULT 0, surcharge INTEGER DEFAULT 0, installment_charges INTEGER DEFAULT 0, total INTEGER DEFAULT 0,'
        . ' gift_card_discount INTEGER DEFAULT 0, refunded_amount INTEGER DEFAULT 0, payment_method DEFAULT \'\', erp_invoice_id INTEGER DEFAULT 0,'
        . ' erp_account_id INTEGER DEFAULT 0, contact_id INTEGER DEFAULT 0, charged_currency DEFAULT \'\', charged_rate REAL DEFAULT 0,'
        . ' type DEFAULT \'online\', billing_company DEFAULT \'\', billing_first_name DEFAULT \'\', billing_last_name DEFAULT \'\'',
    'order_items' => 'id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, product_name DEFAULT \'\', quantity INTEGER DEFAULT 1, price INTEGER DEFAULT 0,'
        . ' tax_total INTEGER DEFAULT 0, tax_rate DEFAULT NULL, saved_for_later INTEGER DEFAULT 0, recurring_payment_period DEFAULT \'\', recurring_start_date DEFAULT \'\','
        . ' ship_to_id INTEGER DEFAULT 0, shipped_quantity INTEGER DEFAULT 0, show_shipped_quantity INTEGER DEFAULT 0',
    'order_refunds' => 'id INTEGER PRIMARY KEY, order_id INTEGER, amount_cents INTEGER DEFAULT 0, refund_type DEFAULT \'refund\', notes DEFAULT \'\', created_at DEFAULT \'\'',
    'shipping_tracking_numbers' => 'id INTEGER PRIMARY KEY, order_id INTEGER, ship_to_id INTEGER DEFAULT 0, number DEFAULT \'\', source DEFAULT \'\', status DEFAULT \'\','
        . ' carrier DEFAULT \'\', tracking_url DEFAULT \'\', status_at INTEGER DEFAULT 0, format_warning DEFAULT \'\','
        . ' shipped_at INTEGER DEFAULT 0, delivered_at INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0',
    'shipping_methods' => 'id INTEGER PRIMARY KEY, carrier DEFAULT \'\'',
    'gift_cards' => 'id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER',
    'ship_tos' => 'order_id INTEGER, shipping_method_id INTEGER, shipping_cost INTEGER',
    'erp_account_transactions' => 'id INTEGER PRIMARY KEY, account_id INTEGER DEFAULT 1, doc_date, kind, direction, amount_base INTEGER, doc_type DEFAULT \'\', doc_id INTEGER DEFAULT 0',
    'erp_cash_transactions' => 'id INTEGER PRIMARY KEY, cash_account_id INTEGER DEFAULT 1, doc_date, direction, amount_base INTEGER, doc_type DEFAULT \'\', doc_id INTEGER DEFAULT 0',
    'erp_accounts' => 'id INTEGER PRIMARY KEY, title',
    'erp_invoices' => 'id INTEGER PRIMARY KEY, direction DEFAULT \'sales\', doc_type DEFAULT \'invoice\', status DEFAULT \'issued\', parent_invoice_id INTEGER DEFAULT 0,'
        . ' issue_date, currency, exchange_rate REAL DEFAULT 1, grand_total INTEGER DEFAULT 0, grand_total_base INTEGER DEFAULT 0, withholding_total INTEGER DEFAULT 0, order_id INTEGER DEFAULT 0, account_id INTEGER DEFAULT 0, account_title DEFAULT \'\'',
    'erp_invoice_items' => 'id INTEGER PRIMARY KEY, invoice_id INTEGER, line_no INTEGER DEFAULT 1, product_id INTEGER DEFAULT 0, description DEFAULT \'\', quantity REAL DEFAULT 1,'
        . ' line_total INTEGER DEFAULT 0, discount_amount INTEGER DEFAULT 0, parent_line_id INTEGER DEFAULT 0,'
        . ' tax_rate REAL DEFAULT 0, tax_total INTEGER DEFAULT 0, withholding_code DEFAULT \'\', withholding_rate REAL DEFAULT 0',
    'erp_stock_moves' => 'id INTEGER PRIMARY KEY, invoice_id INTEGER, line_id INTEGER, product_id INTEGER, kind, quantity REAL DEFAULT 1, cost_total INTEGER, unit_cost INTEGER DEFAULT 0, unit_cost_fine INTEGER DEFAULT 0',
    'erp_product_costs' => 'product_id INTEGER PRIMARY KEY, avg_cost INTEGER, avg_cost_fine INTEGER DEFAULT 0, last_cost INTEGER DEFAULT 0, updated_at INTEGER DEFAULT 0',
    'order_returns' => 'id INTEGER PRIMARY KEY, order_id INTEGER, status DEFAULT \'received\', received_at INTEGER, refunded_at INTEGER DEFAULT 0, closed_at INTEGER DEFAULT 0',
    'order_return_items' => 'id INTEGER PRIMARY KEY, return_id INTEGER, order_item_id INTEGER, quantity INTEGER, fit_quantity INTEGER DEFAULT NULL, fit_location_id INTEGER DEFAULT 0',
    'erp_stock_counts' => 'id INTEGER PRIMARY KEY, title DEFAULT \'\', status DEFAULT \'applied\', applied_at INTEGER',
    'erp_stock_count_items' => 'count_id INTEGER, product_id INTEGER, counted INTEGER, system_before INTEGER, scan_stock INTEGER DEFAULT NULL, updated_at INTEGER DEFAULT 0',
    'stock_locations' => 'id INTEGER PRIMARY KEY, name DEFAULT \'\', address, enabled INTEGER DEFAULT 1, is_default INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0, closed_to_sale INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0',
    'product_stock' => 'product_id INTEGER, location_id INTEGER, quantity INTEGER',
    'stock_moves' => 'id INTEGER PRIMARY KEY, product_id INTEGER, location_id INTEGER DEFAULT 1, delta INTEGER, reason, ref DEFAULT \'\', created_at INTEGER',
    'erp_cost_rates' => 'kind, rate_key, percent REAL, fixed INTEGER',
    'erp_order_costs' => 'id INTEGER PRIMARY KEY, order_id INTEGER, kind, source, source_ref, amount INTEGER, created_at, updated_at, UNIQUE (order_id, kind, source_ref)',
    'erp_order_profit' => 'order_id INTEGER PRIMARY KEY, order_date INTEGER, channel, revenue INTEGER, cost_product INTEGER, cost_payment INTEGER, cost_marketplace INTEGER,'
        . ' cost_shipping INTEGER, cost_other INTEGER, net INTEGER, margin, state, basis DEFAULT \'\', stale INTEGER DEFAULT 0, computed_at',
);

// A site whose invoice lines name their order.
if (isset($shop['line_orders'])) {
    $tables['erp_invoice_items'] .= ', order_id INTEGER DEFAULT 0';
}

// A site whose refunded returns keep how many of their units never left.
if (isset($shop['unsent'])) {
    $tables['order_returns'] .= ', refund_amount INTEGER DEFAULT 1';
    $tables['order_return_items'] .= ', unsent_quantity INTEGER DEFAULT NULL';
}

// A site that has the mark "Paid on the customer's behalf", and expenses.
if (isset($shop['marked'])) {
    $tables['products'] .= ', on_behalf INTEGER DEFAULT 0';
    $tables['orders'] .= ', prices_include_tax INTEGER DEFAULT 0';
    $tables['erp_accounts'] .= ', tax_number DEFAULT \'\', tax_office DEFAULT \'\', country_code DEFAULT \'\'';
    $tables['erp_invoices'] .= ', full_number DEFAULT \'\', edoc_kind DEFAULT \'\', gib_number DEFAULT \'\', gib_uuid DEFAULT \'\','
        . ' supplier_invoice_no DEFAULT \'\', supplier_invoice_date DEFAULT \'\', account_tax_number DEFAULT \'\', account_tax_office DEFAULT \'\', account_country_code DEFAULT \'\'';
    $tables['erp_invoice_items'] .= ', on_behalf INTEGER DEFAULT 0, tax2_rate REAL DEFAULT 0, tax2_amount INTEGER DEFAULT 0, withholding_amount INTEGER DEFAULT 0';
    $tables['erp_expense_categories'] = 'id INTEGER PRIMARY KEY, name, code DEFAULT \'\', on_behalf INTEGER DEFAULT 0';
    $tables['erp_cash_accounts'] = 'id INTEGER PRIMARY KEY, name DEFAULT \'\'';
    $tables['erp_expenses'] = 'id INTEGER PRIMARY KEY, category_id INTEGER DEFAULT 1, status DEFAULT \'paid\', expense_date, due_date DEFAULT \'0000-00-00\','
        . ' cash_account_id INTEGER DEFAULT 0, account_id INTEGER DEFAULT 0, document_no DEFAULT \'\', currency DEFAULT \'TRY\', supplier DEFAULT \'\', supplier_tax_number DEFAULT \'\','
        . ' description DEFAULT \'\', tax_deductible INTEGER DEFAULT 1, tax_rate REAL DEFAULT 0, net_base INTEGER, tax_base INTEGER DEFAULT 0, total_base INTEGER, on_behalf INTEGER DEFAULT 0';
}

// A site that can send the goods of an order again, with sets and the units
// each line took from the stock.
if (isset($shop['sent_again']) || isset($shop['periods'])) {
    $tables['orders'] .= ', follows_order_id INTEGER DEFAULT 0, follows_kind DEFAULT \'\'';
    $tables['order_items'] .= ', stock_taken INTEGER DEFAULT NULL, stock_returned INTEGER DEFAULT NULL';
    $tables['order_item_components'] = 'id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER, product_id INTEGER, quantity INTEGER DEFAULT 1, unit_cost DEFAULT NULL,'
        . ' stock_taken INTEGER DEFAULT NULL, stock_returned INTEGER DEFAULT NULL';
    $tables['product_bundle_items'] = 'id INTEGER PRIMARY KEY, bundle_id INTEGER, product_id INTEGER, quantity INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0';
    $tables['order_return_item_parts'] = 'id INTEGER PRIMARY KEY, return_id INTEGER, return_item_id INTEGER, product_id INTEGER, quantity INTEGER, kept_quantity INTEGER DEFAULT 0, fit_quantity INTEGER DEFAULT NULL';
}

// What pg_bundle_items() reads of a component.
if (isset($shop['periods']) || isset($tables['product_bundle_items'])) {
    $tables['products'] .= ', price INTEGER DEFAULT 0, backorder INTEGER DEFAULT 0, enabled INTEGER DEFAULT 1, recurring INTEGER DEFAULT 0';

    foreach (array('add_comment', 'add_comment_page_id', 'email_page', 'grant_private_access', 'membership_renewal', 'submit_form', 'submit_form_create', 'submit_form_custom_form_page_id', 'submit_form_update') as $column) {
        $tables['products'] .= ', ' . $column . ' DEFAULT 0';
    }
}

// A site whose whole report is asked for keeps what each bundle line was sold
// with, and can have its documents many times over.
if (isset($shop['periods'])) {
    $tables['erp_invoice_item_components'] = 'id INTEGER PRIMARY KEY, line_id INTEGER, product_id INTEGER, quantity REAL DEFAULT 1';
    foreach (array('erp_invoices', 'erp_invoice_items', 'erp_stock_moves', 'erp_invoice_item_components') as $name) {
        $rows = $shop[$name];

        for ($copy = 1; $copy < ($shop['copies'] ?? 1); $copy++) {
            foreach ($rows as $row) {
                foreach (array('id', 'invoice_id', 'line_id', 'parent_invoice_id', 'parent_line_id') as $key) {
                    if (!empty($row[$key])) {
                        $row[$key] += 1000 * $copy;
                    }
                }

                $shop[$name][] = $row;
            }
        }
    }

    function erp_stock_bundles_ready() { return true; }
}

// A site whose supplier feeds keep buy prices.
if (isset($shop['supplier_feed_items'])) {
    $tables['supplier_feed_items'] = 'id INTEGER PRIMARY KEY, product_id INTEGER, buy_price INTEGER, currency DEFAULT \'\', active INTEGER DEFAULT 1, dismissed INTEGER DEFAULT 0, changed_at INTEGER DEFAULT 0';
    $tables['currencies'] = 'code, exchange_rate REAL';
}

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

    $GLOBALS['pg_test_queries'] = ($GLOBALS['pg_test_queries'] ?? 0) + 1;
    $sql = str_replace(array('LEAST(', 'GREATEST(', ' / NULLIF(', 'ON DUPLICATE KEY UPDATE'), array('MIN(', 'MAX(', ' * 1.0 / NULLIF(', 'ON CONFLICT DO UPDATE SET'), $sql);
    $sql = preg_replace(array('/= VALUES\((\w+)\)/', '/CONCAT\(([\w.]+), \' \', ([\w.]+)\)/'), array('= excluded.$1', '($1 || \' \' || $2)'), $sql);
    $sql = preg_replace("/DATE_FORMAT\(([\w.]+), ('[^']+')\)/", 'strftime($2, $1)', $sql);
    $statement = $pdo->prepare($sql);
    $statement->execute(array_values((array) $params));

    return $statement;
}
function db($sql) { return pg_test_sql($sql); }
function db_q($sql, $params = array()) { return pg_test_sql($sql, $params); }
function db_items($sql)
{
    if (strpos($sql, 'SHOW COLUMNS') === 0) {
        return isset($GLOBALS['shop']['supplier_feed_items']) ? array(array('Type' => "enum('average','supplier')")) : array();
    }

    if (preg_match('/SELECT[^()]*\bbuy_price\b[^()]*FROM supplier_feed_items\b/', $sql)) {
        $GLOBALS['pg_test_feed_reads'] = ($GLOBALS['pg_test_feed_reads'] ?? 0) + 1;
    }

    return pg_test_sql($sql)->fetchAll(PDO::FETCH_ASSOC);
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
function pg_config_text($key) { return (string) ($GLOBALS['shop']['config_text'][$key] ?? ''); }
function pg_config_text_save($key, $value) { return true; }
function erp_shipping_taxed() { return false; }
// The goods lost load the real reader with the stock counts.
if (!isset($shop['lost'])) {
    function pg_orders_units_to_send(array $order_ids, $now = null) { return array(); }
}
function erp_stock_ready() { return true; }
function erp_stock_cost($product_id) { return db_item("SELECT avg_cost, avg_cost_fine, last_cost FROM erp_product_costs WHERE product_id = '" . (int) $product_id . "'") ?: (isset($GLOBALS['shop']['periods']) ? '' : array('avg_cost' => 0, 'last_cost' => 0)); }
function pg_returns_ready() { return pg_schema_has('order_returns'); }
function api_money($amount) { return (int) $amount; }
function erp_tax_label($key = '') { return 'Tax'; }
function pg_base_move_erp_refusal() { return ''; }
function pg_list_search_fold($text) { return strtolower((string) $text); }
// The report's small remainders, closed on invoices: this shop closed none.
function erp_remainder_profit(&$totals, &$months, $from, $to) {}

foreach (array('fn/ecommerce', 'fn/tax_inside', 'fn/xlsx_write', 'fn/order_discount_donation', 'fn/bundles', 'fn/stock_sales', 'fn/stock_locations', 'fn/store_credit_points', 'fn/shipping', 'erp/money', 'erp/stock_counts', 'erp/export', 'erp/fx', 'erp/order_bridge', 'erp/accountant', 'erp/vat_report', 'erp/cash_rounding', 'erp/profit', 'erp/order_profit', 'erp/profitability', 'erp/order_profit_view', 'erp/api_reports') as $file) {
    require_once(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php');
}

if (isset($shop['marked'])) {
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/rules.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
}

// The whole report of each period, and how many queries it asked.
if (isset($shop['periods'])) {
    $out = array();

    foreach ($shop['periods'] as $name => $period) {
        $GLOBALS['pg_test_queries'] = 0;
        $GLOBALS['pg_test_feed_reads'] = 0;
        $out[$name] = array('report' => erp_profit_report($period[0], $period[1], array('orders' => !empty($period[2]))));
        $out[$name]['queries'] = $GLOBALS['pg_test_queries'];

        if (isset($shop['supplier_feed_items'])) {
            $out[$name]['feed_reads'] = $GLOBALS['pg_test_feed_reads'];
            $out[$name]['api'] = erp_api_profit_report_present($out[$name]['report'], 50);
        }
    }

    // What the orders' own Profit cards make of the same feed.
    if (isset($shop['supplier_feed_items'])) {
        erp_order_profit_run(function () { return 60; });
        $out['order_costs'] = db_items('SELECT order_id, cost_product, state FROM erp_order_profit ORDER BY order_id');
    }

    echo json_encode($out);
    exit;
}

$out = array('run' => erp_order_profit_run(function () { return 60; }));

// A second pass finds nothing to compute again.
$out['again'] = erp_order_profit_run(function () { return 60; })['done'];

foreach (array('invoices' => false, 'all' => true) as $name => $orders) {
    $report = erp_profit_report('2026-01-01', '2026-12-31', array('orders' => $orders));
    $totals = $report['totals'];
    $out[$name] = array(
        'revenue' => (int) $totals['revenue'], 'cogs' => (int) $totals['cogs'], 'net' => (int) $totals['net'],
        'uncosted' => (int) $report['uncosted_lines'], 'estimated' => (int) $report['estimated_lines'],
        'products' => array_column($report['products'], 'revenue', 'product_id'),
        'costs' => array_column($report['products'], 'cost', 'product_id'),
        'units' => array_column($report['products'], 'quantity', 'product_id'),
        'account_costs' => array_sum(array_column($report['accounts'], 'cost')),
        'months' => array_column($report['months'], 'cogs'),
        'accounts' => array_sum(array_column($report['accounts'], 'revenue')),
        'orders' => array((int) $report['orders']['count'], (int) $report['orders']['net']),
    );
}

// The exchange difference of a period: the report's, the API's and the workbook's.
if (isset($shop['from'])) {
    $report = erp_profit_report($shop['from'], $shop['to']);
    $path = tempnam(sys_get_temp_dir(), 'pgt');
    $sheets = '';

    if (erp_profit_workbook($report, $path)) {
        $zip = new ZipArchive();
        $zip->open($path);

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $sheets .= $zip->getFromIndex($index);
        }

        $zip->close();
    }

    unlink($path);
    $out['exchange'] = array(
        'totals' => $report['totals'], 'months' => $report['months'], 'rows' => $report['exchange_rows'] ?? null,
        'api' => erp_api_profit_figures_present($report['totals']),
        'workbook' => ($sheets === '') ? null : substr_count($sheets, 'Exchange difference (realised)'),
    );
}

// The goods lost of a period: the figures, their parts, what Returns shows of
// the same days, and what the API and the workbook say.
if (isset($shop['lost'])) {
    foreach (array('invoices' => false, 'all' => true) as $name => $orders) {
        $GLOBALS['pg_test_feed_reads'] = 0;
        $report = erp_profit_report($shop['lost'][0], $shop['lost'][1], array('orders' => $orders));
        $out['lost'][$name] = array('totals' => $report['totals'], 'months' => $report['months'], 'parts' => $report['goods_lost'], 'uncosted' => $report['uncosted_lines'],
            'sent' => $report['goods_sent_again'] ?? null, 'orders' => $report['orders'], 'products' => array_column($report['products'], 'cost', 'product_id'),
            'feed_reads' => $GLOBALS['pg_test_feed_reads'], 'estimated_lines' => $report['estimated_lines'], 'supplier_lines' => $report['supplier_cost_lines']);
    }

    // The workbook of a shop with gift cards loads the whole module.
    if (!array_filter(array_column($shop['products'] ?? array(), 'gift_card'))) {
        $path = tempnam(sys_get_temp_dir(), 'pgt');
        erp_profit_workbook($report, $path);
        $zip = new ZipArchive();
        $zip->open($path);
        $out['workbook'] = (string) $zip->getFromName('xl/worksheets/sheet1.xml') . (string) $zip->getFromName('xl/sharedStrings.xml');
        $out['workbook_months'] = (string) $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        unlink($path);
    }

    $period = array(strtotime($shop['lost'][0] . ' 00:00:00'), true, '', strtotime($shop['lost'][1] . ' 23:59:59'));
    $goods = pg_return_goods_fed(pg_return_goods_figures(...$period) + array('not_back' => pg_return_goods_not_back(...$period)));
    $out['returns_screen'] = $goods['lost'];
    $out['returns_goods'] = array($goods['lost'], $goods['uncosted'], $goods['supplier'] ?? 0, $goods['not_back']['lost'], $goods['not_back']['uncosted'], $goods['not_back']['supplier'] ?? 0);
    $out['api'] = erp_api_profit_report_present($report, 50);
}

// What the marked lines and expenses leave in each report of the year.
if (isset($shop['marked'])) {
    $report = erp_profit_report('2026-01-01', '2026-12-31', array('orders' => true));
    $vat = erp_vat_report('2026-01-01', '2026-12-31');
    $rates = function ($rows) {
        return array_map(function ($row) {
            return array($row['key'], (float) $row['rate'], (int) $row['net'], (int) $row['tax_amount']);
        }, array_values((array) $rows));
    };
    // The same year asked for one month at a time: a month is read alone.
    $out['vat_year'] = $vat['documents'];
    $out['vat_by_month'] = array();
    foreach (range(1, 12) as $month) {
        $from = sprintf('2026-%02d-01', $month);
        $out['vat_by_month'] = array_merge($out['vat_by_month'], erp_vat_report($from, date('Y-m-t', strtotime($from)))['documents']);
    }
    $profitability = erp_profitability_report('2026-01-01', '2026-12-31');
    $out['marked'] = array(
        'totals' => array_intersect_key($report['totals'], array_flip(array('revenue', 'cogs', 'purchase_costs', 'expenses', 'net'))),
        'set' => $report['on_behalf'] ?? null,
        'expenses' => array_column($report['expenses']['categories'], 'cost', 'name'),
        'vat' => array('rates' => $rates($vat['rates']), 'on_behalf' => $rates($vat['on_behalf'] ?? array()),
            'expense_tax' => $vat['kinds']['expense']['on_behalf_tax'] ?? null, 'purchase_tax' => $vat['kinds']['purchase']['on_behalf_tax'] ?? null,
            'withheld' => (int) $vat['kinds']['sales']['withholding'], 'totals' => $vat['totals']),
        'profitability' => $profitability['on_behalf'] ?? null,
        'refund' => array_column(db_items("SELECT source_ref, amount FROM erp_order_costs WHERE kind = 'refund'"), 'amount', 'source_ref'),
    );
}

// An order's Profit card, and a product's margin beside its order's profit.
if (!empty($shop['card'])) {
    // The time the row was worked out is no part of what is compared.
    if (!function_exists('get_absolute_time')) {
        function get_absolute_time() { return ''; }
    }

    if (!function_exists('h')) {
        function h($text) { return htmlspecialchars((string) $text, ENT_NOQUOTES); }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_insights.php');
    $out['card'] = trim((string) preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', erp_order_profit_card($shop['card'], 'complete')))));
    $out['margins'] = array();

    foreach (array_column($shop['products'], 'id') as $id) {
        $out['margins'][$id] = pg_product_insights_margin($id, array('start' => 0));
    }
}

$out['order'] = array();
foreach (db_items('SELECT * FROM erp_order_profit ORDER BY order_id') as $row) {
    $costs = db_items("SELECT kind, source, source_ref, amount FROM erp_order_costs WHERE order_id = '" . (int) $row['order_id'] . "' ORDER BY id");
    $out['order'][(int) $row['order_id']] = array((int) $row['revenue'], (int) $row['cost_product'], (int) $row['net'], (string) $row['state'], array_column($costs, 'source_ref'));
}

$report = erp_profitability_report('2026-01-01', '2026-12-31');
$out['profitability_orders'] = (int) $report['orders'];
$out['profitability'] = array();
foreach ($report['groups'] as $group) {
    $out['profitability'][(int) $group['product_id']] = array((int) $group['revenue'], (int) $group['cost_product'], (int) $group['net']);
}

echo json_encode($out);
