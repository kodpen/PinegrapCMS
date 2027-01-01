<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The returned units that had not left the shop when their money went back:
 * the refund of a return keeps how many they are
 * (order_return_items.unsent_quantity), so the order does not ask for them
 * again, and puts them back into stock. What was sent and came back is the
 * return's own card (returns_stock.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');

/**
 * How many units of a returned line had not left the shop. A return names
 * units that were sent as far as so many are with the buyer; only the rest of
 * it can be units still here. Pure.
 *
 * @param array $line     the line in pg_units_to_send(), this return not
 *                        counted
 * @param int   $quantity units this return names
 * @param array $others   the line's other returns that count before it
 *                        (pg_return_unsent_names_sent()): returned (their
 *                        units), unsent (those of them that had not left)
 * @param bool  $never_left staff said that the units never left
 *                        (return_never_left.php): as many as still wait to
 *                        be sent, even while sent ones are with the buyer
 * @return int|null null when nobody knows what was sent
 */
function pg_return_unsent_units(array $line, $quantity, array $others, $never_left = false)
{
    if (empty($line['known'])) {
        return null;
    }

    $sent = max(0, (int) $line['sent']);
    $unsent = max(0, (int) ($others['unsent'] ?? 0));
    $with_buyer = max(0, $sent - max(0, (int) ($others['returned'] ?? 0) - $unsent));
    $quantity = max(0, (int) $quantity);

    $here = max(0, (int) $line['ordered'] - $sent - $unsent);
    $units = min($quantity - min($quantity, $with_buyer), $here);

    return $never_left ? max($units, min($quantity, $here, max(0, (int) $line['to_send']))) : $units;
}

/**
 * Whether another return of the order has the first claim on the units that
 * were sent: it is refunded, or its goods came back or are still to come while
 * those of the return asked about are not wanted. Pure.
 *
 * @param array $other    order_returns row: status and the stamps
 * @param bool  $waived   its goods are not wanted back either
 * @param bool  $received the goods of the return asked about are here
 * @return bool
 */
function pg_return_unsent_names_sent(array $other, $waived, $received)
{
    if ((int) $other['refunded_at'] > 0) {
        return true;
    }

    return pg_return_holds_goods($other) && (((int) $other['received_at'] > 0) || (!$received && !$waived));
}

/**
 * pg_return_unsent_units() of every line of a stored return that is about to be refunded.
 *
 * @param array $return pg_return_load(), not refunded yet
 * @return array order line id => units or null; empty before the column exists
 */
function pg_return_unsent_count(array $return)
{
    $items = (array) ($return['items'] ?? array());

    if (!$items || !pg_return_unsent_ready()) {
        return array();
    }

    $order_id = (int) $return['order_id'];
    $lines = pg_orders_units_to_send(array($order_id))[$order_id] ?? array();
    $others = array();
    $out = array();

    $rows = (array) db_items("SELECT order_return_items.order_item_id, order_return_items.quantity, order_return_items.unsent_quantity,
            order_returns.id, order_returns.status, order_returns.shipped_at, order_returns.received_at, order_returns.refunded_at
        FROM order_return_items
        INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
        WHERE (order_returns.order_id = '" . $order_id . "') AND (order_returns.id != '" . (int) $return['id'] . "')
        ORDER BY order_returns.id");
    $waived = pg_return_goods_waived_at(array_column($rows, 'id'));
    $received = ((int) ($return['received_at'] ?? 0) > 0);

    foreach ($rows as $row) {
        if (pg_return_unsent_names_sent($row, isset($waived[(int) $row['id']]), $received)) {
            $id = (int) $row['order_item_id'];
            $others[$id]['returned'] = ($others[$id]['returned'] ?? 0) + (int) $row['quantity'];
            $others[$id]['unsent'] = ($others[$id]['unsent'] ?? 0) + (int) $row['unsent_quantity'];
        }
    }

    foreach ($items as $item) {
        $id = (int) $item['order_item_id'];
        $out[$id] = pg_return_unsent_units($lines[$id] ?? array(), $item['quantity'], $others[$id] ?? array(), !empty($item['never_left']));
    }

    return $out;
}

/**
 * Keeps the figures on the lines of a return just marked as refunded. A line
 * nobody knows of stays unwritten and is read as one from before the figure.
 *
 * @param int   $return_id
 * @param array $units     pg_return_unsent_count()
 * @return void
 */
function pg_return_unsent_keep($return_id, array $units)
{
    foreach ($units as $line_id => $unsent) {
        if ($unsent !== null) {
            db("UPDATE order_return_items SET unsent_quantity = '" . (int) $unsent . "'
                WHERE (return_id = '" . (int) $return_id . "') AND (order_item_id = '" . (int) $line_id . "')");
        }
    }
}

/**
 * Takes the figures off a return whose refund did not go out: it is counted
 * again when its money does go back. What staff said of its units before the
 * refund stands again.
 *
 * @param int   $return_id
 * @param int[] $never_left pg_return_never_left_lines() before the refund
 * @return void
 */
function pg_return_unsent_clear($return_id, array $never_left = array())
{
    if (pg_return_unsent_ready()) {
        db("UPDATE order_return_items SET unsent_quantity = " . ($never_left ? "CASE WHEN order_item_id IN (" . implode(',', array_map('intval', $never_left)) . ") THEN quantity ELSE NULL END" : "NULL") . " WHERE return_id = '" . (int) $return_id . "'");
    }
}

/**
 * The lines whose unsent units the refund itself puts back into stock: those
 * nobody says anything of afterwards. A return whose goods came back is asked
 * for all units of a line sent in part, the unsent among them, and a line said
 * already is in the stock by that.
 *
 * @param array $return pg_return_load()
 * @param array $units  pg_return_unsent_count()
 * @return array order line id => units, above 0
 */
function pg_return_unsent_stock_units(array $return, array $units)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');

    $lines = pg_return_stock_lines($return);
    $received = ((int) ($return['received_at'] ?? 0) > 0);
    $out = array();

    foreach ((array) ($return['items'] ?? array()) as $item) {
        $id = (int) $item['order_item_id'];
        $unsent = (int) ($units[$id] ?? 0);

        if (($unsent > 0) && isset($lines[$id]) && !$lines[$id]['said'] && (!$received || ($unsent >= (int) $item['quantity']))) {
            $out[$id] = $unsent;
        }
    }

    return $out;
}

/**
 * The units a refund will count as given back before they were sent, once
 * this return counts too: pg_units_to_send()'s rule. Pure.
 *
 * @param array $line     the line in pg_units_to_send() without this return
 * @param array $given    the line in pg_orders_units_refunded()
 * @param int   $quantity units this return names
 * @param int   $unsent   those of them that had not left
 * @param bool  $paid     money goes back with this return
 * @return array the line with it
 */
function pg_return_unsent_after(array $line, array $given, $quantity, $unsent, $paid)
{
    $sent = (int) $line['sent'];
    $returned = (int) ($given['returned'] ?? 0) + (int) $quantity;
    $stayed = (int) ($given['unsent'] ?? 0) + (int) $unsent;
    $units = max($returned, (int) ($given['apart'] ?? 0) + ($paid ? (int) $quantity : 0) + (int) ($given['refunded'] ?? 0));

    return array('refunded' => min((int) $line['ordered'] - $sent, $units - min($returned - $stayed, $sent))) + $line;
}

/**
 * The rows, plain lines and the parts of sets, the refund gives units back of.
 *
 * @param array     $return pg_return_load()
 * @param array     $units  pg_return_unsent_count()
 * @param bool|null $paid   of a refund not made yet: whether money goes back
 *                          with it; null when the return is refunded already
 * @return array pg_orders_stock_put_back_rows() with back (above 0)
 */
function pg_return_unsent_stock_rows(array $return, array $units, $paid = null)
{
    $back = pg_return_unsent_stock_units($return, $units);

    if (!$back) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_stock.php');

    $order_id = (int) $return['order_id'];
    $lines = pg_orders_units_to_send(array($order_id))[$order_id] ?? array();
    $given = ($paid === null) ? array() : (pg_orders_units_refunded(array($order_id))[$order_id] ?? array());
    $quantities = array_column($return['items'], 'quantity', 'order_item_id');
    $rows = array();

    foreach (pg_orders_stock_put_back_rows(array($order_id))[$order_id] ?? array() as $row) {
        $id = (int) $row['item'];

        if (!isset($back[$id], $lines[$id])) {
            continue;
        }

        $after = $lines[$id];

        if ($paid !== null) {
            $after = pg_return_unsent_after($after, $given[$id] ?? array(), $quantities[$id], $back[$id], $paid);

            // Goods not wanted back are settled by the refund itself.
            if ((int) ($return['received_at'] ?? 0) === 0) {
                $row['settled'] += (int) $quantities[$id] - $back[$id];
            }
        }

        $row['back'] = pg_order_refund_stock_row($row, array('refunded' => max(0, (int) $after['refunded'] - $back[$id])) + $after, $after);

        if ($row['back'] > 0) {
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * The units a refund not made yet would put back: what the return's switch
 * and a dry run say.
 *
 * @param array $return pg_return_load()
 * @param bool  $paid   money goes back with it
 * @return int
 */
function pg_return_unsent_stock_offer(array $return, $paid)
{
    return array_sum(array_column(pg_return_unsent_stock_rows($return, pg_return_unsent_count($return), (bool) $paid), 'back'));
}

/**
 * Puts the unsent units of a return back into stock, once its refund is
 * booked, and records them on the order's lines, so that a later cancel gives
 * only the rest. The caller holds none of the order's refund locks: a cancel
 * waits for those while it holds its own.
 *
 * @param int    $return_id
 * @param array  $order     orders row
 * @param string $log_user  as for pg_return_refund()
 * @return int the units put back
 */
function pg_return_unsent_stock_back($return_id, array $order, $log_user = '')
{
    if (!pg_return_unsent_ready()) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_stock.php');

    return pg_order_stock_back_rows($order, function () use ($return_id) {
        $return = pg_return_load($return_id);

        if (!$return || ((int) $return['refunded_at'] <= 0)) {
            return array();
        }

        return pg_return_unsent_stock_rows($return, array_column($return['items'], 'unsent_quantity', 'order_item_id'));
    }, $log_user);
}

/**
 * The switch of the return's refund form, '' when the refund has no units to
 * put back. Pure.
 *
 * @param int  $units pg_return_unsent_stock_offer()
 * @param bool $on
 * @return string HTML
 */
function pg_return_unsent_stock_switch_html($units, $on = true)
{
    if ((int) $units <= 0) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_stock.php');
    $texts = pg_order_refund_stock_texts($units, false);

    return '<input type="hidden" name="put_stock_back_shown" value="1">
                        <div class="pg-card-inner mt-5 mb-5">
                            <div class="pg-card-inner-row">
                                <span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><i class="bi bi-box-seam"></i></span>
                                <div class="flex-grow-1 min-w-0">
                                    <label class="pg-list-row-title d-block" for="put_stock_back">' . h(lang('Put back into stock')) . '</label>
                                    <div class="pg-text-meta" id="put_stock_back_line" aria-live="polite">' . h($on ? $texts['on'] : $texts['off']) . '</div>
                                </div>
                                <input type="checkbox" class="pg-switch" id="put_stock_back" name="put_stock_back" value="1" aria-describedby="put_stock_back_line"' . ($on ? ' checked' : '') . '
                                    data-on="' . h($texts['on']) . '" data-off="' . h($texts['off']) . '"
                                    onchange="document.getElementById(\'put_stock_back_line\').textContent = this.checked ? this.dataset.on : this.dataset.off">
                            </div>
                        </div>';
}
