<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The deposit payment of the booking widget. A service that asks for a
 * deposit (pg_booking_deposit_due()) does not book at the details step: the
 * details are written on the held row, the hold is kept for the payment,
 * the deposit order is written (pg_booking_deposit_order_write()) and the
 * widget shows the payment as a designed form's payment step does
 * (includes/fn/form_payment_step.php): the choices, the card driver's box,
 * a redirect driver's page coming back to booking_slots.php, and a refused
 * payment retried on the same order.
 *
 * A paid order confirms the booking from its completion
 * (pg_booking_deposit_mark_paid()); a payment that arrives after the hold
 * ran out books the time again while it is free, else the booking waits as
 * a request with its deposit awaiting a refund, and the visitor is told so.
 * "Paid on arrival" (offline payment) completes the order unpaid and the
 * booking becomes requested.
 *
 * The session keeps the open payment in software.booking_pay: booking_id,
 * order_id, page (the widget's page to come back to), driver, state, error.
 * It is the last one opened, so the form names its booking and Pay is refused
 * when another tab has opened or given back a payment since.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// What the deposit's order says went back, which pg_booking_deposit_view() reads.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_back.php');
// The unpaid deposit order of a booking that is cancelled.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_cancel_order.php');

/**
 * The fragment the widget's page is opened with after a payment, so the
 * widget asks for the payment's state (the page itself is the same for
 * everyone and may come from the page cache).
 */
const PG_BOOKING_PAY_FRAGMENT = 'pg-booking-payment';

/**
 * A booking's deposit as the screens show it. Pure.
 *
 * 'refund' is a paid deposit on an open request: only a payment that came
 * after the hold ran out and found the time taken leaves a request paid
 * (pg_booking_deposit_outcome() 'lost'). It awaits a refund, made by hand,
 * until the refund is on the order, staff confirm the booking (its time free
 * again) or cancel it.
 *
 * What went back is the order's to say (pg_booking_deposit_back()):
 * 'refunded', 'partly' and 'cancelled', and 'unpaid' once the payment was
 * taken back. bookings.paid_at keeps when the deposit was paid.
 *
 * @param array $row bookings row with order_id, paid_at, status and, as
 *                   pg_booking_deposit_rows() adds them, order_number and
 *                   deposit_back
 * @return array state ('none', 'unpaid', 'paid', 'refund', 'refunded',
 *               'partly' or 'cancelled'), paid_at, order_id, order_number (''
 *               when the order has none yet), back (deposit_back or array())
 */
function pg_booking_deposit_view($row)
{
    $row = is_array($row) ? $row : array();
    $order_id = (int) ($row['order_id'] ?? 0);
    $paid_at = (int) ($row['paid_at'] ?? 0);
    $number = (string) ($row['order_number'] ?? '');
    $back = is_array($row['deposit_back'] ?? null) ? $row['deposit_back'] : array();
    $state = (string) ($back['state'] ?? '');

    if ($order_id <= 0) {
        $state = 'none';
    } elseif (($paid_at > 0) && ((string) ($row['status'] ?? '') === 'requested') && !in_array($state, array('refunded', 'unpaid'), true)) {
        $state = 'refund';
    } elseif ($state === '') {
        $state = ($paid_at > 0) ? 'paid' : 'unpaid';
    }

    return array(
        'state'        => $state,
        'paid_at'      => $paid_at,
        'order_id'     => $order_id,
        'order_number' => (($number !== '') && ($number !== '0')) ? $number : '',
        'back'         => $back,
    );
}

/**
 * The words of a deposit's state: "Deposit paid", "Deposit not paid",
 * "Deposit awaiting refund", "Deposit refunded", "Deposit partly refunded",
 * "Deposit order cancelled", '' for a booking without a deposit order.
 * pg_booking_deposit_words() adds the amounts of a part refund.
 *
 * @param array $view pg_booking_deposit_view()
 * @return string
 */
function pg_booking_deposit_label($view)
{
    $state = (string) ($view['state'] ?? 'none');

    if ($state === 'paid') {
        return lang('Deposit paid');
    }

    if ($state === 'refund') {
        return lang('Deposit awaiting refund');
    }

    if ($state === 'refunded') {
        return lang('Deposit refunded');
    }

    if ($state === 'partly') {
        return lang('Deposit partly refunded');
    }

    if ($state === 'cancelled') {
        return lang('Deposit order cancelled');
    }

    return ($state === 'unpaid') ? lang('Deposit not paid') : '';
}

/**
 * The badge colour of a deposit's state: green when paid, red when it
 * awaits a refund or its order was cancelled, grey once it went back, amber
 * while unpaid or partly refunded.
 *
 * @param array $view pg_booking_deposit_view()
 * @return string
 */
function pg_booking_deposit_tone($view)
{
    $state = (string) ($view['state'] ?? 'none');

    if ($state === 'paid') {
        return 'theme-success';
    }

    if ($state === 'refunded') {
        return 'theme-secondary';
    }

    return in_array($state, array('refund', 'cancelled'), true) ? 'theme-danger' : 'theme-warning';
}

/**
 * The agenda's small mark of a booking's deposit, after its status badge:
 * a coin, coloured by pg_booking_deposit_tone(). '' for a booking without a
 * deposit order.
 *
 * @param array $row bookings row (order_id, paid_at, status, deposit_back)
 * @return string HTML
 */
function pg_booking_deposit_badge($row)
{
    $view = pg_booking_deposit_view($row);

    if ($view['state'] === 'none') {
        return '';
    }

    $label = pg_booking_deposit_words($view);

    return ' <span class="badge badge-subtle ' . pg_booking_deposit_tone($view) . '" title="' . h($label) . '">'
         . '<i class="bi bi-coin" aria-hidden="true"></i><span class="visually-hidden">' . h($label) . '</span></span>';
}

/**
 * Adds order_number and deposit_back (pg_booking_deposit_orders()) to booking
 * rows that point at a deposit order, with one query. Rows without the deposit columns are returned as they are.
 *
 * @param array $rows bookings rows
 * @return array
 */
function pg_booking_deposit_rows($rows)
{
    $rows = is_array($rows) ? $rows : array();
    $ids = array();

    foreach ($rows as $row) {
        if (is_array($row) && ((int) ($row['order_id'] ?? 0) > 0)) {
            $ids[(int) $row['order_id']] = true;
        }
    }

    $orders = $ids ? pg_booking_deposit_orders(array_keys($ids)) : array();

    foreach ($rows as $index => $row) {
        if (is_array($row) && array_key_exists('order_id', $row)) {
            $rows[$index]['order_number'] = $orders[(int) $row['order_id']]['order_number'] ?? '';
            $rows[$index]['deposit_back'] = $orders[(int) $row['order_id']]['deposit_back'] ?? array();
        }
    }

    return $rows;
}

/**
 * The deposit a widget booking of this service owes, or null: the store is
 * on, the columns are there and the service asks for one.
 *
 * @param array $service booking_services row
 * @return array|null pg_booking_deposit_due()
 */
function pg_booking_widget_deposit($service)
{
    if (!defined('ECOMMERCE') || (ECOMMERCE != true) || !pg_booking_deposit_ready()) {
        return null;
    }

    return pg_booking_deposit_due($service);
}

/**
 * The page path the widget came from, kept for the return after a payment
 * page: a path of this site only. Pure apart from PATH.
 *
 * @param mixed $page
 * @return string
 */
function pg_booking_pay_page($page)
{
    $page = is_string($page) ? $page : '';

    return pg_safe_redirect_path((strpos($page, '/') === 0) ? $page : '', PATH);
}

/* ---------------------------------------------------------------------------
   The session's open payment
   --------------------------------------------------------------------------- */

function pg_booking_pay_pending()
{
    $pending = $_SESSION['software']['booking_pay'] ?? null;

    return (is_array($pending) && ((int) ($pending['order_id'] ?? 0) > 0) && ((int) ($pending['booking_id'] ?? 0) > 0)) ? $pending : null;
}

function pg_booking_pay_pending_set(array $pending)
{
    $_SESSION['software']['booking_pay'] = $pending;
}

function pg_booking_pay_pending_forget()
{
    unset($_SESSION['software']['booking_pay']);
}

/**
 * Keeps a held booking's time for the payment: a live hold, or one that ran
 * out while the day still offers its time, holds again for the policy's
 * minutes. False when the row is no longer a hold or its time is gone.
 *
 * It runs under the staff member's lock, as pg_booking_insert() does: a hold
 * that ran out counts as free there, so without the lock another visitor's
 * hold on an overlapping time could be written between the check and the
 * write, and both would stand. The write must change the row: a hold removed
 * or cancelled meanwhile (pg_booking_clear_expired_hold()) is not kept. The
 * room or device the service needs is held on with it, or taken again for a
 * hold that ran out.
 *
 * @param int $booking_id
 * @param int $now
 * @return bool
 */
function pg_booking_pay_keep_hold($booking_id, $now)
{
    pg_widget_load('booking');
    $staff_id = db_value("SELECT staff_id FROM bookings WHERE id = '" . (int) $booking_id . "' LIMIT 1");

    // 0 is a booking no staff member takes, no value one that is gone.
    if (!is_numeric($staff_id) || !pg_booking_staff_lock($staff_id)) {
        return false;
    }

    $row = db_item("SELECT id, service_id, staff_id, start_at, end_at, status, hold_until FROM bookings WHERE id = '" . (int) $booking_id . "' LIMIT 1");
    $policy = pg_booking_widget_policy();
    $kept = false;

    if ($row && ($row['status'] === 'held')
        && (((int) $row['hold_until'] >= (int) $now)
            || pg_booking_widget_still_offered((int) $row['service_id'], (int) $row['staff_id'], (int) $row['start_at'], $now, $policy, $row))) {
        $until = (int) $now + (max(1, (int) $policy['hold_minutes']) * 60);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resources.php');

        $kept = pg_booking_row_write($booking_id, function ($and, $lane = '') use ($booking_id, $until, $now) {
            $result = db_q("UPDATE bookings SET hold_until = ?, updated_at = ?" . $lane . " WHERE id = ? AND status = 'held'" . $and,
                array($until, (int) $now, (int) $booking_id));

            // A repeat in the same second changes no value, so MySQL counts no
            // changed row: the row is read back then.
            return ($result && ((mysqli_affected_rows(db::$con) === 1)
                || ((int) db_value("SELECT COUNT(*) FROM bookings WHERE id = '" . (int) $booking_id . "' AND status = 'held' AND hold_until = '" . $until . "'") === 1))) ? 'ok' : 'changed';
        }, function ($write) use ($booking_id, $row, $staff_id, $now) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_resource_take.php');
            return pg_booking_resource_write(pg_booking_resource_claim_own($booking_id, $now, (int) $row['hold_until'] >= (int) $now), $staff_id, $write);
        }) === 'ok';
    }

    pg_booking_staff_unlock($staff_id);

    return $kept;
}

/**
 * The details step of a service with a deposit: the visitor's details go on
 * the held row, the hold is kept for the payment, the deposit order is
 * written and the answer carries the payment.
 *
 * @param int   $booking_id the session's hold
 * @param array $customer   pg_booking_customer() columns
 * @param mixed $page       the widget's page path
 * @param int   $now
 * @return array the confirm answer: status pay with pay.html, or an error
 */
function pg_booking_pay_start($booking_id, $customer, $page, $now)
{
    $failed = array('ok' => false, 'error' => 'failed', 'message' => lang('Something went wrong. Please try again.'));

    // No deposit is asked while the shop's prices are carried over to another
    // base currency.
    if (pg_base_move_sale_held()) {
        return array('message' => pg_base_move_sale_text()) + $failed;
    }

    db_q("UPDATE bookings SET user_id = ?, name = ?, email = ?, phone = ?, notes = ?, updated_at = ? WHERE id = ? AND status = 'held'",
        array($customer['user_id'], $customer['name'], $customer['email'], $customer['phone'], $customer['notes'], (int) $now, (int) $booking_id)) or output_error('Query failed.');

    $order_id = pg_booking_deposit_order_write($booking_id);

    if ($order_id <= 0) {
        log_activity(pg_log_lang(array('string' => 'The deposit order of booking #{var:1} could not be written.', 'vars' => array((int) $booking_id))));
        return $failed;
    }

    $pending = pg_booking_pay_pending();

    if (($pending === null) || ((int) $pending['order_id'] !== $order_id)) {
        $pending = array('booking_id' => (int) $booking_id, 'order_id' => $order_id, 'driver' => '', 'state' => array(), 'error' => '');
        $pending['priced'] = pg_base_move_order_note($order_id);
    }

    $pending['page'] = pg_booking_pay_page($page);
    pg_booking_pay_pending_set($pending);

    return array('ok' => true, 'status' => 'pay', 'pay' => array('html' => pg_booking_pay_html()));
}

/**
 * The payment of the session's open deposit: the amount, the choices, the
 * reason the last attempt was refused (said once) and a Pay button, posted
 * to booking_slots.php. '' when nothing is open.
 *
 * @return string
 */
function pg_booking_pay_html()
{
    $pending = pg_booking_pay_pending();
    $order = ($pending !== null) ? db_item("SELECT * FROM orders WHERE id = '" . (int) $pending['order_id'] . "'") : null;

    if (!is_array($order)) {
        return '';
    }

    $settled = pg_booking_pay_settle($pending, $order, false);

    // The service asks for no such deposit any more: said once.
    if ($settled['gone']) {
        pg_booking_pay_pending_forget();

        return '<div class="alert alert-warning" role="alert">' . h($settled['error']) . '</div>';
    }

    $pending = $settled['pending'];
    $order = $settled['order'];
    $methods = pg_form_payment_methods($order['offline_payment_allowed'] ?? 0, $order);
    $error = ((string) ($pending['error'] ?? '') !== '') ? (string) $pending['error'] : $settled['error'];

    if ((string) ($pending['error'] ?? '') !== '') {
        $pending['error'] = '';
        pg_booking_pay_pending_set($pending);
    }

    if (isset($methods['Offline Payment'])) {
        $methods['Offline Payment'] = lang('Pay on arrival');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_buyer.php');
    $buyer = pg_form_payment_buyer_html($methods, $order, 'pg-booking-pay');

    $html = '<form id="pg-booking-pay" action="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/booking_slots.php') . '" method="post" data-pg-booking-pay>'
          . get_token_field() . '<input type="hidden" name="pg_booking_pay" value="1">'
          . '<input type="hidden" name="pg_booking_pay_booking" value="' . (int) $pending['booking_id'] . '">'
          . '<input type="hidden" name="pg_booking_pay_page" value="' . h((string) ($pending['page'] ?? '')) . '">'
          . '<p>' . h(pg_booking_pay_line(db_item("SELECT status, hold_until, start_at FROM bookings WHERE id = '" . (int) $pending['booking_id'] . "' LIMIT 1"), time())) . '</p>';

    if (pg_form_payment_may_be_paid($order, $pending)) {
        $html .= '<div class="alert alert-info" role="status">' . h(lang('If you have just paid, the payment may take a moment to be confirmed. Reload this page before paying again.')) . '</div>';
    }

    $step = pg_form_payment_step_html(array(
        'amount'       => _pg_form_payment_money($order['total']),
        'methods'      => $methods,
        'chosen'       => $buyer['chosen'],
        'buyer'        => $buyer['html'],
        'box'          => _pg_form_payment_box($methods, $order, (int) $order['total']),
        'error'        => $error,
        'offline_note' => lang('Paying on arrival sends your booking as a request; we confirm it by e-mail.'),
    ));

    return $html . $step
         . (($methods !== array()) ? '<button type="submit" class="btn btn-primary">' . h(lang('Pay')) . '</button>' : '')
         . '</form>';
}

/**
 * The line over the deposit's payment. Once the hold ran out nothing keeps
 * the time: it is named, and Pay tries to hold it again before it charges
 * (pg_booking_pay_keep_hold()).
 *
 * @param array|null $row bookings row: status, hold_until, start_at
 * @param int        $now
 * @return string
 */
function pg_booking_pay_line($row, $now)
{
    if (!is_array($row) || !pg_booking_deposit_lapsed($row, $now)) {
        return lang('A deposit is asked for this service. Your time is kept while you pay.');
    }

    $zone = pg_booking_widget_policy()['zone'];
    $start = (new DateTime('@' . (int) $row['start_at']))->setTimezone(new DateTimeZone($zone));

    // Noon of the day in the server's own zone, which the long date reads.
    return lang(array('string' => 'We no longer keep {var:1} for you: the time to pay ran out. When you press Pay, we try to keep it again before anything is charged.',
        'vars' => array(_pg_sw_long_date(strtotime($start->format('Y-m-d') . ' 12:00:00')) . ' ' . pg_booking_with_zone(pg_booking_time_label((int) $row['start_at'], $zone), $zone))));
}

/* ---------------------------------------------------------------------------
   booking_slots.php: the charge, the return and the state
   --------------------------------------------------------------------------- */

/**
 * Settles the open deposit with the shop's base currency before it is shown
 * or charged (pg_base_move_deposit_settle()); a changed note is kept in the
 * session.
 *
 * @param array $pending pg_booking_pay_pending()
 * @param array $order   the orders row
 * @param bool  $pay     Pay was pressed
 * @return array pending, order, error, gone
 */
function pg_booking_pay_settle(array $pending, array $order, $pay)
{
    $settled = pg_base_move_deposit_settle($pending, $order, $pay);

    if ($settled['pending'] !== $pending) {
        pg_booking_pay_pending_set($settled['pending']);
    }

    return $settled;
}

/**
 * Charges the session's open deposit with the chosen method: the hold is
 * kept first, offline payment completes the order unpaid and sends the
 * booking as a request, a driver's authorize() completes the order, sends
 * the visitor to its page or is refused.
 *
 * @param string $method
 * @param string $token  the card service's token
 * @param int    $now
 * @return array pg_form_payment_answer_outcome()
 */
function pg_booking_pay_charge($method, $token, $now)
{
    $pending = pg_booking_pay_pending();

    // Held to the end of the request, as a form's fee holds it: the service's
    // message waits, or this request finds the order it completed.
    if (($pending !== null) && !pg_payment_order_lock($pending['order_id'])) {
        return array('outcome' => 'failed', 'error' => pg_payment_wait_busy_sentence());
    }

    $order = ($pending !== null) ? db_item("SELECT * FROM orders WHERE id = '" . (int) $pending['order_id'] . "'") : null;

    if (!is_array($order)) {
        return array('outcome' => 'failed', 'error' => lang('The payment could not be found.'));
    }

    if ($order['status'] !== 'incomplete') {
        return array('outcome' => 'complete', 'status' => 'paid');
    }

    if (!isset(pg_form_payment_methods($order['offline_payment_allowed'], $order)[(string) $method])) {
        return array('outcome' => 'failed', 'error' => lang('Please choose a payment method.'));
    }

    $settled = pg_booking_pay_settle($pending, $order, true);

    if ($settled['error'] !== '') {
        return array('outcome' => 'failed', 'error' => $settled['error']);
    }

    if (!pg_booking_pay_keep_hold((int) $pending['booking_id'], $now)) {
        // A payment sent before may have been taken all the same: nobody is
        // asked to pick another time, and pay for it, before that is known.
        $earlier = pg_form_payment_earlier($order, '', $pending);

        if ($earlier !== null) {
            return $earlier;
        }

        return array('outcome' => 'expired', 'error' => lang('The time we kept for you ran out and is no longer free. Please pick another one.'));
    }

    $key = ($method === 'Offline Payment') ? '' : pg_payment_order_driver((string) $method, (string) ECOMMERCE_PAYMENT_GATEWAY);
    $earlier = pg_form_payment_earlier($order, $key, $pending);

    if ($earlier !== null) {
        return $earlier;
    }

    if ($method === 'Offline Payment') {
        $outcome = pg_form_payment_finish($order, $method, '', 'paid', array(), '');
        $booking = db_item("SELECT * FROM bookings WHERE id = '" . (int) $pending['booking_id'] . "' LIMIT 1");
        $done = is_array($booking) ? pg_booking_confirm($booking, 'requested', $now) : array('answer' => 'expired');

        if ($done['answer'] !== 'ok') {
            log_activity(pg_log_lang(array('string' => 'Booking #{var:1} to be paid on arrival was no longer held; its order {var:2} was completed.', 'vars' => array((int) $pending['booking_id'], (int) $order['id']))), 'SYSTEM');
        }

        return $outcome;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_payment_buyer.php');
    $asked = pg_form_payment_buyer_ask($method, $order);

    if ($asked !== null) {
        return $asked;
    }

    $result = db_q(pg_order_lines_sql(), array((string) $order['id'])) or output_error('Query failed.');
    $lines = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $lines[] = $row;
    }

    // A service that posts the visitor back (Pay With iyzico, a 3-D Secure
    // page) sends a cross-site POST to booking_slots.php, which a Lax session
    // cookie does not follow: the return would find no open deposit, and the
    // new session's cookie would replace the visitor's. As the checkout does.
    if (pg_payment_return_mode($key) !== '') {
        pg_session_cookie_allow_cross_site();
    }

    $total = (int) $order['total'];
    $answer = pg_payment_call($key, 'authorize', array($order, $total, array(
        'token'         => (string) $token,
        'recurring'     => false,
        'subtotal'      => $total,
        'discount'      => 0,
        'charged_lines' => $lines,
        'charges'       => array('shipping' => 0, 'surcharge' => 0),
        'lines'         => $lines,
        'ship_to'       => array(),
        'customer_id'   => (int) $order['user_id'],
        'ip'            => pg_auth_request_address(),
        'basket_id'     => 'booking-' . (int) $pending['booking_id'],
        'return_url'    => URL_SCHEME . HOSTNAME . pg_tr_script_url(PATH . SOFTWARE_DIRECTORY . '/booking_slots.php?mode=' . pg_form_payment_back_mode($key)),
    ) + pg_form_payment_keeps($order, $method, $key)));

    $pending['driver'] = $key;
    $pending['state'] = $answer['state'];
    pg_booking_pay_pending_set($pending);

    return pg_form_payment_answered($order, $method, $answer, $key, false);
}

/**
 * Ends the request for an outcome: a payment page is shown; anything else
 * goes back to the widget's page, which asks for the payment's state.
 *
 * @param array $outcome
 */
function pg_booking_pay_respond($outcome)
{
    $pending = pg_booking_pay_pending();
    $page = ($pending !== null) ? (string) ($pending['page'] ?? '') : '';

    if ($outcome['outcome'] === 'redirect') {
        if ($outcome['html'] !== '') {
            echo $outcome['html'];
        } else {
            header('Location: ' . $outcome['redirect_url']);
        }

        exit();
    }

    if ($pending !== null) {
        if ($outcome['outcome'] === 'complete') {
            pg_booking_pay_paid($pending);
        } elseif ($outcome['outcome'] === 'expired') {
            $_SESSION['software']['booking_paid'] = -1;
            pg_booking_pay_pending_forget();
            pg_booking_pay_forget_hold((int) $pending['booking_id']);
        } else {
            $pending['error'] = $outcome['error'];
            pg_booking_pay_pending_set($pending);
        }
    }

    header('Location: ' . URL_SCHEME . HOSTNAME . pg_booking_pay_page($page) . '#' . PG_BOOKING_PAY_FRAGMENT);
    exit();
}

/**
 * The open deposit is paid: kept for the widget's next question and for a
 * return sent later (pg_booking_pay_back()), and no longer open.
 *
 * @param array $pending pg_booking_pay_pending()
 */
function pg_booking_pay_paid(array $pending)
{
    $_SESSION['software']['booking_paid'] = (int) $pending['booking_id'];
    $_SESSION['software']['booking_pay_back'] = array('mode' => pg_form_payment_back_mode((string) ($pending['driver'] ?? '')),
        'booking_id' => (int) $pending['booking_id'], 'page' => (string) ($pending['page'] ?? ''));
    pg_booking_pay_pending_forget();
}

/**
 * Forgets the session's hold when it is this booking's: another tab may hold
 * a different time since, which stays held.
 *
 * @param int $booking_id
 */
function pg_booking_pay_forget_hold($booking_id)
{
    if ((int) ($_SESSION['software']['booking_hold'] ?? 0) === (int) $booking_id) {
        unset($_SESSION['software']['booking_hold'], $_SESSION['software']['booking_hold_slot']);
    }
}

/**
 * Whether this session is told the end of a booking's payment for the first
 * time, and keeps that it was told.
 *
 * @param int $booking_id
 * @return bool
 */
function pg_booking_pay_end_first($booking_id)
{
    $first = ((int) ($_SESSION['software']['booking_pay_done'] ?? 0) !== (int) $booking_id);
    $_SESSION['software']['booking_pay_done'] = (int) $booking_id;

    return $first;
}

/**
 * Whether the payment a form was drawn for is the session's open one. Pure.
 *
 * @param array|null $pending pg_booking_pay_pending()
 * @param mixed      $booking the posted pg_booking_pay_booking
 * @return bool
 */
function pg_booking_pay_form_matches($pending, $booking)
{
    return is_array($pending) && is_scalar($booking) && ((int) $booking > 0) && ((int) $booking === (int) ($pending['booking_id'] ?? 0));
}

/**
 * Keeps, for the widget's next question, that a payment form was refused
 * before anything was charged. The payment another tab has open stays. A form
 * sent again for the booking this session has just paid shows its end again.
 *
 * @param mixed $booking the posted pg_booking_pay_booking
 */
function pg_booking_pay_refuse($booking)
{
    $booking = is_scalar($booking) ? (int) $booking : 0;
    $ended = array((int) ($_SESSION['software']['booking_paid'] ?? 0), (int) ($_SESSION['software']['booking_pay_done'] ?? 0));

    if (($booking > 0) && (pg_booking_pay_pending() === null) && in_array($booking, $ended, true)) {
        $_SESSION['software']['booking_paid'] = $booking;
        return;
    }

    $_SESSION['software']['booking_pay_refused'] = true;
}

/**
 * Pay from the widget's payment (a form post with the form token).
 *
 * @param int $now
 */
function pg_booking_pay_retry($now)
{
    $booking = $_POST['pg_booking_pay_booking'] ?? 0;

    if (!pg_booking_pay_form_matches(pg_booking_pay_pending(), $booking)) {
        pg_booking_pay_refuse($booking);
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_booking_pay_page($_POST['pg_booking_pay_page'] ?? '') . '#' . PG_BOOKING_PAY_FRAGMENT);
        exit();
    }

    pg_booking_pay_respond(pg_booking_pay_charge(
        (isset($_POST['payment_method']) && is_string($_POST['payment_method'])) ? $_POST['payment_method'] : '',
        (isset($_POST['payment_token']) && is_string($_POST['payment_token'])) ? $_POST['payment_token'] : '',
        $now));
}

/**
 * The deposit this visit has paid that a payment's return address leads back
 * to: a service can send the visitor back twice. Pure.
 *
 * @param mixed $paid $_SESSION['software']['booking_pay_back']
 * @param mixed $mode the return mode of the request
 * @return array|null null when the service of this mode took no such payment
 */
function pg_booking_pay_back($paid, $mode)
{
    return (is_array($paid) && is_string($mode) && ($mode !== '') && ((string) ($paid['mode'] ?? '') === $mode) && ((int) ($paid['booking_id'] ?? 0) > 0)) ? $paid : null;
}

/**
 * The visitor is back from a driver's 3-D Secure or hosted page
 * (booking_slots.php?mode=<return mode>): the driver finishes the payment.
 */
function pg_booking_pay_return()
{
    $pending = pg_booking_pay_pending();
    $key = ($pending !== null) ? (string) $pending['driver'] : '';
    $paid = ($pending === null) ? pg_booking_pay_back($_SESSION['software']['booking_pay_back'] ?? null, $_GET['mode'] ?? '') : null;

    // Paid already: the widget says its end again.
    if ($paid !== null) {
        $_SESSION['software']['booking_paid'] = (int) $paid['booking_id'];
        header('Location: ' . URL_SCHEME . HOSTNAME . pg_booking_pay_page($paid['page'] ?? '') . '#' . PG_BOOKING_PAY_FRAGMENT);
        exit();
    }

    // Held to the end of the request, as the checkout's own return is.
    if ($pending !== null) {
        pg_payment_order_lock($pending['order_id']);
    }

    $order = ($pending !== null) ? db_item("SELECT * FROM orders WHERE id = '" . (int) $pending['order_id'] . "'") : null;

    if (!is_array($order) || ($key === '') || (($_GET['mode'] ?? '') !== pg_form_payment_back_mode($key))) {
        output_error(lang('The payment could not be found.'));
    }

    if ($order['status'] !== 'incomplete') {
        pg_booking_pay_respond(array('outcome' => 'complete', 'status' => 'paid'));
    }

    // As a form's fee does (pg_form_payment_return()).
    if (!pg_payment_can($key, 'complete')) {
        pg_booking_pay_respond(array('outcome' => 'failed', 'error' => ''));
    }

    $answer = pg_payment_call($key, 'complete', array($order, (int) $order['total'], $_POST, $pending['state']));
    $pending['state'] = $answer['state'];
    $pending['refused'] = pg_form_payment_refused_id($order, $answer);
    pg_booking_pay_pending_set($pending);

    pg_booking_pay_respond(pg_form_payment_answered($order, (string) $order['payment_method'], $answer, $key, true));
}

/**
 * The widget's question after a payment: a payment form refused because it
 * was not the open one, the payment still open (its markup and its time, which
 * Back gives back), its end (the booking's closing words) or nothing.
 *
 * @param bool $waiting the page was opened at its plain address by a browser
 *                      with a payment waiting: an open payment is answered
 *                      while its hold lives alone, and a refusal is left to
 *                      the page it is meant for
 * @return array
 */
function pg_booking_pay_state_request($waiting = false)
{
    pg_widget_load('booking');

    if (!$waiting && !empty($_SESSION['software']['booking_pay_refused'])) {
        unset($_SESSION['software']['booking_pay_refused']);

        return array('ok' => true, 'state' => 'other_window', 'message' => lang('Nothing was charged: the payment on this page is no longer open. Please pick a time again, or go on in the window where you picked another time.'));
    }

    $pending = pg_booking_pay_pending();

    if ($pending !== null) {
        $order = db_item("SELECT status FROM orders WHERE id = '" . (int) $pending['order_id'] . "'");

        if (is_array($order) && ($order['status'] === 'incomplete')) {
            $row = db_item("SELECT service_id, staff_id, status, order_id, paid_at, start_at, hold_until FROM bookings WHERE id = '" . (int) $pending['booking_id'] . "' LIMIT 1");

            if ($waiting && (!is_array($row) || ($row['status'] !== 'held') || pg_booking_deposit_lapsed($row, time()))) {
                return array('ok' => true, 'state' => 'none');
            }

            return array('ok' => true, 'state' => 'open', 'pay' => array('html' => pg_booking_pay_html()),
                'hold' => is_array($row) ? array('service' => (int) $row['service_id'], 'staff' => (int) $row['staff_id'], 'start' => (int) $row['start_at']) : null,
                'when' => pg_booking_pay_done_time($row, pg_booking_widget_policy()['zone'], time()));
        }

        pg_booking_pay_paid($pending);
    }

    $paid = (int) ($_SESSION['software']['booking_paid'] ?? 0);
    unset($_SESSION['software']['booking_paid']);

    if ($paid < 0) {
        return array('ok' => true, 'state' => 'expired', 'message' => lang('The time we kept for you ran out and is no longer free. Please pick another one.'));
    }

    if ($paid === 0) {
        return array('ok' => true, 'state' => 'none');
    }

    $first = pg_booking_pay_end_first($paid);

    // The hold is a booking (or a request) now.
    pg_booking_pay_forget_hold($paid);
    $row = db_item("SELECT id, status, order_id, paid_at, start_at, hold_until FROM bookings WHERE id = '$paid' LIMIT 1");

    // The link to change the booking is given once: Pay sent again for the
    // same booking gets the closing words without it. A deposit awaiting its
    // refund confirms nothing and gets none.
    return array('ok' => true, 'state' => 'done', 'status' => is_array($row) ? (string) $row['status'] : '',
        'message' => pg_booking_pay_done_text($row, pg_booking_texts()),
        'when' => pg_booking_pay_done_time($row, pg_booking_widget_policy()['zone'], time()),
        'manage' => ($first && is_array($row) && (pg_booking_deposit_view($row)['state'] !== 'refund')) ? pg_booking_widget_manage($paid, time()) : null);
}

/**
 * The day and the hour beside the closing words, and over a payment still
 * open, as a hold's answer gives them: null for a booking that does not hold
 * its time (cancelled, a hold that ran out, or a deposit that came after the
 * time was taken).
 *
 * @param array|null $row  bookings row: status, order_id, paid_at, start_at,
 *                         hold_until
 * @param string     $zone the site's time zone
 * @param int        $now
 * @return array|null day (YYYY-MM-DD) and label (the hour)
 */
function pg_booking_pay_done_time($row, $zone, $now)
{
    pg_widget_load('booking');

    if (!is_array($row) || ((string) $row['status'] === 'cancelled') || pg_booking_deposit_lapsed($row, $now) || (pg_booking_deposit_view($row)['state'] === 'refund')) {
        return null;
    }

    $start = (new DateTime('@' . (int) $row['start_at']))->setTimezone(new DateTimeZone($zone));

    return array('day' => $start->format('Y-m-d'), 'label' => pg_booking_time_label((int) $row['start_at'], $zone));
}

/**
 * The words that end a paid booking in the widget. A booking whose
 * payment came after its hold ran out and found the time taken (a deposit
 * awaiting a refund) or one cancelled meanwhile is told the truth: the time
 * is no longer held and the team gets in touch about the deposit. A card
 * payment still being confirmed leaves the row held: it reads as a request,
 * confirmed when the service's message completes the order.
 *
 * @param array|null $row   bookings row: id, status, order_id, paid_at
 * @param array      $texts as pg_booking_texts()
 * @return string
 */
function pg_booking_pay_done_text($row, $texts)
{
    pg_widget_load('booking');
    $row = is_array($row) ? $row : array();
    $status = (string) ($row['status'] ?? '');

    if (($status === 'cancelled') || (pg_booking_deposit_view($row)['state'] === 'refund')) {
        return lang('Your payment arrived after the time we kept for you ran out, and the time is no longer held for you. Our team will get in touch with you about your deposit.');
    }

    return pg_booking_widget_done_text(($status === 'confirmed') ? 'confirmed' : 'requested', $texts, (int) ($row['id'] ?? 0));
}
