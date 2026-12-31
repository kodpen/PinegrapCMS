<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The day an opening balance in lines is booked on: all lines of an account
 * stand on one day, the last one before the books start, and one typed wrong
 * is changed for all of them together. The lines' own dates, due dates and
 * amounts stay, and so do the stamps of the reminders. The record is written
 * by erp_opening_change(); here is what it asks and what it sets.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The lines or receipts a refusal names before it says there are more. */
const ERP_OPENING_LINES_DAY_NAMED = 5;

/**
 * Names in a sentence, the first few of many. Pure.
 *
 * @param string[] $names
 * @return string
 */
function erp_opening_lines_day_names(array $names)
{
    $names = array_values(array_unique($names));

    return implode(', ', array_slice($names, 0, ERP_OPENING_LINES_DAY_NAMED)) . ((count($names) > ERP_OPENING_LINES_DAY_NAMED) ? ', …' : '');
}

/**
 * The receipts and payments that stand on lines.
 *
 * @param array $lines  erp_opening_lines_rows(), at least one
 * @return array  id, full_number and doc_date of each, the oldest first
 */
function erp_opening_lines_day_money(array $lines)
{
    return (array) db_items("SELECT DISTINCT t.doc_id AS id, c.full_number, t.doc_date
        FROM " . pg_erp_settlements_sql('e.opening_txn_id IN (' . implode(',', array_map('intval', array_column($lines, 'id'))) . ')') . " s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id
        LEFT JOIN erp_cash_transactions c ON c.id = t.doc_id
        ORDER BY t.doc_date ASC, t.doc_id ASC");
}

/**
 * Why the lines cannot leave the day they stand on, whichever the new one is.
 *
 * @param array    $lines    ledger rows of the account's lines
 * @param array    $money    erp_opening_lines_day_money()
 * @param string   $foreign  the account's currency where it is not the base
 *                           currency, else ''
 * @param callable $locked   day => refusal
 * @return string  Plain text, '' when they can
 */
function erp_opening_lines_day_held(array $lines, array $money, $foreign, $locked = 'erp_lock_refusal')
{
    foreach (array_unique(array_column($lines, 'doc_date')) as $day) {
        if (($refusal = (string) call_user_func($locked, (string) $day)) !== '') {
            return $refusal;
        }
    }

    // The rate goes with the day, and that of a line with money on it stays.
    return (((string) $foreign === '') || !$money) ? '' : lang(array(
        'string' => 'The lines are in {var:1} and {var:2} is allocated to them, so their exchange rate and their day stay. Remove the allocation on its own screen, then change the day.',
        'vars' => array($foreign, erp_opening_lines_day_names(array_map('erp_receipt_name', $money))),
    ));
}

/**
 * Why the lines cannot be booked on a day.
 *
 * @param array    $lines    ledger rows of the account's lines
 * @param array    $money    erp_opening_lines_day_money()
 * @param string   $day      Y-m-d, the new one
 * @param string   $foreign  erp_opening_lines_day_held()
 * @param callable $locked   day => refusal
 * @return string  Plain text, '' when they can
 */
function erp_opening_lines_day_refusal(array $lines, array $money, $day, $foreign, $locked = 'erp_lock_refusal')
{
    $refusal = erp_opening_lines_day_held($lines, $money, $foreign, $locked);
    $refusal = ($refusal !== '') ? $refusal : (string) call_user_func($locked, (string) $day);

    if ($refusal !== '') {
        return $refusal;
    }

    $after = array_filter($lines, function ($line) use ($day) {
        return ((string) $line['opening_date'] > (string) $day);
    });

    if ($after) {
        return lang(array(
            'string' => 'An old document is not dated after the opening balance: {var:1}. Choose a later day, or correct the date of the line first.',
            'vars' => erp_opening_lines_day_names(array_column($after, 'opening_number')),
        ));
    }

    $before = array_filter($money, function ($receipt) use ($day) {
        return ((string) $receipt['doc_date'] < (string) $day);
    });

    return $before ? lang(array(
        'string' => 'Money on the lines is dated before that day: {var:1}. Choose an earlier day, or remove the allocation on its own screen first.',
        'vars' => erp_opening_lines_day_names(array_map('erp_receipt_name', $before)),
    )) : '';
}

/**
 * The rate a line has on the new day: a recorded one follows the day, one
 * somebody gave stays. Pure.
 *
 * @param array       $line      ledger row
 * @param string      $day       Y-m-d
 * @param array|false $recorded  erp_fx_rate_for() of the line's currency
 * @return array  exchange_rate, exchange_rate_date and exchange_rate_source,
 *                empty when none is recorded for the day
 */
function erp_opening_lines_day_rate(array $line, $day, $recorded)
{
    if (!erp_fx_rate_source_recorded((string) $line['exchange_rate_source'])) {
        return array('exchange_rate' => erp_rate_text($line['exchange_rate']), 'exchange_rate_date' => (string) $day, 'exchange_rate_source' => (string) $line['exchange_rate_source']);
    }

    return !is_array($recorded) ? array() : array(
        'exchange_rate' => erp_rate_text($recorded['rate']),
        'exchange_rate_date' => (string) $recorded['rate_date'],
        'exchange_rate_source' => (string) $recorded['source'],
    );
}

/**
 * Why the lines' rates cannot change although no money is allocated to them:
 * a movement that stands beside them brought the account to zero in its
 * currency, and the exchange difference was written at the rates they have.
 *
 * @param int    $account_id
 * @param string $currency  the account's own, not the base currency
 * @param int[]  $line_ids
 * @return string  Plain text, '' when they can
 */
function erp_opening_lines_day_closed($account_id, $currency, array $line_ids)
{
    $own = erp_fx_positions($account_id, $currency)['own'];

    if (((int) $own['amount'] !== 0) || in_array((int) $own['last_id'], $line_ids, true)) {
        return '';
    }

    $last = (array) db_item("SELECT t.doc_type, t.doc_id AS id, t.description, t.doc_date, c.full_number
        FROM erp_account_transactions t
        LEFT JOIN erp_cash_transactions c ON c.id = t.doc_id AND t.doc_type IN ('collection', 'payment')
        WHERE t.id = '" . (int) $own['last_id'] . "' LIMIT 1");
    $name = in_array((string) ($last['doc_type'] ?? ''), array('collection', 'payment'), true)
        ? erp_receipt_name($last) : trim((string) ($last['description'] ?? ''));

    return lang(array(
        'string' => 'The account came to zero in {var:1} with {var:2}, and its exchange difference was written at the rate the lines have. Cancel that entry first, then change the day.',
        'vars' => array($currency, ($name !== '') ? $name : prepare_form_data_for_output((string) ($last['doc_date'] ?? ''), 'date')),
    ));
}

/**
 * Book all lines of an account on another day, inside the transaction of
 * erp_opening_change(), which holds the account.
 *
 * @param int    $account_id
 * @param string $day      Y-m-d
 * @param bool   $dry_run  Make every check and write nothing
 * @return array  ['error' => plain text, 'field', 'changed' => bool, 'title',
 *                'from' => Y-m-d, 'moves' => line's id => its new rate's
 *                figures, 'currency']
 */
function erp_opening_lines_day_write($account_id, $day, $dry_run)
{
    $lines = erp_opening_lines_rows(" AND t.account_id = '" . (int) $account_id . "'");
    $done = array('error' => '', 'field' => '', 'changed' => false, 'title' => (string) ($lines[0]['title'] ?? ''), 'from' => (string) ($lines[0]['doc_date'] ?? ''), 'moves' => array(), 'currency' => '');

    if (!$lines) {
        return array('error' => lang('This account has no opening balance in lines.')) + $done;
    }

    if (array_unique(array_column($lines, 'doc_date')) === array((string) $day)) {
        return $done;
    }

    $base = erp_base_currency();
    $currency = ((string) $lines[0]['currency'] !== '') ? strtoupper((string) $lines[0]['currency']) : $base;
    $foreign = ($currency !== $base) ? $currency : '';
    $done['currency'] = $currency;
    $refusal = erp_opening_lines_day_refusal($lines, erp_opening_lines_day_money($lines), $day, $foreign);

    if ($refusal !== '') {
        return array('error' => $refusal, 'field' => 'date') + $done;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');

    $recorded = ($foreign !== '') ? erp_fx_rate_for($currency, $day) : false;

    foreach ($lines as $line) {
        $rate = erp_opening_lines_day_rate($line, $day, $recorded);

        if (!$rate) {
            return array('error' => lang(array(
                'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Choose another day, or run Update Exchange Rates first.',
                'vars' => array($currency, prepare_form_data_for_output($day, 'date')),
            )), 'field' => 'date') + $done;
        }

        // A rate that stays leaves the amount in the home currency as it is.
        $rate['amount_base'] = erp_rate_same($line['exchange_rate'], $rate['exchange_rate'])
            ? (int) $line['amount_base'] : erp_home_value((int) $line['amount'], (float) $rate['exchange_rate']);

        if (($refusal = erp_account_opening_refusal((int) $line['amount'], (float) $rate['exchange_rate'])) !== '') {
            return array('error' => $line['opening_number'] . ': ' . $refusal, 'field' => 'date') + $done;
        }

        $done['moves'][(int) $line['id']] = $rate;
    }

    $rates = array_filter($lines, function ($line) use ($done) {
        return !erp_rate_same($line['exchange_rate'], $done['moves'][(int) $line['id']]['exchange_rate']);
    });

    if ($rates && (($refusal = erp_opening_lines_day_closed($account_id, $currency, array_keys($done['moves']))) !== '')) {
        return array('error' => $refusal, 'field' => 'date') + $done;
    }

    foreach ($dry_run ? array() : $done['moves'] as $id => $rate) {
        if (erp_query("UPDATE erp_account_transactions SET
                doc_date = '" . escape((string) $day) . "',
                exchange_rate = '" . escape($rate['exchange_rate']) . "',
                exchange_rate_date = '" . escape($rate['exchange_rate_date']) . "',
                exchange_rate_source = '" . escape($rate['exchange_rate_source']) . "',
                amount_base = '" . (int) $rate['amount_base'] . "'
            WHERE id = '" . (int) $id . "'") === false) {
            return array('error' => erp_db_error()) + $done;
        }
    }

    return array('changed' => true) + $done;
}
