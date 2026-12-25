<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The buyer's order summary: the printed sheet (order_invoice_print.php) and
 * the button on the order page (the order view widget) that opens it. The
 * payment state both print, the seller's lines on the sheet, and when the
 * button opens the order's ERP invoice instead.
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
 * The state of an order as its buyer reads it: awaiting payment while its
 * money has not arrived, partially paid once a part of its transfer came,
 * else the order's status. orders.status itself says nothing about the
 * payment. An order on the customer's account waits for no transfer. That
 * the shop downloaded its orders ("exported") is no state of the buyer's
 * order: it stays complete.
 *
 * @param array $order      status and what pg_order_awaiting_payment() reads;
 *                          part_payment (pg_order_part_payment(), absent:
 *                          none) and erp_on_account
 * @param bool  $paid_known orders.paid_at exists: without it nobody knows
 * @return array text (translated) and stage (_pg_order_status_stage())
 */
function pg_order_customer_state(array $order, $paid_known)
{
    if ($paid_known && pg_order_awaiting_payment($order)) {
        $part = $order['part_payment'] ?? null;
        $came = is_array($part) && ($part['state'] === 'waiting') && empty($order['erp_on_account']) && !pg_order_gift_card_short_waits($order);

        return array('text' => $came ? lang('Partially paid') : lang('Awaiting Payment'), 'stage' => 'pending');
    }

    $status = (string) ($order['status'] ?? '');
    $status = ($status === 'exported') ? 'complete' : $status;

    return array('text' => pg_order_log_status($status), 'stage' => _pg_order_status_stage($status));
}

/**
 * pg_order_customer_state() for a row read without the columns that came
 * with later upgrades (paid_at, gift_card_short, erp_on_account) or what was
 * received of its transfer, which are read here.
 *
 * @param array $order orders row: id, status, total, payment_method, transaction_id, order_date
 * @return array
 */
function pg_order_customer_state_of(array $order)
{
    $paid_known = pg_schema_has('orders', 'paid_at');
    $columns = array_merge(
        $paid_known ? array('paid_at') : array(),
        pg_order_gift_card_short_ready() ? array('gift_card_short') : array(),
        pg_schema_has('orders', 'erp_on_account') ? array('erp_on_account') : array()
    );

    if ($columns) {
        $row = db_item("SELECT " . implode(', ', $columns) . " FROM orders WHERE id = '" . (int) ($order['id'] ?? 0) . "' LIMIT 1");
        $order = (is_array($row) ? $row : array()) + $order;
    }

    $order['part_payment'] = pg_order_part_payment_of($order);

    return pg_order_customer_state($order, $paid_known);
}

/**
 * The seller's address under its name on the sheet, one entry per line, the
 * country by its name. Empty when no address is kept in Site Settings. Pure.
 *
 * @param array $organization address_1, address_2, zip_code, city, state, country
 * @return string[]
 */
function pg_order_summary_seller_lines(array $organization)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    // A country alone is no address.
    if (!pg_organization_address_given($organization)) {
        return array();
    }

    return pg_address_lines(array(
        'name' => '', 'company' => '', 'country_label' => pg_order_view_country($organization['country'] ?? ''),
    ) + $organization);
}

/**
 * The address of the order's ERP invoice for the signed-in buyer, '' when
 * they cannot open one: no ERP, no account linked to them, or no issued
 * invoice of this order on it. get_account_document.php asks the same again.
 *
 * @param int $order_id
 * @return string
 */
function pg_order_customer_invoice_url($order_id)
{
    $account = pg_erp_member_account();

    if (($account === null) || !pg_schema_has('orders', 'erp_invoice_id')) {
        return '';
    }

    $invoice_id = (int) db_value("SELECT erp_invoice_id FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1");

    if ($invoice_id <= 0) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $document = erp_storefront_document($account['id'], $invoice_id);

    if (($document === null) || ((string) $document['doc_type'] !== 'invoice')) {
        return '';
    }

    return OUTPUT_PATH . SOFTWARE_DIRECTORY . '/get_account_document.php?id=' . $invoice_id;
}

/**
 * The words the button has been given by the designer, in each shipped
 * language: they are saved as text in the page's layout, so a new translation
 * does not reach them.
 *
 * @return string[]
 */
function pg_order_summary_button_defaults()
{
    return array(
        'Print Invoice', 'Rechnung drucken', 'Imprimir factura', 'Imprimer la facture', 'Faturayı Yazdır',
        'Order summary', 'Bestellübersicht', 'Resumen del pedido', 'Récapitulatif de la commande', 'Sipariş Özeti',
    );
}

/**
 * Names the order page's button by the document it opens. Only a button that
 * still carries shipped words is changed: one the shop worded itself keeps
 * its words and opens the summary.
 *
 * @param array  $node        the layout tree, changed in place
 * @param string $invoice_url pg_order_customer_invoice_url()
 * @return void
 */
function pg_order_summary_button_stamp(&$node, $invoice_url)
{
    if (!is_array($node)) {
        return;
    }

    if (($node['props']['_bindings']['href'] ?? '') === '__order_invoice_pdf_url') {
        $words = ($invoice_url !== '') ? lang('Invoice') : lang('Order summary');

        if (pg_order_summary_button_words($node, $words) && ($invoice_url !== '')) {
            unset($node['props']['_bindings']['href']);
            $node['props']['href'] = $invoice_url;

            // An <a> element prints its attributes, not the link's address.
            if (($node['type'] ?? '') === 'semantic') {
                $attributes = array_filter((array) ($node['props']['_attrs'] ?? array()), function ($attribute) {
                    return !is_array($attribute) || (strtolower((string) ($attribute['name'] ?? '')) !== 'href');
                });
                $attributes[] = array('name' => 'href', 'value' => $invoice_url);
                $node['props']['_attrs'] = array_values($attributes);
            }
        }

        return;
    }

    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            pg_order_summary_button_stamp($child, $invoice_url);
        }
        unset($child);
    }
}

/**
 * Puts $words in place of the shipped words of a button or of what is in it.
 *
 * @param array  $node  changed in place
 * @param string $words
 * @return bool whether shipped words were found
 */
function pg_order_summary_button_words(&$node, $words)
{
    $found = false;

    if (isset($node['props']['text']) && in_array(trim((string) $node['props']['text']), pg_order_summary_button_defaults(), true)) {
        $node['props']['text'] = $words;
        $found = true;
    }

    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as &$child) {
            if (is_array($child) && pg_order_summary_button_words($child, $words)) {
                $found = true;
            }
        }
        unset($child);
    }

    return $found;
}
