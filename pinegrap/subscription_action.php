<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a signed-in customer does with one of their subscriptions from the
 * my_account widget's subscriptions section: pause, resume, skip the next
 * delivery, cancel at the end of the paid period, or open the payment service's card page
 * (pg_subscription_customer_action(), includes/fn/subscriptions_account.php),
 * or choose the address its renewals are delivered to
 * (pg_subscription_address_customer_change()), or their product, quantity and
 * form answers (pg_subscription_change_customer()).
 *
 * POST only, with the form token. Another customer's subscription is
 * answered as not found. The customer is sent back to send_to (a path on
 * this site, the My Account page without one) with a notice for the
 * my_account widget, or to the payment service's https page (303).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    output_error(h(lang('Method not allowed.')), 405);
}

validate_token_field();

pg_request_single_values(array('id', 'action', 'send_to', 'entry_id', 'day', 'product', 'quantity', 'amount'));

$subscription_user_id = (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ID')) ? (int) USER_ID : 0;

if ($subscription_user_id <= 0) {
    output_error(h(lang('You must be logged in to view this page.')), 403);
}

$subscription_account_url = pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY);
$subscription_send_to = pg_safe_redirect_path($_POST['send_to'] ?? '', $subscription_account_url);

if ((string) ($_POST['action'] ?? '') === 'address') {
    $subscription_change = pg_subscription_address_customer_change($subscription_user_id, (int) ($_POST['id'] ?? 0), $_POST['entry_id'] ?? null);

    include_once('liveform.class.php');
    $subscription_notices = new liveform('my_account');

    if ($subscription_change['done']) {
        $subscription_notices->add_notice(h($subscription_change['text']));
    } else {
        $subscription_notices->add_error(h($subscription_change['text']));
    }

    go($subscription_change['again'] ? pg_subscription_address_form_url($subscription_send_to, (int) $_POST['id']) : $subscription_send_to);
}

if ((string) ($_POST['action'] ?? '') === 'change') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_account.php');

    $subscription_change = pg_subscription_change_customer($subscription_user_id, (int) ($_POST['id'] ?? 0), $_POST);

    include_once('liveform.class.php');
    $subscription_notices = new liveform('my_account');

    foreach ($subscription_change['texts'] as $subscription_text) {
        $subscription_change['done'] ? $subscription_notices->add_notice(h($subscription_text)) : $subscription_notices->add_error(h($subscription_text));
    }

    go($subscription_change['again'] ? pg_subscription_change_form_url($subscription_send_to, (int) $_POST['id'], (int) ($_POST['product'] ?? 0), (int) ($_POST['quantity'] ?? 0)) : $subscription_send_to);
}

$subscription_result = pg_subscription_customer_action(
    $subscription_user_id,
    (int) ($_POST['id'] ?? 0),
    (string) ($_POST['action'] ?? ''),
    URL_SCHEME . HOSTNAME_SETTING . $subscription_send_to,
    null,
    $_POST['day'] ?? null
);

if ($subscription_result['result'] === 'redirect') {
    header('Location: ' . $subscription_result['url'], true, 303);
    exit;
}

include_once('liveform.class.php');
$subscription_notices = new liveform('my_account');

switch ($subscription_result['result']) {
    case 'done':
        $subscription_messages = array(
            'pause'  => lang('Your subscription has been paused.'),
            'resume' => lang('Your subscription has been resumed.'),
            'skip'   => lang('Your next delivery is skipped. The date of the next charge is shown with the subscription.'),
            'unskip' => lang('The skip is taken back. The date of the next charge is shown with the subscription.'),
            'cancel' => lang('Your subscription has been cancelled. No further charges will be made.'),
        );
        $subscription_notices->add_notice(h($subscription_messages[(string) $_POST['action']]));
        break;

    case 'failed':
        $subscription_notices->add_error(h(lang('The payment service\'s card page could not be opened. Please try again later.')));
        break;

    case 'busy':
        $subscription_notices->add_error(h(pg_subscription_card_busy_text()));
        break;

    case 'shop':
        $subscription_notices->add_error(h(lang('The card of this subscription cannot be changed online at the moment. Please contact us.')));
        break;

    case 'refused':
        $subscription_notices->add_error(h(lang('This cannot be done with the subscription as it is now.')));
        break;

    default:
        $subscription_notices->add_error(h(lang('The subscription could not be found.')));
}

go($subscription_send_to);
