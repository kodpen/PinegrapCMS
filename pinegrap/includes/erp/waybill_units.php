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
    return array('KGM', 'GRM', 'MGM', 'TNE', 'LBR', 'ONZ', 'LTR', 'MLT', 'CLT', 'DLT', 'HLT', 'MTQ', 'GLL', 'MTR', 'CMT', 'MMT', 'KMT', 'FOT', 'INH', 'YRD', 'MTK', 'CMK', 'FTK', 'HUR', 'MIN', 'DAY', 'WEE', 'MON', 'ANN');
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
 * - The next note takes the units that left and are on no note, once some
 *   have left and others have not; otherwise, and where those are all noted,
 *   all that is on no note.
 *
 * @param array $items     the address's goods: rows of id, product_id,
 *                         product_name, short_description, quantity
 * @param array $units     pg_units_to_send() of the order
 * @param array $waybills  the address's open notes, oldest first, with their
 *                         lines (erp_waybill_units_notes())
 * @return array|null  null when the units of a line are not known; otherwise
 *                     goods (key => product_id, description, words, ordered,
 *                     refunded, total, sent, noted), total, noted, left,
 *                     lines (the next note's), offered (their units),
 *                     numbers (the notes' numbers)
 */
function erp_waybill_units_state(array $items, array $units, array $waybills)
{
    $goods = array();
    $rows = array();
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
                'ordered' => 0, 'refunded' => 0, 'total' => 0, 'sent' => 0, 'noted' => 0.0);
        }

        $goods[$key]['ordered'] += $line['ordered'];
        $goods[$key]['refunded'] += $line['refunded'];
        $goods[$key]['total'] += $total;
        $goods[$key]['sent'] += $line['sent'];
        $rows[] = array('key' => $key, 'total' => $total, 'product_id' => $product_id, 'description' => $description);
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
        'numbers' => array_map('strval', array_column($waybills, 'full_number')));
    $left = array();
    $gone = array();

    foreach ($goods as $key => $good) {
        $left[$key] = max(0.0, erp_quantity_round($good['total'] - $good['noted']));
        $gone[$key] = min($left[$key], max(0.0, erp_quantity_round($good['sent'] - $good['noted'])));
        $state['total'] += max((float) $good['total'], $good['noted']);
        $state['noted'] += $good['noted'];
        $state['left'] += $left[$key];
    }

    $offer = (($sent > 0) && ($to_send > 0) && (array_sum($gone) > 0)) ? $gone : $left;
    $state['offered'] = (float) array_sum($offer);

    // One line of the note for each line of the order: the units on earlier
    // notes are taken off the first ones.
    $held = array_combine(array_keys($goods), array_column($goods, 'noted'));

    foreach ($rows as $row) {
        $covered = min((float) $row['total'], $held[$row['key']]);
        $held[$row['key']] = erp_quantity_round($held[$row['key']] - $covered);
        $quantity = min(erp_quantity_round($row['total'] - $covered), $offer[$row['key']]);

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
 * @param array $state  erp_waybill_units_state()
 * @param array $lines  erp_waybill_lines_build()'s lines
 * @param int[] $rows   the place each line was typed at, counted from 0
 * @return array code ('' | nothing_left | too_many | not_ordered), error,
 *               field
 */
function erp_waybill_units_refusal(array $state, array $lines, array $rows = array())
{
    if ($state['left'] <= 0) {
        return array('code' => 'nothing_left', 'error' => erp_waybill_units_none_text($state), 'field' => '_error');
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
                'string' => 'Line {var:1}: {var:2} of {var:3} can still go on a delivery note, not {var:4}. Ordered: {var:5}, refunded before it was sent: {var:6}, on delivery notes already: {var:7}.',
                'vars' => array((string) ($row + 1), erp_quantity_text($left), (string) $line['description'], erp_quantity_text(($quantity === (float) $line['quantity']) ? $asked[$key] : $line['quantity']),
                    erp_quantity_text($good['ordered']), erp_quantity_text($good['refunded']), erp_quantity_text($good['noted'])),
            )));
        }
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
        ? lang(array('string' => 'All the goods of this address are on a delivery note already: {var:1}. Cancel it first to write another.', 'vars' => implode(', ', $state['numbers'])))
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
