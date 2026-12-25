<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - one cheque or promissory note: what it is, the movements it made, and
 * its next step - to the bank, collected, passed on, bounced, or paid. The
 * work lives in includes/erp/cheques.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user, 'cash')) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_cheque');

$cheque_id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$cheque = erp_cheque($cheque_id);

if ($cheque === null) {
    output_error(lang('The cheque or note could not be found.') . ' <a href="erp_cheques.php">' . lang('Cheques and notes') . '</a>');
    exit();
}

// The filtered list the cheque was opened from: the back arrow, the
// breadcrumb and every reload and form of this screen keep it.
$send_to = pg_send_to_url('');
$send_to_query = ($send_to !== '') ? '&send_to=' . urlencode($send_to) : '';
$self_action = h('erp_cheque.php' . (($send_to !== '') ? '?send_to=' . urlencode($send_to) : ''));

$self = PATH . SOFTWARE_DIRECTORY . '/erp_cheque.php?id=' . $cheque_id . $send_to_query;
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

if ($_POST) {
    validate_token_field();

    // Every field of the forms is one value. One posted as an array counts as
    // not given: (int) read an array bank or account as record 1 and moved
    // the cheque there, (string) read the step and the reason as "Array".
    pg_request_single_values(array('step', 'date', 'bank_till_id', 'account_id', 'reason'));

    $step = (string) ($_POST['step'] ?? '');
    $date = erp_cheque_typed_step_date((string) ($_POST['date'] ?? ''));

    $done = erp_cheque_step($cheque_id, $step, array(
        'date' => $date,
        'bank_till_id' => (int) ($_POST['bank_till_id'] ?? 0),
        'account_id' => (int) ($_POST['account_id'] ?? 0),
        'reason' => (string) ($_POST['reason'] ?? ''),
    ), (int) $user['id']);

    if (!$done['success']) {
        $liveform->mark_error('_error', h($done['error']));
        go($self);
    }

    $step_labels = array('deposit' => lang('At the bank'), 'collect' => lang('Collected'), 'endorse' => lang('Passed on'), 'bounce' => lang('Bounced'), 'pay' => lang('Paid'));
    log_activity(lang(array('string' => 'erp cheque or note (#{var:1}) was marked {var:2}', 'vars' => array($cheque_id, $step_labels[$step] ?? $step))), $_SESSION['sessionusername']);
    $liveform->add_notice(h(erp_cheque_step_note($step, count($done['reopened'] ?? array()))));
    go($self);
}

$statuses = erp_cheque_statuses();
$kinds = erp_cheque_kinds();
$status = (string) $cheque['status'];
$state = $statuses[$status] ?? array($status, 'secondary');
$received = ((string) $cheque['direction'] === 'received');
$name = trim(($kinds[(string) $cheque['kind']] ?? '') . ' ' . (string) $cheque['serial_no']);

$tills = '';
$till_count = 0;
foreach ((array) db_items("SELECT id, name, currency, kind FROM erp_cash_accounts WHERE " . erp_cheque_bank_till_choices_where($cheque) . " ORDER BY (kind = 'bank') DESC, sort_order ASC, id ASC") as $till) {
    $tills .= '<option value="' . (int) $till['id'] . '"' . (((int) $till['id'] === (int) $cheque['bank_till_id']) ? ' selected' : '') . '>' . h(erp_till_option_label($till['name'], $till['currency'], erp_base_currency(), true)) . '</option>';
    $till_count++;
}

$accounts = '';
foreach (erp_account_list_labels(erp_accounts(array('status' => 'active'))) as $listed_id => $listed_label) {
    if ($listed_id !== (int) $cheque['account_id']) {
        $accounts .= '<option value="' . $listed_id . '">' . h($listed_label) . '</option>';
    }
}

$step_form = function ($step, $title, $button, $class, $fields, $note) use ($cheque_id, $self_action) {
    return '
        <form method="post" action="' . $self_action . '" class="card my-7">
            ' . get_token_field() . '
            <input type="hidden" name="id" value="' . $cheque_id . '" />
            <input type="hidden" name="step" value="' . $step . '" />
            <h2 class="card-header bg-reset border-0 pg-title-section">' . $title . '</h2>
            <div class="card-body pt-0">
                ' . (($note !== '') ? '<p class="fg-secondary mb-4">' . $note . '</p>' : '') . '
                <div class="row g-3 align-items-start">
                ' . $fields . '
                <div class="col-12 md:col-auto md:ms-auto"><div class="form-label small d-none md:d-block" aria-hidden="true">&nbsp;</div><button type="submit" class="btn btn-sm ' . $class . ' w-100">' . $button . '</button></div>
                </div>
            </div>
        </form>';
};

// Each step form has its own fields, so every id carries the step. The date
// box people type in is drawn by pg_fields.js next to the hidden input and
// takes its aria-label, the only name it can have.
$date_field = function ($step) use ($cheque) {
    return '<div class="col-12 md:col-3"><label class="form-label small" for="erp_' . $step . '_date">' . lang('Date') . '</label><input type="date" data-pg-date class="form-control form-control-sm" id="erp_' . $step . '_date" name="date" aria-label="' . h(lang('Date')) . '" value="' . h(max(date('Y-m-d'), (string) $cheque['doc_date'])) . '" min="' . h((string) $cheque['doc_date']) . '" /></div>';
};
$bank_field = function ($step) use ($tills, $till_count) {
    return '<div class="col-12 md:col-6"><label class="form-label small" for="erp_' . $step . '_bank_till_id">' . lang('Bank account') . '</label><select class="form-control form-control-sm" id="erp_' . $step . '_bank_till_id" name="bank_till_id">' . $tills . '</select>' . erp_no_till_hint($till_count, 'cheque') . '</div>';
};

$output_steps = '';
if (!$readonly) {
    if ($received && ($status === 'portfolio')) {
        $output_steps .= $step_form('deposit', lang('Handed to the bank for collection'), lang('Hand to the bank'), 'btn-outline theme-info', $bank_field('deposit'), lang('Only its place changes; the money moves when the bank collects it.'));
    }
    if ($received && in_array($status, array('portfolio', 'deposited'), true)) {
        $output_steps .= $step_form('collect', lang('Collected'), lang('Mark as collected'), 'btn-solid theme-success', $date_field('collect') . $bank_field('collect'), lang('The amount moves from the portfolio to the bank account.'));
        $output_steps .= $step_form('bounce', lang('Bounced'), lang('Mark as bounced'), 'btn-outline theme-danger', $date_field('bounce') . '<div class="col-12 md:col-6"><label class="form-label small" for="erp_bounce_reason">' . lang('Reason') . '</label><input type="text" class="form-control form-control-sm" id="erp_bounce_reason" name="reason" maxlength="150" aria-describedby="erp_bounce_reason_help" /><div class="form-text" id="erp_bounce_reason_help">' . lang('The reason is for the books and is not shown to the customer or supplier.') . '</div></div>', lang('The amount leaves the portfolio and goes back on the customer\'s account: they owe it again.'));
    }
    if ($received && ($status === 'portfolio')) {
        $output_steps .= $step_form('endorse', lang('Passed on to a supplier'), lang('Pass on'), 'btn-outline theme-secondary', $date_field('endorse') . '<div class="col-12 md:col-6"><label class="form-label small" for="erp_endorse_account_id">' . lang('Account') . '</label><select class="form-control form-control-sm" data-pg-combobox id="erp_endorse_account_id" name="account_id"><option value="">' . lang('Choose an account') . '</option>' . $accounts . '</select>' . erp_account_quick_link('#erp_endorse_account_id', 'supplier') . '</div>', lang('A payment to that account out of the portfolio: what the store owes it comes down.'));
        $output_steps .= erp_account_quick_modal();
    }
    if (!$received && ($status === 'given')) {
        $output_steps .= $step_form('pay', lang('Paid by the bank'), lang('Mark as paid'), 'btn-solid theme-success', $date_field('pay') . $bank_field('pay'), lang('The amount moves from the bank account to the till the given ones are kept in.'));
    }
}

$movements = '';
foreach (array('open_cash_id', 'close_cash_id') as $column) {
    if ((int) $cheque[$column] > 0) {
        $move = db_item("SELECT t.id, t.cash_account_id, t.doc_date, t.doc_type, t.direction, t.amount, t.currency, t.description, c.name AS till_name
            FROM erp_cash_transactions t LEFT JOIN erp_cash_accounts c ON c.id = t.cash_account_id
            WHERE t.id = '" . (int) $cheque[$column] . "' LIMIT 1");
        if (is_array($move)) {
            $link = in_array((string) $move['doc_type'], array('collection', 'payment'), true) ? 'erp_receipt.php?id=' . (int) $move['id'] : 'edit_erp_till.php?id=' . (int) $move['cash_account_id'];
            $movements .= '<tr><td class="text-nowrap">' . h(prepare_form_data_for_output((string) $move['doc_date'], 'date')) . '</td><td class="text-break"><a class="pg-link-body-emphasis" href="' . h($link) . '">' . h((string) $move['description']) . '</a></td><td>' . h((string) $move['till_name']) . '</td>'
                . '<td class="text-end text-nowrap ' . (((string) $move['direction'] === 'in') ? 'fg-success' : 'fg-danger') . '">' . (((string) $move['direction'] === 'in') ? '+' : '−') . h(erp_money_out_currency((int) $move['amount'], (string) $move['currency'])) . '</td></tr>';
        }
    }
}

// A cheque bounced before the bounce took the allocations off its receipt
// still closes those invoices; Remove on the receipt's screen opens them.
$left = erp_cheque_bounced_allocations($cheque);
$output_left = '';

if (!empty($left)) {
    $output_left = '
            <div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 my-7">
                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                <span class="flex-grow-1">' . h(lang(array(
                    'string' => 'Its receipt is still allocated to {var:1}: those invoices read as paid by money that never came. Remove the allocations on the receipt\'s screen.',
                    'vars' => implode(', ', array_map(function ($row) {
                        return (string) $row['full_number'];
                    }, $left)),
                ))) . '</span>
                <a class="btn btn-sm btn-outline theme-primary" href="erp_receipt.php?id=' . (int) $cheque['open_cash_id'] . '"><i class="bi bi-arrow-right me-1" aria-hidden="true"></i>' . lang('Open the receipt') . '</a>
            </div>';
}

// One fact of the status column: two side by side on a phone and a tablet,
// one per line beside the form column.
$fact = function ($label, $value) {
    return ((string) $value !== '') ? '<div class="col-6 sm:col-4 lg:col-12 my-3"><div class="form-label fg-secondary">' . $label . '</div><div class="text-break">' . h((string) $value) . '</div></div>' : '';
};

// A closed cheque has no step left; the form column says so rather than
// standing empty when it has no movement either.
if (($output_steps === '') && !$readonly) {
    $output_steps = '
            <div class="card my-7">
                <div class="card-body fg-secondary">' . lang('The cheque is closed: no step is left.') . '</div>
            </div>';
}

echo
pg_page_shell([
    'title' => ($name !== '') ? h($name) : lang('Cheques and notes'),
    'extra classes' => 'erp erp_cash pg-measure-edit',
    'icon' => 'erp',
    'heading' => h($name) . ' <span class="badge theme-' . h($state[1]) . ' ms-1 align-middle fs-md">' . h($state[0]) . '</span>',
    'heading_description' => (string) $cheque['account_title'] . ' · ' . erp_money_out_currency((int) $cheque['amount'], (string) $cheque['currency']) . ' · ' . lang(array('string' => 'due {var:1}', 'vars' => prepare_form_data_for_output((string) $cheque['due_date'], 'date', false))),
    'cancel' => array('enable' => 'true', 'url' => pg_send_to_url('erp_cheques.php')),
    'breadcrumb' => array(
        array('label' => lang('Cheques and notes'), 'url' => pg_send_to_list_url(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cheques.php')),
        array('label' => ($name !== '') ? $name : ('#' . $cheque_id)),
    ),
]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
            ' . $output_left . '
        </div>

        <!--
            The form column: the steps the cheque can take next, then the cash
            movements it made. Each step is its own form with its own button,
            so there is no shared save bar.
        -->
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            ' . $output_steps . '

            ' . (($movements !== '') ? '<div class="card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Movements') . '</h2>
                <div class="card-body p-0 table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr class="fg-secondary"><th class="fw-normal">' . lang('Date') . '</th><th class="fw-normal">' . lang('Description') . '</th><th class="fw-normal">' . lang('Till') . '</th><th class="fw-normal text-end">' . lang('Amount') . '</th></tr></thead><tbody>' . $movements . '</tbody></table></div>
            </div>' : '') . '
        </div>

        <!--
            What is read, not filled. Sticky under the fixed header, and after
            the form column in source order so a phone shows it below the steps.
        -->
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                <div class="card my-7">
                    <div class="card-body">
                        <div class="row">
                            <div class="col-6 sm:col-4 lg:col-12 my-3">
                                <div class="form-label fg-secondary">' . lang('Status') . '</div>
                                <div><span class="badge theme-' . h($state[1]) . '">' . h($state[0]) . '</span></div>
                            </div>
                            <div class="col-6 sm:col-4 lg:col-12 my-3">
                                <div class="form-label fg-secondary">' . lang('Amount') . '</div>
                                <div class="h4 mb-0">' . h(erp_money_out_currency((int) $cheque['amount'], (string) $cheque['currency'])) . '</div>
                            </div>
                            ' . $fact(lang('Due Date'), prepare_form_data_for_output((string) $cheque['due_date'], 'date', false)) . '
                            ' . $fact(lang('Direction'), $received ? lang('Taken from a customer') : lang('Given to a supplier')) . '
                            ' . $fact(lang('Account'), (string) $cheque['account_title']) . '
                            ' . $fact(lang('Date'), prepare_form_data_for_output((string) $cheque['doc_date'], 'date', false)) . '
                            ' . $fact(lang('Bank'), (string) $cheque['bank_name']) . '
                            ' . $fact(lang('Branch'), (string) $cheque['branch']) . '
                            ' . $fact(lang('Drawn by'), (string) $cheque['drawer']) . '
                            ' . $fact(lang('Kept in'), (string) $cheque['portfolio_name']) . '
                            ' . $fact(lang('Bank account'), (string) $cheque['bank_till_name']) . '
                            ' . $fact(lang('Passed on to'), (string) $cheque['endorsed_title']) . '
                            ' . $fact(lang('Notes'), (string) $cheque['notes']) . '
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>
' . get_date_picker_format() . pg_fields_script() .
output_footer();

$liveform->remove_form();
