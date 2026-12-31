<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an order is found by beside its own columns of names and numbers, in
 * the panel's search box and the Workspace's (the order entry of
 * ws_record_kinds(), includes/workspace/refs.php): the e-mail address it was
 * placed with, which its contact may have changed since or which has no
 * contact, the phone numbers it carries, billing and shipping, the tracking
 * numbers of its parcels, the payment service's own number of its payment,
 * which the service's messages and a bank's notice name the order by, and what
 * stands on the papers a customer keeps: its reference code and the numbers of
 * its invoice, its return and its delivery note.
 *
 * Loaded by includes/workspace/refs.php, not by functions.php.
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
 * A typed tracking number without its spaces and hyphens, or '' when the
 * text cannot be one: letters and digits only, seven digits or more and no
 * word of letters alone beside them ("RR 123456785 TR" is a number, "Ali
 * 0532 000 00 01" a person's), so a name or a year reads no parcel. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_order_search_parcel_number($text)
{
    $text = is_scalar($text) ? trim((string) $text) : '';

    if (preg_match('/(?:^| )[A-Za-z]{3,}(?: |$)/D', $text)) {
        return '';
    }

    $number = str_replace(array(' ', '-'), '', $text);

    return (preg_match('/^[A-Za-z0-9]{7,100}$/D', $number) && (preg_match_all('/[0-9]/', $number) >= 7)) ? $number : '';
}

/**
 * Whether the text can be the number a payment service gave a payment
 * (orders.transaction_id: "pi_3Qx7Lk2eZvKYlo2C", "5O190127TN364715T",
 * "24517893"): one word of eight characters or more with a digit in it. Pure.
 *
 * @param mixed $text
 * @return bool
 */
function pg_order_search_is_payment_number($text)
{
    return is_scalar($text) && (preg_match('/^(?=.*[0-9])[A-Za-z0-9_-]{8,50}$/D', trim((string) $text)) === 1);
}

/**
 * An order's reference code as it is kept (ten letters and digits, in upper
 * case), or '' when the text is none. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_order_search_reference_code($text)
{
    $code = is_scalar($text) ? strtoupper(trim((string) $text)) : '';

    return (preg_match('/^[A-Z0-9]{10}$/D', $code) === 1) ? $code : '';
}

/**
 * The orders an ERP paper was made for, by the whole number printed on it:
 * the invoice's or the return's own or the one the revenue administration
 * gave it, or the delivery note's. '' when the text cannot be one: a number
 * of a series holds letters and digits and no space. Pure.
 *
 * @param mixed $text
 * @return string '' or an SQL condition on orders
 */
function pg_order_search_papers_sql($text)
{
    $number = is_scalar($text) ? trim((string) $text) : '';

    if (preg_match('/^(?=.*[A-Za-z])(?=.*[0-9])[A-Za-z0-9\/._-]{4,32}$/D', $number) !== 1) {
        return '';
    }

    $is = " = '" . escape($number) . "'";
    $numbered = ' AND ((erp_invoices.full_number' . $is . ') OR (erp_invoices.gib_number' . $is . '))';

    // The lines name the orders of an invoice that stands for several.
    return 'orders.id IN (SELECT erp_invoices.order_id FROM erp_invoices WHERE (erp_invoices.order_id > 0)' . $numbered . ')'
        . (pg_schema_has('erp_invoice_items', 'order_id')
            ? ' OR orders.id IN (SELECT erp_invoice_items.order_id FROM erp_invoice_items INNER JOIN erp_invoices ON erp_invoices.id = erp_invoice_items.invoice_id'
                . ' WHERE (erp_invoice_items.order_id > 0)' . $numbered . ')'
            : '')
        . ' OR orders.id IN (SELECT erp_waybills.order_id FROM erp_waybills WHERE (erp_waybills.order_id > 0)'
        . ' AND (erp_waybills.full_number' . $is . '))';
}

/**
 * The orders found by the e-mail address, a phone number, a parcel's
 * tracking number, the payment number or the reference code they carry, or by
 * the number of an ERP paper made for them, for
 * ws_record_search_where(). Each is asked
 * only when what is typed can be one, as every column costs a read of the
 * whole table: an address holds no space, so a full name asks none of them
 * ('').
 *
 * @param mixed $query as typed
 * @return string '' or a parenthesised SQL condition on orders
 */
function pg_order_search_own_sql($query)
{
    $text = is_scalar($query) ? trim((string) $query) : '';
    $parts = array();

    if (($text !== '') && !preg_match('/\s/', $text)) {
        $parts[] = "orders.billing_email_address LIKE '" . escape(pg_list_like_pattern($text)) . "'";
    }

    $parcel = pg_order_search_parcel_number($text);
    $billing = pg_phone_search_or_sql(array('orders.billing_phone_number'), $text);

    if (pg_order_search_is_payment_number($text)) {
        $parts[] = "orders.transaction_id LIKE '" . escape(pg_list_like_pattern($text)) . "'";
    }

    $reference = pg_order_search_reference_code($text);

    if ($reference !== '') {
        $parts[] = "orders.reference_code = '" . $reference . "'";
    }

    $papers = (defined('ERP_ENABLED') && ERP_ENABLED) ? pg_order_search_papers_sql($text) : '';

    if (($papers !== '') && pg_schema_has('erp_invoices', 'gib_number') && pg_schema_has('erp_waybills')) {
        $parts[] = $papers;
    }

    // Each condition comes with its " OR " before it.
    if ($billing !== '') {
        $parts[] = substr($billing, 4);
        $parts[] = 'orders.id IN (SELECT ship_tos.order_id FROM ship_tos WHERE '
            . substr(pg_phone_search_or_sql(array('ship_tos.phone_number'), $text), 4) . ')';
    }

    if ($parcel !== '') {
        $parts[] = "orders.id IN (SELECT shipping_tracking_numbers.order_id FROM shipping_tracking_numbers"
            . " WHERE REPLACE(REPLACE(shipping_tracking_numbers.number, ' ', ''), '-', '') LIKE '%" . $parcel . "%')";
    }

    return $parts ? '(' . implode(' OR ', $parts) . ')' : '';
}
