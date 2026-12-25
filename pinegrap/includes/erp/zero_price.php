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
 * their own functions and ask nothing. A line whose price is typed and whose
 * discount takes all of it is not one either.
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
 * The lines whose unit price is 0, by their number on the document.
 *
 * @param array $lines  Document lines in their order: unit_price, description, product_id
 * @return array  line number => ['description' => string, 'product_id' => int]
 */
function erp_zero_price_lines($lines)
{
    $found = array();

    foreach (array_values((array) $lines) as $index => $line) {
        if ((int) ($line['unit_price'] ?? 0) === 0) {
            $found[$index + 1] = array(
                'description' => trim((string) ($line['description'] ?? '')),
                'product_id' => (int) ($line['product_id'] ?? 0),
            );
        }
    }

    return $found;
}

/**
 * The sentence that names the lines at 0.00, or '' when there are none.
 *
 * @param array  $zero_lines  erp_zero_price_lines()
 * @param array  $priced      Ids of the products that have a price in $base
 * @param string $currency    The document's currency
 * @param string $base        The currency product prices are kept in
 * @return string  Plain text
 */
function erp_zero_price_text($zero_lines, $priced, $currency, $base)
{
    if (empty($zero_lines)) {
        return '';
    }

    $named = array();

    foreach (array_slice($zero_lines, 0, ERP_ZERO_PRICE_NAMED, true) as $number => $line) {
        $description = $line['description'];

        if (mb_strlen($description) > 60) {
            $description = rtrim(mb_substr($description, 0, 59)) . '…';
        }

        $named[] = (($currency !== $base) && in_array($line['product_id'], $priced, true))
            ? lang(array('string' => 'line {var:1} "{var:2}" (its product is priced in {var:3})', 'vars' => array($number, $description, $base)))
            : lang(array('string' => 'line {var:1} "{var:2}"', 'vars' => array($number, $description)));
    }

    $more = count($zero_lines) - count($named);

    if ($more > 0) {
        $named[] = lang(array('string' => 'and {var:1} more', 'vars' => $more));
    }

    return lang(array(
        'string' => 'The unit price is {var:1} on: {var:2}.',
        'vars' => array(erp_money_out_currency(0, $currency), implode(', ', $named)),
    ));
}

/**
 * Why a document is not issued before its lines at 0.00 were seen, or ''.
 *
 * A sale's product counts as priced by its list price, a purchase's by the
 * last cost: both are home currency figures, which the line editor leaves out
 * of a document in another currency.
 *
 * @param array  $lines      Document lines: unit_price, description, product_id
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
                if ((int) (erp_stock_cost($id)['last_cost'] ?? 0) > 0) {
                    $priced[] = (int) $id;
                }
            }
        } elseif ($ids) {
            foreach ((array) db_items("SELECT id FROM products WHERE price > 0 AND id IN (" . implode(',', array_map('intval', $ids)) . ")") as $row) {
                $priced[] = (int) $row['id'];
            }
        }
    }

    return erp_zero_price_text($zero_lines, $priced, $currency, $base);
}

/**
 * The question on the screen a refused issue comes back to. The script asks
 * it in the panel's dialog as the page opens; a yes presses the button named
 * by $press again with zero_price_ok, a no leaves the page as it was sent.
 *
 * @param string $question  The refusal; '' prints nothing
 * @param string $press     Selector of the button that was pressed
 * @param string $title
 * @param string $yes       Label of the button that goes on
 * @return string  HTML
 */
function erp_zero_price_ask($question, $press, $title, $yes)
{
    if ((string) $question === '') {
        return '';
    }

    return '<div hidden data-erp-zero-price="' . h($press) . '" data-title="' . h($title) . '" data-message="' . h($question) . '" data-yes="' . h($yes) . '" data-no="' . h(lang('Go Back')) . '"></div>
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/erp_zero_price.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/erp_zero_price.js') . '"></script>';
}
