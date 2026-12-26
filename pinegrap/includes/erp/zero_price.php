<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the question an invoice with a line at 0.00 is issued with.
 *
 * A product picked for an invoice in another currency gets an empty price,
 * and an empty price is stored as 0: once the draft is saved nothing tells it
 * from a part given free. So the issue names such lines and is refused until
 * the caller says that they were seen (erp_invoice_issue()). Starting a repeat
 * that issues on its own asks the same, as nobody is there when it runs.
 *
 * An invoice the store builds from an order, and a return, are written by
 * their own functions and ask nothing. A line that comes to an amount which
 * its discount takes whole is not one either.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

// Lines named in the question; the rest are counted.
define('ERP_ZERO_PRICE_NAMED', 5);

/**
 * The lines that come to 0 before any discount. Their stored total decides,
 * not the unit price: a small price times a small quantity rounds to 0 too.
 *
 * @param array $lines  Document lines in their order: line_total, unit_price, description, product_id
 * @return array  Each: ['description' => string, 'product_id' => int (0 when the line has a price)]
 */
function erp_zero_price_lines($lines)
{
    $found = array();

    foreach ((array) $lines as $line) {
        if ((int) $line['line_total'] === 0) {
            $found[] = array(
                'description' => trim((string) ($line['description'] ?? '')),
                'product_id' => (erp_price_exact($line, 'unit_price') === '0') ? (int) ($line['product_id'] ?? 0) : 0,
            );
        }
    }

    return $found;
}

/**
 * The lines at 0.00 by name. No line number: the document leaves out the
 * empty rows of the form, so its numbers are not the rows on the screen.
 *
 * @param array  $zero_lines  erp_zero_price_lines()
 * @param array  $priced      Ids of the products that have a price in $base
 * @param string $base        The currency product prices are kept in
 * @return string  Plain text
 */
function erp_zero_price_names($zero_lines, $priced = array(), $base = '')
{
    $named = array();

    foreach (array_slice($zero_lines, 0, ERP_ZERO_PRICE_NAMED) as $line) {
        $description = $line['description'];

        if (mb_strlen($description) > 60) {
            $description = rtrim(mb_substr($description, 0, 59)) . '…';
        }

        $named[] = in_array($line['product_id'], $priced, true)
            ? lang(array('string' => '"{var:1}" (its product is priced in {var:2})', 'vars' => array($description, $base)))
            : '"' . $description . '"';
    }

    $more = count($zero_lines) - count($named);

    if ($more > 0) {
        $named[] = lang(array('string' => 'and {var:1} more', 'vars' => $more));
    }

    return implode(', ', $named);
}

/**
 * Why a document is not issued before its lines at 0.00 were seen, or ''.
 *
 * A sale's product counts as priced by its list price, a purchase's by the
 * last cost: both are home currency figures, which the line editor leaves out
 * of a document in another currency.
 *
 * @param array  $lines      Document lines: line_total, unit_price, description, product_id
 * @param string $currency
 * @param string $direction  sales | purchase
 * @return string  Plain text
 */
function erp_zero_price_refusal($lines, $currency, $direction)
{
    $zero_lines = erp_zero_price_lines($lines);

    if (empty($zero_lines)) {
        return '';
    }

    $base = erp_base_currency();
    $currency = strtoupper(trim((string) $currency));
    $priced = array();

    if ($currency !== $base) {
        $ids = array_filter(array_unique(array_column($zero_lines, 'product_id')));

        if ($direction === 'purchase') {
            foreach ($ids as $id) {
                if ((float) erp_price_exact(erp_stock_cost($id), 'last_cost') > 0) {
                    $priced[] = (int) $id;
                }
            }
        } elseif ($ids) {
            foreach ((array) db_items("SELECT id FROM products WHERE price > 0 AND id IN (" . implode(',', array_map('intval', $ids)) . ")") as $row) {
                $priced[] = (int) $row['id'];
            }
        }
    }

    return lang(array(
        'string' => 'These lines come to {var:1}: {var:2}.',
        'vars' => array(erp_money_out_currency(0, $currency), erp_zero_price_names($zero_lines, $priced, $base)),
    ));
}

/**
 * The question on the screen a refused issue comes back to: a box to tick
 * beside the button that was pressed, printed inside its form. The script
 * puts the panel's dialog in its place, and a yes there ticks the box and
 * presses the button again; without the script the box does the same.
 *
 * @param string $question  The refusal; '' prints nothing
 * @param string $press     Selector of the button that was pressed
 * @param string $title
 * @param string $yes       Label of the answer that goes on
 * @return string  HTML
 */
function erp_zero_price_ask($question, $press, $title, $yes)
{
    if ((string) $question === '') {
        return '';
    }

    return '<div class="text-start mb-5" data-erp-zero-price="' . h($press) . '" data-title="' . h($title) . '" data-message="' . h($question) . '" data-yes="' . h($yes) . '" data-no="' . h(lang('Go Back')) . '">
        <div class="alert theme-warning mb-3">' . h($question) . '</div>
        <label class="d-inline-flex align-items-center gap-3"><input type="checkbox" class="check" name="zero_price_ok" value="1" /> ' . h($yes) . '</label>
    </div>
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/erp_zero_price.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/erp_zero_price.js') . '"></script>';
}
