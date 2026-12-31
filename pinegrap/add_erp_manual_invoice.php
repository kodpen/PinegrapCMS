<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - type an invoice in.
 *
 * A sale made outside the shop, or a supplier's bill: the operator picks the
 * account and types the lines. The form can be kept as a draft - nothing is
 * numbered and nothing is posted - or issued straight away, in which case the
 * number, the totals and the movement on the account land in one transaction.
 *
 * The figures shown while typing are a preview; the module works them out
 * again when the form is saved and the two must agree.
 *
 * ?copy=<id> opens the form filled from another typed-in invoice - issued,
 * cancelled or a draft - with its direction, account, currency, notes and
 * lines. An invoice made from an order is not copied: its lines and returns
 * belong to the order. The copy is dated today, the due date and the rate
 * are left to the account's term and the day's rate, and the supplier's
 * number is not carried over: it belongs to the other document.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
// The read-only accountant is told on arrival, not after filling the form in.
if (!validate_erp_access($user)
    || (defined('USER_ERP_READONLY') && USER_ERP_READONLY && !validate_erp_access($user, 'write'))) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
include_once('liveform.class.php');
$liveform = new liveform('add_erp_manual_invoice');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_invoices.php';
$self_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_erp_manual_invoice.php';

// If the form has not been submitted yet, then show it.
if (!$_POST) {

    // Read before the prefill writes the form into the session: a form
    // already there is one sent back with an error, and keeps what was typed.
    $fresh = !$liveform->field_in_session('issue_date');

    erp_invoice_form_prefill($liveform, null, is_string($_GET['direction'] ?? null) ? $_GET['direction'] : 'sales');

    $card_options = array('currency_follows' => $fresh);
    // The document to copy and the account card the screen was opened from
    // are one value each: an array (?copy[]=x) cast to 1 and took the first.
    $copy_id = max(0, is_scalar($_GET['copy'] ?? null) ? (int) $_GET['copy'] : 0);

    if ($copy_id > 0) {
        $source = db_item("SELECT * FROM erp_invoices WHERE id = '" . $copy_id . "' AND doc_type = 'invoice' AND " . erp_invoice_typed_sql('erp_invoices') . " LIMIT 1");

        if (!is_array($source)) {
            $liveform->mark_error('', lang('The invoice could not be found.'));
        } else {
            // The stored lines; a form sent back with an error keeps its own
            // (erp_invoice_form_lines() prefers what was posted). The copy is
            // not made from a purchase order, so its lines name none.
            $copied = array();
            foreach ((array) db_items("SELECT l.*, COALESCE(NULLIF(p.short_description, ''), p.name) AS product_name
                FROM erp_invoice_items l
                LEFT JOIN products p ON l.product_id = p.id
                WHERE l.invoice_id = '" . $copy_id . "'
                ORDER BY l.line_no ASC, l.id ASC") as $copied_line) {
                $copied_line['source_line'] = '';
                $copied[] = $copied_line;
            }
            $card_options['lines'] = erp_invoice_form_lines($liveform, $copied);

            if ($fresh) {
                $liveform->assign_field_value('direction', ((string) $source['direction'] === 'purchase') ? 'purchase' : 'sales');
                $liveform->assign_field_value('account_id', (string) (int) $source['account_id']);
                $liveform->assign_field_value('currency', strtoupper(trim((string) $source['currency'])));
                $liveform->assign_field_value('notes', (string) $source['notes']);
                $liveform->add_notice(h(lang(array('string' => 'Copied from invoice {var:1}', 'vars' => ((string) $source['full_number'] !== '') ? (string) $source['full_number'] : ('#' . $copy_id)))));
            }
        }
    }

    // An invoice started from an account's card opens on that account.
    $card_account_id = is_scalar($_GET['account_id'] ?? null) ? (int) $_GET['account_id'] : 0;
    if (($card_account_id > 0) && !$liveform->field_in_session('account_id')) {
        $liveform->assign_field_value('account_id', (string) $card_account_id);
        $liveform->assign_field_value('currency', erp_fx_account_currency($card_account_id));
    }

    echo
    pg_page_shell([
        'title' => lang('New Invoice'),
        'extra classes' => 'erp erp_invoices pg-measure-edit',
        'icon' => 'erp',
        'heading' => lang('New Invoice'),
        'heading_description' => lang('Type in a sales or purchase invoice. Keep it as a draft, or issue it and take the next number.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_invoices.php'),
        'breadcrumb' => array(
            array('label' => lang('Invoices'), 'url' => $list_url),
            array('label' => lang('New Invoice')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '

    <form name="form" action="add_erp_manual_invoice.php" method="post" autocomplete="off">
        ' . get_token_field() . pg_form_saved_once_field() . '
        ' . erp_invoice_form_cards($liveform, array_merge($card_options, array(
            'account_picker' => true,
            'columns' => true,
            'save_bar' => '
            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                <div class="container">
                    ' . erp_zero_price_ask((string) $liveform->get_field_value('zero_price_question'), 'button[name="erp_action"][value="issue"]', lang('Issue the invoice with a line at 0?'), lang('Issue It Like This')) . '
                    <div class="btn-group flex-wrap justify-content-center">
                        <button type="submit" name="erp_action" value="draft" data-pg-save-shortcut class="btn my-1 btn-outline theme-secondary"><i class="bi bi-save me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save Draft') . '</span></button>
                        <button type="submit" name="erp_action" value="issue" class="btn my-1 btn-solid theme-success"><i class="bi bi-receipt me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Issue the Invoice') . '</span></button>
                    </div>
                </div>
            </nav>',
        ))) . '
    </form>
    ' . pg_picker_script() . erp_account_quick_modal() . '
</main>' .
    output_footer();

    $liveform->remove_form();

// Otherwise the form has been submitted so process it.
} else {

    validate_token_field();
    pg_form_saved_once_open('add_erp_manual_invoice');

    // Every field of the form but the lines is one value. One posted as an
    // array counts as not given: (int) read an array account as account 1,
    // (string) wrote "Array" into the notes and trim() stopped the request.
    pg_request_single_values(array_merge(erp_invoice_form_single_fields(), array('erp_action', 'zero_price_ok', 'zero_price_question')));

    $liveform->add_fields_to_session();

    $action = ((string) ($_POST['erp_action'] ?? 'draft') === 'issue') ? 'issue' : 'draft';

    $read = erp_invoice_form_read($liveform, $user);

    if (!$read['success']) {
        $liveform->mark_error($read['field'], $read['error']);
        go($self_url);
    }

    $data = $read['data'];

    if ($read['rate_missing'] && ($action === 'issue')) {
        $liveform->mark_error('exchange_rate', erp_invoice_form_rate_missing_message($data['currency'], $data['issue_date']));
        go($self_url);
    }

    if ($action === 'issue') {

        $data['zero_price_ok'] = ((string) ($_POST['zero_price_ok'] ?? '') === '1');
        $result = erp_invoice_create_manual($data);

        if (!$result['success']) {
            $liveform->assign_field_value('zero_price_question', !empty($result['zero_price']) ? $result['error'] : '');
            $liveform->mark_error($result['field'] ?? '_error', h($result['error']));
            go($self_url);
        }

        log_activity(lang(array('string' => 'erp invoice ({var:1}) was created', 'vars' => $result['full_number'])), $_SESSION['sessionusername']);

        // The notice belongs to the screen the user lands on, which is the
        // document itself rather than the register.
        $liveform->remove_form();
        $liveform_document = new liveform('edit_erp_invoice');
        $liveform_document->add_notice(lang(array('string' => 'Invoice {var:1} created.', 'vars' => h($result['full_number']))));

        if (function_exists('erp_credit_issued_warning') && (($credit_warning = erp_credit_issued_warning((int) $result['invoice_id'])) !== '')) {
            $liveform_document->add_warning(h($credit_warning));
        }

        if (($twice_warning = erp_supplier_invoice_twice_warning((int) $result['invoice_id'])) !== '') {
            $liveform_document->add_warning($twice_warning);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');

        if (($opening_warning = erp_opening_twice_warning((int) $data['account_id'], (string) $data['issue_date'], 'invoice')) !== '') {
            $liveform_document->add_warning(h($opening_warning));
        }

        foreach (array_merge(erp_stock_sale_short_warnings((int) $result['invoice_id']), erp_stock_fraction_warnings((int) $result['invoice_id'])) as $stock_warning) {
            $liveform_document->add_warning($stock_warning);
        }

        foreach (erp_stock_waiting_notices() as $stock_notice) {
            $liveform_document->add_notice($stock_notice);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_measure.php');

        if (($measure_notice = erp_stock_measure_notice((int) $result['invoice_id'])) !== '') {
            $liveform_document->add_notice($measure_notice);
        }

        pg_form_saved_once_remember('add_erp_manual_invoice', PATH . SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . (int) $result['invoice_id'], 'edit_erp_invoice');

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . (int) $result['invoice_id']);
    }

    $result = erp_invoice_draft_save($data, 0);

    if (!$result['success']) {
        $liveform->mark_error($result['field'] ?? '_error', h($result['error']));
        go($self_url);
    }

    log_activity(lang(array('string' => 'erp invoice draft ({var:1}) was saved', 'vars' => (int) $result['invoice_id'])), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_draft = new liveform('edit_erp_invoice_draft');
    $liveform_draft->add_notice(lang('The draft has been saved. It has no number yet; issue it when it is ready.'));

    if (($twice_warning = erp_supplier_invoice_twice_warning((int) $result['invoice_id'])) !== '') {
        $liveform_draft->add_warning($twice_warning);
    }

    pg_form_saved_once_remember('add_erp_manual_invoice', PATH . SOFTWARE_DIRECTORY . '/edit_erp_invoice_draft.php?id=' . (int) $result['invoice_id'], 'edit_erp_invoice_draft');

    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice_draft.php?id=' . (int) $result['invoice_id']);
}
