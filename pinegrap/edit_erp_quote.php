<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - one quote: changed while it is open, printed, e-mailed, marked
 * accepted or rejected, signed by the customer on the screen, and turned
 * into an invoice draft. The work lives in includes/erp/quotes.php and
 * includes/erp/signatures.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
include_once('liveform.class.php');
$liveform = new liveform('edit_erp_quote');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_quotes.php';

// The filtered list the quote was opened from: the back arrow, the
// breadcrumb and every reload and form of this screen keep it.
$send_to = pg_send_to_url('');
$send_to_query = ($send_to !== '') ? '&send_to=' . urlencode($send_to) : '';
$self_action = h('edit_erp_quote.php' . (($send_to !== '') ? '?send_to=' . urlencode($send_to) : ''));
$quote_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$quote = erp_quote($quote_id);

if ($quote === null) {
    output_error(lang('The quote could not be found.') . ' <a href="' . h($list_url) . '">' . lang('Quotes') . '</a>');
    exit();
}

$self_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_quote.php?id=' . $quote_id . $send_to_query;
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

// The actions of the lower cards land on their card: the message of such an
// action is drawn inside that card, where the operator is, not at the page top.
$go_card = function ($card) use ($self_url, $quote_id) {
    $_SESSION['software']['erp_quote_msg_card'][$quote_id] = $card;
    go($self_url . '#erp-' . $card);
};

if ($_POST) {
    validate_token_field();

    // Every field of the forms but the lines is one value. One posted as an
    // array counts as not given: (int) read an array account as account 1,
    // (string) the others as "Array" with a notice, into the signer's name
    // and the e-mail too.
    pg_request_single_values(array_merge(erp_invoice_form_single_fields(), array('erp_action', 'd', 'signer_name', 'signature', 'mail_to', 'mail_subject',
        'mail_message', 'mail_guest_link')));

    $action = (string) ($_POST['erp_action'] ?? 'save');

    if ($action === 'save') {
        $liveform->add_fields_to_session();
        $valid_typed = trim((string) $liveform->get_field_value('due_date'));
        $read = erp_invoice_form_read($liveform, $user, $quote);

        // The quote the form was opened on, kept over a refusal so that a
        // form sent again still names what its editor has read.
        $shown_hash = (string) ($_POST['d'] ?? '');

        if (!$read['success']) {
            $_SESSION['software']['erp_quote_shown'][$quote_id] = $shown_hash;
            $liveform->mark_error($read['field'], $read['error']);
            go($self_url);
        }

        $data = $read['data'];
        if ($valid_typed === '') {
            $data['due_date'] = '';
        }

        $result = erp_quote_save($data, $quote_id, (int) $user['id'], $shown_hash);

        if (!$result['success']) {
            if (empty($result['changed_meanwhile'])) {
                $_SESSION['software']['erp_quote_shown'][$quote_id] = $shown_hash;
            }

            $liveform->mark_error($result['field'] ?? '_error', h($result['error']));
            go($self_url);
        }

        log_activity(lang(array('string' => 'erp quote ({var:1}) was changed', 'vars' => $quote['full_number'])), $_SESSION['sessionusername']);
        $liveform->remove_form();
        $liveform = new liveform('edit_erp_quote');
        $liveform->add_notice(h(lang(array('string' => 'Quote {var:1} saved.', 'vars' => $quote['full_number']))));
        go($self_url);
    }

    if (in_array($action, array('open', 'accepted', 'rejected', 'cancelled'), true)) {
        $result = erp_quote_set_status($quote_id, $action, (int) $user['id']);

        if (!$result['success']) {
            $liveform->mark_error('_error', h($result['error']));
            go($self_url);
        }

        $statuses = erp_quote_statuses();
        log_activity(lang(array('string' => 'erp quote ({var:1}) was marked {var:2}', 'vars' => array($quote['full_number'], $statuses[$action][0]))), $_SESSION['sessionusername']);
        $liveform->add_notice(h(lang(array('string' => 'The quote is now: {var:1}.', 'vars' => $statuses[$action][0]))));
        go($self_url);
    }

    if ($action === 'invoice') {
        $result = erp_quote_to_invoice($quote_id, (int) $user['id']);

        if (!$result['success']) {
            $liveform->mark_error('_error', h($result['error']));
            go($self_url);
        }

        log_activity(lang(array('string' => 'erp quote ({var:1}) was turned into an invoice draft', 'vars' => $quote['full_number'])), $_SESSION['sessionusername']);
        $liveform_draft = new liveform('edit_erp_invoice_draft');
        $liveform_draft->add_notice(h(lang(array('string' => 'The invoice draft was made from quote {var:1}, at the prices quoted. Check it and issue it.', 'vars' => $quote['full_number']))));

        if ($result['notice'] !== '') {
            $liveform_draft->add_warning(h($result['notice']));
        }

        go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_invoice_draft.php?id=' . (int) $result['invoice_id']);
    }

    // The customer signs on this screen (or a tablet showing it): the drawing
    // is kept with the record around it, and the quote is accepted.
    if ($action === 'sign') {
        $signer_name = mb_substr(trim((string) ($_POST['signer_name'] ?? '')), 0, 255);
        $_SESSION['software']['erp_quote_signer'][$quote_id] = $signer_name;

        if (!in_array(erp_quote_state($quote), array('open', 'expired', 'accepted'), true)) {
            $liveform->mark_error('_error', h(lang('Only an open or accepted quote can be signed.')));
            $go_card('signature');
        }

        // The signature binds the quote the screen showed: one changed since
        // (another person's save, the API) would be signed unread.
        if (!erp_quote_link_shown_matches((string) ($_POST['d'] ?? ''), $quote)) {
            $liveform->mark_error('_error', h(lang('The quote was changed after this page was opened. Read it again before signing.')));
            $go_card('signature');
        }

        $png = pg_signature_png_from_data_url((string) ($_POST['signature'] ?? ''));

        // An empty pad posts nothing: say to draw, not that a drawing could
        // not be read.
        if ((string) ($_POST['signature'] ?? '') === '') {
            $liveform->mark_error('_error', h(lang('Draw the signature in the box before signing.')));
            $go_card('signature');
        }

        if ($png === false) {
            $liveform->mark_error('_error', h(lang('The signature could not be read. Sign again.')));
            $go_card('signature');
        }

        // Kept and accepted under the quote's row lock: a Cancel or an
        // invoice pressed in the same instant leaves no signature behind.
        $stored = erp_quote_panel_sign($quote_id, $png, $signer_name, (string) ($_POST['d'] ?? ''), (int) $user['id']);

        if (!$stored['success']) {
            $liveform->mark_error('_error', h($stored['error']));
            $go_card('signature');
        }

        unset($_SESSION['software']['erp_quote_signer'][$quote_id]);

        erp_event_quote($quote_id, 'erp.quote.signed');

        log_activity(lang(array('string' => 'erp quote ({var:1}) was signed by {var:2}', 'vars' => array($quote['full_number'], $stored['record']['signer_name']))), $_SESSION['sessionusername']);
        $liveform->add_notice(h(lang('The quote was signed and is accepted.')));
        $go_card('signature');
    }

    // A guest link the customer opens without an account to read and accept
    // the quote (includes/erp/quote_links.php). The token is shown once.
    if ($action === 'guest_link') {
        $issued = erp_quote_link_issue($quote_id, (int) $user['id']);

        if (!$issued['success']) {
            $liveform->mark_error('_error', h($issued['error']));
            $go_card('guest-link');
        }

        $_SESSION['software']['erp_quote_guest_link'][$quote_id] = erp_quote_link_for_account(erp_quote_link_url($issued['token']), (int) $quote['account_id']);
        $go_card('guest-link');
    }

    if ($action === 'guest_link_revoke') {
        erp_quote_link_revoke($quote_id);
        log_activity(lang(array('string' => 'erp quote ({var:1}) guest link was revoked', 'vars' => $quote['full_number'])), $_SESSION['sessionusername']);
        $liveform->add_notice(h(lang('The guest link no longer works.')));
        $go_card('guest-link');
    }

    if ($action === 'mail') {
        // An e-mail that did not go gives back what was typed, the guest
        // link switch included: sent again without it, the customer would
        // get a quote with no way to accept it.
        $keep_mail_draft = function () use ($quote_id) {
            $_SESSION['software']['erp_quote_mail_draft'][$quote_id] = array(
                'to' => mb_substr((string) ($_POST['mail_to'] ?? ''), 0, 500),
                'subject' => mb_substr((string) ($_POST['mail_subject'] ?? ''), 0, 255),
                'message' => mb_substr((string) ($_POST['mail_message'] ?? ''), 0, 5000),
                'link' => !empty($_POST['mail_guest_link']),
            );
        };

        // Sent once more after the first answer was lost: one e-mail, and the
        // guest link in it goes on working.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
        $sent = pg_form_saved_once_answer('erp_quote_mail', function () use ($quote_id, $user) {
            return erp_quote_mail_send_linked($quote_id, (string) ($_POST['mail_to'] ?? ''), (string) ($_POST['mail_subject'] ?? ''), (string) ($_POST['mail_message'] ?? ''), (int) $user['id'], !empty($_POST['mail_guest_link']));
        });

        if (!$sent['success']) {
            $keep_mail_draft();
            $liveform->mark_error('_error', h($sent['error'] . ($sent['link_dropped'] ? ' ' . lang('No new guest link was made; the earlier guest link, if any, still works.') : '')));
            $go_card('mail');
        }

        if ($sent['linked']) {
            $liveform->add_notice(h($sent['had_link'] ? lang('The quote was e-mailed with a new guest link. The earlier guest link no longer works.') : lang('The quote was e-mailed with a guest link.')));
            $go_card('mail');
        }

        $liveform->add_notice(h(lang('The quote was e-mailed.')));
        $go_card('mail');
    }

    go($self_url);
}

$state = erp_quote_state($quote);
$statuses = erp_quote_statuses();

// The card the last action landed on takes its messages (see $go_card); a
// card no longer drawn leaves them at the top.
$msg_card = (string) ($_SESSION['software']['erp_quote_msg_card'][$quote_id] ?? '');
unset($_SESSION['software']['erp_quote_msg_card'][$quote_id]);
$card_messages = ($msg_card !== '') ? $liveform->output_errors() . $liveform->output_notices() : '';
$card_messages_shown = false;
$card_slot = function ($card) use ($msg_card, $card_messages, &$card_messages_shown) {
    if (($card !== $msg_card) || $card_messages_shown) {
        return '';
    }
    $card_messages_shown = true;
    return $card_messages;
};

// One signature per document: a quote signed once and opened again takes no
// second one, so it gets no guest link either.
$signature = erp_signature('quote', $quote_id);
$can_link = ($state === 'open') && ($signature === null) && erp_quote_links_ready();
$editable = ((string) $quote['status'] === 'open') && !$readonly;
$money = function ($kurus) use ($quote) {
    return h(erp_money_out_currency((int) $kurus, (string) $quote['currency']));
};

// The actions: each is a small form, so a readonly account never sees one.
// A menu row ($class 'menu-item ...') is a full-width form in the overflow menu.
$action_button = function ($action, $label, $icon, $class, $confirm = '') use ($quote_id, $self_action) {
    $menu = (strpos($class, 'menu-item') === 0);
    // A look button (pg-button …) brings its whole class and spaces its icon itself.
    $look = (strpos($class, 'pg-button') === 0);
    return '<form method="post" action="' . $self_action . '" class="' . ($menu ? 'disable_shortcut' : 'd-inline') . '">' . get_token_field()
        . '<input type="hidden" name="id" value="' . $quote_id . '" /><input type="hidden" name="erp_action" value="' . h($action) . '" />'
        . '<button type="submit" class="' . (($menu || $look) ? '' : 'btn btn-sm ') . $class . '"' . (($confirm !== '') ? ' data-confirm-content="' . h($confirm) . '"' : '') . (($action === 'cancelled') ? ' data-confirm-cancels' : '') . '><i class="bi ' . $icon . ($menu ? ' me-3' : ($look ? '' : ' me-1')) . '" aria-hidden="true"></i>' . $label . '</button></form>';
};

// The next step is the toolbar's primary button; the status changes are
// rarer and sit in the three-dots menu.
$output_invoice_button = '';
$status_actions = array();
if (!$readonly) {
    $menu_row = 'menu-item pg-link-body-emphasis';
    if (in_array($state, array('open', 'expired', 'accepted'), true)) {
        $output_invoice_button = $action_button('invoice', lang('Turn into an invoice'), 'bi-receipt', 'pg-button pg-button-fill', lang('Make an invoice draft from this quote, at the prices quoted and dated today?'));
    }
    if (in_array($state, array('open', 'expired'), true)) {
        $status_actions[] = $action_button('accepted', lang('Mark as accepted'), 'bi-hand-thumbs-up', $menu_row);
    }
    if (in_array($state, array('open', 'expired', 'accepted'), true)) {
        $status_actions[] = $action_button('rejected', lang('Mark as rejected'), 'bi-hand-thumbs-down', $menu_row);
        $status_actions[] = $action_button('cancelled', lang('Cancel'), 'bi-x-circle', $menu_row, lang('Cancel this quote? It stays on the list, marked cancelled.'));
    }
    if (in_array($state, array('expired', 'accepted', 'rejected', 'cancelled'), true)) {
        $status_actions[] = $action_button('open', lang('Open again'), 'bi-arrow-counterclockwise', $menu_row);
    }
}

$output_invoice = '';
if (((string) $quote['status'] === 'invoiced') && ((string) ($quote['invoice_status'] ?? '') === 'cancelled')) {
    $output_invoice = '<div class="alert theme-warning d-flex flex-wrap gap-3 align-items-center"><i class="bi bi-receipt" aria-hidden="true"></i>'
        . '<span>' . lang('The invoice made from this quote was cancelled; the quote can be invoiced again.') . '</span>'
        . '<a class="ms-auto" href="edit_erp_invoice.php?id=' . (int) $quote['invoice_id'] . '">' . lang('Open the invoice') . '</a></div>';
} elseif (((string) $quote['status'] === 'invoiced') && ((string) ($quote['invoice_status'] ?? '') !== '')) {
    $is_draft = ((string) $quote['invoice_status'] === 'draft');
    $left_unbilled = erp_quote_left_unbilled($quote);
    $output_invoice = '<div class="alert theme-info d-flex flex-wrap gap-3 align-items-center"><i class="bi bi-receipt" aria-hidden="true"></i>'
        . '<span>' . ($is_draft ? lang('This quote became an invoice draft.') : h(lang(array('string' => 'This quote became invoice {var:1}.', 'vars' => (string) $quote['invoice_number']))))
        . (($left_unbilled > 0) ? ' ' . h(lang(array('string' => 'The quote comes to {var:1} more than the invoice. If that part is still to be billed, write it on a new invoice: this quote makes no second one.', 'vars' => erp_money_out_currency($left_unbilled, (string) $quote['currency'])))) : '') . '</span>'
        . '<a class="ms-auto" href="' . ($is_draft ? 'edit_erp_invoice_draft.php' : 'edit_erp_invoice.php') . '?id=' . (int) $quote['invoice_id'] . '">' . ($is_draft ? lang('Open the draft') : lang('Open the invoice')) . '</a></div>';
} elseif (((string) $quote['status'] === 'invoiced')) {
    $output_invoice = '<div class="alert theme-warning">' . lang('The invoice draft made from this quote was deleted; the quote can be invoiced again.') . '</div>';
}

// Open: the editor. Otherwise the quote as it stands.
$output_body = '';

if ($editable) {
    if (!$liveform->field_in_session('issue_date')) {
        erp_invoice_form_prefill($liveform, array(
            'direction' => 'sales',
            'account_id' => (int) $quote['account_id'],
            'issue_date' => (string) $quote['issue_date'],
            'due_date' => (string) $quote['valid_until'],
            'currency' => (string) $quote['currency'],
            'exchange_rate' => (float) $quote['exchange_rate'],
            'supplier_invoice_no' => '',
            'supplier_invoice_date' => '0000-00-00',
            'notes' => (string) $quote['notes'],
        ));
    }

    $shown_hash = (string) ($_SESSION['software']['erp_quote_shown'][$quote_id] ?? erp_quote_shown_hash($quote));
    unset($_SESSION['software']['erp_quote_shown'][$quote_id]);

    $output_body = '
            <form name="form" action="' . $self_action . '" method="post" autocomplete="off"' . pg_record_form_attributes('erp_quote', $quote_id, (bool) $liveform->check_form_errors()) . '>
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . $quote_id . '" />
                <input type="hidden" name="erp_action" value="save" />
                <input type="hidden" name="d" value="' . h($shown_hash) . '" />
                ' . erp_invoice_form_cards($liveform, array('quote' => true, 'keep_account_id' => (int) $quote['account_id'], 'stored' => $quote, 'valid_days' => ERP_QUOTE_VALID_DAYS, 'lines' => erp_invoice_form_lines($liveform, erp_quote_editor_rows($quote)))) . '
                ' . pg_save_bar('
                    <button type="submit" data-pg-save-shortcut class="btn my-1 btn-solid theme-success"><i class="bi bi-check-circle me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string' => 'Save')) . '</span></button>', array('group' => '')) . '
            </form>
            ' . erp_account_quick_modal();
} else {
    $rows = '';
    $taxes = erp_quote_tax_split($quote);
    $has_tax2 = ($taxes['tax2'] !== 0);
    $quote_rows = erp_quote_editor_rows($quote);
    $codes = erp_line_product_codes($quote_rows);
    foreach ($quote_rows as $line) {
        $amounts = erp_quote_line_amounts($line);
        $rows .= '
            <tr>
                <td>' . (int) $line['line_no'] . '</td>
                <td style="min-width:14rem">' . h((string) $line['description']) . ((trim((string) ($line['product_name'] ?? '')) !== '' && (trim((string) $line['product_name']) !== trim((string) $line['description']))) ? '<div class="small fg-secondary">' . h((string) $line['product_name']) . '</div>' : '') . erp_line_code_html($codes[(int) ($line['product_id'] ?? 0)] ?? '', $line['description']) . '</td>
                <td class="text-end text-nowrap">' . erp_quantity_unit_html($line['quantity'], (string) $line['unit_code']) . '</td>
                <td class="text-end">' . h(erp_price_out(erp_price_exact($line, 'unit_price'), (string) $quote['currency'])) . '</td>
                <td class="text-end">' . (($amounts['discount'] > 0) ? $money($amounts['discount']) : '') . '</td>
                <td class="text-end">' . h(erp_percent_text($amounts['tax_rate']) . (($amounts['tax2_rate'] > 0) ? (' + ' . erp_percent_text($amounts['tax2_rate'])) : '')) . '</td>
                <td class="text-end">' . $money($amounts['total']) . '</td>
            </tr>';
    }

    $output_body = '
            <div class="card my-7">
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>#</th><th>' . lang('Description') . '</th><th class="text-end">' . lang('Quantity') . '</th><th class="text-end">' . lang('Unit price') . '</th><th class="text-end">' . lang('Discount') . '</th><th class="text-end">' . h($has_tax2 ? erp_line_tax_label('tax', true) : erp_tax_label('percent')) . '</th><th class="text-end">' . lang('Line total') . '</th></tr></thead>
                        <tbody>' . $rows . '</tbody>
                    </table>
                </div>
                <div class="card-body border-top">
                    <div class="row">
                        <div class="col-12 lg:col-7">' . ((trim((string) $quote['notes']) !== '') ? '<div class="small fg-secondary">' . lang('Notes') . '</div><div>' . nl2br(h((string) $quote['notes'])) . '</div>' : '') . '</div>
                        <div class="col-12 lg:col-5">
                            <div class="d-flex justify-content-between py-1"><span>' . lang('Subtotal') . '</span><b>' . $money($quote['subtotal']) . '</b></div>
                            ' . (((int) $quote['discount_total'] !== 0) ? '<div class="d-flex justify-content-between py-1"><span>' . lang('Discount') . '</span><b>&minus;' . $money($quote['discount_total']) . '</b></div>' : '') . '
                            <div class="d-flex justify-content-between py-1"><span>' . h(erp_tax_label('tax')) . '</span><b>' . $money($taxes['tax']) . '</b></div>' . ($has_tax2 ? '
                            <div class="d-flex justify-content-between py-1"><span>' . h((erp_tax2_name() !== '') ? erp_tax2_name() : lang('Second tax')) . '</span><b>' . $money($taxes['tax2']) . '</b></div>' : '') . '
                            ' . (((int) $quote['withholding_total'] !== 0) ? '<div class="d-flex justify-content-between py-1"><span>' . lang('VAT withholding') . '</span><b>&minus;' . $money($quote['withholding_total']) . '</b></div>' : '') . '
                            <div class="d-flex justify-content-between py-3 border-top h5 mb-0"><span>' . lang('Total') . '</span><b>' . $money($quote['grand_total']) . '</b></div>
                        </div>
                    </div>
                </div>
            </div>';
}

// What the PDF cannot draw, said before it is opened or sent.
$pdf_letters = erp_pdf_letters_of('quote', $quote_id);
$pdf_letters_url = 'get_erp_quote_pdf.php?id=' . $quote_id;

// E-mail: the form and every e-mail the quote already went out in.
$output_mail = '';
$output_mail_button = '';

if (function_exists('erp_mail_ready') && erp_mail_ready()) {
    $defaults = erp_quote_mail_defaults($quote);
    $draft = $_SESSION['software']['erp_quote_mail_draft'][$quote_id] ?? null;
    unset($_SESSION['software']['erp_quote_mail_draft'][$quote_id]);

    if (is_array($draft)) {
        $defaults = array_merge($defaults, $draft);
    }

    $mail_statuses = erp_mail_statuses();
    $mail_rows = '';

    foreach (erp_mail_history('quote', $quote_id) as $mail) {
        $status = $mail_statuses[(string) $mail['status']] ?? array((string) $mail['status'], 'secondary');
        $mail_rows .= '
            <tr>
                <td class="text-nowrap">' . h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $mail['created_at']), 'date and time')) . '</td>
                <td class="text-break" style="min-width:14rem">' . h(pg_privacy_shown_address($mail['to_address'], 'words'))
                    . (((string) $mail['error'] !== '') ? '<div class="small fg-danger">' . h((string) $mail['error']) . '</div>' : '') . '</td>
                <td>' . h(((string) $mail['created_by_name'] !== '') ? (string) $mail['created_by_name'] : '—') . '</td>
                <td><span class="badge theme-' . h($status[1]) . '">' . h($status[0]) . '</span></td>
            </tr>';
    }

    $can_mail = !$readonly && !in_array($state, array('rejected', 'cancelled'), true);
    $output_mail_form = '';

    if ($can_mail) {
        $output_mail_button = '<a class="pg-button pg-button-ghost" href="#erp-mail"><i class="bi bi-envelope" aria-hidden="true"></i>' . lang('E-mail') . '</a>';
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
        $output_mail_form = '
            <form name="mail_form" action="' . $self_action . '" method="post" class="row g-3" data-erp-send-once>
                ' . get_token_field() . pg_form_saved_once_field() . '
                <input type="hidden" name="id" value="' . $quote_id . '" />
                <input type="hidden" name="erp_action" value="mail" />
                <div class="col-12 md:col-6 lg:col-12">
                    <label class="form-label" for="mail_to">' . lang('Recipient e-mail') . '</label>
                    <input type="text" class="form-control" id="mail_to" name="mail_to" value="' . h((string) $defaults['to']) . '" maxlength="500" inputmode="email" spellcheck="false" autocapitalize="off" autocomplete="off" required />
                    <div class="form-text">' . (((string) $defaults['to'] === '') ? lang('The account has no e-mail address. Type one, or add it to the account.') : lang('More than one address: separate them with commas.')) . '</div>
                </div>
                <div class="col-12 md:col-6 lg:col-12">
                    <label class="form-label" for="mail_subject">' . lang('Subject') . '</label>
                    <input type="text" class="form-control" id="mail_subject" name="mail_subject" value="' . h((string) $defaults['subject']) . '" maxlength="255" />
                </div>
                <div class="col-12">
                    <label class="form-label" for="mail_message">' . lang('Message') . '</label>
                    <textarea class="form-control" id="mail_message" name="mail_message" rows="3" maxlength="5000">' . h((string) $defaults['message']) . '</textarea>
                    <div class="form-text"><i class="bi bi-paperclip" aria-hidden="true"></i> ' . lang('The quote PDF is attached.') . '</div>
                    ' . erp_pdf_letters_send_note($pdf_letters, $pdf_letters_url) . '
                </div>
                ' . ($can_link ? '
                <div class="col-12">
                    <div class="form-field">
                        <div class="switch"><input type="checkbox" id="mail_guest_link" name="mail_guest_link" value="1"' . (!empty($defaults['link']) ? ' checked' : '') . ' /></div>
                        <label for="mail_guest_link">' . lang('Add a guest link to accept and sign the quote online') . '</label>
                    </div>
                    <div class="form-text">' . lang('A new guest link is made for this e-mail; an earlier one stops working.') . '</div>
                </div>' : '') . '
                <div class="col-12 d-flex flex-wrap gap-3 align-items-center">
                    <button type="submit" class="pg-button pg-button-sm pg-button-quiet"><i class="bi bi-envelope" aria-hidden="true"></i>' . lang('Send the e-mail') . '</button>
                    <span class="small fg-secondary" role="status" aria-live="polite" data-erp-send-once-status></span>
                </div>
            </form>';
    }

    if (($output_mail_form !== '') || ($mail_rows !== '')) {
        $output_mail = '
            <div class="card my-7" id="erp-mail">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('E-mail to the customer') . '</h2>
                <div class="card-body">' . $card_slot('mail') . $output_mail_form . '</div>'
                . (($mail_rows !== '') ? '
                <div class="card-body p-0 border-top table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>' . lang('Date') . '</th><th>' . lang('Recipient') . '</th><th>' . lang('Sent by') . '</th><th>' . lang('Status') . '</th></tr></thead>
                        <tbody>' . $mail_rows . '</tbody>
                    </table>
                </div>' : '') . '
            </div>';
    }
}

$status = $statuses[$state] ?? array($state, 'secondary');

// The customer's signature: shown once given, never redrawn or removed; the
// pad while the quote may still be signed.
$output_signature = '';
$output_signature_icon = '';

if ($signature !== null) {
    $record_intact = erp_signature_verify($signature) && erp_signature_image_matches($signature);
    // Sealed before the site was set up without its key: no sign of a change.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_key_check.php');
    $seal_unknown = !$record_intact && erp_signature_image_matches($signature) && pg_site_key_seal_unknown((int) $signature['signed_at']);
    $document_matches = erp_signature_document_matches($signature, $quote);
    $check = function ($ok, $good, $bad) {
        return '<div class="small ' . ($ok ? 'fg-success' : 'fg-danger') . '"><i class="bi ' . ($ok ? 'bi-check-circle' : 'bi-exclamation-triangle') . ' me-1" aria-hidden="true"></i>' . ($ok ? $good : $bad) . '</div>';
    };

    $output_signature_icon = erp_quote_signed_mark($document_matches === false);
    $output_signature = '
            <div class="card my-7" id="erp-signature">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Customer signature') . '</h2>
                <div class="card-body">
                    ' . $card_slot('signature') . '
                    <div class="row g-5 align-items-center">
                        <div class="col-12 md:col-5 lg:col-12">'
                            . (((string) $signature['file_name'] !== '' && pg_file_kept((string) $signature['file_name']))
                                ? '<img src="' . h(OUTPUT_PATH . (string) $signature['file_name']) . '" alt="' . h(lang('Customer signature')) . '" class="img-fluid border rounded-4 bg-white p-3" style="max-height:10rem" />'
                                : '<span class="fg-danger">' . lang('The drawing of the signature is missing.') . '</span>') . '
                        </div>
                        <div class="col-12 md:col-7 lg:col-12">
                            <div><span class="fg-secondary">' . lang('Signed by') . '</span> <b>' . h((string) $signature['signer_name']) . '</b></div>
                            <div class="small fg-secondary mb-3">' . h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $signature['signed_at']), 'date and time'))
                                . (((string) ($signature['username'] ?? '') !== '') ? ' · ' . h(lang(array('string' => 'on the screen of {var:1}', 'vars' => (string) $signature['username']))) : (((int) $signature['user_id'] === 0) ? ' · ' . h(lang('through the guest link')) : ''))
                                . (((string) $signature['ip_address'] !== '') ? ' · ' . h((string) $signature['ip_address']) : '') . '</div>
                            ' . $check($record_intact, lang('The signature record is intact.'), $seal_unknown ? lang('This record was sealed before the site moved to this server without its encryption key, so it cannot be checked here whether it was edited since.') : lang('The signature record or its drawing was changed after it was written.')) . '
                            ' . $check($document_matches !== false, lang('The quote is unchanged since it was signed.'), lang('The quote was changed after it was signed; the signature is no longer printed on it.')) . '
                            <div class="form-text">' . lang('An ordinary electronic signature drawn on the screen; it is not a qualified electronic signature.') . '</div>
                        </div>
                    </div>
                </div>
            </div>';
} elseif (!$readonly && erp_signatures_ready() && in_array($state, array('open', 'expired', 'accepted'), true)) {
    $signer_default = $_SESSION['software']['erp_quote_signer'][$quote_id] ?? erp_quote_signer_default($quote);
    unset($_SESSION['software']['erp_quote_signer'][$quote_id]);

    $output_signature = '
            <div class="card my-7" id="erp-signature">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Customer signature') . '</h2>
                <div class="card-body">
                    ' . $card_slot('signature') . '
                    <form name="signature_form" action="' . $self_action . '" method="post" class="row g-5 disable_shortcut" autocomplete="off">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $quote_id . '" />
                        <input type="hidden" name="erp_action" value="sign" />
                        <input type="hidden" name="d" value="' . h(erp_quote_shown_hash($quote)) . '" />
                        <div class="col-12">
                            <div class="form-text mt-0">' . lang('The customer signs below, on this screen or a tablet showing it. The quote is then accepted, and the signature is printed on it.') . '</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="signer_name">' . lang('Name of the person signing') . '</label>
                            <input type="text" class="form-control" id="signer_name" name="signer_name" value="' . h($signer_default) . '" maxlength="255" required />
                        </div>
                        <div class="col-12">
                            ' . erp_signature_pad_markup('signature', array('id' => 'erp_quote_signature')) . '
                        </div>
                        <div class="col-12">
                            <button type="submit" class="pg-button pg-button-sm pg-button-quiet" data-confirm-content="' . h(lang('Keep this signature with the quote and mark it accepted? A signature cannot be removed.')) . '"><i class="bi bi-pen" aria-hidden="true"></i>' . lang('Sign and accept') . '</button>
                        </div>
                    </form>
                </div>
            </div>' . pg_signature_includes();
}

// What the customer answered through a guest link beside signing.
$customer_answers = erp_quote_answers(array($quote_id))[$quote_id] ?? array();

// The guest link: made, shown once, revoked. An open quote only.
$output_guest_link = '';

if (!$readonly && erp_quote_links_ready()) {
    $shown_url = (string) ($_SESSION['software']['erp_quote_guest_link'][$quote_id] ?? '');
    unset($_SESSION['software']['erp_quote_guest_link'][$quote_id]);
    $live_link = erp_quote_link_live($quote_id);
    $guest_body = '';

    if ($shown_url !== '') {
        $guest_body .= '
                    <div class="alert theme-success" role="status">
                        <div class="mb-5">' . lang('Copy the link now: it is not shown again. A new link stops the earlier one.') . '</div>
                        <div class="d-flex gap-5">
                            <input data-pg-secret type="text" class="form-control" id="erp_guest_link_url" readonly value="' . h($shown_url) . '" aria-label="' . h(lang('Guest link')) . '" />
                            <button type="button" class="btn btn-sm btn-outline theme-secondary text-nowrap" id="erp_guest_link_copy"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>' . lang('Copy') . '</button>
                        </div>
                    </div>
                    <script>
                    (function () {
                        var input = document.getElementById("erp_guest_link_url");
                        document.getElementById("erp_guest_link_copy").addEventListener("click", function () {
                            input.select();
                            if (navigator.clipboard && window.isSecureContext) {
                                navigator.clipboard.writeText(input.value);
                                return;
                            }
                            try { document.execCommand("copy"); } catch (e) {}
                        });
                    })();
                    </script>';
    }

    if ($live_link !== null) {
        // What the customer meets with the link now: a quote signed, expired,
        // cancelled, rejected or invoiced since the link was made is not
        // accepted through it, however long its date runs.
        $runs_until = erp_quote_link_runs_until($quote);
        $link_open = erp_quote_link_state($live_link, array_merge($quote, array('signed' => ($signature !== null) ? 1 : 0)), time()) === 'open';
        $guest_body .= '<p class="mb-5">' . h($link_open
            ? lang(array('string' => 'A guest link starting with {var:1} works until {var:2}.', 'vars' => array(
                (string) $live_link['token_hint'] . '…',
                ($runs_until > 0) ? prepare_form_data_for_output(date('Y-m-d H:i:s', $runs_until), 'date and time', false) : '—',
            )))
            : lang(array('string' => 'A guest link starting with {var:1} is still out, but it does not accept the quote as it stands now.', 'vars' => (string) $live_link['token_hint'] . '…'))) . (((string) ($live_link['created_by_name'] ?? '') !== '') ? ' <span class="fg-secondary small">' . h(lang(array('string' => 'Made by {var:1}', 'vars' => (string) $live_link['created_by_name']))) . '</span>' : '') . '</p>';
    }

    $guest_buttons = '';
    if ($can_link) {
        $guest_buttons .= $action_button('guest_link', lang('Create guest link'), 'bi-link-45deg', 'pg-button pg-button-sm pg-button-quiet', ($live_link !== null) ? lang('Make a new guest link? The earlier one stops working.') : '');
    }
    if ($live_link !== null) {
        $guest_buttons .= ' ' . $action_button('guest_link_revoke', lang('Stop the link'), 'bi-x-circle', 'btn-outline theme-danger', lang('Stop the guest link? The customer can no longer open the quote with it.'));
    }

    if (($guest_body !== '') || ($guest_buttons !== '')) {
        $output_guest_link = '
            <div class="card my-7" id="erp-guest-link">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Guest link') . '</h2>
                <div class="card-body">
                    ' . $card_slot('guest-link') . '
                    <div class="form-text mt-0 mb-5">' . lang('The customer opens the quote with this link without an account, reads it, and accepts it with a signature, declines it or asks for a change. It runs until the quote\'s valid until date.') . '</div>
                    ' . $guest_body . '
                    <div class="d-flex flex-wrap gap-1">' . $guest_buttons . '</div>
                </div>
            </div>';
    }
}

// A copy is always a new open quote, whatever became of this one.
$output_copy_button = (!$readonly && erp_quotes_ready())
    ? '<a class="menu-item pg-link-body-emphasis" href="add_erp_quote.php?copy=' . $quote_id . '"><i class="bi bi-files me-3" aria-hidden="true"></i>' . lang('Copy') . '</a>'
    : '';

// The same gate as the audit trail screen: the ERP settings managers and the accountant.
$output_audit_button = (function_exists('erp_audit_ready') && erp_audit_ready() && ((((int) $user['role'] < 3) || !empty($user['manage_erp_settings']) || $readonly)))
    ? '<a class="menu-item pg-link-body-emphasis" href="erp_audit.php?type=quote&amp;id=' . $quote_id . '"><i class="bi bi-shield-check me-3" aria-hidden="true"></i>' . lang('Audit trail') . '</a>'
    : '';

// Where it was talked about in the workspace, and the tasks about it.
$output_workspace_button = '';

if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $output_workspace_button = ws_record_button($user, 'erp_quote', (int) $quote_id, lang('Sales quote') . ' ' . (string) $quote['full_number'], 'menu-item pg-link-body-emphasis');
}

// The status, the account and the date it runs to, in the page body too:
// the heading is hidden on a phone (panel-top-bar-phone).
$facts = array(
    '<span class="fg-secondary me-2">' . lang('Status') . '</span><span class="badge theme-' . h($status[1]) . '">' . h($status[0]) . '</span>' . $output_signature_icon,
    '<span class="fg-secondary me-2">' . lang('Account') . '</span><a class="pg-link-body-emphasis fw-semibold" href="edit_erp_account.php?id=' . (int) $quote['account_id'] . '">' . h((string) $quote['account_title']) . '</a>',
    h(lang(array('string' => 'Valid until {var:1}', 'vars' => prepare_form_data_for_output((string) $quote['valid_until'], 'date', false)))),
);

// One toolbar: the next step first, the PDF and the e-mail beside it, the
// facts in the grow slot and the rarer things in the three-dots menu.
$pdf_link = function ($class) use ($quote_id) {
    return '<a class="' . $class . '" href="get_erp_quote_pdf.php?id=' . $quote_id . '" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>' . lang('PDF') . '</a>';
};
$toolbar_more = array_values(array_filter(array(
    '<a class="menu-item pg-link-body-emphasis" href="get_erp_quote_pdf.php?id=' . $quote_id . '&amp;download=1"><i class="bi bi-download me-3" aria-hidden="true"></i>' . lang('Download') . '</a>',
    $output_copy_button,
    $output_audit_button,
    $output_workspace_button,
)));
if ($status_actions) {
    $toolbar_more[] = '<hr class="menu-divider">';
    $toolbar_more = array_merge($toolbar_more, $status_actions);
}

$output_toolbar = pg_screen_toolbar(array(
    'primary' => ($output_invoice_button !== '') ? $output_invoice_button : $pdf_link('pg-button pg-button-fill'),
    'secondary' => (($output_invoice_button !== '') ? $pdf_link('pg-button pg-button-ghost') : '') . $output_mail_button,
    'grow' => '<div class="small d-flex flex-wrap align-items-center column-gap-5 row-gap-1"><span>' . implode('</span><span>', $facts) . '</span></div>',
    'overflow' => '<div class="pg-menu-wrap">
                <button type="button" class="pg-icon-button" data-bs-toggle="menu" data-bs-display="static" data-bs-placement="bottom-end" aria-expanded="false" title="' . h(lang('More')) . '" aria-label="' . h(lang('More')) . '"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></button>
                <ul class="menu pg-menu-end">
                    <li>' . implode('</li>
                    <li>', $toolbar_more) . '</li>
                </ul>
            </div>',
));

// The record this screen shows, named to the top bar's "Ask the assistant".
pg_assistant_panel_subject('erp_quote', $quote_id);

echo
pg_page_shell([
    'title' => h((string) $quote['full_number']),
    'extra classes' => 'erp erp_invoices pg-measure-edit',
    'icon' => 'erp',
    'heading' => h(lang(array('string' => 'Quote {var:1}', 'vars' => (string) $quote['full_number']))) . ' <span class="badge theme-' . h($status[1]) . ' ms-1 align-middle fs-md">' . h($status[0]) . '</span>' . $output_signature_icon,
    'heading_description' => (string) $quote['account_title'] . ' · ' . lang(array('string' => 'Valid until {var:1}', 'vars' => prepare_form_data_for_output((string) $quote['valid_until'], 'date', false))),
    'cancel' => array('enable' => 'true', 'url' => pg_send_to_url('erp_quotes.php')),
    'breadcrumb' => array(
        array('label' => lang('Quotes'), 'url' => pg_send_to_list_url($list_url)),
        array('label' => (string) $quote['full_number']),
    ),
]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . (($msg_card === '') ? $liveform->output_errors() : ($card_messages_shown ? '' : $card_messages)) . '
            ' . $liveform->get_warnings() . '
            ' . (($msg_card === '') ? $liveform->output_notices() : '') . '
            ' . erp_pdf_letters_notice($pdf_letters, (string) $quote['full_number'], $pdf_letters_url) . '

            ' . $output_toolbar . '
        </div>

        <!--
            The form column: the quote itself. The signature, guest link and
            e-mail cards go in the status column after it, so a narrow screen
            puts them below the quote. That column does not pin (its box is
            position-sticky with no offset, so its cards take the look\'s card):
            it holds forms, is taller than the window and is reached by #erp-*
            jumps, and a pinned box taller than the window hides its own end. The
            line editor needs about 1,060px, so an open quote splits only
            from 2xl; below that its cards follow the editor.
        -->
        <div class="col-12 ' . /* From xl, not lg: beside it, a turned tablet hid the line totals. */ ($editable ? '' : 'xl:col-8 ') . '2xl:col-9 order-1"' . ($editable ? '' : pg_record_form_attributes('erp_quote', $quote_id)) . '>
            ' . $output_invoice . '
            ' . erp_quote_answers_panel_html($customer_answers, true) . '
            ' . ((!$editable && ((string) $quote['status'] !== 'open') && !$readonly)
                ? '<div class="form-text mb-3">' . (($state === 'invoiced')
                    ? lang('The quote was turned into an invoice; changes are made on the invoice.')
                    : lang('Only an open quote can be changed; "Open again" makes it editable.')) . '</div>'
                : '') . '
            ' . $output_body . '
        </div>
        <div class="col-12 ' . ($editable ? '' : 'xl:col-4 ') . '2xl:col-3 order-2">
            <div class="position-sticky">
            ' . $output_signature . '
            ' . $output_guest_link . '
            ' . erp_quote_answers_panel_html($customer_answers, false) . '
            ' . $output_mail . '
            </div>
        </div>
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
</script>
' .
output_footer();

$liveform->remove_form();
