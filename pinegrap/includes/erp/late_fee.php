<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - late payment fees.
 *
 * What a customer owes for paying after the due date: a monthly rate on what
 * was owed past it, day by day. The store sets the rate (and the tax rate of
 * the fee line) on the ERP settings screen; the account screen and the
 * reconciliation letter screen say what the account has run up, and a button
 * writes it on a one-line sales invoice draft. Nothing is issued and nothing
 * reaches the ledger by itself: the draft is checked and issued like any
 * other, or deleted.
 *
 * The fee is worked out per invoice from its due date, the payments
 * (erp_settlements) and the returns against it, so an invoice paid late
 * earns its fee as surely as one still open. An issued fee invoice carries
 * the last day it charged (erp_invoices.late_fee_through); the next fee for
 * the account starts the day after, so a day is never charged twice. Fee
 * invoices themselves earn no fee. What is owed is measured in each
 * invoice's own currency and the fee turned into the base currency at the
 * invoice's booked rate.
 *
 * Money the account holds and no document has taken is set against the
 * invoice due first, in its own currency, from the day it came in
 * (held_money.php): a customer who has paid owes no fee for the days after,
 * matched or not. Matching it by hand changes the days not charged yet only,
 * as the next fee starts after the last day charged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fiscal_year.php');

if (!defined('ERP_LATE_FEE_MAX_RATE')) {
    // Percent a month. Well above any rate a contract sets; it catches a
    // yearly rate typed into the monthly field.
    define('ERP_LATE_FEE_MAX_RATE', 50);
}

/**
 * Whether the 10.61 columns are there.
 *
 * @return bool
 */
function erp_late_fee_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('config', 'erp_late_fee_rate')
            && waf_table_has_column('erp_invoices', 'late_fee_through');
    }

    return $ready;
}

/**
 * The store's late fee terms, read once per request.
 *
 * @param bool $reload  Read again (after a save)
 * @return array ['rate' => float (percent a month, 0 = off), 'tax_rate' => float|null (null = the account's own rate)]
 */
function erp_late_fee_settings($reload = false)
{
    static $settings = null;

    if (($settings !== null) && !$reload) {
        return $settings;
    }

    $settings = array('rate' => 0.0, 'tax_rate' => null);

    if (!erp_late_fee_ready()) {
        return $settings;
    }

    $row = db_item("SELECT erp_late_fee_rate, erp_late_fee_tax_rate FROM config LIMIT 1");

    if (is_array($row)) {
        $settings['rate'] = max(0.0, (float) $row['erp_late_fee_rate']);
        $settings['tax_rate'] = ($row['erp_late_fee_tax_rate'] === null) ? null : (float) $row['erp_late_fee_tax_rate'];
    }

    return $settings;
}

/**
 * A typed percent of the late fee card. erp_fx_rate_in() drops every
 * character that is not a digit or a separator, so "-2" would read as 2 and
 * pass the range check; a minus sign or any other character gives -1, which
 * the caller's range check refuses. Spaces and one percent sign before or
 * after the figure (2 %, %2) are allowed: both boxes are labelled in percent,
 * and refusing them answered that a rate of 2 was out of range.
 *
 * @param string $text  not empty
 * @return float
 */
function erp_late_fee_percent_in($text)
{
    $text = (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', (string) $text);

    if (!preg_match('/^(?:%(?=.*[0-9])[0-9.,]+|(?=.*[0-9])[0-9.,]+%?)$/', $text)) {
        return -1.0;
    }

    return erp_fx_rate_in($text);
}

/**
 * Save the terms from the settings screen. An empty tax rate means the
 * account's own rate: what a product without a rate of its own is sold to
 * that account at.
 *
 * @param string $rate_text      Percent a month, typed
 * @param string $tax_rate_text  Percent, typed, or ''
 * @return array ['success' => bool, 'error' => string, 'field' => string]
 */
function erp_late_fee_settings_save($rate_text, $tax_rate_text)
{
    if (!erp_late_fee_ready()) {
        return array('success' => false, 'error' => lang('Late payment fees come with the software update; run the update to use them.'), 'field' => '_error');
    }

    $rate = (trim((string) $rate_text) === '') ? 0.0 : erp_late_fee_percent_in($rate_text);

    if (($rate < 0) || ($rate > ERP_LATE_FEE_MAX_RATE)) {
        return array('success' => false, 'error' => lang(array('string' => 'The monthly rate runs from 0 to {var:1}.', 'vars' => ERP_LATE_FEE_MAX_RATE)), 'field' => 'late_fee_rate');
    }

    $tax_rate = (trim((string) $tax_rate_text) === '') ? null : erp_late_fee_percent_in($tax_rate_text);

    if (($tax_rate !== null) && (($tax_rate < 0) || ($tax_rate > 100))) {
        return array('success' => false, 'error' => lang('The tax rate runs from 0 to 100.'), 'field' => 'late_fee_tax_rate');
    }

    $ok = db("UPDATE config SET
            erp_late_fee_rate = '" . escape(number_format($rate, 3, '.', '')) . "',
            erp_late_fee_tax_rate = " . (($tax_rate === null) ? "NULL" : "'" . escape(number_format($tax_rate, 3, '.', '')) . "'"));

    if ($ok === false) {
        return array('success' => false, 'error' => erp_db_error(), 'field' => '_error');
    }

    erp_late_fee_settings(true);

    return array('success' => true, 'error' => '', 'field' => '');
}

/**
 * The fee one invoice has run up after a given day.
 *
 * Interest runs on what was owed past the due date, a day at a time, from
 * the day after the due date - or after $after, the last day already
 * charged, when that is later - to the day a payment or a return took its
 * part off, and on what is still open to the as-of date. A payment on or
 * before the starting day earns nothing; one after the as-of date is not
 * known yet. A month is thirty days. Rounded once, at the end, half away
 * from zero, to $step: a fee is an amount on an invoice, so in a currency
 * without decimals it is whole.
 *
 * @param int    $total       What the invoice claims, kurus
 * @param string $due_date    Y-m-d
 * @param array  $reductions  Payments and returns: [['date' => Y-m-d, 'amount' => kurus], ...];
 *                            a negative amount is owed again from that day
 * @param string $after       Y-m-d, the last day already charged, or ''
 * @param string $as_of       Y-m-d
 * @param float  $rate        Percent a month
 * @param int    $step        the smallest unit of the amounts' currency (pg_currency_minor_step())
 * @return array ['fee' => kurus, 'days' => int (days charged), 'average' => kurus (average owed over them)]
 */
function erp_late_fee_for_invoice($total, $due_date, $reductions, $after, $as_of, $rate, $step = 1)
{
    $none = array('fee' => 0, 'days' => 0, 'average' => 0);
    $start = (string) $due_date;

    if (((string) $after !== '') && ((string) $after > $start)) {
        $start = (string) $after;
    }

    if (((float) $rate <= 0) || ((string) $as_of <= $start)) {
        return $none;
    }

    usort($reductions, function ($a, $b) {
        return strcmp((string) $a['date'], (string) $b['date']);
    });

    $owed = (int) $total;
    $cursor = $start;
    $kurus_days = 0;
    $days = 0;

    foreach ($reductions as $reduction) {
        $date = (string) $reduction['date'];

        if ($date > (string) $as_of) {
            break;
        }

        // A day on which nothing is owed is passed over: what is owed again
        // later runs from its own day.
        if ($date > $cursor) {
            if ($owed > 0) {
                $span = erp_aging_days($cursor, $date);
                $kurus_days += $owed * $span;
                $days += $span;
            }
            $cursor = $date;
        }

        $owed -= (int) $reduction['amount'];
    }

    if ($owed > 0) {
        $span = erp_aging_days($cursor, (string) $as_of);
        $kurus_days += $owed * $span;
        $days += $span;
    }

    if ($days <= 0) {
        return $none;
    }

    return array(
        // Percent a month over thirty days: the rate at three places
        // (100000) times 30, the exact product rounded half away from zero.
        'fee' => (int) erp_multiply_units($kurus_days, erp_decimal_units($rate, 3), 3000000 * $step) * $step,
        'days' => $days,
        'average' => (int) erp_multiply_units($kurus_days, 1, $days * $step) * $step,
    );
}

/**
 * The fee one invoice has run up, in the base currency, worked out in the
 * invoice's own currency. Payments and returns of a foreign-currency invoice
 * are booked at their own day's rate, so in base figures a fully paid invoice
 * can still read as owing (paid at a lower rate) and a part-paid one as
 * settled (paid at a higher rate). Measured in the invoice's currency, what
 * is owed is what the customer owes; the fee and the average are turned into
 * the base currency at the invoice's booked rate (its base total over its
 * total). A base-currency invoice gives the plain erp_late_fee_for_invoice().
 *
 * @param int    $total       What the invoice claims, in its own currency
 * @param int    $total_base  The same in the base currency, as booked
 * @param string $due_date    Y-m-d
 * @param array  $reductions  Payments and returns in the invoice's currency: [['date' => Y-m-d, 'amount' => minor units], ...]
 * @param string $after       Y-m-d, the last day already charged, or ''
 * @param string $as_of       Y-m-d
 * @param float  $rate        Percent a month
 * @param int    $step        erp_home_unit()
 * @return array ['fee' => base minor units, 'days' => int, 'average' => base minor units]
 */
function erp_late_fee_for_document($total, $total_base, $due_date, $reductions, $after, $as_of, $rate, $step = 1)
{
    $as_booked = ((int) $total === (int) $total_base) || ((int) $total <= 0);
    $fee = erp_late_fee_for_invoice((int) $total, $due_date, $reductions, $after, $as_of, $rate, $as_booked ? $step : 1);

    if ($as_booked || ($fee['days'] <= 0)) {
        return $fee;
    }

    return array(
        'fee' => (int) erp_multiply_units($fee['fee'], (int) $total_base, (int) $total * $step) * $step,
        'days' => $fee['days'],
        'average' => (int) erp_multiply_units($fee['average'], (int) $total_base, (int) $total * $step) * $step,
    );
}

/**
 * The last day a late fee has been charged for the account: the latest
 * late_fee_through among its fee invoices that were issued and not
 * cancelled. A draft charges nothing until it is issued.
 *
 * @param int $account_id
 * @return string  Y-m-d, or ''
 */
function erp_late_fee_charged_through($account_id)
{
    if (!erp_late_fee_ready()) {
        return '';
    }

    $date = db_value("SELECT MAX(late_fee_through) FROM erp_invoices
        WHERE account_id = '" . (int) $account_id . "' AND direction = 'sales' AND doc_type = 'invoice'
          AND status NOT IN ('draft', 'cancelled') AND late_fee_through IS NOT NULL");

    return (is_string($date) && ($date > '0000-00-00')) ? $date : '';
}

/**
 * The account's fee invoice draft not issued yet, so a second one is not
 * written beside it.
 *
 * @param int $account_id
 * @return int  Invoice id, or 0
 */
function erp_late_fee_open_draft($account_id)
{
    if (!erp_late_fee_ready()) {
        return 0;
    }

    return (int) db_value("SELECT id FROM erp_invoices
        WHERE account_id = '" . (int) $account_id . "' AND status = 'draft' AND late_fee_through IS NOT NULL
        ORDER BY id DESC LIMIT 1");
}

/**
 * The first day a fee period starts on when the screen names none: the
 * first of the fiscal year the as-of day is in, as the reconciliation
 * letter's movements do.
 *
 * @param string   $as_of  Y-m-d
 * @param int|null $start  the day the year starts on; the firm's when null
 * @return string  Y-m-d
 */
function erp_late_fee_default_from($as_of, $start = null)
{
    $year = erp_fiscal_year_of((string) $as_of, ($start === null) ? erp_fiscal_year_start() : $start);

    return ($year === null) ? (string) $as_of : $year['first'];
}

/**
 * A calendar day as it was typed or sent, or '' for anything else. strtotime()
 * answers false for a day like 2026-13-45, and the period then started in 1970.
 *
 * @param mixed $value
 * @return string  Y-m-d, or ''
 */
function erp_late_fee_day($value)
{
    $value = is_scalar($value) ? trim((string) $value) : '';

    return ((preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1)
        && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) ? $value : '';
}

/**
 * The fee of several invoices after a given day. An invoice that adds
 * nothing is left out.
 *
 * @param array  $invoices  [[id, full_number, grand_total, grand_total_base, effective_due,
 *                          reductions => [['date' => Y-m-d, 'amount' => minor units], ...]], ...]
 * @param string $after     Y-m-d, the day before the first one counted, or ''
 * @param string $as_of     Y-m-d
 * @param float  $rate      Percent a month
 * @param int    $step      erp_home_unit(): each invoice's fee is whole in it, so the lines add up to the total
 * @return array ['total' => base minor units, 'lines' => as erp_late_fee_account()]
 */
function erp_late_fee_lines($invoices, $after, $as_of, $rate, $step = 1)
{
    $result = array('total' => 0, 'lines' => array());

    foreach ($invoices as $invoice) {
        $fee = erp_late_fee_for_document((int) $invoice['grand_total'], (int) $invoice['grand_total_base'], (string) $invoice['effective_due'],
            $invoice['reductions'], $after, $as_of, $rate, $step);

        if ($fee['fee'] <= 0) {
            continue;
        }

        $result['lines'][] = array(
            'invoice_id' => (int) $invoice['id'],
            'full_number' => (string) $invoice['full_number'],
            'due_date' => (string) $invoice['effective_due'],
            'days' => $fee['days'],
            'average' => $fee['average'],
            'fee' => $fee['fee'],
        );
        $result['total'] += $fee['fee'];
    }

    return $result;
}

/**
 * The days before a fee period that no fee ever charged, and what they would
 * add: the fee counted from the first of them less the fee of the period, so
 * the two figures add up to the one a period starting there gives. The first
 * day is the one after the last day charged, or the oldest due date that
 * earns a fee when none was ever charged.
 *
 * @param array  $invoices  As erp_late_fee_lines()
 * @param string $charged   Y-m-d, the last day an issued fee charged, or ''
 * @param string $after     Y-m-d, the day before the period
 * @param string $as_of     Y-m-d
 * @param float  $rate      Percent a month
 * @param int    $step      erp_home_unit()
 * @return array|null ['from' => Y-m-d, 'to' => Y-m-d, 'total' => base minor units], null for nothing left out
 */
function erp_late_fee_left_out($invoices, $charged, $after, $as_of, $rate, $step = 1)
{
    $charged = (string) $charged;
    $to = min((string) $after, (string) $as_of);

    if ($charged >= $to) {
        return null;
    }

    $whole = erp_late_fee_lines($invoices, $charged, $as_of, $rate, $step);
    $period = erp_late_fee_lines($invoices, $after, $as_of, $rate, $step);

    if ($whole['total'] <= $period['total']) {
        return null;
    }

    return array(
        'from' => ($charged !== '') ? date('Y-m-d', strtotime($charged . ' +1 day')) : min(array_column($whole['lines'], 'due_date')),
        'to' => $to,
        'total' => $whole['total'] - $period['total'],
    );
}

/**
 * erp_held_money_cover() with the open lines of the account's opening balance
 * in their place among the invoices: the money pays the document due first, and
 * what an older line takes covers no invoice. The lines earn no fee and are not
 * among the rows that come back. Pure.
 *
 * @param array  $invoices  As erp_late_fee_lines()
 * @param array  $lines     erp_opening_lines_owed()
 * @param array  $days      erp_held_money_days()
 * @param string $base      erp_base_currency()
 * @param bool   $fx_on     erp_fx_enabled()
 * @return array  the same invoices
 */
function erp_late_fee_covered($invoices, $lines, $days, $base, $fx_on)
{
    if (!$days || !$lines) {
        return erp_held_money_cover($invoices, $days, $base, $fx_on);
    }

    $all = array_merge($invoices, $lines);

    usort($all, function ($a, $b) {
        return strcmp((string) $a['effective_due'], (string) $b['effective_due']) ?: ((int) $a['id'] - (int) $b['id']);
    });

    return array_values(array_filter(erp_held_money_cover($all, $days, $base, $fx_on), function ($row) {
        return (int) $row['id'] > 0;
    }));
}

/**
 * What an account has run up in late fees over a period.
 *
 * The period runs from $from (or the day after the last day already
 * charged, when that is later) to $as_of, both included. Sales invoices the
 * account was billed, issued by the as-of date and due before it, each with
 * its payments and returns; an invoice paid on time, or settled whole before
 * the period, adds nothing and is left out. Days before the period that no
 * fee charged are not in the total: left_out names them.
 *
 * @param int    $account_id
 * @param string $from   Y-m-d, '' for the default
 * @param string $as_of  Y-m-d, '' for today
 * @return array  rate, tax_rate, from, to, after, total (kurus), lines => [[invoice_id,
 *                full_number, due_date, days, average, fee], ...], left_out => erp_late_fee_left_out(),
 *                held => currency => minor units the account holds unmatched on the last day,
 *                held_off => base minor units that money took off the total,
 *                own_debt => currency => minor units the firm owes the account on due
 *                invoices on the last day, own_debt_off => what that took off after the money
 */
function erp_late_fee_account($account_id, $from = '', $as_of = '')
{
    $settings = erp_late_fee_settings();
    $as_of = erp_aging_as_of($as_of);

    // A day not yet come earns nothing: a hand-made post with a later date
    // wrote a draft charging days ahead and marked them charged once issued.
    if ($as_of > date('Y-m-d')) {
        $as_of = date('Y-m-d');
    }

    $from = erp_late_fee_day($from);

    if ($from === '') {
        $from = erp_late_fee_default_from($as_of);
    }

    // The day before the period: what the per-invoice sum calls "already charged".
    $after = date('Y-m-d', strtotime($from . ' -1 day'));
    $charged = erp_late_fee_charged_through($account_id);

    if ($charged > $after) {
        $after = $charged;
    }

    $result = array(
        'rate' => (float) $settings['rate'],
        'tax_rate' => $settings['tax_rate'],
        'from' => date('Y-m-d', strtotime($after . ' +1 day')),
        'to' => $as_of,
        'after' => $after,
        'total' => 0,
        'lines' => array(),
        'left_out' => null,
        'held' => array(),
        'held_off' => 0,
        'own_debt' => array(),
        'own_debt_off' => 0,
        'deposits' => array(),
    );

    if (!erp_late_fee_ready() || ($result['rate'] <= 0) || ($charged >= $as_of)) {
        return $result;
    }

    $invoices = erp_late_fee_invoices($account_id, $charged, $as_of);

    if (!$invoices) {
        return $result;
    }

    $unit = erp_home_unit();
    $histories = erp_held_money_histories($account_id, $as_of);
    $days = $histories['held'];
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
    $lines = ($days || $histories['own']) ? erp_opening_lines_owed($account_id, $as_of) : array();
    $matched_only = erp_late_fee_lines($invoices, $after, $as_of, $result['rate'], $unit);
    $covered = erp_late_fee_covered($invoices, $lines, $days, erp_base_currency(), erp_fx_enabled());
    $sum = erp_late_fee_lines($covered, $after, $as_of, $result['rate'], $unit);
    $held_off = $matched_only['total'] - $sum['total'];

    // What the firm owes the account itself and is late with covers the rest.
    if ($histories['own']) {
        $money_only = $sum['total'];
        $covered = erp_late_fee_covered($invoices, $lines, erp_own_debt_days_added($days, $histories['own']), erp_base_currency(), erp_fx_enabled());
        $sum = erp_late_fee_lines($covered, $after, $as_of, $result['rate'], $unit);
        $result['own_debt'] = end($histories['own']);
        $result['own_debt_off'] = max(0, $money_only - $sum['total']);
    }

    $invoices = $covered;

    $result['held'] = $days ? end($days) : array();
    $result['deposits'] = erp_held_deposit_amounts($account_id, 'sales', $as_of);
    $result['held_off'] = max(0, $held_off);
    $result['total'] = $sum['total'];
    $result['lines'] = $sum['lines'];
    $result['left_out'] = erp_late_fee_left_out($invoices, $charged, $after, $as_of, $result['rate'], $unit);

    return $result;
}

/**
 * The account's sales invoices that can have earned a fee after a given day,
 * each with what came off it, in its own currency as
 * erp_invoice_open_amount() measures it.
 *
 * @param int    $account_id
 * @param string $charged  Y-m-d, the last day already charged, or '' for none
 * @param string $as_of    Y-m-d
 * @return array  As erp_late_fee_lines() takes it
 */
function erp_late_fee_invoices($account_id, $charged, $as_of)
{
    $due = erp_aging_due_sql('i');
    $since = ((string) $charged !== '') ? (string) $charged : '1000-01-01';

    // Still open, or something came off it after its due date and the last
    // day charged: the rest earned no fee whatever their history.
    $invoices = (array) db_items("SELECT i.id, i.full_number, i.currency, i.exchange_rate, i.grand_total, i.grand_total_base, i.order_id, " . $due . " AS effective_due
        FROM erp_invoices i
        WHERE i.account_id = '" . (int) $account_id . "' AND i.direction = 'sales' AND i.doc_type = 'invoice'
          AND i.status IN ('issued', 'partially_paid', 'paid') AND i.late_fee_through IS NULL
          AND i.issue_date <= '" . escape($as_of) . "' AND " . $due . " < '" . escape($as_of) . "'
          AND (i.status <> 'paid'
            OR " . pg_erp_settled_after_sql('i.id', "'" . escape($since) . "'", $due) . "
            OR EXISTS (SELECT 1 FROM erp_invoices r WHERE r.parent_invoice_id = i.id AND r.doc_type = 'return' AND r.status <> 'cancelled'
                AND r.issue_date > '" . escape($since) . "' AND r.issue_date > " . $due . "))
        ORDER BY effective_due ASC, i.id ASC");

    if (empty($invoices)) {
        return array();
    }

    $ids = implode(',', array_map(function ($row) {
        return (int) $row['id'];
    }, $invoices));

    $reductions = array();

    foreach ((array) db_items(erp_remainder_late_fee_sql($ids)) as $row) {
        $reductions[(int) $row['invoice_id']][] = array('date' => (string) $row['doc_date'], 'amount' => (int) $row['amount']);
    }

    foreach ((array) db_items("SELECT parent_invoice_id, issue_date, grand_total FROM erp_invoices
        WHERE parent_invoice_id IN (" . $ids . ") AND doc_type = 'return' AND status <> 'cancelled'") as $row) {
        $reductions[(int) $row['parent_invoice_id']][] = array('date' => (string) $row['issue_date'], 'amount' => (int) $row['grand_total'], 'returned' => true);
    }

    foreach ($invoices as $key => $invoice) {
        $invoices[$key]['reductions'] = $reductions[(int) $invoice['id']] ?? array();
    }

    $order_ids = array_unique(array_filter(array_map('intval', array_column($invoices, 'order_id'))));

    return erp_late_fee_order_facts($invoices, erp_overdue_orders($invoices), pg_order_cod_owed_from($order_ids));
}

/**
 * What the orders behind the invoices say of the fee. Pure.
 *
 * An order that is paid (erp_overdue_unpaid_documents()) owes nothing from
 * the day its payment came, though its invoice waits for the receipt. The
 * invoice of a cancelled order earns no fee: its whole amount is off on the
 * due date. An exchange order owes its unpaid difference
 * (erp_exchange_invoice_reductions()). An order paid at the door owes nothing
 * before it is delivered: its whole amount is off on the due date and owed
 * again from that day. As reductions they also
 * keep the invoice from taking a share of the money the account holds
 * (erp_held_money_cover()). Each order of an invoice of several counts by its
 * own total (erp_overdue_shared_reductions()).
 *
 * @param array $invoices   With order_id, effective_due and reductions
 * @param array $orders     erp_overdue_orders()
 * @param array $owed_from  pg_order_cod_owed_from()
 * @return array  the invoices, with those reductions added
 */
function erp_late_fee_order_facts($invoices, $orders, $owed_from)
{
    $paid_at = array_column((array) $orders, 'paid_at', 'id');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_exchange_money.php');
    $unpaid = array_column(erp_overdue_unpaid_documents($invoices, $orders), 'id', 'id');
    $cancelled = erp_overdue_cancelled_documents($invoices, $orders);
    $shared = erp_overdue_shared_orders($orders);
    $asked = erp_exchange_orders_asked($orders);

    foreach ($invoices as $key => $invoice) {
        $order_id = erp_invoice_one_order($invoice);

        if (($order_id <= 0) && isset($shared[(int) $invoice['id']])) {
            $invoices[$key]['reductions'] = array_merge($invoice['reductions'],
                erp_overdue_shared_reductions($shared[(int) $invoice['id']], $invoice['reductions'], (string) $invoice['effective_due']));
            continue;
        }

        if (isset($cancelled[erp_overdue_row_key($invoice)])) {
            $invoices[$key]['reductions'][] = array('date' => (string) $invoice['effective_due'], 'amount' => (int) $invoice['grand_total']);
            continue;
        }

        if (!isset($unpaid[$invoice['id']])) {
            $invoices[$key]['reductions'][] = array('date' => date('Y-m-d', (int) $paid_at[$order_id]), 'amount' => (int) $invoice['grand_total']);
        } elseif (isset($asked[$order_id])) {
            $invoices[$key]['reductions'] = array_merge($invoice['reductions'],
                erp_exchange_invoice_reductions((int) $invoice['grand_total'], $asked[$order_id], date('Y-m-d', (int) $paid_at[$order_id]), $invoice['reductions']));
        }

        if (isset($owed_from[$order_id]) && ($owed_from[$order_id] > (string) $invoice['effective_due'])) {
            $invoices[$key]['reductions'][] = array('date' => (string) $invoice['effective_due'], 'amount' => (int) $invoice['grand_total']);
            $invoices[$key]['reductions'][] = array('date' => $owed_from[$order_id], 'amount' => -(int) $invoice['grand_total']);
        }
    }

    return $invoices;
}

/**
 * The fee as a line of text for a screen: the period, the amount and how
 * many invoices it comes from.
 *
 * @param array $fee  From erp_late_fee_account()
 * @return string
 */
function erp_late_fee_summary_text($fee)
{
    return lang(array('string' => 'Late payment fee {var:1} - {var:2}: {var:3} on {var:4} invoice(s), at {var:5} a month.', 'vars' => array(
        prepare_form_data_for_output($fee['from'], 'date', false),
        prepare_form_data_for_output($fee['to'], 'date', false),
        erp_money_out((int) $fee['total']),
        count($fee['lines']),
        erp_percent_text($fee['rate']),
    )));
}

/**
 * The days before the period that no fee charged, as a line of text for a
 * screen. The rate is named because the period itself may have no line.
 *
 * @param array $fee  From erp_late_fee_account()
 * @return string  '' when nothing is left out
 */
function erp_late_fee_left_out_text($fee)
{
    if (empty($fee['left_out'])) {
        return '';
    }

    return lang(array('string' => 'No late payment fee was charged for {var:1} - {var:2}: at {var:3} a month these days would add {var:4}.', 'vars' => array(
        prepare_form_data_for_output($fee['left_out']['from'], 'date', false),
        prepare_form_data_for_output($fee['left_out']['to'], 'date', false),
        erp_percent_text($fee['rate']),
        erp_money_out((int) $fee['left_out']['total']),
    )));
}

/**
 * What the money the account holds unmatched does to the fee, as a line of
 * text for a screen: how much it took off, and what is held on the last day. Money that
 * took nothing off because it is in another currency than what is overdue is
 * named with that reason, and so is a deposit to be given back, which covers no
 * day.
 *
 * @param array $fee  From erp_late_fee_account()
 * @return string  '' when there is no such money
 */
function erp_late_fee_held_text($fee)
{
    $texts = array();
    $amounts = array();

    foreach ($fee['held'] as $code => $amount) {
        $amounts[] = erp_money_out_currency((int) $amount, (string) $code, false);
    }

    $held = implode(', ', $amounts);

    if ((int) $fee['held_off'] > 0) {
        $texts[] = lang(array('string' => 'Money on the account that is matched to no invoice lowered this fee by {var:1}, in its own currency and from the day it came in.', 'vars' => erp_money_out((int) $fee['held_off'])));

        if ($held !== '') {
            $texts[] = lang(array('string' => 'Held on {var:1}: {var:2}.', 'vars' => array(prepare_form_data_for_output($fee['to'], 'date', false), $held)));
        }
    } elseif ($held !== '') {
        $texts[] = lang(array('string' => 'The account holds {var:1} that is matched to no invoice. It lowers no day of this fee: it came in on the last day counted, is in another currency than what is overdue, or pays an older document of the opening balance.', 'vars' => $held));
    }

    if ((int) $fee['own_debt_off'] > 0) {
        $texts[] = lang(array('string' => 'What you owe this account on due purchase invoices lowered this fee by {var:1}, from the day each was due.', 'vars' => erp_money_out((int) $fee['own_debt_off'])));
    }

    return implode(' ', array_merge($texts, erp_held_deposit_staff_texts((array) ($fee['deposits'] ?? array()))));
}

/**
 * The form behind the late payment fee button. A panel inside another form
 * leaves it out and the screen prints it beside that form: a form inside a
 * form is dropped, and its button sent the form around it.
 *
 * @param int    $account_id
 * @param string $from
 * @param string $as_of
 * @param string $back      'account' or 'reconciliation'
 * @param string $form_id
 * @param string $button    markup inside the form
 * @param string $take_in   Y-m-d, the start the panel's link chose in place of $from, or ''
 * @return string
 */
function erp_late_fee_form($account_id, $from, $as_of, $back, $form_id, $button = '', $take_in = '')
{
    return '<form method="post" action="add_erp_late_fee_invoice.php"' . (($form_id !== '') ? ' id="' . h($form_id) . '"' : ' class="d-inline-flex mb-0"') . '>' . get_token_field()
        . '<input type="hidden" name="account_id" value="' . (int) $account_id . '" />'
        . '<input type="hidden" name="from" value="' . h((string) $from) . '" />'
        . '<input type="hidden" name="as_of" value="' . h((string) $as_of) . '" />'
        . (((string) $take_in !== '') ? '<input type="hidden" name="late_fee_from" value="' . h((string) $take_in) . '" />' : '')
        . '<input type="hidden" name="back" value="' . h(($back === 'reconciliation') ? 'reconciliation' : 'account') . '" />'
        . $button
        . '</form>';
}

/**
 * One line of the late fee panel: the icon keeps to the first line of its
 * text, and the button goes under them where the card is narrow. The id is
 * where the panel's own link comes back to, below the fixed header.
 *
 * @param string $text    markup, escaped
 * @param string $button  markup
 * @return string
 */
function erp_late_fee_panel_row($text, $button = '')
{
    return '<div class="d-flex flex-wrap align-items-center gap-3 small" id="late_fee" style="scroll-margin-top:6rem;">'
        . '<span class="d-flex gap-3"><i class="bi bi-hourglass-split fg-warning" aria-hidden="true"></i><span>' . $text . '</span></span>'
        . $button
        . '</div>';
}

/**
 * The fee line under an account's balance on the account screen and the
 * reconciliation letter screen: what the account has run up, with the
 * button that writes it on a draft; or, when such a draft is waiting, the
 * way to it. Days before the period that no fee charged are named with what
 * they would add and a link that counts from the first of them. Nothing for
 * a supplier, or while the rate is 0.
 *
 * @param array  $account  erp_accounts row
 * @param string $from     Y-m-d, '' for the default
 * @param string $as_of    Y-m-d, '' for today
 * @param string $back     account | reconciliation: where a refusal comes back to
 * @param string $form_id  the id of the form printed elsewhere, for a panel
 *                         that stands inside another form
 * @param string $take_in  Y-m-d, the start the link chose in place of $from, or ''
 * @param string $self_url the screen's own address, unescaped, that the link
 *                         adds its start to; '' for the account screen
 * @return string  HTML, '' for nothing to say
 */
function erp_late_fee_panel($account, $from = '', $as_of = '', $back = 'account', $form_id = '', $take_in = '', $self_url = '')
{
    if (!erp_late_fee_ready() || ((string) $account['kind'] === 'supplier')) {
        return '';
    }

    $draft = erp_late_fee_open_draft((int) $account['id']);

    if ($draft > 0) {
        return erp_late_fee_panel_row(
            h(lang('A late payment fee draft of this account is waiting to be issued.')),
            '<a class="btn btn-sm btn-outline theme-primary" href="edit_erp_invoice_draft.php?id=' . (int) $draft . '">' . h(lang('Open the draft')) . '</a>'
        );
    }

    if (erp_late_fee_settings()['rate'] <= 0) {
        return '';
    }

    $fee = erp_late_fee_account((int) $account['id'], ($take_in !== '') ? $take_in : $from, $as_of);
    $output_left_out = '';

    if ($fee['left_out'] !== null) {
        $link = (($self_url !== '') ? $self_url : 'edit_erp_account.php?id=' . (int) $account['id']) . '&late_fee_from=' . $fee['left_out']['from'] . '#late_fee';
        $output_left_out = h(erp_late_fee_left_out_text($fee))
            . ' <a class="pg-link-body-emphasis" href="' . h($link) . '">'
            . h(lang(array('string' => 'Count from {var:1}', 'vars' => prepare_form_data_for_output($fee['left_out']['from'], 'date', false)))) . '</a>';
    }

    $output_held = (($fee['total'] > 0) || ($fee['held_off'] > 0) || ($fee['own_debt_off'] > 0) || ($output_left_out !== '')) ? h(erp_late_fee_held_text($fee)) : '';

    if ($output_held !== '') {
        $output_held = '<div class="small fg-secondary mt-3">' . $output_held . '</div>';
    }

    if ($fee['total'] <= 0) {
        if ($output_left_out !== '') {
            return erp_late_fee_panel_row($output_left_out) . $output_held;
        }

        return ($output_held !== '') ? erp_late_fee_panel_row(h(lang('There is no late payment fee to charge for this period.'))) . $output_held : '';
    }

    $button = '';

    if (!(defined('USER_ERP_READONLY') && USER_ERP_READONLY)) {
        $press = '<button type="submit"' . (($form_id !== '') ? ' form="' . h($form_id) . '"' : '') . ' class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-receipt" aria-hidden="true"></i>' . h(lang('Late payment fee invoice')) . '</button>';
        $button = ($form_id !== '') ? $press : erp_late_fee_form((int) $account['id'], $from, $as_of, $back, '', $press, $take_in);
    }

    return erp_late_fee_panel_row(h(erp_late_fee_summary_text($fee)), $button)
        . $output_held
        . (($output_left_out !== '') ? '<div class="small fg-secondary mt-3">' . $output_left_out . '</div>' : '');
}

/**
 * Write the fee on a one-line sales invoice draft: today's date, the
 * account's payment term, the store's base currency, the period in the
 * line's description and the invoices it comes from in the notes. The draft
 * remembers the period's last day, which counts once it is issued.
 *
 * @param int    $account_id
 * @param string $from     Y-m-d, '' for the default
 * @param string $as_of    Y-m-d, '' for today
 * @param int    $user_id
 * @return array ['success' => bool, 'invoice_id' => int, 'error' => string,
 *               'created' => bool: false when a waiting draft was found]
 */
function erp_late_fee_draft($account_id, $from, $as_of, $user_id)
{
    $fail = function ($message) {
        return array('success' => false, 'invoice_id' => 0, 'error' => $message, 'created' => false);
    };

    if (!erp_late_fee_ready()) {
        return $fail(lang('Late payment fees come with the software update; run the update to use them.'));
    }

    $account = erp_account((int) $account_id);

    if (!is_array($account)) {
        return $fail(lang('The account could not be found.'));
    }

    // The waiting-draft look and the write run under the account's lock: a
    // button pressed twice wrote two fee drafts, and issuing both charged the
    // same days twice.
    if (!erp_start_lock('late_fee', (int) $account['id'])) {
        return $fail(lang('A late payment fee draft of this account is waiting to be issued.'));
    }

    $made = erp_late_fee_draft_locked($account, $from, $as_of, $user_id, $fail);
    erp_start_unlock('late_fee', (int) $account['id']);

    return $made;
}

/**
 * What the late fee invoice says to the customer: its line and its notes, in
 * the language the account is written to in, dates in that language's form.
 *
 * @param array  $fee       erp_late_fee_account()
 * @param string $language  erp_account_language()
 * @return array ['line' => string, 'notes' => string[]]
 */
function erp_late_fee_invoice_texts($fee, $language)
{
    return erp_outsider_lang($language, function () use ($fee) {
        $notes = array(lang(array('string' => 'Late payment fee at {var:1} a month on what was owed past the due date.', 'vars' => erp_percent_text($fee['rate']))));

        foreach ($fee['lines'] as $line) {
            $notes[] = lang(array('string' => '{var:1} (due {var:2}): {var:3} owed on average for {var:4} day(s), fee {var:5}', 'vars' => array(
                $line['full_number'],
                erp_document_date($line['due_date']),
                erp_money_out($line['average']),
                $line['days'],
                erp_money_out($line['fee']),
            )));
        }

        if ($fee['held_off'] > 0) {
            $notes[] = lang(array('string' => 'Money on the account that is matched to no invoice lowered this fee by {var:1}, in its own currency and from the day it came in.', 'vars' => erp_money_out($fee['held_off'])));
        }

        if ($fee['own_debt_off'] > 0) {
            $notes[] = lang(array('string' => 'What we owe you on your due invoices lowered this fee by {var:1}, from the day each was due.', 'vars' => erp_money_out($fee['own_debt_off'])));
        }

        return array(
            'line'  => lang(array('string' => 'Late payment fee {var:1}', 'vars' => erp_document_date($fee['from']) . ' - ' . erp_document_date($fee['to']))),
            'notes' => $notes,
        );
    });
}

/**
 * erp_late_fee_draft() under the account's lock.
 *
 * @param array    $account
 * @param string   $from
 * @param string   $as_of
 * @param int      $user_id
 * @param callable $fail
 * @return array
 */
function erp_late_fee_draft_locked($account, $from, $as_of, $user_id, $fail)
{
    $open = erp_late_fee_open_draft((int) $account['id']);

    // A call sent at the same moment may have written it while this one
    // waited on the lock: nothing is written, and the caller says so.
    if ($open > 0) {
        return array('success' => true, 'invoice_id' => $open, 'error' => '', 'created' => false);
    }

    $fee = erp_late_fee_account((int) $account['id'], $from, $as_of);

    if ($fee['total'] <= 0) {
        return $fail(lang('There is no late payment fee to charge for this period.'));
    }

    $texts = erp_late_fee_invoice_texts($fee, erp_account_language((int) $account['id']));
    $tax_rate = ($fee['tax_rate'] === null) ? (float) erp_account_zone_rate((int) $account['id']) : (float) $fee['tax_rate'];

    $saved = erp_invoice_draft_save(array(
        'direction' => 'sales',
        'account_id' => (int) $account['id'],
        'issue_date' => date('Y-m-d'),
        'due_date' => '',
        'currency' => erp_base_currency(),
        'series' => erp_invoice_series('sales'),
        'notes' => implode("\n", $texts['notes']),
        'created_by' => (int) $user_id,
        'lines' => array(array(
            'description' => $texts['line'],
            'quantity' => 1,
            'unit_code' => 'C62',
            'unit_price' => (int) $fee['total'],
            'tax_rate' => $tax_rate,
        )),
        'late_fee_through' => $fee['to'],
    ), 0);

    if (empty($saved['success'])) {
        return $fail((string) $saved['error']);
    }

    return array('success' => true, 'invoice_id' => (int) $saved['invoice_id'], 'error' => '', 'created' => true);
}
