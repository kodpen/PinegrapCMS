<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the report figures Pinegrap AI and the model assistants read,
 * as the tool read_report of ws_ai_step() (ai.php): one of the external
 * API's report routes (/reports/*, /seo/issues, /seo/not-found and the ERP
 * reports), run in this request through its own handler.
 *
 * The person who asked is the caller: the route runs with the scopes of
 * Pinegrap AI's key narrowed to what that person may delegate
 * (api_effective_scopes(), api_owner_scopes()), the panel rights the
 * report's screen opens to. A report out of their reach is refused in
 * words. A request asked where whoever answers may not be asked reads none.
 *
 * Figures only: the rows that name a customer, an account or a visitor's
 * referring address are taken out of the answer (ws_report_ai_figures()).
 * Nothing is written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The reports read_report reads: key => the API route's id, the scope that
 * route declares and what it is about (for the model). Pure.
 *
 * @return array[]
 */
function ws_report_ai_catalogue()
{
    return array(
        'sales'          => array('route' => 'reports.sales', 'scope' => 'orders:read', 'about' => 'orders and sales totals (turnover, not profit) by day or month, or by offer, country or source (by), as charged: refunds not taken off'),
        'products_sold'  => array('route' => 'reports.sales', 'scope' => 'orders:read', 'about' => 'best sellers: units and revenue of each product sold, invoiced or not'),
        'visitors'       => array('route' => 'reports.visitors', 'scope' => 'visitors:read', 'about' => 'visits split by one dimension (by)'),
        'traffic'        => array('route' => 'reports.traffic', 'scope' => 'visitors:read', 'about' => 'visits and page views by day'),
        'search'         => array('route' => 'reports.search', 'scope' => 'visitors:read', 'about' => 'search engine clicks, impressions, queries and pages'),
        'top_content'    => array('route' => 'reports.top_content', 'scope' => 'visitors:read', 'about' => 'the most viewed pages and items'),
        'page_clicks'    => array('route' => 'reports.page_clicks', 'scope' => 'visitors:read', 'about' => 'clicks, scroll depth and where visitors get stuck, per page'),
        'page'           => array('route' => 'reports.pages', 'scope' => 'visitors:read', 'about' => 'one page (page_id): the visits that began on it, its page views by day and busiest day, Google Search clicks'),
        'lead_sources'   => array('route' => 'reports.lead_sources', 'scope' => 'visitors:read', 'about' => 'where leads and customers came from (by)'),
        'cart_recovery'  => array('route' => 'reports.cart_recovery', 'scope' => 'orders:read', 'about' => 'carts left, reached, returned and recovered'),
        'customer_value' => array('route' => 'reports.customer_value', 'scope' => 'orders:read', 'about' => 'repeat purchase, value per customer, cohorts and groups (its own periods)'),
        'delivery'       => array('route' => 'reports.delivery', 'scope' => 'orders:read', 'about' => 'parcels, on-time share and problems per carrier'),
        'vitals'         => array('route' => 'reports.vitals', 'scope' => 'visitors:read', 'about' => 'page speed measured in visitors\' browsers'),
        'seo_issues'     => array('route' => 'seo.issues', 'scope' => 'seo:read', 'about' => 'SEO findings on pages and products (no period)'),
        'not_found'      => array('route' => 'seo.not_found', 'scope' => 'seo:read', 'about' => 'addresses that answered "not found" (404), most requested first; their ids are those of the change kind redirect (search)'),
        'aging'          => array('route' => 'erp.reports.aging', 'scope' => 'erp:read', 'about' => 'open invoices by age at the period\'s end (by: sales or purchase); openings is what is still owed of opening balances, on top of total'),
        'vat'            => array('route' => 'erp.reports.vat', 'scope' => 'erp:read', 'about' => 'VAT calculated and deductible'),
        'profit'         => array('route' => 'erp.reports.profit', 'scope' => 'erp:read', 'about' => 'profit and loss: net sales, costs, expenses and net profit by month and product, from the invoices issued; the one for what the business earned or lost in a period'),
        'cash_flow'      => array('route' => 'erp.reports.cashflow', 'scope' => 'erp_cash:read', 'about' => 'money in and out of the tills and bank accounts'),
        'erp_dashboard'  => array('route' => 'erp.dashboard', 'scope' => 'erp:read', 'about' => 'the accounting\'s first screen: what customers owe and the store owes (total: open invoices; openings: opening balances still owed, on top of it), this month\'s profit, expenses to pay, low stock, open quotes (no period)'),
        'cash_forecast'  => array('route' => 'erp.reports.cash_forecast', 'scope' => 'erp_cash:read', 'about' => 'money expected in and out of the tills over the next 90 days (no period)'),
    );
}

/**
 * The reports an application's scopes reach, in catalogue order. Pure.
 *
 * @param string[] $scopes
 * @param bool     $erp    the ERP module is running
 * @return string[] keys of ws_report_ai_catalogue()
 */
function ws_report_ai_keys_for($scopes, $erp)
{
    $out = array();

    foreach (ws_report_ai_catalogue() as $key => $report) {
        if (!$erp && (strpos($report['route'], 'erp.') === 0)) {
            continue;
        }

        if (in_array($report['scope'], (array) $scopes, true)) {
            $out[] = $key;
        }
    }

    return $out;
}

/**
 * Whether the ERP module runs at this site.
 *
 * @return bool
 */
function ws_report_ai_erp_on()
{
    return defined('ERP_ENABLED') && (ERP_ENABLED == true);
}

/**
 * The reports offered to this request: none to an MCP server's alias or a
 * flow's "Complete with an assistant" job (their own tools), the page
 * report alone to a Studio request, else the ones Pinegrap AI's key reads.
 *
 * @param array      $row   ws_ai_requests row
 * @param array|null $asker
 * @return string[]
 */
function ws_report_ai_offered($row, $asker)
{
    if (!$asker || ((int) ($row['mcp_server_id'] ?? 0) > 0) || ((int) ($row['assist_job_id'] ?? 0) > 0)) {
        return array();
    }

    $app = ws_ai_app();
    $keys = $app ? ws_report_ai_keys_for((array) ($app['scopes'] ?? array()), ws_report_ai_erp_on()) : array();

    // A request of the Studio reads its page's figures alone.
    if (((int) ($row['page_id'] ?? 0) > 0) && ws_design_ai() && pg_design_ai_is_design_request($row)) {
        $keys = array_values(array_intersect($keys, array('page')));
    }

    return $keys;
}

/**
 * The tool, in the chat API's function format.
 *
 * @param callable $tool ws_ai_tools()'s maker
 * @param string[] $keys the reports offered
 * @return array[]
 */
function ws_report_ai_tools($tool, $keys)
{
    if (empty($keys)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai_lists.php');

    $catalogue = ws_report_ai_catalogue();
    $about = array();

    foreach ($keys as $key) {
        $about[] = $key . ' (' . $catalogue[$key]['about'] . ')';
    }

    return array(
        $tool('read_report', 'Read the figures of one of the site\'s reports, as the person who asked may open it in the panel: ' . implode('; ', $about) . '. Figures only, no customer or visitor rows. Nothing is changed.', array(
            'report' => array('type' => 'string', 'enum' => array_values($keys)),
            'period' => array('type' => 'string', 'description' => 'last_7_days, last_30_days, this_month, last_month, this_year, last_year, or a month as YYYY-MM. last_30_days when left out. The two years are the firm\'s fiscal years in profit, cash_flow and aging, calendar years elsewhere.'),
            'by'     => array('type' => 'string', 'description' => 'Optional. sales: offer, offer_code, referral_source, payment_method, country, region, currency, status, utm_source, utm_medium, utm_campaign, utm_term or utm_content (by day or month when left out; one row a currency, never add two). visitors: referrer_host, search_engine, search_terms, channel (when left out), landing_page, utm_source, utm_campaign, country, city, device or another of the report\'s splits. lead_sources: channel, campaign or landing_page. aging: sales (what customers owe, when left out) or purchase.'),
            'order'  => array('type' => 'string', 'description' => 'Optional: the figure a list is ranked by. ' . ws_report_ai_orders_told($keys) . '. The first is used when left out.'),
            'page_id' => array('type' => 'integer', 'description' => 'The page\'s id, for the page report only.'),
        ) + (in_array('not_found', $keys, true) ? array(
            'search' => array('type' => 'string', 'description' => 'Optional, not_found only: a part of the address.'),
        ) : array()), array('report')),
    );
}

/**
 * The fiscal years of the ERP, for the year words of its reports.
 */
function ws_report_ai_fiscal_year_load()
{
    if (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/fiscal_year.php');
}

/**
 * The day the year of a report starts on: the firm's fiscal year for the
 * reports of its books, 1 January for the site's own and for VAT, a tax
 * period.
 *
 * @param string $key a key of ws_report_ai_catalogue()
 * @return int month times 100 plus day
 */
function ws_report_ai_year_start($key)
{
    ws_report_ai_fiscal_year_load();

    return in_array($key, array('profit', 'cash_flow', 'aging'), true) ? erp_fiscal_year_start() : ERP_FISCAL_YEAR_DEFAULT;
}

/**
 * The days a period covers, the last one never after today. Pure.
 *
 * @param mixed  $period as the model wrote it
 * @param string $today  Y-m-d in the site's time zone
 * @param int    $start  ws_report_ai_year_start(), 1 January when left out
 * @return array from, to (Y-m-d), name; error when the period is not one
 */
function ws_report_ai_period($period, $today, $start = 101)
{
    ws_report_ai_fiscal_year_load();

    $name = is_scalar($period) ? strtolower(trim((string) $period)) : '';
    $name = ($name === '') ? 'last_30_days' : $name;
    $day = strtotime($today . ' 12:00:00');
    $year = erp_fiscal_year_of($today, $start);
    $month_start = date('Y-m-01', $day);

    switch ($name) {
        case 'last_7_days':
            $from = date('Y-m-d', strtotime('-6 days', $day));
            $to = $today;
            break;

        case 'last_30_days':
            $from = date('Y-m-d', strtotime('-29 days', $day));
            $to = $today;
            break;

        case 'this_month':
            $from = $month_start;
            $to = $today;
            break;

        case 'last_month':
            $first = strtotime('-1 month', strtotime($month_start . ' 12:00:00'));
            $from = date('Y-m-01', $first);
            $to = date('Y-m-t', $first);
            break;

        case 'this_year':
            $from = $year['first'];
            $to = $today;
            break;

        case 'last_year':
            $year = erp_fiscal_year($year['year'] - 1, $start);
            $from = $year['first'];
            $to = $year['last'];
            break;

        default:
            if (!preg_match('/^([0-9]{4})-(0[1-9]|1[0-2])$/', $name, $match) || ($name . '-01' > $today)) {
                return array('error' => 'The period is not one of last_7_days, last_30_days, this_month, last_month, this_year, last_year or a month up to this one as YYYY-MM.');
            }

            $from = $name . '-01';
            $to = date('Y-m-t', strtotime($from . ' 12:00:00'));
    }

    return array('from' => $from, 'to' => min($to, $today), 'name' => $name);
}

/**
 * The route's query for a report and period, as a client would send it.
 * Pure.
 *
 * @param string $key     a key of ws_report_ai_catalogue()
 * @param array  $period  ws_report_ai_period()
 * @param string $by      the tool's by, '' for the report's own default
 * @param int    $page_id the page report's page
 * @return array
 */
function ws_report_ai_query($key, $period, $by, $page_id = 0)
{
    $from = (string) $period['from'];
    $to = (string) $period['to'];
    $days = (int) round((strtotime($to . ' 12:00:00') - strtotime($from . ' 12:00:00')) / 86400) + 1;
    $window = array('from' => $from, 'to' => $to);

    switch ($key) {
        case 'sales':
            // Twelve groups in three currencies stay under the tool answer's
            // 12,000 characters.
            if ($by !== '') {
                return $window + array('group_by' => $by, 'limit' => '12');
            }

            return $window + array('interval' => ($days > 62) ? 'month' : 'day');

        case 'visitors':
            return $window + array('by' => ($by !== '') ? $by : 'channel', 'limit' => '21');

        case 'lead_sources':
            return $window + (($by !== '') ? array('by' => $by) : array());

        case 'search':
            return $window + array('limit' => '16');

        case 'page_clicks':
            return $window + array('limit' => '21');

        case 'page':
            return $window + array('page_id' => (string) (int) $page_id, 'limit' => '1');

        case 'top_content':
        case 'vitals':
            return $window + array('limit' => '11');

        case 'traffic':
        case 'cart_recovery':
        case 'vat':
            return $window;

        case 'products_sold':
        case 'profit':
            return $window + array('limit' => '20');

        case 'delivery':
            return array('month' => substr($to, 0, 7), 'period' => ($days > 62) ? 'year' : 'month');

        case 'not_found':
            return array('since' => $from, 'sort' => 'hits', 'limit' => '30');

        case 'aging':
            return array('direction' => ($by !== '') ? $by : 'sales', 'as_of' => $to);

        case 'cash_flow':
            return $window;

        case 'erp_dashboard':
            return array('top' => '1');

        case 'cash_forecast':
            return array('horizon' => '90', 'limit' => '1');

        case 'seo_issues':
            // No period. The route's 50 findings, with their pages' names,
            // addresses and details, pass the tool answer's 12,000
            // characters and would be cut mid-row with has_more lost.
            return array('limit' => '20');
    }

    // customer_value has its own periods.
    return array();
}

/**
 * The days a report's answer covers, in words for the model: what the
 * route read with ws_report_ai_query(), which is not always the period
 * asked (the carrier scorecard reads whole months, the 404 log has no last
 * day, aging is one day's position). Pure.
 *
 * @param string $key    a key of ws_report_ai_catalogue()
 * @param array  $period ws_report_ai_period()
 * @param array  $query  ws_report_ai_query() of it
 * @return string
 */
function ws_report_ai_period_read($key, $period, $query)
{
    switch ($key) {
        case 'customer_value':
        case 'seo_issues':
        case 'erp_dashboard':
            return 'as it is now';

        case 'cash_forecast':
            return 'the next ' . $query['horizon'] . ' days from today';

        case 'delivery':
            if (($query['period'] ?? '') !== 'year') {
                return 'the month ' . $query['month'];
            }

            return 'the twelve months ' . date('Y-m', strtotime('-11 months', strtotime($query['month'] . '-01 12:00:00'))) . ' to ' . $query['month'];

        case 'not_found':
            return $query['since'] . ' up to now (the log keeps 90 days)';

        case 'aging':
            return 'open on ' . $query['as_of'];
    }

    return $period['from'] . ' to ' . $period['to'];
}

/**
 * A report's answer with the rows that name a person taken out: the top
 * customers of customer value, the accounts of aging and profit, the
 * accounts owing the oldest money on the accounting's first screen, the
 * cash forecast's items, the referring address of each not-found row; a
 * list's cursor left out. Pure.
 *
 * @param string $key
 * @param array  $body the route's answer
 * @return array
 */
function ws_report_ai_figures($key, $body)
{
    $body = (array) $body;

    switch ($key) {
        case 'sales':
            // A group's main figures; the parts of its total are the panel's.
            foreach ((array) ($body['groups'] ?? array()) as $index => $row) {
                $body['groups'][$index] = array_intersect_key($row, array_flip(array('name', 'country', 'currency', 'rest', 'orders', 'subtotal', 'discount', 'tax', 'net_sales', 'total', 'base_total')));
            }
            break;

        case 'customer_value':
            unset($body['top'], $body['names_shown']);
            break;

        case 'aging':
        case 'profit':
            unset($body['accounts'], $body['openings_by_account']);
            break;

        case 'erp_dashboard':
            unset($body['receivables']['top_overdue'], $body['payables']['top_overdue']);
            break;

        case 'cash_forecast':
            unset($body['items']);
            break;

        case 'not_found':
            foreach ((array) ($body['data'] ?? array()) as $index => $row) {
                unset($body['data'][$index]['referrer']);
            }
            break;
    }

    if (isset($body['page']) && is_array($body['page'])) {
        $body['has_more'] = !empty($body['page']['has_more']);
        unset($body['page']);
    }

    return $body;
}

/**
 * The tags of the records an SEO finding is about, so a change may be
 * proposed for them. Pure.
 *
 * @param array $body ws_report_ai_figures() of seo_issues
 * @return string
 */
function ws_report_ai_seen_tags($body)
{
    $tags = array();

    foreach ((array) ($body['data'] ?? array()) as $row) {
        $type = (string) ($row['entity_type'] ?? '');

        if (in_array($type, array('page', 'product', 'product_group'), true) && ((int) ($row['entity_id'] ?? 0) > 0)) {
            $tags[] = '<#' . $type . ':' . (int) $row['entity_id'] . '>';
        }
    }

    return implode(' ', array_unique($tags));
}

/**
 * Notes the addresses of the 404 log an answer lists as read, so a redirect
 * of one may be proposed by its id.
 *
 * @param array $state the conversation, by reference
 * @param array $body  ws_report_ai_figures() of not_found
 */
function ws_report_ai_seen_addresses(&$state, $body)
{
    foreach ((array) ($body['data'] ?? array()) as $row) {
        ws_ai_seen_record($state, 'redirect', is_array($row) ? (int) ($row['id'] ?? 0) : 0);
    }
}

/**
 * The first day the 404 log still holds.
 *
 * @return string
 */
function ws_report_ai_log_start()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/not_found_log.php');

    return date('Y-m-d', pg_not_found_log_since());
}

/**
 * What the route is asked for the tool's search: a part of an address of the
 * 404 log, looked for in the whole log unless a period is asked for.
 *
 * @param string $key    a key of ws_report_ai_catalogue()
 * @param mixed  $search as the model wrote it
 * @param mixed  $period as the model wrote it
 * @return array query (besides ws_report_ai_query()); or error
 */
function ws_report_ai_search($key, $search, $period)
{
    $search = is_scalar($search) ? mb_substr(trim((string) $search), 0, 2048) : '';

    if ($search === '') {
        return array('query' => array());
    }

    if ($key !== 'not_found') {
        return array('error' => 'Only the not_found report is searched: leave search out.');
    }

    $whole = !is_scalar($period) || (trim((string) $period) === '');

    return array('query' => array('q' => $search) + ($whole ? array('since' => ws_report_ai_log_start()) : array()));
}

/**
 * The channel a request was asked in, as stored, whether or not it is open
 * to Pinegrap AI: a task's channel for a request on a task, none for a
 * note or a task kept in no channel.
 *
 * @param array $row
 * @return array|null
 */
function ws_report_ai_request_channel($row)
{
    if ((int) ($row['note_id'] ?? 0) > 0) {
        return null;
    }

    if ((int) ($row['task_id'] ?? 0) > 0) {
        $task = ws_task((int) $row['task_id']);

        return ($task && ((int) $task['channel_id'] > 0)) ? ws_channel((int) $task['channel_id']) : null;
    }

    return ((int) ($row['channel_id'] ?? 0) > 0) ? ws_channel((int) $row['channel_id']) : null;
}

/**
 * Whether a request's channel lets the site be read: none (a note), or one
 * whoever answers may be asked in (ws_ai_loop_channel_allowed()). A model
 * assistant's own talk and a private channel its people added it to are
 * closed to Pinegrap AI but not to it; a channel closed on purpose is
 * closed to both (ws_model_channel_verdict()).
 *
 * @param array|null $channel
 * @return bool
 */
function ws_report_ai_channel_passes($channel)
{
    if (!is_array($channel) || !$channel) {
        return true;
    }

    return ws_ai_loop_channel_allowed($channel);
}

/**
 * The scopes the report runs with: Pinegrap AI's key narrowed to what the
 * person who asked may delegate, as the API narrows a key to its owner.
 *
 * @param array $owner api_load_owner() of the asker
 * @return string[]
 */
function ws_report_ai_scopes($owner)
{
    $app = ws_ai_tool_app();

    return api_effective_scopes((array) ($app['scopes'] ?? array()), $owner);
}

/**
 * Loads the external API's routes and handlers into this request. The
 * API's core files open only behind the entry gate, so it is defined here,
 * as the PDF writers define it for the vendored library they load.
 */
function ws_report_ai_api_load()
{
    if (!defined('PG_API_ENTRY')) {
        define('PG_API_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/bootstrap.php');
}

/**
 * One API route by its id.
 *
 * @param string $id
 * @return array|null
 */
function ws_report_ai_route($id)
{
    foreach (api_schema() as $route) {
        if (($route['id'] ?? '') === $id) {
            return $route;
        }
    }

    return null;
}

/**
 * The function a route is read with for the person who asked: its
 * handler's row function (the handler's name with _for), which takes the
 * owner the handler reads from the calling application, where it has one;
 * else the handler, which reads no application. Pure but for the lookup.
 *
 * @param string $handler the route's handler
 * @return string
 */
function ws_report_ai_runner($handler)
{
    return function_exists($handler . '_for') ? $handler . '_for' : $handler;
}

/**
 * Does a row function take the Workspace viewer rather than the owner? A
 * Workspace route reads its caller as ws_api_viewer(), so its row function
 * takes ws_viewer() of the owner. Pure.
 *
 * @param string $runner ws_report_ai_runner()
 * @return bool
 */
function ws_report_ai_runner_takes_viewer($runner)
{
    return strpos((string) $runner, 'ws_api_') === 0;
}

/**
 * The routes read_site, read_module and read_report run with their handler as
 * it is: it reads no calling application, so there is nobody to give it. Any
 * other route is run with its handler's row function or refused
 * (ws_report_ai_route_for()). A new report or record kind whose handler has
 * no row function is added here. Pure.
 *
 * @return string[] route ids
 */
function ws_report_ai_plain_routes()
{
    return array(
        'erp.accounts.transactions',
        'erp.invoices.list',
        'erp.invoices.get',
        'erp.invoice_recurrences.list',
        'erp.waybills.list',
        'erp.waybills.get',
        'erp.quotes.list',
        'erp.quotes.get',
        'erp.purchase_orders.list',
        'erp.purchase_orders.get',
        'erp.expenses.list',
        'erp.expenses.get',
        'erp.expense_categories.list',
        'erp.stock.levels',
        'erp.stock.moves',
        'erp.stock_plan.list',
        'erp.makes.list',
        'erp.makes.get',
        'erp.stock_counts.list',
        'erp.stock_counts.get',
        'erp.orders.profit',
        'erp.profitability',
        'erp.receipts.list',
        'erp.receipts.get',
        'erp.cash_accounts.list',
        'erp.cheques.list',
        'erp.cheques.get',
        'translations.languages.list',
        'translations.pages.get',
        'translations.strings.list',
        'translations.glossary.list',
        'translations.updates.list',
        'translations.updates.get',
        'reports.sales',
        'reports.visitors',
        'reports.traffic',
        'reports.search',
        'reports.top_content',
        'reports.page_clicks',
        'reports.pages',
        'reports.lead_sources',
        'reports.cart_recovery',
        'reports.customer_value',
        'reports.delivery',
        'reports.vitals',
        'seo.issues',
        'seo.not_found',
        'erp.reports.aging',
        'erp.reports.vat',
        'erp.reports.profit',
        'products.list',
        'products.get',
        'product_groups.list',
        'product_groups.get',
        'product_attributes.list',
        'product_attributes.get',
        'inventory.list',
        'inventory.moves',
        'inventory.locations',
        'supplier_feeds.list',
        'orders.list',
        'returns.list',
        'returns.get',
        'withdrawals.list',
        'withdrawals.get',
        'orders.proofs.waiting',
        'pick_waves.list',
        'pick_waves.get',
        'shipments.problems',
        'cart_quotes.list',
        'cart_quotes.get',
        'commissions.list',
        'commissions.get',
        'commissions.recurring_profiles.list',
        'commissions.recurring_profiles.get',
        'offers.list',
        'offers.get',
        'gift_cards.list',
        'gift_cards.get',
        'store.shipping_methods',
        'store.shipping_method_get',
        'store.zones',
        'store.zones.get',
        'store.tax_zones',
        'store.tax_zones.get',
        'store.countries',
        'store.countries.get',
        'store.currencies',
        'store.currencies.get',
        'store.markets',
        'store.arrival_dates.list',
        'store.arrival_dates.get',
        'store.ship_date_adjustments.list',
        'store.ship_date_adjustments.get',
        'store.referral_sources.list',
        'store.referral_sources.get',
        'store.verified_addresses.list',
        'store.verified_addresses.get',
        'pages.list',
        'pages.get',
        'pages.content',
        'menus.list',
        'menus.get',
        'short_links.list',
        'short_links.get',
        'comments.list',
        'comments.get',
        'files.list',
        'files.get'
    );
}

/**
 * A route whose handler is run with the person who asked as its owner
 * (ws_report_ai_runner()): a request of the panel has no application, and
 * none is made up for it. A Workspace row function is given the asker's
 * viewer, refused as the route refuses one who is no member, and the
 * assistant's channel gate (ws_ai_loop_channel_told()) where it reads
 * lines of several channels. A handler with no row function runs as it is
 * only when the route is one of ws_report_ai_plain_routes(), else it is
 * refused, as every route is for an asker who is not known.
 *
 * @param array $route
 * @param array $owner api_load_owner() of the asker
 * @param array $asker ws_ai_asker(): where the answer is written
 * @return array
 */
function ws_report_ai_route_for($route, $owner, $asker)
{
    api_route_load($route);

    $runner = ws_report_ai_runner((string) $route['handler']);

    $known = api_owner_known($owner);

    if (!$known || ($runner === $route['handler'])) {
        if (!$known || !in_array((string) ($route['id'] ?? ''), ws_report_ai_plain_routes(), true)) {
            $route['handler'] = function () {
                api_fail(403, 'forbidden', 'This cannot be read for the person who asked.');
            };
        }

        return $route;
    }

    if (ws_report_ai_runner_takes_viewer($runner)) {
        $route['handler'] = function ($params) use ($runner, $owner, $asker) {
            $viewer = array_intersect_key($asker, array('answers_in' => 1)) + ws_viewer((array) $owner);

            if (empty($viewer['member'])) {
                api_fail(403, 'forbidden', 'The person who asked is not a member of the workspace.');
            }

            call_user_func($runner, $viewer, $params, function ($channel) use ($viewer) {
                return ws_ai_loop_channel_told($channel, $viewer);
            });
        };

        return $route;
    }

    // With the place the answer is read in, for a row function that asks it.
    $owner = array_intersect_key((array) $asker, array('answers_in' => 1, 'both' => 1)) + $owner;

    $route['handler'] = function ($params) use ($runner, $owner) {
        call_user_func($runner, $owner, $params);
    };

    return $route;
}

/**
 * Runs a GET route's handler in this request under the given scopes, as an
 * entry of POST /batch runs (api_batch_run_entry()): its answer is caught
 * before api_send() sends it, and the request's own state is put back.
 *
 * @param array    $route
 * @param array    $query
 * @param string[] $scopes
 * @return array status, body
 */
function ws_report_ai_route_run($route, $query, $scopes)
{
    $saved = array(
        'method'    => api_request_method(),
        'path'      => api_request_path(),
        'input'     => api_request_input(),
        'body_keys' => api_request_body_keys(),
        'route'     => api_current_route(),
        'scopes'    => api_current_scopes(),
        'capture'   => api_send_capture(),
    );

    $status = 500;
    $body = null;

    api_request_method('GET');
    api_request_path((string) $route['path']);
    api_request_input($query);
    api_request_body_keys(array());
    api_current_route($route);
    api_current_scopes($scopes);
    api_send_capture(true);

    try {
        if (!api_has_scope($scopes, (string) $route['scope'])) {
            api_fail(403, 'insufficient_scope', 'The person who asked may not open this report.');
        }

        api_route_load($route);
        call_user_func($route['handler'], api_validate_input($route, $query));
        api_fail_server();
    } catch (ApiAnswerCaptured $answer) {
        $status = $answer->status;
        $body = $answer->body;
    } catch (Exception $fault) {
        $body = array('error' => array('message' => 'The report could not be read.'));
    } catch (Error $fault) {
        $body = array('error' => array('message' => 'The report could not be read.'));
    } finally {
        api_send_capture($saved['capture']);
        api_request_method($saved['method']);
        api_request_path($saved['path']);
        api_request_input($saved['input']);
        api_request_body_keys($saved['body_keys']);
        api_current_scopes($saved['scopes']);

        if ($saved['route'] !== null) {
            api_current_route($saved['route']);
        }
    }

    // An assistant reads the site's day and hour; an application's call is
    // answered in UTC.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');

    return array('status' => (int) $status, 'body' => is_array($body) ? ws_ai_times_tell($body) : $body);
}

/**
 * The cash flow, read with the functions its route's handler reads. That
 * handler takes the cash right from the request's application
 * (erp_api_owner()), which a request of the panel has none of; the same
 * right is read here from the person who asked (erp_api_owner_from()).
 *
 * @param array $owner api_load_owner() of the asker
 * @param array $query ws_report_ai_query() of cash_flow
 * @return array status, body
 */
function ws_report_ai_cash_flow($owner, $query)
{
    if (!function_exists('erp_api_owner_from') || empty(erp_api_owner_from($owner)['cash'])) {
        return array('status' => 403, 'body' => array('error' => array('message' => 'The person who asked does not hold the ERP cash right.')));
    }

    try {
        $options = erp_cashflow_options(array('from' => $query['from'], 'to' => $query['to'], 'group' => '', 'till' => 0));

        return array('status' => 200, 'body' => erp_api_cashflow_report_present($options, erp_cashflow_report($options), erp_cashflow_by_till($options), erp_cashflow_by_method($options)));
    } catch (Exception $fault) {
        return array('status' => 500, 'body' => array('error' => array('message' => 'The report could not be read.')));
    } catch (Error $fault) {
        return array('status' => 500, 'body' => array('error' => array('message' => 'The report could not be read.')));
    }
}

/**
 * A refusal or failure of the route, in words for the model.
 *
 * @param int   $status
 * @param mixed $body
 * @param string $key
 * @return string
 */
function ws_report_ai_refusal($status, $body, $key)
{
    if (in_array((int) $status, array(401, 403), true)) {
        return 'The person who asked may not open the ' . $key . ' report in the panel, so it is not read for them. Say so; do not guess its figures.';
    }

    $message = is_array($body) ? (string) ($body['error']['message'] ?? '') : '';

    return 'The ' . $key . ' report could not be read' . (($message !== '') ? ': ' . $message : '.');
}

/**
 * read_report: one report's figures for the person who asked.
 *
 * @param array $row   ws_ai_requests row
 * @param array $asker ws_ai_viewer()
 * @param array $state by reference
 * @param array $args  report, period, by, order, page_id, search
 * @return array
 */
function ws_report_ai_read($row, $asker, &$state, $args)
{
    $key = is_scalar($args['report'] ?? null) ? (string) $args['report'] : '';

    if (!in_array($key, ws_report_ai_offered($row, $asker), true)) {
        return array('error' => 'That report cannot be read here.');
    }

    if (!ws_report_ai_channel_passes(ws_report_ai_request_channel($row))) {
        return array('error' => 'Reports are not read for a channel closed to the assistant.');
    }

    $period = ws_report_ai_period($args['period'] ?? '', date('Y-m-d'), ws_report_ai_year_start($key));

    if (!empty($period['error'])) {
        return array('error' => $period['error']);
    }

    $by = is_scalar($args['by'] ?? null) ? strtolower(trim((string) $args['by'])) : '';
    $page_id = (is_scalar($args['page_id'] ?? null) && preg_match('/^[1-9][0-9]{0,9}$/', trim((string) $args['page_id']))) ? (int) $args['page_id'] : 0;

    if (($key === 'page') && ($page_id <= 0)) {
        return array('error' => 'The page report needs page_id, the page\'s id.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai_lists.php');
    $order = ws_report_ai_order($key, $args['order'] ?? '', $by);

    if (!empty($order['error'])) {
        return array('error' => $order['error']);
    }

    $search = ws_report_ai_search($key, $args['search'] ?? '', $args['period'] ?? '');

    if (!empty($search['error'])) {
        return array('error' => $search['error']);
    }

    $query = array_merge(ws_report_ai_query($key, $period, $by, $page_id), $order['query'], $search['query']);

    ws_report_ai_api_load();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
    $owner = ws_ai_asker_owner($asker);

    if ($owner === null) {
        return array('error' => 'The person who asked is no longer an active user.');
    }

    $scopes = ws_report_ai_scopes($owner);
    $catalogue = ws_report_ai_catalogue();

    if (!api_has_scope($scopes, $catalogue[$key]['scope'])) {
        return array('error' => ws_report_ai_refusal(403, null, $key));
    }

    // Finding the route loads its module's handlers too (api_schema()).
    $route = ws_report_ai_route($catalogue[$key]['route']);

    if (!$route) {
        $done = array('status' => 404, 'body' => null);
    } elseif ($key === 'cash_flow') {
        $done = ws_report_ai_cash_flow($owner, $query);
    } elseif ($key === 'products_sold') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai_products.php');
        $done = ws_report_ai_products($query);
    } else {
        $done = ws_report_ai_route_run(ws_report_ai_route_for($route, $owner, $asker), $query, $scopes);
    }

    if ($done['status'] !== 200) {
        return array('error' => ws_report_ai_refusal($done['status'], $done['body'], $key));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_money.php');
    $cut = ws_report_ai_lists_cut($key, ws_report_ai_figures($key, (array) $done['body']), $query);
    $figures = ws_ai_money_tell($cut['figures'], 'report:' . $key);
    $told = ws_report_ai_told($key, $figures, $cut['more'], $order['word'], $query, api_has_scope($scopes, $catalogue['products_sold']['scope']));

    if ($key === 'seo_issues') {
        ws_ai_seen_add($state, ws_report_ai_seen_tags($figures));
    }

    if ($key === 'not_found') {
        ws_report_ai_seen_addresses($state, $figures);
    }

    // A question answered with figures: a Studio request that read them is
    // not sent back for proposing no change (ws_ai_finish_answer()).
    $state['report_read'] = 1;

    return array(
        'report'  => $key,
        'period'  => ws_report_ai_period_read($key, $period, $query),
        'note'    => implode(' ', array_merge($told, array('Money is written as the site shows it, with its currency: tell it as it is written.'))),
        'figures' => $figures,
    );
}
