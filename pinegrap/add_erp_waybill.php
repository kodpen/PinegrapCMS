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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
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
    $order = null;
    $invoice = null;
    $given_lines = array();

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

        $existing_for_invoice = erp_waybills_for_invoice($invoice_id);

        if ($existing_for_invoice) {
            $liveform_document = new liveform('edit_erp_waybill');
            $liveform_document->add_notice(lang(array('string' => 'Invoice {var:1} already has delivery note {var:2}.', 'vars' => array(h($invoice['full_number']), h($existing_for_invoice[0]['full_number'])))));
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_waybill.php?id=' . (int) $existing_for_invoice[0]['id']);
        }

        if ((int) $invoice['order_id'] > 0) {
            $order_id = (int) $invoice['order_id'];
        } else {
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
        $existing = erp_waybills_for_order($order_id);

        if ($existing) {
            // One shipment, one note. The one that exists is where to go.
            $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "' LIMIT 1");
            $liveform_document = new liveform('edit_erp_waybill');
            $liveform_document->add_notice(lang(array('string' => 'Order #{var:1} already has delivery note {var:2}.', 'vars' => array(($order_number !== '') ? $order_number : (string) $order_id, h($existing[0]['full_number'])))));
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_waybill.php?id=' . (int) $existing[0]['id']);
        }

        // With an invoice in hand its carrier fills what the order's shipping
        // method leaves blank; the invoice is attached either way. Without one
        // the order's own invoice, if any, is attached when the note is saved.
        $from_order = ($invoice !== null)
            ? erp_waybill_data_from_invoice($invoice_id, (int) $user['id'])
            : erp_waybill_data_from_order($order_id, (int) $user['id']);

        if (!$from_order['success']) {
            $liveform_list = new liveform('erp_waybills');
            $liveform_list->mark_error('_error', $from_order['error']);
            go($list_url);
        }

        $order = db_item("SELECT id, order_number FROM orders WHERE id = '" . $order_id . "' LIMIT 1");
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
    pg_request_single_values(array('account_id', 'order_id', 'invoice_id', 'issue_date', 'ship_date', 'ship_time', 'ship_to_title', 'ship_to_address',
        'ship_to_district', 'ship_to_city', 'ship_to_state', 'ship_to_country', 'carrier_title', 'carrier_vkn', 'plate', 'driver_name', 'driver_tckn', 'notes'));

    $liveform->add_fields_to_session();

    $read = erp_waybill_form_read($liveform, $user);

    // Where a refused form goes back to: the address it was opened from.
    $back_url = $self_url;
    if ((int) $liveform->get_field_value('invoice_id') > 0) {
        $back_url .= '?invoice_id=' . (int) $liveform->get_field_value('invoice_id');
    } elseif ((int) $liveform->get_field_value('order_id') > 0) {
        $back_url .= '?order_id=' . (int) $liveform->get_field_value('order_id');
    }

    if (!$read['success']) {
        $liveform->mark_error($read['field'], $read['error']);
        go($back_url);
    }

    $result = erp_waybill_create($read['data']);

    if (!$result['success']) {
        // The box the refusal is about is marked, the message above the form.
        $liveform->mark_error((string) ($result['field'] ?? '_error'), h($result['error']));
        go($back_url);
    }

    log_activity(lang(array('string' => 'erp delivery note ({var:1}) was created', 'vars' => $result['full_number'])), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_document = new liveform('edit_erp_waybill');
    $liveform_document->add_notice(lang(array('string' => 'Delivery note {var:1} created.', 'vars' => h($result['full_number']))));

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
