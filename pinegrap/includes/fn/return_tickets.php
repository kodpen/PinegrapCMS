<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The lines of an order staff take back without a delivery (event tickets,
 * goods handed over another way), and the tickets of a returned line named
 * one by one.
 *
 * A line that went to no address has nothing to send back: its return keeps
 * ship_to_id 0, as a counter sale's, and is received as it is recorded. The
 * customer's own form never offers one.
 *
 * A ticket is a piece of its line (order_return_items.pieces): the piece's
 * number is the ticket's unit. pg_return_tickets_lines() adds tickets (unit
 * => state) to lines that have been through pg_return_pieces_lines().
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
 * Whether staff can take back a line that was sent to no address: one that
 * gives or gave tickets, or what the counter sale's rule calls goods. Pure.
 *
 * @param array $row         pg_return_counter_goods()'s columns, and
 *                           calendar_event_id, reservations, gives_tickets,
 *                           tickets_issued
 * @param bool  $shipping_on ECOMMERCE_SHIPPING
 * @return bool
 */
function pg_return_undelivered_line(array $row, $shipping_on)
{
    return !empty($row['tickets_issued']) || pg_event_tickets_line_gives($row) || pg_return_counter_goods($row, $shipping_on);
}

/**
 * Where the lines without a delivery stand for a return, in the shape of
 * pg_return_delivery_state(): nobody to have sent them to, no parcel and no
 * return period. Pure.
 *
 * @return array as pg_return_counter_state(), with undelivered in place of
 *               counter
 */
function pg_return_undelivered_state()
{
    $state = pg_return_counter_state('');
    unset($state['counter']);

    return $state + array('undelivered' => true);
}

/**
 * Whether a return is received as it is recorded: a counter sale's goods are
 * here already, and a line without a delivery has nothing to send. Pure.
 *
 * @param array|null $state pg_return_delivery_state()
 * @return bool
 */
function pg_return_received_at_once($state)
{
    return is_array($state) && (!empty($state['counter']) || !empty($state['undelivered']));
}

/**
 * Whether a return holds nothing but tickets that were sent to no address:
 * the customer never let go of them, so closing it without a refund leaves
 * them with the customer and nobody is asked where its goods are. Pure.
 *
 * @param array|null $state pg_return_delivery_state()
 * @param array      $lines the return's lines, through pg_return_tickets_lines()
 * @return bool
 */
function pg_return_tickets_alone($state, array $lines)
{
    if (!$lines || !pg_return_received_at_once($state)) {
        return false;
    }

    foreach ($lines as $line) {
        if (empty($line['tickets'])) {
            return false;
        }
    }

    return true;
}

/**
 * Whether an order still waits for its payment: its lines without a delivery
 * are not taken back then, there is no money to give back for them.
 *
 * @param int $order_id
 * @return bool
 */
function pg_return_undelivered_waiting($order_id)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    return $order && ((string) $order['type'] !== 'local') && pg_return_refund_payment_waiting($order);
}

/**
 * Why the lines without a delivery of an unpaid order are not taken back.
 *
 * @return string plain text
 */
function pg_return_unpaid_text()
{
    return lang('What was not sent to an address can be returned once the payment is recorded. Record the payment on the order first, or cancel the order.');
}

/**
 * What the ERP's return screen says of an invoice whose order still holds
 * valid tickets: a return written there corrects the invoice alone. Pure.
 *
 * @param int  $tickets the order's valid tickets
 * @param int  $order_id
 * @param bool $shop    whether this person may open the shop's orders
 * @return string HTML, '' without tickets
 */
function pg_return_erp_tickets_html($tickets, $order_id, $shop)
{
    if ((int) $tickets < 1) {
        return '';
    }

    return '<div class="alert theme-warning my-5">'
        . h(lang(array('string' => 'Valid tickets on this invoice\'s order: {var:1}. A return written here corrects the invoice alone: the tickets stay valid and their places taken. To take tickets back, record the return on the order; its return invoice follows from there.', 'vars' => array((int) $tickets))))
        . ($shop ? ' <a href="add_return.php?order_id=' . (int) $order_id . '">' . h(lang('Record a Return')) . '</a>' : '') . '</div>';
}

/**
 * pg_return_erp_tickets_html() of an invoice.
 *
 * @param array $invoice erp_invoices row: direction, order_id
 * @param array $user    validate_user()
 * @return string HTML
 */
function pg_return_erp_tickets_note(array $invoice, array $user)
{
    $orders = (((string) ($invoice['direction'] ?? '') === 'sales') && pg_event_tickets_ready()) ? erp_invoice_orders($invoice + array('id' => 0, 'order_id' => 0)) : array();

    if (!$orders) {
        return '';
    }

    $tickets = array_column((array) db_items("SELECT order_id, COUNT(*) AS tickets FROM event_tickets
        WHERE (order_id IN (" . implode(',', $orders) . ")) AND (state = 'valid') AND " . pg_event_ticket_unit_stands_sql() . "
        GROUP BY order_id"), 'tickets', 'order_id');
    $shop = ((int) $user['role'] < 3) || !empty($user['manage_ecommerce']);

    return (count($orders) > 1)
        ? pg_return_erp_orders_tickets_html(array_sum($tickets), pg_return_order_numbers(array_keys($tickets)), $shop)
        : pg_return_erp_tickets_html(array_sum($tickets), $orders[0], $shop);
}

/**
 * pg_return_erp_tickets_html() of an invoice of several orders. Pure.
 *
 * @param int   $tickets
 * @param array $numbers order id => order number, of those with tickets
 * @param bool  $shop    whether this person may open the shop's orders
 * @return string HTML, '' without tickets
 */
function pg_return_erp_orders_tickets_html($tickets, array $numbers, $shop)
{
    if ((int) $tickets < 1) {
        return '';
    }

    return '<div class="alert theme-warning my-5">'
        . h(lang(array('string' => 'Valid tickets on this invoice\'s orders: {var:1}. A return written here corrects the invoice alone: the tickets stay valid and their places taken. To take tickets back, record the return on their order; its return invoice follows from there.', 'vars' => array((int) $tickets))))
        . pg_return_orders_links_html($numbers, $shop) . '</div>';
}

/**
 * The orders' numbers, for the screens of an invoice of several orders.
 *
 * @param int[] $order_ids
 * @return array order id => order number, in the order asked
 */
function pg_return_order_numbers(array $order_ids)
{
    $order_ids = array_filter(array_unique(array_map('intval', $order_ids)));

    if (!$order_ids) {
        return array();
    }

    $numbers = array_column((array) db_items("SELECT id, order_number FROM orders WHERE id IN (" . implode(',', $order_ids) . ")"), 'order_number', 'id');

    return array_replace(array_intersect_key(array_flip($order_ids), $numbers), $numbers);
}

/**
 * The way to each order's own return, named by the order's number. Pure.
 *
 * @param array $numbers order id => order number
 * @param bool  $shop    whether this person may open the shop's orders
 * @return string HTML; the numbers alone for somebody who may not
 */
function pg_return_orders_links_html(array $numbers, $shop)
{
    $links = array();

    foreach ($numbers as $order_id => $number) {
        $name = h(lang(array('string' => 'Order #{var:1}', 'vars' => array((string) $number))));
        $links[] = $shop ? '<a href="add_return.php?order_id=' . (int) $order_id . '">' . $name . '</a>' : $name;
    }

    return $links ? '<div class="mt-2">' . ($shop ? h(lang('Record a Return')) . ': ' : '') . implode(' &middot; ', $links) . '</div>' : '';
}

/**
 * The lines of an order staff can record a return of, with their tickets:
 * pg_return_order_lines() and the lines without a delivery. Those of an
 * order that waits for its payment are left out.
 *
 * @param int      $order_id
 * @param int|null $ship_to_id one delivery, 0 for the lines without one,
 *                             null for every line
 * @param int      $withdrawal_id the buyer's statement of withdrawal a return
 *                             is being opened from, 0 for none: its pieces
 *                             are then the most a line can give
 * @return array order item id => line
 */
function pg_return_staff_lines($order_id, $ship_to_id = null, $withdrawal_id = 0)
{
    $lines = pg_return_order_lines($order_id, (int) $ship_to_id, true, $withdrawal_id);
    $bare = array();

    foreach ($lines as $id => $line) {
        if ($line['ship_to_id'] === 0) {
            $bare[$id] = $line;
        }
    }

    if (($ship_to_id !== null) && ((int) $ship_to_id === 0)) {
        $lines = $bare;
    }

    if ($bare && pg_return_undelivered_waiting($order_id)) {
        $lines = array_diff_key($lines, $bare);
    }

    $lines = pg_return_tickets_lines($lines);

    if ((int) $withdrawal_id > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');
        $lines = pg_withdrawal_return_lines($lines, $withdrawal_id);
    }

    return $lines;
}

/**
 * Whether every line a request names went to no address and can be taken
 * back by staff, so the request needs no delivery named.
 *
 * @param int   $order_id
 * @param int[] $ids order item ids
 * @return bool
 */
function pg_return_all_undelivered($order_id, array $ids)
{
    $lines = pg_return_order_lines($order_id, 0, true);

    foreach ($ids as $id) {
        if (!isset($lines[$id]) || ($lines[$id]['ship_to_id'] !== 0)) {
            return false;
        }
    }

    return (bool) $ids;
}

/**
 * A line with its tickets as pieces: each ticket can be named, but a void
 * one and one another return holds. The one form the tickets share is kept
 * apart (shared). A line without tickets stays as it is. Pure.
 *
 * @param array $line    a line of pg_return_pieces_lines()
 * @param array $tickets unit => valid, used or void
 * @param int[] $held    the units other returns name
 * @return array the line; with tickets: tickets, shared, forms (how many
 *               pieces can be told apart), texts, pieces_held
 */
function pg_return_tickets_line(array $line, array $tickets, array $held)
{
    if (!$tickets) {
        return $line;
    }

    $forms = (int) ($line['forms'] ?? 0);

    $line['tickets'] = $tickets;
    $line['shared'] = '';
    $line['pieces_held'] = pg_return_pieces_list(array_merge($line['pieces_held'] ?? array(), $held));

    if (($forms === 1) && (count($tickets) > 1)) {
        $line['shared'] = (string) ($line['texts'][1] ?? '');
        $line['texts'] = array();
    }

    $line['forms'] = max($forms, max(array_keys($tickets)));

    return $line;
}

/**
 * Lines with the event date each reserved, in words, in the language held at
 * the moment. Nothing is said while the calendars are off.
 *
 * @param array $lines any keys => order_item_id, or id
 * @return array the same lines; those that reserved a date with event
 */
function pg_return_event_lines(array $lines)
{
    $ids = array();

    foreach ($lines as $key => $line) {
        $ids[$key] = (int) ($line['order_item_id'] ?? $line['id'] ?? 0);
    }

    $in = implode(',', array_unique(array_filter($ids)));

    if (($in === '') || !defined('CALENDARS') || !CALENDARS) {
        return $lines;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');

    $events = array();

    foreach ((array) db_items("SELECT id, calendar_event_id, recurrence_number FROM order_items WHERE id IN (" . $in . ") AND (calendar_event_id > 0)") as $row) {
        $events[(int) $row['id']] = pg_order_view_told_event_words(pg_calendar_event_order_line((int) $row['calendar_event_id'], (int) $row['recurrence_number']));
    }

    foreach ($ids as $key => $id) {
        if (isset($events[$id])) {
            $lines[$key]['event'] = $events[$id];
        }
    }

    return $lines;
}

/**
 * Lines with the event date they reserved (pg_return_event_lines()) and the
 * tickets they gave (pg_return_tickets_line()), without those a line lost
 * when it was made smaller. A series ticket entered on one of its dates
 * counts as checked in.
 *
 * @param array $lines  pg_return_pieces_lines(): any keys => order_item_id, or id
 * @param int   $except the return whose own pieces are not held
 * @param bool  $states false: without what became of each ticket, for what
 *                      the customer reads
 * @return array the same lines
 */
function pg_return_tickets_lines(array $lines, $except = 0, $states = true)
{
    $lines = pg_return_event_lines($lines);
    $ids = array();

    foreach ($lines as $line) {
        $ids[] = (int) ($line['order_item_id'] ?? $line['id']);
    }

    $in = implode(',', array_unique(array_filter($ids)));

    if (($in === '') || !pg_event_tickets_ready()) {
        return $lines;
    }

    $rows = array();

    foreach ((array) db_items("SELECT id, order_item_id, unit, state FROM event_tickets WHERE order_item_id IN (" . $in . ") AND " . pg_event_ticket_unit_stands_sql() . " ORDER BY unit") as $row) {
        $rows[(int) $row['id']] = $row;
    }

    if (!$rows) {
        return $lines;
    }

    foreach (pg_event_ticket_checkins(array_keys($rows)) as $entry) {
        if ($rows[(int) $entry['ticket_id']]['state'] === 'valid') {
            $rows[(int) $entry['ticket_id']]['state'] = 'used';
        }
    }

    $tickets = array();

    foreach ($rows as $row) {
        $tickets[(int) $row['order_item_id']][(int) $row['unit']] = $states ? (string) $row['state'] : 'valid';
    }

    $held = pg_return_pieces_held(array_keys($tickets), $except);

    foreach ($lines as $key => $line) {
        $id = (int) ($line['order_item_id'] ?? $line['id']);
        $lines[$key] = pg_return_tickets_line($line, $tickets[$id] ?? array(), $held[$id] ?? array());
    }

    return $lines;
}

/**
 * A ticket in words: its number, what its form says, and whether it was
 * checked in or is void. Pure.
 *
 * @param array $line texts, tickets
 * @param int   $unit
 * @return string plain text
 */
function pg_return_ticket_label(array $line, $unit)
{
    $text = (string) ($line['texts'][$unit] ?? '');
    $states = array('used' => lang('Checked in'), 'void' => lang('Voided'));
    $state = (string) $line['tickets'][$unit];

    return lang(array('string' => 'Ticket {var:1}', 'vars' => array((int) $unit)))
        . (($text !== '') ? ' – ' . $text : '')
        . (isset($states[$state]) ? ' · ' . $states[$state] : '');
}
