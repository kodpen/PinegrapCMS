<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - one expense: what it was, its receipt, and what can still be done
 * with it - pay it, attach the receipt, change it or cancel it.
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
include_once('liveform.class.php');
$liveform = new liveform('edit_erp_expense');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_expenses.php';

// The filtered list the expense was opened from (its period above all): the
// back arrow, the breadcrumb and every reload and form of this screen keep it.
$send_to = pg_send_to_url('');
$send_to_query = ($send_to !== '') ? '&send_to=' . urlencode($send_to) : '';
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
$can_cash = defined('USER_MANAGE_ERP_CASH') && USER_MANAGE_ERP_CASH;

$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;

// The id rides in every form's address as well as its body: a receipt over
// post_max_size makes PHP throw the body away, and the screen still knows
// the expense to come back to.
$self_action = h('edit_erp_expense.php?id=' . $id . $send_to_query);
$expense = erp_expense($id);

if ($expense === null) {
    $liveform_list = new liveform('erp_expenses');
    $liveform_list->mark_error('_error', lang('The expense could not be found.'));
    go(pg_send_to_url($list_url));
}

$self = PATH . SOFTWARE_DIRECTORY . '/edit_erp_expense.php?id=' . $id . $send_to_query;

// ------------------------------------------------------------------ actions
if (pg_post_body_discarded()) {
    $liveform->mark_error('_error', h(erp_upload_discarded_message()));
    go($self);
}

if ($_POST) {
    validate_token_field();

    // Every field of the forms is one value. One posted as an array counts as
    // not given: (int) read an array till as till 1 and paid from it,
    // (string) wrote "Array" into the reason with a notice.
    pg_request_single_values(array('erp_action', 'paid_date', 'cash_account_id', 'payment_method', 'reason', 'repeat_end', 'repeat_every', 'repeat_due_days',
        'repeat_pay', 'repeat_till', 'repeat_method'));

    $action = (string) ($_POST['erp_action'] ?? '');

    if ($action === 'pay') {
        if (!$can_cash) {
            $liveform->mark_error('_error', lang('Paying from a till needs the right to the tills.'));
            go($self);
        }

        $paid_date = trim((string) ($_POST['paid_date'] ?? ''));

        if (($paid_date !== '') && (validate_date($paid_date) == false)) {
            $liveform->add_fields_to_session();
            $liveform->mark_error('paid_date', lang('Please enter a valid date.'));
            go($self);
        }

        $result = erp_expense_pay($id, array(
            'cash_account_id' => (int) ($_POST['cash_account_id'] ?? 0),
            'payment_method' => (string) ($_POST['payment_method'] ?? 'cash'),
            'paid_date' => ($paid_date !== '') ? prepare_form_data_for_input($paid_date, 'date') : date('Y-m-d'),
        ), (int) $user['id']);

        if (!$result['success']) {
            // Keep the chosen till, method and date for the next try, and mark
            // the field the refusal is about.
            $liveform->add_fields_to_session();
            $liveform->mark_error(((string) ($result['field'] ?? '') !== '') ? (string) $result['field'] : '_error', h($result['error']));
            go($self);
        }

        log_activity(lang('erp expense was paid'), $_SESSION['sessionusername']);
        $liveform->add_notice(lang('The expense was paid.'));
        go($self);
    }

    if ($action === 'cancel') {
        // A paid expense's cancel writes money back into the till, as the
        // API's cancel does only with the right to the tills.
        if (((string) $expense['status'] === 'paid') && !$can_cash) {
            $liveform->mark_error('_error', lang('Cancelling a paid expense needs the right to the tills.'));
            go($self);
        }

        $result = erp_expense_cancel($id, (string) ($_POST['reason'] ?? ''), (int) $user['id'], $can_cash);

        if (!$result['success']) {
            $liveform->mark_error('reason', h($result['error']));
            go($self);
        }

        log_activity(lang('erp expense was cancelled'), $_SESSION['sessionusername']);
        // The cancel stops a repeat started from this expense; say so now,
        // not a period later when nothing is written.
        if (!empty($result['repeat_stopped'])) {
            $liveform->add_notice(((string) $expense['status'] === 'paid')
                ? lang('The expense was cancelled, its money put back into the till and its repeat stopped.')
                : lang('The expense was cancelled and its repeat stopped.'));
        } else {
            $liveform->add_notice(((string) $expense['status'] === 'paid')
                ? lang('The expense was cancelled and its money put back into the till.')
                : lang('The expense was cancelled.'));
        }
        go($self);
    }

    if (($action === 'repeat') && !$readonly) {
        $repeat_end = trim((string) ($_POST['repeat_end'] ?? ''));

        if (($repeat_end !== '') && (validate_date($repeat_end) == false)) {
            $liveform->add_fields_to_session();
            $liveform->mark_error('repeat_end', lang('Please enter a valid date.'));
            go($self);
        }

        $repeat = erp_expense_recurrence_create($id, array(
            'every_months' => (int) ($_POST['repeat_every'] ?? 1),
            'due_days' => (int) ($_POST['repeat_due_days'] ?? 0),
            'pay' => $can_cash && !empty($_POST['repeat_pay']) && ((string) $expense['status'] === 'paid'),
            'cash_account_id' => (int) $expense['cash_account_id'],
            'payment_method' => (string) $expense['payment_method'],
            'end_date' => ($repeat_end !== '') ? prepare_form_data_for_input($repeat_end, 'date') : '',
        ), (int) $user['id']);

        if (!$repeat['success']) {
            // Keep the period, due days and the paid switch for the next try.
            $liveform->add_fields_to_session();
            $liveform->mark_error(((string) ($repeat['field'] ?? '') !== '') ? (string) $repeat['field'] : '_error', h($repeat['error']));
            go($self);
        }

        log_activity(lang('erp expense repeat was started'), $_SESSION['sessionusername']);
        $liveform->add_notice(lang('The expense repeats from now on.'));
        go($self);
    }

    if (($action === 'stop_repeat') && !$readonly) {
        $recurrence = erp_expense_recurrence_of($expense);

        if (is_array($recurrence) && erp_expense_recurrence_stop((int) $recurrence['id'], (int) $user['id'])) {
            log_activity(lang('erp expense repeat was stopped'), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The expense no longer repeats. The expenses it wrote stay.'));
        }

        go($self);
    }

    // The next ones of a repeat written as paid come out of another till: the
    // way on when the till it named was taken off.
    if (($action === 'repeat_till') && !$readonly) {
        if (!$can_cash) {
            $liveform->mark_error('_error', lang('Paying from a till needs the right to the tills.'));
            go($self);
        }

        $recurrence = erp_expense_recurrence_of($expense);
        $result = is_array($recurrence)
            ? erp_expense_recurrence_set_till((int) $recurrence['id'], (int) ($_POST['repeat_till'] ?? 0), (string) ($_POST['repeat_method'] ?? ''))
            : array('success' => false, 'error' => lang('The repeat could not be found.'));

        if (!$result['success']) {
            $liveform->mark_error('_error', h($result['error']));
            go($self);
        }

        log_activity(lang('erp expense repeat till was changed'), $_SESSION['sessionusername']);
        $liveform->add_notice(lang('The next ones are paid from the chosen till. A date still waiting is written on the next run.'));
        go($self);
    }

    if ((($action === 'attach') || ($action === 'replace')) && !$readonly) {
        $replace = ($action === 'replace');
        $result = erp_expense_attach($id, $_FILES['receipt_file'] ?? null, (int) $user['id'], $replace);

        if (!$result['success']) {
            $liveform->mark_error('receipt_file', h($result['error']));
            go($self);
        }

        if ($result['replaced']) {
            log_activity(lang('erp expense receipt was replaced'), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The new file stands for the receipt now. The earlier one stays with the expense.'));
        } else {
            $liveform->add_notice(lang('The receipt was kept with the expense.'));
        }

        go($self);
    }

    go($self);
}

// ------------------------------------------------------------------ display
$status = (string) $expense['status'];
$statuses = erp_expense_statuses();
$currency = strtoupper((string) $expense['currency']);
$base = erp_base_currency();
$foreign = ($currency !== $base);
$locked = erp_locked((string) $expense['expense_date'])
    || (($status === 'paid') && ((string) $expense['paid_date'] > '0000-00-00') && erp_locked((string) $expense['paid_date']));
$open = ($status !== 'cancelled');
$can_change = !$readonly && $open && !$locked;
// An expense of a closed period can still be paid in an open one: the lock
// is on the payment's date, which erp_expense_pay() checks.
$can_pay = !$readonly && $can_cash && ($status === 'unpaid');
$kept = erp_archive_file('expense', $id);

$money = function ($kurus) use ($currency) {
    return h(erp_money_out_currency((int) $kurus, $currency));
};
$date = function ($value) {
    return ((string) $value > '0000-00-00') ? h(prepare_form_data_for_output((string) $value, 'date', false)) : '<span class="fg-secondary">—</span>';
};

$method_words = array(
    'cash' => lang('Cash'),
    'transfer' => lang('Bank transfer'),
    'card' => lang('Card'),
    'cheque' => lang('Cheque'),
    'other' => lang('Other'),
);

if ($status === 'paid') {
    $output_badge = '<span class="badge theme-success">' . h($statuses['paid']) . '</span>';
} elseif ($status === 'cancelled') {
    $output_badge = '<span class="badge theme-secondary">' . h($statuses['cancelled']) . '</span>';
} else {
    $overdue = ((string) $expense['due_date'] > '0000-00-00') && ((string) $expense['due_date'] < date('Y-m-d'));
    $output_badge = '<span class="badge ' . ($overdue ? 'theme-danger' : 'theme-warning') . '">' . h($statuses['unpaid']) . '</span>'
        . ($overdue ? ' <span class="badge theme-danger">' . lang('Overdue') . '</span>' : '');
}

$output_details = '
    <dl class="row mb-0">
        <dt class="sm:col-4 fg-secondary fw-normal">' . lang('Date') . '</dt><dd class="sm:col-8">' . $date($expense['expense_date']) . '</dd>
        <dt class="sm:col-4 fg-secondary fw-normal">' . lang('Category') . '</dt><dd class="sm:col-8">' . h((string) $expense['category_name'])
            . (((string) $expense['category_code'] !== '') ? ' <span class="fg-secondary font-monospace small">' . h((string) $expense['category_code']) . '</span>' : '') . '</dd>
        <dt class="sm:col-4 fg-secondary fw-normal">' . lang('Supplier') . '</dt><dd class="sm:col-8">' . (((string) $expense['supplier'] !== '') ? h((string) $expense['supplier']) : '<span class="fg-secondary">—</span>')
            . (((string) $expense['supplier_tax_number'] !== '') ? '<div class="small fg-secondary">' . h(erp_tax_id_label()) . ': <span class="font-monospace">' . h((string) $expense['supplier_tax_number']) . '</span></div>' : '') . '</dd>
        <dt class="sm:col-4 fg-secondary fw-normal">' . lang('Receipt number') . '</dt><dd class="sm:col-8 font-monospace">' . (((string) $expense['document_no'] !== '') ? h((string) $expense['document_no']) : '<span class="fg-secondary font-sans-serif">—</span>') . '</dd>
        <dt class="sm:col-4 fg-secondary fw-normal">' . lang('Description') . '</dt><dd class="sm:col-8">' . (((string) $expense['description'] !== '') ? h((string) $expense['description']) : '<span class="fg-secondary">—</span>') . '</dd>
    </dl>';

$output_figures = '
    <table class="table table-sm mb-0">
        <tbody>
            <tr><th scope="row" class="fg-secondary fw-normal">' . lang('Net') . '</th><td class="text-end">' . $money($expense['net_amount']) . '</td></tr>
            <tr><th scope="row" class="fg-secondary fw-normal">' . h(erp_tax_label('tax')) . ' ' . h(erp_percent_text((float) $expense['tax_rate'])) . '</th><td class="text-end">' . $money($expense['tax_amount'])
                . '<div class="small fg-secondary">' . (((int) $expense['tax_deductible'] === 1) ? lang('taken back') : (erp_on_behalf_marked($expense) ? h(lang('not taken back: the customer pays it back')) : lang('not taken back: counts as cost'))) . '</div>'
                . (erp_expense_tax_only($expense) ? '<div class="small fg-secondary">' . h(erp_vat_import_label()) . '</div>' : '') . '</td></tr>
            <tr class="fw-bold"><th scope="row">' . lang('Total') . '</th><td class="text-end">' . $money($expense['total_amount'])
                . (erp_on_behalf_marked($expense) ? '<div class="small fw-normal fg-secondary">' . h(lang('Paid on the customer\'s behalf')) . '</div>' : '') . '</td></tr>
            ' . ($foreign ? '<tr><th scope="row" class="fg-secondary fw-normal">' . h(lang(array('string' => 'In {var:1}', 'vars' => $base))) . '</th><td class="text-end">' . h(erp_money_out((int) $expense['total_base']))
                . '<div class="small fg-secondary">' . h(lang(array('string' => 'at {var:1}', 'vars' => erp_fx_rate_text((float) $expense['exchange_rate'])))) . '</div></td></tr>' : '') . '
        </tbody>
    </table>';

// The active tills that can pay in the expense's currency, for the pay form
// and for the till of a repeat written as paid.
$till_options = function ($selected = 0) use ($currency) {
    $options = '<option value="">' . lang('Choose a till or bank account') . '</option>';
    $count = 0;

    foreach ((array) db_items("SELECT id, name, currency FROM erp_cash_accounts WHERE is_active = 1 ORDER BY sort_order ASC, name ASC") as $till) {
        $till_currency = strtoupper(trim((string) $till['currency']));

        if (erp_fx_enabled() && ($till_currency !== '') && ($till_currency !== $currency)) {
            continue;
        }

        $count++;
        $options .= '<option value="' . (int) $till['id'] . '"' . (((int) $till['id'] === (int) $selected) ? ' selected' : '') . '>'
            . h(erp_till_option_label($till['name'], $till['currency'], erp_base_currency(), erp_fx_enabled())) . '</option>';
    }

    return array($options, $count);
};

// After a refused Pay or Repeat, only the form that was sent reads back
// what was chosen; the other keeps its defaults.
$sent_form = function ($form) use ($liveform) {
    return !$liveform->prefill() && ((string) $liveform->get_field_value('erp_action') === $form);
};

// A date of the sent form that the refusal names is marked. These inputs are
// written by hand, not through the liveform, so nothing else marks them.
$date_invalid = function ($form, $field) use ($liveform, $sent_form) {
    return $sent_form($form) && $liveform->check_field_error($field);
};

$method_options = function ($selected = '') use ($method_words) {
    $options = '';

    foreach ($method_words as $key => $label) {
        $options .= '<option value="' . h($key) . '"' . (((string) $key === (string) $selected) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    return $options;
};

// The payment: how it went, or the form to make it.
if ($status === 'paid') {
    $output_payment = '
        <dl class="row mb-0">
            <dt class="sm:col-4 fg-secondary fw-normal">' . lang('Paid on') . '</dt><dd class="sm:col-8">' . $date($expense['paid_date']) . '</dd>
            <dt class="sm:col-4 fg-secondary fw-normal">' . lang('Paid from') . '</dt><dd class="sm:col-8">'
                . ($can_cash ? '<a href="edit_erp_till.php?id=' . (int) $expense['cash_account_id'] . '">' . h((string) $expense['till_name']) . '</a>' : h((string) $expense['till_name'])) . '</dd>
            <dt class="sm:col-4 fg-secondary fw-normal">' . lang('Payment Method') . '</dt><dd class="sm:col-8">' . h($method_words[(string) $expense['payment_method']] ?? (string) $expense['payment_method']) . '</dd>
        </dl>';
} elseif ($can_pay) {
    // Only the tills kept in the expense's currency can pay it.
    list($pay_till_options, $till_count) = $till_options($sent_form('pay') ? (int) $liveform->get_field_value('cash_account_id') : 0);

    $output_payment = '
        <p class="mb-3">' . (((string) $expense['due_date'] > '0000-00-00') ? h(lang(array('string' => 'To pay by {var:1}.', 'vars' => prepare_form_data_for_output((string) $expense['due_date'], 'date', false)))) : lang('Not paid yet.')) . '</p>
        ' . (($till_count === 0) ? '<div class="alert theme-warning small py-3">' . h(lang(array('string' => 'No active till or bank account is kept in {var:1}, so this expense cannot be paid from one yet.', 'vars' => $currency))) . '</div>' : '') . '
        <form method="post" action="' . $self_action . '" class="row g-3 align-items-end">
            ' . get_token_field() . '
            <input type="hidden" name="id" value="' . $id . '" />
            <input type="hidden" name="erp_action" value="pay" />
            <div class="col-12 md:col-6">
                <label class="form-label small mb-1" for="cash_account_id">' . lang('Paid from') . '</label>
                <select class="form-control form-control-sm" id="cash_account_id" name="cash_account_id" required>' . $pay_till_options . '</select>
            </div>
            <div class="col-12 md:col-6">
                <label class="form-label small mb-1" for="payment_method">' . lang('Payment Method') . '</label>
                <select class="form-control form-control-sm" id="payment_method" name="payment_method">' . $method_options($sent_form('pay') ? (string) $liveform->get_field_value('payment_method') : 'cash') . '</select>
            </div>
            <div class="col-12 md:col-3">
                <label class="form-label small mb-1" for="paid_date">' . lang('Paid on') . '</label>
                <input type="text" class="form-control form-control-sm' . ($date_invalid('pay', 'paid_date') ? ' is-invalid' : '') . '" id="paid_date" name="paid_date" data-pg-date value="' . h($sent_form('pay') ? (string) $liveform->get_field_value('paid_date') : prepare_form_data_for_output(date('Y-m-d'), 'date')) . '" maxlength="10" autocomplete="off" />
            </div>
            <div class="col-12 md:col-auto">
                <button type="submit" class="btn btn-sm btn-solid theme-success w-100"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i>' . lang('Pay') . '</button>
            </div>
        </form>';
} else {
    $output_payment = '<p class="mb-0 fg-secondary">' . (($status === 'cancelled') ? lang('Cancelled; nothing to pay.')
        : ((((string) $expense['due_date'] > '0000-00-00') ? h(lang(array('string' => 'To pay by {var:1}.', 'vars' => prepare_form_data_for_output((string) $expense['due_date'], 'date', false)))) . ' ' : '')
            . (!$can_cash ? lang('Paying from a till needs the right to the tills.') : ''))) . '</p>';
}

// The receipt: shown when kept, the way to keep it otherwise.
if ($kept !== null) {
    $file_url = OUTPUT_PATH . (string) $kept['name'];
    $is_pdf = (strtolower((string) $kept['type']) === 'pdf');
    $output_receipt = $is_pdf
        ? '<a class="pg-button pg-button-sm pg-button-quiet" href="' . h($file_url) . '" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>' . lang('Open the PDF') . '</a>'
        : '<a href="' . h($file_url) . '" target="_blank" rel="noopener"><img src="' . h($file_url) . '" alt="' . h(lang('The receipt')) . '" class="img-fluid rounded-4 border" style="max-height:28rem" /></a>';

    // The files it replaced stay with the expense; listed, not shown.
    $earlier = array();
    foreach (erp_expense_receipts($id) as $file) {
        if ((int) $file['id'] !== (int) $kept['id']) {
            $earlier[] = $file;
        }
    }

    $output_receipt .= '<div class="small fg-secondary mt-3">' . h(lang(array(
        'string' => 'Kept on {var:1}',
        'vars' => prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $kept['timestamp']), 'date and time'),
    ))) . '</div>';

    if (!empty($earlier)) {
        $earlier_rows = '';
        foreach ($earlier as $file) {
            $when = h(prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $file['timestamp']), 'date and time'));
            $who = ((string) ($file['username'] ?? '') !== '') ? ' · ' . h((string) $file['username']) : '';
            $earlier_rows .= '<li>' . ($file['on_disk']
                ? '<a href="' . h(OUTPUT_PATH . (string) $file['name']) . '" target="_blank" rel="noopener">' . $when . '</a>'
                : $when . ' <span class="fg-secondary">(' . lang('not on the disk') . ')</span>')
                . ' <span class="fg-secondary">' . h(strtoupper((string) $file['type'])) . $who . '</span></li>';
        }

        $output_receipt .= '
            <details class="mt-3 small">
                <summary class="fg-secondary">' . h(lang(array('string' => 'Earlier files ({var:1})', 'vars' => count($earlier)))) . '</summary>
                <ul class="mb-0 mt-1 ps-5">' . $earlier_rows . '</ul>
            </details>';
    }

    if (!$readonly) {
        $replace_refusal = erp_expense_receipt_refusal($expense);

        if ($replace_refusal === '') {
            $output_receipt .= '
                <details class="mt-5"' . ($liveform->check_field_error('receipt_file') ? ' open' : '') . '>
                    <summary class="small">' . lang('Replace the file') . '</summary>
                    <form method="post" action="' . $self_action . '" enctype="multipart/form-data" class="mt-3">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $id . '" />
                        <input type="hidden" name="erp_action" value="replace" />
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <input class="form-control form-control-sm w-auto flex-fill min-w-0" type="file" id="receipt_file" name="receipt_file" accept="image/jpeg,image/png,image/webp,application/pdf" required />
                            <button type="submit" class="pg-button pg-button-quiet" data-confirm-content="' . h(lang('Take the new file in place of this one? The earlier file stays with the expense.')) . '"><i class="bi bi-arrow-left-right" aria-hidden="true"></i>' . lang('Replace') . '</button>
                        </div>
                        <div class="form-text">' . lang('For a blurred picture or the wrong page. The earlier file is not deleted; it stays listed with the expense.') . ' ' . h(lang(array('string' => 'Up to {var:1} MB.', 'vars' => erp_upload_mb_text(erp_upload_max_bytes(ERP_EXPENSE_FILE_MAX_BYTES))))) . '</div>
                    </form>
                </details>';
        } elseif ($open) {
            $output_receipt .= '<div class="small fg-secondary mt-3"><i class="bi bi-lock me-1" aria-hidden="true"></i>' . h($replace_refusal) . '</div>';
        }
    }
} elseif (!$readonly && $open) {
    $output_receipt = '
        <form method="post" action="' . $self_action . '" enctype="multipart/form-data">
            ' . get_token_field() . '
            <input type="hidden" name="id" value="' . $id . '" />
            <input type="hidden" name="erp_action" value="attach" />
            <label for="receipt_file" class="form-label">' . lang('A picture or a PDF of the receipt') . '</label>
            <div class="d-flex flex-wrap align-items-center gap-3">
                <input class="form-control form-control-sm w-auto flex-fill min-w-0" type="file" id="receipt_file" name="receipt_file" accept="image/jpeg,image/png,image/webp,application/pdf" required />
                <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-upload" aria-hidden="true"></i>' . lang('Keep') . '</button>
            </div>
            <div class="form-text">' . h(lang(array('string' => 'At most {var:1} MB. On a phone the camera can take it.', 'vars' => erp_upload_mb_text(erp_upload_max_bytes(ERP_EXPENSE_FILE_MAX_BYTES))))) . '</div>
        </form>';
} else {
    $output_receipt = '<p class="fg-secondary mb-0">' . lang('No receipt was kept with this expense.') . '</p>';
}

// Repeating: what this expense repeats as, or the way to make it repeat.
$output_repeat = '';

if (erp_expense_recurring_ready()) {
    $recurrence = erp_expense_recurrence_of($expense);
    $periods = erp_expense_recurring_periods();

    if (is_array($recurrence)) {
        $active = ((string) $recurrence['status'] === 'active');
        $can_restart = !$active && !$readonly && $open;
        $is_source = ((int) $recurrence['source_expense_id'] === $id);

        // The reason is kept as a sentence in the panel's language of that
        // run; the one about the till is worded again for its reader.
        $last_error = (string) $recurrence['last_error'];
        $told_till_off = in_array($last_error, pg_lang_wordings('That till or bank account is not active.'), true);

        if ($told_till_off) {
            $last_error = lang('That till or bank account is not active.');
        }

        // A repeat written as paid can be moved to another till; opened at
        // once while the till it names is taken off, since nothing is
        // written until it moves.
        $output_repeat_till = '';

        if ($active && !$readonly && $can_cash && ((string) $recurrence['pay_mode'] === 'paid')) {
            $not_active = lang('That till or bank account is not active.');
            $till_off = ((int) db_value("SELECT is_active FROM erp_cash_accounts WHERE id = '" . (int) $recurrence['cash_account_id'] . "' LIMIT 1") !== 1);
            list($repeat_till_options) = $till_options((int) $recurrence['cash_account_id']);

            $output_repeat_till = '
                <details class="mb-3"' . ($till_off ? ' open' : '') . '>
                    <summary class="small">' . lang('Change the till') . '</summary>
                    ' . (($till_off && !$told_till_off) ? '<div class="alert theme-warning small py-3 mt-3 mb-0">' . h($not_active) . '</div>' : '') . '
                    <form method="post" action="' . $self_action . '" class="row g-3 align-items-end mt-0">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . $id . '" />
                        <input type="hidden" name="erp_action" value="repeat_till" />
                        <div class="col-12 md:col-6">
                            <label class="form-label small mb-1" for="repeat_till">' . lang('Paid from') . '</label>
                            <select class="form-control form-control-sm" id="repeat_till" name="repeat_till" required>' . $repeat_till_options . '</select>
                        </div>
                        <div class="col-12 md:col-6">
                            <label class="form-label small mb-1" for="repeat_method">' . lang('Payment Method') . '</label>
                            <select class="form-control form-control-sm" id="repeat_method" name="repeat_method">' . $method_options((string) $recurrence['payment_method']) . '</select>
                        </div>
                        <div class="col-6 md:col-3">
                            <button type="submit" class="pg-button pg-button-sm pg-button-quiet w-100"><i class="bi bi-arrow-left-right" aria-hidden="true"></i>' . lang('Change') . '</button>
                        </div>
                        <div class="col-12 form-text mt-0">' . lang('Only the next ones change; the expenses it wrote keep their till.') . '</div>
                    </form>
                </details>';
        }

        $output_repeat = '
            <p class="mb-3">' . h($periods[(int) $recurrence['every_months']] ?? '') . ' · '
                . ($active
                    ? h(lang(array('string' => 'next on {var:1}', 'vars' => prepare_form_data_for_output((string) $recurrence['next_date'], 'date', false))))
                    : '<span class="badge theme-secondary">' . lang('Stopped') . '</span>')
                . ' · ' . h(lang(array('string' => 'written {var:1} time(s)', 'vars' => (int) $recurrence['occurrences']))) . '</p>
            <p class="small fg-secondary mb-3">' . (((string) $recurrence['pay_mode'] === 'paid')
                ? h(lang(array('string' => 'Written as paid from {var:1}.', 'vars' => (string) $recurrence['till_name'])))
                : ((((int) $recurrence['due_days'] > 0) ? h(lang(array('string' => 'Written to pay, due {var:1} days later.', 'vars' => (int) $recurrence['due_days']))) : lang('Written to pay.'))))
                . ((((string) $recurrence['end_date'] !== '0000-00-00')) ? ' ' . h(lang(array('string' => 'Until {var:1}.', 'vars' => prepare_form_data_for_output((string) $recurrence['end_date'], 'date', false)))) : '') . '</p>
            ' . (($last_error !== '') ? '<div class="alert theme-warning small py-3">' . h($last_error) . '</div>' : '') . '
            ' . (!$is_source ? '<p class="small mb-3"><a href="edit_erp_expense.php?id=' . (int) $recurrence['source_expense_id'] . '">' . lang('The expense it started from') . '</a></p>' : '') . '
            ' . $output_repeat_till . '
            ' . (($active && !$readonly) ? '<form method="post" action="' . $self_action . '">
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . $id . '" />
                <input type="hidden" name="erp_action" value="stop_repeat" />
                <button type="submit" class="btn btn-sm btn-outline theme-secondary" data-confirm-content="' . h(lang('Stop repeating this expense?')) . '"><i class="bi bi-stop-circle me-1" aria-hidden="true"></i>' . lang('Stop repeating') . '</button>
            </form>' : '');
    }

    if (erp_expense_tax_only($expense) && (!is_array($recurrence) || !empty($can_restart))) {
        $output_repeat .= '<p class="small fg-secondary mb-0">' . h(erp_expense_tax_only_repeat_refusal()) . '</p>';
    } elseif (!is_array($recurrence) || !empty($can_restart)) {
        // Started again, the repeat goes on from where it stopped, at the
        // period it had unless another is chosen.
        $repeat_every = is_array($recurrence) ? (int) $recurrence['every_months'] : 1;
        $repeat_due_days = '';
        $repeat_pay = false;

        if ($sent_form('repeat')) {
            // Only a period the list offers; it also dates the restart note.
            if (isset($periods[(int) $liveform->get_field_value('repeat_every')])) {
                $repeat_every = (int) $liveform->get_field_value('repeat_every');
            }

            $repeat_due_days = (string) $liveform->get_field_value('repeat_due_days');
            $repeat_pay = ((string) $liveform->get_field_value('repeat_pay') !== '');
        }
        $repeat_note = lang('The next one is written on the same day of the month, with this amount and tax.');

        if (is_array($recurrence)) {
            $repeat_from = erp_expense_recurring_first_date((string) $expense['expense_date'], $repeat_every,
                (int) $recurrence['day_of_month'], erp_expense_recurrence_resume_date($recurrence), date('Y-m-d'));
            $repeat_note = h(lang(array(
                'string' => 'Started again, it goes on from {var:1}: the dates it wrote and those that passed while it was stopped are not written.',
                'vars' => prepare_form_data_for_output($repeat_from, 'date', false),
            )));
        }

        $period_options = '';
        foreach ($periods as $months => $label) {
            $period_options .= '<option value="' . (int) $months . '"' . (((int) $months === $repeat_every) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        $output_repeat .= (($output_repeat !== '') ? '<hr />' : '') . '
            <form method="post" action="' . $self_action . '" class="row g-3 align-items-end">
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . $id . '" />
                <input type="hidden" name="erp_action" value="repeat" />
                <div class="col-12 md:col-6">
                    <label class="form-label small mb-1" for="repeat_every">' . lang('How often') . '</label>
                    <select class="form-control form-control-sm" id="repeat_every" name="repeat_every">' . $period_options . '</select>
                </div>
                <div class="col-12 md:col-3">
                    <label class="form-label small mb-1" for="repeat_due_days">' . lang('Due after (days)') . '</label>
                    <input type="number" class="form-control form-control-sm" id="repeat_due_days" name="repeat_due_days" value="' . h($repeat_due_days) . '" min="0" max="365" placeholder="0" />
                </div>
                <div class="col-12 md:col-3">
                    <label class="form-label small mb-1" for="repeat_end">' . lang('Until (optional)') . '</label>
                    <input type="text" class="form-control form-control-sm' . ($date_invalid('repeat', 'repeat_end') ? ' is-invalid' : '') . '" id="repeat_end" name="repeat_end" data-pg-date value="' . h($sent_form('repeat') ? (string) $liveform->get_field_value('repeat_end') : '') . '" maxlength="10" autocomplete="off" />
                </div>
                <div class="col-12 md:col-auto">
                    <button type="submit" class="pg-button pg-button-sm pg-button-quiet w-100"><i class="bi bi-arrow-repeat" aria-hidden="true"></i>' . lang('Make it repeat') . '</button>
                </div>
                ' . (($can_cash && ($status === 'paid')) ? '<div class="col-12">
                    <div class="form-field">
                        <div class="switch"><input class="" type="checkbox" id="repeat_pay" name="repeat_pay" value="1"' . ($repeat_pay ? ' checked' : '') . ' /></div>
                        <label class="small" for="repeat_pay">' . h(lang(array('string' => 'Write the next ones as paid from {var:1}', 'vars' => (string) $expense['till_name']))) . '</label>
                    </div>
                </div>' : '') . '
                <div class="col-12 form-text mt-0">' . $repeat_note . '</div>
            </form>';
    }
}

$output_cancel = '';

if ($can_change && ($status === 'paid') && !$can_cash) {
    $output_cancel = '
        <p class="small fg-secondary mb-7">' . lang('Cancelling a paid expense needs the right to the tills.') . '</p>';
} elseif ($can_change) {
    // The confirm says when the cancel stops the repeat started from this
    // expense too.
    $cancel_confirm = function_exists('erp_expense_recurrences_stopped_by_cancel') && erp_expense_recurrences_stopped_by_cancel($id)
        ? lang('Cancel this expense? It repeats, so its repeat stops too; the expenses it wrote stay.')
        : lang('Cancel this expense?');
    $output_cancel = '
        <div class="card mb-7 border-subtle-danger">
            <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Cancel the expense') . '</h2>
            <div class="card-body">
                <p class="small fg-secondary">' . (($status === 'paid')
                    ? lang('The expense stays on the list, struck through; its money goes back into the till with a movement dated today.')
                    : lang('The expense stays on the list, struck through, and counts for nothing.')) . '</p>
                <form method="post" action="' . $self_action . '" class="d-flex flex-wrap gap-3">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . $id . '" />
                    <input type="hidden" name="erp_action" value="cancel" />
                    <input type="text" class="form-control form-control-sm flex-grow-1" style="min-width:14rem" name="reason" maxlength="255" placeholder="' . h(lang('Why')) . '" aria-label="' . h(lang('Reason')) . '" required />
                    <button type="submit" class="btn btn-sm btn-outline theme-danger" data-confirm-cancels data-confirm-content="' . h($cancel_confirm) . '"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . lang('Cancel the expense') . '</button>
                </form>
            </div>
        </div>';
}

$output_cancelled = '';

if ($status === 'cancelled') {
    $output_cancelled = '
        <div class="alert theme-secondary my-7">' . h(lang(array(
            'string' => 'Cancelled on {var:1}: {var:2}',
            'vars' => array(prepare_form_data_for_output(date('Y-m-d', (int) $expense['cancelled_at']), 'date', false), (string) $expense['cancel_reason']),
        ))) . '</div>';
}

// Wide edit layout: the details and every form (pay, receipt, repeat,
// cancel) in the form column, the status and the amounts in a sticky status
// column written after it. No sticky save bar: each card carries its own
// form and button, and the screen has no single primary save.
$heading = ((string) $expense['supplier'] !== '') ? (string) $expense['supplier'] : lang(array('string' => 'Expense #{var:1}', 'vars' => $id));

echo
pg_page_shell([
    'title' => lang(array('string' => 'Expense #{var:1}', 'vars' => $id)),
    'extra classes' => 'erp erp_expenses pg-measure-edit',
    'icon' => 'erp',
    'heading' => h($heading),
    'heading_description' => h((string) $expense['category_name']) . ' · ' . h(prepare_form_data_for_output((string) $expense['expense_date'], 'date', false)),
    'cancel' => array('enable' => 'true', 'url' => pg_send_to_url('erp_expenses.php')),
    'breadcrumb' => array(
        array('label' => lang('Expenses'), 'url' => pg_send_to_list_url($list_url)),
        array('label' => lang(array('string' => 'Expense #{var:1}', 'vars' => $id))),
    ),
]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                ' . ($can_change ? '<a class="pg-button pg-button-fill" href="add_erp_expense.php?id=' . $id . h($send_to_query) . '"><i class="bi bi-pencil" aria-hidden="true"></i>' . lang('Change') . '</a>' : '') . '
                ' . (!$readonly ? '<a class="btn btn-sm btn-outline theme-secondary" href="add_erp_expense.php"><i class="bi bi-plus-circle me-1" aria-hidden="true"></i>' . lang('New expense') . '</a>' : '') . '
            </nav>

            ' . (($locked && $open) ? '<div class="alert theme-warning my-5"><i class="bi bi-lock me-1" aria-hidden="true"></i>' . h(($status === 'unpaid')
                ? lang(array('string' => 'The books are locked up to {var:1}: this expense can no longer be changed or cancelled. It can still be paid, with a date after the lock.', 'vars' => prepare_form_data_for_output(erp_lock_date(), 'date', false)))
                : (erp_lock_refusal((string) $expense['expense_date']) ?: erp_lock_refusal((string) $expense['paid_date']))) . '</div>' : '') . '
            ' . $output_cancelled . '

            <div class="row g-7 my-1">
                <div class="col-12 lg:col-8 2xl:col-9 order-1">
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('The expense') . '</h2>
                        <div class="card-body">' . $output_details . '</div>
                    </div>
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Payment') . '</h2>
                        <div class="card-body">' . $output_payment . '</div>
                    </div>
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('The receipt') . '</h2>
                        <div class="card-body">' . $output_receipt . '</div>
                    </div>
                    ' . (($output_repeat !== '') ? '<div class="card mb-7" id="erp-recurring">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Repeat') . '</h2>
                        <div class="card-body">' . $output_repeat . '</div>
                    </div>' : '') . '
                    ' . $output_cancel . '
                </div>
                <div class="col-12 lg:col-4 2xl:col-3 order-2">
                    <div class="position-sticky" style="top:3.3rem;">
                        <div class="card mb-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Amount and tax') . '</h2>
                            <div class="card-body">
                                <div class="mb-3">' . $output_badge . '</div>
                                ' . $output_figures . '
                            </div>
                            <div class="card-footer bg-reset border-0 small fg-secondary">' . h(lang(array(
                                'string' => 'Recorded by {var:1} on {var:2}.',
                                'vars' => array(((string) $expense['created_by_name'] !== '') ? (string) $expense['created_by_name'] : '-', prepare_form_data_for_output(date('Y-m-d H:i:s', (int) $expense['created_at']), 'date and time')),
                            ))) . '</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
' . get_date_picker_format() . pg_fields_script() . '
' .
output_footer();

$liveform->remove_form();
