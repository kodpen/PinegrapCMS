<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a person or a program is told when units of an order went back to a
 * stock location where nobody can buy them: one that is turned off or closed
 * to sale, or the default one because the order's own location no longer exists. One source,
 * the stock history (stock_moves), which names the order in each move of a
 * cancel, and one sentence, for the order screen, the orders list, the API,
 * the Workspace and the site log.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The products a sentence names; the rest are counted.
if (!defined('PG_STOCK_PUT_BACK_NOTE_PRODUCTS')) {
    define('PG_STOCK_PUT_BACK_NOTE_PRODUCTS', 5);
}

/**
 * The last stock move written so far, for pg_stock_put_back_notes()'s
 * $after_id: only what a cancel wrote from here on.
 *
 * @return int
 */
function pg_stock_put_back_mark()
{
    return pg_stock_has_locations() ? (int) db_value("SELECT MAX(id) FROM stock_moves") : 0;
}

/**
 * The units of the orders that went back to a location where they are not
 * for sale, and are still there. A cancel's moves less what a Restore took
 * again (reason cancel and panel, the order number as their reference), so a
 * line dropped by a marketplace and a bundle's parts count too. A location
 * turned on again, or a product with no unit left there, is not told.
 *
 * @param int|int[] $order_ids
 * @param int       $after_id  only moves after this one (pg_stock_put_back_mark())
 * @return array pg_stock_put_back_notes_of()
 */
function pg_stock_put_back_notes($order_ids, $after_id = 0)
{
    $order_ids = array_values(array_filter(array_unique(array_map('intval', (array) $order_ids))));

    if (!$order_ids || !pg_stock_has_locations()) {
        return array();
    }

    $locations = pg_stock_locations();
    $orders = (array) db_items("SELECT order_number, order_date, stock_location_id FROM orders WHERE id IN (" . implode(',', $order_ids) . ")");
    $where = pg_stock_put_back_places($orders, $locations);

    if (!$where['locations']) {
        return array();
    }

    $refs = array();

    foreach (array_keys($where['orders']) as $ref) {
        $refs[] = "'" . e((string) $ref) . "'";
    }

    $moves = (array) db_items(
        "SELECT stock_moves.ref, stock_moves.location_id, stock_moves.product_id, SUM(stock_moves.delta) AS units,
            products.name, products.short_description
        FROM stock_moves
        INNER JOIN products ON products.id = stock_moves.product_id
        INNER JOIN product_stock ON (product_stock.product_id = stock_moves.product_id) AND (product_stock.location_id = stock_moves.location_id)
        WHERE (stock_moves.location_id IN (" . implode(',', $where['locations']) . "))
            AND (stock_moves.created_at >= '" . (int) $where['since'] . "')
            AND (stock_moves.id > '" . (int) $after_id . "')
            AND (stock_moves.ref IN (" . implode(',', $refs) . "))
            AND (stock_moves.reason IN ('cancel', 'panel'))
            AND (products.inventory = '1')
            AND (product_stock.quantity > 0)
        GROUP BY stock_moves.ref, stock_moves.location_id, stock_moves.product_id, products.name, products.short_description
        ORDER BY MIN(stock_moves.id)");

    return pg_stock_put_back_notes_of($moves, $where['orders'], $locations);
}

/**
 * Where units of the orders could have gone back that must be told: the
 * locations turned off or closed to sale, and the default one for an order
 * whose own location no longer exists. Pure.
 *
 * @param array $orders    rows of order_number, order_date, stock_location_id
 * @param array $locations pg_stock_locations()
 * @return array 'orders' order number => its own location is gone (bool),
 *               'locations' ids, 'since' the oldest order's date
 */
function pg_stock_put_back_places(array $orders, array $locations)
{
    $known = array();
    $places = array();

    foreach ($locations as $location) {
        $known[(int) $location['id']] = true;

        if (!pg_stock_location_sells($location)) {
            $places[(int) $location['id']] = true;
        }
    }

    $out = array('orders' => array(), 'locations' => array(), 'since' => 0);

    foreach ($orders as $order) {
        if ((string) $order['order_number'] === '') {
            continue;
        }

        $own = (int) $order['stock_location_id'];
        $gone = ($own > 0) && !isset($known[$own]);
        $since = max(0, (int) $order['order_date']);
        $out['since'] = $out['orders'] ? min($out['since'], $since) : $since;
        $out['orders'][(string) $order['order_number']] = $gone;

        if ($gone) {
            $places[pg_stock_pick_default($locations)] = true;
        }
    }

    unset($places[0]);

    if ($out['orders']) {
        $out['locations'] = array_keys($places);
    }

    return $out;
}

/**
 * One note a location, the units and the products of all the orders added
 * up. Pure.
 *
 * @param array $moves     rows of ref, location_id, product_id, units, name,
 *                         short_description
 * @param array $orders    pg_stock_put_back_places()'s 'orders'
 * @param array $locations pg_stock_locations()
 * @return array list of reason (location_closed, location_off,
 *               location_gone), location_id, location_name, units, products (list of product_id, name,
 *               quantity)
 */
function pg_stock_put_back_notes_of(array $moves, array $orders, array $locations)
{
    $by_id = array();

    foreach ($locations as $location) {
        $by_id[(int) $location['id']] = $location;
    }

    $notes = array();

    foreach ($moves as $move) {
        $location_id = (int) $move['location_id'];
        $product_id = (int) $move['product_id'];
        $units = (int) $move['units'];

        if (($units <= 0) || !isset($by_id[$location_id])) {
            continue;
        }

        // Closed first: there the units are not in the product's stock either.
        if (pg_stock_location_is_closed($by_id[$location_id])) {
            $reason = 'location_closed';
        } elseif ((int) $by_id[$location_id]['enabled'] !== 1) {
            $reason = 'location_off';
        } elseif (!empty($orders[(string) $move['ref']])) {
            $reason = 'location_gone';
        } else {
            continue;
        }

        $key = $reason . $location_id;

        if (!isset($notes[$key])) {
            $notes[$key] = array('reason' => $reason, 'location_id' => $location_id,
                'location_name' => (string) $by_id[$location_id]['name'], 'units' => 0, 'products' => array());
        }

        if (!isset($notes[$key]['products'][$product_id])) {
            $notes[$key]['products'][$product_id] = array('product_id' => $product_id,
                'name' => pg_product_pair_name($move['name'], $move['short_description']), 'quantity' => 0);
        }

        $notes[$key]['units'] += $units;
        $notes[$key]['products'][$product_id]['quantity'] += $units;
    }

    foreach ($notes as $key => $note) {
        $notes[$key]['products'] = array_values($note['products']);
    }

    return array_values($notes);
}

/**
 * The notes of several orders read one by one, a note a location again. Pure.
 *
 * @param array $notes list of pg_stock_put_back_notes()'s notes
 * @return array
 */
function pg_stock_put_back_notes_merge(array $notes)
{
    $merged = array();

    foreach ($notes as $note) {
        $key = $note['reason'] . $note['location_id'];

        if (!isset($merged[$key])) {
            $merged[$key] = array('units' => 0, 'products' => array()) + $note;
        }

        $merged[$key]['units'] += (int) $note['units'];

        foreach ($note['products'] as $product) {
            $id = (int) $product['product_id'];
            $product['quantity'] += isset($merged[$key]['products'][$id]) ? $merged[$key]['products'][$id]['quantity'] : 0;
            $merged[$key]['products'][$id] = $product;
        }
    }

    foreach ($merged as $key => $note) {
        $merged[$key]['products'] = array_values($note['products']);
    }

    return array_values($merged);
}

/**
 * The sentence of one note: how many units of which product went back to
 * which location, and why it is told. Plain text.
 *
 * @param array $note one of pg_stock_put_back_notes()
 * @param bool  $log  in the log's language (pg_log_lang())
 * @return string
 */
function pg_stock_put_back_note_text(array $note, $log = false)
{
    $say = function ($text) use ($log) {
        return $log ? pg_log_lang($text) : lang($text);
    };

    $names = array();

    foreach (array_slice($note['products'], 0, PG_STOCK_PUT_BACK_NOTE_PRODUCTS) as $product) {
        $names[] = $product['name'] . ' × ' . pg_format_number($product['quantity'], 0);
    }

    $more = count($note['products']) - count($names);
    $names = implode(', ', $names);

    if ($more > 0) {
        $names = $say(array('string' => '{var:1} and {var:2} more product(s)', 'vars' => array($names, pg_format_number($more, 0))));
    }

    if ($note['reason'] === 'location_gone') {
        return $say(array('string' => 'The stock location the goods were taken from no longer exists, so {var:1} unit(s) went back to {var:2}: {var:3}.',
            'vars' => array(pg_format_number($note['units'], 0), $note['location_name'], $names)));
    }

    if ($note['reason'] === 'location_closed') {
        return $say(array('string' => '{var:1} unit(s) went back to {var:2}, a stock location closed to sale, so they are not for sale and not counted in the stock: {var:3}.',
            'vars' => array(pg_format_number($note['units'], 0), $note['location_name'], $names)));
    }

    if ((int) $note['units'] === 1) {
        return $say(array('string' => '1 unit went back to {var:1}, a stock location that is turned off, so it is not for sale there: {var:2}.',
            'vars' => array($note['location_name'], $names)));
    }

    return $say(array('string' => '{var:1} units went back to {var:2}, a stock location that is turned off, so they are not for sale there: {var:3}.',
        'vars' => array(pg_format_number($note['units'], 0), $note['location_name'], $names)));
}

/**
 * The panel address, without the software folder, that opens the stock
 * transfer from the note's location.
 *
 * @param array $note one of pg_stock_put_back_notes()
 * @return string
 */
function pg_stock_put_back_note_address(array $note)
{
    return 'view_stock_moves.php?location_id=' . (int) $note['location_id'] . '&transfer=1';
}

/**
 * The sentence for a panel screen, with the link that opens the stock
 * transfer from the location.
 *
 * @param array $note one of pg_stock_put_back_notes()
 * @return string HTML
 */
function pg_stock_put_back_note_html(array $note)
{
    // A product's quantity stays on the line of its sign.
    return '<span class="text-break">' . str_replace('× ', '×&nbsp;', h(pg_stock_put_back_note_text($note))) . '</span>'
        . ' <a class="alert-link" href="' . h(pg_stock_put_back_note_address($note)) . '">' . h(lang('Transfer its units')) . '</a>';
}

/**
 * The sentences of what orders just cancelled put back, for the screen of
 * the person who cancelled them; one for all the orders of a bulk cancel.
 *
 * @param int[] $order_ids the orders whose cancel put stock back
 * @return string[] HTML
 */
function pg_stock_put_back_notices(array $order_ids)
{
    return array_map('pg_stock_put_back_note_html', pg_stock_put_back_notes($order_ids));
}

/**
 * The notes as an API answer gives them, each with its sentence.
 *
 * @param array $notes pg_stock_put_back_notes()
 * @return array
 */
function pg_stock_put_back_notes_present(array $notes)
{
    foreach ($notes as $key => $note) {
        $notes[$key]['text'] = pg_stock_put_back_note_text($note);
    }

    return $notes;
}

/**
 * Writes the sentences of what was put back after $after_id to the site log:
 * a cancel by a marketplace, the API or the job has nobody in front of it.
 *
 * @param int    $order_id
 * @param string $order_number
 * @param int    $after_id     pg_stock_put_back_mark() before the put-back
 * @return void
 */
function pg_stock_put_back_log($order_id, $order_number, $after_id)
{
    foreach (pg_stock_put_back_notes($order_id, $after_id) as $note) {
        log_activity(pg_log_lang(array('string' => 'Order #{var:1}: {var:2}',
            'vars' => array($order_number, pg_staff_lang(function () use ($note) {
                return pg_stock_put_back_note_text($note, true);
            })))));
    }
}
