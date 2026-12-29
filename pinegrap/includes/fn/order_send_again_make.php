<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The pressed "Send again": the form is checked against the order as it is
 * stored now, the order that follows it is made once, and the customer is
 * told that a parcel comes again. Loaded only when the form is sent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_send_again.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * Take or give back the lock that lets one request at a time send an order's
 * goods again. The database is part of the name, as GET_LOCK names belong to
 * the whole MySQL server.
 *
 * @param int  $order_id
 * @param bool $take true waits up to 10 seconds for it, false releases it
 * @return bool false when another request holds it; a server without named
 *              locks answers true and loses only the protection
 */
function pg_order_send_again_lock($order_id, $take)
{
    $name = "CONCAT('pg_send_again.', MD5(CONCAT(DATABASE(), '.', '" . (int) $order_id . "')))";
    $answer = db_value($take ? "SELECT GET_LOCK(" . $name . ", 10)" : "SELECT RELEASE_LOCK(" . $name . ")");

    return (string) $answer !== '0';
}

/**
 * Writes and completes the order at no price: the chosen lines at 0, delivery
 * at 0, nothing left to pay. One that could not be completed is taken back.
 *
 * @param int   $order_id the first order
 * @param array $checked  pg_order_send_again_check()'s, without errors
 * @param array $changed  the address typed in place of the first one, empty
 *                        when it stays
 * @param array $address  the first delivery's address
 * @return int the new order's id, 0 when none was made
 */
function pg_order_send_again_write($order_id, array $checked, array $changed, array $address)
{
    $now = time();
    $first = pg_order_follow_first($order_id);
    $lines = array();
    $products = array();

    foreach ($checked['lines'] as $line) {
        $item = $first['lines'][$line['order_item_id']] ?? null;

        if ($item === null) {
            return 0;
        }

        $products[] = (int) $item['product_id'];
        $lines[] = array(
            'item'         => (int) $item['id'],
            'product_id'   => (int) $item['product_id'],
            'product_name' => (string) $item['product_name'],
            'quantity'     => $line['quantity'],
            'pieces'       => $line['pieces'],
            'price'        => 0,
            'tax_total'    => 0,
            'rate'         => (float) ($item['tax_rate'] ?? 0),
        );
    }

    if (!$lines) {
        return 0;
    }

    $new_id = (int) pg_order_follow_write($first, $checked['kind'], $lines, $now,
        $changed ? array($checked['ship_to_id'] => pg_order_send_again_recipient($changed, $address, $products)) : array());

    if ($new_id < 1) {
        return 0;
    }

    $amounts = array_fill_keys(array('subtotal', 'discount', 'tax', 'shipping', 'total', 'due'), 0);

    if (pg_order_follow_complete($new_id, $first, $amounts, $now) === null) {
        pg_order_follow_remove($new_id);

        return 0;
    }

    return $new_id;
}

/**
 * Makes the order a sent form asks for.
 *
 * @param array $order orders row the button was pressed on
 * @param array $sent  the form's fields
 * @param bool  $only_check check the form, make nothing
 * @return array errors (field => plain text), code ('' when made or a field is
 *               refused; busy, refused, failed; checked: nothing is refused
 *               and only the check was asked for), order_id (0 when none was
 *               made), before (an order made since the form was opened, 0),
 *               mailed (bool), lines (checked: product_id, quantity),
 *               address_changed (bool), short (of an order that was made: the
 *               products the stock did not cover, pg_order_send_again_short())
 */
function pg_order_send_again_make(array $order, array $sent, $only_check = false)
{
    $order_id = (int) $order['id'];
    $out = array('errors' => array(), 'code' => '', 'order_id' => 0, 'before' => 0, 'mailed' => false, 'lines' => array(), 'address_changed' => false, 'short' => array());

    if (!pg_order_send_again_lock($order_id, true)) {
        $out['code'] = 'busy';
        $out['errors']['_error'] = lang('The goods of this order are being sent again right now. Reload the page in a moment.');

        return $out;
    }

    try {
        $newest = pg_order_send_again_newest($order_id);

        if ($newest !== (int) (is_scalar($sent['send_again_seen'] ?? null) ? $sent['send_again_seen'] : 0)) {
            $out['before'] = $newest;

            return $out;
        }

        $refusal = pg_order_send_again_refusal($order, pg_order_send_again_marketplace($order_id));
        $deliveries = ($refusal === '') ? pg_order_send_again_deliveries($order_id) : array();

        if (!$deliveries) {
            $out['code'] = 'refused';
            $out['errors']['_error'] = ($refusal !== '') ? $refusal : lang('Nothing of this order was shipped, so nothing can be sent again.');

            return $out;
        }

        $checked = pg_order_send_again_check($sent, $deliveries);
        $first = $deliveries[$checked['ship_to_id']]['address'] ?? array();
        $address = array('errors' => array(), 'changed' => array());

        if ($first && is_array($sent['send_again_address'] ?? null)) {
            $typed = $sent['send_again_address'];
            $country = is_scalar($typed['country'] ?? null) ? (string) $typed['country'] : '';
            $known = db_item("SELECT id, zip_code_required FROM countries WHERE code = '" . e($country) . "'");
            $typed['country'] = $known ? $country : '';
            $address = pg_order_send_again_address($typed, $first, $known
                ? (array) db_items("SELECT code, name FROM states WHERE country_id = '" . (int) $known['id'] . "'") : array());

            if (!$address['errors'] && $known && !empty($known['zip_code_required']) && (trim((string) (is_scalar($typed['zip_code'] ?? null) ? $typed['zip_code'] : '')) === '')) {
                $address['errors']['send_again_address'] = pg_address_required_error('zip', $country);
            }
        }

        $out['errors'] = $checked['errors'] + $address['errors'];

        if ($out['errors']) {
            return $out;
        }

        $out['address_changed'] = (bool) $address['changed'];

        $wanted = array();

        foreach ($checked['lines'] as $line) {
            $item = $deliveries[$checked['ship_to_id']]['lines'][$line['order_item_id']];
            $out['lines'][] = array('product_id' => (int) $item['product_id'], 'quantity' => $line['quantity']);
            $wanted[] = array('quantity' => $line['quantity'], 'parts' => $item['stock_parts'] ?? array());
        }

        if ($only_check) {
            $out['code'] = 'checked';

            return $out;
        }

        $new_id = pg_order_send_again_write($order_id, $checked, $address['changed'], $first);

        if ($new_id === 0) {
            $out['code'] = 'failed';
            $out['errors']['_error'] = lang('The order could not be made. Nothing was sent again.');

            return $out;
        }

        $out['order_id'] = $new_id;
        $out['short'] = pg_order_send_again_short($wanted);
    } finally {
        pg_order_send_again_lock($order_id, false);
    }

    $new = db_item("SELECT * FROM orders WHERE id = '" . $out['order_id'] . "'");
    $reason = pg_site_lang(function () use ($checked) {
        return pg_order_send_again_reasons()[$checked['kind']];
    }) . (($checked['note'] !== '') ? ': ' . $checked['note'] : '');

    pg_audit_record('create', 'orders', $out['order_id']);

    if ($checked['note'] !== '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_staff_note.php');
        pg_order_staff_note_add($out['order_id'], $checked['note']);
    }

    log_activity(pg_log_lang(array(
        'string' => 'goods of order ({var:1}) were sent again with order ({var:2}); reason: {var:3}',
        'vars'   => array(pg_order_log_number($order), pg_order_log_number($new), $reason),
    )), defined('USER_USERNAME') ? USER_USERNAME : '');

    $out['mailed'] = pg_order_send_again_mail($order, $new);

    return $out;
}

/**
 * The body of the mail to the customer. Pure but for lang().
 *
 * @param array $data customer, order_number (the first order's), lines (list
 *                    of name, quantity), order_url ('' for no link),
 *                    from_name
 * @return string HTML
 */
function pg_order_send_again_mail_body(array $data)
{
    $paragraph = function ($html) {
        return '<p style="margin:0 0 12px;">' . $html . '</p>';
    };
    $rows = '';

    foreach ($data['lines'] as $line) {
        $rows .= '<li style="margin:0 0 4px;">' . (int) $line['quantity'] . ' × ' . h($line['name']) . '</li>';
    }

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h(lang('We are sending your goods again')) . '</h2>'
        . $paragraph(h(lang('Hello')) . (($data['customer'] !== '') ? ' ' . h($data['customer']) : '') . ',')
        . $paragraph(h(lang(array('string' => 'We are sending these goods of your order #{var:1} to you again. You pay nothing for them and need to do nothing.', 'vars' => array($data['order_number'])))))
        . '<ul style="margin:0 0 12px;padding-left:20px;">' . $rows . '</ul>'
        . (($data['order_url'] !== '') ? $paragraph('<a href="' . h($data['order_url']) . '" style="color:#0b57d0;">' . h(lang('Follow the new parcel')) . '</a>') : '')
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h($data['from_name']) . '</p>'
        . '</div></body></html>';
}

/**
 * Tells the customer, in the order's language, that goods come again.
 * Whatever goes wrong here leaves the order made.
 *
 * @param array $order the first order's row
 * @param array $new   the new order's row
 * @return bool sent or queued
 */
function pg_order_send_again_mail(array $order, array $new)
{
    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_paid_mail.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

        $to = pg_order_paid_mail_to($new);

        if ($to === '') {
            return false;
        }

        $customer = pg_person_name($new['billing_first_name'] ?? '', $new['billing_last_name'] ?? '', $new['billing_country'] ?? '');
        $from_name = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== ''))
            ? ORGANIZATION_NAME
            : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : 'Pinegrap');

        $mail = pg_order_mail_lang($new, function () use ($order, $new, $customer, $from_name) {
            $number = pg_order_log_number($order);
            $lines = (array) db_items(
                "SELECT " . pg_order_line_name_sql() . " AS name, order_items.quantity
                FROM order_items
                LEFT JOIN products ON products.id = order_items.product_id
                WHERE order_items.order_id = '" . (int) $new['id'] . "'
                ORDER BY order_items.id");

            foreach ($lines as $key => $line) {
                $lines[$key]['name'] = (string) pg_tr_data_text($line['name']);
            }

            return array(
                'subject' => lang(array('string' => 'Goods of your order #{var:1} are sent to you again', 'vars' => array($number))),
                'body'    => pg_order_send_again_mail_body(array(
                    'customer'     => $customer,
                    'order_number' => $number,
                    'lines'        => $lines,
                    'order_url'    => pg_order_paid_mail_url($new),
                    'from_name'    => $from_name,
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
            'source'             => 'order:' . (int) $new['id'],
            'queue'              => true,
        ));

        if ($sent) {
            pg_order_mail_to_contact_log($new, $to, $mail['subject']);
        }

        return $sent;
    } catch (Throwable $error) {
        log_activity(pg_log_lang(array(
            'string' => 'the e-mail about goods sent again for order ({var:1}) could not be sent',
            'vars'   => array(pg_order_log_number($order)),
        )));

        return false;
    }
}
