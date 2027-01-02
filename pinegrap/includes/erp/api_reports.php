<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the profit report, the cash flow report, the cash forecast, an
 * account's late payment fee and the dashboard figures through the external
 * API, and the fee's invoice draft.
 *
 * Each one reads the function its screen reads (profit.php, cashflow.php,
 * cash_forecast.php, late_fee.php and the functions behind the dashboard
 * cards), so a figure an application gets is the one an operator sees for
 * the same day. Money is in the store currency, in minor units.
 *
 * The cash flow and the cash forecast are about the tills, which the panel
 * keeps behind the cash right: they need the erp_cash:read scope and an
 * owner who holds that right. The late fee is read from the ledger and
 * written, like the panel's button, only as a sales invoice draft.
 * The dashboard is ledger reading; its till figures are filled in only for a
 * key that could read the tills, and are null otherwise, the way the panel
 * leaves the till card out rather than showing it as zero.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   Profit and loss
   --------------------------------------------------------------------------- */

/**
 * One set of profit figures, with its margins.
 *
 * @param array $figures  erp_profit_blank() shape, finished
 * @return array
 */
function erp_api_profit_figures_present($figures)
{
    return array(
        'sales' => api_money($figures['sales']),
        'order_sales' => api_money($figures['order_sales']),
        'returns' => api_money($figures['returns']),
        'revenue' => api_money($figures['revenue']),
        'cogs' => api_money($figures['cogs']),
        'cogs_estimated' => api_money($figures['cogs_estimated']),
        'goods_lost' => api_money($figures['goods_lost']),
        'goods_sent_again' => api_money($figures['goods_sent_again']),
        'gross' => api_money($figures['gross']),
        'purchase_costs' => api_money($figures['purchase_costs']),
        'expenses' => api_money($figures['expenses']),
        'given_up' => api_money($figures['given_up']),
        'exchange_difference' => api_money($figures['exchange_difference']),
        'cash_rounding' => api_money($figures['cash_rounding']),
        'net' => api_money($figures['net']),
        'gross_margin' => erp_profit_margin($figures['gross'], $figures['revenue']),
        'net_margin' => erp_profit_margin($figures['net'], $figures['revenue']),
    );
}

// What erp_api_profit_figures_present() returns.
function erp_api_profit_figures_schema()
{
    return array(
        'sales' => 'integer',
        'order_sales' => 'integer',
        'returns' => 'integer',
        'revenue' => 'integer',
        'cogs' => 'integer',
        'cogs_estimated' => 'integer',
        'goods_lost' => 'integer',
        'goods_sent_again' => 'integer',
        'gross' => 'integer',
        'purchase_costs' => 'integer',
        'expenses' => 'integer',
        'given_up' => 'integer',
        'exchange_difference' => 'integer',
        'cash_rounding' => 'integer',
        'net' => 'integer',
        'gross_margin' => 'number?',
        'net_margin' => 'number?',
    );
}

function erp_api_profit_month_present($month, $figures)
{
    return array_merge(array('month' => (string) $month), erp_api_profit_figures_present($figures));
}

function erp_api_profit_product_present($product)
{
    return array(
        'product_id' => (int) $product['product_id'],
        'sku' => (string) $product['sku'],
        'name' => (string) $product['name'],
        'quantity' => (float) $product['quantity'],
        'revenue' => api_money($product['revenue']),
        'cost' => api_money($product['cost']),
        'profit' => api_money($product['profit']),
        'margin' => $product['margin'],
        'lines' => (int) $product['lines'],
        'estimated_lines' => (int) $product['estimated'],
        'supplier_cost_lines' => (int) $product['supplier'],
        'uncosted_lines' => (int) $product['uncosted'],
    );
}

function erp_api_profit_account_present($account)
{
    return array(
        'account_id' => (int) $account['account_id'],
        'title' => (string) $account['title'],
        'documents' => (int) $account['documents'],
        'revenue' => api_money($account['revenue']),
        'cost' => api_money($account['cost']),
        'profit' => api_money($account['profit']),
        'margin' => $account['margin'],
    );
}

function erp_api_profit_category_present($category)
{
    return array(
        'category_id' => (int) $category['category_id'],
        'name' => (string) $category['name'],
        'code' => (string) $category['code'],
        'count' => (int) $category['count'],
        'net' => api_money($category['net']),
        'tax' => api_money($category['tax']),
        'deductible_tax' => api_money($category['deductible_tax']),
        'total' => api_money($category['total']),
        'cost' => api_money($category['cost']),
        'unpaid' => api_money($category['unpaid']),
    );
}

// An order whose goods were sent again at no price.
function erp_api_profit_sent_again_present($order)
{
    return array(
        'order_id' => (int) $order['id'],
        'order_number' => (string) $order['number'],
        'cost' => api_money($order['amount']),
    );
}

/**
 * The products of the profit report, all of them, highest first by a figure;
 * equal ones stay in the report's order. Pure.
 *
 * @param array  $products erp_profit_report()'s
 * @param string $sort     profit (the report's own order), revenue or quantity
 * @return array
 */
function erp_api_profit_products_sorted($products, $sort)
{
    $products = array_values((array) $products);

    if (!in_array($sort, array('revenue', 'quantity'), true)) {
        return $products;
    }

    $places = array_keys($products);

    usort($places, function ($a, $b) use ($products, $sort) {
        return ($products[$b][$sort] <=> $products[$a][$sort]) ?: ($a <=> $b);
    });

    return array_map(function ($place) use ($products) {
        return $products[$place];
    }, $places);
}

/**
 * @param array  $report  erp_profit_report()
 * @param int    $limit   How many product, account and sent-again order rows to list
 * @param string $sort    erp_api_profit_products_sorted()
 * @return array
 */
function erp_api_profit_report_present($report, $limit, $sort = 'profit')
{
    return array(
        'from' => (string) $report['from'],
        'to' => (string) $report['to'],
        'currency' => erp_base_currency(),
        'totals' => erp_api_profit_figures_present($report['totals']),
        'months' => array_values(array_map('erp_api_profit_month_present', array_keys($report['months']), array_values($report['months']))),
        'products' => array_values(array_map('erp_api_profit_product_present', array_slice(erp_api_profit_products_sorted($report['products'], $sort), 0, $limit))),
        'products_count' => count($report['products']),
        'accounts' => array_values(array_map('erp_api_profit_account_present', array_slice($report['accounts'], 0, $limit))),
        'accounts_count' => count($report['accounts']),
        'expense_categories' => array_values(array_map('erp_api_profit_category_present', (array) ($report['expenses']['categories'] ?? array()))),
        'purchase_cost_lines' => (int) $report['purchase_cost_lines'],
        'estimated_lines' => (int) $report['estimated_lines'],
        'supplier_cost_lines' => (int) $report['supplier_cost_lines'],
        'uncosted_lines' => (int) $report['uncosted_lines'],
        'zero_cost_lines' => (int) $report['zero_cost_lines'],
        'goods_lost_parts' => array(
            'returns' => api_money($report['goods_lost']['returns']['amount']),
            'returns_in_cogs' => api_money($report['goods_lost']['returns']['held']),
            'without_goods' => api_money($report['goods_lost']['not_back']['amount']),
            'without_goods_in_cogs' => api_money($report['goods_lost']['not_back']['held']),
            'stock_counts' => api_money($report['goods_lost']['counts']['amount']),
            'short_picks' => api_money($report['goods_lost']['picks']['amount']),
        ),
        'goods_sent_again_orders' => array_map('erp_api_profit_sent_again_present', array_slice($report['goods_sent_again']['orders'], 0, $limit)),
        'goods_sent_again_orders_count' => count($report['goods_sent_again']['orders']),
        'uninvoiced_orders' => array(
            'included' => !empty($report['orders']['included']),
            'count' => (int) $report['orders']['count'],
            'net' => api_money($report['orders']['net']),
            'before_books_count' => erp_orders_kept_out_period('before', (string) $report['from'], (string) $report['to'])['count'],
        ),
        // Paid on the customer's behalf: in none of the figures above.
        'on_behalf' => array(
            'count' => (int) $report['on_behalf']['count'],
            'invoiced' => api_money($report['on_behalf']['invoiced']),
            'paid_on' => api_money($report['on_behalf']['paid']),
            'still_to_pay_on' => api_money($report['on_behalf']['left']),
        ),
    );
}

// What erp_api_profit_report_present() returns, declared for the OpenAPI document.
function erp_api_profit_report_schema()
{
    return array(
        'from' => 'date',
        'to' => 'date',
        'currency' => 'string',
        'totals' => erp_api_profit_figures_schema(),
        'months' => array(array_merge(array('month' => 'string'), erp_api_profit_figures_schema())),
        'products' => array(array(
            'product_id' => 'integer',
            'sku' => 'string',
            'name' => 'string',
            'quantity' => 'number',
            'revenue' => 'integer',
            'cost' => 'integer',
            'profit' => 'integer',
            'margin' => 'number?',
            'lines' => 'integer',
            'estimated_lines' => 'integer',
            'supplier_cost_lines' => 'integer',
            'uncosted_lines' => 'integer',
        )),
        'products_count' => 'integer',
        'accounts' => array(array(
            'account_id' => 'integer',
            'title' => 'string',
            'documents' => 'integer',
            'revenue' => 'integer',
            'cost' => 'integer',
            'profit' => 'integer',
            'margin' => 'number?',
        )),
        'accounts_count' => 'integer',
        'expense_categories' => array(array(
            'category_id' => 'integer',
            'name' => 'string',
            'code' => 'string',
            'count' => 'integer',
            'net' => 'integer',
            'tax' => 'integer',
            'deductible_tax' => 'integer',
            'total' => 'integer',
            'cost' => 'integer',
            'unpaid' => 'integer',
        )),
        'purchase_cost_lines' => 'integer',
        'estimated_lines' => 'integer',
        'supplier_cost_lines' => 'integer',
        'uncosted_lines' => 'integer',
        'zero_cost_lines' => 'integer',
        'goods_lost_parts' => array(
            'returns' => 'integer',
            'returns_in_cogs' => 'integer',
            'without_goods' => 'integer',
            'without_goods_in_cogs' => 'integer',
            'stock_counts' => 'integer',
            'short_picks' => 'integer',
        ),
        'goods_sent_again_orders' => array(array(
            'order_id' => 'integer',
            'order_number' => 'string',
            'cost' => 'integer',
        )),
        'goods_sent_again_orders_count' => 'integer',
        'uninvoiced_orders' => array(
            'included' => 'boolean',
            'count' => 'integer',
            'net' => 'integer',
            'before_books_count' => 'integer',
        ),
        'on_behalf' => array(
            'count' => 'integer',
            'invoiced' => 'integer',
            'paid_on' => 'integer',
            'still_to_pay_on' => 'integer',
        ),
    );
}

function erp_api_reports_profit($params)
{
    $period = erp_api_report_period($params);
    $limit = (int) ($params['limit'] ?? 50);

    // The screen remembers the orders choice in a cookie; a caller says it
    // each time.
    $report = erp_profit_report($period['from'], $period['to'], array('orders' => !empty($params['orders'])));

    api_ok(erp_api_profit_report_present($report, $limit, (string) ($params['sort'] ?? 'profit')));
}

/* ---------------------------------------------------------------------------
   Cash flow
   --------------------------------------------------------------------------- */

function erp_api_cashflow_row_present($row)
{
    return array(
        'key' => (string) $row['key'],
        'start' => (string) $row['start'],
        'end' => (string) $row['end'],
        'in' => api_money($row['in']),
        'out' => api_money($row['out']),
        'net' => api_money($row['net']),
        'exchange_difference' => api_money($row['difference']),
        'count' => (int) $row['count'],
        'balance' => api_money($row['balance']),
    );
}

function erp_api_cashflow_till_present($till)
{
    return array(
        'cash_account_id' => (int) $till['id'],
        'name' => (string) $till['name'],
        'kind' => (string) $till['kind'],
        'currency' => (string) $till['currency'],
        'is_active' => (bool) $till['is_active'],
        'in_base' => (bool) $till['in_base'],
        'opening' => api_money($till['opening']),
        'in' => api_money($till['in']),
        'out' => api_money($till['out']),
        'net' => api_money($till['net']),
        'closing' => api_money($till['closing']),
        'count' => (int) $till['count'],
    );
}

function erp_api_cashflow_method_present($method, $sums)
{
    return array(
        'method' => (string) $method,
        'in' => api_money($sums['in']),
        'out' => api_money($sums['out']),
        'count' => (int) $sums['count'],
    );
}

/**
 * @param array $options  erp_cashflow_options()
 * @param array $report   erp_cashflow_report()
 * @param array $tills    erp_cashflow_by_till()
 * @param array $methods  erp_cashflow_by_method()
 * @return array
 */
function erp_api_cashflow_report_present($options, $report, $tills, $methods)
{
    return array(
        'from' => (string) $options['from'],
        'to' => (string) $options['to'],
        'group' => (string) $options['group'],
        'cash_account_id' => ((int) $options['till'] > 0) ? (int) $options['till'] : null,
        'currency' => erp_base_currency(),
        'opening' => api_money($report['opening']),
        'in' => api_money($report['in']),
        'out' => api_money($report['out']),
        'net' => api_money($report['net']),
        'exchange_difference' => api_money($report['difference']),
        'closing' => api_money($report['closing']),
        'count' => (int) $report['count'],
        'foreign_tills' => (int) $report['foreign_tills'],
        'rows' => array_values(array_map('erp_api_cashflow_row_present', $report['rows'])),
        'tills' => array_values(array_map('erp_api_cashflow_till_present', $tills)),
        'methods' => array_values(array_map('erp_api_cashflow_method_present', array_keys($methods), array_values($methods))),
    );
}

// What erp_api_cashflow_report_present() returns, declared for the OpenAPI document.
function erp_api_cashflow_report_schema()
{
    return array(
        'from' => 'date',
        'to' => 'date',
        'group' => 'string',
        'cash_account_id' => 'integer?',
        'currency' => 'string',
        'opening' => 'integer',
        'in' => 'integer',
        'out' => 'integer',
        'net' => 'integer',
        'exchange_difference' => 'integer',
        'cash_rounding' => 'integer',
        'closing' => 'integer',
        'count' => 'integer',
        'foreign_tills' => 'integer',
        'rows' => array(array(
            'key' => 'string',
            'start' => 'date',
            'end' => 'date',
            'in' => 'integer',
            'out' => 'integer',
            'net' => 'integer',
            'exchange_difference' => 'integer',
        'cash_rounding' => 'integer',
            'count' => 'integer',
            'balance' => 'integer',
        )),
        'tills' => array(array(
            'cash_account_id' => 'integer',
            'name' => 'string',
            'kind' => 'string',
            'currency' => 'string',
            'is_active' => 'boolean',
            'in_base' => 'boolean',
            'opening' => 'integer',
            'in' => 'integer',
            'out' => 'integer',
            'net' => 'integer',
            'closing' => 'integer',
            'count' => 'integer',
        )),
        'methods' => array(array(
            'method' => 'string',
            'in' => 'integer',
            'out' => 'integer',
            'count' => 'integer',
        )),
    );
}

/**
 * The period a cash flow call names, refused rather than trimmed: the screen
 * cuts what it cannot show, a caller is told instead, so the figures never
 * cover less than was asked for.
 *
 * @param array  $params  from, to (unix, as the router gives them)
 * @param string $today   Y-m-d
 * @return array ['from' => Y-m-d, 'to' => Y-m-d]
 */
function erp_api_cashflow_period($params, $today)
{
    $to = isset($params['to']) ? erp_api_day($params['to']) : $today;
    $from = isset($params['from']) ? erp_api_day($params['from']) : substr($to, 0, 7) . '-01';

    if ($to > $today) {
        api_fail_validation(lang('The cash flow covers what has happened, so the end date cannot be after today.'), 'to');
    }

    if ($from > $to) {
        api_fail_validation(lang('Choose a start date on or before the end date.'), 'from');
    }

    // Calendar days, as erp_cashflow_options() counts them: seconds over
    // 86400 came up a day short across a daylight saving change, so one day
    // too many passed here and the screen's function cut the start date.
    if (((int) date_diff(date_create($from), date_create($to))->days + 1) > ERP_CASHFLOW_MAX_DAYS) {
        api_fail_validation(lang(array(
            'string' => 'The report covers at most {var:1} days at a time.',
            'vars' => ERP_CASHFLOW_MAX_DAYS,
        )), 'from');
    }

    return array('from' => $from, 'to' => $to);
}

function erp_api_reports_cashflow($params)
{
    if (!erp_api_owner()['cash']) {
        api_fail(403, 'forbidden', lang('The application owner does not hold the ERP cash right.'));
    }

    $period = erp_api_cashflow_period($params, date('Y-m-d'));
    $from = $period['from'];
    $to = $period['to'];

    $till = (int) ($params['cash_account_id'] ?? 0);

    if (($till > 0) && !is_array(db_item("SELECT id FROM erp_cash_accounts WHERE id = '" . $till . "' LIMIT 1"))) {
        api_fail_validation(lang('That till or bank account could not be found.'), 'cash_account_id');
    }

    $options = erp_cashflow_options(array(
        'from' => $from,
        'to' => $to,
        'group' => (string) ($params['group'] ?? ''),
        'till' => $till,
    ));

    api_ok(erp_api_cashflow_report_present($options, erp_cashflow_report($options), erp_cashflow_by_till($options), erp_cashflow_by_method($options)));
}

/* ---------------------------------------------------------------------------
   Cash forecast
   --------------------------------------------------------------------------- */

/**
 * One column of the forecast: past due, or thirty days of it.
 *
 * @param string $key       overdue | d30 | d60 | d90
 * @param array  $forecast  erp_cash_forecast()
 * @return array
 */
function erp_api_cash_forecast_column_present($key, $forecast)
{
    $bucket = $forecast['buckets'][$key];

    return array(
        'key' => (string) $key,
        'start' => ((string) $bucket['start'] !== '') ? (string) $bucket['start'] : null,
        'end' => (string) $bucket['end'],
        'in' => api_money($forecast['in'][$key]),
        'out' => api_money($forecast['out'][$key]),
        'net' => api_money($forecast['net'][$key]),
        'position' => api_money($forecast['position'][$key]),
    );
}

/**
 * One kind of expected movement, its amounts in the order of the columns.
 *
 * @param string $kind      erp_cash_forecast_kinds() key
 * @param array  $forecast  erp_cash_forecast()
 * @return array
 */
function erp_api_cash_forecast_kind_present($kind, $forecast)
{
    $amounts = $forecast['kinds'][$kind];

    return array(
        'kind' => (string) $kind,
        'direction' => (string) erp_cash_forecast_kinds()[$kind]['direction'],
        'total' => api_money($amounts['total']),
        'amounts' => array_map(function ($key) use ($amounts) {
            return api_money($amounts[$key]);
        }, array_keys($forecast['buckets'])),
    );
}

function erp_api_cash_forecast_item_present($item)
{
    return array(
        'kind' => (string) $item['kind'],
        'direction' => (string) $item['direction'],
        'date' => (string) $item['date'],
        'column' => (string) $item['bucket'],
        'amount' => api_money($item['amount']),
        'title' => (string) ($item['title'] ?? ''),
        'party' => (string) ($item['party'] ?? ''),
        'account_id' => (int) ($item['account_id'] ?? 0),
        'source' => (string) ($item['source'] ?? ''),
        'source_id' => (int) ($item['source_id'] ?? 0),
    );
}

/**
 * @param array $forecast  erp_cash_forecast()
 * @param int   $limit     How many items to list
 * @return array
 */
function erp_api_cash_forecast_present($forecast, $limit)
{
    return array(
        'as_of' => (string) $forecast['today'],
        'horizon' => (int) $forecast['horizon'],
        'currency' => erp_base_currency(),
        'cash' => api_money($forecast['cash']),
        'in' => api_money($forecast['in']['total']),
        'out' => api_money($forecast['out']['total']),
        'net' => api_money($forecast['net']['total']),
        'position' => api_money($forecast['position']['total']),
        'columns' => array_values(array_map(function ($key) use ($forecast) {
            return erp_api_cash_forecast_column_present($key, $forecast);
        }, array_keys($forecast['buckets']))),
        'kinds' => array_values(array_map(function ($kind) use ($forecast) {
            return erp_api_cash_forecast_kind_present($kind, $forecast);
        }, array_keys($forecast['kinds']))),
        'items' => array_values(array_map('erp_api_cash_forecast_item_present', array_slice($forecast['items'], 0, max(0, (int) $limit)))),
        'items_count' => count($forecast['items']),
        'unpriced' => (int) $forecast['unpriced'],
        'foreign_tills' => (int) $forecast['foreign_tills'],
        'cheque_tills' => (int) $forecast['cheque_tills'],
    );
}

// What erp_api_cash_forecast_present() returns, declared for the OpenAPI document.
function erp_api_cash_forecast_schema()
{
    return array(
        'as_of' => 'date',
        'horizon' => 'integer',
        'currency' => 'string',
        'cash' => 'integer',
        'in' => 'integer',
        'out' => 'integer',
        'net' => 'integer',
        'position' => 'integer',
        'columns' => array(array(
            'key' => 'string',
            'start' => 'date?',
            'end' => 'date',
            'in' => 'integer',
            'out' => 'integer',
            'net' => 'integer',
            'position' => 'integer',
        )),
        'kinds' => array(array(
            'kind' => 'string',
            'direction' => 'string',
            'total' => 'integer',
            'amounts' => 'integer[]',
        )),
        'items' => array(array(
            'kind' => 'string',
            'direction' => 'string',
            'date' => 'date',
            'column' => 'string',
            'amount' => 'integer',
            'title' => 'string',
            'party' => 'string',
            'account_id' => 'integer',
            'source' => 'string',
            'source_id' => 'integer',
        )),
        'items_count' => 'integer',
        'unpriced' => 'integer',
        'foreign_tills' => 'integer',
        'cheque_tills' => 'integer',
    );
}

function erp_api_reports_cash_forecast($params)
{
    erp_api_reports_cash_forecast_for((array) (api_current_app()['owner'] ?? array()), $params);
}

/**
 * erp_api_reports_cash_forecast() for one owner: the calling application's, or the person
 * Pinegrap AI reads for, who has no application.
 *
 * @param array $owner api_load_owner()
 * @param array $params
 */
function erp_api_reports_cash_forecast_for($owner, $params)
{
    if (!erp_api_owner_from($owner)['cash']) {
        api_fail(403, 'forbidden', lang('The application owner does not hold the ERP cash right.'));
    }

    $forecast = erp_cash_forecast((int) ($params['horizon'] ?? 90));

    api_ok(erp_api_cash_forecast_present($forecast, (int) ($params['limit'] ?? 100)));
}

/* ---------------------------------------------------------------------------
   Late payment fee
   --------------------------------------------------------------------------- */

function erp_api_late_fee_line_present($line)
{
    return array(
        'invoice_id' => (int) $line['invoice_id'],
        'number' => (string) $line['full_number'],
        'due_date' => (string) $line['due_date'],
        'days' => (int) $line['days'],
        'average' => api_money($line['average']),
        'fee' => api_money($line['fee']),
    );
}

/**
 * @param array $held  currency => minor units, from erp_late_fee_account()
 * @return array  one entry per currency, as they are never added together
 */
function erp_api_late_fee_held_present($held)
{
    $list = array();

    foreach ($held as $code => $amount) {
        $list[] = array('currency' => (string) $code, 'amount' => api_money($amount));
    }

    return $list;
}

/**
 * @param int    $account_id
 * @param array  $fee         erp_late_fee_account()
 * @param string $charged     erp_late_fee_charged_through(), '' for never
 * @param int    $draft_id    erp_late_fee_open_draft(), 0 for none
 * @return array
 */
function erp_api_late_fee_present($account_id, $fee, $charged, $draft_id)
{
    return array(
        'account_id' => (int) $account_id,
        'currency' => erp_base_currency(),
        'rate' => (float) $fee['rate'],
        'tax_rate' => ($fee['tax_rate'] === null) ? null : (float) $fee['tax_rate'],
        'from' => (string) $fee['from'],
        'to' => (string) $fee['to'],
        'charged_through' => erp_api_date($charged),
        'total' => api_money($fee['total']),
        'uncharged_from' => ($fee['left_out'] === null) ? null : (string) $fee['left_out']['from'],
        'uncharged_to' => ($fee['left_out'] === null) ? null : (string) $fee['left_out']['to'],
        'uncharged_total' => api_money(($fee['left_out'] === null) ? 0 : $fee['left_out']['total']),
        'unallocated' => erp_api_late_fee_held_present($fee['held']),
        'unallocated_off' => api_money($fee['held_off']),
        'own_debt' => erp_api_late_fee_held_present($fee['own_debt']),
        'own_debt_off' => api_money($fee['own_debt_off']),
        'held_deposits' => erp_api_late_fee_held_present($fee['deposits']),
        'lines' => array_values(array_map('erp_api_late_fee_line_present', $fee['lines'])),
        'draft_invoice_id' => ((int) $draft_id > 0) ? (int) $draft_id : null,
    );
}

// What erp_api_late_fee_present() returns, declared for the OpenAPI document.
function erp_api_late_fee_schema()
{
    return array(
        'account_id' => 'integer',
        'currency' => 'string',
        'rate' => 'number',
        'tax_rate' => 'number?',
        'from' => 'date',
        'to' => 'date',
        'charged_through' => 'date?',
        'total' => 'integer',
        'uncharged_from' => 'date?',
        'uncharged_to' => 'date?',
        'uncharged_total' => 'integer',
        'unallocated' => array(array(
            'currency' => 'string',
            'amount' => 'integer',
        )),
        'unallocated_off' => 'integer',
        'own_debt' => array(array(
            'currency' => 'string',
            'amount' => 'integer',
        )),
        'own_debt_off' => 'integer',
        'held_deposits' => array(array(
            'currency' => 'string',
            'amount' => 'integer',
        )),
        'lines' => array(array(
            'invoice_id' => 'integer',
            'number' => 'string',
            'due_date' => 'date',
            'days' => 'integer',
            'average' => 'integer',
            'fee' => 'integer',
        )),
        'draft_invoice_id' => 'integer?',
    );
}

/**
 * The account a late fee call is about, or a 404; a 503 while the update
 * that brings late fees has not run.
 *
 * @param array $params
 * @return int  Account id
 */
function erp_api_late_fee_account_id($params)
{
    $account_id = (int) $params['id'];

    if (!is_array(erp_account($account_id))) {
        api_fail_not_found(lang('Account'));
    }

    if (!erp_late_fee_ready()) {
        api_fail(503, 'service_unavailable', lang('Late payment fees come with the software update; run the update to use them.'));
    }

    return $account_id;
}

/**
 * The period a late fee call names. A day after today is refused rather
 * than brought back to today: a fee for days still to come would be charged
 * before they were owed.
 *
 * @param array $params
 * @return array ['from' => Y-m-d, 'as_of' => Y-m-d]
 */
function erp_api_late_fee_period($params)
{
    $today = date('Y-m-d');
    $as_of = isset($params['as_of']) ? erp_api_day($params['as_of']) : $today;
    $from = isset($params['from']) ? erp_api_day($params['from']) : erp_late_fee_default_from($as_of);

    if ($as_of > $today) {
        api_fail_validation(lang('A late payment fee runs up to today at the latest, so as_of cannot be after today.'), 'as_of');
    }

    if ($from > $as_of) {
        api_fail_validation(lang('Choose a start date on or before the end date.'), 'from');
    }

    return array('from' => $from, 'as_of' => $as_of);
}

function erp_api_accounts_late_fee($params)
{
    $account_id = erp_api_late_fee_account_id($params);
    $period = erp_api_late_fee_period($params);

    api_ok(erp_api_late_fee_present(
        $account_id,
        erp_late_fee_account($account_id, $period['from'], $period['as_of']),
        erp_late_fee_charged_through($account_id),
        erp_late_fee_open_draft($account_id)
    ));
}

function erp_api_accounts_late_fee_invoice($params)
{
    $account_id = erp_api_late_fee_account_id($params);
    $period = erp_api_late_fee_period($params);

    // The panel opens the draft already waiting rather than writing a second
    // one. Nothing is written on this path, so a dry run answers the same.
    $waiting = erp_late_fee_open_draft($account_id);

    if ($waiting > 0) {
        erp_api_invoice_answer($waiting, 200);
    }

    if (erp_late_fee_settings()['rate'] <= 0) {
        api_fail_validation(lang('Late payment fees are switched off: set a monthly rate in Site Settings › Accounting › Late payment fee first.'));
    }

    $fee = erp_late_fee_account($account_id, $period['from'], $period['as_of']);

    if ($fee['total'] <= 0) {
        api_fail_validation(lang('There is no late payment fee to charge for this period.'));
    }

    api_dry_run_stop('created', 'erp_invoice', array(
        'status' => 'draft',
        'account_id' => $account_id,
        'issue_date' => date('Y-m-d'),
        'from' => (string) $fee['from'],
        'to' => (string) $fee['to'],
        'total' => api_money($fee['total']),
        'uncharged_from' => ($fee['left_out'] === null) ? null : (string) $fee['left_out']['from'],
        'uncharged_to' => ($fee['left_out'] === null) ? null : (string) $fee['left_out']['to'],
        'uncharged_total' => api_money(($fee['left_out'] === null) ? 0 : $fee['left_out']['total']),
        'unallocated' => erp_api_late_fee_held_present($fee['held']),
        'unallocated_off' => api_money($fee['held_off']),
        'own_debt' => erp_api_late_fee_held_present($fee['own_debt']),
        'own_debt_off' => api_money($fee['own_debt_off']),
        'invoice_count' => count($fee['lines']),
    ));

    $made = erp_late_fee_draft($account_id, $period['from'], $period['as_of'], erp_api_owner()['id']);

    if (empty($made['success'])) {
        api_fail_validation((string) $made['error']);
    }

    // A second call sent at once passes the look above before the first has
    // written, then finds its draft under the account's lock: answered like
    // any waiting draft, with nothing logged.
    if (empty($made['created'])) {
        erp_api_invoice_answer((int) $made['invoice_id'], 200);
    }

    erp_api_log(lang(array(
        'string' => 'erp late payment fee draft (#{var:1}) was written for account #{var:2}',
        'vars' => array((int) $made['invoice_id'], $account_id),
    )));

    erp_api_invoice_answer((int) $made['invoice_id'], 201);
}

/* ---------------------------------------------------------------------------
   Dashboard
   --------------------------------------------------------------------------- */

/**
 * The receivables or payables card: what is open, what of it is late, what
 * falls due within the week, by age, and the accounts owing the oldest money.
 *
 * @param array $summary  erp_aging_summary()
 * @param array $openings erp_openings_left() of the same side and day
 * @return array
 */
function erp_api_dashboard_side_present($summary, $openings)
{
    return array(
        'total' => api_money($summary['total_base']),
        'count' => (int) $summary['count'],
        'overdue' => api_money($summary['overdue_base']),
        'overdue_count' => (int) $summary['overdue_count'],
        'due_soon' => api_money($summary['due_soon_base']),
        'due_soon_count' => (int) $summary['due_soon_count'],
        'openings' => api_money($openings['amount']),
        'openings_count' => count($openings['accounts']),
        'buckets' => erp_api_aging_buckets_present($summary['buckets']),
        'top_overdue' => array_values(array_map('erp_api_aging_account_present', $summary['top'])),
    );
}

// What erp_api_dashboard_side_present() returns.
function erp_api_dashboard_side_schema()
{
    return array(
        'total' => 'integer',
        'count' => 'integer',
        'overdue' => 'integer',
        'overdue_count' => 'integer',
        'due_soon' => 'integer',
        'due_soon_count' => 'integer',
        'openings' => 'integer',
        'openings_count' => 'integer',
        'buckets' => erp_api_aging_buckets_schema(),
        'top_overdue' => array(array(
            'account_id' => 'integer',
            'title' => 'string',
            'count' => 'integer',
            'oldest_days' => 'integer',
            'total' => 'integer',
            'unallocated' => 'integer',
            'held_deposit' => 'integer',
            'own_debt' => 'integer',
            'buckets' => erp_api_aging_buckets_schema(),
        )),
    );
}

/**
 * One till on the dashboard.
 *
 * @param array $till      erp_aging_cash_total() row
 * @param bool  $added_in  Whether its balance is in the total
 * @return array
 */
function erp_api_dashboard_till_present($till, $added_in)
{
    return array(
        'cash_account_id' => (int) $till['id'],
        'name' => (string) $till['name'],
        'kind' => (string) $till['kind'],
        'currency' => strtoupper(trim((string) $till['currency'])),
        'balance' => api_money($till['balance']),
        'added_in' => (bool) $added_in,
    );
}

/**
 * What the tills hold and what moved through them today. A till kept in
 * another currency is listed with added_in false and is not in the total.
 *
 * @param array $cash   erp_aging_cash_total()
 * @param array $today  erp_cashflow_report() for today
 * @return array
 */
function erp_api_dashboard_cash_present($cash, $today)
{
    return array(
        'total' => api_money($cash['total']),
        'tills' => array_merge(
            array_map('erp_api_dashboard_till_present', $cash['tills'], array_fill(0, count($cash['tills']), true)),
            array_map('erp_api_dashboard_till_present', $cash['foreign'], array_fill(0, count($cash['foreign']), false))
        ),
        'today_in' => api_money($today['in']),
        'today_out' => api_money($today['out']),
        'today_net' => api_money($today['net']),
    );
}

// What erp_api_dashboard_cash_present() returns, declared for the OpenAPI document.
function erp_api_dashboard_cash_schema()
{
    return array(
        'total' => 'integer',
        'tills' => array(array(
            'cash_account_id' => 'integer',
            'name' => 'string',
            'kind' => 'string',
            'currency' => 'string',
            'balance' => 'integer',
            'added_in' => 'boolean',
        )),
        'today_in' => 'integer',
        'today_out' => 'integer',
        'today_net' => 'integer',
    );
}

/**
 * @param array $data  The figures erp_api_dashboard() gathered
 * @return array
 */
function erp_api_dashboard_present($data)
{
    $month = $data['month'];

    return array(
        'as_of' => (string) $data['as_of'],
        'currency' => erp_base_currency(),
        'receivables' => erp_api_dashboard_side_present($data['receivables'], $data['receivables_openings']),
        'payables' => erp_api_dashboard_side_present($data['payables'], $data['payables_openings']),
        'month' => array(
            'from' => (string) $month['from'],
            'to' => (string) $month['to'],
            'revenue' => api_money($month['totals']['revenue']),
            'goods_lost' => api_money($month['totals']['goods_lost']),
            'goods_sent_again' => api_money($month['totals']['goods_sent_again']),
            'gross' => api_money($month['totals']['gross']),
            'net' => api_money($month['totals']['net']),
            'net_margin' => erp_profit_margin($month['totals']['net'], $month['totals']['revenue']),
            'expenses' => api_money($month['expenses']['total']['total'] ?? 0),
            'expense_count' => (int) ($month['expenses']['total']['count'] ?? 0),
            'supplier_cost_lines' => (int) $month['supplier_cost_lines'],
            'uncosted_lines' => (int) $month['uncosted_lines'],
            'uninvoiced_orders_included' => !empty($month['orders']['included']),
        ),
        'expenses_to_pay' => array(
            'total' => api_money($data['unpaid']['total']),
            'count' => (int) $data['unpaid']['count'],
            'overdue_count' => (int) $data['unpaid']['overdue'],
        ),
        'low_stock_count' => (int) $data['low_stock'],
        'over_credit_limit' => array(
            'count' => (int) $data['over_limit']['count'],
            'total' => api_money($data['over_limit']['total']),
        ),
        'quotes' => array(
            'open' => (int) $data['quotes_open'],
            'expiring_7_days' => (int) $data['quotes_expiring'],
        ),
        'purchase_orders' => array(
            'waiting' => (int) $data['orders_waiting'],
            'late' => (int) $data['orders_late'],
        ),
        'cash' => ($data['cash'] !== null) ? erp_api_dashboard_cash_present($data['cash'], $data['cash_today']) : null,
    );
}

// What erp_api_dashboard_present() returns, declared for the OpenAPI document.
function erp_api_dashboard_schema()
{
    return array(
        'as_of' => 'date',
        'currency' => 'string',
        'receivables' => erp_api_dashboard_side_schema(),
        'payables' => erp_api_dashboard_side_schema(),
        'month' => array(
            'from' => 'date',
            'to' => 'date',
            'revenue' => 'integer',
            'goods_lost' => 'integer',
            'goods_sent_again' => 'integer',
            'gross' => 'integer',
            'net' => 'integer',
            'net_margin' => 'number?',
            'expenses' => 'integer',
            'expense_count' => 'integer',
            'supplier_cost_lines' => 'integer',
            'uncosted_lines' => 'integer',
            'uninvoiced_orders_included' => 'boolean',
        ),
        'expenses_to_pay' => array(
            'total' => 'integer',
            'count' => 'integer',
            'overdue_count' => 'integer',
        ),
        'low_stock_count' => 'integer',
        'over_credit_limit' => array(
            'count' => 'integer',
            'total' => 'integer',
        ),
        'quotes' => array(
            'open' => 'integer',
            'expiring_7_days' => 'integer',
        ),
        'purchase_orders' => array(
            'waiting' => 'integer',
            'late' => 'integer',
        ),
        'cash' => 'ErpDashboardCash?',
    );
}

function erp_api_dashboard($params)
{
    erp_api_dashboard_for((array) (api_current_app()['owner'] ?? array()), $params);
}

/**
 * erp_api_dashboard() for one owner: the calling application's, or the person
 * Pinegrap AI reads for, who has no application.
 *
 * @param array $owner api_load_owner()
 * @param array $params
 */
function erp_api_dashboard_for($owner, $params)
{
    $today = date('Y-m-d');
    $top = (int) ($params['top'] ?? 5);

    // The till card is shown to someone who may read the tills; for anyone
    // else it is left out, not shown as zero.
    $cash_visible = api_has_scope(api_current_scopes(), 'erp_cash:read') && erp_api_owner_from($owner)['cash'];

    $open_documents = erp_aging_invoices('', $today);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
    // The open lines of the opening balances are read once for both directions.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
    $open_rows = erp_opening_lines_joined($open_documents, $today);

    $data = array(
        'as_of' => $today,
        'receivables' => erp_aging_summary('sales', $today, $top, $open_rows),
        'payables' => erp_aging_summary('purchase', $today, $top, $open_rows),
        'receivables_openings' => erp_openings_left('sales', $today, 0, $open_documents),
        'payables_openings' => erp_openings_left('purchase', $today, 0, $open_documents),
        'month' => erp_profit_report(date('Y-m-01'), date('Y-m-t'), array('orders' => !empty($params['orders']))),
        'unpaid' => function_exists('erp_expense_unpaid_summary') ? erp_expense_unpaid_summary() : array('count' => 0, 'total' => 0, 'overdue' => 0),
        'low_stock' => function_exists('erp_stock_low_count') ? erp_stock_low_count() : 0,
        'over_limit' => function_exists('erp_credit_over_summary') ? erp_credit_over_summary() : array('count' => 0, 'total' => 0),
        'quotes_open' => (function_exists('erp_quotes_ready') && erp_quotes_ready()) ? erp_quote_open_count() : 0,
        'quotes_expiring' => (function_exists('erp_quotes_ready') && erp_quotes_ready()) ? erp_quote_expiring_count(7) : 0,
        'orders_waiting' => (function_exists('erp_purchase_orders_ready') && erp_purchase_orders_ready()) ? erp_purchase_order_waiting_count() : 0,
        'orders_late' => (function_exists('erp_purchase_orders_ready') && erp_purchase_orders_ready()) ? erp_purchase_order_late_count() : 0,
        'cash' => $cash_visible ? erp_aging_cash_total() : null,
        'cash_today' => $cash_visible ? erp_cashflow_report(erp_cashflow_options(array('from' => $today, 'to' => $today, 'group' => 'day'))) : null,
    );

    api_ok(erp_api_dashboard_present($data));
}
