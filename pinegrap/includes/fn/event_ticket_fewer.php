<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Staff make the reservation line of an order that still awaits its payment
 * smaller: when it is refused, the order's amounts worked out again as the
 * checkout works them out, the write (the line, the tickets, the places), and
 * what follows it (the reward points, the waiting list, the buyer's e-mail,
 * the Site Log). An order that cannot be worked out again exactly is refused.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_move.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_ticket_only.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_part_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_send_again.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_paid_mail.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_earlier.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points.php');

/**
 * A reservation line with its whole order, and what decides whether it may
 * take fewer pieces.
 *
 * @param int $order_item_id
 * @return array|null line (pg_event_ticket_move_line()), order (the orders
 *                    row), lines (the order_items rows by id) and the facts
 *                    pg_event_ticket_fewer_refusal() names; null for no line
 */
function pg_event_ticket_fewer_read($order_item_id)
{
    $line = pg_event_ticket_move_line($order_item_id);

    if ($line === null) {
        return null;
    }

    $id = (int) $line['order_id'];
    $order = (array) db_item("SELECT * FROM orders WHERE id = '" . $id . "'");
    $lines = array();

    foreach ((array) db_items("SELECT * FROM order_items WHERE (order_id = '" . $id . "')" . pg_order_item_active_sql() . " ORDER BY id") as $row) {
        $lines[(int) $row['id']] = $row;
    }

    return array(
        'line'        => $line,
        'order'       => $order,
        'lines'       => $lines,
        'step'        => pg_order_money_step($id),
        'document'    => !empty($order['erp_invoiced_outside']) || pg_order_tax_edit_document($order),
        'marketplace' => pg_order_send_again_marketplace($id),
        'returned'    => pg_order_has_return($id) || (pg_returns_ready() && ((int) db_value("SELECT COUNT(*) FROM order_returns WHERE order_id = '" . $id . "'") > 0)),
        'received'    => max(pg_order_erp_received($id), (int) pg_order_cancel_received($order)),
        'commission'  => (int) db_value("SELECT COUNT(*) FROM commissions WHERE order_id = '" . $id . "'") > 0,
        // Several records of one line: which one belongs to a dropped ticket
        // cannot be told.
        'records'     => pg_order_made_forms_count($order_item_id) > 1,
        'plain'       => (int) db_value("SELECT COUNT(*) FROM products WHERE (id = '" . (int) $line['product_id'] . "') AND " . pg_event_ticket_nothing_else_sql()) > 0,
        'settles'     => ((int) ($order['shipping'] ?? 0) > 0) && pg_order_charges_settle_rates(),
    );
}

/**
 * An order's amounts with some lines at another quantity, by the functions
 * the checkout writes them with: each line from its stored unit price and
 * rate, the tax over all of them together. Pure.
 *
 * @param array $order      prices_include_tax, shipping
 * @param array $lines      order_items rows by id: price, quantity, tax_rate, tax_total
 * @param array $quantities order item id => quantity in place of the stored one
 * @param int   $step       pg_order_money_step()
 * @return array|null taxes (order item id => int), subtotal, tax and total in
 *                    minor units; null when a line keeps a tax without its rate
 */
function pg_event_ticket_fewer_amounts(array $order, array $lines, array $quantities, $step)
{
    $include = $order['prices_include_tax'] ?? 0;
    $taxed = array();

    foreach ($lines as $id => $line) {
        $rate = (string) ($line['tax_rate'] ?? '');

        // The checkout writes no rate while the Commerce tax is off: such a
        // line was sold without tax. A tax with no rate behind it is unknown.
        if (($rate === '') && ((int) ($line['tax_total'] ?? 0) !== 0)) {
            return null;
        }

        $taxed[$id] = array('amount' => (int) $line['price'] * (int) ($quantities[$id] ?? $line['quantity']), 'rate' => (float) $rate);
    }

    $taxes = pg_order_line_taxes($taxed, $step, $include);
    $subtotal = (int) array_sum(array_column($taxed, 'amount'));
    $tax = (int) array_sum($taxes);

    return array(
        'taxes'    => $taxes,
        'subtotal' => $subtotal,
        'tax'      => $tax,
        'total'    => $subtotal + pg_order_tax_added($include, $tax) + (int) ($order['shipping'] ?? 0),
    );
}

/**
 * Whether the order's stored amounts are what its lines come to. Where they
 * are not, something this file does not know of made them. Pure.
 *
 * @param array $order
 * @param array $lines
 * @param int   $step
 * @return bool
 */
function pg_event_ticket_fewer_adds_up(array $order, array $lines, $step)
{
    $now = pg_event_ticket_fewer_amounts($order, $lines, array(), $step);

    if ($now === null) {
        return false;
    }

    foreach ($now['taxes'] as $id => $tax) {
        if ((int) $lines[$id]['tax_total'] !== (int) $tax) {
            return false;
        }
    }

    return ($now['subtotal'] === (int) $order['subtotal']) && ($now['tax'] === (int) $order['tax']) && ($now['total'] === (int) $order['total']);
}

/**
 * Why a line cannot take fewer pieces. Pure but for the reading of the
 * store's settings in pg_order_awaiting_payment().
 *
 * @param array|null $read pg_event_ticket_fewer_read()
 * @return string a key of pg_event_ticket_fewer_refusal_text(), '' for none
 */
function pg_event_ticket_fewer_refusal($read)
{
    if (!is_array($read)) {
        return 'missing';
    }

    $order = $read['order'];
    $positive = function (array $columns) use ($order) {
        foreach ($columns as $column) {
            if ((int) ($order[$column] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    };
    $offered = false;

    foreach ($read['lines'] as $line) {
        $offered = $offered || ((int) ($line['offer_id'] ?? 0) > 0) || !empty($line['added_by_offer']) || !empty($line['discounted_by_offer']);
    }

    // The first that holds is the reason given.
    foreach (array(
        'order'       => !in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true),
        'marketplace' => $read['marketplace'] || ((string) ($order['type'] ?? '') === 'marketplace'),
        'document'    => $read['document'],
        'returned'    => $read['returned'] || $positive(array('refunded_amount')),
        'pending'     => pg_order_payment_pending($order),
        'paid'        => ($read['received'] > 0) || $positive(array('paid_at', 'return_paid')) || !pg_order_awaiting_payment($order),
        'reduced'     => $offered || $positive(array('discount', 'discount_offer_id', 'gift_card_discount', 'gift_card_short')),
        'charge'      => $positive(array('surcharge', 'installment_charges')),
        'one'         => (int) $read['line']['quantity'] < 2,
        'used'        => (int) $read['line']['used'] > 0,
        'commission'  => $read['commission'] || $positive(array('commission')),
        'product'     => !$read['plain'] || $read['records'],
        'delivery'    => $read['settles'],
        'amounts'     => !pg_event_ticket_fewer_adds_up($order, $read['lines'], $read['step']),
    ) as $refusal => $holds) {
        if ($holds) {
            return $refusal;
        }
    }

    return '';
}

/**
 * A refusal in words.
 *
 * @param string $refusal
 * @return string plain text
 */
function pg_event_ticket_fewer_refusal_text($refusal)
{
    $again = ' ' . lang('Cancel the order and place it again with the tickets that are wanted.');

    switch ($refusal) {
        case 'missing':
            return lang('This reservation was not found.');
        case 'order':
            return lang('Only a reservation of a placed order that was not cancelled can be made smaller.');
        case 'marketplace':
            return lang('A marketplace sold this order: it is changed on the marketplace.');
        case 'document':
            return lang('An invoice or a delivery note was issued from this order, so it is not made smaller here. If the document can still be cancelled, cancel it and then make the reservation smaller. If not, take the tickets back with a return recorded on the order, a web order\'s after its payment: a return in the ERP alone leaves the tickets valid and the places taken.');
        case 'returned':
            return lang('This order has a refund or a return. Give the other tickets back the same way.');
        case 'pending':
            return lang('A payment of this order is under way at the payment service. Wait for its answer; tickets are then given back with a refund.');
        case 'paid':
            return lang('Only an order that still awaits its payment, with nothing received yet, can be made smaller. Tickets that were paid are given back with a refund.');
        case 'reduced':
            return lang('This order has a discount, an offer, a gift card or store credit, which may depend on the number of tickets.') . $again;
        case 'charge':
            return lang('This order has a payment surcharge or an instalment charge worked out for its total.') . $again;
        case 'one':
            return lang('This reservation has one ticket. To give it up, cancel the order.');
        case 'used':
            return lang('A ticket of this reservation was already checked in, so the reservation stays as it is.');
        case 'commission':
            return lang('An affiliate earns a commission on this order.') . $again;
        case 'product':
            return lang('This ticket comes with more than a place at the event (stock, access, a form record), which is not taken back here.') . $again;
        case 'delivery':
            return lang('This order has a delivery charge that was fitted to its total for the invoice.') . $again;
        case 'amounts':
            return lang('The amounts of this order cannot be worked out again exactly from its lines.') . $again;
        case 'count':
            return lang('Pick a number from one up to one fewer than now.');
        case 'changed':
            return lang('This order was changed in the meantime. Look at it again before you change it.');
        case 'busy':
            return lang('Somebody else is changing this order right now. Try again.');
        default:
            return lang('The reservation was not changed. Try again in a moment.');
    }
}

/**
 * A refusal with, for a document, the way to the order's invoice for who may
 * open it.
 *
 * @param string     $refusal
 * @param array|null $read pg_event_ticket_fewer_read()
 * @param array      $user validate_user()
 * @return string HTML
 */
function pg_event_ticket_fewer_refusal_html($refusal, $read, array $user)
{
    $invoice = (int) ($read['order']['erp_invoice_id'] ?? 0);
    $opens = ($refusal === 'document') && ($invoice > 0) && defined('ERP_ENABLED') && ERP_ENABLED && (((int) $user['role'] < 3) || !empty($user['manage_erp']));

    return h(pg_event_ticket_fewer_refusal_text($refusal))
        . ($opens ? ' <a href="edit_erp_invoice.php?id=' . $invoice . '">' . h(lang('Open the invoice')) . '</a>' : '');
}

/**
 * Makes a line smaller, everything or nothing. No payment is recorded, no
 * invoice issued and no cancel runs meanwhile: the order's locks are had
 * first, and the order is read again under them.
 *
 * @param int $order_item_id
 * @param int $was   the pieces the person saw
 * @param int $total the order's total the person saw, minor units
 * @param int $keep  the pieces that stay
 * @param bool $try  only see whether it would go: nothing is kept
 * @return array refusal ('' when it was written), read (the line and order as
 *               they were), amounts (the order's new ones), freed (the dates
 *               whose waiting list is told)
 */
function pg_event_ticket_fewer_write($order_item_id, $was, $total, $keep, $try = false)
{
    $out = array('refusal' => 'busy', 'read' => null, 'amounts' => null, 'freed' => array());
    $line = pg_event_ticket_move_line($order_item_id);

    if ($line === null) {
        return array('refusal' => 'missing') + $out;
    }

    $id = (int) $line['order_id'];
    $date = pg_reservation_spots_lock_name(defined('DB_DATABASE') ? DB_DATABASE : '', $line['calendar_event_id'], $line['recurrence_number']);
    $erp = defined('ERP_ENABLED') && ERP_ENABLED;

    if ($erp) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    // The cancel lock is the outermost one, as everywhere. A server without
    // named locks for the invoice (-1) stops nothing.
    $locks = array(
        array(function () use ($id) { return pg_order_cancel_lock($id); }, function () use ($id) { pg_order_cancel_unlock($id); }),
        array(function () use ($id) { return pg_order_ship_mark_lock($id); }, function () use ($id) { pg_order_ship_mark_unlock($id); }),
        array(function () use ($id, $erp) { return !$erp || (erp_order_invoice_lock($id) !== 0); }, function () use ($id, $erp) { return $erp && erp_order_invoice_lock($id, false); }),
        array(function () use ($id) { return pg_payment_order_lock($id, 5); }, function () use ($id) { pg_payment_order_unlock($id); }),
        array(function () use ($date) { return (int) db_value("SELECT GET_LOCK('" . $date . "', " . PG_RESERVATION_SPOTS_LOCK_WAIT . ")") === 1; },
            function () use ($date) { db_value("SELECT RELEASE_LOCK('" . $date . "')"); }),
    );
    $held = array();
    $begun = false;
    $stored = false;

    try {
        foreach ($locks as $lock) {
            if (!$lock[0]()) {
                return $out;
            }

            array_unshift($held, $lock[1]);
        }

        $begun = (bool) db_q("START TRANSACTION");
        $out = pg_event_ticket_fewer_stored($line, (int) $was, (int) $total, (int) $keep) + $out;
        $stored = ($out['refusal'] === '') && !$try && db_q("COMMIT");

        if (($out['refusal'] === '') && !$stored && !$try) {
            $out['refusal'] = 'failed';
        }
    } finally {
        if ($begun && !$stored) {
            db_q("ROLLBACK");
        }

        foreach ($held as $release) {
            $release();
        }
    }

    return $out;
}

/**
 * The writes of pg_event_ticket_fewer_write(), inside its transaction.
 *
 * @param array $seen the line as it was read before the locks
 * @param int   $was
 * @param int   $total
 * @param int   $keep
 * @return array the same
 */
function pg_event_ticket_fewer_stored(array $seen, $was, $total, $keep)
{
    $id = (int) $seen['order_item_id'];
    db_value("SELECT id FROM orders WHERE id = '" . (int) $seen['order_id'] . "' FOR UPDATE");
    pg_event_ticket_kinds_cache(true);

    $read = pg_event_ticket_fewer_read($id);
    $out = array('refusal' => pg_event_ticket_fewer_refusal($read), 'read' => $read);

    if ($out['refusal'] !== '') {
        return $out;
    }

    $line = $read['line'];
    $order = $read['order'];
    $date = array((int) $line['calendar_event_id'], (int) $line['recurrence_number']);

    // Moved to another date since: its places are under another lock.
    if (((int) $line['quantity'] !== $was) || ((int) $order['total'] !== $total)
        || ($date !== array((int) $seen['calendar_event_id'], (int) $seen['recurrence_number']))) {
        return array('refusal' => 'changed') + $out;
    }

    if (($keep < 1) || ($keep >= $was)) {
        return array('refusal' => 'count') + $out;
    }

    $failed = array('refusal' => 'failed') + $out;
    $new = pg_event_ticket_fewer_amounts($order, $read['lines'], array($id => $keep), $read['step']);
    $event = (array) db_item("SELECT reservations, limit_reservations, recurrence, separate_reservations FROM calendar_events WHERE id = '" . $date[0] . "'");
    $open = pg_reservation_places_to_open($line['places_taken'], $was, 0, $was - $keep, pg_event_ticket_piece_places($date[0], $line['product_id']), $line['sold_places'] ?? null);

    // What the line got falls with its pieces, so that a later cancel or
    // refund opens the rest and no more. Not recorded stays not recorded.
    $taken = (($line['places_taken'] === null) || !pg_schema_has('order_items', 'places_taken'))
        ? '' : ', places_taken = ' . max(0, (int) $line['places_taken'] - $open);

    if (!db_q("UPDATE order_items SET quantity = ?" . $taken . " WHERE id = ?", array((string) $keep, (string) $id))) {
        return $failed;
    }

    foreach ($new['taxes'] as $item_id => $tax) {
        if (((int) $read['lines'][$item_id]['tax_total'] !== $tax)
            && (!db_q("UPDATE order_items SET tax_total = ? WHERE id = ?", array((string) $tax, (string) $item_id))
                || !pg_event_ticket_fewer_tax_parts((int) $order['id'], $item_id, $tax, $read['step']))) {
            return $failed;
        }
    }

    if (!db_q("UPDATE orders SET subtotal = ?, tax = ?, total = ?, " . pg_order_touch_sql() . " WHERE id = ?",
        array((string) $new['subtotal'], (string) $new['tax'], (string) $new['total'], (string) $order['id']))) {
        return $failed;
    }

    if (pg_event_tickets_ready()) {
        // None was checked in, so the last ones are the highest unchecked.
        if (!db_q("UPDATE event_tickets SET state = 'void', voided_at = UNIX_TIMESTAMP() WHERE (order_item_id = ?) AND (unit > ?) AND (state = 'valid')",
            array((string) $id, (string) $keep))) {
            return $failed;
        }

        // The door may have let a guest in since the line was read.
        if (pg_event_ticket_move_used($id) > 0) {
            return array('refusal' => 'used') + $out;
        }
    }

    $number = pg_stock_notify_event_date($event, $date[1]);
    $freed = array();

    if (((int) ($event['reservations'] ?? 0) === 1) && ((int) ($event['limit_reservations'] ?? 0) === 1) && ($open > 0)
        && pg_reservation_spots_write($date[0], $number, 'give', $open, 0, $had, $id)) {
        $freed[] = array($date[0], $number);
    }

    // A kind with a most per date opens with its pieces.
    foreach (pg_event_kind_dates_freed(array($line + $event)) as $opened) {
        if (!in_array($opened, $freed, true)) {
            $freed[] = $opened;
        }
    }

    return array('amounts' => $new, 'freed' => $freed) + $out;
}

/**
 * A line's new tax over the names it was charged under, as they were named
 * that day.
 *
 * @param int $order_id
 * @param int $order_item_id
 * @param int $tax
 * @param int $step
 * @return bool false when a query failed
 */
function pg_event_ticket_fewer_tax_parts($order_id, $order_item_id, $tax, $step)
{
    $parts = array_values(array_filter(pg_order_tax_parts($order_id), function ($part) use ($order_item_id) {
        return $part['order_item_id'] === (int) $order_item_id;
    }));

    foreach (pg_tax_parts_split($tax, $parts, null, $step) as $index => $part) {
        if (!db_q("UPDATE order_tax_parts SET amount = ? WHERE (order_id = ?) AND (order_item_id = ?) AND (position = ?)",
            array((string) $part['amount'], (string) (int) $order_id, (string) (int) $order_item_id, (string) $parts[$index]['position']))) {
            return false;
        }
    }

    return true;
}

/**
 * Makes a line smaller and does what follows. What follows comes after it is
 * stored: a failure there is logged and undoes nothing.
 *
 * @param int    $order_item_id
 * @param int    $was
 * @param int    $total
 * @param int    $keep
 * @param bool   $tell     whether the buyer is written to
 * @param string $log_user
 * @return array refusal, read, amounts, told ('' when not asked, else told or
 *               failed)
 */
function pg_event_ticket_fewer($order_item_id, $was, $total, $keep, $tell, $log_user)
{
    $done = pg_event_ticket_fewer_write($order_item_id, $was, $total, $keep) + array('told' => '');

    if ($done['refusal'] !== '') {
        return $done;
    }

    $line = $done['read']['line'];
    $order = $done['read']['order'];
    $money = array(pg_order_money($order, (int) $order['total']), pg_order_money($order, $done['amounts']['total']));

    log_activity(lang(array(
        'string' => 'Order #{var:1}: {var:2} went from {var:3} to {var:4} tickets, the order\'s total from {var:5} to {var:6}.',
        'vars'   => array($line['order_number'], $line['title'], (int) $was, (int) $keep, $money[0], $money[1]))), $log_user);

    $steps = array(
        function () use ($order, $done) {
            $columns = array('subtotal' => 0, 'tax' => 0, 'total' => 0);
            pg_audit('update', 'order', (int) $order['id'], array_intersect_key($order, $columns), array_intersect_key($done['amounts'], $columns), (string) $order['order_number']);
        },
        function () use ($line, $order, $was, $keep, $done) {
            $side = pg_calendar_event_notice_side((int) $line['calendar_event_id'], (int) $line['recurrence_number']);
            $line['pieces'] = (int) $keep;
            $line['piece_places'] = $line['sold_places'] ?? pg_event_ticket_piece_places((int) $line['calendar_event_id'], $line['product_id']);
            pg_announce('calendar_event.reservation_reduced', pg_event_ticket_line_event($line, (int) $line['calendar_event_id'], (int) $line['recurrence_number'], $side)
                + array('quantity_was' => (int) $was, 'total' => $done['amounts']['total'], 'total_was' => (int) $order['total']));
        },
        function () use ($line, $order, $was, $keep) {
            pg_event_ticket_fewer_points($order, (int) $line['order_item_id'], (int) $was - (int) $keep);
        },
        function () use (&$done, $tell, $line, $order, $was, $keep) {
            $done['told'] = $tell ? 'failed' : '';
            $done['told'] = ($tell && pg_event_ticket_fewer_tell($line, $order, $was, $keep, $done['amounts']['total'])) ? 'told' : $done['told'];
        },
        function () use ($done) {
            pg_stock_notify_event_freed($done['freed']);
        });
    $throws = pg_error_throws();
    pg_error_throws(true);

    foreach ($steps as $step) {
        try {
            $step();
        } catch (Throwable $error) {
            error_log('Pinegrap fewer tickets: ' . $error->getMessage());
        }
    }

    pg_error_throws($throws);

    return $done;
}

/**
 * Takes back the reward points the dropped pieces gave when the order was
 * placed. The line's own quantity is smaller now, so a later cancel takes
 * those of the rest alone.
 *
 * @param array $order         orders row
 * @param int   $order_item_id
 * @param int   $pieces
 */
function pg_event_ticket_fewer_points(array $order, $order_item_id, $pieces)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_orders.php');
    $user_id = pg_order_given_user_id($order);

    if (!defined('ECOMMERCE_REWARD_PROGRAM') || (ECOMMERCE_REWARD_PROGRAM != true) || ($user_id <= 0) || pg_credit_points_merged($order['id'])) {
        return;
    }

    $lines = array();

    foreach (pg_credit_points_order_lines((int) $order['id']) as $line) {
        if ((int) $line['order_item_id'] === (int) $order_item_id) {
            $lines[] = array('quantity' => (int) $pieces) + $line;
        }
    }

    pg_credit_points_take_back($user_id, pg_credit_points_of_lines($lines, null, true), pg_order_log_number($order));
}

/**
 * Tells the buyer, in their language: the tickets that stay and the amount
 * owed now, which takes the place of the one written before.
 *
 * @param array $line
 * @param array $order orders row as it was
 * @param int   $was
 * @param int   $keep
 * @param int   $total the new total, minor units
 * @return bool sent or queued
 */
function pg_event_ticket_fewer_tell(array $line, array $order, $was, $keep, $total)
{
    $to = pg_order_paid_mail_to($order);

    if ($to === '') {
        return false;
    }

    $customer = pg_person_name($order['billing_first_name'] ?? '', $order['billing_last_name'] ?? '', $order['billing_country'] ?? '');
    $mail = pg_order_mail_lang($order, function () use ($line, $order, $was, $keep, $total, $customer) {
        $side = pg_calendar_event_notice_side((int) $line['calendar_event_id'], (int) $line['recurrence_number']);
        $windows = pg_calendar_event_notice_held($side, (int) $line['recurrence_number']);

        return array(
            'subject' => lang(array('string' => 'Your order #{var:1} has fewer tickets: the amount to pay changed', 'vars' => array($line['order_number']))),
            'body'    => pg_event_ticket_fewer_mail_body(array(
                'customer'     => $customer,
                'order_number' => $line['order_number'],
                'title'        => pg_calendar_event_notice_text($line['title']),
                'event'        => pg_calendar_event_notice_text($side['name']),
                'dates'        => pg_calendar_event_notice_dates(array_values($windows), $side, count($windows) > 1, pg_sw_default_date_format('date'), pg_calendar_event_notice_time_format()),
                'was'          => (int) $was,
                'keep'         => (int) $keep,
                'before'       => pg_order_money($order, (int) $order['total']),
                'amount'       => pg_order_money($order, $total),
                'order_url'    => pg_order_paid_mail_url($order),
            )),
        );
    });

    $sent = (bool) email(array(
        'to'                 => $to,
        'to_name'            => $customer,
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
        'type'               => 'system',
        'source'             => 'order:' . (int) $order['id'],
        'queue'              => true,
    ));

    if ($sent) {
        pg_order_mail_to_contact_log($order, $to, $mail['subject']);
    }

    return $sent;
}

/**
 * The body of the buyer's mail. Pure but for lang().
 *
 * @param array $data customer, order_number, title, event, dates, was, keep,
 *                    before and amount (plain text), order_url ('' for none)
 * @return string HTML
 */
function pg_event_ticket_fewer_mail_body(array $data)
{
    $paragraph = function ($html) {
        return '<p style="margin:0 0 12px;">' . $html . '</p>';
    };

    return $paragraph(h(lang('Hello')) . (($data['customer'] !== '') ? ' ' . h($data['customer']) : '') . ',')
        . $paragraph(h(lang(array('string' => 'Your order #{var:1} now has fewer tickets.', 'vars' => array($data['order_number'])))))
        . $paragraph('<strong>' . h($data['event']) . '</strong>' . implode('', array_map(function ($date) {
            return '<br>' . h($date);
        }, $data['dates'])))
        . $paragraph(h($data['title']) . ': ' . h(lang(array('string' => '{var:1} instead of {var:2}', 'vars' => array($data['keep'], $data['was'])))))
        . $paragraph('<strong>' . h(lang('Amount to pay now')) . ': ' . h($data['amount']) . '</strong>')
        . $paragraph(h(lang(array('string' => 'It takes the place of the {var:1} in our earlier messages. How you pay stays the same.', 'vars' => array($data['before'])))))
        . $paragraph(h(lang('The tickets that were given up are no longer valid.')))
        . (($data['order_url'] !== '') ? $paragraph('<a href="' . h($data['order_url']) . '">' . h(lang('View your order')) . '</a>') : '');
}
