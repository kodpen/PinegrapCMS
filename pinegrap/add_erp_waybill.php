<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - write a delivery note.
 *
 * By hand, or for an order (?order_id=): then the form opens filled with the
 * order's goods, its recipient's address and the carrier and ship date the
 * order screen recorded, so what is saved is what left the door rather than
 * what was planned. The note is numbered when it is saved; a form opened and
 * abandoned costs the series nothing.
 *
 * An order whose goods go to several addresses takes notes for each: the
 * screen asks which address (&ship_to_id=) and fills that one. An address
 * whose goods go in parts is filled with the units on no note yet.
 *
 * Opened from an invoice (?invoice_id=) the note is for what it sold. An
 * invoice of several orders is asked first whose goods leave (&order_id=).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user)) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybill_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybill_addresses.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
include_once('liveform.class.php');
$liveform = new liveform('add_erp_waybill');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_waybills.php';
$self_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_erp_waybill.php';

// If the form has not been submitted yet, then show it.
if (!$_POST) {

    // Each is one value: an array (?order_id[]=x) cast to 1 and filled the
    // note from the first order or invoice.
    $order_id = is_scalar($_GET['order_id'] ?? null) ? (int) $_GET['order_id'] : 0;
    $invoice_id = is_scalar($_GET['invoice_id'] ?? null) ? (int) $_GET['invoice_id'] : 0;
    $ship_to_id = is_scalar($_GET['ship_to_id'] ?? null) ? (int) $_GET['ship_to_id'] : 0;
    $order = null;
    $invoice = null;
    $given_lines = array();
    $addresses = null;
    $source_url = 'add_erp_waybill.php?' . (($invoice_id > 0) ? ('invoice_id=' . $invoice_id) : ('order_id=' . $order_id));

    // The page with one question before the form: a card of rows to choose from.
    $ask = function ($question, $about, $choices) use ($liveform, $list_url) {
        echo
        pg_page_shell([
            'title' => lang('New Delivery Note'),
            'extra classes' => 'erp erp_waybills pg-measure-edit',
            'icon' => 'erp',
            'heading' => lang('New Delivery Note'),
            'heading_description' => lang('What left, to whom, where, when and with which vehicle. Prices come later, on the invoice.'),
            'cancel' => array('enable' => 'true', 'url' => 'erp_waybills.php'),
            'breadcrumb' => array(
                array('label' => lang('Delivery Notes'), 'url' => $list_url),
                array('label' => lang('New Delivery Note')),
            ),
        ]) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    <div class="card pg-card my-7">
        <div class="card-header bg-reset border-0">
            <h2 class="pg-title-section mb-0">' . h($question) . '</h2>
            <div class="small fg-secondary">' . h($about) . '</div>
        </div>
        <div class="list-group list-group-flush">' . $choices . '
        </div>
    </div>
</main>' .
        output_footer();

        $liveform->remove_form();
        exit();
    };

    // Opened from an invoice: the note is for what that invoice sold. An
    // invoice written from an order is the order's note with the invoice
    // attached, so the order path below takes over.
    if ($invoice_id > 0) {
        $invoice = db_item("SELECT id, full_number, order_id, status FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

        if (!is_array($invoice)) {
            $liveform_list = new liveform('erp_waybills');
            $liveform_list->mark_error('_error', lang('The invoice could not be found.'));
            go($list_url);
        }

        $invoice_orders = erp_invoice_orders($invoice);
        $shared = (count($invoice_orders) > 1);

        // An invoice of several orders: whose goods leave. Where one order is
        // left to note there is nothing to ask.
        if ($shared) {
            $whose = erp_invoice_waybill_pick((string) $invoice['full_number'], $invoice_orders, $order_id,
                ($ship_to_id > 0) ? (int) db_value("SELECT order_id FROM ship_tos WHERE id = '" . $ship_to_id . "' LIMIT 1") : 0);
            $order_id = $whose['order_id'];

            if ($whose['code'] === 'order_required') {
                $left = erp_invoice_waybill_orders_left($invoice_orders);

                if (count($left) > 1) {
                    $ask(lang('Which order is the note for?'),
                        lang(array('string' => 'Invoice {var:1} stands for {var:2} orders, and each takes delivery notes of its own. Orders with goods on no note yet: {var:3}.', 'vars' => array((string) $invoice['full_number'], (string) count($invoice_orders), (string) count($left)))),
                        erp_invoice_waybill_order_choices($left, $source_url));
                }

                $order_id = $left ? $left[0]['order_id'] : 0;
            }

            if ($order_id <= 0) {
                $noted = ($whose['code'] === 'order_required') ? erp_waybills_for_invoice($invoice_id) : array();
                $liveform->remove_form();

                if ($noted) {
                    $liveform_document = new liveform('edit_erp_waybill');
                    $liveform_document->add_notice(lang(array('string' => 'All goods of the orders on invoice {var:1} are on delivery notes.', 'vars' => h($invoice['full_number']))));
                    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_waybill.php?id=' . (int) $noted[0]['id']);
                }

                $liveform_document = new liveform('edit_erp_invoice');
                $liveform_document->mark_error('_error', h(($whose['code'] === 'order_required') ? lang('None of the orders on this invoice takes a delivery note: they are cancelled or have no goods to deliver.') : $whose['error']));
                go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id);
            }

            $source_url .= '&order_id=' . $order_id;
        }

        // The invoice of orders carries the notes of all their addresses, so
        // one note is no answer there: the addresses below say what is missing.
        $addresses = (count($invoice_orders) === 1) ? erp_waybill_addresses_read($invoice_orders[0]) : null;
        $existing_for_invoice = ($shared || (($addresses !== null) && $addresses['several'])) ? array() : erp_waybills_for_invoice($invoice_id);

        if ($existing_for_invoice) {
            $liveform->remove_form();
            $liveform_document = new liveform('edit_erp_waybill');
            $liveform_document->add_notice(lang(array('string' => 'Invoice {var:1} already has delivery note {var:2}.', 'vars' => array(h($invoice['full_number']), h($existing_for_invoice[0]['full_number'])))));
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_waybill.php?id=' . (int) $existing_for_invoice[0]['id']);
        }

        if (count($invoice_orders) === 1) {
            $order_id = $invoice_orders[0];
        } elseif (!$shared) {
            $from_invoice = erp_waybill_data_from_invoice($invoice_id, (int) $user['id']);

            if (!$from_invoice['success']) {
                $liveform_document = new liveform('edit_erp_invoice');
                $liveform_document->mark_error('_error', $from_invoice['error']);
                go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id);
            }

            $given_lines = $from_invoice['data']['lines'];
            erp_waybill_form_prefill($liveform, $from_invoice['data']);
        }
    }

    if ($order_id > 0) {
        if ($addresses === null) {
            $addresses = erp_waybill_addresses_read($order_id);
        }

        $pick = erp_waybill_address_pick($addresses, $ship_to_id);

        if ($pick['do'] === 'note') {
            // All of it is on a note. The one that exists is where to go.
            $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "' LIMIT 1");
            $order_number = ($order_number !== '') ? $order_number : (string) $order_id;
            $liveform->remove_form();
            $liveform_document = new liveform('edit_erp_waybill');

            if (count($addresses['rows']) < 2) {
                $liveform_document->add_notice(lang(array('string' => 'Order #{var:1} already has delivery note {var:2}.', 'vars' => array($order_number, h($pick['waybill']['full_number'])))));
            } elseif ($addresses['missing']) {
                $liveform_document->add_notice(lang(array('string' => 'This address of order #{var:1} already has delivery note {var:2}.', 'vars' => array($order_number, h($pick['waybill']['full_number'])))));
            } else {
                $liveform_document->add_notice(lang(array('string' => 'Every address of order #{var:1} already has its delivery note.', 'vars' => $order_number)));
            }

            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_waybill.php?id=' . (int) $pick['waybill']['id']);
        }

        // With several addresses to ask about, the first one answers whether
        // the order takes a note at all; no account is opened for a question.
        $choosing = ($pick['do'] === 'choose');
        $read_ship_to_id = $choosing ? $addresses['missing'][0] : $pick['ship_to_id'];

        // With an invoice in hand its carrier fills what the order's shipping
        // method leaves blank; the invoice is attached either way. Without one
        // the order's own invoice, if any, is attached when the note is saved.
        $from_order = ($invoice !== null)
            ? erp_waybill_data_from_invoice($invoice_id, (int) $user['id'], !$choosing, $read_ship_to_id, $order_id)
            : erp_waybill_data_from_order($order_id, (int) $user['id'], !$choosing, $read_ship_to_id);

        if (!$from_order['success']) {
            $liveform->remove_form();
            $liveform_list = new liveform('erp_waybills');
            $liveform_list->mark_error('_error', $from_order['error']);
            go($list_url);
        }

        $order = db_item("SELECT id, order_number FROM orders WHERE id = '" . $order_id . "' LIMIT 1");

        if ($choosing) {
            if ($pick['error'] !== '') {
                $liveform->mark_error('_error', h($pick['error']));
            }

            $ask(lang('Which address is the note for?'),
                lang(array('string' => 'The goods of order #{var:1} go to {var:2} addresses, and each takes a note of its own. Addresses with goods on no note yet: {var:3}.', 'vars' => array((string) $order['order_number'], (string) count($addresses['rows']), (string) count($addresses['missing'])))),
                erp_waybill_address_choices($addresses, $source_url));
        }

        $given_lines = $from_order['data']['lines'];
        erp_waybill_form_prefill($liveform, $from_order['data']);

        if (($invoice === null) && function_exists('erp_invoice_for_order')) {
            $order_invoice_id = (int) erp_invoice_for_order($order_id);
            if ($order_invoice_id > 0) {
                $invoice = db_item("SELECT id, full_number, order_id, status FROM erp_invoices WHERE id = '" . $order_invoice_id . "' LIMIT 1");
            }
        }
    } elseif ($invoice === null) {
        erp_waybill_form_prefill($liveform, array(
            'issue_date' => date('Y-m-d'),
            'ship_to_country' => erp_default_country_code(),
        ));
    }

    echo
    pg_page_shell([
        'title' => lang('New Delivery Note'),
        'extra classes' => 'erp erp_waybills pg-measure-edit',
        'icon' => 'erp',
        'heading' => lang('New Delivery Note'),
        'heading_description' => lang('What left, to whom, where, when and with which vehicle. Prices come later, on the invoice.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_waybills.php'),
        'breadcrumb' => array(
            array('label' => lang('Delivery Notes'), 'url' => $list_url),
            array('label' => lang('New Delivery Note')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
        </div>
    </div>

    <form name="form" action="add_erp_waybill.php" method="post" autocomplete="off">
        ' . get_token_field() . pg_form_saved_once_field() . '
        ' . $liveform->output_field(array('type' => 'hidden', 'id' => 'order_id', 'name' => 'order_id')) . '
        ' . $liveform->output_field(array('type' => 'hidden', 'id' => 'invoice_id', 'name' => 'invoice_id')) . '
        ' . $liveform->output_field(array('type' => 'hidden', 'id' => 'ship_to_id', 'name' => 'ship_to_id')) . '
        <div class="row">

            <!--
                What the note carries: the dates, where it goes, how and
                which goods. The form wraps both columns, so the Notes box
                beside it is posted with the rest.
            -->
            <div class="col-12 lg:col-8 2xl:col-9 order-1" ' . erp_waybill_form_editor_attributes() . '>
                ' . erp_waybill_form_cards($liveform, array(
                    'lines' => erp_waybill_form_lines($liveform, $given_lines),
                    'order' => $order,
                    'invoice' => $invoice,
                    'aside' => false,
                    'wrap' => false,
                )) . '
            </div>

            <!--
                What the note is written for and its notes. Sticky under the
                fixed header, and after the form column in source order so a
                narrow screen puts it below the form rather than in front of it.
            -->
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <div class="position-sticky" style="top:3.3rem;">
                    ' . erp_waybill_form_aside_cards($liveform, array(
                        'order' => $order,
                        'invoice' => $invoice,
                        'address' => (($addresses !== null) && (count($addresses['rows']) > 1)) ? erp_waybill_addresses_name($addresses, $pick['ship_to_id']) : '',
                        'address_url' => (($addresses !== null) && (count($addresses['missing']) > 1)) ? $source_url : '',
                        'units' => $from_order['units'] ?? null,
                    )) . '
                </div>
            </div>

            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            <button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success"><i class="bi bi-truck me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Issue the Delivery Note') . '</span></button>
                        </div>
                    </div>
                </nav>
            </div>
        </div>
    </form>
    ' . pg_picker_script() . erp_account_quick_modal() . '
</main>' .
    output_footer();

    $liveform->remove_form();

// Otherwise the form has been submitted so process it.
} else {

    validate_token_field();
    pg_form_saved_once_open('add_erp_waybill');

    // Every field of the form but the lines is one value. One posted as an
    // array counts as not given: (int) read an array account as account 1,
    // (string) wrote "Array" into the address, the carrier and the driver.
    pg_request_single_values(array('account_id', 'order_id', 'invoice_id', 'ship_to_id', 'issue_date', 'ship_date', 'ship_time', 'ship_to_title', 'ship_to_address',
        'ship_to_district', 'ship_to_city', 'ship_to_state', 'ship_to_country', 'carrier_title', 'carrier_vkn', 'plate', 'driver_name', 'driver_tckn', 'notes'));

    $liveform->add_fields_to_session();

    $read = erp_waybill_form_read($liveform, $user);

    // Where a refused form goes back to: the address it was opened from.
    $back_url = $self_url;
    if ((int) $liveform->get_field_value('invoice_id') > 0) {
        $back_url .= '?invoice_id=' . (int) $liveform->get_field_value('invoice_id')
            . (((int) $liveform->get_field_value('order_id') > 0) ? '&order_id=' . (int) $liveform->get_field_value('order_id') : '');
    } elseif ((int) $liveform->get_field_value('order_id') > 0) {
        $back_url .= '?order_id=' . (int) $liveform->get_field_value('order_id');
    }
    if (($back_url !== $self_url) && ((int) $liveform->get_field_value('ship_to_id') > 0)) {
        $back_url .= '&ship_to_id=' . (int) $liveform->get_field_value('ship_to_id');
    }

    if (!$read['success']) {
        $liveform->mark_error($read['field'], $read['error']);
        go($back_url);
    }

    $result = erp_waybill_create($read['data']);

    if (!$result['success']) {
        // The box the refusal is about is marked, the message above the form.
        // A line's box is drawn from the lines, but once marked from its own
        // name: without its value there it came back empty.
        if (preg_match('/^lines\[(\d+)\]\[(\w+)\]$/', (string) ($result['field'] ?? ''), $box)) {
            $line = pg_request_row_values(array_values($read['data']['lines'])[(int) $box[1]] ?? array());
            $liveform->assign_field_value($box[0], (string) ($line[$box[2]] ?? ''));
        }

        $liveform->mark_error((string) ($result['field'] ?? '_error'), h($result['error']));
        go($back_url);
    }

    log_activity(lang(array('string' => 'erp delivery note ({var:1}) was created', 'vars' => $result['full_number'])), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_document = new liveform('edit_erp_waybill');
    $liveform_document->add_notice(lang(array('string' => 'Delivery note {var:1} created.', 'vars' => h($result['full_number']))));

    // The order's other addresses, or the rest of this one, still wait.
    $noted_order_id = (int) $read['data']['order_id'];
    $addresses = ($noted_order_id > 0) ? erp_waybill_addresses_read($noted_order_id) : null;
    if (($addresses !== null) && $addresses['missing']) {
        $part = (count($addresses['rows']) === 1) ? erp_waybill_addresses_part($addresses['rows'][0]) : '';
        $held = erp_waybill_addresses_held($addresses);
        $liveform_document->add_notice(h(($part !== '') ? lang(array('string' => 'The goods of the order: {var:1}.', 'vars' => $part))
            : lang(array('string' => 'Addresses of the order with goods on no delivery note yet: {var:1}.', 'vars' => (string) count($addresses['missing']))))
            . ' ' . (($held !== null) ? h(erp_waybill_units_held_text($held)) : '<a href="add_erp_waybill.php?order_id=' . $noted_order_id . '">' . lang('Write the next one') . '</a>'));
    }

    // What the note filled in elsewhere, said once.
    $written_back = (array) ($result['written_back'] ?? array());
    if (isset($written_back['order_ship_date'])) {
        $liveform_document->add_notice(lang('The ship date was written onto the order\'s recipients, which had none.'));
    }
    if (isset($written_back['invoice_shipment_date']) || isset($written_back['invoice_carrier'])) {
        $liveform_document->add_notice(lang('The shipment date and the carrier were written onto the invoice, which had none.'));
    }

    pg_form_saved_once_remember('add_erp_waybill', PATH . SOFTWARE_DIRECTORY . '/edit_erp_waybill.php?id=' . (int) $result['waybill_id'], 'edit_erp_waybill');

    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_waybill.php?id=' . (int) $result['waybill_id']);
}
