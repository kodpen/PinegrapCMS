<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The correction of an opening balance: Accounts, Opening balances, Entered
 * (erp_accounts.php?view=openings&entered=1) lists the entries that were
 * booked, and one of them (&change=<account>) has its amount, date and side
 * changed. The entry itself is rewritten, with no second movement beside it:
 * nothing was owed twice, a figure was typed wrong. What it said before stands
 * in the log.
 *
 * It changes only while no money covers any of it and while both its old and
 * its new day lie outside the locked period.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines_day.php');

/**
 * The opening entry of an account: the one in one amount, or one of its
 * lines.
 *
 * @param int  $account_id
 * @param bool $for_update  Hold the row until the transaction ends
 * @param int  $line_id     The line's ledger row, 0 for the one amount
 * @return array  Ledger row with the account's title, or empty
 */
function erp_opening_entry($account_id, $for_update = false, $line_id = 0)
{
    $lines = erp_opening_lines_ready();
    $row = db_item("SELECT t.id, t.account_id, t.doc_date, t.direction, t.amount, t.currency, t.exchange_rate,
            t.exchange_rate_date, t.exchange_rate_source, t.amount_base, a.title" . ($lines ? ', t.opening_number, t.opening_date, t.opening_due_date' : '') . "
        FROM erp_account_transactions t
        INNER JOIN erp_accounts a ON a.id = t.account_id
        WHERE t.account_id = '" . (int) $account_id . "' AND t.kind = 'opening'" . erp_opening_lines_sql('t', (int) $line_id > 0, $lines)
            . (((int) $line_id > 0) ? " AND t.id = '" . (int) $line_id . "'" : '') . "
        ORDER BY t.id ASC LIMIT 1" . ($for_update ? ' FOR UPDATE' : ''));

    return is_array($row) ? $row : array();
}

/**
 * Why an account has no opening balance in one amount to correct.
 *
 * @param int $account_id
 * @return string
 */
function erp_opening_none_text($account_id)
{
    return erp_opening_lines_rows(" AND t.account_id = '" . (int) $account_id . "'")
        ? lang('This account\'s opening balance is entered in lines. Correct the line on the Opening balances screen, under Entered.')
        : lang('This account has no opening balance yet.');
}

/**
 * Whether an opening entry is a line, which always has a due date. Pure.
 *
 * @param array $entry  erp_opening_entry()
 * @return bool
 */
function erp_opening_is_line(array $entry)
{
    return ((string) ($entry['opening_due_date'] ?? '') > '0000-00-00');
}

/**
 * How much of an opening amount is spoken for. Pure.
 *
 * No record ties a receipt to an opening balance. Money no document has taken
 * covers it, so what is covered is the part the account's position no longer
 * holds beside its open documents.
 *
 * @param int $amount  Of the opening, never negative
 * @param int $held    What the position holds beside the open documents, on
 *                     the opening's side (erp_open_deposit_credit())
 * @return int
 */
function erp_opening_change_covered($amount, $held)
{
    return max(0, (int) $amount - max(0, (int) $held));
}

/**
 * Why an opening balance some money covers cannot change: what covers it and
 * what to do first.
 *
 * @param int      $covered   erp_opening_change_covered()
 * @param string   $currency
 * @param string[] $names     The receipts it stands on
 * @param callable $money     erp_money_out_currency()
 * @param bool     $line      A line, whose money is allocated to it by hand
 * @return string  Plain text, '' when nothing covers it
 */
function erp_opening_change_covered_text($covered, $currency, array $names, $money = 'erp_money_out_currency', $line = false)
{
    if ((int) $covered <= 0) {
        return '';
    }

    $amount = call_user_func($money, (int) $covered, $currency);

    if ($line) {
        return lang(array(
            'string' => '{var:1} of this line is paid by {var:2}. Remove that allocation on its own screen, then change the line.',
            'vars' => array($amount, implode(', ', $names)),
        ));
    }

    return $names
        ? lang(array(
            'string' => '{var:1} of this opening balance is already covered by {var:2}. Allocate that money to an invoice or cancel it, then change the opening balance.',
            'vars' => array($amount, implode(', ', $names)),
        ))
        : lang(array(
            'string' => '{var:1} of this opening balance is already covered by another entry of the account, so it cannot be changed. The account\'s statement shows the entry.',
            'vars' => $amount,
        ));
}

/**
 * erp_opening_change_covered_text() of an entry as the books stand now.
 *
 * @param array $entry  erp_opening_entry()
 * @return string
 */
function erp_opening_change_covered_refusal(array $entry)
{
    $amount = (int) $entry['amount'];

    if ($amount === 0) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/open_deposits.php');

    $account_id = (int) $entry['account_id'];
    $currency = erp_fx_money_currency($entry);
    $currency = ($currency === '') ? erp_base_currency() : $currency;
    $owes_us = ((string) $entry['direction'] === 'debit');

    // Money is put on a line by its number, so what covers it is written down.
    if (erp_opening_is_line($entry)) {
        $on = (array) db_items("SELECT c.id, c.full_number, s.amount
            FROM " . pg_erp_settlements_sql("e.opening_txn_id = '" . (int) $entry['id'] . "'") . " s
            INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id
            INNER JOIN erp_cash_transactions c ON c.id = t.doc_id
            ORDER BY s.doc_date ASC, s.id ASC");

        return erp_opening_change_covered_text((int) array_sum(array_column($on, 'amount')), $currency, array_map('erp_receipt_name', $on), 'erp_money_out_currency', true);
    }

    // The other side would call this position its money with the shop.
    $held = erp_account_open_deposits($account_id, $currency, !$owes_us);
    $covered = erp_opening_change_covered($amount, $held['total']);

    if ($covered === 0) {
        return '';
    }

    $rows = erp_open_deposit_rows($account_id, $currency);
    $rows = $owes_us
        ? erp_open_deposit_pick($rows['collection'], $rows['payment'], $covered)
        : erp_open_deposit_pick($rows['payment'], $rows['collection'], $covered);
    $names = array();

    if ($rows) {
        $ids = array_map('intval', array_column(array_slice($rows, 0, ERP_OPEN_DEPOSITS_SHOWN), 'id'));

        foreach ((array) db_items("SELECT c.id, c.full_number
            FROM erp_account_transactions t
            INNER JOIN erp_cash_transactions c ON c.id = t.doc_id
            WHERE t.id IN (" . implode(',', $ids) . ")
            ORDER BY c.doc_date ASC, c.id ASC") as $receipt) {
            $names[] = erp_receipt_name($receipt);
        }

        if (count($rows) > count($ids)) {
            $names[] = '…';
        }
    }

    return erp_opening_change_covered_text($covered, $currency, $names);
}

/**
 * Why the period lock keeps an opening balance as it is: its old and its new
 * day must both be open.
 *
 * @param string   $old     Y-m-d
 * @param string   $new     Y-m-d
 * @param callable $locked  day => refusal
 * @return string  Plain text, '' when both are open
 */
function erp_opening_change_lock_refusal($old, $new, $locked = 'erp_lock_refusal')
{
    $refusal = (string) call_user_func($locked, (string) $old);

    return ($refusal !== '') ? $refusal : (string) call_user_func($locked, (string) $new);
}

/**
 * What the form's boxes make of the entry. Pure with $rate_for.
 *
 * @param array    $typed     side, amount, rate as typed; date is Y-m-d
 * @param array    $entry     erp_opening_entry()
 * @param string   $base      The base currency
 * @param callable $rate_for  erp_fx_rate_for()
 * @return array  ['new' => amount (signed), doc_date, exchange_rate,
 *                exchange_rate_date, exchange_rate_source; or 'error' =>
 *                [field, message]]
 */
function erp_opening_change_read(array $typed, array $entry, $base, $rate_for)
{
    $text = function ($key) use ($typed) {
        return is_scalar($typed[$key] ?? null) ? trim((string) $typed[$key]) : '';
    };
    $wrong = function ($field, $message) {
        return array('error' => array('field' => $field, 'message' => $message));
    };
    $currency = ((string) $entry['currency'] !== '') ? (string) $entry['currency'] : (string) $base;
    $date = $text('date');

    if (($text('amount') === '') || !erp_amount_text_valid($text('amount')) || (erp_kurus($text('amount'), $currency) < 0)) {
        return $wrong('amount', lang('Please enter a valid amount.'));
    }

    $amount = erp_kurus($text('amount'), $currency);

    if (($refusal = pg_money_fraction_refusal(lang('Amount'), $amount, $currency, null, $text('amount'))) !== '') {
        return $wrong('amount', $refusal);
    }

    $rate = array('rate' => 1.0, 'rate_date' => $date, 'source' => 'base');

    if ($currency !== (string) $base) {
        if (($text('rate') !== '') && !erp_fx_rate_typed_ok($text('rate'))) {
            return $wrong('rate', lang('Enter the exchange rate as a number.'));
        }

        // A recorded rate follows the day, one typed by hand stays.
        $rate = erp_fx_rate_pick(erp_fx_rate_in($text('rate')), $rate_for($currency, $date), $date,
            array('rate' => $entry['exchange_rate'], 'source' => $entry['exchange_rate_source']));

        if ($rate['missing']) {
            return $wrong('rate', erp_openings_rate('', false, $currency, $date)['error']);
        }
    }

    if (($refusal = erp_account_opening_refusal($amount, (float) $rate['rate'])) !== '') {
        return $wrong('amount', $refusal);
    }

    return array('new' => array(
        'amount' => ($text('side') === 'credit') ? -$amount : $amount,
        'doc_date' => $date,
        'exchange_rate' => $rate['rate'],
        'exchange_rate_date' => $rate['rate_date'],
        'exchange_rate_source' => $rate['source'],
    ));
}

/**
 * The recorded rate an entry in another currency was probably meant to be
 * booked at: it stands at 1 and nothing says where the rate came from. An
 * entry of an old version can look the same with its amount in the store's
 * own currency, so this is for a person to look at. Pure with $rate_for.
 *
 * @param array    $entry     currency, exchange_rate, exchange_rate_source, doc_date, amount
 * @param string   $base      The base currency
 * @param callable $rate_for  erp_fx_rate_for()
 * @return float  0 when there is nothing to look at
 */
function erp_opening_change_rate_doubt(array $entry, $base, $rate_for = 'erp_fx_rate_for')
{
    if (in_array((string) $entry['currency'], array('', (string) $base), true) || ((int) $entry['amount'] === 0)
        || ((string) $entry['exchange_rate_source'] !== '') || !erp_rate_same($entry['exchange_rate'], 1)) {
        return 0.0;
    }

    $recorded = call_user_func($rate_for, (string) $entry['currency'], (string) $entry['doc_date']);

    return (is_array($recorded) && !erp_rate_same($recorded['rate'], 1)) ? (float) $recorded['rate'] : 0.0;
}

/**
 * erp_opening_change_rate_doubt() as a sentence under the entry.
 *
 * @param float  $rate      0 for none
 * @param string $currency
 * @return string  HTML
 */
function erp_opening_change_rate_doubt_html($rate, $currency)
{
    return ((float) $rate <= 0) ? '' : '<div class="pg-text-meta fg-emphasis-warning">' . h(lang(array(
        'string' => 'Booked at a rate of 1. The recorded rate of its day is {var:1}: if the amount is in {var:2}, change it and leave the rate empty.',
        'vars' => array(erp_fx_rate_text($rate), $currency),
    ))) . '</div>';
}

/**
 * An opening entry as the log writes it: day, side, amount and, in another
 * currency, the rate; of a line its number and its two dates too.
 *
 * @param array    $entry  erp_opening_entry() shape
 * @param callable $money  erp_money_out_currency()
 * @return string  Plain text
 */
function erp_opening_change_log_words(array $entry, $money = 'erp_money_out_currency')
{
    $currency = ((string) $entry['currency'] !== '') ? (string) $entry['currency'] : erp_base_currency();

    return (erp_opening_is_line($entry)
            ? $entry['opening_number'] . ' · ' . $entry['opening_date'] . ' · ' . $entry['opening_due_date']
            : (string) $entry['doc_date']) . ' · '
        . (((string) $entry['direction'] === 'credit') ? lang('you owe') : lang('owes you')) . ' '
        . call_user_func($money, (int) $entry['amount'], $currency)
        . (($currency !== erp_base_currency()) ? ' · ' . erp_fx_rate_text($entry['exchange_rate']) : '');
}

/**
 * The name the log keeps beside a change: the person signed in, or through
 * the API the owner of the application.
 *
 * @param int $user_id
 * @return string
 */
function erp_opening_change_who($user_id)
{
    $name = (string) ($_SESSION['sessionusername'] ?? '');

    return ($name !== '') ? $name : (string) db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $user_id . "' LIMIT 1");
}

/**
 * Change an account's opening balance, for the screen and the API alike.
 *
 * The account is locked first, as every posting locks it, so money that comes
 * in meanwhile waits and is counted by whichever comes second.
 *
 * @param int   $account_id
 * @param array $new      erp_opening_change_read()['new']; for a line its
 *                        line_id, number, date and due_date too, and its day
 *                        and rate stay the entry's; for the day of all lines
 *                        together all_lines => true and doc_date alone
 * @param int   $user_id
 * @param bool  $dry_run  Make every check and write nothing
 * @return array ['error' => plain text, '' when done, 'field' => 'date' where
 *               the day is what is wrong, 'changed' => bool]
 */
function erp_opening_change($account_id, array $new, $user_id, $dry_run = false)
{
    $account_id = (int) $account_id;
    $fail = function ($error, $field = '') {
        erp_tx_rollback();

        return array('error' => (string) $error, 'field' => $field, 'changed' => false);
    };

    if (!erp_tx_begin()) {
        return array('error' => erp_tx_error(), 'field' => '', 'changed' => false);
    }

    if (!erp_lock_rows('erp_accounts', array($account_id))) {
        return $fail(erp_db_error());
    }

    // For the commit, which looks where the account ended (erp_tx_commit()).
    $moved = function ($id, $currency, $day) use ($account_id, $user_id) {
        $GLOBALS['_erp_tx_moves'][$account_id][(int) $id] = array(
            'currency' => $currency,
            'kind' => 'opening',
            'doc_type' => '',
            'doc_id' => 0,
            'reverses' => 0,
            'doc_date' => $day,
            'created_by' => (int) $user_id,
        );
    };

    if (!empty($new['all_lines'])) {
        $day = (string) $new['doc_date'];
        $done = erp_opening_lines_day_write($account_id, $day, $dry_run);

        if ($done['error'] !== '') {
            return $fail($done['error'], $done['field']);
        }

        if ($dry_run || !$done['changed']) {
            erp_tx_rollback();

            return array('error' => '', 'field' => '', 'changed' => $done['changed']);
        }

        foreach (array_keys($done['moves']) as $id) {
            $moved($id, $done['currency'], $day);
        }

        if (!erp_account_refresh_balance($account_id) || !erp_tx_commit()) {
            return $fail(erp_db_error());
        }

        log_activity(lang(array(
            'string' => 'erp opening balance of account #{var:1} ({var:2}) in {var:3} line(s) was moved from {var:4} to {var:5}',
            'vars' => array($account_id, $done['title'], count($done['moves']), $done['from'], $day),
        )), erp_opening_change_who($user_id));

        return array('error' => '', 'field' => '', 'changed' => true);
    }

    $line_id = (int) ($new['line_id'] ?? 0);
    $entry = erp_opening_entry($account_id, true, $line_id);

    if (!$entry) {
        return $fail(erp_opening_none_text($account_id));
    }

    // A line stands on the day of all lines, which may have been moved since
    // its form was read.
    if ($line_id > 0) {
        $new = array_intersect_key($entry, array_flip(array('doc_date', 'exchange_rate', 'exchange_rate_date', 'exchange_rate_source'))) + $new;

        if ((string) $new['date'] > (string) $entry['doc_date']) {
            return $fail(lang('An old document is not dated after the opening balance.'));
        }
    }

    $base = erp_base_currency();
    $currency = ((string) $entry['currency'] !== '') ? (string) $entry['currency'] : $base;
    $rate = ($currency === $base) ? 1.0 : (float) $new['exchange_rate'];
    $changed = array(
        'doc_date' => (string) $new['doc_date'],
        'direction' => ((int) $new['amount'] < 0) ? 'credit' : 'debit',
        'amount' => abs((int) $new['amount']),
        'exchange_rate' => erp_rate_text($rate),
        'exchange_rate_date' => (string) $new['exchange_rate_date'],
        'exchange_rate_source' => (string) $new['exchange_rate_source'],
        'amount_base' => ($currency === $base) ? abs((int) $new['amount']) : erp_home_value(abs((int) $new['amount']), $rate),
    );

    if ($line_id > 0) {
        $changed += array(
            'opening_number' => (string) $new['number'],
            'opening_date' => (string) $new['date'],
            'opening_due_date' => (string) $new['due_date'],
            'description' => erp_opening_line_description($new['number'], $new['due_date']),
        );
    }

    $told = array('opening_number' => '', 'opening_date' => '', 'opening_due_date' => '');

    if ((array_intersect_key($changed, $told) === array_intersect_key($entry, $told, $changed))
        && ((string) $entry['doc_date'] === $changed['doc_date']) && ((string) $entry['direction'] === $changed['direction'])
        && ((int) $entry['amount'] === $changed['amount']) && erp_rate_same($entry['exchange_rate'], $rate)) {
        erp_tx_rollback();

        return array('error' => '', 'field' => '', 'changed' => false);
    }

    if (($refusal = erp_opening_change_lock_refusal((string) $entry['doc_date'], $changed['doc_date'])) !== '') {
        return $fail($refusal, 'date');
    }

    if (($refusal = erp_opening_change_covered_refusal($entry)) !== '') {
        return $fail($refusal);
    }

    if ($dry_run) {
        erp_tx_rollback();

        return array('error' => '', 'field' => '', 'changed' => true);
    }

    $set = array();

    foreach ($changed as $column => $value) {
        $set[] = $column . " = '" . escape((string) $value) . "'";
    }

    // A line due later is reminded of afresh, as an invoice is.
    $restart = (($line_id > 0) && ((string) $new['due_date'] > (string) $entry['opening_due_date']) && erp_overdue_lines_ready())
        ? erp_overdue_restart_sql(true, true) : '';

    if ((erp_query("UPDATE erp_account_transactions SET " . implode(', ', $set) . $restart . " WHERE id = '" . (int) $entry['id'] . "'") === false)
        || !erp_account_refresh_balance($account_id)) {
        return $fail(erp_db_error());
    }

    $moved($entry['id'], $currency, $changed['doc_date']);

    if (!erp_tx_commit()) {
        return $fail(erp_db_error());
    }

    log_activity(lang(array(
        'string' => 'erp opening balance of account #{var:1} ({var:2}) was changed from {var:3} to {var:4}',
        'vars' => array($account_id, (string) $entry['title'], erp_opening_change_log_words($entry), erp_opening_change_log_words($changed + $entry)),
    )), erp_opening_change_who($user_id));

    return array('error' => '', 'field' => '', 'changed' => true);
}

/**
 * Whether the request is for the entered balances, or for one of them.
 *
 * @return bool
 */
function erp_opening_change_asked()
{
    return !empty($_REQUEST['entered']) || (is_scalar($_REQUEST['change'] ?? null) && ((int) $_REQUEST['change'] > 0));
}

/**
 * The aging sentence of the opening screens. The report ages by due dates, and
 * an opening balance in one amount has none.
 *
 * @return string  Plain text
 */
function erp_opening_not_aged_text()
{
    return lang('An opening balance in one amount has no due date, so the aging report names it under the report. Entered in lines, each old document is aged by its due date.');
}

/**
 * The two lists of the Opening balances screen.
 *
 * @param bool $entered  The entered ones are shown
 * @return string  HTML
 */
function erp_opening_change_tabs($entered)
{
    $tab = function ($label, $query, $active) {
        return '
                <a class="pg-seg-item' . ($active ? ' is-active" aria-current="page' : '') . '" href="erp_accounts.php?' . h($query) . '">' . h($label) . '</a>';
    };

    return '
            <nav class="pg-seg mt-7" aria-label="' . h(lang('Opening balances')) . '">' . $tab(lang('To enter'), 'view=openings', !$entered)
        . $tab(lang('Entered'), 'view=openings&entered=1', $entered) . '
            </nav>';
}

/**
 * The entered balances, or the form of one of them. The caller has checked
 * the write right.
 *
 * @param array $user
 * @return void
 */
function erp_opening_change_screen($user)
{
    $change = is_scalar($_REQUEST['change'] ?? null) ? (int) $_REQUEST['change'] : 0;
    $entry = ($change > 0) ? erp_opening_entry($change) : array();
    $list = PATH . SOFTWARE_DIRECTORY . '/erp_accounts.php?view=openings&entered=1';

    if (($change > 0) && !$entry) {
        $liveform = new liveform('erp_opening_change');
        $liveform->add_warning(erp_opening_none_text($change));
        go($list);
    }

    if ($entry) {
        erp_opening_change_form_screen($user, $entry, $list);

        return;
    }

    erp_opening_change_list_screen();
}

/**
 * The list of the entered balances, found by the account's name.
 *
 * @return void
 */
function erp_opening_change_list_screen()
{
    $liveform = new liveform('erp_opening_change');
    $search = mb_substr(trim(is_string($_GET['search'] ?? null) ? $_GET['search'] : ''), 0, 100);
    $where = "t.kind = 'opening'";

    if ($search !== '') {
        $like = escape(escape_like($search));
        $where .= " AND (a.title LIKE '%" . $like . "%' OR a.tax_number LIKE '%" . $like . "%')";
    }

    $from = "FROM erp_account_transactions t INNER JOIN erp_accounts a ON a.id = t.account_id WHERE " . $where;
    $total = (int) db_value("SELECT COUNT(*) " . $from);
    $entries = (array) db_items("SELECT t.account_id, t.doc_date, t.direction, t.amount, t.currency, t.exchange_rate, t.exchange_rate_source, a.title, a.tax_number" . (erp_opening_lines_ready() ? ', t.id, t.opening_number, t.opening_date, t.opening_due_date ' : ' ') . $from . "
        ORDER BY a.title ASC, a.id ASC, t.id ASC LIMIT " . erp_openings_limit());
    $labels = erp_account_labels(array_column($entries, 'account_id'));
    $rows = '';

    foreach ($entries as $entry) {
        $id = (int) $entry['account_id'];
        $label = (string) ($labels[$id] ?? $entry['title']);
        $currency = ((string) $entry['currency'] !== '') ? (string) $entry['currency'] : erp_base_currency();
        $line = erp_opening_is_line($entry);
        $name = $line ? $label . ', ' . $entry['opening_number'] : $label;
        $rows .= '
                        <li class="list-group-item px-5">
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <div class="flex-grow-1 text-break"><a class="pg-link-body-emphasis" href="edit_erp_account.php?id=' . $id . '">' . h($label) . '</a>
                                    <div class="pg-text-meta">' . h($line
                ? $entry['opening_number'] . ' · ' . lang(array('string' => '{var:1}, due {var:2}', 'vars' => array(prepare_form_data_for_output((string) $entry['opening_date'], 'date'), prepare_form_data_for_output((string) $entry['opening_due_date'], 'date'))))
                : prepare_form_data_for_output((string) $entry['doc_date'], 'date')) . '</div>' . erp_opening_change_rate_doubt_html(erp_opening_change_rate_doubt($entry, erp_base_currency()), $currency) . '</div>
                                <div class="text-end pg-text-2"><span class="fg-secondary">' . (((string) $entry['direction'] === 'credit') ? lang('you owe') : lang('owes you')) . '</span> ' . h(erp_money_out_currency((int) $entry['amount'], $currency)) . '</div>
                                <a class="pg-button pg-button-quiet" href="erp_accounts.php?view=openings&amp;' . ($line ? 'lines_of=' . $id . '&amp;line=' . (int) $entry['id'] : 'change=' . $id) . '" aria-label="' . h(lang(array('string' => 'Change: {var:1}', 'vars' => $name))) . '">' . lang('Change') . '</a>
                            </div>
                        </li>';
    }

    $card = ($rows === '')
        ? erp_openings_card('', '', ($search !== '') ? lang('No opening balance matches.') : lang('No opening balance was entered yet.'), 0, 0)
        : '<div class="card pg-card my-7 overflow-hidden"><ul class="list-group list-group-flush">' . $rows . '</ul>'
            . (($total > count($entries)) ? '<p class="form-text px-5 py-3 mb-0">' . h(lang(array('string' => '{var:1} of {var:2} are shown. Search to find one.', 'vars' => array(count($entries), $total)))) . '</p>' : '') . '</div>';

    erp_openings_page($liveform, array(
        'title' => lang('Opening balances'),
        'description' => lang('The opening balances already entered. One typed wrong is corrected here.'),
        'class' => 'erp_accounts',
        'file' => 'erp_accounts.php',
        'view' => 'openings',
        'parent' => lang('Accounts'),
        'search' => $search,
        'search_hidden' => array('entered' => 1),
        'placeholder' => lang('Name or tax number'),
        'hidden' => array(),
        'tabs' => erp_opening_change_tabs(true),
        'card' => $card,
        'side' => erp_opening_change_side_card(),
    ));

    $liveform->remove_form();
}

/**
 * When an entered balance may change, beside the list and the form.
 *
 * @return string  HTML
 */
function erp_opening_change_side_card()
{
    return erp_openings_side_card(lang('When it can be changed'), array(
        lang('While no money covers any of it. Once a receipt or a payment does, allocate that to an invoice or cancel it first.'),
        lang('While its old and its new date are both outside the locked period.'),
        lang('The log keeps the old and the new figure.'),
        erp_opening_not_aged_text(),
    ));
}

/**
 * The form of one entered balance: reads it when it was sent and prints the
 * page.
 *
 * @param array  $user
 * @param array  $entry  erp_opening_entry()
 * @param string $list   Where the list is
 * @return void
 */
function erp_opening_change_form_screen($user, array $entry, $list)
{
    $liveform = new liveform('erp_opening_change');
    $base = erp_base_currency();
    $account_id = (int) $entry['account_id'];
    $currency = ((string) $entry['currency'] !== '') ? (string) $entry['currency'] : $base;
    $foreign = ($currency !== $base);
    $label = (string) (erp_account_labels(array($account_id))[$account_id] ?? $entry['title']);
    $typed = array(
        'date' => prepare_form_data_for_output((string) $entry['doc_date'], 'date'),
        'side' => (string) $entry['direction'],
        'amount' => erp_money_input((int) $entry['amount'], $currency),
        'rate' => $foreign ? erp_fx_rate_text($entry['exchange_rate']) : '',
    );
    $doubt = erp_opening_change_rate_doubt($entry, $base);
    // The rate nobody gave is not offered again: an empty box takes the day's.
    $typed['rate'] = ($doubt > 0) ? '' : $typed['rate'];
    $error = array();

    if ($_POST) {
        validate_token_field();

        foreach ($typed as $name => $value) {
            $typed[$name] = is_scalar($_POST[$name] ?? null) ? trim((string) $_POST[$name]) : '';
        }

        if (($typed['date'] === '') || !validate_date($typed['date'])) {
            $error = array('field' => 'date', 'message' => lang('Please enter a valid date.'));
        } else {
            $read = erp_opening_change_read(array('date' => prepare_form_data_for_input($typed['date'], 'date')) + $typed, $entry, $base, 'erp_fx_rate_for');
            $error = $read['error'] ?? array();

            if (!$error) {
                $done = erp_opening_change($account_id, $read['new'], (int) $user['id']);

                if ($done['error'] === '') {
                    $liveform->add_notice($done['changed'] ? h(lang(array('string' => 'The opening balance of {var:1} was changed.', 'vars' => $label))) : lang('Nothing was changed.'));
                    go($list);
                }

                $error = array('field' => $done['field'], 'message' => $done['error']);
            }
        }

        if (($error['field'] ?? '') === '') {
            $liveform->mark_error('_error', h($error['message']));
        }
    }

    // Told before anything is typed where it cannot change at all.
    $closed = $_POST ? '' : erp_lock_refusal((string) $entry['doc_date']);
    $closed = (($closed === '') && !$_POST) ? erp_opening_change_covered_refusal($entry) : $closed;
    $wrong = function ($field) use ($error) {
        return erp_openings_box_error('opening_change_' . $field, (($error['field'] ?? '') === $field) ? (string) $error['message'] : '');
    };
    $date = $wrong('date');
    $amount = $wrong('amount');
    $rate = $wrong('rate');
    $held = ($closed !== '') ? ' disabled' : '';

    $card = '
                <div class="card pg-card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section text-break">' . h($label) . '</h2>
                    <div class="card-body">
                        ' . (($closed !== '') ? '<p class="fg-secondary" id="opening_change_closed">' . h($closed) . '</p>' : '') . '
                        <div class="row g-5">
                            <div class="col-12 sm:col-6">
                                <label class="form-label" for="opening_change_date">' . lang('Date') . '</label>
                                <input type="text" class="form-control' . $date['class'] . '" id="opening_change_date" name="date" data-pg-date value="' . h($typed['date']) . '" maxlength="10" autocomplete="off"' . $date['attributes'] . $held . ' />
                                ' . $date['line'] . '
                            </div>
                            <div class="col-12 sm:col-6">
                                <label class="form-label" for="opening_change_side">' . lang('Who owes') . '</label>
                                <select class="form-control" id="opening_change_side" name="side"' . $held . '>
                                    <option value="debit"' . (($typed['side'] !== 'credit') ? ' selected' : '') . '>' . lang('owes you') . '</option>
                                    <option value="credit"' . (($typed['side'] === 'credit') ? ' selected' : '') . '>' . lang('you owe') . '</option>
                                </select>
                            </div>
                            <div class="col-12 sm:col-6">
                                <label class="form-label" for="opening_change_amount">' . lang('Amount') . '</label>
                                <div class="form-control form-adorn form-adorn-end' . $amount['class'] . '">
                                    <span class="form-adorn-text" aria-hidden="true">' . h($currency) . '</span>
                                    <input type="text" class="form-ghost text-end" id="opening_change_amount" name="amount" value="' . h($typed['amount']) . '" maxlength="' . erp_account_amount_box_width() . '" inputmode="decimal" autocomplete="off"' . $amount['attributes'] . $held . ' />
                                </div>
                                ' . $amount['line'] . '
                                <div class="form-text">' . lang('Enter 0 when nothing was owed.') . '</div>
                            </div>' . ($foreign ? '
                            <div class="col-12 sm:col-6">
                                <label class="form-label" for="opening_change_rate">' . lang('Exchange Rate') . '</label>
                                <input type="text" class="form-control text-end' . $rate['class'] . '" id="opening_change_rate" name="rate" value="' . h($typed['rate']) . '" maxlength="20" inputmode="decimal" autocomplete="off"' . $rate['attributes'] . $held . ' />
                                ' . $rate['line'] . '
                                <div class="form-text">' . lang('Left empty, the recorded rate of the date is used.') . '</div>
                                ' . erp_opening_change_rate_doubt_html($doubt, $currency) . '
                            </div>' : '') . '
                        </div>
                    </div>
                    <div class="card-body text-end">
                        <a class="pg-button pg-button-quiet" href="erp_accounts.php?view=openings&amp;entered=1">' . lang('Cancel') . '</a>
                        <button type="submit" class="pg-button pg-button-fill"' . $held . '><i class="bi bi-check-circle" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save') . '</span></button>
                    </div>
                </div>';

    erp_openings_page($liveform, array(
        'title' => lang('Change opening balance'),
        'description' => lang('The entry itself is corrected; no second movement is added to the account.'),
        'class' => 'erp_accounts',
        'file' => 'erp_accounts.php',
        'view' => 'openings',
        'action' => 'erp_accounts.php?view=openings&change=' . $account_id,
        'parent' => lang('Accounts'),
        'search' => null,
        'placeholder' => '',
        'hidden' => array(),
        'card' => $card,
        'side' => erp_opening_change_side_card(),
    ));

    $liveform->remove_form();
}
