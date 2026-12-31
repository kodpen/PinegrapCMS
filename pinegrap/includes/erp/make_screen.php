<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The screens of a make: the form of a new one (add_erp_make.php) with its two
 * lists of products and its result, and one make (erp_make.php). The rules are
 * in includes/erp/makes.php.
 *
 * Loaded where it is needed (require_once), not by the ERP bootstrap.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

/**
 * What the cost can be shared by.
 *
 * @return array  share_by of erp_makes => label
 */
function erp_make_share_labels()
{
    return array('weight' => lang('Weight'), 'quantity' => lang('Quantity'));
}

/**
 * One line of the form as a display row. A stored quantity, a number, is
 * written with the decimal mark the box is read with.
 *
 * @param mixed     $source  a posted row, or an item of erp_make()
 * @param bool|null $comma   erp_decimal_comma() when null
 * @return array  product_id, product_name, quantity
 */
function erp_make_form_line($source, $comma = null)
{
    $source = pg_request_row_values($source);
    $quantity = $source['quantity'] ?? '';

    if (is_int($quantity) || is_float($quantity)) {
        $quantity = str_replace('.', ($comma ?? erp_decimal_comma()) ? ',' : '.', erp_quantity_out($quantity));
    }

    return array(
        'product_id' => max(0, (int) ($source['product_id'] ?? 0)),
        'product_name' => trim((string) ($source['product_name'] ?? '')),
        'quantity' => trim((string) $quantity),
    );
}

/**
 * The rows of one list: what was typed when the form came back refused, else
 * the rows given, else one empty row.
 *
 * @param mixed $typed
 * @param array $given
 * @return array
 */
function erp_make_form_lines($typed, array $given = array())
{
    $rows = array();

    foreach (array_slice(array_values((is_array($typed) && $typed) ? $typed : $given), 0, ERP_MAKE_MAX_LINES) as $row) {
        $rows[] = erp_make_form_line($row);
    }

    return $rows ? $rows : array(erp_make_form_line(array()));
}

/**
 * The lines as erp_make_check() takes them. Pure.
 *
 * A product typed but not picked from the list has no quantity to refuse it
 * by when that is empty too; the row would be dropped as an empty one.
 *
 * @param mixed $typed
 * @param bool  $unpicked  whether a name alone counts as a row: when it is
 *                         saved, not while it is being typed
 * @return array  list of array(product_id, quantity)
 */
function erp_make_form_input_lines($typed, $unpicked)
{
    $lines = array();

    foreach (is_array($typed) ? array_values($typed) : array() as $row) {
        $line = erp_make_form_line($row);

        if ($unpicked && ($line['product_id'] === 0) && ($line['product_name'] !== '') && ($line['quantity'] === '')) {
            $line['quantity'] = '?';
        }

        $lines[] = array('product_id' => $line['product_id'], 'quantity' => $line['quantity']);
    }

    return $lines;
}

/**
 * The posted form as erp_make_check() takes it.
 *
 * @param array $post
 * @param bool  $saving  erp_make_form_input_lines()
 * @return array  make_date is as typed when it is no date, which the check refuses
 */
function erp_make_form_input(array $post, $saving)
{
    $date = is_scalar($post['make_date'] ?? null) ? trim((string) $post['make_date']) : '';

    return array(
        'make_date' => (($date !== '') && validate_date($date)) ? prepare_form_data_for_input($date, 'date') : (($date === '') ? '' : '?'),
        'share_by' => is_scalar($post['share_by'] ?? null) ? (string) $post['share_by'] : '',
        'note' => is_scalar($post['note'] ?? null) ? (string) $post['note'] : '',
        'out' => erp_make_form_input_lines($post['out'] ?? null, $saving),
        'in' => erp_make_form_input_lines($post['in'] ?? null, $saving),
    );
}

/**
 * Whether the server took only the first part of the posted form: PHP stops
 * at max_input_vars, and the mark drawn behind both lists is missing. Pure.
 *
 * @param array $post
 * @return bool
 */
function erp_make_form_cut(array $post)
{
    return !isset($post['lines_end']);
}

/**
 * The name of the box a refusal is shown on, '' when it is about no box: a
 * product's quantity, or the first row without a picked product. Pure.
 *
 * @param array  $input       erp_make_form_input()
 * @param string $field       of erp_make_check()
 * @param int    $product_id  of erp_make_check()
 * @return string
 */
function erp_make_form_refused_box(array $input, $field, $product_id)
{
    if (!in_array($field, array('out', 'in'), true)) {
        return in_array($field, array('make_date', 'share_by'), true) ? $field : '';
    }

    $box = '';

    // A product entered twice is marked where it is entered again.
    foreach ($input[$field] as $index => $line) {
        if (((int) $line['product_id'] === (int) $product_id) && (($product_id > 0) || (trim((string) $line['quantity']) !== ''))) {
            $box = $field . '[' . $index . '][' . (($product_id > 0) ? 'quantity' : 'product_name') . ']';

            if ((int) $product_id === 0) {
                break;
            }
        }
    }

    return $box;
}

/**
 * The codes of the products a list starts with.
 *
 * @param int[] $ids
 * @return array  product id => code
 */
function erp_make_form_codes(array $ids)
{
    $ids = array_unique(array_filter(array_map('intval', $ids)));

    return $ids ? array_column((array) db_items("SELECT id, name FROM products WHERE id IN (" . implode(',', $ids) . ")"), 'name', 'id') : array();
}

/**
 * One line. The same markup serves the rows and the <template> that
 * erp_invoice_editor.js clones.
 *
 * @param liveform   $liveform
 * @param string     $side   'out' or 'in'
 * @param int|string $index
 * @param array      $line   erp_make_form_line(), with product_code when the
 *                           row has a product: the editor writes it below
 * @return string
 */
function erp_make_form_line_row($liveform, $side, $index, array $line)
{
    $name = $side . '[' . $index . ']';
    $id = 'make_' . $side . '_' . $index;

    return '
                        <tr class="erp-line" data-erp-line' . ((($line['product_code'] ?? '') !== '') ? ' data-erp-sku="' . h((string) $line['product_code']) . '"' : '') . '>
                            <td class="position-relative align-top">
                                <input type="hidden" name="' . $name . '[product_id]" value="' . (int) $line['product_id'] . '" data-erp-product-id />
                                ' . $liveform->output_field(array(
                                    'type' => 'text', 'id' => $id . '_product', 'name' => $name . '[product_name]', 'value' => $line['product_name'],
                                    'class' => 'form-control erp-product-search', 'maxlength' => '100', 'autocomplete' => 'off',
                                    'placeholder' => lang('Search products'), 'aria-label' => lang('Product'))) . '
                                <div class="menu shadow-sm" id="' . $id . '_results" data-erp-product-results></div>
                                <div class="form-text small mt-1" data-erp-product-hint></div>
                            </td>
                            <td class="align-top">' . $liveform->output_field(array(
                                'type' => 'text', 'id' => $id . '_quantity', 'name' => $name . '[quantity]', 'value' => $line['quantity'],
                                'class' => 'form-control text-end', 'maxlength' => '12', 'inputmode' => 'decimal', 'autocomplete' => 'off',
                                'aria-label' => lang('Quantity'))) . '</td>
                            <td class="align-top text-end">
                                <button type="button" class="pg-icon-button no-submit" data-erp-remove-line title="' . h(lang('Remove line')) . '" aria-label="' . h(lang('Remove line')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                            </td>
                        </tr>';
}

/**
 * One of the two lists as a card.
 *
 * @param liveform $liveform
 * @param string   $side   'out' (what went in) or 'in' (what came out)
 * @param array    $given  rows to start from
 * @return string
 */
function erp_make_form_card($liveform, $side, array $given = array())
{
    $used = ($side === 'out');
    $rows = '';

    $lines = erp_make_form_lines($liveform->get_field_value($side), $given);
    $codes = erp_make_form_codes(array_column($lines, 'product_id'));

    foreach ($lines as $index => $line) {
        $rows .= erp_make_form_line_row($liveform, $side, $index, $line + array('product_code' => $codes[$line['product_id']] ?? ''));
    }

    $place = pg_stock_has_locations() ? (string) pg_stock_location_name(pg_stock_default_location()) : '';
    $help = $used ? lang('They leave the stock at their average cost.') : lang('They enter the stock with their share of that cost.');

    if ($place !== '') {
        $help .= ' ' . lang(array('string' => 'Stock location: {var:1}.', 'vars' => $place));
    }

    return '
                <div class="card my-7" id="make_' . $side . '"
                     data-erp-editor
                     data-goods="' . $side . '"
                     data-hide-price="1"
                     data-products-url="get_erp_products.php"
                     data-max-lines="' . (int) ERP_MAKE_MAX_LINES . '"
                     data-decimal-comma="' . (erp_decimal_comma() ? '1' : '0') . '"
                     data-decimal-mark="' . h(erp_number_separators()['decimal']) . '"
                     data-base-currency="' . h(erp_base_currency()) . '"
                     data-text-no-results="' . h(lang('No products match.')) . '"
                     data-text-stock="' . h(lang('In stock: {var:1}')) . '"
                     data-text-no-stock-tracking="' . h(lang('Stock not tracked')) . '"
                     data-text-out-of-stock="' . h(lang('Out of stock')) . '"
                     data-text-disabled="' . h(lang('not on sale')) . '"
                     data-text-sku="' . h(lang('SKU')) . '"
                     data-text-over-stock="' . h(lang('More than is in stock ({var:1}).')) . '"
                     ' . ($used ? 'data-text-avg-cost="' . h(lang('Average cost: {var:1}')) . '"' : '') . '
                     data-text-max-lines="' . h(lang(array('string' => 'A make can carry at most {var:1} products.', 'vars' => ERP_MAKE_MAX_LINES))) . '">
                    <div class="card-header bg-reset border-0 d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <h2 class="pg-title-section mb-0">' . ($used ? lang('What went in') : lang('What came out')) . '</h2>
                        <button type="button" class="pg-button pg-button-quiet pg-button-sm no-submit" data-erp-add-line><i class="bi bi-plus-lg" aria-hidden="true"></i>' . lang('Add product') . '</button>
                    </div>
                    <div class="card-body pt-0">
                        <p class="form-text mt-0 mb-3">' . h($help) . '</p>
                        <table class="table table-sm align-middle mb-0" style="table-layout:fixed">
                            <thead>
                                <tr>
                                    <th>' . lang('Product') . '</th>
                                    <th class="text-end" style="width:5.5rem">' . lang('Quantity') . '</th>
                                    <th style="width:2.75rem"><span class="visually-hidden">' . lang('Action') . '</span></th>
                                </tr>
                            </thead>
                            <tbody data-erp-lines>' . $rows . '
                            </tbody>
                        </table>
                        <template data-erp-line-template>' . erp_make_form_line_row($liveform, $side, '__INDEX__', erp_make_form_line(array())) . '</template>
                    </div>
                </div>';
}

/**
 * The result of what is typed: what the goods that went in cost together, and
 * the cost of each product that came out. Writes nothing.
 *
 * @param array $input  erp_make_form_input()
 * @return string  HTML
 */
function erp_make_result_html(array $input)
{
    if (!erp_make_lines($input['out']) || !erp_make_lines($input['in'])) {
        return '<p class="fg-secondary mb-0">' . h(lang('Enter what went in and what came out: the cost of each product shows here.')) . '</p>';
    }

    $checked = erp_make_check($input);

    if ($checked['error'] !== '') {
        return '<p class="fg-emphasis-warning mb-0"><i class="bi bi-exclamation-triangle me-2" aria-hidden="true"></i>' . h($checked['error']) . '</p>';
    }

    $make = $checked['make'];
    $output_uncosted = '';

    if ($make['uncosted']) {
        $output_uncosted = '
                        <div class="alert theme-warning mb-5">' . h(lang(array('string' => 'No cost is known for {var:1}: it counts as 0 here.', 'vars' => erp_make_names($make['uncosted'], 5))))
            . ' <a href="erp_stock.php?view=costs">' . lang('Opening costs') . '</a></div>';
    }

    return $output_uncosted . erp_make_items_table(array_map('erp_make_item_costed', $make['in'])) . '
                        <p class="form-text mb-0">' . h(lang(array('string' => 'What went in cost {var:1} together.', 'vars' => erp_money_out($make['cost_total'])))
            . ((count($make['in']) > 1) ? ' ' . erp_make_shared_text($make['share_by']) : '')) . '</p>';
}

/**
 * How the cost was shared, in words.
 *
 * @param string $share_by
 * @return string
 */
function erp_make_shared_text($share_by)
{
    return ($share_by === 'weight') ? lang('It is shared by weight.') : lang('It is shared by quantity.');
}

/**
 * A line of erp_make_check() with its cost a unit, as erp_make() gives it.
 *
 * @param array $line
 * @return array
 */
function erp_make_item_costed(array $line)
{
    return $line + array('unit_cost' => erp_make_unit_cost($line['cost_total'], $line['quantity']));
}

/**
 * Names in a sentence or a cell, the first few of them. Pure but for lang().
 *
 * @param string[] $names
 * @param int      $limit
 * @return string  plain text
 */
function erp_make_names(array $names, $limit = 3)
{
    $text = implode(', ', array_slice($names, 0, $limit));
    $more = count($names) - $limit;

    return ($more > 0) ? $text . ' ' . lang(array('string' => 'and {var:1} more', 'vars' => $more)) : $text;
}

/**
 * Products of a make with their quantity and cost. A phone leaves out the sum
 * of a line, so that the cost of a unit shows without scrolling.
 *
 * @param array $items  product_id, product_name, product_code, quantity,
 *                      cost_total, unit_cost
 * @param bool  $links  link each to its stock movements
 * @return string
 */
function erp_make_items_table(array $items, $links = false)
{
    $rows = '';

    foreach ($items as $item) {
        $name = h((string) $item['product_name']);

        $rows .= '
                                <tr>
                                    <td class="text-wrap text-break" style="min-width:8rem">' . ($links
            ? '<a class="pg-link-body-emphasis" href="erp_stock.php?product_id=' . (int) $item['product_id'] . '#erp_stock_moves">' . $name . '</a>' : $name)
            . erp_line_code_html($item['product_code'] ?? '', $item['product_name']) . '</td>
                                    <td class="text-end text-nowrap">' . h(erp_quantity_text($item['quantity'])) . '</td>
                                    <td class="text-end text-nowrap">' . h(erp_price_out($item['unit_cost'], erp_base_currency())) . '</td>
                                    <td class="d-none sm:d-table-cell text-end text-nowrap">' . h(erp_money_out((int) $item['cost_total'])) . '</td>
                                </tr>';
    }

    return '
                        <div class="table-responsive">
                            <table class="table erp-list-table align-middle mb-3">
                                <thead>
                                    <tr>
                                        <th>' . lang('Product') . '</th>
                                        <th class="text-end">' . lang('Quantity') . '</th>
                                        <th class="text-end">' . lang('Unit cost') . '</th>
                                        <th class="d-none sm:d-table-cell text-end">' . lang('Cost') . '</th>
                                    </tr>
                                </thead>
                                <tbody>' . $rows . '
                                </tbody>
                            </table>
                        </div>';
}
