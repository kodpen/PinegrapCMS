<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the shop does with a statement of withdrawal
 * (includes/fn/withdrawals.php): who is told of it, what staff answer and
 * what reminds them.
 *
 *   pg_withdrawal_tell_staff()       the bell, the mail and the activity log,
 *                                    for whoever wrote a statement
 *   pg_withdrawal_standing()         what its order allows now
 *   pg_withdrawal_open_return()      a return of one delivery, approved
 *   pg_withdrawal_mark_handled()     answered some other way, with a note
 *   pg_withdrawal_refuse()           refused, the buyer is mailed why
 *   pg_withdrawals_order_cancelled() the cancellation of the order answers it
 *   pg_withdrawals_remind()          the general job: the bell at 3 and at 10
 *                                    days
 *
 * No move changes money or stock itself: a return and a cancellation go the
 * ways they always go. Whoever calls a move has checked the person's commerce
 * rights. Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_receipt.php');

/* ---------------------------------------------------------------------------
   Telling the shop
   --------------------------------------------------------------------------- */

/**
 * Tells the shop of a statement just written. For whoever called
 * pg_withdrawal_create(), and not for one that is repeated.
 *
 * @param int $id
 * @return void
 */
function pg_withdrawal_tell_staff($id)
{
    $statement = pg_withdrawal_load($id);
    $order = $statement ? pg_withdrawal_order($statement['order_id']) : null;

    if (!$order) {
        return;
    }

    // One recorded over the API has its own line, which names the application.
    if ((string) $statement['source'] !== 'api') {
        log_activity(pg_log_lang(array('string' => 'A buyer stated a withdrawal from order {var:1} online (statement {var:2}).', 'vars' => array($order['order_number'], (int) $id))));
    }

    pg_withdrawal_announce('order.withdrawal.received', $statement, $order['order_number']);
    pg_withdrawal_notify($statement, $order['order_number'], 'stated');
    pg_withdrawal_mail_staff($statement, $order);
}

/**
 * Tells the webhooks and the Workspace about a statement. The payload names
 * no person: who made it is read with GET /withdrawals/{id}, by a key that may
 * read orders.
 *
 * @param string $event     order.withdrawal.received, .handled or .refused
 * @param array  $statement pg_withdrawal_load()
 * @param string $number    the order's number
 * @return void
 */
function pg_withdrawal_announce($event, array $statement, $number)
{
    if (function_exists('pg_announce')) {
        pg_announce($event, pg_withdrawal_event_payload($statement, $number));
    }
}

/**
 * The payload of the order.withdrawal.* events. Pure but for the shop's
 * country, whose law sets the day the money is due.
 *
 * @param array  $statement pg_withdrawal_load()
 * @param string $number    the order's number
 * @return array id is the order's, as in every order.* event
 */
function pg_withdrawal_event_payload(array $statement, $number)
{
    $items = array();

    foreach ($statement['lines'] as $id => $quantity) {
        $items[] = array('order_item_id' => (int) $id, 'quantity' => (int) $quantity);
    }

    return array(
        'id'            => (int) $statement['order_id'],
        'order_number'  => (string) $number,
        'withdrawal_id' => (int) $statement['id'],
        'status'        => (string) $statement['status'],
        'source'        => (string) $statement['source'],
        'whole'         => (int) $statement['whole'] === 1,
        'items'         => $items,
        'submitted_at'  => gmdate('Y-m-d\TH:i:s\Z', (int) $statement['submitted_at']),
        'refund_due_by' => pg_withdrawal_money_due($statement['submitted_at']),
    );
}

/**
 * The bell's line of a statement.
 *
 * @param array  $statement id, order_id
 * @param string $number    the order's number
 * @param string $event     stated, waits_3 or waits_10
 * @return int|false the notification's id
 */
function pg_withdrawal_notify(array $statement, $number, $event)
{
    return create_notification(array(
        'action'      => 'order_withdrawal',
        'type'        => 'info',
        'title'       => (string) $number,
        'order_id'    => (int) $statement['order_id'],
        'form_id'     => (int) $statement['id'],
        'order_total' => $event,
    ));
}

/**
 * The mail to the shop's order address, or to the site's own when it has
 * none.
 *
 * @param array $statement pg_withdrawal_load()
 * @param array $order     pg_withdrawal_order()
 * @return bool handed over
 */
function pg_withdrawal_mail_staff(array $statement, array $order)
{
    $site = defined('EMAIL_ADDRESS') ? (string) EMAIL_ADDRESS : '';
    $to = (defined('ECOMMERCE_EMAIL_ADDRESS') && ((string) ECOMMERCE_EMAIL_ADDRESS !== '')) ? (string) ECOMMERCE_EMAIL_ADDRESS : $site;

    if (($site === '') || ($to === '')) {
        return false;
    }

    $from = (defined('ORGANIZATION_NAME') && ((string) ORGANIZATION_NAME !== '')) ? (string) ORGANIZATION_NAME : HOSTNAME_SETTING;
    $mail = pg_staff_lang(function () use ($statement, $order, $from) {
        $rows = '';
        $lines = pg_withdrawal_lines_text($statement['lines'], pg_withdrawal_line_names(array_keys($statement['lines']), true));

        foreach (pg_withdrawal_receipt_rows($statement, $order['order_number'], $lines, pg_withdrawal_time_text($statement['submitted_at'])) as $label => $texts) {
            $rows .= '<p style="margin:0 0 12px;"><strong>' . h($label) . '</strong><br>' . implode('<br>', array_map('h', $texts)) . '</p>';
        }

        $url = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/view_withdrawal.php?id=' . (int) $statement['id'];

        return array(
            'subject' => lang(array('string' => 'Withdrawal from order #{var:1}', 'vars' => array($order['order_number']))),
            'body' => pg_withdrawal_mail_html(lang('A buyer withdrew from an order'),
                $rows
                . '<p style="margin:0 0 12px;">' . h(lang(array('string' => 'What the buyer paid is due back by {var:1}. Nothing was cancelled or refunded by itself.', 'vars' => array(pg_return_day_text(pg_withdrawal_money_due($statement['submitted_at'])))))) . '</p>'
                . '<p style="margin:0 0 12px;"><a href="' . h($url) . '">' . h(lang('Open the statement')) . '</a></p>', $from),
        );
    });

    return (bool) email(array(
        'to' => $to,
        'from_name' => $from,
        'from_email_address' => $site,
        'subject' => $mail['subject'],
        'format' => 'html',
        'body' => $mail['body'],
        'type' => 'system',
        'source' => 'order:' . (int) $order['id'],
        'queue' => true,
    ));
}

/**
 * The day the buyer's money is due: 14 days after the statement. It may wait
 * until the goods are back or proven sent (Directive 2011/83/EU, art. 13).
 * Pure.
 *
 * @param int $submitted_at
 * @return string Y-m-d
 */
function pg_withdrawal_money_due($submitted_at)
{
    return pg_return_add_days(date('Y-m-d', (int) $submitted_at), PG_RETURN_REFUND_DAYS);
}

/**
 * The day the money of these statements is due while it is not paid, read
 * once for all of them: a statement's own while it waits for an answer, then
 * that of the returns opened from it (pg_return_refund_due()), the earliest
 * of those whose goods are back or sent.
 *
 * @param array[] $statements order_withdrawals rows
 * @return array statement id => day (Y-m-d, '' where nothing is due) and waits
 *               (bool: it may wait for the goods)
 */
function pg_withdrawals_money_due(array $statements)
{
    $dues = array();
    $stated = array();

    foreach ($statements as $row) {
        $id = (int) $row['id'];
        $waits = ((string) $row['status'] === 'received');
        $stated[$id] = (int) $row['submitted_at'];
        $dues[$id] = array('day' => $waits ? pg_withdrawal_money_due($row['submitted_at']) : '', 'waits' => $waits);
    }

    // By the order too, which has an index.
    $rows = $stated ? (array) db_items(
        "SELECT order_returns.*, orders.status AS order_status, (orders.total + orders.gift_card_discount) AS order_money
        FROM order_returns
        INNER JOIN orders ON orders.id = order_returns.order_id
        WHERE (order_returns.order_id IN (" . implode(',', array_unique(array_map('intval', array_column($statements, 'order_id')))) . "))
            AND (order_returns.withdrawal_id IN (" . implode(',', array_keys($stated)) . "))
            AND (order_returns.status IN ('requested', 'approved', 'shipped', 'received'))") : array();

    foreach (pg_return_rows_exchanged(pg_return_rows_waived($rows)) as $row) {
        $id = (int) $row['withdrawal_id'];
        $row['stated_at'] = $stated[$id];
        $day = pg_return_refund_due($row, (string) $row['order_status'], $row['order_money']);
        $waits = pg_return_refund_waits($row);

        if (($day !== '') && (($dues[$id]['day'] === '') || ($dues[$id]['waits'] && !$waits) || (!$waits && ($day < $dues[$id]['day'])))) {
            $dues[$id] = array('day' => $day, 'waits' => $waits);
        }
    }

    return $dues;
}

/* ---------------------------------------------------------------------------
   What the order allows
   --------------------------------------------------------------------------- */

/**
 * What staff can do with a statement, from its order as it is now.
 *
 * @param array $statement pg_withdrawal_load()
 * @return array order_status ('' for an order that is gone), returns (the
 *               ids of the returns opened from it), deliveries (ship_to_id =>
 *               name, sent (bool: goods left for it), lines (order line id =>
 *               name, quantity: the pieces a return can take now), stated
 *               (the pieces of it no return took yet), unsent (order line id
 *               => those of them that never left, though other goods of the
 *               address did)), waits_for_payment
 *               (pieces sent to no address, of an order that is not paid),
 *               cancel (bool: nothing left the shop and nothing of the order
 *               stands beside the statement), refuse (bool)
 */
function pg_withdrawal_standing(array $statement)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

    $order_id = (int) $statement['order_id'];
    $status = (string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'");
    $standing = array('order_status' => $status, 'returns' => pg_withdrawal_returns_of_order($order_id)[(int) $statement['id']] ?? array(),
        'deliveries' => array(), 'waits_for_payment' => false, 'cancel' => false, 'refuse' => false);

    if ((string) $statement['status'] !== 'received') {
        return $standing;
    }

    $left = pg_withdrawal_pieces_left($statement['id']);
    // A return that was rejected or closed gave its pieces back.
    $standing['refuse'] = !array_diff_assoc($statement['lines'], $left);

    if (!in_array($status, array('complete', 'exported'), true)) {
        return $standing;
    }

    $ship_tos = array();
    $sent = false;

    foreach ((array) db_items("SELECT id, ship_to_id FROM order_items WHERE (order_id = '" . $order_id . "')" . pg_order_item_active_sql('order_items')) as $row) {
        $ship_tos[(int) $row['ship_to_id']][] = (int) $row['id'];
    }

    foreach ($ship_tos as $ship_to_id => $ids) {
        $state = ($ship_to_id > 0) ? pg_return_delivery_state($order_id, $ship_to_id) : null;
        $goods_left = $state && $state['goods_left'];
        $sent = $sent || $goods_left;
        $stated = array_filter(array_intersect_key($left, array_flip($ids)));

        if (!$stated) {
            continue;
        }

        $lines = array();
        $unsent = array();

        foreach (($goods_left || ($ship_to_id === 0)) ? pg_return_staff_lines($order_id, $ship_to_id, $statement['id']) : array() as $id => $line) {
            if ($line['returnable'] > 0) {
                $lines[$id] = array('name' => $line['name'], 'quantity' => $line['returnable']);
            }

            if ($line['unsent'] > 0) {
                $unsent[$id] = $line['unsent'];
            }
        }

        $standing['deliveries'][$ship_to_id] = array(
            'name'   => $state ? (($state['ship_to']['name'] !== '') ? $state['ship_to']['name'] : $state['ship_to']['ship_to_name']) : '',
            'sent'   => $goods_left,
            'lines'  => $lines,
            'stated' => $stated,
            'unsent' => $unsent,
        );
    }

    $standing['waits_for_payment'] = isset($standing['deliveries'][0]) && !$standing['deliveries'][0]['lines'] && pg_return_undelivered_waiting($order_id);

    // A cancellation takes the whole order, so it is offered only where the
    // buyer keeps nothing of it.
    if (!$sent && !$standing['returns']) {
        $all = pg_withdrawal_order_state($order_id)['lines'];
        $standing['cancel'] = $all && !array_filter(array_column($all, 'left'));
    }

    return $standing;
}

/**
 * Whether the money of a statement that waits for an answer may wait for the
 * goods: not where none of them left the shop. Pure.
 *
 * @param array $standing pg_withdrawal_standing()
 * @return bool
 */
function pg_withdrawal_goods_awaited(array $standing)
{
    foreach ($standing['deliveries'] as $ship_to_id => $delivery) {
        if (($ship_to_id > 0) && $delivery['sent'] && ($delivery['lines'] || !$delivery['unsent'])) {
            return true;
        }
    }

    return false;
}

/* ---------------------------------------------------------------------------
   The moves
   --------------------------------------------------------------------------- */

/**
 * The sentence of a move that was refused.
 *
 * @param string $code
 * @return string
 */
function pg_withdrawal_move_refusal($code)
{
    switch ($code) {
        case 'missing':
            return lang('The statement of withdrawal could not be found.');

        case 'note':
            return lang('Write what was done about it.');

        case 'reason':
            return lang('Write why it is refused: the buyer is mailed it.');

        case 'returned':
            return lang('A return was opened from this statement, so it can no longer be refused.');

        case 'busy':
            return lang('Another request is being saved for this order. Try again in a moment.');
    }

    return lang('This statement was changed in the meantime. Look at it again.');
}

/**
 * Answers a statement under the lock of its order's returns, where it is read
 * again: the buyer's requests and staff's moves of one order wait for each
 * other. The audit line and the activity log follow.
 *
 * @param int      $id
 * @param string   $status  handled or refused
 * @param string   $note    as stored
 * @param int      $user_id
 * @param callable $problem (pg_withdrawal_load()) => a code of
 *                          pg_withdrawal_move_refusal(), '' when it can be
 * @return array ok, code, error, statement (as it is now)
 */
function pg_withdrawal_answer($id, $status, $note, $user_id, callable $problem)
{
    $refuse = function ($code, $statement = null) {
        return array('ok' => false, 'code' => $code, 'error' => pg_withdrawal_move_refusal($code), 'statement' => $statement);
    };
    $before = pg_withdrawal_load($id);

    if (!$before) {
        return $refuse('missing');
    }

    $lock = pg_return_lock_name($before['order_id']);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $refuse('busy', $before);
    }

    try {
        $before = pg_withdrawal_load($id);
        $code = !$before ? 'missing' : (((string) $before['status'] !== 'received') ? 'changed' : $problem($before));

        if ($code !== '') {
            return $refuse($code, $before);
        }

        if (!pg_withdrawal_settle($id, $status, $user_id, $note, time())) {
            return $refuse('changed', $before);
        }
    } finally {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }

    $after = pg_withdrawal_load($id);
    $vars = array((int) $id, (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $before['order_id'] . "'"));
    $kept = array('status' => 1, 'staff_note' => 1);

    pg_audit('update', 'order_withdrawal', (int) $id, array_intersect_key($before, $kept), array_intersect_key($after, $kept),
        pg_log_lang(array('string' => 'Withdrawal {var:1} from order {var:2}', 'vars' => $vars)));
    log_activity(($status === 'refused')
        ? pg_log_lang(array('string' => 'Withdrawal {var:1} from order {var:2} was refused.', 'vars' => $vars))
        : pg_log_lang(array('string' => 'Withdrawal {var:1} from order {var:2} was handled.', 'vars' => $vars)));
    pg_withdrawal_announce('order.withdrawal.' . $status, $after, $vars[1]);

    return array('ok' => true, 'code' => '', 'error' => '', 'statement' => $after);
}

/**
 * Opens a return of one delivery from a statement: every piece the statement
 * names of it that was sent and can come back, approved, with the buyer mailed how to send
 * the goods. What was sent to no address is recorded as received at once, as
 * staff's own record of it is. Once every piece of the statement stands in a
 * return the statement is handled.
 *
 * @param int   $id
 * @param int   $ship_to_id 0 for what was sent to no address
 * @param array $options    carrier, carrier_code, note (the approval's),
 *                          notify (false: the buyer is not mailed)
 * @param int   $user_id
 * @return array ok, code, error, id (the return, 0 for none), approved
 *               (pg_return_staff_move()'s answer, null for one received at
 *               once), handled (bool)
 */
function pg_withdrawal_open_return($id, $ship_to_id, array $options, $user_id)
{
    $refuse = function ($code, $error = '') {
        return array('ok' => false, 'code' => $code, 'error' => ($error !== '') ? $error : pg_withdrawal_move_refusal($code), 'id' => 0, 'approved' => null, 'handled' => false);
    };
    $statement = pg_withdrawal_load($id);

    if (!$statement) {
        return $refuse('missing');
    }

    $ship_to_id = max(0, (int) $ship_to_id);
    $delivery = pg_withdrawal_standing($statement)['deliveries'][$ship_to_id] ?? null;

    if (!$delivery || !$delivery['lines']) {
        return $refuse('changed');
    }

    // Before anything is written: the approval would refuse it.
    if (($ship_to_id > 0) && pg_return_approval_needs_note($options, pg_return_send_address())) {
        return $refuse('approval_note', pg_return_approval_note_text());
    }

    $quantities = array_map(function ($line) { return $line['quantity']; }, $delivery['lines']);
    $made = pg_return_create($statement['order_id'], $ship_to_id, $quantities, 'changed_mind', (string) $statement['note'], array('source' => 'withdrawal', 'withdrawal_id' => (int) $id, 'user_id' => (int) $user_id));

    if (!$made['ok']) {
        // The pieces were taken between the look and the lock.
        return ($made['code'] === 'lines') ? $refuse('changed') : $refuse($made['code'], $made['error']);
    }

    $number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $statement['order_id'] . "'");
    $vars = array((int) $made['id'], $number, (int) $id);

    pg_audit('create', 'order_return', (int) $made['id'], array(), pg_return_audit_create_fields(pg_return_load($made['id'])),
        lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => $vars)));
    log_activity(pg_log_lang(array('string' => 'Return {var:1} of order {var:2} was opened from withdrawal {var:3}.', 'vars' => $vars)));

    $approved = null;

    if ($ship_to_id > 0) {
        $approved = pg_return_staff_move($made['id'], 'approved', array_intersect_key($options, array('carrier' => 1, 'carrier_code' => 1, 'note' => 1, 'notify' => 1)) + array('status_was' => 'requested'), $user_id);
    }

    $handled = !array_filter(pg_withdrawal_pieces_left($id))
        && pg_withdrawal_answer($id, 'handled', '', $user_id, function ($now) {
            return array_filter(pg_withdrawal_pieces_left($now['id'])) ? 'changed' : '';
        })['ok'];

    return array('ok' => true, 'code' => '', 'error' => '', 'id' => (int) $made['id'], 'approved' => $approved, 'handled' => $handled);
}

/**
 * A statement answered some other way than a return or a cancellation. The
 * buyer is not mailed.
 *
 * @param int    $id
 * @param string $note what was done
 * @param int    $user_id
 * @return array pg_withdrawal_answer()'s
 */
function pg_withdrawal_mark_handled($id, $note, $user_id)
{
    $note = pg_return_text($note, PG_WITHDRAWAL_NOTE_MAX);

    return pg_withdrawal_answer($id, 'handled', $note, $user_id, function () use ($note) {
        return ($note === '') ? 'note' : '';
    });
}

/**
 * Refuses a statement: its pieces can be named again, and the buyer is mailed
 * the reason.
 *
 * @param int    $id
 * @param string $reason
 * @param int    $user_id
 * @return array pg_withdrawal_answer()'s, with mailed (bool)
 */
function pg_withdrawal_refuse($id, $reason, $user_id)
{
    $reason = pg_return_text($reason, PG_WITHDRAWAL_NOTE_MAX);
    $answer = pg_withdrawal_answer($id, 'refused', $reason, $user_id, function ($statement) use ($reason) {
        if ($reason === '') {
            return 'reason';
        }

        return array_diff_assoc($statement['lines'], pg_withdrawal_pieces_left($statement['id'])) ? 'returned' : '';
    });
    $mailed = false;

    foreach ($answer['ok'] ? pg_withdrawal_refused_messages($answer['statement']) : array() as $message) {
        $mailed = (bool) email($message + array('queue' => true)) || $mailed;
    }

    return $answer + array('mailed' => $mailed);
}

/**
 * The mail that tells the buyer why their statement was refused.
 *
 * @param array $statement pg_withdrawal_load(), refused
 * @return array pg_withdrawal_buyer_messages()'s
 */
function pg_withdrawal_refused_messages(array $statement)
{
    return pg_withdrawal_buyer_messages($statement, function ($order, $from) use ($statement) {
        $paragraph = function ($html) { return '<p style="margin:0 0 12px;">' . $html . '</p>'; };

        return array(
            'subject' => lang(array('string' => 'About your withdrawal from order #{var:1}', 'vars' => array($order['order_number']))),
            'body' => pg_withdrawal_mail_html(lang('About your withdrawal'),
                $paragraph(h(trim(lang('Hello') . ' ' . $statement['name'])) . ',')
                . $paragraph(h(lang(array('string' => 'We could not accept your withdrawal from order #{var:1} of {var:2}.', 'vars' => array($order['order_number'], pg_withdrawal_time_text($statement['submitted_at']))))))
                . $paragraph('<strong>' . h(lang('Reason')) . ':</strong> ' . nl2br(h($statement['staff_note'])))
                . $paragraph(h(lang('Please contact us if you have any questions.'))), $from),
        );
    });
}

/**
 * The order was cancelled, whoever did it: the statements that waited for an
 * answer have it, as no piece of the order is left. An order that stands, of
 * which a part was refunded or sent back, answers none. The buyer reads of it in the cancellation's own mail.
 *
 * @param int $order_id
 * @param int $user_id
 * @return int how many were answered
 */
function pg_withdrawals_order_cancelled($order_id, $user_id)
{
    $answered = 0;

    if ((string) db_value("SELECT status FROM orders WHERE id = '" . (int) $order_id . "'") !== 'cancelled') {
        return 0;
    }

    foreach (pg_withdrawals_of_order($order_id) as $id => $statement) {
        if ((string) $statement['status'] === 'received') {
            $note = pg_log_lang(array('string' => 'The order was cancelled.'));
            $answered += pg_withdrawal_answer($id, 'handled', $note, $user_id, function () { return ''; })['ok'] ? 1 : 0;
        }
    }

    return $answered;
}

/**
 * An order taken back from cancelled: the statements that cancellation
 * answered wait again, with the day the buyer stated them. They are known by
 * the note pg_withdrawals_order_cancelled() left, in whatever language the
 * log had then, and by an answer not older than the cancellation, so what a
 * person answered stays. No event is announced: the buyer stated nothing new.
 *
 * @param int $order_id
 * @param int $cancelled_at when the order was cancelled, read before the
 *                          restore clears it
 * @return int how many wait again
 */
function pg_withdrawals_order_restored($order_id, $cancelled_at)
{
    $again = 0;

    if ((int) $cancelled_at <= 0) {
        return 0;
    }

    $notes = array('The order was cancelled.');

    foreach (array_keys(pg_software_language_catalog()) as $code) {
        $notes[] = (string) lang(array('string' => 'The order was cancelled.', 'language' => $code));
    }

    foreach (pg_withdrawals_of_order($order_id) as $id => $statement) {
        if (((string) $statement['status'] !== 'handled') || ((int) $statement['handled_at'] < (int) $cancelled_at)
            || !in_array((string) $statement['staff_note'], $notes, true)
            || !pg_withdrawal_wait_again($id, $statement['staff_note'], time())) {
            continue;
        }

        $again++;
        $after = pg_withdrawal_load($id);
        $vars = array((int) $id, (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "'"));
        $kept = array('status' => 1, 'staff_note' => 1);

        pg_audit('update', 'order_withdrawal', (int) $id, array_intersect_key($statement, $kept), array_intersect_key($after, $kept),
            pg_log_lang(array('string' => 'Withdrawal {var:1} from order {var:2}', 'vars' => $vars)));
        log_activity(pg_log_lang(array('string' => 'Withdrawal {var:1} from order {var:2} waits for an answer again: the order was restored.', 'vars' => $vars)));
    }

    return $again;
}

/**
 * What a restore tells the staff when the buyer's withdrawal waits again.
 *
 * @param int $order_id
 * @return string plain text, '' when none waits
 */
function pg_withdrawal_restored_text($order_id)
{
    return in_array('received', array_column(pg_withdrawals_of_order($order_id), 'status'), true)
        ? lang('The buyer withdrew from this order before it was cancelled. That withdrawal waits for an answer again: open it under Withdrawals.')
        : '';
}

/* ---------------------------------------------------------------------------
   The general job
   --------------------------------------------------------------------------- */

/**
 * The reminders due between two passes: a statement that waits rings at 3
 * days and at 10. One that passed both between them rings once, for the later.
 * Pure.
 *
 * @param array $rows  statements that wait: id, submitted_at
 * @param int   $since the moment the last pass had rung to, 0 for none
 * @param int   $now
 * @return array list of id, event, at (when it fell due), by at
 */
function pg_withdrawal_reminders_due(array $rows, $since, $now)
{
    $due = array();

    foreach ($rows as $row) {
        foreach (array('waits_10' => 10, 'waits_3' => 3) as $event => $days) {
            $at = (int) $row['submitted_at'] + $days * 86400;

            if (($at > (int) $since) && ($at <= (int) $now)) {
                $due[] = array('id' => (int) $row['id'], 'event' => $event, 'at' => $at);
                break;
            }
        }
    }

    usort($due, function ($a, $b) {
        return ($a['at'] - $b['at']) ?: ($a['id'] - $b['id']);
    });

    return $due;
}

/**
 * Rings the bell for the statements nobody answered. How far it rang is one
 * config_text row, moved on before each bell by the pass that still finds it
 * as it read it: of two passes at once one rings.
 *
 * @param int $now
 * @return int the bells rung
 */
function pg_withdrawals_remind($now)
{
    if (!pg_withdrawals_ready()) {
        return 0;
    }

    $kept = pg_config_text('withdrawal_reminded');
    // At the first pass nothing was rung yet; a statement older than the
    // longest wait by then rings for it.
    $rows = (array) db_items(
        "SELECT order_withdrawals.id, order_withdrawals.order_id, order_withdrawals.submitted_at, orders.order_number
        FROM order_withdrawals
        INNER JOIN orders ON orders.id = order_withdrawals.order_id
        WHERE (order_withdrawals.status = 'received') AND (order_withdrawals.submitted_at <= '" . ((int) $now - 3 * 86400) . "')
            AND (order_withdrawals.submitted_at > '" . ((int) $kept - 10 * 86400) . "')");
    $by_id = array_column($rows, null, 'id');
    $rung = 0;

    foreach (pg_withdrawal_reminders_due($rows, (int) $kept, $now) as $due) {
        // Two of one second share the mark the first of them set.
        if (((string) $due['at'] !== $kept) && !pg_config_text_claim('withdrawal_reminded', $kept, (string) $due['at'])) {
            return $rung;
        }

        $kept = (string) $due['at'];
        $rung += pg_withdrawal_notify($by_id[$due['id']], $by_id[$due['id']]['order_number'], $due['event']) ? 1 : 0;
    }

    return $rung;
}
