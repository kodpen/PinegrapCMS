<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A line of an imported marketplace order cancelled on the marketplace
 * while the package goes on: which lines drop from the local order, what
 * stops a drop, and what the order screen shows of it.
 *
 * The map row's lines_json is the record. It holds the lines the order holds
 * (their quantity lowered as units drop) and, on a line that lost units,
 * 'dropped': the units cancelled after the import; on a line cancelled
 * after the order shipped or was invoiced, 'warned' and 'warned_as'. A pass compares the
 * package with that record, never with the order rows, so a second pass over
 * the same package (the webhook and the scheduled pull) finds nothing left
 * to drop and the stock comes back once.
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
 * The key one package line is compared on: its code, its seller code, its
 * unit price and unit discount. Two lines of one product at two prices are
 * two lines. Pure.
 *
 * @param array $line a package line (mp_import_order()'s shape)
 * @return string
 */
function mp_line_cancel_key($line)
{
    $line = is_array($line) ? $line : array();

    return (isset($line['code']) ? (string) $line['code'] : '') . '|'
        . (isset($line['sku']) ? (string) $line['sku'] : '') . '|'
        . (isset($line['price']) ? (int) $line['price'] : 0) . '|'
        . (isset($line['discount']) ? (int) $line['discount'] : 0);
}

/**
 * The quantities of a list of lines by key (mp_line_cancel_key()). Pure.
 *
 * @param array $lines
 * @return array key => units
 */
function mp_line_cancel_counts($lines)
{
    $counts = array();

    foreach ((array) $lines as $line) {
        if (!is_array($line)) {
            continue;
        }

        $key = mp_line_cancel_key($line);
        $counts[$key] = (isset($counts[$key]) ? $counts[$key] : 0) + max(0, (int) (isset($line['quantity']) ? $line['quantity'] : 0));
    }

    return $counts;
}

/**
 * Compare what the order holds with the package as the marketplace sends it
 * now. A held line drops only units the connector reports cancelled
 * ($cancelled), and no more than it holds beyond the package's live lines
 * ($live): a line missing from the answer, with nothing saying it was
 * cancelled, never drops, because a partly read answer must not delete
 * order lines. Pure.
 *
 * Answers:
 *   lines  the held lines after the drop: quantity lowered, 'dropped' raised,
 *          the line's discount_total lowered by the dropped units' share,
 *          'dropped_discount' raised by it;
 *   drops  list of array(index, quantity, line): the held line's index, the
 *          units it drops, the line as it was held;
 *   all    true when every held unit drops: the whole package is cancelled,
 *          which is the package cancel's work, not a line drop.
 *
 * @param array $held      the map row's lines (lines_json)
 * @param array $live      the package's lines, cancelled ones left out
 * @param array $cancelled the lines the connector reports cancelled
 * @return array
 */
function mp_line_cancel_compare($held, $live, $cancelled)
{
    $held = array_values(array_filter((array) $held, 'is_array'));
    $live_counts = mp_line_cancel_counts($live);
    $cancelled_counts = mp_line_cancel_counts($cancelled);

    // What the held lines hold by key, for the units beyond the live lines.
    $held_counts = mp_line_cancel_counts($held);
    $room = array();

    foreach ($cancelled_counts as $key => $units) {
        $beyond = (isset($held_counts[$key]) ? $held_counts[$key] : 0) - (isset($live_counts[$key]) ? $live_counts[$key] : 0);
        $room[$key] = min($units, max(0, $beyond));
    }

    $lines = $held;
    $drops = array();
    $left = 0;

    foreach ($held as $index => $line) {
        $key = mp_line_cancel_key($line);
        $quantity = max(0, (int) (isset($line['quantity']) ? $line['quantity'] : 0));
        $drop = isset($room[$key]) ? min($room[$key], $quantity) : 0;

        if ($drop > 0) {
            $room[$key] -= $drop;
            $drops[] = array('index' => $index, 'quantity' => $drop, 'line' => $line);

            $lines[$index]['quantity'] = $quantity - $drop;
            $lines[$index]['dropped'] = (isset($line['dropped']) ? (int) $line['dropped'] : 0) + $drop;

            // The discount the dropped units carried goes with them: the
            // note names what they came to after the line has shrunk.
            $share = mp_line_cancel_discount_share($line, $drop);
            $lines[$index]['dropped_discount'] = mp_line_cancel_dropped_discount($line) + $share;

            if (isset($line['discount_total'])) {
                $lines[$index]['discount_total'] = (int) $line['discount_total'] - $share;
            }

            // Units warned about earlier (the order was shipped or invoiced
            // then) that now leave the order are no longer on it.
            if (isset($line['warned'])) {
                $warned = (int) $line['warned'] - $drop;

                if ($warned > 0) {
                    $lines[$index]['warned'] = $warned;
                } else {
                    unset($lines[$index]['warned'], $lines[$index]['warned_as']);
                }
            }
        }

        $left += $quantity - $drop;
    }

    return array('lines' => $lines, 'drops' => $drops, 'all' => ($drops && ($left === 0)));
}

/**
 * The place of held line $index among the order rows of its product and
 * price: how many lines before it share its code, seller code and unit
 * price and still hold a unit (the import wrote one row a line, in line
 * order; a line dropped to nothing lost its row). Pure.
 *
 * @param array $lines the held lines after the pass's drops
 * @param int   $index
 * @return int
 */
function mp_line_cancel_rank($lines, $index)
{
    $lines = array_values(array_filter((array) $lines, 'is_array'));
    $index = (int) $index;

    if (!isset($lines[$index])) {
        return 0;
    }

    $same = function ($line) {
        return (isset($line['code']) ? (string) $line['code'] : '') . '|'
            . (isset($line['sku']) ? (string) $line['sku'] : '') . '|'
            . (isset($line['price']) ? (int) $line['price'] : 0);
    };

    $key = $same($lines[$index]);
    $rank = 0;

    for ($i = 0; $i < $index; $i++) {
        if (($same($lines[$i]) === $key) && ((int) (isset($lines[$i]['quantity']) ? $lines[$i]['quantity'] : 0) > 0)) {
            $rank++;
        }
    }

    return $rank;
}

/**
 * Which of the order rows of a product and price (in id order) a held line's
 * drop takes its units off: the row at the line's place ($rank) when it
 * holds the line's quantity, else the first row holding that quantity
 * (a row changed on the order screen since), else the row at the line's
 * place, or the last one. -1 when there is none. Pure.
 *
 * @param array $items    rows with 'quantity', in id order
 * @param int   $rank     mp_line_cancel_rank()
 * @param int   $quantity the units the held line holds before the drop
 * @return int
 */
function mp_line_cancel_pick_item($items, $rank, $quantity)
{
    $items = array_values((array) $items);

    if (!$items) {
        return -1;
    }

    $rank = max(0, (int) $rank);
    $quantity = (int) $quantity;

    if (isset($items[$rank]) && ((int) $items[$rank]['quantity'] === $quantity)) {
        return $rank;
    }

    foreach ($items as $i => $item) {
        if ((int) $item['quantity'] === $quantity) {
            return $i;
        }
    }

    return min($rank, count($items) - 1);
}

/**
 * The part of a line's discount that $units of it carry: the unit discount
 * times the units, or the line's discount_total shared over its quantity,
 * rounded half away from zero. Pure.
 *
 * @param array $line
 * @param int   $units
 * @return int
 */
function mp_line_cancel_discount_share($line, $units)
{
    $quantity = max(1, (int) (isset($line['quantity']) ? $line['quantity'] : 0));
    $units = min($quantity, max(0, (int) $units));

    if (!isset($line['discount_total'])) {
        return ((int) (isset($line['discount']) ? $line['discount'] : 0)) * $units;
    }

    return (int) round(((int) $line['discount_total']) * $units / $quantity);
}

/**
 * What $units of a held line came to on the order, in minor units: the
 * price less the discount share, plus the tax. Pure.
 *
 * @param array $line
 * @param int   $units
 * @return int
 */
function mp_line_cancel_amount($line, $units)
{
    $units = max(0, (int) $units);

    return ((int) (isset($line['price']) ? $line['price'] : 0)) * $units
        - mp_line_cancel_discount_share($line, $units)
        + ((int) (isset($line['tax']) ? $line['tax'] : 0)) * $units;
}

/**
 * The discount a held line's dropped units carried: the shares recorded as
 * they dropped, or, on a line recorded before those were kept, its unit
 * discount for each dropped unit. Pure.
 *
 * @param array $line
 * @return int
 */
function mp_line_cancel_dropped_discount($line)
{
    if (isset($line['dropped_discount'])) {
        return (int) $line['dropped_discount'];
    }

    return ((int) (isset($line['discount']) ? $line['discount'] : 0)) * max(0, (int) (isset($line['dropped']) ? $line['dropped'] : 0));
}

/**
 * What a held line's dropped units came to on the order, in minor units:
 * the price less the discount they carried, plus the tax. Read from the
 * line after the drop, whose quantity and discount_total no longer hold
 * those units. Pure.
 *
 * @param array $line
 * @return int
 */
function mp_line_cancel_dropped_amount($line)
{
    $units = max(0, (int) (isset($line['dropped']) ? $line['dropped'] : 0));

    return ((int) (isset($line['price']) ? $line['price'] : 0)) * $units
        - mp_line_cancel_dropped_discount($line)
        + ((int) (isset($line['tax']) ? $line['tax'] : 0)) * $units;
}

/**
 * An amount in minor units as a note names it: the number with two
 * decimals and the order's currency code. Pure but for the number format.
 *
 * @param int    $cents
 * @param string $currency
 * @return string
 */
function mp_line_cancel_money($cents, $currency)
{
    return trim(pg_format_number(((int) $cents) / 100, 2) . ' ' . (string) $currency);
}

/**
 * What stops a drop: the order 'shipped' (an address with a ship date, or a
 * tracking number on it) or 'invoiced' (an invoice or e-document issued
 * for it); '' when the line may drop. Pure.
 *
 * @param bool $ship_dated an address of the order has a ship date
 * @param bool $tracked    a tracking number is recorded on the order
 * @param bool $invoiced   an invoice or e-document exists for the order
 * @return string
 */
function mp_line_cancel_block($ship_dated, $tracked, $invoiced)
{
    if ($ship_dated || $tracked) {
        return 'shipped';
    }

    return $invoiced ? 'invoiced' : '';
}

/**
 * Record on the held lines a cancel the order cannot follow (shipped or
 * invoiced): each dropped line's 'warned' becomes the units cancelled and
 * 'warned_as' the reason ($block). Its quantity stays. Answers the lines and
 * 'added', the drops not warned about before (a second pass adds none). Pure.
 *
 * @param array  $held
 * @param array  $drops mp_line_cancel_compare()'s drops
 * @param string $block 'shipped' or 'invoiced'
 * @return array array(lines, added)
 */
function mp_line_cancel_warn_lines($held, $drops, $block)
{
    $lines = array_values(array_filter((array) $held, 'is_array'));
    $added = array();

    foreach ((array) $drops as $drop) {
        $index = (int) $drop['index'];

        if (!isset($lines[$index])) {
            continue;
        }

        $was = isset($lines[$index]['warned']) ? (int) $lines[$index]['warned'] : 0;

        if ((int) $drop['quantity'] <= $was) {
            continue;
        }

        $lines[$index]['warned'] = (int) $drop['quantity'];
        $lines[$index]['warned_as'] = (string) $block;
        $added[] = array('index' => $index, 'quantity' => (int) $drop['quantity'] - $was, 'line' => $drop['line']);
    }

    return array('lines' => $lines, 'added' => $added);
}

/**
 * The Site Log line of a cancel the order could not follow: the marketplace,
 * the units, the line, their amount, the order's number and why ($block
 * 'invoiced' or 'shipped'). Pure but for lang().
 *
 * @param string $provider     the marketplace's name
 * @param int    $units
 * @param string $name         the line's name
 * @param string $amount       mp_line_cancel_money() of the units
 * @param string $order_number
 * @param string $block
 * @return string
 */
function mp_line_cancel_warn_log_text($provider, $units, $name, $amount, $order_number, $block)
{
    return lang(array(
        'string' => ((string) $block === 'invoiced')
            ? '{var:1} cancelled {var:2} × {var:3} ({var:4}) of order {var:5} after it was invoiced. The order was not changed.'
            : '{var:1} cancelled {var:2} × {var:3} ({var:4}) of order {var:5} after it was shipped. The order was not changed.',
        'vars'   => array((string) $provider, (int) $units, (string) $name, (string) $amount, (string) $order_number)
    ));
}

/**
 * The guarded write of a map row's lines_json: only while it still holds
 * the text the pass compared with, so of two passes reading it at once only
 * one writes. It writes lines_json and the time, nothing else: never
 * last_error, which takes a package out of auto-accept and the shipment
 * report. Pure.
 *
 * @param int    $map_id
 * @param string $new_json
 * @param string $old_json
 * @return string
 */
function mp_line_cancel_record_sql($map_id, $new_json, $old_json)
{
    return "UPDATE marketplace_order_map
        SET lines_json = '" . e((string) $new_json) . "',
            updated_timestamp = UNIX_TIMESTAMP()
        WHERE (id = '" . e((int) $map_id) . "') AND (lines_json = '" . e((string) $old_json) . "')";
}

/**
 * The held lines a cancel was only warned about ('warned' above 0). Pure.
 *
 * @param array $held
 * @return array
 */
function mp_line_cancel_warned($held)
{
    $warned = array();

    foreach ((array) $held as $line) {
        if (is_array($line) && ((int) (isset($line['warned']) ? $line['warned'] : 0) > 0)) {
            $warned[] = $line;
        }
    }

    return $warned;
}

/**
 * The held lines that still hold a unit, for the order's totals. Pure.
 *
 * @param array $held
 * @return array
 */
function mp_line_cancel_kept($held)
{
    $kept = array();

    foreach ((array) $held as $line) {
        if (is_array($line) && ((int) (isset($line['quantity']) ? $line['quantity'] : 0) > 0)) {
            $kept[] = $line;
        }
    }

    return $kept;
}

/**
 * The held lines that lost units after the import ('dropped' above 0). Pure.
 *
 * @param array $held
 * @return array
 */
function mp_line_cancel_dropped($held)
{
    $dropped = array();

    foreach ((array) $held as $line) {
        if (is_array($line) && ((int) (isset($line['dropped']) ? $line['dropped'] : 0) > 0)) {
            $dropped[] = $line;
        }
    }

    return $dropped;
}

/**
 * mp_line_cancel_dropped() of a map row's stored lines_json text. Pure.
 *
 * @param string $json
 * @return array
 */
function mp_line_cancel_dropped_json($json)
{
    $lines = json_decode((string) $json, true);

    return is_array($lines) ? mp_line_cancel_dropped($lines) : array();
}

/**
 * The sentences shown of a package's lines cancelled on the marketplace
 * after the import, the same on the order screen and on the Imported orders
 * card of Marketplaces: the warned lines (still on the order, a warning)
 * first, then the dropped lines (taken off it, information). Each note has
 * its kind, tone, title, explanation and one sentence a line. Nothing when
 * no line was cancelled. Pure but for lang() and the number format.
 *
 * @param array|string $lines    the map row's held lines, or its lines_json text
 * @param string       $currency the order's currency code
 * @return array list of array(kind, tone, icon, title, text, lines)
 */
function mp_line_cancel_notes($lines, $currency)
{
    if (!is_array($lines)) {
        $lines = json_decode((string) $lines, true);
        $lines = is_array($lines) ? $lines : array();
    }

    $notes = array();

    $warned = array();
    foreach (mp_line_cancel_warned($lines) as $line) {
        $units = (int) $line['warned'];
        $warned[] = lang(array(
            'string' => ((string) (isset($line['warned_as']) ? $line['warned_as'] : '') === 'invoiced')
                ? '{var:1} × {var:2} ({var:3}), after it was invoiced'
                : '{var:1} × {var:2} ({var:3}), after it was shipped',
            'vars'   => array($units, (string) (isset($line['name']) ? $line['name'] : ''),
                mp_line_cancel_money(mp_line_cancel_amount($line, $units), $currency))
        ));
    }

    if ($warned) {
        $notes[] = array(
            'kind'  => 'warned',
            'tone'  => 'warning',
            'icon'  => 'bi-exclamation-triangle',
            'title' => lang('Cancelled on the marketplace, still on this order'),
            'text'  => lang('The order had shipped or was invoiced, so these lines were not taken off it. Settle them on the marketplace: a return, or a credit note for the invoice.'),
            'lines' => $warned,
        );
    }

    $dropped = array();
    foreach (mp_line_cancel_dropped($lines) as $line) {
        $units = (int) $line['dropped'];
        $dropped[] = lang(array(
            'string' => '{var:1} × {var:2} ({var:3})',
            'vars'   => array($units, (string) (isset($line['name']) ? $line['name'] : ''),
                mp_line_cancel_money(mp_line_cancel_dropped_amount($line), $currency))
        ));
    }

    if ($dropped) {
        $notes[] = array(
            'kind'  => 'dropped',
            'tone'  => 'info',
            'icon'  => 'bi-dash-circle',
            'title' => lang('Cancelled on the marketplace after the import'),
            'text'  => lang('These lines left the order, its total was worked out again and their stock came back. No refund was made: the marketplace pays the buyer back.'),
            'lines' => $dropped,
        );
    }

    return $notes;
}

/**
 * What the order screen shows of an imported marketplace order: the map
 * row's note (a refusal, a notice), the lines dropped after the import and
 * the lines cancelled after it shipped or was invoiced, which stay. Nothing
 * for an order no marketplace package wrote.
 *
 * @param int $order_id
 * @return array list of array(note, dropped, warned, lines)
 */
function mp_line_cancel_order_notes($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_schema_has('marketplace_order_map', 'lines_json')) {
        return array();
    }

    $notes = array();

    foreach ((array) db_items("SELECT last_error, lines_json FROM marketplace_order_map
        WHERE order_id = '" . $order_id . "' ORDER BY id ASC") as $row) {
        $note = trim((string) $row['last_error']);
        $lines = json_decode((string) $row['lines_json'], true);
        $lines = is_array($lines) ? $lines : array();
        $dropped = mp_line_cancel_dropped($lines);
        $warned = mp_line_cancel_warned($lines);

        if (($note !== '') || $dropped || $warned) {
            $notes[] = array('note' => $note, 'dropped' => $dropped, 'warned' => $warned, 'lines' => $lines);
        }
    }

    return $notes;
}
