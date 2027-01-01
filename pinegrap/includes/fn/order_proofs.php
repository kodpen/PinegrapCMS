<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Proofs of order lines: a shop that makes to order (print, engraving, cakes,
 * tailoring) shows the buyer a proof before it makes the piece. One
 * order_item_proofs row is one version of one line's proof, and a row is
 * evidence: its file, note and answer are written once. A mistake is replaced
 * by the next version, never edited.
 *
 *   pg_order_proof_mark_lines()    what the completion of an order writes
 *   pg_order_proof_line_state()    where a line stands, from its versions
 *   pg_order_proof_line_waits_sql()  whether it waits, as a condition
 *   pg_order_proof_waits_sql()     the same of an order
 *   pg_order_proofs_of_orders()    both read for a list of orders
 *   pg_order_proof_send()          the next version of a line
 *   pg_order_proof_answer()        the buyer's answer, or staff's for them
 *   pg_order_proof_announce()      the event of a version sent or answered
 *   pg_order_proof_link_token()    what the buyer's link carries
 *
 * That an order waits is worked out here at every reading and stored nowhere;
 * it is no order status. products.proof_required marks the products made to
 * order; a line keeps the mark it was sold with (order_items.proof_required)
 * and waits by that one, so a switch turned later changes no order there is.
 *
 * Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The longest note and answer, and the longest name (answer_name), in
// characters.
define('PG_ORDER_PROOF_TEXT_MAX', 5000);
define('PG_ORDER_PROOF_NAME_MAX', 100);

// Answers one line takes in an hour.
define('PG_ORDER_PROOF_ANSWERS_AN_HOUR', 10);

/**
 * Whether the upgrade has added the table and the marks of the product and the
 * line (files land before the upgrade runs).
 *
 * @return bool
 */
function pg_order_proofs_ready()
{
    return pg_schema_has('products', 'proof_required') && pg_schema_has('order_items', 'proof_required') && pg_schema_has('order_item_proofs');
}

/* ---------------------------------------------------------------------------
   States and moves
   --------------------------------------------------------------------------- */

/**
 * The states a version takes: sent and not answered, approved, sent back with
 * words, and replaced by a later version before it was approved. Pure.
 *
 * @return string[]
 */
function pg_order_proof_states()
{
    return array('sent', 'approved', 'changes', 'replaced');
}

/**
 * Whether a version may go from one state to another. An answer is given
 * once; a new version replaces one that is unanswered or sent back, and leaves
 * an approved one as the evidence it is. Pure.
 *
 * @param string $from
 * @param string $to
 * @return bool
 */
function pg_order_proof_move_allowed($from, $to)
{
    $moves = array(
        'sent' => array('approved', 'changes', 'replaced'),
        'changes' => array('replaced'),
    );

    return isset($moves[(string) $from]) && in_array((string) $to, $moves[(string) $from], true);
}

/**
 * The version with the highest number, null when there is none. Pure.
 *
 * @param array $proofs order_item_proofs rows of one line, in any order
 * @return array|null
 */
function pg_order_proof_newest(array $proofs)
{
    $newest = null;

    foreach ($proofs as $proof) {
        if (($newest === null) || ((int) $proof['version'] > (int) $newest['version'])) {
            $newest = $proof;
        }
    }

    return $newest;
}

/**
 * Where an order line stands. Pure.
 *
 *   ''        no proof is asked: the line has no mark and nothing was sent
 *   to_send   the line is marked and no version was sent
 *   sent      the newest version waits for its answer
 *   changes   the newest version came back; the next one is to be sent
 *   approved  the newest version is approved
 *
 * @param bool  $marked order_items.proof_required
 * @param array $proofs the line's versions
 * @return string
 */
function pg_order_proof_line_state($marked, array $proofs)
{
    $newest = pg_order_proof_newest($proofs);

    if (($newest !== null) && in_array((string) $newest['status'], array('sent', 'changes', 'approved'), true)) {
        return (string) $newest['status'];
    }

    return $marked ? 'to_send' : '';
}

/**
 * Whether a line in this state waits: it is neither made nor shipped yet.
 * Pure.
 *
 * @param string $state pg_order_proof_line_state()
 * @return bool
 */
function pg_order_proof_state_waits($state)
{
    return in_array((string) $state, array('to_send', 'sent', 'changes'), true);
}

/**
 * Whether orders of this status can wait for a proof: a cart has no proofs
 * yet and a cancelled order needs none. 'canceled' is an old spelling of
 * stored orders. Pure.
 *
 * @param string $status orders.status
 * @return bool
 */
function pg_order_proof_order_open($status)
{
    return !in_array((string) $status, array('incomplete', 'cancelled', 'canceled'), true);
}

/**
 * The words of a line's state on a screen.
 *
 * @param string $state pg_order_proof_line_state()
 * @return string '' for a line without a proof
 */
function pg_order_proof_state_label($state)
{
    $labels = array(
        'to_send' => lang('A proof is to be sent'),
        'sent' => lang('Waiting for proof approval'),
        'changes' => lang('Changes asked for in the proof'),
        'approved' => lang('Proof approved'),
    );

    return $labels[(string) $state] ?? '';
}

/**
 * The same as an order's screens and pages write it: a line that would wait
 * reads as closed on a cancelled order, and once it was given back whole or
 * its booking is over (pg_order_proof_line_closed()), as nobody sends or
 * answers a proof of it any more.
 *
 * @param string $state
 * @param bool   $open pg_order_proof_order_open(), and the line not closed
 * @return string '' for a line without a proof
 */
function pg_order_proof_state_shown($state, $open)
{
    return (!$open && in_array((string) $state, array('to_send', 'sent'), true)) ? lang('Closed') : pg_order_proof_state_label($state);
}

/* ---------------------------------------------------------------------------
   Reading
   --------------------------------------------------------------------------- */

/**
 * The condition a line meets once nothing of it is left to make or send: what
 * has been sent, or given back, waits for nobody. A quantity typed on the
 * line says what left, else a parcel that left its address
 * (pg_shipment_left_shop_sql()), as pg_units_to_send() reads it, with two
 * differences:
 *
 * - a marketplace hands its cargo number with a package still open, so its
 *   own number counts once the package is shipped, which is when the address
 *   gets its ship date (mp_order_mark_dates());
 * - a counter sale is paid at the till, and its piece made later: only a
 *   quantity given back ends its wait. A pre-order sold there keeps what was
 *   handed over (counter_handover.php), and that counts as sent.
 *
 * @param string $line   the alias of the order_items row in the query
 * @param string $orders the name or alias of its orders row
 * @return string
 */
function pg_order_proof_line_done_sql($line, $orders)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $dated = "(" . $orders . ".type = 'marketplace' AND EXISTS (SELECT 1 FROM ship_tos AS proof_address WHERE proof_address.id = " . $line . ".ship_to_id AND proof_address.ship_date > '0000-00-00'))";
    $parcel = "EXISTS (SELECT 1 FROM shipping_tracking_numbers AS proof_parcel WHERE proof_parcel.order_id = " . $line . ".order_id AND proof_parcel.ship_to_id = " . $line . ".ship_to_id"
        . " AND " . pg_shipment_left_shop_sql('proof_parcel') . (pg_shipment_rows_ready() ? " AND proof_parcel.source <> 'marketplace'" : '') . ")";
    $counted = pg_order_item_preorder_ready() ? " AND NOT (" . $line . ".preorder_date IS NOT NULL AND " . $line . ".show_shipped_quantity = 1)" : '';
    $sent = "(CASE WHEN " . $orders . ".type = 'local'" . $counted . " THEN 0"
        . " WHEN " . $line . ".show_shipped_quantity <> 0 OR " . $line . ".shipped_quantity > 0 THEN " . $line . ".shipped_quantity"
        . " WHEN " . $dated . " OR " . $parcel . " THEN " . $line . ".quantity ELSE 0 END)";
    $done = array($line . ".quantity <= " . $sent);
    $refunded = pg_schema_has('order_refunds', 'notes') ? pg_order_line_refunded_sql($line) : '';
    $returned = pg_returns_ready() ? pg_order_line_returned_sql($line) : '';

    // Units given back before they left count beside what was sent since.
    if (($returned !== '') && pg_return_unsent_ready()) {
        $sent .= " + " . pg_order_line_returned_sql($line, 'unsent');
        $done = array($line . ".quantity <= " . $sent);
        $refunded .= ($refunded !== '') ? " + " . pg_order_line_returned_sql($line, 'apart') : '';
    }

    if ($refunded !== '') {
        $done[] = $line . ".quantity <= " . $refunded;
        // A unit refunded by lines that also came back as a return had been sent.
        $done[] = $line . ".quantity" . (($returned !== '') ? " + " . $returned : '') . " <= " . $sent . " + " . $refunded;
    }

    if ($returned !== '') {
        $done[] = $line . ".quantity <= " . $returned;
    }

    return "(" . implode(' OR ', $done) . ")";
}

/**
 * The condition a line meets once every unit of it was refunded, or came back
 * and was refunded: its proofs are closed. Goods sent, or given back in part,
 * keep theirs open, as a reprint may need one.
 *
 * @param string $line the alias of the order_items row in the query
 * @return string
 */
function pg_order_proof_line_given_back_sql($line)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');

    $back = array();

    foreach (array(
        pg_schema_has('order_refunds', 'notes') ? pg_order_line_refunded_sql($line) : '',
        pg_returns_ready() ? pg_order_line_returned_sql($line) : '',
    ) as $units) {
        if ($units !== '') {
            $back[] = $line . ".quantity <= " . $units;
        }
    }

    return $back ? "((" . $line . ".quantity > 0) AND (" . implode(' OR ', $back) . "))" : '(1 = 0)';
}

/**
 * The condition a line meets while it waits for a proof:
 * pg_order_proof_line_state(), pg_order_proof_order_open(),
 * pg_order_proof_line_done_sql() and pg_order_proof_booking_over_sql() in
 * one. '(1 = 0)' before the upgrade.
 *
 * @param string $line   the alias of the order_items row in the query
 * @param string $orders the name or alias of its orders row
 * @return string
 */
function pg_order_proof_line_waits_sql($line, $orders = 'orders')
{
    foreach (array($line, $orders) as $name) {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string) $name) !== 1) {
            return '(1 = 0)';
        }
    }

    if (!pg_order_proofs_ready()) {
        return '(1 = 0)';
    }

    // Every version but the newest is approved or replaced, so one that is
    // sent or came back is the newest.
    return "((" . $orders . ".status NOT IN ('incomplete', 'cancelled', 'canceled'))" . pg_order_item_active_sql($line) . "
        AND (
            ((" . $line . ".proof_required = 1) AND NOT EXISTS (
                SELECT 1 FROM order_item_proofs AS proof_approved
                WHERE (proof_approved.order_item_id = " . $line . ".id) AND (proof_approved.status = 'approved')))
            OR EXISTS (
                SELECT 1 FROM order_item_proofs AS proof_open
                WHERE (proof_open.order_item_id = " . $line . ".id) AND (proof_open.status IN ('sent', 'changes')))
        )
        AND NOT " . pg_order_proof_line_done_sql($line, $orders) . "
        AND NOT " . pg_order_proof_booking_over_sql($line) . ")";
}

/**
 * The condition a line meets once the booking its order is the deposit of is
 * over: cancelled, not kept or done, or its time has passed. Such an order
 * never leaves the shop, so the work ends with the booking: the line waits for
 * no answer and its proofs are closed. '(1 = 0)' where no booking points at an
 * order.
 *
 * @param string $line the alias of the order_items row in the query
 * @return string
 */
function pg_order_proof_booking_over_sql($line)
{
    if (!function_exists('pg_booking_deposit_ready') || !pg_booking_deposit_ready()) {
        return '(1 = 0)';
    }

    return "EXISTS (
            SELECT 1 FROM bookings AS proof_booking
            WHERE (proof_booking.order_id = " . $line . ".order_id)
                AND ((proof_booking.status IN ('cancelled', 'no_show', 'done')) OR (proof_booking.end_at <= " . time() . ")))";
}

/**
 * Why nobody sends or answers a proof of a line any more while its order is
 * open. Pure.
 *
 * @param array $line given_back and booking_over, of pg_order_proof_line() or
 *                    of a line of pg_order_proofs_of_orders()
 * @return string a code of pg_order_proof_refusal(), '' for a line that is open
 */
function pg_order_proof_line_closed(array $line)
{
    if (!empty($line['given_back'])) {
        return 'given_back';
    }

    return empty($line['booking_over']) ? '' : 'booking_over';
}

/**
 * The condition an order meets while a line of it waits for a proof, for a
 * query that reads orders. '(1 = 0)' before the upgrade.
 *
 * @param string $table the name or alias orders has in the query
 * @return string
 */
function pg_order_proof_waits_sql($table = 'orders')
{
    $waits = pg_order_proof_line_waits_sql('proof_lines', $table);

    return ($waits === '(1 = 0)') ? $waits : "EXISTS (SELECT 1 FROM order_items AS proof_lines WHERE (proof_lines.order_id = " . $table . ".id) AND " . $waits . ")";
}

/**
 * The same of one address of an order, for a query that reads ship_tos beside
 * its orders row.
 *
 * @return string
 */
function pg_order_proof_address_waits_sql()
{
    $waits = pg_order_proof_line_waits_sql('proof_lines', 'orders');

    return ($waits === '(1 = 0)') ? $waits : "EXISTS (SELECT 1 FROM order_items AS proof_lines WHERE (proof_lines.order_id = ship_tos.order_id) AND (proof_lines.ship_to_id = ship_tos.id) AND " . $waits . ")";
}

/**
 * How the lines of these orders stand. The badge of the orders list, View
 * Order, the buyer's order page and the API read this one.
 *
 * A line is listed when it is marked or has a version; an order
 * without such a line is not in the answer. A line that is sent or given
 * back keeps its state and waits no more.
 *
 * @param array|int $order_ids
 * @return array order id => waits (bool) and lines: order item id => state,
 *               waits, given_back (whole) and booking_over, which close its
 *               proofs (pg_order_proof_line_closed()), marked, ship_to_id,
 *               proofs (order_item_proofs rows, newest first)
 */
function pg_order_proofs_of_orders($order_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $order_ids), function ($id) { return $id > 0; })));

    if (!$ids || !pg_order_proofs_ready()) {
        return array();
    }

    $list = implode(', ', $ids);
    $proofs = array();

    foreach ((array) db_items(
        "SELECT * FROM order_item_proofs
        WHERE order_id IN (" . $list . ")
        ORDER BY order_item_id, version DESC") as $proof) {
        $proofs[(int) $proof['order_item_id']][] = $proof;
    }

    $lines = db_items(
        "SELECT
            order_items.id,
            order_items.order_id,
            order_items.ship_to_id,
            order_items.proof_required,
            " . pg_order_proof_line_waits_sql('order_items') . " AS waits,
            " . pg_order_proof_line_given_back_sql('order_items') . " AS given_back,
            " . pg_order_proof_booking_over_sql('order_items') . " AS booking_over
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (order_items.order_id IN (" . $list . "))" . pg_order_item_active_sql() . "
            AND ((order_items.proof_required = 1)" . ($proofs ? " OR (order_items.id IN (" . implode(', ', array_keys($proofs)) . "))" : "") . ")
        ORDER BY order_items.ship_to_id, order_items.id");

    $orders = array();

    foreach ((array) $lines as $line) {
        $id = (int) $line['id'];
        $order_id = (int) $line['order_id'];
        $marked = ((int) $line['proof_required'] === 1);
        $line_proofs = $proofs[$id] ?? array();
        $state = pg_order_proof_line_state($marked, $line_proofs);
        $waits = ((int) $line['waits'] === 1);

        if (!isset($orders[$order_id])) {
            $orders[$order_id] = array('waits' => false, 'lines' => array());
        }

        $orders[$order_id]['waits'] = $orders[$order_id]['waits'] || $waits;
        $orders[$order_id]['lines'][$id] = array('state' => $state, 'waits' => $waits, 'given_back' => ((int) $line['given_back'] === 1), 'booking_over' => ((int) $line['booking_over'] === 1), 'marked' => $marked, 'ship_to_id' => (int) $line['ship_to_id'], 'proofs' => $line_proofs);
    }

    return $orders;
}

/**
 * The orders among these that wait for a proof, for a list's badge.
 *
 * @param array $order_ids
 * @return array order id => true
 */
function pg_order_proofs_waiting($order_ids)
{
    return array_map(function () { return true; }, array_filter(pg_order_proofs_of_orders($order_ids), function ($order) {
        return $order['waits'];
    }));
}

/**
 * An order line as the writers and the link below ask for it.
 *
 * @param int $order_item_id
 * @return array|null id, order_id, order_status, order_number, reference_code,
 *                    given_back (1 when it was given back whole),
 *                    booking_over (1 when the booking it is the deposit of is over)
 */
function pg_order_proof_line($order_item_id)
{
    if (((int) $order_item_id <= 0) || !pg_order_proofs_ready()) {
        return null;
    }

    $line = db_item(
        "SELECT
            order_items.id,
            order_items.order_id,
            orders.status AS order_status,
            orders.order_number,
            orders.reference_code,
            orders.billing_email_address,
            orders.billing_first_name,
            " . pg_order_proof_line_given_back_sql('order_items') . " AS given_back,
            " . pg_order_proof_booking_over_sql('order_items') . " AS booking_over
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE (order_items.id = '" . (int) $order_item_id . "')" . pg_order_item_active_sql());

    return $line ? $line : null;
}

/* ---------------------------------------------------------------------------
   Writing
   --------------------------------------------------------------------------- */

/**
 * Marks the lines of an order whose products need a proof now. Called once,
 * as the order completes (pg_order_complete_lines()); only a line inserted into
 * a complete order brings its mark (pg_order_proof_line_mark_sql()). A set goes by its own mark, not by its parts'.
 * An order sent again (orders.follows_kind resend_*) gets none: its goods had
 * left the shop once, so their proof is behind them. Staff may still send one.
 *
 * @param int $order_id
 */
function pg_order_proof_mark_lines($order_id)
{
    if (((int) $order_id <= 0) || !pg_order_proofs_ready()) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    db_q(
        "UPDATE order_items
        SET proof_required = 1
        WHERE
            (order_id IN (SELECT orders.id FROM orders WHERE (orders.id = ?)" . pg_order_gave_sql() . "))" . pg_order_item_active_sql() . "
            AND (product_id IN (SELECT products.id FROM products WHERE products.proof_required = 1))",
        array((int) $order_id));
}

/**
 * The same mark as a part of the statement that inserts a line, for an order
 * that is written complete (the marketplace import): no run cut off between
 * two statements leaves a line without it.
 *
 * @param int $product_id
 * @return string ", proof_required = ..." for an INSERT ... SET, '' before
 *                the upgrade
 */
function pg_order_proof_line_mark_sql($product_id)
{
    if (!pg_order_proofs_ready()) {
        return '';
    }

    return ", proof_required = COALESCE((SELECT products.proof_required FROM products WHERE products.id = '" . (int) $product_id . "'), 0)";
}

/**
 * Why a proof cannot be sent or answered, as a sentence for the person.
 *
 * @param string $code
 * @return string
 */
function pg_order_proof_refusal($code)
{
    $texts = array(
        'not_ready' => lang('The database has to be updated first.'),
        'gone' => lang('The order line could not be found.'),
        'cart' => lang('A proof can be sent once the order is placed.'),
        'cancelled' => lang('The order is cancelled, so its proofs are closed.'),
        'given_back' => lang('This item was refunded in full, so its proofs are closed.'),
        'booking_over' => lang('The booking of this order was cancelled or has ended, so its proofs are closed.'),
        'file' => lang('Choose the file of the proof.'),
        'long' => lang(array('string' => 'Write at most {var:1} characters.', 'vars' => array(PG_ORDER_PROOF_TEXT_MAX))),
        'name' => lang('Write your name.'),
        'words' => lang('Write what is to be changed.'),
        'note' => lang('Write how the buyer approved the proof.'),
        'answer' => lang('A proof is approved or sent back for changes.'),
        'staff' => lang('Only the buyer can ask for changes. Send a new version instead.'),
        'newer' => lang('There is a newer version of this proof.'),
        'meanwhile' => lang('Somebody else sent a version of this proof meanwhile. Look at it first.'),
        'answered' => lang('This proof was already answered.'),
        'often' => lang('This proof was answered many times in the last hour. Try again later.'),
        'failed' => lang('The proof could not be saved. Try again.'),
    );

    return $texts[(string) $code] ?? $texts['failed'];
}

/**
 * The answer of a writer that did nothing.
 *
 * @param string $code
 * @return array ok, code, error, proof
 */
function pg_order_proof_refused($code)
{
    return array('ok' => false, 'code' => (string) $code, 'error' => pg_order_proof_refusal($code), 'proof' => null);
}

/**
 * What stops the sending of a version, '' for nothing. Pure.
 *
 * @param array|null $line    pg_order_proof_line()
 * @param int        $file_id a file that exists, 0 for none
 * @param string     $note
 * @return string a code of pg_order_proof_refusal()
 */
function pg_order_proof_send_problem($line, $file_id, $note)
{
    if (!$line) {
        return 'gone';
    }

    if ((string) $line['order_status'] === 'incomplete') {
        return 'cart';
    }

    if (!pg_order_proof_order_open($line['order_status'])) {
        return 'cancelled';
    }

    if (pg_order_proof_line_closed($line) !== '') {
        return pg_order_proof_line_closed($line);
    }

    if ((int) $file_id <= 0) {
        return 'file';
    }

    return (mb_strlen((string) $note, 'UTF-8') > PG_ORDER_PROOF_TEXT_MAX) ? 'long' : '';
}

/**
 * What stops an answer, '' for nothing. The buyer approves or asks for
 * changes, with a name and, for changes, the words; staff may only approve,
 * and say how the buyer did. Pure.
 *
 * @param array|null $line    pg_order_proof_line()
 * @param array      $proof   the version answered
 * @param string     $answer  approved or changes
 * @param int        $user_id the member of staff, 0 for the buyer
 * @param string     $name
 * @param string     $note
 * @param int        $answers the line's answers of the last hour
 * @return string a code of pg_order_proof_refusal()
 */
function pg_order_proof_answer_problem($line, array $proof, $answer, $user_id, $name, $note, $answers)
{
    if (!$line) {
        return 'gone';
    }

    if (!pg_order_proof_order_open($line['order_status'])) {
        return 'cancelled';
    }

    if (pg_order_proof_line_closed($line) !== '') {
        return pg_order_proof_line_closed($line);
    }

    if (!in_array($answer, array('approved', 'changes'), true)) {
        return 'answer';
    }

    if ((string) $proof['status'] === 'replaced') {
        return 'newer';
    }

    if (!pg_order_proof_move_allowed($proof['status'], $answer)) {
        return 'answered';
    }

    if ((int) $user_id > 0) {
        if ($answer !== 'approved') {
            return 'staff';
        }

        if ((string) $note === '') {
            return 'note';
        }
    } else {
        if ((string) $name === '') {
            return 'name';
        }

        if (($answer === 'changes') && ((string) $note === '')) {
            return 'words';
        }
    }

    if (mb_strlen((string) $note, 'UTF-8') > PG_ORDER_PROOF_TEXT_MAX) {
        return 'long';
    }

    return ((int) $answers >= PG_ORDER_PROOF_ANSWERS_AN_HOUR) ? 'often' : '';
}

/**
 * Sends the next version of a line's proof: the version before it, when it is
 * unanswered or came back, becomes 'replaced'.
 *
 * The caller has checked the person's right and hands in a file made for the
 * proof: a file picked from Files is copied first, because the proof's file
 * must stay as it was approved and goes with the order. The caller tells the
 * buyer; the event is announced here, as every door ends here. Runs in a
 * transaction of its own.
 *
 * @param int    $order_item_id
 * @param int    $file_id files.id
 * @param string $note    the staff's words to the buyer
 * @param int    $user_id the member of staff, 0 for an application
 * @param int    $now     0 for the present
 * @return array ok, code, error, proof (the new row)
 */
function pg_order_proof_send($order_item_id, $file_id, $note, $user_id, $now = 0)
{
    if (!pg_order_proofs_ready()) {
        return pg_order_proof_refused('not_ready');
    }

    $now = ((int) $now > 0) ? (int) $now : time();
    $note = trim((string) $note);
    $line = pg_order_proof_line($order_item_id);
    $file_id = ((int) $file_id > 0) ? (int) db_value("SELECT id FROM files WHERE id = '" . (int) $file_id . "'") : 0;
    $problem = pg_order_proof_send_problem($line, $file_id, $note);

    if ($problem !== '') {
        return pg_order_proof_refused($problem);
    }

    // Two people sending at the same moment get two versions: the number is
    // unique on the line, and the one refused takes the next.
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        if (!db_q("START TRANSACTION")) {
            break;
        }

        $added = db_q(
            "INSERT INTO order_item_proofs (order_id, order_item_id, version, file_id, note, status, sent_by, sent_at, updated_at)
            SELECT ?, ?, COALESCE(MAX(version), 0) + 1, ?, ?, 'sent', ?, ?, ?
            FROM order_item_proofs
            WHERE order_item_id = ?",
            array((int) $line['order_id'], (int) $line['id'], $file_id, $note, max(0, (int) $user_id), $now, $now, (int) $line['id']));

        if ($added) {
            $proof = db_item("SELECT * FROM order_item_proofs WHERE id = '" . (int) mysqli_insert_id(db::$con) . "'");

            $replaced = $proof && db_q(
                "UPDATE order_item_proofs
                SET status = 'replaced', updated_at = ?
                WHERE (order_item_id = ?) AND (version < ?) AND (status IN ('sent', 'changes'))",
                array($now, (int) $line['id'], (int) $proof['version']));

            if ($replaced && db_q("COMMIT")) {
                pg_order_proof_touch($line['order_id']);
                pg_order_proof_announce($proof, $line['order_number']);

                return array('ok' => true, 'code' => '', 'error' => '', 'proof' => $proof);
            }
        }

        db_q("ROLLBACK");
    }

    return pg_order_proof_refused('failed');
}

/**
 * Whether an answer to a version would be taken now; nothing is written.
 *
 * @param int    $proof_id
 * @param string $answer
 * @param string $name
 * @param string $note
 * @param int    $user_id
 * @param int    $now
 * @return array of pg_order_proof_answer(); when ok also line
 *               (pg_order_proof_line()), name and note as they are stored
 */
function pg_order_proof_answer_check($proof_id, $answer, $name, $note, $user_id, $now)
{
    if (!pg_order_proofs_ready()) {
        return pg_order_proof_refused('not_ready');
    }

    $name = mb_substr(trim((string) $name), 0, PG_ORDER_PROOF_NAME_MAX, 'UTF-8');
    $note = trim((string) $note);
    $proof = db_item("SELECT * FROM order_item_proofs WHERE id = '" . (int) $proof_id . "'");

    if (!$proof) {
        return pg_order_proof_refused('gone');
    }

    $line = pg_order_proof_line($proof['order_item_id']);
    $problem = pg_order_proof_answer_problem($line, $proof, $answer, $user_id, $name, $note, pg_order_proof_answers_since($proof['order_item_id'], (int) $now - 3600));

    return ($problem !== '') ? pg_order_proof_refused($problem)
        : array('ok' => true, 'code' => '', 'error' => '', 'proof' => $proof, 'line' => $line, 'name' => $name, 'note' => $note);
}

/**
 * Writes the answer to a version. Only the newest one takes it, and once: of
 * two answers, or an answer and a new version, of the same moment the first
 * counts.
 *
 * The caller has checked the link, the buyer's account or the person's right,
 * and tells the other side; the event is announced here.
 *
 * @param int    $proof_id
 * @param string $answer  approved or changes
 * @param string $name    as typed by the buyer; staff's own name
 * @param string $note    the buyer's words; staff's on how the buyer approved
 * @param int    $user_id the member of staff who answers for the buyer, 0
 *                        for the buyer, signed in or not
 * @param int    $now     0 for the present
 * @return array ok, code, error, proof (the row after)
 */
function pg_order_proof_answer($proof_id, $answer, $name, $note, $user_id = 0, $now = 0)
{
    $now = ((int) $now > 0) ? (int) $now : time();
    $checked = pg_order_proof_answer_check($proof_id, $answer, $name, $note, $user_id, $now);

    if (!$checked['ok']) {
        return $checked;
    }

    $proof = $checked['proof'];

    $written = db_q(
        "UPDATE order_item_proofs
        SET status = ?, answered_by = ?, answer_name = ?, answer_note = ?, answered_at = ?, updated_at = ?
        WHERE (id = ?) AND (status = 'sent')",
        array($answer, max(0, (int) $user_id), $checked['name'], $checked['note'], $now, $now, (int) $proof['id']));

    if (!$written) {
        return pg_order_proof_refused('failed');
    }

    $changed = (mysqli_affected_rows(db::$con) > 0);
    $after = db_item("SELECT * FROM order_item_proofs WHERE id = '" . (int) $proof['id'] . "'");

    if (!$changed) {
        return pg_order_proof_refused(($after && ((string) $after['status'] === 'replaced')) ? 'newer' : 'answered');
    }

    pg_order_proof_touch($proof['order_id']);
    pg_order_proof_announce($after, $checked['line']['order_number']);

    return array('ok' => true, 'code' => '', 'error' => '', 'proof' => $after);
}

/**
 * The answers a line was given since a moment.
 *
 * @param int $order_item_id
 * @param int $since
 * @return int
 */
function pg_order_proof_answers_since($order_item_id, $since)
{
    return (int) db_value(
        "SELECT COUNT(*) FROM order_item_proofs
        WHERE (order_item_id = '" . (int) $order_item_id . "') AND (answered_at > '" . (int) $since . "')");
}

/**
 * Who answered a version: buyer, staff, or '' while nobody has. Pure.
 *
 * @param array $proof order_item_proofs row
 * @return string
 */
function pg_order_proof_answered_by(array $proof)
{
    if ((int) $proof['answered_at'] <= 0) {
        return '';
    }

    return ((int) $proof['answered_by'] > 0) ? 'staff' : 'buyer';
}

/**
 * The event a version announces in the state it was just given, '' for none.
 * Pure.
 *
 * @param string $status order_item_proofs.status
 * @return string
 */
function pg_order_proof_event($status)
{
    $events = array('sent' => 'order.proof.sent', 'approved' => 'order.proof.approved', 'changes' => 'order.proof.changes_requested');

    return $events[(string) $status] ?? '';
}

/**
 * What the event carries. id is the order's, as in every order.* event. The
 * name and the words of the buyer and the shop's note are left out, as a
 * return's event leaves them out: whoever may read the order reads them there.
 * Pure.
 *
 * @param array  $proof order_item_proofs row
 * @param string $order_number
 * @return array
 */
function pg_order_proof_event_payload(array $proof, $order_number)
{
    $by = pg_order_proof_answered_by($proof);

    return array(
        'id' => (int) $proof['order_id'],
        'order_number' => (string) $order_number,
        'proof_id' => (int) $proof['id'],
        'order_item_id' => (int) $proof['order_item_id'],
        'version' => (int) $proof['version'],
        'state' => (string) $proof['status'],
        'answered_by' => ($by !== '') ? $by : null,
    );
}

/**
 * Announces a version that was just sent or answered to the webhooks and the
 * flows. The two writers above call it, so the panel, the buyer's page and the
 * API announce alike, and once.
 *
 * @param array  $proof order_item_proofs row as it stands
 * @param string $order_number
 */
function pg_order_proof_announce(array $proof, $order_number)
{
    $event = pg_order_proof_event($proof['status']);

    if ($event !== '') {
        pg_announce($event, pg_order_proof_event_payload($proof, $order_number));
    }
}

/**
 * Moves the order's stamp: whoever reads the orders changed since a moment
 * (the API's modified_since, ShipWorks) reads one whose proof was sent or
 * answered again.
 *
 * @param int $order_id
 */
function pg_order_proof_touch($order_id)
{
    db("UPDATE orders SET " . pg_order_touch_sql() . " WHERE id = '" . (int) $order_id . "'");
}

/**
 * Removes the proofs of an order that is being deleted, with their files. A
 * file another proof or a product form answer holds stays.
 *
 * @param int $order_id
 */
function pg_order_proofs_delete_for_order($order_id)
{
    if (((int) $order_id <= 0) || !pg_order_proofs_ready()) {
        return;
    }

    pg_order_proof_files_delete("order_id = '" . (int) $order_id . "'");
    db("DELETE FROM order_item_proofs WHERE order_id = '" . (int) $order_id . "'");
}

/**
 * Removes the files of these versions, from the disk too. A file another
 * proof or a product form answer holds stays.
 *
 * @param string $where a condition on order_item_proofs, escaped
 */
function pg_order_proof_files_delete($where)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');

    $rows = (array) db_items("SELECT id AS file_id, name FROM files WHERE id IN (SELECT file_id FROM order_item_proofs WHERE (" . $where . "))");

    if (!$rows) {
        return;
    }

    $ids = implode(', ', array_map('intval', array_column($rows, 'file_id')));
    $files = pg_pfu_files_to_remove($rows, array_merge(
        (array) db_values("SELECT file_id FROM order_item_proofs WHERE (file_id IN (" . $ids . ")) AND NOT (" . $where . ")"),
        (array) db_values("SELECT file_id FROM form_data WHERE file_id IN (" . $ids . ")")));

    if (!$files) {
        return;
    }

    pg_image_derivative_forget(array_keys($files));
    db("DELETE FROM files WHERE id IN (" . implode(', ', array_keys($files)) . ")");

    if (defined('FILE_DIRECTORY_PATH')) {
        pg_pfu_unlink_files(array_values($files), FILE_DIRECTORY_PATH);
    }
}

/**
 * The title of an order's bell rows: its number, else its id.
 *
 * @param int $order_id
 * @return string
 */
function pg_order_proof_bell_title($order_id)
{
    $number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "'");

    return (($number !== '') && ($number !== '0')) ? $number : (string) (int) $order_id;
}

/**
 * The bell row of a buyer's answer, for those the row of a placed order rings
 * for (below). order_total holds which answer it was, as for a return. Whoever
 * takes the buyer's answer calls it, once an answer.
 *
 * @param array $proof order_item_proofs row after the answer
 * @return int|false the notification id, false for none
 */
function pg_order_proof_notify_answer(array $proof)
{
    if (!in_array((string) $proof['status'], array('approved', 'changes'), true)) {
        return false;
    }

    return create_notification(array(
        'action' => 'order_proof',
        'type' => 'info',
        'title' => pg_order_proof_bell_title($proof['order_id']),
        'order_id' => (int) $proof['order_id'],
        'order_total' => (string) $proof['status'],
        'user' => 'system',
    ));
}

/**
 * The bell row of an order that was placed with a marked line: a proof is to
 * be sent. One an order, whatever the number of its lines; none for an order
 * nothing of which waits.
 *
 * @param int $order_id
 * @return int|false the notification id, false for none
 */
function pg_order_proof_notify_staff($order_id)
{
    if (!isset(pg_order_proofs_waiting(array($order_id))[(int) $order_id])) {
        return false;
    }

    return create_notification(array(
        'action' => 'order_proof',
        'type' => 'info',
        'title' => pg_order_proof_bell_title($order_id),
        'order_id' => (int) $order_id,
        'user' => 'system',
    ));
}

/* ---------------------------------------------------------------------------
   The buyer's link
   --------------------------------------------------------------------------- */

/**
 * The mark a line's link carries: an HMAC of the line and its order under the
 * site's own key. The order's reference code is in it, so an order that later
 * gets the same ids is not opened by an old link; nor is the order of a
 * person erased since. Pure but for the panel's words.
 *
 * @param array  $line pg_order_proof_line()
 * @param string $key  pg_encryption_key_own()
 * @return string 64 hex characters, '' without a line or a key
 */
function pg_order_proof_link_token(array $line, $key)
{
    if (((int) ($line['id'] ?? 0) <= 0) || ((int) ($line['order_id'] ?? 0) <= 0) || ((string) $key === '')) {
        return '';
    }

    // get_file.php asks this without functions.php.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');

    return hash_hmac('sha256', "order-line-proof\n" . (int) $line['order_id'] . "\n" . (int) $line['id'] . "\n" . (string) ($line['reference_code'] ?? '')
        . (pg_privacy_order_erased($line) ? "\nerased" : ''), (string) $key);
}

/**
 * The query string of a line's link, the same for every version: it opens the
 * newest. Pure.
 *
 * @param array  $line pg_order_proof_line()
 * @param string $key  pg_encryption_key_own()
 * @return string '' when no link can be made
 */
function pg_order_proof_link_query(array $line, $key)
{
    $token = pg_order_proof_link_token($line, $key);

    return ($token !== '') ? 'line=' . (int) $line['id'] . '&token=' . $token : '';
}

/**
 * Whether a link opens this line: its mark is the line's and the order is not
 * cancelled. Pure.
 *
 * @param array|null $line  pg_order_proof_line()
 * @param mixed      $token from the address
 * @param string     $key   pg_encryption_key_own()
 * @return bool
 */
function pg_order_proof_link_opens($line, $token, $key)
{
    if (!is_array($line) || !is_string($token) || !pg_order_proof_order_open($line['order_status'])) {
        return false;
    }

    $expected = pg_order_proof_link_token($line, $key);

    return ($expected !== '') && hash_equals($expected, $token);
}
