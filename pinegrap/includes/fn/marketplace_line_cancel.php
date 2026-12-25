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
 * after the order shipped or was invoiced, 'warned' and 'warned_as'; on a
 * line whose cancelled units found no order row, 'unmatched'. The import
 * keeps each line's order row id ('order_item_id'). A pass compares the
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
 * The package's lines as the import keeps them in the record: each line
 * with the id of the order row written for it ('order_item_id'), by its
 * place in the list, so a drop later takes that row whatever the product
 * mapping says then. A line with no id given stays as it is. Pure.
 *
 * @param array $lines   the package's lines, in the order the rows were written
 * @param array $row_ids the order_items ids, one a line, in the same order
 * @return array
 */
function mp_line_cancel_with_rows($lines, $row_ids)
{
    $lines = array_values(array_filter((array) $lines, 'is_array'));
    $row_ids = array_values((array) $row_ids);

    foreach ($lines as $index => $line) {
        if (isset($row_ids[$index]) && ((int) $row_ids[$index] > 0)) {
            $lines[$index]['order_item_id'] = (int) $row_ids[$index];
        }
    }

    return $lines;
}

/**
 * Which of the order's active rows (in id order) a held line's drop takes
 * its units off. A line whose record names its row ('order_item_id') takes
 * that row while the order still holds it, and none once it was removed:
 * never another row, which belongs to another line. A line recorded before
 * the ids were kept takes today's match: the rows of $product_id at the
 * line's price, picked by mp_line_cancel_pick_item(). -1 when there is
 * none. Pure.
 *
 * @param array $line       the held line before the drop
 * @param array $rows       the order's active rows: id, product_id, price, quantity
 * @param int   $product_id the product today's mapping matches the line to, 0 for none
 * @param int   $rank       mp_line_cancel_rank()
 * @return int  the index in $rows, or -1
 */
function mp_line_cancel_choose_row($line, $rows, $product_id, $rank)
{
    $line = is_array($line) ? $line : array();
    $rows = array_values((array) $rows);
    $named = isset($line['order_item_id']) ? (int) $line['order_item_id'] : 0;

    if ($named > 0) {
        foreach ($rows as $i => $row) {
            if ((int) $row['id'] === $named) {
                return $i;
            }
        }

        return -1;
    }

    if ((int) $product_id <= 0) {
        return -1;
    }

    $same = array();
    $price = isset($line['price']) ? (int) $line['price'] : 0;

    foreach ($rows as $i => $row) {
        if (((int) $row['product_id'] === (int) $product_id) && ((int) $row['price'] === $price)) {
            $same[] = $i;
        }
    }

    $pick = mp_line_cancel_pick_item(array_map(function ($i) use ($rows) {
        return $rows[$i];
    }, $same), $rank, isset($line['quantity']) ? (int) $line['quantity'] : 0);

    return ($pick < 0) ? -1 : $same[$pick];
}

/**
 * Record the units of a drop that found no order row: of the units
 * mp_line_cancel_compare() dropped ($drop), those beyond $taken (what the
 * drop took off a row) move from 'dropped' to 'unmatched', with the
 * discount share they carried ('unmatched_discount'). They stay out of the
 * line's quantity, so the next pass does not try again and no marketplace
 * call names them. Pure.
 *
 * @param array $lines the held lines after the compare
 * @param array $drop  one of the compare's drops: index, quantity, line
 * @param int   $taken the units the drop took off a row
 * @return array
 */
function mp_line_cancel_unmatched($lines, $drop, $taken)
{
    $lines = array_values(array_filter((array) $lines, 'is_array'));
    $index = (int) $drop['index'];
    $quantity = max(0, (int) $drop['quantity']);
    $taken = min($quantity, max(0, (int) $taken));
    $units = $quantity - $taken;

    if (($units <= 0) || !isset($lines[$index])) {
        return $lines;
    }

    $line = $lines[$index];

    // The share the compare moved for the whole drop less the share of the
    // units a row gave up, from the line as it was held before the drop.
    $share = mp_line_cancel_discount_share($drop['line'], $quantity) - mp_line_cancel_discount_share($drop['line'], $taken);

    $dropped = (int) (isset($line['dropped']) ? $line['dropped'] : 0) - $units;

    if ($dropped > 0) {
        $line['dropped'] = $dropped;
        $line['dropped_discount'] = mp_line_cancel_dropped_discount($line) - $share;
    } else {
        unset($line['dropped'], $line['dropped_discount']);
    }

    $line['unmatched'] = (int) (isset($line['unmatched']) ? $line['unmatched'] : 0) + $units;
    $line['unmatched_discount'] = (int) (isset($line['unmatched_discount']) ? $line['unmatched_discount'] : 0) + $share;

    $lines[$index] = $line;

    return $lines;
}

/**
 * The held lines whose cancelled units found no order row ('unmatched'
 * above 0). Pure.
 *
 * @param array $held
 * @return array
 */
function mp_line_cancel_unmatched_lines($held)
{
    $unmatched = array();

    foreach ((array) $held as $line) {
        if (is_array($line) && ((int) (isset($line['unmatched']) ? $line['unmatched'] : 0) > 0)) {
            $unmatched[] = $line;
        }
    }

    return $unmatched;
}

/**
 * What a held line's unmatched units came to on the order, in minor units:
 * the price less the discount they carried, plus the tax. Pure.
 *
 * @param array $line
 * @return int
 */
function mp_line_cancel_unmatched_amount($line)
{
    $units = max(0, (int) (isset($line['unmatched']) ? $line['unmatched'] : 0));

    return ((int) (isset($line['price']) ? $line['price'] : 0)) * $units
        - (int) (isset($line['unmatched_discount']) ? $line['unmatched_discount'] : 0)
        + ((int) (isset($line['tax']) ? $line['tax'] : 0)) * $units;
}

/**
 * The Site Log line of a cancelled line no order row matched: the
 * marketplace, the units, the line, their amount and the order's number.
 * Pure but for lang().
 *
 * @param string $provider
 * @param int    $units
 * @param string $name
 * @param string $amount       mp_line_cancel_money() of the units
 * @param string $order_number
 * @return string
 */
function mp_line_cancel_unmatched_log_text($provider, $units, $name, $amount, $order_number)
{
    return lang(array(
        'string' => '{var:1} cancelled {var:2} × {var:3} ({var:4}) of order {var:5} after it was imported, but no row of the order matched it. The order was not changed: check its rows and total by hand.',
        'vars'   => array((string) $provider, (int) $units, (string) $name, (string) $amount, (string) $order_number)
    ));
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
    return trim(pg_money_figure(((int) $cents) / 100, (string) $currency) . ' ' . (string) $currency);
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
 * first, then the lines no order row matched (a warning: the order was not
 * changed), then the dropped lines (taken off it, information). Each note has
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

    $unmatched = array();
    foreach (mp_line_cancel_unmatched_lines($lines) as $line) {
        $unmatched[] = lang(array(
            'string' => '{var:1} × {var:2} ({var:3})',
            'vars'   => array((int) $line['unmatched'], (string) (isset($line['name']) ? $line['name'] : ''),
                mp_line_cancel_money(mp_line_cancel_unmatched_amount($line), $currency))
        ));
    }

    if ($unmatched) {
        $notes[] = array(
            'kind'  => 'unmatched',
            'tone'  => 'warning',
            'icon'  => 'bi-exclamation-triangle',
            'title' => lang('Cancelled on the marketplace, no row of this order matched it'),
            'text'  => lang('These lines were cancelled on the marketplace after the import, but no row of this order matched them, so nothing was taken off it. Check the order\'s rows and total by hand.'),
            'lines' => $unmatched,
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
 * row's note (a refusal, a notice), the lines dropped after the import, the
 * lines no order row matched and the lines cancelled after it shipped or
 * was invoiced, which stay. Nothing
 * for an order no marketplace package wrote.
 *
 * @param int $order_id
 * @return array list of array(note, dropped, warned, unmatched, lines)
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
        $unmatched = mp_line_cancel_unmatched_lines($lines);

        if (($note !== '') || $dropped || $warned || $unmatched) {
            $notes[] = array('note' => $note, 'dropped' => $dropped, 'warned' => $warned, 'unmatched' => $unmatched, 'lines' => $lines);
        }
    }

    return $notes;
}
