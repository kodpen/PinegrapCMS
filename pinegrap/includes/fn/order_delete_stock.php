<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The stock of an order that is deleted: the units it still holds go back as
 * a cancel's do, those that have not left the shop (pg_units_to_send()), and
 * the screens that delete ask first. A cancel reads a counter sale and an old
 * order nobody recorded anything of another way (pg_order_cancel_stock_sent()):
 * who cancels expects the goods back. Only a complete or exported order
 * holds stock: a cart took none, and the cancel of a cancelled one already
 * settled its units.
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
 * Whether an order of this status may hold stock. Pure.
 *
 * @param string $status orders.status
 * @return bool
 */
function pg_order_delete_holds_stock($status)
{
    return in_array((string) $status, array('complete', 'exported'), true);
}

/**
 * What an order that is deleted gives back, row by row: the units it holds
 * of each line and bundle component less those that have left the shop
 * (pg_units_to_send()); a line nobody can tell of gives none. An order with
 * nothing left here offers all it holds, for goods that came back: that
 * offer starts off. Pure.
 *
 * @param array $rows  pg_orders_stock_put_back_rows() of the order: item,
 *                     each, inventory, stock_taken, asked
 * @param array $units pg_units_to_send() of the order
 * @return array held, here (units), sent (line id => units that stay out
 *               when the units here go back)
 */
function pg_order_delete_stock_offer(array $rows, array $units)
{
    $offer = array('held' => 0, 'here' => 0, 'sent' => array());

    foreach ($units as $line_id => $line) {
        $offer['sent'][$line_id] = $line['known'] ? $line['sent'] : $line['ordered'];
    }

    foreach ($rows as $row) {
        $held = pg_order_stock_put_back_preview(array($row));
        $offer['held'] += $held;
        $offer['here'] += pg_stock_put_back_parts(pg_order_stock_put_back_preview(array(array('settled' => 0) + $row)), $row['each'], $offer['sent'][$row['item']] ?? 0, $row['settled'] ?? 0, $row['loose'] ?? 0)['here'];
    }

    return $offer;
}

/**
 * pg_order_delete_stock_offer() of stored orders; one that holds nothing is
 * left out.
 *
 * @param int[] $order_ids
 * @return array order id => offer
 */
function pg_order_delete_stock_offers(array $order_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $offers = array();

    foreach (array_chunk(array_map('intval', $order_ids), 500) as $chunk) {
        $ids = array();

        foreach ((array) db_items("SELECT id, status FROM orders WHERE id IN (" . implode(',', $chunk) . ")") as $order) {
            if (pg_order_delete_holds_stock($order['status'])) {
                $ids[] = (int) $order['id'];
            }
        }

        $rows = array_filter(pg_orders_stock_put_back_rows($ids), function ($order_rows) {
            return pg_order_stock_put_back_preview($order_rows) > 0;
        });
        $units = pg_orders_units_to_send(array_keys($rows));

        foreach ($rows as $order_id => $order_rows) {
            $offers[$order_id] = pg_order_delete_stock_offer($order_rows, $units[$order_id] ?? array());
        }
    }

    return $offers;
}

/**
 * Put back what an order that is about to be deleted still holds. Called
 * under the order's cancel lock, with its rows still there.
 *
 * @param int       $order_id
 * @param bool|null $put_stock_back true or null: the units that have not
 *                                  left the shop; true also gives all an
 *                                  order holds of which none is here;
 *                                  false: nothing
 * @return array units (put back), notes (pg_stock_put_back_notes())
 */
function pg_order_delete_stock_back($order_id, $put_stock_back = null)
{
    $done = array('units' => 0, 'notes' => array());

    if ($put_stock_back === false) {
        return $done;
    }

    $offers = pg_order_delete_stock_offers(array($order_id));
    $offer = $offers[(int) $order_id] ?? null;

    if (($offer === null) || (($offer['here'] === 0) && ($put_stock_back !== true))) {
        return $done;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');

    $mark = pg_stock_put_back_mark();

    // The orders that wait take the units first, this one no more.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
    pg_stock_waiting_leaving($order_id);

    try {
        $done['units'] = (int) pg_order_stock_put_back($order_id, 'cancel', pg_log_lang('The order was deleted.'), ($offer['here'] > 0) ? $offer['sent'] : array());
    } finally {
        pg_stock_waiting_leaving(0);
    }

    // Read now: the notes find the moves by the order's own row.
    if ($done['units'] > 0) {
        $done['notes'] = pg_stock_put_back_notes($order_id, $mark);
    }

    return $done;
}

/**
 * The offers of many orders added up. Pure.
 *
 * @param array $offers pg_order_delete_stock_offers()
 * @return array orders (that hold units), held, here
 */
function pg_order_delete_stock_sum(array $offers)
{
    $sum = array('orders' => 0, 'held' => 0, 'here' => 0);

    foreach ($offers as $offer) {
        $sum['orders']++;
        $sum['held'] += $offer['held'];
        $sum['here'] += $offer['here'];
    }

    return $sum;
}

/**
 * The sentences of what goes back and what stays out. Pure but for lang().
 *
 * @param int $here units that have not left the shop
 * @param int $away the others the order or orders hold
 * @return string
 */
function pg_order_delete_stock_line($here, $away)
{
    $line = lang(array('string' => '{var:1} unit(s) that have not left go back in stock.', 'vars' => array(pg_format_number($here, 0))));

    return ($away > 0)
        ? $line . ' ' . lang(array('string' => '{var:1} unit(s) were sent or handed over, or nothing says where they are, and stay out.', 'vars' => array(pg_format_number($away, 0))))
        : $line;
}

/**
 * The question of the orders list's Delete Selected. Its switch puts back
 * the units that have not left (on, as it starts) or nothing (off); with no
 * such unit no switch is drawn.
 *
 * @param array $sum pg_order_delete_stock_sum()
 * @return array message, check (null, or label, message while it is on, on)
 */
function pg_order_delete_bulk_question(array $sum)
{
    $question = lang(array('string' => 'WARNING: Selected {var:1} will be permanently deleted.', 'vars' => array(lang('orders'))));

    if ($sum['orders'] === 0) {
        return array('message' => $question, 'check' => null);
    }

    $question .= ' ' . lang(array('string' => '{var:1} of them still hold stock: {var:2} unit(s).',
        'vars' => array(pg_format_number($sum['orders'], 0), pg_format_number($sum['held'], 0))));

    if ($sum['here'] === 0) {
        return array('message' => $question . ' ' . lang('They were sent or handed over, or nothing says where they are: nothing is put back in stock.'), 'check' => null);
    }

    return array(
        'message' => $question . ' ' . lang('Nothing is put back in stock.'),
        'check'   => array(
            'label'   => lang('Put the stock back'),
            'message' => $question . ' ' . pg_order_delete_stock_line($sum['here'], $sum['held'] - $sum['here']),
            'on'      => true,
        ),
    );
}

/**
 * The attributes the order screen's Delete button carries: its question,
 * and while the order holds units the "Put the stock back" switch. It starts
 * on with the units that have not left; with none here it starts off and
 * offers all the order holds, for goods that came back.
 *
 * @param string     $question the question without the stock
 * @param array|null $offer    pg_order_delete_stock_offer(), null for none
 * @return string HTML attributes, each with a leading space
 */
function pg_order_delete_button_attributes($question, $offer)
{
    if (($offer === null) || ($offer['held'] === 0)) {
        return ' data-confirm-content="' . h($question) . '"';
    }

    $on = ($offer['here'] > 0);
    $line = $on
        ? pg_order_delete_stock_line($offer['here'], $offer['held'] - $offer['here'])
        : lang(array('string' => 'All {var:1} unit(s) this order took go back in stock: only when the goods came back.', 'vars' => array(pg_format_number($offer['held'], 0))));

    return ' data-confirm-content="' . h($question . ' ' . lang('Nothing is put back in stock.')) . '"'
        . ' data-confirm-check-name="put_stock_back_delete"'
        . ' data-confirm-check-label="' . h(lang('Put the stock back')) . '"'
        . ' data-confirm-check-content="' . h($question . ' ' . $line) . '"'
        . ($on ? ' data-confirm-check-on="1"' : '');
}

/**
 * What a list says after a deletion that put units back.
 *
 * @param int   $units
 * @param array $notes pg_stock_put_back_notes(), of every order
 * @return array notice (plain text, '' for none), warnings (HTML)
 */
function pg_order_delete_stock_texts($units, array $notes)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');

    return array(
        'notice'   => ((int) $units > 0) ? lang(array('string' => '{var:1} unit(s) were put back in stock.', 'vars' => array(pg_format_number($units, 0)))) : '',
        'warnings' => array_map('pg_stock_put_back_note_html', pg_stock_put_back_notes_merge($notes)),
    );
}
