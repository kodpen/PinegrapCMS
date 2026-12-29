<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the typed invoice form, shared by the create and the draft screens.
 *
 * Two screens, one set of fields, described once: a draft that could be
 * created with a field the edit screen does not show is a draft nobody can
 * afterwards correct. The same file reads the posted form back into the
 * shape erp_invoice_draft_save() takes, so the fields and their parsing
 * cannot drift apart.
 *
 * The lines are posted as lines[n][field] arrays. liveform keeps the posted
 * array whole in the session, so after a refused save the rows come back as
 * they were typed; the row markup is rendered here from that array or from
 * the stored draft, and once more as a <template> the editor script clones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_box.php');

/** Blank rows shown when there is nothing to show yet. */
if (!defined('ERP_INVOICE_FORM_BLANK_ROWS')) {
    define('ERP_INVOICE_FORM_BLANK_ROWS', 4);
}

/**
 * Unit codes offered on a line: the one list of includes/erp/waybills.php,
 * which every screen that shows a unit has loaded with the ERP.
 *
 * @return array  code => label
 */
function erp_invoice_form_unit_codes()
{
    return erp_waybill_unit_choices();
}

/**
 * One line of the form as a display row.
 *
 * Every value is a string ready for an input: what the operator typed, or the
 * stored figure written the way erp_price_typed() and erp_fx_rate_in() read it back.
 *
 * @param array $source  A posted lines[n] array or an erp_invoice_items row
 * @param bool  $stored  true when $source is a database row
 * @return array
 */
function erp_invoice_form_line($source, $stored = false)
{
    // The product behind a line the server filled, never one of the request.
    $picked = ($stored && is_array($source['picked'] ?? null)) ? $source['picked'] : null;

    // A field that came back as an array (lines[0][description][]=x) is
    // not given; the row is drawn with that box empty.
    $source = pg_request_row_values($source);

    $trim_number = function ($value, $decimals) {
        $text = number_format((float) $value, $decimals, '.', '');
        $text = rtrim(rtrim($text, '0'), '.');
        return ($text === '') ? '0' : $text;
    };

    if ($stored) {
        $tie = erp_source_line_read($source['source_line'] ?? '');

        return array(
            'product_id' => (int) ($source['product_id'] ?? 0),
            'product_name' => (string) ($source['product_name'] ?? ''),
            'description' => (string) ($source['description'] ?? ''),
            'quantity' => $trim_number($source['quantity'] ?? 0, 4),
            'unit_code' => (string) ($source['unit_code'] ?? 'C62'),
            // '' is a price left to be typed, not one of 0.
            'unit_price' => (($source['unit_price'] ?? 0) === '') ? '' : erp_price_box_text(erp_price_exact($source, 'unit_price')),
            'offer_id' => (int) ($source['offer_id'] ?? 0),
            'offer_discount_rate' => ((float) ($source['offer_discount_rate'] ?? 0) > 0) ? $trim_number($source['offer_discount_rate'], 3) : '',
            'discount_rate' => ((float) ($source['discount_rate'] ?? 0) > 0) ? $trim_number($source['discount_rate'], 3) : '',
            'tax_rate' => $trim_number($source['tax_rate'] ?? 0, 3),
            'tax2_rate' => ((float) ($source['tax2_rate'] ?? 0) > 0) ? $trim_number($source['tax2_rate'], 3) : '',
            'withholding_code' => (string) ($source['withholding_code'] ?? ''),
            'withholding_rate' => ((float) ($source['withholding_rate'] ?? 0) > 0) ? $trim_number($source['withholding_rate'], 3) : '',
            'source_line' => $tie['key'],
            'replacement' => $tie['answer'],
            'picked' => $picked,
            'on_behalf' => isset($source['on_behalf']) ? (empty($source['on_behalf']) ? '0' : '1') : '',
        );
    }

    return array(
        'product_id' => (int) ($source['product_id'] ?? 0),
        'product_name' => trim((string) ($source['product_name'] ?? '')),
        'description' => trim((string) ($source['description'] ?? '')),
        'quantity' => trim((string) ($source['quantity'] ?? '')),
        'unit_code' => trim((string) ($source['unit_code'] ?? 'C62')),
        'unit_price' => trim((string) ($source['unit_price'] ?? '')),
        'offer_id' => (int) ($source['offer_id'] ?? 0),
        'offer_discount_rate' => trim((string) ($source['offer_discount_rate'] ?? '')),
        'discount_rate' => trim((string) ($source['discount_rate'] ?? '')),
        'tax_rate' => trim((string) ($source['tax_rate'] ?? '')),
        'tax2_rate' => trim((string) ($source['tax2_rate'] ?? '')),
        'withholding_code' => trim((string) ($source['withholding_code'] ?? '')),
        'withholding_rate' => trim((string) ($source['withholding_rate'] ?? '')),
        'source_line' => trim((string) ($source['source_line'] ?? '')),
        'replacement' => trim((string) ($source['replacement'] ?? '')),
        // '' is a line that does not say whether it is marked, not one that
        // is not (erp_invoice_form_on_behalf()).
        'on_behalf' => trim((string) ($source['on_behalf'] ?? '')),
    );
}

/**
 * Every display row with its mark "Paid on the customer's behalf" said: a
 * row that says nothing (a quote or a template written before the field was
 * there, a row the server filled from a product) is unmarked on a document
 * saved before and has its product's mark on a new one, as saving it without
 * the field would give it (erp_on_behalf_fill()). Pure.
 *
 * @param array $lines     Display rows, see erp_invoice_form_line()
 * @param array $products  product id => marked or not, empty for a stored document
 * @return array
 */
function erp_invoice_form_on_behalf($lines, $products)
{
    foreach ($lines as $index => $line) {
        $said = (string) ($line['on_behalf'] ?? '');
        $lines[$index]['on_behalf'] = ($said !== '')
            ? (($said === '0') ? '0' : '1')
            : (empty($products[(int) ($line['product_id'] ?? 0)]) ? '0' : '1');
    }

    return $lines;
}

/**
 * The switch of a line that is paid on the customer's behalf, and the
 * sentence erp_invoice_editor.js shows under it while the line is sold and
 * its tax boxes are off. The hidden box says "not marked": an unchecked
 * switch sends nothing, and a line that says nothing keeps its stored mark.
 *
 * @param int|string $index
 * @param array      $line  Display row, see erp_invoice_form_line()
 * @return string  HTML, '' until the site's update has run
 */
function erp_invoice_form_line_on_behalf($index, $line)
{
    if (!erp_on_behalf_ready()) {
        return '';
    }

    $name = h('lines[' . $index . '][on_behalf]');
    $id = h('line_on_behalf_' . $index);

    return '
                    <input type="hidden" name="' . $name . '" value="0" />
                    <div class="form-field mt-3">
                        <div class="switch"><input type="checkbox" role="switch" id="' . $id . '" name="' . $name . '" value="1"' . (erp_on_behalf_marked($line) ? ' checked' : '') . ' aria-describedby="erp_on_behalf_hint" data-erp-on-behalf /></div>
                        <label class="small" for="' . $id . '">' . h(lang('Paid on the customer\'s behalf')) . '</label>
                    </div>
                    <div class="form-text small mt-1 d-none" data-erp-on-behalf-note>' . h(lang('No tax on this line: the customer pays back what was paid on their behalf.')) . '</div>';
}

/**
 * What the purchase order a draft was made from asks for, by the key of its
 * lines, so the form can tell another product on a line. Empty for any other
 * document.
 *
 * @param array|null $stored  The stored document
 * @return array  key => ['product_id' => int, 'label' => string]
 */
function erp_invoice_form_ordered($stored)
{
    $order_id = is_array($stored) ? (int) ($stored['purchase_order_id'] ?? 0) : 0;
    $order = (($order_id > 0) && function_exists('erp_purchase_order')) ? erp_purchase_order($order_id) : null;

    if ($order === null) {
        return array();
    }

    $ids = erp_purchase_order_ordered_ids(erp_purchase_order_lines($order));
    $labels = erp_purchase_order_product_labels($ids);
    $ordered = array();

    foreach ($ids as $key => $product_id) {
        // A product deleted since is named as the order's line reads.
        $label = $labels[$product_id] ?? '';

        foreach (($label === '') ? erp_purchase_order_lines($order) : array() as $line) {
            if (strtolower((string) ($line['source_line'] ?? '')) === (string) $key) {
                $label = (string) ($line['description'] ?? '');
            }
        }

        $ordered[$key] = array('product_id' => $product_id, 'label' => $label);
    }

    return $ordered;
}

/**
 * Whether a posted line is asked about (another product than its purchase
 * order's line) and the source_line it is stored with, answer included. An
 * answer left on a line that is not asked about is dropped. Pure.
 *
 * @param array $line     source_line, product_id, replacement
 * @param array $ordered  erp_invoice_form_ordered()
 * @return array ['asked' => bool, 'source_line' => string]
 */
function erp_invoice_form_line_tie($line, $ordered)
{
    $key = erp_source_line_read($line['source_line'] ?? '')['key'];
    $asked = erp_source_line_other_product($ordered[strtolower($key)]['product_id'] ?? 0, (int) ($line['product_id'] ?? 0));

    return array('asked' => $asked, 'source_line' => erp_source_line_write($key, $asked ? (string) ($line['replacement'] ?? '') : ''));
}

/**
 * The question under a line made from a purchase order: hidden while the
 * line holds the ordered product, shown by erp_invoice_editor.js when
 * another one is picked. Nothing for a line the order asked no product for.
 *
 * @param liveform   $liveform
 * @param int|string $index
 * @param array      $line  Display row, with 'ordered' from erp_invoice_form_ordered()
 * @return string  HTML
 */
function erp_invoice_form_line_question($liveform, $index, $line)
{
    if (empty($line['ordered'])) {
        return '';
    }

    $name = 'lines[' . $index . '][replacement]';
    $id = 'line_replacement_' . $index;
    $asked = erp_source_line_other_product($line['ordered']['product_id'], (int) $line['product_id']);
    $answer = (string) ($line['replacement'] ?? '');
    $error = $asked && $liveform->check_field_error($name);
    $options = '';

    foreach (array(
        'replacement' => lang('A replacement: the order counts it as received'),
        'wrong' => lang('A wrong delivery: the order goes on waiting'),
    ) as $value => $label) {
        $options .= '
                            <div class="form-field">
                                <input class="radio' . ($error ? ' is-invalid' : '') . '" type="radio" name="' . h($name) . '" id="' . h($id . '_' . $value) . '" value="' . $value . '"'
            . (($answer === $value) ? ' checked' : '') . ($error ? ' aria-invalid="true"' : '') . ' data-pg-feedback-in="' . h($id . '_message') . '" />
                                <label for="' . h($id . '_' . $value) . '">' . h($label) . '</label>
                            </div>';
    }

    return '
                    <fieldset class="mt-3 small' . ($asked ? '' : ' d-none') . '" data-erp-ordered-product="' . (int) $line['ordered']['product_id'] . '">
                        <legend class="small fw-semibold mb-1">' . h(lang(array('string' => 'The order asked for {var:1}. What is this product?', 'vars' => (string) $line['ordered']['label']))) . '</legend>' . $options . '
                        <div id="' . h($id . '_message') . '"></div>
                    </fieldset>';
}

/**
 * The discount a stored line's box holds when it is the account terms' own
 * discount for the line's product, or ''.
 *
 * The editor (erp_invoice_editor.js, fillFromProduct()) takes a discount the
 * terms put in a line back out when another product is picked on it, and
 * learns which one that is from the row's data-erp-terms-discount mark. A
 * pick in the open page sets the mark; a line drawn from a saved draft or
 * quote gets it here, so the old product's discount is not stacked on the
 * next product's own price. A discount that differs from the terms was
 * typed by hand and keeps no mark.
 *
 * @param string     $discount_rate  The line's discount box, see erp_invoice_form_line()
 * @param array|null $terms          erp_account_price_terms() for the line's product
 * @return string  The box's value, '' for no mark
 */
function erp_invoice_form_terms_discount($discount_rate, $terms)
{
    $discount_rate = trim((string) $discount_rate);

    // An own price wins over a discount on the same row: the terms then put
    // nothing in the discount box.
    if (($discount_rate === '') || !is_array($terms) || erp_account_terms_own_price($terms)) {
        return '';
    }

    $rate = round((float) ($terms['discount_rate'] ?? 0), 3);

    if (($rate <= 0) || !is_numeric($discount_rate) || (round((float) $discount_rate, 3) !== $rate)) {
        return '';
    }

    return rtrim(rtrim(number_format((float) $discount_rate, 3, '.', ''), '0'), '.');
}

/**
 * Whether any of the display rows carries a withholding, so the column is
 * shown from the start.
 *
 * @param array $lines  Display rows, see erp_invoice_form_line()
 * @return bool
 */
function erp_invoice_form_has_withholding($lines)
{
    foreach ((array) $lines as $line) {
        if (trim((string) ($line['withholding_code'] ?? '')) !== '') {
            return true;
        }
    }

    return false;
}

/**
 * The lines the editor sent in one field, back as the list lines[n][field]
 * posts.
 *
 * A line has some thirteen fields, so an order of about eighty lines passed
 * PHP's max_input_vars (1,000 by default) and PHP dropped the lines past it
 * without a word. erp_invoice_editor.js sends the lines as one JSON field,
 * lines_packed. Pure.
 *
 * @param mixed $packed
 * @return array|null  null when nothing readable was packed
 */
function erp_invoice_form_lines_unpack($packed)
{
    if (!is_string($packed) || (trim($packed) === '')) {
        return null;
    }

    $lines = json_decode($packed, true);

    return is_array($lines) ? array_values($lines) : null;
}

/**
 * Put the packed lines of the posted form where its plain lines go in the
 * session form, once.
 *
 * @param liveform $liveform
 * @return void
 */
function erp_invoice_form_take_packed($liveform)
{
    $lines = erp_invoice_form_lines_unpack($liveform->get_field_value('lines_packed'));

    if ($lines !== null) {
        $liveform->assign_field_value('lines', $lines);
        $liveform->assign_field_value('lines_packed', '');
    }
}

/**
 * Whether the server took only the first part of the posted editor form.
 *
 * A form sent without the script names every field of every line; when PHP
 * stops at max_input_vars, the lines_end mark drawn behind the lines is
 * missing. Packed lines that cannot be read count as cut too: they are not
 * the same as no lines. Pure.
 *
 * @param array $post  $_POST
 * @return bool
 */
function erp_invoice_form_cut($post)
{
    $packed = $post['lines_packed'] ?? '';

    if (($packed !== '') && (erp_invoice_form_lines_unpack($packed) === null)) {
        return true;
    }

    return isset($post['lines']) && !isset($post['lines_end']);
}

/**
 * The rows to show: what was posted when the form came back refused,
 * otherwise the stored lines, otherwise blank rows.
 *
 * @param liveform $liveform
 * @param array    $stored_rows  erp_invoice_items rows, with product_name joined
 * @return array  Display rows, see erp_invoice_form_line()
 */
function erp_invoice_form_lines($liveform, $stored_rows = array())
{
    erp_invoice_form_take_packed($liveform);
    $posted = $liveform->get_field_value('lines');
    $rows = array();

    if (is_array($posted) && !empty($posted)) {
        foreach (array_slice(array_values($posted), 0, ERP_MANUAL_MAX_LINES) as $line) {
            $rows[] = erp_invoice_form_line($line, false);
        }
    } else {
        foreach ((array) $stored_rows as $row) {
            $rows[] = erp_invoice_form_line($row, true);
        }
    }

    while (count($rows) < ERP_INVOICE_FORM_BLANK_ROWS) {
        $rows[] = erp_invoice_form_line(array(), false);
    }

    // Two sizes of one product share a name: the code tells them apart. It
    // is read for the product, never taken from the request.
    $codes = erp_line_product_codes($rows);
    foreach ($rows as $key => $row) {
        $rows[$key]['product_code'] = $codes[$row['product_id']] ?? '';
    }

    return $rows;
}

/**
 * One editable line of the lines table.
 *
 * The same markup serves the rendered rows and the <template> the script
 * clones; the template is rendered with the index placeholder the script
 * replaces. source_line rides along unseen: on a purchase invoice line made
 * from a purchase order it names the order line, on an order line it is the
 * line's own key (includes/erp/purchase_orders.php), and every save keeps it.
 *
 * @param liveform   $liveform
 * @param int|string $index  Row index, or the placeholder for the template
 * @param array      $line   Display row, see erp_invoice_form_line()
 * @param bool       $withholding_shown  Whether the withholding column is open
 * @return string  HTML <tr>
 */
function erp_invoice_form_line_row($liveform, $index, $line, $withholding_shown = false, $campaign_shown = true)
{
    $name = function ($field) use ($index) {
        return 'lines[' . $index . '][' . $field . ']';
    };
    $id = function ($field) use ($index) {
        return 'line_' . $field . '_' . $index;
    };

    // A refused line field is marked with mark_error(), which keeps only the
    // error in the session. output_field() would then take the session's
    // missing value and draw the box empty, and the next save would write it
    // as 0, so the posted value is kept beside the error.
    $kept = array(
        'product_name' => $line['product_name'] ?? '', 'description' => $line['description'] ?? '',
        'quantity' => $line['quantity'] ?? '', 'unit_code' => $line['unit_code'] ?? '',
        'unit_price' => $line['unit_price'] ?? '', 'offer_discount_rate' => $line['offer_discount_rate'] ?? '',
        'discount_rate' => $line['discount_rate'] ?? '', 'tax_rate' => $line['tax_rate'] ?? '',
        'tax2_rate' => $line['tax2_rate'] ?? '');
    foreach ($kept as $field => $value) {
        if ($liveform->field_in_session($name($field)) && ($liveform->get_field_value($name($field)) === null)) {
            $liveform->assign_field_value($name($field), (string) $value);
        }
    }

    // Lines made from task time read alike, as their text is the customer's:
    // the task is named to the person at the form alone.
    $task_id = erp_source_line_task($line['source_line'] ?? '');
    $task_hint = ($task_id > 0)
        ? '<div class="form-text small">' . h(lang(array('string' => 'Task {var:1} (not printed)', 'vars' => lang('T') . '-' . $task_id))) . '</div>'
        : '';

    $unit_codes = erp_invoice_form_unit_codes();
    $unit_options = array();
    foreach ($unit_codes as $code => $label) {
        $unit_options[h($code . ' - ' . $label)] = $code;
    }
    $unit_code = (string) $line['unit_code'];
    if (($unit_code !== '') && !isset($unit_codes[$unit_code])) {
        $unit_options[h($unit_code)] = $unit_code;
    }

    // The code and its share are all a row shows; the name is the option's
    // title. A code the list does not know (one taken in from a supplier's
    // document) is offered as it came.
    $withholding_code = (string) ($line['withholding_code'] ?? '');
    $withholding_known = erp_withholding_codes();
    $output_withholding = '<option value="">—</option>';
    if (($withholding_code !== '') && !isset($withholding_known[$withholding_code])) {
        $output_withholding .= '<option value="' . h($withholding_code) . '" selected>' . h(erp_withholding_label($withholding_code, (float) ($line['withholding_rate'] ?? 0), false)) . '</option>';
    }
    foreach ($withholding_known as $code => $known) {
        $output_withholding .= '<option value="' . h($code) . '" title="' . h($known['label']) . '"' . (((string) $code === $withholding_code) ? ' selected' : '') . '>'
            . h(erp_withholding_label($code, $known['rate'], false)) . '</option>';
    }

    return '
            <tr class="erp-line" data-erp-line' . (((string) ($line['terms_discount'] ?? '') !== '') ? ' data-erp-terms-discount="' . h((string) $line['terms_discount']) . '"' : '')
                . (((string) ($line['product_code'] ?? '') !== '') ? ' data-erp-sku="' . h((string) $line['product_code']) . '"' : '')
                . (is_array($line['picked'] ?? null) ? ' data-erp-picked="' . h(json_encode(erp_storefront_line_product($line['picked']), JSON_UNESCAPED_UNICODE)) . '"' : '') . '>
                <td class="fg-secondary align-middle text-nowrap" data-erp-line-no>' . (is_int($index) ? ($index + 1) : '') . '</td>
                <td class="position-relative">
                    <input type="hidden" name="' . h($name('product_id')) . '" value="' . (int) $line['product_id'] . '" data-erp-product-id />
                    <input type="hidden" name="' . h($name('source_line')) . '" value="' . h((string) ($line['source_line'] ?? '')) . '" />
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => $id('product_search'), 'name' => $name('product_name'),
                        'value' => $line['product_name'],
                        'class' => 'form-control form-control-sm erp-product-search', 'maxlength' => '100', 'autocomplete' => 'off',
                        'placeholder' => lang('Search products'), 'aria-label' => lang('Product'))) . '
                    <div class="menu shadow-sm" id="' . h($id('product_results')) . '" data-erp-product-results></div>
                    <div class="d-flex align-items-start gap-3 mt-1">
                        <img class="img-thumbnail flex-shrink-0 d-none" style="width:40px;height:40px;object-fit:cover;" alt="" data-erp-product-thumb />
                        <div class="form-text small mt-0 flex-grow-1" data-erp-product-hint></div>
                    </div>
                </td>
                <td>' . $liveform->output_field(array(
                    'type' => 'text', 'id' => $id('description'), 'name' => $name('description'),
                    'value' => $line['description'],
                    'class' => 'form-control form-control-sm', 'maxlength' => '255', 'autocomplete' => 'off',
                    'aria-label' => lang('Description'))) . $task_hint . erp_invoice_form_line_on_behalf($index, $line) . erp_invoice_form_line_question($liveform, $index, $line) . '</td>
                <td>' . $liveform->output_field(array(
                    'type' => 'text', 'id' => $id('quantity'), 'name' => $name('quantity'),
                    'value' => $line['quantity'],
                    'class' => 'form-control form-control-sm text-end', 'maxlength' => '12', 'inputmode' => 'decimal', 'autocomplete' => 'off',
                    'aria-label' => lang('Quantity'))) . '</td>
                <td>' . $liveform->output_field(array(
                    'type' => 'select', 'id' => $id('unit_code'), 'name' => $name('unit_code'),
                    'value' => $unit_code,
                    'class' => 'form-control form-control-sm', 'options' => $unit_options,
                    'aria-label' => lang('Unit'))) . '</td>
                <td>' . $liveform->output_field(array(
                    'type' => 'text', 'id' => $id('unit_price'), 'name' => $name('unit_price'),
                    'value' => $line['unit_price'],
                    'class' => 'form-control form-control-sm text-end', 'maxlength' => '24', 'inputmode' => 'decimal', 'autocomplete' => 'off',
                    'aria-label' => lang('Unit price')) + erp_price_box_attributes()) . '</td>
                <td' . ($campaign_shown ? '' : ' class="d-none"') . '>
                    <input type="hidden" name="' . h($name('offer_id')) . '" value="' . (int) $line['offer_id'] . '" data-erp-offer-id />
                    ' . $liveform->output_field(array(
                    'type' => 'text', 'id' => $id('offer_discount_rate'), 'name' => $name('offer_discount_rate'),
                    'value' => $line['offer_discount_rate'],
                    'class' => 'form-control form-control-sm text-end', 'maxlength' => '7', 'inputmode' => 'decimal', 'autocomplete' => 'off',
                    'aria-label' => lang('Campaign %'))) . '
                </td>
                <td>' . $liveform->output_field(array(
                    'type' => 'text', 'id' => $id('discount_rate'), 'name' => $name('discount_rate'),
                    'value' => $line['discount_rate'],
                    'class' => 'form-control form-control-sm text-end', 'maxlength' => '7', 'inputmode' => 'decimal', 'autocomplete' => 'off',
                    'aria-label' => lang('Discount %'))) . '</td>
                <td>' . $liveform->output_field(array(
                    'type' => 'text', 'id' => $id('tax_rate'), 'name' => $name('tax_rate'),
                    'value' => $line['tax_rate'],
                    'class' => 'form-control form-control-sm text-end', 'maxlength' => '7', 'inputmode' => 'decimal', 'autocomplete' => 'off',
                    'aria-label' => erp_tax_label('percent'))) . '</td>' . (erp_tax2_enabled() ? '
                <td>' . $liveform->output_field(array(
                    'type' => 'text', 'id' => $id('tax2_rate'), 'name' => $name('tax2_rate'),
                    'value' => (string) ($line['tax2_rate'] ?? ''),
                    'class' => 'form-control form-control-sm text-end', 'maxlength' => '7', 'inputmode' => 'decimal', 'autocomplete' => 'off',
                    'aria-label' => erp_tax2_name() . ' %')) . '</td>' : '') . '
                <td data-erp-withholding-col' . ($withholding_shown ? '' : ' class="d-none"') . '>
                    <input type="hidden" name="' . h($name('withholding_rate')) . '" value="' . h((string) ($line['withholding_rate'] ?? '')) . '" data-erp-withholding-rate />
                    <select name="' . h($name('withholding_code')) . '" id="' . h($id('withholding_code')) . '" class="form-control form-control-sm" aria-label="' . h(lang('VAT withholding')) . '" data-erp-withholding-code>' . $output_withholding . '</select>
                </td>
                <td class="text-end align-middle text-nowrap" data-erp-line-total></td>
                <td class="align-middle text-end">
                    <button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-erp-remove-line title="' . lang('Remove line') . '" aria-label="' . lang('Remove line') . '"><i class="bi bi-x-lg"></i></button>
                </td>
            </tr>';
}

/**
 * Keep a stored account in the account list after it turned passive.
 *
 * The list offers active accounts only, so a draft, quote or purchase order
 * whose account was made passive later would open on "Choose an account" and
 * its plain save would be refused. The stored account is drawn as one more
 * option, marked Passive when it is; nothing is written to the account.
 *
 * @param array      $account_options  The list as erp_invoice_form_cards() builds it
 * @param array|null $account          The stored account row, or null when it is gone
 * @return array
 */
function erp_invoice_form_keep_account($account_options, $account)
{
    if (!is_array($account) || ((int) ($account['id'] ?? 0) <= 0)) {
        return $account_options;
    }

    $key = 'account_' . (int) $account['id'];

    if (!isset($account_options[$key])) {
        $account_options[$key] = array(
            // An active account kept off the list (a purchase order's
            // account made customer-only since) is not called Passive.
            'label' => h((string) ($account['title'] ?? '')) . (((string) ($account['status'] ?? 'passive') === 'active') ? '' : ' (' . lang('Passive') . ')'),
            'value' => (string) (int) $account['id'],
        );
    }

    return $account_options;
}

/**
 * Keep a stored document's currency in the Currency list after it was taken
 * off the ERP's list.
 *
 * The list offers the enabled currencies only, so a draft, quote or purchase
 * order in a currency taken off since opened on the home currency, and a
 * plain save rewrote its figures in it unchanged (100 EUR became 100 of the
 * home currency). The stored code is drawn as one more option marked as not
 * enabled; the save then refuses it (erp_invoice_form_read()) until another
 * currency is picked on purpose.
 *
 * @param array      $currency_options  label => code, erp_fx_currency_options()
 * @param array|null $stored            The stored document; null for a new one
 * @return array
 */
function erp_invoice_form_keep_currency($currency_options, $stored)
{
    $code = is_array($stored) ? strtoupper(trim((string) ($stored['currency'] ?? ''))) : '';

    if (($code === '') || in_array($code, $currency_options, true)) {
        return $currency_options;
    }

    $currency_options[h($code) . ' (' . lang('not enabled for the ERP') . ')'] = $code;

    return $currency_options;
}

/**
 * The smallest unit of each currency a document can be in that has none
 * smaller than a whole one, for a form's script to round as the save does.
 *
 * @param array $codes currency codes, empty ones passed over
 * @return array code => step in hundredths
 */
function erp_invoice_form_currency_steps($codes)
{
    $steps = array();

    foreach ($codes as $code) {
        $code = strtoupper(trim((string) $code));

        if (($code !== '') && (pg_currency_minor_step($code) > 1)) {
            $steps[$code] = pg_currency_minor_step($code);
        }
    }

    return $steps;
}

/**
 * The codes among those a form offers that are counted in thousandths
 * (pg_currency_thousandths()), for its script: it reads and writes three
 * digits behind the decimal mark there. Pure.
 *
 * @param array $codes
 * @return string  separated by spaces
 */
function erp_invoice_form_currency_thousandths($codes)
{
    return implode(' ', array_unique(array_filter(array_map('pg_order_currency_code', $codes), 'pg_currency_thousandths')));
}

/**
 * The currency a saved form names.
 *
 * With foreign currencies switched on it is the Currency box. With them off
 * the box is not drawn: a new document is in the home currency, and a stored
 * one keeps its own, so a foreign draft is refused on save rather than
 * rewritten in the home currency with its figures unchanged.
 *
 * @param mixed      $posted  The Currency box
 * @param bool       $fx_on   erp_fx_enabled()
 * @param array|null $stored  The stored document; null for a new one
 * @param string     $base    erp_base_currency()
 * @return string
 */
function erp_invoice_form_currency($posted, $fx_on, $stored, $base)
{
    if ($fx_on) {
        $currency = strtoupper(trim(is_scalar($posted) ? (string) $posted : ''));
    } else {
        $currency = is_array($stored) ? strtoupper(trim((string) ($stored['currency'] ?? ''))) : '';
    }

    return ($currency === '') ? (string) $base : $currency;
}

/**
 * The cards of the typed invoice form.
 *
 * @param liveform $liveform
 * @param array    $options  lines (display rows), invoice_id, quote (bool),
 *                           valid_days, purchase_order (bool),
 *                           keep_account_id (the stored account an edit
 *                           screen keeps listed when it is passive),
 *                           columns (bool: lay the editor out as a form
 *                           column and a status column holding the totals),
 *                           status (HTML under the totals in the status
 *                           column), save_bar (the save bar's nav, drawn in
 *                           the row's last column, which is the sticky one),
 *                           account_picker (the account is searched on the
 *                           server, pg_picker_erp_account_field(), instead of
 *                           a select of every account; for the screens of a
 *                           new document, which print pg_picker_script()),
 *                           lead (HTML at the top of the form column, above
 *                           the document card), stored (the stored draft,
 *                           quote or purchase order an edit screen shows),
 *                           currency_follows (bool: a new document, whose
 *                           currency follows the account picked)
 * @return string  HTML
 */
function erp_invoice_form_cards($liveform, $options = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf_form.php');

    $lines = isset($options['lines']) ? (array) $options['lines'] : erp_invoice_form_lines($liveform);
    // A quote (includes/erp/quotes.php) is always a sale and runs until a
    // date rather than falling due on one. A purchase order
    // (includes/erp/purchase_orders.php) is always a purchase, has the day
    // the goods are expected instead, and no supplier's bill yet.
    $is_quote = !empty($options['quote']);
    $is_order = !empty($options['purchase_order']) && !$is_quote;
    $direction = $is_quote ? 'sales' : ($is_order ? 'purchase' : (string) $liveform->get_field_value('direction'));
    $is_purchase = ($direction === 'purchase') && !$is_order;

    // The screens of a new document search the accounts on the server
    // instead of listing every one of them.
    $account_picker = !empty($options['account_picker']);
    $account_options = array();
    $account_options[lang('Choose an account')] = '';
    // liveform prints option labels as-is; account titles come from contact names typed at checkout.
    // Keyed by id, so two accounts of the same name stay two options.
    // A purchase order goes to a supplier: accounts kept as customers only
    // are left out (erp_purchase_order_account_refusal()).
    $listed_accounts = $account_picker ? array() : erp_accounts(array('status' => 'active', 'kind' => $is_order ? 'supplier' : ''));
    foreach (erp_account_list_labels($listed_accounts) as $listed_id => $listed_label) {
        $account_options['account_' . $listed_id] = array('label' => h($listed_label), 'value' => (string) $listed_id);
    }

    $keep_account_id = isset($options['keep_account_id']) ? (int) $options['keep_account_id'] : 0;
    if (($keep_account_id > 0) && !isset($account_options['account_' . $keep_account_id])) {
        $account_options = erp_invoice_form_keep_account($account_options, erp_account($keep_account_id));
    }

    $direction_options = array();
    $direction_options[lang('Sales invoice')] = 'sales';
    $direction_options[lang('Purchase invoice')] = 'purchase';

    $base = erp_base_currency();
    $fx_on = erp_fx_enabled();

    $output_fx = '';

    if ($fx_on) {
        // Today's recorded rate for each allowed currency, so the operator can
        // see what the empty rate box will be filled with.
        $rate_hints = array();
        foreach (erp_fx_currencies() as $code) {
            $known = erp_fx_rate_for($code, date('Y-m-d'));
            $rate_hints[] = $code . ': ' . (is_array($known)
                ? (erp_fx_rate_text($known['rate']) . ' (' . prepare_form_data_for_output($known['rate_date'], 'date') . ')')
                : lang('no rate recorded'));
        }

        $rate_field = array(
            'type' => 'text', 'id' => 'exchange_rate', 'name' => 'exchange_rate',
            'class' => 'form-control text-end', 'maxlength' => '20', 'inputmode' => 'decimal',
            'autocomplete' => 'off', 'placeholder' => lang('rate of the issue date'));
        // A stored draft shows the rate it took from the history: the editor
        // (erp_invoice_editor.js) marks that box as filled by itself, so it
        // follows a changed issue date. A rate entered by hand is left
        // unmarked and stays. liveform prints only data-pg-* attributes on a
        // field, so the mark is an empty span beside it.
        $rate_auto = erp_invoice_form_rate_auto((string) $liveform->get_field_value('exchange_rate'), $options['stored'] ?? null, (string) $liveform->get_field_value('currency'));

        $output_fx = '
                <div class="col-12 md:col-6 my-3">
                    <label for="currency" class="form-label">' . lang('Currency') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'select', 'id' => 'currency', 'name' => 'currency',
                        'class' => 'form-control', 'options' => erp_invoice_form_keep_currency(erp_fx_currency_options(), $options['stored'] ?? null))) . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="exchange_rate" class="form-label">' . lang('Exchange Rate') . '</label>
                    ' . $liveform->output_field($rate_field) . ($rate_auto ? '<span class="d-none" data-erp-rate-stored="1"></span>' : '') . '
                    <div class="form-text">' . h(lang(array('string' => '{var:1} per unit of the document currency. Leave empty to use the recorded rate of the issue date.', 'vars' => $base))) . (!empty($rate_hints) ? (' ' . h(implode(', ', $rate_hints))) : '') . '</div>
                </div>';
    }

    $withholding_shown = erp_invoice_form_has_withholding($lines);
    $withholding_rates = array();
    foreach (erp_withholding_codes() as $code => $known) {
        $withholding_rates[(string) $code] = $known['rate'];
    }

    // A sale's line whose discount is the account terms' for its product is
    // marked as such, as a pick in the open page marks it.
    $terms_account_id = $is_purchase || $is_order ? 0 : (int) $liveform->get_field_value('account_id');
    $ordered = erp_invoice_form_ordered($options['stored'] ?? null);
    $lines = erp_invoice_form_on_behalf($lines, empty($options['stored']) ? erp_on_behalf_products(array_column($lines, 'product_id')) : array());
    $output_rows = '';
    foreach (array_values($lines) as $index => $line) {
        $line['ordered'] = $ordered[strtolower((string) ($line['source_line'] ?? ''))] ?? array();
        if (($terms_account_id > 0) && ((int) ($line['product_id'] ?? 0) > 0) && (trim((string) ($line['discount_rate'] ?? '')) !== '')) {
            $line['terms_discount'] = erp_invoice_form_terms_discount($line['discount_rate'], erp_account_price_terms($terms_account_id, (int) $line['product_id']));
        }
        $output_rows .= erp_invoice_form_line_row($liveform, $index, $line, $withholding_shown, !$is_order);
    }

    $output_template = erp_invoice_form_line_row($liveform, '__INDEX__', erp_invoice_form_line(array(), false), $withholding_shown, !$is_order);

    $date_format = (defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day')) ? 'month_day' : 'day_month';

    $columns = !empty($options['columns']);

    $form_currencies = array_merge(array($base, $options['stored']['currency'] ?? ''), array_values(erp_fx_currency_options()));
    $currency_steps = erp_invoice_form_currency_steps($form_currencies);

    return '
    <div id="erp_invoice_editor"' . ($columns ? ' class="row"' : '') . '
         data-erp-editor
         data-products-url="get_erp_products.php"
         data-rate-url="get_erp_rate.php"
         data-fx="' . ($fx_on ? '1' : '0') . '"
         data-base-currency="' . h($base) . '"
         data-currency-follows="' . (!empty($options['currency_follows']) ? '1' : '0') . '"
         data-date-format="' . $date_format . '"
         data-decimal-comma="' . (erp_decimal_comma() ? '1' : '0') . '"
         data-max-lines="' . (int) ERP_MANUAL_MAX_LINES . '"
         data-currency-steps="' . h(json_encode((object) $currency_steps)) . '"
         data-currency-thousandths="' . h(erp_invoice_form_currency_thousandths($form_currencies)) . '"
         data-withholding-rates="' . h(json_encode($withholding_rates)) . '"
         data-text-no-results="' . lang('No products match.') . '"
         data-text-stock="' . h(lang('In stock: {var:1}')) . '"
         data-text-no-stock-tracking="' . h(lang('Stock not tracked')) . '"
         data-text-out-of-stock="' . h(lang('Out of stock')) . '"
         data-text-disabled="' . h(lang('not on sale')) . '"
         data-text-campaign="' . h(lang('Campaign')) . '"
         data-text-sku="' . h(lang('SKU')) . '"
         data-text-zone-rate="' . h(lang('Rate of the account\'s tax zone (the store\'s when the account has no address); the product has no rate of its own.')) . '"
         data-text-not-found="' . h(lang('No product carries that barcode or SKU.')) . '"
         data-text-request-failed="' . h(lang('The request failed. Please try again.')) . '"
         data-text-terms-missing="' . h(lang('The terms of the account chosen could not be read: check the prices, the discounts, the VAT rates and the currency, or choose the account again.')) . '"
         data-text-over-stock="' . h(lang('More than is in stock ({var:1}).')) . '"
         data-text-last-cost="' . h(lang('Last purchase: {var:1}')) . '"
         data-text-avg-cost="' . h(lang('Average cost: {var:1}')) . '"
         data-text-account-price="' . h(lang('The account\'s own price (list price {var:1})')) . '"
         data-text-account-discount="' . h(lang('The account\'s discount: {var:1}')) . '"
         data-text-account-price-base="' . h(lang('The account\'s own price is {var:1}; type it in the document\'s currency')) . '"
         data-text-list-price-base="' . h(lang('List price {var:1}; type it in the document\'s currency')) . '"
         data-text-percent="' . h(lang('{var:1}%')) . '"
         data-text-repriced="' . h(lang('Lines repriced for the new account: {var:1}.')) . '"
         data-text-reprice-differing="' . h(lang('Lines that keep a price or discount other than the new account\'s terms: {var:1}.')) . '"
         data-decimal-mark="' . h(erp_number_separators()['decimal']) . '"
         data-thousands-mark="' . h(erp_price_box_marks()['thousands']) . '"
         data-text-max-lines="' . lang(array('string' => 'An invoice can carry at most {var:1} lines.', 'vars' => ERP_MANUAL_MAX_LINES)) . '">' . ($columns
        // The columns split only from 2xl: the lines table needs about
        // 1,060px and scrolled sideways in an lg:col-8 at 1280px.
        ? '
    <div class="col-12 2xl:col-9 order-1">' . ((string) ($options['lead'] ?? '')) : '') . '
    <div class="card pg-card my-7">
        <h2 class="card-header bg-reset border-0 pg-title-section">
            ' . ($is_quote ? lang('Sales quote') : ($is_order ? lang('Purchase order') : lang('Invoice'))) . '
        </h2>
        <div class="card-body">
            <div class="row">
                ' . ($is_quote ? '<input type="hidden" name="direction" value="sales" />' : '') . ($is_order
                    // The id lets the line editor read the side it prices on
                    // (the last purchase price, no campaign).
                    ? '<input type="hidden" id="direction" name="direction" value="purchase" />' : '') . (($is_quote || $is_order) ? '' : '<div class="col-12 md:col-6 my-3">
                    <label for="direction" class="form-label">' . lang('Direction') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'select', 'id' => 'direction', 'name' => 'direction',
                        'class' => 'form-control', 'options' => $direction_options)) . '
                </div>') . '
                <div class="col-12 md:col-6 my-3">
                    <label for="' . ($account_picker ? 'account_id_search' : 'account_id') . '" class="form-label">' . ($is_order ? lang('Supplier') : lang('Account')) . '</label>
                    ' . ($account_picker
                        ? pg_picker_erp_account_field($liveform->get_field_value('account_id'), $liveform->check_field_error('account_id'))
                        : $liveform->output_field(array(
                        'type' => 'select', 'id' => 'account_id', 'name' => 'account_id',
                        'class' => 'form-control', 'data-pg-combobox' => '', 'options' => $account_options))) . '
                    ' . erp_account_quick_link('#account_id', 'auto') . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="issue_date" class="form-label">' . lang('Date') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'issue_date', 'data-pg-date' => '', 'name' => 'issue_date',
                        'class' => 'form-control', 'size' => '10', 'maxlength' => '10',
                        'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="due_date" class="form-label">' . ($is_quote ? lang('Valid until') : ($is_order ? lang('Expected delivery') : lang('Due Date'))) . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'due_date', 'data-pg-date' => '', 'name' => 'due_date',
                        'class' => 'form-control', 'size' => '10', 'maxlength' => '10',
                        'autocomplete' => 'off')) . '
                    <div class="form-text">' . ($is_quote
                        ? h(lang(array('string' => 'Leave empty for {var:1} days from the date.', 'vars' => (int) ($options['valid_days'] ?? 30))))
                        : ($is_order ? lang('The day the goods should arrive; leave empty when none was agreed.')
                        : lang('Leave empty for the account\'s payment term, or the store default.'))) . '</div>
                </div>
                ' . $output_fx . '
            </div>
            ' . ($is_order ? '' : '<div class="row' . ($is_purchase ? '' : ' d-none') . '" data-erp-purchase-only>
                <div class="col-12 md:col-4 my-3">
                    <label for="supplier_invoice_no" class="form-label">' . lang('Supplier Invoice Number') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'supplier_invoice_no', 'name' => 'supplier_invoice_no',
                        'class' => 'form-control', 'maxlength' => '32', 'autocomplete' => 'off')) . '
                    <div class="form-text">' . lang('The number printed on the bill the supplier sent. Our own number comes from the purchase series.') . '</div>
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="supplier_invoice_date" class="form-label">' . lang('Supplier Invoice Date') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'supplier_invoice_date', 'data-pg-date' => '', 'name' => 'supplier_invoice_date',
                        'class' => 'form-control', 'size' => '10', 'maxlength' => '10',
                        'autocomplete' => 'off')) . '
                </div>
            </div>') . '
            <div class="row">
                <div class="col-12 my-3">
                    <label for="notes" class="form-label">' . lang('Notes') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'textarea', 'id' => 'notes', 'name' => 'notes',
                        'class' => 'form-control', 'rows' => '2', 'maxlength' => '5000')) . '
                    <div class="form-text">' . lang('Printed at the foot of the document.') . '</div>
                </div>
            </div>
        </div>
    </div>
    ' . get_date_picker_format() . pg_fields_script() . '
    <div class="card pg-card my-7">
        <div class="card-header bg-reset border-0 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h2 class="pg-title-section mb-0">' . lang('Lines') . '</h2>
            <div class="d-flex flex-wrap align-items-center gap-3 ms-auto">
                ' . (($withholding_shown || erp_turkish_features())
                    ? '<div class="form-field mb-0">
                    <div class="switch"><input class="" type="checkbox" role="switch" id="erp_withholding_on" data-erp-withholding-toggle aria-describedby="erp_withholding_hint"' . ($withholding_shown ? ' checked' : '') . ' /></div>
                    <label class="small" for="erp_withholding_on">' . lang('VAT withholding') . '</label>
                </div>'
                    : '') . '
                <div style="width: 16rem">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text"><i class="bi bi-upc-scan" aria-hidden="true"></i></span>
                        <input type="text" class="form-control" data-erp-barcode aria-describedby="erp_barcode_hint" autocomplete="off" placeholder="' . h(lang('Scan a barcode')) . '" aria-label="' . h(lang('Barcode')) . '" />
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-outline theme-secondary no-submit" data-erp-add-line><i class="bi bi-plus-lg me-3"></i>' . lang('Add line') . '</button>
            </div>
        </div>
        <div class="card-body">
            <div class="form-text mt-0 mb-3"><span id="erp_barcode_hint">' . lang('Scan a barcode or type a SKU and press Enter: the product lands on a line, or its quantity goes up by one.') . '</span>' . (($withholding_shown || erp_turkish_features())
                ? ' <span id="erp_withholding_hint">' . lang('The buyer pays part of the VAT to the tax office: pick the withholding code on each line it applies to.') . ' ' . lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Withholding'), lang('Withholding code and the share of the VAT the buyer pays to the tax office.')))) . '</span>'
                : '') . (erp_on_behalf_ready()
                ? ' <span id="erp_on_behalf_hint">' . h(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Paid on the customer\'s behalf'), erp_on_behalf_help())))) . '</span>'
                : '') . '</div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" data-erp-lines-table style="min-width:66rem">
                    <thead>
                        <tr>
                            <th style="width:2.5rem">#</th>
                            <th style="width:14%">' . lang('Product') . '</th>
                            <th style="min-width:12rem">' . lang('Description') . '</th>
                            <th class="text-end" style="width:7%">' . lang('Quantity') . '</th>
                            <th style="width:9%">' . lang('Unit') . '</th>
                            <th class="text-end" style="width:10%">' . lang('Unit price') . '</th>
                            <th class="text-end' . ($is_order ? ' d-none' : '') . '" style="width:6%">' . lang('Campaign %') . '</th>
                            <th class="text-end" style="width:6%">' . lang('Discount %') . '</th>
                            <th class="text-end" style="width:6%">' . h(erp_tax_label('percent')) . '</th>' . (erp_tax2_enabled() ? '
                            <th class="text-end" style="width:6%">' . h(erp_tax2_name() . ' %') . '</th>' : '') . '
                            <th style="width:8%" data-erp-withholding-col' . ($withholding_shown ? '' : ' class="d-none"') . '>' . lang('Withholding') . '</th>
                            <th class="text-end" style="width:10%">' . lang('Line total') . '</th>
                            <th style="width:2.5rem"></th>
                        </tr>
                    </thead>
                    <tbody data-erp-lines>' . $output_rows . '</tbody>
                </table>
            </div>
            <input type="hidden" name="lines_packed" value="" />
            <input type="hidden" name="lines_end" value="1" />
            <div class="form-text fg-emphasis-warning d-none" data-erp-reprice-note role="status" aria-live="polite"></div>
            <template data-erp-line-template>' . $output_template . '</template>
            <div class="form-text" id="erp_lines_columns_hint">' . ($is_order ? '' : lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Campaign %'), lang('The store\'s campaign on the product, applied before the typed discount. Clear it to sell at the list price.')))) . ' ') . lang(array('string' => '{var:1}: {var:2}', 'vars' => array(lang('Discount %'), $is_order ? lang('The discount the supplier gives on the line.') : lang('Your discount, applied on what the campaign leaves.')))) . '</div>
            <div class="form-text">' . lang('Amounts are in the document currency. Empty rows are ignored. Picking a product fills the line; everything on it stays editable.') . '</div>
        </div>
    </div>
    ' . ($columns ? '</div>
    <div class="col-12 2xl:col-3 order-2">
        <div class="position-sticky my-7" style="top:3.3rem">
    <div class="row">
        <div class="col-12 lg:col-5 2xl:col-12 ms-auto">
            <div class="card pg-card mb-7" data-erp-totals>' : '
    <div class="row">
        <div class="col-12 lg:col-5 ms-auto">
            <div class="card pg-card my-7" data-erp-totals>') . '
                <div class="card-body">
                    <div class="d-flex justify-content-between py-1">
                        <span>' . lang('Subtotal') . '</span><b data-erp-total="subtotal">&mdash;</b>
                    </div>
                    <div class="d-flex justify-content-between py-1">
                        <span>' . lang('Discount') . '</span><b data-erp-total="discount_total" data-erp-total-subtracted>&mdash;</b>
                    </div>
                    <div class="d-flex justify-content-between py-1">
                        <span>' . h(erp_tax_label('tax')) . '</span><b data-erp-total="tax_total">&mdash;</b>
                    </div>' . (erp_tax2_enabled() ? '
                    <div class="d-flex justify-content-between py-1">
                        <span>' . h(erp_tax2_name()) . '</span><b data-erp-total="tax2_total">&mdash;</b>
                    </div>' : '') . '
                    <div class="d-flex justify-content-between py-1' . ($withholding_shown ? '' : ' d-none') . '" data-erp-withholding-total>
                        <span>' . lang('VAT withholding') . '</span><b data-erp-total="withholding_total" data-erp-total-subtracted>&mdash;</b>
                    </div>
                    <div class="d-flex justify-content-between py-3 border-top h5 mb-0">
                        <span>' . lang('Total') . '</span><b data-erp-total="grand_total">&mdash;</b>
                    </div>
                    <div class="form-text text-end">' . ($is_quote
                        ? lang('A preview; the figures are worked out again when the quote is saved.')
                        : ($is_order
                            ? lang('A preview; the figures are worked out again when the purchase order is saved.')
                            : lang('A preview; the figures are worked out again when the invoice is saved.'))) . '</div>
                </div>
            </div>
        </div>
    </div>
    ' . ($columns ? ((string) ($options['status'] ?? '')) . '
        </div>
    </div>
    <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">' . ((string) ($options['save_bar'] ?? '')) . '</div>' : '') . '
    </div>
    ' . trim(erp_price_box_scripts()) . '
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/erp_invoice_editor.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js') . '"></script>';
}

/**
 * Prefill the header fields of an empty editor, or of a stored draft.
 *
 * Nothing is assigned when the form is already in the session: that is the
 * form coming back after a refused save, and what the operator typed wins.
 *
 * @param liveform   $liveform
 * @param array|null $invoice  erp_invoices row of the draft, or null for a new one
 * @param string     $direction  Default direction for a new invoice
 * @return void
 */
function erp_invoice_form_prefill($liveform, $invoice = null, $direction = 'sales')
{
    if ($liveform->field_in_session('issue_date')) {
        return;
    }

    $date_out = function ($date) {
        $date = (string) $date;
        return (($date !== '') && ($date !== '0000-00-00')) ? prepare_form_data_for_output($date, 'date') : '';
    };

    if (is_array($invoice)) {
        $base = erp_base_currency();
        $currency = strtoupper(trim((string) $invoice['currency']));

        $liveform->assign_field_value('direction', ((string) $invoice['direction'] === 'purchase') ? 'purchase' : 'sales');
        $liveform->assign_field_value('account_id', (string) (int) $invoice['account_id']);
        $liveform->assign_field_value('issue_date', $date_out($invoice['issue_date']));
        $liveform->assign_field_value('due_date', $date_out($invoice['due_date']));
        $liveform->assign_field_value('currency', $currency);
        // A rate the draft carries is shown; a draft saved without one keeps
        // the box empty so the issue date's recorded rate is used.
        $liveform->assign_field_value('exchange_rate', (($currency !== $base) && ((float) $invoice['exchange_rate'] > 0)) ? erp_fx_rate_out((float) $invoice['exchange_rate']) : '');
        $liveform->assign_field_value('supplier_invoice_no', (string) $invoice['supplier_invoice_no']);
        $liveform->assign_field_value('supplier_invoice_date', $date_out($invoice['supplier_invoice_date']));
        $liveform->assign_field_value('notes', (string) ($invoice['notes'] ?? ''));
        return;
    }

    $liveform->assign_field_value('direction', ($direction === 'purchase') ? 'purchase' : 'sales');
    $liveform->assign_field_value('issue_date', prepare_form_data_for_output(date('Y-m-d'), 'date'));
    // Left empty so the account's payment term applies when the form is
    // saved; a date typed here always wins over the term.
    $liveform->assign_field_value('due_date', '');
    $liveform->assign_field_value('currency', erp_base_currency());
    $liveform->assign_field_value('exchange_rate', '');
}

/**
 * Where a stored document's rate came from and the day it is of.
 *
 * A document that names its source is read by it. erp_purchase_orders has no
 * such column: there the rate is a recorded one when it equals one of the two
 * newest rates recorded up to the document's date. Two, because an order
 * written before its day's rate came in took the one before it. Any other
 * rate was entered by hand: its source is '' and its day the document's.
 *
 * @param array $stored  currency, exchange_rate, issue_date; exchange_rate_source and exchange_rate_date where kept
 * @return array  'source' and 'rate_date'
 */
function erp_invoice_form_rate_origin($stored)
{
    $issue_date = (string) ($stored['issue_date'] ?? '');

    if (array_key_exists('exchange_rate_source', $stored)) {
        return array('source' => (string) $stored['exchange_rate_source'], 'rate_date' => (string) ($stored['exchange_rate_date'] ?? $issue_date));
    }

    $day = $issue_date;

    for ($step = 0; $step < 2; $step++) {
        $recorded = erp_fx_rate_for($stored['currency'] ?? '', $day);

        if (!is_array($recorded)) {
            break;
        }

        if (erp_rate_same($recorded['rate'], $stored['exchange_rate'] ?? 0)) {
            return array('source' => (string) $recorded['source'], 'rate_date' => (string) $recorded['rate_date']);
        }

        $day = date('Y-m-d', strtotime($recorded['rate_date'] . ' -1 day'));
    }

    return array('source' => '', 'rate_date' => $issue_date);
}

/**
 * The stored rate an edited document keeps for erp_fx_rate_pick(): its rate
 * and source while the form still names its currency, nothing otherwise.
 *
 * @param array|null $stored    The stored document (currency, exchange_rate, exchange_rate_source)
 * @param string     $currency  The currency the form names
 * @return array  'rate' and 'source', or empty
 */
function erp_invoice_form_rate_kept($stored, $currency)
{
    if (!is_array($stored) || (strtoupper(trim((string) ($stored['currency'] ?? ''))) !== strtoupper(trim((string) $currency)))) {
        return array();
    }

    return array('rate' => (float) ($stored['exchange_rate'] ?? 0), 'source' => erp_invoice_form_rate_origin($stored)['source']);
}

/**
 * The rate a saved invoice, quote or purchase order form takes.
 *
 * The box of a stored draft shows the rate it took; when that is a recorded
 * rate, the figure follows the issue date instead of being read as typed by
 * hand. A rate entered by hand stays.
 *
 * @param float       $typed     The box, read with erp_fx_rate_in(); 0 when empty
 * @param array|false $recorded  erp_fx_rate_for() of the currency and issue date
 * @param string      $issue_date
 * @param array|null  $stored    The stored document; null for a new one
 * @param string      $currency  The currency the form names
 * @return array  erp_fx_rate_pick()
 */
function erp_invoice_form_rate($typed, $recorded, $issue_date, $stored, $currency)
{
    return erp_fx_rate_pick($typed, $recorded, $issue_date, erp_invoice_form_rate_kept($stored, $currency));
}

/**
 * Whether the rate box shows the recorded rate the stored document took, so
 * the editor marks it data-erp-rate-auto and refreshes it on a date change.
 *
 * @param string     $box       The rate box as shown
 * @param array|null $stored    The stored document; null for a new one
 * @param string     $currency  The currency the form names
 * @return bool
 */
function erp_invoice_form_rate_auto($box, $stored, $currency)
{
    $kept = erp_invoice_form_rate_kept($stored, $currency);
    $typed = erp_fx_rate_in($box);

    return !empty($kept) && ($typed > 0) && erp_fx_rate_source_recorded($kept['source'])
        && erp_rate_same($kept['rate'], $typed);
}

/**
 * The fields of the form that hold one value each: all of them but the lines.
 *
 * A screen hands them to pg_request_single_values() before it reads the post,
 * so one sent as an array (account_id[]=2) counts as not given: (int) read it
 * as account 1, (string) as the text "Array", and trim() stopped the request.
 *
 * @return array
 */
function erp_invoice_form_single_fields()
{
    return array('direction', 'account_id', 'currency', 'exchange_rate', 'issue_date', 'due_date', 'supplier_invoice_no', 'supplier_invoice_date', 'notes', 'lines_packed', 'erp_action');
}

/**
 * Read the posted form back into what erp_invoice_draft_save() takes.
 *
 * The rate of the issue date is used unless the operator typed another one;
 * a typed rate that matches the recorded one keeps the feed as its source.
 * With no rate typed and none recorded the result says so through
 * rate_missing, and the caller decides: a draft may be saved without one,
 * an issue may not.
 *
 * On a stored draft opened again ($stored), a rate box that still shows the
 * rate the draft took from the history follows the issue date
 * (erp_invoice_form_rate()).
 *
 * A form the server took only a part of (erp_invoice_form_cut()) ends the
 * request with an error page and saves nothing.
 *
 * @param liveform   $liveform
 * @param array      $user
 * @param array|null $stored  The stored draft, quote or purchase order; null for a new one
 * @return array ['success' => bool, 'data' => array, 'field' => string, 'error' => string, 'rate_missing' => bool]
 */
function erp_invoice_form_read($liveform, $user, $stored = null)
{
    // The cut lines are not kept in the session: the form would come back
    // with them, looking whole. The browser's own page still has them all.
    if (erp_invoice_form_cut($_POST)) {
        $liveform->remove_form();
        output_error(lang('The server did not accept the whole form, so nothing was saved. Save it with fewer lines, or ask the server administrator to raise the max_input_vars PHP setting in the php.ini file.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
    }

    erp_invoice_form_take_packed($liveform);

    $fail = function ($field, $message) {
        return array('success' => false, 'data' => array(), 'field' => $field, 'error' => $message, 'rate_missing' => false);
    };

    $date_in = function ($field, $required) use ($liveform, $fail) {
        $typed = trim((string) $liveform->get_field_value($field));
        if ($typed === '') {
            return $required ? date('Y-m-d') : '';
        }
        if (validate_date($typed) == false) {
            return null;
        }
        return prepare_form_data_for_input($typed, 'date');
    };

    $issue_date = $date_in('issue_date', true);
    if ($issue_date === null) {
        return $fail('issue_date', lang('Please enter a valid date.'));
    }

    $due_date = $date_in('due_date', false);
    if ($due_date === null) {
        return $fail('due_date', lang('Please enter a valid date.'));
    }
    if ($due_date === '') {
        $due_date = erp_account_due_date((int) $liveform->get_field_value('account_id'), $issue_date);
    }

    $direction = ((string) $liveform->get_field_value('direction') === 'purchase') ? 'purchase' : 'sales';

    $supplier_invoice_date = '';
    if ($direction === 'purchase') {
        $supplier_invoice_date = $date_in('supplier_invoice_date', false);
        if ($supplier_invoice_date === null) {
            return $fail('supplier_invoice_date', lang('Please enter a valid date.'));
        }
    }

    $base = erp_base_currency();
    $currency = erp_invoice_form_currency($liveform->get_field_value('currency'), erp_fx_enabled(), $stored, $base);

    $exchange_rate = 1.0;
    $rate_date = $issue_date;
    $rate_source = 'base';
    $rate_missing = false;

    if ($currency !== $base) {
        if (!erp_fx_currency_allowed($currency)) {
            return $fail('currency', lang('That currency is not enabled for the ERP.'));
        }

        // erp_fx_rate_in() keeps only digits and separators: 1,5,0 was
        // read as 15, 1e3 as 13 and -35 as 35.
        if (!erp_fx_rate_typed_ok($liveform->get_field_value('exchange_rate'))) {
            return $fail('exchange_rate', lang('Enter the exchange rate as a number.'));
        }

        $typed = erp_fx_rate_in($liveform->get_field_value('exchange_rate'));
        $pick = erp_invoice_form_rate($typed, erp_fx_rate_for($currency, $issue_date), $issue_date, $stored, $currency);

        $exchange_rate = $pick['rate'];
        $rate_date = $pick['rate_date'];
        $rate_source = $pick['source'];
        $rate_missing = $pick['missing'];
    }

    $posted_lines = $liveform->get_field_value('lines');
    $lines = array();

    if (is_array($posted_lines)) {
        if (count($posted_lines) > ERP_MANUAL_MAX_LINES) {
            return $fail('_error', lang(array('string' => 'An invoice can carry at most {var:1} lines.', 'vars' => ERP_MANUAL_MAX_LINES)));
        }

        // A box holding a minus sign or a letter reads as -1, which the line
        // checks (erp_manual_lines_build()) refuse on that box: the readers
        // drop such characters, and -3 would have saved as 3, 2O as 2.
        $number = function ($value, $reader) {
            return erp_typed_number_ok($value) ? $reader($value) : -1.0;
        };

        $ordered = erp_invoice_form_ordered($stored);
        $issuing = ((string) $liveform->get_field_value('erp_action') === 'issue');

        foreach (array_values($posted_lines) as $index => $line) {
            // One value per field: one posted as an array is not given,
            // rather than a line described as "Array".
            $line = pg_request_row_values($line);
            if (!erp_typed_price_ok($line['unit_price'] ?? '')) {
                return $fail('lines[' . $index . '][unit_price]', lang(array('string' => 'Line {var:1}: enter the unit price as a number.', 'vars' => $index + 1)));
            }
            $price_label = lang(array('string' => 'Line {var:1}: unit price', 'vars' => $index + 1));
            if (($refusal = erp_price_decimals_refusal($price_label, $line['unit_price'] ?? '', $currency, true, ERP_PRICE_DECIMALS)) !== '') {
                return $fail('lines[' . $index . '][unit_price]', $refusal);
            }
            $price = erp_price_typed($line['unit_price'] ?? '');
            $pair = erp_price_pair($price);
            $fine = ($pair['fine'] !== 0) ? array('unit_price_fine' => $pair['fine']) : array();
            // Until the site's update has run there is no column for it.
            if ($fine && !erp_invoice_lines_have_fine_price()) {
                return $fail('lines[' . $index . '][unit_price]', lang(array('string' => '{var:1}: {var:2} has more than two decimals. Enter the price of 100 or 1,000 and divide the quantity by it.', 'vars' => array($price_label, erp_price_text($price, '')))));
            }
            // Another product than the order's: a draft may wait for the
            // answer, an issue may not.
            $tie = erp_invoice_form_line_tie($line, $ordered);
            if ($issuing && $tie['asked'] && (erp_source_line_read($tie['source_line'])['answer'] === '')) {
                return $fail('lines[' . $index . '][replacement]', lang(array('string' => 'Line {var:1}: say whether the other product is a replacement or a wrong delivery.', 'vars' => $index + 1)));
            }
            $lines[] = array(
                'product_id' => (int) ($line['product_id'] ?? 0),
                'description' => (string) ($line['description'] ?? ''),
                'quantity' => $number($line['quantity'] ?? '', 'erp_quantity_in'),
                'unit_code' => (string) ($line['unit_code'] ?? 'C62'),
                'unit_price' => $pair['price'],
                'offer_id' => (int) ($line['offer_id'] ?? 0),
                'offer_discount_rate' => $number($line['offer_discount_rate'] ?? '', 'erp_fx_rate_in'),
                'discount_rate' => $number($line['discount_rate'] ?? '', 'erp_fx_rate_in'),
                'tax_rate' => $number($line['tax_rate'] ?? '', 'erp_fx_rate_in'),
                'tax2_rate' => $number($line['tax2_rate'] ?? '', 'erp_fx_rate_in'),
                'withholding_code' => trim((string) ($line['withholding_code'] ?? '')),
                'withholding_rate' => $number($line['withholding_rate'] ?? '', 'erp_fx_rate_in'),
                'source_line' => $tie['source_line'],
            ) + $fine;
        }

        // A line's mark is said only when the form said it: without the
        // field the server keeps the stored one (erp_on_behalf_fill()).
        foreach (array_values($posted_lines) as $index => $line) {
            $said = is_array($line) ? ($line['on_behalf'] ?? '') : '';
            if (is_string($said) && trim($said) !== '') {
                $lines[$index]['on_behalf'] = empty(trim($said)) ? 0 : 1;
            }
        }
    }

    return array(
        'success' => true,
        'field' => '',
        'error' => '',
        'rate_missing' => $rate_missing,
        'data' => array(
            'direction' => $direction,
            'account_id' => (int) $liveform->get_field_value('account_id'),
            'currency' => $currency,
            'exchange_rate' => $exchange_rate,
            'exchange_rate_date' => $rate_date,
            'exchange_rate_source' => $rate_source,
            'issue_date' => $issue_date,
            'due_date' => $due_date,
            'supplier_invoice_no' => (string) $liveform->get_field_value('supplier_invoice_no'),
            'supplier_invoice_date' => $supplier_invoice_date,
            'notes' => (string) $liveform->get_field_value('notes'),
            'lines' => $lines,
            'created_by' => (int) $user['id'],
        ),
    );
}

/**
 * The message shown when a foreign-currency document has no rate to use.
 *
 * @param string $currency
 * @param string $issue_date  Y-m-d
 * @return string
 */
function erp_invoice_form_rate_missing_message($currency, $issue_date)
{
    return lang(array(
        'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates or enter the rate.',
        'vars' => array($currency, prepare_form_data_for_output($issue_date, 'date')),
    ));
}
