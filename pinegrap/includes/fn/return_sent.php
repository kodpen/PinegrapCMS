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
 * @return array the lines, each with sent (null when not known), never_sent
 *               (the units its returns hold that never left the shop), refunded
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
    $never = array();

    if (array_filter(array_column($lines, 'held'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');
        $never = pg_return_never_left_units($order_id);
    }

    foreach (pg_return_sent_units($lines, $units) as $id => $sent) {
        $never_sent = (int) ($never[$id]['units'] ?? 0);
        $line = array('sent' => $sent, 'never_sent' => $never_sent, 'refunded' => (int) ($refunds[$id]['screen'] ?? 0), 'limited' => false) + $lines[$id];

        if (!$staff && !$line['gift_card']) {
            $line['returnable'] = pg_return_sent_left($line['quantity'], $sent, max(0, $line['held'] - (($sent === null) ? 0 : $never_sent)), $refunds[$id] ?? array());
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
 *                    of withdrawal holds its pieces and no return does)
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
        if (isset($line['sent']) && ((int) $line['held'] - (int) ($line['never_sent'] ?? 0) > (int) $line['sent'])) {
            return lang('More items are in returns than were sent. What was not sent has nothing to send back and needs no return: it can be refunded on the order.');
        }
    }

    return '';
}
