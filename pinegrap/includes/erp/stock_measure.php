<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what a document says of its lines in a unit of measure. The stock
 * counts pieces and a product carries no unit of its own, so a line of 240
 * square metres takes 240 from a stock that may count boxes. The move stays
 * one for one; once the document is issued, returned or cancelled it names
 * such lines with what they changed and the way to a stock count. A purchase
 * says the cost too: the price of a cubic metre is now that of one in stock.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded where a document is issued, returned or cancelled, after the ERP.
if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * The moves of a document that changed the stock, each with the line it came
 * from. A cancelled document answers with the moves of its cancellation.
 *
 * @param int $invoice_id
 * @return array
 */
function erp_stock_measure_moves($invoice_id)
{
    if (!erp_stock_ready()) {
        return array();
    }

    // One pass applies a limited number of moves; a long document has more.
    while (erp_stock_apply_pending() > 0) {
        continue;
    }

    return (array) db_items("SELECT m.*, i.unit_code, i.quantity AS line_quantity, i.product_id AS line_product_id, i.description AS line_description,
            p.name AS product_sku, p.short_description AS product_name, p.inventory_quantity
        FROM erp_stock_moves m
        INNER JOIN erp_invoice_items i ON i.id = m.line_id
        INNER JOIN products p ON p.id = m.product_id
        WHERE m.invoice_id = '" . (int) $invoice_id . "' AND m.stock_wanted = 1 AND m.stock_applied = 1
            AND i.unit_code IN ('" . implode("', '", erp_waybill_measure_units()) . "')
        ORDER BY m.id ASC");
}

/**
 * The products those lines moved, the lines of one product in one unit added
 * up. A move that changed nothing (the stock held none) is left out: what the
 * stock could not give is said by the shortage. Pure.
 *
 * @param array $moves  erp_stock_measure_moves()
 * @return array  list of name, quantity, unit_code (the document's figure),
 *                changed (what the stock did, signed), stock (what it holds)
 */
function erp_stock_measure_rows(array $moves)
{
    $cancels = array_filter($moves, function ($move) {
        return (string) $move['kind'] === 'cancel';
    });
    $units = erp_waybill_measure_units();
    $rows = array();

    foreach ($cancels ?: $moves as $move) {
        $unit = strtoupper(trim((string) $move['unit_code']));
        // What the stock gave can be less than the line asks; a site without
        // the column has the move's own figure.
        $changed = isset($move['stock_changed'])
            ? (int) $move['stock_changed']
            : (int) round((float) $move['quantity']) * (((string) $move['direction'] === 'in') ? 1 : -1);

        if (!in_array($unit, $units, true) || ($changed === 0)) {
            continue;
        }

        // A bundle's line moves its parts: the figure is the bundle's.
        $part = ((int) $move['line_product_id'] !== (int) $move['product_id']);
        $key = (int) $move['product_id'] . ' ' . $unit . ' ' . ($part ? (int) $move['line_product_id'] : 0);

        if (!isset($rows[$key])) {
            $name = trim((string) $move['product_name']);
            $name = ($name !== '') ? $name : (string) $move['product_sku'];
            $rows[$key] = array('name' => $part ? $name . ' (' . trim((string) $move['line_description']) . ')' : $name,
                'quantity' => 0.0, 'unit_code' => $unit, 'changed' => 0, 'stock' => (int) $move['inventory_quantity']);
        }

        $rows[$key]['quantity'] = round($rows[$key]['quantity'] + (float) $move['line_quantity'], 4);
        $rows[$key]['changed'] += $changed;
    }

    return array_values($rows);
}

/**
 * One of those products in words, plain text.
 *
 * @param array $row   of erp_stock_measure_rows()
 * @param int   $long  characters of the name that are kept, 0 for all
 * @return string
 */
function erp_stock_measure_sentence(array $row, $long = 0)
{
    $name = (($long > 0) && (mb_strlen($row['name']) > $long)) ? mb_substr($row['name'], 0, $long - 1) . '…' : $row['name'];

    return lang(array(
        'string' => '{var:1}: {var:2} on the document, {var:3} in the stock, which now holds {var:4}.',
        'vars' => array(
            $name,
            erp_quantity_text($row['quantity']) . ' ' . erp_waybill_unit_label($row['unit_code']),
            (($row['changed'] > 0) ? '+' : '−') . erp_quantity_text(abs($row['changed'])),
            erp_quantity_text($row['stock']),
        ),
    ));
}

/**
 * Why the document says it, and what is left to do for a stock counted in
 * another unit than the line's.
 *
 * @return string  plain text
 */
function erp_stock_measure_advice()
{
    return lang('A line in a unit of measure changes the stock one for one. If you count the product in another unit, such as boxes or rolls, correct the stock with a stock count.');
}

/**
 * The one notice of a document's screen: the first ten products, how many
 * more the document's Stock card lists, then what is left to do.
 *
 * @param array  $rows        erp_stock_measure_rows()
 * @param string $counts_url  the Stock counts screen
 * @return string  HTML, '' when there is none
 */
function erp_stock_measure_html(array $rows, $counts_url)
{
    if (!$rows) {
        return '';
    }

    $texts = array_map('erp_stock_measure_sentence', array_slice($rows, 0, 10));

    if (count($rows) > 10) {
        $texts[] = lang(array('string' => 'And {var:1} more, listed on the Stock card.', 'vars' => (string) (count($rows) - 10)));
    }

    $texts[] = erp_stock_measure_advice();

    return implode('<br>', array_map('h', $texts)) . ' <a href="' . h($counts_url) . '">' . h(lang('Stock counts')) . '</a>';
}

/**
 * The products a purchase in a unit of measure gave a cost, with the average
 * each has now. A part of a unit (2.625 cubic metres) moves no stock and is
 * in the average all the same. A cancelled purchase has none.
 *
 * @param int $invoice_id
 * @return array  product_name, product_sku, unit_code and the average's columns
 */
function erp_stock_measure_cost_rows($invoice_id)
{
    if (!erp_stock_ready()) {
        return array();
    }

    return (array) db_items("SELECT p.short_description AS product_name, p.name AS product_sku, i.unit_code, " . pg_stock_cost_columns('avg_cost', 'c') . "
        FROM erp_stock_moves m
        INNER JOIN erp_invoice_items i ON i.id = m.line_id
        INNER JOIN products p ON p.id = m.product_id AND p.inventory = 1
        INNER JOIN erp_product_costs c ON c.product_id = m.product_id
        WHERE m.invoice_id = '" . (int) $invoice_id . "' AND m.kind = 'purchase'
            AND i.unit_code IN ('" . implode("', '", erp_waybill_measure_units()) . "')
            AND NOT EXISTS (SELECT 1 FROM erp_stock_moves u WHERE u.reverses_id = m.id AND u.kind = 'cancel')
        ORDER BY m.id ASC");
}

/**
 * Those costs in words, plain text: the first ten products, how many more,
 * then what is left to do for a stock counted in another unit. A stock count
 * corrects the units, never the cost. Pure.
 *
 * @param array $rows  erp_stock_measure_cost_rows()
 * @return array  empty when there is none
 */
function erp_stock_measure_cost_texts(array $rows)
{
    $texts = array();

    foreach ($rows as $row) {
        $name = trim((string) $row['product_name']);
        $texts[] = lang(array(
            'string' => '{var:1}: one in stock now costs {var:2} on average, from the price of one {var:3}.',
            'vars' => array(
                ($name !== '') ? $name : (string) $row['product_sku'],
                erp_stock_cost_text($row, 'avg_cost'),
                erp_waybill_unit_label(strtoupper(trim((string) $row['unit_code']))),
            ),
        ));
    }

    $texts = array_values(array_unique($texts));

    if (!$texts) {
        return array();
    }

    if (count($texts) > 10) {
        $more = count($texts) - 10;
        $texts = array_slice($texts, 0, 10);
        $texts[] = lang(array('string' => 'And {var:1} more, listed on the Stock card.', 'vars' => (string) $more));
    }

    $texts[] = lang('If you count the product in another unit, such as pieces, cancel the invoice and enter the line in that unit at the price of one: a stock count does not correct the cost.');

    return $texts;
}

/**
 * What a screen says after it issued, returned or cancelled a document.
 *
 * @param int $invoice_id
 * @return string  HTML for liveform's notices, '' when there is nothing to say
 */
function erp_stock_measure_notice($invoice_id)
{
    $moved = erp_stock_measure_html(erp_stock_measure_rows(erp_stock_measure_moves($invoice_id)), 'erp_stock_counts.php');
    $costs = implode('<br>', array_map('h', erp_stock_measure_cost_texts(erp_stock_measure_cost_rows($invoice_id))));

    return $moved . ((($moved !== '') && ($costs !== '')) ? '<br>' : '') . $costs;
}

/**
 * The same among the warnings of the API's answer, a sentence a product.
 *
 * @param int $invoice_id
 * @return void
 */
function erp_stock_measure_api_warn($invoice_id)
{
    $rows = erp_stock_measure_rows(erp_stock_measure_moves($invoice_id));

    if ($rows) {
        api_answer_warnings(array_merge(array_map('erp_stock_measure_sentence', $rows), array(erp_stock_measure_advice())));
    }

    $costs = erp_stock_measure_cost_texts(erp_stock_measure_cost_rows($invoice_id));

    if ($costs) {
        api_answer_warnings($costs);
    }
}

/**
 * The same for a repeating invoice, kept on the repeat beside what it already
 * says: as many products as the room takes whole. Pure.
 *
 * @param array $rows  erp_stock_measure_rows()
 * @param int   $room  characters left
 * @return string  plain text, '' when not even one fits
 */
function erp_stock_measure_short(array $rows, $room)
{
    $text = '';

    foreach ($rows as $i => $row) {
        $left = count($rows) - $i - 1;
        $longer = trim($text . ' ' . erp_stock_measure_sentence($row, 60));
        $more = ($left > 0) ? ' ' . lang(array('string' => 'And {var:1} more, listed on the Stock card.', 'vars' => (string) $left)) : '';

        if (mb_strlen($longer . $more) > $room) {
            break;
        }

        $text = $longer;
        $fits = $longer . $more;
    }

    return $fits ?? '';
}
