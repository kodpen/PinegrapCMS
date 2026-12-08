<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - e-Fatura threshold warning. A seller in Turkey outside e-Fatura must
 * join it from the first day of the seventh month of the year after its gross
 * sales reached a threshold: a lower one for sales over the internet and a
 * general one for every sale. This file weighs the calendar year's sales
 * against both thresholds; the amounts are kept in minor units (kurus).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Share of a threshold, in percent, at which the warning starts.
 */
const ERP_EFATURA_THRESHOLD_NEAR = 80;

/**
 * Weighs a year's gross sales against the thresholds.
 *
 * A threshold of 0 or less is switched off and gets no row. The threshold
 * amount itself counts as reached ("or more"). A negative sum (returns larger
 * than sales) is read as nothing sold.
 *
 * @param array      $sales   'web' (sales over the internet) and 'all' (every
 *                            sale), minor units
 * @param array      $limits  'web' and 'general' thresholds, minor units
 * @param int|string $year    the calendar year the sales belong to
 *
 * @return array  one row per threshold switched on, internet first: key
 *                ('web'|'general'), limit, sales, share (whole percent, cut
 *                down so that 79.9 does not read as 80), state
 *                ('reached'|'near'|'below'), deadline (Y-m-d the move falls
 *                due if the threshold is reached this year), year
 */
function erp_efatura_threshold_rows($sales, $limits, $year)
{
    $rows = array();
    $deadline = sprintf('%04d-07-01', ((int) $year) + 1);

    foreach (array('web' => 'web', 'general' => 'all') as $key => $sales_key) {

        $limit = (int) ($limits[$key] ?? 0);

        if ($limit <= 0) {
            continue;
        }

        $amount = max(0, (int) ($sales[$sales_key] ?? 0));

        // Whole minor units on both sides: 3 Milyon TL is 3e8 kurus, so the
        // products stay far inside a 64-bit integer.
        if ($amount >= $limit) {
            $state = 'reached';
        } elseif (($amount * 100) >= ($limit * ERP_EFATURA_THRESHOLD_NEAR)) {
            $state = 'near';
        } else {
            $state = 'below';
        }

        $rows[] = array(
            'key'      => $key,
            'limit'    => $limit,
            'sales'    => $amount,
            'share'    => intdiv($amount * 100, $limit),
            'state'    => $state,
            'deadline' => $deadline,
            'year'     => (int) $year,
        );
    }

    return $rows;
}

/**
 * The most urgent state among the rows: 'reached', 'near', 'below', or ''
 * when no threshold is switched on.
 *
 * @param array $rows  erp_efatura_threshold_rows()
 *
 * @return string
 */
function erp_efatura_threshold_worst($rows)
{
    $order = array('' => 0, 'below' => 1, 'near' => 2, 'reached' => 3);
    $worst = '';

    foreach ($rows as $row) {
        $state = (string) ($row['state'] ?? '');

        if (isset($order[$state]) && ($order[$state] > $order[$worst])) {
            $worst = $state;
        }
    }

    return $worst;
}

/**
 * The calendar years the tile weighs on a day: before 1 July the year before
 * too, because a threshold reached in it falls due on 1 July of this year and
 * the warning must stay until then. Pure.
 *
 * @param string $today  Y-m-d, site time zone
 *
 * @return int[]  the years, the earlier first
 */
function erp_efatura_threshold_years($today)
{
    $year = (int) substr((string) $today, 0, 4);
    $month = (int) substr((string) $today, 5, 2);

    return ($month < 7) ? array($year - 1, $year) : array($year);
}

/**
 * The tile's rows on a day: this year weighed as it goes (near or reached),
 * and, before 1 July, the year before with only its reached thresholds, each
 * with its own year and deadline. A threshold only near in a year that is
 * over gets no row: that year can no longer reach it. Pure.
 *
 * @param array  $sales_by_year  year => erp_efatura_threshold_sales() sums
 * @param array  $limits         erp_efatura_threshold_limits()
 * @param string $today          Y-m-d, site time zone
 *
 * @return array  erp_efatura_threshold_rows() rows, the earlier year first
 */
function erp_efatura_threshold_day_rows($sales_by_year, $limits, $today)
{
    $years = erp_efatura_threshold_years($today);
    $current = (int) end($years);
    $rows = array();

    foreach ($years as $year) {
        $sales = $sales_by_year[$year] ?? array();

        foreach (erp_efatura_threshold_rows(is_array($sales) ? $sales : array(), $limits, $year) as $row) {
            if (($year === $current) || ($row['state'] === 'reached')) {
                $rows[] = $row;
            }
        }
    }

    return $rows;
}

/**
 * Whether the upgrade added the two threshold columns (11.0.61).
 *
 * @return bool
 */
function erp_efatura_threshold_ready()
{
    return waf_table_has_column('config', 'erp_efatura_web_threshold')
        && waf_table_has_column('config', 'erp_efatura_general_threshold');
}

/**
 * The thresholds the store keeps, minor units; 0 is off.
 *
 * @return array  web, general
 */
function erp_efatura_threshold_limits()
{
    return array(
        'web'     => defined('ERP_EFATURA_WEB_THRESHOLD') ? max(0, (int) ERP_EFATURA_WEB_THRESHOLD) : 0,
        'general' => defined('ERP_EFATURA_GENERAL_THRESHOLD') ? max(0, (int) ERP_EFATURA_GENERAL_THRESHOLD) : 0,
    );
}

/**
 * Saves the thresholds, typed in whole units of the base currency.
 *
 * @param string $web
 * @param string $general
 *
 * @return array  success (bool), field, error
 */
function erp_efatura_threshold_save($web, $general)
{
    $values = array();

    foreach (array('erp_efatura_web_threshold' => $web, 'erp_efatura_general_threshold' => $general) as $field => $value) {

        $value = trim((string) $value);

        if ($value === '') {
            $value = '0';
        }

        // Whole units only: a separator typed for thousands would otherwise
        // turn 500.000 into 500.
        if (!preg_match('/^[0-9]{1,10}$/', $value) || ((int) $value > 1000000000)) {
            return array('success' => false, 'field' => $field, 'error' => lang('Enter a whole amount without separators, from 0 to 1000000000.'));
        }

        $values[$field] = ((int) $value) * 100;
    }

    $ok = db("UPDATE config SET
        erp_efatura_web_threshold = '" . (int) $values['erp_efatura_web_threshold'] . "',
        erp_efatura_general_threshold = '" . (int) $values['erp_efatura_general_threshold'] . "'");

    if ($ok === false) {
        return array('success' => false, 'field' => 'erp_efatura_web_threshold', 'error' => lang('The settings could not be saved.'));
    }

    // The status reads the thresholds from the next request on; the sums it
    // weighs them against do not change.
    erp_efatura_threshold_forget_status();

    return array('success' => true, 'field' => '', 'error' => '');
}

/**
 * Drops the System Status cache so the tile shows the new thresholds now
 * rather than in up to ten minutes.
 */
function erp_efatura_threshold_forget_status()
{
    pg_system_status_forget();
}

/**
 * One order's sale as a SQL expression over the orders row, in base minor
 * units and without VAT (the whole sale less its tax): an order charged in another currency (a marketplace order, a
 * market's cart) keeps its amounts in that currency and is taken at its own
 * rate (pg_order_base_sql_build()). Pure.
 *
 * @param string $base   BASE_CURRENCY_CODE
 * @param bool   $ready  pg_order_charged_ready()
 *
 * @return string  SQL
 */
function erp_efatura_threshold_sale_sql($base, $ready)
{
    // The gift card part is what the cards really gave: gift_card_discount
    // keeps what was asked of a card whose redemption failed at checkout.
    // Gross sales are counted without VAT, so the order's tax (kept in the
    // same currency, converted at the same rate) comes off. Cast to SIGNED:
    // an unsigned term next to a negative total makes the sum an
    // out-of-range error under strict SQL, and tax is NULL on old orders.
    return pg_order_base_sql_build('(orders.total + CAST(' . pg_order_gift_card_redeemed_sql('orders.id') . ' AS SIGNED) - CAST(COALESCE(orders.tax, 0) AS SIGNED))', $base, $ready, 'orders');
}

/**
 * Gross sales of a calendar year, from the orders: complete and exported
 * ones (erp_order_billable_statuses()), in base units at each order's own
 * rate, the whole sale without VAT (total and the part gift cards really
 * paid, less the tax). Sales
 * over the internet leave counter sales out and keep marketplace orders;
 * every sale keeps them all. Invoices written in the ERP without an order are
 * not sales of the shop and are not counted.
 *
 * @param int $year
 *
 * @return array|false  web, all (minor units); false when the read failed
 */
function erp_efatura_threshold_sales($year)
{
    $year = (int) $year;
    $from = mktime(0, 0, 0, 1, 1, $year);
    $to = mktime(0, 0, 0, 1, 1, $year + 1);

    $sale = erp_efatura_threshold_sale_sql(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', pg_order_charged_ready());

    // A site whose orders have no type yet sells only on its own site.
    $web = pg_schema_has('orders', 'type') ? "CASE WHEN type <> 'local' THEN " . $sale . " ELSE 0 END" : $sale;

    $row = db_item("SELECT
            COALESCE(SUM(" . $web . "), 0) AS web,
            COALESCE(SUM(" . $sale . "), 0) AS sales
        FROM orders
        WHERE status IN ('" . implode("', '", array_map('escape', erp_order_billable_statuses())) . "')
            AND order_date >= '" . (int) $from . "'
            AND order_date < '" . (int) $to . "'");

    if (!is_array($row)) {
        return false;
    }

    return array('web' => (int) $row['web'], 'all' => (int) $row['sales']);
}

/**
 * Whether a year's cached sums still serve: read less than a day ago, and,
 * for a year that is over, read after it ended. Sums of last year read on its
 * last day lack the sales made after the read, and on 1 January they decide
 * whether last year reached a threshold. A read stamped in the future (a
 * clock set back) is read again. Pure but for the site time zone.
 *
 * @param mixed $entry         at, sales from the cache file
 * @param int   $year          the year the sums belong to
 * @param int   $current_year  this year
 * @param int   $now           Unix time
 *
 * @return bool
 */
function erp_efatura_threshold_cache_fresh($entry, $year, $current_year, $now)
{
    if (!is_array($entry) || !is_array($entry['sales'] ?? null)) {
        return false;
    }

    $at = (int) ($entry['at'] ?? 0);
    $age = (int) $now - $at;

    if (($age < 0) || ($age >= 86400)) {
        return false;
    }

    return ((int) $year >= (int) $current_year) || ((int) date('Y', $at) > (int) $year);
}

/**
 * The thresholds weighed on today's date (erp_efatura_threshold_day_rows()):
 * this year so far and, until 1 July, the year before. The sums are kept for
 * a day per year in data/temp (a cache the cleanup may delete): they move
 * slowly and the warning is about a deadline months away, so one read a day
 * is enough. The file holds sums without VAT; the older
 * erp_efatura_threshold.json held them with VAT and is never read.
 *
 * @param bool $fresh  read the orders again whatever the cache holds
 *
 * @return array  year (this year), at (when this year's sums were read),
 *                sales (this year's), rows, worst
 */
function erp_efatura_threshold_report($fresh = false)
{
    $today = date('Y-m-d');
    $years = erp_efatura_threshold_years($today);
    $year = (int) end($years);
    $file = PG_FUNCTIONS_DIR . '/data/temp/erp_efatura_threshold_net.json';
    $cached = array();

    if (!$fresh && is_file($file)) {
        $read = json_decode((string) @file_get_contents($file), true);

        if (is_array($read) && is_array($read['years'] ?? null)) {
            $cached = $read['years'];
        }
    }

    $keep = array();
    $sales_by_year = array();
    $read_now = false;
    $at = 0;

    foreach ($years as $each) {
        $entry = $cached[$each] ?? null;

        if (erp_efatura_threshold_cache_fresh($entry, $each, $year, time())) {
            $keep[$each] = array('at' => (int) $entry['at'], 'sales' => $entry['sales']);
        } else {
            $sales = erp_efatura_threshold_sales($each);

            // A failed read counts nothing and is not cached.
            if ($sales === false) {
                $sales_by_year[$each] = array('web' => 0, 'all' => 0);
                continue;
            }

            $keep[$each] = array('at' => time(), 'sales' => $sales);
            $read_now = true;
        }

        $sales_by_year[$each] = $keep[$each]['sales'];
    }

    // Only the years weighed today are kept: the year before drops out on 1 July.
    if ($read_now) {
        @file_put_contents($file, json_encode(array('years' => $keep)), LOCK_EX);
    }

    if (isset($keep[$year])) {
        $at = $keep[$year]['at'];
    }

    $rows = erp_efatura_threshold_day_rows($sales_by_year, erp_efatura_threshold_limits(), $today);

    return array(
        'year'  => $year,
        'at'    => $at,
        'sales' => $sales_by_year[$year],
        'rows'  => $rows,
        'worst' => erp_efatura_threshold_worst($rows),
    );
}
