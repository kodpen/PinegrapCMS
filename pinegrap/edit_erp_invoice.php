<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - read an invoice.
 *
 * An issued invoice is not edited. It is a document that has already been
 * handed to somebody, so a mistake on it is corrected by a credit note against
 * it rather than by quietly changing what it says. The lines are shown as they
 * were written, with the figure each one was checked against. The one field
 * that may change afterwards is the note at the foot of the document: the
 * ledger does not depend on it.
 *
 * A draft is not a document yet; it is sent on to the draft editor.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/hours_list.php');
include_once('liveform.class.php');
$liveform = new liveform('edit_erp_invoice');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_invoices.php';

// The filtered register the document was opened from: the back arrow, the
// breadcrumb and every reload and form of this screen keep it.
$send_to = pg_send_to_url('');
$send_to_query = ($send_to !== '') ? '&send_to=' . urlencode($send_to) : '';
$self_action = h('edit_erp_invoice.php' . (($send_to !== '') ? '?send_to=' . urlencode($send_to) : ''));

$invoice_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;

$invoice = ($invoice_id > 0)
    ? db_item("SELECT i.*, a.title AS live_account_title, a.tax_number AS live_tax_number, a.tax_office AS live_tax_office
        FROM erp_invoices i
        LEFT JOIN erp_accounts a ON i.account_id = a.id
        WHERE i.id = '" . $invoice_id . "' LIMIT 1")
    : null;

if (!is_array($invoice)) {
    output_error(lang('The invoice could not be found.') . ' <a href="' . h($list_url) . '">' . lang('Invoices') . '</a>');
    exit();
}

// A draft has no number and no movement; it is edited, not read.
if ((string) $invoice['status'] === 'draft') {
    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice_draft.php?id=' . $invoice_id . $send_to_query);
}

if ($_POST) {

    validate_token_field();

    // Every field of the forms is one value. One posted as an array counts as
    // not given: (int) read an array allocation or repeat as record 1 and
    // took that one off or stopped it, (string) wrote "Array" into the note,
    // the buyer's card and the e-mail.
    pg_request_single_values(array('erp_action', 'notes', 'snooze_until', 'settlement_id', 'remainder', 'over_allocated', 'fix_title', 'fix_tax_number', 'fix_tax_office', 'fix_address', 'fix_postcode',
        'fix_city', 'fix_district', 'fix_carrier_title', 'fix_carrier_vkn', 'recur_every', 'recur_first', 'recur_end', 'recur_mode', 'zero_price_ok', 'zero_price_question', 'recurrence_id',
        'mail_to', 'mail_subject', 'mail_message', 'contact_address', 'confirm_unclear'));

    // Taking the invoice's public PDF address back (erp_invoice.php): the
    // address answers 404 from now on, and the next send makes a new one.
    if (($_POST['erp_action'] ?? '') === 'public_link_revoke') {

        if (defined('USER_ERP_READONLY') && USER_ERP_READONLY) {
            $liveform->mark_error('_error', lang('Access denied'));
        } elseif (erp_invoice_public_link_revoke($invoice_id)) {
            $liveform->add_notice(lang('The public address of this invoice was taken back. It no longer opens the PDF.'));
        } else {
            $liveform->mark_error('_error', lang('The change could not be saved.'));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    // The list of hours that goes with the invoice, attached or taken off.
    if (in_array($_POST['erp_action'] ?? '', array('hours_list', 'hours_list_off'), true)) {

        pg_request_single_values(array('hours_names', 'hours_rates'));
        $hours_on = ($_POST['erp_action'] === 'hours_list');
        $hours_error = erp_hours_list_choose($user, $invoice, array('on' => $hours_on, 'names' => !empty($_POST['hours_names']), 'rates' => !empty($_POST['hours_rates'])));

        if ($hours_error !== '') {
            $liveform->mark_error('_error', h($hours_error));
        } else {
            $liveform->add_notice($hours_on ? lang('The list of hours goes with the invoice.') : lang('The list of hours no longer goes with the invoice.'));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query . '#erp-hours-list');
    }

    if (($_POST['erp_action'] ?? '') === 'notes') {

        // An internal note: the copy kept at issue is not drawn again, and
        // the change is announced for the audit trail (includes/erp/invoice_manual.php).
        $saved = erp_invoice_notes_save($invoice_id, $_POST['notes'] ?? '');

        if ($saved['success']) {
            $liveform->add_notice(lang('The note has been saved.'));
        } else {
            $liveform->mark_error('_error', $saved['error']);
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    // Putting the overdue reminders off, or letting them resume. The date
    // itself is checked in the module; the screen only carries the answer.
    if (($_POST['erp_action'] ?? '') === 'snooze') {

        // The field is typed in the site's date format; the module wants Y-m-d.
        $snooze_until = trim((string) ($_POST['snooze_until'] ?? ''));
        $result = (($snooze_until !== '') && validate_date($snooze_until))
            ? erp_overdue_snooze($invoice_id, prepare_form_data_for_input($snooze_until, 'date'))
            : array('success' => false, 'error' => lang('Please enter a valid date.'), 'until' => 0);

        if ($result['success']) {
            log_activity(lang(array('string' => 'erp overdue reminders for ({var:1}) were put off until {var:2}', 'vars' => array($invoice['full_number'], date('Y-m-d', $result['until'])))), $_SESSION['sessionusername']);
            $liveform->add_notice(lang(array('string' => 'The reminders for this invoice are put off until {var:1}.', 'vars' => prepare_form_data_for_output(date('Y-m-d', $result['until']), 'date'))));
        } else {
            $liveform->mark_error('snooze_until', $result['error']);
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    if (($_POST['erp_action'] ?? '') === 'unsnooze') {

        if (erp_overdue_unsnooze($invoice_id)) {
            log_activity(lang(array('string' => 'erp overdue reminders for ({var:1}) were resumed', 'vars' => $invoice['full_number'])), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The reminders for this invoice will resume.'));
        } else {
            $liveform->mark_error('_error', lang('The change could not be saved.'));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    // Taking an allocation off moves money about on paper, so it takes the
    // cash right, like recording the receipt did.
    if (($_POST['erp_action'] ?? '') === 'unsettle') {

        if (!defined('USER_MANAGE_ERP_CASH') || !USER_MANAGE_ERP_CASH) {
            $liveform->mark_error('_error', lang('Access denied'));
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
        }

        // Read while the allocation still names its receipt.
        $freed_id = (int) db_value("SELECT t.doc_id FROM " . pg_erp_settlements_by_id_sql(array((int) ($_POST['settlement_id'] ?? 0))) . " s
            INNER JOIN erp_account_transactions t ON t.id = s.account_txn_id AND t.doc_type = 'collection' LIMIT 1");

        $result = erp_settlement_remove((int) ($_POST['settlement_id'] ?? 0), (int) $user['id'], array('invoice_id' => $invoice_id));

        if ($result['success']) {
            erp_event_receipt_allocated($freed_id);
        }

        if ($result['success'] && !empty($result['remainder'])) {
            $liveform->add_notice(lang('The remainder is open again.'));
        } elseif ($result['success']) {
            log_activity(lang(array('string' => 'erp allocation was removed from invoice ({var:1})', 'vars' => $invoice['full_number'])), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The allocation has been removed.'));
        } else {
            $liveform->mark_error('_error', ($result['error'] !== '') ? $result['error'] : lang('The allocation could not be found.'));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    // A small remainder nobody will collect, given up: an entry on the
    // account, so the cash right, as for a receipt. The amount the question
    // named comes with the press (includes/erp/remainder.php).
    if (($_POST['erp_action'] ?? '') === 'remainder_close') {

        if (!erp_can_record_receipt()) {
            $liveform->mark_error('_error', lang('Access denied'));
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
        }

        $result = erp_remainder_close($invoice_id, (int) $user['id'], (int) ($_POST['remainder'] ?? 0));

        if ($result['success']) {
            $liveform->add_notice(h(lang(array('string' => 'The remainder of {var:1} has been closed. It can be taken back in the Settlement table.', 'vars' => erp_money_out_currency($result['amount'], (string) $invoice['currency'])))));
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    // What a return left on the invoice, more than it asks for, taken off its
    // receipts' allocations (includes/erp/over_allocated.php). The amount the
    // question named comes with the press.
    if (($_POST['erp_action'] ?? '') === 'free') {

        if (!erp_can_record_receipt()) {
            $liveform->mark_error('_error', lang('Access denied'));
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
        }

        $result = erp_over_allocated_free($invoice_id, (int) ($_POST['over_allocated'] ?? 0), (int) $user['id']);

        if ($result['success']) {
            $liveform->add_notice(h(erp_over_allocated_done($result, (string) $invoice['currency'])));
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    // The yes to a send or a hand-over whose last try got no answer: the
    // buttons ask it. A page opened before that try sends without it, and
    // the service refuses.
    if (!empty($_POST['confirm_unclear'])) {
        erp_edoc_invoice_unclear_confirm($invoice_id);
    }

    // The e-document: off to the provider, or a question about where it
    // stands. Both answer in the provider's own words on the notice line.
    if (($_POST['erp_action'] ?? '') === 'edoc_send') {

        $result = erp_edoc_invoice_send($invoice_id, (int) $user['id']);

        if ($result['success']) {
            $liveform->add_notice(h($result['message']));
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    // The draft the provider is holding, handed to the tax authority. A
    // separate action from the send: it never creates anything, so a failed
    // send can be finished here without risking a second draft.
    if (($_POST['erp_action'] ?? '') === 'edoc_submit') {

        $result = erp_edoc_invoice_submit($invoice_id, (int) $user['id']);

        if ($result['success']) {
            $liveform->add_notice(h($result['message']));
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    // The buyer completed where the refusal was read. Writes the account
    // card and this document's copy together and sends nothing: the
    // operator presses send themselves once they can see it will work.
    // Moved to today before it goes: GİB takes documents of one type only in
    // date order, and an unsent invoice is not official yet.
    if (($_POST['erp_action'] ?? '') === 'edoc_redate') {

        $result = erp_edoc_invoice_redate($invoice_id, (int) $user['id']);

        if ($result['success']) {
            $liveform->add_notice(h($result['message']));
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query . '#edoc_date');
    }

    // The same move, and the send straight after it: once the provider has
    // refused the invoice for its date, sending it unchanged is certain to
    // be refused again, so the screen offers the two as one step.
    if (($_POST['erp_action'] ?? '') === 'edoc_redate_send') {

        // Asked before the date is moved for a send that would be refused.
        if (empty($_POST['confirm_unclear']) && erp_edoc_invoice_send_unclear($invoice)) {
            $liveform->mark_error('_error', h(erp_edoc_invoice_unclear_text('send', erp_edoc_active())));
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query . '#edoc_date');
        }

        $moved = erp_edoc_invoice_redate($invoice_id, (int) $user['id']);

        if (!$moved['success']) {
            $liveform->mark_error('_error', h($moved['error']));
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query . '#edoc_date');
        }

        $liveform->add_notice(h($moved['message']));
        $result = erp_edoc_invoice_send($invoice_id, (int) $user['id']);

        if ($result['success']) {
            $liveform->add_notice(h($result['message']));
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    // The order's ship date onto the invoice, where the two differ.
    if (($_POST['erp_action'] ?? '') === 'ship_date_order') {

        $result = erp_invoice_ship_date_use_order($invoice_id);

        if ($result['success']) {
            $liveform->add_notice(h($result['message']));
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    if (($_POST['erp_action'] ?? '') === 'edoc_fix') {

        $result = erp_edoc_invoice_party_fix($invoice_id, array(
            'title' => (string) ($_POST['fix_title'] ?? ''),
            'tax_number' => (string) ($_POST['fix_tax_number'] ?? ''),
            'tax_office' => (string) ($_POST['fix_tax_office'] ?? ''),
            'address' => (string) ($_POST['fix_address'] ?? ''),
            'postcode' => (string) ($_POST['fix_postcode'] ?? ''),
            'city' => (string) ($_POST['fix_city'] ?? ''),
            'district' => (string) ($_POST['fix_district'] ?? ''),
            'carrier_title' => (string) ($_POST['fix_carrier_title'] ?? ''),
            'carrier_vkn' => (string) ($_POST['fix_carrier_vkn'] ?? ''),
        ), (int) $user['id']);

        if ($result['success']) {
            $liveform->add_notice($result['message']);
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
        }

        // A refused save writes nothing, so the form comes back with what was
        // typed rather than with the saved values, the refused box marked.
        foreach (array_keys(erp_edoc_fix_fields()) as $fix_field) {
            if (isset($_POST['fix_' . $fix_field]) && is_string($_POST['fix_' . $fix_field])) {
                $liveform->assign_field_value('fix_' . $fix_field, trim($_POST['fix_' . $fix_field]));
            }
        }

        $liveform->mark_error(((string) ($result['field'] ?? '') !== '') ? 'fix_' . $result['field'] : '_error', $result['error']);

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query . '#edoc_fix');
    }

    if (($_POST['erp_action'] ?? '') === 'edoc_poll') {

        $result = erp_edoc_invoice_poll($invoice_id);

        if ($result['success']) {
            $liveform->add_notice(h($result['message']));
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    if (($_POST['erp_action'] ?? '') === 'cancel') {

        // What erp_invoice_cancel() refuses is asked again on the row as it is
        // now, before the provider: money allocated or a return written after
        // the page was drawn would otherwise leave the document taken back
        // there (a draft deleted, an e-Archive cancelled at GİB) while it
        // stays issued here.
        if ((string) $invoice['status'] === 'cancelled') {
            $cancel_refusal = lang('That invoice has been cancelled.');
        } elseif (erp_invoice_receipt_count($invoice_id) > 0) {
            $cancel_refusal = lang('Money has been allocated to this invoice, so it cannot be cancelled. Undo the settlement first.');
        } elseif (!empty(erp_invoice_returns($invoice_id))) {
            $cancel_refusal = lang('There is a return against this invoice, so it cannot be cancelled.');
        } else {
            $cancel_refusal = '';
        }

        if ($cancel_refusal !== '') {
            $liveform->mark_error('_error', $cancel_refusal);
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
        }

        // A document the provider has is taken back there first, the way the
        // driver says (erp_edoc_invoice_cancellable()); a refusal leaves both
        // sides as they were. The period lock is asked before the provider
        // (erp_edoc_invoice_provider_cancel()), so a document in a closed
        // period is not taken back there only to stay issued here.
        $provider_cancel = erp_edoc_invoice_provider_cancel($invoice_id, '', (int) $user['id']);

        if (!$provider_cancel['success']) {
            $liveform->mark_error('_error', h($provider_cancel['error']));
            go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
        }

        if ((string) $provider_cancel['message'] !== '') {
            $liveform->add_notice(h($provider_cancel['message']));
        }

        $result = erp_invoice_cancel($invoice_id, (int) $user['id']);

        if ($result['success']) {
            log_activity(lang(array('string' => 'erp document ({var:1}) was cancelled', 'vars' => $invoice['full_number'])), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The document has been cancelled.'));

            foreach (erp_stock_shortage_warnings($invoice_id) as $stock_warning) {
                $liveform->add_warning($stock_warning);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_measure.php');

            if (($measure_notice = erp_stock_measure_notice($invoice_id)) !== '') {
                $liveform->add_notice($measure_notice);
            }
        } else {
            $liveform->mark_error('_error', h($result['error']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query);
    }

    // Repeating the invoice: started here with how often, from when, until
    // when and how; stopped here too (includes/erp/invoice_recurring.php).
    if (($_POST['erp_action'] ?? '') === 'recur_start') {

        $started = erp_invoice_recurrence_create($invoice_id, array(
            'every_months' => (int) ($_POST['recur_every'] ?? 1),
            'first_date' => (string) ($_POST['recur_first'] ?? ''),
            'end_date' => trim((string) ($_POST['recur_end'] ?? '')),
            'mode' => (string) ($_POST['recur_mode'] ?? 'draft'),
            'zero_price_ok' => ((string) ($_POST['zero_price_ok'] ?? '') === '1'),
        ), (int) $user['id']);

        if ($started['success']) {
            log_activity(lang(array('string' => 'erp invoice ({var:1}) was set to repeat', 'vars' => $invoice['full_number'])), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The invoice will repeat.'));
        } else {
            // The form comes back as it was sent, with the refused box
            // marked: drawn from its defaults, a second press after fixing
            // only the end date started a monthly series nobody chose.
            foreach (array('recur_every', 'recur_first', 'recur_end', 'recur_mode') as $recur_field) {
                $liveform->assign_field_value($recur_field, trim((string) ($_POST[$recur_field] ?? '')));
            }
            $liveform->assign_field_value('zero_price_question', !empty($started['zero_price']) ? $started['error'] : '');
            $liveform->mark_error((string) ($started['field'] ?? '_error'), h($started['error']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query . '#erp-recurring');
    }

    if (($_POST['erp_action'] ?? '') === 'recur_stop') {

        if (erp_invoice_recurrence_stop((int) ($_POST['recurrence_id'] ?? 0), (int) $user['id'], $invoice_id)) {
            log_activity(lang(array('string' => 'erp invoice ({var:1}) was stopped repeating', 'vars' => $invoice['full_number'])), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The invoice no longer repeats. The invoices it wrote stay.'));
        } else {
            $liveform->mark_error('_error', lang('The change could not be saved.'));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query . '#erp-recurring');
    }

    // "Use this address" in the e-mail form: what is typed there stays, and
    // the recipient follows the account's address.
    if ((($_POST['erp_action'] ?? '') === 'mail') && isset($_POST['contact_address'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_address.php');

        $used = pg_erp_account_address_use((int) $invoice['account_id'], $user, $_POST['contact_address']);
        $mail_to = (string) ($_POST['mail_to'] ?? '');

        $_SESSION['software']['erp_invoice_mail_result'][$invoice_id] = array('type' => $used['success'] ? 'notice' : 'error', 'text' => $used['text']);
        // An empty recipient is left out, so the box starts with the invoice's
        // recipient as on a first visit.
        $_SESSION['software']['erp_mail_draft'][$invoice_id] = array_filter(array(
            'to' => $used['success'] ? pg_erp_address_followed($mail_to, $used['before'], $used['after']) : trim($mail_to),
        ), 'strlen') + array(
            'subject' => (string) ($_POST['mail_subject'] ?? ''),
            'message' => (string) ($_POST['mail_message'] ?? ''),
        );

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query . '#erp-mail');
    }

    // The page lands on the e-mail card, so the answer is drawn in that card
    // (see $mail_result below), not at the page top out of sight.
    if (($_POST['erp_action'] ?? '') === 'mail') {

        // Sent once more after the first answer was lost: one e-mail.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
        $sent = pg_form_saved_once_answer('erp_invoice_mail', function () use ($invoice_id, $user) {
            return erp_mail_invoice_send($invoice_id, (string) ($_POST['mail_to'] ?? ''), (string) ($_POST['mail_subject'] ?? ''),
                (string) ($_POST['mail_message'] ?? ''), (int) $user['id']);
        });

        $_SESSION['software']['erp_invoice_mail_result'][$invoice_id] = array(
            'type' => $sent['success'] ? 'notice' : 'error',
            'text' => !$sent['success'] ? (string) $sent['error'] : ($sent['official']
                ? lang('The invoice was e-mailed, with the official copy of the e-document.')
                : lang('The invoice was e-mailed.')),
            'field' => (string) ($sent['field'] ?? ''),
        );

        if (!$sent['success']) {
            $_SESSION['software']['erp_mail_draft'][$invoice_id] = array(
                'to' => (string) ($_POST['mail_to'] ?? ''),
                'subject' => (string) ($_POST['mail_subject'] ?? ''),
                'message' => (string) ($_POST['mail_message'] ?? ''),
            );
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $invoice_id . $send_to_query . '#erp-mail');
    }
}

// The orders the invoice stands for: none on a typed one, or several.
$invoice_orders = erp_invoice_orders_named($invoice);
$has_orders = (count($invoice_orders) > 1);
$only_order_id = (count($invoice_orders) === 1) ? (int) $invoice_orders[0]['id'] : 0;

$lines = (array) db_items("SELECT i.*, p.image_name, p.name AS product_code
    FROM erp_invoice_items i
    LEFT JOIN products p ON p.id = i.product_id
    WHERE i.invoice_id = '" . $invoice_id . "' ORDER BY i.line_no ASC, i.id ASC");

// A picture per line, when the store shows pictures in tables at all. The
// column disappears entirely when it does not, rather than standing there
// full of placeholders.
$output_line_thumbs = erp_product_thumbs_on();
// An invoice of a shop that charges no tax names none (erp_no_tax_charged()).
require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');
$no_tax_charged = erp_no_tax_charged($invoice);
$output_line_columns = ($output_line_thumbs ? 9 : 8) - ($no_tax_charged ? 2 : 0);

if ($output_line_thumbs) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
    $lines = pg_product_rows_pictures_shown($lines);
}

$settlements = erp_invoice_settlements($invoice_id);
$returns = erp_invoice_returns($invoice_id);
$returned_total = erp_invoice_returned_total($invoice_id);
$open_amount = erp_invoice_open_amount($invoice);

// add_erp_receipt.php is cash-gated and refuses the read-only accountant.
$can_record_receipt = erp_can_record_receipt();

$is_return = ((string) $invoice['doc_type'] === 'return');
$is_cancelled = ((string) $invoice['status'] === 'cancelled');

// Every figure on the document is in its own currency. A document in another
// currency also states its rate and its base-currency total, once.
$currency = strtoupper(trim((string) $invoice['currency']));
$is_foreign = ($currency !== erp_base_currency());

$money = function ($kurus, $show_sign = true) use ($currency) {
    return h(erp_money_out_currency((int) $kurus, $currency, $show_sign));
};

// Cancelling is for a document nothing has been hung on yet. Once money has
// been allocated to it or goods have come back against it, the way out is a
// return, not a quiet withdrawal. The gift card allocation the invoice posted
// for itself is not somebody's money and is reversed with the document. A
// document dated inside the locked period stays as it was filed, and what the
// provider allows decides the button's words and whether it is offered.
$cancel_locked = (!$is_cancelled && (erp_lock_refusal((string) $invoice['issue_date']) !== ''));
$provider_cancellable = !$is_cancelled ? erp_edoc_invoice_cancellable($invoice) : array('ok' => true, 'manual' => false, 'reason' => '', 'url' => '');
$can_cancel = !$is_cancelled && !$cancel_locked && !empty($provider_cancellable['ok'])
    && (erp_invoice_receipt_count($invoice_id) === 0) && empty($returns);

// The cancel button's ask names the document and what happens at the
// provider: a document the provider has is taken back there first
// (erp_edoc_invoice_provider_cancel()), and neither side can be undone.
$cancel_provider_label = ((string) ($provider_cancellable['provider'] ?? '') !== '') ? (string) (erp_edoc_info($provider_cancellable['provider'])['label'] ?? '') : '';
$cancel_at_provider = (trim((string) ($invoice['edoc_external_id'] ?? '')) !== '') || !in_array((string) ($invoice['edoc_status'] ?? 'none'), array('none', 'error', 'rejected'), true);

if (!empty($provider_cancellable['manual'])) {
    $cancel_confirm = lang(array('string' => 'Cancel {var:1} here too? Do it only once it has been taken back at {var:2}. It keeps its number and stays in the register as cancelled; this cannot be undone.', 'vars' => array($invoice['full_number'], $cancel_provider_label)));
} elseif ($cancel_at_provider && ($cancel_provider_label !== '')) {
    $cancel_confirm = lang(array('string' => 'Cancel {var:1}? It is taken back at {var:2} first (a draft is deleted there, an e-Archive document is cancelled at the tax office), then it stays in the register here as cancelled. This cannot be undone.', 'vars' => array($invoice['full_number'], $cancel_provider_label)));
} else {
    $cancel_confirm = lang(array('string' => 'Cancel {var:1}? It keeps its number and stays in the register as cancelled. This cannot be undone.', 'vars' => $invoice['full_number']));
}
$can_return = (!$is_cancelled && !$is_return && ($invoice['doc_type'] === 'invoice'));

// A fully returned invoice stays issued or paid (it is never cancelled), so
// the button goes by the quantities left: once every line is back it would
// only lead to a refusal, and a short line says why it is gone.
$returned_in_full = false;

if ($can_return && !erp_return_lines_left(erp_returnable_lines($invoice_id))) {
    $can_return = false;
    $returned_in_full = true;
}

// The reason is printed under the buttons, beside the disabled Cancel: a
// title on a disabled button is a hover popover that keyboard and touch users
// never see. An offered Cancel prints what happens at the provider.
$cancel_note = '';

if ($can_cancel) {
    $cancel_note = (string) $provider_cancellable['reason'];
} elseif (!$is_cancelled) {
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_cancel_reason.php');
    $cancel_note = erp_invoice_cancel_reason(erp_invoice_cancel_facts($settlements) + array(
        'locked'           => $cancel_locked,
        'lock_date'        => prepare_form_data_for_output(erp_lock_date(), 'date', false),
        'provider_reason'  => empty($provider_cancellable['ok']) ? (string) $provider_cancellable['reason'] : '',
        'returned'         => !empty($returns),
        'returned_in_full' => $returned_in_full,
        'can_return'       => $can_return,
        'can_cash'         => defined('USER_MANAGE_ERP_CASH') && USER_MANAGE_ERP_CASH,
    ));
}

// The read-only accountant sees the document but no control that changes
// it: the gate would refuse every one of them only after the press.
$erp_readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

if ($erp_readonly) {
    $can_cancel = false;
    $can_return = false;
    $cancel_note = '';
}

$status_labels = erp_invoice_status_labels();

// The lines are shown in the order they were written on the document, so this
// is deliberately not a sortable list: a line number is part of what the document
// says, and sorting it away would show something the customer never received.
$output_lines = '';

if ($has_orders) {
    foreach ($lines as $line_key => $line) {
        $lines[$line_key]['order_id'] = erp_invoice_line_order($invoice, $line);
    }

    $lines = erp_invoice_lines_headed($lines, $invoice_orders);
}

foreach ($lines as $line) {
    if (($line['order_heading'] ?? '') !== '') {
        $output_lines .= '
        <tr>
            <th colspan="' . $output_line_columns . '" scope="rowgroup" class="align-middle fg-secondary">' . h($line['order_heading']) . '</th>
        </tr>';
    }

    $discount = (int) $line['discount_amount'];

    // How the discount was made up: the store's campaign on the product and
    // the rate typed on top of it, when either is on the line.
    $discount_parts = array();
    if ((float) ($line['offer_discount_rate'] ?? 0) > 0) {
        $discount_parts[] = lang('Campaign') . ' ' . erp_percent_text($line['offer_discount_rate']);
    }
    if ((float) ($line['discount_rate'] ?? 0) > 0) {
        $discount_parts[] = erp_percent_text($line['discount_rate']);
    }
    $output_discount_note = (($discount > 0) && (count($discount_parts) > 0))
        ? '<div class="small fg-secondary text-nowrap">' . h(implode(' + ', $discount_parts)) . '</div>'
        : '';

    $output_lines .= '
        <tr>
            <td class="align-middle fg-secondary">' . (int) $line['line_no'] . '</td>
            ' . ($output_line_thumbs
                ? '<td class="align-middle" style="width:3.5rem">' . erp_product_thumb((string) ($line['image_name'] ?? ''), 40) . '</td>'
                : '') . '
            <td class="align-middle text-break" style="min-width:12rem">' . h($line['description']) . erp_line_code_html($line['product_code'] ?? '', $line['description'])
                . ((trim((string) ($line['withholding_code'] ?? '')) !== '')
                    ? '<div class="small fg-secondary">' . h(lang(array('string' => 'VAT withholding {var:1}: {var:2}', 'vars' => array(
                        erp_withholding_label((string) $line['withholding_code'], (float) $line['withholding_rate'], false),
                        erp_money_out_currency((int) ($line['withholding_amount'] ?? 0), $currency))))) . '</div>'
                    : '') . '</td>
            <td class="align-middle text-end" data-sort="' . (float) $line['quantity'] . '">' . erp_quantity_unit_html($line['quantity'], (string) $line['unit_code']) . '</td>
            <td class="align-middle text-end" data-sort="' . h(erp_price_exact($line, 'unit_price')) . '">' . h(erp_price_out(erp_price_exact($line, 'unit_price'), $currency)) . '</td>
            <td class="align-middle text-end" data-sort="' . (int) $discount . '">' . (($discount > 0) ? '<span class="text-nowrap">&minus;' . $money($discount) . '</span>' : '') . $output_discount_note . '</td>
            <td class="align-middle text-end" data-sort="' . ((int) $line['line_total'] - $discount) . '">' . $money((int) $line['line_total'] - $discount) . '</td>
            ' . ($no_tax_charged ? '' : '<td class="align-middle text-end text-nowrap" data-sort="' . ((float) $line['tax_rate'] + (float) ($line['tax2_rate'] ?? 0)) . '">' . h(erp_percent_text($line['tax_rate']) . (((float) ($line['tax2_rate'] ?? 0) > 0) ? (' + ' . erp_percent_text($line['tax2_rate'])) : '')) . '</td>
            <td class="align-middle text-end" data-sort="' . (int) $line['tax_total'] . '">' . $money((int) $line['tax_total']) . '</td>') . '
        </tr>';
}

if ($output_lines === '') {
    $output_lines = pg_table_empty_row($output_line_columns, lang('This invoice has no lines.'));
}

// What the document did to stock and cost (includes/erp/stock.php). A move
// still waiting to be counted - its request ended before the count changed -
// is counted now, so the card shows the count as it is.
$output_stock = '';

if (function_exists('erp_stock_ready') && erp_stock_ready() && ((string) $invoice['status'] !== 'draft')) {
    erp_stock_apply_pending();

    $stock_moves = erp_stock_document_moves($invoice_id);
    $stock_kinds = erp_stock_kinds();
    $costless = erp_profit_costless_products(array_column($stock_moves, 'product_id'));
    $stock_rows = '';

    foreach ($stock_moves as $move) {
        $product_name = (trim((string) $move['product_name']) !== '') ? (string) $move['product_name'] : (string) $move['product_sku'];
        $cost_texts = erp_stock_move_cost_texts($move, $costless);

        $stock_rows .= '
                        <tr>
                            <td class="align-middle text-break" style="min-width:10rem">' . h($product_name) . ((trim((string) $move['product_sku']) !== '') ? '<div class="small fg-secondary font-monospace">' . h($move['product_sku']) . '</div>' : '') . '</td>
                            <td class="align-middle">' . h($stock_kinds[(string) $move['kind']] ?? (string) $move['kind']) . '</td>
                            <td class="align-middle">' . h(erp_stock_effect_text($move)) . '</td>
                            <td class="align-middle text-end text-nowrap" data-sort="' . erp_stock_cost_millionths($move, 'unit_cost') . '">' . h($cost_texts['unit']) . '</td>
                            <td class="align-middle text-end text-nowrap" data-sort="' . (int) $move['cost_total'] . '">' . h($cost_texts['total']) . '</td>
                        </tr>';
    }

    $stock_note = '';

    if ($stock_rows === '') {
        if (((string) $invoice['direction'] === 'sales') && $invoice_orders) {
            $stock_note = lang('Raised from an order: the order took the goods out of stock, so this document does not move it.');
        } elseif ((int) db_value("SELECT COUNT(*) FROM erp_invoice_items WHERE invoice_id = '" . $invoice_id . "' AND product_id > 0") === 0) {
            $stock_note = lang('No line is linked to a product, so stock and cost are unchanged.');
        } else {
            $stock_note = lang('This document was issued before stock was kept from documents; it moved nothing.');
        }
    }

    $output_stock = '
            <div class="card my-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <span>' . lang('Stock') . '</span>
                    <a class="btn btn-sm btn-outline theme-secondary m-1" href="erp_stock.php"><i class="bi bi-boxes me-3" aria-hidden="true"></i>' . lang('Stock and cost') . '</a>
                </div>' . (($stock_rows !== '') ? '
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover align-middle mb-0" data-pg-sort>
                        <thead>
                            <tr>
                                <th>' . lang('Product') . '</th>
                                <th>' . lang('Movement') . '</th>
                                <th>' . lang('Stock') . '</th>
                                <th class="text-end">' . lang('Unit cost') . '</th>
                                <th class="text-end">' . lang('Cost') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $stock_rows . '</tbody>
                    </table>
                </div>' : '
                <div class="card-body pt-0 small fg-secondary">' . h($stock_note) . '</div>') . '
            </div>';
}

// The money behind the paid figure. Shown even when it is one line, because
// "paid" without saying which receipt paid it is the thing nobody can reconcile.
$output_settlements = '';
$given_up = 0;
$cash_rounding = 0;
// Why a closed remainder of the locked books stays; an invoice has one.
$unsettle_locked = '';

if (!empty($settlements)) {
    $output_settlements = '
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 mt-5" data-pg-sort>
                            <thead>
                                <tr>
                                    <th>' . lang('Date') . '</th>
                                    <th>' . lang('Description') . '</th>
                                    <th>' . lang('Till or Bank Account') . '</th>
                                    <th class="text-end">' . lang('Amount') . '</th>
                                    <th class="text-end" data-pg-sort="none">' . lang(array('string' => 'Action')) . '</th>
                                </tr>
                            </thead>
                            <tbody>';

    // The receipt behind an allocation opens on its own screen; the allocation
    // itself can be taken off by whoever may move cash. The gift card's is not
    // anybody's decision and goes only with the invoice.
    $can_unsettle = (!$is_cancelled && defined('USER_MANAGE_ERP_CASH') && USER_MANAGE_ERP_CASH);
    // erp_receipt.php is cash-gated: without the right the icon would only
    // lead to "Access denied", so it is left out.
    $can_open_receipt = erp_can_open_receipt();
    $settlement_changes = erp_settlement_changes("e.invoice_id = '" . (int) $invoice_id . "'");

    foreach ($settlements as $settlement) {
        $is_receipt = in_array((string) $settlement['source_type'], array('collection', 'payment'), true);

        $output_actions = '';
        if ($can_open_receipt && $is_receipt && ((int) $settlement['cash_id'] > 0)) {
            $output_actions .= '<a class="btn btn-sm btn-outline theme-secondary" href="erp_receipt.php?id=' . (int) $settlement['cash_id'] . '" title="' . (((string) $settlement['source_type'] === 'payment') ? lang('Payment') : lang('Receipt')) . '"><i class="bi bi-receipt"></i></a> ';
        }
        $is_remainder = ((string) $settlement['source_type'] === 'remainder');
        $given_up += $is_remainder ? (int) $settlement['amount'] : 0;
        $is_rounding = ((string) $settlement['source_type'] === 'cash_rounding');
        $cash_rounding += $is_rounding ? (int) $settlement['amount'] : 0;
        $unsettle_label = $is_remainder ? lang('Take the closed remainder back') : lang('Remove allocation');
        $unsettle_question = $is_remainder
            ? lang('Take the closed remainder back? The invoice asks for it again and the account carries it again from today.')
            : trim(lang('Remove this allocation? The money stays on the account; the invoice will ask for it again.') . ' ' . erp_settlement_closed_note((string) $settlement['doc_date']));

        // It goes with its receipt's allocation, so it has no button of its own.
        // A closed remainder is an entry on the account, which the lock keeps.
        if ($can_unsettle && ((int) $settlement['amount'] !== 0) && !$is_rounding && ((string) $settlement['source_type'] !== 'gift_card')) {
            $settlement_locked = $is_remainder ? erp_lock_refusal((string) $settlement['doc_date']) : '';

            $output_actions .= '<form method="post" action="' . $self_action . '" class="d-inline">
                                        ' . get_token_field() . '
                                        <input type="hidden" name="id" value="' . $invoice_id . '" />
                                        <input type="hidden" name="erp_action" value="unsettle" />
                                        <input type="hidden" name="settlement_id" value="' . (int) $settlement['id'] . '" />
                                        <button type="submit" class="btn btn-sm btn-outline theme-warning" title="' . h($unsettle_label) . '" aria-label="' . h($unsettle_label) . '"' . (($settlement_locked !== '')
                                            ? ' disabled aria-describedby="erp_unsettle_locked"'
                                            : ' data-confirm-content="' . h($unsettle_question) . '"') . '><i class="bi bi-x-circle" aria-hidden="true"></i></button>
                                    </form>';
            $unsettle_locked = ($settlement_locked !== '') ? $settlement_locked : $unsettle_locked;
        }

        $output_settlements .= '
                                <tr>
                                    <td class="text-nowrap" data-sort="' . h(str_replace('-', '', (string) $settlement['doc_date'])) . '">' . h(prepare_form_data_for_output($settlement['doc_date'], 'date')) . '</td>
                                    <td>' . h($settlement['description'])
                                        . erp_settlement_changes_html($settlement_changes[(int) $settlement['id']] ?? array(), $money) . '</td>
                                    <td>' . h($settlement['cash_account_name']) . '</td>
                                    <td class="text-end" data-sort="' . (int) $settlement['amount'] . '">' . $money((int) $settlement['amount'])
                                        . ($is_foreign ? ' <span class="fg-secondary small">' . h(erp_money_out((int) $settlement['amount_base'])) . '</span>' : '') . '</td>
                                    <td class="text-end text-nowrap">' . $output_actions . '</td>
                                </tr>';
    }

    $output_settlements .= '
                            </tbody>
                        </table>
                    </div>';

    if ($unsettle_locked !== '') {
        $output_settlements .= '
                    <p class="small fg-secondary mt-3 mb-0" id="erp_unsettle_locked">' . h($unsettle_locked) . '</p>';
    }
}

// Money the account already holds and no invoice has taken: asked for again
// here unless the reader sees it.
$output_open_deposits = erp_open_deposits_html(erp_open_deposits($invoice), $invoice, $currency);

// What a return left here, more than the invoice asks for now, and the
// receipts it stands on.
$over_allocated = erp_over_allocated($invoice);
$output_over_allocated = '';

if ($over_allocated['over'] > 0) {
    foreach ($over_allocated['rows'] as $over_row) {
        $output_over_allocated .= '
                                <li class="mt-3">' . erp_receipt_link_html((int) $over_row['cash_id'], erp_over_allocated_receipt_name($over_row), 'pg-link-body-emphasis')
            . ' &middot; ' . h(prepare_form_data_for_output((string) $over_row['doc_date'], 'date', false)) . ' &middot; <b class="text-nowrap">' . $money($over_row['over']) . '</b></li>';
    }

    $output_over_allocated = erp_over_allocated_html($over_allocated, $invoice, '<ul class="list-unstyled mb-0">' . $output_over_allocated . '
                            </ul>', $can_record_receipt ? '<form method="post" action="' . $self_action . '" class="mt-3">
                                ' . get_token_field() . '
                                <input type="hidden" name="id" value="' . $invoice_id . '" />
                                <input type="hidden" name="erp_action" value="free" />' : '');
}

// The returns, listed on the document they were raised against, because that is
// where somebody looking at a total that no longer matches will look first.
$output_returns = '';

if (!empty($returns)) {
    $output_returns = '
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 mt-5" data-pg-sort>
                            <thead>
                                <tr>
                                    <th>' . lang('Date') . '</th>
                                    <th>' . lang('Return') . '</th>
                                    <th class="text-end">' . lang('Amount') . '</th>
                                </tr>
                            </thead>
                            <tbody>';

    foreach ($returns as $return) {
        $output_returns .= '
                                <tr>
                                    <td class="text-nowrap" data-sort="' . h(str_replace('-', '', (string) $return['issue_date'])) . '">' . h(prepare_form_data_for_output($return['issue_date'], 'date')) . '</td>
                                    <td><a href="edit_erp_invoice.php?id=' . (int) $return['id'] . '">' . h($return['full_number']) . '</a></td>
                                    <td class="text-end" data-sort="' . (int) $return['grand_total'] . '">' . $money((int) $return['grand_total']) . '</td>
                                </tr>';
    }

    $output_returns .= '
                            </tbody>
                        </table>
                    </div>';
}

// A small remainder can be given up, up to the limit the store set, by
// whoever may record money on the account.
$output_remainder = '';

if ($can_record_receipt && (erp_remainder_refusal($invoice, $open_amount, erp_remainder_limit()) === '')) {
    $remainder_account = (trim((string) ($invoice['account_title'] ?? '')) !== '') ? (string) $invoice['account_title'] : (string) $invoice['live_account_title'];
    $output_remainder = '
                            <form method="post" action="' . $self_action . '" class="mt-3">
                                ' . get_token_field() . '
                                <input type="hidden" name="id" value="' . $invoice_id . '" />
                                <input type="hidden" name="erp_action" value="remainder_close" />
                                <input type="hidden" name="remainder" value="' . $open_amount . '" />
                                <button type="submit" class="pg-button pg-button-quiet pg-button-sm" data-confirm-content="' . h(erp_remainder_question($invoice, $open_amount, $remainder_account)) . '"><i class="bi bi-check2-square" aria-hidden="true"></i>' . lang('Close the remainder') . '</button>
                            </form>';
}

$output_order = $invoice_orders
    ? erp_invoice_orders_links($invoice_orders)
    : '<span class="fg-secondary">&mdash;</span>';

// The quote the invoice was made from (8.58), when it is still there.
$quote_number = ((int) ($invoice['quote_id'] ?? 0) > 0)
    ? (string) db_value("SELECT full_number FROM erp_quotes WHERE id = '" . (int) $invoice['quote_id'] . "' LIMIT 1")
    : '';
$output_quote = ($quote_number !== '')
    ? '<div class="mb-3"><a href="edit_erp_quote.php?id=' . (int) $invoice['quote_id'] . '"><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'From quote {var:1}', 'vars' => $quote_number))) . '</a></div>'
    : '';

// The purchase order it was made from (10.58), the same way.
$purchase_order_number = ((int) ($invoice['purchase_order_id'] ?? 0) > 0)
    ? (string) db_value("SELECT full_number FROM erp_purchase_orders WHERE id = '" . (int) $invoice['purchase_order_id'] . "' LIMIT 1")
    : '';
if ($purchase_order_number !== '') {
    $output_quote .= '<div class="mb-3"><a href="edit_erp_purchase_order.php?id=' . (int) $invoice['purchase_order_id'] . '"><i class="bi bi-cart-check me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'From purchase order {var:1}', 'vars' => $purchase_order_number))) . '</a></div>';
}

// The counterparty as it read when the document was issued; the live card
// only for documents written before the copy existed.
$has_snapshot = (trim((string) ($invoice['account_title'] ?? '')) !== '');
$account_title = $has_snapshot ? (string) $invoice['account_title'] : (string) $invoice['live_account_title'];
$account_tax_number = $has_snapshot ? (string) $invoice['account_tax_number'] : (string) $invoice['live_tax_number'];
$account_tax_office = $has_snapshot ? (string) $invoice['account_tax_office'] : (string) $invoice['live_tax_office'];

$output_account = ((int) $invoice['account_id'] > 0)
    ? '<a href="edit_erp_account.php?id=' . (int) $invoice['account_id'] . '">' . h($account_title) . '</a>'
    : h($account_title);

if (!$liveform->field_in_session('notes')) {
    $liveform->assign_field_value('notes', (string) ($invoice['notes'] ?? ''));
}

$output_supplier = '';
if (((string) $invoice['direction'] === 'purchase') && (trim((string) $invoice['supplier_invoice_no']) !== '')) {
    $supplier_date = (string) $invoice['supplier_invoice_date'];
    $output_supplier = '
                        <dt>' . lang('Supplier Invoice Number') . '</dt><dd>' . h($invoice['supplier_invoice_no']) . (($supplier_date !== '' && $supplier_date !== '0000-00-00') ? ' <span class="pg-kv-note">' . h(prepare_form_data_for_output($supplier_date, 'date')) . '</span>' : '') . '</dd>';
}

// Where a sales invoice or return stands in the accounting service the site
// books into.
if ((string) $invoice['direction'] === 'sales') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_log.php');
    $accounting_sync_line = pg_accounting_sync_record_line('erp_invoices', (int) $invoice['id']);

    if ($accounting_sync_line) {
        $output_supplier .= '
                        <dt>' . h($accounting_sync_line['label']) . '</dt><dd>' . $accounting_sync_line['html'] . '</dd>';
    }
}

// The internet sale block: an e-archive invoice for a sale made over the
// internet has to state how and when it was paid, who carried the goods and
// when they left, and the address it was sold at. Only shown for such a sale.
$output_internet_sale = '';
if ((int) ($invoice['is_internet_sale'] ?? 0) === 1) {
    $empty = '<span class="fg-secondary">&mdash;</span>';

    $date_out = function ($date) use ($empty) {
        $date = (string) $date;
        return ($date !== '' && $date !== '0000-00-00') ? h(prepare_form_data_for_output($date, 'date')) : $empty;
    };

    $payment_code = (string) ($invoice['payment_method'] ?? '');
    $payment_labels = erp_payment_method_labels();
    $output_payment_method = ($payment_code !== '') ? h($payment_labels[$payment_code] ?? $payment_code) : $empty;

    $carrier_title = (string) ($invoice['carrier_title'] ?? '');
    $carrier_vkn = (string) ($invoice['carrier_vkn'] ?? '');
    $output_carrier = ($carrier_title !== '' || $carrier_vkn !== '')
        ? h($carrier_title) . (($carrier_vkn !== '') ? ' <span class="pg-kv-note">' . h($carrier_vkn) . '</span>' : '')
        : $empty;

    $web_address = (string) ($invoice['web_address'] ?? '');
    $output_web_address = ($web_address !== '') ? h($web_address) : $empty;

    $output_internet_sale = '
                    <dl class="pg-kv pg-kv-rule">
                        <dt>' . lang('Payment Method') . '</dt><dd>' . $output_payment_method . '</dd>
                        <dt>' . lang('Payment Date') . '</dt><dd>' . $date_out($invoice['payment_date'] ?? '') . '</dd>
                        <dt>' . lang('Shipment Date') . '</dt><dd>' . $date_out($invoice['shipment_date'] ?? '') . '</dd>
                        <dt>' . lang('Carrier') . '</dt><dd>' . $output_carrier . '</dd>
                        <dt>' . lang('Web Address') . '</dt><dd>' . $output_web_address . '</dd>
                    </dl>';
}

// The order's ship date beside the invoice's own, where the two differ: with
// the button that takes it over while the e-document has not gone, as one
// plain line after that.
$output_ship_date = '';
$ship_date = erp_invoice_ship_date_difference($invoice);

if (($ship_date !== null) && $ship_date['open']) {
    $output_ship_date = '
                    <div class="mt-5" id="ship_date">
                        <div class="alert theme-warning d-flex align-items-start gap-3 mb-3" role="alert">
                            <i class="bi bi-calendar-x" aria-hidden="true"></i>
                            <div>' . h($ship_date['text']) . '</div>
                        </div>
                        ' . ($erp_readonly ? '' : '<form method="post" action="' . $self_action . '">
                            ' . get_token_field() . '
                            <input type="hidden" name="id" value="' . $invoice_id . '" />
                            <input type="hidden" name="erp_action" value="ship_date_order" />
                            <button type="submit" class="pg-button pg-button-ghost pg-button-sm"><i class="bi bi-calendar-check" aria-hidden="true"></i>' . h(lang(array('string' => 'Use the order\'s date ({var:1})', 'vars' => prepare_form_data_for_output($ship_date['date'], 'date', false)))) . '</button>
                        </form>') . '
                    </div>';
} elseif ($ship_date !== null) {
    $output_ship_date = '
                    <div class="small fg-secondary mt-3" id="ship_date">' . h($ship_date['text']) . '</div>';
}

// The overdue reminders, for a claim that can be late. The card appears once
// the store has switched reminders on, or once this document has been in a
// digest; a store that never set a threshold is not told about it on every
// invoice.
$output_reminders = '';
$reminder = erp_overdue_invoice_state($invoice);

if (($reminder['phase'] !== 'off') || ($reminder['notified_at'] > 0) || ($reminder['snoozed_until'] > 0)) {

    $date_stamp = function ($stamp) {
        return h(prepare_form_data_for_output(date('Y-m-d', (int) $stamp), 'date'));
    };

    $reminder_lines = array();

    switch ($reminder['phase']) {
        case 'not_due':
            $reminder_lines[] = lang('Not yet due.');
            break;
        case 'on_road':
            $reminder_lines[] = lang('The order is paid on delivery and is not delivered yet, so this invoice is not overdue and no reminder goes out.');
            break;
        case 'counter_paid':
            $reminder_lines[] = lang('The buyer paid at the counter, but the payment is not recorded yet. No reminder and no late payment fee goes out for this invoice.');
            break;
        case 'below':
            $reminder_lines[] = lang(array('string' => '{var:1} day(s) overdue; the reminder threshold for this account is {var:2} days. It will be announced once it passes.', 'vars' => array($reminder['days'], $reminder['threshold'])));
            break;
        case 'pending':
            $reminder_lines[] = lang(array('string' => '{var:1} day(s) overdue, past the {var:2}-day threshold. It will be announced in the next digest.', 'vars' => array($reminder['days'], $reminder['threshold'])));
            break;
        case 'pending_second':
            $reminder_lines[] = lang(array('string' => 'Announced on {var:1}. A month past the threshold and still open: the next digest lists it a second and last time.', 'vars' => $date_stamp($reminder['notified_at'])));
            break;
        case 'covered':
            if ($reminder['covered_by']) {
                $reminder_lines[] = lang(array('string' => ($reminder['money_used'] > 0)
                    ? '{var:1} day(s) overdue, past the {var:2}-day threshold. No reminder goes out: the unallocated money on the account and what you owe it on due purchase invoices cover it.'
                    : '{var:1} day(s) overdue, past the {var:2}-day threshold. No reminder goes out: what you owe this account on due purchase invoices covers it.', 'vars' => array($reminder['days'], $reminder['threshold'])));
            } else {
                $reminder_lines[] = lang(array('string' => '{var:1} day(s) overdue, past the {var:2}-day threshold. No reminder goes out: the unallocated money on the account covers it.', 'vars' => array($reminder['days'], $reminder['threshold'])));
            }
            if ($reminder['notified_at'] > 0) {
                $reminder_lines[] = lang(array('string' => 'Announced on {var:1}.', 'vars' => $date_stamp($reminder['notified_at'])));
            }
            break;
        case 'snoozed':
            $reminder_lines[] = lang(array('string' => 'Put off: left out of the digests until {var:1}.', 'vars' => $date_stamp($reminder['snoozed_until'])));
            if ($reminder['notified_at'] > 0) {
                $reminder_lines[] = lang(array('string' => 'Announced on {var:1}.', 'vars' => $date_stamp($reminder['notified_at'])));
            }
            break;
        case 'announced':
            $reminder_lines[] = lang(array('string' => 'Announced on {var:1}.', 'vars' => $date_stamp($reminder['notified_at'])));
            if ($reminder['second_notified_at'] > 0) {
                $reminder_lines[] = lang(array('string' => 'Announced a second and last time on {var:1}. From now on it only counts in the total.', 'vars' => $date_stamp($reminder['second_notified_at'])));
            }
            break;
        default:
            // Nothing ahead: reminders are off, or the document is no longer
            // a claim that can be late (paid, cancelled). What was said about
            // it is still worth reading.
            if (!erp_overdue_notify_enabled()) {
                $reminder_lines[] = lang('Reminders are switched off in Site Settings › Accounting › Reminders and notices.');
            }
            if ($reminder['notified_at'] > 0) {
                $reminder_lines[] = lang(array('string' => 'Announced on {var:1}.', 'vars' => $date_stamp($reminder['notified_at'])));
            }
            if ($reminder['second_notified_at'] > 0) {
                $reminder_lines[] = lang(array('string' => 'Announced a second and last time on {var:1}. From now on it only counts in the total.', 'vars' => $date_stamp($reminder['second_notified_at'])));
            }
    }

    if ($reminder['order_cancelled'] && ($reminder['phase'] !== 'counter_paid')) {
        $reminder_lines[] = lang('Its order was cancelled: the customer gets no reminder and no late payment fee for this invoice. Cancel or return the invoice.');
    }

    if ($reminder['customer_notified_at'] > 0) {
        $reminder_lines[] = lang(array('string' => 'The customer was e-mailed on {var:1}.', 'vars' => $date_stamp($reminder['customer_notified_at'])));
    } elseif (defined('ERP_OVERDUE_NOTIFY_CUSTOMER') && ERP_OVERDUE_NOTIFY_CUSTOMER && !$reminder['order_cancelled'] && !in_array($reminder['phase'], array('off', 'counter_paid'), true)) {
        if (!$reminder['customer_wanted']) {
            $reminder_lines[] = lang('This account does not receive reminder e-mails.');
        } elseif ($reminder['customer_address'] === '') {
            $reminder_lines[] = lang('The account has no e-mail address, so the customer cannot be written to.');
        }
    }

    $sms_queued_at = erp_overdue_sms_queued_at((int) $invoice['account_id'], $reminder['notified_at'], $reminder['second_notified_at']);

    if ($sms_queued_at > 0) {
        $reminder_lines[] = lang(array('string' => 'A reminder text message to the customer was queued on {var:1}.', 'vars' => $date_stamp($sms_queued_at)));
    }

    $output_reminder_lines = '';
    foreach ($reminder_lines as $line) {
        $output_reminder_lines .= '<div>' . h($line) . '</div>';
    }

    // The purchase invoices that cover it, each on its own screen.
    if ($reminder['covered_by']) {
        $output_reminder_lines .= '<div>' . h(lang('Covered by')) . ' ' . implode(', ', array_map(function ($purchase) {
            // A line of an opening balance has no document to open.
            return ((int) $purchase['id'] <= 0) ? h($purchase['number']) : '<a href="edit_erp_invoice.php?id=' . (int) $purchase['id'] . '" class="pg-link-body-emphasis">' . h(($purchase['number'] !== '') ? $purchase['number'] : '#' . (int) $purchase['id']) . '</a>';
        }, $reminder['covered_by'])) . '</div>';
    }

    // A snooze is offered while the reminders have anything left to say: up
    // to and including the second announcement.
    $can_snooze = !$erp_readonly && !in_array($reminder['phase'], array('off', 'counter_paid'), true) && (($reminder['second_notified_at'] === 0) || ($reminder['phase'] === 'snoozed'));

    $output_snooze = '';

    if ($can_snooze) {
        $default_until = ($reminder['snoozed_until'] > time()) ? date('Y-m-d', $reminder['snoozed_until']) : date('Y-m-d', strtotime('+14 days'));

        if (!$liveform->field_in_session('snooze_until')) {
            $liveform->assign_field_value('snooze_until', prepare_form_data_for_output($default_until, 'date'));
        }

        $output_snooze = '
                        <form name="snooze_form" action="' . $self_action . '" method="post" class="row g-3 align-items-end">
                            ' . get_token_field() . '
                            <input type="hidden" name="id" value="' . $invoice_id . '" />
                            <input type="hidden" name="erp_action" value="snooze" />
                            <div class="col-12 sm:col-7">
                                <label for="snooze_until" class="form-label">' . lang('Put the reminders off until') . '</label>
                                ' . $liveform->output_field(array(
                                    'type' => 'text', 'id' => 'snooze_until', 'data-pg-date' => '', 'name' => 'snooze_until',
                                    'class' => 'form-control', 'size' => '10', 'maxlength' => '10',
                                    'autocomplete' => 'off')) . '
                            </div>
                            <div class="col-12 sm:col-5">
                                <button type="submit" name="submit_snooze" value="Snooze" class="btn btn-outline theme-secondary w-100"><i class="bi bi-bell-slash me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Put off') . '</span></button>
                            </div>
                        </form>'
            . (($reminder['phase'] === 'snoozed')
                ? '
                        <form name="unsnooze_form" action="' . $self_action . '" method="post" class="mt-3">
                            ' . get_token_field() . '
                            <input type="hidden" name="id" value="' . $invoice_id . '" />
                            <input type="hidden" name="erp_action" value="unsnooze" />
                            <button type="submit" name="submit_unsnooze" value="Resume" class="btn btn-link pg-link-body-emphasis text-decoration-none p-0"><i class="bi bi-bell me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Let the reminders resume') . '</span></button>
                        </form>'
                : '');
    }

    $output_reminders = '
            <div class="card my-7">
                <div class="card-header bg-reset border-0 pg-title-section">
                    ' . lang('Overdue reminders') . '
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12 lg:col-7 my-3">' . $output_reminder_lines . '
                            <div class="form-text">' . lang('The digest goes to the panel bell, by e-mail and to subscribed devices as set in Site Settings › Accounting › Reminders and notices. A document is announced when it passes the threshold and once more a month later; putting it off keeps it out of the digests until the date you choose.') . '</div>
                        </div>
                        <div class="col-12 lg:col-5 my-3">' . $output_snooze . '
                        </div>
                    </div>
                </div>
            </div>';
}

// The delivery note for what this invoice sold: the one written, or the way
// to write it. The usual order is invoice first, note second, so the button
// sits here; the note opens filled in from the invoice (its order's goods and
// address, or its own lines) and ties itself to the invoice. An order whose
// goods go to several addresses has a card instead, with each one's note. An
// invoice of nothing but donations delivers no goods and has no button; goods
// that wait for a proof have a card that says so.
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybill_addresses.php');
$output_waybill_button = '';
$output_waybill_card = '';
$toolbar_waybills = array();
if (((string) $invoice['direction'] === 'sales') && !$is_return && !$is_cancelled && ((string) $invoice['status'] !== 'draft') && function_exists('erp_waybills_for_invoice')) {
    $invoice_waybills = array_column(erp_waybills_for_invoice($invoice_id), null, 'id');
    $waybill_order_id = $only_order_id;
    $waybill_addresses = ($waybill_order_id > 0) ? erp_waybill_addresses_read($waybill_order_id) : null;

    if (($waybill_addresses !== null) && $waybill_addresses['several']) {
        $waybill_order_open = in_array((string) db_value("SELECT status FROM orders WHERE id = '" . $waybill_order_id . "' LIMIT 1"), erp_order_billable_statuses(), true);
        $output_waybill_card = erp_waybill_addresses_invoice_card($waybill_addresses, $invoice_id, $waybill_order_open, !$erp_readonly);

        // A note tied to the invoice by hand is not one of the order's.
        $invoice_waybills = erp_waybill_invoice_other_notes($invoice_waybills, $waybill_order_id, $waybill_order_id);
    } elseif ($waybill_order_id > 0) {
        $invoice_waybills = array_column(array_merge($invoice_waybills, erp_waybills_for_order($waybill_order_id)), null, 'id');
    }

    // Goods of several orders leave with a note each, listed in the menu.
    foreach ($has_orders ? $invoice_orders : array() as $waybill_order) {
        $order_notes = erp_waybills_for_order($waybill_order['id']);

        foreach ($order_notes as $order_note) {
            $toolbar_waybills[] = '<a class="menu-item pg-link-body-emphasis" href="edit_erp_waybill.php?id=' . (int) $order_note['id'] . '"><i class="bi bi-truck me-3" aria-hidden="true"></i>' . h($order_note['full_number'] . ' (' . erp_invoice_orders_text(array($waybill_order)) . ')') . '</a>';
            unset($invoice_waybills[(int) $order_note['id']]);
        }

        if (!$order_notes && $waybill_order['exists'] && !$erp_readonly && (erp_waybill_order_address($waybill_order['id'])['code'] !== 'no_goods')) {
            $toolbar_waybills[] = '<a class="menu-item pg-link-body-emphasis" href="add_erp_waybill.php?order_id=' . $waybill_order['id'] . '"><i class="bi bi-truck me-3" aria-hidden="true"></i>' . h(lang(array('string' => 'Issue the delivery note of order {var:1}', 'vars' => erp_invoice_orders_text(array($waybill_order))))) . '</a>';
        }
    }

    foreach ($invoice_waybills as $invoice_waybill) {
        $output_waybill_button .= '<a class="pg-button pg-button-ghost" href="edit_erp_waybill.php?id=' . (int) $invoice_waybill['id'] . '"><i class="bi bi-truck" aria-hidden="true"></i>' . h($invoice_waybill['full_number']) . '</a>';
    }

    $waybill_read = (($output_waybill_button === '') && ($output_waybill_card === '') && !$erp_readonly && !$has_orders) ? erp_waybill_data_from_invoice($invoice_id, 0, false) : null;

    if (($waybill_read !== null) && in_array($waybill_read['code'] ?? '', array('proof_waits', 'goods_wait'), true)) {
        $output_waybill_card = erp_waybill_invoice_card('', $waybill_read['error']);
    } elseif (($waybill_read !== null) && (($waybill_read['code'] ?? '') !== 'no_goods')) {
        $output_waybill_button = '<a class="pg-button pg-button-ghost" href="add_erp_waybill.php?invoice_id=' . $invoice_id . '"><i class="bi bi-truck" aria-hidden="true"></i>' . lang('Issue the Delivery Note') . '</a>';
    }
}

// The e-document card: shown once a provider is chosen or the document has
// been through one. It says where the document stands, offers the send and
// the status question, and hands back the provider's PDF / UBL once there
// is one. The last few provider calls are listed so an error can be read
// without opening the database.
$output_edoc = '';
$edoc_active = erp_edoc_installed() ? erp_edoc_active() : '';
$edoc_provider = (string) ($invoice['edoc_provider'] ?? '');

// A purchase invoice is the supplier's document: nothing is sent, so the
// sending card is for sales only. One taken in from an incoming e-invoice
// gets the card below instead.
if (((string) $invoice['direction'] === 'sales')
    && (($edoc_active !== '') || ($edoc_provider !== '') || ((string) ($invoice['edoc_status'] ?? 'none') !== 'none'))) {
    $edoc_labels = erp_edoc_status_labels();
    $edoc_status = (string) ($invoice['edoc_status'] ?? 'none');
    $edoc_label = $edoc_labels[$edoc_status] ?? array($edoc_status, 'secondary');
    $edoc_gate = erp_edoc_invoice_can_send($invoice);
    // The send, hand-over, status question and repairs are writes.
    $edoc_can_act = $edoc_gate['ok'] && !$erp_readonly;
    $edoc_carrier = ($edoc_provider !== '') ? $edoc_provider : $edoc_active;
    $edoc_carrier_info = ($edoc_carrier !== '') ? erp_edoc_info($edoc_carrier) : null;
    $edoc_carrier_label = is_array($edoc_carrier_info) ? (string) $edoc_carrier_info['label'] : $edoc_carrier;
    $edoc_environment = ($edoc_carrier !== '') ? erp_edoc_environment($edoc_carrier) : array('is_test' => false, 'label' => '');
    $edoc_test_badge = !empty($edoc_environment['is_test'])
        ? ' <span class="badge theme-warning">' . h((string) $edoc_environment['label']) . '</span>'
        : '';
    $empty = '<span class="fg-secondary">&mdash;</span>';
    if ($edoc_carrier === 'parasut') {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/parasut.php');
    }

    $edoc_left_text = ($edoc_carrier === 'parasut')
        ? erp_edoc_parasut_left_text((int) $invoice['grand_total'], ($edoc_left = erp_edoc_parasut_invoice_left($invoice, $lines)), (string) $invoice['currency'])
        : '';

    if (($edoc_left_text !== '') && (count(erp_invoice_orders_from($invoice, $lines)) > 1)) {
        $edoc_left_text = trim($edoc_left_text . ' ' . erp_remainder_lowered_note($invoice, erp_remainder_standing($invoice_id, true), erp_invoice_open_amount($invoice), $edoc_left));
    }

    $output_edoc_buttons = '';

    // The date, when the provider's ordering rule will refuse it or already
    // has. When the provider itself refused this date, sending it unchanged
    // is refused again: the send is then offered only together with moving
    // the date, on the date box below.
    $edoc_date_latest = erp_edoc_invoice_date_behind($invoice);
    $edoc_refusal = erp_edoc_invoice_date_refusal($invoice);
    $edoc_date_refused = $edoc_refusal['refused'];
    $edoc_date_blocked = $edoc_date_refused && ($edoc_refusal['latest'] !== '') && ($edoc_date_latest !== '');

    // Sending a document the provider is certain to refuse spends a call and
    // leaves a refusal to read; while boxes are missing, the button points
    // at them instead.
    $edoc_send_gaps = array_merge((array) erp_edoc_invoice_party_missing($invoice)['fields'], (array) erp_edoc_invoice_document_missing($invoice)['fields']);

    // The last send, or the last hand-over to GİB, ended without an answer:
    // said on the card, and the button asks before it does it again.
    $edoc_send_unclear = ($edoc_gate['ok'] && erp_edoc_invoice_send_unclear($invoice)) ? erp_edoc_invoice_unclear_text('send', $edoc_active) : '';
    $edoc_submit_unclear = (($edoc_status === 'created') && erp_edoc_invoice_hand_over_unclear($invoice)) ? erp_edoc_invoice_unclear_text('hand_over', $edoc_carrier) : '';
    $edoc_unclear_input = '<input type="hidden" name="confirm_unclear" value="1" />';

    if ($edoc_can_act && !empty($edoc_send_gaps) && erp_edoc_invoice_party_editable($invoice)) {
        $output_edoc_buttons .= '<a class="btn btn-sm btn-outline theme-warning m-1" href="#edoc_fix"><i class="bi bi-pencil-square me-3" aria-hidden="true"></i>' . lang('Complete the missing fields') . '</a>';
    } elseif ($edoc_can_act && $edoc_date_blocked) {
        $output_edoc_buttons .= '<a class="btn btn-sm btn-outline theme-warning m-1" href="#edoc_date"><i class="bi bi-calendar-x me-3" aria-hidden="true"></i>' . lang('Fix the date') . '</a>';
    } elseif ($edoc_can_act) {
        $output_edoc_buttons .= '<form method="post" action="' . $self_action . '" class="d-inline">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $invoice_id . '" />
                        <input type="hidden" name="erp_action" value="edoc_send" />' . (($edoc_send_unclear !== '') ? $edoc_unclear_input : '') . '
                        <button type="submit" class="pg-button pg-button-sm pg-button-fill m-1"' . (($edoc_send_unclear !== '') ? ' data-confirm-content="' . h($edoc_send_unclear) . '"' : '') . '><i class="bi bi-send" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang(array('string' => 'Send to {var:1}', 'vars' => $edoc_carrier_label))) . '</span></button>
                    </form>';
    }

    // Only while the document is still a draft there: once it has gone, the
    // button goes with it, so nothing is handed over twice.
    if (!$erp_readonly && ($edoc_status === 'created') && (erp_edoc_invoice_submit_refusal($invoice) === '') && erp_edoc_supports('submit_invoice', $edoc_provider)) {
        $output_edoc_buttons .= '<form method="post" action="' . $self_action . '" class="d-inline">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $invoice_id . '" />
                        <input type="hidden" name="erp_action" value="edoc_submit" />' . (($edoc_submit_unclear !== '') ? $edoc_unclear_input : '') . '
                        <button type="submit" class="pg-button pg-button-sm pg-button-fill m-1"' . (($edoc_submit_unclear !== '') ? ' data-confirm-content="' . h($edoc_submit_unclear) . '"' : '') . '><i class="bi bi-bank" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Hand to GİB') . '</span></button>
                    </form>';
    }

    if (!$erp_readonly && ($edoc_provider !== '') && ((string) $invoice['edoc_external_id'] !== '') && erp_edoc_supports('poll', $edoc_provider)) {
        $output_edoc_buttons .= '<form method="post" action="' . $self_action . '" class="d-inline">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $invoice_id . '" />
                        <input type="hidden" name="erp_action" value="edoc_poll" />
                        <button type="submit" class="btn btn-sm btn-outline theme-secondary m-1"><i class="bi bi-arrow-repeat me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Ask After the Status') . '</span></button>
                    </form>';
    }

    if (($edoc_provider !== '') && erp_edoc_supports('fetch_document', $edoc_provider)) {
        if ((string) $invoice['gib_uuid'] !== '') {
            $output_edoc_buttons .= '<a class="btn btn-sm btn-outline theme-secondary m-1" href="get_erp_edoc_document.php?id=' . $invoice_id . '&amp;format=pdf" target="_blank" rel="noopener"><i class="bi bi-file-earmark-text me-3"></i>' . h(lang(array('string' => 'The document at {var:1}', 'vars' => $edoc_carrier_label))) . '</a>';
        }

        // Only a provider that hands the UBL back offers it (Paraşüt's API
        // gives the PDF alone).
        if (((string) $invoice['edoc_external_id'] !== '') && erp_edoc_has_capability('ubl', $edoc_provider)) {
            $output_edoc_buttons .= '<a class="btn btn-sm btn-outline theme-secondary m-1" href="get_erp_edoc_document.php?id=' . $invoice_id . '&amp;format=xml"><i class="bi bi-filetype-xml me-3"></i>' . lang('UBL') . '</a>';
        }
    }

    // The refusal is read on this card, so the repair belongs on it: the
    // fields the provider is missing, as boxes. Offered only while nothing
    // has gone - after that the copy is evidence and is not edited.
    // Two kinds of gap, one form: the buyer's fields, which also go on the
    // account card, and the document's own - the carrier an internet sale
    // has to name, which belongs to this shipment alone.
    // The date, when the provider's ordering rule will refuse it or already
    // has: said with the dates side by side, and the one repair that exists
    // while the invoice has not gone - moving it to today.
    $output_edoc_date = '';

    if (($edoc_date_latest !== '') || ($edoc_date_refused && erp_edoc_invoice_party_editable($invoice))) {
        $edoc_redate = erp_edoc_invoice_redate_allowed($invoice);
        $edoc_date_text = $edoc_date_blocked
            ? lang(array('string' => '{var:1} refused the invoice for its date: the latest document of the same type there is dated {var:2}, and this one {var:3}. GİB takes them only in date order.', 'vars' => array(
                $edoc_carrier_label,
                prepare_form_data_for_output($edoc_refusal['latest'], 'date', false) . (($edoc_refusal['latest_time'] !== '') ? ' ' . $edoc_refusal['latest_time'] : ''),
                prepare_form_data_for_output((string) $invoice['issue_date'], 'date', false))))
            : (($edoc_date_latest !== '')
                ? lang(array('string' => 'The invoice is dated {var:1}, but {var:2} already has documents dated {var:3}. GİB takes documents of one type only in date order, so it will refuse this one.', 'vars' => array(prepare_form_data_for_output((string) $invoice['issue_date'], 'date', false), $edoc_carrier_label, prepare_form_data_for_output($edoc_date_latest, 'date', false))))
                : lang(array('string' => '{var:1} refused the invoice for its date: a document of the same type dated later has already been issued. GİB takes them only in date order.', 'vars' => $edoc_carrier_label)));
        $output_edoc_date = '
                    <div class="border-top mt-5 pt-5" id="edoc_date">
                        <div class="alert theme-warning d-flex align-items-start gap-3 mb-3" role="alert">
                            <i class="bi bi-calendar-x"></i>
                            <div>' . h($edoc_date_text) . '
                                <div class="small">' . h($edoc_redate['ok']
                                    ? lang('The invoice has not gone to the provider, so it is not official yet: move it to today and send it again. Its due date moves by the same number of days.')
                                    : $edoc_redate['reason']) . '</div>
                            </div>
                        </div>
                        ' . (($edoc_redate['ok'] && !$erp_readonly) ? '<div class="d-flex flex-wrap gap-3">
                        ' . ($edoc_gate['ok'] && empty($edoc_send_gaps) ? '<form method="post" action="' . $self_action . '">
                            ' . get_token_field() . '
                            <input type="hidden" name="id" value="' . $invoice_id . '" />
                            <input type="hidden" name="erp_action" value="edoc_redate_send" />' . (($edoc_send_unclear !== '') ? $edoc_unclear_input : '') . '
                            <button type="submit" class="pg-button pg-button-sm pg-button-fill" data-confirm-content="' . h((($edoc_send_unclear !== '') ? $edoc_send_unclear . ' ' : '') . lang(array('string' => 'Date the invoice {var:1} instead of {var:2} and send it to {var:3}?', 'vars' => array(prepare_form_data_for_output(date('Y-m-d'), 'date', false), prepare_form_data_for_output((string) $invoice['issue_date'], 'date', false), $edoc_carrier_label)))) . '"><i class="bi bi-send-check me-3" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang(array('string' => 'Move to today ({var:1}) and send', 'vars' => prepare_form_data_for_output(date('Y-m-d'), 'date', false)))) . '</span></button>
                        </form>' : '') . '
                        <form method="post" action="' . $self_action . '">
                            ' . get_token_field() . '
                            <input type="hidden" name="id" value="' . $invoice_id . '" />
                            <input type="hidden" name="erp_action" value="edoc_redate" />
                            <button type="submit" class="pg-button pg-button-sm ' . ($edoc_gate['ok'] && empty($edoc_send_gaps) ? 'pg-button-quiet' : 'pg-button-fill') . '" data-confirm-content="' . h(lang(array('string' => 'Date the invoice {var:1} instead of {var:2}?', 'vars' => array(prepare_form_data_for_output(date('Y-m-d'), 'date', false), prepare_form_data_for_output((string) $invoice['issue_date'], 'date', false))))) . '"><i class="bi bi-calendar-check me-3" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang(array('string' => 'Move to today ({var:1})', 'vars' => prepare_form_data_for_output(date('Y-m-d'), 'date', false)))) . '</span></button>
                        </form>
                        </div>' : '') . '
                    </div>';
    }

    $output_edoc_fix = '';
    $edoc_missing = erp_edoc_invoice_party_missing($invoice);
    $edoc_doc_missing = erp_edoc_invoice_document_missing($invoice);

    if (!empty($edoc_doc_missing['fields'])) {
        $edoc_missing['label'] = ($edoc_missing['label'] !== '') ? $edoc_missing['label'] : $edoc_doc_missing['label'];
        $edoc_missing['fields'] = array_merge((array) $edoc_missing['fields'], $edoc_doc_missing['fields']);
    }

    if (!$erp_readonly && !empty($edoc_missing['fields']) && erp_edoc_invoice_party_editable($invoice)) {
        // Offered filled in wherever something is known: the document's own
        // copy first, then the account card. The common case is a card that
        // was completed after the invoice was raised - then the boxes come
        // up already right and saving is one press, which copies the card
        // onto the document.
        $edoc_fix_party = erp_edoc_invoice_party($invoice);
        $edoc_fix_card = ((int) $invoice['account_id'] > 0)
            ? (array) db_item("SELECT title, tax_number, address, postcode, city, district FROM erp_accounts WHERE id = '" . (int) $invoice['account_id'] . "' LIMIT 1")
            : array();
        // Last, the order's billing address: an account opened from a
        // contact carries the contact's business address, which a web
        // customer often never filled in, while the order has the address
        // the customer typed at checkout. Offered, not saved, until the
        // operator presses the button.
        $edoc_fix_order = ($only_order_id > 0)
            ? (array) db_item("SELECT billing_address_1 AS address, billing_zip_code AS postcode, billing_state AS city, billing_city AS district
                FROM orders WHERE id = '" . $only_order_id . "' LIMIT 1")
            : array();
        // The document's own fields answer for themselves.
        $edoc_fix_party['carrier_title'] = (string) ($invoice['carrier_title'] ?? '');
        $edoc_fix_party['carrier_vkn'] = (string) ($invoice['carrier_vkn'] ?? '');
        $edoc_fix_names = erp_edoc_fix_fields();

        // One box: its short name, the value known so far, and - under it -
        // the provider's reason when the reason says more than the name.
        $edoc_fix_box = function ($name, $reason, $width = 'col-12 sm:col-6 xl:col-4') use ($edoc_fix_names, $edoc_fix_party, $edoc_fix_card, $edoc_fix_order, $liveform) {
            $label = isset($edoc_fix_names[$name]) ? $edoc_fix_names[$name]['label'] : $reason;
            $value = '';
            foreach (array($edoc_fix_party, $edoc_fix_card, $edoc_fix_order) as $source) {
                if (trim((string) ($source[$name] ?? '')) !== '') {
                    $value = (string) $source[$name];
                    break;
                }
            }

            // Right after a refused save the box holds what was typed. The
            // provider's reason was about the saved value, so it gives way to
            // the refusal: only the box the save was refused for stays marked.
            $typed = $liveform->get_field_value('fix_' . $name);

            if (is_string($typed) && ($typed !== '')) {
                $value = $typed;
                $reason = $liveform->check_field_error('fix_' . $name) ? (string) $liveform->get('fix_' . $name, 'error_message') : '';
            }

            return '
                                <div class="' . $width . ' my-1">
                                    <label class="form-label" for="fix_' . h($name) . '">' . h($label) . '</label>
                                    <input type="text" class="form-control form-control-sm' . (($reason !== '') ? ' is-invalid' : '') . '" id="fix_' . h($name) . '" name="fix_' . h($name) . '" value="' . h($value) . '" autocomplete="off" />
                                    ' . ((($reason !== '') && ($reason !== $label)) ? '<div class="invalid-feedback d-block">' . h($reason) . '</div>' : '') . '
                                </div>';
        };

        $edoc_fix_buyer = '';
        $edoc_fix_carrier_missing = array();

        foreach ($edoc_missing['fields'] as $edoc_fix_name => $edoc_fix_label) {
            if ((isset($edoc_fix_names[$edoc_fix_name]) ? $edoc_fix_names[$edoc_fix_name]['group'] : 'buyer') === 'carrier') {
                $edoc_fix_carrier_missing[$edoc_fix_name] = $edoc_fix_label;
            } else {
                $edoc_fix_buyer .= $edoc_fix_box($edoc_fix_name, $edoc_fix_label);
            }
        }

        $output_edoc_fix_fields = '';

        if ($edoc_fix_buyer !== '') {
            $output_edoc_fix_fields .= '
                                <div class="col-12 mt-1"><div class="fw-semibold">' . lang('Buyer') . '</div><div class="small fg-secondary">' . lang('Saved here, it goes on the account card as well, so the next invoice has it too.') . '</div></div>' . $edoc_fix_buyer;
        }

        // The carrier comes as a pair, whichever half is missing: whether a
        // name has to be a person's depends on the number, so asking for
        // one without showing the other is how an operator gets stuck with
        // a company name and a TCKN. Known carriers fill both at once.
        if (!empty($edoc_fix_carrier_missing)) {
            $edoc_fix_carriers = erp_edoc_known_carriers();
            $edoc_fix_pick = '';

            if (!empty($edoc_fix_carriers)) {
                $edoc_fix_options = '<option value="">' . h(lang('Pick a carrier you used before')) . '</option>';
                foreach ($edoc_fix_carriers as $edoc_fix_carrier) {
                    $edoc_fix_options .= '<option value="' . h($edoc_fix_carrier['vkn']) . '" data-title="' . h($edoc_fix_carrier['title']) . '">' . h($edoc_fix_carrier['title'] . ' - ' . $edoc_fix_carrier['vkn']) . '</option>';
                }
                $edoc_fix_pick = '
                                <div class="col-12 xl:col-4 my-1">
                                    <label class="form-label" for="fix_carrier_pick">' . lang('Known carriers') . '</label>
                                    <select class="form-control form-control-sm" id="fix_carrier_pick" onchange="if (this.value) { document.getElementById(\'fix_carrier_title\').value = this.options[this.selectedIndex].getAttribute(\'data-title\'); document.getElementById(\'fix_carrier_vkn\').value = this.value; }">' . $edoc_fix_options . '</select>
                                </div>';
            }

            // The shipping method is where a carrier is written once for
            // every order that ships with it: the method of the recipient
            // the invoice's carrier is read from, not of the first one.
            $edoc_fix_method = ($only_order_id > 0)
                ? erp_order_shipment_pick(erp_order_shipment_recipients($only_order_id))['carrier']
                : null;
            $edoc_fix_method_note = (is_array($edoc_fix_method) && ((string) $edoc_fix_method['name'] !== '') && (trim((string) $edoc_fix_method['carrier_vkn']) === ''))
                ? ' <a href="edit_shipping_method.php?id=' . (int) $edoc_fix_method['shipping_method_id'] . '" class="pg-link-body-emphasis">' . h(lang(array('string' => 'Write the carrier on the "{var:1}" shipping method once and the next orders bring it along.', 'vars' => (string) $edoc_fix_method['name']))) . '</a>'
                : '';

            $output_edoc_fix_fields .= '
                                <div class="col-12 mt-5"><div class="fw-semibold">' . lang('Carrier') . '</div><div class="small fg-secondary">' . lang('A cargo company: its title and its 10-digit VKN. A courier or a person: first name, surname and the 11-digit TCKN. Saved on this invoice only.') . $edoc_fix_method_note . '</div></div>'
                . $edoc_fix_pick
                . $edoc_fix_box('carrier_title', (string) ($edoc_fix_carrier_missing['carrier_title'] ?? ''))
                . $edoc_fix_box('carrier_vkn', (string) ($edoc_fix_carrier_missing['carrier_vkn'] ?? ''));
        }

        $output_edoc_fix = '
                    <div class="border-top mt-5 pt-5" id="edoc_fix">
                        <div class="alert theme-warning d-flex align-items-start gap-3 mb-5" role="alert">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                            <div>' . h(lang(array('string' => '{var:1} will not take this document until these are filled in.', 'vars' => $edoc_missing['label']))) . '</div>
                        </div>
                        <form method="post" action="' . $self_action . '">
                            ' . get_token_field() . '
                            <input type="hidden" name="id" value="' . $invoice_id . '" />
                            <input type="hidden" name="erp_action" value="edoc_fix" />
                            <div class="row">' . $output_edoc_fix_fields . '
                                <div class="col-12 mt-3">
                                    <button type="submit" class="pg-button pg-button-sm pg-button-fill"><i class="bi bi-check-circle" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Complete and save') . '</span></button>
                                </div>
                            </div>
                        </form>
                    </div>';
    }

    $output_edoc_log = '';

    foreach (erp_edoc_log_for('invoice', $invoice_id, 8) as $log_row) {
        $output_edoc_log .= '<tr>
                                <td class="text-nowrap fg-secondary small" data-sort="' . (int) $log_row['created_at'] . '">' . h(pg_short_time_text($log_row['created_at'], 'date_and_seconds')) . '</td>
                                <td class="small"><code>' . h($log_row['method'] . ' ' . $log_row['path']) . '</code></td>
                                <td class="text-end small">' . (((int) $log_row['http_code'] >= 200 && (int) $log_row['http_code'] < 300) ? '<span class="fg-success">' : '<span class="fg-danger">') . (int) $log_row['http_code'] . '</span></td>
                                <td class="small text-break">' . h(mb_substr((string) $log_row['response_excerpt'], 0, 200)) . '</td>
                            </tr>';
    }

    $output_edoc = '
            <div class="card my-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <span>' . lang('e-Document') . $edoc_test_badge . '</span>
                    <span>' . $output_edoc_buttons . '</span>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12 sm:col-6 lg:col-3 my-3">
                            <div class="form-label fg-secondary">' . lang('Status') . '</div>
                            <div><span class="badge theme-' . h($edoc_label[1]) . '">' . h($edoc_label[0]) . '</span></div>
                        </div>
                        <div class="col-12 sm:col-6 lg:col-3 my-3">
                            <div class="form-label fg-secondary">' . lang('Provider') . '</div>
                            <div>' . (($edoc_provider !== '') ? h($edoc_carrier_label) : (($edoc_active !== '') ? '<span class="fg-secondary">' . h(lang(array('string' => '{var:1} (not sent yet)', 'vars' => $edoc_carrier_label))) . '</span>' : $empty)) . '</div>
                        </div>
                        <div class="col-12 sm:col-6 lg:col-3 my-3">
                            <div class="form-label fg-secondary">' . lang('GİB Number') . '</div>
                            <div>' . (((string) $invoice['gib_number'] !== '') ? h($invoice['gib_number']) : $empty) . '</div>
                        </div>
                        <div class="col-12 sm:col-6 lg:col-3 my-3">
                            <div class="form-label fg-secondary">' . lang('ETTN') . '</div>
                            <div class="text-break small">' . (((string) $invoice['gib_uuid'] !== '') ? h($invoice['gib_uuid']) : $empty) . '</div>
                        </div>
                        <div class="col-12 sm:col-6 lg:col-3 my-3">
                            <div class="form-label fg-secondary">' . lang('Provider Id') . '</div>
                            <div>' . (((string) $invoice['edoc_external_id'] !== '') ? h($invoice['edoc_external_id']) : $empty) . '</div>
                        </div>
                        <div class="col-12 sm:col-6 lg:col-3 my-3">
                            <div class="form-label fg-secondary">' . lang('Sent At') . '</div>
                            <div>' . (((int) $invoice['edoc_sent_at'] > 0) ? h(pg_short_time_text($invoice['edoc_sent_at'])) : $empty) . '</div>
                        </div>
                        ' . ((erp_edoc_invoice_last_message($invoice) !== '')
                            ? '<div class="col-12 my-3">
                            <div class="form-label fg-secondary">' . lang('Last Message') . '</div>
                            <div class="' . (in_array($edoc_status, array('error', 'rejected'), true) ? 'fg-danger' : '') . '">' . h(erp_edoc_invoice_last_message($invoice)) . '</div>
                        </div>'
                            : '') . '
                        ' . (($edoc_left_text !== '') ? '<div class="col-12 my-3"><div class="form-text">' . h($edoc_left_text) . '</div></div>' : '') . '
                        ' . ((!$edoc_gate['ok'] && in_array($edoc_status, array('none', 'error'), true))
                            ? '<div class="col-12 my-3"><div class="form-text">' . h($edoc_gate['reason']) . '</div></div>'
                            : '') . '
                    </div>
                    ' . ((($edoc_unclear_text = $edoc_send_unclear . $edoc_submit_unclear) !== '') ? '<div class="alert theme-warning d-flex align-items-start gap-3 mb-3" role="alert"><i class="bi bi-question-circle" aria-hidden="true"></i><div>' . h($edoc_unclear_text) . '</div></div>' : '') . '
                    ' . (($edoc_can_act && (($edoc_send_note = erp_edoc_invoice_send_note($invoice)) !== '')) ? '<div class="alert theme-warning d-flex align-items-start gap-3 mb-3" role="alert"><i class="bi bi-box-seam" aria-hidden="true"></i><div>' . h($edoc_send_note) . '</div></div>' : '') . '
                    ' . $output_edoc_date . '
                    ' . $output_edoc_fix . '
                    ' . (($output_edoc_log !== '')
                        ? '<div class="table-responsive border-top mt-3 pt-3">
                        <table class="table table-sm mb-0" data-pg-sort>
                            <thead><tr><th>' . lang('Time') . '</th><th>' . lang('Call') . '</th><th class="text-end">' . lang('HTTP') . '</th><th>' . lang('Answer') . '</th></tr></thead>
                            <tbody>' . $output_edoc_log . '</tbody>
                        </table>
                    </div>'
                        : '') . '
                </div>
            </div>';
} elseif (((string) $invoice['direction'] === 'purchase') && ((string) $invoice['gib_uuid'] !== '')) {
    // The e-invoice the supplier sent, when the invoice came from one (or was
    // linked to one): its GİB number and ETTN, and the way back to it.
    $inbox_id = erp_edoc_inbox_installed()
        ? (int) db_value("SELECT id FROM erp_edoc_inbox WHERE invoice_id = '" . $invoice_id . "' OR gib_uuid = '" . escape((string) $invoice['gib_uuid']) . "' ORDER BY (invoice_id = '" . $invoice_id . "') DESC, id ASC LIMIT 1")
        : 0;
    $empty = '<span class="fg-secondary">&mdash;</span>';

    $output_edoc = '
            <div class="card my-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <span>' . lang('Incoming e-invoice') . '</span>
                    ' . (($inbox_id > 0)
                        ? '<span>
                        <a class="btn btn-sm btn-outline theme-secondary m-1" href="erp_inbox_document.php?id=' . $inbox_id . '"><i class="bi bi-inbox me-3" aria-hidden="true"></i>' . lang('The e-invoice') . '</a>
                        <a class="btn btn-sm btn-outline theme-secondary m-1" href="get_erp_inbox_file.php?id=' . $inbox_id . '&amp;format=pdf" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf me-3" aria-hidden="true"></i>' . lang('PDF') . '</a>
                    </span>'
                        : '') . '
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12 sm:col-6 lg:col-3 my-3">
                            <div class="form-label fg-secondary">' . lang('GİB Number') . '</div>
                            <div>' . (((string) $invoice['gib_number'] !== '') ? h($invoice['gib_number']) : $empty) . '</div>
                        </div>
                        <div class="col-12 sm:col-6 lg:col-9 my-3">
                            <div class="form-label fg-secondary">' . lang('ETTN') . '</div>
                            <div class="text-break small">' . h($invoice['gib_uuid']) . '</div>
                        </div>
                    </div>
                </div>
            </div>';
}

// Where it was talked about in the workspace, and the tasks about it.
// PDF and Download open the store's own document, which only a sales invoice
// has; a purchase invoice's is the supplier's, reached from the e-document
// block above where there is one.
$has_own_pdf = erp_archive_keeps_rendering((string) $invoice['direction']);
$pdf_letters = $has_own_pdf ? erp_pdf_letters_of('invoice', $invoice_id) : array();
$pdf_letters_url = 'get_erp_invoice_pdf.php?id=' . $invoice_id;

// E-mail: the form to send the invoice to the customer, and every e-mail it
// already went out in.
$output_mail = '';
$output_mail_button = '';
$output_mail_result = '';
$mail_result = $_SESSION['software']['erp_invoice_mail_result'][$invoice_id] ?? null;
unset($_SESSION['software']['erp_invoice_mail_result'][$invoice_id]);
$mail_to_invalid = is_array($mail_result) && (($mail_result['field'] ?? '') === 'mail_to');

if (is_array($mail_result)) {
    $mail_error = (($mail_result['type'] ?? '') === 'error');
    $output_mail_result = '<div id="erp-mail-result" class="alert theme-' . ($mail_error ? 'danger' : 'success') . ' d-flex align-items-start gap-3" role="' . ($mail_error ? 'alert' : 'status') . '">'
        . '<i class="bi ' . ($mail_error ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill') . '" aria-hidden="true"></i><div class="flex-grow-1 min-w-0">' . h((string) ($mail_result['text'] ?? '')) . '</div></div>';
}

// The list of hours, on an invoice made from a channel's time.
$hours_list = erp_hours_list_state($user, $invoice);
$output_hours_list = ($hours_list !== null) ? erp_hours_list_card($hours_list, $invoice, $self_action) : '';

$mail_invoice = function_exists('erp_mail_invoice') ? erp_mail_invoice($invoice_id) : null;

if (($mail_invoice !== null) && ((string) $invoice['direction'] === 'sales') && erp_mail_ready()) {
    $mail_refusal = erp_mail_invoice_refusal($mail_invoice);
    $mail_readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
    $mail_defaults = erp_mail_invoice_defaults($mail_invoice);
    $mail_draft = $_SESSION['software']['erp_mail_draft'][$invoice_id] ?? null;
    unset($_SESSION['software']['erp_mail_draft'][$invoice_id]);

    if (is_array($mail_draft)) {
        $mail_defaults = array_merge($mail_defaults, $mail_draft);
    }

    $mail_statuses = erp_mail_statuses();
    $mail_rows = '';

    foreach (erp_mail_history('invoice', $invoice_id) as $mail) {
        $status = $mail_statuses[(string) $mail['status']] ?? array((string) $mail['status'], 'secondary');
        $mail_rows .= '
            <tr>
                <td class="text-nowrap" data-sort="' . (int) $mail['created_at'] . '">' . h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $mail['created_at']), 'date and time')) . '</td>
                <td class="text-break" style="min-width:14rem">' . h(pg_privacy_shown_address($mail['to_address'], 'words')) . '
                    ' . (((string) $mail['attachments'] !== '') ? '<div class="small fg-secondary"><i class="bi bi-paperclip" aria-hidden="true"></i> ' . h((string) $mail['attachments']) . '</div>' : '') . '
                    ' . (((string) $mail['error'] !== '') ? '<div class="small fg-danger">' . h((string) $mail['error']) . '</div>' : '') . '</td>
                <td>' . (((string) $mail['mode'] === 'auto') ? lang('On its own') : h(((string) $mail['created_by_name'] !== '') ? (string) $mail['created_by_name'] : '—')) . '</td>
                <td><span class="badge theme-' . h($status[1]) . '">' . h($status[0]) . '</span></td>
            </tr>';
    }

    $mail_official = erp_mail_invoice_official($mail_invoice);
    $mail_note = $mail_official
        ? lang('The official copy of the e-document (from the provider, with its GİB number) is attached.')
        : ((((string) $mail_invoice['edoc_provider'] !== '') && ((string) $mail_invoice['edoc_status'] !== 'accepted'))
            ? lang('GİB has not accepted the e-document yet, so the store\'s PDF is attached. Once it is accepted, the official copy goes instead.')
            : lang('The invoice PDF is attached, the copy kept when it was issued.'));

    $output_mail_form = '';

    if (($mail_refusal === '') && !$mail_readonly) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_address.php');

        // The button of the notice stands before Send the e-mail, and Enter in
        // a field presses a form's first button: an unseen one keeps that Send.
        $mail_address = pg_erp_account_address_html(pg_erp_account_address((int) $invoice['account_id']), pg_erp_account_address_may_use($user), true);
        $mail_address = ($mail_address === '') ? '' : '<div class="col-12"><button type="submit" class="d-none" tabindex="-1" aria-hidden="true"></button>' . $mail_address . '</div>';

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
        $output_mail_form = '
            <form name="mail_form" action="' . $self_action . '" method="post" class="row g-3" data-erp-send-once>
                ' . get_token_field() . pg_form_saved_once_field() . '
                <input type="hidden" name="id" value="' . $invoice_id . '" />
                <input type="hidden" name="erp_action" value="mail" />
                ' . $mail_address . '
                <div class="col-12 md:col-6">
                    <label class="form-label" for="mail_to">' . lang('Recipient e-mail') . '</label>
                    <input type="text" class="form-control' . ($mail_to_invalid ? ' is-invalid' : '') . '" id="mail_to" name="mail_to" value="' . h((string) $mail_defaults['to']) . '" maxlength="500" inputmode="email" spellcheck="false" autocapitalize="off" autocomplete="off" required' . ($mail_to_invalid ? ' aria-invalid="true" aria-describedby="erp-mail-result"' : '') . ' />
                    <div class="form-text">' . (((string) $mail_defaults['to'] === '')
                        ? lang('The account has no e-mail address. Type one, or add it to the account.')
                        : lang('More than one address: separate them with commas.')) . '</div>
                </div>
                <div class="col-12 md:col-6">
                    <label class="form-label" for="mail_subject">' . lang('Subject') . '</label>
                    <input type="text" class="form-control" id="mail_subject" name="mail_subject" value="' . h((string) $mail_defaults['subject']) . '" maxlength="255" />
                </div>
                <div class="col-12">
                    <label class="form-label" for="mail_message">' . lang('Message') . '</label>
                    <textarea class="form-control" id="mail_message" name="mail_message" rows="3" maxlength="5000">' . h((string) $mail_defaults['message']) . '</textarea>
                    <div class="form-text"><i class="bi bi-paperclip" aria-hidden="true"></i> ' . h($mail_note) . '</div>
                    ' . ((erp_hours_list_goes($invoice_id) !== null) ? '<div class="form-text"><i class="bi bi-paperclip" aria-hidden="true"></i> <a href="get_erp_invoice_pdf.php?id=' . $invoice_id . '&amp;hours=1" target="_blank" rel="noopener">' . h(lang('List of hours')) . '</a></div>' : '') . '
                    ' . ($mail_official ? '' : erp_pdf_letters_send_note($pdf_letters, $pdf_letters_url)) . '
                </div>
                <div class="col-12 d-flex flex-wrap gap-3 align-items-center">
                    <button type="submit" class="pg-button pg-button-sm pg-button-quiet"><i class="bi bi-envelope" aria-hidden="true"></i>' . lang('Send the e-mail') . '</button>
                    <span class="small fg-secondary" role="status" aria-live="polite" data-erp-send-once-status></span>
                </div>
            </form>';
        $output_mail_button = '<a class="pg-button pg-button-ghost" href="#erp-mail"><i class="bi bi-envelope" aria-hidden="true"></i>' . lang('E-mail') . '</a>';
    } elseif ($mail_refusal !== '') {
        $output_mail_form = '<p class="fg-secondary mb-0">' . h($mail_refusal) . '</p>';
    }

    $output_mail = '
            <div class="card my-7" id="erp-mail">
                <div class="card-header bg-reset border-0 pg-title-section">
                    ' . lang('E-mail to the customer') . '
                </div>
                <div class="card-body">
                    ' . $output_mail_result . $output_mail_form . '
                    ' . (($mail_rows !== '') ? '
                    <div class="table-responsive mt-5">
                        <table class="table table-sm align-middle mb-0" data-pg-sort>
                            <thead><tr><th>' . lang('Date') . '</th><th>' . lang('Recipient') . '</th><th>' . lang('Sent by') . '</th><th>' . lang('Status') . '</th></tr></thead>
                            <tbody>' . $mail_rows . '</tbody>
                        </table>
                    </div>' : '') . '
                </div>
            </div>';
}

// Repeating: what is running from this invoice, or the form to start it.
$output_recurring = '';

if (function_exists('erp_invoice_recurring_ready') && erp_invoice_recurring_ready() && ((string) $invoice['direction'] === 'sales') && ((string) $invoice['doc_type'] === 'invoice')) {
    $recurrence = erp_invoice_recurrence_of($invoice_id);
    $recur_refusal = erp_invoice_recurring_refusal($invoice);
    $recur_refusal = ($recur_refusal !== '') ? $recur_refusal : erp_invoice_recurring_written_refusal($invoice_id);
    $recur_readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
    $recur_body = '';

    if ($recurrence !== null) {
        $recur_body = '<p class="mb-3"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>' . h(erp_invoice_recurrence_text($recurrence))
            . (((string) $recurrence['end_date'] !== '0000-00-00') ? ' ' . h(lang(array('string' => 'Until {var:1}.', 'vars' => prepare_form_data_for_output((string) $recurrence['end_date'], 'date', false)))) : '') . '</p>'
            . (((int) $recurrence['occurrences'] > 0) ? '<p class="small fg-secondary mb-3">' . h(lang(array('string' => '{var:1} invoice(s) written so far.', 'vars' => (int) $recurrence['occurrences']))) . '</p>' : '')
            . (((string) $recurrence['last_error'] !== '') ? '<div class="alert theme-warning small py-3">' . h((string) $recurrence['last_error']) . '</div>' : '')
            . (!$recur_readonly ? '<form method="post" action="' . $self_action . '">' . get_token_field() . '<input type="hidden" name="id" value="' . $invoice_id . '" /><input type="hidden" name="erp_action" value="recur_stop" /><input type="hidden" name="recurrence_id" value="' . (int) $recurrence['id'] . '" />'
                . '<button type="submit" class="btn btn-sm btn-outline theme-secondary" data-confirm-content="' . h(lang('Stop repeating this invoice? The invoices it already wrote stay.')) . '"><i class="bi bi-stop-circle me-1" aria-hidden="true"></i>' . lang('Stop repeating') . '</button></form>' : '');
    } elseif ($recur_refusal !== '') {
        $recur_body = '<p class="fg-secondary mb-0">' . h($recur_refusal) . '</p>';
    } elseif (!$recur_readonly) {
        // After a refusal the boxes hold what was sent (the recur_start
        // handler keeps it), and the refused one is marked.
        $recur_kept = function ($field, $default) use ($liveform) {
            $value = $liveform->get_field_value($field);
            return ($value === null) ? $default : (string) $value;
        };
        $recur_invalid = function ($field, $class) use ($liveform) {
            return 'class="' . h($liveform->create_error_class($field, $class)) . '"'
                . ($liveform->check_field_error($field) ? ' aria-invalid="true"' : '');
        };
        // Started again after a stop: the stopped repeat's period, and the
        // date it was due next, so no period it wrote is billed twice.
        $recur_stopped = erp_invoice_recurrence_stopped_of($invoice_id);
        // The date proposed for each period; the script below moves the box to
        // the chosen period's.
        $recur_periods = erp_expense_recurring_periods();
        $recur_firsts = array();
        foreach ($recur_periods as $months => $label) {
            $recur_firsts[(int) $months] = is_array($recur_stopped)
                ? erp_invoice_recurring_first_default((string) $invoice['issue_date'], date('Y-m-d'), (string) $recur_stopped['next_date'], (int) $months, (int) $recur_stopped['day_of_month'])
                : erp_invoice_recurring_first_default((string) $invoice['issue_date'], date('Y-m-d'), '', (int) $months);
        }
        $recur_every_value = $recur_kept('recur_every', is_array($recur_stopped) ? (string) (int) $recur_stopped['every_months'] : '');
        $recur_first_default = $recur_firsts[(int) $recur_every_value] ?? reset($recur_firsts);
        $recur_first_min = min($recur_first_default, date('Y-m-d', strtotime('+1 day')));
        $recur_mode_value = $recur_kept('recur_mode', '');
        $period_options = '';
        foreach ($recur_periods as $months => $label) {
            $period_options .= '<option value="' . (int) $months . '" data-recur-first="' . h($recur_firsts[(int) $months]) . '"' . (((string) (int) $months === $recur_every_value) ? ' selected' : '') . '>' . h($label) . '</option>';
        }
        $mode_options = '';
        foreach (erp_invoice_recurring_modes() as $mode => $label) {
            $mode_options .= '<option value="' . h($mode) . '"' . (((string) $mode === $recur_mode_value) ? ' selected' : '') . '>' . h($label) . '</option>';
        }
        $recur_beside = erp_invoice_recurring_beside_html(erp_invoice_recurrences_beside((int) $invoice['account_id'], $invoice_id), 'edit_erp_invoice.php?id=');
        $recur_body = (($recur_beside !== '') ? '<div class="mb-5">' . $recur_beside . '</div>' : '') . '
                    <form method="post" action="' . $self_action . '" class="row g-3 align-items-end">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $invoice_id . '" />
                        <input type="hidden" name="erp_action" value="recur_start" />
                        <div class="col-6 md:col-3">
                            <label class="form-label" for="recur_every">' . lang('Repeats') . '</label>
                            <select ' . $recur_invalid('recur_every', 'form-control form-control-sm') . ' id="recur_every" name="recur_every">' . $period_options . '</select>
                        </div>
                        <div class="col-6 md:col-3">
                            <label class="form-label" for="recur_first">' . lang('Next invoice on') . '</label>
                            <input type="date" data-pg-date ' . $recur_invalid('recur_first', 'form-control form-control-sm') . ' id="recur_first" name="recur_first" value="' . h($recur_kept('recur_first', $recur_first_default)) . '" min="' . h($recur_first_min) . '" required />
                        </div>
                        <div class="col-6 md:col-3">
                            <label class="form-label" for="recur_end">' . lang('Until (optional)') . '</label>
                            <input type="date" data-pg-date ' . $recur_invalid('recur_end', 'form-control form-control-sm') . ' id="recur_end" name="recur_end" value="' . h($recur_kept('recur_end', '')) . '" min="' . h(date('Y-m-d', strtotime('+1 day'))) . '" />
                        </div>
                        <div class="col-6 md:col-3">
                            <label class="form-label" for="recur_mode">' . lang('Each invoice is') . '</label>
                            <select ' . $recur_invalid('recur_mode', 'form-control form-control-sm') . ' id="recur_mode" name="recur_mode">' . $mode_options . '</select>
                        </div>
                        <div class="col-12">
                            <div class="form-text mb-3">' . lang('The same account, lines and prices, dated on the day. Issued straight away, each takes the next number, and the e-document and e-mail settings apply to it.') . '</div>
                            ' . erp_zero_price_ask((string) $liveform->get_field_value('zero_price_question'), '#erp-recurring form button[type="submit"]', lang('Repeat the invoice with a line at 0?'), lang('Repeat It Like This')) . '
                            <button type="submit" class="pg-button pg-button-sm pg-button-quiet"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . lang('Repeat this invoice') . '</button>
                        </div>
                    </form>';
    }

    if ($recur_body !== '') {
        $output_recurring = '
            <div class="card my-7" id="erp-recurring">
                <div class="card-header bg-reset border-0 pg-title-section">' . lang('Repeating invoice') . '</div>
                <div class="card-body">' . $recur_body . '</div>
            </div>';
    }
}

$output_workspace_button = '';

if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $output_workspace_button = ws_record_button($user, 'invoice', (int) $invoice_id, (string) $invoice['full_number'], 'menu-item pg-link-body-emphasis');
}

// One toolbar: the PDF first, the e-mail and the delivery note beside it,
// the rarer things in the three-dots menu, so a phone keeps one row.
$toolbar_more = array();

if ($has_own_pdf) {
    $toolbar_more[] = '<a class="menu-item pg-link-body-emphasis" href="get_erp_invoice_pdf.php?id=' . $invoice_id . '&amp;download=1"><i class="bi bi-download me-3" aria-hidden="true"></i>' . lang('Download') . '</a>';
}

if (((string) $invoice['doc_type'] === 'invoice') && !$invoice_orders && !$erp_readonly) {
    $toolbar_more[] = '<a class="menu-item pg-link-body-emphasis" href="add_erp_manual_invoice.php?copy=' . $invoice_id . '"><i class="bi bi-files me-3" aria-hidden="true"></i>' . lang('Copy') . '</a>';
}

$toolbar_more = array_merge($toolbar_more, $toolbar_waybills);

if ($output_workspace_button !== '') {
    $toolbar_more[] = $output_workspace_button;
}

if (function_exists('erp_audit_ready') && erp_audit_ready() && (((int) $user['role'] < 3) || !empty($user['manage_erp_settings']) || $erp_readonly)) {
    $toolbar_more[] = '<a class="menu-item pg-link-body-emphasis" href="erp_audit.php?type=invoice&amp;id=' . $invoice_id . '"><i class="bi bi-shield-check me-3" aria-hidden="true"></i>' . lang('Audit trail') . '</a>';
}

$output_toolbar = pg_screen_toolbar(array(
    'primary' => $has_own_pdf
        ? '<a class="pg-button pg-button-fill" href="get_erp_invoice_pdf.php?id=' . $invoice_id . '" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>' . lang('PDF') . '</a>'
        : '',
    'secondary' => $output_mail_button . $output_waybill_button,
    'overflow' => $toolbar_more
        ? '<div class="pg-menu-wrap">
                <button type="button" class="btn btn-sm btn-text theme-secondary" data-bs-toggle="menu" data-bs-display="static" data-bs-placement="bottom-end" aria-expanded="false" title="' . h(lang('More')) . '" aria-label="' . h(lang('More')) . '"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></button>
                <ul class="menu pg-menu-end">
                    <li>' . implode('</li>
                    <li>', $toolbar_more) . '</li>
                </ul>
            </div>'
        : '',
));

// The taxes by name where the document keeps names, else its one tax.
$output_taxes = '';

foreach ($no_tax_charged ? array() : (erp_document_tax_rows($invoice) ?: array(array('label' => erp_tax_label('tax'), 'amount' => (int) $invoice['tax_total'] - (int) ($invoice['tax2_total'] ?? 0)))) as $row) {
    $output_taxes .= '
                            <div class="d-flex justify-content-between gap-3 py-1">
                                <span class="text-break">' . h($row['label']) . '</span><b class="text-nowrap">' . $money($row['amount']) . '</b>
                            </div>';
}

// The record this screen shows, named to the top bar's "Ask the assistant".
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_subject('invoice', $invoice_id);

echo
pg_page_shell([
        'title' => $is_return ? lang('Return') : lang('Invoice'),
        'extra classes' => 'erp erp_invoices pg-measure-edit',
        'icon' => 'erp',
        'heading' => h($invoice['full_number']),
        'heading_description' => lang('The document as it was issued, and the lines it was built from.'),
        'cancel' => array('enable' => 'true', 'url' => pg_send_to_url('erp_invoices.php')),
        'breadcrumb' => array(
            array('label' => lang('Invoices'), 'url' => pg_send_to_list_url($list_url)),
            array('label' => $invoice['full_number']),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
            ' . (($output_mail === '') ? $output_mail_result : '') . '
            ' . erp_pdf_letters_notice($pdf_letters, (string) $invoice['full_number'], $pdf_letters_url) . '

            ' . $output_toolbar . '
        </div>

        <!--
            The form column. The summary sits beside it rather than above
            it, because a wide screen spent on one column of full-width
            cards reads as spread out - the decision is in CLAUDE.md and
            the pattern is the one the product editor uses. The columns
            part from xl up, not from lg: the lines have eight or nine
            columns, and in two thirds of a turned tablet the amounts would
            lie past the edge of the card.
        -->
        <div class="col-12 xl:col-8 2xl:col-9 order-1">

            ' . $output_reminders . '

            <div class="card my-7">
                <div class="card-header bg-reset border-0 pg-title-section">
                    ' . lang('Lines') . '
                </div>
                <div class="card-body p-0 position-relative table-responsive">
                    <table class="table table-hover align-middle mb-0"' . ($has_orders ? '' : ' data-pg-sort') . '>
                        <thead>
                            <tr>
                                <th style="width:3rem">#</th>
                                ' . ($output_line_thumbs ? '<th style="width:3.5rem" data-pg-sort="none">' . lang('Image') . '</th>' : '') . '
                                <th>' . lang('Description') . '</th>
                                <th class="text-end">' . lang('Quantity') . '</th>
                                <th class="text-end">' . lang('Unit price') . '</th>
                                <th class="text-end">' . lang('Discount') . '</th>
                                <th class="text-end">' . ($no_tax_charged ? lang('Amount') : lang('Taxable Amount')) . '</th>
                                ' . ($no_tax_charged ? '' : '<th class="text-end">' . lang('Rate') . '</th>
                                <th class="text-end">' . h(erp_line_tax_label('tax', ((int) ($invoice['tax2_total'] ?? 0) !== 0))) . '</th>') . '
                            </tr>
                        </thead>
                        <tbody>' . $output_lines . '</tbody>
                    </table>
                </div>
            </div>
            ' . $output_stock . '
            ' . $output_waybill_card . '
            ' . $output_edoc . '
            ' . $output_hours_list . '
            ' . $output_mail . '
            ' . $output_recurring . '
            ' . (((string) ($invoice['public_token_hash'] ?? '') !== '')
                ? '<form name="public_link_form" action="' . $self_action . '" method="post" class="d-flex flex-wrap align-items-center gap-3 my-7">
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . $invoice_id . '" />
                <input type="hidden" name="erp_action" value="public_link_revoke" />
                <span class="small"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>' . lang('This invoice has a public PDF address, sent to the marketplace as the order\'s invoice link.') . '</span>'
                . (!(defined('USER_ERP_READONLY') && USER_ERP_READONLY)
                    ? '<button type="submit" class="btn btn-sm btn-outline theme-danger" onclick="return confirm(this.dataset.confirm);" data-confirm="' . h(lang('The buyer and the marketplace will no longer open the PDF at this address. Take it back?')) . '">' . lang('Take the address back') . '</button>'
                    : '') . '
            </form>'
                : '') . '

            <!-- The form is the card, so the card stands straight in the column. -->
            <form name="notes_form" action="' . $self_action . '" method="post" class="card my-7">
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . $invoice_id . '" />
                <input type="hidden" name="erp_action" value="notes" />
                    <div class="card-header bg-reset border-0 pg-title-section">
                        ' . lang('Notes') . '
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-12 lg:col-9 my-3">
                                ' . $liveform->output_field(array(
                                    'type' => 'textarea', 'id' => 'notes', 'name' => 'notes',
                                    'class' => 'form-control', 'rows' => '2', 'maxlength' => '5000',
                                    'readonly' => $erp_readonly ? 'readonly' : '',
                                    'aria-label' => lang('Notes'))) . '
                                <div class="form-text">' . lang('An internal note, never printed on the issued document: the PDF, the download, the e-mail and the public link keep the copy made at issue. The figures and the lines cannot be changed.') . '</div>
                            </div>
                            ' . ($erp_readonly ? '' : '<div class="col-12 lg:col-3 my-3 d-flex align-items-start">
                                <button type="submit" name="submit_notes" value="Save" class="btn btn-outline theme-secondary"><i class="bi bi-save me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save the Note') . '</span></button>
                            </div>') . '
                        </div>
                    </div>
            </form>

            <div class="card my-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <span>' . lang('Settlement') . '</span>
                    ' . (($can_record_receipt && $open_amount > 0 && (string) $invoice['status'] !== 'cancelled')
                        ? '<a class="pg-button pg-button-sm pg-button-fill" href="add_erp_receipt.php?direction=' . (((string) $invoice['direction'] === 'sales') ? 'collection' : 'payment') . '&amp;invoice_id=' . $invoice_id . '"><i class="bi bi-cash-coin" aria-hidden="true"></i>' . h(erp_record_receipt_label((string) $invoice['direction'])) . '</a>'
                        : '') . '
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12 sm:col-3 my-3">
                            <div class="pg-figure-label">' . lang('Invoice Total') . '</div>
                            <div class="pg-figure-value">' . $money((int) $invoice['grand_total']) . '</div>
                            ' . ($is_foreign ? '<div class="pg-figure-note">' . h(erp_money_out((int) $invoice['grand_total_base'])) . '</div>' : '') . '
                        </div>
                        <div class="col-12 sm:col-3 my-3">
                            <div class="pg-figure-label">' . lang('Paid') . '</div>
                            <div class="pg-figure-value fg-success">' . $money((int) $invoice['paid_total'] - $given_up - $cash_rounding) . '</div>
                            ' . (($given_up > 0) ? '<div class="pg-figure-note">' . lang(array('string' => 'and a remainder of {var:1} closed', 'vars' => $money($given_up))) . '</div>' : '') . '
                            ' . (($cash_rounding > 0) ? '<div class="pg-figure-note">' . lang(array('string' => 'and {var:1} of cash rounding', 'vars' => $money($cash_rounding))) . '</div>' : '') . '
                        </div>
                        <div class="col-12 sm:col-3 my-3">
                            <div class="pg-figure-label">' . lang('Returned') . '</div>
                            <div class="pg-figure-value ' . (($returned_total > 0) ? 'fg-warning' : 'fg-secondary') . '">' . $money($returned_total) . '</div>
                        </div>
                        <div class="col-12 sm:col-3 my-3">
                            <div class="pg-figure-label">' . lang('Outstanding') . '</div>
                            <div class="pg-figure-value ' . (($open_amount > 0) ? 'fg-danger' : 'fg-secondary') . '">' . $money($open_amount) . '</div>' . $output_remainder . '
                        </div>
                    </div>
                    ' . $output_open_deposits . '
                    ' . $output_over_allocated . '
                    ' . $output_settlements . '
                    ' . $output_returns . '
                </div>
            </div>

            ' . ($returned_in_full
                ? '<p class="small fg-secondary text-center mb-3"><i class="bi bi-check2-circle me-2" aria-hidden="true"></i>' . lang('Returned in full') . '</p>'
                : '') . '

            <div class="row">
                <div class="col-12 lg:col-5 ms-auto">
                    <div class="card pg-card my-7">
                        <div class="card-body">
                            ' . (($no_tax_charged && ((int) $invoice['subtotal'] === (int) $invoice['grand_total'])) ? '' : '<div class="d-flex justify-content-between py-1">
                                <span>' . lang('Subtotal') . '</span><b>' . $money((int) $invoice['subtotal']) . '</b>
                            </div>
                            <div class="d-flex justify-content-between py-1">
                                <span>' . lang('Discount') . '</span><b>' . (((int) $invoice['discount_total'] !== 0) ? '&minus;' : '') . $money((int) $invoice['discount_total']) . '</b>
                            </div>') . '
                            ' . $output_taxes . (((int) ($invoice['tax2_total'] ?? 0) !== 0) ? '
                            <div class="d-flex justify-content-between py-1">
                                <span>' . h((erp_tax2_name() !== '') ? erp_tax2_name() : lang('Second tax')) . '</span><b>' . $money((int) $invoice['tax2_total']) . '</b>
                            </div>' : '') . '
                            ' . (((int) $invoice['withholding_total'] !== 0)
                                ? '<div class="d-flex justify-content-between py-1">
                                <span>' . lang('Total including taxes') . '</span><b>' . $money((int) $invoice['grand_total'] + (int) $invoice['withholding_total']) . '</b>
                            </div>
                            <div class="d-flex justify-content-between py-1">
                                <span>' . lang('VAT withholding') . '</span><b>&minus;' . $money((int) $invoice['withholding_total']) . '</b>
                            </div>'
                                : '') . '
                            <div class="d-flex justify-content-between py-3 border-top h5 mb-0">
                                <span>' . (((int) $invoice['withholding_total'] !== 0) ? lang('Amount payable') : lang('Total')) . '</span><b>' . $money((int) $invoice['grand_total']) . '</b>
                            </div>
                            ' . ($is_foreign
                                ? '<div class="d-flex justify-content-between py-1 fg-secondary">
                                <span>' . h(lang(array('string' => 'Total in {var:1}', 'vars' => erp_base_currency()))) . '</span><b>' . h(erp_money_out((int) $invoice['grand_total_base'])) . '</b>
                            </div>'
                                : '') . '
                            ' . (((int) $invoice['gift_card_total'] > 0)
                                ? '<div class="d-flex justify-content-between py-1 fg-secondary">
                                <span>' . lang('Settled by gift card') . '</span><b>' . $money((int) $invoice['gift_card_total']) . '</b>
                            </div>'
                                : '') . '
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!--
            What is read, not worked on. Sticky under the fixed header, and
            after the form column in source order so a narrow screen puts it
            below the document rather than in front of it.
        -->
        <div class="col-12 xl:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                <div class="card my-7">
                    <div class="card-header bg-reset border-0 pg-title-section">
                        ' . ($is_return ? lang('Return') : lang('Invoice')) . '
                    </div>
                    <div class="card-body pt-0">
                        ' . $output_quote . '
                        <dl class="pg-kv">
                            <dt>' . lang('Account') . '</dt><dd>' . $output_account . '</dd>
                            <dt>' . h(erp_tax_id_label($has_snapshot ? (string) $invoice['account_country_code'] : (string) ($invoice['live_country_code'] ?? ''))) . '</dt><dd>' . h($account_tax_number ?: '—') . ' <span class="pg-kv-note">' . h($account_tax_office) . '</span></dd>
                            <dt>' . lang('Date') . '</dt><dd>' . h(prepare_form_data_for_output($invoice['issue_date'], 'date')) . '</dd>
                            <dt>' . lang('Due Date') . '</dt><dd>' . h(prepare_form_data_for_output(((string) $invoice['due_date'] !== '0000-00-00') ? $invoice['due_date'] : $invoice['issue_date'], 'date')) . '</dd>
                            <dt>' . lang('Status') . '</dt><dd>' . h($status_labels[$invoice['status']] ?? $invoice['status']) . '</dd>
                            <dt>' . ($has_orders ? lang('Orders') : lang('Order')) . '</dt><dd>' . $output_order . '</dd>
                            ' . ($is_return
                                ? '<dt>' . lang('Against Invoice') . '</dt><dd><a href="edit_erp_invoice.php?id=' . (int) $invoice['parent_invoice_id'] . '">' . h((string) db_value("SELECT full_number FROM erp_invoices WHERE id = '" . (int) $invoice['parent_invoice_id'] . "'")) . '</a></dd>'
                                : '') . '
                            ' . $output_supplier . '
                        </dl>
                        ' . ($is_foreign
                            ? '<dl class="pg-kv pg-kv-rule">
                            <dt>' . lang('Currency') . '</dt><dd>' . h($currency) . '</dd>
                            <dt>' . lang('Exchange Rate') . '</dt><dd>' . h(erp_fx_rate_text((float) $invoice['exchange_rate'])) . ' <span class="pg-kv-note">' . h(erp_base_currency()) . ((erp_fx_rate_source_label($invoice['exchange_rate_source']) !== '') ? ' · ' . h(erp_fx_rate_source_label($invoice['exchange_rate_source'])) : '') . '</span></dd>
                            <dt>' . lang('Exchange Rate Date') . '</dt><dd>' . h(prepare_form_data_for_output($invoice['exchange_rate_date'], 'date')) . '</dd>
                            <dt>' . h(lang(array('string' => 'Total in {var:1}', 'vars' => erp_base_currency()))) . '</dt><dd>' . h(erp_money_out((int) $invoice['grand_total_base'])) . '</dd>
                        </dl>'
                            : '') . '
                        ' . $output_internet_sale . '
                        ' . $output_ship_date . '
                    </div>
                </div>
            </div>
        </div>

        ' . (($can_return || $can_cancel || ($cancel_note !== ''))
            // The form is the save bar's column, so the bar stands straight
            // in it as on every edit screen.
            ? '<form name="form" action="' . $self_action . '" method="post" class="disable_shortcut col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
            ' . get_token_field() . '
            <input type="hidden" name="id" value="' . $invoice_id . '" />
            <input type="hidden" name="erp_action" value="cancel" />
            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                <div class="container">
                    <div class="btn-group flex-wrap justify-content-center">
                        ' . ($can_return
                            ? '<a class="btn my-1 btn-outline theme-warning" href="add_erp_return.php?invoice_id=' . $invoice_id . '"><i class="bi bi-arrow-return-left me-3" aria-hidden="true"></i>' . lang('Return an Invoice') . '</a>'
                            : '') . '
                        ' . ($can_cancel
                            ? '<button type="submit" name="submit_cancel" value="Cancel" class="btn my-1 btn-outline theme-danger" data-confirm-cancels data-confirm-content="' . h($cancel_confirm) . '"' . (($cancel_note !== '') ? ' aria-describedby="erp_cancel_note"' : '') . '><i class="bi bi-x-circle me-3" aria-hidden="true"></i><span class="pg-btn-label">' . (!empty($provider_cancellable['manual']) ? lang('Cancelled there: cancel it here too') : lang('Cancel the Document')) . '</span></button>'
                            : '') . '
                        ' . ((!$can_cancel && ($cancel_note !== ''))
                            ? '<button type="button" class="btn my-1 btn-outline theme-danger" disabled aria-describedby="erp_cancel_note"><i class="bi bi-x-circle me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Cancel the Document') . '</span></button>'
                            : '') . '
                    </div>
                    ' . (($cancel_note !== '') ? '<p class="small fg-secondary text-center mx-auto mt-2 mb-0" style="max-width:40rem" id="erp_cancel_note">' . h($cancel_note) . '</p>' : '') . '
                </div>
            </nav>
        </form>'
            : '') . '
    </div>
</main>
<script>
(function () {
    // Send the e-mail is sent once: building the PDF and sending the mail run
    // inside the request and can take longer than the 3 seconds the window
    // guard covers, and a second press then sent the same e-mail again. The
    // button is never disabled; a submit a handler cancelled does not count.
    var sent = [];
    window.addEventListener("submit", function (event) {
        var form = event.target;
        if (!form || !form.hasAttribute || !form.hasAttribute("data-erp-send-once")) { return; }
        if (sent.indexOf(form) !== -1) { event.preventDefault(); return; }
        if (event.defaultPrevented) { return; }
        sent.push(form);
        form.setAttribute("aria-busy", "true");
        var status = form.querySelector("[data-erp-send-once-status]");
        if (status) { status.textContent = "' . escape_javascript(lang('Working on it. Wait for the answer before leaving this page.')) . '"; }
    });
    window.addEventListener("pageshow", function (event) {
        if (!event.persisted) { return; }
        sent.forEach(function (form) {
            form.removeAttribute("aria-busy");
            var status = form.querySelector("[data-erp-send-once-status]");
            if (status) { status.textContent = ""; }
        });
        sent = [];
    });
})();
(function () {
    // The next invoice is one period after this one: another period moves the
    // date with it, unless somebody chose a date of their own.
    var every = document.getElementById("recur_every");
    var first = document.getElementById("recur_first");
    if (!every || !first) { return; }
    var proposal = function () {
        var option = every.options[every.selectedIndex];
        return option ? (option.getAttribute("data-recur-first") || "") : "";
    };
    var last = proposal();
    every.addEventListener("change", function () {
        var next = proposal();
        var now = window.pgDatePicker ? window.pgDatePicker.get(first) : first.value;
        if (next && (!now || now === last)) {
            if (window.pgDatePicker) { window.pgDatePicker.set(first, next); } else { first.value = next; }
        }
        last = next;
    });
})();
</script>
' . get_date_picker_format() . pg_fields_script() .
output_footer();

$liveform->remove_form();
