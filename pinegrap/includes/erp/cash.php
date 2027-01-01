<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - tills, bank accounts and the postings that touch them.
 *
 * A receipt is not one write. Money arrives in a till and the customer's debt
 * falls by the same amount, and either half on its own is a lie: the till says
 * there is cash nobody paid, or the customer is still shown as owing money they
 * handed over. Both rows go in one transaction or neither does, which is the
 * whole reason this module asked for InnoDB.
 *
 * Nothing else in the module writes to these two tables. One door means one
 * place to read when a balance is wrong.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_copy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/receipt_numbers.php');

/**
 * The members of erp_cash_transactions.payment_method, in the order the
 * receipt form offers them.
 *
 * Kept next to the write so the form and the column cannot drift apart again:
 * the connection runs without strict mode, and a value outside the enum is
 * stored as the empty member with no error, which is how cheque receipts once
 * lost their method.
 *
 * @return string[]
 */
function erp_cash_payment_methods()
{
    return array('cash', 'transfer', 'card', 'cheque', 'other');
}

/**
 * The payment method money usually takes into a till of this kind, the other
 * way round of the counter sale's choice (tillKinds in add_order.js). Pure.
 *
 * @param mixed $kind erp_cash_accounts.kind
 * @return string one of erp_cash_payment_methods()
 */
function erp_till_usual_method($kind)
{
    $methods = array('pos' => 'card', 'credit_card' => 'card', 'bank' => 'transfer');

    return $methods[(string) $kind] ?? 'cash';
}

/**
 * How a line that misses a till ends: the link to Open a Till for who may open
 * one, who can open it for anybody else. add_erp_till.php asks for the cash
 * right and refuses the read-only accountant, as Record a Receipt does.
 *
 * @param string    $url       add_erp_till.php, with its query if any
 * @param bool|null $can_open  Given right; null asks erp_can_record_receipt().
 * @return string  HTML, a space first
 */
function erp_till_open_way($url = 'add_erp_till.php', $can_open = null)
{
    if ($can_open ?? erp_can_record_receipt()) {
        return ' <a href="' . h($url) . '" class="pg-link-body-emphasis">' . h(lang('Open a Till')) . '</a>';
    }

    return ' ' . h(lang('A manager can open one, or somebody who may change the ERP and has the right "See cash and bank".'));
}

/**
 * The line under a till picker that offers too few tills for its save: it says
 * what is missing and how one is opened (erp_till_open_way()). Tills are only opened by hand
 * (add_erp_till.php), so a fresh ERP has none, and the save's refusal ("Choose
 * a till or bank account.") would ask for a choice the list cannot give. The
 * refusals stay as they are because the API returns them too.
 *
 * @param int    $usable_count  Tills the picker offers
 * @param string $kind          'till' (one is needed), 'transfer' (two are
 *                              needed) or 'cheque' (one besides the portfolio)
 * @param bool|null $can_open   Whether the reader may open a till; null asks
 * @return string  HTML, empty when the picker offers enough
 */
function erp_no_till_hint($usable_count, $kind = 'till', $can_open = null)
{
    $usable_count = (int) $usable_count;
    $needed = ($kind === 'transfer') ? 2 : 1;

    if ($usable_count >= $needed) {
        return '';
    }

    if ($kind === 'cheque') {
        $text = lang('No bank account is set up besides the till the cheque is kept in.');
    } elseif ($usable_count > 0) {
        $text = lang('A transfer needs a second till or bank account.');
    } else {
        $text = lang('No till or bank account is set up yet.');
    }

    return '<div class="form-text"><i class="bi bi-exclamation-circle fg-warning me-1" aria-hidden="true"></i>' . h($text)
        . erp_till_open_way('add_erp_till.php', $can_open) . '</div>';
}

/**
 * The tills a receipt or payment may go into when its form fixes the currency
 * (the invoice it closes, an order's refund): the ones erp_post_receipt_check()
 * lets through, in the order given. With foreign currencies off home money is
 * compared with no till, as there. Pure.
 *
 * @param array  $tills     erp_cash_accounts rows: currency
 * @param string $currency  the money's currency
 * @param string $base      erp_base_currency()
 * @param bool   $fx_on     erp_fx_enabled()
 * @param bool   $allowed   erp_fx_currency_allowed($currency): with the switch
 *                          on, money in another currency goes into no till
 * @return array
 */
function erp_receipt_tills_offered($tills, $currency, $base, $fx_on, $allowed = true)
{
    $currency = strtoupper(trim((string) $currency));
    $currency = ($currency !== '') ? $currency : (string) $base;

    if (!$fx_on && ($currency === $base)) {
        return $tills;
    }

    if ($fx_on && !$allowed) {
        return array();
    }

    return array_values(array_filter($tills, function ($till) use ($currency, $base, $fx_on) {
        return erp_receipt_till_currency_refusal($till['currency'] ?? '', $currency, $base, $fx_on) === '';
    }));
}

/**
 * What stands in place of the till list when no till takes the money's
 * currency: one sentence and the way on. A till in it can be opened only
 * while the ERP uses that currency, so otherwise the way is the settings.
 *
 * @param string $currency      the money's currency
 * @param bool   $fx_on         erp_fx_enabled()
 * @param bool   $allowed       erp_fx_currency_allowed($currency)
 * @param string $settings_url  '' for a person the settings are closed to
 * @param bool|null $can_open   Whether the reader may open a till; null asks
 * @return string  HTML
 */
function erp_receipt_no_till_hint($currency, $fx_on, $allowed, $settings_url = '', $can_open = null)
{
    $link = '';

    if ($allowed) {
        $text = lang(array('string' => 'No till or bank account is kept in {var:1} yet.', 'vars' => (string) $currency));
        $link = erp_till_open_way('add_erp_till.php?currency=' . rawurlencode((string) $currency), $can_open);
    } else {
        $text = $fx_on
            ? lang(array('string' => '{var:1} is not among the ERP\'s foreign currencies. Choose it in Site Settings › Accounting › Foreign currency to record money in it.', 'vars' => (string) $currency))
            : lang(array('string' => 'No till or bank account is kept in {var:1}. Switch foreign currencies on in Site Settings › Accounting › Foreign currency to open one.', 'vars' => (string) $currency));

        if ($settings_url !== '') {
            $link = ' <a href="' . h($settings_url) . '" class="pg-link-body-emphasis">' . h(lang('Settings')) . '</a>';
        }
    }

    return '<div class="form-text" id="erp_receipt_no_till"><i class="bi bi-exclamation-circle fg-warning me-1" aria-hidden="true"></i>' . h($text) . $link . '</div>';
}

/**
 * Append one movement to a till or bank account.
 *
 * Runs inside the caller's transaction, like its counterpart in the ledger.
 *
 * The row keeps a copy of its account's name and tax number
 * (erp_account_copy()). A movement that takes another one back passes that
 * one's copy as 'account_copy'.
 *
 * @param array $movement
 * @return int|false
 */
function erp_cash_post($movement)
{
    $cash_account_id = (int) ($movement['cash_account_id'] ?? 0);
    $amount = (int) ($movement['amount'] ?? 0);

    if (($cash_account_id <= 0) || ($amount < 0)) {
        return false;
    }

    // Nothing is written into a locked period, whichever path asked.
    if (function_exists('erp_lock_refusal') && (($refusal = erp_lock_refusal((string) ($movement['doc_date'] ?? date('Y-m-d')))) !== '')) {
        erp_lock_refused($refusal);
        return false;
    }

    // Same rule as the ledger: no currency means the base, and the base needs
    // no conversion.
    $base = erp_base_currency();
    $currency = strtoupper(trim((string) ($movement['currency'] ?? $base)));
    $exchange_rate = ($currency === $base) ? 1.0 : (float) ($movement['exchange_rate'] ?? 1);
    $amount_base = isset($movement['amount_base'])
        ? (int) $movement['amount_base']
        : (($currency === $base) ? $amount : erp_home_value($amount, $exchange_rate));

    // The till before its movement, as erp_account_post() locks the account.
    if (!erp_lock_rows('erp_cash_accounts', array($cash_account_id))) {
        return false;
    }

    // Read under the locks, so it is the name the movement is saved with.
    $copy = isset($movement['account_copy']) ? (array) $movement['account_copy'] : erp_account_copy('erp_cash_transactions', (int) ($movement['account_id'] ?? 0));

    $ok = erp_query("INSERT INTO erp_cash_transactions
            (cash_account_id, doc_date, direction, amount, currency, exchange_rate,
             exchange_rate_date, exchange_rate_source, amount_base, account_id, doc_type, doc_id,
             payment_method, transfer_pair_id, description, created_by, created_at" . ($copy ? ', account_title, account_tax_number' : '') . ")
        VALUES (
            '" . $cash_account_id . "',
            '" . escape($movement['doc_date'] ?? date('Y-m-d')) . "',
            '" . escape($movement['direction'] ?? 'in') . "',
            '" . $amount . "',
            '" . escape($currency) . "',
            '" . escape(erp_rate_text($exchange_rate)) . "',
            '" . escape($movement['exchange_rate_date'] ?? ($movement['doc_date'] ?? date('Y-m-d'))) . "',
            '" . escape($movement['exchange_rate_source'] ?? '') . "',
            '" . $amount_base . "',
            '" . (int) ($movement['account_id'] ?? 0) . "',
            '" . escape($movement['doc_type'] ?? '') . "',
            '" . (int) ($movement['doc_id'] ?? 0) . "',
            '" . escape($movement['payment_method'] ?? 'cash') . "',
            '" . (int) ($movement['transfer_pair_id'] ?? 0) . "',
            '" . escape($movement['description'] ?? '') . "',
            '" . (int) ($movement['created_by'] ?? 0) . "',
            '" . time() . "'" . ($copy ? ", '" . escape($copy['account_title']) . "', '" . escape($copy['account_tax_number']) . "'" : '') . ")");

    if ($ok === false) {
        return false;
    }

    return (int) mysqli_insert_id(db::$con);
}

/**
 * Recompute a till's cached balance from its own movements.
 *
 * The opening figure is a column here and not a movement, unlike an account:
 * a till is opened once with what is in the drawer, and that is a property of
 * the till rather than something that happened to it.
 *
 * The index is named for the reason erp_account_refresh_balance() names one.
 *
 * @param int $cash_account_id
 * @return bool
 */
function erp_cash_refresh_balance($cash_account_id)
{
    $cash_account_id = (int) $cash_account_id;

    if ($cash_account_id <= 0) {
        return false;
    }

    return (erp_query("UPDATE erp_cash_accounts SET
            balance = opening_balance + COALESCE((
                SELECT SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END)
                FROM erp_cash_transactions FORCE INDEX (idx_book) WHERE cash_account_id = '" . $cash_account_id . "'), 0),
            updated_at = '" . time() . "'
        WHERE id = '" . $cash_account_id . "'") !== false);
}

/**
 * Why a till cannot pay an amount out, or ''.
 *
 * A till of kind cash (the drawer, a received-cheque portfolio) holds
 * physical money or papers and cannot hold less than nothing, so an outflow
 * larger than its balance is refused, and a till already below zero pays
 * nothing until money comes in. Bank, POS and credit card tills may run
 * below zero (an overdraft, card credit). A missing till passes: the till
 * checks of each door refuse it with their own words.
 *
 * @param array|null $till    erp_cash_accounts row: kind, balance
 * @param int        $amount  minor units leaving the till, in its currency
 * @return string
 */
function erp_till_outflow_row_refusal($till, $amount)
{
    if (!is_array($till) || ((string) ($till['kind'] ?? '') !== 'cash')) {
        return '';
    }

    if (((int) ($till['balance'] ?? 0) - (int) $amount) >= 0) {
        return '';
    }

    return lang('Not enough balance in the till.');
}

/**
 * Why a till cannot be made a cash till, or ''.
 *
 * A cash till never holds less than nothing (erp_till_outflow_row_refusal()),
 * so a bank, POS or credit card till that is below zero cannot be switched
 * to kind cash: the drawer would read negative and refuse every outflow.
 * A till that is already a cash till keeps its kind whatever its balance.
 *
 * @param string $stored_kind  The kind the till has now.
 * @param string $kind         The kind asked for.
 * @param int    $balance      Minor units: the opening figure to be saved
 *                             plus every movement.
 * @return string
 */
function erp_till_kind_refusal($stored_kind, $kind, $balance)
{
    if (((string) $kind !== 'cash') || ((string) $stored_kind === 'cash') || ((int) $balance >= 0)) {
        return '';
    }

    return lang('A till below zero cannot be made a cash till.');
}

/**
 * Why a till cannot be set to passive, or ''.
 *
 * A passive till is left out of the Cash and Bank total, the cash forecast
 * and every till picker, so money still in it dropped out of every summary
 * while it was still there. It is emptied with a transfer first; a till
 * already passive, or one staying active, is saved as it is.
 *
 * @param int|string $stored_active  is_active as stored now
 * @param int|string $active         is_active asked for ('0' or '1')
 * @param int        $balance        minor units: the opening figure to be
 *                                   saved plus every movement
 * @return string
 */
function erp_till_passive_refusal($stored_active, $active, $balance)
{
    if (((int) $stored_active !== 1) || ((string) $active !== '0') || ((int) $balance === 0)) {
        return '';
    }

    return lang('This till still holds money. Move it to another till with a transfer before setting this one to passive.');
}

/**
 * The rate a transfer between two foreign-currency tills is written at: the
 * day's recorded rate, the one sent only when none is recorded, and 0 when
 * there is neither, so the caller refuses rather than writing one to one.
 *
 * @param array|false|null $known  erp_fx_rate_for() result
 * @param mixed            $sent   a rate the caller was given
 * @return float
 */
function erp_transfer_rate_pick($known, $sent)
{
    if (is_array($known) && ((float) ($known['rate'] ?? 0) > 0)) {
        return (float) $known['rate'];
    }

    return ((float) $sent > 0) ? (float) $sent : 0.0;
}

/**
 * The currency a till takes part in a transfer with: its stored code, or the
 * store's currency for a till with none (tills made before foreign currency
 * kept a blank default), so a blank till is still checked against the other.
 *
 * @param string|null $stored  erp_cash_accounts.currency
 * @param string      $base    erp_base_currency()
 * @return string
 */
function erp_transfer_till_currency($stored, $base)
{
    $currency = strtoupper(trim((string) $stored));

    return ($currency !== '') ? $currency : (string) $base;
}

/**
 * The currency a till's money is in, whatever the foreign currency switch
 * says: a bank account of euros still holds euros once the switch is off.
 *
 * With the switch off a stored code alone proves nothing, as old versions
 * wrote one fixed code on every till. A till holds another currency then only
 * when one of its movements was booked in that code at a rate of its own.
 *
 * @param array|null $till   id and currency of an erp_cash_accounts row
 * @param bool|null  $fx_on  null asks erp_fx_enabled()
 * @return string
 */
function erp_till_money_currency($till, $fx_on = null)
{
    $base = erp_base_currency();
    $currency = erp_transfer_till_currency(is_array($till) ? ($till['currency'] ?? '') : '', $base);

    if (($currency === $base) || (($fx_on === null) ? erp_fx_enabled() : $fx_on)) {
        return $currency;
    }

    $booked = db_value("SELECT id FROM erp_cash_transactions
        WHERE cash_account_id = '" . (int) ($till['id'] ?? 0) . "' AND currency = '" . escape($currency) . "' AND exchange_rate <> 1 LIMIT 1");

    return ((int) $booked > 0) ? $currency : $base;
}

/**
 * erp_till_money_currency() of a till by its id.
 *
 * @param int $till_id
 * @return string
 */
function erp_till_id_money_currency($till_id)
{
    return erp_till_money_currency(db_item("SELECT id, currency FROM erp_cash_accounts WHERE id = '" . (int) $till_id . "' LIMIT 1"));
}

/**
 * The label of a till in a till picker: its name, and the currency it holds
 * in brackets when the picker shows one. A blank stored currency is the
 * store currency (erp_transfer_till_currency()), as every save check reads
 * it, so the picker never prints empty brackets. Plain text, for callers to
 * escape.
 *
 * @param string      $name           erp_cash_accounts.name
 * @param string|null $stored         erp_cash_accounts.currency
 * @param string      $base           the store's base currency code
 * @param bool        $show_currency  whether the picker names the currency
 * @return string
 */
function erp_till_option_label($name, $stored, $base, $show_currency)
{
    $name = (string) $name;

    return $show_currency ? ($name . ' (' . erp_transfer_till_currency($stored, $base) . ')') : $name;
}

/**
 * Why a receipt's rate cannot be written, or '': a rate the rate column
 * cannot store, or an amount whose base figure at that rate is no longer a
 * true integer (a mistyped rate wrote a base figure nobody can read back).
 *
 * @param int   $amount         minor units in the receipt's currency
 * @param float $exchange_rate  base units per unit
 * @return string
 */
function erp_receipt_rate_refusal($amount, $exchange_rate)
{
    if (($refusal = erp_exchange_rate_refusal($exchange_rate)) !== '') {
        return $refusal;
    }

    if (!erp_base_amount_fits($amount, $exchange_rate)) {
        return lang('The amount is too large in the home currency.');
    }

    return '';
}

/**
 * The box a receipt's rate refusal belongs on: 'exchange_rate' for a rate
 * the column cannot store, 'amount' for a base figure past the bound, ''
 * when erp_receipt_rate_refusal() has nothing to say.
 *
 * @param int   $amount         minor units in the receipt's currency
 * @param float $exchange_rate  base units per unit
 * @return string
 */
function erp_receipt_rate_refusal_field($amount, $exchange_rate)
{
    if (erp_exchange_rate_refusal($exchange_rate) !== '') {
        return 'exchange_rate';
    }

    return erp_base_amount_fits($amount, $exchange_rate) ? '' : 'amount';
}

/**
 * Why a till movement cannot take this date, or ''.
 *
 * The till ledger holds money that moved: a receipt dated next year counted
 * in the balance today, so a payment of money not yet in the drawer passed
 * the below-zero check. Money that comes or goes later is a cheque, a note
 * or an invoice's due date. Rows already dated ahead stay as they are.
 *
 * @param string      $date   Y-m-d
 * @param string|null $today  Y-m-d, the clock's day when null
 * @return string
 */
function erp_till_future_date_refusal($date, $today = null)
{
    $date = (string) $date;
    $today = ($today === null) ? date('Y-m-d') : (string) $today;

    if (($date === '') || (strcmp($date, $today) <= 0)) {
        return '';
    }

    return lang('A till movement cannot be dated after today. Record money that comes or goes later as a cheque or note, or as a due date.');
}

/**
 * A day of the till's book as the panel writes dates, for a refusal.
 *
 * @param string $date  Y-m-d
 * @return string
 */
function erp_till_day_label($date)
{
    $date = (string) $date;

    return function_exists('prepare_form_data_for_output') ? (string) prepare_form_data_for_output($date, 'date') : $date;
}

/**
 * Why a cash till cannot pay an amount out on a date, or ''.
 *
 * The till's book is read by date, so a till that never goes below zero
 * must hold the outflow at the end of its own day and of every later day:
 * a payment dated before the receipt that covers it left the book negative
 * between the two. A day is the unit; the book keeps no order inside one.
 * When the till holds enough on the last day but not on one the outflow
 * crosses, the first such day is named, so money in the drawer today does
 * not read as the reason it was refused. Kinds other than cash pass, as in
 * erp_till_outflow_row_refusal().
 *
 * @param string $kind    erp_cash_accounts.kind ('' for a missing till)
 * @param int    $amount  minor units leaving the till
 * @param string $date    Y-m-d, the outflow's date
 * @param int    $before  minor units: the opening figure plus every movement
 *                        dated before $date
 * @param array  $days    Y-m-d => net minor units of the movements already
 *                        dated on that day, for $date and every later day
 * @return string
 */
function erp_till_dated_outflow_refusal($kind, $amount, $date, $before, $days)
{
    if ((string) $kind !== 'cash') {
        return '';
    }

    $days = is_array($days) ? $days : array();

    if (!array_key_exists((string) $date, $days)) {
        $days[(string) $date] = 0;
    }

    ksort($days, SORT_STRING);

    $held = (int) $before - (int) $amount;
    $first_short = '';

    foreach ($days as $day => $net) {
        if (strcmp((string) $day, (string) $date) < 0) {
            continue;
        }

        $held += (int) $net;

        if (($held < 0) && ($first_short === '')) {
            $first_short = (string) $day;
        }
    }

    if ($first_short === '') {
        return '';
    }

    // $held is now the last day's balance after the outflow.
    if ($held < 0) {
        return lang('Not enough balance in the till.');
    }

    return lang(array(
        'string' => 'The till did not hold enough on {var:1}.',
        'vars' => array(erp_till_day_label($first_short)),
    ));
}

/**
 * Why a till cannot pay an amount out on a date, by its id, or ''.
 *
 * The row is read locked: inside the caller's transaction the lock holds to
 * the commit, so two outflows at once cannot both pass on the same balance;
 * outside one (a rehearsal) it is a plain read. The balance on each day is
 * the opening figure plus the movements up to that day, judged by
 * erp_till_dated_outflow_refusal().
 *
 * @param int    $cash_account_id
 * @param int    $amount  minor units leaving the till
 * @param string $date    Y-m-d, the outflow's date; today when empty
 * @return string
 */
function erp_till_outflow_refusal($cash_account_id, $amount, $date = '')
{
    $cash_account_id = (int) $cash_account_id;
    $date = ((string) $date !== '') ? (string) $date : date('Y-m-d');
    $till = db_item("SELECT kind, opening_balance FROM erp_cash_accounts WHERE id = '" . $cash_account_id . "' LIMIT 1 FOR UPDATE");

    if (!is_array($till) || ((string) $till['kind'] !== 'cash')) {
        return '';
    }

    $day = escape($date);
    $before = (int) $till['opening_balance'] + (int) db_value("SELECT COALESCE(SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END), 0)
        FROM erp_cash_transactions WHERE cash_account_id = '" . $cash_account_id . "' AND doc_date < '" . $day . "'");

    $days = array();
    foreach ((array) db_items("SELECT doc_date, SUM(CASE WHEN direction = 'in' THEN amount ELSE -amount END) AS net
            FROM erp_cash_transactions WHERE cash_account_id = '" . $cash_account_id . "' AND doc_date >= '" . $day . "'
            GROUP BY doc_date") as $row) {
        $days[(string) $row['doc_date']] = (int) $row['net'];
    }

    return erp_till_dated_outflow_refusal('cash', $amount, $date, $before, $days);
}

/**
 * Why a till cannot take a new receipt, payment or transfer, or ''.
 *
 * The screens list only active tills, but a form left open while its till
 * was taken off, or a hand-made request, sent any id: the movement went to a
 * till that no total counts, or to none at all, and the money left no trace.
 * The wording is the external API's (erp_api_cash_till()).
 *
 * @param array|null $till            erp_cash_accounts row: is_active
 * @param bool       $allow_inactive  for movements of money already held in
 *                                    the till (a cheque's later steps)
 * @return string
 */
function erp_cash_till_row_refusal($till, $allow_inactive = false)
{
    if (!is_array($till)) {
        return lang('That till or bank account could not be found.');
    }

    if (!$allow_inactive && ((int) ($till['is_active'] ?? 0) !== 1)) {
        return lang('That till or bank account is not active.');
    }

    return '';
}

/**
 * erp_cash_till_row_refusal() for a till by its id.
 *
 * @param int  $cash_account_id
 * @param bool $allow_inactive
 * @return string
 */
function erp_cash_till_refusal($cash_account_id, $allow_inactive = false)
{
    $till = db_item("SELECT id, is_active FROM erp_cash_accounts WHERE id = '" . (int) $cash_account_id . "' LIMIT 1");

    return erp_cash_till_row_refusal($till, $allow_inactive);
}

/**
 * Why a receipt or payment cannot be written against this account, or ''.
 * The wording is the external API's (erp_api_receipts_create()).
 *
 * @param array|null|false $account  erp_accounts row, as read
 * @return string
 */
function erp_receipt_account_row_refusal($account)
{
    if (!is_array($account)) {
        return lang('That account could not be found.');
    }

    return '';
}

/**
 * Take money in against a customer, or pay money out to a supplier.
 *
 * The one door for both, because they are the same two rows with the arrows
 * reversed: a receipt is cash in and a credit on the account, a payment is cash
 * out and a debit. Writing them as two functions meant two places to get the
 * transaction wrong.
 *
 * Both rows are tagged with the same doc_type and doc_id - the till movement's
 * own id - so the pair can be found from either side.
 *
 * The money is in the till's currency. With foreign currency switched on that
 * may be a currency other than the base, and then the receipt carries the
 * rate of its own day: the till and the account move by the amount, the base
 * columns by the converted figure. An invoice named for closing has to be in
 * the same currency, because the allocation is measured against it.
 *
 * @param array $data  direction ('collection'|'payment'), account_id,
 *                     cash_account_id, amount (kurus), doc_date, currency,
 *                     exchange_rate, exchange_rate_date, exchange_rate_source,
 *                     payment_method, description, created_by, and optionally
 *                     invoice_id to close that invoice with this money (never
 *                     more than it is short of); rounded_from is the amount
 *                     rounded cash stands for (erp_cash_rounding_exact(), found
 *                     by itself for the invoice named); undoes_receipt marks
 *                     the row that sends a bounced cheque back, which pays
 *                     nobody and takes no number; allow_below_zero lets a
 *                     payment take a cash till below zero, and
 *                     allow_inactive_till lets it use a till taken off, and
 *                     allow_future_date lets it carry a date after today, for
 *                     the cheque module's own postings only; held_deposit
 *                     marks the money as a deposit to be given back, and
 *                     closes_deposit as the movement that gives one back or
 *                     the bounce of its cheque (held_deposit.php);
 *                     expected_open is the open amount of the invoice the
 *                     person saw, asked again under its lock
 * @return array ['success' => bool, 'cash_id' => int, 'account_id' => int,
 *                'settled' => int, 'error' => string]
 */
/**
 * What erp_post_receipt() refuses before it writes anything, so a rehearsal
 * meets the same refusals: the amount, account and till, the period lock,
 * the payment method, the currency and rate, and a named invoice.
 *
 * @param array $data  as erp_post_receipt()
 * @return string  the refusal, '' when the receipt can be written
 */
function erp_post_receipt_check($data)
{
    $is_collection = (($data['direction'] ?? 'collection') === 'collection');
    $account_id = (int) ($data['account_id'] ?? 0);
    $cash_account_id = (int) ($data['cash_account_id'] ?? 0);
    $amount = (int) ($data['amount'] ?? 0);

    if ($amount <= 0) {
        return lang('Enter an amount greater than zero.');
    }
    if ($account_id <= 0) {
        return lang('Choose an account.');
    }
    if ($cash_account_id <= 0) {
        return lang('Choose a till or bank account.');
    }
    if (($refusal = erp_held_deposit_post_refusal($data)) !== '') {
        return $refusal;
    }
    // The screen and a bank statement line send the posted id as it came:
    // a missing account got a ledger row nobody owned while the till moved.
    if (($refusal = erp_receipt_account_row_refusal(db_item("SELECT id FROM erp_accounts WHERE id = '" . $account_id . "' LIMIT 1"))) !== '') {
        return $refusal;
    }
    if (($refusal = erp_cash_till_refusal($cash_account_id, !empty($data['allow_inactive_till']))) !== '') {
        return $refusal;
    }

    if (($refusal = erp_lock_refusal((string) ($data['doc_date'] ?? date('Y-m-d')))) !== '') {
        return $refusal;
    }
    if (empty($data['allow_future_date']) && (($refusal = erp_till_future_date_refusal((string) ($data['doc_date'] ?? ''))) !== '')) {
        return $refusal;
    }

    // Checked here and not in erp_cash_post(): a cancellation copies the
    // original row's method onto the reversal, and rows written before the
    // enum was widened may hold the empty member. Refusing them there would
    // make those receipts impossible to cancel.
    $payment_method = (string) ($data['payment_method'] ?? 'cash');

    if (!in_array($payment_method, erp_cash_payment_methods(), true)) {
        return lang('Choose a payment method.');
    }

    $base = erp_base_currency();
    $invoice_id = (int) ($data['invoice_id'] ?? 0);
    $invoice = ($invoice_id > 0) ? erp_receipt_invoice_row($invoice_id) : null;
    $source = erp_receipt_money_invoice($data, $invoice);
    $money = erp_receipt_money($data, $source);
    $currency = $money['currency'];
    $exchange_rate = $money['exchange_rate'];

    // With foreign currencies off the one a receipt may carry is that of the
    // invoice it closes, and a refund that of the order's invoice. A bounced
    // cheque goes back in the currency it was taken in.
    if (!erp_fx_currency_allowed($currency)
        && empty($data['undoes_receipt'])
        && (erp_fx_enabled() || !is_array($source) || (erp_fx_money_currency($source) !== $currency))) {
        return lang('That currency is not enabled for the ERP.');
    }
    if ($exchange_rate <= 0) {
        return lang('Enter an exchange rate greater than zero.');
    }
    if (($refusal = erp_receipt_rate_refusal($amount, $exchange_rate)) !== '') {
        return $refusal;
    }

    // A till holds one currency; its balance is a plain sum of its movements.
    // Money in the base asks what the till really holds while the feature is
    // off: before it, every till was written with one fixed code whatever the
    // store's base was.
    $till_currency = ($currency === $base)
        ? erp_till_id_money_currency($cash_account_id)
        : db_value("SELECT currency FROM erp_cash_accounts WHERE id = '" . $cash_account_id . "' LIMIT 1");

    if (($refusal = erp_receipt_till_currency_refusal($till_currency, $currency, $base, erp_fx_enabled())) !== '') {
        return $refusal;
    }

    if ($invoice_id > 0) {
        if (($refusal = erp_receipt_invoice_refusal($invoice, $account_id, $currency, $is_collection)) !== '') {
            return $refusal;
        }
    }

    // A payment leaves the till; a cash till pays only what it holds. The
    // cheque module's postings skip this: the given-cheques till is below
    // zero by design between the giving and the bank's payment.
    if (!$is_collection && empty($data['allow_below_zero'])) {
        return erp_till_outflow_refusal($cash_account_id, $amount, (string) ($data['doc_date'] ?? ''));
    }

    return '';
}

/**
 * The invoice a receipt names, as its checks read it.
 *
 * @param int  $invoice_id
 * @param bool $lock  Read it with its row lock, inside the caller's transaction
 * @return array|null
 */
function erp_receipt_invoice_row($invoice_id, $lock = false)
{
    $invoice = db_item("SELECT id, account_id, direction, doc_type, currency, exchange_rate, exchange_rate_date, exchange_rate_source,
            full_number, grand_total, grand_total_base, paid_total, status
        FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1" . ($lock ? ' FOR UPDATE' : ''));

    return is_array($invoice) ? $invoice : null;
}

/**
 * The invoice whose currency and rate a movement may take while foreign
 * currencies are off: the one it names, or for a refund of an order the
 * order's newest invoice, its own or one it shares with others, cancelled or
 * not. A payment to a customer closes no sales invoice, so it can name none,
 * and the money it gives back came in that invoice's currency.
 *
 * @param array      $data     as erp_post_receipt()
 * @param array|null $invoice  the invoice named
 * @param bool|null  $fx_on    null asks erp_fx_enabled()
 * @return array|null
 */
function erp_receipt_money_invoice($data, $invoice, $fx_on = null)
{
    $order_id = (int) ($data['order_id'] ?? 0);
    $given = strtoupper(trim((string) ($data['currency'] ?? '')));

    if (is_array($invoice) || (($fx_on === null) ? erp_fx_enabled() : $fx_on) || ($order_id <= 0)
        || (($data['direction'] ?? 'collection') === 'collection') || ($given === '') || ($given === erp_base_currency())) {
        return $invoice;
    }

    return erp_receipt_invoice_row((int) db_value("SELECT id FROM erp_invoices
        WHERE " . erp_invoice_of_orders_sql($order_id, 'erp_invoices') . " AND account_id = '" . (int) ($data['account_id'] ?? 0) . "'
          AND direction = 'sales' AND doc_type = 'invoice' AND status <> 'draft' AND currency = '" . escape($given) . "'
        ORDER BY id DESC LIMIT 1"));
}

/**
 * The currency and rate a receipt or payment is recorded in.
 *
 * With foreign currencies on, what the caller gives, the base when it gives
 * none. With them off nobody is asked for a currency, but the invoice named
 * may still be in another one (an order's invoice is in the order's own): the
 * money is then in the invoice's currency, at the invoice's rate unless one is
 * given, so it takes off the account what the invoice put on it. A currency
 * the caller does name is never read as another one.
 *
 * @param array      $data     as erp_post_receipt()
 * @param array|null $invoice  erp_receipt_invoice_row() of the invoice named
 * @param bool|null  $fx_on    null asks erp_fx_enabled()
 * @return array  currency, exchange_rate (0 when missing), exchange_rate_date, exchange_rate_source
 */
function erp_receipt_money($data, $invoice, $fx_on = null)
{
    $fx_on = ($fx_on === null) ? erp_fx_enabled() : $fx_on;
    $base = erp_base_currency();
    $day = (string) ($data['doc_date'] ?? date('Y-m-d'));
    $given = strtoupper(trim((string) ($data['currency'] ?? '')));

    if ($fx_on) {
        $currency = isset($data['currency']) ? $given : $base;
    } else {
        $currency = ($given !== '') ? $given : $base;

        if (is_array($invoice) && (($given === '') || ($given === strtoupper(trim((string) $invoice['currency']))))) {
            $currency = erp_fx_money_currency($invoice, false);
        }
    }

    if ($currency === $base) {
        return array('currency' => $base, 'exchange_rate' => 1.0, 'exchange_rate_date' => (string) ($data['exchange_rate_date'] ?? $day), 'exchange_rate_source' => 'base');
    }

    $rate = (float) ($data['exchange_rate'] ?? 0);

    if (!$fx_on && ($rate <= 0) && is_array($invoice) && (erp_fx_money_currency($invoice, false) === $currency)) {
        return array(
            'currency' => $currency,
            'exchange_rate' => (float) $invoice['exchange_rate'],
            'exchange_rate_date' => (string) $invoice['exchange_rate_date'],
            'exchange_rate_source' => (string) $invoice['exchange_rate_source'],
        );
    }

    return array(
        'currency' => $currency,
        'exchange_rate' => $rate,
        'exchange_rate_date' => (string) ($data['exchange_rate_date'] ?? $day),
        'exchange_rate_source' => (string) ($data['exchange_rate_source'] ?? ''),
    );
}

/**
 * Why a till cannot take a receipt or payment in $currency, or ''.
 *
 * A till made before foreign currency keeps a blank code and holds the
 * store's currency (erp_transfer_till_currency()). Skipped as "no currency",
 * it took dollars into a till of liras and its balance added the two.
 *
 * @param string|null $stored    erp_cash_accounts.currency as read
 * @param string      $currency  the movement's currency
 * @param string      $base      erp_base_currency()
 * @param bool        $fx_on     erp_fx_enabled(); with foreign currencies off
 *                               the shop cannot open a till in $currency, so
 *                               the answer says where they are switched on
 * @return string
 */
function erp_receipt_till_currency_refusal($stored, $currency, $base, $fx_on = true)
{
    $till_currency = erp_transfer_till_currency($stored, $base);
    $currency = strtoupper(trim((string) $currency));

    if ($till_currency === $currency) {
        return '';
    }

    if (!$fx_on) {
        return lang(array(
            'string' => 'The money is in {var:1} but that till or bank account is kept in {var:2}. Choose one kept in {var:1}, or switch foreign currencies on in Site Settings › Accounting › Foreign currency to open one.',
            'vars' => array($currency, $till_currency),
        ));
    }

    return lang(array(
        'string' => 'That till or bank account is kept in {var:1}, so it cannot take a movement in {var:2}.',
        'vars' => array($till_currency, $currency),
    ));
}

/**
 * Why a receipt cannot close an invoice, or '' when it can: the invoice is
 * the account's, an invoice rather than a return, in the receipt's currency,
 * on the side the money moves (sales for a collection) and still open.
 *
 * @param array|null $invoice  erp_invoices row, its currency with its exchange_rate
 * @param int        $account_id
 * @param string     $currency  the receipt's currency
 * @param bool       $is_collection
 * @return string
 */
function erp_receipt_invoice_refusal($invoice, $account_id, $currency, $is_collection)
{
    if (!is_array($invoice) || ((int) $invoice['account_id'] !== (int) $account_id)) {
        return lang('That invoice does not belong to this account.');
    }

    // Asked before the open amount: a cancelled invoice owes nothing, and
    // "already closed" gave the wrong reason.
    if ((string) $invoice['status'] === 'cancelled') {
        return lang('That invoice has been cancelled.');
    }

    // A draft has no number and asks no money yet. Read as open, Record a
    // Receipt opened from one allocated the money to it, and deleting the
    // draft left the allocation holding the receipt's money.
    if ((string) $invoice['status'] === 'draft') {
        return lang('A draft is not a document yet; issue it first.');
    }

    // A return closes against the invoice it returns, never with money.
    // Read without its doc_type it looked like an invoice whose whole
    // total was open, so the money went to the return (marked paid)
    // and the invoice stayed open.
    if ((string) $invoice['doc_type'] !== 'invoice') {
        return lang('That document is not an invoice; a receipt does not close it.');
    }

    // The allocation is measured in the invoice's currency, so the money
    // has to be in it too, whether or not foreign currencies are switched on.
    if (erp_fx_money_currency($invoice) !== $currency) {
        return lang(array(
            'string' => $is_collection ? 'Invoice {var:1} is in {var:2}; record the receipt in that currency.' : 'Invoice {var:1} is in {var:2}; record the payment in that currency.',
            'vars' => array((string) $invoice['full_number'], strtoupper(trim((string) $invoice['currency']))),
        ));
    }

    // Money in closes what was sold; money out closes what was bought.
    if ((string) $invoice['direction'] !== ($is_collection ? 'sales' : 'purchase')) {
        return lang('That invoice cannot be closed by this kind of movement.');
    }

    if (erp_invoice_open_amount($invoice) <= 0) {
        return lang('That invoice is already closed.');
    }

    return '';
}

function erp_post_receipt($data)
{
    $is_collection = (($data['direction'] ?? 'collection') === 'collection');
    $account_id = (int) ($data['account_id'] ?? 0);
    $cash_account_id = (int) ($data['cash_account_id'] ?? 0);
    $amount = (int) ($data['amount'] ?? 0);

    $fail = function ($message) {
        return array('success' => false, 'cash_id' => 0, 'account_id' => 0, 'error' => $message);
    };

    if (($refusal = erp_post_receipt_check($data)) !== '') {
        return $fail($refusal);
    }

    $payment_method = (string) ($data['payment_method'] ?? 'cash');
    $base = erp_base_currency();
    $invoice_id = (int) ($data['invoice_id'] ?? 0);
    $money = erp_receipt_money($data, erp_receipt_money_invoice($data, ($invoice_id > 0) ? erp_receipt_invoice_row($invoice_id) : null));
    $currency = $money['currency'];
    $exchange_rate = $money['exchange_rate'];
    $doc_kind = $is_collection ? 'collection' : 'payment';
    $doc_date = (string) ($data['doc_date'] ?? date('Y-m-d'));

    erp_receipt_number_prepare($doc_date);

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    // The till, then the invoice, then the number's series, before the
    // account (erp_lock_rows()): a return or a cancel holds the invoice while
    // it waits for the account. The account comes before the first plain
    // read, which fixes what the later ones see: a refund given as store
    // credit at the same moment counts this order's money under the
    // account's lock.
    if (!erp_lock_rows('erp_cash_accounts', array($cash_account_id))
        || !erp_lock_rows('erp_invoices', array($invoice_id))
        || (($numbered = empty($data['undoes_receipt']) ? erp_receipt_number_take($doc_kind, $doc_date) : array()) === false)
        || !erp_lock_rows('erp_accounts', array($account_id))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The receipt was not saved.') . ' ' . $error);
    }

    // Asked again under the till's row lock: another payment may have taken
    // the money since erp_post_receipt_check() read the balance.
    if (!$is_collection && empty($data['allow_below_zero'])
        && (($refusal = erp_till_outflow_refusal($cash_account_id, $amount, (string) ($data['doc_date'] ?? ''))) !== '')) {
        erp_tx_rollback();
        return $fail($refusal);
    }

    $shared = array(
        'doc_date' => $data['doc_date'] ?? date('Y-m-d'),
        'amount' => $amount,
        'currency' => $currency,
        'exchange_rate' => $exchange_rate,
        'exchange_rate_date' => $money['exchange_rate_date'],
        'exchange_rate_source' => $money['exchange_rate_source'],
        'amount_base' => erp_home_receipt_base($invoice_id, $account_id, $currency, $amount, (float) $exchange_rate, $is_collection ? 'credit' : 'debit',
            !empty($data['closes_deposit']) || !empty($data['held_deposit'])),
        'description' => $data['description'] ?? '',
        'created_by' => $data['created_by'] ?? 0,
    );

    $cash_id = erp_cash_post($shared + array(
        'cash_account_id' => $cash_account_id,
        'direction' => $is_collection ? 'in' : 'out',
        'account_id' => $account_id,
        'payment_method' => $payment_method,
        'doc_type' => $is_collection ? 'collection' : 'payment',
        // A bounced cheque goes back under the name it came in with.
        'account_copy' => $data['account_copy'] ?? null,
    ));

    if ($cash_id === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The receipt was not saved.') . ' ' . $error);
    }

    // The till movement's id names the pair, so it goes on both rows.
    // The order the money was for, when it was recorded from one. Written
    // apart from the insert so a store that has not run 4.66 yet still
    // records the movement.
    $order_id = (int) ($data['order_id'] ?? 0);
    $order_sql = (($order_id > 0) && erp_overdue_column_exists('erp_cash_transactions', 'order_id'))
        ? ", order_id = '" . $order_id . "'" : '';

    foreach ($numbered as $column => $value) {
        $order_sql .= ", " . $column . " = '" . escape($value) . "'";
    }

    if (erp_query("UPDATE erp_cash_transactions SET doc_id = '" . $cash_id . "'" . $order_sql . " WHERE id = '" . $cash_id . "'") === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The receipt was not saved.') . ' ' . $error);
    }

    $ledger_id = erp_account_post($shared + array(
        'account_id' => $account_id,
        'kind' => $is_collection ? 'collection' : 'payment',
        'direction' => $is_collection ? 'credit' : 'debit',
        'doc_type' => $is_collection ? 'collection' : 'payment',
        'doc_id' => $cash_id,
        'held_deposit' => !empty($data['closes_deposit']) ? 2 : (empty($data['held_deposit']) ? 0 : 1),
    ));

    if ($ledger_id === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The receipt was not saved.') . ' ' . $error);
    }

    // Close an invoice with this money, if one was named. The allocation rides
    // inside the same transaction as the movement it belongs to: a receipt that
    // landed without its allocation, or an allocation pointing at a movement
    // that was rolled back, both end up reconciled by hand.
    $allocated = 0;

    if ($invoice_id > 0) {

        // Read again inside the transaction, with the row locked: two
        // receipts at once (two tabs, the invoice screen and a bank line, an
        // API retry) both read the same open amount without it, each closed
        // all of it, and the invoice read as paid twice over. The second
        // waits here for the first to commit and sees what it allocated.
        $invoice = erp_receipt_invoice_row($invoice_id, true);

        if (($refusal = erp_receipt_invoice_refusal($invoice, $account_id, $currency, $is_collection)) !== '') {
            erp_tx_rollback();
            return $fail($refusal);
        }

        $open = erp_invoice_open_amount($invoice);

        // Two equal part payments both fit into the open amount: only the
        // figure the person saw tells the second press of one from the next.
        if (isset($data['expected_open']) && ((int) $data['expected_open'] !== (int) $open)) {
            erp_tx_rollback();
            return $fail(lang('The open amount of the invoice changed in the meantime, so nothing was recorded. Look at what is open now.'));
        }

        // Never allocate more than the invoice is short of, nor more than was
        // actually collected. Anything over stays on the open account, where it
        // is visible, rather than vanishing into a document it did not pay for.
        // Cash rounded up pays no more than the amount it stands for.
        $exact = erp_cash_rounding_exact($data, $open, $currency);
        $allocated = min($amount, $open, ($exact === null) ? $amount : $exact);

        if (!erp_settle(array(
            'invoice_id' => $invoice_id,
            'account_txn_id' => $ledger_id,
            'account_id' => $account_id,
            'amount' => $allocated,
            'amount_base' => ($currency === $base) ? $allocated : erp_home_allocation_read($invoice_id, $allocated, (float) $exchange_rate, $ledger_id)['base'],
            'doc_date' => $shared['doc_date'],
            'created_by' => $shared['created_by'],
        ))) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail(lang('The receipt was not saved.') . ' ' . $error);
        }

        if (($exact !== null) && !erp_cash_rounding_post(array('account_id' => $account_id, 'direction' => 'collection') + $shared, $cash_id, $exact, $invoice, $open - $allocated)) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail(lang('The receipt was not saved.') . ' ' . $error);
        }

        // Once a foreign invoice is paid off, the base-currency sides no longer
        // agree by whatever the rate did between issue and receipt; the gap is
        // posted here, in the same transaction as the receipt that closed it.
        if (erp_fx_auto_diff()) {
            $status_now = (string) db_value("SELECT status FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

            if (($status_now === 'paid') && !erp_fx_post_difference($invoice, (int) $shared['created_by'])) {
                $error = erp_db_error();
                erp_tx_rollback();
                return $fail(lang('The receipt was not saved.') . ' ' . $error);
            }
        }
    }

    // Cash that closes no invoice was rounded only when its caller says so: a refund.
    $exact = ($invoice_id > 0) ? null : erp_cash_rounding_exact($data, 0, $currency);

    if (($exact !== null) && !erp_cash_rounding_post(array('account_id' => $account_id, 'direction' => $is_collection ? 'collection' : 'payment') + $shared, $cash_id, $exact)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The receipt was not saved.') . ' ' . $error);
    }

    // The order's return may have given this money back as store credit
    // before the receipt was recorded.
    if ($is_collection && !erp_store_credit_catch_up($order_id, $invoice_id, (int) $shared['created_by'])) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The receipt was not saved.') . ' ' . $error);
    }

    if (!erp_cash_refresh_balance($cash_account_id) || !erp_account_refresh_balance($account_id)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The receipt was not saved.') . ' ' . $error);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The receipt was not saved.') . ' ' . $error);
    }

    erp_event_receipt($cash_id, 'erp.receipt.created', $invoice_id);

    return array('success' => true, 'cash_id' => $cash_id, 'account_id' => $ledger_id, 'amount_base' => $shared['amount_base'],
        'settled' => $allocated, 'error' => '');
}

/**
 * Why the amount that arrived cannot be taken on a transfer between two
 * tills in one currency, or '': there what arrives is what left, so another
 * figure is refused rather than dropped without a word.
 *
 * @param string $currency  the currency both tills are kept in
 * @param int    $amount    minor units that left
 * @param int    $received  minor units said to have arrived, 0 for not said
 * @return string
 */
function erp_transfer_received_refusal($currency, $amount, $received)
{
    if (((int) $received === 0) || ((int) $received === (int) $amount)) {
        return '';
    }

    return lang(array(
        'string' => 'Both accounts are kept in {var:1}, so the amount that arrived has to be the amount that left.',
        'vars' => array((string) $currency),
    ));
}

/**
 * The two rows of a transfer between tills of two currencies.
 *
 * Each row keeps its own till's currency and amount. A row in the store's
 * currency is its own base figure; a foreign one is worth its amount at the
 * rate recorded for the day, as every other movement of a foreign till is.
 * The till's own average is not used: its opening figure has no base value,
 * and a movement dated back later would change what was already written.
 * A foreign row with no recorded rate takes the other row's base figure, so
 * the two amounts make its rate and there is no difference.
 *
 * What the rate did between them is the arriving base figure less the
 * leaving one; the pair holds it, nothing else is written.
 *
 * @param string      $from_currency
 * @param string      $to_currency
 * @param int         $amount      minor units that left, in $from_currency
 * @param int         $received    minor units that arrived, in $to_currency
 * @param string      $base        erp_base_currency()
 * @param string      $date        Y-m-d, the transfer's date
 * @param array|false $from_known  erp_fx_rate_for() of $from_currency
 * @param array|false $to_known    erp_fx_rate_for() of $to_currency
 * @return array  error ('' when fine), field (the box the error belongs on:
 *                amount or amount_received), out, in (the rows' money, for
 *                erp_cash_post()), difference (base minor units, below 0 a loss)
 */
function erp_transfer_sides($from_currency, $to_currency, $amount, $received, $base, $date, $from_known, $to_known)
{
    $fail = function ($message, $field) {
        return array('error' => $message, 'field' => $field, 'out' => array(), 'in' => array(), 'difference' => 0);
    };

    if ((int) $received <= 0) {
        return $fail(lang(array(
            'string' => 'The two accounts are kept in different currencies ({var:1} and {var:2}): enter the amount that arrived too.',
            'vars' => array($from_currency, $to_currency),
        )), 'amount_received');
    }

    $given = array(
        'amount' => array((int) $amount, (string) $from_currency, $from_known),
        'amount_received' => array((int) $received, (string) $to_currency, $to_known),
    );
    $rows = array();

    foreach ($given as $field => $side) {
        list($minor, $currency, $known) = $side;

        if ($currency === (string) $base) {
            $rate = 1.0;
            $rate_date = (string) $date;
            $source = 'base';
        } elseif (is_array($known) && ((float) ($known['rate'] ?? 0) > 0)) {
            $rate = (float) $known['rate'];
            $rate_date = (string) ($known['rate_date'] ?? $date);
            $source = (string) ($known['source'] ?? '');
        } else {
            continue;
        }

        if (($refusal = erp_receipt_rate_refusal($minor, $rate)) !== '') {
            return $fail($refusal, $field);
        }

        $rows[$field] = array('amount' => $minor, 'currency' => $currency, 'exchange_rate' => $rate,
            'exchange_rate_date' => $rate_date, 'exchange_rate_source' => $source, 'amount_base' => erp_home_value($minor, $rate));
    }

    if (empty($rows)) {
        return $fail(lang(array(
            'string' => 'No exchange rate is recorded for {var:1} or {var:2} on {var:3}. Run Update Exchange Rates, then record the transfer.',
            'vars' => array($from_currency, $to_currency, prepare_form_data_for_output((string) $date, 'date')),
        )), 'amount');
    }

    foreach ($given as $field => $side) {
        if (isset($rows[$field])) {
            continue;
        }

        $other = reset($rows);
        $rate = ($side[0] > 0) ? ($other['amount_base'] / $side[0]) : 0.0;

        // Amounts so far apart that the rate column would keep nothing, or
        // more than it can hold.
        if (((float) erp_rate_text($rate) <= 0) || (erp_exchange_rate_refusal($rate) !== '')) {
            return $fail(lang('The two amounts do not make a possible exchange rate. Check what left and what arrived.'), 'amount_received');
        }

        $rows[$field] = array('amount' => $side[0], 'currency' => $side[1], 'exchange_rate' => (float) erp_rate_text($rate),
            'exchange_rate_date' => (string) $date, 'exchange_rate_source' => 'manual', 'amount_base' => $other['amount_base']);
    }

    return array('error' => '', 'field' => '', 'out' => $rows['amount'], 'in' => $rows['amount_received'],
        'difference' => $rows['amount_received']['amount_base'] - $rows['amount']['amount_base']);
}

/**
 * What both rows of a transfer are written with, or why it cannot be: the
 * same answer for the screen, the API and its dry run.
 *
 * Two tills in one currency move one amount at one rate. Two currencies take
 * both amounts (erp_transfer_sides()).
 *
 * @param string|null $from_stored  the From till's currency (erp_till_money_currency())
 * @param string|null $to_stored    the To till's
 * @param int         $amount       minor units that left
 * @param int         $received     minor units that arrived, 0 for not said
 * @param string      $date         Y-m-d
 * @param mixed       $sent_rate    a rate the caller was given, used in one
 *                                  currency when none is recorded
 * @return array  erp_transfer_sides()'s; field is exchange_rate when one
 *                foreign currency has no rate, or one that cannot be stored
 */
function erp_transfer_money($from_stored, $to_stored, $amount, $received, $date, $sent_rate = 0)
{
    $base = erp_base_currency();
    $from_currency = erp_transfer_till_currency($from_stored, $base);
    $to_currency = erp_transfer_till_currency($to_stored, $base);

    if ($from_currency !== $to_currency) {
        return erp_transfer_sides($from_currency, $to_currency, $amount, $received, $base, $date,
            erp_fx_rate_for($from_currency, $date), erp_fx_rate_for($to_currency, $date));
    }

    $fail = function ($message, $field) {
        return array('error' => $message, 'field' => $field, 'out' => array(), 'in' => array(), 'difference' => 0);
    };

    if (($refusal = erp_transfer_received_refusal($from_currency, $amount, $received)) !== '') {
        return $fail($refusal, 'amount_received');
    }

    $rate = 1.0;

    if ($from_currency !== $base) {
        $rate = erp_transfer_rate_pick(erp_fx_rate_for($from_currency, $date), $sent_rate);

        // Without a rate the base figures came out one to one: a transfer
        // of 1,000 USD counted as 1,000 in the store's currency.
        if ($rate <= 0) {
            return $fail(lang(array(
                'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates, then record the transfer.',
                'vars' => array($from_currency, prepare_form_data_for_output((string) $date, 'date')),
            )), 'exchange_rate');
        }

        // A rate sent by the API stands in when none is recorded: one the
        // rate column cannot store, or a base figure past the integer
        // range, is refused before either row is written.
        if (($refusal = erp_receipt_rate_refusal($amount, $rate)) !== '') {
            return $fail($refusal, erp_receipt_rate_refusal_field($amount, $rate));
        }
    }

    $row = array('amount' => (int) $amount, 'currency' => $from_currency, 'exchange_rate' => $rate);

    return array('error' => '', 'field' => '', 'out' => $row, 'in' => $row, 'difference' => 0);
}

/**
 * Move money between two of the shop's own accounts.
 *
 * Two till movements and no ledger entry: nobody's debt changed, the money only
 * moved. They point at each other through transfer_pair_id so the pair reads as
 * one move. Between two currencies each row keeps its own till's, and the gap
 * between their base figures is the exchange difference (erp_transfer_sides()).
 *
 * @param array $data  from_id, to_id, amount (kurus that left), amount_received
 *                     (kurus that arrived, between two currencies), doc_date,
 *                     description, created_by; allow_below_zero lets the transfer take a
 *                     cash till below zero, allow_inactive_till lets it
 *                     use a till taken off and allow_future_date lets it carry
 *                     a date after today, for the cheque module only
 * @return array ['success' => bool, 'out_id' => int, 'in_id' => int, 'error' => string,
 *                'field' => string (the box a refused amount belongs on, else ''),
 *                'difference' => int (base kurus, below 0 a loss)]
 */
function erp_post_transfer($data)
{
    $from_id = (int) ($data['from_id'] ?? 0);
    $to_id = (int) ($data['to_id'] ?? 0);
    $amount = (int) ($data['amount'] ?? 0);

    $fail = function ($message, $field = '') {
        return array('success' => false, 'out_id' => 0, 'in_id' => 0, 'error' => $message, 'field' => $field, 'difference' => 0);
    };

    if ($amount <= 0) {
        return $fail(lang('Enter an amount greater than zero.'));
    }
    if (($from_id <= 0) || ($to_id <= 0)) {
        return $fail(lang('Choose both accounts.'));
    }
    if (($refusal = erp_lock_refusal((string) ($data['doc_date'] ?? date('Y-m-d')))) !== '') {
        return $fail($refusal);
    }
    if (empty($data['allow_future_date']) && (($refusal = erp_till_future_date_refusal((string) ($data['doc_date'] ?? ''))) !== '')) {
        return $fail($refusal);
    }
    if ($from_id === $to_id) {
        return $fail(lang('Choose two different accounts.'));
    }
    foreach (array($from_id, $to_id) as $till_id) {
        if (($refusal = erp_cash_till_refusal($till_id, !empty($data['allow_inactive_till']))) !== '') {
            return $fail($refusal);
        }
    }

    // Each till's balance stays a plain sum: a row is written in the
    // currency of the till it belongs to.
    $money = erp_transfer_money(
        erp_till_id_money_currency($from_id),
        erp_till_id_money_currency($to_id),
        $amount, (int) ($data['amount_received'] ?? 0), (string) ($data['doc_date'] ?? date('Y-m-d')), $data['exchange_rate'] ?? 0
    );

    if ($money['error'] !== '') {
        return $fail($money['error'], $money['field']);
    }

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    // Both tills at once: two transfers in opposite directions would each
    // hold one and wait for the other.
    if (!erp_lock_rows('erp_cash_accounts', array($from_id, $to_id))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The transfer was not saved.') . ' ' . $error);
    }

    // A cash till pays only what it holds, read under its row lock; the
    // cheque module's own transfers skip this (erp_post_receipt_check()).
    if (empty($data['allow_below_zero'])
        && (($refusal = erp_till_outflow_refusal($from_id, $amount, (string) ($data['doc_date'] ?? ''))) !== '')) {
        erp_tx_rollback();
        return $fail($refusal);
    }

    $shared = array(
        'doc_date' => $data['doc_date'] ?? date('Y-m-d'),
        'description' => $data['description'] ?? '',
        'created_by' => $data['created_by'] ?? 0,
        'doc_type' => 'transfer',
        'payment_method' => 'transfer',
    );

    $out_id = erp_cash_post($shared + array('cash_account_id' => $from_id, 'direction' => 'out') + $money['out']);

    if ($out_id === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The transfer was not saved.') . ' ' . $error);
    }

    $in_id = erp_cash_post($shared + array('cash_account_id' => $to_id, 'direction' => 'in') + $money['in']);

    if ($in_id === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The transfer was not saved.') . ' ' . $error);
    }

    $paired = erp_query("UPDATE erp_cash_transactions
        SET transfer_pair_id = CASE id WHEN '" . $out_id . "' THEN '" . $in_id . "' ELSE '" . $out_id . "' END,
            doc_id = '" . $out_id . "'
        WHERE id IN ('" . $out_id . "', '" . $in_id . "')");

    if (($paired === false)
        || !erp_cash_refresh_balance($from_id)
        || !erp_cash_refresh_balance($to_id)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The transfer was not saved.') . ' ' . $error);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(lang('The transfer was not saved.') . ' ' . $error);
    }

    return array('success' => true, 'out_id' => $out_id, 'in_id' => $in_id, 'error' => '', 'field' => '', 'difference' => $money['difference']);
}

/**
 * One receipt or payment: the till movement with its ledger twin, the till
 * and the account it names, and the reversal that cancelled it, if any.
 *
 * @param int $cash_id
 * @return array|null  null for an id that is not a receipt or a payment
 */
function erp_receipt($cash_id)
{
    $row = db_item("SELECT c.*, t.name AS cash_account_name, t.currency AS till_currency,
            " . erp_account_copy_select('erp_cash_transactions', 'c', 'a') . ",
            (SELECT l.id FROM erp_account_transactions l WHERE l.doc_type = c.doc_type AND l.doc_id = c.id LIMIT 1) AS ledger_id,
            (SELECT r.id FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = c.id LIMIT 1) AS reversal_id
        FROM erp_cash_transactions c
        LEFT JOIN erp_cash_accounts t ON c.cash_account_id = t.id
        LEFT JOIN erp_accounts a ON c.account_id = a.id
        WHERE c.id = '" . (int) $cash_id . "' AND c.doc_type IN ('collection', 'payment')
        LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Whether a receipt has been cancelled.
 *
 * The reversal row is the fact; there is no flag to fall out of step with it.
 *
 * @param int $cash_id
 * @return bool
 */
function erp_receipt_is_cancelled($cash_id)
{
    return ((int) db_value("SELECT COUNT(*) FROM erp_cash_transactions
        WHERE doc_type = 'cancel' AND doc_id = '" . (int) $cash_id . "'") > 0);
}

/**
 * The refusal for a receipt or payment that already has its reversal, in
 * the movement's own words; '' while it is live. The screen and
 * POST /erp/receipts/{id}/cancel both answer with it.
 *
 * @param array $receipt A row with direction and reversal_id.
 * @return string
 */
function erp_receipt_cancelled_refusal(array $receipt)
{
    if ((int) ($receipt['reversal_id'] ?? 0) <= 0) {
        return '';
    }

    return ((string) ($receipt['direction'] ?? '') === 'out')
        ? lang('That payment has already been cancelled.')
        : lang('That receipt has already been cancelled.');
}

/**
 * What erp_receipt_cancel() refuses before it writes anything, so a
 * rehearsal meets the same refusals: a receipt that exists and is not
 * cancelled, not a cheque's movement, outside a locked period, a reason,
 * and its ledger row.
 *
 * @param int    $cash_id
 * @param string $reason
 * @return array ['error' => string, '' when it can be cancelled; 'receipt', 'ledger']
 */
function erp_receipt_cancel_check($cash_id, $reason)
{
    $refuse = function ($message) {
        return array('error' => $message, 'receipt' => null, 'ledger' => null);
    };

    $receipt = erp_receipt((int) $cash_id);

    if ($receipt === null) {
        return $refuse(lang('The receipt could not be found.'));
    }

    if (($refusal = erp_receipt_cancelled_refusal($receipt)) !== '') {
        return $refuse($refusal);
    }

    // A cheque's or note's movement changes with the cheque
    // (erp_cheque_receipt_refusal()).
    $cheque = function_exists('erp_cheque_for_cash') ? erp_cheque_for_cash((int) $receipt['id']) : null;

    if ($cheque !== null) {
        return $refuse(erp_cheque_receipt_refusal($cheque));
    }

    // A receipt inside a closed period stays: cancelling it would change
    // what was filed.
    if (($refusal = erp_lock_refusal((string) $receipt['doc_date'])) !== '') {
        return $refuse($refusal);
    }

    if (($refusal = erp_held_deposit_cancel_refusal((int) $receipt['id'])) !== '') {
        return $refuse($refusal);
    }

    $reason = trim((string) $reason);

    if ($reason === '') {
        return $refuse(lang('The reason is required.'));
    }

    $ledger_id = (int) $receipt['ledger_id'];
    $ledger = ($ledger_id > 0) ? db_item("SELECT * FROM erp_account_transactions WHERE id = '" . $ledger_id . "' LIMIT 1") : null;

    if (!is_array($ledger)) {
        return $refuse(lang('The receipt could not be found.'));
    }

    return array('error' => '', 'receipt' => $receipt, 'ledger' => $ledger);
}

/**
 * The invoices that ask for money again once a movement's allocations are
 * off. One its returns cover without that money stays closed.
 *
 * @param array      $settlements  erp_txn_settlements() rows
 * @param array|null $returned     invoice id => its returns, kurus; null reads them
 * @return int[]
 */
function erp_txn_reopened_ids(array $settlements, $returned = null)
{
    $ids = array();

    if ($returned === null) {
        $returned = erp_invoices_returned_totals(array_map(function ($settlement) {
            return array('id' => (int) $settlement['invoice_id']);
        }, $settlements));
    }

    foreach ($settlements as $settlement) {
        $invoice_id = (int) $settlement['invoice_id'];

        if (($invoice_id > 0) && erp_invoice_open_amount(array(
            'id' => $invoice_id,
            'doc_type' => (string) $settlement['invoice_doc_type'],
            'status' => (string) $settlement['invoice_status'],
            'grand_total' => (int) $settlement['grand_total'],
            'paid_total' => (int) $settlement['paid_total'] - (int) $settlement['amount'],
        ), (int) ($returned[$invoice_id] ?? 0)) > 0) {
            $ids[] = $invoice_id;
        }
    }

    return $ids;
}

/**
 * Take every allocation off one ledger movement and work out again each
 * invoice it closed, inside the caller's transaction. Used when the money
 * behind the movement is withdrawn: a cancelled receipt, a bounced cheque.
 * The difference written when it brought the account to zero goes with it, at
 * the commit (erp_fx_square_settle()).
 *
 * @param int    $ledger_id   erp_account_transactions.id
 * @param int    $created_by
 * @param string $left        the date of the row that turns the movement round
 * @return int[]|false  The reopened invoice ids (erp_txn_reopened_ids()), false on a failed write
 */
function erp_txn_unsettle_all($ledger_id, $created_by = 0, $left = '')
{
    $settlements = erp_txn_settlements((int) $ledger_id);

    // Every invoice before the first exchange difference locks the account.
    if (!erp_lock_rows('erp_invoices', array_column($settlements, 'invoice_id'))) {
        return false;
    }

    $reopened = erp_txn_reopened_ids($settlements);
    $GLOBALS['_erp_tx_withdrawn'][] = (int) $ledger_id;

    if (!erp_store_credit_withdraw_difference((int) $ledger_id, (int) $created_by, $left)) {
        return false;
    }

    foreach ($settlements as $settlement) {
        $invoice_id = (int) $settlement['invoice_id'];

        if (!erp_unsettle((int) $settlement['id'], (int) $created_by)
            || (($invoice_id > 0) && !erp_settlement_after_reopen($invoice_id, (string) $settlement['invoice_currency'], (int) $created_by, $left))) {
            return false;
        }
    }

    return $reopened;
}

/**
 * Cancel a receipt or a payment that should never have been recorded.
 *
 * Both halves are reversed, never deleted: the till gets the opposite
 * movement and so does the account, each with the original's amount,
 * currency, rate and base figure, so the pair nets to nothing whatever the
 * rate is today. The allocations the receipt carried go first, and each
 * invoice they closed is worked out again; a foreign invoice that stops being
 * paid loses the exchange difference its closing posted. The reversal rows
 * are dated today and point back at the receipt through doc_type 'cancel',
 * which is also what marks the receipt as cancelled.
 *
 * @param int    $cash_id
 * @param string $reason
 * @param int    $created_by
 * @return array ['success' => bool, 'reversal_id' => int, 'reopened' => int[], 'error' => string]
 */
function erp_receipt_cancel($cash_id, $reason, $created_by = 0)
{
    $fail = function ($message) {
        return array('success' => false, 'reversal_id' => 0, 'reopened' => array(), 'error' => $message);
    };

    $checked = erp_receipt_cancel_check($cash_id, $reason);

    if ($checked['error'] !== '') {
        return $fail($checked['error']);
    }

    $receipt = $checked['receipt'];
    $ledger = $checked['ledger'];
    $ledger_id = (int) $receipt['ledger_id'];
    $reason = trim((string) $reason);

    $cash_id = (int) $receipt['id'];
    $account_id = (int) $receipt['account_id'];
    $created_by = (int) $created_by;

    // Stored with the row, so a payment has to say payment from the start.
    $vars = array(erp_receipt_name($receipt), prepare_form_data_for_output((string) $receipt['doc_date'], 'date'), $reason);
    $description = mb_substr(((string) $receipt['direction'] === 'out')
        ? lang(array('string' => 'Cancellation of payment {var:1} dated {var:2}: {var:3}', 'vars' => $vars))
        : lang(array('string' => 'Cancellation of receipt {var:1} dated {var:2}: {var:3}', 'vars' => $vars)), 0, 255);

    // Read before the transaction, so that what it reads under the locks
    // below is what the requests it waited for have committed.
    $invoice_ids = array_column(erp_txn_settlements($ledger_id), 'invoice_id');

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    // The till before its movement (erp_lock_rows()): a receipt being saved
    // holds the till while its balance reads this row.
    if (!erp_lock_rows('erp_cash_accounts', array((int) $receipt['cash_account_id']))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // Asked again under the receipt's row lock: the check above ran before
    // the transaction, so two presses (two tabs, a resent form, two API
    // calls) both passed it and each posted a reversal pair, moving the till
    // and the account back twice. The second waits for the first to commit,
    // and the first plain read of the transaction sees the reversal it
    // wrote. That read takes no lock: one that finds no row locks the gap,
    // and two cancels in different tills would each wait for the other's.
    db_item("SELECT id FROM erp_cash_transactions WHERE id = '" . $cash_id . "' LIMIT 1 FOR UPDATE");

    if (is_array(db_item("SELECT id FROM erp_cash_transactions
        WHERE doc_type = 'cancel' AND doc_id = '" . $cash_id . "' LIMIT 1"))) {
        erp_tx_rollback();
        return $fail(((string) $receipt['direction'] === 'out')
            ? lang('That payment has already been cancelled.')
            : lang('That receipt has already been cancelled.'));
    }

    // And so is what was given back of a deposit meanwhile.
    if (($refusal = erp_held_deposit_cancel_refusal($cash_id)) !== '') {
        erp_tx_rollback();
        return $fail($refusal);
    }

    if (!erp_lock_rows('erp_invoices', $invoice_ids)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // The allocations first: the invoices they closed have to ask for their
    // money again before the movement that paid them is turned around. The
    // cash rounding goes with the receipt.
    $reopened = !erp_cash_rounding_take_back($cash_id, $created_by) ? false : erp_txn_unsettle_all($ledger_id, $created_by, date('Y-m-d'));

    if ($reopened === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(($error !== '') ? $error : lang('The receipt could not be cancelled.'));
    }

    $shared = array(
        'doc_date' => date('Y-m-d'),
        'amount' => (int) $receipt['amount'],
        'currency' => (string) $receipt['currency'],
        'exchange_rate' => (float) $receipt['exchange_rate'],
        'exchange_rate_date' => (string) $receipt['exchange_rate_date'],
        'exchange_rate_source' => (string) $receipt['exchange_rate_source'],
        'doc_type' => 'cancel',
        'doc_id' => $cash_id,
        'description' => $description,
        'created_by' => $created_by,
    );

    $reversal_id = erp_cash_post($shared + array(
        'cash_account_id' => (int) $receipt['cash_account_id'],
        'direction' => ((string) $receipt['direction'] === 'in') ? 'out' : 'in',
        'amount_base' => (int) $receipt['amount_base'],
        'account_id' => $account_id,
        'payment_method' => (string) $receipt['payment_method'],
        'account_copy' => erp_account_copy_held('erp_cash_transactions', $cash_id),
    ));

    if ($reversal_id === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // The account's side turns around too. It is an adjustment, not a
    // collection: nothing was collected, something recorded was withdrawn.
    $posted = erp_account_post($shared + array(
        'account_id' => $account_id,
        'kind' => 'adjustment',
        'direction' => ((string) $ledger['direction'] === 'debit') ? 'credit' : 'debit',
        'amount_base' => (int) $ledger['amount_base'],
        'reverses' => $ledger_id,
        'held_deposit' => ((int) ($ledger['held_deposit'] ?? 0) > 0) ? 2 : 0,
    ));

    if ($posted === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    if (!erp_cash_refresh_balance((int) $receipt['cash_account_id']) || !erp_account_refresh_balance($account_id)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    erp_event_receipt($cash_id, 'erp.receipt.cancelled');

    return array('success' => true, 'reversal_id' => (int) $reversal_id, 'reopened' => array_values($reopened), 'error' => '');
}
