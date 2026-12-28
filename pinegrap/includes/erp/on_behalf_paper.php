<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the lines paid on the customer's behalf on the printed document.
 *
 * The invoice and the quote put these lines after the others, under the label
 * and with a subtotal of their own. Nothing else moves: the lines keep their
 * numbers and amounts, and the totals box adds up as it did. Loaded only for
 * a document that has such a line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');

// A group of up to this many lines is printed in one piece; a longer one may
// go over the page between two of its lines.
if (!defined('ERP_ON_BEHALF_TOGETHER')) {
    define('ERP_ON_BEHALF_TOGETHER', 8);
}

/**
 * The lines of a document as they are printed when some are marked: the
 * others in their order, then the marked ones in theirs. Of the marked ones
 * the first says so (on_behalf_first: the label goes above it), the last too
 * (on_behalf_last: the subtotal goes below it), and keep_next is set on each
 * the page must not end after: always the last, so the subtotal never stands
 * alone at the top of a page. Pure.
 *
 * @param array    $lines  The printed lines, in the order of $rows
 * @param array    $rows   Their stored rows (line_total, discount_amount, tax_total, on_behalf)
 * @param callable $money  Minor units as they are printed
 * @return array ['lines' => array, 'group' => array count, base, tax and total; empty without a marked line]
 */
function erp_on_behalf_paper($lines, $rows, $money)
{
    $lines = array_values((array) $lines);
    $own = array();
    $marked = array();
    $tax = 0;

    foreach (array_values((array) $rows) as $index => $row) {
        if (!isset($lines[$index])) {
            continue;
        }

        if (erp_on_behalf_marked($row)) {
            $marked[] = $lines[$index] + array('is_on_behalf' => true);
            $tax += (int) ($row['tax_total'] ?? 0);
        } else {
            $own[] = $lines[$index];
        }
    }

    $count = count($marked);

    if ($count === 0) {
        return array('lines' => $lines, 'group' => array());
    }

    $together = ($count <= ERP_ON_BEHALF_TOGETHER);

    foreach ($marked as $index => $line) {
        $last = ($index === $count - 1);

        $marked[$index]['on_behalf_first'] = ($index === 0);
        $marked[$index]['on_behalf_last'] = $last;
        $marked[$index]['keep_next'] = $together || $last;
    }

    $sums = erp_on_behalf_sums($rows);

    return array(
        'lines' => array_merge($own, $marked),
        'group' => array(
            'count' => $count,
            'base' => $money($sums['on_behalf']),
            'tax' => $money($tax),
            'total' => $money($sums['on_behalf'] + $tax),
        ),
    );
}

/**
 * What the marked lines of a stored invoice come to with their tax, as the
 * subtotal on its paper: null when it has none.
 *
 * @param int $invoice_id
 * @return int|null  Minor units
 */
function erp_on_behalf_invoice_total($invoice_id)
{
    if (((int) $invoice_id <= 0) || !erp_on_behalf_ready()) {
        return null;
    }

    $row = db_item("SELECT COUNT(*) AS marked, SUM(line_total - discount_amount + tax_total) AS total
        FROM erp_invoice_items WHERE invoice_id = '" . (int) $invoice_id . "' AND on_behalf = 1");

    return (is_array($row) && ((int) $row['marked'] > 0)) ? (int) $row['total'] : null;
}
