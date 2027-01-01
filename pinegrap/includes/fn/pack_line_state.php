<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What whoever picks and packs is told about a line: units that are not in
 * the shop, because the line is a pre-order not out yet or its sale took
 * fewer units than it asked and the rest has not come in, and units nothing
 * was paid for yet, the first box of a subscription whose first charge comes
 * later. The pick wave, the printed pick list, Pack, the packing slip and
 * View Order all ask pg_pack_line_states().
 *
 * It only tells: which addresses are picked, what a pack counts, what may be
 * sent and when stock moves are decided elsewhere and do not read it.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');

/**
 * One line, or one component of a bundle line, as it stands. Pure.
 *
 * A pre-order not out yet waits with all of its units, less those its
 * tracked product gave it already; else the line waits for what
 * pg_stock_waiting_owed() says its sale fell short of. A box is in its trial
 * while its line is charged later than the day it was ordered and no charge
 * was made: the subscription's own renewals tell, and without a subscription
 * row (a payment service that keeps the plan itself) the first charge's day.
 *
 * @param array  $row   item_id, product_id, catalog_id (none for a deleted
 *                      product), quantity (units of the line),
 *                      each (of the product in one of them), stock_taken,
 *                      stock_tracked, preorder_waits, preorder_day,
 *                      preorder_ships (a set's own for its parts), packed,
 *                      price, recurring_payment_period, recurring_start_date,
 *                      order_date, subscribed, charged
 * @param array  $units the line in pg_units_to_send()
 * @param string $today YYYY-MM-DD
 * @return array item_id, product_id, gone (the product was deleted), units (to send and sent), waits (units
 *               not in the shop), preorder (the day they ship, '' for a back
 *               order), preorder_ships (the row's), trial (units not paid yet)
 */
function pg_pack_line_state(array $row, array $units, $today)
{
    $each = max(0, (int) $row['each']);
    $asked = $each * max(0, (int) $row['quantity']);
    $to_send = $each * max(0, (int) ($units['to_send'] ?? 0));
    $all = $each * max(0, (int) $row['quantity'] - (int) ($units['refunded'] ?? 0));
    $short = pg_stock_taken_short($row['stock_taken'], $asked, $row['stock_tracked']);
    $waits = $short ? min($to_send, pg_stock_waiting_owed($asked, $row['stock_taken'], $each, $units)) : 0;
    $preorder = '';

    if (!empty($row['preorder_waits'])) {
        $waits = $short ? $waits : $to_send;
        $preorder = substr((string) $row['preorder_day'], 0, 10);
    }

    // Whoever checked every unit into the box had them in hand.
    if (!empty($row['packed'])) {
        $waits = 0;
    }

    $start = (string) $row['recurring_start_date'];
    $later = ((string) $row['recurring_payment_period'] !== '') && ((int) $row['price'] > 0)
        && (pg_subscription_later_start_at($start, (int) $row['order_date']) > 0);
    $unpaid = $later && (!empty($row['subscribed']) ? empty($row['charged']) : ($start > (string) $today));

    return array(
        'item_id' => (int) $row['item_id'],
        'product_id' => (int) $row['product_id'],
        'gone' => empty($row['catalog_id']),
        'units' => $all,
        'waits' => $waits,
        'preorder' => ($waits > 0) ? $preorder : '',
        'preorder_ships' => $row['preorder_ships'] ?? null,
        'trial' => $unpaid ? $all : 0,
    );
}

/**
 * pg_pack_line_state() of the lines of these addresses, a bundle line as the
 * components it was sold with, in the order the pick list and Pack read
 * them. Nothing for a cancelled or an unfinished order.
 *
 * @param int[] $ship_to_ids
 * @param int[] $counter_order_ids orders whose counter pre-orders not handed
 *                                 over are read too: they have no address
 * @return array rows, each with location_id (pg_pick_location_of())
 */
function pg_pack_line_states(array $ship_to_ids, array $counter_order_ids = array())
{
    $today = pg_preorder_today();
    $rows = array();
    $reads = array();

    foreach (array($ship_to_ids, $counter_order_ids) as $counter => $asked) {
        foreach (array_chunk(array_values(array_unique(array_filter(array_map('intval', $asked)))), 500) as $ids) {
            $reads[] = array($ids, (bool) $counter);
        }
    }

    foreach ($reads as list($ids, $counter)) {
        foreach ((array) db_items(pg_pack_line_states_sql($ids, $today, false, $counter)) as $row) {
            $rows[(int) $row['item_id']] = array($row);
        }

        // A bundle that kept its components is told by them.
        if (pg_schema_has('order_item_components')) {
            $parts = array();

            foreach ((array) db_items(pg_pack_line_states_sql($ids, $today, true, $counter)) as $part) {
                $line = $rows[(int) $part['item_id']][0];

                // A pre-order of the set itself holds all of it back.
                if (!empty($line['preorder_waits'])) {
                    $part['preorder_day'] = !empty($part['preorder_waits']) ? max((string) $part['preorder_day'], (string) $line['preorder_day']) : $line['preorder_day'];
                    $part['preorder_waits'] = 1;
                }

                $parts[(int) $part['item_id']][] = $part + $line;
            }

            $rows = $parts + $rows;
        }
    }

    ksort($rows);
    $order_ids = array();

    foreach ($rows as $lines) {
        $order_ids[(int) $lines[0]['order_id']] = true;
    }

    $units = pg_orders_units_to_send(array_keys($order_ids));
    $out = array();

    foreach ($rows as $item_id => $lines) {
        foreach ($lines as $row) {
            $out[] = pg_pack_line_state($row, $units[(int) $row['order_id']][$item_id] ?? array(), $today)
                + array('location_id' => pg_pick_location_of($row['stock_location_id']));
        }
    }

    return $out;
}

/**
 * The units of each line that are not in the shop, a bundle's components
 * brought back to whole sets: a set waits while one unit of it does. Pure.
 *
 * @param array $states pg_pack_line_states()
 * @param array $units  pg_units_to_send() of their orders' lines: line id =>
 *                      ordered, refunded, to_send
 * @return array line id => units of the line, lines with none left out
 */
function pg_pack_lines_waiting(array $states, array $units)
{
    $waiting = array();

    foreach ($states as $state) {
        $line = $units[$state['item_id']] ?? array();
        $sets = (int) ($line['ordered'] ?? 0) - (int) ($line['refunded'] ?? 0);

        if (($state['waits'] > 0) && ($sets > 0)) {
            $each = max(1, (int) round($state['units'] / $sets));
            $waits = min((int) $line['to_send'], (int) ceil($state['waits'] / $each));
            $waiting[$state['item_id']] = max($waiting[$state['item_id']] ?? 0, $waits);
        }
    }

    return array_filter($waiting);
}

/**
 * Whether goods of an address are on back order: sold while the shop had too
 * few of them, and not in yet. No day is known for them. Pure.
 *
 * @param array $states pg_pack_line_states() of the address
 * @return array waits (bool, a unit is on back order), all (bool, nothing of
 *               the address is in the shop, pre-orders included)
 */
function pg_pack_back_order_wait(array $states)
{
    $back = false;
    $here = false;

    foreach ($states as $state) {
        $back = $back || (($state['waits'] > 0) && ($state['preorder'] === ''));
        $here = $here || ($state['units'] > $state['waits']);
    }

    return array('waits' => $back, 'all' => $back && !$here);
}

/**
 * Which of these addresses have goods on back order. No ship or delivery day
 * is known for such an address, so nobody is told an estimate of one. Before
 * the database records what a sale took from the stock, none is known.
 *
 * @param int[] $ship_to_ids
 * @return array ship_to_id => true
 */
function pg_pack_back_order_addresses(array $ship_to_ids)
{
    $ship_to_ids = array_values(array_unique(array_filter(array_map('intval', $ship_to_ids))));

    if (($ship_to_ids === array()) || !pg_stock_taken_ready('order_items') || !pg_pack_back_order_wait(pg_pack_line_states($ship_to_ids))['waits']) {
        return array();
    }

    if (count($ship_to_ids) === 1) {
        return array($ship_to_ids[0] => true);
    }

    $out = array();

    foreach ($ship_to_ids as $ship_to_id) {
        if (pg_pack_back_order_wait(pg_pack_line_states(array($ship_to_id)))['waits']) {
            $out[$ship_to_id] = true;
        }
    }

    return $out;
}

/**
 * The read of pg_pack_line_states(). The components of a bundle are given
 * the shape of order lines, so that one rule tells of both whether a
 * pre-order is out (pg_preorder_line_waits_sql()). Pure but for the columns
 * the database has.
 *
 * @param int[]  $ship_to_ids whole numbers above 0
 * @param string $today       YYYY-MM-DD
 * @param bool   $parts       the bundles' goods (pg_pick_pack_goods()), not the lines
 * @param bool   $counter     the ids are orders': their counter pre-orders
 *                            that wait for the hand-over
 * @return string
 */
function pg_pack_line_states_sql(array $ship_to_ids, $today, $parts, $counter = false)
{
    $in = implode(',', array_map('intval', $ship_to_ids));
    $line = $parts ? 'line' : 'order_items';
    $where = $counter ? $line . ".order_id IN (" . $in . ") AND " . pg_counter_line_waits_sql($line) : $line . ".ship_to_id IN (" . $in . ")";
    $taken = pg_stock_taken_ready($parts ? 'order_item_components' : 'order_items');
    $advance = pg_preorder_address_ready();
    $waits = $advance ? pg_preorder_line_waits_sql($today, false, $taken) : '0';
    $day = $advance ? pg_preorder_line_day_sql(false) : "''";
    $columns = "order_items.product_id, products.id AS catalog_id, products.inventory AS stock_tracked, "
        . ($taken ? 'order_items.stock_taken' : 'NULL') . " AS stock_taken, " . $waits . " AS preorder_waits, " . $day . " AS preorder_day";

    if ($parts) {
        return "SELECT order_items.item_id, order_items.each_units AS `each`, " . $columns . "
            FROM (SELECT part.id, part.order_item_id AS item_id, part.product_id, part.quantity AS each_units, part.quantity * line.quantity AS quantity"
            . ($taken ? ", part.stock_taken" : "") . ($advance ? ", line.preorder_date" : "") . "
                FROM order_item_components AS part
                INNER JOIN order_items AS line ON line.id = part.order_item_id
                INNER JOIN orders ON orders.id = line.order_id AND orders.status IN ('complete', 'exported')
                WHERE " . $where . pg_order_item_active_sql('line') . ") AS order_items
            LEFT JOIN products ON products.id = order_items.product_id
            WHERE products.shippable IS NULL OR products.shippable != 0 OR products.inventory != 0
            ORDER BY order_items.id";
    }

    // A subscription is found by its order, which has an index, and then by its
    // line, which has none: by the line alone all of them are read a line.
    $subscriptions = pg_subscriptions_ready();
    $packs = pg_pick_waves_ready();

    return "SELECT order_items.id AS item_id, order_items.order_id, 1 AS `each`, order_items.quantity, " . $columns . ", " . pg_preorder_ships_sql('products') . " AS preorder_ships,
            order_items.price, order_items.recurring_payment_period, order_items.recurring_start_date, orders.order_date,
            " . (pg_schema_has('orders', 'stock_location_id') ? 'orders.stock_location_id' : '0') . " AS stock_location_id,
            " . ($packs ? "EXISTS (SELECT 1 FROM order_packs WHERE order_packs.ship_to_id = order_items.ship_to_id AND order_packs.status = '" . PG_PACK_PACKED . "' AND order_packs.missing IS NULL)" : '0') . " AS packed,
            " . ($subscriptions ? "EXISTS (SELECT 1 FROM subscriptions WHERE subscriptions.order_id = order_items.order_id AND subscriptions.order_item_id = order_items.id)" : '0') . " AS subscribed,
            " . ($subscriptions ? "EXISTS (SELECT 1 FROM subscriptions INNER JOIN subscription_events ON subscription_events.subscription_id = subscriptions.id AND subscription_events.kind = 'renewed'
                WHERE subscriptions.order_id = order_items.order_id AND subscriptions.order_item_id = order_items.id)" : '0') . " AS charged
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id AND orders.status IN ('complete', 'exported')
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE " . $where . pg_order_item_active_sql() . "
        ORDER BY order_items.id";
}

/**
 * Several states as one, for a list that sums its lines. Pure.
 *
 * @param array $states pg_pack_line_state() rows
 * @return array units, waits, preorder (the last day, when every unit that
 *               waits is a pre-order), on_preorder (those units),
 *               preorder_ships (1 when one of them is shipped), trial
 */
function pg_pack_states_sum(array $states)
{
    $out = array('units' => 0, 'waits' => 0, 'preorder' => '', 'on_preorder' => 0, 'preorder_ships' => 0, 'trial' => 0);

    foreach ($states as $state) {
        $out['units'] += $state['units'];
        $out['waits'] += $state['waits'];
        $out['trial'] += $state['trial'];

        if ($state['preorder'] !== '') {
            $out['on_preorder'] += $state['waits'];
            $out['preorder'] = max($out['preorder'], $state['preorder']);
            $out['preorder_ships'] = max($out['preorder_ships'], (int) pg_preorder_ships($state));
        }
    }

    return $out;
}

/**
 * The lines of a pick list or of a pack with 'state' beside them
 * (pg_pack_states_sum()): what waits is at most what the line still misses,
 * so a unit the packer did scan is not called missing. Pure.
 *
 * @param array $lines  pg_pick_wave_lines() (units, location_id) or a pack's
 *                      lines (quantity, scanned, items)
 * @param array $states pg_pack_line_states()
 * @return array the lines with 'state' and 'here' (units to put in the box
 *               now, those in it included)
 */
function pg_pack_lines_with_states(array $lines, array $states)
{
    foreach ($lines as $i => $line) {
        $own = array_filter($states, function ($state) use ($line) {
            // A pack knows a deleted product by its order line alone.
            if (isset($line['items']) && ((int) $line['product_id'] === 0)) {
                return $state['gone'] && in_array($state['item_id'], $line['items'], true);
            }

            return ($state['product_id'] === (int) $line['product_id'])
                && (!isset($line['location_id']) || ($state['location_id'] === (int) $line['location_id']));
        });
        $units = (int) ($line['quantity'] ?? $line['units']);
        // A closed pack wants what it counted; the rest is a further parcel's.
        $later = (int) ($line['later'] ?? 0);
        $state = pg_pack_states_sum($own);
        $state['units'] = $units + $later;
        $state['waits'] = min($state['waits'], max(0, $units - (int) ($line['scanned'] ?? 0)) + $later);
        $state['on_preorder'] = min($state['on_preorder'], $state['waits']);
        $state['trial'] = min($state['trial'], $units);
        $lines[$i]['state'] = $state;
        $lines[$i]['here'] = $units - max(0, $state['waits'] - $later);
    }

    return $lines;
}

/**
 * A wave's pick list with what is not in the shop, or not paid, beside each
 * line. A closed wave picks nothing any more: all of it reads as here.
 *
 * @param array $wave     pg_pick_wave()
 * @param array $refunded as pg_pick_wave_lines()
 * @return array pg_pick_wave_lines() through pg_pack_lines_with_states()
 */
function pg_pick_wave_lines_here(array $wave, &$refunded = null)
{
    $lines = pg_pick_wave_lines($wave['id'], $refunded);
    $ids = ($lines && ($wave['status'] !== PG_WAVE_CLOSED))
        ? array_column((array) db_items("SELECT ship_to_id FROM pick_wave_orders WHERE wave_id = '" . (int) $wave['id'] . "' AND removed_at = 0"), 'ship_to_id')
        : array();

    // The units a packed parcel of this wave left for a further one are not
    // on its list.
    foreach (pg_pack_rows($ids, true) as $ship_to_id => $packs) {
        $own = pg_pack_of_wave($packs, $wave['id'], $wave['created_at']);

        if ($own && ($own['status'] === PG_PACK_PACKED)) {
            $ids = array_diff($ids, array($ship_to_id));
        }
    }

    return pg_pack_lines_with_states($lines, $ids ? pg_pack_line_states($ids) : array());
}

/**
 * A wave as it is drawn now: its lines in shelf order, judged by
 * pg_pick_lines_asked(). An open wave whose lines with goods here are all
 * ticked becomes All picked on the way; the rest does not hold it.
 *
 * @param array $wave     pg_pick_wave_fresh(); its status follows
 * @param array $refunded as pg_pick_wave_lines()
 * @return array the lines
 */
function pg_pick_wave_now(array &$wave, &$refunded = null)
{
    $lines = pg_pick_wave_lines_here($wave, $refunded);

    if (($wave['status'] === PG_WAVE_OPEN) && (pg_pick_wave_status_now(PG_WAVE_OPEN, $lines, $wave['picked']) === PG_WAVE_PICKED)) {
        pg_pick_wave_status_sync($wave['id']);
        $wave = pg_pick_wave($wave['id']) ?: $wave;
    }

    return pg_pick_lines_asked($lines, $wave['picked'], $wave['status']);
}

/**
 * What the pick list says of a line, plain text: pg_pack_state_texts(), and
 * that goods which came in after the wave was finished are not for it. Pure.
 *
 * @param array $line of pg_pick_wave_now()
 * @return array of texts
 */
function pg_pick_line_texts(array $line)
{
    return array_merge(empty($line['later']) ? array() : array('later' => lang('For the next wave')), pg_pack_state_texts($line['state']));
}

/**
 * What a line's state reads, plain text: the pre-order with its day, the
 * units on back order, the trial box. Pure.
 *
 * @param array $state pg_pack_states_sum()
 * @return array 'waits' and 'trial' => text, only those that apply; two
 *               reasons to wait are one text
 */
function pg_pack_state_texts(array $state)
{
    $out = array();
    $waits = array();
    $back = $state['waits'] - $state['on_preorder'];

    if ($state['on_preorder'] > 0) {
        $waits[] = pg_preorder_text($state['preorder'], pg_preorder_ships($state), ($state['on_preorder'] === $state['units']) ? null : $state['on_preorder']);
    }

    if ($back > 0) {
        $waits[] = lang(array('string' => '{var:1} on back order, not in yet', 'vars' => array($back)));
    }

    if ($waits) {
        $out['waits'] = implode(' · ', $waits);
    }

    if ($state['trial'] > 0) {
        $out['trial'] = ($state['trial'] >= $state['units'])
            ? lang('Trial, not paid yet')
            : lang(array('string' => 'Trial, not paid yet: {var:1} of {var:2}', 'vars' => array($state['trial'], $state['units'])));
    }

    return $out;
}

/**
 * pg_pack_state_texts() as pills.
 *
 * @param array  $state
 * @param string $attribute of the pill that says what waits, trusted HTML
 * @return string HTML, '' for a line with nothing to tell
 */
function pg_pack_state_pills(array $state, $attribute = '')
{
    return pg_pack_text_pills(pg_pack_state_texts($state), $attribute);
}

/**
 * Such texts as pills.
 *
 * @param array  $texts     kind => plain text
 * @param string $attribute as pg_pack_state_pills()
 * @return string HTML, '' for none
 */
function pg_pack_text_pills(array $texts, $attribute = '')
{
    $output = '';

    foreach ($texts as $kind => $text) {
        $output .= '<span class="pg-pill ' . (($kind === 'trial') ? 'pg-tone-violet' : 'pg-tone-amber') . ' h-auto max-w-100 py-1 lh-sm text-start text-wrap text-break"' . (($kind === 'waits') ? $attribute : '') . '>' . h($text) . '</span> ';
    }

    return ($output !== '') ? '<span class="d-flex flex-wrap gap-1 mt-1">' . trim($output) . '</span>' : '';
}

/**
 * Whether a box can be closed as a checked pack: it holds something, and only
 * units that are not in the shop are missing from it. Pure.
 *
 * @param array $lines pg_pack_lines_with_states()
 * @return bool
 */
function pg_pack_only_waits(array $lines)
{
    $waits = 0;

    foreach ($lines as $line) {
        if (pg_pack_line_left($line) > $line['state']['waits']) {
            return false;
        }

        $waits += pg_pack_line_left($line);
    }

    return ($waits > 0) && (array_sum(array_column($lines, 'scanned')) > 0);
}

/**
 * How a pack closes when its packer closes it by hand: packed, with its own
 * units and those left for a further parcel as 'missing', when only units
 * that are not in the shop are missing; else short, as pg_pack_state() says.
 * Pure.
 *
 * @param array $lines pg_pack_lines_with_states()
 * @param bool  $parts pg_pack_parts_allowed()
 * @return array as pg_pack_state()
 */
function pg_pack_close_state(array $lines, $parts)
{
    $state = pg_pack_state($lines, true);

    if ($parts && pg_pack_only_waits($lines)) {
        $state['status'] = PG_PACK_PACKED;
        $state['units'] = $state['scanned'];
    }

    return $state;
}

/**
 * A pack as its screen counts it: the units that are here, and a sentence
 * for those that are not. The pack itself still wants every unit. Pure.
 *
 * @param array $lines pg_pack_lines_with_states()
 * @param bool  $parts the rest may go in a parcel of its own
 *                     (pg_pack_parts_allowed())
 * @return array scanned, here, waits, text (plain, '' when all is here),
 *               close (the pack can be closed as checked)
 */
function pg_pack_here(array $lines, $parts = false)
{
    $scanned = array_sum(array_column($lines, 'scanned'));
    $here = array_sum(array_column($lines, 'here'));
    $waits = array_sum(array_column(array_column($lines, 'state'), 'waits'));
    $text = '';

    $close = $parts && pg_pack_only_waits($lines);

    if (($waits > 0) && $parts && ($here > 0)) {
        $text = $close
            ? lang('All that is in the shop is in the box. Close the pack: the rest goes in another parcel when it comes in.')
            : lang(array('string' => ($waits === 1) ? '{var:1} unit is not in the shop yet. Pack the rest, then close the pack.' : '{var:1} units are not in the shop yet. Pack the rest, then close the pack.', 'vars' => array($waits)));
    } elseif ($waits > 0) {
        $text = ($scanned >= $here)
            ? (($here > 0) ? lang('All that is in the shop is in the box. Close the pack with "Short…": the address waits for the rest.') : lang('Nothing of this address is in the shop yet.'))
            : lang(array('string' => ($waits === 1) ? '{var:1} unit is not in the shop yet. Pack the rest, then close the pack with "Short…".' : '{var:1} units are not in the shop yet. Pack the rest, then close the pack with "Short…".', 'vars' => array($waits)));
    }

    return array('scanned' => $scanned, 'here' => $here, 'waits' => $waits, 'text' => $text, 'close' => $close);
}

/**
 * The states with no more units waiting than the pack misses of a product, the
 * first lines first. Pure.
 *
 * @param array $states pg_pack_line_states() of the address
 * @param array $lines  the pack's pg_pack_lines_with_states()
 * @return array the states
 */
function pg_pack_states_left(array $states, array $lines)
{
    $left = array();

    foreach ($lines as $line) {
        $left[(int) $line['product_id']] = ($left[(int) $line['product_id']] ?? 0) + $line['state']['waits'];
    }

    foreach ($states as $i => $state) {
        $id = $state['product_id'];
        $states[$i]['waits'] = min($state['waits'], $left[$id] ?? 0);
        $left[$id] = ($left[$id] ?? 0) - $states[$i]['waits'];
    }

    return $states;
}

/**
 * The units of each line in the parcel a packing slip is for, where its
 * address leaves in several: what its pack counted, or what is here to go into
 * it. Pure.
 *
 * @param array $items  pg_pack_items() of the address
 * @param array $states pg_pack_line_states() of it, in the same order
 * @param array $pack   pg_pack_read(), its lines with their states
 * @param array $packs  pg_pack_rows() of the address
 * @param array $each   pieces of each item in one unit of its line
 * @return array order_items.id => quantity (whole units of the line), parts
 *               (units of each item of it); empty where the slip lists the
 *               whole address: one parcel holds all of it, or none of it is
 *               here yet
 */
function pg_pack_slip_parcel(array $items, array $states, array $pack, array $packs, array $each)
{
    $packed = ($pack['status'] === PG_PACK_PACKED);
    $waits = array_column(pg_pack_states_left($states, $pack['lines']), 'waits');

    if (!$pack['elsewhere'] && ($packed ? !$pack['later'] : (($pack['status'] === PG_PACK_SHORT) || !array_sum($waits)))) {
        return array();
    }

    $items = $packed
        ? pg_pack_wave_items($items, $packs, $pack)
        : pg_pack_items_without($items, $pack['elsewhere'])['items'];
    $out = array();
    $all = 0;

    foreach ($items as $i => $item) {
        $id = (int) $item['item_id'];
        $units = max(0, $item['want'] - (($pack['status'] === PG_PACK_OPEN) ? (int) ($waits[$i] ?? 0) : 0));
        $whole = intdiv($units, max(1, $each[$i] ?? 1));
        $out[$id]['quantity'] = min($out[$id]['quantity'] ?? $whole, $whole);
        $out[$id]['parts'][] = $units;
        $all += $units;
    }

    return ($all > 0) ? $out : array();
}

/**
 * A set's contents in the parcel a packing slip is for: the parts in this box,
 * and those the slip names as still to come. A part that is neither went with
 * another parcel. Pure.
 *
 * @param array $contents pg_pick_bundle_contents() of the line
 * @param array $parts    units of each part in this parcel, by its place
 * @param array $texts    what the slip says under each part, by its place
 * @return array the contents that stand on the slip, by their place
 */
function pg_pack_slip_contents(array $contents, array $parts, array $texts)
{
    $out = array();

    foreach ($contents as $index => $content) {
        $content['units'] = (int) ($parts[$index] ?? 0);

        if (($content['units'] > 0) || (($texts[$index] ?? '') !== '')) {
            $out[$index] = $content;
        }
    }

    return $out;
}

/**
 * The quantity a packing slip prints for a line. A parcel that holds parts of
 * a set and no whole one prints a dash: its contents tell what is in it. Pure.
 *
 * @param int   $quantity whole units of the line in this parcel
 * @param array $contents pg_pack_slip_contents(); empty for a line of its own
 * @return string
 */
function pg_pack_slip_quantity($quantity, array $contents)
{
    return (((int) $quantity === 0) && array_sum(array_column($contents, 'units')) > 0) ? '–' : pg_format_number($quantity, 0);
}

/**
 * pg_pack_slip_parcel() of a stored address, and what the slip says under its
 * lines.
 *
 * @param int $ship_to_id
 * @return array parcel, states (pg_pack_slip_states())
 */
function pg_pack_slip_read($ship_to_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
    $ship_to_id = (int) $ship_to_id;
    $states = pg_pack_line_states(array($ship_to_id));
    $pack = pg_pack_read(array('ship_to_id' => $ship_to_id, 'order_id' => 0, 'wave_id' => 0));
    $pack['lines'] = pg_pack_lines_with_states($pack['lines'], $states);
    $out = array('parcel' => array(), 'states' => pg_pack_slip_states($states, $pack['lines']));

    if (pg_pack_parts_allowed($ship_to_id)) {
        $items = pg_pack_items($ship_to_id, pg_pack_addresses_units(array($ship_to_id))[$ship_to_id]['lines'] ?? array());
        $components = pg_pick_pack_goods(pg_pick_pack_bundle_components(array_column($items, 'item_id')));
        $each = array();
        $at = array();

        foreach ($items as $item) {
            $id = (int) $item['item_id'];
            $at[$id] = isset($at[$id]) ? $at[$id] + 1 : 0;
            $each[] = max(1, (int) ($components[$id][$at[$id]]['quantity'] ?? 1));
        }

        $out['parcel'] = pg_pack_slip_parcel($items, $states, $pack, pg_pack_rows(array($ship_to_id))[$ship_to_id] ?? array(), $each);
    }

    return $out;
}

/**
 * What the packing slip says under its lines: which of their units are not
 * in this parcel. Pure.
 *
 * @param array $states pg_pack_line_states() of the address
 * @param array $lines  the pack's pg_pack_lines_with_states(): no more units
 *                      of a product are named than its pack misses
 * @return array order_items.id => list of plain texts, one a line or, for a
 *               bundle, one a component; '' for one with nothing to say
 */
function pg_pack_slip_states(array $states, array $lines)
{
    $out = array();

    foreach (pg_pack_states_left($states, $lines) as $state) {
        $text = pg_pack_state_texts(array('trial' => 0) + pg_pack_states_sum(array($state)))['waits'] ?? '';
        $out[$state['item_id']][] = ($text !== '') ? lang(array('string' => 'Not in this parcel: {var:1}', 'vars' => array($text))) : '';
    }

    return $out;
}

/**
 * What View Order says in the grey line of each of its lines, a bundle's
 * components in one.
 *
 * @param int[] $ship_to_ids the order's addresses
 * @return array order_items.id => HTML
 */
function pg_pack_order_view_states(array $ship_to_ids)
{
    $of = array();

    foreach (pg_pack_line_states($ship_to_ids) as $state) {
        $of[$state['item_id']][] = $state;
    }

    return array_filter(array_map(function ($states) {
        return pg_pack_state_pills(pg_pack_states_sum($states));
    }, $of), 'strlen');
}
