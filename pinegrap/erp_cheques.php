<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - cheques and promissory notes: the ones taken from customers and the
 * ones given to suppliers, soonest due first, and a form for a new one. The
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_cheques');

$ready = erp_cheques_ready();
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
$self = PATH . SOFTWARE_DIRECTORY . '/erp_cheques.php';

if ($_POST) {
    validate_token_field();
    pg_form_saved_once_open('erp_cheques');

    // Every field of the form is one value. One posted as an array counts as
    // not given: (int) read an array account or till as record 1 and booked
    // the cheque there, (string) wrote "Array" into the serial and the bank.
    pg_request_single_values(array('direction', 'kind', 'account_id', 'amount', 'doc_date', 'due_date', 'serial_no', 'bank_name', 'branch', 'drawer', 'till_id', 'notes'));

    $liveform->add_fields_to_session();

    $date_in = function ($field) use ($liveform) {
        $typed = trim((string) $liveform->get_field_value($field));
        return (($typed !== '') && validate_date($typed)) ? prepare_form_data_for_input($typed, 'date') : '';
    };

    if (($refusal = pg_money_fraction_refusal(lang('Amount'), erp_kurus($liveform->get_field_value('amount')), erp_base_currency(), null, $liveform->get_field_value('amount'))) !== '') {
        $liveform->mark_error('amount', h($refusal));
        go($self . '#erp_cheque_new');
    }

    $created = erp_cheque_create(array(
        'direction' => (string) $liveform->get_field_value('direction'),
        'kind' => (string) $liveform->get_field_value('kind'),
        'account_id' => (int) $liveform->get_field_value('account_id'),
        'amount' => erp_kurus($liveform->get_field_value('amount')),
        'doc_date' => $date_in('doc_date'),
        'due_date' => $date_in('due_date'),
        'serial_no' => (string) $liveform->get_field_value('serial_no'),
        'bank_name' => (string) $liveform->get_field_value('bank_name'),
        'branch' => (string) $liveform->get_field_value('branch'),
        'drawer' => (string) $liveform->get_field_value('drawer'),
        'till_id' => (int) $liveform->get_field_value('till_id'),
        'notes' => (string) $liveform->get_field_value('notes'),
    ), (int) $user['id']);

    if (!$created['success']) {
        $liveform->mark_error($created['field'], h($created['error']));
        go($self . '#erp_cheque_new');
    }

    log_activity(lang(array('string' => 'erp cheque or note (#{var:1}) was recorded', 'vars' => $created['id'])), $_SESSION['sessionusername']);
    $liveform->remove_form();
    $liveform_cheque = new liveform('erp_cheque');
    $liveform_cheque->add_notice(h(lang('Recorded, with its movement in the till and on the account.')));
    pg_form_saved_once_remember('erp_cheques', PATH . SOFTWARE_DIRECTORY . '/erp_cheque.php?id=' . (int) $created['id'], 'erp_cheque');
    go(PATH . SOFTWARE_DIRECTORY . '/erp_cheque.php?id=' . (int) $created['id']);
}

if (!$ready) {
    $liveform->mark_error('', lang('Cheques and notes come with the software update; run the update to use them.'));
}

// Each filter is one value; one sent as an array (?status[]=x) counts as not
// given: it wrote "Array to string conversion" into the log.
$direction = in_array($_GET['direction'] ?? '', array('received', 'given'), true) ? (string) $_GET['direction'] : '';
$statuses = erp_cheque_statuses();
// An unknown status falls back to Open, so the filter shown is the one the list uses.
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'open';
if (($status !== 'all') && !isset($statuses[$status])) {
    $status = 'open';
}
$search = mb_substr(trim(is_string($_GET['search'] ?? null) ? $_GET['search'] : ''), 0, 100);
$kinds = erp_cheque_kinds();
$totals = erp_cheque_totals();
$today = date('Y-m-d');

// The list draws the first 500 of what the filters match; one more is asked
// for to know it was cut, and only then are the others counted.
$list_limit = 500;
$list_filters = array('direction' => $direction, 'status' => $status, 'search' => $search);
$cheques = erp_cheque_rows($list_filters + array('limit' => $list_limit + 1));
$output_cut_note = '';

if (count($cheques) > $list_limit) {
    $cheques = array_slice($cheques, 0, $list_limit);
    $output_cut_note = '<div class="form-text px-5 pb-5">' . h(lang(array('string' => '{var:1} of the {var:2} matching cheques and notes are shown: the open ones first, then the latest. Pick a status or search to see the others.', 'vars' => array(pg_format_number($list_limit, 0), pg_format_number(erp_cheque_count($list_filters), 0))))) . '</div>';
}

$output_rows = '';
foreach ($cheques as $row) {
    $state = $statuses[(string) $row['status']] ?? array((string) $row['status'], 'secondary');
    $open = in_array((string) $row['status'], array('portfolio', 'deposited', 'given'), true);
    $late = $open && ((string) $row['due_date'] < $today);

    $output_rows .= '
        <tr>
            <td class="text-nowrap" data-sort="' . h(str_replace('-', '', (string) $row['due_date'])) . '"><a class="pg-link-body-emphasis fw-semibold" href="erp_cheque.php?id=' . (int) $row['id'] . h('&send_to=' . urlencode(REQUEST_URL)) . '">' . h(prepare_form_data_for_output((string) $row['due_date'], 'date')) . '</a>'
                . ($late ? ' ' . pg_pill(lang('Overdue'), 'danger') : '') . '</td>
            <td>' . h($kinds[(string) $row['kind']] ?? '') . '<div class="small fg-secondary">' . ((string) $row['direction'] === 'received' ? lang('Received') : lang('Given out')) . '</div></td>
            <td class="text-break pg-cell-wrap erp-cheque-cell-account">' . h((string) $row['account_title']) . (((string) $row['drawer'] !== '') ? '<div class="small fg-secondary text-break">' . h((string) $row['drawer']) . '</div>' : '') . '</td>
            <td class="small text-break pg-cell-wrap">' . h(trim((string) $row['bank_name'] . ' ' . (string) $row['serial_no'])) . '</td>
            <td class="text-end text-nowrap" data-sort="' . (int) $row['amount_base'] . '">' . h(erp_money_out_currency((int) $row['amount'], (string) $row['currency'])) . '</td>
            <td>' . pg_pill($state[0], $state[1]) . '</td>
        </tr>';
}

if ($output_rows === '') {
    $output_rows = pg_table_empty_row(6, lang('No cheque or note here.'));
}

// The two filters: each keeps the other and the search, as the search form keeps both.
$status_options = array('open' => lang('Open'), 'all' => lang('All'));
foreach ($statuses as $value => $label) {
    $status_options[$value] = $label[0];
}
$output_status_filter = pg_filter_select('status', $status_options, $status, array('label' => lang('Status'), 'icon' => 'funnel', 'action' => 'erp_cheques.php', 'keep' => array('direction', 'search')));
$output_direction_filter = pg_filter_select('direction', array('' => lang('Both ways'), 'received' => lang('Received'), 'given' => lang('Given out')), $direction,
    array('label' => lang('Direction'), 'icon' => 'arrow-left-right', 'action' => 'erp_cheques.php', 'keep' => array('status', 'search')));

$tills = array(lang('Choose a till or bank account') => '');
foreach ((array) db_items("SELECT id, name, currency FROM erp_cash_accounts WHERE is_active = 1 ORDER BY sort_order ASC, id ASC") as $till) {
    $tills[h(erp_till_option_label($till['name'], $till['currency'], erp_base_currency(), true))] = (string) (int) $till['id'];
}

if (!$liveform->field_in_session('doc_date')) {
    $liveform->assign_field_value('doc_date', prepare_form_data_for_output($today, 'date'));
    $liveform->assign_field_value('direction', 'received');
    $liveform->assign_field_value('kind', 'cheque');
}

$output_new = (!$ready || $readonly) ? '' : '
            <form method="post" action="erp_cheques.php" class="card pg-card my-7" id="erp_cheque_new" autocomplete="off">
                ' . get_token_field() . pg_form_saved_once_field() . '
                <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('New cheque or note') . '</h2>
                <div class="card-body">
                    <div class="row g-3">
                    <div class="col-12 md:col-6">
                        <label class="form-label" for="direction">' . lang('Direction') . '</label>
                        ' . $liveform->output_field(array('type' => 'select', 'id' => 'direction', 'name' => 'direction', 'class' => 'form-control', 'options' => array(lang('Taken from a customer') => 'received', lang('Given to a supplier') => 'given'))) . '
                    </div>
                    <div class="col-12 md:col-6">
                        <label class="form-label" for="kind">' . lang('Type') . '</label>
                        ' . $liveform->output_field(array('type' => 'select', 'id' => 'kind', 'name' => 'kind', 'class' => 'form-control', 'options' => array($kinds['cheque'] => 'cheque', $kinds['note'] => 'note'))) . '
                    </div>
                    <div class="col-12 md:col-6">
                        <label class="form-label" for="account_id_search">' . lang('Account') . '</label>
                        ' . pg_picker_erp_account_field($liveform->get_field_value('account_id'), $liveform->check_field_error('account_id'), true) . '
                        ' . erp_account_quick_link('#account_id', 'auto') . pg_picker_script() . '
                    </div>
                    <div class="col-6 md:col-3">
                        <label class="form-label" for="amount">' . lang('Amount') . '</label>
                        ' . $liveform->output_field(array('type' => 'text', 'id' => 'amount', 'name' => 'amount', 'class' => 'form-control text-end', 'inputmode' => 'decimal', 'maxlength' => (string) erp_amount_box_width(), 'required' => 'required')) . '
                    </div>
                    <div class="col-6 md:col-3">
                        <label class="form-label" for="doc_date">' . lang('Date') . '</label>
                        ' . $liveform->output_field(array('type' => 'text', 'id' => 'doc_date', 'data-pg-date' => '', 'name' => 'doc_date', 'class' => 'form-control', 'maxlength' => '10', 'required' => 'required')) . '
                    </div>
                    <div class="col-6 md:col-3">
                        <label class="form-label" for="due_date">' . lang('Due Date') . '</label>
                        ' . $liveform->output_field(array('type' => 'text', 'id' => 'due_date', 'data-pg-date' => '', 'name' => 'due_date', 'class' => 'form-control', 'maxlength' => '10', 'required' => 'required')) . '
                        ' . get_date_picker_format() . pg_fields_script() . '                    </div>
                    <div class="col-12 md:col-4">
                        <label class="form-label" for="serial_no">' . lang('Serial number') . '</label>
                        ' . $liveform->output_field(array('type' => 'text', 'id' => 'serial_no', 'name' => 'serial_no', 'class' => 'form-control', 'maxlength' => '40')) . '
                    </div>
                    <div class="col-12 md:col-6">
                        <label class="form-label" for="bank_name">' . lang('Bank') . '</label>
                        ' . $liveform->output_field(array('type' => 'text', 'id' => 'bank_name', 'name' => 'bank_name', 'class' => 'form-control', 'maxlength' => '100')) . '
                    </div>
                    <div class="col-12 md:col-6">
                        <label class="form-label" for="branch">' . lang('Branch') . '</label>
                        ' . $liveform->output_field(array('type' => 'text', 'id' => 'branch', 'name' => 'branch', 'class' => 'form-control', 'maxlength' => '100')) . '
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="drawer">' . lang('Drawn by') . '</label>
                        ' . $liveform->output_field(array('type' => 'text', 'id' => 'drawer', 'name' => 'drawer', 'class' => 'form-control', 'maxlength' => '150')) . '
                        <div class="form-text">' . lang('Whose cheque or note it is, when it is not the account\'s own.') . '</div>
                    </div>
                    <div class="col-12 pg-field-span-6">
                        <label class="form-label" for="till_id">' . lang('Kept in') . '</label>
                        ' . $liveform->output_field(array('type' => 'select', 'id' => 'till_id', 'name' => 'till_id', 'class' => 'form-control', 'options' => $tills, 'required' => 'required')) . '
                        <div class="form-text">' . lang('A till the store keeps for cheques and notes: the portfolio for the ones taken, one for the ones given. Add it under Cash and Bank first.') . '</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="notes">' . lang('Notes') . '</label>
                        ' . $liveform->output_field(array('type' => 'text', 'id' => 'notes', 'name' => 'notes', 'class' => 'form-control', 'maxlength' => '255')) . '
                    </div>
                    <div class="col-12">
                        <button type="submit" class="pg-button pg-button-fill"><i class="bi bi-plus-lg" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string' => 'Save')) . '</span></button>
                        <span class="form-text ms-3">' . lang('Taken from a customer, it is a collection: their debt comes down now. Given to a supplier, it is a payment.') . '</span>
                    </div>
                    </div>
                </div>
            </form>
            ' . erp_account_quick_modal();

echo
pg_page_shell([
    'title' => lang('Cheques and notes'),
    'extra classes' => 'erp erp_cash pg-measure-list',
    'icon' => 'erp',
    'heading' => lang('Cheques and notes'),
    'heading_description' => lang('Cheques and promissory notes taken from customers and given to suppliers, soonest due first, and what became of each.'),
    'cancel' => false,
]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                ' . (($output_new !== '') ? '<a class="pg-button pg-button-fill" href="#erp_cheque_new"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . lang('New cheque or note') . '</a>' : '') . '
                <div class="pg-toolbar-grow"></div>
                <form method="get" action="erp_cheques.php" class="pg-toolbar-search disable_shortcut" role="search">
                    <input type="hidden" name="status" value="' . h($status) . '" />
                    ' . (($direction !== '') ? '<input type="hidden" name="direction" value="' . h($direction) . '" />' : '') . '
                    <label class="form-control form-control-sm form-adorn rounded-pill">
                        <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-ghost" name="search" value="' . h($search) . '" placeholder="' . h(lang('Serial, bank, drawer or account')) . '" aria-label="' . h(lang('Search')) . '" autocomplete="off" />
                    </label>
                </form>
                ' . $output_status_filter . '
                ' . $output_direction_filter . '
            </nav>
        </div>
        ' . /* From xl, not lg: beside it, a turned tablet hid the table's last columns. */ '<div class="col-12 xl:col-8 2xl:col-9 order-1">
            <div class="card pg-card erp-list-card my-7" id="erp_cheques">
                <div class="card-body p-0 table-responsive">
                    <table class="table erp-list-table table-hover align-middle mb-0" data-pg-sort>
                        <thead>
                            <tr>
                                <th>' . lang('Due Date') . '</th>
                                <th>' . lang('Type') . '</th>
                                <th>' . lang('Account') . '</th>
                                <th>' . lang('Bank and serial') . '</th>
                                <th class="text-end">' . lang('Amount') . '</th>
                                <th>' . lang('Status') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_rows . '</tbody>
                    </table>
                </div>
                ' . $output_cut_note . '
            </div>
            ' . $output_new . '
        </div>
        <div class="col-12 xl:col-4 2xl:col-3 order-2">
            <div class="position-sticky my-7" style="top:3.3rem;">
                <div class="card pg-card">
                    <h2 class="card-header bg-reset border-0 pg-title-status">' . h(lang('Summary')) . '</h2>
                    <div class="card-body">
                        <dl class="row small mb-0">
                            <dt class="col-7 fw-normal fg-secondary">' . h(lang('In the portfolio or at the bank')) . '</dt>
                            <dd class="col-5 text-end mb-0 fw-semibold">' . h(erp_money_out($totals['received'][1])) . '</dd>
                            <dd class="col-12 text-end fg-secondary mb-3">' . h(lang(array('string' => '{var:1} cheque(s) or note(s)', 'vars' => $totals['received'][0]))) . '</dd>
                            <dt class="col-7 fw-normal fg-secondary">' . h(lang('Given and not yet paid')) . '</dt>
                            <dd class="col-5 text-end mb-0 fw-semibold">' . h(erp_money_out($totals['given'][1])) . '</dd>
                            <dd class="col-12 text-end fg-secondary mb-3">' . h(lang(array('string' => '{var:1} cheque(s) or note(s)', 'vars' => $totals['given'][0]))) . '</dd>
                            <dt class="col-7 fw-normal fg-secondary">' . h(lang('Due within a week')) . '</dt>
                            <dd class="col-5 text-end mb-0 fw-semibold' . (($totals['due_week'] > 0) ? ' fg-danger' : '') . '">' . (int) $totals['due_week'] . '</dd>
                            ' . (($totals['overdue'] > 0) ? '<dd class="col-12 text-end fg-danger mt-1 mb-0">' . h(lang(array('string' => '{var:1} overdue', 'vars' => $totals['overdue']))) . '</dd>' : '') . '
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>' .
output_footer();

$liveform->remove_form();
