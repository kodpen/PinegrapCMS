<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a refund sent back through the payment service that took an
 * order's payment, as the action "refund" of the order kind, beside the other
 * moves of an order's money (change_order_money.php). It runs what "Refund"
 * on the order screen runs (includes/fn/order_refund.php) and sends only the
 * amount its card showed: what can still be refunded is worked out again
 * under the lock every refund of the order takes.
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
 * Whether the refund goes as it stands. Pure but for the texts.
 *
 * @param array $order  orders row
 * @param array $facts  ws_order_refund_facts()
 * @param array $values the change's fields: amount, left
 * @return array why, key, run, made as ws_order_document_plan()
 */
function ws_order_refund_plan($order, $facts, $values)
{
    $no = function ($why) {
        return array('why' => (string) $why, 'key' => '', 'run' => '', 'made' => null);
    };

    // Without the attempts' table an unclear answer would be forgotten, and
    // the next press would send the money again.
    if (!$facts['ready']) {
        return $no(lang('This refund is made on the order\'s own screen.'));
    }

    // What no amount changes: a cancelled order, a service without keys, a
    // refund nobody knows the end of.
    if (in_array($facts['code'], array('not_found', 'order_cancelled', 'order_incomplete', 'refund_unavailable', 'refund_unclear'), true)) {
        return $no($facts['error']);
    }

    if (isset($values['left']) && ((int) $values['left'] !== $facts['left'])) {
        return $no(lang(array('string' => '{var:1} can be refunded of this order now, not the amount this change was made for, so nothing was sent. Propose it again.', 'vars' => array(ws_order_money_out($order, max(0, $facts['left']))))));
    }

    if ($facts['left'] <= 0) {
        if (($facts['paid_back'] ?? 0) > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php');

            return $no(pg_order_refund_paid_back_text($order, $facts));
        }

        return $no(lang('There is nothing left to refund on this order.'));
    }

    if ($facts['by_lines'] && isset($values['amount']) && ((int) $values['amount'] !== $facts['cents'])) {
        return $no(lang(array('string' => 'With the ERP on, a part of an order is refunded by its lines, on the order\'s own screen. From here only everything that is left goes back, {var:1}. Nothing was sent.', 'vars' => array(ws_order_money_out($order, $facts['cents'])))));
    }

    if ($facts['code'] === 'money_elsewhere') {
        return $no($facts['error'] . ' ' . lang('Nothing was sent. Refund it on the order\'s own screen, which asks you to confirm.'));
    }

    return ($facts['code'] !== '') ? $no($facts['error']) : array('why' => '', 'key' => '', 'run' => 'refund', 'made' => null);
}

/**
 * What the order's refund would be asked with, as the order screen asks it:
 * an amount, or, where that screen chooses lines, every line that is left.
 *
 * @param array $viewer id, role, erp
 * @param array $order  orders row
 * @param array $values
 * @return array for pg_order_refund_plan()
 */
function ws_order_refund_ask($viewer, $order, $values)
{
    $user = array('id' => (int) ($viewer['id'] ?? 0), 'role' => (int) ($viewer['role'] ?? 3), 'manage_erp' => !empty($viewer['erp']));
    $source = pg_order_refund_lines_needed($user) ? pg_order_refund_source((int) $order['id'], $user) : null;
    $lines = array();

    foreach (is_array($source) ? $source['lines'] : array() as $line) {
        if ((float) $line['remaining_qty'] > 0.00001) {
            $lines[(int) $line['id']] = $line['remaining_qty'];
        }
    }

    $ask = array('user' => $user, 'refunded_was' => (int) round((float) ($order['refunded_amount'] ?? 0)), 'source' => 'order');

    return $lines
        ? array('quantities' => $lines) + $ask
        : array('cents' => isset($values['amount']) ? (int) $values['amount'] : ws_order_refund_left($order)) + $ask;
}

/**
 * What the payment service can still give back of an order.
 *
 * @param array $order orders row
 * @return int minor units
 */
function ws_order_refund_left($order)
{
    return pg_order_refund_remaining($order);
}

/**
 * What ws_order_refund_plan() asks beside the order's row.
 *
 * @param array $viewer
 * @param array $order  orders row
 * @param array $values
 * @return array ready, left, paid_back (of pg_order_refund_open()), cents, code and error (pg_order_refund_plan()),
 *               by_lines, whole (pg_order_refund_cancels()), cards (gift
 *               cards or store credit paid a part that is not back), service,
 *               ask
 */
function ws_order_refund_facts($viewer, $order, $values)
{
    $ask = ws_order_refund_ask($viewer, $order, $values);
    $plan = pg_order_refund_plan((int) $order['id'], $ask);

    return array(
        'ready'    => pg_refund_attempts_ready(),
        'left'     => (int) $plan['remaining'],
        'paid_back' => (int) ($plan['paid_back'] ?? 0),
        'cents'    => (int) $plan['cents'],
        'code'     => $plan['ok'] ? '' : (string) $plan['code'],
        'error'    => (string) $plan['error'],
        'by_lines' => isset($ask['quantities']),
        'whole'    => !empty($plan['cancels']),
        'cards'    => pg_order_gift_card_owed((int) $order['id']) > 0,
        'service'  => ($plan['driver'] !== '') ? pg_payment_provider_label($plan['driver']) : '',
        'ask'      => $ask,
    );
}

/**
 * What a person has to know before the press: where the money goes, what the
 * whole amount does to the order, the mail, and that it does not come back.
 *
 * @param array $viewer
 * @param array $read   ws_order_money_read() of "refund"
 * @return string plain text, '' when nothing would be sent
 */
function ws_order_refund_warning($viewer, $read, $values)
{
    if ($read['run'] === '') {
        return '';
    }

    $id = (int) $read['state']['order']['id'];
    $texts = array(lang(array('string' => '{var:1} is sent back through {var:2}, which took the payment.', 'vars' => array(ws_order_money_out($read['state']['order'], $read['facts']['cents']), $read['facts']['service']))));

    if ($read['facts']['paid_back'] > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php');
        $texts[] = pg_order_refund_paid_back_text($read['state']['order'], $read['facts'], false);
    }

    if ($read['facts']['whole']) {
        $texts[] = $read['facts']['cards']
            ? lang('The order is cancelled too, with the lines gift cards or store credit paid for. What they paid is then still to be returned.')
            : lang('The full amount goes back, so the order is cancelled too.');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_state_warning.php');
        $texts = array_merge($texts, ws_order_cancel_subscriptions_texts($viewer, $id));
        $texts[] = ws_order_booking_warning($viewer, $id, $values);
    } elseif (!$read['facts']['by_lines']) {
        $texts[] = pg_order_refund_amount_text($id);
    }

    foreach (pg_order_refund_cards_spent_texts($id) as $spent) {
        $texts[] = lang($spent);
    }

    $texts[] = ws_order_refund_mails($read['state']['order']) ? lang('The buyer is told by e-mail.') : '';
    $texts[] = ws_order_document_way_back('refund');

    return implode(' ', array_filter($texts, 'strlen'));
}

/**
 * Whether the refund mails the buyer.
 *
 * @param array $order orders row
 * @return bool
 */
function ws_order_refund_mails($order)
{
    return pg_order_refund_mail_refusal($order, pg_order_mail_address((int) $order['id'])) === '';
}

/**
 * Sends the refund and does what follows it, as "Confirm Refund" does. What
 * is left is read again under the refund lock, which stays held until the
 * service has answered, so no other refund comes in between.
 *
 * @param array $viewer
 * @param int   $order_id
 * @param array $values amount, left, cancel_booking
 * @return array ok, error, made, told
 */
function ws_order_refund_write($viewer, $order_id, $values)
{
    if (!isset($values['amount'], $values['left'])) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    $locks = array(pg_payment_refund_lock_name((int) $order_id));

    if (!pg_payment_refund_locks_take($locks, 0)) {
        return array('ok' => false, 'error' => lang('A refund is already being sent for this order. Wait for its answer before sending another.'));
    }

    $mail = pg_order_refund_mail_asked('1', '');
    $booking = array_key_exists('cancel_booking', $values) ? (bool) $values['cancel_booking'] : null;

    try {
        $read = ws_order_money_read('refund', $order_id, $values, $viewer);

        if ($read['why'] !== '') {
            return array('ok' => false, 'error' => $read['why']);
        }

        $before = pg_audit_fetch('orders', (int) $order_id);
        $done = pg_order_refund_send((int) $order_id, array('cents' => (int) $values['amount'], 'mail' => $mail, 'cancel_booking' => $booking) + $read['facts']['ask']);
    } finally {
        pg_payment_refund_locks_release($locks);
    }

    if (!$done['ok']) {
        return array('ok' => false, 'error' => ws_order_refund_failed_text($done));
    }

    return array('ok' => true, 'error' => '', 'made' => null)
        + ws_change_said_told(ws_order_refund_told($done, pg_order_refund_follow($done, $mail, (int) $viewer['id'], $before, '', $booking), (int) $order_id, !empty($viewer['erp_readonly'])));
}

/**
 * What is said of a refund that did not end as asked: that no money went, or,
 * where nobody knows it, that some may have and where it is found out. The
 * service's own words come last: the card keeps the first 255 characters.
 *
 * @param array $done pg_order_refund_send(), not ok
 * @return string
 */
function ws_order_refund_failed_text($done)
{
    if ($done['code'] === 'refused') {
        // The words of a cancelled order whose money did not go back.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money_left.php');

        return implode(' ', ws_order_money_left($done['order'], array('refund_status' => 'failed', 'payment_by_hand' => true, 'amount' => (int) $done['cents'], 'refund_refusal' => (string) $done['error']))['lines']);
    }

    if ($done['code'] !== 'unclear') {
        return (string) $done['error'];
    }

    return trim(lang(array(
        'string' => 'The money may have been sent all the same. {var:1} through {var:2} is not sent again, and no other refund of this order is, until it is known: open the order, where the refund waits to be asked about or settled.',
        'vars'   => array(pg_order_money($done['order'], (int) $done['cents']), pg_payment_provider_label((string) $done['driver'])))) . ' ' . $done['error']);
}

/**
 * What is said of a refund that was sent, with the kinds of record it names.
 *
 * @param array $done     pg_order_refund_send(), ok
 * @param array $followed pg_order_refund_follow()
 * @param int   $order_id
 * @param bool  $readonly whoever applied it reads the ERP and issues nothing
 * @return array[] kinds, sentences (ws_change_said_told())
 */
function ws_order_refund_told($done, $followed, $order_id, $readonly = false)
{
    $cancelled = is_array($followed['cancelled']) ? $followed['cancelled'] : array();
    $order = array('order' => (int) $order_id);
    $more = array();
    $told = array(lang(array('string' => '{var:1} was sent back through {var:2}.', 'vars' => array(pg_order_money($done['order'], (int) $done['cents']), pg_payment_provider_label((string) $done['driver'])))));

    $short = pg_order_refund_short_text($done);

    if ($short !== '') {
        $told[] = $short;
    }

    if (is_array($followed['told'])) {
        $told[] = $followed['told']['mailed'] ? lang('The buyer was told by e-mail.') : pg_order_refund_told_failure($followed['told']);
    }

    // Another cancellation or a restore did not end in time.
    if (($cancelled['status'] ?? '') === 'busy') {
        $told[] = lang('The refund was made, but the order was not cancelled.') . ' ' . $cancelled['message'];
    } elseif (($cancelled['status'] ?? '') === 'success') {
        $told[] = lang('The order was cancelled.');
        // The gift card and store credit part goes back by hand.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_parts.php');
        $row = (array) db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

        if ($row && (pg_order_cancel_refund_owed($row)['gift_card'] > 0)) {
            foreach (pg_order_cancel_parts_lines(pg_order_cancel_parts_of($row), function ($cents) use ($row) {
                return ws_order_money_out($row, $cents);
            }, false) as $line) {
                $told[] = lang($line);
            }
        }
    }

    if ((int) ($cancelled['stock_put_back'] ?? 0) + (int) ($done['stock_put_back'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');
        $more[] = array($order + array('product' => 0), array_map('pg_stock_put_back_note_text', pg_stock_put_back_notes($order_id)));
    }

    if ($cancelled) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_group_left.php');

        foreach (pg_order_group_left_notes($order_id) as $note) {
            $more[] = array($order + array('contact_group' => 0), array(pg_order_group_left_text($note['group_name'])));
        }

        foreach (pg_booking_deposit_cancel_notices($cancelled['booking'] ?? null, false) as $notice) {
            $more[] = array($order + array('booking' => (int) $cancelled['booking']['facts']['id']), array($notice['text']));
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');

        foreach (pg_order_subscriptions_cancel_texts($cancelled['subscriptions'] ?? array()) as $subscription) {
            $more[] = array($order + array('subscription' => $subscription['id']), array($subscription['text']));
        }
    }

    // The amount was worked out from the lines of an invoice.
    if (is_array($done['source'] ?? null) && ($done['source']['source'] === 'invoice')) {
        $more[] = array($order + array('invoice' => 0), array($readonly
            ? lang(array('string' => 'The return invoice for {var:1} is not issued here: someone who uses the ERP must issue it after the refund.', 'vars' => array((string) $done['source']['invoice_number'])))
            : lang('Issue the return invoice for the same lines to finish.')));
    }

    return array_merge(array(array($order, $told)), $more);
}
