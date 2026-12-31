<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the words a customer or a supplier reads for a movement.
 *
 * A reversal and a cheque's step are stored with the reason staff typed: it
 * belongs to the books, where the account's screen, the API and the
 * accountant's files show it. A paper that leaves the store - the
 * reconciliation letter with its mail and its copy on My Invoices, the
 * printed statement - names such a movement by the document it points at.
 * The words are made when the paper is, in the language it is written in, so
 * a movement stored earlier reads the same way.
 *
 * A receipt's own description is written for its reader and stays.
 *
 * What the software words by itself - an exchange difference, a remainder
 * closed, a cash rounding, a cancelled invoice, a gift card, store credit -
 * is stored in the language of whoever recorded it, so it is worded again in
 * the paper's.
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
 * The documents the movements point at, read at once for a whole statement.
 *
 * The doc_id of a 'cancel' movement is a till movement's for a receipt, an
 * invoice's for an invoice or a return, so both are read.
 *
 * @param array $rows  erp_account_transactions rows
 * @return array  reversals: receipt id => its reversals in the tills, each with
 *                the receipt it turned round (nulls when that is gone);
 *                invoices: invoice id => its account; cheques: the id of the
 *                payment that closed one => kind, serial_no, status;
 *                numbers: invoice id => its full number; movements: the ledger
 *                rows a difference points at; rounded: receipt id => doc_type
 *                and the id of its first rounding; orders: order id => its number
 */
function erp_outsider_movement_facts(array $rows)
{
    $facts = array('reversals' => array(), 'invoices' => array(), 'cheques' => array(), 'numbers' => array(), 'movements' => array(), 'rounded' => array(), 'orders' => array());
    $cancelled = array();
    $payments = array();
    $rounded = array();
    $pointed = array();
    $numbered = array();
    $orders = array();

    foreach ($rows as $row) {
        $doc_id = (int) ($row['doc_id'] ?? 0);

        if (((string) ($row['doc_type'] ?? '') === 'cancel') && ((string) ($row['kind'] ?? '') === 'adjustment')) {
            $cancelled[$doc_id] = $doc_id;
        } elseif ((string) ($row['doc_type'] ?? '') === 'payment') {
            $payments[$doc_id] = $doc_id;
        } elseif ((string) ($row['doc_type'] ?? '') === 'cash_rounding') {
            $rounded[$doc_id] = $doc_id;
        } elseif (erp_outsider_points_at_movement($row)) {
            $pointed[$doc_id] = $doc_id;
        }
    }

    if ($pointed) {
        foreach ((array) db_items("SELECT id, kind, direction, currency, amount_base, doc_type, doc_id, description
            FROM erp_account_transactions WHERE id IN (" . implode(',', $pointed) . ")") as $movement) {
            $facts['movements'][(int) $movement['id']] = $movement;
        }

        // A difference taken back names one that may point at a movement itself.
        $deeper = array();

        foreach ($facts['movements'] as $movement) {
            if (erp_outsider_points_at_movement($movement) && !isset($facts['movements'][(int) $movement['doc_id']])) {
                $deeper[(int) $movement['doc_id']] = (int) $movement['doc_id'];
            }
        }

        foreach ($deeper ? (array) db_items("SELECT id, currency FROM erp_account_transactions WHERE id IN (" . implode(',', $deeper) . ")") : array() as $movement) {
            $facts['movements'][(int) $movement['id']] = $movement;
        }
    }

    foreach (array_merge($rows, array_values($facts['movements'])) as $row) {
        if (erp_outsider_names_invoice($row)) {
            $numbered[(int) $row['doc_id']] = (int) $row['doc_id'];
        } elseif ((string) ($row['doc_type'] ?? '') === 'store_credit_order') {
            $orders[(int) $row['doc_id']] = (int) $row['doc_id'];
        }
    }

    if ($orders) {
        foreach ((array) db_items("SELECT id, order_number FROM orders WHERE id IN (" . implode(',', $orders) . ")") as $order) {
            $facts['orders'][(int) $order['id']] = (string) $order['order_number'];
        }
    }

    if ($numbered) {
        foreach ((array) db_items("SELECT id, full_number FROM erp_invoices WHERE id IN (" . implode(',', $numbered) . ")") as $invoice) {
            $facts['numbers'][(int) $invoice['id']] = (string) $invoice['full_number'];
        }
    }

    if ($rounded) {
        foreach ((array) db_items("SELECT c.id, c.doc_type,
                (SELECT MIN(t.id) FROM erp_account_transactions t WHERE t.doc_type = 'cash_rounding' AND t.doc_id = c.id) AS first_id
            FROM erp_cash_transactions c WHERE c.id IN (" . implode(',', $rounded) . ")") as $receipt) {
            $facts['rounded'][(int) $receipt['id']] = $receipt;
        }
    }

    if ($cancelled) {
        $ids = implode(',', $cancelled);

        foreach ((array) db_items("SELECT r.doc_id, r.account_id, r.direction, r.description,
                c.id AS receipt_id, " . erp_receipt_number_select('c') . " AS receipt_number, c.direction AS receipt_direction, c.doc_date AS receipt_date
            FROM erp_cash_transactions r
            LEFT JOIN erp_cash_transactions c ON c.id = r.doc_id AND c.doc_type IN ('collection', 'payment')
            WHERE r.doc_type = 'cancel' AND r.doc_id IN (" . $ids . ")") as $reversal) {
            $facts['reversals'][(int) $reversal['doc_id']][] = $reversal;
        }

        foreach ((array) db_items("SELECT id, account_id FROM erp_invoices WHERE id IN (" . $ids . ")") as $invoice) {
            $facts['invoices'][(int) $invoice['id']] = (int) $invoice['account_id'];
        }
    }

    if ($payments && erp_cheques_ready()) {
        foreach ((array) db_items("SELECT close_cash_id, kind, serial_no, status FROM erp_cheques
            WHERE status IN ('bounced', 'endorsed') AND close_cash_id IN (" . implode(',', $payments) . ")") as $cheque) {
            $facts['cheques'][(int) $cheque['close_cash_id']] = $cheque;
        }
    }

    return $facts;
}

/**
 * Whether a row's doc_id is another ledger row's: the difference it takes
 * back, or the movement that brought the account to zero. Pure.
 *
 * @param array $row  an erp_account_transactions row
 * @return bool
 */
function erp_outsider_points_at_movement(array $row)
{
    return ((string) ($row['kind'] ?? '') === 'fx_diff')
        && in_array((string) ($row['doc_type'] ?? ''), array('cancel', 'fx_square', 'fx_square_own', 'fx_square_held'), true);
}

/**
 * Whether a row's words hold the number of the invoice its doc_id is. A
 * cancelled receipt's doc_id is a till movement's; erp_outsider_movement_text()
 * tells the two apart. Pure.
 *
 * @param array $row  an erp_account_transactions row
 * @return bool
 */
function erp_outsider_names_invoice(array $row)
{
    $doc_type = (string) ($row['doc_type'] ?? '');

    return in_array($doc_type, array('fx_diff', 'remainder', 'gift_card', 'store_credit'), true)
        || (($doc_type === 'cancel') && in_array((string) ($row['kind'] ?? ''), array('adjustment', 'writeoff'), true));
}

/**
 * A movement the software worded, in the language the paper is written in.
 * The same words its posting stored. Pure but for lang().
 *
 * @param array $row    an erp_account_transactions row
 * @param array $facts  erp_outsider_movement_facts()
 * @return string  the stored description where the document cannot be read
 */
function erp_outsider_software_text(array $row, array $facts)
{
    $stored = (string) ($row['description'] ?? '');
    $doc_type = (string) ($row['doc_type'] ?? '');
    $doc_id = (int) ($row['doc_id'] ?? 0);
    $number = erp_outsider_names_invoice($row) ? (string) ($facts['numbers'][$doc_id] ?? '') : '';
    $movement = $facts['movements'][$doc_id] ?? null;

    if (($doc_type === 'store_credit_order') && isset($facts['orders'][$doc_id])) {
        $order = lang(array('string' => 'Order #{var:1}', 'vars' => $facts['orders'][$doc_id]));

        return ((string) ($row['kind'] ?? '') === 'fx_diff')
            ? lang(array('string' => 'Exchange difference on {var:1}', 'vars' => $order))
            : ($order . ' - ' . lang('Store credit'));
    }

    if ((string) ($row['kind'] ?? '') === 'fx_diff') {
        if (($doc_type === 'fx_diff') && ($number !== '')) {
            return lang(array('string' => 'Exchange difference on {var:1}', 'vars' => $number));
        }

        if (!erp_outsider_points_at_movement($row) || !is_array($movement)) {
            return $stored;
        }

        return ($doc_type === 'cancel')
            ? lang(array('string' => '{var:1} cancelled', 'vars' => erp_outsider_software_text($movement, $facts)))
            : erp_fx_square_text((string) $movement['currency'], (int) ($row['amount_base'] ?? 0), $doc_type);
    }

    if (($doc_type === 'cash_rounding') && isset($facts['rounded'][$doc_id])) {
        $receipt = $facts['rounded'][$doc_id];

        if ((int) ($row['id'] ?? 0) > (int) $receipt['first_id']) {
            return lang(array('string' => 'Cash rounding of #{var:1} taken back', 'vars' => $doc_id));
        }

        return lang(array('string' => ((string) $receipt['doc_type'] === 'collection') ? 'Cash rounding of receipt #{var:1}' : 'Cash rounding of payment #{var:1}', 'vars' => $doc_id));
    }

    if ($number === '') {
        return $stored;
    }

    if ($doc_type === 'remainder') {
        return ((int) ($row['created_by'] ?? 1) === 0)
            ? lang(array('string' => 'Remainder of {var:1} closed: its e-document was issued lower', 'vars' => $number))
            : lang(array('string' => 'Remainder of {var:1} closed', 'vars' => $number));
    }

    if (($doc_type === 'cancel') && ((string) ($row['kind'] ?? '') === 'writeoff')) {
        return lang(array('string' => 'Remainder of {var:1} open again', 'vars' => $number));
    }

    // An invoice and the gift card that paid it are turned round under one
    // key; only the card's row has words after the number.
    if ($doc_type === 'cancel') {
        return lang(array(
            'string' => '{var:1} cancelled',
            'vars' => (strpos($stored, $number . ' - ') === 0) ? ($number . ' - ' . lang('Gift Card')) : $number,
        ));
    }

    // What the card paid is a credit; what is given back as store credit, a debit.
    return $number . ' - ' . ((($doc_type === 'gift_card') && ((string) ($row['direction'] ?? '') === 'credit')) ? lang('Gift Card') : lang('Store credit'));
}

/**
 * What an outside reader is told a movement was. Pure but for lang() and the
 * date's form.
 *
 * @param array $row    an erp_account_transactions row
 * @param array $facts  erp_outsider_movement_facts() of the statement it is in
 * @return string  the stored description of a receipt or payment, or where the document is gone
 */
function erp_outsider_movement_text(array $row, array $facts)
{
    $stored = (string) ($row['description'] ?? '');
    $doc_type = (string) ($row['doc_type'] ?? '');
    $doc_id = (int) ($row['doc_id'] ?? 0);

    if (($doc_type === 'payment') && isset($facts['cheques'][$doc_id])) {
        $cheque = $facts['cheques'][$doc_id];
        $kinds = erp_cheque_kinds();


        return erp_receipt_line_text($row['full_number'] ?? '', lang(array(
            'string' => ((string) $cheque['status'] === 'endorsed') ? '{var:1} passed on' : '{var:1} bounced',
            'vars' => trim(($kinds[(string) $cheque['kind']] ?? '') . ' ' . (string) $cheque['serial_no']),
        )));
    }

    // The other reversals (an exchange difference, a remainder) are worded by
    // the software from the document.
    if (($doc_type !== 'cancel') || ((string) ($row['kind'] ?? '') !== 'adjustment')) {
        return erp_outsider_software_text($row, $facts);
    }

    $named = null;

    foreach ($facts['reversals'][$doc_id] ?? array() as $reversal) {
        // Money that left the till is a debit of its account.
        if (((int) $reversal['account_id'] !== (int) $row['account_id'])
            || (((string) $reversal['direction'] === 'out') !== ((string) $row['direction'] === 'debit'))) {
            continue;
        }

        // Both halves are stored with one text, which tells a receipt's
        // reversal from that of an invoice with the same id.
        if ((string) $reversal['description'] === $stored) {
            return erp_outsider_reversal_text($reversal);
        }

        $named = $reversal;
    }

    if (($facts['invoices'][$doc_id] ?? 0) === (int) $row['account_id']) {
        return erp_outsider_software_text($row, $facts);
    }

    return ($named !== null) ? erp_outsider_reversal_text($named) : lang('Cancellation of an earlier movement');
}

/**
 * A cancelled receipt or payment by its number and day. Pure but for lang()
 * and the date's form.
 *
 * @param array $reversal  one of the facts' reversals
 * @return string
 */
function erp_outsider_reversal_text(array $reversal)
{
    if ((int) $reversal['receipt_id'] <= 0) {
        return ((string) $reversal['direction'] === 'in') ? lang('Cancellation of a payment') : lang('Cancellation of a receipt');
    }

    return lang(array(
        'string' => ((string) $reversal['receipt_direction'] === 'out')
            ? 'Cancellation of payment {var:1} dated {var:2}'
            : 'Cancellation of receipt {var:1} dated {var:2}',
        'vars' => array(erp_receipt_name(array('id' => $reversal['receipt_id'], 'full_number' => $reversal['receipt_number'] ?? '')), erp_document_date($reversal['receipt_date'])),
    ));
}

/**
 * A statement's rows as an outside reader gets them.
 *
 * @param array      $rows   erp_account_statement()['rows']
 * @param array|null $facts  null reads them
 * @return array  the same rows, their descriptions erp_outsider_movement_text()
 */
function erp_outsider_statement_rows(array $rows, $facts = null)
{
    $facts = ($facts === null) ? erp_outsider_movement_facts($rows) : $facts;

    foreach ($rows as $index => $row) {
        $rows[$index]['description'] = erp_outsider_movement_text($row, $facts);
    }

    return $rows;
}
