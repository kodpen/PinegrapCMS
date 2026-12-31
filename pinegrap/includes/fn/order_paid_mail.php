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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_sale.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');

/**
 * The amount the mail names, in minor units of the order's currency, or 0
 * when the order gets no mail: it is not placed or is cancelled, a
 * marketplace tells its own buyer, there was nothing to pay, a part is still
 * unpaid, or the payment is no longer recorded. Pure.
 *
 * @param array $order orders row: status, type, total, paid_at,
 *                     gift_card_short (absent: 0), goods_credited
 *                     (pg_order_paid_mail_credited_of(), absent: 0)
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

    return $paid ? max(0, $total - max(0, (int) ($order['goods_credited'] ?? 0))) : 0;
}

/**
 * What of an order's total its buyer was never asked to pay: goods credited
 * on a return invoice while the payment was awaited. A return given back as
 * money, or one that paid an exchange order, had been paid for. Pure.
 *
 * @param int $returned  pg_order_erp_returned()
 * @param int $refunded  orders.refunded_amount
 * @param int $exchanged pg_order_exchanged_away()
 * @return int minor units, never below 0
 */
function pg_order_paid_mail_credited($returned, $refunded, $exchanged)
{
    return max(0, (int) $returned - max(0, (int) $refunded) - max(0, (int) $exchanged));
}

/**
 * pg_order_paid_mail_credited() of a stored order; 0 for a row without an id.
 *
 * @param array $order orders row: id, refunded_amount
 * @return int
 */
function pg_order_paid_mail_credited_of(array $order)
{
    $order_id = (int) ($order['id'] ?? 0);

    if ($order_id <= 0) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');
    $returned = pg_order_erp_returned($order_id);

    if ($returned <= 0) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    $refunded = isset($order['refunded_amount'])
        ? $order['refunded_amount']
        : (pg_schema_has('orders', 'refunded_amount') ? db_value("SELECT refunded_amount FROM orders WHERE id = '" . $order_id . "'") : 0);

    return pg_order_paid_mail_credited($returned, $refunded, pg_order_exchanged_away($order));
}

/**
 * The address the mail goes to, '' when it cannot go: the order has none, or
 * the site has no address to send from. An order's address is the one all its
 * e-mails go to (pg_order_mail_address()); a row without an id is asked by its
 * own columns.
 *
 * @param array       $order  orders row: id, billing_email_address
 * @param string|null $sender the site's sender address; null reads it
 * @return string
 */
function pg_order_paid_mail_to(array $order, $sender = null)
{
    if ($sender === null) {
        $sender = defined('EMAIL_ADDRESS') ? EMAIL_ADDRESS : '';
    }

    if ((string) $sender === '') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

    return ((int) ($order['id'] ?? 0) > 0) ? pg_order_mail_address((int) $order['id']) : pg_order_mail_address_of($order);
}

/**
 * What the buyer hears once the payment an order waits for is recorded: the
 * mail's own rules, asked about the order as the record leaves it.
 *
 * @param array       $order  orders row before the record
 * @param string      $part   the payment recorded
 *                            (pg_order_record_payment_plan())
 * @param string|null $sender pg_order_paid_mail_to()
 * @return string email; marketplace (it tells its own buyer); still_awaiting
 *                (another payment is awaited, so no mail goes yet); none (no
 *                address to write to or to send from)
 */
function pg_order_paid_mail_notice(array $order, $part, $sender = null)
{
    if (!pg_order_cancellation_mails_customer($order)) {
        return 'marketplace';
    }

    $short = 0;

    if ($part === 'gift_card_short') {
        $short = (int) ($order['gift_card_short'] ?? 0);
        $order['gift_card_short'] = 0;
    } else {
        $order['paid_at'] = time();
    }

    $order['goods_credited'] = pg_order_paid_mail_credited_of($order);

    if (pg_order_paid_mail_amount($order, $short) <= 0) {
        return 'still_awaiting';
    }

    return (pg_order_paid_mail_to($order, $sender) !== '') ? 'email' : 'none';
}

/**
 * The sentence a window that asks before recording an order's payment ends
 * with, a space before it; '' when no mail will go.
 *
 * @param array $order orders row before the record
 * @return string plain text
 */
function pg_order_paid_mail_line(array $order)
{
    $part = pg_order_record_payment_plan($order);

    return (($part !== '') && (pg_order_paid_mail_notice($order, $part) === 'email'))
        ? ' ' . lang('The buyer is told by e-mail.')
        : '';
}

/**
 * The body of the mail. Pure but for lang().
 *
 * @param array $data customer, order_number, amount (plain text), order_url
 *                    ('' for no link), from_name, memberships
 *                    (pg_order_paid_mail_memberships())
 * @return string HTML
 */
function pg_order_paid_mail_body(array $data)
{
    $customer = (string) ($data['customer'] ?? '');
    $url = (string) ($data['order_url'] ?? '');

    $paragraph = function ($html) {
        return '<p style="margin:0 0 12px;">' . $html . '</p>';
    };

    $members = '';

    foreach ((array) ($data['memberships'] ?? array()) as $membership) {
        $members .= $paragraph('<strong>' . h($membership['name']) . '</strong><br>' . pg_order_receipt_member_words($membership['note']));
    }

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h(lang('We received your payment')) . '</h2>'
        . $paragraph(h(lang('Hello')) . (($customer !== '') ? ' ' . h($customer) : '') . ',')
        . $paragraph(h(lang(array(
            'string' => 'The payment of your order #{var:1} has been received.',
            'vars'   => array((string) ($data['order_number'] ?? ''))))))
        . $paragraph('<strong>' . h(lang('Amount')) . ':</strong> ' . h((string) ($data['amount'] ?? '')))
        . $members
        . (($url !== '') ? $paragraph('<a href="' . h($url) . '" style="color:#0b57d0;">' . h(lang('View your order')) . '</a>') : '')
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h((string) ($data['from_name'] ?? '')) . '</p>'
        . '</div></body></html>';
}

/**
 * A membership's line for the address the mail goes to. The customer's address
 * may have changed since the order, and the number of an account's membership
 * is written to that account's own address alone, as on the receipt e-mail
 * (pg_order_receipt_member_number_shown()). Pure.
 *
 * @param array  $note          number, where, url
 * @param int    $user_id       the order's account, 0 for none
 * @param string $account_email
 * @param string $to
 * @return array the note, its number '' when it is not to be written
 */
function pg_order_paid_mail_member_note(array $note, $user_id, $account_email, $to)
{
    $shown = pg_order_receipt_member_number_shown(array(
        'audience'       => 'customer',
        'user_id'        => $user_id,
        'viewer_id'      => 0,
        'opened_id'      => 0,
        'sent_to'        => $to,
        'account_email'  => $account_email,
        'number'         => $note['number'],
        'reference_code' => '',
    ));

    return $shown ? $note : array('number' => '') + $note;
}

/**
 * The memberships the order opened, for its buyer: the receipt of an order
 * that waits for its payment keeps the member number back, so this mail is
 * the first that can name it.
 *
 * @param array  $order orders row
 * @param string $to    the address the mail goes to
 * @return array rows: name, note (pg_order_receipt_member_lines())
 */
function pg_order_paid_mail_memberships(array $order, $to)
{
    $order_id = (int) $order['id'];
    $user_id = pg_order_rights_user_id($order);
    $account_email = ($user_id > 0) ? (string) db_value("SELECT user_email FROM user WHERE user_id = '" . (int) $user_id . "'") : '';
    $audience = pg_order_receipt_audience();
    pg_order_receipt_audience('customer');

    try {
        $members = pg_order_receipt_notes($order_id)['members'];
    } finally {
        pg_order_receipt_audience($audience);
    }

    $rows = array();

    foreach ($members as $order_item_id => $note) {
        // The product's title, as the receipt names a waiting line; the code
        // it was sold under when it has none.
        $name = (string) db_value(
            "SELECT " . pg_order_line_name_sql() . "
            FROM order_items
            INNER JOIN products ON products.id = order_items.product_id
            WHERE order_items.id = '" . (int) $order_item_id . "'");
        $rows[] = array('name' => (string) pg_tr_data_text($name), 'note' => pg_order_paid_mail_member_note($note, $user_id, $account_email, $to));
    }

    return $rows;
}

/**
 * The address the mail's link opens, '' for no link: only an order of an
 * account that still exists can be opened, by signing in to it. The receipt
 * mail's rule for its order button. The page is the one of the language held.
 *
 * @param array $order orders row: id
 * @return string
 */
function pg_order_paid_mail_url(array $order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');

    if (!pg_order_mail_button_drawn((int) $order['id'])) {
        return '';
    }

    $page = (string) get_page_type_url('view order');

    if ($page === '') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');

    return URL_SCHEME . HOSTNAME_SETTING . pg_confirm_address_path($page) . '?id=' . (int) $order['id'];
}

/**
 * When a counter sale left owed was paid, from the receipts on its own ERP
 * invoice: its orders.paid_at stays 0. 0 while the
 * receipts are short of the whole invoice, when goods brought back closed it,
 * when the sale was paid once before and its receipt undone, and when the
 * money was recorded more than a day ago and only allocated now:
 * the buyer paid long since.
 *
 * @param int $order_id
 * @return int unix time, 0 for no payment to tell of
 */
function pg_order_paid_mail_counter_paid_at($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    if (!pg_schema_has('orders', 'erp_invoice_id') || !pg_schema_has('erp_settlements')) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

    // A counter sale has an invoice of its own.
    if (pg_order_paid_mail_counter_undone($order_id) || (erp_order_shared_invoice($order_id) !== null)) {
        return 0;
    }

    $row = db_item(
        "SELECT erp_invoices.grand_total, SUM(erp_settlements.amount) AS paid, MAX(erp_account_transactions.created_at) AS paid_at
        FROM orders
        INNER JOIN erp_invoices ON erp_invoices.id = orders.erp_invoice_id
        INNER JOIN " . pg_erp_settlements_sql("e.invoice_id IN (SELECT own.erp_invoice_id FROM orders own WHERE own.id = '" . (int) $order_id . "' AND own.erp_invoice_id > 0)") . " erp_settlements
            ON erp_settlements.invoice_id = erp_invoices.id
        INNER JOIN erp_account_transactions ON erp_account_transactions.id = erp_settlements.account_txn_id
        WHERE (orders.id = '" . (int) $order_id . "') AND (orders.erp_invoice_id > 0) AND (erp_invoices.doc_type = 'invoice') AND (erp_invoices.status = 'paid')
        GROUP BY erp_invoices.id, erp_invoices.grand_total");

    return is_array($row) ? pg_order_paid_mail_counter_told($row, time()) : 0;
}

/**
 * pg_order_paid_mail_counter_paid_at() on what was read. Pure.
 *
 * @param array $row grand_total, paid (minor units), paid_at (when the newest
 *                   receipt was recorded)
 * @param int   $now
 * @return int
 */
function pg_order_paid_mail_counter_told(array $row, $now)
{
    $total = (int) ($row['grand_total'] ?? 0);
    $paid_at = (int) ($row['paid_at'] ?? 0);

    return (($total > 0) && ((int) ($row['paid'] ?? 0) >= $total) && ($paid_at > (int) $now - 86400)) ? $paid_at : 0;
}

/**
 * Whether a counter sale was paid once and its payment undone (a receipt
 * cancelled or an allocation taken off): kept as a config_text row, written
 * with the undo and so rolled back with it. The sale's own row has no place
 * for it, its paid_at stays 0.
 *
 * @param int       $order_id
 * @param bool|null $set true to keep it, null to ask
 * @return bool
 */
function pg_order_paid_mail_counter_undone($order_id, $set = null)
{
    $name = 'order_payment_undone_' . (int) $order_id;

    if (!pg_schema_has('config_text')) {
        return false;
    }

    if ($set) {
        return (bool) pg_config_text_save($name, '1');
    }

    return (string) db_value("SELECT value FROM config_text WHERE name = '" . e($name) . "'") !== '';
}

/**
 * Whether an order is being paid at the till right now: a counter sale whose
 * money is taken while it is completed waited for no payment, so its receipts
 * send no mail.
 *
 * @param int       $order_id
 * @param bool|null $set true while the sale is completed, false after, null to ask
 * @return bool
 */
function pg_order_paid_mail_at_till($order_id, $set = null)
{
    static $orders = array();

    if ($set !== null) {
        $orders[(int) $order_id] = (bool) $set;
    }

    return !empty($orders[(int) $order_id]);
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

    if (pg_order_paid_mail_at_till($order_id)) {
        return;
    }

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
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

        $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

        if (is_array($order) && pg_order_is_counter_sale($order)) {
            // Paid at the till: the buyer waited for no word of it, however
            // late the store records the money.
            if ((int) ($order['paid_at'] ?? 0) > 0) {
                return false;
            }

            $order['paid_at'] = pg_order_paid_mail_counter_paid_at((int) $order_id);
        }

        if (is_array($order)) {
            $order['goods_credited'] = pg_order_paid_mail_credited_of($order);
        }

        $amount = is_array($order) ? pg_order_paid_mail_amount($order, $short) : 0;
        $to = is_array($order) ? pg_order_paid_mail_to($order) : '';

        if (($amount <= 0) || ($to === '')) {
            return false;
        }

        $customer = pg_person_name($order['billing_first_name'] ?? '', $order['billing_last_name'] ?? '', $order['billing_country'] ?? '');
        $from_name = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== ''))
            ? ORGANIZATION_NAME
            : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : 'Pinegrap');

        // Staff or a payment service records the payment: the mail speaks
        // the buyer's language, not the request's.
        $mail = pg_order_mail_lang($order, function () use ($order, $amount, $customer, $from_name, $to) {
            $order_number = pg_order_log_number($order);

            return array(
                'subject' => lang(array('string' => 'The payment of your order #{var:1} has been received', 'vars' => array($order_number))),
                'body'    => pg_order_paid_mail_body(array(
                    'customer'     => $customer,
                    'order_number' => $order_number,
                    'amount'       => pg_order_money($order, $amount),
                    'order_url'    => pg_order_paid_mail_url($order),
                    'from_name'    => $from_name,
                    'memberships'  => pg_order_paid_mail_memberships($order, $to),
                )),
            );
        });

        $sent = (bool) email(array(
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

        if ($sent) {
            pg_order_mail_to_contact_log($order, $to, $mail['subject']);
        }

        return $sent;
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
