<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A booking whose deposit order was refunded or cancelled: what the order's
 * own records say went back (pg_booking_deposit_back()), which every screen
 * reads through pg_booking_deposit_view(), and what the cancel of the order
 * does to the booking. A person who cancels the order is asked and the
 * booking goes through its own cancel (its mails, events and calendar); a
 * cancel nobody was asked about leaves the booking and tells its staff.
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
 * What became of a deposit's money, from its order's own records. Pure.
 *
 * - refunded: all of it went back (pg_order_refunded_in_full(): a refund,
 *   returns, store credit, a void, a refund marked as processed);
 * - cancelled: the order was cancelled and its money, if any came, is still
 *   owed;
 * - partly: a part went back and the order stands;
 * - unpaid: the payment recorded was taken back and the order waits again;
 * - '': none of these. An order that was restored reads '' again.
 *
 * Gift card money counts on both sides: orders.total has it taken off.
 *
 * @param array $order the orders row: status, total, payment_method,
 *                     transaction_id, paid_at, refunded_amount,
 *                     refund_status, with gift_card_redeemed and
 *                     gift_card_owed
 * @return array state, paid and back in minor units of the order's currency
 */
function pg_booking_deposit_back(array $order)
{
    $order += array('gift_card_redeemed' => 0, 'gift_card_owed' => 0);

    // A schema without the column cannot tell: the payment counts as arrived.
    if (array_key_exists('paid_at', $order) && ($order['paid_at'] === null)) {
        unset($order['paid_at']);
    }

    $total = max(0, (int) round((float) ($order['total'] ?? 0)));
    $cards = max(0, (int) round((float) $order['gift_card_redeemed']));
    $waits = array_key_exists('paid_at', $order) && ((int) $order['paid_at'] === 0) && ($total > 0);
    $paid = ($waits ? 0 : $total) + $cards;
    $back = max(0, (int) round((float) ($order['refunded_amount'] ?? 0))) + max(0, $cards - (int) round((float) $order['gift_card_owed']));

    if (pg_order_refunded_in_full($order)) {
        return array('state' => 'refunded', 'paid' => $paid, 'back' => $paid);
    }

    $state = '';

    if ((string) ($order['status'] ?? '') === 'cancelled') {
        $state = 'cancelled';
    } elseif ($back > 0) {
        $state = 'partly';
    } elseif ($waits) {
        $state = 'unpaid';
    }

    return array('state' => $state, 'paid' => $paid, 'back' => min($back, $paid));
}

/**
 * The deposit orders of booking rows as pg_booking_deposit_rows() lays them
 * on the rows, one query for all of them. An order that was deleted answers
 * with what pg_booking_deposit_end_keep() kept of it.
 *
 * @param int[] $ids orders.id
 * @return array order id => order_number and deposit_back
 *               (pg_booking_deposit_back() with paid_text and back_text, the
 *               amounts in the order's currency)
 */
function pg_booking_deposit_orders(array $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids) {
        return array();
    }

    $columns = array('id', 'order_number', 'status', 'total', 'payment_method', 'transaction_id', 'order_date');

    foreach (array('type', 'paid_at', 'refund_status', 'refunded_amount', 'charged_currency') as $column) {
        if (pg_schema_has('orders', $column)) {
            $columns[] = $column;
        }
    }

    $orders = array();

    foreach ((array) db_items("SELECT orders." . implode(', orders.', $columns) . ",
            " . pg_order_gift_card_came_sql('orders.id', pg_schema_has('order_refunds', 'refund_type')) . " AS gift_card_redeemed,
            " . pg_order_gift_card_owed_sql('orders.id', pg_schema_has('order_refunds', 'refund_type')) . " AS gift_card_owed
        FROM orders WHERE orders.id IN (" . implode(',', $ids) . ")") as $order) {
        $back = pg_booking_deposit_back($order);

        if ($back['back'] > 0) {
            $back['paid_text'] = pg_order_money($order, $back['paid']);
            $back['back_text'] = pg_order_money($order, $back['back']);
        }

        $orders[(int) $order['id']] = array('order_number' => (string) $order['order_number'], 'deposit_back' => $back);
    }

    $gone = array_diff($ids, array_keys($orders));

    if ($gone) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
        pg_config_text_ahead(array_map(function ($id) { return 'booking_deposit_ended_' . $id; }, $gone));

        foreach ($gone as $id) {
            $kept = json_decode(pg_config_text('booking_deposit_ended_' . $id), true);

            if (is_array($kept) && is_array($kept['deposit_back'] ?? null)) {
                $orders[$id] = array('order_number' => (string) ($kept['order_number'] ?? ''), 'deposit_back' => $kept['deposit_back']);
            }
        }
    }

    return $orders;
}

/**
 * Keeps what became of a deposit's money before its order is deleted, or the
 * booking would read "Deposit paid" again: bookings.paid_at alone is left
 * then. Nothing is kept for a deposit that stands or was never paid.
 *
 * @param int $order_id
 */
function pg_booking_deposit_end_keep($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_booking_deposit_ready()) {
        return;
    }

    $paid_at = db_value("SELECT MAX(paid_at) FROM bookings WHERE order_id = '" . $order_id . "'");
    $order = ((string) $paid_at !== '') ? (pg_booking_deposit_orders(array($order_id))[$order_id] ?? null) : null;
    $state = $order ? $order['deposit_back']['state'] : '';

    if (($state === '') || (($state === 'unpaid') && ((int) $paid_at === 0))) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
    pg_config_text_save('booking_deposit_ended_' . $order_id, json_encode($order));
}

/**
 * The amounts of a deposit of which a part went back, '' for any other: the
 * sentence under or beside pg_booking_deposit_label().
 *
 * @param array $view pg_booking_deposit_view()
 * @return string plain text
 */
function pg_booking_deposit_amounts($view)
{
    $back = is_array($view['back'] ?? null) ? $view['back'] : array();

    if (((string) ($view['state'] ?? '') === 'refunded') || ((int) ($back['back'] ?? 0) <= 0)) {
        return '';
    }

    return lang(array('string' => '{var:1} paid, {var:2} given back', 'vars' => array((string) ($back['paid_text'] ?? ''), (string) ($back['back_text'] ?? ''))));
}

/**
 * A deposit's label with its amounts in one line, for a list, a badge's
 * title, a receipt and the customer's pages.
 *
 * @param array $view pg_booking_deposit_view()
 * @return string plain text, '' for a booking without a deposit order
 */
function pg_booking_deposit_words($view)
{
    $amounts = pg_booking_deposit_amounts($view);

    return pg_booking_deposit_label($view) . (($amounts !== '') ? ' (' . $amounts . ')' : '');
}

/**
 * The deposit's state as the API names it.
 *
 * @param array $view pg_booking_deposit_view()
 * @return string|null
 */
function pg_booking_deposit_state_name($view)
{
    $names = array(
        'unpaid'    => 'unpaid',
        'paid'      => 'paid',
        'refund'    => 'refund_due',
        'refunded'  => 'refunded',
        'partly'    => 'partly_refunded',
        'cancelled' => 'order_cancelled',
    );

    return $names[(string) ($view['state'] ?? 'none')] ?? null;
}

/**
 * Whether a booking still stands and is still to come: one that a cancel of
 * its deposit's order can take with it. Pure.
 *
 * @param array $row bookings row or pg_booking_deposit_order_facts()
 * @param int   $now
 * @return bool
 */
function pg_booking_deposit_cancels($row, $now)
{
    return in_array((string) ($row['status'] ?? $row['state'] ?? ''), array('requested', 'confirmed', 'lost'), true)
        && ((int) ($row['start_at'] ?? 0) > (int) $now);
}

/**
 * A booking named in a sentence: its service, day and hour. Plain text.
 *
 * @param array $facts pg_booking_deposit_order_facts()
 * @return string
 */
function pg_booking_deposit_name($facts)
{
    return implode(' · ', array_filter(array($facts['service'], $facts['when']), 'strlen'));
}

/**
 * What the question before a cancel says of the booking that rests on the
 * order. Null for an order without one, or whose booking stands no more.
 *
 * @param int   $order_id
 * @param array $user     validate_user()
 * @param int   $now
 * @return array|null facts, opens (the person may open the booking), asks
 *                    (the box is offered: still to come, and theirs to cancel)
 */
function pg_booking_deposit_cancel_offer($order_id, $user, $now)
{
    $facts = pg_booking_deposit_of_order($order_id, $now);

    if (($facts === null) || !in_array($facts['state'], array('requested', 'confirmed', 'lost', 'done', 'no_show'), true)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $opens = pg_booking_agenda_scope_allows(pg_booking_agenda_user_scope($user), $facts['staff_id']);

    return array('facts' => $facts, 'opens' => $opens, 'asks' => $opens && pg_booking_deposit_cancels($facts, $now));
}

/**
 * The line of the question for a booking no box is drawn for.
 *
 * @param array $offer pg_booking_deposit_cancel_offer()
 * @param int   $now
 * @return string plain text, '' when the box says it
 */
function pg_booking_deposit_cancel_line($offer, $now)
{
    if ($offer['asks']) {
        return '';
    }

    return pg_booking_deposit_cancels($offer['facts'], $now)
        ? lang('It stays when the order is cancelled. Its staff member is told.')
        : lang('Its time has come, so it stays as it is.');
}

/**
 * The booking's row in the cancel and refund windows of the order screen:
 * the booking by name, a link for who may open it, and the switch "Also
 * cancel the booking", on, while it is still to come. '' for no booking.
 *
 * @param array|null $offer  pg_booking_deposit_cancel_offer()
 * @param string     $prefix tells the ids of two windows apart
 * @param int        $now
 * @param string     $when   a line before the others ('' for none), plain text
 * @param bool       $on
 * @return string HTML
 */
function pg_booking_deposit_cancel_html($offer, $prefix, $now, $when = '', $on = true)
{
    if ($offer === null) {
        return '';
    }

    $id = h($prefix) . '_booking';
    $name = h(pg_booking_deposit_name($offer['facts']));

    if ($offer['opens']) {
        $name = '<a href="edit_booking.php?id=' . (int) $offer['facts']['id'] . '" class="pg-link-secondary">' . $name . '</a>';
    }

    $lines = '<div class="text-break">' . $name . '</div>' . (($when !== '') ? '<div>' . h($when) . '</div>' : '');
    $lines .= $offer['asks']
        ? '<div>' . h(lang('Its time is free for others again and the customer is told. Switched off, the booking stays.')) . '</div>'
        : '<div>' . h(pg_booking_deposit_cancel_line($offer, $now)) . '</div>';

    return ($offer['asks'] ? '<input type="hidden" name="cancel_booking_shown" value="1">' : '')
        . '<div class="pg-card-inner mt-3"><div class="pg-card-inner-row">
            <span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><i class="bi bi-calendar-event"></i></span>
            <div class="flex-grow-1 min-w-0">'
        . ($offer['asks']
            ? '<label class="pg-list-row-title d-block" for="' . $id . '">' . h(lang('Also cancel the booking')) . '</label>'
            : '<div class="pg-list-row-title">' . h(lang('Booking')) . '</div>')
        . '<div class="pg-text-meta" id="' . $id . '_line">' . $lines . '</div>
            </div>'
        . ($offer['asks'] ? '<input type="checkbox" class="pg-switch" id="' . $id . '" name="cancel_booking" value="1" aria-describedby="' . $id . '_line"' . ($on ? ' checked' : '') . '>' : '')
        . '</div></div>';
}

/**
 * How many of these orders hold a booking the person may cancel with them.
 *
 * @param int[] $order_ids
 * @param array $user      validate_user()
 * @param int   $now
 * @return array asks (with the box), stays (to come, not theirs to cancel)
 */
function pg_booking_deposit_cancel_counts(array $order_ids, $user, $now)
{
    $counts = array('asks' => 0, 'stays' => 0);
    $order_ids = array_values(array_unique(array_filter(array_map('intval', $order_ids))));

    if (!$order_ids || !pg_booking_deposit_ready()) {
        return $counts;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $scope = pg_booking_agenda_user_scope($user);

    foreach (array_chunk($order_ids, 500) as $ids) {
        foreach ((array) db_items("SELECT bookings.staff_id, bookings.status, bookings.start_at FROM bookings
            INNER JOIN orders ON orders.id = bookings.order_id
            WHERE bookings.order_id IN (" . implode(',', $ids) . ") AND orders.status NOT IN ('cancelled', 'incomplete')") as $row) {
            if (pg_booking_deposit_cancels($row, $now)) {
                $counts[pg_booking_agenda_scope_allows($scope, $row['staff_id']) ? 'asks' : 'stays']++;
            }
        }
    }

    return $counts;
}

/**
 * The question of the orders list's Cancel Selected and of a row's Cancel
 * Order, with the bookings that rest on the orders and one switch for all.
 * Pure but for lang().
 *
 * @param string $question the question without a booking
 * @param array  $counts   pg_booking_deposit_cancel_counts()
 * @return array message, check (null, or label, message while it is on, on)
 */
function pg_booking_deposit_list_question($question, array $counts)
{
    if ($counts['stays'] > 0) {
        $question .= ' ' . (($counts['stays'] === 1)
            ? lang('1 booking rests on the deposit and stays; its staff member is told.')
            : lang(array('string' => '{var:1} bookings rest on the deposits and stay; their staff members are told.', 'vars' => array(pg_format_number($counts['stays'], 0)))));
    }

    if ($counts['asks'] === 0) {
        return array('message' => $question, 'check' => null);
    }

    $one = ($counts['asks'] === 1);
    $count = array(pg_format_number($counts['asks'], 0));

    return array(
        'message' => $question . ' ' . ($one
            ? lang('1 booking still to come rests on the deposit. It stays and keeps its time.')
            : lang(array('string' => '{var:1} bookings still to come rest on the deposits. They stay and keep their times.', 'vars' => $count))),
        'check'   => array(
            'label'   => $one ? lang('Also cancel the booking') : lang('Also cancel the bookings'),
            'message' => $question . ' ' . ($one
                ? lang('1 booking still to come rests on the deposit. It is cancelled too, its time is free for others again and the customer is told.')
                : lang(array('string' => '{var:1} bookings still to come rest on the deposits. They are cancelled too, their times are free for others again and the customers are told.', 'vars' => $count))),
            'on'      => true,
        ),
    );
}

/**
 * Whether a person may cancel a booking: who may open it on the agenda.
 *
 * @param int   $user_id
 * @param array $booking bookings row
 * @return bool
 */
function pg_booking_deposit_may_cancel($user_id, $booking)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $user = ((int) $user_id > 0) ? db_item("SELECT user_id AS id, user_role AS role FROM user WHERE user_id = '" . (int) $user_id . "'") : null;

    return $user && pg_booking_agenda_scope_allows(pg_booking_agenda_user_scope($user), $booking['staff_id']);
}

/**
 * The order cancellation's step for the booking its deposit holds, run once
 * by the request that cancelled the order.
 *
 * A booking still to come is cancelled when a person asked for it and may
 * cancel it, through the agenda's own write, audit line and announcement, so
 * its time, mails, events and calendar follow as from the agenda. Kept by
 * choice, nothing more happens. With nobody asked ($cancel null: a job, a
 * marketplace, the customer, an application) or no right to it, it stays and
 * its staff member is told.
 *
 * @param int       $order_id
 * @param string    $order_number as the site log names the order
 * @param bool|null $cancel       the answer to the question, null for none
 * @param int       $user_id      who cancelled the order
 * @param int|null  $now
 * @return array|null outcome (cancelled, kept, told, failed, passed), facts,
 *                    and untold: it was cancelled and no e-mail, text
 *                    message or flow tells the customer; null for an order without a
 *                    standing booking
 */
function pg_booking_deposit_order_cancelled($order_id, $order_number, $cancel, $user_id, $now = null)
{
    $order_id = (int) $order_id;
    $now = ($now === null) ? time() : (int) $now;

    if (($order_id <= 0) || !pg_booking_deposit_ready()) {
        return null;
    }

    $booking = db_item("SELECT * FROM bookings WHERE order_id = '" . $order_id . "' ORDER BY id LIMIT 1");

    if (!$booking || !in_array((string) $booking['status'], array('requested', 'confirmed', 'done', 'no_show'), true)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $outcome = 'kept';

    if (!pg_booking_deposit_cancels($booking, $now)) {
        $outcome = 'passed';
    } elseif (($cancel === null) || ($cancel && !pg_booking_deposit_may_cancel($user_id, $booking))) {
        $outcome = 'told';
        pg_booking_deposit_tell((int) $booking['id'], 'deposit_cancelled');
    } elseif ($cancel) {
        $outcome = pg_booking_deposit_cancel_booking($booking, $order_number, $now) ? 'cancelled' : 'failed';
    }

    return array(
        'outcome' => $outcome,
        'facts'   => pg_booking_deposit_of_order($order_id, $now, (int) $booking['id']),
        'untold'  => ($outcome === 'cancelled') && !pg_booking_message_ways_made($booking, 'cancelled', $now),
    );
}

/**
 * Cancels a booking because the order of its deposit was cancelled.
 *
 * @param array  $booking      bookings row
 * @param string $order_number
 * @param int    $now
 * @return bool false when it was changed meanwhile or the write failed
 */
function pg_booking_deposit_cancel_booking($booking, $order_number, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $customer = pg_booking_customer($booking);
    $customer['notes'] = pg_booking_cancel_notes($customer['notes'],
        lang(array('string' => 'Order #{var:1} of the deposit was cancelled.', 'vars' => array($order_number))), lang('Cancelled'));

    if (!pg_booking_agenda_status_write($booking, 'cancelled', $customer, $now)) {
        return false;
    }

    $id = (int) $booking['id'];

    pg_booking_agenda_audit('cancel', $id, $booking, (array) db_item("SELECT * FROM bookings WHERE id = '" . $id . "'"));
    log_activity(pg_log_lang(array('string' => 'Order #{var:1}: booking #{var:2} was cancelled with it.', 'vars' => array($order_number, $id))));
    pg_booking_agenda_move_announce($booking, 'cancelled', $now);

    return true;
}

/**
 * Tells the staff of a booking once that the order of its deposit was
 * cancelled or its money went back while nobody was asked about the booking:
 * a refund is not told again after the cancel that came with it, nor a
 * cancel after the refund.
 *
 * @param int    $booking_id
 * @param string $event      deposit_cancelled or deposit_refunded
 * @return bool whether a line was written
 */
function pg_booking_deposit_tell($booking_id, $event)
{
    if (!pg_schema_has('notifications', 'reference_id')) {
        return false;
    }

    // A restored order that is cancelled again is told again.
    $told = db_value("SELECT id FROM notifications WHERE action = 'booking_customer' AND reference_id = '" . (int) $booking_id . "'
        AND (order_total LIKE 'deposit\\_refunded %'" . (($event === 'deposit_refunded') ? " OR order_total LIKE 'deposit\\_cancelled %'" : '') . ") LIMIT 1");

    return !$told && (pg_booking_staff_bell($booking_id, $event) > 0);
}

/**
 * Tells the staff of an order's booking that its whole deposit went back on a
 * path that does not cancel the order: a return's refund, a refund made on
 * the payment service's own screen. Nothing for a booking that is over or no
 * longer stands, or a part of the deposit.
 *
 * @param int      $order_id
 * @param int|null $amount what the payment service says it gave back so far,
 *                         minor units; null reads the order's own records
 * @return bool whether a line was written
 */
function pg_booking_deposit_order_refunded($order_id, $amount = null)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_booking_deposit_ready()) {
        return false;
    }

    $booking = db_item("SELECT id, status, start_at, order_id, paid_at FROM bookings WHERE order_id = '" . $order_id . "' ORDER BY id LIMIT 1");

    if (!$booking || !pg_booking_deposit_cancels($booking, time())) {
        return false;
    }

    $whole = ($amount === null)
        ? (pg_booking_deposit_view(pg_booking_deposit_rows(array($booking))[0])['state'] === 'refunded')
        : (((int) $amount > 0) && ((int) $amount >= (int) db_value("SELECT total FROM orders WHERE id = '" . $order_id . "'")));

    return $whole && pg_booking_deposit_tell((int) $booking['id'], 'deposit_refunded');
}

/**
 * What staff read of the booking after its order was cancelled.
 *
 * @param array|null $result the 'booking' of process_order_cancellation()'s
 *                           answer
 * @param bool       $opens  whether the reader may open the booking
 * @return array of 'warning' bool, 'text' plain and 'html', ready for a
 *               liveform notice
 */
function pg_booking_deposit_cancel_notices($result, $opens)
{
    $texts = array(
        'cancelled' => array('string' => 'The booking was cancelled too: {var:1}. Its time is free again.'),
        'kept'      => array('string' => 'The booking stays: {var:1}.'),
        'told'      => array('string' => 'The booking stays: {var:1}. Its staff member is told.'),
        'passed'    => array('string' => 'The booking stays, its time has come: {var:1}.'),
        'failed'    => array('string' => 'The booking could not be cancelled and stays: {var:1}. Cancel it on its own screen.'),
    );

    if (!is_array($result) || !is_array($result['facts'] ?? null) || !isset($texts[$result['outcome']])) {
        return array();
    }

    $text = lang($texts[$result['outcome']] + array('vars' => array(pg_booking_deposit_name($result['facts']))));

    $link = $opens ? ' <a href="edit_booking.php?id=' . (int) $result['facts']['id'] . '">' . h(lang('Open the booking')) . '</a>' : '';
    $notices = array(array(
        'warning' => ($result['outcome'] === 'failed'),
        'text'    => $text,
        'html'    => h($text) . $link,
    ));

    // The order's own cancellation e-mail does not name the booking.
    if (!empty($result['untold'])) {
        $text = lang(array('string' => 'No message about the cancelled booking was sent to the customer: {var:1}. Please tell them yourself.', 'vars' => array(pg_booking_deposit_name($result['facts']))));
        $notices[] = array('warning' => true, 'text' => $text, 'html' => h($text) . $link);
    }

    return $notices;
}

/**
 * pg_booking_deposit_cancel_notices() for the panel's signed-in person.
 *
 * @param array|null $result
 * @param array      $user   validate_user()
 * @return array
 */
function pg_booking_deposit_cancel_notices_for($result, $user)
{
    if (!is_array($result) || !is_array($result['facts'] ?? null)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    return pg_booking_deposit_cancel_notices($result, pg_booking_agenda_scope_allows(pg_booking_agenda_user_scope($user), $result['facts']['staff_id']));
}

/**
 * What staff read of the bookings after Cancel Selected: a count for each
 * outcome, each booking by name only where something is left to do.
 *
 * @param array[] $results the 'booking' answers of the cancelled orders
 * @param array   $user    validate_user()
 * @return array of 'warning' and 'html'
 */
function pg_booking_deposit_bulk_notices(array $results, $user)
{
    if (count($results) === 1) {
        return pg_booking_deposit_cancel_notices_for($results[0], $user);
    }

    $counts = array_count_values(array_column($results, 'outcome')) + array('cancelled' => 0, 'kept' => 0, 'told' => 0, 'passed' => 0);
    $stay = $counts['kept'] + $counts['told'] + $counts['passed'];
    $notices = array();

    if ($counts['cancelled'] > 0) {
        $notices[] = array('warning' => false, 'html' => h(lang(array('string' => '{var:1} booking(s) were cancelled with their orders.', 'vars' => array(pg_format_number($counts['cancelled'], 0))))));
    }

    if ($stay > 0) {
        $notices[] = array('warning' => false, 'html' => h(lang(array('string' => '{var:1} booking(s) of the cancelled orders stay.', 'vars' => array(pg_format_number($stay, 0))))));
    }

    foreach ($results as $result) {
        foreach (pg_booking_deposit_cancel_notices_for($result, $user) as $notice) {
            if ($notice['warning']) {
                $notices[] = $notice;
            }
        }
    }

    return $notices;
}
