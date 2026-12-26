<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what a stock count's differences are worth at the products' average
 * cost, for the count's screen and the goods lost in Profit and loss.
 * Information only: a count writes no entry, so nothing here is stored or
 * booked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');

/**
 * The value of a line's difference, signed as the difference is, in the
 * currency's smallest unit so the lines add up to the totals shown. The
 * stock screen's formula. Pure.
 *
 * @param array|null $cost     erp_stock_cost()
 * @param int        $diff     pieces missing (below 0) or more
 * @param string     $currency the books' currency code
 * @return int|null  base minor units; null for a product without a cost
 */
function erp_stock_count_value($cost, $diff, $currency)
{
    $average = is_array($cost) ? erp_price_exact($cost, 'avg_cost') : '0';

    if (erp_price_millionths($average) <= 0) {
        return null;
    }

    return (int) pg_round_to_step((int) erp_price_line_total($average, (int) $diff), pg_currency_minor_step($currency));
}

/**
 * The average costs of a count's products in one read, for a caller that
 * goes over every line (erp_stock_cost() reads one product at a time). A
 * product whose count is a supplier's has none here: the pieces that miss
 * from it are no loss of the shop's.
 *
 * @param int $count_id
 * @return array product id => row with the columns of avg_cost, as erp_stock_cost() gives it
 */
function erp_stock_count_costs($count_id)
{
    $costs = array();

    if (!erp_stock_ready()) {
        return $costs;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_supplier_held.php');

    foreach ((array) db_items("SELECT c.product_id, " . pg_stock_cost_columns('avg_cost', 'c') . "
        FROM erp_stock_count_items i
        INNER JOIN erp_product_costs c ON c.product_id = i.product_id
        WHERE i.count_id = '" . (int) $count_id . "' AND NOT " . pg_stock_supplier_held_where('c.product_id')) as $row) {
        $costs[(int) $row['product_id']] = $row;
    }

    return $costs;
}

/**
 * The totals of the lines that have a difference. Pure.
 *
 * @param array $lines rows of diff (int), value (erp_stock_count_value())
 * @return array missing (0 or below), more (0 or above), net, uncosted
 *               (products with a difference and no cost)
 */
function erp_stock_count_value_totals(array $lines)
{
    $totals = array('missing' => 0, 'more' => 0, 'net' => 0, 'uncosted' => 0);

    foreach ($lines as $line) {
        if ((int) $line['diff'] === 0) {
            continue;
        }

        if ($line['value'] === null) {
            $totals['uncosted']++;
            continue;
        }

        $totals[((int) $line['diff'] < 0) ? 'missing' : 'more'] += (int) $line['value'];
        $totals['net'] += (int) $line['value'];
    }

    return $totals;
}

/**
 * The totals of an applied count, line by line as its screen and the API
 * draw it: the changes of the lines, those of products deleted since too.
 *
 * @param array $count erp_stock_counts row: id, applied_at
 * @return array erp_stock_count_value_totals()
 */
function erp_stock_count_applied_totals(array $count)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_screen.php');

    $count_id = (int) $count['id'];
    $items = erp_stock_count_items($count_id);
    $bundles = pg_bundle_ids_among(array_column($items, 'product_id'));
    $moved = erp_stock_count_moved($count);
    $costs = erp_stock_count_costs($count_id);
    $lines = array();

    foreach ($items as $item) {
        $product_id = (int) $item['product_id'];
        $lines[$product_id] = erp_stock_count_line_change($item, true, isset($bundles[$product_id]), $moved)['diff'];
    }

    foreach (erp_stock_count_gone_items($count_id) as $item) {
        $lines[(int) $item['product_id']] = erp_stock_count_gone_row($item, 'applied', $moved)['diff'];
    }

    foreach ($lines as $product_id => $diff) {
        $lines[$product_id] = array('diff' => $diff, 'value' => erp_stock_count_value($costs[$product_id] ?? null, $diff, BASE_CURRENCY_CODE));
    }

    return erp_stock_count_value_totals($lines);
}

/**
 * A value with a currency's marks and its own number of decimals, a plus
 * before what is more. Pure.
 *
 * @param int   $value    base minor units
 * @param array $marks    erp_currency_marks()
 * @param int   $decimals pg_currency_decimals()
 * @return string
 */
function erp_stock_count_value_format($value, array $marks, $decimals)
{
    $value = (int) $value;
    $separators = erp_number_separators();

    return pg_money_placed(number_format(abs($value) / 100, (int) $decimals, $separators['decimal'], $separators['thousands']),
        $marks['symbol'], $marks['suffix'], ($value > 0) ? '+' : (($value < 0) ? '-' : ''));
}

/**
 * A value as the screen writes it, in the books' currency. Plain text, for
 * callers to escape.
 *
 * @param int $value base minor units
 * @return string
 */
function erp_stock_count_value_text($value)
{
    return erp_stock_count_value_format($value, erp_currency_marks(BASE_CURRENCY_CODE), pg_currency_written_decimals(BASE_CURRENCY_CODE));
}

/**
 * The cell of a line's value: a dash without a cost or a difference.
 *
 * @param int      $diff
 * @param int|null $value erp_stock_count_value()
 * @return string  HTML
 */
function erp_stock_count_value_cell($diff, $value)
{
    return '<td class="text-end text-nowrap" data-sort="' . (int) $value . '">'
        . ((((int) $diff === 0) || ($value === null)) ? '&ndash;' : h(erp_stock_count_value_text($value))) . '</td>';
}

/**
 * What the figures are worked out at, and the products left out of them.
 *
 * @param array $totals  erp_stock_count_value_totals()
 * @param bool  $applied the count was applied
 * @return string  plain text
 */
function erp_stock_count_value_note(array $totals, $applied)
{
    $today = prepare_form_data_for_output(date('Y-m-d'), 'date');
    $text = $applied
        ? lang(array('string' => 'Worked out at the average cost of today, {var:1}, not of the day the count was applied. Nothing is booked.', 'vars' => array($today)))
        : lang(array('string' => 'Worked out at the average cost of today, {var:1}. Nothing is booked.', 'vars' => array($today)));

    return $text . (((int) $totals['uncosted'] > 0)
        ? ' ' . lang(array('string' => '{var:1} product(s) with a difference have no cost and are not in these figures.', 'vars' => array(erp_quantity_text((int) $totals['uncosted']))))
        : '');
}

/**
 * The Summary card's rows of the totals, in its <dl>.
 *
 * @param array $totals  erp_stock_count_value_totals()
 * @param bool  $applied the count was applied
 * @param bool  $any     a line has a difference
 * @return string  HTML, '' without a difference
 */
function erp_stock_count_value_summary(array $totals, $applied, $any)
{
    if (!$any) {
        return '';
    }

    $row = function ($label, $value, $class, $note = '') {
        return '<div class="d-flex justify-content-between gap-3 pt-2' . (($note === '') ? ' pb-2 border-bottom' : '') . '">
                                <dt class="fw-normal">' . h($label) . '</dt>
                                <dd class="mb-0 text-end text-nowrap ' . $class . '">' . h(erp_stock_count_value_text($value)) . '</dd>
                            </div>' . (($note !== '') ? '<div class="form-text mt-1 pb-2 border-bottom">' . h($note) . '</div>' : '');
    };

    return $row(lang('Value of missing pieces'), $totals['missing'], ((int) $totals['missing'] < 0) ? 'fg-danger' : '')
        . $row(lang('Value of extra pieces'), $totals['more'], ((int) $totals['more'] > 0) ? 'fg-success' : '')
        . $row(lang('Net value of the difference'), $totals['net'], 'fw-bold', erp_stock_count_value_note($totals, $applied));
}
