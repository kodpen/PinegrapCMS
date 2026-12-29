<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require('init.php');

// The scheduler (CLI or the job.php dispatcher) has no session. A web request
// must come from a signed-in user with e-commerce access: the run charges due
// subscriptions, ends cancelled ones and expires memberships.
if (!pg_cron_is_background_run()) {
    $user = validate_user();
    validate_ecommerce_access($user);
}

// One run at a time, whoever starts it: a crontab line and a manager's
// request take the job's lock in cron_runs as the general job's dispatcher
// does (it has taken it already for a dispatched run, and releases it
// itself). The PayPal branch below reads the profiles still enabled and
// turns each off only after the gateway's answer, so two runs side by side
// each mailed the customer and each expired the membership.
if (!defined('PG_CRON_DISPATCH')) {
    if (!pg_cron_claim('recurring_payment_job')) {
        exit();
    }

    register_shutdown_function('pg_cron_release', 'recurring_payment_job');
}

// A job also when a signed-in manager opens it: its contact lines name no one.
pg_audit_as_job(true);

// Read by the render path (a custom form's send_to) of the receipts and the
// disabled profile's e-mail page; a run from cron has no request, so
// init.php defined none and such a page stopped the job.
if (!defined('REQUEST_URL')) {
    define('REQUEST_URL', defined('PATH') ? PATH : '/');
}

// Subscriptions run by the store through a payment driver (iyzico, Stripe):
// the due ones are charged and each paid renewal becomes an order
// (includes/fn/subscription_renewal.php). First, so a legacy gateway that
// stops the job below never holds them up.
// A paid renewal writes the amount of its recurring commission profile: while
// the shop moves to another base currency the profiles are converted first,
// else the next run charges.
$renewals = array();

if (pg_base_move_settle('recurring_commission_profiles')) {
    $renewals = pg_subscription_renewals_run(time());
}

// A subscription the customer cancelled runs until the end of the period
// already paid, then ends here (includes/fn/subscriptions_account.php).
pg_subscription_cancelled_ends_run(time());

// if credit/debit card payment method is enabled and payment gateway is PayPal Payments Pro, then check status of recurring profiles
if ((ECOMMERCE_CREDIT_DEBIT_CARD == true) && (ECOMMERCE_PAYMENT_GATEWAY == 'PayPal Payments Pro')) {
    // if cURL is not installed, then output error
    if (function_exists('curl_init') == false) {
        $error_message = lang('The recurring payment job failed. This website cannot communicate with the payment gateway. The administrator of this website should install cURL.');
        log_activity($error_message, 'UNKNOWN');
        exit($error_message);
    }
    
    // if the payment gateway mode is set to test, set the payment gatway host to the sandbox posting url.
    if (ECOMMERCE_PAYMENT_GATEWAY_MODE == 'test') {
        $payment_gateway_host = 'https://api-3t.sandbox.paypal.com/nvp';
        
    // else, the payment gameway mode is set to live, so use the live payment gateway host.
    } else {
        $payment_gateway_host = 'https://api-3t.paypal.com/nvp';
    }
    
    // get current date
    $current_date = date('Y-m-d');
    
    // The calendar day before: 24 hours back is still today late on the
    // 25-hour day of a clock change, and that date would not end the membership.
    $previous_date = date('Y-m-d', strtotime('-1 day', strtotime($current_date)));
    
    // Get the enabled recurring profiles, to check whether each is still
    // enabled at PayPal. Only lines with a profile ID: an iyzico recurring
    // line is marked enabled with none (the store charges its card), and
    // PayPal answers an empty ID with "invalid profile", which would end it.
    $query =
        "SELECT
            order_items.id as order_item_id,
            order_items.recurring_profile_id as id,
            orders.id as order_id,
            products.recurring_profile_disabled_perform_actions,
            products.recurring_profile_disabled_expire_membership,
            products.recurring_profile_disabled_revoke_private_access,
            products.recurring_profile_disabled_email,
            products.recurring_profile_disabled_email_subject,
            products.recurring_profile_disabled_email_page_id,
            products.grant_private_access,
            products.private_folder,
            products.send_to_page as product_send_to_page_id,
            user.user_id,
            user.user_email as email_address,
            user.user_home as user_send_to_page_id,
            contacts.id as contact_id,
            contacts.member_id
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        LEFT JOIN orders ON order_items.order_id = orders.id
        LEFT JOIN user ON orders.user_id = user.user_id
        LEFT JOIN contacts ON user.user_contact = contacts.id
        WHERE order_items.recurring_profile_enabled = '1'
            AND order_items.recurring_profile_id != ''";
    $result = mysqli_query(db::$con, $query) or pg_db_failed();
    
    $recurring_profiles = array();
    
    // loop through recurring profiles in order to add them to array
    while ($row = mysqli_fetch_assoc($result)) {
        $recurring_profiles[] = $row;
    }
    
    // initialize variables for counters for log
    $number_of_expired_memberships = 0;
    $number_of_revoked_private_access = 0;
    $number_of_emails_sent = 0;
    
    // loop through recurring profiles in order to check if they are still enabled
    foreach ($recurring_profiles as $recurring_profile) {
        // Setup the transaction values
        $transaction_values = array(
            'METHOD' => 'GetRecurringPaymentsProfileDetails',
            'VERSION' => '50.0',
            'PWD' => ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_PASSWORD,
            'USER' => ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_USERNAME,
            'SIGNATURE' => ECOMMERCE_PAYPAL_PAYMENTS_PRO_API_SIGNATURE,
            'PROFILEID' => $recurring_profile['id']);
        
        $post_data = '';
        
        // Place the transaction values into the correct format
        foreach ($transaction_values as $name => $value) {
            if ($post_data) {
                $post_data .= '&';
            }
            
            $value = str_replace('"', '', $value);
            
            $post_data .= $name . '=' . urlencode($value);
        }
        
        $ch = curl_init();
        
        curl_setopt($ch, CURLOPT_URL, $payment_gateway_host);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/4.0 (compatible; MSIE 5.01; Windows NT 5.0)');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, 0);
        pg_curl_tls($ch);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post_data);
        curl_setopt($ch, CURLOPT_FORBID_REUSE, true);
        curl_setopt($ch, CURLOPT_POST, 1);
        
        // if there is a proxy address, then send cURL request through proxy
        if (PROXY_ADDRESS != '') {
            curl_setopt($ch, CURLOPT_HTTPPROXYTUNNEL, true);
            curl_setopt($ch, CURLOPT_PROXYTYPE, CURLPROXY_HTTP);
            curl_setopt($ch, CURLOPT_PROXY, PROXY_ADDRESS);
        }
        
        $response_data = curl_exec($ch);
        
        $curl_errno = curl_errno($ch);
        $curl_error = curl_error($ch);
        
        unset($ch);
        
        parse_str($response_data, $response);
        
        // An unknown profile ID or a cancelled, suspended or expired status
        // disables the recurring profile in the software.
        if (pg_paypal_recurring_profile_ended($response)) {
            $query = "UPDATE order_items SET recurring_profile_enabled = '0' WHERE id = ?";
            $result = db_q($query, array((string) $recurring_profile['order_item_id'])) or pg_db_failed();
            
            // if actions should be performed
            if ($recurring_profile['recurring_profile_disabled_perform_actions'] == 1) {
                // if membership should be expired, then it ends for every contact
                // on the member id, whatever the line sold; the function an
                // order's cancellation closes a membership with writes it
                if ($recurring_profile['recurring_profile_disabled_expire_membership'] == 1) {
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_membership_back.php');
                    
                    $number_of_expired_memberships += pg_order_membership_payment_ended($recurring_profile['contact_id'], $recurring_profile['member_id']);
                }
                
                // if product grants private access,
                // and private access should be revoked,
                // and a user was found
                // then revoke private access
                if (
                    ($recurring_profile['grant_private_access'] == 1)
                    && ($recurring_profile['recurring_profile_disabled_revoke_private_access'] == 1)
                    && ($recurring_profile['user_id'])
                ) {
                    // if private folder is set, then revoke private access,
                    // but for what the user's other lines still give;
                    // counted only when access was still there to take
                    if ($recurring_profile['private_folder']) {
                        if (pg_order_folder_access_profile_ended($recurring_profile['user_id'], $recurring_profile['private_folder'], $recurring_profile['order_id'])) {
                            $number_of_revoked_private_access++;
                        }
                    }
                    
                    // if the user has a send to page,
                    // and the user's send to page is set to the product's send to page,
                    // then remove send to page for user
                    if (
                        ($recurring_profile['user_send_to_page_id'])
                        && ($recurring_profile['user_send_to_page_id'] == $recurring_profile['product_send_to_page_id'])
                    ) {
                        $query = "UPDATE user SET user_home = '0' WHERE user_id = ?";
                        $result = db_q($query, array((string) $recurring_profile['user_id'])) or pg_db_failed();
                    }
                }
                
                // if e-mail should be sent to customer,
                // and an e-mail page is selected for product,
                // and an e-mail address was found for the user
                // then send e-mail to customer
                if (
                    ($recurring_profile['recurring_profile_disabled_email'] == 1)
                    && ($recurring_profile['recurring_profile_disabled_email_page_id'])
                    && ($recurring_profile['email_address'])
                    && pg_order_mail_page_exists($recurring_profile['recurring_profile_disabled_email_page_id'], $recurring_profile['recurring_profile_disabled_email_subject'])
                ) {

                    require_once(dirname(__FILE__) . '/get_page_content.php');
                    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_page_failed.php');

                    // In the language the subscription was ordered in: the job has none.
                    $language = array('legal_acceptance' => pg_schema_has('orders', 'legal_acceptance')
                        ? db_value("SELECT legal_acceptance FROM orders WHERE id = '" . (int) $recurring_profile['order_id'] . "'")
                        : null);

                    list($subject, $body) = pg_order_mail_lang($language, function () use ($recurring_profile) {
                        return array(
                            pg_tr_text((string) $recurring_profile['recurring_profile_disabled_email_subject']),
                            pg_mail_page_body((string) $recurring_profile['recurring_profile_disabled_email_subject'], function () use ($recurring_profile) {
                                return pg_tr_email(get_page_content($recurring_profile['recurring_profile_disabled_email_page_id'], '', '', 'preview', true, array('email_sent' => true)));
                            }));
                    });

                    if ($body === null) {
                        continue;
                    }
                    
                    // The profile is off now, so no later run sends this again:
                    // the queue tries an e-mail the mail server refused.
                    $sent = email(array(
                        'to' => $recurring_profile['email_address'],
                        'bcc' => ECOMMERCE_EMAIL_ADDRESS,
                        'from_name' => ORGANIZATION_NAME,
                        'from_email_address' => EMAIL_ADDRESS,
                        'subject' => $subject,
                        'format' => 'html',
                        'body' => $body,
                        'source' => 'order:' . (int) $recurring_profile['order_id'],
                        'queue' => true));

                    if ($sent) {
                        $number_of_emails_sent++;
                    }

                }
            }
        }
    }
    
    // if recurring payment job did something, then log activity
    if (($number_of_expired_memberships > 0) || ($number_of_revoked_private_access > 0) || ($number_of_emails_sent > 0)) {
        log_activity(lang(array('string' => 'recurring payment job expired membership for {var:1} user(s), revoked private access for {var:2} user(s), and sent e-mail to {var:3} user(s)', 'vars' => array($number_of_expired_memberships, $number_of_revoked_private_access, $number_of_emails_sent))), 'UNKNOWN');
    }
}

// Scheduled-task health: record that this job finished. See pg_cron_ran().
pg_cron_ran('recurring_payment_job');

// More renewals are due than one run charges: the rest is charged in a minute,
// on the day the customers were told, not a day later.
if (!empty($renewals['left'])) {
    pg_cron_due_again('recurring_payment_job', 60);
}

?>