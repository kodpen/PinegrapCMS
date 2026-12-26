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
 *                payment that closed one => kind, serial_no, status
 */
function erp_outsider_movement_facts(array $rows)
{
    $facts = array('reversals' => array(), 'invoices' => array(), 'cheques' => array());
    $cancelled = array();
    $payments = array();

    foreach ($rows as $row) {
        $doc_id = (int) ($row['doc_id'] ?? 0);

        if (((string) ($row['doc_type'] ?? '') === 'cancel') && ((string) ($row['kind'] ?? '') === 'adjustment')) {
            $cancelled[$doc_id] = $doc_id;
        } elseif ((string) ($row['doc_type'] ?? '') === 'payment') {
            $payments[$doc_id] = $doc_id;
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
 * What an outside reader is told a movement was. Pure but for lang() and the
 * date's form.
 *
 * @param array $row    an erp_account_transactions row
 * @param array $facts  erp_outsider_movement_facts() of the statement it is in
 * @return string  the stored description where it holds nothing of the staff's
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
        return $stored;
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
        return $stored;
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
