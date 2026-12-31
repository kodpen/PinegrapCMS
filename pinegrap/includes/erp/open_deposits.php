<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the money an account holds that no invoice has taken yet, named on
 * an open invoice of that account.
 *
 * A deposit is recorded before there is an invoice, so nothing ties it to the
 * one issued later: the invoice asks for the whole amount while the account
 * already holds a part of it. This only reads and names; allocating stays a
 * person's step on the receipt's screen (erp_settlement_allocate()).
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

// How many receipts an invoice names at most; the rest is counted.
if (!defined('ERP_OPEN_DEPOSITS_SHOWN')) {
    define('ERP_OPEN_DEPOSITS_SHOWN', 5);
}

/**
 * The part of an account's money that no open invoice explains: what the
 * customer has paid beyond their invoices on a sale, what the shop has paid
 * the supplier beyond theirs on a purchase. Pure.
 *
 * The balance alone does not say it: a customer who owes 4,260 on an invoice
 * and left a deposit of 1,000 has a balance of 3,260, not a credit.
 *
 * @param int  $position      the ledger, debit less credit
 * @param int  $open_sales    open on the account's sales invoices
 * @param int  $open_purchase open on its purchase invoices
 * @param bool $is_sales      whose money is asked for
 * @return int  Kurus, never negative
 */
function erp_open_deposit_credit($position, $open_sales, $open_purchase, $is_sales)
{
    $credit = (int) $open_sales - (int) $open_purchase - (int) $position;

    return max(0, $is_sales ? $credit : -$credit);
}

/**
 * The receipts to name, with the part of each that is named, together never
 * more than the credit. Pure.
 *
 * Money given back is a movement of its own that no record ties to the
 * receipt it returns, so that receipt still reads as unallocated. One whose
 * left amount went the other way on the same day or later is therefore named
 * only when the others do not make up the credit; otherwise the newest first.
 *
 * @param array $receipts rows with id, doc_date and left_amount
 * @param array $returned the unallocated movements the other way, same keys
 * @param int   $credit   erp_open_deposit_credit()
 * @return array  the rows named, each with a 'named' amount
 */
function erp_open_deposit_pick(array $receipts, array $returned, $credit)
{
    $newest_first = function ($a, $b) {
        $by_date = strcmp((string) $b['doc_date'], (string) $a['doc_date']);

        return ($by_date !== 0) ? $by_date : ((int) $b['id'] - (int) $a['id']);
    };

    usort($receipts, $newest_first);
    usort($returned, $newest_first);

    // The receipts by their left amount, so an account with many of both is
    // not compared one by one.
    $by_amount = array();
    foreach ($receipts as $index => $receipt) {
        $by_amount[(int) $receipt['left_amount']][] = $index;
    }

    // The oldest return first, each to the newest receipt it can give back:
    // a receipt taken before one return was taken before the later ones too.
    $last = array();
    foreach (array_reverse($returned) as $return) {
        $amount = (int) $return['left_amount'];

        foreach (($by_amount[$amount] ?? array()) as $place => $index) {
            if (strcmp((string) $receipts[$index]['doc_date'], (string) $return['doc_date']) <= 0) {
                $last[$index] = true;
                unset($by_amount[$amount][$place]);
                break;
            }
        }
    }

    $ordered = array_merge(array_diff_key($receipts, $last), array_intersect_key($receipts, $last));
    $credit = (int) $credit;
    $named = array();

    foreach ($ordered as $receipt) {
        $share = min($credit, (int) $receipt['left_amount']);

        if ($share <= 0) {
            break;
        }

        $receipt['named'] = $share;
        $named[] = $receipt;
        $credit -= $share;
    }

    return $named;
}

/**
 * The condition that keeps the rows whose money is in one currency, as
 * erp_fx_money_currency() reads a row. Pure.
 *
 * @param string $alias    the table's alias
 * @param string $currency erp_fx_money_currency() of the invoice
 * @param string $base     erp_base_currency()
 * @param bool   $fx_on    erp_fx_enabled()
 * @return string
 */
function erp_open_deposit_currency_sql($alias, $currency, $base, $fx_on)
{
    $code = escape($currency);

    if ($fx_on) {
        return $alias . ".currency = '" . $code . "'";
    }

    return ($currency === $base)
        ? '(' . $alias . ".currency IN ('', '" . $code . "') OR " . $alias . '.exchange_rate = 1)'
        : '(' . $alias . ".currency = '" . $code . "' AND " . $alias . '.exchange_rate <> 1)';
}

/**
 * What is held, as erp_account_open_deposits() returns it. Pure.
 *
 * The total is the whole credit. The receipts name a part of it: an invoice
 * paid and then returned leaves its money on the account with the receipt
 * still allocated, and an opening balance never had one.
 *
 * @param int   $credit erp_open_deposit_credit()
 * @param array $named  erp_open_deposit_pick()
 * @return array  count of the receipts named; total, the credit (kurus);
 *                named, the part of it the receipts name (kurus); rows, the
 *                first ERP_OPEN_DEPOSITS_SHOWN of them
 */
function erp_open_deposits_answer($credit, array $named)
{
    return array(
        'count' => count($named),
        'total' => (int) $credit,
        'named' => (int) array_sum(array_column($named, 'named')),
        'rows' => array_slice($named, 0, ERP_OPEN_DEPOSITS_SHOWN),
    );
}

/**
 * What the account of an open invoice holds: erp_account_open_deposits() for
 * the invoice's side and currency, nothing for one that asks for no money.
 *
 * @param array $invoice id, account_id, direction, doc_type, status, currency,
 *                       exchange_rate, grand_total, paid_total
 * @return array  erp_account_open_deposits(), with invoices, those some of it
 *                stands on (erp_over_allocated_invoices()), and refunded,
 *                the refunds whose money still pays this invoice, a paid one
 *                included (erp_refund_elsewhere_notes()), and held_deposits,
 *                erp_held_deposit_rows() of the account: they cover nothing
 */
function erp_open_deposits($invoice)
{
    require_once(__DIR__ . '/refund_elsewhere.php');

    $refunded = ((string) $invoice['direction'] === 'sales') ? erp_refund_elsewhere_notes((int) ($invoice['account_id'] ?? 0), (int) $invoice['id']) : array();

    if (erp_invoice_open_amount($invoice) <= 0) {
        return erp_open_deposits_answer(0, array()) + array('refunded' => $refunded);
    }

    $currency = erp_fx_money_currency($invoice);
    $is_sales = ((string) $invoice['direction'] === 'sales');
    $held = erp_account_open_deposits((int) ($invoice['account_id'] ?? 0), $currency, $is_sales);

    // Some of it may stand on another invoice that asks for less after a
    // return, where it can be freed (over_allocated.php).
    return $held + array('refunded' => $refunded, 'held_deposits' => erp_held_deposit_rows(array((int) ($invoice['account_id'] ?? 0)), (string) $invoice['direction']), 'invoices' => erp_over_allocated_invoices((int) ($invoice['account_id'] ?? 0), $currency, $is_sales, $held['total'] - $held['named']));
}

/**
 * The receipts and payments of an account with a part no document has taken,
 * in one currency; what is left out is told at erp_account_open_deposits().
 *
 * @param int    $account_id
 * @param string $currency erp_fx_money_currency()
 * @return array  'collection' and 'payment' => rows with id, doc_type,
 *                doc_date and left_amount
 */
function erp_open_deposit_rows($account_id, $currency)
{
    $account_id = (int) $account_id;
    $base = erp_base_currency();
    $fx_on = erp_fx_enabled();

    $bounced = erp_cheques_ready()
        ? " AND NOT EXISTS (SELECT 1 FROM erp_cheques q
                WHERE q.account_id = t.account_id AND q.status = 'bounced' AND t.doc_id IN (q.open_cash_id, q.close_cash_id))"
        : '';

    // Only what the choice needs: an account can hold tens of thousands of
    // receipts, and the few that are shown are read whole below.
    $rows = array('collection' => array(), 'payment' => array());
    foreach ((array) db_items("SELECT t.id, t.doc_type, t.doc_date,
            t.amount - " . pg_erp_settled_sql('e.account_txn_id = t.id') . "
                - GREATEST(0, COALESCE((SELECT SUM(IF(r.direction = t.direction, -r.amount, r.amount)) FROM erp_account_transactions r
                    WHERE r.doc_type = 'cash_rounding' AND r.doc_id = t.doc_id), 0)) AS left_amount
        FROM erp_account_transactions t
        WHERE t.account_id = '" . $account_id . "'
          AND t.doc_type IN ('collection', 'payment')" . erp_held_deposit_ordinary_sql('t') . "
          AND " . erp_open_deposit_currency_sql('t', $currency, $base, $fx_on) . "
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions c WHERE c.doc_type = 'cancel' AND c.doc_id = t.doc_id)" . $bounced . "
        HAVING left_amount > 0") as $row) {
        $rows[(string) $row['doc_type']][] = $row;
    }

    return $rows;
}

/**
 * The money of an account that no document has taken, in one currency: what
 * a customer has with the shop, or the shop with a supplier.
 *
 * What counts: the account's credit (erp_open_deposit_credit()), whatever it
 * comes from. The receipts, or the payments to a supplier, with a part not
 * allocated name it as far as they go; the rest comes from a return, an
 * opening balance or another entry, and has nothing to allocate.
 *
 * What does not:
 * - a deposit to be given back (held_deposit.php);
 * - a cancelled receipt or payment;
 * - both movements of a bounced cheque or note, which take no allocation;
 * - fx_diff rows, which square the base value of a document in another
 *   currency and are nobody's money;
 * - money in another currency, which cannot close a document in this one
 *   (erp_settlement_allocate()); each currency is asked for on its own;
 * - on an account that is customer and supplier at once, what the other side
 *   explains: open invoices of both sides are taken into the credit, so an
 *   advance received and an advance paid cancel each other out.
 *
 * @param int    $account_id
 * @param string $currency erp_fx_money_currency() of the document asked about
 * @param bool   $is_sales true for a customer's money, false for a supplier's
 * @return array  erp_open_deposits_answer(), each row with cash_id,
 *                description, order_id and order_number
 */
function erp_account_open_deposits($account_id, $currency, $is_sales)
{
    $none = erp_open_deposits_answer(0, array());
    $account_id = (int) $account_id;

    if ($account_id <= 0) {
        return $none;
    }

    $base = erp_base_currency();
    $fx_on = erp_fx_enabled();

    $position = (int) db_value("SELECT COALESCE(SUM(IF(t.direction = 'debit', 1, -1) * " . erp_held_deposit_free_sql('t') . "), 0)
        FROM erp_account_transactions t
        WHERE t.account_id = '" . $account_id . "'
          AND t.kind <> 'fx_diff'
          AND " . erp_open_deposit_currency_sql('t', $currency, $base, $fx_on));

    $open = array('sales' => 0, 'purchase' => 0);
    foreach ((array) db_items("SELECT i.direction, SUM(GREATEST(0, i.grand_total - i.paid_total - COALESCE(
                (SELECT SUM(r.grand_total) FROM erp_invoices r
                    WHERE r.parent_invoice_id = i.id AND r.doc_type = 'return' AND r.status <> 'cancelled'), 0))) AS open_amount
        FROM erp_invoices i
        WHERE i.account_id = '" . $account_id . "'
          AND i.doc_type = 'invoice'
          AND i.status IN ('issued', 'partially_paid')
          AND " . erp_open_deposit_currency_sql('i', $currency, $base, $fx_on) . "
        GROUP BY i.direction") as $row) {
        $open[(string) $row['direction']] = (int) $row['open_amount'];
    }

    // A line of an opening balance is open until money is put on it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

    foreach (erp_opening_lines_rows(" AND t.account_id = '" . $account_id . "' AND " . erp_open_deposit_currency_sql('t', $currency, $base, $fx_on)) as $row) {
        $open[((string) $row['direction'] === 'credit') ? 'purchase' : 'sales'] += max(0, (int) $row['amount'] - (int) $row['paid']);
    }

    $credit = erp_open_deposit_credit($position, $open['sales'], $open['purchase'], $is_sales);

    if ($credit <= 0) {
        return $none;
    }

    $rows = erp_open_deposit_rows($account_id, $currency);
    $named = $is_sales
        ? erp_open_deposit_pick($rows['collection'], $rows['payment'], $credit)
        : erp_open_deposit_pick($rows['payment'], $rows['collection'], $credit);

    $held = erp_open_deposits_answer($credit, $named);

    if (empty($held['rows'])) {
        return $held;
    }

    $shown = array();
    foreach ($held['rows'] as $row) {
        $shown[(int) $row['id']] = $row;
    }

    // The order a receipt was taken for: money of an order not invoiced yet
    // is on the account too, and the reader sees whose it is.
    $has_order = erp_overdue_column_exists('erp_cash_transactions', 'order_id');

    foreach ((array) db_items("SELECT t.id, t.doc_id AS cash_id, t.description, "
            . ($has_order ? 'c.order_id, o.order_number' : "0 AS order_id, '' AS order_number") . "
        FROM erp_account_transactions t"
            . ($has_order ? ' LEFT JOIN erp_cash_transactions c ON c.id = t.doc_id LEFT JOIN orders o ON o.id = c.order_id' : '') . "
        WHERE t.id IN (" . implode(',', array_keys($shown)) . ")") as $row) {
        $shown[(int) $row['id']] += $row;
    }

    $held['rows'] = array_values($shown);

    return $held;
}

/**
 * The note under the figures of an open invoice: how much the account holds,
 * the receipts it is on, and the part that has none; before it, the refunds
 * whose money still pays the invoice. A receipt is a link for a viewer who may open
 * it, otherwise its number alone (erp_receipt_link_html()).
 *
 * @param array     $held        erp_open_deposits()
 * @param array     $invoice     id, direction, order_id, account_id
 * @param string    $currency    the invoice's currency
 * @param bool|null $can_open    may open a receipt; null reads the viewer's right
 * @param bool|null $can_record  may allocate; null reads the viewer's right
 * @return string  HTML, '' when nothing is held and no refund is named
 */
function erp_open_deposits_html(array $held, $invoice, $currency, $can_open = null, $can_record = null)
{
    $output_refunded = '';

    if (!empty($held['refunded'])) {
        $may_free = ($can_record === null) ? erp_can_record_receipt() : $can_record;
        $output_refunded = '
                    <div class="alert theme-warning d-flex align-items-start gap-3 mt-3 mb-0" id="erp_refund_elsewhere">
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        <div class="flex-grow-1 min-w-0 d-flex flex-column gap-5">' . erp_refund_elsewhere_html($held['refunded'], false, $may_free) . '
                        </div>
                    </div>' . ($may_free ? erp_refund_elsewhere_form((int) $invoice['account_id'], 'invoice') : '');
    }

    // A deposit to be given back stands in a note of its own.
    $output_deposit = erp_held_deposit_html((array) ($held['held_deposits'] ?? array()), (string) $invoice['direction'], $can_open);
    $output_refunded .= ($output_deposit !== '') ? '
                    <div class="alert theme-secondary d-flex align-items-start gap-3 mt-3 mb-0" id="erp_held_deposit">
                        <i class="bi bi-safe" aria-hidden="true"></i>
                        <div class="flex-grow-1 min-w-0">' . $output_deposit . '</div>
                    </div>' : '';

    if ((int) $held['total'] <= 0) {
        return $output_refunded;
    }

    $is_sales = ((string) $invoice['direction'] === 'sales');
    $total = erp_money_out_currency((int) $held['total'], $currency);
    $own_orders = erp_invoice_orders($invoice);
    $rows = '';

    foreach ($held['rows'] as $row) {
        $label = lang(array('string' => $is_sales ? 'Receipt #{var:1}' : 'Payment #{var:1}', 'vars' => (int) $row['cash_id']));
        $facts = array(
            erp_receipt_link_html((int) $row['cash_id'], $label, 'pg-link-body-emphasis', $can_open),
            h(prepare_form_data_for_output((string) $row['doc_date'], 'date', false)),
            '<b class="text-nowrap">' . h(erp_money_out_currency((int) $row['named'], $currency)) . '</b>',
        );

        if (((int) ($row['order_id'] ?? 0) > 0) && !in_array((int) $row['order_id'], $own_orders, true) && ((string) $row['order_number'] !== '')) {
            $facts[] = h(lang(array('string' => 'Order #{var:1}', 'vars' => (string) $row['order_number'])));
        }

        $description = trim((string) $row['description']);

        $rows .= '
                                <li class="mt-3">' . implode(' &middot; ', $facts)
            . (($description !== '') ? '<div class="small text-break">' . h($description) . '</div>' : '') . '</li>';
    }

    $more = (int) $held['count'] - count($held['rows']);
    if ($more > 0) {
        $rows .= '
                                <li class="mt-3"><a href="edit_erp_account.php?id=' . (int) $invoice['account_id'] . '" class="pg-link-body-emphasis">' . h(lang(array('string' => 'and {var:1} more on the account', 'vars' => $more))) . '</a></li>';
    }

    // After the line about allocating, which speaks of the receipts alone.
    $on_invoices = (array) ($held['invoices'] ?? array());
    $rest = (int) $held['total'] - (int) $held['named'] - (int) array_sum(array_column($on_invoices, 'over'));
    $output_rest = erp_over_allocated_lines($on_invoices, $currency) . (($rest > 0)
        ? '
                            <div class="mt-3" id="erp_open_deposits_rest">'
            . ((!empty($held['rows']) || !empty($on_invoices)) ? '<b class="text-nowrap">' . h(erp_money_out_currency($rest, $currency)) . '</b>' : '')
            . '<div class="small">' . h(lang('From a return, an opening balance or another entry on the account, without a receipt or payment to allocate')) . '</div></div>'
        : '');

    return $output_refunded . '
                    <div class="alert theme-primary d-flex align-items-start gap-3 mt-3 mb-0" id="erp_open_deposits">
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                        <div class="flex-grow-1">
                            <div>' . h(lang(array(
                                'string' => $is_sales ? 'The account holds {var:1} that is not tied to an invoice yet.' : 'You have {var:1} with this account that is not tied to an invoice yet.',
                                'vars' => $total,
                            ))) . '</div>'
                            . (($rows !== '') ? '
                            <ul class="list-unstyled mb-0">' . $rows . '
                            </ul>' : '')
                            . (!empty($held['rows']) && erp_can_open_receipt($can_open) && (($can_record === null) ? erp_can_record_receipt() : $can_record)
                                ? '
                            <div class="small mt-3">' . h($is_sales
                                ? lang('To take it off this invoice, open the receipt and allocate it.')
                                : lang('To take it off this invoice, open the payment and allocate it.')) . '</div>'
                                : '') . $output_rest . '
                        </div>
                    </div>';
}
