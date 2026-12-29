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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/guest_order_lookup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_page.php');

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
$withdraw_url = pg_withdrawal_online_on() ? pg_withdrawal_page_url() : '';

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

    } else {
        $lookup = pg_guest_order_lookup($number_typed, $email_typed);

        if ($lookup['retry_after'] > 0) {
            http_response_code(429);
            header('Retry-After: ' . $lookup['retry_after']);
        }

        $answer = ($lookup['order_id'] > 0)
            ? pg_shipment_lookup_result_html(pg_shipment_lookup($lookup['order_id']), pg_shipment_lookup_order_words($lookup['order_id']))
            : '<p class="pg-track-note pg-track-error">' . h($lookup['error']) . '</p>';

        // The order found opens there without typing the two again: that
        // page asks the same lookup.
        if (($lookup['order_id'] > 0) && ($withdraw_url !== '')) {
            $withdraw_url = pg_withdrawal_order_url($lookup['order_id']);

            if ($withdraw_url !== '') {
                $_SESSION['software']['withdrawals'] = pg_withdrawal_session_with(
                    pg_withdrawal_session($_SESSION['software']['withdrawals'] ?? null, time()), 'orders', $lookup['order_id'], time());
            }
        }
    }
}

session_write_close();

echo pg_shipment_lookup_page_html($number_typed, $email_typed, $answer, lang(array('info' => true)),
    pg_shipment_lookup_home(defined('TITLE') ? TITLE : '', HOSTNAME_SETTING, PATH, defined('LANGUAGE_PATH') ? LANGUAGE_PATH : ''),
    ($withdraw_url !== '') ? '<p class="pg-track-withdraw"><a href="' . h($withdraw_url) . '">' . h(pg_withdrawal_online_label()) . '</a></p>' : '');
