<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - move money between your own tills.
 *
 * Nobody's debt changes here, so this touches no account: it is two cash
 * movements that have to happen together or not at all.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
// The read-only accountant is told on arrival, not after filling the form in.
if (!validate_erp_access($user, 'cash')
    || (defined('USER_ERP_READONLY') && USER_ERP_READONLY && !validate_erp_access($user, 'write'))) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
$liveform = new liveform('add_erp_transfer');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cash.php';

if (!$_POST) {

    if ($liveform->field_in_session('doc_date') == false) {
        $liveform->assign_field_value('doc_date', prepare_form_data_for_output(date('Y-m-d'), 'date'));
    }

    // With foreign currency on, the amount is moved in the From till's
    // currency, so each till names its currency and the amount box says so.
    $fx_on = erp_fx_enabled();

    $till_options = array();
    $till_count = 0;
    $till_options[lang('Choose a till or bank account')] = '';

    // The status column reads each till's balance, so the operator sees what
    // the From till holds before moving money out of it.
    $balance_rows = '';

    foreach ((array) db_items("SELECT id, name, currency, balance FROM erp_cash_accounts WHERE is_active = 1 ORDER BY sort_order ASC, name ASC") as $till) {
        $till_options[h(erp_till_option_label($till['name'], $till['currency'], erp_base_currency(), $fx_on))] = (string) (int) $till['id'];
        $till_count++;

        $balance = (int) $till['balance'];
        $balance_rows .= '
                            <li class="list-group-item d-flex justify-content-between align-items-baseline gap-3 px-0">
                                <span class="text-break">' . h($till['name']) . '</span>
                                <span class="text-nowrap ' . (($balance < 0) ? 'fg-danger' : '') . '">' . h(erp_money_out_currency($balance, ($fx_on ? (string) $till['currency'] : erp_base_currency()))) . '</span>
                            </li>';
    }

    echo
    pg_page_shell([
        'title' => lang('Transfer'),
        'extra classes' => 'erp erp_cash pg-measure-edit',
        'icon' => 'erp',
        'heading' => lang('Transfer'),
        'heading_description' => lang('Move money from one of your tills to another. Nobody owes anybody anything differently afterwards.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_cash.php'),
        'breadcrumb' => array(
            array('label' => lang('Cash and Bank'), 'url' => $list_url),
            array('label' => lang('Transfer')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '

    <form name="form" action="add_erp_transfer.php" method="post">
        ' . get_token_field() . pg_form_saved_once_field() . '
        <div class="row">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">
                        ' . lang('Transfer') . '
                    </h2>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-12 md:col-6 my-3">
                                <div class="form-field">
                                    <label for="from_id" class="form-label">' . lang('From till') . '</label>
                                    ' . $liveform->output_field(array(
                                        'type' => 'select', 'id' => 'from_id', 'name' => 'from_id',
                                        'class' => 'form-control', 'options' => $till_options, 'required' => 'required')) . '
                                </div>
                            </div>
                            <div class="col-12 md:col-6 my-3">
                                <div class="form-field">
                                    <label for="to_id" class="form-label">' . lang('To till') . '</label>
                                    ' . $liveform->output_field(array(
                                        'type' => 'select', 'id' => 'to_id', 'name' => 'to_id',
                                        'class' => 'form-control', 'options' => $till_options, 'required' => 'required'))
                                    . erp_no_till_hint($till_count, 'transfer') . '
                                </div>
                            </div>
                            <div class="col-12 md:col-3 my-3">
                                <div class="form-field">
                                    <label for="amount" class="form-label">' . lang('Amount') . '</label>
                                    <label class="form-control form-adorn form-adorn-end">
                                        <span class="form-adorn-text" aria-hidden="true">' . ($fx_on ? lang('in the till currency') : BASE_CURRENCY_SYMBOL) . '</span>
                                        ' . $liveform->output_field(array(
                                            'type' => 'text', 'id' => 'amount', 'name' => 'amount',
                                            'class' => 'form-ghost text-end', 'maxlength' => '15',
                                            'inputmode' => 'decimal', 'autocomplete' => 'off', 'required' => 'required')) . '
                                    </label>
                                </div>
                            </div>
                            <div class="col-12 md:col-3 my-3">
                                <div class="form-field">
                                    <label for="doc_date" class="form-label">' . lang('Date') . '</label>
                                    ' . $liveform->output_field(array(
                                        'type' => 'text', 'id' => 'doc_date', 'data-pg-date' => '', 'name' => 'doc_date',
                                        'class' => 'form-control', 'size' => '10', 'maxlength' => '10',
                                        'autocomplete' => 'off')) . '
                                    ' . get_date_picker_format() . pg_fields_script() . '
                                </div>
                            </div>
                            <div class="col-12 my-3">
                                <div class="form-field">
                                    <label for="description" class="form-label">' . lang('Description') . '</label>
                                    ' . $liveform->output_field(array(
                                        'type' => 'text', 'id' => 'description', 'name' => 'description',
                                        'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off')) . '
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!--
                What is read, not filled: the balance of every till. After the
                form column in source order so a phone shows it below the form.
            -->
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                <div class="position-sticky" style="top:3.3rem;">
                    <div class="card my-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">
                            ' . lang('Till Balances') . '
                        </h2>
                        <div class="card-body">
                            ' . (($balance_rows !== '')
                                ? '<ul class="list-group list-group-flush mb-0">' . $balance_rows . '
                            </ul>'
                                : '<p class="fg-secondary mb-0">' . lang('There are no active tills yet.') . '</p>') . '
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            <button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success"><i class="bi bi-check-circle me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string' => 'Save')) . '</span></button>
                        </div>
                    </div>
                </nav>
            </div>
        </div>
    </form>
</main>' .
    output_footer();

    $liveform->remove_form();

} else {

    validate_token_field();
    pg_form_saved_once_open('add_erp_transfer');

    // Every field of the form is one value. One posted as an array counts as
    // not given: (int) read an array till as till 1 and moved the money out
    // of or into it, (string) wrote "Array" into the description.
    pg_request_single_values(array('from_id', 'to_id', 'amount', 'doc_date', 'description'));

    $liveform->add_fields_to_session();

    $back = PATH . SOFTWARE_DIRECTORY . '/add_erp_transfer.php';

    $doc_date = trim((string) $liveform->get_field_value('doc_date'));

    if (($doc_date !== '') && (validate_date($doc_date) == false)) {
        $liveform->mark_error('doc_date', lang('Please enter a valid date.'));
        go($back);
    }

    $result = erp_post_transfer(array(
        'from_id' => (int) $liveform->get_field_value('from_id'),
        'to_id' => (int) $liveform->get_field_value('to_id'),
        'amount' => erp_kurus($liveform->get_field_value('amount')),
        'doc_date' => ($doc_date !== '') ? prepare_form_data_for_input($doc_date, 'date') : date('Y-m-d'),
        'description' => trim((string) $liveform->get_field_value('description')),
        'created_by' => (int) $user['id'],
    ));

    if (!$result['success']) {
        $liveform->mark_error('_error', $result['error']);
        go($back);
    }

    log_activity(lang('erp transfer was recorded'), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_list = new liveform('erp_cash');
    $liveform_list->add_notice(lang('Transfer recorded.'));

    pg_form_saved_once_remember('add_erp_transfer', PATH . SOFTWARE_DIRECTORY . '/erp_cash.php', 'erp_cash');
    go(PATH . SOFTWARE_DIRECTORY . '/erp_cash.php');
}
