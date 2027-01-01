<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the delivery note form: the cards add_erp_waybill.php draws, and the
 * reading of what comes back from them.
 *
 * The lines table is the invoice editor's, without the money columns: the
 * same markup and the same script, which only touches the fields it finds.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

// The unit list and the line editor's conventions are the invoice form's.
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
// The country select's options are the account card's.
require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');

/** Empty rows a fresh form opens with. */
if (!defined('ERP_WAYBILL_FORM_BLANK_ROWS')) {
    define('ERP_WAYBILL_FORM_BLANK_ROWS', 4);
}

/**
 * One line as a display row: what was typed, or a stored line written the way
 * the inputs read it.
 *
 * @param array $source  A posted lines[n] array, a stored erp_waybill_items
 *                       row, or a line from erp_waybill_data_from_order()
 * @return array
 */
function erp_waybill_form_line($source)
{
    // A field that came back as an array (lines[0][description][]=x) is
    // not given; the row is drawn with that box empty.
    $source = pg_request_row_values($source);

    $quantity = $source['quantity'] ?? '';
    if (is_int($quantity) || is_float($quantity)) {
        $quantity = rtrim(rtrim(number_format((float) $quantity, 4, '.', ''), '0'), '.');
        $quantity = ($quantity === '') ? '0' : $quantity;
    } elseif (is_string($quantity) && preg_match('/^\d+\.\d{4}$/', $quantity) === 1) {
        // A DECIMAL(15,4) read back from the table.
        $quantity = rtrim(rtrim($quantity, '0'), '.');
    }

    return array(
        'product_id' => (int) ($source['product_id'] ?? 0),
        'product_name' => trim((string) ($source['product_name'] ?? '')),
        'description' => trim((string) ($source['description'] ?? '')),
        'quantity' => trim((string) $quantity),
        'unit_code' => trim((string) ($source['unit_code'] ?? 'C62')),
    );
}

/**
 * The rows to show: what was posted when the form came back refused,
 * otherwise the rows handed in (an order's items), otherwise blank rows.
 *
 * @param liveform $liveform
 * @param array    $given  Lines to start from
 * @return array
 */
function erp_waybill_form_lines($liveform, $given = array())
{
    $posted = $liveform->get_field_value('lines');
    $rows = array();

    if (is_array($posted) && !empty($posted)) {
        foreach (array_slice(array_values($posted), 0, ERP_WAYBILL_MAX_LINES) as $line) {
            $rows[] = erp_waybill_form_line($line);
        }
    } else {
        foreach ((array) $given as $line) {
            $rows[] = erp_waybill_form_line($line);
        }
    }

    while (count($rows) < ERP_WAYBILL_FORM_BLANK_ROWS) {
        $rows[] = erp_waybill_form_line(array());
    }

    return $rows;
}

/**
 * One editable line. The same markup serves the rendered rows and the
 * <template> the editor script clones.
 *
 * @param liveform   $liveform
 * @param int|string $index  Row index, or the placeholder for the template
 * @param array      $line   Display row
 * @return string
 */
function erp_waybill_form_line_row($liveform, $index, $line)
{
    $name = function ($field) use ($index) {
        return 'lines[' . $index . '][' . $field . ']';
    };
    $id = function ($field) use ($index) {
        return 'line_' . $field . '_' . $index;
    };

    $unit_codes = erp_waybill_unit_choices();
    $unit_options = array();
    foreach ($unit_codes as $code => $label) {
        $unit_options[h($code . ' - ' . $label)] = $code;
    }
    $unit_code = (string) $line['unit_code'];
    if (($unit_code !== '') && !isset($unit_codes[$unit_code])) {
        $unit_options[h($unit_code)] = $unit_code;
    }

    return '
            <tr class="erp-line" data-erp-line>
                <td class="fg-secondary align-middle text-nowrap" data-erp-line-no>' . (is_int($index) ? ($index + 1) : '') . '</td>
                <td class="position-relative">
                    <input type="hidden" name="' . h($name('product_id')) . '" value="' . (int) $line['product_id'] . '" data-erp-product-id />
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => $id('product_search'), 'name' => $name('product_name'),
                        'value' => $line['product_name'],
                        'class' => 'form-control form-control-sm erp-product-search', 'maxlength' => '100', 'autocomplete' => 'off',
                        'placeholder' => lang('Search products'), 'aria-label' => lang('Product'))) . '
                    <div class="menu shadow-sm" id="' . h($id('product_results')) . '" data-erp-product-results></div>
                    <div class="form-text small mt-1" data-erp-product-hint></div>
                </td>
                <td>' . $liveform->output_field(array(
                    'type' => 'text', 'id' => $id('description'), 'name' => $name('description'),
                    'value' => $line['description'],
                    'class' => 'form-control form-control-sm', 'maxlength' => '255', 'autocomplete' => 'off',
                    'aria-label' => lang('Description'))) . '</td>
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
                <td class="align-middle text-end">
                    <button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-erp-remove-line title="' . lang('Remove line') . '" aria-label="' . lang('Remove line') . '"><i class="bi bi-x-lg"></i></button>
                </td>
            </tr>';
}

/**
 * The recipient's country select, label => code: the options of the account
 * card's select (erp_account_form_country_options(): named and sorted in the
 * panel's language) with the store's own country first.
 *
 * @param array  $rows          countries rows (code, name)
 * @param string $default_code  The store's country, '' when it chose none
 * @return array  h()'d label => code; Turkey alone when the store lists none
 */
function erp_waybill_country_options(array $rows, $default_code)
{
    $options = erp_account_form_country_options($rows, $default_code);
    unset($options['—']);

    $label = array_search(strtoupper((string) $default_code), $options, true);

    if ($label !== false) {
        $options = array($label => $options[$label]) + $options;
    }

    return !empty($options) ? $options : array('TR' => 'TR');
}

/**
 * Put the values of a note-to-be into the form, unless the form is already
 * carrying what the operator typed into a save that came back refused.
 *
 * @param liveform $liveform
 * @param array    $data  See erp_waybill_header_build(); dates Y-m-d
 * @return void
 */
function erp_waybill_form_prefill($liveform, $data)
{
    if ($liveform->field_in_session('account_id')) {
        return;
    }

    $date_out = function ($date) {
        $date = (string) $date;
        return ($date !== '' && $date !== '0000-00-00') ? prepare_form_data_for_output($date, 'date') : '';
    };

    $liveform->assign_field_value('account_id', (string) (int) ($data['account_id'] ?? 0));
    $liveform->assign_field_value('order_id', (string) (int) ($data['order_id'] ?? 0));
    $liveform->assign_field_value('invoice_id', (string) (int) ($data['invoice_id'] ?? 0));
    $liveform->assign_field_value('ship_to_id', (string) (int) ($data['ship_to_id'] ?? 0));
    $liveform->assign_field_value('issue_date', $date_out($data['issue_date'] ?? date('Y-m-d')));
    $liveform->assign_field_value('ship_date', $date_out($data['ship_date'] ?? ''));
    $liveform->assign_field_value('ship_time', (string) ($data['ship_time'] ?? ''));

    foreach (array('carrier_title', 'carrier_vkn', 'plate', 'driver_name', 'driver_tckn',
        'ship_to_title', 'ship_to_address', 'ship_to_district', 'ship_to_city', 'ship_to_state', 'notes') as $field) {
        $liveform->assign_field_value($field, (string) ($data[$field] ?? ''));
    }

    $country = strtoupper(trim((string) ($data['ship_to_country'] ?? '')));
    $liveform->assign_field_value('ship_to_country', ($country !== '') ? $country : erp_default_country_code());
}

/**
 * The attributes of the line editor's box: the element the editor script
 * (erp_invoice_editor.js) starts from, holding its settings and texts.
 * erp_waybill_form_cards() puts them on its own box; a screen with a form
 * column puts them on the column and asks for the cards without the box.
 *
 * @return string  The attributes, escaped, for inside a start tag
 */
function erp_waybill_form_editor_attributes()
{
    return 'id="erp_waybill_editor"
         data-erp-editor
         data-products-url="get_erp_products.php"
         data-max-lines="' . (int) ERP_WAYBILL_MAX_LINES . '"
         data-decimal-comma="' . (erp_decimal_comma() ? '1' : '0') . '"
         data-text-no-results="' . lang('No products match.') . '"
         data-text-stock="' . h(lang('In stock: {var:1}')) . '"
         data-text-no-stock-tracking="' . h(lang('Stock not tracked')) . '"
         data-text-out-of-stock="' . h(lang('Out of stock')) . '"
         data-text-disabled="' . h(lang('not on sale')) . '"
         data-text-sku="' . h(lang('SKU')) . '"
         data-text-over-stock="' . h(lang('More than is in stock ({var:1}).')) . '"
         data-text-max-lines="' . lang(array('string' => 'A delivery note can carry at most {var:1} lines.', 'vars' => ERP_WAYBILL_MAX_LINES)) . '"';
}

/**
 * The cards of the form. The screen prints pg_picker_script() for the
 * account field.
 *
 * @param liveform $liveform
 * @param array    $options  lines (display rows), order (the orders row when
 *                           the note is for an order), invoice (the
 *                           erp_invoices row when the note is for an invoice),
 *                           aside (false leaves out the order or invoice note
 *                           and the Notes card, drawn by
 *                           erp_waybill_form_aside_cards() in a status column),
 *                           wrap (false leaves out the editor's box: the
 *                           caller's form column carries
 *                           erp_waybill_form_editor_attributes(), so the
 *                           cards stand straight in the column)
 * @return string  HTML
 */
function erp_waybill_form_cards($liveform, $options = array())
{
    $lines = isset($options['lines']) ? (array) $options['lines'] : erp_waybill_form_lines($liveform);
    $with_aside = !isset($options['aside']) || $options['aside'];
    $wrap = !isset($options['wrap']) || $options['wrap'];

    $output_rows = '';
    foreach (array_values($lines) as $index => $line) {
        $output_rows .= erp_waybill_form_line_row($liveform, $index, $line);
    }

    $output_template = erp_waybill_form_line_row($liveform, '__INDEX__', erp_waybill_form_line(array()));

    $output_order = $with_aside ? erp_waybill_form_source($options, 'alert') : '';

    return ($wrap ? '
    <div ' . erp_waybill_form_editor_attributes() . '>' : '') . '
    <div class="card my-7">
        <div class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Delivery Note') . '
        </div>
        <div class="card-body">
            <div class="row">' . $output_order . '
                <div class="col-12 md:col-6 my-3">
                    <label for="account_id_search" class="form-label">' . lang('Account') . '</label>
                    ' . pg_picker_erp_account_field($liveform->get_field_value('account_id'), $liveform->check_field_error('account_id')) . '
                    ' . erp_account_quick_link('#account_id', 'customer') . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="issue_date" class="form-label">' . lang('Date') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'issue_date', 'data-pg-date' => '', 'name' => 'issue_date',
                        'class' => 'form-control', 'size' => '10', 'maxlength' => '10',
                        'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="ship_date" class="form-label">' . lang('Shipment Date') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'ship_date', 'data-pg-date' => '', 'name' => 'ship_date',
                        'class' => 'form-control', 'size' => '10', 'maxlength' => '10',
                        'autocomplete' => 'off')) . '
                    <div class="form-text">' . lang('Empty means the date above.') . '</div>
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="ship_time" class="form-label">' . lang('Shipment Time') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'ship_time', 'data-pg-time' => 'hh:mm', 'name' => 'ship_time',
                        'class' => 'form-control', 'size' => '5', 'maxlength' => '5',
                        'autocomplete' => 'off')) . '
                </div>
            </div>
        </div>
    </div>
    ' . get_date_picker_format() . pg_fields_script() . pg_places_suggest_script() . '
    <div class="card my-7">
        <div class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Delivered to') . '
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-12 my-3">
                    <label for="ship_to_title" class="form-label">' . lang('Recipient') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'ship_to_title', 'name' => 'ship_to_title',
                        'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off')) . '
                    <div class="form-text">' . lang('Empty means the account itself.') . '</div>
                </div>
                <div class="col-12 my-3">
                    <label for="ship_to_address" class="form-label">' . lang('Address') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'ship_to_address', 'name' => 'ship_to_address',
                        'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off')) . '
                </div>
            </div>
            <div class="row">
                <div class="col-12 md:col-3 my-3"' . pg_places_input_attrs('ship_to_country', 'ship_to_city') . '>
                    <label for="ship_to_district" class="form-label">' . lang('District') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'ship_to_district', 'name' => 'ship_to_district',
                        'class' => 'form-control', 'maxlength' => '100', 'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="ship_to_city" class="form-label" data-label-tr="' . h(lang('Province')) . '" data-label-other="' . h(lang('City')) . '">' . h(lang(erp_address_city_label_key((string) $liveform->get_field_value('ship_to_country')))) . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'ship_to_city', 'name' => 'ship_to_city',
                        'class' => 'form-control', 'maxlength' => '100', 'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 md:col-3 my-3' . ((strtoupper((string) $liveform->get_field_value('ship_to_country')) === 'TR') ? ' d-none' : '') . '" id="ship_to_state_box">
                    <label for="ship_to_state" class="form-label">' . lang('State / Province') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'ship_to_state', 'name' => 'ship_to_state',
                        'class' => 'form-control', 'maxlength' => '100', 'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="ship_to_country" class="form-label">' . lang('Country') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'select', 'id' => 'ship_to_country', 'name' => 'ship_to_country',
                        'class' => 'form-control', 'options' => erp_waybill_country_options(
                            (array) db_items("SELECT code, name FROM countries WHERE code <> '' ORDER BY id"), erp_default_country_code()))) . '
                    <script>
                    (function () {
                        // A Turkish address has no state: the province is the
                        // city field, labelled İl.
                        var select = document.getElementById("ship_to_country");
                        var box = document.getElementById("ship_to_state_box");
                        var city = document.querySelector("label[for=ship_to_city]");
                        if (select && box) {
                            select.addEventListener("change", function () {
                                box.classList.toggle("d-none", select.value === "TR");
                                if (city) {
                                    city.textContent = city.getAttribute((select.value === "TR") ? "data-label-tr" : "data-label-other");
                                }
                            });
                        }
                    })();
                    </script>
                </div>
            </div>
        </div>
    </div>

    <div class="card my-7">
        <div class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Transport') . '
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-12 my-3">
                    <label for="carrier_title" class="form-label">' . lang('Carrier') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'carrier_title', 'name' => 'carrier_title',
                        'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off')) . '
                    <div class="form-text">' . lang('The shipping company, or the store itself when its own vehicle delivers.') . '</div>
                </div>
                <div class="col-12 md:col-4 my-3">
                    <label for="carrier_vkn" class="form-label">' . ((erp_account_country('') === 'TR') ? lang('Carrier VKN') : lang('Carrier tax number')) . '</label>
                    ' . $liveform->output_field(array_merge(array(
                        'type' => 'text', 'id' => 'carrier_vkn', 'name' => 'carrier_vkn',
                        'class' => 'form-control', 'maxlength' => (erp_account_country('') === 'TR') ? '11' : '32', 'autocomplete' => 'off'),
                        (erp_account_country('') === 'TR') ? array('inputmode' => 'numeric') : array())) . '
                </div>
                <div class="col-12 md:col-4 my-3">
                    <label for="plate" class="form-label">' . (lang(array('string' => 'Plate (of a vehicle)', 'if_known' => true)) ?? lang('Plate')) . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'plate', 'name' => 'plate',
                        'class' => 'form-control', 'maxlength' => '20', 'autocomplete' => 'off')) . '
                </div>
            </div>
            <div class="row">
                <div class="col-12 my-3">
                    <label for="driver_name" class="form-label">' . lang('Driver') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'driver_name', 'name' => 'driver_name',
                        'class' => 'form-control', 'maxlength' => '100', 'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 pg-field-span-4 my-3">
                    <label for="driver_tckn" class="form-label">' . lang('Driver ID No') . '</label>
                    ' . $liveform->output_field(array_merge(array(
                        'type' => 'text', 'id' => 'driver_tckn', 'name' => 'driver_tckn',
                        'class' => 'form-control', 'maxlength' => (erp_account_country('') === 'TR') ? '11' : '32', 'autocomplete' => 'off'),
                        (erp_account_country('') === 'TR') ? array('inputmode' => 'numeric') : array())) . '
                </div>
            </div>
        </div>
    </div>

    <div class="card my-7">
        <div class="card-header bg-reset border-0 pg-title-section d-flex flex-wrap justify-content-between align-items-center gap-3">
            <span>' . lang('Lines') . '</span>
            <button type="button" class="btn btn-sm btn-outline theme-secondary no-submit" data-erp-add-line><i class="bi bi-plus-lg me-3"></i>' . lang('Add line') . '</button>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" data-erp-lines-table style="min-width:55rem">
                    <thead>
                        <tr>
                            <th style="width:3rem">#</th>
                            <th style="min-width:14rem">' . lang('Product') . '</th>
                            <th style="min-width:16rem">' . lang('Description') . '</th>
                            <th style="width:8rem" class="text-end">' . lang('Quantity') . '</th>
                            <th style="width:11rem">' . lang('Unit') . '</th>
                            <th style="width:3rem"></th>
                        </tr>
                    </thead>
                    <tbody data-erp-lines>' . $output_rows . '</tbody>
                </table>
            </div>
            <template data-erp-line-template>' . $output_template . '</template>
        </div>
        <div class="card-footer bg-reset border-0">
            <div class="form-text">' . lang('Choose a product to fill the description, or type a description; the quantity is what is on the vehicle. Prices are not part of a delivery note; they come when it is invoiced.') . '</div>
        </div>
    </div>

    ' . ($with_aside ? erp_waybill_form_notes_card($liveform) : '') . '
    ' . ($wrap ? '</div>' : '') . '
    ' . trim(erp_price_box_scripts()) . '
    <script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/erp_invoice_editor.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js') . '"></script>';
}

/**
 * What the note is for, when it is for an order or an invoice.
 *
 * @param array  $options  order, invoice: as erp_waybill_form_cards() takes them;
 *                         address, address_url: which of the order's several
 *                         addresses the note is for, and where to pick another;
 *                         units: erp_waybill_units_state() of the address, or null
 * @param string $kind     alert: a row of the Delivery Note card; card: a
 *                         card of its own for a status column
 * @return string  HTML, empty for a note written by hand
 */
function erp_waybill_form_source($options, $kind = 'alert')
{
    $order = isset($options['order']) && is_array($options['order']) ? $options['order'] : null;
    $invoice = isset($options['invoice']) && is_array($options['invoice']) ? $options['invoice'] : null;

    if ($order !== null) {
        $icon = 'bi-cart';
        $text = h(lang(array('string' => 'For order #{var:1}. The goods and the address are the order\'s; the ship date and the carrier are what the order screen recorded. Correct anything that differs from what left the door.', 'vars' => (string) $order['order_number'])))
            . (($invoice !== null) ? ' ' . h(lang(array('string' => 'The note is tied to invoice {var:1}.', 'vars' => (string) $invoice['full_number']))) : '');

        // One of the order's several addresses, and the way to another.
        if ((string) ($options['address'] ?? '') !== '') {
            $text .= ' ' . h(lang(array('string' => 'This note is for the address of {var:1} only.', 'vars' => (string) $options['address'])))
                . (((string) ($options['address_url'] ?? '') !== '') ? ' <a href="' . h($options['address_url']) . '">' . lang('Choose another address') . '</a>' : '');
        }

        // Goods that go in parts: why the lines hold fewer than was ordered.
        $units = $options['units'] ?? null;

        if (is_array($units) && $units['numbers']) {
            $text .= ' ' . h(lang(array('string' => 'On delivery note {var:1}: {var:2} of {var:3}. This one takes from the rest.',
                'vars' => array(implode(', ', $units['numbers']), erp_quantity_text($units['noted']), erp_quantity_text($units['total'])))));
        } elseif (is_array($units) && !$units['waits'] && !$units['absent'] && ($units['offered'] < $units['left'])) {
            $text .= ' ' . h(lang(array('string' => 'Recorded as sent: {var:1} of {var:2}. The note lists those.', 'vars' => array(erp_quantity_text($units['offered']), erp_quantity_text($units['left'])))));
        }

        if (is_array($units) && ($units['waits'] || $units['absent'])) {
            $text .= ' ' . h(erp_waybill_units_waits_text($units));
        }
    } elseif ($invoice !== null) {
        $icon = 'bi-receipt';
        $text = h(lang(array('string' => 'For invoice {var:1}. The goods are its lines; the address is the account\'s. Say how they went and correct what differs.', 'vars' => (string) $invoice['full_number'])));
    } else {
        return '';
    }

    if ($kind === 'card') {
        return '
    <div class="card my-7">
        <div class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Source') . '
        </div>
        <div class="card-body">
            <i class="bi ' . $icon . ' me-3" aria-hidden="true"></i>' . $text . '
        </div>
    </div>';
    }

    return '
                <div class="col-12 my-3">
                    <div class="alert theme-secondary mb-0 py-3">
                        <i class="bi ' . $icon . ' me-3"></i>' . $text . '
                    </div>
                </div>';
}

/**
 * The Notes card: one free text box, short enough for a status column.
 *
 * @param liveform $liveform
 * @return string  HTML
 */
function erp_waybill_form_notes_card($liveform)
{
    return '
    <div class="card my-7">
        <div class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Notes') . '
        </div>
        <div class="card-body">
            ' . $liveform->output_field(array(
                'type' => 'textarea', 'id' => 'notes', 'name' => 'notes',
                'class' => 'form-control', 'rows' => '2', 'maxlength' => '5000',
                'aria-label' => lang('Notes'))) . '
            <div class="form-text">' . lang('Printed at the foot of the document.') . '</div>
        </div>
    </div>';
}

/**
 * The cards of a status column beside erp_waybill_form_cards() drawn with
 * aside false: what the note is for, then its Notes.
 *
 * @param liveform $liveform
 * @param array    $options  order, invoice: as erp_waybill_form_cards() takes them
 * @return string  HTML
 */
function erp_waybill_form_aside_cards($liveform, $options = array())
{
    return erp_waybill_form_source($options, 'card') . erp_waybill_form_notes_card($liveform);
}

/**
 * Read the form back into the data erp_waybill_create() takes.
 *
 * @param liveform $liveform
 * @param array    $user
 * @return array ['success' => bool, 'data' => array, 'field' => string, 'error' => string]
 */
function erp_waybill_form_read($liveform, $user)
{
    $fail = function ($field, $message) {
        return array('success' => false, 'data' => array(), 'field' => $field, 'error' => $message);
    };

    $date_in = function ($field) use ($liveform) {
        $typed = trim((string) $liveform->get_field_value($field));
        if ($typed === '') {
            return '';
        }
        if (validate_date($typed) == false) {
            return null;
        }
        return prepare_form_data_for_input($typed, 'date');
    };

    $issue_date = $date_in('issue_date');
    if ($issue_date === null) {
        return $fail('issue_date', lang('Please enter a valid date.'));
    }

    $ship_date = $date_in('ship_date');
    if ($ship_date === null) {
        return $fail('ship_date', lang('Please enter a valid shipment date.'));
    }

    $lines = $liveform->get_field_value('lines');

    $data = array(
        'account_id' => (int) $liveform->get_field_value('account_id'),
        'order_id' => (int) $liveform->get_field_value('order_id'),
        'invoice_id' => (int) $liveform->get_field_value('invoice_id'),
        'ship_to_id' => (int) $liveform->get_field_value('ship_to_id'),
        'issue_date' => ($issue_date !== '') ? $issue_date : date('Y-m-d'),
        'ship_date' => $ship_date,
        'ship_time' => trim((string) $liveform->get_field_value('ship_time')),
        'carrier_title' => (string) $liveform->get_field_value('carrier_title'),
        'carrier_vkn' => (string) $liveform->get_field_value('carrier_vkn'),
        'plate' => (string) $liveform->get_field_value('plate'),
        'driver_name' => (string) $liveform->get_field_value('driver_name'),
        'driver_tckn' => (string) $liveform->get_field_value('driver_tckn'),
        'ship_to_title' => (string) $liveform->get_field_value('ship_to_title'),
        'ship_to_address' => (string) $liveform->get_field_value('ship_to_address'),
        'ship_to_district' => (string) $liveform->get_field_value('ship_to_district'),
        'ship_to_city' => (string) $liveform->get_field_value('ship_to_city'),
        'ship_to_state' => (string) $liveform->get_field_value('ship_to_state'),
        'ship_to_country' => (string) $liveform->get_field_value('ship_to_country'),
        'notes' => (string) $liveform->get_field_value('notes'),
        'lines' => is_array($lines) ? $lines : array(),
        'created_by' => (int) ($user['id'] ?? 0),
    );

    return array('success' => true, 'data' => erp_waybill_ship_to_default($data), 'field' => '', 'error' => '');
}
