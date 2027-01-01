<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The units of a return that staff say never left the shop. On a line sent in
 * part the figures cannot tell the units that came back from the ones that
 * will never be sent: staff are asked, and the units that never left are a
 * return of their own, since one return goes one way with all its lines.
 *
 * The answer waits in order_return_items.unsent_quantity: while the return is
 * not refunded, a figure there is the answer and covers the whole line. The
 * refund replaces it with what is true by then (return_refund_unsent.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

/**
 * The units of an order's lines that its returns name as never sent.
 *
 * @param int $order_id
 * @return array order line id => units (of every return that holds its
 *               units), open (those of them not refunded yet)
 */
function pg_return_never_left_units($order_id)
{
    $units = array();

    if (!pg_return_unsent_ready()) {
        return $units;
    }

    foreach ((array) db_items("SELECT order_return_items.order_item_id, SUM(order_return_items.unsent_quantity) AS units,
            SUM(CASE WHEN order_returns.refunded_at > 0 THEN 0 ELSE order_return_items.unsent_quantity END) AS open_units
        FROM order_return_items
        INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
        WHERE (order_returns.order_id = '" . (int) $order_id . "') AND (order_return_items.unsent_quantity > 0)
            AND ((order_returns.refunded_at > 0) OR (order_returns.status IN ('requested', 'approved')))
        GROUP BY order_return_items.order_item_id") as $row) {
        $units[(int) $row['order_item_id']] = array('units' => (int) $row['units'], 'open' => (int) $row['open_units']);
    }

    return $units;
}

/**
 * What can be said of a line: how many of its units can still be named as
 * never sent, and how many sent ones a return can name. Pure.
 *
 * @param array $line  the line in pg_units_to_send()
 * @param int   $held  units the order's returns hold
 * @param array $never the line in pg_return_never_left_units()
 * @return array most, with_buyer, asks (the line was sent in part)
 */
function pg_return_never_left_room(array $line, $held, array $never)
{
    $sent = empty($line['known']) ? 0 : max(0, (int) $line['sent']);
    $most = empty($line['known']) ? 0 : max(0, (int) $line['to_send'] - (int) ($never['open'] ?? 0));

    return array(
        'most'       => $most,
        'with_buyer' => max(0, $sent - max(0, (int) $held - (int) ($never['units'] ?? 0))),
        'asks'       => ($sent > 0) && ($most > 0),
    );
}

/**
 * pg_return_never_left_room() of the lines sent to an address that staff can
 * record a return of.
 *
 * @param int   $order_id
 * @param array $lines pg_return_staff_lines(), any keys
 * @return array order line id => room
 */
function pg_return_never_left_rooms($order_id, array $lines)
{
    $rooms = array();
    $lines = array_filter($lines, function ($line) { return (int) $line['ship_to_id'] > 0; });

    if (!$lines || !pg_return_unsent_ready()) {
        return $rooms;
    }

    $units = pg_orders_units_to_send(array((int) $order_id))[(int) $order_id] ?? array();
    $never = pg_return_never_left_units($order_id);

    foreach ($lines as $line) {
        $id = (int) $line['id'];
        $rooms[$id] = pg_return_never_left_room($units[$id] ?? array(), (int) $line['held'], $never[$id] ?? array());

        // Which of its pieces they are would have to be said as well.
        $rooms[$id]['asks'] = $rooms[$id]['asks'] && ((int) $line['returnable'] > 0) && ((int) ($line['forms'] ?? 0) <= 1) && empty($line['tickets']);
    }

    return $rooms;
}

/**
 * Why a return cannot be recorded as one of units that never left the shop,
 * '' when it can. Checked under the order's return lock too.
 *
 * @param int   $order_id
 * @param array $lines       pg_return_staff_lines()
 * @param array $quantities  order item id => units, checked
 * @param array $parts       kept parts of sets returned before
 * @param bool  $by_customer the request is held to the customer's rules
 * @return string plain text
 */
function pg_return_never_left_refusal($order_id, array $lines, array $quantities, array $parts, $by_customer)
{
    if ($by_customer) {
        return lang('A customer gives back what reached them: only the shop can say that units never left it.');
    }

    if (array_filter($parts)) {
        return lang('Parts the buyer kept had been sent: record their return on its own.');
    }

    $rooms = pg_return_never_left_rooms($order_id, $lines);

    foreach ($quantities as $id => $quantity) {
        $most = $rooms[$id]['most'] ?? 0;

        if ((int) $quantity > $most) {
            return lang(array('string' => '{var:1}: at most {var:2} units can be said never to have left the shop, not {var:3}.', 'vars' => array((string) $lines[$id]['name'], $most, (int) $quantity)));
        }
    }

    return '';
}

/**
 * The staff form's units to return, apart: those that come back, or of which
 * nothing was said, and those that never left the shop. A box left empty says
 * nothing. Pure.
 *
 * @param array      $lines      pg_return_staff_lines() of the delivery
 * @param array      $rooms      pg_return_never_left_rooms()
 * @param array      $quantities order item id => units to return, as typed
 * @param array      $posted     the posted fields: never_left_<order item id>
 * @param array|null $separators pg_number_separators() (null: the site's)
 * @return array quantities, never_left (each order item id => units), errors
 *               (field => text, not yet escaped)
 */
function pg_return_never_left_split(array $lines, array $rooms, array $quantities, array $posted, $separators = null)
{
    $out = array('quantities' => $quantities, 'never_left' => array(), 'errors' => array());

    foreach ($lines as $line) {
        $id = (int) $line['id'];
        $field = 'never_left_' . $id;
        $typed = is_scalar($posted[$field] ?? null) ? trim((string) $posted[$field]) : '';
        $asked = (string) ($quantities[$id] ?? '');

        if (($typed === '') || empty($rooms[$id]['asks']) || (($asked !== '') && !ctype_digit($asked))) {
            continue;
        }

        $units = pg_cart_posted_quantity($typed, $separators);
        $least = max(0, (int) $asked - $rooms[$id]['with_buyer']);
        $most = min((int) $asked, $rooms[$id]['most']);

        if (($units === null) || ($units < $least) || ($units > $most)) {
            $out['errors'][$field] = ($least < $most)
                ? lang(array('string' => '{var:1}: of {var:2} to return, from {var:3} to {var:4} can be units that never left the shop.', 'vars' => array((string) $line['name'], (int) $asked, $least, $most)))
                : lang(array('string' => '{var:1}: of {var:2} to return, {var:3} can be units that never left the shop.', 'vars' => array((string) $line['name'], (int) $asked, $most)));
        } elseif ($units > 0) {
            $out['never_left'][$id] = $units;
            $out['quantities'][$id] = (string) ((int) $asked - $units);
        }
    }

    return $out;
}

/**
 * Records what the staff form asked for: one return, or two where some of the
 * units never left the shop and others come back.
 *
 * @param int    $order_id
 * @param int    $ship_to_id
 * @param array  $split   pg_return_never_left_split()
 * @param string $reason
 * @param string $note
 * @param array  $options as pg_return_staff_record() takes them
 * @return array pg_return_staff_record()'s of the return to go on with, and
 *               beside (that of the units that never left, where it is a
 *               second return)
 */
function pg_return_never_left_record($order_id, $ship_to_id, array $split, $reason, $note, array $options)
{
    // Nothing is asked of the customer for units they never had.
    $wishes = (array) ($options['exchange'] ?? array());
    $never = array('notify' => false, 'never_left' => true, 'pieces' => array(), 'parts' => array(), 'stock' => array(), 'exchange' => array_intersect_key($wishes, $split['never_left'])) + $options;
    $comes = array_filter($split['quantities'], function ($quantity) { return ($quantity !== '') && ((int) $quantity !== 0); }) 
        || array_filter((array) ($options['parts'] ?? array())) || array_filter((array) ($options['pieces'] ?? array()));

    if (!$split['never_left']) {
        return pg_return_staff_record($order_id, $ship_to_id, $split['quantities'], $reason, $note, $options);
    }

    if (!$comes) {
        return pg_return_staff_record($order_id, $ship_to_id, $split['never_left'], $reason, $note, $never);
    }

    // A wish goes with the units of its line, wherever they are.
    $options['exchange'] = array_filter($wishes, function ($id) use ($split) { return !isset($split['never_left'][$id]) || ((int) $split['quantities'][$id] > 0); }, ARRAY_FILTER_USE_KEY);
    $recorded = pg_return_staff_record($order_id, $ship_to_id, $split['quantities'], $reason, $note, $options);

    if ($recorded['ok']) {
        $recorded['beside'] = pg_return_staff_record($order_id, $ship_to_id, $split['never_left'], $reason, $note, $never);
    }

    return $recorded;
}

/**
 * What staff read of the second return the form made. Pure.
 *
 * @param array $recorded pg_return_never_left_record()
 * @return array ok, text (plain, '' when there is none)
 */
function pg_return_never_left_beside_text(array $recorded)
{
    $beside = $recorded['beside'] ?? null;

    if ($beside === null) {
        return array('ok' => true, 'text' => '');
    }

    return array('ok' => $beside['ok'], 'text' => $beside['ok']
        ? lang(array('string' => 'The units that never left the shop are return {var:1}.', 'vars' => array((int) $beside['id'])))
        : lang('The return of the units that never left the shop was not recorded:') . ' ' . $beside['error']);
}

/**
 * Whether a return not refunded yet is one of units that never left the shop.
 * Pure.
 *
 * @param array $return pg_return_load()
 * @return bool
 */
function pg_return_never_left(array $return)
{
    return in_array(true, array_column((array) ($return['items'] ?? array()), 'never_left'), true);
}

/**
 * The lines of a stored return not refunded yet that staff said so of.
 *
 * @param array $return pg_return_load()
 * @return int[] order line ids
 */
function pg_return_never_left_lines(array $return)
{
    return array_map('intval', array_column(array_filter((array) ($return['items'] ?? array()), function ($item) { return !empty($item['never_left']); }), 'order_item_id'));
}

/**
 * Why a return of units that never left cannot be approved the way that asks
 * for the goods; '' for another return. Pure.
 *
 * @param array $return pg_return_load()
 * @return string plain text
 */
function pg_return_never_left_approval_refusal(array $return)
{
    return pg_return_never_left($return)
        ? lang('These units never left the shop, so nothing can be sent back. Approve the return without the goods.')
        : '';
}

/**
 * The lines of which units left the shop after the return said that they never
 * did, in words. Pure.
 *
 * @param array $return pg_return_load(), not refunded yet
 * @param array $units  pg_return_unsent_count() of it
 * @return string plain text, '' while the answer still holds
 */
function pg_return_never_left_gone_text(array $return, array $units)
{
    $texts = array();

    foreach ((array) ($return['items'] ?? array()) as $item) {
        $id = (int) $item['order_item_id'];

        if (!empty($item['never_left']) && isset($units[$id]) && ($units[$id] < (int) $item['quantity'])) {
            $texts[] = lang(array('string' => '{var:1}: only {var:2} of the {var:3} units are still in the shop. The others were sent after the return was recorded and count as sent.', 'vars' => array((string) $item['name'], (int) $units[$id], (int) $item['quantity'])));
        }
    }

    return implode(' ', $texts);
}

/**
 * The question under a line sent in part, '' for another line. Pure.
 *
 * @param array    $line  pg_return_staff_lines()' line
 * @param array    $room  pg_return_never_left_rooms()' line
 * @param callable $value field => what was typed
 * @param callable $wrong field => whether it was refused
 * @return string HTML
 */
function pg_return_never_left_form_html(array $line, array $room, $value, $wrong)
{
    if (empty($room['asks'])) {
        return '';
    }

    $field = 'never_left_' . (int) $line['id'];
    $refused = (bool) $wrong($field);

    return '<div class="d-flex flex-wrap align-items-center gap-3 pb-2">'
        . '<label class="small" style="white-space:normal" for="' . $field . '">' . h(lang('Of these, never left the shop')) . '</label>'
        . '<input type="text" inputmode="numeric" autocomplete="off" maxlength="20" class="form-control form-control-sm text-end' . ($refused ? ' is-invalid" aria-invalid="true' : '') . '" style="width:4rem"'
        . ' id="' . $field . '" name="' . $field . '" value="' . h((string) $value($field)) . '" aria-describedby="' . $field . '_help">'
        . '<div class="small fg-secondary" id="' . $field . '_help" style="white-space:normal">' . h(lang(array('string' => 'Up to {var:1}, for units that will never be sent. They are recorded as a return without goods.', 'vars' => array((int) $room['most'])))) . '</div></div>';
}
