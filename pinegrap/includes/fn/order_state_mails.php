<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mails that follow an order's state: the automatic e-mails still
 * waiting for a cancelled order are withdrawn and start again when the order
 * is restored, a restore tells the customer the cancellation wrote to that
 * the order stands, and an order paid after it was shipped is asked for its
 * review.
 *
 * Called by the cancellation, the restore and pg_order_paid_steps()
 * (includes/fn/ecommerce.php), which load it.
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
 * The automatic e-mails an order's cancellation withdraws
 * (email_campaigns.action). The review request, the abandoned cart and the
 * gift card e-mail have rules of their own.
 */
const PG_ORDER_STATE_MAIL_ACTIONS = array('order_completed', 'product_ordered', 'order_shipped', 'order_delivered');

/**
 * The statement that withdraws the waiting automatic e-mails of an order.
 * They carry the time of the cancellation, by which a restore knows them
 * from one somebody cancelled by hand. One that is paused stays paused: it
 * goes out only when a person releases it. Pure.
 *
 * @param int $order_id
 * @param int $cancelled_at the orders.cancelled_at the cancellation wrote
 * @param int $user_id      who cancelled the order, 0 for nobody signed in
 * @return string
 */
function pg_order_state_mails_withdraw_sql($order_id, $cancelled_at, $user_id)
{
    return "UPDATE email_campaigns
        SET
            status = 'cancelled',
            last_modified_user_id = '" . (int) $user_id . "',
            last_modified_timestamp = '" . (int) $cancelled_at . "'
        WHERE
            (order_id = '" . (int) $order_id . "')
            AND (action IN ('" . implode("', '", PG_ORDER_STATE_MAIL_ACTIONS) . "'))
            AND (status = 'ready')";
}

/**
 * The statement that starts the e-mails a cancellation withdrew again, each
 * at the time it had: one that fell due meanwhile goes out with the next run
 * of the campaign job. Pure.
 *
 * @param int      $order_id
 * @param int      $cancelled_at the orders.cancelled_at of that cancellation
 * @param string[] $actions      pg_order_state_mails_true_actions()
 * @param int      $user_id
 * @param int      $now
 * @return string
 */
function pg_order_state_mails_resume_sql($order_id, $cancelled_at, $actions, $user_id, $now)
{
    return "UPDATE email_campaigns
        SET
            status = 'ready',
            last_modified_user_id = '" . (int) $user_id . "',
            last_modified_timestamp = '" . (int) $now . "'
        WHERE
            (order_id = '" . (int) $order_id . "')
            AND (action IN ('" . implode("', '", $actions) . "'))
            AND (status = 'cancelled')
            AND (last_modified_timestamp = '" . (int) $cancelled_at . "')";
}

/**
 * The e-mails that still say something true of a restored order: a shipment
 * or a delivery taken back while it was cancelled is not told. Pure.
 *
 * @param array $state pg_shipment_correction_state()
 * @return string[]
 */
function pg_order_state_mails_true_actions($state)
{
    $untrue = array();

    if (empty($state['shipped'])) {
        $untrue[] = 'order_shipped';
    }

    if (empty($state['delivered'])) {
        $untrue[] = 'order_delivered';
    }

    return array_values(array_diff(PG_ORDER_STATE_MAIL_ACTIONS, $untrue));
}

/**
 * Withdraws what still waits to be sent to the customer of an order that was
 * just cancelled. What went out stays sent.
 *
 * @param int $order_id
 * @param int $cancelled_at the orders.cancelled_at just written
 * @return int how many e-mails
 */
function pg_order_state_mails_withdraw($order_id, $cancelled_at)
{
    if (((int) $order_id <= 0) || ((int) $cancelled_at <= 0)) {
        return 0;
    }

    db(pg_order_state_mails_withdraw_sql($order_id, $cancelled_at, defined('USER_ID') ? (int) USER_ID : 0));

    return max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * What follows a restore for the customer: the e-mails the cancellation
 * withdrew start again, and a customer it wrote to is told that the order
 * stands, or what of it is missing. Nothing here stops the restore.
 *
 * @param int   $order_id
 * @param int   $cancelled_at the orders.cancelled_at the restore cleared
 * @param array $found        what the restore met (pg_order_restore_cancelled())
 * @return void
 */
function pg_order_state_mails_restored($order_id, $cancelled_at, array $found = array())
{
    $order_id = (int) $order_id;
    $cancelled_at = (int) $cancelled_at;

    if (($order_id <= 0) || ($cancelled_at <= 0)) {
        return;
    }

    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php');

        db(pg_order_state_mails_resume_sql(
            $order_id,
            $cancelled_at,
            pg_order_state_mails_true_actions(pg_shipment_correction_state_read($order_id)),
            defined('USER_ID') ? (int) USER_ID : 0,
            time()));
    } catch (Throwable $error) {
        pg_order_state_mails_error('Waiting e-mails of restored order ' . $order_id, $error);
    }

    $order = array('id' => $order_id);

    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

        $to = pg_order_mail_address($order_id);
        $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");

        if (!is_array($order) || !pg_order_state_restored_mail_due($order, pg_order_state_cancel_mail_setting(), $to) || pg_order_state_cancel_mail_refused($order, $cancelled_at)) {
            return;
        }

        $sent = pg_order_state_restored_mail_send($order, $to, $found, $cancelled_at);
    } catch (Throwable $error) {
        pg_order_state_mails_error('Restore e-mail of order ' . $order_id, $error);
        $sent = false;
    }

    if (!$sent) {
        pg_order_state_restored_unsent($order_id, true);
        log_activity(pg_log_lang(array(
            'string' => 'Order #{var:1} was restored, but the e-mail that tells the customer could not be sent.',
            'vars'   => array(pg_order_log_number(is_array($order) ? $order : array('id' => $order_id))))));
    }
}

/**
 * Writes an error met here to the error log.
 *
 * @param string    $what
 * @param Throwable $error
 * @return void
 */
function pg_order_state_mails_error($what, $error)
{
    pg_error_write(pg_error_entry('error', get_class($error), $what . ': ' . $error->getMessage(),
        $error->getFile(), $error->getLine(), pg_error_trace_short($error->getTrace())));
}

/**
 * Whether this request restored the order without being able to write to its
 * customer, for the screen that answers it.
 *
 * @param int       $order_id
 * @param bool|null $set
 * @return bool
 */
function pg_order_state_restored_unsent($order_id, $set = null)
{
    static $unsent = array();

    if ($set !== null) {
        $unsent[(int) $order_id] = (bool) $set;
    }

    return !empty($unsent[(int) $order_id]);
}

/**
 * Whether the shop mails a customer whose order is cancelled
 * (ECOMMERCE_CANCEL_EMAIL_NOTIFICATION) and has an address to send from.
 *
 * @return bool
 */
function pg_order_state_cancel_mail_setting()
{
    return (!defined('ECOMMERCE_CANCEL_EMAIL_NOTIFICATION') || (ECOMMERCE_CANCEL_EMAIL_NOTIFICATION !== false))
        && defined('EMAIL_ADDRESS') && (EMAIL_ADDRESS !== '');
}

/**
 * Whether the customer of a restored order was written to by its
 * cancellation, by the conditions the cancellation itself asks. Pure.
 *
 * @param array  $order   orders row: status, type
 * @param bool   $setting pg_order_state_cancel_mail_setting()
 * @param string $to      pg_order_mail_address(), where the cancellation went
 * @return bool
 */
function pg_order_state_restored_mail_due(array $order, $setting, $to)
{
    return $setting
        && in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true)
        && pg_order_cancellation_mails_customer($order)
        && ((string) $to !== '');
}

/**
 * Whether the cancellation's e-mail is kept as one that did not go (failed,
 * or blocked because the address bounced): its customer never heard of the
 * cancellation. Found by the order it names as its source and its subject.
 *
 * @param array $order        orders row
 * @param int   $cancelled_at
 * @return bool
 */
function pg_order_state_cancel_mail_refused(array $order, $cancelled_at)
{
    if (!pg_mail_queue_ready()) {
        return false;
    }

    $subject = pg_order_mail_lang($order, function () use ($order) {
        return lang(array('string' => 'Your order #{var:1} has been cancelled', 'vars' => array(pg_order_log_number($order))));
    });

    return (bool) db_value(pg_order_state_cancel_mail_refused_sql((int) $order['id'], $cancelled_at, pg_mail_clip((string) $subject, 255)));
}

/**
 * The query of pg_order_state_cancel_mail_refused(). Pure but for e().
 *
 * @param int    $order_id
 * @param int    $cancelled_at
 * @param string $subject
 * @return string
 */
function pg_order_state_cancel_mail_refused_sql($order_id, $cancelled_at, $subject)
{
    return "SELECT 1 FROM mail_outbox
        WHERE
            (created_at >= '" . (int) $cancelled_at . "')
            AND (status IN ('failed', 'suppressed'))
            AND (subject = '" . e($subject) . "')
            AND (properties LIKE '%\"source\":\"order:" . (int) $order_id . "\"%')
        LIMIT 1";
}

/**
 * The body of the e-mail that says a restored order stands, in the frame of
 * the shop's other order e-mails. Pure but for lang().
 *
 * @param array $data customer, order_number, from_name (plain text), missing
 *                    (pg_order_restored_missing(), left out for an order that
 *                    came back whole)
 * @return string HTML
 */
function pg_order_state_restored_mail_body(array $data)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restored_missing.php');

    $missing = pg_order_restored_missing_html($data['missing'] ?? array());
    $customer = (string) ($data['customer'] ?? '');

    $paragraph = function ($html) {
        return '<p style="margin:0 0 12px;">' . $html . '</p>';
    };

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h(lang('Your order stands')) . '</h2>'
        . $paragraph(h(lang('Hello')) . (($customer !== '') ? ' ' . h($customer) : '') . ',')
        . $paragraph(h(lang(array(
            'string' => 'We wrote to you that your order #{var:1} was cancelled. The cancellation has been taken back: your order stands.',
            'vars'   => array((string) ($data['order_number'] ?? ''))))))
        . (($missing !== '') ? $missing : $paragraph(h(lang('You do not need to order again.'))))
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h((string) ($data['from_name'] ?? '')) . '</p>'
        . '</div></body></html>';
}

/**
 * Hands the e-mail to the mail queue, in the language the customer ordered
 * in: staff restore the order, and the mail does not speak theirs.
 *
 * @param array  $order orders row
 * @param string $to    pg_order_mail_address()
 * @param array  $found what the restore met (pg_order_restore_cancelled())
 * @param int    $cancelled_at the orders.cancelled_at the restore cleared
 * @return bool sent or queued
 */
function pg_order_state_restored_mail_send(array $order, $to, array $found, $cancelled_at)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restored_missing.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

    $customer = pg_person_name($order['billing_first_name'] ?? '', $order['billing_last_name'] ?? '', $order['billing_country'] ?? '');
    $from_name = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== ''))
        ? ORGANIZATION_NAME
        : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : 'Pinegrap');

    $mail = pg_order_mail_lang($order, function () use ($order, $customer, $from_name, $found, $cancelled_at) {
        $order_number = pg_order_log_number($order);

        return array(
            'subject' => lang(array('string' => 'Your order #{var:1} stands', 'vars' => array($order_number))),
            'body'    => pg_order_state_restored_mail_body(array(
                'customer'     => $customer,
                'order_number' => $order_number,
                'from_name'    => $from_name,
                'missing'      => pg_order_restored_missing((int) $order['id'], $found, $cancelled_at),
            )),
        );
    });

    $sent = (bool) email(array(
        'to'                 => (string) $to,
        'to_name'            => $customer,
        'from_name'          => $from_name,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
        'type'               => 'system',
        'source'             => 'order:' . (int) $order['id'],
        'queue'              => true,
    ));

    if ($sent) {
        pg_order_mail_to_contact_log($order, $to, $mail['subject']);
    }

    return $sent;
}

/**
 * Asks for the review of an order whose payment was just recorded after it
 * was shipped (cash on delivery): at the shipment it was unpaid, which is no
 * purchase, so nothing was asked. Also of one whose pre-ordered units, for
 * which the request waited, were refunded instead of sent
 * (pg_review_order_refunded()). Only when the customer was told of the
 * shipment, and once per order (pg_review_request_start()); on a shop that
 * sends no such e-mail the waiting flows alone are asked
 * (pg_order_review_due_for_flows_alone()). Nothing here stops the payment or
 * the refund.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_state_review_on_payment($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return;
    }

    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_flow_starts.php');
        $told = (bool) db_value(pg_order_state_shipped_mail_sql($order_id));

        if (!$told && !pg_order_review_due_for_flows_alone($order_id)) {
            return;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php');

        if (!empty(pg_shipment_correction_state_read($order_id)['shipped'])) {
            pg_review_request_start($order_id, !$told);
        }
    } catch (Throwable $error) {
        pg_order_state_mails_error('Review request of order ' . $order_id, $error);
    }
}

/**
 * Whether the order's customer was, or is about to be, told of its shipment:
 * an Order Shipped e-mail of the order that was not withdrawn. Pure.
 *
 * @param int $order_id
 * @return string
 */
function pg_order_state_shipped_mail_sql($order_id)
{
    return "SELECT 1 FROM email_campaigns
        WHERE
            (order_id = '" . (int) $order_id . "')
            AND (action = 'order_shipped')
            AND (status <> 'cancelled')
        LIMIT 1";
}
