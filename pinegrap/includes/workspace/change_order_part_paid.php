<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a part of the payment an order waits for, recorded with the
 * order's action "paid" and an amount (change_order_money.php): the receipt
 * View Order's "Record a Receipt" writes against the order's invoice, laid out
 * and stored by the functions of a payment on an invoice
 * (change_erp_payment.php), so there is one way of writing the money. The
 * order goes on waiting for the rest.
 *
 * It follows the receipt's own rules: the ERP on, an issued invoice, a till
 * that takes the order's currency, and the right to the ERP and to cash and
 * bank beside the shop's. The whole of what is open is no part: that stays
 * Payment Received.
 *
 * Loaded with require_once by change_order_money.php and where a card is
 * drawn, told or applied.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether what is asked for is a part of the payment an order waits for: a
 * card kept as one, or an amount below what is open. What gift cards were
 * short of is another payment, recorded whole. Pure.
 *
 * @param array|null $awaited ws_order_money_awaited()
 * @param array      $values  field => value
 * @return bool
 */
function ws_order_part_paid_asked($awaited, $values)
{
    $part = (string) ($values['part'] ?? '');
    $amount = (int) ($values['amount'] ?? 0);

    return is_array($awaited) && ($awaited['part'] === 'payment')
        && (($part === 'receipt') || (($part === '') && ($amount > 0) && ($amount < $awaited['amount'])));
}

/**
 * Why a person may not record a part, or '': what the receipt's screen asks.
 *
 * @param array $viewer
 * @return string
 */
function ws_order_part_paid_refused($viewer)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !pg_schema_has('orders', 'erp_invoice_id')) {
        return lang('A part of a payment is recorded as a receipt of the ERP, which is off. Only the whole payment can be recorded, with no amount.');
    }

    if (empty($viewer['erp']) || empty($viewer['erp_cash'])) {
        return lang('Recording a part of a payment writes a receipt, which needs the right to the ERP and to cash and bank as well as the right to orders.');
    }

    return ws_change_erp_readonly_refusal($viewer, 'erp_account');
}

/**
 * The invoice a part is recorded on. While the order has none, the one it
 * would be issued, so that a missing till is asked for before an earlier step
 * of a chain writes it.
 *
 * @param array $order   orders row
 * @param int   $awaited what the order waits for, in minor units
 * @return array erp_invoices row; id 0 for one that is not there yet
 */
function ws_order_part_paid_invoice($order, $awaited)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
    $id = (int) ($order['erp_invoice_id'] ?? 0);
    $invoice = ($id > 0) ? db_item("SELECT * FROM erp_invoices WHERE id = '" . $id . "'") : null;

    if (is_array($invoice)) {
        return $invoice;
    }

    $money = erp_order_invoice_currency($order, erp_base_currency());

    return array(
        'id' => 0, 'status' => 'draft', 'full_number' => '', 'account_id' => 0, 'order_id' => (int) $order['id'], 'currency' => $money['currency'],
        'exchange_rate' => $money['rate'], 'exchange_rate_date' => $money['rate_date'], 'exchange_rate_source' => $money['source'],
        'will_total' => (int) $awaited,
    );
}

/**
 * What stands in the way of recording a part, for ws_order_money_plan().
 *
 * @param array $viewer
 * @param array $order   orders row
 * @param array $awaited ws_order_money_awaited()
 * @param array $values
 * @return array why ('' for nothing), key (no_invoice: an earlier step of a
 *               chain ends it), invoice
 */
function ws_order_part_paid_read($viewer, $order, $awaited, $values)
{
    $refused = ws_order_part_paid_refused($viewer);

    if ($refused !== '') {
        return array('why' => $refused, 'key' => '', 'invoice' => null);
    }

    $invoice = ws_order_part_paid_invoice($order, $awaited['amount']);
    $why = ($invoice['id'] > 0) ? ws_erp_payment_invoice_refusal($invoice) : '';

    if ($why === '') {
        $laid = ws_erp_payment_laid($invoice, $values);
        $why = $laid['error'];

        // The invoice would be paid in full and mark the order as paid.
        if (($why === '') && ($laid['settles'] >= $laid['open'])) {
            $why = lang('This amount closes the invoice of the order, so it is no part of the payment. Record the whole payment, with no amount, or the receipt on the invoice\'s own screen.');
        }
    }

    if ($invoice['id'] > 0) {
        return array('why' => $why, 'key' => '', 'invoice' => $invoice);
    }

    $none = lang('This order has no invoice yet, and a part of its payment is recorded on its invoice. The invoice is issued first, or the whole payment is recorded, with no amount.');

    return array('why' => trim($why . ' ' . $none), 'key' => ($why === '') ? 'no_invoice' : '', 'invoice' => $invoice);
}

/**
 * The items of a part's card, every value as it will be stored.
 *
 * @param array   $invoice ws_order_part_paid_invoice()
 * @param array[] $list    name, from, to
 * @return array[] as they came when the receipt is refused
 */
function ws_order_part_paid_fill($invoice, $list)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');

    $list = array_values(array_filter($list, function ($item) {
        return $item['name'] !== 'part';
    }));
    $filled = ws_erp_payment_fill($invoice, $list);

    return isset(array_column($filled, 'seen', 'name')['amount']) ? array_merge($filled, array(array('name' => 'part', 'from' => null, 'to' => 'receipt'))) : $list;
}

/**
 * Whether the items of a change are a part's. Pure.
 *
 * @param string  $type
 * @param string  $action
 * @param array[] $fields its items
 * @return bool
 */
function ws_order_part_paid_is($type, $action, $fields)
{
    return ((string) $type === 'order') && (ws_order_document_word($action, $fields) === 'part_paid');
}

/**
 * Whether the figures of a card are kept from a reader: they are the books',
 * for whoever has the right to cash and bank, as on a payment's own card.
 *
 * @param array $viewer
 * @param array $row    ws_ai_changes
 * @return bool
 */
function ws_order_part_paid_hidden($viewer, $row)
{
    return ((string) $row['record_type'] === 'order') && ((string) $row['action'] === 'paid') && (empty($viewer['erp']) || empty($viewer['erp_cash']))
        && ws_order_part_paid_is('order', 'paid', (array) json_decode((string) $row['fields'], true));
}

/**
 * Why a part proposed earlier is not recorded any more, or '': the open
 * amount, its receipts or the paid date changed since the card was drawn.
 *
 * @param int     $order_id
 * @param array[] $fields the items of the card
 * @return string
 */
function ws_order_part_paid_moved($order_id, $fields)
{
    if (!ws_order_part_paid_is('order', 'paid', $fields) || (ws_order_part_paid_refused(array('erp' => true, 'erp_cash' => true)) !== '')) {
        return '';
    }

    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");
    $invoice = is_array($order) ? ws_order_part_paid_invoice($order, 0) : array('id' => 0);

    // Without its invoice the press is refused for that.
    if ($invoice['id'] <= 0) {
        return '';
    }

    return ws_erp_payment_moved((array) (array_column($fields, 'seen', 'name')['amount'] ?? array()), ws_erp_payment_seen($invoice), erp_fx_money_currency($invoice));
}

/**
 * The rows of a part's card: those of a payment on an invoice.
 *
 * @param array   $row    ws_ai_changes
 * @param array[] $fields its items
 * @return array[] name, label, from, to, html
 */
function ws_order_part_paid_rows($row, $fields)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
    $account_id = (int) db_value("SELECT i.account_id FROM orders o INNER JOIN erp_invoices i ON i.id = o.erp_invoice_id WHERE o.id = '" . (int) $row['record_id'] . "'");
    $rows = array();

    foreach (ws_erp_payment_rows($row, $fields, $account_id) as $label => $text) {
        $rows[] = array('name' => '', 'label' => $label, 'from' => '', 'to' => $text, 'html' => str_replace("\n", '<br>', h($text)));
    }

    return $rows;
}

/**
 * What a person has to know before the press.
 *
 * @return string
 */
function ws_order_part_paid_warning()
{
    return lang('This records a part of the payment: a receipt is written on the invoice of the order, and the order goes on waiting for the rest.') . ' ' . ws_order_document_way_back('part_paid');
}

/**
 * Records a part, against the open amount the card showed. The order is read
 * again under the lock Payment Received writes under, so the two never record
 * one payment twice.
 *
 * @param array $viewer
 * @param int   $order_id
 * @param array $values
 * @param array $seen     field => what the card was drawn on
 * @return array ok, error, made, told
 */
function ws_order_part_paid_write($viewer, $order_id, $values, $seen)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');

    if (!pg_order_cancel_lock($order_id)) {
        return array('ok' => false, 'error' => pg_order_cancel_busy_message());
    }

    try {
        $read = ws_order_money_read('paid', $order_id, $values, $viewer);
        $done = ($read['why'] !== '') ? array('error' => $read['why'])
            : (empty($read['facts']['receipt']['invoice']) ? array('error' => lang('Invalid request.'))
            : ws_erp_payment_record($read['facts']['receipt']['invoice'], (int) $viewer['id'], $values, $seen, (int) $order_id));
    } finally {
        pg_order_cancel_unlock($order_id);
    }

    return ($done['error'] !== '') ? array('ok' => false, 'error' => $done['error'])
        : array('ok' => true, 'error' => '', 'made' => $done['made'], 'told' => array_merge($done['told'], array(lang('The order goes on waiting for the rest of its payment.'))));
}
