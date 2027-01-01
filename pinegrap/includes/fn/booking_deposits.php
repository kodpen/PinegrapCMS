<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Booking deposits. A bookable service with a price may ask for part of it
 * in advance: booking_services.deposit (minor units, 0 = none) charged as a
 * one-line order of the product deposit_product_id names, the same order a
 * designed form's fee writes (includes/fn/form_payments.php). The booking
 * points at the order (bookings.order_id); the order carries nothing.
 * bookings.paid_at is written once, when the order itself is paid, from
 * pg_order_complete() and pg_order_mark_paid(), and the booking confirms
 * then. A payment that arrives after the hold ran out books the time again
 * while it is free; when it is gone the booking waits as a request and its
 * deposit awaits a refund, made by hand. An offline payment ("paid on
 * arrival") completes the order with paid_at 0, so it marks nothing.
 *
 * Everything reads behind pg_booking_deposit_ready(): files land before the
 * 2026.11.0 upgrade (11.0.169) adds the columns.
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
 * Whether this installation stores deposits (2026.11.0, 11.0.169).
 *
 * @return bool
 */
function pg_booking_deposit_ready()
{
    return function_exists('pg_booking_ready') && pg_booking_ready()
        && pg_schema_has('booking_services', 'deposit')
        && pg_schema_has('booking_services', 'deposit_product_id')
        && pg_schema_has('bookings', 'order_id')
        && pg_schema_has('bookings', 'paid_at');
}

/**
 * The deposit boxes of one posted service row, checked against the
 * service's price. Pure. $deposit is the box's minor units
 * (pg_booking_settings_price_cents(): null for a figure too large).
 *
 * A deposit asks for a price above 0 and is at most the price; a deposit
 * names the product its order line is. 0 is no deposit, whatever product
 * is picked.
 *
 * @param int|null $deposit
 * @param mixed    $product_id
 * @param int      $price
 * @return array values => deposit, deposit_product_id; error => '',
 *               'deposit' or 'deposit_product'
 */
function pg_booking_deposit_clean($deposit, $product_id, $price)
{
    $product_id = is_scalar($product_id) ? max(0, (int) $product_id) : 0;
    $values = array(
        'deposit'            => ($deposit === null) ? 0 : max(0, (int) $deposit),
        'deposit_product_id' => $product_id,
    );

    $error = '';

    if (($deposit === null) || (($values['deposit'] > 0) && (($values['deposit'] > (int) $price) || ((int) $price <= 0)))) {
        $error = 'deposit';
    } elseif (($values['deposit'] > 0) && ($product_id <= 0)) {
        $error = 'deposit_product';
    }

    return array('values' => $values, 'error' => $error);
}

/**
 * The deposit a booking of this service owes. Pure.
 *
 * @param array $service booking_services row
 * @return array|null amount, product_id; null when the service asks for none
 */
function pg_booking_deposit_due($service)
{
    $service = is_array($service) ? $service : array();
    $amount = (int) ($service['deposit'] ?? 0);
    $product_id = (int) ($service['deposit_product_id'] ?? 0);
    $price = (int) ($service['price'] ?? 0);

    if (($amount <= 0) || ($product_id <= 0) || ($price <= 0) || ($amount > $price)) {
        return null;
    }

    return array('amount' => $amount, 'product_id' => $product_id);
}

/**
 * A booking's one name as first and last name: the last word is the last
 * name, a single word is the first name. Pure.
 *
 * @param string $name
 * @return array first_name, last_name
 */
function pg_booking_name_split($name)
{
    $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));
    $cut = strrpos($name, ' ');

    if ($cut === false) {
        return array('first_name' => $name, 'last_name' => '');
    }

    return array('first_name' => substr($name, 0, $cut), 'last_name' => substr($name, $cut + 1));
}

/**
 * The columns of a booking's deposit order and its one line. Pure: the
 * form fee's shape (pg_form_payment_order_columns()), billing from the
 * booking's customer. Offline payment is allowed when the store allows it:
 * the visitor may pay on arrival.
 *
 * @param array  $booking      bookings row, with contact_id
 * @param array  $due          pg_booking_deposit_due()
 * @param string $product_name
 * @param string $currency
 * @param bool   $offline_on
 * @return array|null order, item; null for no deposit
 */
function pg_booking_deposit_order_columns($booking, $due, $product_name, $currency, $offline_on)
{
    if (!is_array($due)) {
        return null;
    }

    $booking = is_array($booking) ? $booking : array();
    $fee = array(
        'ok'         => true,
        'amount'     => (int) ($due['amount'] ?? 0),
        'product_id' => (int) ($due['product_id'] ?? 0),
        'offline'    => 1,
    );
    $contact = pg_booking_name_split($booking['name'] ?? '') + array(
        'user_id'       => (int) ($booking['user_id'] ?? 0),
        'contact_id'    => (int) ($booking['contact_id'] ?? 0),
        'email_address' => (string) ($booking['email'] ?? ''),
        'phone_number'  => (string) ($booking['phone'] ?? ''),
    );

    return pg_form_payment_order_columns($fee, $contact, $product_name, $currency, $offline_on);
}

/**
 * The contact a booking's deposit order belongs to, as at the checkout: the
 * signed-in customer's own; a guest gets a contact made from the booking,
 * opted out of mailings. Without one the order could not be invoiced and
 * was missing from the customer card.
 *
 * @param array $booking bookings row
 * @return int contact id, 0 when none could be written
 */
function pg_booking_deposit_contact($booking)
{
    $user_id = (int) ($booking['user_id'] ?? 0);

    if ($user_id > 0) {
        return (int) db_value("SELECT contacts.id FROM user INNER JOIN contacts ON contacts.id = user.user_contact WHERE user.user_id = '" . $user_id . "' LIMIT 1");
    }

    $name = pg_booking_name_split($booking['name'] ?? '');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_number.php');
    $contact_id = pg_contact_insert("first_name = ?, last_name = ?, email_address = ?, mobile_phone = ?, " . pg_contact_opt_in_sql(false, true, 0) . ", timestamp = UNIX_TIMESTAMP()", array(
        mb_substr($name['first_name'], 0, 50),
        mb_substr($name['last_name'], 0, 50),
        mb_substr((string) ($booking['email'] ?? ''), 0, 100),
        mb_substr((string) ($booking['phone'] ?? ''), 0, 50)));

    if ($contact_id === 0) {
        return 0;
    }

    pg_audience_door_join($contact_id, pg_audience_orders_group_id());

    return $contact_id;
}

/**
 * Writes the deposit order of a booking and points the booking at it. A
 * booking that already has an order keeps it, so a retried payment charges
 * the same order; a service that asks for no deposit writes nothing.
 *
 * @param int $booking_id
 * @return int the order's id, 0 when none was written
 */
function pg_booking_deposit_order_write($booking_id)
{
    $booking_id = (int) $booking_id;

    if (($booking_id <= 0) || !pg_booking_deposit_ready()) {
        return 0;
    }

    $booking = db_item("SELECT * FROM bookings WHERE id = '$booking_id' LIMIT 1");

    if (!$booking) {
        return 0;
    }

    if ((int) $booking['order_id'] > 0) {
        return (int) $booking['order_id'];
    }

    $due = pg_booking_deposit_due(db_item("SELECT price, deposit, deposit_product_id FROM booking_services WHERE id = '" . (int) $booking['service_id'] . "' LIMIT 1"));

    if ($due === null) {
        return 0;
    }

    $product_name = (string) db_value("SELECT name FROM products WHERE id = '" . (int) $due['product_id'] . "' LIMIT 1");
    $booking['contact_id'] = pg_booking_deposit_contact($booking);
    $order_id = pg_form_payment_order_insert(pg_booking_deposit_order_columns(
        $booking, $due, $product_name, BASE_CURRENCY_CODE, ECOMMERCE_OFFLINE_PAYMENT == true));

    if ($order_id <= 0) {
        return 0;
    }

    // Only a booking that still points at no order takes this one.
    db_q("UPDATE bookings SET order_id = ? WHERE id = ? AND order_id = 0", array($order_id, $booking_id)) or output_error('Query failed.');

    return $order_id;
}

/**
 * Whether a booking's hold ran out before its deposit was paid. Pure. Either
 * a held row past its hold_until, or a hold cancelled to give its time back
 * (pg_booking_clear_expired_hold() when another visitor books the start,
 * pg_booking_release_session_hold() on Back): those keep their hold_until,
 * while a booking cancelled by staff, the customer or an erasure has 0 there.
 *
 * @param array $row bookings row: status, hold_until
 * @param int   $now
 * @return bool
 */
function pg_booking_deposit_lapsed($row, $now)
{
    $row = is_array($row) ? $row : array();
    $status = (string) ($row['status'] ?? '');
    $until = (int) ($row['hold_until'] ?? 0);

    if ($status === 'held') {
        return ($until > 0) && ($until < (int) $now);
    }

    return ($status === 'cancelled') && ($until > 0);
}

/**
 * What a deposit's payment does to its booking. Pure.
 *
 * - confirm: a hold that still lives, or a request (paid on arrival), is
 *   confirmed: its slot is still its own.
 * - rebook: a hold that ran out (pg_booking_deposit_lapsed()) while its time
 *   is still free is booked again, confirmed.
 * - lost: a hold that ran out whose time is gone becomes an open request
 *   without a slot; its deposit awaits a refund, made by hand.
 * - record: a confirmed, cancelled, no-show or done booking only records
 *   the payment.
 *
 * @param array $row  bookings row: status, hold_until
 * @param int   $now
 * @param bool  $free whether the time is still free; read for a lapsed hold
 * @return string confirm, rebook, lost or record
 */
function pg_booking_deposit_outcome($row, $now, $free)
{
    if (pg_booking_deposit_lapsed($row, $now)) {
        return $free ? 'rebook' : 'lost';
    }

    $status = is_array($row) ? (string) ($row['status'] ?? '') : '';

    return in_array($status, array('held', 'requested'), true) ? 'confirm' : 'record';
}

/**
 * The statement that marks the booking of a paid deposit order paid, with
 * what pg_booking_deposit_outcome() decided. Pure. paid_at is written once
 * and only when the order itself is paid (pg_order_payment_settled_sql(), as
 * pg_form_payment_mark_paid_query()); the row must still have the status it
 * was read with.
 *
 * A booking booked again takes its slot back (slot_at = start_at, refused
 * by the unique key when another row sits on the start); a lost one stays
 * off the slot as a request.
 *
 * @param int    $order_id
 * @param string $from     the booking's status when it was read
 * @param string $outcome  confirm, rebook, lost or record
 * @param int    $now
 * @param bool   $short_known orders.gift_card_short exists: a part the
 *                            order's gift cards left unpaid holds it too
 * @param int    $lane        the first room or device of a booking no staff
 *                            member takes, 0 to leave the lane
 * @return array|null sql, params; null for no order or an unknown outcome
 */
function pg_booking_deposit_mark_paid_query($order_id, $from, $outcome, $now, $short_known = false, $lane = 0)
{
    $order_id = (int) $order_id;
    $sets = array(
        'confirm' => "bookings.status = 'confirmed', ",
        'rebook'  => "bookings.status = 'confirmed', bookings.slot_at = bookings.start_at, ",
        'lost'    => "bookings.status = 'requested', bookings.slot_at = NULL, ",
        'record'  => '',
    );

    if (($order_id <= 0) || !isset($sets[(string) $outcome])) {
        return null;
    }

    $now = max(1, (int) $now);

    return array(
        'sql'    => 'UPDATE bookings INNER JOIN orders ON orders.id = bookings.order_id'
            . ' SET ' . $sets[(string) $outcome] . (((int) $lane > 0) ? 'bookings.lane = ' . (int) $lane . ', ' : '') . 'bookings.hold_until = 0, bookings.paid_at = ?, bookings.updated_at = ?'
            . ' WHERE bookings.order_id = ? AND bookings.status = ? AND bookings.paid_at = 0 AND ' . pg_order_payment_settled_sql()
            . pg_order_gift_card_short_none_sql('orders', (bool) $short_known),
        'params' => array($now, $now, $order_id, (string) $from),
    );
}

/**
 * The event a deposit's payment announces for the booking (pure): a held
 * row, or a hold cancelled before the payment arrived, was never announced,
 * so it is created now (and confirmed with it when confirmed); a requested
 * one that became confirmed is confirmed. '' for nothing.
 *
 * @param string $from status before the payment
 * @param string $to   status after it
 * @return string created, confirmed or ''
 */
function pg_booking_deposit_event($from, $to)
{
    if (($from === 'held') || (($from === 'cancelled') && in_array($to, array('requested', 'confirmed'), true))) {
        return 'created';
    }

    return (($from === 'requested') && ($to === 'confirmed')) ? 'confirmed' : '';
}

/**
 * Whether the time of a hold that ran out is still free: the day still
 * offers its start for its service and staff member (hours, other bookings,
 * the Workspace calendar), as pg_booking_pay_keep_hold() asks, without the
 * lead time: the visitor picked it while it was offered. A time already
 * begun is not free. Asked under the staff member's lock.
 *
 * @param array $row bookings row: service_id, staff_id, start_at, end_at
 * @param int   $now
 * @return bool
 */
function pg_booking_deposit_time_free($row, $now)
{
    pg_widget_load('booking');
    $policy = pg_booking_widget_policy();
    $policy['lead_minutes'] = 0;

    return ((int) $row['start_at'] > (int) $now)
        && pg_booking_widget_still_offered((int) $row['service_id'], (int) $row['staff_id'], (int) $row['start_at'], (int) $now, $policy, $row);
}

/**
 * Whether a payment that changed no booking is written again (pure): the
 * booking was cancelled or confirmed between the read and the write, which
 * names the status read. Without it the payment stood on the order alone and
 * the booking read "Deposit not paid" for good. An order not paid yet leaves
 * the status as it was read, and is not tried again.
 *
 * @param array|null $before the bookings row the write was made from
 * @param string     $status its status now, '' when it is marked paid or gone
 * @return bool
 */
function pg_booking_deposit_mark_again($before, $status)
{
    return $before && ((string) $status !== '') && ((string) $status !== (string) $before['status']);
}

/**
 * Marks the booking a paid order paid for, called by pg_order_complete()
 * for every order it completes with a payment and by pg_order_mark_paid()
 * when staff record one. An order no booking points at, or one not yet
 * paid, changes nothing; a repeat changes nothing.
 *
 * It runs under the staff member's lock, as pg_booking_insert() does: a
 * hold that ran out is booked again only when its time is free, and no
 * other booking can take the time between that check and the write. Without
 * the lock the time is not checked and the booking becomes a request. The
 * room or device its service needs is taken again in the same lock; where
 * none is free the time is gone too, and a lost booking keeps none. A live
 * booking made before its service needed one stands as it was made.
 *
 * A booking that was never announced (a hold) gets its manage link here, as
 * pg_booking_confirm() gives it, and is announced with its mails
 * (pg_booking_created()): a lost one as a new request, the way staff learn
 * of every request, and in the Site Log.
 *
 * @param int      $order_id
 * @param int|null $now
 * @return bool whether a booking was marked by this call
 */
function pg_booking_deposit_mark_paid($order_id, $now = null)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_booking_deposit_ready()) {
        return false;
    }

    $now = ($now === null) ? time() : (int) $now;
    $staff_id = db_value("SELECT staff_id FROM bookings WHERE order_id = '$order_id' AND paid_at = 0 LIMIT 1");

    // 0 is a booking no staff member takes, no value an order without one.
    if (!is_numeric($staff_id)) {
        return false;
    }

    $locked = pg_booking_staff_lock($staff_id);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');
    $before = db_item("SELECT id, service_id, staff_id, start_at, end_at, status, hold_until, " . pg_booking_row_takes_sql() . " AS takes FROM bookings WHERE order_id = '$order_id' AND paid_at = 0 LIMIT 1");
    $outcome = '';
    $result = false;

    if ($before) {
        $free = $locked && pg_booking_deposit_lapsed($before, $now) && pg_booking_deposit_time_free($before, $now);
        $outcome = pg_booking_deposit_outcome($before, $now, $free);
        $claim = null;
        $lane = 0;

        // Without a staff member and without a room or device nothing says
        // that the time is still free.
        if (((int) $staff_id <= 0) && ($outcome === 'rebook') && ((int) $before['takes'] !== 1)) {
            $outcome = 'lost';
        }

        if ((int) $before['takes'] === 1) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');

            if (in_array($outcome, array('confirm', 'rebook'), true)) {
                $claim = pg_booking_resource_claim_own($before['id'], $now, $outcome === 'confirm');

                if (($claim['answer'] !== 'ok') && (($outcome === 'rebook') || (($claim['answer'] === 'taken') && $claim['had']))) {
                    $outcome = 'lost';
                }

                $lane = ($claim['answer'] === 'ok') ? pg_booking_resource_lane($claim, $staff_id) : 0;

                if (((int) $staff_id <= 0) && ($lane <= 0) && ($outcome === 'rebook')) {
                    $outcome = 'lost';
                }
            }
        }

        $query = pg_booking_deposit_mark_paid_query($order_id, (string) $before['status'], $outcome, $now, pg_order_gift_card_short_ready(), $lane);
        $result = db_q($query['sql'], $query['params']);

        // The start was taken by a write that does not take the lock: the
        // unique key refused the slot, so the time is gone after all.
        if (!$result && ($outcome === 'rebook') && ((int) mysqli_errno(db::$con) === 1062)) {
            $outcome = 'lost';
            $query = pg_booking_deposit_mark_paid_query($order_id, (string) $before['status'], $outcome, $now, pg_order_gift_card_short_ready());
            $result = db_q($query['sql'], $query['params']);
        }
    }

    $changed = $result ? mysqli_affected_rows(db::$con) : 0;

    if ($before && ((int) $before['takes'] === 1)) {
        if (($claim !== null) && ($claim['answer'] === 'ok')) {
            pg_booking_resource_settle($claim, $changed > 0);
        }

        if (($changed > 0) && ($outcome === 'lost')) {
            pg_booking_resource_drop($before['id']);
        }
    }

    if ($locked) {
        pg_booking_staff_unlock($staff_id);
    }

    if ($before && !$result) {
        output_error('Query failed.');
    }

    if ($changed <= 0) {
        $status = $before ? (string) db_value("SELECT status FROM bookings WHERE id = '" . (int) $before['id'] . "' AND paid_at = 0") : '';

        return pg_booking_deposit_mark_again($before, $status) && pg_booking_deposit_mark_paid($order_id, $now);
    }

    $id = (int) $before['id'];
    $after = db_item("SELECT status, user_id, source FROM bookings WHERE id = '$id' LIMIT 1");
    $status = $after ? (string) $after['status'] : '';
    $event = pg_booking_deposit_event((string) $before['status'], $status);

    if ($outcome === 'lost') {
        log_activity(pg_log_lang(array(
            'string' => 'The deposit of booking #{var:1} was paid after its hold ran out and its time was taken: the booking waits as a request and the deposit awaits a refund.',
            'vars'   => $id,
        )), 'SYSTEM');
    }

    if ($event === 'created') {
        pg_booking_manage_give($id);

        if (function_exists('pg_booking_created')) {
            pg_booking_created($id, $status);
        }

        // The hold became a booking here, not in pg_booking_confirm(): a
        // signed-in person's own booking on the site makes its contact a lead
        // (first and last touch of the visitor journey). Without it the
        // booking still counted as an earlier act, so no later form made one.
        if ($after && function_exists('pg_lead_became_booking') && in_array((string) $after['source'], pg_lead_touch_booking_sources(), true)) {
            pg_lead_became_booking((int) $after['user_id'], $id);
        }
    } elseif (($event === 'confirmed') && function_exists('pg_booking_changed')) {
        pg_booking_changed($id, 'confirmed');
    }

    return true;
}

/**
 * What a deposit's order says of the booking it holds (pure but for lang()):
 * the facts both the receipt and View Order write.
 *
 * state is the booking's status, but 'lapsed' for a hold that ran out
 * (pg_booking_deposit_lapsed()) and 'lost' for a paid deposit whose time was
 * taken meanwhile, its refund made or not: neither has the time any more.
 * deposit is the whole pg_booking_deposit_view().
 *
 * @param array $row     pg_booking_message_row()
 * @param array $context zone, date_code, time_code
 * @param int   $now
 * @return array id, staff_id, service, when, start_at, end_at (Unix times),
 *               staff, state, deposit
 */
function pg_booking_deposit_order_facts($row, $context, $now)
{
    $times = pg_booking_message_times((int) $row['start_at'], (int) $row['end_at'], (string) $context['zone'], (string) $context['date_code'], (string) $context['time_code']);
    $state = (string) $row['status'];
    $deposit = pg_booking_deposit_view($row);

    if (pg_booking_deposit_lapsed($row, $now)) {
        $state = 'lapsed';
    } elseif (($deposit['state'] === 'refund') || (($state === 'requested') && ($deposit['paid_at'] > 0) && ($deposit['state'] === 'refunded'))) {
        $state = 'lost';
    }

    return array(
        'id'       => (int) $row['id'],
        'staff_id' => (int) $row['staff_id'],
        'service'  => trim((string) ($row['service_name'] ?? '')),
        'when'     => $times['date'] . ' ' . $times['time'] . ' (' . $times['zone'] . ')',
        'start_at' => (int) $row['start_at'],
        'end_at'   => (int) $row['end_at'],
        'staff'    => trim((string) ($row['staff_name'] ?? '')),
        'state'    => $state,
        'deposit'  => $deposit,
    );
}

/**
 * What became of the deposit, for the order's own pages: '' while it is paid
 * or waits for its payment, which the order says itself. Plain text.
 *
 * @param array $facts pg_booking_deposit_order_facts()
 * @return string
 */
function pg_booking_deposit_order_words($facts)
{
    return in_array($facts['deposit']['state'], array('refunded', 'partly', 'cancelled'), true) ? pg_booking_deposit_words($facts['deposit']) : '';
}

/**
 * The column a query on orders asks for the booking an order's deposit holds
 * (its id, 0 or NULL for none), so that an order without one costs its reader
 * no query of its own. It goes to pg_booking_deposit_of_order() as $booking_id.
 *
 * @return string SQL ending in AS deposit_booking_id
 */
function pg_booking_deposit_order_column()
{
    return (pg_booking_deposit_ready() ? '(SELECT MIN(bookings.id) FROM bookings WHERE bookings.order_id = orders.id)' : '0') . ' AS deposit_booking_id';
}

/**
 * The booking whose deposit an order charges, as it stands now, with the
 * order line the deposit is: the first one, as the order is written with that
 * line alone (pg_booking_deposit_order_write()). Null for any other order and
 * for a booking that is gone.
 *
 * @param int      $order_id
 * @param int|null $now
 * @param int|null $booking_id what the caller's own query read
 *                             (pg_booking_deposit_order_column()); null looks it up
 * @return array|null pg_booking_deposit_order_facts() with order_item_id
 */
function pg_booking_deposit_of_order($order_id, $now = null, $booking_id = null)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || (($booking_id !== null) && ((int) $booking_id <= 0)) || !pg_booking_deposit_ready()) {
        return null;
    }

    $row = pg_booking_message_row(($booking_id !== null) ? (int) $booking_id : (int) db_value("SELECT id FROM bookings WHERE order_id = '$order_id' ORDER BY id LIMIT 1"));

    if ($row === null) {
        return null;
    }

    // No links are drawn from these times, so none are asked for.
    $context = pg_booking_message_context(array('status' => 'cancelled') + $row);

    return pg_booking_deposit_order_facts($row, $context, ($now === null) ? time() : (int) $now)
        + array('order_item_id' => (int) db_value("SELECT MIN(id) FROM order_items WHERE order_id = '$order_id'"));
}

/**
 * The words under the deposit's line on the customer's receipt: the service,
 * the day and hour, the staff member, the status when there is one to read
 * and what became of the deposit. A time that is no longer held is not named
 * as booked. Plain text.
 *
 * @param array $facts pg_booking_deposit_order_facts()
 * @return string
 */
function pg_booking_deposit_receipt_words($facts)
{
    $deposit = pg_booking_deposit_order_words($facts);

    if (($facts['state'] === 'lost') && ($deposit !== '')) {
        return lang('Your payment arrived after the time we kept for you ran out, and the time is no longer held for you.') . ' ' . $deposit . '.';
    }

    if ($facts['state'] === 'lost') {
        return lang('Your payment arrived after the time we kept for you ran out, and the time is no longer held for you. Our team will get in touch with you about your deposit.');
    }

    $status = pg_booking_customer_status_label(($facts['state'] === 'lapsed') ? 'cancelled' : $facts['state']);

    return lang('Booking') . ': ' . implode(' · ', array_filter(array(pg_tr_data_text($facts['service']), $facts['when'], $facts['staff'], $status, $deposit), 'strlen'));
}

/**
 * The booking's part of the deposit line's grey line on View Order, a link to
 * the booking for who may open it. HTML.
 *
 * @param array $facts pg_booking_deposit_order_facts()
 * @param bool  $opens whether the viewer may open the booking
 * @return string
 */
function pg_booking_deposit_line_html($facts, $opens)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $words = h(implode(' · ', array_filter(array($facts['service'], $facts['when'], $facts['staff']), 'strlen')));

    if ($opens) {
        $words = '<a href="edit_booking.php?id=' . (int) $facts['id'] . '" class="pg-link-secondary">' . $words . '</a>';
    }

    if ($facts['state'] === 'lapsed') {
        $badge = '<span class="badge badge-subtle theme-danger">' . h(lang('Hold ran out')) . '</span>';
    } else {
        $badge = pg_booking_agenda_badge(($facts['state'] === 'lost') ? 'requested' : $facts['state']);
    }

    if (in_array($facts['deposit']['state'], array('refund', 'refunded', 'partly', 'cancelled'), true)) {
        $amounts = pg_booking_deposit_amounts($facts['deposit']);
        $badge .= ' <span class="badge badge-subtle ' . pg_booking_deposit_tone($facts['deposit']) . '">' . h(pg_booking_deposit_label($facts['deposit'])) . '</span>'
            . (($amounts !== '') ? ' ' . h($amounts) : '');
    }

    return h(lang('Booking')) . ': ' . $words . ' ' . $badge;
}

/**
 * The booking of an order's deposit for View Order.
 *
 * @param int   $order_id
 * @param array $user     validate_user()
 * @return array order item id => HTML; array() for an order without one
 */
function pg_booking_deposit_order_lines($order_id, $user)
{
    $facts = pg_booking_deposit_of_order($order_id);

    if ($facts === null) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $opens = pg_booking_agenda_scope_allows(pg_booking_agenda_user_scope($user), $facts['staff_id']);

    return array($facts['order_item_id'] => pg_booking_deposit_line_html($facts, $opens));
}
