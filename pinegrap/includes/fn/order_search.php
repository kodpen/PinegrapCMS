<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an order is found by beside its own columns of names and numbers, in
 * the panel's search box and the Workspace's (the order entry of
 * ws_record_kinds(), includes/workspace/refs.php): the e-mail address it was
 * placed with, which its contact may have changed since or which has no
 * contact, the phone numbers it carries, billing and shipping, and the
 * tracking numbers of its parcels.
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
 * The condition that a phone column holds these digits, whatever stands
 * between them. Taking the separators out of a number is dear (one REPLACE()
 * for each kind of space and dash), so the digits in their order, with
 * anything between them, are asked first: on 200,000 orders 0.1 s for 0.8 s,
 * and no number is lost, as one that holds the digits side by side holds
 * them in their order. Pure.
 *
 * @param string $column a trusted column name
 * @param string $digits digits only (pg_phone_search_national())
 * @return string parenthesised SQL condition
 */
function pg_order_search_phone_sql($column, $digits)
{
    return '(' . $column . " LIKE '%" . implode('%', str_split($digits)) . "%' AND "
        . pg_sms_number_sql($column) . " LIKE '%" . $digits . "%')";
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
 * The orders found by the e-mail address, a phone number or a parcel's
 * tracking number they carry, for ws_record_search_where(). Each is asked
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

    $digits = pg_phone_search_national($text);
    $parcel = pg_order_search_parcel_number($text);

    if ($digits !== '') {
        $parts[] = pg_order_search_phone_sql('orders.billing_phone_number', $digits);
        $parts[] = 'orders.id IN (SELECT ship_tos.order_id FROM ship_tos WHERE ' . pg_order_search_phone_sql('ship_tos.phone_number', $digits) . ')';
    }

    if ($parcel !== '') {
        $parts[] = "orders.id IN (SELECT shipping_tracking_numbers.order_id FROM shipping_tracking_numbers"
            . " WHERE REPLACE(REPLACE(shipping_tracking_numbers.number, ' ', ''), '-', '') LIKE '%" . $parcel . "%')";
    }

    return $parts ? '(' . implode(' OR ', $parts) . ')' : '';
}
