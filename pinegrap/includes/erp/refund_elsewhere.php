<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - a refund's money taken off the other invoice it paid.
 *
 * An order of 100.00 was paid, 40.00 of it was put on a later invoice, and
 * then all of the 100.00 went back to the customer. The later invoice still
 * reads as paid with money the shop no longer has. How much that is, and on
 * which allocations, comes from pg_refund_elsewhere()
 * (includes/fn/refund_money_elsewhere.php); this file lowers those
 * allocations, so the invoice asks for its money again.
 *
 * It is written with the refund when the person confirmed it, or later from
 * the note an invoice and its account show when a refund came in from the
 * payment service, or a customer cancelled. Nothing is taken off by itself.
 *
 * An allocation is no money (settlement.php), so no movement is posted. One
 * dated in the closed period stays as it was filed, as everywhere else: the
 * note keeps standing and says why.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/** Orders a note looks at; the rest follow once these are settled. */
if (!defined('ERP_REFUND_ELSEWHERE_SHOWN')) {
    define('ERP_REFUND_ELSEWHERE_SHOWN', 10);
}

/* ------------------------------------------------------------ taking it off */

/**
 * The allocations a refund comes off, as they stand now, with the records an
 * allocation is locked with.
 *
 * @param array $takes pg_refund_elsewhere()'s takes
 * @return array settlement id => row
 */
function erp_refund_elsewhere_rows(array $takes)
{
    $ids = array_filter(array_map('intval', array_column($takes, 'settlement')));
    $rows = array();

    foreach (empty($ids) ? array() : (array) db_items("SELECT s.id, s.invoice_id, s.account_txn_id, s.amount, s.doc_date,
            t.doc_type AS source_type, t.doc_id AS cash_id, t.currency, t.exchange_rate, c.cash_account_id,
            i.account_id, i.full_number, i.status
        FROM erp_settlements s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id AND t.doc_type = 'collection'
        INNER JOIN erp_cash_transactions c ON c.id = t.doc_id
        INNER JOIN erp_invoices i ON i.id = s.invoice_id
        WHERE s.id IN (" . implode(',', $ids) . ")") as $row) {
        $rows[(int) $row['id']] = $row;
    }

    return $rows;
}

/**
 * Lock what taking them off writes to, in the order every allocation takes.
 *
 * @param array $takes
 * @param int[] $tills other tills written to in the same transaction
 * @param string|null $payment_date the date of a payment recorded in the same
 *                                  transaction: its number comes before the account
 * @return bool
 */
function erp_refund_elsewhere_lock(array $takes, array $tills = array(), $payment_date = null)
{
    $rows = erp_refund_elsewhere_rows($takes);

    return erp_lock_rows('erp_cash_accounts', array_merge($tills, array_column($rows, 'cash_account_id')))
        && erp_lock_rows('erp_cash_transactions', array_column($rows, 'cash_id'))
        && erp_lock_rows('erp_invoices', array_column($rows, 'invoice_id'))
        && (($payment_date === null) || erp_receipt_series_lock('payment', $payment_date))
        && erp_lock_rows('erp_accounts', array_column($rows, 'account_id'))
        && erp_lock_rows('erp_account_transactions', array_column($rows, 'account_txn_id'));
}

/**
 * Lower the allocations, under erp_refund_elsewhere_lock() and inside the
 * caller's transaction: never more comes off than still stands there. A
 * bounced cheque's allocation, one of a cancelled invoice and one dated in
 * the closed period are left alone.
 *
 * @param array $takes
 * @param int   $created_by
 * @return array|false the rows lowered, 'over' is what came off; false when a write failed
 */
function erp_refund_elsewhere_lower(array $takes, $created_by)
{
    $rows = erp_refund_elsewhere_rows($takes);
    $lowered = array();
    $currencies = array();

    foreach ($takes as $take) {
        $row = $rows[(int) $take['settlement']] ?? null;

        if (($row === null) || ((string) $row['status'] === 'cancelled') || erp_locked((string) $row['doc_date'])
            || (erp_cheque_allocation_refusal(erp_cheque_for_cash((int) $row['cash_id'])) !== '')) {
            continue;
        }

        $row['over'] = min((int) $take['amount'], (int) $row['amount']);
        $row['money'] = (string) $take['currency'];

        if ($row['over'] <= 0) {
            continue;
        }

        if (!erp_allocation_lower(array('id' => (int) $row['invoice_id'], 'account_id' => (int) $row['account_id']), $row, $created_by)) {
            return false;
        }

        $lowered[] = $row;
        $currencies[(int) $row['invoice_id']] = (string) $row['currency'];
    }

    foreach ($currencies as $invoice_id => $currency) {
        if (!erp_settlement_after_reopen($invoice_id, $currency, $created_by)) {
            return false;
        }
    }

    return $lowered;
}

/**
 * One activity line for each allocation a refund came off.
 *
 * @param array  $rows         erp_refund_elsewhere_lower()
 * @param string $order_number
 * @param string $log_user     '' for the signed-in person
 * @return void
 */
function erp_refund_elsewhere_record(array $rows, $order_number, $log_user = '')
{
    foreach ($rows as $row) {
        log_activity(pg_log_lang(array(
            'string' => 'erp receipt (#{var:1}): {var:2} was taken off invoice ({var:3}), as it went back with order #{var:4}',
            'vars' => array((int) $row['cash_id'], erp_money_out_currency((int) $row['over'], (string) $row['money']), (string) $row['full_number'], (string) $order_number),
        )), $log_user);
    }
}

/**
 * Take a refund's money off the other invoices, in a transaction of its own.
 *
 * @param array         $takes
 * @param string        $order_number
 * @param int           $created_by
 * @param callable|null $again    reads the takes again under the locks; when
 *                                they differ from what the person saw,
 *                                nothing is written
 * @param string        $log_user '' for the signed-in person
 * @return array ['success' => bool, 'rows' => array, 'error' => string]
 */
function erp_refund_elsewhere_free(array $takes, $order_number, $created_by = 0, $again = null, $log_user = '')
{
    $fail = function ($message) {
        return array('success' => false, 'rows' => array(), 'error' => ($message !== '') ? $message : lang('The allocation could not be saved.'));
    };
    $undo = function ($message = '') use ($fail) {
        $error = ($message !== '') ? $message : erp_db_error();
        erp_tx_rollback();

        return $fail($error);
    };

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    if (!erp_refund_elsewhere_lock($takes)) {
        return $undo();
    }

    if (($again !== null) && ($again() !== $takes)) {
        return $undo(lang('What can be taken off this invoice has changed since the page was opened. Look at the amount again.'));
    }

    $rows = erp_refund_elsewhere_lower($takes, (int) $created_by);

    if ($rows === array()) {
        return $undo(lang('No money of this refund is left on that invoice.'));
    }

    if (($rows === false) || !erp_tx_commit()) {
        return $undo();
    }

    erp_refund_elsewhere_record($rows, $order_number, $log_user);

    return array('success' => true, 'rows' => $rows, 'error' => '');
}

/**
 * Record the payment that is an order's refund and take its money off the
 * other invoices, both or neither.
 *
 * @param array  $takes
 * @param string $order_number
 * @param array  $payment  erp_post_receipt()
 * @param string $log_user
 * @return array erp_post_receipt()
 */
function erp_refund_elsewhere_pay(array $takes, $order_number, array $payment, $log_user = '')
{
    $fail = function ($message) {
        return array('success' => false, 'cash_id' => 0, 'error' => ($message !== '') ? $message : lang('The allocation could not be saved.'));
    };

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    if (!erp_refund_elsewhere_lock($takes, array((int) ($payment['cash_account_id'] ?? 0)), (string) ($payment['doc_date'] ?? date('Y-m-d')))) {
        $error = erp_db_error();
        erp_tx_rollback();

        return $fail($error);
    }

    $result = erp_post_receipt($payment);

    if (!$result['success']) {
        // A refusal before anything was written left the transaction open.
        erp_tx_rollback();

        return $result;
    }

    $rows = erp_refund_elsewhere_lower($takes, (int) ($payment['created_by'] ?? 0));

    if (($rows === false) || !erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();

        return $fail($error);
    }

    erp_refund_elsewhere_record($rows, $order_number, $log_user);

    return $result;
}

/* ----------------------------------------------------------------- the notes */

/**
 * The refunds that went through while their money pays an invoice, for the
 * invoice's note or for its account's: worked out when read, so one from
 * before is named too.
 *
 * Only the orders whose receipt stands on an invoice that is not their own
 * are looked at, the newest first, ERP_REFUND_ELSEWHERE_SHOWN of them. A
 * cancel the shop made itself without a refund is not among them: its money
 * may have been moved to another purchase on purpose.
 *
 * @param int $account_id
 * @param int $invoice_id one invoice; 0: every invoice of the account
 * @return array rows with order_id, order_number, waits (true: a customer's
 *               cancel whose refund is still to be made), invoice_id,
 *               full_number, account_id, amount, currency, free (what a
 *               press takes off) and locked (why the rest is not)
 */
function erp_refund_elsewhere_notes($account_id, $invoice_id = 0)
{
    $account_id = (int) $account_id;
    $invoice_id = (int) $invoice_id;

    if (($account_id <= 0) || !erp_overdue_column_exists('erp_cash_transactions', 'order_id') || !erp_overdue_column_exists('orders', 'refund_status')) {
        return array();
    }

    $tie = "FROM erp_settlements s
        INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id AND t.doc_type = 'collection'";
    $where = ($invoice_id > 0) ? "s.invoice_id = '" . $invoice_id . "'" : "s.account_id = '" . $account_id . "'";
    $waits = "(o.status = 'cancelled' AND o.refund_status = 'manual_required' AND o.cancelled_by IN (0, o.user_id))";

    $orders = (array) db_items("SELECT o.id, o.order_number, " . $waits . " AS waits
        FROM (SELECT c.order_id AS id " . $tie . "
                INNER JOIN erp_cash_transactions c ON c.id = t.doc_id AND c.order_id > 0
                INNER JOIN erp_invoices i ON i.id = s.invoice_id AND i.order_id <> c.order_id
                WHERE " . $where . "
            UNION SELECT n.order_id " . $tie . "
                INNER JOIN erp_settlements m ON m.account_txn_id = s.account_txn_id AND m.invoice_id <> s.invoice_id
                INNER JOIN erp_invoices n ON n.id = m.invoice_id AND n.order_id > 0
                WHERE " . $where . "
            UNION SELECT b.id " . $tie . "
                INNER JOIN erp_settlements m ON m.account_txn_id = s.account_txn_id AND m.invoice_id <> s.invoice_id
                INNER JOIN orders b ON b.erp_invoice_id = m.invoice_id
                WHERE " . $where . ") x
        INNER JOIN orders o ON o.id = x.id
        WHERE o.refunded_amount > 0 OR (o.status = 'cancelled' AND o.refund_status = 'refunded') OR " . $waits . "
           OR EXISTS (SELECT 1 FROM erp_cash_transactions p WHERE p.order_id = o.id AND p.direction = 'out' AND p.doc_type = 'payment')
        ORDER BY o.id DESC
        LIMIT " . ERP_REFUND_ELSEWHERE_SHOWN);

    if (empty($orders)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

    $notes = array();

    foreach ($orders as $order) {
        foreach (erp_refund_elsewhere_by_invoice(pg_refund_elsewhere_gone((int) $order['id'])['takes']) as $id => $takes) {
            if (($invoice_id > 0) && ($id !== $invoice_id)) {
                continue;
            }

            $notes[] = array(
                'order_id' => (int) $order['id'],
                'order_number' => (string) $order['order_number'],
                'waits' => ((int) $order['waits'] === 1),
                'invoice_id' => $id,
                'full_number' => $takes[0]['full_number'],
                'account_id' => $account_id,
                'amount' => (int) array_sum(array_column($takes, 'amount')),
                'currency' => $takes[0]['currency'],
                'free' => (int) array_sum(array_column(pg_refund_elsewhere_open(array('takes' => $takes)), 'amount')),
                'locked' => pg_refund_elsewhere_locked(array('takes' => $takes)),
            );
        }
    }

    return $notes;
}

/**
 * The takes of each invoice. A receipt pays an invoice in one currency, so
 * the amounts of one invoice can be added up. Pure.
 *
 * @param array $takes
 * @return array invoice id => takes
 */
function erp_refund_elsewhere_by_invoice(array $takes)
{
    $invoices = array();

    foreach ($takes as $take) {
        $invoices[(int) $take['id']][] = $take;
    }

    return $invoices;
}

/**
 * The notes with their buttons: a submit button named refund_elsewhere that
 * the surrounding form, or the form named, takes to edit_erp_account.php.
 *
 * @param array  $notes      erp_refund_elsewhere_notes()
 * @param bool   $on_account true on the account, which names the invoice
 * @param bool   $can_record may change an allocation (erp_can_record_receipt())
 * @param string $form       id of the form the buttons belong to
 * @return string HTML, '' without a note
 */
function erp_refund_elsewhere_html(array $notes, $on_account, $can_record, $form = 'erp_refund_elsewhere_form')
{
    $output = '';

    foreach ($notes as $note) {
        $amount = erp_money_out_currency($note['amount'], $note['currency']);
        $vars = array(($note['free'] > 0) ? erp_money_out_currency($note['free'], $note['currency']) : $amount, $note['full_number']);
        $locked_id = 'erp_refund_elsewhere_locked_' . (int) $note['order_id'] . '_' . (int) $note['invoice_id'];
        // On the account the number leads to the invoice; an invoice does not
        // link to itself. Put in after the escaping, in a mark's place.
        $in_text = array($amount, "\x01", $note['order_number']);
        $text = str_replace("\x01", $on_account
            ? '<a href="edit_erp_invoice.php?id=' . (int) $note['invoice_id'] . '" class="pg-link-body-emphasis text-break">' . h($note['full_number']) . '</a>'
            : h($note['full_number']), h($note['waits']
                ? lang(array('string' => '{var:1} on invoice {var:2} was paid for order #{var:3}, which was cancelled by the customer. Its refund is still to be made.', 'vars' => $in_text))
                : lang(array('string' => '{var:1} on invoice {var:2} went back to the customer with the refund of order #{var:3}.', 'vars' => $in_text))));

        $output .= '
                            <div class="d-flex flex-column align-items-start gap-3">
                                <div>' . $text . '</div>
                                <div class="small">' . h($note['waits']
            ? lang('If the whole payment is given back, take this off the invoice; it then asks for it again.')
            : lang('The invoice still counts it as paid. Taken off, it asks for it again.')) . '</div>'
            . (($note['locked'] !== '') ? '
                                <div class="small" id="' . $locked_id . '">' . h($note['locked']) . '</div>' : '')
            . ($can_record ? '
                                <button type="submit" form="' . h($form) . '" name="refund_elsewhere" value="' . (int) $note['order_id'] . ':' . (int) $note['invoice_id'] . ':' . (int) $note['free'] . '" class="pg-button pg-button-quiet pg-button-sm h-auto max-w-100 text-wrap text-start lh-sm py-2"' . (($note['free'] > 0) ? ' data-confirm-content="' . h(lang(array(
                    'string' => 'Take {var:1} off invoice {var:2}? The invoice asks for it again; the balance of the account does not change.',
                    'vars' => $vars,
                ))) . '"' : ' disabled aria-describedby="' . $locked_id . '"') . '><i class="bi bi-unlock" aria-hidden="true"></i>' . h(lang(array('string' => 'Take {var:1} off {var:2}', 'vars' => $vars))) . '</button>' : '') . '
                            </div>';
    }

    return $output;
}

/**
 * The form the buttons of erp_refund_elsewhere_html() belong to; it stands
 * outside any other form and keeps the screen's send_to.
 *
 * @param int    $account_id
 * @param string $back       'invoice' to land on the invoice again
 * @return string
 */
function erp_refund_elsewhere_form($account_id, $back = '')
{
    $send_to = pg_send_to_url('');

    return '
    <form id="erp_refund_elsewhere_form" action="' . h('edit_erp_account.php' . (($send_to !== '') ? '?send_to=' . urlencode($send_to) : '')) . '" method="post">
        ' . get_token_field() . '
        <input type="hidden" name="id" value="' . (int) $account_id . '">
        <input type="hidden" name="step" value="refund_elsewhere">
        <input type="hidden" name="back" value="' . h($back) . '">
    </form>';
}

/**
 * What a note's button carries. Pure.
 *
 * @param array $post
 * @return array|null order id, invoice id, the amount the person saw
 */
function erp_refund_elsewhere_pressed(array $post)
{
    $value = $post['refund_elsewhere'] ?? null;

    return (is_string($value) && (preg_match('/^([1-9][0-9]{0,9}):([1-9][0-9]{0,9}):([1-9][0-9]{0,17})$/D', $value, $part) === 1))
        ? array((int) $part[1], (int) $part[2], (int) $part[3]) : null;
}

/**
 * A press of the button.
 *
 * @param int   $account_id the account the screen is open on
 * @param array $pressed    erp_refund_elsewhere_pressed()
 * @param int   $created_by
 * @return array erp_refund_elsewhere_free()
 */
function erp_refund_elsewhere_press($account_id, array $pressed, $created_by)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

    list($order_id, $invoice_id, $seen) = $pressed;

    $read = function () use ($order_id, $invoice_id) {
        return erp_refund_elsewhere_by_invoice(pg_refund_elsewhere_open(pg_refund_elsewhere_gone($order_id)))[$invoice_id] ?? array();
    };
    $takes = $read();
    $error = '';

    if (empty($takes) || ((int) db_value("SELECT account_id FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1") !== (int) $account_id)) {
        $error = lang('No money of this refund is left on that invoice.');
    } elseif ((int) array_sum(array_column($takes, 'amount')) !== $seen) {
        $error = lang('What can be taken off this invoice has changed since the page was opened. Look at the amount again.');
    }

    if ($error !== '') {
        return array('success' => false, 'rows' => array(), 'error' => $error);
    }

    return erp_refund_elsewhere_free($takes, (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'"), $created_by, $read);
}
