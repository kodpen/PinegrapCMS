<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Guest parcel lookup (includes/fn/shipment_lookup.php): a visitor without
 * an account types an order number and the order's billing e-mail and sees
 * the order's parcels - carrier, tracking number and link, status and dates.
 *
 *   GET          the form
 *   POST         order_number, email_address, token
 *
 * A wrong number and a wrong address give the same answer. Lookups are
 * counted per visitor address: PG_SHIPMENT_LOOKUP_LIMIT an hour, then 429.
 * Failed lookups are counted per e-mail address too: past
 * PG_SHIPMENT_LOOKUP_EMAIL_LIMIT in a day, every lookup naming it gets 429.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

if (!defined('ECOMMERCE') || (ECOMMERCE !== true)) {
    output_error(lang('This page is not available.'), 404);
}

// The answer carries an order's parcels: never kept by a cache.
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Content-Type: text/html; charset=utf-8');

initialize_token();

$number_typed = '';
$email_typed = '';
$answer = '';

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST') {

    // A body over post_max_size reaches PHP as an empty $_POST; without this
    // it would read as a missing token.
    if (pg_post_body_discarded()) {
        output_error(lang('The request was too large.'), 413);
    }

    pg_request_single_values(array('order_number', 'email_address', 'token'));

    $number_typed = mb_substr(trim((string) ($_POST['order_number'] ?? '')), 0, 40, 'UTF-8');
    $email_typed = mb_substr(pg_email_address_pasted(trim((string) ($_POST['email_address'] ?? ''))), 0, 100, 'UTF-8');

    $session_token = (string) ($_SESSION['software']['token'] ?? '');
    $post_token = (string) ($_POST['token'] ?? '');

    if (($session_token === '') || !hash_equals($session_token, $post_token)) {
        http_response_code(403);
        $answer = '<p class="pg-track-note pg-track-error">' . h(pg_session_refusal_message($_COOKIE)) . '</p>';

    // Counted once the request is known to come from this page.
    } elseif (pg_shipment_lookup_throttled()) {
        http_response_code(429);
        header('Retry-After: ' . pg_shipment_lookup_retry_after(time()));
        $answer = '<p class="pg-track-note pg-track-error">' . h(lang('Too many requests from your address. Please wait a moment and try again.')) . '</p>';

    } else {
        $email = pg_shipment_lookup_email($email_typed);

        // Refused before the lookup, so a right pair says nothing either.
        $retry_after = pg_shipment_lookup_email_locked($email);

        if ($retry_after > 0) {
            http_response_code(429);
            header('Retry-After: ' . $retry_after);
            $answer = '<p class="pg-track-note pg-track-error">' . h(lang('Too many unsuccessful lookups with this e-mail address. Please use the tracking link in your shipping e-mail, or sign in and open your order page.')) . '</p>';

        } else {
            $parcels = pg_shipment_lookup(pg_shipment_lookup_order_number($number_typed), $email);

            if ($parcels === null) {
                pg_shipment_lookup_email_failed($email);
            }

            $answer = ($parcels === null)
                ? '<p class="pg-track-note pg-track-error">' . h(lang('No order was found with this order number and e-mail address.')) . '</p>'
                : pg_shipment_lookup_result_html($parcels);
        }
    }
}

session_write_close();

echo pg_shipment_lookup_page_html($number_typed, $email_typed, $answer, lang(array('info' => true)),
    pg_shipment_lookup_home(defined('TITLE') ? TITLE : '', HOSTNAME_SETTING, PATH, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : ''));
