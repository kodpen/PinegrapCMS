<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail that tells a buyer a refund made on View Order: the lines given
 * back or the amount, the payment method the money goes back to and the
 * sentence the shop wrote, in the order's language and currency. A refund
 * that ends in a cancellation is told by the cancellation's own e-mail.
 *
 * Loaded by view_order.php, not by functions.php.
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
 * The longest sentence the shop can write, in characters: a refund of the
 * full amount hands it to the cancellation's reason (500 characters) after
 * the reason's own words.
 */
if (!defined('PG_ORDER_REFUND_MESSAGE_MAX')) {
    define('PG_ORDER_REFUND_MESSAGE_MAX', 300);
}

/**
 * Why the buyer of an order cannot be written to, '' when they can.
 *
 * @param array  $order orders row: type
 * @param string $to    pg_order_mail_address()
 * @return string plain text for the refund dialog
 */
function pg_order_refund_mail_refusal(array $order, $to)
{
    if (!pg_order_cancellation_mails_customer($order)) {
        return lang('The marketplace tells its own buyer, so no e-mail is sent from here.');
    }

    if ((string) $to === '') {
        return lang('The order has no e-mail address, so the buyer cannot be told by e-mail.');
    }

    if (!defined('EMAIL_ADDRESS') || (EMAIL_ADDRESS === '')) {
        return lang('The site has no e-mail address to send from, so the buyer cannot be told by e-mail.');
    }

    return '';
}

/**
 * What the refund dialog asked for the e-mail. Pure.
 *
 * @param mixed $told    the box as posted, null when it was not ticked
 * @param mixed $message the shop's sentence as posted
 * @return array send (bool), message (one line of plain text), error ('' or a
 *               sentence: the message is too long)
 */
function pg_order_refund_mail_asked($told, $message)
{
    if (!is_scalar($told) || ((string) $told !== '1')) {
        return array('send' => false, 'message' => '', 'error' => '');
    }

    $message = is_scalar($message) ? mb_convert_encoding((string) $message, 'UTF-8', 'UTF-8') : '';
    $message = trim((string) preg_replace('/[\s\p{Cc}]+/u', ' ', $message));

    return array(
        'send'    => true,
        'message' => $message,
        'error'   => (mb_strlen($message, 'UTF-8') > PG_ORDER_REFUND_MESSAGE_MAX)
            ? lang(array('string' => 'The message to the buyer can be at most {var:1} characters. Nothing was refunded.', 'vars' => array(PG_ORDER_REFUND_MESSAGE_MAX)))
            : '',
    );
}

/**
 * Whether this site writes to the buyer when an order is cancelled.
 *
 * @return bool
 */
function pg_order_refund_cancel_mails()
{
    return !defined('ECOMMERCE_CANCEL_EMAIL_NOTIFICATION') || (ECOMMERCE_CANCEL_EMAIL_NOTIFICATION !== false);
}

/**
 * Whether the refund's own e-mail is sent once the money is back: never when
 * the refund cancelled the order and the cancellation wrote to the buyer.
 * Pure.
 *
 * @param bool        $asked         the box was ticked
 * @param string|null $cancel_status process_order_cancellation()'s status,
 *                                   null when the refund cancels nothing
 * @param bool        $cancel_mails  the site sends the cancellation e-mail
 * @return bool
 */
function pg_order_refund_mail_due($asked, $cancel_status, $cancel_mails)
{
    if (!$asked) {
        return false;
    }

    return !($cancel_mails && in_array($cancel_status, array('success', 'already'), true));
}

/**
 * The lines a refund by lines gave back, as the e-mail lists them. The
 * charges that are no product (shipping, a surcharge) are named by the key
 * their label was written from, so the e-mail says them in its own language.
 * Pure.
 *
 * @param array $lines      erp_order_refund_lines()['lines']
 * @param array $quantities refund line id => quantity given back
 * @return array list of name, quantity (0 for a charge), charge (bool)
 */
function pg_order_refund_mail_lines(array $lines, array $quantities)
{
    $charges = array();

    foreach (array('Shipping', 'Surcharge', 'Installment Charge') as $key) {
        $charges[$key] = $key;
    }

    $charges[lang('Shipping')] = 'Shipping';
    $charges[lang('Surcharge')] = 'Surcharge';
    $charges[lang('Installment Charge')] = 'Installment Charge';

    $named = array();

    foreach ($lines as $line) {
        $quantity = (float) ($quantities[(int) $line['id']] ?? 0);
        $name = trim((string) $line['description']);

        if (($quantity <= 0) || ($name === '')) {
            continue;
        }

        $charge = ((int) ($line['product_id'] ?? 0) === 0) && isset($charges[$name]);

        $named[] = array(
            'name'     => $charge ? $charges[$name] : $name,
            'quantity' => $charge ? 0 : $quantity,
            'charge'   => $charge,
        );
    }

    return $named;
}

/**
 * The payment method a refund goes back to, in the language held: the name of
 * the method that paid when the payment service offers several (iDEAL), never
 * a card's brand or number.
 *
 * @param array $order orders row: payment_method, card_type
 * @return string plain text, '' when the order names none
 */
function pg_order_refund_mail_method(array $order)
{
    $method = (string) ($order['payment_method'] ?? '');

    if (pg_order_paid_with_method($method, (string) ($order['card_type'] ?? ''))) {
        return (string) $order['card_type'];
    }

    return ($method !== '') ? pg_payment_method_label($method) : '';
}

/**
 * The body of the refund's e-mail, in the language held.
 *
 * @param array $data plain text: customer, order_number, amount, method,
 *                    message, from_name; lines (pg_order_refund_mail_lines())
 * @return string HTML
 */
function pg_order_refund_mail_body(array $data)
{
    $customer = (string) ($data['customer'] ?? '');
    $method = (string) ($data['method'] ?? '');
    $message = (string) ($data['message'] ?? '');
    $items = '';

    foreach ((array) ($data['lines'] ?? array()) as $line) {
        $name = $line['charge'] ? lang($line['name']) : (string) pg_tr_data_text((string) $line['name']);
        $items .= '<li>' . h($name) . (($line['quantity'] > 0) ? ' × ' . h((string) (float) $line['quantity']) : '') . '</li>';
    }

    $paragraph = function ($html) {
        return '<p style="margin:0 0 12px;">' . $html . '</p>';
    };

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h(lang('Your refund was made')) . '</h2>'
        . $paragraph(h(lang('Hello')) . (($customer !== '') ? ' ' . h($customer) : '') . ',')
        . $paragraph(h(lang(array(
            'string' => 'We refunded {var:2} of your order #{var:1}.',
            'vars'   => array((string) ($data['order_number'] ?? ''), (string) ($data['amount'] ?? ''))))))
        . (($items !== '') ? $paragraph(h(lang('The refund is for:'))) . '<ul style="margin:0 0 12px;padding-left:20px;">' . $items . '</ul>' : '')
        . (($message !== '') ? $paragraph('<strong>' . h(lang('Message from the shop')) . ':</strong> ' . h($message)) : '')
        . (($method !== '') ? $paragraph(h(lang(array('string' => 'The money goes back to the payment method you used: {var:1}.', 'vars' => array($method))))) : '')
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h((string) ($data['from_name'] ?? '')) . '</p>'
        . '</div></body></html>';
}

/**
 * Tells the buyer that a part of the order's money went back, at
 * pg_order_mail_address(), through the mail queue. Called after the money is back and booked:
 * whatever stops the e-mail only answers false.
 *
 * @param array  $order   orders row
 * @param int    $cents   the refund, minor units of the order's currency
 * @param array  $lines   pg_order_refund_mail_lines(), empty for an amount
 * @param string $message the shop's sentence, plain text
 * @return array mailed (bool), error (the mail server's words, '' for none)
 */
function pg_order_refund_mail_send(array $order, $cents, array $lines = array(), $message = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

    $to = pg_order_mail_address((int) ($order['id'] ?? 0));

    if (pg_order_refund_mail_refusal($order, $to) !== '') {
        return array('mailed' => false, 'error' => '');
    }

    pg_mail_last_error('');

    try {
        $customer = pg_person_name($order['billing_first_name'] ?? '', $order['billing_last_name'] ?? '', $order['billing_country'] ?? '');
        $from_name = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== ''))
            ? ORGANIZATION_NAME
            : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : 'Pinegrap');
        $order_number = pg_order_log_number($order);

        // Staff refund from the panel: the mail speaks the buyer's language,
        // not theirs.
        $mail = pg_order_mail_lang($order, function () use ($order, $cents, $lines, $message, $customer, $order_number, $from_name) {
            return array(
                'subject' => lang(array('string' => 'Your refund for order #{var:1}', 'vars' => array($order_number))),
                'body'    => pg_order_refund_mail_body(array(
                    'customer'     => $customer,
                    'order_number' => $order_number,
                    'amount'       => pg_order_money($order, (int) $cents),
                    'lines'        => $lines,
                    'method'       => pg_order_refund_mail_method($order),
                    'message'      => $message,
                    'from_name'    => $from_name,
                )),
            );
        });

        $mailed = (bool) email(array(
            'to'                 => $to,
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

        if ($mailed) {
            pg_order_mail_to_contact_log($order, $to, $mail['subject']);
        }
    } catch (\Throwable $e) {
        log_activity(pg_log_lang(array('string' => 'The refund e-mail of order #{var:1} could not be sent: {var:2}', 'vars' => array(pg_order_log_number($order), $e->getMessage()))));

        return array('mailed' => false, 'error' => '');
    }

    return array('mailed' => $mailed, 'error' => $mailed ? '' : trim((string) pg_mail_last_error()));
}

/**
 * The refund dialog's part about the e-mail: the switch and the shop's
 * sentence, or the line that says why the buyer is not written to.
 *
 * @param string $to      pg_order_mail_address()
 * @param string $refusal pg_order_refund_mail_refusal()
 * @param bool   $tell    the switch is on
 * @param string $message the sentence as typed
 * @param bool   $invalid the sentence was refused
 * @param bool   $cards   gift cards or store credit paid a part, so all of
 *                        the payment money does not always cancel the order
 * @return string HTML
 */
function pg_order_refund_mail_fields($to, $refusal, $tell = true, $message = '', $invalid = false, $cards = false)
{
    if ($refusal !== '') {
        return '<p class="form-text fg-secondary mt-3 mb-0" id="refund_mail_none"><i class="bi bi-envelope-slash me-1" aria-hidden="true"></i>' . h($refusal) . '</p>';
    }

    $to = array(trim((string) $to));
    $line = pg_order_refund_cancel_mails()
        ? ($cards
            ? lang(array('string' => 'Goes to {var:1}. If the refund cancels the order, the cancellation e-mail goes instead.', 'vars' => $to))
            : lang(array('string' => 'Goes to {var:1}. A refund of all that is left cancels the order, and the cancellation e-mail goes instead.', 'vars' => $to)))
        : lang(array('string' => 'Goes to {var:1}.', 'vars' => $to));

    return '<div class="pg-card-inner mt-3"><div class="pg-card-inner-row">
                                    <span class="pg-icon-tile pg-tone-teal" aria-hidden="true"><i class="bi bi-envelope"></i></span>
                                    <div class="flex-grow-1 min-w-0">
                                        <label class="pg-list-row-title d-block text-wrap" for="refund_tell_buyer">' . h(lang('Tell the buyer by e-mail')) . '</label>
                                        <div class="pg-text-meta text-break" id="refund_tell_buyer_line">' . h($line) . '</div>
                                    </div>
                                    <input type="checkbox" class="pg-switch" id="refund_tell_buyer" name="refund_tell_buyer" value="1" aria-describedby="refund_tell_buyer_line"' . ($tell ? ' checked' : '') . '>
                                </div></div>
                                <div class="form-field mt-3' . ($tell ? '' : ' d-none') . '" id="refund_message_field">
                                    <label class="form-label fw-semibold" for="refund_message">' . h(lang('Message to the buyer')) . ' <span class="fg-secondary fw-normal">(' . h(lang('optional')) . ')</span></label>
                                    <textarea class="form-control' . ($invalid ? ' is-invalid' : '') . '" id="refund_message" name="refund_message" rows="2" maxlength="' . PG_ORDER_REFUND_MESSAGE_MAX . '">' . h($message) . '</textarea>
                                </div>
                                <script>
                                (function () {
                                    // The sentence travels only with the e-mail.
                                    var tell = document.getElementById("refund_tell_buyer");
                                    var field = document.getElementById("refund_message_field");
                                    tell.addEventListener("change", function () { field.classList.toggle("d-none", !tell.checked); });
                                })();
                                </script>';
}
