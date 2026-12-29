<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How many of an order's lines a customer may ask back while the goods go in
 * parts: no more than were sent. What is not sent yet can be cancelled or
 * refunded, there is nothing to send back. Staff are not limited, they are
 * told how many were sent.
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

/**
 * How many of each line were sent, as far as anybody recorded it. Pure.
 *
 * An address none of whose units is recorded as sent says nothing: a shop
 * that records no shipping would otherwise refuse every buyer who holds the
 * goods (pg_return_goods_left() reads the ship date for it). A counter sale
 * was handed over whole, but for a pre-order that waits: of it the units
 * handed over are known.
 *
 * @param array $lines order item id => ship_to_id, as pg_return_order_lines()
 * @param array $units pg_units_to_send() of the order
 * @return array order item id => int, or null where it is not known
 */
function pg_return_sent_units(array $lines, array $units)
{
    $address = array();
    $sent = array();

    foreach ($lines as $id => $line) {
        $address[(int) $line['ship_to_id']] = ($address[(int) $line['ship_to_id']] ?? 0) + (int) ($units[$id]['sent'] ?? 0);
    }

    foreach ($lines as $id => $line) {
        if (!empty($line['counter_waits'])) {
            $sent[$id] = (int) $line['shipped_quantity'];
            continue;
        }

        $known = ((int) $line['ship_to_id'] > 0) && ($address[(int) $line['ship_to_id']] > 0) && !empty($units[$id]['known']);
        $sent[$id] = $known ? (int) $units[$id]['sent'] : null;
    }

    return $sent;
}

/**
 * How many of a line a customer may still ask back: those sent, less the
 * ones returns hold and the sent ones a refund by lines gave back. Such a
 * refund takes the units that were not sent first. A return that paid money
 * names other units than it; any other return may name the same ones, so of
 * those two the larger counts. Pure.
 *
 * @param int      $quantity the line's quantity
 * @param int|null $sent     how many were sent, null when it is not known
 * @param int      $held     the units returns hold (pg_return_held())
 * @param array    $refunds  the line in pg_credit_points_lines_counted():
 *                           screen, paid
 * @return int
 */
function pg_return_sent_left($quantity, $sent, $held, array $refunds)
{
    $most = ($sent === null) ? (int) $quantity : min((int) $quantity, (int) $sent);
    $refunded = max(0, (int) ($refunds['screen'] ?? 0) - ((int) $quantity - $most));
    $paid = min((int) $held, (int) ($refunds['paid'] ?? 0));

    return max(0, $most - $paid - max((int) $held - $paid, $refunded));
}

/**
 * The lines of an order with how many were sent, and for a customer with no
 * more to return than that.
 *
 * @param int   $order_id
 * @param array $lines pg_return_order_lines(): order item id => line
 * @param bool  $staff true: returnable stays as it is, but for a counter line
 *                     that waits: its return is recorded as received at once,
 *                     and a unit never handed over cannot come back
 * @return array the lines, each with sent (null when not known), refunded
 *               (units a refund by lines gave back; 0 for staff) and limited
 *               (returnable is lower because units were not sent)
 */
function pg_return_sent_lines($order_id, array $lines, $staff)
{
    if (!$lines) {
        return $lines;
    }

    $order_id = (int) $order_id;
    $units = array();

    if (max(array_column($lines, 'ship_to_id')) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
        $units = pg_orders_units_to_send(array($order_id))[$order_id] ?? array();
    }

    $refunds = $staff ? array() : pg_credit_points_lines_counted($order_id);

    foreach (pg_return_sent_units($lines, $units) as $id => $sent) {
        $line = array('sent' => $sent, 'refunded' => (int) ($refunds[$id]['screen'] ?? 0), 'limited' => false) + $lines[$id];

        if (!$staff && !$line['gift_card']) {
            $line['returnable'] = pg_return_sent_left($line['quantity'], $sent, $line['held'], $refunds[$id] ?? array());
            $line['limited'] = ($sent !== null) && ($sent < $line['quantity']);
        } elseif (!empty($line['counter_waits'])) {
            $line['returnable'] = min($line['returnable'], max(0, $sent - $line['held']));
        }

        $lines[$id] = $line;
    }

    return $lines;
}

/**
 * How many of a line were sent, in words. Pure.
 *
 * @param array $line quantity, sent
 * @return string plain text, '' when all were sent or it is not known
 */
function pg_return_sent_text(array $line)
{
    return (isset($line['sent']) && ((int) $line['sent'] < (int) $line['quantity']))
        ? lang(array('string' => '{var:1} of {var:2} sent', 'vars' => array((int) $line['sent'], (int) $line['quantity'])))
        : '';
}

/**
 * pg_return_sent_text() as it stands under a line's name.
 *
 * @param array  $line
 * @param string $class the page's classes for quiet text
 * @return string HTML
 */
function pg_return_sent_html(array $line, $class)
{
    $text = pg_return_sent_text($line);

    return ($text !== '') ? '<div class="' . $class . '">' . h($text) . '</div>' : '';
}

/**
 * Why a customer cannot ask for any of a line. Pure.
 *
 * @param array $line gift_card, sent, held, refunded, withdrawn (a statement
 *                    of withdrawal holds its pieces and no return does),
 *                    kept_part (pg_return_kept_part_lines())
 * @return string plain text
 */
function pg_return_none_text(array $line)
{
    if (!empty($line['gift_card'])) {
        return lang('Gift cards cannot be returned');
    }

    if (isset($line['sent']) && ((int) $line['sent'] === 0)) {
        return lang('Not sent yet');
    }

    if (empty($line['held']) && !empty($line['refunded'])) {
        return lang('Already refunded');
    }

    if (!empty($line['kept_part'])) {
        return lang('You kept a part of this set. Please contact the shop about it.');
    }

    return !empty($line['withdrawn']) ? lang('Already withdrawn') : lang('Already in a return');
}

/**
 * The refusal of a customer who asks for more of a line than was sent. Pure.
 *
 * @param array $line name, quantity, sent, returnable
 * @return string plain text
 */
function pg_return_sent_refusal(array $line)
{
    if ((int) $line['sent'] === 0) {
        return lang(array('string' => '{var:1} has not been sent yet, so it cannot be returned.', 'vars' => array((string) pg_tr_data_text((string) $line['name']))));
    }

    return lang(array(
        'string' => '{var:1}: at most {var:2} can be returned. So far {var:3} of {var:4} were sent.',
        'vars'   => array((string) pg_tr_data_text((string) $line['name']), (int) $line['returnable'], (int) $line['sent'], (int) $line['quantity'])));
}

/**
 * The lines of an order, each with whether it is a set that came back while
 * the buyer kept one of its parts: such a part cannot be returned later, as
 * the set's own units are used up. One query for the order, and none while no
 * return holds a line.
 *
 * @param int   $order_id
 * @param array $lines order item id => line: held
 * @param bool  $staff who reads the lines
 * @return array the lines, each with kept_part: 'staff' or 'buyer' (who is
 *               told, pg_return_kept_part_text()), '' for any other line
 */
function pg_return_kept_part_lines($order_id, array $lines, $staff)
{
    foreach ($lines as $id => $line) {
        $lines[$id]['kept_part'] = '';
    }

    if (!array_filter(array_column($lines, 'held')) || !pg_schema_has('order_return_item_parts')) {
        return $lines;
    }

    $rows = db_items(
        "SELECT
            order_returns.status,
            order_returns.shipped_at,
            order_returns.received_at,
            order_returns.refunded_at,
            order_return_items.order_item_id
        FROM order_returns
        JOIN order_return_items ON order_return_items.return_id = order_returns.id
        WHERE (order_returns.order_id = '" . (int) $order_id . "')
            AND EXISTS (SELECT 1 FROM order_return_item_parts
                WHERE (order_return_item_parts.return_item_id = order_return_items.id) AND (order_return_item_parts.kept_quantity > 0))");

    foreach ((array) $rows as $row) {
        if (isset($lines[(int) $row['order_item_id']]) && pg_return_holds_goods($row)) {
            $lines[(int) $row['order_item_id']]['kept_part'] = $staff ? 'staff' : 'buyer';
        }
    }

    return $lines;
}

/**
 * Why a part of a set the buyer kept cannot be returned later, and what can
 * be done. Pure.
 *
 * @param array $line kept_part (pg_return_kept_part_lines())
 * @return string plain text, '' for any other line
 */
function pg_return_kept_part_text(array $line)
{
    if (empty($line['kept_part'])) {
        return '';
    }

    return ($line['kept_part'] === 'staff')
        ? lang('The buyer kept a part of this set when it came back. The set counts as returned, so that part cannot be returned later, but you can refund it by hand.')
        : lang('You kept a part of this set when you returned it. The set counts as returned, so that part cannot be returned here. Please contact the shop.');
}

/**
 * pg_return_kept_part_text() of the sets with nothing left to return, each
 * after its name. Pure.
 *
 * @param array $lines name, returnable, kept_part
 * @return string plain text, '' when there is none
 */
function pg_return_kept_part_names(array $lines)
{
    $texts = array();

    foreach ($lines as $line) {
        $text = ((int) $line['returnable'] > 0) ? '' : pg_return_kept_part_text($line);

        if ($text !== '') {
            $texts[] = $line['name'] . ': ' . $text;
        }
    }

    return implode(' ', $texts);
}

/**
 * What staff read on a return while returns hold more of one of its lines
 * than was sent. Pure.
 *
 * @param array $lines     the return's lines: sent, held
 * @param bool  $on_order  the order's screen can refund its payment
 *                         (pg_payment_refund_on_order_screen()); without that
 *                         the return is the way, and nothing is said
 * @return string plain text, '' when none does
 */
function pg_return_sent_beyond_text(array $lines, $on_order = true)
{
    if (!$on_order) {
        return '';
    }

    foreach ($lines as $line) {
        if (isset($line['sent']) && ((int) $line['held'] > (int) $line['sent'])) {
            return lang('More items are in returns than were sent. What was not sent has nothing to send back and needs no return: it can be refunded on the order.');
        }
    }

    return '';
}
