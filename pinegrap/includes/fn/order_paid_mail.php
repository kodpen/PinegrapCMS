<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The mail that tells a buyer the payment their order was waiting for has
 * been received: a bank transfer recorded with Payment Received, a receipt
 * that closed the order's ERP invoice, a payment its service settled later,
 * or the part the order's gift cards left unpaid.
 *
 * pg_order_mark_paid() and pg_order_gift_card_short_paid() ask for it when
 * they record the payment, so a second click or a second door sends nothing.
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
 * The amount the mail names, in minor units of the order's currency, or 0
 * when the order gets no mail: it is not placed or is cancelled, a
 * marketplace tells its own buyer, there was nothing to pay, a part is still
 * unpaid, or the payment is no longer recorded. Pure.
 *
 * @param array $order orders row: status, type, total, paid_at,
 *                     gift_card_short (absent: 0)
 * @param int   $short the part the gift cards left unpaid, when that is what
 *                     was recorded; 0 for the order's own payment
 * @return int
 */
function pg_order_paid_mail_amount(array $order, $short = 0)
{
    if (!in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true)
        || !pg_order_cancellation_mails_customer($order)
        || ((int) ($order['gift_card_short'] ?? 0) > 0)) {
        return 0;
    }

    $total = max(0, (int) round((float) ($order['total'] ?? 0)));
    $paid = ((int) ($order['paid_at'] ?? 0) > 0);

    if ((int) $short > 0) {
        // Cards that were to pay the whole order leave its total and its
        // paid_at at 0.
        return ($paid || ($total === 0)) ? (int) $short : 0;
    }

    return $paid ? $total : 0;
}

/**
 * The body of the mail. Pure but for lang().
 *
 * @param array $data customer, order_number, amount (plain text), order_url
 *                    ('' for no link), from_name
 * @return string HTML
 */
function pg_order_paid_mail_body(array $data)
{
    $customer = (string) ($data['customer'] ?? '');
    $url = (string) ($data['order_url'] ?? '');

    $paragraph = function ($html) {
        return '<p style="margin:0 0 12px;">' . $html . '</p>';
    };

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h(lang('We received your payment')) . '</h2>'
        . $paragraph(h(lang('Hello')) . (($customer !== '') ? ' ' . h($customer) : '') . ',')
        . $paragraph(h(lang(array(
            'string' => 'The payment of your order #{var:1} has been received.',
            'vars'   => array((string) ($data['order_number'] ?? ''))))))
        . $paragraph('<strong>' . h(lang('Amount')) . ':</strong> ' . h((string) ($data['amount'] ?? '')))
        . (($url !== '') ? $paragraph('<a href="' . h($url) . '" style="color:#0b57d0;">' . h(lang('View your order')) . '</a>') : '')
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h((string) ($data['from_name'] ?? '')) . '</p>'
        . '</div></body></html>';
}

/**
 * Whether the mail links to the order: only an order that belongs to an
 * account that still exists can be opened, by signing in to it. The user of
 * a counter sale is the member of staff who rang it up. Pure.
 *
 * @param array $order   orders row: user_id, type
 * @param bool  $account whether the order's account exists
 * @return bool
 */
function pg_order_paid_mail_linked(array $order, $account)
{
    return $account && ((int) ($order['user_id'] ?? 0) > 0) && ((string) ($order['type'] ?? '') !== 'local');
}

/**
 * Whether the account an order belongs to exists: the rule of the receipt
 * mail's order button (pg_order_mail_button_drawn()) where it is installed.
 *
 * @param array $order orders row: id, user_id
 * @return bool
 */
function pg_order_paid_mail_account(array $order)
{
    $button = PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php';

    if (is_file($button)) {
        require_once($button);
    }

    if (function_exists('pg_order_mail_button_drawn')) {
        return (bool) pg_order_mail_button_drawn((int) $order['id']);
    }

    $user_id = (int) ($order['user_id'] ?? 0);

    return ($user_id > 0) && ((int) db_value("SELECT user_id FROM user WHERE user_id = '" . $user_id . "'") > 0);
}

/**
 * The address the mail's link opens, '' for no link.
 *
 * @param array $order orders row: id, user_id, type
 * @return string
 */
function pg_order_paid_mail_url(array $order)
{
    if (!pg_order_paid_mail_linked($order, pg_order_paid_mail_account($order))) {
        return '';
    }

    $page = (string) get_page_type_url('view order');

    return ($page === '') ? '' : URL_SCHEME . HOSTNAME_SETTING . $page . '?id=' . (int) $order['id'];
}

/**
 * Tells the buyer that the payment just recorded on their order was
 * received. Inside an open ERP transaction (a receipt that closes the
 * order's invoice) it waits for the end of the request, since the receipt
 * may still be rolled back.
 *
 * @param int $order_id
 * @param int $short the part the gift cards left unpaid, when that is what
 *                   was recorded
 * @return void
 */
function pg_order_paid_mail($order_id, $short = 0)
{
    static $queue = null;

    if (!function_exists('erp_tx_depth') || (erp_tx_depth() <= 0)) {
        pg_order_paid_mail_send($order_id, $short);

        return;
    }

    if ($queue === null) {
        $queue = array();

        register_shutdown_function(function () use (&$queue) {
            $entries = (array) $queue;
            $queue = null;

            // A transaction a failure left open is never committed.
            if (erp_tx_depth() > 0) {
                return;
            }

            foreach ($entries as $id => $amount) {
                pg_order_paid_mail_send($id, $amount);
            }
        });
    }

    $queue[(int) $order_id] = (int) $short;
}

/**
 * Builds the mail from the order as it is stored now and hands it to the
 * mail queue. Whatever goes wrong here leaves the recorded payment alone.
 *
 * @param int $order_id
 * @param int $short pg_order_paid_mail()
 * @return bool sent or queued
 */
function pg_order_paid_mail_send($order_id, $short = 0)
{
    try {
        $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");
        $amount = is_array($order) ? pg_order_paid_mail_amount($order, $short) : 0;
        $to = is_array($order) ? trim((string) ($order['billing_email_address'] ?? '')) : '';

        if (($amount <= 0) || (strpos($to, '@') === false) || !defined('EMAIL_ADDRESS') || (EMAIL_ADDRESS === '')) {
            return false;
        }

        $customer = trim(trim((string) ($order['billing_first_name'] ?? '')) . ' ' . trim((string) ($order['billing_last_name'] ?? '')));
        $from_name = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== ''))
            ? ORGANIZATION_NAME
            : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : 'Pinegrap');

        // Staff or a payment service records the payment: the mail speaks
        // the buyer's language, not the request's.
        $mail = pg_order_mail_lang($order, function () use ($order, $amount, $customer, $from_name) {
            $order_number = pg_order_log_number($order);

            return array(
                'subject' => lang(array('string' => 'The payment of your order #{var:1} has been received', 'vars' => array($order_number))),
                'body'    => pg_order_paid_mail_body(array(
                    'customer'     => $customer,
                    'order_number' => $order_number,
                    'amount'       => pg_order_money($order, $amount),
                    'order_url'    => pg_order_paid_mail_url($order),
                    'from_name'    => $from_name,
                )),
            );
        });

        return (bool) email(array(
            'to'                 => $to,
            'to_name'            => $customer,
            'from_name'          => $from_name,
            'from_email_address' => EMAIL_ADDRESS,
            'subject'            => $mail['subject'],
            'format'             => 'html',
            'body'               => $mail['body'],
            'type'               => 'system',
            'source'             => 'order:' . (int) $order_id,
            'queue'              => true,
        ));
    } catch (Throwable $error) {
        if (function_exists('pg_error_write') && function_exists('pg_error_entry')) {
            pg_error_write(pg_error_entry(
                'error',
                get_class($error),
                'Payment received mail for order ' . (int) $order_id . ': ' . $error->getMessage(),
                $error->getFile(),
                $error->getLine(),
                pg_error_trace_short($error->getTrace())));
        }

        return false;
    }
}
