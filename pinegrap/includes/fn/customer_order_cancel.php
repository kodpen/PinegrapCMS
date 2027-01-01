<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Until when a customer may cancel their own order: while nothing of it has
 * been handed over, used or begun, a proof they approved and a parcel closed
 * for pickup included. The order page and the cancellation
 * (process_order_cancellation()) both ask pg_customer_order_cancel_answer(),
 * and say its reason in the same words. What an answer could not read, since
 * it is deleted, never gives the money back by itself: staff refund it.
 * Staff, the API and the jobs are not asked here.
 *
 * Loaded by who asks. Whether customers may cancel at all is
 * pg_customer_cancel_on(); whose order it is, is the caller's question.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_online.php');

/**
 * Whether the customer may cancel this placed order now, and if not, why.
 *
 * @param int      $order_id
 * @param int|null $now unix time
 * @return array can (bool), reason (pg_customer_order_cancel_decide()), line
 *               (the name of the line that closes it, '' when none has to be
 *               named), url (the booking's own page, '' for none), unread
 *               (bool: the order may be cancelled, but what would have closed
 *               it could not be read, so its refund is staff's to make)
 */
function pg_customer_order_cancel_answer($order_id, $now = null)
{
    $order_id = (int) $order_id;
    $now = ($now === null) ? time() : (int) $now;
    $order = db_item(
        "SELECT orders.id, " . (pg_schema_has('orders', 'type') ? 'orders.type' : "'' AS type") . ",
            " . pg_order_paid_access_settled_sql() . " AS paid
        FROM orders
        WHERE orders.id = '" . $order_id . "'");
    $goods_close = !defined('ECOMMERCE_ORDER_CANCEL_UNTIL_SHIPPED') || (ECOMMERCE_ORDER_CANCEL_UNTIL_SHIPPED !== false);

    $lines = pg_customer_order_cancel_lines($order_id, $now);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    $parcels = $goods_close ? pg_order_parcels_left($order_id) : array('left' => array(), 'label' => array());

    $facts = pg_customer_order_cancel_facts((array) $order, $lines, array_column($parcels['left'], 'ship_to_id'), $goods_close);
    $facts['label'] = $parcels['label'] !== array();
    $facts['booking'] = pg_customer_order_cancel_booking($order_id, $now);
    $facts['form_fee'] = pg_customer_order_cancel_form_fee($order_id);
    $facts['unread'] = ($facts['booking'] === null) && !$facts['form_fee']
        && pg_customer_order_cancel_record_missing(array_column($lines, 'product_id'));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
    $facts['pickup_closed'] = $goods_close && pg_pack_order_pickup_closed($order_id);
    $facts['approved'] = $goods_close ? pg_customer_order_cancel_approved($order_id) : null;

    return pg_customer_order_cancel_decide($facts, $now);
}

/**
 * The first line of the order whose proof is approved: goods made to order
 * are in the making from then on, whoever approved it and whether or not the
 * order is paid. A newer version that waits again changes nothing about it. A
 * line given back whole is left out.
 *
 * @param int $order_id
 * @return string|null the line's name; null when no proof is approved
 */
function pg_customer_order_cancel_approved($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

    if (!pg_order_proofs_ready()) {
        return null;
    }

    $line = db_item(
        "SELECT order_items.product_name, " . pg_order_line_title_sql() . " AS short_description
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . "
            AND EXISTS (SELECT 1 FROM order_item_proofs AS proof_approved
                WHERE (proof_approved.order_item_id = order_items.id) AND (proof_approved.status = 'approved'))
            AND NOT " . pg_order_proof_line_given_back_sql('order_items') . "
        ORDER BY order_items.id LIMIT 1");

    return is_array($line) && isset($line['product_name'])
        ? pg_product_store_name((string) $line['short_description'], (string) $line['product_name']) : null;
}

/**
 * The answer from the facts. The strictest reason decides, whatever line of
 * the order it comes from. Pure.
 *
 * Reasons, strictest first: booking (the order is a booking's deposit),
 * form_fee (a form's), used (a ticket was used, or a gift card spent), begun
 * (an event began), delivered (a file, a membership, a gift card or an
 * Email Page, given when the order was paid), label_ready (a bought label
 * whose parcel is still in the shop), shipped (a parcel that left),
 * handed_over (left the shop without a parcel), parcel_ready (a parcel is
 * closed for the buyer to fetch), proof_approved (it is being made as the
 * buyer approved).
 *
 * @param array $facts pg_customer_order_cancel_facts(), with booking (null,
 *                     or its page's address, '' when it has none),
 *                     form_fee (bool), label (bool, a bought label waits:
 *                     pg_order_parcels_left()), pickup_closed (bool, a
 *                     parcel waits to be fetched:
 *                     pg_pack_order_pickup_closed()), approved (null, or the name
 *                     of a line: pg_customer_order_cancel_approved()) and unread (bool, its record is
 *                     missing: pg_customer_order_cancel_record_missing())
 * @param int   $now   unix time
 * @return array pg_customer_order_cancel_answer()
 */
function pg_customer_order_cancel_decide(array $facts, $now)
{
    $closed = function ($reason, $line = '', $url = '') {
        return array('can' => false, 'reason' => $reason, 'line' => $line, 'url' => $url, 'unread' => false);
    };

    if ($facts['booking'] !== null) {
        return $closed('booking', '', (string) $facts['booking']);
    }

    if ($facts['form_fee']) {
        return $closed('form_fee');
    }

    $reasons = array(
        'used'      => function ($line) { return $line['used']; },
        'begun'     => function ($line) use ($now) { return ($line['begins'] !== null) && ($line['begins'] <= $now); },
        'delivered' => function ($line) use ($facts) { return $facts['paid'] && $line['given_when_paid']; },
    );

    if ($facts['goods_close']) {
        $reasons['label_ready'] = function () use ($facts) { return !empty($facts['label']); };
        $reasons['shipped'] = function ($line) { return $line['shipped']; };
        $reasons['handed_over'] = function ($line) { return $line['handed_over']; };
    }

    foreach ($reasons as $reason => $closes) {
        foreach ($facts['lines'] as $line) {
            if ($closes($line)) {
                // A label is the order's, and so is a parcel of an order with
                // one line.
                return $closed($reason, (($reason === 'label_ready') || (($reason === 'shipped') && (count($facts['lines']) < 2))) ? '' : (string) $line['name']);
            }
        }
    }

    // A label or a parcel whose address no line names any more.
    if ($facts['goods_close'] && !empty($facts['label'])) {
        return $closed('label_ready');
    }

    if ($facts['goods_close'] && $facts['parcel']) {
        return $closed('shipped');
    }

    if ($facts['goods_close'] && !empty($facts['pickup_closed'])) {
        return $closed('parcel_ready');
    }

    if ($facts['goods_close'] && (($facts['approved'] ?? null) !== null)) {
        return $closed('proof_approved', (string) $facts['approved']);
    }

    $unread = !empty($facts['unread']) || !$facts['lines'] || in_array(true, array_column($facts['lines'], 'unread'), true);

    return array('can' => true, 'reason' => '', 'line' => '', 'url' => '', 'unread' => $unread);
}

/**
 * What the order's rows say about each line. Pure.
 *
 * @param array $order       type, paid (nothing is owed any more)
 * @param array $lines       pg_customer_order_cancel_lines()
 * @param array $parcels     the ship_to_id of each parcel that left
 *                           (pg_order_parcels_left()), 0 for one of the
 *                           whole order
 * @param bool  $goods_close whether goods that left the shop close the order
 *                           (ECOMMERCE_ORDER_CANCEL_UNTIL_SHIPPED)
 * @return array paid, parcel, goods_close, lines: name, used, begins (unix
 *               time or null), given_when_paid, shipped, handed_over,
 *               unread (what decides about it is deleted or has no day)
 */
function pg_customer_order_cancel_facts(array $order, array $lines, array $parcels, $goods_close)
{
    $parcels = array_map('intval', $parcels);
    $facts = array('paid' => !empty($order['paid']), 'parcel' => $parcels !== array(), 'goods_close' => (bool) $goods_close, 'lines' => array());

    foreach ($lines as $line) {
        $membership = (int) ($line['membership_renewal'] ?? 0) > 0;
        $event = (int) ($line['calendar_event_id'] ?? 0) > 0;
        $gives = !empty($line['gift_card']) || $membership || pg_order_paid_access_sells($line);

        $facts['lines'][] = array(
            'name'            => ($event && (trim((string) $line['event_name']) !== ''))
                ? trim((string) $line['event_name'])
                : pg_product_store_name((string) ($line['short_description'] ?? ''), (string) $line['product_name']),
            'used'            => !empty($line['used']),
            'begins'          => ($event && ($line['begins'] !== null)) ? (int) $line['begins'] : null,
            // A pre-ordered file opens on its own day; membership days, gift
            // cards and the Email Page do not wait for it.
            'given_when_paid' => ((int) ($line['email_page'] ?? 0) > 0)
                || ($gives && (empty($line['preorder_waits']) || $membership || !empty($line['gift_card']))),
            'shipped'         => in_array(0, $parcels, true) || in_array((int) ($line['ship_to_id'] ?? 0), $parcels, true),
            // The counter hands goods over with the sale (pg_units_to_send()),
            // but for a pre-order that waits for its goods.
            'handed_over'     => ((int) ($line['shipped_quantity'] ?? 0) > 0)
                || (((string) ($order['type'] ?? '') === 'local') && !$event && !$gives && empty($line['counter_waits'])),
            // A deleted event may have begun, and so may a date removed at a
            // time nobody kept. A deleted product may have given
            // something, which only a paid order gives.
            'unread'          => ($event && ($line['begins'] === null) && empty($line['called_off'])) || (!empty($order['paid']) && !isset($line['product_row'])),
        );
    }

    return $facts;
}

/**
 * The lines of an order with what decides about each: the product, its
 * event's beginning, whether a ticket or a gift card of it was used.
 *
 * @param int $order_id
 * @param int $now unix time
 * @return array rows for pg_customer_order_cancel_facts()
 */
function pg_customer_order_cancel_lines($order_id, $now)
{
    $order_id = (int) $order_id;
    $waits = pg_preorder_access_ready() ? '((order_items.preorder_date IS NOT NULL) AND (order_items.access_from IS NULL))' : '0';
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');
    $lines = db_items(
        "SELECT order_items.id, order_items.product_id, order_items.product_name, order_items.ship_to_id, order_items.shipped_quantity,
            " . pg_counter_line_waits_sql() . " AS counter_waits,
            order_items.calendar_event_id, order_items.recurrence_number, " . $waits . " AS preorder_waits,
            " . pg_order_line_title_sql() . " AS short_description, products.gift_card, products.membership_renewal, products.grant_private_access,
            products.private_folder, products.send_to_page, products.email_page, products.id AS product_row
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id");
    $lines = is_array($lines) ? $lines : array();
    $used = pg_customer_order_cancel_used($order_id);

    foreach ($lines as &$line) {
        $line += pg_customer_order_cancel_event((int) $line['calendar_event_id'], (int) $line['recurrence_number'], $now);
        $line['used'] = isset($used[(int) $line['id']]);
    }
    unset($line);

    return $lines;
}

/**
 * The order lines something of which was used: a ticket checked in at the
 * door, on any date of a series, or a gift card with money taken from it.
 *
 * @param int $order_id
 * @return array order item id => true
 */
function pg_customer_order_cancel_used($order_id)
{
    $order_id = (int) $order_id;
    $ids = (array) db_values("SELECT order_item_id FROM gift_cards WHERE (order_id = '" . $order_id . "') AND (order_item_id > 0) AND (balance < amount)");

    if (pg_event_tickets_ready()) {
        $entered = pg_event_ticket_checkins_ready() ? " OR EXISTS (SELECT 1 FROM event_ticket_checkins WHERE event_ticket_checkins.ticket_id = event_tickets.id)" : '';
        $ids = array_merge($ids, (array) db_values(
            "SELECT order_item_id FROM event_tickets
            WHERE (order_id = '" . $order_id . "') AND ((state = 'used') OR (used_at > 0)" . $entered . ")"));
    }

    return array_fill_keys(array_map('intval', $ids), true);
}

/**
 * The event of an order line: its name and when it begins for that line.
 *
 * @param int $event_id 0 for a line without one
 * @param int $number   the line's date in a repeating event
 * @param int $now      unix time
 * @return array event_name, begins (unix time or null), called_off (the date
 *               was removed before its hour, so it does not take place)
 */
function pg_customer_order_cancel_event($event_id, $number, $now)
{
    $event = ((int) $event_id > 0) ? db_item(
        "SELECT name, start_time, all_day, recurrence, recurrence_number, recurrence_type, recurrence_month_type, separate_reservations,
            recurrence_day_sun, recurrence_day_mon, recurrence_day_tue, recurrence_day_wed, recurrence_day_thu, recurrence_day_fri, recurrence_day_sat
        FROM calendar_events
        WHERE id = '" . (int) $event_id . "'") : null;

    if (!is_array($event) || !isset($event['start_time'])) {
        return array('event_name' => '', 'begins' => null, 'called_off' => false);
    }

    $number = (int) $number;
    $removed = empty($event['recurrence']) ? array()
        : (array) db_values("SELECT recurrence_number FROM calendar_event_exceptions WHERE calendar_event_id = '" . (int) $event_id . "'");

    $begins = pg_customer_order_cancel_event_begins($event, $number, $removed);
    $answer = array('begins' => $begins, 'called_off' => false);

    // A line for a whole series goes by the first date left in the calendar.
    if (in_array($number, array_map('intval', $removed), true) && !pg_customer_order_cancel_event_whole($event, $number)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_back.php');
        $answer = pg_customer_order_cancel_event_removed(
            $begins, pg_calendar_event_back_parse_time(pg_config_text(pg_calendar_event_back_name($event_id, $number))), $now);
    }

    return array('event_name' => (string) $event['name']) + $answer;
}

/**
 * What a date removed from the calendar still says. Removed before its hour
 * it does not take place and closes nothing; removed later it took place and
 * keeps its hour. Where the time of the removal is not known, a date whose
 * hour has passed counts as one that cannot be read. Pure.
 *
 * @param int|null $begins     the hour the date had
 * @param int|null $removed_at unix time, null when it was not kept
 * @param int      $now        unix time
 * @return array begins (unix time or null), called_off
 */
function pg_customer_order_cancel_event_removed($begins, $removed_at, $now)
{
    if (($begins === null) || (($removed_at !== null) && ($removed_at >= $begins))) {
        return array('begins' => $begins, 'called_off' => false);
    }

    return array('begins' => null, 'called_off' => ($removed_at !== null) || ($begins > $now));
}

/**
 * Whether an order line is for all the dates of a series that share their
 * places. Pure.
 *
 * @param array $event  the calendar_events row
 * @param int   $number order_items.recurrence_number
 * @return bool
 */
function pg_customer_order_cancel_event_whole(array $event, $number)
{
    return !empty($event['recurrence']) && ((int) $number === 0)
        && pg_event_ticket_is_series(array('total_recurrence_number' => $event['recurrence_number'] ?? 0) + $event);
}

/**
 * When an event begins for an order line, in the site's time zone, which its
 * times are written in: on the line's own date, or on the first date still in
 * the calendar when the dates of a repeating event share their places and
 * the line is for all of them. An all-day event begins with its day. Pure but
 * for the time zone.
 *
 * @param array $event   the calendar_events row
 * @param int   $number  order_items.recurrence_number
 * @param array $removed the numbers of the dates removed from the calendar
 * @return int|null null for an event that is gone or has no day
 */
function pg_customer_order_cancel_event_begins(array $event, $number, array $removed)
{
    $start = explode(' ', (string) ($event['start_time'] ?? '')) + array('', '');

    if ((preg_match('/^\d{4}-\d{2}-\d{2}$/D', $start[0]) !== 1) || ($start[0] === '0000-00-00')) {
        return null;
    }

    if (!empty($event['recurrence'])) {
        if (pg_customer_order_cancel_event_whole($event, $number)) {
            $dates = pg_event_ticket_series_numbers((int) $event['recurrence_number'], $removed);
            $number = $dates ? (int) reset($dates) : 0;
        }

        $days = array();

        foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
            $days[$day] = $event['recurrence_day_' . $day] ?? 0;
        }

        $start[0] = pg_calendar_occurrence_date($start[0], (string) $event['recurrence_type'], (string) ($event['recurrence_month_type'] ?? ''), $days, (int) $number);
    }

    $begins = strtotime($start[0] . ' ' . ((!empty($event['all_day']) || ($start[1] === '')) ? '00:00:00' : $start[1]));

    return ($begins === false) ? null : $begins;
}

/**
 * The booking whose deposit the order is.
 *
 * @param int $order_id
 * @param int $now
 * @return string|null the address of the booking's own page, '' when that
 *                     page opens no more; null for an order that is no deposit
 */
function pg_customer_order_cancel_booking($order_id, $now)
{
    $booking = pg_booking_deposit_ready() ? db_item(
        "SELECT id, manage_token, end_at FROM bookings WHERE order_id = '" . (int) $order_id . "' ORDER BY id LIMIT 1") : null;

    if (!is_array($booking) || empty($booking['id'])) {
        return null;
    }

    return ((int) $now <= (int) $booking['end_at']) ? pg_booking_manage_url((int) $booking['id'], (string) $booking['manage_token']) : '';
}

/**
 * Whether the order is the fee of a submitted form, one deleted since too.
 *
 * @param int $order_id
 * @return bool
 */
function pg_customer_order_cancel_form_fee($order_id)
{
    if (!pg_form_payment_ready()) {
        return false;
    }

    if ((int) db_value("SELECT COUNT(*) FROM forms WHERE order_id = '" . (int) $order_id . "'") > 0) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');

    return pg_form_fee_record_gone($order_id);
}

/**
 * Whether an order no booking and no submitted form names sells the product
 * of a booking's deposit or of a form's fee. Its record may be deleted: a
 * cancelled booking goes after a while, and so does the audit line of a
 * deleted form. The same product sold alone reads alike.
 *
 * @param array $product_ids of the order's lines
 * @return bool
 */
function pg_customer_order_cancel_record_missing(array $product_ids)
{
    $product_ids = array_values(array_filter(array_unique(array_map('intval', $product_ids))));

    if (!$product_ids) {
        return false;
    }

    if (pg_booking_deposit_ready()
        && ((int) db_value("SELECT COUNT(*) FROM booking_services WHERE deposit_product_id IN (" . implode(', ', $product_ids) . ")") > 0)) {
        return true;
    }

    return pg_form_payment_ready() && (array_intersect($product_ids,
        pg_form_fee_named_product_ids((array) db_values("SELECT payment FROM custom_form_pages WHERE (payment IS NOT NULL) AND (payment != '')"))) !== array());
}

/**
 * Why the order may not be cancelled, as one sentence for the customer.
 *
 * @param array $answer pg_customer_order_cancel_answer()
 * @return string plain text, '' when it may
 */
function pg_customer_order_cancel_text(array $answer)
{
    $named = function ($sentence) use ($answer) {
        return lang(array('string' => $sentence, 'vars' => array((string) pg_tr_data_text($answer['line']))));
    };

    switch ($answer['reason']) {
        case 'booking':
            return ($answer['url'] !== '')
                ? lang('This order is the deposit of a booking and is not cancelled here: the booking has its own page.')
                : lang('This order is the deposit of a booking and is not cancelled here. Please contact the shop.');
        case 'form_fee':
            return lang('This order is the fee of a form you sent and is not cancelled here. Please contact the shop.');
        case 'used':
            return $named('This order can no longer be cancelled: "{var:1}" has already been used. Please contact the shop.');
        case 'begun':
            return $named('This order can no longer be cancelled: "{var:1}" has already begun. Please contact the shop.');
        case 'delivered':
            return $named('This order can no longer be cancelled: "{var:1}" was delivered when the order was paid. Please contact the shop.');
        case 'handed_over':
            return $named('This order can no longer be cancelled: "{var:1}" has already been handed over. Please contact the shop.');
        case 'label_ready':
            return lang('The shipping label of this order is ready, so it can no longer be cancelled here. Please contact the shop.');
        case 'parcel_ready':
            return lang('A parcel of this order is ready to be picked up, so the order can no longer be cancelled here. Please contact the shop.');
        case 'shipped':
            return ($answer['line'] !== '')
                ? $named('This order can no longer be cancelled: "{var:1}" has already shipped. Please contact the shop.')
                : lang('This order can no longer be cancelled — it has already shipped.');
        case 'proof_approved':
            return $named('This order can no longer be cancelled: the proof of "{var:1}" was approved, so it is being made. Please contact the shop.');
    }

    return '';
}

/**
 * pg_customer_order_cancel_text() for a page, with the link to the booking
 * and, where the buyer can still withdraw from the order, to that page.
 *
 * @param array  $answer
 * @param string $withdraw_url pg_withdrawal_order_url()
 * @return string HTML
 */
function pg_customer_order_cancel_html(array $answer, $withdraw_url = '')
{
    $html = h(pg_customer_order_cancel_text($answer));

    // The utilities keep the link's look where a theme colours every link.
    if (($html !== '') && ($answer['reason'] === 'booking') && ($answer['url'] !== '')) {
        $html .= ' <a class="alert-link text-reset text-decoration-underline" href="' . h($answer['url']) . '">' . h(lang('Open the booking\'s page')) . '</a>';
    }

    if (($html !== '') && ((string) $withdraw_url !== '')) {
        $html .= ' <a class="alert-link text-reset text-decoration-underline" href="' . h($withdraw_url) . '">' . h(pg_withdrawal_online_label()) . '</a>';
    }

    return $html;
}

/**
 * The block the order page shows while it offers no cancel. It stands as
 * long as the reason does, so it has no close button.
 *
 * @param array  $answer       pg_customer_order_cancel_answer()
 * @param string $withdraw_url pg_withdrawal_order_url()
 * @return string HTML, '' when the order may be cancelled
 */
function pg_customer_order_cancel_block(array $answer, $withdraw_url = '')
{
    $html = pg_customer_order_cancel_html($answer, $withdraw_url);

    return ($html === '') ? '' : '<div class="alert alert-secondary" role="note"><i class="bi bi-info-circle me-1"></i>' . $html . '</div>';
}
