<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page behind the card update link a failed subscription charge mails
 * (pg_subscription_card_url(), includes/fn/subscription_renewal.php). Opening
 * the link changes nothing: mail scanners and link previews open links on
 * their own. The page shows a button, and only its POST, with the form token
 * and the same signed values, asks the payment service for its card page
 * (pg_subscription_card_open()) and sends the customer there.
 *
 * The page of a service the subscription moves to (My Account's button opens
 * it too) sends the customer back here with r=1. That visit proves nothing:
 * the service itself is asked whether a card was saved
 * (pg_subscription_card_move_settle()), as often as the page is opened.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_guest_page_language();
require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php');

// A personal answer: never kept by a cache, never indexed, and the signed
// address is not handed to another site as a referrer.
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

// A service may send the customer back with a POST of its own, without the
// form token: the signed values stand in the address.
$pg_sc_back = (($_GET['r'] ?? '') === '1');
$pg_sc_post = !$pg_sc_back && isset($_SERVER['REQUEST_METHOD']) && ($_SERVER['REQUEST_METHOD'] === 'POST');

if ($pg_sc_post) {
    validate_token_field();
}

$pg_sc_source = $pg_sc_post ? $_POST : $_GET;
$pg_sc_id = (isset($pg_sc_source['s']) && is_string($pg_sc_source['s'])) ? (int) $pg_sc_source['s'] : 0;
$pg_sc_row = (($pg_sc_id > 0) && pg_subscriptions_ready())
    ? db_item("SELECT * FROM subscriptions WHERE id = '" . e($pg_sc_id) . "'")
    : null;
$pg_sc_state = pg_subscription_card_link_state($pg_sc_source, pg_encryption_key_own(), $pg_sc_row ?: null, time());

$pg_sc_again = '';

if ($pg_sc_back && in_array($pg_sc_state, array('open', 'closed'), true) && $pg_sc_row) {
    $pg_sc_settled = pg_subscription_card_move_settle((int) $pg_sc_row['id']);
    $pg_sc_state = (($pg_sc_settled === 'none') && ($pg_sc_state === 'closed')) ? 'closed' : $pg_sc_settled;
    $pg_sc_again = ($pg_sc_state === 'waiting') ? lang('Check again') : '';
} elseif ($pg_sc_state === 'open') {
    $pg_sc_io = pg_subscription_customer_io();

    if ($pg_sc_post) {
        $pg_sc_opened = pg_subscription_card_open($pg_sc_row, '', $pg_sc_io);

        if ($pg_sc_opened['result'] === 'redirect') {
            header('Location: ' . $pg_sc_opened['url'], true, 303);
            exit;
        }

        $pg_sc_state = $pg_sc_opened['result'];
    } elseif (pg_subscription_card_page_closed($pg_sc_row, $pg_sc_io)) {
        // The site has no keys to ask a service with, or cannot open the
        // stored card: a try would answer the same, so no button is shown.
        $pg_sc_state = 'shop';
    }
}

// The card the subscription had is not at the service any more.
$pg_sc_unknown = $pg_sc_row && (pg_subscriptions_card_unknown(array($pg_sc_id)) !== array());

switch ($pg_sc_state) {
    case 'open':
        $pg_sc_message = ($pg_sc_unknown ? pg_subscription_card_unknown_text() . ' ' : '') . lang('Press the button below to enter a new card for your subscription on the payment service\'s page.');
        break;

    case 'failed':
        $pg_sc_message = lang('The payment service\'s card page could not be opened. Please try again later.');
        break;

    case 'shop':
        $pg_sc_message = lang('The card of this subscription cannot be changed online at the moment. Please contact us.');
        break;

    case 'busy':
        $pg_sc_message = pg_subscription_card_busy_text();
        break;

    case 'moved':
        $pg_sc_message = lang('Your new card is saved. Your subscription is charged to it from the next payment on; its price and its dates stay the same.');
        break;

    case 'none':
        $pg_sc_message = $pg_sc_unknown
            ? lang('No new card was saved yet. Your subscription waits until you save your card again.')
            : lang('No new card was saved, so nothing has changed: your subscription goes on with the card it had.');
        break;

    case 'waiting':
        $pg_sc_message = $pg_sc_unknown
            ? lang('The payment service has not told us yet whether your new card is saved. Please check again in a few minutes.')
            : lang('The payment service has not told us yet whether your new card is saved. Until then your subscription goes on with the card it had. Please check again in a few minutes.');
        break;

    case 'service':
        $pg_sc_message = $pg_sc_unknown
            ? lang('Your new card could not be taken over. Please enter your card once more.')
            : lang('Your new card could not be taken over, so your subscription goes on with the card it had. Please enter your card once more.');
        break;

    case 'expired':
        $pg_sc_message = lang('This link has expired. Please contact us to update your card.');
        break;

    case 'closed':
        $pg_sc_message = lang('This subscription no longer runs, so its card cannot be changed.');
        break;

    default:
        $pg_sc_message = lang('This link cannot be used. Open the whole link from the e-mail.');
}

$pg_sc_content = '<p>' . h($pg_sc_message) . '</p>';

if ($pg_sc_again !== '') {
    $pg_sc_content .= pg_mail_link_way_on_html(pg_subscription_card_move_io()['return_to']((int) $pg_sc_row['id']), $pg_sc_again);
} elseif (in_array($pg_sc_state, array('open', 'failed', 'none', 'service', 'busy'), true)) {
    $pg_sc_content .=
        '<form method="post" action="' . h(pg_tr_script_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/subscription_card.php')) . '" class="mt-5">'
        . get_token_field()
        . '<input type="hidden" name="s" value="' . h((string) $pg_sc_source['s']) . '"/>'
        . '<input type="hidden" name="t" value="' . h((string) $pg_sc_source['t']) . '"/>'
        . '<input type="hidden" name="k" value="' . h((string) $pg_sc_source['k']) . '"/>'
        . '<button type="submit" class="btn btn-solid theme-primary">' . h(lang('Update my card')) . '</button>'
        . '</form>';
} elseif (($pg_sc_state === 'moved') && defined('USER_LOGGED_IN') && USER_LOGGED_IN) {
    $pg_sc_content .= pg_mail_link_way_on_html(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY), lang('My Account'));
} else {
    $pg_sc_content .= pg_mail_link_way_on_html();
}

print output_header_secure(array('title' => lang('Update your card')))
    . pg_secure_card('bi-credit-card', lang('Update your card'), $pg_sc_content)
    . output_footer_secure();
