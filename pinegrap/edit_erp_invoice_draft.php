<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - edit a draft invoice.
 *
 * A draft is the header and its lines, kept without a number and without a
 * movement on the account. It is rewritten whole on every save, issued when
 * it is ready - which takes the next number and posts the movement in one
 * transaction - or deleted, since it never had anything to reverse. Once
 * issued the same row is read on edit_erp_invoice.php and this screen sends
 * it there.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/hours_list.php');
include_once('liveform.class.php');
$liveform = new liveform('edit_erp_invoice_draft');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_invoices.php';

// The filtered register the draft was opened from: the back arrow, the
// breadcrumb, Delete and every reload of this screen keep it, and so does
// the issued document it becomes.
$send_to = pg_send_to_url('');
$send_to_query = ($send_to !== '') ? '&send_to=' . urlencode($send_to) : '';
$self_action = h('edit_erp_invoice_draft.php' . (($send_to !== '') ? '?send_to=' . urlencode($send_to) : ''));

$invoice_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;

$invoice = ($invoice_id > 0)
    ? db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1")
    : null;

if (!is_array($invoice)) {
    output_error(lang('The invoice could not be found.') . ' <a href="' . h($list_url) . '">' . lang('Invoices') . '</a>');
    exit();
}

// Every field of the form but the lines is one value. One posted as an
// array counts as not given: (int) read an array account as account 1,
// (string) wrote "Array" into the notes and trim() stopped the request.
pg_request_single_values(array_merge(erp_invoice_form_single_fields(), array('erp_action', 'draft_was', 'zero_price_ok', 'zero_price_question')));

// Only a draft is edited here; anything issued is a document and is read.
if ((string) $invoice['status'] !== 'draft') {
    // A save or an issue pressed on a screen opened before the draft was
    // issued: what was typed there went nowhere, and the document says so.
    if ($_POST && in_array($_POST['erp_action'] ?? '', array('draft', 'issue'), true)) {
        $liveform_document = new liveform('edit_erp_invoice');
        $liveform_document->add_warning(lang('The draft was already issued when the button was pressed, so that press saved nothing. An issued invoice is corrected with a return.'));
    }

    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
}

$self_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice_draft.php?id=' . $invoice_id . $send_to_query;

// If the form has not been submitted yet, then show it.
if (!$_POST) {

    erp_invoice_form_prefill($liveform, $invoice);

    $stored_rows = (array) db_items("SELECT l.*, COALESCE(NULLIF(p.short_description, ''), p.name) AS product_name
        FROM erp_invoice_items l
        LEFT JOIN products p ON l.product_id = p.id
        WHERE l.invoice_id = '" . $invoice_id . "'
        ORDER BY l.line_no ASC, l.id ASC");

    // The draft as this screen opened it (erp_invoice_draft_digest()). A form
    // coming back after a refused save keeps the one it was sent with, or a
    // change made by somebody else in between would pass unseen.
    $draft_was = (string) $liveform->get_field_value('draft_was');
    if ($draft_was === '') {
        $draft_was = erp_invoice_draft_digest($invoice, $stored_rows);
    }

    // The purchase order the draft was made from (10.58): the way back to it.
    $purchase_order_number = ((int) ($invoice['purchase_order_id'] ?? 0) > 0)
        ? (string) db_value("SELECT full_number FROM erp_purchase_orders WHERE id = '" . (int) $invoice['purchase_order_id'] . "' LIMIT 1")
        : '';
    $output_purchase_order = ($purchase_order_number !== '')
        ? '<div class="alert theme-secondary d-flex align-items-center gap-3 py-3 mb-5" role="status"><i class="bi bi-cart-check" aria-hidden="true"></i><span>'
            . '<a class="pg-link-body-emphasis" href="edit_erp_purchase_order.php?id=' . (int) $invoice['purchase_order_id'] . '">' . h(lang(array('string' => 'From purchase order {var:1}', 'vars' => $purchase_order_number))) . '</a>'
            . ' <span class="fg-secondary">' . h(lang('The order counts these lines as received once the draft is issued.')) . '</span></span></div>'
        : '';

    // The delivery note the draft was opened from (erp_waybill_invoice()):
    // the way back to it, and why the account stays the note's.
    $output_waybill = '';

    foreach ((function_exists('erp_waybills_for_invoice') ? erp_waybills_for_invoice($invoice_id) : array()) as $draft_waybill) {
        $output_waybill .= '<div class="alert theme-secondary d-flex align-items-center gap-3 py-3 mb-5" role="status"><i class="bi bi-truck" aria-hidden="true"></i><span>'
            . '<a class="pg-link-body-emphasis" href="edit_erp_waybill.php?id=' . (int) $draft_waybill['id'] . '">' . h(lang(array('string' => 'From delivery note {var:1}', 'vars' => (string) $draft_waybill['full_number']))) . '</a>'
            . ' <span class="fg-secondary">' . h(lang('The invoice goes to the note\'s account and takes its shipment date and carrier when the draft is issued.')) . '</span></span></div>';
    }

    // Made from a channel's time: the list of its hours to go with it.
    $hours_list = erp_hours_list_state($user, $invoice);
    $output_hours_list = ($hours_list !== null) ? erp_hours_list_card($hours_list, $invoice) : '';

    // Pieces sold since the draft, or the quote it came from, was written.
    $draft_short = erp_stock_draft_short_warnings($invoice);
    $output_stock_short = $draft_short
        ? '<div class="alert theme-warning"><i class="bi bi-box-seam me-3" aria-hidden="true"></i>' . implode(' ', $draft_short) . '</div>'
        : '';

    echo
    pg_page_shell([
        'title' => lang('Draft Invoice'),
        'extra classes' => 'erp erp_invoices pg-measure-edit',
        'icon' => 'erp',
        'heading' => lang('Draft Invoice'),
        'heading_description' => lang('No number has been taken and nothing has been posted to the account. Issue the draft when it is ready.'),
        'cancel' => array('enable' => 'true', 'url' => pg_send_to_url('erp_invoices.php')),
        'breadcrumb' => array(
            array('label' => lang('Invoices'), 'url' => pg_send_to_list_url($list_url)),
            array('label' => lang('Draft Invoice')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '
    ' . ((function_exists('erp_credit_draft_warning') && (($output_credit_warning = erp_credit_draft_warning($invoice)) !== ''))
        ? '<div class="alert theme-warning"><i class="bi bi-speedometer2 me-3" aria-hidden="true"></i>' . h($output_credit_warning) . '</div>'
        : '') . '
    ' . $output_stock_short . '
    ' . ((((string) $invoice['doc_type'] === 'invoice') && ((int) $invoice['order_id'] === 0) && !(defined('USER_ERP_READONLY') && USER_ERP_READONLY)) ? '
    <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
        <a class="btn btn-sm btn-outline theme-secondary" href="add_erp_manual_invoice.php?copy=' . $invoice_id . '"><i class="bi bi-files me-1" aria-hidden="true"></i>' . lang('Copy') . '</a>
    </nav>' : '') . '

    <form name="form" action="' . $self_action . '" method="post" autocomplete="off">
        ' . get_token_field() . '
        <input type="hidden" name="id" value="' . $invoice_id . '" />
        <input type="hidden" name="draft_was" value="' . h($draft_was) . '" />
        ' . erp_invoice_form_cards($liveform, array(
            'keep_account_id' => (int) $invoice['account_id'],
            'stored' => $invoice,
            'lines' => erp_invoice_form_lines($liveform, $stored_rows),
            'columns' => true,
            // The purchase order or delivery note the draft came from is
            // read, not filled: it sits under the totals.
            'status' => $output_purchase_order . $output_waybill . $output_hours_list,
            'save_bar' => ((defined('USER_ERP_READONLY') && USER_ERP_READONLY)
                // The read-only accountant reads the draft; saving, issuing
                // and deleting it would only be refused after the press.
                ? ''
                : '<nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
            <div class="container">
                ' . erp_zero_price_ask((string) $liveform->get_field_value('zero_price_question'), 'button[name="erp_action"][value="issue"]', lang('Issue the invoice with a line at 0?'), lang('Issue It Like This')) . '
                <div class="btn-group flex-wrap justify-content-center">
                    ' . pg_save_bar_return_button() . '
                    <button type="submit" name="erp_action" value="draft" data-pg-save-shortcut class="btn my-1 btn-outline theme-secondary"><i class="bi bi-save me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save Draft') . '</span></button>
                    <button type="submit" name="erp_action" value="delete" class="btn my-1 btn-outline theme-warning" data-confirm-content="' . lang('Delete this draft? It has no number and nothing has been posted, so nothing is reversed.') . '"><i class="bi bi-trash me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Delete Draft') . '</span></button>
                    <button type="submit" name="erp_action" value="issue" class="btn my-1 btn-solid theme-success"><i class="bi bi-receipt me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Issue the Invoice') . '</span></button>
                </div>
            </div>
        </nav>'),
        )) . '
    </form>
    ' . erp_account_quick_modal() . '
</main>' .
    output_footer();

    $liveform->remove_form();

// Otherwise the form has been submitted so process it.
} else {

    validate_token_field();

    $action = (string) ($_POST['erp_action'] ?? 'draft');

    if ($action === 'delete') {

        $result = erp_invoice_draft_delete($invoice_id);

        if (!$result['success']) {
            $liveform->mark_error('_error', $result['error']);
            go($self_url);
        }

        log_activity(lang(array('string' => 'erp invoice draft ({var:1}) was deleted', 'vars' => $invoice_id)), $_SESSION['sessionusername']);

        $liveform->remove_form();
        $liveform_list = new liveform('erp_invoices');
        $liveform_list->add_notice(lang('The draft has been deleted.'));

        go(pg_send_to_url($list_url));
    }

    $liveform->add_fields_to_session();

    $read = erp_invoice_form_read($liveform, $user, $invoice);

    if (!$read['success']) {
        $liveform->mark_error($read['field'], $read['error']);
        go($self_url);
    }

    $data = $read['data'];
    // A form without the field (opened before it existed) saves as before.
    $data['stored_was'] = (string) ($_POST['draft_was'] ?? '');

    // The box shows the stored due date back: one the payment term worked
    // out for the old date moves with a new date instead of staying behind.
    $data['due_date'] = erp_invoice_due_date_redated(
        $data['issue_date'],
        $data['due_date'],
        (string) $invoice['issue_date'],
        (string) $invoice['due_date'],
        erp_account_due_date((int) $invoice['account_id'], (string) $invoice['issue_date']),
        erp_account_due_date((int) $data['account_id'], $data['issue_date'])
    );

    if ($read['rate_missing'] && ($action === 'issue')) {
        $liveform->mark_error('exchange_rate', erp_invoice_form_rate_missing_message($data['currency'], $data['issue_date']));
        go($self_url);
    }

    // What was typed is saved first in either case: an issue that fails on
    // the number or the account still leaves the draft as the operator last
    // saw it, and the whole thing is one transaction so a failed issue rolls
    // the save back too.
    if (!erp_tx_begin()) {
        $liveform->mark_error('_error', erp_tx_error());
        go($self_url);
    }

    $saved = erp_invoice_draft_save($data, $invoice_id);

    if (!$saved['success']) {
        erp_tx_rollback();
        // The form opens again with what was typed and the digest of the
        // draft as it is now, so a second press writes over it knowingly.
        if (!empty($saved['stale'])) {
            $liveform->assign_field_value('draft_was', $saved['stored_digest']);
            $liveform->mark_error('_error', h($saved['error']) . ' <a href="' . h($self_url) . '" target="_blank" rel="noopener">' . lang('Open the saved draft') . '</a>');
            go($self_url);
        }
        $liveform->mark_error($saved['field'] ?? '_error', h($saved['error']));
        go($self_url);
    }

    // The list of hours chosen beside the lines, kept once they are stored.
    pg_request_single_values(array('hours_list_shown', 'hours_list', 'hours_names', 'hours_rates'));
    $keep_hours_list = function () use ($invoice_id, $user) {
        if (empty($_POST['hours_list_shown'])) {
            return '';
        }

        return erp_hours_list_choose($user, db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1"), array(
            'on' => !empty($_POST['hours_list']), 'names' => !empty($_POST['hours_names']), 'rates' => !empty($_POST['hours_rates'])));
    };

    if ($action === 'issue') {

        $issued = erp_invoice_issue($invoice_id, (int) $user['id'], (string) ($_POST['zero_price_ok'] ?? '') === '1');

        if (!$issued['success'] || !erp_tx_commit()) {
            erp_tx_rollback();
            $liveform->assign_field_value('zero_price_question', !empty($issued['zero_price']) ? $issued['error'] : '');
            $liveform->mark_error('_error', $issued['success'] ? erp_db_error() : h($issued['error']));
            go($self_url);
        }

        log_activity(lang(array('string' => 'erp invoice ({var:1}) was created', 'vars' => $issued['full_number'])), $_SESSION['sessionusername']);

        $liveform->remove_form();
        $liveform_document = new liveform('edit_erp_invoice');
        $liveform_document->add_notice(lang(array('string' => 'Invoice {var:1} created.', 'vars' => h($issued['full_number']))));

        // One chosen on an earlier save is drawn for good, this one at once.
        $hours_error = !empty($_POST['hours_list_shown']) ? $keep_hours_list() : erp_hours_list_refusal(erp_hours_list_seal($invoice_id));

        if ($hours_error !== '') {
            $liveform_document->add_warning(h($hours_error));
        }

        // The delivery note's ship date and carrier, written where the
        // invoice had none (erp_invoice_issue()).
        $written_back = (array) ($issued['written_back'] ?? array());
        if (isset($written_back['invoice_shipment_date']) || isset($written_back['invoice_carrier'])) {
            $liveform_document->add_notice(lang('The shipment date and the carrier were written onto the invoice, which had none.'));
        }

        if (function_exists('erp_credit_issued_warning') && (($credit_warning = erp_credit_issued_warning($invoice_id)) !== '')) {
            $liveform_document->add_warning(h($credit_warning));
        }

        if (($twice_warning = erp_supplier_invoice_twice_warning($invoice_id)) !== '') {
            $liveform_document->add_warning($twice_warning);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
        $opening_of = (array) db_item("SELECT account_id, issue_date FROM erp_invoices WHERE id = '" . (int) $invoice_id . "' LIMIT 1");

        if (($opening_warning = erp_opening_twice_warning((int) ($opening_of['account_id'] ?? 0), (string) ($opening_of['issue_date'] ?? ''), 'invoice')) !== '') {
            $liveform_document->add_warning(h($opening_warning));
        }

        foreach (array_merge(erp_stock_sale_short_warnings($invoice_id), erp_stock_fraction_warnings($invoice_id)) as $stock_warning) {
            $liveform_document->add_warning($stock_warning);
        }

        foreach (erp_stock_waiting_notices() as $stock_notice) {
            $liveform_document->add_notice($stock_notice);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_measure.php');

        if (($measure_notice = erp_stock_measure_notice($invoice_id)) !== '') {
            $liveform_document->add_notice($measure_notice);
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    if (!erp_tx_commit()) {
        erp_tx_rollback();
        $liveform->mark_error('_error', erp_db_error());
        go($self_url);
    }

    log_activity(lang(array('string' => 'erp invoice draft ({var:1}) was saved', 'vars' => $invoice_id)), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform->add_notice(lang('The draft has been saved. It has no number yet; issue it when it is ready.'));

    if (($twice_warning = erp_supplier_invoice_twice_warning($invoice_id)) !== '') {
        $liveform->add_warning($twice_warning);
    }

    if (($hours_error = $keep_hours_list()) !== '') {
        $liveform->add_warning(h($hours_error));
    }

    go($self_url);
}
