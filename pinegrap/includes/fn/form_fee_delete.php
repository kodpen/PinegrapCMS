<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The unpaid fee order (forms.order_id) of a submitted form that is deleted:
 * what the question before the delete says of it, how it ends with its
 * record, and what the closing message names. A placed order is cancelled
 * through process_order_cancellation(), an open one goes through
 * delete_order(), since nobody can cancel an open order. An order that is
 * paid, partly paid or being paid is never touched.
 *
 * The order goes as an effect of the delete, whoever may delete the record;
 * its number and address are for people with the order right alone.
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
 * What the delete of a record means for its fee order. Pure but for the
 * limits the payment rules read.
 *
 * @param array $order    the orders row: status, payment_method,
 *                        transaction_id, paid_at, total, refunded_amount,
 *                        gift_card_short, order_date, type
 * @param int   $received what the ERP and gift cards took already, minor units
 * @return string none (it ended already), cancel (placed, unpaid), open (no
 *                payment started), started (sent to a payment service, which
 *                has not told the result), paying (placed, the service has
 *                not settled the payment) or paid (in whole or in part)
 */
function pg_form_fee_delete_kind(array $order, $received)
{
    $status = (string) ($order['status'] ?? '');

    if (in_array($status, array('cancelled', 'canceled'), true)) {
        return 'none';
    }

    if (((int) $received > 0) || ((int) ($order['paid_at'] ?? 0) > 0) || ((int) ($order['refunded_amount'] ?? 0) > 0) || ((int) ($order['gift_card_short'] ?? 0) > 0)) {
        return 'paid';
    }

    if ($status === 'incomplete') {
        return (pg_payment_earlier_driver($order) !== '') ? 'started' : 'open';
    }

    if (!pg_order_awaiting_payment($order)) {
        return 'paid';
    }

    return pg_order_payment_may_pend((string) ($order['payment_method'] ?? ''), (string) ($order['transaction_id'] ?? '')) ? 'paying' : 'cancel';
}

/**
 * The records' fee orders with what a delete means for them; a record
 * without one, or whose order ended already, is left out.
 *
 * @param int[] $form_ids
 * @return array form id => order_id, reference_code (the record's), kind,
 *               order_number ('' for an open one), offline, mails (a cancel
 *               e-mails the customer)
 */
function pg_form_fee_delete_read(array $form_ids)
{
    $form_ids = array_values(array_unique(array_filter(array_map('intval', $form_ids))));

    if (!$form_ids || !pg_form_payment_ready()) {
        return array();
    }

    $held = array();

    foreach (array_chunk($form_ids, 500) as $chunk) {
        foreach ((array) db_items("SELECT id, order_id, reference_code FROM forms WHERE (id IN (" . implode(',', $chunk) . ")) AND (order_id > 0)") as $row) {
            $held[(int) $row['id']] = array('order_id' => (int) $row['order_id'], 'reference_code' => (string) $row['reference_code']);
        }
    }

    $orders = pg_form_fee_delete_orders(array_column($held, 'order_id'));
    $fees = array();

    foreach ($held as $form_id => $fee) {
        if (isset($orders[$fee['order_id']]) && ($orders[$fee['order_id']]['kind'] !== 'none')) {
            $fees[$form_id] = $fee + $orders[$fee['order_id']];
        }
    }

    return $fees;
}

/**
 * pg_form_fee_delete_kind() of orders as they stand now.
 *
 * @param int[] $order_ids
 * @return array order id => kind, order_number, offline, mails
 */
function pg_form_fee_delete_orders(array $order_ids)
{
    $order_ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));
    $orders = array();
    $cancelled = array();

    foreach (array_chunk($order_ids, 500) as $chunk) {
        $rows = (array) db_items(
            "SELECT orders.id, orders.order_number, orders.status, orders.payment_method, orders.transaction_id, orders.total, orders.order_date,
                " . (pg_schema_has('orders', 'paid_at') ? 'orders.paid_at' : '0 AS paid_at') . ",
                " . (pg_schema_has('orders', 'refunded_amount') ? 'orders.refunded_amount' : '0 AS refunded_amount') . ",
                " . (pg_schema_has('orders', 'type') ? 'orders.type' : "'' AS type") . ",
                " . pg_order_gift_card_short_select_sql('orders', pg_order_gift_card_short_ready()) . ",
                " . pg_order_gift_card_came_sql('orders.id', pg_schema_has('order_refunds', 'refund_type')) . (pg_order_erp_received_ready() ? ' + ' . pg_order_erp_received_amount_sql() : '') . " AS received
            FROM orders
            WHERE orders.id IN (" . implode(',', $chunk) . ")");

        foreach ($rows as $row) {
            $kind = pg_form_fee_delete_kind($row, (int) $row['received']);
            $number = (string) $row['order_number'];
            $orders[(int) $row['id']] = array(
                'kind'         => $kind,
                'order_number' => ($number === '0') ? '' : $number,
                'offline'      => ((string) $row['payment_method'] === 'Offline Payment'),
                'mails'        => false,
            );

            if (($kind === 'cancel') && pg_order_cancellation_mails_customer($row)) {
                $cancelled[] = (int) $row['id'];
            }
        }
    }

    if ($cancelled && pg_order_cancellation_mail_on()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

        foreach (pg_order_mail_addresses($cancelled) as $order_id => $address) {
            $orders[$order_id]['mails'] = ($address !== '');
        }
    }

    return $orders;
}

/**
 * What the question before a delete says of the records' fee orders, and its
 * switch, drawn only when the cancel would e-mail a customer. In a delete of
 * several, an order whose payment was started stays: no service is asked once
 * for each of hundreds of records. Pure.
 *
 * @param array $fees       pg_form_fee_delete_read()
 * @param bool  $many       the question is about several records
 * @param bool  $may_orders the viewer has the order right: numbers are named
 * @return array text ('' for nothing to say), check (null, or the switch:
 *               label, on and off, its line while it is on and off)
 */
function pg_form_fee_delete_question(array $fees, $many, $may_orders)
{
    $goes = $stays = $offline = $mails = 0;

    foreach ($fees as $fee) {
        if (in_array($fee['kind'], $many ? array('cancel', 'open') : array('cancel', 'open', 'started'), true)) {
            $goes++;
            $offline += (($fee['kind'] === 'cancel') && $fee['offline']) ? 1 : 0;
            $mails += $fee['mails'] ? 1 : 0;
        } else {
            $stays++;
        }
    }

    $check = ($mails > 0) ? array(
        'label' => lang('Tell the customer by e-mail'),
        'on'    => $many ? lang(array('string' => 'E-mails to customers: {var:1}.', 'vars' => array(pg_format_number($mails, 0)))) : lang('The customer gets an e-mail.'),
        'off'   => lang('No e-mail is sent.'),
    ) : null;

    if ($many) {
        $text = array();

        if ($goes > 0) {
            $text[] = lang(array('string' => 'Unpaid fee orders cancelled with them: {var:1}.', 'vars' => array(pg_format_number($goes, 0))));
        }

        if ($offline > 0) {
            $text[] = lang(array('string' => 'Of these, {var:1} wait for an offline payment: the money may already be on its way.', 'vars' => array(pg_format_number($offline, 0))));
        }

        if ($stays > 0) {
            $text[] = lang(array('string' => 'Fee orders that stay, paid or being paid: {var:1}.', 'vars' => array(pg_format_number($stays, 0))));
        }

        return array('text' => implode(' ', $text), 'check' => $check);
    }

    $fee = reset($fees);

    if (!$fee) {
        return array('text' => '', 'check' => null);
    }

    if ($goes > 0) {
        $text = lang('Its unpaid fee order is cancelled with it.');

        if ($offline > 0) {
            $text .= ' ' . lang('It waits for an offline payment: the money may already be on its way.');
        } elseif (($fee['kind'] === 'started') && $may_orders) {
            $text .= ' ' . lang('Its payment was started, so the payment service is asked first: if the money was taken, the order stays.');
        }

        return array('text' => $text, 'check' => $check);
    }

    if (!$may_orders || ($fee['order_number'] === '')) {
        $text = lang('Its fee order stays: it is paid or being paid.');
    } elseif ($fee['kind'] === 'paid') {
        $text = lang(array('string' => 'Its fee order #{var:1} stays: it is paid, in whole or in part.', 'vars' => array($fee['order_number'])));
    } else {
        $text = lang(array('string' => 'Its fee order #{var:1} stays: its payment is on its way.', 'vars' => array($fee['order_number'])));
    }

    return array('text' => $text, 'check' => null);
}

/**
 * The attributes that give a delete button the question's switch
 * (pgConfirmClick()): on at first, as a cancel e-mails the customer.
 *
 * @param string $question the whole question, without the switch's line
 * @param array|null $check pg_form_fee_delete_question()'s
 * @return string the data-confirm-* attributes
 */
function pg_form_fee_delete_confirm($question, $check)
{
    if ($check === null) {
        return 'data-confirm-content="' . h($question) . '"';
    }

    return 'data-confirm-content="' . h($question . ' ' . $check['off']) . '" data-confirm-check-name="tell_customer" data-confirm-check-on'
        . ' data-confirm-check-label="' . h($check['label']) . '" data-confirm-check-content="' . h($question . ' ' . $check['on']) . '"';
}

/**
 * Ends the fee orders of records that were just deleted. Each result is kept
 * for the door's closing message (pg_form_fee_delete_results()).
 *
 * @param array $fees pg_form_fee_delete_read(), read while the records were
 *                    there
 * @param array $ask  mail (bool|null: whether a cancel e-mails the customer,
 *                    null as the cancel does by itself; left out: no),
 *                    service (bool: a payment service may be asked about a
 *                    started payment; left out: that order stays),
 *                    by_customer (bool: the sender's own delete), user_id
 *                    (left out: the person signed in), of_form (the id of a
 *                    record that is there and may still name the order: its
 *                    sender leaves it), reason (closure: the cancel's words)
 * @return void
 */
function pg_form_fee_delete_apply(array $fees, array $ask = array())
{
    foreach ($fees as $fee) {
        try {
            $result = pg_form_fee_delete_one((int) $fee['order_id'], (string) $fee['reference_code'], $ask);
        } catch (\Throwable $thrown) {
            log_activity(pg_log_lang(array('string' => 'The fee order {var:1} of the deleted submitted form {var:2} was left as it is: {var:3}', 'vars' => array((int) $fee['order_id'], (string) $fee['reference_code'], $thrown->getMessage()))));
            $result = array('order_id' => (int) $fee['order_id'], 'order_number' => (string) $fee['order_number'], 'outcome' => 'failed', 'note' => '');
        }

        if ($result !== null) {
            pg_form_fee_delete_results($result);
        }
    }
}

/**
 * Keeps one result, or gives the results kept so far and forgets them. The
 * rows deleted with a record are among them.
 *
 * @param array|null $result null to take them
 * @return array list of order_id, order_number, outcome (cancelled, deleted,
 *               paid, paying or failed), note
 */
function pg_form_fee_delete_results($result = null)
{
    static $results = array();

    if ($result !== null) {
        $results[] = $result;

        return $results;
    }

    $taken = $results;
    $results = array();

    return $taken;
}

/**
 * Ends one fee order whose record is gone, or is let go by $ask['of_form']. The order is read again under the
 * cancel's lock, an open one also under the lock a payment holds, so an order
 * paid meanwhile is left.
 *
 * @param int    $order_id
 * @param string $reference_code the record's
 * @param array  $ask            pg_form_fee_delete_apply()
 * @return array|null pg_form_fee_delete_results(); null when nothing is left
 *                    to end, or another record names the order
 */
function pg_form_fee_delete_one($order_id, $reference_code, array $ask)
{
    $of_form = (int) ($ask['of_form'] ?? 0);

    if ((int) db_value("SELECT COUNT(*) FROM forms WHERE (order_id = '" . (int) $order_id . "')" . (($of_form > 0) ? " AND (id <> '" . $of_form . "')" : '')) > 0) {
        return null;
    }

    $paying = false;
    $locked = pg_order_cancel_lock($order_id);

    try {
        $order = $locked ? (pg_form_fee_delete_orders(array($order_id))[$order_id] ?? null) : array('kind' => 'failed', 'order_number' => '');

        if (($order !== null) && in_array($order['kind'], array('open', 'started'), true)) {
            $paying = pg_payment_order_lock($order_id, empty($ask['service']) ? 0 : 20);
            $order = $paying ? (pg_form_fee_delete_orders(array($order_id))[$order_id] ?? null) : array('kind' => 'paying') + $order;
        }

        if (($order === null) || ($order['kind'] === 'none')) {
            return null;
        }

        $result = array('order_id' => $order_id, 'order_number' => $order['order_number'], 'outcome' => $order['kind'], 'note' => '');

        if ($order['kind'] === 'cancel') {
            $result['outcome'] = pg_form_fee_delete_cancel($order_id, $reference_code, $ask);
        } elseif (($order['kind'] === 'open') || (($order['kind'] === 'started') && !empty($ask['service']))) {
            require_once(PG_FUNCTIONS_DIR . '/delete_order.php');
            $deleted = delete_order(array('order' => array('id' => $order_id)));

            if (($deleted['status'] ?? '') === 'success') {
                $result['outcome'] = 'deleted';
                $result['note'] = (string) $deleted['payment_note'];
                log_activity(($of_form > 0)
                    ? pg_log_lang(array('string' => 'The open fee order {var:1} was deleted when the account that sent its submitted form {var:2} was taken off it.', 'vars' => array($order_id, $reference_code)))
                    : pg_log_lang(array('string' => 'The open fee order {var:1} was deleted with its submitted form {var:2}.', 'vars' => array($order_id, $reference_code))));
            } else {
                $result['outcome'] = !empty($deleted['paid']) ? 'paid' : (!empty($deleted['busy']) ? 'paying' : 'failed');
                $result['order_number'] = pg_form_fee_delete_orders(array($order_id))[$order_id]['order_number'] ?? '';
            }
        } elseif ($order['kind'] === 'started') {
            $result['outcome'] = 'paying';
        }

        if ($result['outcome'] === '') {
            return null;
        }

        // What became of its record stands on the order that stays: staff
        // read it there, and a payment still to come is told by it
        // (pg_form_fee_record_gone()).
        if (($of_form <= 0) && ($result['outcome'] !== 'cancelled') && ($result['outcome'] !== 'deleted')) {
            pg_audit('record_deleted', 'order', $order_id, array(), array('submitted_form' => $reference_code),
                ($result['order_number'] !== '') ? $result['order_number'] : (string) db_value("SELECT reference_code FROM orders WHERE id = '" . (int) $order_id . "'"));
        }

        return $result;
    } finally {
        if ($paying) {
            pg_payment_order_unlock($order_id);
        }

        if ($locked) {
            pg_order_cancel_unlock($order_id);
        }
    }
}

/**
 * Cancels a placed unpaid fee order as staff cancel one, with a reason that
 * names the record's code in the reader's language.
 *
 * @param int    $order_id
 * @param string $reference_code
 * @param array  $ask pg_form_fee_delete_apply()
 * @return string cancelled, paid (its payment was recorded meanwhile),
 *                failed, or '' when it was cancelled already
 */
function pg_form_fee_delete_cancel($order_id, $reference_code, array $ask)
{
    $before = pg_audit_fetch('orders', $order_id);
    $reason = $ask['reason'] ?? function () use ($reference_code) {
        return lang(array('string' => 'The submitted form {var:1} was deleted.', 'vars' => array($reference_code)));
    };

    // No refund is tried: nothing was taken.
    $done = process_order_cancellation($order_id, $reason, empty($ask['by_customer']),
        (int) ($ask['user_id'] ?? (defined('USER_ID') ? USER_ID : 0)), false, null, null, null, null,
        array('mail' => array_key_exists('mail', $ask) ? $ask['mail'] : false, 'unpaid_only' => true, 'fee_record_deleted' => true));

    if ($done['status'] === 'success') {
        pg_audit_record('cancel', 'orders', $order_id, $before);

        return 'cancelled';
    }

    if (($done['status'] === 'already') || ($done['status'] === 'not_found')) {
        return '';
    }

    return ($done['status'] === 'paid') ? 'paid' : 'failed';
}

/**
 * How many orders the closing message links by number; the audit trail lists
 * them all.
 *
 * @return int
 */
function pg_form_fee_delete_named_limit()
{
    return 50;
}

/**
 * What the closing message says of the fee orders. Those that stay with a
 * payment under way, or that could not be ended, are named to whoever has the
 * order right, each with a link; of several paid ones the count is enough.
 *
 * @param array $results    pg_form_fee_delete_results()
 * @param bool  $many       several records were deleted
 * @param bool  $may_orders the viewer has the order right
 * @return array list of warning (bool), html
 */
function pg_form_fee_delete_notices(array $results, $many, $may_orders)
{
    $groups = array('ended' => array(), 'paid' => array(), 'paying' => array(), 'failed' => array());
    $notices = array();

    foreach ($results as $result) {
        $groups[in_array($result['outcome'], array('cancelled', 'deleted'), true) ? 'ended' : $result['outcome']][] = $result;
    }

    $counts = array_map(function ($orders) {
        return array(pg_format_number(count($orders), 0));
    }, $groups);
    $words = array(
        'ended' => $many ? lang(array('string' => 'Unpaid fee orders cancelled with them: {var:1}.', 'vars' => $counts['ended'])) : lang('Its unpaid fee order was cancelled with it.'),
        'paid' => $many ? lang(array('string' => 'Fee orders that stay because they are paid: {var:1}.', 'vars' => $counts['paid'])) : lang('Its fee order stays, because it is paid.'),
        'paying' => $many ? lang(array('string' => 'Fee orders that stay because their payment was started: {var:1}.', 'vars' => $counts['paying'])) : lang('Its fee order stays, because its payment was started.'),
        'failed' => $many ? lang(array('string' => 'Fee orders that could not be cancelled: {var:1}.', 'vars' => $counts['failed'])) : lang('Its fee order could not be cancelled.'),
    );

    foreach ($groups as $group => $orders) {
        if (!$orders) {
            continue;
        }

        $html = h($words[$group]);

        if ($may_orders && ($group !== 'ended') && (!$many || ($group !== 'paid'))) {
            $links = array();

            foreach (array_slice($orders, 0, pg_form_fee_delete_named_limit()) as $order) {
                $links[] = '<a href="view_order.php?id=' . (int) $order['order_id'] . '">' . (($order['order_number'] !== '') ? '#' . h($order['order_number']) : h(lang(array('string' => 'Incomplete order {var:1}', 'vars' => array((int) $order['order_id']))))) . '</a>';
            }

            $html .= ' ' . implode(', ', $links);

            if ((count($orders) > count($links)) && defined('USER_ROLE') && ((int) USER_ROLE < 3)) {
                $html .= ', <a href="view_audit_log.php?type=order&amp;action=record_deleted">' . h(lang('Show them all in the audit trail')) . '</a>';
            }
        }

        $notices[] = array('warning' => ($group === 'paying') || ($group === 'failed'), 'html' => $html);
    }

    // What is not known of a payment, in words that name the order.
    foreach ($results as $result) {
        if ($may_orders && ($result['note'] !== '')) {
            $notices[] = array('warning' => true, 'html' => h($result['note']));
        }
    }

    return $notices;
}

/**
 * What the sender reads on the page after deleting their own record.
 *
 * @param array $results pg_form_fee_delete_results()
 * @return string plain text, '' for nothing to say
 */
function pg_form_fee_delete_sender_text(array $results)
{
    if (!$results) {
        return '';
    }

    foreach ($results as $result) {
        if (!in_array($result['outcome'], array('cancelled', 'deleted'), true)) {
            return lang('Its payment was made or is on its way, so its order stays. Please contact us about it.');
        }
    }

    return lang('Its unpaid order was cancelled with it, so there is nothing left to pay.');
}

/**
 * A fee order as the external API names it.
 *
 * @param array|null $fee    a result, or a pg_form_fee_delete_read() entry
 *                           before the delete (kind instead of outcome)
 * @param bool       $may_id the key may read orders
 * @return array|null id (null without the right), outcome
 */
function pg_form_fee_delete_api($fee, $may_id)
{
    if (!$fee) {
        return null;
    }

    $kinds = array('cancel' => 'cancelled', 'open' => 'deleted', 'started' => 'paying');
    $outcome = (string) ($fee['outcome'] ?? $fee['kind']);

    return array('id' => $may_id ? (int) $fee['order_id'] : null, 'outcome' => $kinds[$outcome] ?? $outcome);
}

/**
 * Whether an order is the fee of a submitted form that was deleted while its
 * payment ran: the order says so in its audit line, and no record names it.
 *
 * @param int $order_id
 * @return bool
 */
function pg_form_fee_record_gone($order_id)
{
    $order_id = (int) $order_id;

    return ($order_id > 0) && pg_form_payment_ready() && pg_audit_ready()
        && ((int) db_value("SELECT COUNT(*) FROM audit_log WHERE (entity_type = 'order') AND (entity_id = '" . $order_id . "') AND (action = 'record_deleted')") > 0)
        && ((int) db_value("SELECT COUNT(*) FROM forms WHERE order_id = '" . $order_id . "'") === 0);
}
