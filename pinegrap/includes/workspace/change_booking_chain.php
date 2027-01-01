<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A booking on a change card beside its move (change_booking_move.php): its
 * link sent to the customer again, as "Send the link again" on the booking's
 * screen does it, and the refund of its order in the chain that cancels it.
 * Loaded where it is used.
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
 * Whether a change cancels a booking. Pure.
 *
 * @param string $type
 * @param string $action
 * @param array  $values field => new value
 * @return bool
 */
function ws_booking_cancels($type, $action, $values)
{
    return ((string) $type === 'booking') && ((string) $action === 'update') && is_array($values)
        && is_scalar($values['status'] ?? null) && ((string) $values['status'] === 'cancelled');
}

/* ---------------------------------------------------------------------------
   The link, sent again
   --------------------------------------------------------------------------- */

/**
 * Why the link of a booking cannot be sent now, in the words of its screen.
 *
 * @param array $record a bookings row
 * @return string '' when it can
 */
function ws_booking_link_refusal($record)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_link_again.php');

    if (!pg_booking_link_again_open($record, pg_booking_key(), time())) {
        return pg_booking_link_again_text('closed');
    }

    return pg_booking_mail_goes('booking_confirmed', $record) ? '' : pg_booking_link_again_text('no_mail');
}

/**
 * Sends the link as the button does. The answer holds neither the address nor
 * the link: it is read by whoever is in the channel.
 *
 * @param array $record a bookings row
 * @return array ok, error, id
 */
function ws_booking_link_write($record)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_link_again.php');
    $id = (int) ($record['id'] ?? 0);
    $answer = pg_booking_link_again_send($id, time());

    return array('ok' => ($answer === 'sent'), 'error' => ($answer === 'sent') ? '' : pg_booking_link_again_text($answer), 'id' => $id);
}

/* ---------------------------------------------------------------------------
   What the card says
   --------------------------------------------------------------------------- */

/**
 * The line of a waiting card about the customer: what a booking made,
 * confirmed or cancelled sends, and the mail that carries the link; for a
 * cancel also what becomes of its deposit order. '' for any other change.
 *
 * @param string $action
 * @param int    $booking_id 0 for a booking the change makes
 * @param array  $values     the change's fields
 * @param array  $viewer     who reads it: the order is named to those who may
 *                           read it
 * @return string plain text
 */
function ws_booking_chain_warning($action, $booking_id, $values, $viewer = array())
{
    if ((string) $action === 'email') {
        return lang('The customer gets the confirmation e-mail with the link again.') . ' ' . lang('An e-mail that was sent is not taken back.');
    }

    $ways = ws_booking_told_ways($action, $booking_id, $values);

    if ($ways === null) {
        return '';
    }

    $told = ws_booking_cancels('booking', $action, $values) ? ws_booking_cancel_told_text($booking_id, $ways) : pg_booking_message_ahead_text($ways);
    $order = ws_booking_chain_order($action, $booking_id, $values);

    if ($order === null) {
        return $told;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');

    return trim($told . ' ' . pg_booking_cancel_order_ahead_text($order, ws_change_warning_names($viewer, 'order', $order['order_id'])));
}

/**
 * What a cancel tells the customer, in the words of Edit Booking: one that is
 * over is a record put right, and a visitor's hold announces nothing.
 *
 * @param int      $booking_id
 * @param string[] $ways       ws_booking_told_ways()
 * @return string plain text
 */
function ws_booking_cancel_told_text($booking_id, $ways)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
    $booking = db_item("SELECT status, end_at FROM bookings WHERE id = '" . (int) $booking_id . "'");

    if (!is_array($booking) || ((string) $booking['status'] === 'held')) {
        return '';
    }

    return pg_booking_cancel_tells_customer($booking, time()) ? pg_booking_message_ahead_text($ways)
        : lang('The booking has ended: cancelling corrects the record and sends the customer no message.');
}

/**
 * The deposit order the card of a booking's cancel speaks of.
 *
 * @param string $action
 * @param int    $booking_id
 * @param array  $values the change's fields
 * @return array|null pg_booking_cancel_order_read(); null for none and for
 *                    any other change
 */
function ws_booking_chain_order($action, $booking_id, $values)
{
    return (((string) $action === 'update') && (($values['status'] ?? '') === 'cancelled'))
        ? pg_booking_cancel_order_read((array) db_item("SELECT * FROM bookings WHERE id = '" . (int) $booking_id . "'")) : null;
}

/**
 * How the customer hears of a booking that is made confirmed, confirmed or
 * cancelled by a change.
 *
 * @param string $action
 * @param int    $booking_id
 * @param array  $values
 * @return string[]|null pg_booking_message_ways_now(); null for a change
 *                       nobody is written to about
 */
function ws_booking_told_ways($action, $booking_id, $values)
{
    $status = is_scalar($values['status'] ?? null) ? (string) $values['status'] : '';

    if ((string) $action === 'create') {
        return ($status === 'confirmed') ? pg_booking_message_ways_now('confirmed', (array) $values) : null;
    }

    if (((string) $action !== 'update') || !in_array($status, array('confirmed', 'cancelled'), true)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
    $booking = db_item("SELECT * FROM bookings WHERE id = '" . (int) $booking_id . "'");

    if ($status === 'confirmed') {
        return (is_array($booking) && ((string) $booking['status'] !== 'confirmed')) ? pg_booking_message_ways_now('confirmed', $booking) : null;
    }

    return (is_array($booking) && ((string) $booking['status'] !== 'held') && pg_booking_cancel_tells_customer($booking, time())) ? pg_booking_message_ways_now('cancelled', $booking) : array();
}

/**
 * Whether a step on a booking mails its customer.
 *
 * @param string $action
 * @param int    $booking_id
 * @param array  $values
 * @return bool
 */
function ws_booking_chain_mails($action, $booking_id, $values)
{
    return ((string) $action === 'email')
        || (array_intersect(array('mail', 'flow'), (array) ws_booking_told_ways($action, $booking_id, $values)) !== array());
}

/* ---------------------------------------------------------------------------
   The steps of one chain
   --------------------------------------------------------------------------- */

/**
 * The bookings the changes of a chain cancel, those the person may change.
 *
 * @param array   $asker ws_change_viewer_for_id()
 * @param array[] $chain type, action, id, fields of each change
 * @return array[] position => bookings row
 */
function ws_booking_chain_cancelled($asker, $chain)
{
    $bookings = array();

    foreach (array_values((array) $chain) as $index => $item) {
        if (!is_array($item) || !is_scalar($item['id'] ?? null) || !ws_booking_cancels($item['type'] ?? '', $item['action'] ?? 'update', $item['fields'] ?? null)
            || !ws_change_allowed($asker, 'booking', (int) $item['id'])) {
            continue;
        }

        $booking = ws_change_record('booking', (int) $item['id']);

        if (is_array($booking)) {
            $bookings[$index + 1] = $booking;
        }
    }

    return $bookings;
}

/**
 * Why a change cannot stand in the chain that cancels a booking: a refund
 * where its order holds no money to give back, or its link, which a cancelled
 * booking no longer has. '' for a change that can, or that is about something
 * else; every other refusal is the change's own.
 *
 * @param array $asker
 * @param array $item     type, action, id of the change
 * @param array $bookings ws_booking_chain_cancelled()
 * @return string
 */
function ws_booking_chain_refusal($asker, $item, $bookings)
{
    $what = (string) ($item['type'] ?? '') . '.' . (string) ($item['action'] ?? 'update');
    $id = is_scalar($item['id'] ?? null) ? (int) $item['id'] : 0;

    if ($what === 'booking.email') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_link_again.php');

        return in_array($id, array_map('intval', array_column($bookings, 'id')), true) ? pg_booking_link_again_text('closed') : '';
    }

    if ($what !== 'order.refund') {
        return '';
    }

    $orders = array_map(function ($booking) { return (int) ($booking['order_id'] ?? 0); }, $bookings);
    $at = ($id > 0) ? array_search($id, $orders, true) : false;

    if ($at === false) {
        return in_array(0, $orders, true) ? ws_booking_chain_money_refusal('none') : '';
    }

    // What became of an order's money is for who may see the order.
    if (!ws_change_allowed($asker, 'order', $id)) {
        return '';
    }

    $view = pg_booking_deposit_view(pg_booking_deposit_rows(array($bookings[$at]))[0]);

    return ws_booking_chain_money_refusal((($view['state'] === 'unpaid') || ((int) ($view['back']['paid'] ?? 0) <= 0)) ? 'unpaid' : (string) $view['state']);
}

/**
 * The sentence for a booking whose order gives nothing back. Pure but for
 * lang().
 *
 * @param string $state none, or a state of pg_booking_deposit_view()
 * @return string '' where there is money to give back
 */
function ws_booking_chain_money_refusal($state)
{
    if ($state === 'none') {
        return lang('This booking has no order, so no money can be given back. Propose its cancellation on its own.');
    }

    if ($state === 'unpaid') {
        return lang('Nothing was paid through this booking\'s order, so no money can be given back. Propose its cancellation on its own.');
    }

    return ($state === 'refunded') ? lang('The money of this booking has already been given back. Propose its cancellation on its own.') : '';
}

/**
 * The fields of a refund that follows its booking's cancellation: the booking
 * is no longer its to cancel. Pure.
 *
 * @param string $type
 * @param array  $row      a checked change: record_id, fields
 * @param int    $position
 * @param array  $bookings ws_booking_chain_cancelled()
 * @return array[] name, from, to
 */
function ws_booking_chain_fields($type, $row, $position, $bookings)
{
    $before = array_filter($bookings, function ($booking, $at) use ($row, $position) {
        return ($at < $position) && ((int) ($booking['order_id'] ?? 0) === (int) $row['record_id']);
    }, ARRAY_FILTER_USE_BOTH);

    return (((string) $type === 'order') && $before) ? ws_order_booking_filled($row['fields'], false) : $row['fields'];
}
