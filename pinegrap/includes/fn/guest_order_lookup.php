<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order proved by its number and its billing e-mail address, with no
 * account: the one door of the pages that take the two (track_shipment.php,
 * withdraw.php). The matching and the two counters are those of
 * includes/fn/shipment_lookup.php, so guesses on one page count on the other.
 *
 * Loaded by its callers with require_once.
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
 * Looks an order up. Called once the request is known to come from the page
 * itself, as every call is counted.
 *
 * @param string $number as typed
 * @param string $email  as typed
 * @param string $many   what a page says after too many failed lookups with an
 *                       address, where the parcel page's way on is not its own
 * @return array order_id (0 for none), error (plain text, '' when found),
 *               retry_after (seconds, when the lookup was refused by a limit)
 */
function pg_guest_order_lookup($number, $email, $many = '')
{
    if (pg_shipment_lookup_throttled()) {
        return array(
            'order_id'    => 0,
            'error'       => lang('Too many requests from your address. Please wait a moment and try again.'),
            'retry_after' => pg_shipment_lookup_retry_after(time()),
        );
    }

    $email = pg_shipment_lookup_email($email);

    // Refused before the lookup, so a right pair says nothing either.
    $retry_after = pg_shipment_lookup_email_locked($email);

    if ($retry_after > 0) {
        return array(
            'order_id'    => 0,
            'error'       => ($many !== '') ? $many : lang('Too many unsuccessful lookups with this e-mail address. Please use the tracking link in your shipping e-mail, or sign in and open your order page.'),
            'retry_after' => $retry_after,
        );
    }

    $order_id = pg_shipment_lookup_order_id(pg_shipment_lookup_order_number($number), $email);

    if ($order_id <= 0) {
        pg_shipment_lookup_email_failed($email);
    }

    return array(
        'order_id'    => $order_id,
        'error'       => ($order_id > 0) ? '' : lang('No order was found with this order number and e-mail address.'),
        'retry_after' => 0,
    );
}
