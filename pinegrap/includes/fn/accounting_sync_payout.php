<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The money an order's refund paid back, with the ERP module on: the
 * accounting sync (includes/fn/accounting_sync.php) sends it as the payment
 * of the order's credit note. The ERP keeps such a payment on the order and
 * closes no document with it, so the credit note is found here through the
 * order the payment names. Nothing in the ERP is written or matched.
 *
 * Which credit note a payment took is remembered before it is sent, as a
 * pairing (kind payment, local_table erp_payouts, the payment's id, the
 * return invoice's as remote_id), so a later payment counts it.
 *
 * A payment that fits no single credit note is not sent and fails with its
 * reason. One recorded before this rule began is listed as failed once, and
 * goes only when a person chooses Try again.
 *
 * Tested in tests/accounting_sync_payout_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The local_table of the pairing that remembers a payment's credit note.
define('PG_ACCOUNTING_SYNC_PAYOUTS', 'erp_payouts');

// The settings text that keeps the newest cash movement of before the rule.
define('PG_ACCOUNTING_SYNC_PAYOUTS_FROM', 'accounting_sync_payouts_from');

/**
 * Which credit note a payment is of: the one with as much open (the oldest
 * of two alike), else the only one it fits. Pure.
 *
 * @param array $open   return invoice id => what is open on it, minor units
 * @param int   $amount
 * @return array id (0 for none), why ('', larger than what is open, or unclear)
 */
function pg_accounting_sync_payout_choose(array $open, $amount)
{
    $amount = (int) $amount;
    ksort($open);
    $equal = array_keys($open, $amount, true);
    $fits = array_keys(array_filter($open, function ($left) use ($amount) {
        return $left >= $amount;
    }));

    if ($equal || (count($fits) === 1)) {
        return array('id' => $equal ? $equal[0] : $fits[0], 'why' => '');
    }

    return array('id' => 0, 'why' => (!$fits && ($amount > array_sum(array_map('intval', $open)))) ? 'larger' : 'unclear');
}

/**
 * The condition that a cash movement stands: no cancellation undid it. Pure.
 *
 * @param string $alias
 * @return string
 */
function pg_accounting_sync_payout_stands_sql($alias)
{
    return "NOT EXISTS (SELECT 1 FROM erp_cash_transactions x WHERE x.doc_type = 'cancel' AND x.doc_id = " . $alias . ".id)";
}

/**
 * Whether a cash movement is money paid back on an order whose invoice of
 * the same account stands and the service has a row for. A cancelled invoice's
 * payment was taken back there, so giving the money back changes nothing.
 *
 * @param array $target service, company
 * @param array $cash   erp_cash_transactions row
 * @return bool
 */
function pg_accounting_sync_payout_is(array $target, array $cash)
{
    if (((int) ($cash['order_id'] ?? 0) <= 0) || ((string) $cash['direction'] !== 'out') || ((string) $cash['doc_type'] !== 'payment')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    foreach ((array) db_items("SELECT id FROM erp_invoices WHERE " . erp_invoice_of_orders_sql((int) $cash['order_id'], 'erp_invoices') . " AND account_id = '" . (int) $cash['account_id'] . "'
        AND direction = 'sales' AND doc_type = 'invoice' AND status <> 'cancelled'") as $invoice) {
        if (pg_accounting_sync_pair($target, 'sale', 'erp_invoices', (int) $invoice['id']) !== null) {
            return true;
        }
    }

    return false;
}

/**
 * The credit note a payment is of, with its id in the service.
 *
 * @param array  $target  service, company
 * @param array  $cash    erp_cash_transactions row, standing
 * @param string $valid   the function that tells a record id of the service
 * @param string $service the service's name
 * @return array remote_id ('' for none), invoice_id, outcome (the driver's
 *               answer when there is none)
 */
function pg_accounting_sync_payout_note(array $target, array $cash, $valid, $service)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $none = function (array $outcome) {
        return array('remote_id' => '', 'invoice_id' => 0, 'outcome' => $outcome);
    };
    $notes = array();
    $open = array();
    $currency = erp_fx_money_currency($cash);

    foreach ((array) db_items("SELECT * FROM erp_invoices WHERE " . erp_invoice_of_orders_sql((int) $cash['order_id'], 'erp_invoices') . " AND account_id = '" . (int) $cash['account_id'] . "'
        AND direction = 'sales' AND doc_type = 'return' AND status NOT IN ('draft', 'cancelled') ORDER BY id") as $note) {
        $notes[(int) $note['id']] = $note;

        if (erp_fx_money_currency($note) === $currency) {
            $open[(int) $note['id']] = (int) $note['grand_total'];
        }
    }

    if (!$notes) {
        return $none(pg_accounting_sync_xero_refused(lang('The order has no credit note yet: issue its return, and this payment goes with it.')));
    }

    if (!$open) {
        return $none(pg_accounting_sync_xero_refused(lang(array('string' => 'The order\'s credit notes are not in the payment\'s currency ({var:1}), so it was not sent.', 'vars' => $currency))));
    }

    $kept = pg_accounting_sync_pair($target, 'payment', PG_ACCOUNTING_SYNC_PAYOUTS, (int) $cash['id']);
    $id = is_array($kept) ? (int) $kept['remote_id'] : 0;

    if (!isset($open[$id])) {

        // What the ERP's own allocations and the other payments of the notes'
        // orders took: a note of several orders is paid by each of them.
        foreach ((array) db_items("SELECT s.invoice_id, s.amount FROM " . pg_erp_settlements_sql("e.invoice_id IN (" . implode(', ', array_keys($open)) . ")") . " s") as $settled) {
            $open[(int) $settled['invoice_id']] -= (int) $settled['amount'];
        }

        $orders = array_unique(array_merge(array((int) $cash['order_id']), ...array_values(erp_invoices_orders($notes))));

        foreach ((array) db_items("SELECT c.id, c.amount FROM erp_cash_transactions c WHERE c.order_id IN (" . implode(', ', $orders) . ") AND c.id <> '" . (int) $cash['id'] . "'
            AND c.direction = 'out' AND c.doc_type = 'payment' AND " . pg_accounting_sync_payout_stands_sql('c')) as $other) {
            $taken = pg_accounting_sync_pair($target, 'payment', PG_ACCOUNTING_SYNC_PAYOUTS, (int) $other['id']);

            if (is_array($taken) && isset($open[(int) $taken['remote_id']])) {
                $open[(int) $taken['remote_id']] -= (int) $other['amount'];
            }
        }

        $chosen = pg_accounting_sync_payout_choose($open, (int) $cash['amount']);
        $id = $chosen['id'];

        if ($chosen['why'] !== '') {
            return $none(pg_accounting_sync_xero_refused(($chosen['why'] === 'larger')
                ? lang('The payment is more than what is open on the order\'s credit notes, so it was not sent.')
                : lang('It is not clear which of the order\'s credit notes the payment is of, so it was not sent.')));
        }
    }

    $sent = pg_accounting_sync_pair($target, 'refund', 'erp_invoices', $id);
    $names = array((string) $notes[$id]['full_number'], $service);

    if ($sent === null) {
        return $none(pg_accounting_sync_xero_refused(lang(array('string' => 'The credit note {var:1} was not sent to {var:2}, so its payment was not either.', 'vars' => $names))));
    }

    if (!call_user_func($valid, $sent['remote_id'])) {
        return $none(pg_accounting_sync_xero_not_ready(lang(array('string' => 'The credit note {var:1} is not in {var:2} yet.', 'vars' => $names))));
    }

    if (!pg_accounting_sync_pair_save($target, 'payment', PG_ACCOUNTING_SYNC_PAYOUTS, (int) $cash['id'], (string) $id)) {
        return $none(pg_accounting_sync_xero_not_ready(''));
    }

    return array('remote_id' => (string) $sent['remote_id'], 'invoice_id' => $id, 'outcome' => array());
}

/* ---------------------------------------------------------------------------
   The queue
   --------------------------------------------------------------------------- */

/**
 * The row of a payment out that names no invoice. Those of before the rule
 * are listed first, so this one is never taken for one of them.
 *
 * @param array $target service, company
 * @param int   $id     erp_cash_transactions.id
 * @return int rows written
 */
function pg_accounting_sync_payout_event(array $target, $id)
{
    $cash = db_item("SELECT * FROM erp_cash_transactions WHERE id = '" . (int) $id . "' LIMIT 1");

    if (!is_array($cash) || !pg_accounting_sync_payout_is($target, $cash)) {
        return 0;
    }

    pg_accounting_sync_queue_payouts((int) $id - 1);

    return pg_accounting_sync_write($target, 'payment', 'erp_cash_transactions', (int) $id);
}

/**
 * An order's payments out, when a return of it was issued: one that found no
 * credit note goes back in the queue, one without a row gets it. Those of
 * before the rule stay as they are.
 *
 * @param array $target service, company
 * @param int   $order_id
 * @return int rows written or put back
 */
function pg_accounting_sync_payouts_of_return(array $target, $order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

    $from = pg_config_text(PG_ACCOUNTING_SYNC_PAYOUTS_FROM);
    $rows = 0;

    if (((int) $order_id <= 0) || ($from === '')) {
        return 0;
    }

    foreach ((array) db_items("SELECT * FROM erp_cash_transactions c WHERE c.order_id = '" . (int) $order_id . "' AND c.id > '" . (int) $from . "'
        AND c.direction = 'out' AND c.doc_type = 'payment' AND " . pg_accounting_sync_payout_unsettled_sql('c', $order_id) . " AND " . pg_accounting_sync_payout_stands_sql('c')) as $cash) {
        $row = pg_accounting_sync_pair($target, 'payment', 'erp_cash_transactions', (int) $cash['id']);

        if ($row === null) {
            $rows += pg_accounting_sync_payout_is($target, $cash) ? pg_accounting_sync_write($target, 'payment', 'erp_cash_transactions', (int) $cash['id']) : 0;
        } elseif ($row['status'] === 'failed') {
            $rows += pg_accounting_sync_again($target, 'payment', 'erp_cash_transactions', (int) $cash['id']);
        }
    }

    return $rows;
}

/**
 * The condition that a cash movement stands on no document: one whose
 * allocation was taken back whole is free again.
 *
 * @param string $alias
 * @param int    $order_id the order the movements are of, 0 for any
 * @return string
 */
function pg_accounting_sync_payout_unsettled_sql($alias, $order_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $paid_out = "SELECT a.id FROM erp_account_transactions a INNER JOIN erp_cash_transactions p ON p.id = a.doc_id
        WHERE a.doc_type = 'payment' AND p.direction = 'out' AND p.order_id " . (((int) $order_id > 0) ? "= '" . (int) $order_id . "'" : '> 0');

    return "NOT EXISTS (SELECT 1 FROM erp_account_transactions t INNER JOIN " . pg_erp_settlements_sql('e.account_txn_id IN (' . $paid_out . ')') . " e ON e.account_txn_id = t.id
        WHERE t.doc_type = 'payment' AND t.doc_id = " . $alias . ".id)";
}

/**
 * The statement that lists the payments of before the rule as failed, of
 * orders whose invoice the service has, once each. Values: service, company,
 * the reason, now three times, service, company, the newest movement's id.
 *
 * @return string
 */
function pg_accounting_sync_payouts_past_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return "INSERT IGNORE INTO accounting_sync (service, company, kind, local_table, local_id, status, last_error, next_try_at, created_at, updated_at)
        SELECT DISTINCT ?, ?, 'payment', 'erp_cash_transactions', c.id, 'failed', ?, ?, ?, ?
        FROM accounting_sync s
        INNER JOIN erp_invoices i ON i.id = s.local_id
        INNER JOIN " . erp_invoices_of_rows_sql('erp_cash_transactions', "r.direction = 'out' AND r.doc_type = 'payment'") . " o ON o.invoice_id = i.id
        INNER JOIN erp_cash_transactions c ON c.id = o.id AND c.account_id = i.account_id
        WHERE s.service = ? AND s.company = ? AND s.kind = 'sale' AND s.local_table = 'erp_invoices' AND c.id <= ?
            AND " . pg_accounting_sync_payout_unsettled_sql('c') . "
            AND " . pg_accounting_sync_payout_stands_sql('c');
}

/**
 * The general job's one reading of the payments recorded before the rule,
 * while the ERP module is on: each is listed as not sent with its reason,
 * and the newest movement's id is kept, so a later pass reads nothing and
 * nothing up to it goes by itself.
 *
 * @param int|null $newest the newest movement of before the rule, null for
 *                         the newest there is
 * @return int rows written
 */
function pg_accounting_sync_queue_payouts($newest = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

    if (!pg_accounting_sync_erp_on() || (pg_config_text(PG_ACCOUNTING_SYNC_PAYOUTS_FROM) !== '')) {
        return 0;
    }

    $target = pg_accounting_sync_target();

    if ($target === null) {
        return 0;
    }

    $now = time();
    $newest = ($newest === null) ? (int) db_value("SELECT MAX(id) FROM erp_cash_transactions") : (int) $newest;
    $company = array((string) $target['service'], (string) $target['company']);
    $result = db_q(pg_accounting_sync_payouts_past_sql(), array_merge($company, array(
        lang('This refund was paid before such payments were sent to the accounting service. If it is not in the books, choose Try again.'), $now, $now, $now), $company, array($newest)));

    if (!$result) {
        return 0;
    }

    $written = max(0, (int) mysqli_affected_rows(db::$con));
    pg_config_text_claim(PG_ACCOUNTING_SYNC_PAYOUTS_FROM, '', (string) $newest);

    // Read again: the '' of before the write is kept for the request.
    $kept = &pg_config_texts_kept();
    unset($kept[PG_ACCOUNTING_SYNC_PAYOUTS_FROM]);

    return $written;
}

/* ---------------------------------------------------------------------------
   QuickBooks
   --------------------------------------------------------------------------- */

/**
 * The money out as QuickBooks keeps it: an expense on accounts receivable
 * with the customer named, which is what a credit memo's payment is. Pure.
 *
 * @param string $customer_id
 * @param string $account_id    the account the money left
 * @param string $receivable_id the accounts receivable account
 * @param string $date
 * @param int    $amount        minor units
 * @param string $currency
 * @param string $note
 * @param bool   $us
 * @return array
 */
function pg_accounting_sync_quickbooks_payout_purchase($customer_id, $account_id, $receivable_id, $date, $amount, $currency, $note, $us)
{
    $purchase = array(
        'PaymentType' => 'Cash',
        'AccountRef'  => array('value' => (string) $account_id),
        'EntityRef'   => array('value' => (string) $customer_id, 'type' => 'Customer'),
        'TxnDate'     => (string) $date,
        'Line'        => array(array(
            'Amount'                        => pg_accounting_sync_xero_amount($amount),
            'DetailType'                    => 'AccountBasedExpenseLineDetail',
            'AccountBasedExpenseLineDetail' => array('AccountRef' => array('value' => (string) $receivable_id)),
        )),
    );

    if ((string) $currency !== '') {
        $purchase['CurrencyRef'] = array('value' => (string) $currency);
    }

    if ((string) $note !== '') {
        $purchase['PrivateNote'] = (string) $note;
    }

    if (!$us) {
        $purchase['GlobalTaxCalculation'] = 'NotApplicable';
    }

    return $purchase;
}

/**
 * The payment of nothing that sets an expense against a credit memo. Pure.
 *
 * @param string $customer_id
 * @param string $memo_id
 * @param string $purchase_id
 * @param string $date
 * @param int    $amount   minor units
 * @param string $currency
 * @return array
 */
function pg_accounting_sync_quickbooks_payout_link($customer_id, $memo_id, $purchase_id, $date, $amount, $currency)
{
    $lines = array();

    foreach (array('CreditMemo' => $memo_id, 'Expense' => $purchase_id) as $type => $id) {
        $lines[] = array('Amount' => pg_accounting_sync_xero_amount($amount), 'LinkedTxn' => array(array('TxnId' => (string) $id, 'TxnType' => $type)));
    }

    return array('CustomerRef' => array('value' => (string) $customer_id), 'TotalAmt' => 0, 'TxnDate' => (string) $date, 'Line' => $lines)
        + (((string) $currency !== '') ? array('CurrencyRef' => array('value' => (string) $currency)) : array());
}

/**
 * The company's accounts receivable account of a currency; of two, neither.
 *
 * @param array  $context
 * @param string $currency '' for a company of one currency
 * @return array id ('' for none), outcome
 */
function pg_accounting_sync_quickbooks_receivable(array $context, $currency)
{
    $call = pg_accounting_sync_quickbooks_call($context, 'GET', 'query?query='
        . rawurlencode("select * from Account where AccountType = 'Accounts Receivable' and Active = true maxresults 100"));

    if (!$call['ok']) {
        return array('id' => '', 'outcome' => pg_accounting_sync_quickbooks_failure($call));
    }

    $ids = array();

    foreach (quickbooks_query_rows($call['data'], 'Account') as $account) {
        $own = (string) ($account['CurrencyRef']['value'] ?? '');

        if (pg_accounting_sync_quickbooks_id_valid($account['Id'] ?? '') && (($own === '') || ((string) $currency === '') || ($own === (string) $currency))) {
            $ids[] = (string) $account['Id'];
        }
    }

    if (count($ids) === 1) {
        return array('id' => $ids[0], 'outcome' => array());
    }

    return array('id' => '', 'outcome' => pg_accounting_sync_xero_refused($ids
        ? lang('QuickBooks has more than one accounts receivable account in the credit note\'s currency, so the refund\'s payment was not sent.')
        : lang('QuickBooks has no accounts receivable account in the credit note\'s currency, so the refund\'s payment was not sent.')));
}

/**
 * The expense a payment's row made, kept in its sync_token as
 * "purchase:<id>". Pure.
 *
 * @param array $row
 * @return string '' for none
 */
function pg_accounting_sync_quickbooks_payout_made(array $row)
{
    return (preg_match('/^purchase:([0-9]{1,20})$/', (string) ($row['sync_token'] ?? ''), $made) === 1) ? $made[1] : '';
}

/**
 * Sends an order's payment out: the expense, then its link to the credit
 * memo. The expense's id is kept as soon as it is made, so a retry after a
 * refused link makes no second one.
 *
 * @param array $context
 * @param array $row
 * @param array $cash    erp_cash_transactions row
 * @return array the driver's answer
 */
function pg_accounting_sync_quickbooks_payout(array $context, array $row, array $cash)
{
    $note = pg_accounting_sync_payout_note($context['target'], $cash, 'pg_accounting_sync_quickbooks_id_valid', 'QuickBooks');

    if ($note['remote_id'] === '') {
        return $note['outcome'];
    }

    $account = pg_accounting_sync_quickbooks_account($context, $cash['payment_method']);

    if ($account === '') {
        return pg_accounting_sync_quickbooks_no_accounts();
    }

    $memo = pg_accounting_sync_quickbooks_read($context, 'CreditMemo', $note['remote_id']);

    if (!$memo['ok']) {
        return $memo['outcome'];
    }

    $customer = (string) ($memo['record']['record']['CustomerRef']['value'] ?? '');
    $currency = (string) ($memo['record']['record']['CurrencyRef']['value'] ?? '');
    $date = pg_accounting_sync_xero_date($cash['doc_date']);
    $purchase = pg_accounting_sync_quickbooks_payout_made($row);

    if ($purchase === '') {
        $receivable = pg_accounting_sync_quickbooks_receivable($context, $currency);

        if ($receivable['id'] === '') {
            return $receivable['outcome'];
        }

        $made = pg_accounting_sync_quickbooks_create($context, 'Purchase', pg_accounting_sync_quickbooks_payout_purchase($customer, $account, $receivable['id'],
            $date, (int) $cash['amount'], $currency, (string) $cash['description'], !empty($context['us'])), pg_accounting_sync_key($row, 'payout'));

        if (!$made['ok']) {
            return $made['outcome'];
        }

        $purchase = $made['id'];
        pg_accounting_sync_update((int) $row['id'], array('sync_token' => 'purchase:' . $purchase));
    }

    $made = pg_accounting_sync_quickbooks_create($context, 'Payment', pg_accounting_sync_quickbooks_payout_link($customer, $note['remote_id'], $purchase,
        $date, (int) $cash['amount'], $currency), pg_accounting_sync_key($row, 'payout-' . $note['invoice_id']));

    return $made['ok'] ? array('ok' => true, 'remote_id' => $made['id'], 'sync_token' => 'purchase:' . $purchase) : $made['outcome'];
}

/**
 * A cancelled payment out: its link voided, then its expense deleted, each
 * forgotten once done, so a retry takes back only what is left.
 *
 * @param array $context
 * @param array $row
 * @return array the driver's answer
 */
function pg_accounting_sync_quickbooks_payout_void(array $context, array $row)
{
    foreach (array('Payment' => array('remote_id', (string) $row['remote_id']), 'Purchase' => array('sync_token', pg_accounting_sync_quickbooks_payout_made($row))) as $entity => $kept) {
        if (!pg_accounting_sync_quickbooks_id_valid($kept[1])) {
            continue;
        }

        $answer = pg_accounting_sync_quickbooks_void($context, $entity, $kept[1], pg_accounting_sync_key($row, 'void-' . strtolower($entity)));

        if (empty($answer['ok'])) {
            return $answer;
        }

        pg_accounting_sync_update((int) $row['id'], array($kept[0] => ''));
    }

    return array('ok' => true);
}
