<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - due dates and aging.
 *
 * One place works out how far past its due date an open invoice is, and which
 * age bucket that puts it in. The aging report, the badges on the invoice list
 * and the dashboard cards all read from here, so the three screens can never
 * disagree about what is overdue.
 *
 * Figures are point in time: an invoice is measured as it stood on the as-of
 * date, with only the settlements and returns dated on or before that day
 * taken off it. Asked for today, that is exactly erp_invoice_open_amount();
 * asked for a month end, it reproduces the position of that month end.
 *
 * Base-currency figures are the booked ones (grand_total_base, the
 * settlements' amount_base, the returns' grand_total_base): the same integers
 * the account balances are made of, so the report reconciles with the
 * accounts screen and no new rounding happens here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(__DIR__ . '/own_debt.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

/**
 * The age buckets, in the order they are shown: key => label.
 *
 * @return array
 */
function erp_aging_buckets()
{
    return array(
        'current' => lang('Not yet due'),
        'd1_30' => lang('1-30 days'),
        'd31_60' => lang('31-60 days'),
        'd61_90' => lang('61-90 days'),
        'd90p' => lang('Over 90 days'),
    );
}

/**
 * Whether a bucket key names one of the buckets.
 *
 * @param string $key
 * @return bool
 */
function erp_aging_bucket_valid($key)
{
    return array_key_exists((string) $key, erp_aging_buckets());
}

/**
 * The SQL for an invoice's effective due date.
 *
 * Every writer fills due_date, but the column allows a zero date; a document
 * without a term is treated as due on the day it was issued.
 *
 * @param string $alias  Table alias of erp_invoices in the query
 * @return string
 */
function erp_aging_due_sql($alias = 'i')
{
    return "IF(" . $alias . ".due_date = '0000-00-00', " . $alias . ".issue_date, " . $alias . ".due_date)";
}

/**
 * The as-of date to work from: a valid Y-m-d, or today.
 *
 * @param string $value
 * @return string  Y-m-d
 */
function erp_aging_as_of($value)
{
    // An array (?as_of[]=x) is no date: it wrote "Array to string conversion".
    $value = is_scalar($value) ? trim((string) $value) : '';

    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1
        && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return $value;
    }

    return date('Y-m-d');
}

/**
 * Days an invoice is past due on the as-of date.
 *
 * Positive when the due date has passed, zero on the due date itself, negative
 * while the term still runs. A due date that does not parse reads as due
 * today.
 *
 * @param string $due_date  Y-m-d
 * @param string $as_of     Y-m-d
 * @return int
 */
function erp_aging_days($due_date, $as_of)
{
    $due = date_create((string) $due_date);
    $at = date_create((string) $as_of);

    if (($due === false) || ($at === false)) {
        return 0;
    }

    $diff = $due->diff($at);

    return $diff->invert ? -((int) $diff->days) : (int) $diff->days;
}

/**
 * The bucket a number of days past due falls in.
 *
 * @param int $days  From erp_aging_days()
 * @return string  Bucket key
 */
function erp_aging_bucket($days)
{
    $days = (int) $days;

    if ($days <= 0) {
        return 'current';
    }
    if ($days <= 30) {
        return 'd1_30';
    }
    if ($days <= 60) {
        return 'd31_60';
    }
    if ($days <= 90) {
        return 'd61_90';
    }

    return 'd90p';
}

/**
 * The WHERE clause of the invoices erp_aging_invoices() measures, over the
 * invoices (alias i) and their returns (pg_erp_returns_join_sql(), alias ret).
 *
 * Issued invoices up to the as-of date, of one direction and account when
 * given. Asked for a date that is not in the past, the scan is narrowed to
 * what can still be open: an invoice whose status is open, or one whose
 * status reads paid only because of a settlement or a return dated after the
 * as-of date (a cheque receipt keeps the date written on it, a return takes
 * the date typed on it, and the status counts every settlement and return
 * whatever its date). For an earlier date a paid invoice may still have been
 * open, so nothing is narrowed and the sums decide.
 *
 * @param string   $direction   'sales', 'purchase' or '' for both
 * @param string   $as_of       Y-m-d, already checked by erp_aging_as_of()
 * @param int      $account_id  0 = every account
 * @param string|null $today    Y-m-d; null = today
 * @return string
 */
function erp_aging_where_sql($direction, $as_of, $account_id = 0, $today = null)
{
    $as_of = erp_aging_as_of($as_of);
    $direction = (string) $direction;
    $account_id = (int) $account_id;
    $today = ($today === null) ? date('Y-m-d') : (string) $today;

    $where = "i.doc_type = 'invoice' AND i.status NOT IN ('draft', 'cancelled') AND i.issue_date <= '" . escape($as_of) . "'";

    if (($direction === 'sales') || ($direction === 'purchase')) {
        $where .= " AND i.direction = '" . $direction . "'";
    }
    if ($account_id > 0) {
        $where .= " AND i.account_id = '" . $account_id . "'";
    }
    if ($as_of >= $today) {
        $where .= " AND (i.status IN ('issued', 'partially_paid') OR " . pg_erp_settled_after_sql('i.id', "'" . escape($as_of) . "'")
            . " OR ret.last_return > '" . escape($as_of) . "')";
    }

    return $where;
}

/**
 * What the open part of an invoice comes to in the home currency: its share
 * of the booked total, so it is counted at the rate the invoice was booked
 * at. Read as the booked total less the home figures of the payments, the
 * part still open carried what the rate had done to all the paid ones: seven
 * cents left of 1,000.00 read as hundreds, or as nothing. Pure.
 *
 * @param int $open        still open, minor units of the document's currency
 * @param int $total       the document's total, the same
 * @param int $total_base  the total as booked in the home currency
 * @param int $step        the smallest home unit, 100 in one without decimals
 *                         (erp_home_unit()); a total booked with a fraction
 *                         keeps hundredths
 * @return int
 */
function erp_aging_open_base($open, $total, $total_base, $step)
{
    if (((int) $open <= 0) || ((int) $total <= 0)) {
        return 0;
    }

    if ((int) $open >= (int) $total) {
        return (int) $total_base;
    }

    $step = pg_money_step_kept($step, array((int) $total_base));

    return (int) round((int) $total_base * ((int) $open / (int) $total) / $step) * $step;
}

/**
 * The invoices that were open on the as-of date, aged.
 *
 * Drafts and cancelled documents are never open; return documents are the
 * credit, not the claim. Everything else issued by the date is measured, and
 * only what still had money owing on it is returned. Which invoices are
 * scanned is erp_aging_where_sql().
 *
 * Each row carries: open (document currency, kurus), open_base (the same in
 * the base currency at the booked rate, erp_aging_open_base()), open_ledger
 * (what the ledger still holds of it in the base currency, the payments at
 * their own rates: below zero when they covered more), effective_due, days
 * (past due) and bucket, beside the invoice columns and the live account title. A sales invoice
 * whose order is paid at the door and still on its way
 * (pg_order_cod_on_road_sql()) is never past due: once its due date has passed
 * its days read 0 and on_road 1.
 *
 * @param string $direction  'sales' (receivables), 'purchase' (payables) or '' for both
 * @param string $as_of      Y-m-d
 * @param array  $filters    account_id (int), account_ids (int[]), overdue (bool), on_road (bool:
 *                           only those kept from overdue), overdue_or_on_road (bool: both), due_within
 *                           (int days ahead, 0 = off), bucket (key)
 * @return array
 */
function erp_aging_invoices($direction, $as_of, $filters = array())
{
    $as_of = erp_aging_as_of($as_of);
    $direction = (string) $direction;
    $account_id = (int) ($filters['account_id'] ?? 0);
    $overdue_only = !empty($filters['overdue']);
    $due_within = (int) ($filters['due_within'] ?? 0);
    $bucket = (string) ($filters['bucket'] ?? '');

    $where = erp_aging_where_sql($direction, $as_of, $account_id);
    if (!empty($filters['account_ids'])) {
        $where .= " AND i.account_id IN (" . implode(',', array_map('intval', (array) $filters['account_ids'])) . ")";
    }
    $on_road = pg_order_cod_on_road_sql('i', $as_of);

    $rows = (array) db_items("SELECT i.id, i.direction, i.full_number, i.account_id, i.account_title, i.order_id,
            i.issue_date, i.due_date, i.currency, i.exchange_rate, i.grand_total, i.grand_total_base, i.status,
            " . erp_aging_due_sql('i') . " AS effective_due,
            a.title AS live_account_title,
            " . (($on_road !== '') ? "IF(i.direction = 'sales' AND " . $on_road . ', 1, 0)' : '0') . " AS on_road,
            " . pg_erp_settled_sql('e.invoice_id = i.id', $as_of) . " AS paid_as_of,
            " . pg_erp_settled_sql('e.invoice_id = i.id', $as_of, 'amount_base') . " AS paid_base_as_of,
            COALESCE(ret.returned, 0) AS returned_as_of,
            COALESCE(ret.returned_base, 0) AS returned_base_as_of
        FROM erp_invoices i
        LEFT JOIN erp_accounts a ON a.id = i.account_id
        " . pg_erp_returns_join_sql($as_of) . "
        WHERE " . $where . "
        ORDER BY effective_due ASC, i.id ASC");

    $aged = array();
    $step = erp_home_unit();

    foreach ($rows as $row) {
        $open = (int) $row['grand_total'] - (int) $row['paid_as_of'] - (int) $row['returned_as_of'];

        if ($open <= 0) {
            continue;
        }

        $days = erp_aging_days((string) $row['effective_due'], $as_of);
        $row['on_road'] = (((int) $row['on_road'] === 1) && ($days > 0)) ? 1 : 0;
        if ($row['on_road'] === 1) {
            $days = 0;
        }
        $key = erp_aging_bucket($days);

        if ($overdue_only && ($days <= 0)) {
            continue;
        }
        if (!empty($filters['on_road']) && ($row['on_road'] === 0)) {
            continue;
        }
        if (!empty($filters['overdue_or_on_road']) && ($days <= 0) && ($row['on_road'] === 0)) {
            continue;
        }
        if (($due_within > 0) && (($days > 0) || (-$days > $due_within))) {
            continue;
        }
        if (($bucket !== '') && ($bucket !== $key)) {
            continue;
        }

        $row['open'] = $open;
        $row['open_base'] = erp_aging_open_base($open, (int) $row['grand_total'], (int) $row['grand_total_base'], $step);
        $row['open_ledger'] = (int) $row['grand_total_base'] - (int) $row['paid_base_as_of'] - (int) $row['returned_base_as_of'];
        $row['days'] = $days;
        $row['bucket'] = $key;
        $row['title'] = (trim((string) $row['live_account_title']) !== '')
            ? (string) $row['live_account_title']
            : (string) $row['account_title'];

        $aged[] = $row;
    }

    return $aged;
}

/**
 * Which of these invoices have an order that is paid at the door and still on
 * its way (pg_order_cod_on_road_sql()).
 *
 * @param array  $invoice_ids
 * @param string $day  Y-m-d
 * @return array  invoice id => true
 */
function erp_invoices_on_road($invoice_ids, $day)
{
    $ids = array_filter(array_map('intval', (array) $invoice_ids));
    $on_road = $ids ? pg_order_cod_on_road_sql('i', $day) : '';

    if ($on_road === '') {
        return array();
    }

    return array_fill_keys(array_map('intval', (array) db_values("SELECT i.id FROM erp_invoices i
        WHERE i.id IN (" . implode(',', $ids) . ") AND i.direction = 'sales' AND " . $on_road)), true);
}

/**
 * The quiet line under an overdue figure that names the invoices kept out of
 * it because their order is paid at the door and still on its way, and opens
 * them.
 *
 * @param int $count
 * @param int $account_id  0 = every account
 * @return string  HTML, '' for none
 */
function erp_on_road_line_html($count, $account_id = 0)
{
    if ((int) $count <= 0) {
        return '';
    }

    return '<p class="pg-report-frame-note px-7 py-5 mb-0"><a href="erp_invoices.php?filter=on_road&amp;direction=sales'
        . (((int) $account_id > 0) ? '&amp;account_id=' . (int) $account_id : '') . '">'
        . h(lang(array('string' => '{var:1} cash on delivery invoice{suffix:1} on the road', 'vars' => pg_format_number((int) $count, 0), 'suffix' => ((int) $count === 1) ? '' : 's')))
        . '</a></p>';
}

/**
 * The money that stands on accounts and explains no document, one figure per
 * account and currency: what customers have paid beyond their invoices on the
 * sales side, what the firm has paid suppliers beyond theirs on the purchase
 * side.
 *
 * The amount is erp_open_deposit_credit(), as on the invoice screen
 * (erp_account_open_deposits()), read here for many accounts in one query and
 * for any day. The account's balance does not say
 * it: a customer who owes 4,260 and has left 1,000 has a balance of 3,260.
 * It is what the open documents ask for, less where the ledger stands, so
 * money that covers a debt written without a document (an opening balance)
 * is not free, and neither is money that went back or a cheque that bounced,
 * nor a deposit that is to be given back (held_deposit.php).
 *
 * Currencies are kept apart, as a receipt closes only a document in its own
 * currency (erp_settlement_allocate()).
 *
 * It is the figure of the day asked for: a receipt counts from its own date,
 * so a post-dated cheque is no money before the day it carries.
 *
 * @param array  $open_rows  erp_aging_invoices() of the same day, of BOTH
 *                           directions and not filtered by due date: a sale and
 *                           a purchase of one account stand in one ledger
 * @param string $direction  'sales' or 'purchase'
 * @param string $as_of      Y-m-d
 * @return array  account id => currency => ['amount' => kurus in it,
 *                'amount_base' => kurus at booked rates]; only accounts with an
 *                open document of the direction, and only amounts above zero
 */
function erp_aging_unallocated($open_rows, $direction, $as_of)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

    $ids = array();

    foreach ($open_rows as $row) {
        if (((string) $row['direction'] === (string) $direction) && ((int) $row['account_id'] > 0)) {
            $ids[(int) $row['account_id']] = true;
        }
    }

    if (!$ids) {
        return array();
    }

    return erp_aging_unallocated_fold(
        erp_opening_lines_joined($open_rows, $as_of, array_keys($ids)),
        $direction,
        (array) db_items(erp_aging_unallocated_sql(array_keys($ids), $direction, erp_aging_as_of($as_of))),
        erp_base_currency(),
        erp_fx_enabled()
    );
}

/**
 * The ledger of these accounts as it stood on the day, one row per account,
 * currency and "booked one to one" (erp_fx_money_currency() reads both).
 *
 * position is debit less credit. money and money_base are the entries of the
 * side the money comes from, for the rate it was booked at. An exchange
 * difference is nobody's money. An entry whose document or receipt was
 * cancelled counts with its reversal; an invoice cancelled after the day is
 * left out, as erp_aging_where_sql() leaves the invoice out. Pure.
 *
 * @param int[]  $account_ids
 * @param string $direction  'sales' or 'purchase'
 * @param string $as_of      Y-m-d, already checked
 * @return string
 */
function erp_aging_unallocated_sql($account_ids, $direction, $as_of)
{
    $day = escape($as_of);
    $side = ((string) $direction === 'purchase') ? 'debit' : 'credit';
    $ordinary = erp_held_deposit_ordinary_sql('t');
    $received = "t.direction = '" . $side . "'" . $ordinary . " AND t.kind IN ('collection', 'payment', 'opening')";

    return "SELECT t.account_id, t.currency, (t.exchange_rate = 1) AS at_par,
            SUM(IF(t.direction = 'debit', 1, -1) * " . erp_held_deposit_free_sql('t', $as_of) . ") AS position,
            SUM(IF(" . $received . ", t.amount, 0)) AS money,
            SUM(IF(" . $received . ", t.amount_base, 0)) AS money_base,
            SUM(IF(t.direction = '" . $side . "'" . $ordinary . ", t.amount, 0)) AS side,
            SUM(IF(t.direction = '" . $side . "'" . $ordinary . ", t.amount_base, 0)) AS side_base
        FROM erp_account_transactions t
        WHERE t.account_id IN (" . implode(',', array_map('intval', $account_ids)) . ")
          AND t.doc_date <= '" . $day . "'
          AND t.kind <> 'fx_diff'
          AND NOT (t.kind IN ('invoice', 'return')
              AND EXISTS (SELECT 1 FROM erp_invoices v WHERE v.id = t.doc_id AND v.status = 'cancelled')
              AND EXISTS (SELECT 1 FROM erp_account_transactions c
                  WHERE c.account_id = t.account_id AND c.doc_type = 'cancel' AND c.doc_id = t.doc_id
                    AND c.direction <> t.direction AND c.amount = t.amount AND c.doc_date > '" . $day . "'))
        GROUP BY t.account_id, t.currency, at_par";
}

/**
 * erp_aging_unallocated() without the database. Pure.
 *
 * @param array  $open_rows
 * @param string $direction
 * @param array  $moves  rows of erp_aging_unallocated_sql()
 * @param string $base   erp_base_currency()
 * @param bool   $fx_on  erp_fx_enabled()
 * @return array
 */
function erp_aging_unallocated_fold($open_rows, $direction, $moves, $base, $fx_on)
{
    $sums = array();
    $money = array();

    foreach ($moves as $move) {
        $account_id = (int) $move['account_id'];
        $code = erp_fx_money_currency(array('currency' => $move['currency'], 'exchange_rate' => ((int) $move['at_par'] === 1) ? 1 : 0), $fx_on);
        $code = ($code === '') ? $base : $code;

        if (!isset($sums[$account_id][$code])) {
            $sums[$account_id][$code] = array('position' => 0, 'sales' => 0, 'purchase' => 0);
        }
        $sums[$account_id][$code]['position'] += (int) $move['position'];

        foreach (array('money', 'money_base', 'side', 'side_base') as $key) {
            $money[$account_id][$code][$key] = ($money[$account_id][$code][$key] ?? 0) + (int) $move[$key];
        }
    }

    foreach ($open_rows as $row) {
        $account_id = (int) $row['account_id'];
        $code = erp_fx_money_currency($row, $fx_on);
        $code = ($code === '') ? $base : $code;

        if (isset($sums[$account_id][$code])) {
            $sums[$account_id][$code][((string) $row['direction'] === 'purchase') ? 'purchase' : 'sales'] += (int) $row['open'];
        }
    }

    $result = array();
    // An average rate leaves a part of a yen; the base has none.
    $step = pg_currency_minor_step($base);

    foreach ($sums as $account_id => $currencies) {
        foreach ($currencies as $code => $sum) {
            $amount = erp_open_deposit_credit($sum['position'], $sum['sales'], $sum['purchase'], (string) $direction !== 'purchase');

            if ($amount <= 0) {
                continue;
            }

            // The average rate the money was booked at. A credit that is no
            // receipt (a return of a paid invoice) takes the side's own.
            $rates = $money[$account_id][$code];
            $of = ($rates['money'] > 0) ? array($rates['money'], $rates['money_base']) : array($rates['side'], $rates['side_base']);

            $result[$account_id][$code] = array(
                'amount' => $amount,
                'amount_base' => (($code === $base) || ($of[0] <= 0)) ? $amount : erp_to_step($amount, $of[1] / $of[0], $step),
            );
        }
    }

    return $result;
}

/**
 * The aging report of one side: its open invoices and the open lines of
 * opening balances folded per account, with the money each of those accounts
 * holds unallocated.
 *
 * @param string $direction   'sales' or 'purchase'
 * @param string $as_of       Y-m-d
 * @param int    $account_id  0 = every account
 * @return array  erp_aging_by_account(), each account with its 'label'
 *                (erp_aging_labelled())
 */
function erp_aging_report($direction, $as_of, $account_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

    $all = erp_opening_lines_joined(erp_aging_invoices('', $as_of, array('account_id' => (int) $account_id)), $as_of,
        ((int) $account_id > 0) ? array((int) $account_id) : null);
    $rows = array();

    foreach ($all as $row) {
        if ((string) $row['direction'] === (string) $direction) {
            $rows[] = $row;
        }
    }

    $folded = erp_aging_by_account($rows, erp_aging_unallocated($all, $direction, $as_of),
        erp_held_deposit_sums(erp_held_deposit_rows(array_column($rows, 'account_id'), $direction, erp_aging_as_of($as_of))),
        ((string) $direction === 'sales') ? erp_own_debt($all, $as_of) : array(),
        ((string) $direction === 'sales') ? erp_aging_unexplained($all, $as_of) : array());
    $folded['accounts'] = erp_aging_labelled($folded['accounts']);

    return $folded;
}

/**
 * What customers with an open invoice owe beyond their invoices: money given
 * back to one whose own payment was taken back later. It is no document and
 * has no due date, so it is named beside the account and never aged.
 *
 * @param array  $all    erp_aging_invoices() of the day, both directions, with
 *                       the open lines of opening balances
 * @param string $as_of  Y-m-d
 * @return array  account id => kurus in the base currency
 */
function erp_aging_unexplained($all, $as_of)
{
    $sales = array_values(array_filter($all, function ($row) {
        return ((string) $row['direction'] === 'sales') && ((int) $row['account_id'] > 0);
    }));

    if (!$sales) {
        return array();
    }

    $ids = array_values(array_unique(array_map('intval', array_column($sales, 'account_id'))));

    // The money given out is on the side a purchase's money comes from. What
    // the firm owes the account on purchases is left out of the rows, so the
    // figure is what the balance has beyond the sales invoices alone.
    $beyond = erp_aging_unallocated_fold($sales, 'purchase',
        (array) db_items(erp_aging_unallocated_sql($ids, 'purchase', erp_aging_as_of($as_of))),
        erp_base_currency(), erp_fx_enabled());

    if (!$beyond) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');

    return erp_aging_unexplained_fold($beyond, erp_openings_left('sales', $as_of, (count($ids) === 1) ? $ids[0] : 0, $all)['accounts']);
}

/**
 * erp_aging_unexplained() without the database: an opening balance in one
 * amount explains its own part, which the report names in a note. Pure.
 *
 * @param array $beyond    account id => currency => amount, amount_base
 * @param array $openings  erp_openings_left()['accounts']
 * @return array  account id => kurus in the base currency, above zero
 */
function erp_aging_unexplained_fold($beyond, $openings)
{
    $result = array();

    foreach ($beyond as $account_id => $currencies) {
        $sum = 0;

        foreach ($currencies as $code => $money) {
            $opening = $openings[$account_id] ?? array();
            $explained = ((string) ($opening['currency'] ?? '') === (string) $code) ? (int) $opening['left'] : 0;

            // The whole of it explained leaves nothing, whatever the rates.
            if ((int) $money['amount'] > $explained) {
                $sum += ($explained > 0) ? max(0, (int) $money['amount_base'] - (int) $opening['amount']) : (int) $money['amount_base'];
            }
        }

        if ($sum > 0) {
            $result[(int) $account_id] = $sum;
        }
    }

    return $result;
}

/**
 * The accounts of a report with the name each is shown by: its title, and
 * for two of them with one name which is which, in the words of the forms'
 * account lists (erp_account_list_labels()).
 *
 * @param array $accounts  erp_aging_by_account()['accounts'], or a part of it
 * @return array  the same, each with 'label' (plain text)
 */
function erp_aging_labelled($accounts)
{
    $labels = erp_account_list_labels($accounts);
    $shared = array();

    foreach ($accounts as $account_id => $account) {
        if ($labels[$account_id] !== $account['title']) {
            $shared[] = (int) $account_id;
        }
    }

    // Read for the names that repeat alone: most reports have none.
    if ($shared) {
        $details = $accounts;

        foreach ((array) db_items("SELECT id, tax_number, city FROM erp_accounts WHERE id IN (" . implode(',', $shared) . ")") as $row) {
            $details[(int) $row['id']] += array('tax_number' => $row['tax_number'], 'city' => $row['city']);
        }

        $labels = erp_account_list_labels($details);
    }

    foreach ($labels as $account_id => $label) {
        $accounts[$account_id]['label'] = $label;
    }

    return $accounts;
}

/**
 * Aged rows folded into one line per account.
 *
 * The unallocated money stands beside the total and is never taken off it.
 *
 * @param array $rows         From erp_aging_invoices()
 * @param array $unallocated  From erp_aging_unallocated()
 * @param array $deposits     From erp_held_deposit_sums(): money to be given
 *                            back, which covers nothing
 * @param array $own          From erp_own_debt(): what the firm owes them on due
 *                            invoices
 * @param array $unexplained  From erp_aging_unexplained()
 * @return array  ['accounts' => [account_id => [id, title, count, lines (how
 *                many of them are lines of its opening balance), oldest_days,
 *                buckets => [key => kurus], total, unallocated (base currency),
 *                unallocated_in (currency => kurus), held_deposit (base
 *                currency), held_deposit_in (currency => kurus), own_debt (base
 *                currency), own_debt_in (currency => erp_own_debt()'s),
 *                unexplained (base currency: owed beyond the invoices)]],
 *                'totals' => [buckets, total, count, unallocated, held_deposit, own_debt, unexplained, on_road (how many are
 *                kept from overdue)]]
 */
function erp_aging_by_account($rows, $unallocated = array(), $deposits = array(), $own = array(), $unexplained = array())
{
    $empty = array_fill_keys(array_keys(erp_aging_buckets()), 0);
    $accounts = array();
    $totals = array('buckets' => $empty, 'total' => 0, 'count' => 0, 'unallocated' => 0, 'held_deposit' => 0, 'own_debt' => 0, 'unexplained' => 0, 'on_road' => 0);

    foreach ($rows as $row) {
        $account_id = (int) $row['account_id'];

        if (!isset($accounts[$account_id])) {
            $accounts[$account_id] = array(
                'id' => $account_id,
                'title' => (string) $row['title'],
                'count' => 0,
                'lines' => 0,
                'oldest_days' => 0,
                'buckets' => $empty,
                'total' => 0,
                'unallocated' => 0,
                'unallocated_in' => array(),
                'held_deposit' => 0,
                'held_deposit_in' => array(),
                'own_debt' => 0,
                'own_debt_in' => $own[$account_id] ?? array(),
                'unexplained' => (int) ($unexplained[$account_id] ?? 0),
            );
            $totals['unexplained'] += $accounts[$account_id]['unexplained'];

            foreach (($own[$account_id] ?? array()) as $debt) {
                $accounts[$account_id]['own_debt'] += (int) $debt['amount_base'];
                $totals['own_debt'] += (int) $debt['amount_base'];
            }

            foreach (($unallocated[$account_id] ?? array()) as $code => $money) {
                $accounts[$account_id]['unallocated'] += (int) $money['amount_base'];
                $accounts[$account_id]['unallocated_in'][$code] = (int) $money['amount'];
                $totals['unallocated'] += (int) $money['amount_base'];
            }

            foreach (($deposits[$account_id] ?? array()) as $code => $money) {
                $accounts[$account_id]['held_deposit'] += (int) $money['amount_base'];
                $accounts[$account_id]['held_deposit_in'][$code] = (int) $money['amount'];
                $totals['held_deposit'] += (int) $money['amount_base'];
            }
        }

        $base = (int) $row['open_base'];
        $key = (string) $row['bucket'];

        $accounts[$account_id]['buckets'][$key] += $base;
        $accounts[$account_id]['total'] += $base;
        $accounts[$account_id]['count']++;
        $accounts[$account_id]['lines'] += ((int) ($row['opening_txn_id'] ?? 0) > 0) ? 1 : 0;
        if ((int) $row['days'] > $accounts[$account_id]['oldest_days']) {
            $accounts[$account_id]['oldest_days'] = (int) $row['days'];
        }

        $totals['buckets'][$key] += $base;
        $totals['total'] += $base;
        $totals['count']++;
        $totals['on_road'] += !empty($row['on_road']) ? 1 : 0;
    }

    // Largest claim first; the same total keeps the order the rows came in.
    uasort($accounts, function ($a, $b) {
        if ($a['total'] === $b['total']) {
            return 0;
        }
        return ($a['total'] > $b['total']) ? -1 : 1;
    });

    return array('accounts' => $accounts, 'totals' => $totals);
}

/**
 * The figures the dashboard cards show for one direction.
 *
 * @param string $direction  'sales' or 'purchase'
 * @param string $as_of      Y-m-d
 * @param int    $top        How many overdue accounts to list
 * @param array|null $all    erp_aging_invoices('', $as_of), for a caller that asks for both
 *                           directions; null reads them
 * @return array  erp_aging_summary_fold()
 */
function erp_aging_summary($direction, $as_of, $top = 5, $all = null)
{
    // Both directions: a sale and a purchase of one account stand in one
    // ledger, which says what money is unallocated.
    if ($all === null) {
        $all = erp_aging_invoices('', $as_of);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
    $all = erp_opening_lines_joined($all, $as_of);

    $account_ids = array_column(array_filter($all, function ($row) use ($direction) {
        return ((string) $row['direction'] === (string) $direction) && ((int) $row['days'] > 0);
    }), 'account_id');

    return erp_aging_summary_fold($all, erp_aging_unallocated($all, $direction, $as_of), $direction, $top,
        erp_held_deposit_sums(erp_held_deposit_rows($account_ids, $direction, $as_of)),
        ((string) $direction === 'sales') ? erp_own_debt($all, $as_of) : array());
}

/**
 * erp_aging_summary() without the database. Pure.
 *
 * Each overdue account carries the money it holds unallocated, beside its
 * total and never taken off it: a customer who paid without the receipt being
 * matched is not read as one who did not pay. A deposit it has left stands in a
 * figure of its own, as it covers nothing.
 *
 * @param array  $all          From erp_aging_invoices(), both directions
 * @param array  $unallocated  From erp_aging_unallocated()
 * @param string $direction    'sales' or 'purchase'
 * @param int    $top          How many overdue accounts to list
 * @param array  $deposits     From erp_held_deposit_sums()
 * @param array  $own          From erp_own_debt()
 * @return array  total_base, count, overdue_count, overdue_base, due_soon_count,
 *                due_soon_base, on_road_count (kept from overdue), buckets (key => kurus), top (account lines)
 */
function erp_aging_summary_fold($all, $unallocated, $direction, $top, $deposits = array(), $own = array())
{
    $rows = array();

    foreach ($all as $row) {
        if ((string) $row['direction'] === (string) $direction) {
            $rows[] = $row;
        }
    }

    $folded = erp_aging_by_account($rows);

    $summary = array(
        'total_base' => (int) $folded['totals']['total'],
        'count' => (int) $folded['totals']['count'],
        'overdue_count' => 0,
        'overdue_base' => 0,
        'due_soon_count' => 0,
        'due_soon_base' => 0,
        'on_road_count' => (int) $folded['totals']['on_road'],
        'buckets' => $folded['totals']['buckets'],
        'top' => array(),
    );

    $overdue = array();

    foreach ($rows as $row) {
        $days = (int) $row['days'];

        if ($days > 0) {
            $summary['overdue_count']++;
            $summary['overdue_base'] += (int) $row['open_base'];
            $overdue[] = $row;
        } elseif (-$days <= 7) {
            $summary['due_soon_count']++;
            $summary['due_soon_base'] += (int) $row['open_base'];
        }
    }

    $summary['top'] = array_slice(erp_aging_by_account($overdue, $unallocated, $deposits, $own)['accounts'], 0, (int) $top, true);

    return $summary;
}

/**
 * Whether a till's balance can be added into a base-currency total.
 *
 * With foreign currency off every till is in the base currency. With it on,
 * the stored currency is read through erp_transfer_till_currency(): a till
 * made before foreign currency has a blank currency and holds the base
 * currency, so it is added in like a till that names it.
 *
 * @param string $stored  erp_cash_accounts.currency
 * @param string $base    erp_base_currency()
 * @param bool   $fx      erp_fx_enabled()
 * @return bool
 */
function erp_till_in_base($stored, $base, $fx)
{
    if (!$fx) {
        return true;
    }

    $base = strtoupper(trim((string) $base));

    return erp_transfer_till_currency($stored, $base) === $base;
}

/**
 * What the tills hold, in the base currency.
 *
 * A till kept in another currency is listed but not added in, as the cash
 * screen does: a total only means something in one currency. A till with no
 * stored currency is in the base currency (erp_till_in_base()).
 *
 * @return array  ['total' => kurus, 'tills' => rows added in, 'foreign' => rows left out]
 */
function erp_aging_cash_total()
{
    $tills = (array) db_items("SELECT id, name, kind, currency, balance FROM erp_cash_accounts
        WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");

    return erp_aging_cash_split($tills, erp_base_currency(), erp_fx_enabled());
}

/**
 * Splits tills into those added into the base-currency total and those left
 * out.
 *
 * @param array  $tills  Rows with currency and balance
 * @param string $base   erp_base_currency()
 * @param bool   $fx     erp_fx_enabled()
 * @return array  ['total' => kurus, 'tills' => rows added in, 'foreign' => rows left out]
 */
function erp_aging_cash_split(array $tills, $base, $fx)
{
    $result = array('total' => 0, 'tills' => array(), 'foreign' => array());

    foreach ($tills as $till) {
        if (erp_till_in_base($till['currency'], $base, $fx)) {
            $result['total'] += (int) $till['balance'];
            $result['tills'][] = $till;
        } else {
            $result['foreign'][] = $till;
        }
    }

    return $result;
}

/**
 * The aging table as CSV columns and rows.
 *
 * Amounts are written the way the generic invoice export writes them, so a
 * spreadsheet reads both files the same way.
 *
 * @param array $folded  From erp_aging_report()
 * @return array  ['columns' => [...], 'rows' => [[...], ...]]
 */
function erp_aging_csv($folded)
{
    $profile = erp_export_profile('csv_invoices');
    $buckets = erp_aging_buckets();

    $columns = array_merge(array(lang('Account'), lang('Documents')), array_values($buckets), array(lang('Total'), lang('Unallocated'), lang('Deposits held'), lang('We owe, due'), lang('Owed beyond invoices')));
    $rows = array();

    foreach ($folded['accounts'] as $account) {
        // The name can come from a storefront billing name: kept as text
        // in a spreadsheet. Amounts are not guarded, they can be negative.
        $row = array(pg_csv_formula_guard($account['label']), (int) $account['count']);
        foreach (array_keys($buckets) as $key) {
            $row[] = erp_export_amount($account['buckets'][$key], $profile);
        }
        $row[] = erp_export_amount($account['total'], $profile);
        $row[] = erp_export_amount($account['unallocated'], $profile);
        $row[] = erp_export_amount($account['held_deposit'], $profile);
        $row[] = erp_export_amount($account['own_debt'], $profile);
        $row[] = erp_export_amount($account['unexplained'], $profile);
        $rows[] = $row;
    }

    $row = array(lang('Total'), (int) $folded['totals']['count']);
    foreach (array_keys($buckets) as $key) {
        $row[] = erp_export_amount($folded['totals']['buckets'][$key], $profile);
    }
    $row[] = erp_export_amount($folded['totals']['total'], $profile);
    $row[] = erp_export_amount($folded['totals']['unallocated'], $profile);
    $row[] = erp_export_amount($folded['totals']['held_deposit'], $profile);
    $row[] = erp_export_amount($folded['totals']['own_debt'], $profile);
    $row[] = erp_export_amount($folded['totals']['unexplained'], $profile);
    $rows[] = $row;

    return array('columns' => $columns, 'rows' => $rows);
}
