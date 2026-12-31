<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - closing a small remainder nobody will collect.
 *
 * A transfer comes in three cents short, the customer stops buying, and the
 * three cents stay in the balance, the aging report and the reminders for
 * good. "Close the remainder" gives them up: one entry on the account (kind
 * writeoff, doc_type remainder), allocated to the invoice as a receipt is, so
 * everything that asks what is open finds nothing. No till moves and the
 * invoice does not change: neither do its lines nor its tax. A supplier's
 * invoice is the mirror image, and what the supplier lets go is income.
 *
 * It is somebody's press, never a job's, and only up to the limit the store
 * set (erp_remainder_limit in config_text, minor units of the base currency,
 * no row for never). An amount above the limit is a debt, not a remainder.
 *
 * One is written without a press (erp_remainder_lowered()): the minor units an
 * invoice of several orders was issued lower for as an e-document. The
 * customer owes what that document says, so the limit is not asked. Its
 * entry's created_by is 0, which is how it is known, and it goes by itself
 * once the document no longer stands.
 *
 * An invoice is never overpaid: an allocation takes no more than the invoice
 * is short of and the rest stays on the account. That money is the
 * customer's, so there is nothing here that keeps it.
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

// The highest limit taken, in minor units.
define('ERP_REMAINDER_LIMIT_MAX', 4294967295);

/* ----------------------------------------------------------------- the limit */

/**
 * Whether the table that holds the limit is there.
 *
 * @return bool
 */
function erp_remainder_ready()
{
    return pg_schema_has('config_text');
}

/**
 * The largest remainder that may be closed, in minor units of the base
 * currency; 0 for never.
 *
 * @return int
 */
function erp_remainder_limit()
{
    return max(0, (int) pg_config_text('erp_remainder_limit'));
}

/**
 * The limit as its box holds it: the currency's own decimals and the
 * reader's separators, no symbol. Pure.
 *
 * @param int    $minor
 * @param string $code        the base currency
 * @param array  $separators  erp_number_separators()
 * @return string
 */
function erp_remainder_limit_text($minor, $code, $separators)
{
    return number_format(max(0, (int) $minor) / 100, pg_currency_written_decimals($code), $separators['decimal'], $separators['thousands']);
}

/**
 * The limit read from what was typed, in minor units, or null for something
 * that is no amount of this currency. Empty is 0.
 *
 * The reader's own decimal mark is always one: in Kuwait 0.500 is half a
 * dinar. The other mark groups thousands when three digits follow it and is
 * taken as the decimal mark otherwise. Every amount is kept in hundredths, so
 * a third decimal other than 0 is refused, and so is any decimal of a
 * currency that has none. Pure.
 *
 * @param mixed  $text
 * @param string $code
 * @param array  $separators  erp_number_separators()
 * @return int|null
 */
function erp_remainder_limit_read($text, $code, $separators)
{
    $text = is_scalar($text) ? preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', (string) $text) : null;

    if ($text === '') {
        return 0;
    }

    if (($text === null) || !preg_match('/^[0-9]+(?:[.,][0-9]+)*$/', $text)) {
        return null;
    }

    $mark = ($separators['decimal'] === ',') ? ',' : '.';
    $group = ($mark === ',') ? '.' : ',';

    if (preg_match('/^[0-9]{1,3}(?:' . preg_quote($group, '/') . '[0-9]{3})+(?:' . preg_quote($mark, '/') . '[0-9]+)?$/', $text) && ($text[0] !== '0')) {
        $text = str_replace($group, '', $text);
    }

    $text = str_replace(',', '.', $text);

    if (!preg_match('/^([0-9]{1,10})(?:\.([0-9]+))?$/', $text, $parts)) {
        return null;
    }

    $fraction = rtrim($parts[2] ?? '', '0');

    if (strlen($fraction) > min(2, pg_currency_written_decimals($code))) {
        return null;
    }

    $minor = ((int) $parts[1] * 100) + (int) str_pad($fraction, 2, '0');

    return ($minor <= ERP_REMAINDER_LIMIT_MAX) ? $minor : null;
}

/**
 * Why a typed limit is not saved, or '' when it is fine.
 *
 * @param mixed $text
 * @return string
 */
function erp_remainder_limit_refusal($text)
{
    if (erp_remainder_limit_read($text, erp_base_currency(), erp_number_separators()) !== null) {
        return '';
    }

    return (pg_currency_written_decimals(erp_base_currency()) === 0)
        ? lang(array('string' => 'Enter the largest remainder as a whole amount in {var:1}, or 0.', 'vars' => erp_base_currency()))
        : lang(array('string' => 'Enter the largest remainder as an amount in {var:1} with at most two decimals, or 0.', 'vars' => erp_base_currency()));
}

/**
 * Save the limit; a change is logged.
 *
 * @param mixed $text  as typed
 * @return array ['success' => bool, 'field' => string, 'error' => string]
 */
function erp_remainder_limit_save($text)
{
    if (!erp_remainder_ready()) {
        return array('success' => false, 'field' => 'erp_remainder_limit', 'error' => lang('The settings could not be saved.'));
    }

    if (($refusal = erp_remainder_limit_refusal($text)) !== '') {
        return array('success' => false, 'field' => 'erp_remainder_limit', 'error' => $refusal);
    }

    $before = erp_remainder_limit();
    $limit = erp_remainder_limit_read($text, erp_base_currency(), erp_number_separators());

    if ($limit !== $before) {
        if (!pg_config_text_save('erp_remainder_limit', ($limit > 0) ? (string) $limit : '')) {
            return array('success' => false, 'field' => 'erp_remainder_limit', 'error' => lang('The settings could not be saved.'));
        }

        log_activity(pg_log_lang(array(
            'string' => 'erp limit for closing a small remainder was changed from {var:1} to {var:2}',
            'vars' => array(erp_money_out($before), erp_money_out($limit)),
        )));
    }

    return array('success' => true, 'field' => '', 'error' => '');
}

/* ------------------------------------------------------------- what is asked */

/**
 * What an open amount is worth in the base currency at the rate its invoice
 * was booked at, which is what the limit is compared with. Pure but for the
 * base currency.
 *
 * @param array $invoice  currency, exchange_rate, grand_total_base
 * @param int   $open     minor units of the invoice's currency
 * @return int|null  null for a foreign invoice without a rate
 */
function erp_remainder_worth($invoice, $open)
{
    if (erp_document_in_base($invoice)) {
        return (int) $open;
    }

    $rate = (float) ($invoice['exchange_rate'] ?? 0);

    return ($rate > 0) ? erp_home_value((int) $open, $rate, array((int) ($invoice['grand_total_base'] ?? 0))) : null;
}

/**
 * Why the remainder of an invoice cannot be closed, or '' when it can. The
 * right to do it and the period lock are asked beside it.
 *
 * @param array $invoice  doc_type, status, currency, exchange_rate
 * @param int   $open     erp_invoice_open_amount()
 * @param int   $limit    erp_remainder_limit()
 * @return string
 */
function erp_remainder_refusal($invoice, $open, $limit)
{
    if (((string) $invoice['doc_type'] !== 'invoice') || !in_array((string) $invoice['status'], array('issued', 'partially_paid'), true) || ((int) $open <= 0)) {
        return lang('That invoice is already closed.');
    }

    if ((int) $limit <= 0) {
        return lang('Closing a small remainder is switched off in the accounting settings.');
    }

    $worth = erp_remainder_worth($invoice, $open);

    if (($worth === null) || ($worth > (int) $limit)) {
        return lang(array(
            'string' => 'What is open on this invoice is above the largest remainder that may be closed ({var:1}).',
            'vars' => erp_money_out((int) $limit),
        ));
    }

    return '';
}

/**
 * The base value a remainder is booked at: what the invoice is still booked
 * for once every allocation is taken off at the invoice's own rate.
 *
 * Converted on its own, two cents could round a hundredth away from the rest
 * of the document, and closing the invoice would then post that hundredth as
 * an exchange difference nobody made. What the receipts' own rates did still
 * comes out as one (erp_fx_post_difference()). Pure.
 *
 * @param int   $booked       the invoice's base total less its returns'
 * @param int[] $allocations  what is allocated, in the invoice's currency
 * @param float $rate         the invoice's
 * @return int
 */
function erp_remainder_base($booked, $allocations, $rate)
{
    $step = erp_home_step(array((int) $booked));

    foreach ((array) $allocations as $amount) {
        $booked -= erp_to_step((int) $amount, (float) $rate, $step);
    }

    return max(0, (int) $booked);
}

/**
 * The question asked before a remainder is closed: the amount, the account
 * and what it does to the books. Plain text.
 *
 * @param array  $invoice  full_number, direction, currency, exchange_rate
 * @param int    $open
 * @param string $account  the account's name
 * @return string
 */
function erp_remainder_question($invoice, $open, $account)
{
    $amount = erp_money_out_currency((int) $open, (string) $invoice['currency']);

    if (!erp_document_in_base($invoice)) {
        $amount .= ' (' . erp_money_out((int) erp_remainder_worth($invoice, $open)) . ')';
    }

    return lang(array(
        'string' => ((string) $invoice['direction'] === 'purchase')
            ? 'Close the remainder of {var:1} on {var:2}? You will no longer owe it to {var:3}. It is written on the account with today\'s date and counts as income in Profit and loss. The invoice and its tax do not change.'
            : 'Close the remainder of {var:1} on {var:2}? {var:3} will no longer owe it. It is written on the account with today\'s date and counts as given up in Profit and loss. The invoice and its tax do not change.',
        'vars' => array($amount, (string) $invoice['full_number'], (string) $account),
    ));
}

/* ------------------------------------------------------- closing, taking back */

/**
 * Close what is left of an invoice.
 *
 * Every check is made under the locks a receipt takes (erp_lock_rows()), so a
 * second press waits, finds the invoice closed and writes nothing.
 *
 * @param int      $invoice_id
 * @param int      $created_by
 * @param int|null $seen  the open amount the person was asked about; another
 *                        one now is refused. null: whatever is open
 * @return array ['success' => bool, 'amount' => int, 'error' => string]
 */
function erp_remainder_close($invoice_id, $created_by = 0, $seen = null)
{
    return erp_remainder_write($invoice_id, $created_by, function ($invoice, $open) use ($seen) {
        $refusal = erp_remainder_refusal($invoice, $open, erp_remainder_limit());

        if (($refusal === '') && ($seen !== null) && ((int) $seen !== $open)) {
            $refusal = lang('What is open on this invoice has changed since the page was opened. Look at the amount again.');
        }

        return array('amount' => $open, 'refusal' => $refusal);
    }, 'Remainder of {var:1} closed', 'erp remainder of {var:1} on invoice ({var:2}) was closed and given up');
}

/**
 * Give up what an invoice was issued lower for as an e-document, never more
 * than is open on it; nothing where it is paid in full. One entry a sending:
 * one that somebody took back is not written again for the same document.
 *
 * @param int $invoice_id
 * @param int $left  minor units the document is lower
 * @param int $sent  when the document was sent (erp_invoices.edoc_sent_at)
 * @return array ['success' => bool, 'amount' => int, 'error' => string]
 */
function erp_remainder_lowered($invoice_id, $left, $sent)
{
    return erp_remainder_write($invoice_id, 0, function ($invoice, $open) use ($left, $sent) {
        return array('amount' => erp_remainder_lowered_waits((int) $invoice['id'], $left, $open, $sent), 'refusal' => '');
    }, 'Remainder of {var:1} closed: its e-document was issued lower', 'erp remainder of {var:1} on invoice ({var:2}) was given up: its e-document was issued lower');
}

/**
 * What erp_remainder_lowered() has left to give up: 0 once this sending has
 * had its entry, taken back or not.
 *
 * @param int $invoice_id
 * @param int $left  minor units the document is lower
 * @param int $open  erp_invoice_open_amount()
 * @param int $sent  erp_invoices.edoc_sent_at
 * @return int
 */
function erp_remainder_lowered_waits($invoice_id, $left, $open, $sent)
{
    $amount = min(max(0, (int) $left), max(0, (int) $open));

    if ($amount === 0) {
        return 0;
    }

    $written = (int) db_value("SELECT COUNT(*) FROM erp_account_transactions
        WHERE doc_type = 'remainder' AND doc_id = '" . (int) $invoice_id . "' AND created_by = 0 AND created_at >= '" . (int) $sent . "'");

    return ($written > 0) ? 0 : $amount;
}

/**
 * Take back what erp_remainder_lowered() gave up, once the document it stands
 * on does not. Without such an entry there is nothing to do.
 *
 * @param int $invoice_id
 * @param int $created_by
 * @return array ['success' => bool, 'error' => string]
 */
function erp_remainder_lowered_take_back($invoice_id, $created_by = 0)
{
    $standing = erp_remainder_standing($invoice_id, true);

    return ($standing === null)
        ? array('success' => true, 'error' => '')
        : erp_remainder_take_back((int) $standing['settlement_id'], (int) $created_by);
}

/**
 * What an e-document's status asks of the entry: 'give' once it is issued,
 * 'take' once it no longer stands, '' while it is on its way. Pure.
 *
 * @param string $status  erp_invoices.edoc_status
 * @return string
 */
function erp_remainder_edoc_step($status)
{
    if ((string) $status === 'accepted') {
        return 'give';
    }

    return in_array((string) $status, array('none', 'error', 'rejected', 'cancelled'), true) ? 'take' : '';
}

/**
 * Minor units the document of an invoice of several orders is lower at
 * Paraşüt, 0 for any other invoice or provider.
 *
 * @param array $invoice  an erp_invoices row
 * @return int
 */
function erp_remainder_edoc_left($invoice)
{
    if (((string) $invoice['edoc_provider'] !== 'parasut') || ((string) $invoice['doc_type'] !== 'invoice') || ((string) $invoice['direction'] !== 'sales') || (count(erp_invoice_orders($invoice)) < 2)) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/parasut.php');

    return (int) erp_edoc_parasut_invoice_left($invoice);
}

/**
 * What the next question after an e-document's status gives up when the
 * answer is that it was issued. It can close the invoice, so a caller that
 * may not have an order paid is asked about it first.
 *
 * @param array $invoice  an erp_invoices row
 * @return int  minor units
 */
function erp_remainder_edoc_may_give($invoice)
{
    $left = erp_remainder_edoc_left($invoice);

    return ($left > 0) ? erp_remainder_lowered_waits((int) $invoice['id'], $left, erp_invoice_open_amount($invoice), (int) $invoice['edoc_sent_at']) : 0;
}

/**
 * Have the entry of an invoice of several orders follow its e-document at
 * Paraşüt: given up once the document is issued lower, taken back once it is
 * deleted, cancelled or refused. The document's own status is already
 * written, so nothing here stops it: what could not be written (the period
 * is locked) leaves one line in the Site Log when the status changed.
 *
 * @param int  $invoice_id
 * @param bool $changed     whether the status is another than before
 * @param int  $created_by  who took the document back, 0 for nobody
 * @return bool
 */
function erp_remainder_follows_edoc($invoice_id, $changed = true, $created_by = 0)
{
    $invoice = db_item("SELECT id, order_id, doc_type, direction, full_number, status, edoc_provider, edoc_status, edoc_sent_at
        FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

    if (!is_array($invoice) || ((string) $invoice['edoc_provider'] !== 'parasut') || ((string) $invoice['doc_type'] !== 'invoice') || ((string) $invoice['direction'] !== 'sales')) {
        return true;
    }

    $step = erp_remainder_edoc_step((string) $invoice['edoc_status']);

    if ($step === 'take') {
        $done = erp_remainder_lowered_take_back((int) $invoice['id'], (int) $created_by);
        $words = 'erp remainder on invoice ({var:1}) could not be taken back after its e-document: {var:2}';
    } elseif ($step === 'give') {
        $left = erp_remainder_edoc_left($invoice);
        $done = ($left > 0) ? erp_remainder_lowered((int) $invoice['id'], $left, (int) $invoice['edoc_sent_at']) : array('success' => true);
        $words = 'erp remainder on invoice ({var:1}) stays open, its e-document was issued lower: {var:2}';
    } else {
        return true;
    }

    if (empty($done['success']) && $changed) {
        log_activity(pg_log_lang(array('string' => $words, 'vars' => array((string) $invoice['full_number'], (string) $done['error']))));
    }

    return !empty($done['success']);
}

/**
 * What the e-Document card adds to the amount the document is lower: that it
 * was taken off the account, or that it is still open here. '' where the
 * document is not issued yet or nothing is open. Pure but for lang().
 *
 * @param array      $invoice   an erp_invoices row
 * @param array|null $standing  erp_remainder_standing() of the document
 * @param int        $open      erp_invoice_open_amount()
 * @param int        $left      minor units the document is lower
 * @return string
 */
function erp_remainder_lowered_note($invoice, $standing, $open, $left)
{
    $currency = (string) ($invoice['currency'] ?? '');

    if (is_array($standing)) {
        return lang(array('string' => '{var:1} was taken off the account, so the customer owes what the document says.', 'vars' => erp_money_out_currency((int) $standing['amount'], $currency)));
    }

    $open = min((int) $open, (int) $left);

    if (($open <= 0) || (erp_remainder_edoc_step((string) ($invoice['edoc_status'] ?? '')) !== 'give')) {
        return '';
    }

    return lang(array('string' => '{var:1} of it is still open on this invoice.', 'vars' => erp_money_out_currency($open, $currency)));
}

/**
 * Write one remainder entry and allocate it to its invoice.
 *
 * @param int      $invoice_id
 * @param int      $created_by
 * @param callable $pick  function ($invoice, $open): amount, refusal; asked
 *                        under the locks. An amount of 0 writes nothing
 * @param string   $text  the entry's words, {var:1} the invoice's number
 * @param string   $log   the audit trail's, {var:1} the amount, {var:2} the number
 * @return array ['success' => bool, 'amount' => int, 'error' => string]
 */
function erp_remainder_write($invoice_id, $created_by, $pick, $text, $log)
{
    $invoice_id = (int) $invoice_id;
    $today = date('Y-m-d');

    $fail = function ($message) {
        return array('success' => false, 'amount' => 0, 'error' => ($message !== '') ? $message : lang('The remainder could not be closed.'));
    };
    $undo = function () use ($fail) {
        $error = erp_db_error();
        erp_tx_rollback();

        return $fail($error);
    };

    if (($refusal = erp_lock_refusal($today)) !== '') {
        return $fail($refusal);
    }

    $account_id = (int) db_value("SELECT account_id FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if ($account_id <= 0) {
        return $fail(lang('The invoice could not be found.'));
    }

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    if (!erp_lock_rows('erp_invoices', array($invoice_id)) || !erp_lock_rows('erp_accounts', array($account_id))) {
        return $undo();
    }

    $invoice = db_item("SELECT id, account_id, direction, doc_type, full_number, status, currency, exchange_rate, exchange_rate_date,
            exchange_rate_source, grand_total, grand_total_base, paid_total
        FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1 FOR UPDATE");

    if (!is_array($invoice) || ((int) $invoice['account_id'] !== $account_id)) {
        erp_tx_rollback();

        return $fail(lang('The invoice could not be found.'));
    }

    $open = erp_invoice_open_amount($invoice);
    $picked = $pick($invoice, $open);
    $amount = (int) $picked['amount'];

    if ((string) $picked['refusal'] !== '') {
        erp_tx_rollback();

        return $fail((string) $picked['refusal']);
    }

    if ($amount <= 0) {
        erp_tx_rollback();

        return array('success' => true, 'amount' => 0, 'error' => '');
    }

    $in_base = erp_document_in_base($invoice);
    $amount_base = $amount;

    if (!$in_base) {
        $returned_base = (int) db_value("SELECT COALESCE(SUM(grand_total_base), 0) FROM erp_invoices
            WHERE parent_invoice_id = '" . $invoice_id . "' AND doc_type = 'return' AND status <> 'cancelled'");
        $amount_base = erp_remainder_base(
            (int) $invoice['grand_total_base'] - $returned_base,
            array_column((array) db_items("SELECT s.amount FROM " . pg_erp_settlements_sql("e.invoice_id = '" . $invoice_id . "'") . " s"), 'amount'),
            (float) $invoice['exchange_rate']
        );

        // A part of what is open leaves the rest of the base total to the money.
        if ($amount < $open) {
            $amount_base = min($amount_base, (int) erp_remainder_worth($invoice, $amount));
        }
    }

    $txn_id = erp_account_post(array(
        'account_id' => $account_id,
        'doc_date' => $today,
        'kind' => 'writeoff',
        'direction' => ((string) $invoice['direction'] === 'purchase') ? 'debit' : 'credit',
        'amount' => $amount,
        'currency' => (string) $invoice['currency'],
        'exchange_rate' => (float) $invoice['exchange_rate'],
        'exchange_rate_date' => (string) $invoice['exchange_rate_date'],
        'exchange_rate_source' => (string) $invoice['exchange_rate_source'],
        'amount_base' => $amount_base,
        'doc_type' => 'remainder',
        'doc_id' => $invoice_id,
        'description' => lang(array('string' => $text, 'vars' => (string) $invoice['full_number'])),
        'created_by' => (int) $created_by,
    ));

    if (($txn_id === false) || !erp_settle(array(
        'invoice_id' => $invoice_id,
        'account_txn_id' => $txn_id,
        'account_id' => $account_id,
        'amount' => $amount,
        'amount_base' => $amount_base,
        'doc_date' => $today,
        'created_by' => (int) $created_by,
    ))) {
        return $undo();
    }

    // The receipts before it may have come at other rates, and this is what
    // closes the invoice.
    if (!$in_base && ($amount === $open) && erp_fx_auto_diff() && !erp_fx_post_difference($invoice, (int) $created_by)) {
        return $undo();
    }

    if (!erp_account_refresh_balance($account_id) || !erp_tx_commit()) {
        return $undo();
    }

    log_activity(pg_log_lang(array(
        'string' => $log,
        'vars' => array(erp_money_out_currency($amount, (string) $invoice['currency']), (string) $invoice['full_number']),
    )));

    return array('success' => true, 'amount' => $amount, 'error' => '');
}

/**
 * Take a closed remainder back: the allocation goes and the entry is turned
 * round by an opposite one dated today, so the invoice is open again by that
 * amount. An entry inside the closed period stays, as a receipt does.
 *
 * @param int $settlement_id  the remainder's allocation
 * @param int $created_by
 * @return array ['success' => bool, 'invoice_id' => int, 'remainder' => bool, 'error' => string]
 */
function erp_remainder_take_back($settlement_id, $created_by = 0)
{
    $settlement_id = (int) $settlement_id;

    $fail = function ($message) {
        return array('success' => false, 'invoice_id' => 0, 'remainder' => true, 'error' => ($message !== '') ? $message : lang('The remainder could not be taken back.'));
    };
    $undo = function () use ($fail) {
        $error = erp_db_error();
        erp_tx_rollback();

        return $fail($error);
    };

    $entry = db_item("SELECT t.*, s.invoice_id, i.full_number, i.currency AS invoice_currency
        FROM " . pg_erp_settlements_by_id_sql(array($settlement_id)) . " s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id
        INNER JOIN erp_invoices i ON i.id = s.invoice_id
        WHERE t.doc_type = 'remainder' LIMIT 1");

    if (!is_array($entry)) {
        return $fail(lang('The allocation could not be found.'));
    }

    if (($refusal = erp_lock_refusal((string) $entry['doc_date'])) !== '') {
        return $fail($refusal);
    }

    $invoice_id = (int) $entry['invoice_id'];
    $account_id = (int) $entry['account_id'];

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    if (!erp_lock_rows('erp_invoices', array($invoice_id)) || !erp_lock_rows('erp_accounts', array($account_id))) {
        return $undo();
    }

    // Asked again under the locks: a second press finds it gone.
    if (!is_array(db_item("SELECT id FROM erp_settlements WHERE id = '" . $settlement_id . "' LIMIT 1 FOR UPDATE"))) {
        erp_tx_rollback();

        return $fail(lang('The allocation could not be found.'));
    }

    if (!erp_unsettle($settlement_id, (int) $created_by) || !erp_settlement_after_reopen($invoice_id, (string) $entry['invoice_currency'], (int) $created_by, date('Y-m-d'))) {
        return $undo();
    }

    $posted = erp_account_post(array(
        'account_id' => $account_id,
        'doc_date' => date('Y-m-d'),
        'kind' => 'writeoff',
        'direction' => ((string) $entry['direction'] === 'debit') ? 'credit' : 'debit',
        'amount' => (int) $entry['amount'],
        'currency' => (string) $entry['currency'],
        'exchange_rate' => (float) $entry['exchange_rate'],
        'exchange_rate_date' => (string) $entry['exchange_rate_date'],
        'exchange_rate_source' => (string) $entry['exchange_rate_source'],
        'amount_base' => (int) $entry['amount_base'],
        'doc_type' => 'cancel',
        'doc_id' => $invoice_id,
        'reverses' => (int) $entry['id'],
        'description' => lang(array('string' => 'Remainder of {var:1} open again', 'vars' => (string) $entry['full_number'])),
        'created_by' => (int) $created_by,
    ));

    if (($posted === false) || !erp_account_refresh_balance($account_id) || !erp_tx_commit()) {
        return $undo();
    }

    log_activity(pg_log_lang(array(
        'string' => 'erp remainder of {var:1} on invoice ({var:2}) was taken back; the invoice is open again',
        'vars' => array(erp_money_out_currency((int) $entry['amount'], (string) $entry['currency']), (string) $entry['full_number']),
    )));

    return array('success' => true, 'invoice_id' => $invoice_id, 'remainder' => true, 'error' => '');
}

/**
 * The closed remainder that stands on an invoice, the last one written where
 * a person closed what an e-document issued lower had left.
 *
 * @param int  $invoice_id
 * @param bool $lowered  only the one erp_remainder_lowered() wrote
 * @return array|null  settlement_id, amount, doc_date
 */
function erp_remainder_standing($invoice_id, $lowered = false)
{
    $row = db_item("SELECT s.id AS settlement_id, s.amount, s.doc_date FROM " . pg_erp_settlements_sql("e.invoice_id = '" . (int) $invoice_id . "'") . " s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id
        WHERE t.doc_type = 'remainder'" . ($lowered ? ' AND t.created_by = 0' : '') . "
        ORDER BY s.id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Whether a return makes a closed remainder pointless: the money that really
 * came in covers what the invoice still asks for. Pure.
 *
 * @param int $paid       everything allocated to the invoice, the remainder in it
 * @param int $remainder
 * @param int $due        the invoice's total less its returns
 * @return bool
 */
function erp_remainder_spare($paid, $remainder, $due)
{
    return ((int) $remainder > 0) && ((int) $paid - (int) $remainder >= (int) $due);
}

/**
 * After a return: take the closed remainder of its invoice back when the
 * money covers what is left without it. Left standing, the account would owe
 * the customer cents they never paid. One inside the closed period stays.
 * Runs inside the return's transaction.
 *
 * @param int $invoice_id  the invoice returned against
 * @param int $created_by
 * @return bool  false when a write failed
 */
function erp_remainder_after_return($invoice_id, $created_by = 0)
{
    $standing = erp_remainder_standing($invoice_id);

    if ($standing === null) {
        return true;
    }

    if (erp_locked((string) $standing['doc_date'])) {
        return true;
    }

    $invoice = db_item("SELECT grand_total, paid_total FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");
    $due = (int) ($invoice['grand_total'] ?? 0) - erp_invoice_returned_total((int) $invoice_id);

    if (!erp_remainder_spare((int) ($invoice['paid_total'] ?? 0), (int) $standing['amount'], $due)) {
        return true;
    }

    $taken = erp_remainder_take_back((int) $standing['settlement_id'], (int) $created_by);

    if (!$taken['success']) {
        erp_lock_refused($taken['error']);

        return false;
    }

    // One a person closed and one of the e-document may both stand.
    return erp_remainder_after_return($invoice_id, $created_by);
}

/* ------------------------------------------------------------------ figures */

/**
 * What came off a list of invoices and on which day, for the late payment
 * fee. A closed remainder counts as gone from the start: what was given up
 * earns no fee for the days before it was. Pure.
 *
 * @param string $ids  invoice ids, comma separated
 * @return string SQL
 */
function erp_remainder_late_fee_sql($ids)
{
    return "SELECT s.invoice_id, IF(t.doc_type = 'remainder', '1000-01-01', s.doc_date) AS doc_date, s.amount
        FROM " . pg_erp_settlement_days_sql('e.invoice_id IN (' . $ids . ')') . " s
        LEFT JOIN erp_account_transactions t ON t.id = s.account_txn_id";
}

/**
 * What closed remainders cost in a period, in the base currency, by month:
 * what customers were let off less what suppliers let go, below 0 when that
 * was more. One taken back comes off on the day it was. It is the whole
 * amount, tax included: the invoice's tax stays owed, as nothing is credited.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return array  'Y-m' => minor units
 */
function erp_remainder_by_month($from, $to)
{
    $months = array();

    foreach ((array) db_items("SELECT DATE_FORMAT(doc_date, '%Y-%m') AS month,
            SUM(CASE WHEN direction = 'credit' THEN amount_base ELSE -amount_base END) AS cost
        FROM erp_account_transactions
        WHERE doc_type IN ('remainder', 'cancel') AND kind = 'writeoff' AND doc_date BETWEEN '" . escape($from) . "' AND '" . escape($to) . "'
        GROUP BY DATE_FORMAT(doc_date, '%Y-%m')") as $row) {
        $months[(string) $row['month']] = (int) $row['cost'];
    }

    return $months;
}

/**
 * Put the closed remainders of a period into the profit report's figures
 * (given_up), before they are finished.
 *
 * @param array  $totals  erp_profit_blank() shape
 * @param array  $months  'Y-m' => the same shape
 * @param string $from
 * @param string $to
 * @return void
 */
function erp_remainder_profit(&$totals, &$months, $from, $to)
{
    foreach (erp_remainder_by_month($from, $to) as $month => $cost) {
        $totals['given_up'] += $cost;

        if (isset($months[$month])) {
            $months[$month]['given_up'] += $cost;
        }
    }
}

/**
 * The closed remainders of a period as a sheet of the accountant's pack: one
 * row an entry, one taken back below zero, a supplier's below zero too.
 *
 * @param string $from  Y-m-d
 * @param string $to    Y-m-d
 * @return array|null  null when the period has none
 */
function erp_remainder_sheet($from, $to)
{
    $rows = array();

    foreach ((array) db_items("SELECT t.doc_date, t.direction, t.amount, t.amount_base, t.currency, t.description, i.full_number,
            COALESCE(NULLIF(i.account_title, ''), a.title) AS account_title
        FROM erp_account_transactions t
        LEFT JOIN erp_invoices i ON i.id = t.doc_id
        LEFT JOIN erp_accounts a ON a.id = t.account_id
        WHERE t.doc_type IN ('remainder', 'cancel') AND t.kind = 'writeoff'
          AND t.doc_date BETWEEN '" . escape($from) . "' AND '" . escape($to) . "'
        ORDER BY t.doc_date ASC, t.id ASC") as $row) {
        $sign = ((string) $row['direction'] === 'credit') ? 1 : -1;
        $rows[] = array(
            array('t' => 'date', 'v' => (string) $row['doc_date']),
            (string) $row['full_number'],
            (string) $row['account_title'],
            (string) $row['description'],
            $sign * (int) $row['amount'],
            strtoupper((string) $row['currency']),
            $sign * (int) $row['amount_base'],
        );
    }

    if (empty($rows)) {
        return null;
    }

    return array('title' => lang('Small remainders given up'), 'columns' => array(
        array('label' => lang('Date'), 'type' => 'date', 'width' => 11),
        array('label' => lang('Document Number'), 'type' => 'text', 'width' => 20),
        array('label' => lang('Account'), 'type' => 'text', 'width' => 30),
        array('label' => lang('Description'), 'type' => 'text', 'width' => 40),
        array('label' => lang('Amount'), 'type' => 'money', 'width' => 13),
        array('label' => lang('Currency'), 'type' => 'text', 'width' => 8),
        array('label' => lang(array('string' => 'Net ({var:1})', 'vars' => erp_base_currency())), 'type' => 'money', 'width' => 14),
    ), 'rows' => $rows);
}
