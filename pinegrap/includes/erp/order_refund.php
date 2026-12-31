<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - a card refund chosen by line and quantity.
 *
 * A refund typed as an amount has no lines: the return invoice that has to
 * follow it is then written by hand, and the two never quite agree - a
 * kurus of rounding here, a forgotten shipping line there. Chosen by line
 * and quantity, the amount is worked out by the same function that writes
 * the return invoice, so the card refund and the return are one figure.
 *
 * The lines are the invoice's when the order has one (less what has been
 * returned already), otherwise the order's own, built the way the invoice
 * would be.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * The lines a card refund can be chosen from.
 *
 * Shipping and the surcharge have no order_items row, so on the order's own
 * lines they carry the ids -1 and -2.
 *
 * left_out names the order_items rows the order did not charge
 * (erp_order_charged_items()), which no refund line stands for, so a caller
 * matching order lines to refund lines (pg_return_erp_line_map()) can pass
 * over them. On an invoice it is worked out from today's rows and gateway
 * setting: an invoice issued while such lines were still put on it may carry
 * them.
 *
 * @param int $order_id
 * @return array|null  ['source' => 'invoice'|'order', 'invoice_id' => int,
 *                      'invoice_number' => string, 'lines' => array,
 *                      'shared' => int the order, on an invoice of several orders alone,
 *                      'left_out' => int[] order_items ids,
 *                      'step' => int the smallest unit of the lines' currency in hundredths]
 *                     null when the order cannot be read
 */
function erp_order_refund_lines($order_id)
{
    $order_id = (int) $order_id;
    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' LIMIT 1");

    if (!is_array($order)) {
        return null;
    }

    $items = (array) db_items("SELECT order_items.*, " . pg_order_line_title_sql() . " AS short_description,
            products.tax_rate AS product_tax_rate, products.start AS product_start, products.selection_type AS product_selection_type
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE order_items.order_id = '" . $order_id . "' AND order_items.saved_for_later = 0
        ORDER BY order_items.id ASC");

    // Only what the order charged can be given back: a recurring line that
    // had not started yet took no money (erp_order_charged_items()).
    $charged = erp_order_charged_items($order, $items);
    $left_out = array_values(array_diff(array_map('intval', array_column($items, 'id')),
        array_map('intval', array_column($charged, 'id'))));

    $invoice = ((int) ($order['erp_invoice_id'] ?? 0) > 0)
        ? db_item("SELECT id, order_id, full_number, status, doc_type, currency FROM erp_invoices WHERE id = '" . (int) $order['erp_invoice_id'] . "' LIMIT 1")
        : null;

    // What earlier refunds by lines noted on their order_refunds rows
    // (erp_order_refund_lines_note()): the order's own lines, or an invoice's
    // under its id. Older rows carry no note.
    $notes = array();
    if (pg_schema_has('order_refunds', 'notes')) {
        $notes = array_column((array) db_items(
            "SELECT notes FROM order_refunds
            WHERE order_id = '" . $order_id . "' AND refund_type = 'refund'"), 'notes');
    }

    $built = erp_order_lines($order, $charged);
    $order_lines = erp_order_refund_order_lines($built['lines'], $charged);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
    $events = array_column(pg_return_event_lines(array_map(function ($item) { return array('id' => (int) $item['id']); }, $charged)), 'event', 'id');

    // The lines of every invoice of this order that a note names, so what was
    // refunded on an invoice since cancelled still counts on the order's line.
    $noted_invoices = array();
    foreach (erp_order_refund_noted_invoices($notes) as $noted_id) {
        $noted_invoices[$noted_id] = (array) db_items("SELECT i.id, i.product_id FROM erp_invoice_items i
            INNER JOIN erp_invoices d ON i.invoice_id = d.id
            WHERE i.invoice_id = '" . (int) $noted_id . "' AND " . erp_invoice_line_order_sql('i', 'd') . " = '" . $order_id . "'
            ORDER BY i.line_no ASC, i.id ASC");
    }

    if (is_array($invoice) && ((string) $invoice['doc_type'] === 'invoice') && !in_array((string) $invoice['status'], array('draft', 'cancelled'), true)) {
        // On an invoice of several orders, this one's lines alone.
        $invoice_lines = erp_invoice_order_lines($invoice, erp_returnable_lines((int) $invoice['id']), $order_id);
        $step = pg_currency_minor_step($invoice['currency']);

        return array(
            'source' => 'invoice',
            'invoice_id' => (int) $invoice['id'],
            'invoice_number' => (string) $invoice['full_number'],
            'shared' => erp_invoice_shares_order($invoice, $order_id) ? $order_id : 0,
            'lines' => erp_order_refund_lines_events(erp_order_refund_invoice_lines($invoice_lines,
                erp_order_refund_noted_lines($notes, $order_lines, $noted_invoices, (int) $invoice['id'], $invoice_lines), $step),
                $events, (array) erp_order_refund_align($invoice_lines, $order_lines)),
            'left_out' => $left_out,
            'step' => $step,
            'codes' => erp_line_product_codes($invoice_lines),
        );
    }

    $step = pg_order_money_step($order_id);

    // The pieces a customer return paid back leave no note of their lines, and
    // without an invoice no return invoice counts them either.
    $given = erp_order_refund_add_quantities(erp_order_refund_noted_lines($notes, $order_lines, $noted_invoices),
        pg_return_refunded_quantities($order_id, 0, true));

    return array('source' => 'order', 'invoice_id' => 0, 'invoice_number' => '',
        'lines' => erp_order_refund_lines_events(erp_order_refund_order_lines($built['lines'], $charged, $given, $step), $events),
        'left_out' => $left_out, 'step' => $step, 'codes' => erp_line_product_codes($order_lines));
}

/**
 * The invoices whose lines the notes name (lines@<invoice id>:). Pure.
 *
 * @param array $notes  order_refunds.notes values
 * @return int[]
 */
function erp_order_refund_noted_invoices(array $notes)
{
    $ids = array();

    foreach ($notes as $note) {
        if (preg_match_all('/(?:^|\s)lines@(\d+):/', (string) $note, $found)) {
            foreach ($found[1] as $id) {
                $ids[(int) $id] = (int) $id;
            }
        }
    }

    return array_values($ids);
}

/**
 * Refund lines with the event date the order line reserved, so that several
 * dates of one product can be told apart. A line whose description already
 * holds those words, as an invoice made from the order writes them
 * (erp_order_line_description()), gets none; one that says something else (the
 * event was moved since, or the text was typed by hand) keeps both. Pure.
 *
 * @param array      $lines  refund lines with id and description
 * @param array      $events order item id => the date in words
 * @param array|null $map    invoice line id => order line id
 *                           (erp_order_refund_align()); null when the lines
 *                           are the order's own
 * @return array the same lines, event ('' for none) added
 */
function erp_order_refund_lines_events(array $lines, array $events, $map = null)
{
    foreach ($lines as $key => $line) {
        $id = ($map === null) ? (int) $line['id'] : (int) ($map[(int) $line['id']] ?? 0);
        $event = (string) ($events[$id] ?? '');

        // Whole words only: "Room 1" is not named by "Room 12".
        $named = ($event !== '') && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($event, '/') . '(?![\p{L}\p{N}])/u', (string) ($line['description'] ?? ''));
        $lines[$key]['event'] = $named ? '' : $event;
    }

    return $lines;
}

/**
 * Which order line each line of an invoice stands for: an invoice made from
 * the order lists the goods in the order's line order and the charges after
 * them (erp_order_lines()), so the n-th invoice line is the n-th order line.
 * Each pair is checked by product; an invoice that does not line up (written
 * or changed by hand, or the order changed since) gives none. Pure.
 *
 * @param array $invoice_lines  id, product_id, in line order
 * @param array $order_lines    erp_order_refund_order_lines(): id, product_id
 * @return array|null  invoice line id => order line id
 */
function erp_order_refund_align(array $invoice_lines, array $order_lines)
{
    $invoice_lines = array_values($invoice_lines);
    $order_lines = array_values($order_lines);

    if (!$invoice_lines || (count($invoice_lines) !== count($order_lines))) {
        return null;
    }

    $map = array();

    foreach ($invoice_lines as $index => $line) {
        if ((int) $line['product_id'] !== (int) $order_lines[$index]['product_id']) {
            return null;
        }
        $map[(int) $line['id']] = (int) $order_lines[$index]['id'];
    }

    return $map;
}

/**
 * What the notes of an order's refunds by lines gave back, on the lines a
 * refund is chosen from now. The order's own lines ($invoice_id 0) or the
 * invoice's ($invoice_id with its $target_lines).
 *
 * Per order line, what was noted on the order's own lines and on every other
 * invoice of the order (one since cancelled: its notes are carried over by
 * erp_order_refund_align()) is added up: each is a refund of its own. On an
 * invoice that order-level count lands on the invoice line that stands for
 * the order line, beside what was noted on the invoice itself. A cancelled
 * invoice or a current one that does not line up with the order carries
 * nothing over. Pure.
 *
 * @param array $notes         order_refunds.notes values
 * @param array $order_lines   erp_order_refund_order_lines(): id, product_id
 * @param array $invoices      invoice id => its lines (id, product_id), for the invoices the notes name
 * @param int   $invoice_id    The invoice refunded from now; 0 for the order's own lines
 * @param array $target_lines  That invoice's lines (id, product_id)
 * @return array  line id => quantity
 */
function erp_order_refund_noted_lines(array $notes, array $order_lines, array $invoices, $invoice_id = 0, array $target_lines = array())
{
    $invoice_id = (int) $invoice_id;
    $order_noted = erp_order_refund_lines_noted($notes);

    foreach ($invoices as $noted_id => $lines) {
        if ((int) $noted_id === $invoice_id) {
            continue;
        }

        $map = erp_order_refund_align((array) $lines, $order_lines);

        if ($map === null) {
            continue;
        }

        foreach (erp_order_refund_lines_noted($notes, (int) $noted_id) as $line_id => $quantity) {
            if (isset($map[$line_id])) {
                $order_noted[$map[$line_id]] = (isset($order_noted[$map[$line_id]]) ? $order_noted[$map[$line_id]] : 0) + $quantity;
            }
        }
    }

    if ($invoice_id <= 0) {
        return $order_noted;
    }

    $noted = erp_order_refund_lines_noted($notes, $invoice_id);
    $map = erp_order_refund_align($target_lines, $order_lines);

    if ($map !== null) {
        foreach ($map as $line_id => $order_line_id) {
            if (isset($order_noted[$order_line_id])) {
                $noted[$line_id] = (isset($noted[$line_id]) ? $noted[$line_id] : 0) + $order_noted[$order_line_id];
            }
        }
    }

    return $noted;
}

/**
 * The note a refund by lines leaves on its order_refunds row: the refund line
 * ids and the quantities given back, so the next refund counts them as
 * returned. On an order without an invoice the ids are the order's
 * (order_items ids, -1 shipping, -2 surcharge): 'lines:12=1,-1=1'. On an
 * invoiced order they are the invoice's lines, noted under that invoice
 * ('lines@77:501=1'), so they are never taken for the order's own lines nor
 * for another invoice's; once that invoice is cancelled they are carried to
 * the order's lines (erp_order_refund_noted_lines()). Pure.
 *
 * @param array $quantities  refund line id => quantity (erp_order_refund_amount())
 * @param int   $invoice_id  The invoice the lines are of; 0 for the order's own
 * @return string  '' for none
 */
function erp_order_refund_lines_note(array $quantities, $invoice_id = 0)
{
    $parts = array();

    foreach ($quantities as $line_id => $quantity) {
        if ((float) $quantity > 0.00001) {
            $parts[] = (int) $line_id . '=' . erp_quantity_out($quantity);
        }
    }

    if (!$parts) {
        return '';
    }

    return (((int) $invoice_id > 0) ? 'lines@' . (int) $invoice_id . ':' : 'lines:') . implode(',', $parts);
}

/**
 * The quantities the notes of an order's refunds gave back per refund line
 * (erp_order_refund_lines_note()), summed: the order's own lines, or with
 * $invoice_id that invoice's. The reward points marker (points-lines:) is
 * neither. Pure.
 *
 * @param array $notes       order_refunds.notes values
 * @param int   $invoice_id  0 for the order's own lines
 * @return array  refund line id => quantity
 */
function erp_order_refund_lines_noted(array $notes, $invoice_id = 0)
{
    $returned = array();
    $marker = ((int) $invoice_id > 0) ? 'lines@' . (int) $invoice_id . ':' : 'lines:';

    foreach ($notes as $note) {
        if (!preg_match_all('/(?:^|\s)' . preg_quote($marker, '/') . '(-?\d+=\d+(?:\.\d+)?(?:,-?\d+=\d+(?:\.\d+)?)*)/', (string) $note, $found)) {
            continue;
        }

        foreach ($found[1] as $list) {
            foreach (explode(',', $list) as $pair) {
                list($line_id, $quantity) = explode('=', $pair, 2);
                $returned[(int) $line_id] = (isset($returned[(int) $line_id]) ? $returned[(int) $line_id] : 0) + (float) $quantity;
            }
        }
    }

    return $returned;
}

/**
 * An invoice's returnable lines (erp_returnable_lines()) with what refunds by
 * lines noted on them ($noted, erp_order_refund_lines_noted()). Per line the
 * larger of the two counts is what has been given back: in the usual flow the
 * refund and the return invoice that follows it name the same pieces, so they
 * are never added. A cancelled return no longer counts on the invoice; the
 * noted refund still does, as its money went to the card.
 *
 * Where the notes say more than the returns, the figures given back so far
 * are not known for the noted pieces: they are left out, so the rest is
 * worked out at the line's rate (as on an order's own lines). The limit: a
 * noted refund still without its return and a return written for other
 * pieces of the same line count as the larger of the two, not their sum.
 * In a currency without decimals they are worked out again from the count
 * (erp_order_refund_given()). Pure.
 *
 * @param array $lines  erp_returnable_lines()
 * @param array $noted  invoice line id => quantity
 * @param int   $step   the smallest unit of the invoice's currency in hundredths
 * @return array
 */
function erp_order_refund_invoice_lines($lines, $noted, $step = 1)
{
    foreach ((array) $lines as $index => $line) {
        $id = (int) $line['id'];

        if (!isset($noted[$id])) {
            continue;
        }

        $given = max(0, min((float) $line['quantity'], (float) $noted[$id]));

        if ($given <= (float) $line['returned_qty'] + 0.00001) {
            continue;
        }

        $line['returned_qty'] = $given;
        $line['remaining_qty'] = (float) $line['quantity'] - $given;
        unset($line['returned_line_total'], $line['returned_discount'], $line['returned_tax'], $line['returned_withholding'], $line['returned_tax2']);
        $lines[$index] = erp_order_refund_given($line, $step) + $line;
    }

    return $lines;
}

/**
 * What the pieces of a line given back before came to, in a currency without
 * decimals: a refund notes only how many it gave back, so the figures are
 * worked out again as one return of that many. The rest of the line is then
 * what is left of it, and two refunds of a line add up to the line to the
 * whole unit, where each rounded alone could be a yen apart. Empty in a
 * currency with decimals, whose rest is taxed at the line's rate. Pure.
 *
 * @param array $line  a line with its returned_qty
 * @param int   $step  the smallest unit of its currency in hundredths
 * @return array  the returned_* figures erp_return_build() reads
 */
function erp_order_refund_given($line, $step)
{
    $given = (float) $line['returned_qty'];

    if (((int) $step <= 1) || ($given <= 0.00001)) {
        return array();
    }

    $built = erp_return_build(array(array('returned_qty' => 0, 'remaining_qty' => (float) $line['quantity']) + $line), array((int) $line['id'] => $given), $step);

    if (empty($built['lines'])) {
        return array();
    }

    $piece = $built['lines'][0];

    return array(
        'returned_line_total' => $piece['line_total'],
        'returned_discount' => $piece['discount_amount'],
        'returned_tax' => $piece['tax_total'],
        'returned_tax2' => $piece['tax2_amount'],
        'returned_withholding' => $piece['withholding_amount'],
    );
}

/**
 * The order's built lines as erp_return_build() reads a parent's lines.
 *
 * Each line gets the id its quantity is posted under: the item lines keep the
 * id of their order_items row, in the order the lines were built from the
 * rows; the lines that have none (shipping, surcharge) come after them with
 * -1, -2, ... What earlier refunds by lines gave back ($returned, from their
 * notes) is returned_qty, and the rest remaining_qty; with nothing given back
 * each tax given back so far is 0.
 *
 * Those three zeros are what make the refund meet the order. A line's tax is
 * the order's figure: tied to the order's header by erp_order_lines(), or
 * split out of a gross charge (shipping), so it can sit a kurus from its rate
 * on its amount. With the taxes given back so far known, erp_return_build()
 * lets a line given back whole take exactly the line's tax and caps a piece
 * of it by that tax; without them it took every line's tax again, per rate
 * group of the return, and "Everything" came a kurus short or over the
 * amount collected - the card got one less, and the order, refunded a kurus
 * below its total, was never marked cancelled.
 *
 * A line given back in part before has no taxes noted: they are left out,
 * so its rest is taxed at its rate like any piece, never given the whole
 * line's tax as the piece that empties it. In a currency without decimals
 * they are worked out again (erp_order_refund_given()).
 *
 * @param array $built_lines  erp_order_lines()['lines']
 * @param array $items        The order_items rows the lines were built from, indexed from 0
 * @param array $returned     refund line id => quantity given back (erp_order_refund_lines_noted())
 * @param int   $step         The smallest unit of the order's currency in hundredths
 * @return array
 */
function erp_order_refund_order_lines($built_lines, $items, $returned = array(), $step = 1)
{
    $lines = array();
    $extra = -1;

    foreach ((array) $built_lines as $index => $line) {
        $line['id'] = isset($items[$index]) ? (int) $items[$index]['id'] : $extra--;
        $given = isset($returned[$line['id']]) ? max(0, min((float) $line['quantity'], (float) $returned[$line['id']])) : 0;
        $line['returned_qty'] = $given;
        $line['remaining_qty'] = (float) $line['quantity'] - $given;

        if ($given <= 0) {
            $line['returned_tax'] = 0;
            $line['returned_withholding'] = 0;
            $line['returned_tax2'] = 0;
        }

        $lines[] = erp_order_refund_given($line, $step) + $line;
    }

    return $lines;
}

/**
 * Two lists of quantities given back, added line by line. Pure.
 *
 * @param array $quantities  line id => quantity
 * @param array $more        line id => quantity
 * @return array  line id => quantity
 */
function erp_order_refund_add_quantities($quantities, $more)
{
    foreach ((array) $more as $line_id => $quantity) {
        $quantities[$line_id] = isset($quantities[$line_id]) ? $quantities[$line_id] + $quantity : $quantity;
    }

    return $quantities;
}

/**
 * What giving back a number of one line comes to, for every count that can
 * be chosen, so the screen can answer at once as the boxes change.
 *
 * Each line is worked out on its own by erp_return_build(): exact while it is
 * the only line chosen and the sale has no line below zero. With several
 * lines the taxes of the pieces given back in part are taken per group of the
 * return, and goods bring a credit line's share back with them
 * (erp_return_credit_quantities()), so the dialog takes the figures for the
 * whole choice from the server (erp_refund_preview). A credit line priced
 * alone keeps its own figure, below zero, although the return of it alone
 * is refused (erp_return_credit_refusal()).
 *
 * @param array $line  One line from erp_order_refund_lines()
 * @param int   $cap   Most counts to list; beyond it the screen scales
 * @param int   $step  The smallest unit of the line's currency in hundredths
 * @return array  count => kurus, from 1; a rest that is no whole number of
 *                pieces is listed last
 */
function erp_order_refund_line_prices($line, $cap = 200, $step = 1)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
    $prices = array();
    $remaining = (int) floor((float) $line['remaining_qty'] + 0.00001);

    for ($count = 1; ($count <= $remaining) && ($count <= $cap); $count++) {
        $built = erp_return_build(array($line), array((int) $line['id'] => $count), $step);
        // A credit line priced alone is a sale below zero, which the return
        // itself refuses; its piece still has its own figure to show.
        $prices[$count] = isset($built['totals']['grand_total']) ? (int) $built['totals']['grand_total'] : 0;
    }

    if (erp_order_refund_fraction($line)) {
        $rest = erp_quantity_out($line['remaining_qty']);
        $built = erp_return_build(array($line), array((int) $line['id'] => (float) $rest), $step);
        $prices[$rest] = isset($built['totals']['grand_total']) ? (int) $built['totals']['grand_total'] : 0;
    }

    return $prices;
}

/**
 * Whether what is left on a line is no whole number of pieces: a return
 * took back a part of a unit (0.38 kg of 2).
 *
 * @param array $line  One line from erp_order_refund_lines()
 * @return bool
 */
function erp_order_refund_fraction($line)
{
    $remaining = (float) $line['remaining_qty'];

    return ($remaining > 0.00001) && (abs($remaining - round($remaining)) >= 0.00005);
}

/**
 * A quantity the way a person writes it: 2, not 2.0000. The decimal mark is
 * a point whatever the language: for a note, a number box or a script. A
 * screen's text is erp_quantity_text().
 *
 * @param float|string $quantity
 * @return string
 */
function erp_quantity_out($quantity)
{
    $text = rtrim(rtrim(number_format((float) $quantity, 4, '.', ''), '0'), '.');
    return ($text === '' || $text === '-0') ? '0' : $text;
}

/**
 * The refund for the chosen quantities, and what each chosen line comes to
 * within it (its taxes are its share of the return's groups).
 *
 * @param array $source      from erp_order_refund_lines()
 * @param array $quantities  line id => count, as posted
 * @return array ['amount' => int kurus, 'quantities' => array, 'lines' => [line id => kurus],
 *                'is_full' => bool, 'error' => string]
 */
function erp_order_refund_amount($source, $quantities)
{
    $chosen = array();

    foreach ((array) $quantities as $line_id => $count) {
        $count = erp_quantity_in($count);
        if ($count > 0) {
            $chosen[(int) $line_id] = $count;
        }
    }

    $built = erp_return_build($source['lines'], $chosen, (int) ($source['step'] ?? 1));

    if ($built['error'] !== '') {
        return array('amount' => 0, 'quantities' => array(), 'lines' => array(), 'is_full' => false, 'error' => $built['error']);
    }

    $lines = array();

    foreach ($built['lines'] as $line) {
        $lines[(int) $line['parent_line_id']] = (int) $line['line_total'] - (int) $line['discount_amount']
            + (int) $line['tax_total'] - (int) $line['withholding_amount'];
    }

    return array(
        'amount' => (int) $built['totals']['grand_total'],
        'quantities' => $chosen,
        'lines' => $lines,
        'is_full' => (bool) $built['is_full'],
        'error' => '',
    );
}

/**
 * The refund of some lines after earlier ones, for a customer return: on an
 * order's own lines, what everything given back so far comes to with these
 * pieces and without them, so the returns of a line add up to the line to the
 * cent. An invoice's lines carry their earlier returns in figures already.
 * Pure.
 *
 * @param array $source      from erp_order_refund_lines()
 * @param array $quantities  line id => quantity
 * @return array  amount, quantities, error
 */
function erp_order_refund_rest($source, $quantities)
{
    $before = array();
    $whole = $source;

    foreach ($source['lines'] as $index => $line) {
        if ((float) $line['returned_qty'] <= 0.00001) {
            continue;
        }

        $before[(int) $line['id']] = (float) $line['returned_qty'];
        $whole['lines'][$index] = array('returned_qty' => 0, 'remaining_qty' => (float) $line['quantity'], 'returned_line_total' => 0,
            'returned_discount' => 0, 'returned_tax' => 0, 'returned_tax2' => 0, 'returned_withholding' => 0) + $line;
    }

    $now = erp_order_refund_amount($source, $quantities);

    if (($source['source'] !== 'order') || !$before || ($now['error'] !== '')) {
        return $now;
    }

    $earlier = erp_order_refund_amount($whole, $before);
    $all = erp_order_refund_amount($whole, erp_order_refund_add_quantities($before, $now['quantities']));

    if (($earlier['error'] !== '') || ($all['error'] !== '')) {
        return $now;
    }

    return array('amount' => max(0, $all['amount'] - $earlier['amount'])) + $now;
}

/**
 * What is left of the order's lines on its invoice, read afresh.
 *
 * @param array $source from erp_order_refund_lines(), an invoice's
 * @return array erp_returnable_lines() of this order
 */
function erp_order_refund_returnable($source)
{
    $lines = erp_returnable_lines((int) $source['invoice_id']);

    return empty($source['shared']) ? $lines : erp_invoice_order_lines(array('order_id' => 0), $lines, (int) $source['shared']);
}

/**
 * The pieces of an order given back that no return invoice carries yet.
 *
 * @param array|null $source from erp_order_refund_lines()
 * @param array|null $map    order item id => invoice line id (pg_return_erp_line_map())
 * @param array      $pieces order item id => quantity given back in all
 * @param array      $kept   pg_return_kept_pieces()
 * @return array|null invoice line id => quantity, units (without the sets of
 *                    which nothing came back), off (what the kept parts take
 *                    off); null when the lines are not known
 */
function erp_order_refund_open_pieces($source, $map, array $pieces, array $kept = array())
{
    if (!is_array($source) || ($source['source'] !== 'invoice') || ($map === null)) {
        return null;
    }

    $given = array_column($source['lines'], 'returned_qty', 'id');
    $wanted = array();

    foreach ($pieces as $item_id => $count) {
        if (!isset($map[$item_id])) {
            return null;
        }

        $wanted[(int) $map[$item_id]] = (float) $count;
    }

    $open = array();
    $items = array_flip($map);

    foreach (erp_order_refund_returnable($source) as $line) {
        $id = (int) $line['id'];
        // What a refund by lines noted counts as back too.
        $back = min((float) $line['quantity'], max($wanted[$id] ?? 0, (float) ($given[$id] ?? 0)));
        $count = $back - (float) $line['returned_qty'];

        if ($count > 0.00001) {
            $over = isset($items[$id], $kept[$items[$id]])
                ? pg_return_kept_over($kept[$items[$id]], (float) $line['returned_qty'], $count, (int) ($line['money_step'] ?? 1))
                : array('amount' => 0, 'whole' => 0);
            $open[$id] = array('quantity' => $count, 'units' => max(0, $count - $over['whole']), 'off' => $over['amount']);
        }
    }

    return $open;
}

/**
 * What pieces of an order come to on its issued invoice, with everything its
 * return invoices took off already. A piece a return invoice carries is not
 * counted again; shipping counts only where one gives it back.
 *
 * @param array|null $source from erp_order_refund_lines()
 * @param array|null $map    order item id => invoice line id (pg_return_erp_line_map())
 * @param array      $pieces order item id => quantity given back in all
 * @param array      $kept   pg_return_kept_pieces(): what the buyer kept of
 *                           returned sets, counted for the units no return
 *                           invoice carries yet
 * @return int|null  minor units; null when the lines are not known
 */
function erp_order_refund_value($source, $map, array $pieces, array $kept = array())
{
    $open = erp_order_refund_open_pieces($source, $map, $pieces, $kept);

    if ($open === null) {
        return null;
    }

    $rest = array_map(function ($line) { return $line['quantity']; }, $open);
    $off = array_sum(array_column($open, 'off'));
    $returned = empty($source['shared']) ? erp_invoice_returned_total((int) $source['invoice_id'])
        : erp_invoice_order_returned((int) $source['invoice_id'], (int) $source['shared']);

    if (!$rest) {
        return $returned;
    }

    $built = erp_order_refund_amount(array('lines' => erp_order_refund_returnable($source)) + $source, $rest);

    return ($built['error'] === '') ? $returned + max(0, (int) $built['amount'] - $off) : null;
}

/**
 * The body of the card refund dialog: the lines, a quantity box on each, and
 * the total as the boxes change - each line priced alone at once
 * (erp_order_refund_line_prices()), then the server's figures for the whole
 * choice (api.php, erp_refund_preview: erp_order_refund_amount(), what the
 * refund itself is worked out with), so what is shown is what is refunded.
 *
 * @param array $source         from erp_order_refund_lines()
 * @param int   $order_id
 * @param int   $refunded_cents  Refunded to the card so far
 * @param int   $remaining_cents Still on the card
 * @param string $currency_code  The currency the order was charged in, which
 *                               its lines, its invoice and the card are in;
 *                               '' for the home currency
 * @param bool  $till            A counter sale's money, given from the till and
 *                               recorded (order_refund_till.php): the sum is
 *                               the server's, and lines may come to 0
 * @return string  HTML; empty when no line is left to refund
 */
function erp_order_refund_dialog($source, $order_id, $refunded_cents, $remaining_cents, $currency_code = '', $till = false)
{
    $currency_code = ((string) $currency_code !== '') ? (string) $currency_code : (defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '');
    $money_out = function ($kurus) use ($currency_code) {
        return erp_money_out_currency($kurus, $currency_code);
    };

    $refund_lines = array_filter($source['lines'], function ($line) {
        return (float) $line['remaining_qty'] > 0.00001;
    });

    if (empty($refund_lines)) {
        return '';
    }

    $refund_rows = '';
    $refund_prices = array();
    foreach ($refund_lines as $refund_line) {
        $line_id = (int) $refund_line['id'];
        // A text box for a part of a unit: a number box drops the comma of
        // "0,62" in a browser of another language.
        $fraction = erp_order_refund_fraction($refund_line);
        $remaining = $fraction ? erp_quantity_out($refund_line['remaining_qty']) : (int) floor((float) $refund_line['remaining_qty'] + 0.00001);
        $refund_prices[$line_id] = erp_order_refund_line_prices($refund_line, 200, (int) ($source['step'] ?? 1));
        // Sizes of one product share their name: the code tells them apart.
        $code = (string) ($source['codes'][(int) ($refund_line['product_id'] ?? 0)] ?? '');
        $code_shown = erp_line_code_shown($code, $refund_line['description']);
        $refund_rows .= '
                                    <tr>
                                        <td class="text-break">' . h((string) $refund_line['description']) . erp_line_code_html($code, $refund_line['description']) . (((string) ($refund_line['event'] ?? '') !== '') ? '<div class="small fg-secondary">' . h((string) $refund_line['event']) . '</div>' : '') . '
                                            <div class="small fg-secondary sm:d-none">' . lang('Refundable') . ': ' . h(erp_quantity_text($refund_line['remaining_qty'])) . '</div>
                                            ' . (((float) $refund_line['returned_qty'] > 0) ? '<div class="small fg-secondary">' . lang(array('string' => '{var:1} of {var:2} already returned', 'vars' => array(h(erp_quantity_text($refund_line['returned_qty'])), h(erp_quantity_text($refund_line['quantity']))))) . '</div>' : '') . '
                                            ' . (((int) $refund_line['line_total'] < 0) ? '<div class="small fg-secondary">' . lang('Left empty or at 0, it comes back with the goods in proportion.') . '</div>' : '') . '
                                        </td>
                                        <td class="text-end text-nowrap d-none sm:d-table-cell">' . h(erp_quantity_text($refund_line['remaining_qty'])) . '</td>
                                        <td style="width:6.5rem"><input type="' . ($fraction ? 'text' : 'number') . '" class="form-control form-control-sm text-end" name="refund_qty[' . $line_id . ']" data-refund-line="' . $line_id . '"' . (((int) $refund_line['line_total'] < 0) ? ' data-refund-credit="1"' : '') . ' min="0" max="' . $remaining . '" step="' . ($fraction ? 'any' : '1') . '" value="0" inputmode="' . ($fraction ? 'decimal' : 'numeric') . '" aria-label="' . h(lang(array('string' => 'Quantity to refund: {var:1}', 'vars' => (string) $refund_line['description'] . (($code_shown !== '') ? ' (' . $code_shown . ')' : '') . (((string) ($refund_line['event'] ?? '') !== '') ? ' – ' . $refund_line['event'] : '')))) . '"></td>
                                        <td class="text-end text-nowrap" data-refund-line-total="' . $line_id . '">-</td>
                                    </tr>';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_stock.php');
    $refund_uncovered = 0;
    if ($source['source'] === 'invoice') {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_cover.php');
        $refund_uncovered = erp_order_refund_uncovered((int) $order_id, (int) $refunded_cents, erp_invoice_returned_total((int) $source['invoice_id']));
    }

    return '
                            <input type="hidden" name="refund_mode" value="lines">
                            <p class="small fg-secondary">' . ($till
                                ? lang('Choose what the buyer does not take. The amount is worked out from the lines. Goods that come back are recorded with Record a Return instead.')
                                : lang('Choose what came back. The amount is worked out from the lines, the same way the return invoice will be.')) . '</p>
                            ' . (($refund_uncovered > 0) ? '<div class="alert theme-warning small py-3">' . lang(array('string' => '{var:1} refunded earlier has no return invoice yet. Issue it before refunding more, so the same goods are not refunded twice.', 'vars' => h($money_out($refund_uncovered)))) . ' <a href="add_erp_return.php?invoice_id=' . (int) $source['invoice_id'] . '&back_order=' . (int) $order_id . '">' . lang('Issue the return invoice') . '</a></div>' : '') . '
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mt-0 mb-3">
                                    <thead><tr>
                                        <th>' . lang('Description') . '</th>
                                        <th class="text-end d-none sm:d-table-cell">' . lang('Refundable') . '</th>
                                        <th>' . lang('Quantity') . '</th>
                                        <th class="text-end">' . lang('Amount') . '</th>
                                    </tr></thead>
                                    <tbody>' . $refund_rows . '
                                    </tbody>
                                </table>
                            </div>
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                                <button type="button" class="btn btn-sm btn-outline theme-secondary" id="payment_refund_all">' . lang('Everything') . '</button>
                                <div class="fw-semibold">' . lang('Refund Amount') . ': <span id="payment_refund_total">' . h($money_out(0)) . '</span></div>
                            </div>
                            <div class="small fg-secondary mt-1">' . lang('max') . ': ' . h($money_out($remaining_cents)) . '</div>
                            <div class="small fg-emphasis-danger d-none" id="payment_refund_refused" role="alert"></div>
                            <div class="small fg-emphasis-warning d-none" id="payment_refund_capped"' . ($till ? ' aria-live="polite"></div>' : '>' . lang('The lines come to more than is left on the card (part was paid another way); the card refund stops at what is left.') . '</div>') . '
                            <ul class="list-unstyled small fg-secondary mt-3 mb-0 d-none text-break" id="payment_refund_back" aria-live="polite"></ul>
                            ' . pg_order_refund_stock_switch_html() . '
                            <p class="form-text fg-secondary mt-3">' . (($source['source'] === 'invoice')
                                ? lang(array('string' => 'After the refund, the return invoice against {var:1} opens with the same lines filled in; check it and save.', 'vars' => h($source['invoice_number'])))
                                : (($till && !(defined('ERP_ENABLED') && ERP_ENABLED)) ? ''
                                    : lang('The order has no invoice yet. Once it is invoiced, issue a return invoice for these lines from the order\'s document card.'))) . '</p>
                            <script>
                            (function () {
                                var prices = ' . json_encode($refund_prices, JSON_HEX_TAG | JSON_HEX_AMP) . ';
                                var max = ' . (int) $remaining_cents . ';
                                // Money given from the till: what is given for the
                                // choice, and why, is known to the server alone.
                                var till = ' . ($till ? 'true' : 'false') . ';
                                // The currency the order was charged in, as erp_money_out_currency() writes it.
                                var marks = ' . json_encode(erp_currency_marks($currency_code), JSON_HEX_TAG | JSON_HEX_AMP) . ';
                                // Separators of the panel language, as erp_money_out()
                                // writes the figures around them.
                                var separators = ' . json_encode(erp_number_separators(), JSON_HEX_TAG | JSON_HEX_AMP) . ';
                                var sign = ' . json_encode(pg_money_sign_pattern(), JSON_HEX_TAG | JSON_HEX_AMP) . ';
                                var money = function (kurus) {
                                    var parts = (Math.abs(kurus) / 100).toFixed(2).split(".");
                                    var figure = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, separators.thousands);
                                    if (marks.decimals !== 0 || kurus % 100 !== 0) {
                                        figure += separators.decimal + parts[1] + (marks.decimals === 3 ? "0" : "");
                                    }
                                    return pgMoneyPlaced(sign, figure, marks.symbol, marks.suffix, kurus < 0);
                                };
                                var line = function (id, count) {
                                    var list = prices[id] || {};
                                    if (count <= 0) { return 0; }
                                    if (list[count] !== undefined) { return list[count]; }
                                    var keys = Object.keys(list).map(Number);
                                    var top = keys.length ? Math.max.apply(null, keys) : 0;
                                    return top ? Math.round(list[top] / top * count) : 0;
                                };
                                var inputs = document.querySelectorAll("[data-refund-line]");
                                // Looked up when needed: this script runs inside the
                                // body of the dialog, before its footer and the button exist.
                                // The button that only records a refund that went out
                                // is held for no choice, not for a used gift card.
                                var button = function (value) {
                                    return document.querySelector("#payment-refund-modal [name=submit_payment_refund][value=" + value + "]");
                                };
                                var hold = function (held, recordHeld) {
                                    var submit = button("refund");
                                    var record = button("record");
                                    if (submit) { submit.disabled = held; }
                                    if (record) { record.disabled = (recordHeld === undefined) ? held : recordHeld; }
                                };
                                var orderId = ' . (int) $order_id . ';
                                var asked = 0;
                                var timer = null;
                                // A line below zero left at 0 still has an amount in
                                // the server\'s answer: the share that comes back with
                                // the goods.
                                var refused = document.getElementById("payment_refund_refused");
                                // What the lines take back from the buyer besides
                                // the money: a quiet line each, none for nothing.
                                var back = document.getElementById("payment_refund_back");
                                var takes = function (texts) {
                                    back.textContent = "";
                                    texts.forEach(function (text) {
                                        var item = back.appendChild(document.createElement("li"));
                                        item.className = "mb-1";
                                        item.textContent = text;
                                    });
                                    back.classList.toggle("d-none", !texts.length);
                                };
                                // The units that have not left: their switch, with what
                                // happens either way; none, no switch.
                                var stock = document.getElementById("payment_refund_stock");
                                var stockSwitch = document.getElementById("payment_refund_stock_switch");
                                var stockTexts = null;
                                var stockSays = function () {
                                    document.getElementById("payment_refund_stock_line").textContent = stockTexts ? (stockSwitch.checked ? stockTexts.on : stockTexts.off) : "";
                                };
                                var stocks = function (texts) {
                                    stockTexts = (texts && texts.units > 0) ? texts : null;
                                    stock.classList.toggle("d-none", !stockTexts);
                                    stock.querySelector("[name=put_stock_back_shown]").disabled = !stockTexts;
                                    stockSays();
                                };
                                stockSwitch.addEventListener("change", stockSays);
                                var chosen = function (counts) {
                                    return Object.keys(counts).some(function (id) { return counts[id] > 0; });
                                };
                                var show = function (total, amounts, counts, answer) {
                                    refused.classList.add("d-none");
                                    Object.keys(counts).forEach(function (id) {
                                        document.querySelector("[data-refund-line-total=\"" + id + "\"]").textContent = (counts[id] || amounts[id]) ? money(amounts[id] || 0) : "-";
                                    });
                                    var given = answer ? parseInt(answer.given, 10) || 0 : Math.min(total, max);
                                    var capped = document.getElementById("payment_refund_capped");
                                    document.getElementById("payment_refund_total").textContent = money(given);
                                    if (till) {
                                        capped.textContent = answer ? (answer.notes || []).join(" ") : "";
                                        capped.classList.toggle("d-none", !capped.textContent);
                                        hold(!answer || !chosen(counts));
                                        return;
                                    }
                                    capped.classList.toggle("d-none", total <= max);
                                    hold(total <= 0);
                                };
                                // Several lines given back in part take their taxes per
                                // group, so the whole is the server\'s figure, not the sum
                                // of the lines priced alone.
                                var ask = function (counts) {
                                    var number = ++asked;
                                    var quantities = {};
                                    Object.keys(counts).forEach(function (id) {
                                        if (counts[id] > 0) { quantities[id] = counts[id]; }
                                    });
                                    if (!Object.keys(quantities).length) { takes([]); stocks(null); }
                                    if (!Object.keys(quantities).length || !window.fetch) { return; }
                                    window.pgTokenFetch({action: "erp_refund_preview", order_id: orderId, quantities: quantities, recordable: button("record") ? 1 : 0, till: till ? 1 : 0}).then(function (answer) {
                                        if ((number !== asked) || !answer) { return; }
                                        // A choice the refund itself would refuse (a credit
                                        // line out of step with its goods) says why here and
                                        // holds the button, rather than after the press.
                                        if ((answer.status === "error") && answer.message) {
                                            refused.textContent = answer.message;
                                            refused.classList.remove("d-none");
                                            document.getElementById("payment_refund_capped").classList.add("d-none");
                                            takes([]);
                                            stocks(null);
                                            hold(true);
                                            return;
                                        }
                                        if ((answer.status !== "success") || !answer.data) { return; }
                                        show(parseInt(answer.data.amount, 10) || 0, answer.data.lines || {}, counts, till ? answer.data : null);
                                        takes(answer.data.back || []);
                                        stocks(answer.data.stock);
                                        if (answer.data.refusal) {
                                            refused.textContent = answer.data.refusal;
                                            refused.classList.remove("d-none");
                                            hold(true, false);
                                        }
                                    }).catch(function () {
                                        // No answer: the save works the sum out itself.
                                        if (till && (number === asked)) { hold(false); }
                                    });
                                };
                                var refresh = function () {
                                    var total = 0;
                                    var amounts = {};
                                    var counts = {};
                                    inputs.forEach(function (input) {
                                        var id = input.getAttribute("data-refund-line");
                                        var count = Math.max(0, Math.min(parseFloat((input.value || "0").replace(",", ".")) || 0, parseFloat(input.max)));
                                        // Whole pieces, unless a part of one is left on the line.
                                        if (input.step === "1") { count = Math.floor(count); }
                                        counts[id] = count;
                                        amounts[id] = line(id, count);
                                        total += amounts[id];
                                    });
                                    show(total, amounts, counts);
                                    window.clearTimeout(timer);
                                    timer = window.setTimeout(function () { ask(counts); }, 200);
                                };
                                inputs.forEach(function (input) { input.addEventListener("input", refresh); });
                                document.getElementById("payment_refund_all").addEventListener("click", function () {
                                    // A credit row stays at 0: the server brings the credit
                                    // back whole with the last of the goods, where a
                                    // whole-number count of it could be out of step.
                                    inputs.forEach(function (input) { input.value = input.hasAttribute("data-refund-credit") ? 0 : input.max; });
                                    refresh();
                                });
                                refresh();
                                // Once the footer is there, so nothing chosen holds the button.
                                if (document.readyState === "loading") {
                                    document.addEventListener("DOMContentLoaded", refresh);
                                }
                            })();
                            </script>';
}

/** Refunds a session keeps the quantities of, for their return invoices. */
if (!defined('ERP_RETURN_HAND_OFFS_KEPT')) {
    define('ERP_RETURN_HAND_OFFS_KEPT', 20);
}

/**
 * Keep the quantities a refund gave back for the return invoice screen
 * (add_erp_return.php?refund=<key>).
 *
 * In the address, a quantity per line passed what a server takes after a few
 * hundred lines, and max_input_vars dropped the last ones. The session keeps
 * them past the first reading, so a reload or Back shows them again.
 *
 * @param int   $invoice_id
 * @param array $quantities  invoice line id => quantity
 * @param int   $return_id   the order's return that was refunded, 0 for a refund by lines
 * @return string  The key
 */
function erp_return_hand_off_keep($invoice_id, $quantities, $return_id = 0)
{
    $kept = $_SESSION['software']['erp_return_hand_offs'] ?? array();
    $kept = is_array($kept) ? $kept : array();
    // A letter first: a key of digits alone would become a number in the
    // array and be renumbered by array_slice().
    $key = 'r' . bin2hex(random_bytes(8));
    $kept[$key] = array('invoice_id' => (int) $invoice_id, 'quantities' => (array) $quantities, 'return_id' => (int) $return_id);

    $_SESSION['software']['erp_return_hand_offs'] = array_slice($kept, -ERP_RETURN_HAND_OFFS_KEPT);

    return $key;
}

/**
 * The quantities erp_return_hand_off_keep() kept under a key.
 *
 * @param int   $invoice_id
 * @param mixed $key  As it came with the request
 * @return array|null  null when this session holds none for this invoice
 */
function erp_return_hand_off_read($invoice_id, $key)
{
    $kept = is_string($key) ? ($_SESSION['software']['erp_return_hand_offs'][$key] ?? null) : null;

    return (is_array($kept) && ((int) $kept['invoice_id'] === (int) $invoice_id)) ? $kept['quantities'] : null;
}

/**
 * The return whose refund a key's quantities are of.
 *
 * @param int   $invoice_id
 * @param mixed $key  As it came with the request
 * @return int|null  0: a refund by lines, of no return; null when this
 *                   session holds none for this invoice
 */
function erp_return_hand_off_return($invoice_id, $key)
{
    return (erp_return_hand_off_read($invoice_id, $key) === null) ? null
        : ($_SESSION['software']['erp_return_hand_offs'][$key]['return_id'] ?? null);
}
