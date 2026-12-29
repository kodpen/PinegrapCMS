<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name Pinegrap.
 * The final LiveSite update (2019) has been integrated into Pinegrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_fields_printed.php');

$user = validate_user();
$sees_orders = pg_pick_user_sees_orders($user);

// The "Packing only" right alone prints the slips pg_pack_slip_ids() gives.
if ($sees_orders || !pg_pick_user_can($user)) {
    validate_ecommerce_access($user);
}

// The recipient is one value; one sent as an array (?ship_to_id[]=x) counts
// as not given: it ended in an error page.
pg_request_single_values(array('ship_to_id'));

$slip_id = (string) ($_GET['ship_to_id'] ?? '');

// An address whose slip this user may not print answers as one that is not
// there.
if (!$sees_orders && (!ctype_digit($slip_id) || !pg_pack_slip_ids($user, array($slip_id)))) {
    output_error(lang('The recipient could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}

// Get ship to info.
$query =
    "SELECT
        ship_tos.id,
        ship_tos.order_id,
        ship_tos.salutation,
        ship_tos.first_name,
        ship_tos.last_name,
        ship_tos.company,
        ship_tos.address_1,
        ship_tos.address_2,
        " . (pg_ship_to_district_ready() ? "ship_tos.district," : "") . "
        ship_tos.city,
        ship_tos.state,
        ship_tos.zip_code,
        ship_tos.country,
        ship_tos.phone_number,
        ship_tos.arrival_date,
        ship_tos.delivery_date,
        ship_tos.shipping_method_code,
        shipping_methods.name AS shipping_method_name
    FROM ship_tos
    LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
    WHERE ship_tos.id = ?";
$result = db_q($query, array((string) ($_GET['ship_to_id'] ?? ''))) or output_error('Query failed.');

// If the ship to does not exist, then output error.
if (mysqli_num_rows($result) == 0) {
    output_error(lang('The recipient could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);

// Otherwise the ship to exists, so store info.
} else {
    $ship_to = mysqli_fetch_assoc($result);
}

// Get order info.
$query =
    "SELECT
        order_number,
        order_date,
        status,
        notes
    FROM orders
    WHERE orders.id = ?";
$result = db_q($query, array((string) $ship_to['order_id'])) or output_error('Query failed.');
$order = mysqli_fetch_assoc($result);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

$output_ship_to_address = pg_address_html(array('country_label' => pg_order_view_country($ship_to['country'])) + $ship_to, 'slip');
$output_ship_to_phone_number = '';

// If there is a ship to phone number, then output it.
if ($ship_to['phone_number'] != '') {
    $output_ship_to_phone_number = '<br />' . lang('Phone') . ': ' . pg_rtl_isolate(h($ship_to['phone_number']));
}

$output_shipping_method = '';

if ($ship_to['shipping_method_name'] != '') {
    $output_shipping_method = pg_rtl_isolate(h($ship_to['shipping_method_name']));

} else {
    $output_shipping_method = pg_rtl_isolate(h($ship_to['shipping_method_code']));
}

// The day the goods are awaited: whoever packs or drives reads it here.
$output_slip_days = '';

foreach (pg_pick_slip_days($ship_to['arrival_date'], $ship_to['delivery_date']) as $slip_day => $slip_date) {
    $output_slip_days .= '<p>' . h(($slip_day === 'requested') ? lang('Requested Arrival Date') : lang('Delivery Date')) . ': <strong>'
        . h(get_absolute_time(array('timestamp' => strtotime($slip_date), 'type' => 'date', 'format' => 'plain_text'))) . '</strong></p>';
}

// What the buyer answered on the shipping form for this recipient: a gift
// note asked there is for the person who packs the parcel.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/recipient_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
$order_forms = pg_order_form_parts($ship_to['order_id']);
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');
$order_units_back = pg_orders_units_back(array($ship_to['order_id']));
$output_ship_to_answers = pg_recipient_answers_html(pg_pack_rows_shown(pg_recipient_answers_rows($ship_to['id']), $sees_orders));

// The product form's answers as the Pack screen shows them to the "Packing
// only" right alone.
$packer_forms = $sees_orders ? array() : pg_recipient_line_forms(pg_pack_rows_shown(pg_recipient_line_rows($ship_to['id']), false));

// What the buyer wrote with the order: it stands on the slip of each of its
// recipients, since nothing says which parcel it is about.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
$output_order_note = pg_order_note_print_html(pg_pack_order_note($order['notes'], $sees_orders), '<strong>' . h(lang('Buyer\'s note')) . '</strong>', 'slip_note');

// A slip printed or opened after the order was cancelled must not send it.
$output_cancelled = pg_pick_order_cancelled($order['status'])
    ? '<p class="slip_cancelled" role="alert">' . h(lang('This order was cancelled. Do not send this parcel.')) . '</p>'
    : '';

$number_of_columns = 3;

$output_custom_field_1_heading = '';

// If the first custom product field prints for the buyer, then output heading for it.
if (pg_product_field_printed(1)) {
    $number_of_columns++;

    $output_custom_field_1_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL) . '</th>';
}

$output_custom_field_2_heading = '';

// If the second custom product field prints for the buyer, then output heading for it.
if (pg_product_field_printed(2)) {
    $number_of_columns++;

    $output_custom_field_2_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL) . '</th>';
}

$output_custom_field_3_heading = '';

// If the third custom product field prints for the buyer, then output heading for it.
if (pg_product_field_printed(3)) {
    $number_of_columns++;

    $output_custom_field_3_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL) . '</th>';
}

$output_custom_field_4_heading = '';

// If the fourth custom product field prints for the buyer, then output heading for it.
if (pg_product_field_printed(4)) {
    $number_of_columns++;

    $output_custom_field_4_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL) . '</th>';
}

// Get all order items for this ship to.
$query =
    "SELECT
        order_items.id,
        order_items.product_name AS name,
        " . pg_order_line_title_sql() . " AS short_description,
        order_items.quantity,
        products.custom_field_1,
        products.custom_field_2,
        products.custom_field_3,
        products.custom_field_4,
        products.form,
        products.form_name,
        products.form_label_column_width,
        products.form_quantity_type
    FROM order_items
    LEFT JOIN products ON order_items.product_id = products.id
    WHERE order_items.ship_to_id = ?
    ORDER BY order_items.id ASC";
$result = db_q($query, array((string) $ship_to['id'])) or output_error('Query failed.');
$order_items = mysqli_fetch_items($result);

// A bundle has no shelf of its own: the paper names what goes into the box, as
// the pick list and Pack do.
$bundle_components = pg_pick_pack_goods(pg_pick_pack_bundle_components(array_column($order_items, 'id')));

// The box holds what is still to send: a line refunded whole is not on the
// slip, one refunded in part counts for what is left. The paper of an address
// already sent shows what was sent.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
$slip_units = pg_pack_addresses_units(array((int) $ship_to['id']))[(int) $ship_to['id']] ?? null;

// The sender: today's company while something is still to send, the one of the
// day the address's goods left once all of it was sent.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');
$company = pg_company_at(($slip_units && $slip_units['sent_off']) ? pg_company_shipped_moment((int) $ship_to['order_id'], (int) $ship_to['id']) : 0);

$output_order_item_rows = '';

if ($slip_units && $slip_units['all_refunded']) {
    $output_order_item_rows = '<tr><td colspan="' . $number_of_columns . '">' . h(lang('Everything on this address was refunded before sending: nothing is left to pack.')) . '</td></tr>';
}

// A box closed short holds less than the lines below say.
$slip_missing = pg_pack_slip_missing((int) $ship_to['id']);
// What is not in the shop is not in the box: each line says so.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
$slip_states = array();
// An address that leaves in several parcels: the units in this one.
$slip_parcel = array();

if (pg_pick_waves_ready() && $slip_units && !$slip_units['all_refunded']) {
    $slip_read = pg_pack_slip_read((int) $ship_to['id']);
    $slip_parcel = $slip_read['parcel'];
    $slip_states = $slip_units['done'] ? array() : $slip_read['states'];
}

$output_slip_missing = ($slip_missing !== '') ? '<div class="slip_missing">' . h($slip_missing) . '</div>' : '';

// Loop through all order items in order to output them.
foreach ($order_items as $order_item) {
    // The buyer answered a form for each piece ordered.
    $ordered_quantity = $order_item['quantity'];
    $order_item['quantity'] = $slip_units['lines'][(int) $order_item['id']]['want'] ?? $ordered_quantity;
    $slip_line = $slip_parcel[(int) $order_item['id']] ?? null;

    if ($slip_line) {
        // What waits for its goods is named, and stands with none in the box.
        $order_item['quantity'] = (array_sum($slip_line['parts']) > 0 || implode('', $slip_states[(int) $order_item['id']] ?? array()) !== '')
            ? $slip_line['quantity'] : -1;
    }

    if ((int) $order_item['quantity'] < ($slip_line ? 0 : 1)) {
        continue;
    }

    $output_custom_field_1_cell = '';

    // If the first custom product field prints for the buyer, then output cell for it.
    if (pg_product_field_printed(1)) {
        $output_custom_field_1_cell = '<td>' . pg_rtl_isolate(h($order_item['custom_field_1'])) . '</td>';
    }

    $output_custom_field_2_cell = '';

    // If the second custom product field prints for the buyer, then output cell for it.
    if (pg_product_field_printed(2)) {
        $output_custom_field_2_cell = '<td>' . pg_rtl_isolate(h($order_item['custom_field_2'])) . '</td>';
    }

    $output_custom_field_3_cell = '';

    // If the third custom product field prints for the buyer, then output cell for it.
    if (pg_product_field_printed(3)) {
        $output_custom_field_3_cell = '<td>' . pg_rtl_isolate(h($order_item['custom_field_3'])) . '</td>';
    }

    $output_custom_field_4_cell = '';

    // If the fourth custom product field prints for the buyer, then output cell for it.
    if (pg_product_field_printed(4)) {
        $output_custom_field_4_cell = '<td>' . pg_rtl_isolate(h($order_item['custom_field_4'])) . '</td>';
    }

    $output_contents = '';
    $output_state = '';
    $line_contents = pg_pick_bundle_contents($bundle_components[(int) $order_item['id']] ?? array(), $order_item['quantity']);

    if ($slip_line && $line_contents) {
        $line_contents = pg_pack_slip_contents($line_contents, $slip_line['parts'], $slip_states[(int) $order_item['id']] ?? array());
    }

    $line_state = array_map(function ($text) {
        return ($text !== '') ? '<div class="slip_state">' . h($text) . '</div>' : '';
    }, $slip_states[(int) $order_item['id']] ?? array());

    if (!$line_contents) {
        $output_state = implode('', $line_state);
    }

    foreach ($line_contents as $content_index => $content) {
        $output_contents .= '<li>' . pg_format_number($content['units'], 0) . ' × '
            . pg_rtl_isolate(h(implode(' · ', array_filter(array($content['code'], $content['name']), 'strlen')))) . ($line_state[$content_index] ?? '') . '</li>';
    }

    if ($output_contents !== '') {
        $output_contents = '<div class="slip_contents">' . h(lang('Contents')) . ':<ul>' . $output_contents . '</ul></div>';
    }

    $output_order_item_rows .=
        '<tr>
            <td>' . pg_rtl_isolate(h($order_item['name'])) . '</td>
            <td>' . pg_rtl_isolate(h($order_item['short_description'])) . $output_state . $output_contents . '</td>
            <td class="item-quantity">' . ($slip_line ? pg_pack_slip_quantity($order_item['quantity'], $line_contents) : pg_format_number($order_item['quantity'], 0)) . '</td>
            ' . $output_custom_field_1_cell . '
            ' . $output_custom_field_2_cell . '
            ' . $output_custom_field_3_cell . '
            ' . $output_custom_field_4_cell . '
        </tr>';

    // assume that there is not a form to output until we find out otherwse
    $output_forms = '';
    
    // The product was deleted or its form changed since the order: what the
    // buyer answered is still on the order, for each of its pieces.
    $number_of_answered = $order_forms[(int) $order_item['id']]['own'] ?? 0;
    $number_of_forms = (($order_item['form'] == 1) || ($number_of_answered > 0))
        ? pg_product_form_pieces($order_item['form_quantity_type'], $ordered_quantity, $number_of_answered)
        : 0;

    if ($number_of_forms > 0) {
        $line_form = ($sees_orders && ($order_item['form'] == 1)) ? pg_product_form_line_read($order_item['id']) : null;

        // create loop in order to output all forms
        for ($quantity_number = 1; $quantity_number <= $number_of_forms; $quantity_number++) {
            $output_packer_rows = $sees_orders ? '' : pg_pack_slip_form_rows($packer_forms[(int) $order_item['id']]['forms'][$quantity_number] ?? array());

            // Nothing of this piece is for the packer to read.
            if (!$sees_orders && $output_packer_rows === '') {
                continue;
            }

            $output_legend_content = '';
            
            // if there is a form name, then add form name to legend
            if ($order_item['form_name'] != '') {
                $output_legend_content .= h($order_item['form_name']);
            }
            
            // if number of forms is greater than 1, then add quantity number to legend
            if ($number_of_forms > 1) {
                $output_legend_content .= ' (' . lang(array('string' => '{var:1} of {var:2}', 'vars' => array($quantity_number, $number_of_forms))) . ')';
            }

            // the answers of a piece given back
            if (pg_order_piece_is_back($order_units_back[(int) $order_item['id']] ?? null, $quantity_number, $number_of_forms)) {
                $output_legend_content .= ' – ' . h(lang('Returned'));
            }
            
            $output_legend = '';
            
            // if the legend content is not blank, then output a legend
            if ($output_legend_content != '') {
                $output_legend = '<legend>' . $output_legend_content . '</legend>';
            }
            
            $output_forms .=
                '<fieldset class="product_form" style="margin-top: .5em; margin-bottom: .5em">
                    ' . $output_legend . '
                    <table>
                        ' . (!$sees_orders ? $output_packer_rows : ($order_item['form'] == 1
                            ? get_submitted_product_form_content_with_form_fields($order_item['id'], $quantity_number, 0, $line_form)
                            : get_submitted_product_form_content_without_form_fields($order_item['id'], $quantity_number, 'print'))) . '
                    </table>
                </fieldset>';
        }

        $output_forms .= pg_product_form_pieces_without_html($order_item['form_quantity_type'], $ordered_quantity, $number_of_forms);
    }

    // The forms of a bundle's products, after the line's own.
    foreach (pg_order_line_part_forms($order_forms, $order_item['id'], false) as $part_form) {
        $output_part_rows = $sees_orders
            ? get_submitted_product_form_content_with_form_fields($order_item['id'], $part_form['piece'], $part_form['part'])
            : pg_pack_slip_form_rows($packer_forms[(int) $order_item['id']]['parts'][$part_form['part']]['forms'][$part_form['piece']] ?? array());

        if ($sees_orders || ($output_part_rows !== '')) {
            $output_forms .=
                '<fieldset class="product_form" style="margin-top: .5em; margin-bottom: .5em">
                    <legend>' . h($part_form['legend']) . '</legend>
                    <table>
                        ' . $output_part_rows . '
                    </table>
                </fieldset>';
        }

        $output_forms .= pg_order_part_without_html($part_form);
    }
    
    // if there is a form to output, then prepare form row
    if ($output_forms != '') {
        $output_order_item_rows .=
            '<tr class="item-answers">
                <td>&nbsp;</td>
                <td colspan="' . ($number_of_columns - 1) . '">
                    ' . $output_forms . '
                </td>
            </tr>';
    }
}
    echo 
    output_header_secure(array('title' => lang('Packing Slip'), 'icon' => 'store')) . '
    <script>
        // A print view stands for the paper: light whatever the stored panel
        // theme. Set again on DOMContentLoaded, after backend.src.js (a
        // synchronous head script) has applied the stored theme.
        (function () {
            var pgPrintLight = function () { document.documentElement.setAttribute("data-bs-theme", "light"); };
            pgPrintLight();
            document.addEventListener("DOMContentLoaded", pgPrintLight);
        })();
    </script>
    <style type="text/css">@layer custom {
        body{
            background-color: white;
            color: black;
            font-family: "Lucida Grande","Lucida Sans Unicode","Lucida Sans",Lucida,Arial,Verdana,sans-serif;
            font-size: 85%;
            margin: 0em;
            padding: 1em;
        }

        h1,
        h2{
            margin: 0em 0em .3em 0em;
        }

        table{
            border-collapse: collapse;
            width: 100%;
        }

        td{
            text-align: left;
            vertical-align: top;
        }

        th{
            font-weight: bold;
            text-align: left;
        }

        /* A long address line wraps inside its half of the slip. */
        .slip_addresses td{
            overflow-wrap: anywhere;
            width: 50%;
        }

        .slip_cancelled{
            border: black 3px solid;
            font-size: 1.5em;
            font-weight: bold;
            margin: 0em 0em 1em 0em;
            padding: .5em;
        }

        .slip_note{
            border: #aaaaaa 1px solid;
            margin-bottom: 1em;
            overflow-wrap: anywhere;
            padding: .3em;
        }

        .slip_missing{
            border: black 2px solid;
            font-weight: bold;
            margin-bottom: 1em;
            overflow-wrap: anywhere;
            padding: .3em;
        }

        .slip_state{
            font-weight: bold;
            margin-top: .2em;
        }

        .slip_contents{
            margin-top: .3em;
        }

        .slip_contents ul{
            margin: 0em;
            padding-left: 1.5em;
        }

        /* The answers of the shipping form, a gift note among them: the label
           keeps to its words, the answer takes the rest of the sheet. */
        .ship_to_answers{
            margin-bottom: 1em;
        }

        .ship_to_answers td{
            border: #aaaaaa 1px solid;
            overflow-wrap: anywhere;
            padding: .3em;
        }

        .ship_to_answers td:first-child{
            font-weight: bold;
            overflow-wrap: break-word;
            width: 25%;
        }

        .order_items td,
        .order_items th{
            border: #aaaaaa 1px solid;
            padding: .3em;
        }

        /* A SKU or a name without a space breaks inside its cell, so it takes
           no room of another column and none runs off the paper. */
        .order_items td{
            overflow-wrap: anywhere;
        }

        .order_items .product_form td:first-child{
            overflow-wrap: break-word;
        }

        .order_items td.item-quantity{
            overflow-wrap: normal;
            white-space: nowrap;
        }

        fieldset{
            border: #aaaaaa 1px solid;
        }

        .product_form table{
            width: auto;
        }

        .product_form td{
            border: none;
        }

        .order-code{
            height: 60px;
            margin-top: .5em;
        }

        /* A long slip runs over several sheets: the heading row (a
           <thead>) repeats on each, and an item row or one set of form answers
           never splits between two sheets. */
        @media print {
            thead { display: table-header-group; }
            tr, fieldset { break-inside: avoid; }
            tr.item-answers { break-inside: auto; }
        }
' . pg_rtl_paper_css('.ship_to_answers td,.product_form td', $output_ship_to_answers . $output_order_item_rows)
    . (pg_tr_language_rtl(lang(array('info' => ''))) ? '
        /* Read from right to left: what the rules above place by a side is
           turned round. */
        td, th { text-align: right; }
        .slip_contents ul { padding-left: 0; padding-right: 1.5em; }
        .slip_addresses td:first-child { padding-left: 1em; padding-right: 0 !important; }
' : '') . '    }</style>


            <div id="content">
            ' . $output_cancelled . '
            <table class="slip_addresses" style="margin-bottom: 1em">
                <tr>
                    <td style="padding-right: 1em">
                        <h1>' . lang('Packing Slip') . '</h1>
                      <div class="text" style="display:inline">' . lang('Order') . '</div> #: ' . h($order['order_number']) . '<br/>
                       <div class="text" style="display:inline">' . lang('Order Date') . ':</div> <time>' . get_absolute_time(array('timestamp' => $order['order_date'])) . '</time>
                       <div><svg class="order-code" data-pg-order-code="' . h($order['order_number']) . '" role="img" aria-label="' . h(lang('Order code')) . ' ' . h($order['order_number']) . '"></svg></div>
                    </td>
                    <td>
                        <h2>' . pg_rtl_isolate(h($company['name'])) . '</h2>
                        <div>
                            ' . pg_organization_address_html($company, pg_order_view_country($company['country'])) . '
                        </div>
                    </td>
                </tr>
                <tr>
                    <td style="padding-right: 1em">
                        <h2 style="margin-top: .5em">' . lang('Ship to') . ':</h2>
                        <div style="margin-bottom: 1em">
                            ' . $output_ship_to_address . '
                            ' . $output_ship_to_phone_number . '
                        </div>
                    </td>
                    <td>
                        <p style="margin-top: 3.5em"><div class="text" style="display:inline">' . lang('Shipping Method') . ': </div>' . $output_shipping_method . '</p>
                        ' . $output_slip_days . '
                    </td>
                </tr>
            </table>
            ' . $output_order_note . '
            ' . $output_ship_to_answers . '
            ' . $output_slip_missing . '
            <table class="order_items">
                <thead>
                <tr>
                    <th scope="col">' . lang('Item') . '</th>
                    <th scope="col">' . lang('Description') . '</th>
                    <th scope="col">' . lang('Qty') . '</th>
                    ' . $output_custom_field_1_heading . '
                    ' . $output_custom_field_2_heading . '
                    ' . $output_custom_field_3_heading . '
                    ' . $output_custom_field_4_heading . '
                </tr>
                </thead>
                <tbody>
                ' . $output_order_item_rows . '
                </tbody>
            </table>
        </div>
        <script src="assets/lib/JsBarcode/JsBarcode.all.min.js"></script>
        <script>
            // The order code: Code 128 of the order number, the code the
            // Pack screen scans.
            document.querySelectorAll("[data-pg-order-code]").forEach(function (svg) {
                try {
                    JsBarcode(svg, svg.getAttribute("data-pg-order-code"), { format: "CODE128", height: 40, margin: 0, fontSize: 14 });
                } catch (e) { /* a number Code 128 cannot hold stays as its label */ }
            });
        </script>
        <script type="text/javascript"> 
            window.onload = function(){
                setTimeout(function(){
                    window.print();
                }, 500);
            };     
        </script>    
' . output_footer_secure();


            