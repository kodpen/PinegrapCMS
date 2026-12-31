<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - which units of an order's address are on a delivery note, and which
 * still wait for one: an address whose goods go in parts takes a note for
 * each part, and its notes together never list more than was ordered.
 *
 * How many units were ordered, given back before they were sent, and sent is
 * asked of the one reader (pg_orders_units_to_send()); this file sets the
 * lines of the address's open notes against it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded from includes/erp/waybills.php, never on its own.
if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * The unit codes that weigh or measure (UN/ECE Recommendation 20). An order
 * counts pieces, so a note's line written in one of these cannot be counted
 * against it: "2.4 kilogram" of one cheese.
 *
 * @return string[]
 */
function erp_waybill_measure_units()
{
    return array('KGM', 'GRM', 'MGM', 'TNE', 'LBR', 'ONZ', 'LTR', 'MLT', 'CLT', 'DLT', 'HLT', 'MTQ', 'YDQ', 'GLL', 'MTR', 'CMT', 'MMT', 'KMT', 'FOT', 'INH', 'YRD', 'MTK', 'CMK', 'FTK', 'HUR', 'MIN', 'DAY', 'WEE', 'MON', 'ANN');
}

/**
 * A line's description as two of them are compared: as long as a note keeps
 * it, whatever its case. Pure.
 *
 * @param string $description
 * @return string
 */
function erp_waybill_units_words($description)
{
    return mb_strtolower(trim(mb_substr(trim((string) $description), 0, 255)));
}

/**
 * Which of the address's goods a note's line is about: its product, or for a
 * line or goods without one the description. Pure.
 *
 * @param array $goods  erp_waybill_units_state()'s goods
 * @param array $line   product_id, description
 * @return string  key of $goods, '' when the line is about none of them
 */
function erp_waybill_units_match(array $goods, array $line)
{
    $product_id = (int) ($line['product_id'] ?? 0);

    if (($product_id > 0) && isset($goods['p' . $product_id])) {
        return 'p' . $product_id;
    }

    $words = erp_waybill_units_words($line['description'] ?? '');
    $found = '';

    foreach ($goods as $key => $good) {
        if (($words === '') || ($words !== $good['words']) || (($product_id > 0) && ($good['product_id'] > 0))) {
            continue;
        }

        // Two products may carry one description (a shirt in two colours).
        if (erp_quantity_round($good['total'] - $good['noted']) > 0) {
            return (string) $key;
        }

        $found = ($found === '') ? (string) $key : $found;
    }

    return $found;
}

/**
 * Where an address's units stand with its delivery notes. Pure.
 *
 * - What a note may list is what was ordered less what was given back before
 *   it was sent. What came back after a delivery stays delivered.
 * - An open note holds the units its lines name. A line in a measure
 *   (erp_waybill_measure_units()) holds all that is left of its goods, and a
 *   note that names none of the order's goods holds all of them: neither can
 *   be counted.
 * - A unit given back after its note was issued stays on that note, so the
 *   notes may hold more than is left of the order; then nothing is missing.
 * - Goods whose proof the buyer has not approved are on no note: what is free
 *   to go is the rest. Units of them that were sent already are free.
 * - Units that are not in the shop yet, on pre-order or on back order, are on
 *   no note either (pg_pack_line_states()): the note lists what has come.
 * - The next note takes the units that left and are on no note, once some
 *   have left and others have not; otherwise, and where those are all noted,
 *   all that is free. Where goods are left and none is free, the address is
 *   held.
 *
 * @param array $items     the address's goods: rows of id, product_id,
 *                         product_name, short_description, quantity
 * @param array $units     pg_units_to_send() of the order; proof_waits on a
 *                         line that waits for its proof, stock_waits the
 *                         units of a line that are not in the shop
 * @param array $waybills  the address's open notes, oldest first, with their
 *                         lines (erp_waybill_units_notes())
 * @return array|null  null when the units of a line are not known; otherwise
 *                     goods (key => product_id, description, words, ordered,
 *                     refunded, total, sent, noted, free, why: waits |
 *                     absent | '', what its missing units wait for), total, noted,
 *                     left, lines (the next note's), offered (their units),
 *                     waits (descriptions left off it for their proof),
 *                     absent (those left off as they are not in the shop), held
 *                     (bool), numbers (the notes' numbers)
 */
function erp_waybill_units_state(array $items, array $units, array $waybills)
{
    $goods = array();
    $rows = array();
    $waiting = array();
    $sent = 0;
    $to_send = 0;

    foreach ($items as $item) {
        $line = $units[(int) ($item['id'] ?? 0)] ?? null;

        if (($line === null) || empty($line['known'])) {
            return null;
        }

        $product_id = (int) $item['product_id'];
        $description = (string) (($item['short_description'] ?? '') ?: $item['product_name']);
        $words = erp_waybill_units_words($description);
        $key = ($product_id > 0) ? ('p' . $product_id) : ('d' . $words);
        $total = $line['ordered'] - $line['refunded'];

        if (!isset($goods[$key])) {
            $goods[$key] = array('product_id' => $product_id, 'description' => $description, 'words' => $words,
                'ordered' => 0, 'refunded' => 0, 'total' => 0, 'sent' => 0, 'noted' => 0.0, 'free' => 0.0, 'why' => '');
            $waiting[$key] = 0;
        }

        $goods[$key]['ordered'] += $line['ordered'];
        $goods[$key]['refunded'] += $line['refunded'];
        $goods[$key]['total'] += $total;
        $goods[$key]['sent'] += $line['sent'];
        $proof = !empty($line['proof_waits']);
        $waits = max(0, $proof ? $line['to_send'] : min($line['to_send'], (int) ($line['stock_waits'] ?? 0)));
        $waiting[$key] += $waits;
        $goods[$key]['why'] = $proof ? 'waits' : ($goods[$key]['why'] ?: (($waits > 0) ? 'absent' : ''));
        $rows[] = array('key' => $key, 'total' => $total, 'product_id' => $product_id, 'description' => $description, 'waits' => $waits, 'why' => $proof ? 'waits' : 'absent');
        $sent += $line['sent'];
        $to_send += $line['to_send'];
    }

    if (!$goods) {
        return null;
    }

    foreach ($waybills as $waybill) {
        // Its lines were not read: it stands for all of them.
        $named = false;

        foreach ((array) ($waybill['lines'] ?? array()) as $line) {
            $key = erp_waybill_units_match($goods, $line);

            if ($key === '') {
                continue;
            }

            $named = true;
            $goods[$key]['noted'] = in_array(strtoupper((string) ($line['unit_code'] ?? '')), erp_waybill_measure_units(), true)
                ? max($goods[$key]['noted'], (float) $goods[$key]['total'])
                : erp_quantity_round($goods[$key]['noted'] + (float) $line['quantity']);
        }

        if (!$named) {
            foreach ($goods as $key => $good) {
                $goods[$key]['noted'] = max($good['noted'], (float) $good['total']);
            }
        }
    }

    $state = array('goods' => $goods, 'total' => 0.0, 'noted' => 0.0, 'left' => 0.0, 'lines' => array(), 'offered' => 0.0,
        'waits' => array(), 'absent' => array(), 'held' => false, 'numbers' => array_map('strval', array_column($waybills, 'full_number')));
    $left = array();
    $gone = array();
    $free = array();

    foreach ($goods as $key => $good) {
        $left[$key] = max(0.0, erp_quantity_round($good['total'] - $good['noted']));
        $gone[$key] = min($left[$key], max(0.0, erp_quantity_round($good['sent'] - $good['noted'])));
        $free[$key] = max(0.0, erp_quantity_round($left[$key] - $waiting[$key]));
        $state['goods'][$key]['free'] = $free[$key];
        $state['total'] += max((float) $good['total'], $good['noted']);
        $state['noted'] += $good['noted'];
        $state['left'] += $left[$key];
    }

    $in_part = ($sent > 0) && ($to_send > 0) && (array_sum($gone) > 0);
    $offer = $in_part ? $gone : $free;
    $state['held'] = ($state['left'] > 0) && (array_sum($free) <= 0);
    $state['offered'] = (float) array_sum($offer);

    // One line of the note for each line of the order: the units on earlier
    // notes are taken off the first ones.
    $held = array_combine(array_keys($goods), array_column($goods, 'noted'));

    foreach ($rows as $row) {
        if (!$in_part && ($row['waits'] > 0) && ($free[$row['key']] < $left[$row['key']])) {
            $state[$row['why']][$row['key']] = $row['description'];
        }

        $covered = min((float) $row['total'], $held[$row['key']]);
        $held[$row['key']] = erp_quantity_round($held[$row['key']] - $covered);
        $quantity = min(erp_quantity_round($row['total'] - $covered - $row['waits']), $offer[$row['key']]);

        if ($quantity <= 0) {
            continue;
        }

        $offer[$row['key']] = erp_quantity_round($offer[$row['key']] - $quantity);
        $state['lines'][] = array(
            'product_id' => $row['product_id'],
            'description' => $row['description'],
            'quantity' => ($quantity == floor($quantity)) ? (int) $quantity : $quantity,
            'unit_code' => 'C62',
        );
    }

    return $state;
}

/**
 * Why a note with these lines is not written for an address, naming the
 * figures: its notes would list more than was ordered less what was given
 * back before it was sent. Pure.
 *
 * A line without a product that names none of the order's goods (a pallet, a
 * catalogue) is let through. More goods than ordered are an order of their
 * own, so a product the address did not order is refused.
 *
 * Nor does a note list goods whose proof the buyer has not approved. One that
 * names none of the goods stands for all of them, so it waits with them. The
 * same holds for units that are not in the shop yet.
 *
 * @param array $state  erp_waybill_units_state()
 * @param array $lines  erp_waybill_lines_build()'s lines
 * @param int[] $rows   the place each line was typed at, counted from 0
 * @return array code ('' | nothing_left | too_many | not_ordered |
 *               proof_waits | goods_wait), error, field
 */
function erp_waybill_units_refusal(array $state, array $lines, array $rows = array())
{
    if ($state['left'] <= 0) {
        return array('code' => 'nothing_left', 'error' => erp_waybill_units_none_text($state), 'field' => '_error');
    }

    if ($state['held']) {
        $held = erp_waybill_units_held(array(), array(), $state);

        return array('code' => erp_waybill_units_held_code($held), 'error' => erp_waybill_units_held_text($held), 'field' => '_error');
    }

    $asked = array();

    foreach (array_values($lines) as $i => $line) {
        $row = (int) ($rows[$i] ?? $i);
        $field = 'lines[' . $row . '][quantity]';
        $key = erp_waybill_units_match($state['goods'], $line);

        if ($key === '') {
            if ((int) ($line['product_id'] ?? 0) > 0) {
                return array('code' => 'not_ordered', 'field' => $field, 'error' => lang(array(
                    'string' => 'Line {var:1}: {var:2} was not ordered for this address. Goods beyond the order are sent as an order of their own.',
                    'vars' => array((string) ($row + 1), (string) $line['description']),
                )));
            }

            continue;
        }

        $good = $state['goods'][$key];
        $left = max(0.0, erp_quantity_round($good['total'] - $good['noted']));
        $quantity = in_array((string) $line['unit_code'], erp_waybill_measure_units(), true) ? max($left, 0.0001) : (float) $line['quantity'];
        $asked[$key] = erp_quantity_round(($asked[$key] ?? 0.0) + $quantity);

        if ($asked[$key] > $left) {
            return array('code' => 'too_many', 'field' => $field, 'error' => lang(array(
                'string' => 'Line {var:1}: at most {var:2} of {var:3}, not {var:4}. Ordered {var:5}, refunded unsent {var:6}, on delivery notes {var:7}.',
                'vars' => array((string) ($row + 1), erp_quantity_text($left), (string) $line['description'], erp_quantity_text(($quantity === (float) $line['quantity']) ? $asked[$key] : $line['quantity']),
                    erp_quantity_text($good['ordered']), erp_quantity_text($good['refunded']), erp_quantity_text($good['noted'])),
            )));
        }

        if (($asked[$key] > $good['free']) && ($good['why'] === 'absent')) {
            return array('code' => 'goods_wait', 'field' => $field, 'error' => lang(array(
                'string' => 'Line {var:1}: not all of {var:2} is in the shop yet. At most {var:3} can go on this note.',
                'vars' => array((string) ($row + 1), (string) $line['description'], erp_quantity_text($good['free'])),
            )));
        }

        if ($asked[$key] > $good['free']) {
            return array('code' => 'proof_waits', 'field' => $field, 'error' => lang(array(
                'string' => 'Line {var:1}: the buyer has not approved the proof of {var:2} yet. At most {var:3} can go on this note.',
                'vars' => array((string) ($row + 1), (string) $line['description'], erp_quantity_text($good['free'])),
            )));
        }
    }

    if (!$asked && $state['waits']) {
        return array('code' => 'proof_waits', 'field' => '_error', 'error' => lang(array(
            'string' => 'Name the goods on the note: one that names none stands for all of them, and the buyer has not approved the proof of {var:1} yet.',
            'vars' => array(implode(', ', $state['waits'])),
        )));
    }

    if (!$asked && $state['absent']) {
        return array('code' => 'goods_wait', 'field' => '_error', 'error' => lang(array(
            'string' => 'Name the goods on the note: one that names none stands for all of them, and {var:1} is not in the shop yet.',
            'vars' => array(implode(', ', $state['absent'])),
        )));
    }

    return array('code' => '', 'error' => '', 'field' => '');
}

/**
 * What an address with nothing left for another note answers: the notes that
 * hold its goods, or that everything was given back before it was sent.
 *
 * @param array $state  erp_waybill_units_state()
 * @return string
 */
function erp_waybill_units_none_text(array $state)
{
    return $state['numbers']
        ? lang(array('string' => 'All the goods of this address are on delivery notes already: {var:1}. Cancel one first to write another.', 'vars' => implode(', ', $state['numbers'])))
        : lang('Everything ordered for this address was refunded before it was sent, so there is nothing to write a delivery note for.');
}

/**
 * How much of an address's goods is on its notes: "8 of 10 on a note".
 *
 * @param array $state  erp_waybill_units_state()
 * @return string  plain text
 */
function erp_waybill_units_text(array $state)
{
    return lang(array('string' => '{var:1} of {var:2} on a note', 'vars' => array(erp_quantity_text($state['noted']), erp_quantity_text($state['total']))));
}

/**
 * Which goods the next note leaves off, as their proof is not approved yet or
 * as they are not in the shop.
 *
 * @param array $state  erp_waybill_units_state()
 * @return string  plain text, '' when it leaves none off
 */
function erp_waybill_units_waits_text(array $state)
{
    return implode(' ', array_filter(array(
        $state['waits'] ? lang(array('string' => 'Left off, as the buyer has not approved the proof yet: {var:1}.', 'vars' => array(implode(', ', $state['waits'])))) : '',
        $state['absent'] ? lang(array('string' => 'Left off, as they are not in the shop yet: {var:1}.', 'vars' => array(implode(', ', $state['absent'])))) : '',
    )));
}

/**
 * The goods that keep an address from any note, as the buyer has not approved
 * their proof or as they are not in the shop yet. Where the units are not known, and for a counter sale, one
 * note lists every line, so one waiting line holds it, unless units of it
 * were sent all the same. Pure.
 *
 * @param array      $items  as erp_waybill_units_state() takes them
 * @param array      $units  erp_waybill_units_of_orders() of the order
 * @param array|null $state  erp_waybill_units_state()
 * @return array|null  names (descriptions that wait for their proof), ships
 *                     (bool: the order screen can ship them all the same),
 *                     absent (descriptions not in the shop); null when
 *                     nothing holds it
 */
function erp_waybill_units_held(array $items, array $units, $state)
{
    if ($state !== null) {
        return $state['held'] ? array('names' => array_values($state['waits']), 'ships' => true, 'absent' => array_values($state['absent'])) : null;
    }

    $held = array('names' => array(), 'ships' => true, 'absent' => array());

    foreach ($items as $item) {
        $line = $units[(int) ($item['id'] ?? 0)] ?? array();
        $name = (string) (($item['short_description'] ?? '') ?: $item['product_name']);

        if (!empty($line['proof_waits']) && ((int) ($line['sent'] ?? 0) <= 0)) {
            $held['names'][] = $name;
            $held['ships'] = $held['ships'] && empty($line['counter']);
        } elseif ((int) ($line['stock_waits'] ?? 0) > 0) {
            $held['absent'][] = $name;
        }
    }

    return ($held['names'] || $held['absent']) ? $held : null;
}

/**
 * The code a held address answers with: its proof first, as the buyer is the
 * one to be asked. Pure.
 *
 * @param array $held  erp_waybill_units_held()
 * @return string  proof_waits | goods_wait
 */
function erp_waybill_units_held_code(array $held)
{
    return $held['names'] ? 'proof_waits' : 'goods_wait';
}

/**
 * Why no delivery note is written, and what frees the goods.
 *
 * @param array $held  erp_waybill_units_held()
 * @return string  plain text
 */
function erp_waybill_units_held_text(array $held)
{
    if (!$held['names']) {
        return lang(array('string' => 'Not in the shop yet: {var:1}. Its delivery note can be written once the goods come in.', 'vars' => array(implode(', ', array_unique($held['absent'])))));
    }

    $names = implode(', ', array_unique($held['names']));

    return $held['ships']
        ? lang(array('string' => 'No delivery note yet: the buyer has not approved the proof of {var:1}. It can be written once the proof is approved, or once a shipped quantity is saved with a reason under "Ship it all the same".', 'vars' => array($names)))
        : lang(array('string' => 'No delivery note yet: the buyer has not approved the proof of {var:1}. It can be written once the proof is approved.', 'vars' => array($names)));
}

/**
 * The open notes of one address. Pure.
 *
 * @param array $waybills    erp_waybills_for_order() rows
 * @param int   $ship_to_id  ship_tos.id, above 0
 * @return array
 */
function erp_waybill_address_notes(array $waybills, $ship_to_id)
{
    return array_values(array_filter($waybills, function ($waybill) use ($ship_to_id) {
        return ((int) $ship_to_id > 0) && ((int) ($waybill['ship_to_id'] ?? 0) === (int) $ship_to_id);
    }));
}

/**
 * Delivery notes with their lines, in one query.
 *
 * @param array $waybills  rows with id
 * @return array  the rows, each with lines
 */
function erp_waybill_units_notes(array $waybills)
{
    if (!$waybills) {
        return array();
    }

    $lines = array();

    foreach ((array) db_items("SELECT waybill_id, product_id, description, quantity, unit_code FROM erp_waybill_items
        WHERE waybill_id IN (" . implode(', ', array_map('intval', array_column($waybills, 'id'))) . ") ORDER BY waybill_id ASC, line_no ASC, id ASC") as $line) {
        $lines[(int) $line['waybill_id']][] = $line;
    }

    foreach ($waybills as $i => $waybill) {
        $waybills[$i]['lines'] = $lines[(int) $waybill['id']] ?? array();
    }

    return $waybills;
}

/**
 * pg_orders_units_to_send() of the orders whose goods can go in parts. A
 * counter sale was handed over as it was paid: its units are not known here,
 * and it takes one note.
 *
 * @param array $order_ids
 * @return array  order id => pg_units_to_send(), with proof_waits on each line
 *                that waits for its proof and stock_waits on each line with
 *                units not in the shop; of a counter sale only those lines and
 *                the ones with units given back before they were handed over
 *                (known false, counter true, refunded)
 */
function erp_waybill_units_of_orders(array $order_ids)
{
    $order_ids = array_filter(array_map('intval', $order_ids));

    if (!$order_ids) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');

    $types = array_column((array) db_items("SELECT id, type FROM orders WHERE id IN (" . implode(', ', $order_ids) . ")"), 'type', 'id');
    $counter_ids = array_keys($types, 'local', true);
    $units = pg_orders_units_to_send(array_keys(array_diff_key($types, array_flip($counter_ids))));
    $waiting = erp_waybill_units_not_in_shop($units, $counter_ids);

    foreach ($units as $order_id => $lines) {
        foreach (array_intersect_key($waiting, $lines) as $item_id => $waits) {
            $units[$order_id][$item_id]['stock_waits'] = $waits;
        }
    }

    foreach ($counter_ids ? pg_orders_units_to_send($counter_ids) : array() as $order_id => $lines) {
        foreach ($lines as $item_id => $line) {
            if (isset($waiting[$item_id]) || ($line['refunded'] > 0)) {
                $units[$order_id][$item_id] = array('known' => false, 'counter' => true, 'stock_waits' => $waiting[$item_id] ?? 0, 'refunded' => $line['refunded']);
            }
        }
    }

    if (!pg_order_proofs_ready()) {
        return $units;
    }

    foreach ((array) db_items("SELECT order_items.id, order_items.order_id, orders.type FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE (order_items.order_id IN (" . implode(', ', $order_ids) . ")) AND " . pg_order_proof_line_waits_sql('order_items')) as $line) {
        $read = $units[(int) $line['order_id']][(int) $line['id']] ?? array('known' => false);
        $units[(int) $line['order_id']][(int) $line['id']] = array('proof_waits' => true, 'counter' => (string) $line['type'] === 'local') + $read;
    }

    return $units;
}

/**
 * The one note of a counter sale without the units that were given back
 * before they were handed over: they never leave the shop. Pure.
 *
 * @param array $delivery  erp_waybill_order_deliveries() without a recipient
 * @param array $units     erp_waybill_units_of_orders() of the order
 * @return array  $delivery; with the code no_goods where nothing is left
 */
function erp_waybill_units_counter_delivery(array $delivery, array $units)
{
    foreach ($delivery['items'] as $i => $item) {
        $line = $units[(int) ($item['id'] ?? 0)] ?? array();
        $refunded = empty($line['counter']) ? 0 : (int) ($line['refunded'] ?? 0);

        if ($refunded <= 0) {
            continue;
        }

        if ($refunded >= (int) $item['quantity']) {
            unset($delivery['items'][$i], $delivery['lines'][$i]);
            continue;
        }

        $delivery['lines'][$i]['quantity'] = (int) $item['quantity'] - $refunded;
    }

    $delivery['items'] = array_values($delivery['items']);
    $delivery['lines'] = array_values($delivery['lines']);

    return $delivery['items'] ? $delivery
        : array('code' => 'no_goods', 'error' => erp_waybill_units_none_text(array('numbers' => array()))) + $delivery;
}

/**
 * The units of these orders that are not in the shop, as the Pack screen
 * reads them. An order with nothing left to send is not asked about.
 *
 * @param array $units        pg_orders_units_to_send() of the orders with an address
 * @param int[] $counter_ids  orders of the counter
 * @return array  order_items.id => units
 */
function erp_waybill_units_not_in_shop(array $units, array $counter_ids)
{
    $open = array_keys(array_filter($units, function ($lines) {
        return array_sum(array_column($lines, 'to_send')) > 0;
    }));

    $ship_to_ids = $open ? (array) db_values("SELECT id FROM ship_tos WHERE order_id IN (" . implode(', ', array_map('intval', $open)) . ")") : array();
    $states = pg_pack_line_states($ship_to_ids, $counter_ids);

    if (!$states) {
        return array();
    }

    $lines = array();

    foreach ($units + ($counter_ids ? pg_orders_units_to_send($counter_ids) : array()) as $order_lines) {
        $lines += $order_lines;
    }

    return pg_pack_lines_waiting($states, $lines);
}

/**
 * Which part of its address's goods each note prints: 1, 2, ... in the order
 * they were issued, 0 for the only one, since nobody knows then whether
 * another follows. Pure.
 *
 * @param array $waybills    erp_waybills_for_order() rows
 * @param int   $ship_to_id
 * @return array  note id => part
 */
function erp_waybill_parts(array $waybills, $ship_to_id)
{
    $ids = array_map('intval', array_column(erp_waybill_address_notes($waybills, $ship_to_id), 'id'));

    return $ids ? array_combine($ids, (count($ids) > 1) ? range(1, count($ids)) : array(0)) : array();
}

/**
 * "Part 2 of the order" on a note whose address has more than one, '' on any
 * other.
 *
 * @param array $waybill  erp_waybill() row
 * @return string  plain text
 */
function erp_waybill_part_text(array $waybill)
{
    $order_id = (int) $waybill['order_id'];
    $ship_to_id = (int) ($waybill['ship_to_id'] ?? 0);

    if (($order_id <= 0) || ($ship_to_id <= 0) || ((string) $waybill['status'] === 'cancelled')) {
        return '';
    }

    $part = erp_waybill_parts(erp_waybills_for_order($order_id), $ship_to_id)[(int) $waybill['id']] ?? 0;

    if ($part === 0) {
        return '';
    }

    // The recipient of one of several addresses waits for their own parts.
    $addresses = (int) db_value("SELECT COUNT(DISTINCT ship_to_id) FROM order_items WHERE order_id = '" . $order_id . "' AND ship_to_id > 0 AND saved_for_later = 0");

    return ($addresses > 1)
        ? lang(array('string' => 'Part {var:1} of the order\'s goods for this address', 'vars' => (string) $part))
        : lang(array('string' => 'Part {var:1} of the order', 'vars' => (string) $part));
}

/**
 * Draws again the kept PDFs of an address's notes whose part changed: the
 * first one once a second is written, those left once one is cancelled. A
 * template that prints no part keeps its copies.
 *
 * @param int   $order_id
 * @param int   $ship_to_id
 * @param array $before  erp_waybills_for_order() rows before the change
 * @return void
 */
function erp_waybill_parts_redraw($order_id, $ship_to_id, array $before)
{
    $before = erp_waybill_parts($before, $ship_to_id);

    if (!$before || !function_exists('erp_archive_replace_waybill') || (strpos(erp_waybill_template(), 'waybill.part') === false)) {
        return;
    }

    foreach (erp_waybill_parts(erp_waybills_for_order($order_id), $ship_to_id) as $waybill_id => $part) {
        if (isset($before[$waybill_id]) && ($before[$waybill_id] !== $part)) {
            erp_archive_replace_waybill($waybill_id);
        }
    }
}
