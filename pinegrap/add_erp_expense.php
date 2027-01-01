<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - record an expense, or change one.
 *
 * The receipt as it is: the total printed on it (or the net), the VAT rate
 * and, when the receipt shows it, the VAT amount to the kurus. Paid now from
 * a till or bank account, or left to pay later. A picture or a PDF of the
 * receipt can go with it.
 *
 * Paying needs the cash right; without it an expense is recorded as to pay.
 * A paid expense keeps its figures and date, which are what left the till.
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
// The Currency box keeps a stored code taken off the list since (erp_invoice_form_keep_currency()).
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf_form.php');
include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
$liveform = new liveform('add_erp_expense');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_expenses.php';
$can_cash = defined('USER_MANAGE_ERP_CASH') && USER_MANAGE_ERP_CASH;

if (!erp_expenses_ready()) {
    $liveform_list = new liveform('erp_expenses');
    $liveform_list->mark_error('_error', lang('Expenses come with the software update; run the update to use them.'));
    go($list_url);
}

$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
$existing = ($id > 0) ? erp_expense($id) : null;

if (($id > 0) && ($existing === null)) {
    $liveform_list = new liveform('erp_expenses');
    $liveform_list->mark_error('_error', lang('The expense could not be found.'));
    go($list_url);
}

if (is_array($existing) && ((string) $existing['status'] === 'cancelled')) {
    $liveform_view = new liveform('edit_erp_expense');
    $liveform_view->mark_error('_error', lang('A cancelled expense is not changed.'));
    go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_expense.php?id=' . $id);
}

$paid = is_array($existing) && ((string) $existing['status'] === 'paid');
$fx_on = erp_fx_enabled();
$base = erp_base_currency();
$page_title = is_array($existing) ? lang('Change the expense') : lang('New expense');
// The filtered list a change was opened from rides along, so the expense's
// screen still leads back to it after the save.
$send_to = ($id > 0) ? pg_send_to_url('') : '';
$send_to_query = ($send_to !== '') ? '&send_to=' . urlencode($send_to) : '';
$form_query = ($id > 0) ? ('?id=' . $id . $send_to_query) : '';
$back = PATH . SOFTWARE_DIRECTORY . '/add_erp_expense.php' . $form_query;

// A receipt photo over post_max_size makes PHP throw the whole request away:
// nothing typed arrived, so the screen says so instead of drawing a blank
// form. The id rides in the form's address, so a change lands back on it.
if (pg_post_body_discarded()) {
    $liveform->mark_error('_error', h(erp_upload_discarded_message()));
    go($back);
}

if (!$_POST) {

    if ($liveform->field_in_session('expense_date') == false) {
        if (is_array($existing)) {
            $currency = strtoupper((string) $existing['currency']);
            $liveform->assign_field_value('expense_date', prepare_form_data_for_output((string) $existing['expense_date'], 'date'));
            $liveform->assign_field_value('category_id', (string) (int) $existing['category_id']);
            $liveform->assign_field_value('supplier', (string) $existing['supplier']);
            $liveform->assign_field_value('supplier_tax_number', (string) $existing['supplier_tax_number']);
            $liveform->assign_field_value('document_no', (string) $existing['document_no']);
            $liveform->assign_field_value('description', (string) $existing['description']);
            $liveform->assign_field_value('amount', erp_money_input((int) $existing['total_amount'], $currency));
            $liveform->assign_field_value('includes_tax', '1');
            $liveform->assign_field_value('tax_rate', erp_quantity_text((float) $existing['tax_rate']));
            $liveform->assign_field_value('tax_amount', erp_expense_tax_only($existing) ? '' : erp_money_input((int) $existing['tax_amount'], $currency));
            $liveform->assign_field_value('tax_only', erp_expense_tax_only($existing) ? '1' : '');
            $liveform->assign_field_value('tax_deductible', ((int) $existing['tax_deductible'] === 1) ? '1' : '');
            $liveform->assign_field_value('on_behalf', erp_on_behalf_marked($existing) ? '1' : '');
            $liveform->assign_field_value('currency', $currency);
            $liveform->assign_field_value('exchange_rate', ($currency !== $base) ? erp_fx_rate_out((float) $existing['exchange_rate']) : '');
            $liveform->assign_field_value('pay', '0');
            $liveform->assign_field_value('due_date', ((string) $existing['due_date'] > '0000-00-00') ? prepare_form_data_for_output((string) $existing['due_date'], 'date') : '');
        } else {
            // A new receipt: today, tax included, the store's usual rate, and
            // the category and till of the last expense, which is usually the
            // same kind of spending.
            $last = db_item("SELECT category_id, cash_account_id, payment_method FROM erp_expenses WHERE status <> 'cancelled' ORDER BY id DESC LIMIT 1");
            $liveform->assign_field_value('expense_date', prepare_form_data_for_output(date('Y-m-d'), 'date'));
            $liveform->assign_field_value('includes_tax', '1');
            $liveform->assign_field_value('tax_deductible', erp_expense_category_deductible(is_array($last) ? (int) $last['category_id'] : 0) ? '1' : '');
            $liveform->assign_field_value('on_behalf', erp_on_behalf_category(is_array($last) ? (int) $last['category_id'] : 0) ? '1' : '');
            $liveform->assign_field_value('tax_rate', erp_quantity_text(erp_default_tax_rate()));
            $liveform->assign_field_value('currency', $base);
            $liveform->assign_field_value('pay', $can_cash ? '1' : '0');
            $liveform->assign_field_value('payment_method', is_array($last) && ((string) $last['payment_method'] !== '') ? (string) $last['payment_method'] : 'cash');

            if (is_array($last)) {
                $liveform->assign_field_value('category_id', (string) (int) $last['category_id']);

                // The last till only when the save would take it in the
                // currency the form starts in: under foreign currency a till
                // kept in another code is refused, so it is left to choose.
                $last_till = ((int) $last['cash_account_id'] > 0) ? db_item("SELECT id, currency, is_active FROM erp_cash_accounts WHERE id = '" . (int) $last['cash_account_id'] . "'") : null;

                if (is_array($last_till) && (erp_expense_till_row_refusal($last_till, $base) === '')) {
                    $liveform->assign_field_value('cash_account_id', (string) (int) $last_till['id']);
                }
            }
        }
    }

    $category_options = array(lang('Choose a category') => '');
    // What "Tax taken back" and "Paid on the customer's behalf" start from
    // for each category, for a new expense.
    $category_deductible = array();
    $category_on_behalf = array();
    foreach (erp_expense_categories() as $category) {
        $category_deductible[(int) $category['id']] = !isset($category['tax_deductible']) || ((int) $category['tax_deductible'] === 1);
        $category_on_behalf[(int) $category['id']] = erp_on_behalf_marked($category);
        // A category that was switched off stays on the expense it already holds.
        if (((int) $category['is_active'] !== 1) && (!is_array($existing) || ((int) $existing['category_id'] !== (int) $category['id']))) {
            continue;
        }
        $category_options[h($category['name'] . (((string) $category['code'] !== '') ? ' (' . $category['code'] . ')' : ''))] = (string) (int) $category['id'];
    }

    $till_options = array(lang('Choose a till or bank account') => '');
    $till_count = 0;
    foreach ((array) db_items("SELECT id, name, currency FROM erp_cash_accounts WHERE is_active = 1 ORDER BY sort_order ASC, name ASC") as $till) {
        $till_options[h(erp_till_option_label($till['name'], $till['currency'], erp_base_currency(), $fx_on))] = (string) (int) $till['id'];
        $till_count++;
    }

    $method_options = array(
        lang('Cash') => 'cash',
        lang('Bank transfer') => 'transfer',
        lang('Card') => 'card',
        lang('Cheque') => 'cheque',
        lang('Other') => 'other',
    );

    // The rates the store uses, for the rate box to offer.
    $rates = array(0.0, erp_default_tax_rate());
    foreach ((array) db_items("SELECT DISTINCT tax_rate FROM erp_invoice_items WHERE tax_rate > 0 ORDER BY tax_rate ASC LIMIT 20") as $row) {
        $rates[] = (float) $row['tax_rate'];
    }
    if (erp_account_country() === 'TR') {
        $rates = array_merge($rates, array(1.0, 10.0, 20.0));
    }
    $rates = array_unique(array_map(function ($rate) {
        return round((float) $rate, 3);
    }, $rates));
    sort($rates);

    $output_rates = '';
    foreach ($rates as $rate) {
        $output_rates .= '<option value="' . h(erp_quantity_text($rate)) . '"></option>';
    }

    // Suppliers written before, to pick again.
    $output_suppliers = '';
    foreach ((array) db_items("SELECT supplier, MAX(supplier_tax_number) AS tax_number FROM erp_expenses
        WHERE supplier <> '' GROUP BY supplier ORDER BY MAX(id) DESC LIMIT 60") as $row) {
        $output_suppliers .= '<option value="' . h((string) $row['supplier']) . '" data-tax-number="' . h((string) $row['tax_number']) . '"></option>';
    }

    $currency_label = h(strtoupper((string) ($liveform->get_field_value('currency') ?: $base)));

    // The payment: now from a till, or later. A paid expense says where the
    // money went instead.
    if ($paid) {
        $output_payment = '
                        <div class="alert theme-info mb-0">'
                            . h(lang(array(
                                'string' => 'Paid on {var:1} from {var:2}. The amount and the date are what left the till; to change them, cancel the expense and record it again.',
                                'vars' => array(prepare_form_data_for_output((string) $existing['paid_date'], 'date', false), (string) $existing['till_name']),
                            ))) . '
                        </div>';
    } else {
        $output_payment = ($can_cash
            ? '
                        <div class="d-flex flex-wrap gap-5 mb-3">
                            <div class="form-field">
                                ' . $liveform->output_field(array('type' => 'radio', 'id' => 'pay_now', 'name' => 'pay', 'value' => '1', 'class' => 'radio')) . '
                                <label class="" for="pay_now">' . lang('Paid now') . '</label>
                            </div>
                            <div class="form-field">
                                ' . $liveform->output_field(array('type' => 'radio', 'id' => 'pay_later', 'name' => 'pay', 'value' => '0', 'class' => 'radio')) . '
                                <label class="" for="pay_later">' . lang('To pay later') . '</label>
                            </div>
                        </div>
                        <div class="row" id="erp_expense_pay_now">'
            : '
                        <input type="hidden" name="pay" value="0" />
                        <div class="form-text mb-3">' . lang('Paying from a till needs the right to the tills; the expense is recorded as to pay.') . '</div>
                        <div class="row" id="erp_expense_pay_now" hidden>') . '
                            <div class="col-12 md:col-6 my-3">
                                <label for="cash_account_id" class="form-label">' . lang('Paid from') . '</label>
                                ' . $liveform->output_field(array('type' => 'select', 'id' => 'cash_account_id', 'name' => 'cash_account_id', 'class' => 'form-control', 'options' => $till_options))
                                . erp_no_till_hint($till_count) . '
                            </div>
                            <div class="col-12 md:col-6 my-3">
                                <label for="payment_method" class="form-label">' . lang('Payment Method') . '</label>
                                ' . $liveform->output_field(array('type' => 'select', 'id' => 'payment_method', 'name' => 'payment_method', 'class' => 'form-control', 'options' => $method_options)) . '
                            </div>
                            <div class="col-12 md:col-3 my-3">
                                <label for="paid_date" class="form-label">' . lang('Paid on') . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'paid_date', 'data-pg-date' => '', 'name' => 'paid_date', 'class' => 'form-control', 'maxlength' => '10', 'autocomplete' => 'off', 'placeholder' => lang('the expense date'))) . '
                            </div>
                        </div>
                        <div class="row" id="erp_expense_pay_later">
                            <div class="col-12 pg-field-span-3 my-3">
                                <label for="due_date" class="form-label">' . lang('Due Date') . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'due_date', 'data-pg-date' => '', 'name' => 'due_date', 'class' => 'form-control', 'maxlength' => '10', 'autocomplete' => 'off')) . '
                                <div class="form-text">' . lang('Optional. Shown on the expenses list when it has passed.') . '</div>
                            </div>
                        </div>';
    }

    // The figures: to type for an expense still to pay, to read for a paid
    // one, whose amount is what left the till.
    $with_on_behalf = erp_on_behalf_ready('erp_expenses');
    $on_behalf_switch = $with_on_behalf
        ? $liveform->output_field(array('type' => 'checkbox', 'id' => 'on_behalf', 'name' => 'on_behalf', 'value' => '1', 'class' => 'pg-switch no-bs', 'data-pg-on-behalf-for' => 'tax_deductible', 'aria-describedby' => 'on_behalf_help')) . '
                                    <label for="on_behalf">' . h(lang('Paid on the customer\'s behalf')) . '</label>'
        : '';
    $on_behalf_help = $with_on_behalf ? '<div class="form-text" id="on_behalf_help">' . h(erp_on_behalf_help()) . '</div>' : '';

    if ($paid) {
        $paid_currency = strtoupper((string) $existing['currency']);
        $output_money_card = '
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Amount and tax') . '</h2>
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3">
                            ' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'tax_deductible', 'name' => 'tax_deductible', 'value' => '1', 'class' => 'pg-switch no-bs')) . '
                            <label for="tax_deductible">' . lang('Tax taken back') . '</label>
                        </div>' . ($with_on_behalf ? '
                        <div class="d-flex align-items-center gap-3 mt-5">
                            ' . $on_behalf_switch . '
                        </div>
                        ' . $on_behalf_help : '') . '
                    </div>
                </div>';
        $output_figures = '
                        <div class="d-flex flex-column gap-3">
                            <span>' . lang('Net') . ': <b>' . h(erp_money_out_currency((int) $existing['net_amount'], $paid_currency)) . '</b></span>
                            <span>' . h(erp_tax_label('tax')) . ' ' . h(erp_percent_text((float) $existing['tax_rate'])) . ': <b>' . h(erp_money_out_currency((int) $existing['tax_amount'], $paid_currency)) . '</b></span>
                            <span>' . lang('Total') . ': <b>' . h(erp_money_out_currency((int) $existing['total_amount'], $paid_currency)) . '</b></span>
                        </div>';
    } else {
        $output_money_card = '
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Amount and tax') . '</h2>
                    <div class="card-body">
                        <div class="row align-items-end">
                            <div class="col-12 md:col-3 my-3">
                                <label for="amount" class="form-label">' . lang('Amount') . '</label>
                                <label class="form-control form-adorn form-adorn-end">
                                    <span class="form-adorn-text" id="erp_expense_currency_label" aria-hidden="true">' . $currency_label . '</span>
                                    ' . $liveform->output_field(array('type' => 'text', 'id' => 'amount', 'name' => 'amount', 'class' => 'form-ghost text-end', 'maxlength' => (string) erp_amount_box_width(), 'inputmode' => 'decimal', 'autocomplete' => 'off', 'required' => 'required')) . '
                                </label>
                            </div>
                            <div class="col-12 md:col-3 my-3" data-tax-only="off">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    ' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'includes_tax', 'name' => 'includes_tax', 'value' => '1', 'class' => 'pg-switch no-bs')) . '
                                    <label for="includes_tax">' . h(erp_tax_label('included')) . '</label>
                                </div>
                            </div>
                            <div class="col-12 md:col-3 my-3">
                                <label for="tax_rate" class="form-label">' . h(erp_tax_label('percent')) . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'tax_rate', 'name' => 'tax_rate', 'class' => 'form-control text-end', 'maxlength' => '7', 'inputmode' => 'decimal', 'autocomplete' => 'off', 'datalist' => 'erp_expense_rates')) . '
                                <datalist id="erp_expense_rates">' . $output_rates . '</datalist>
                            </div>
                            <div class="col-12 md:col-3 my-3" data-tax-only="off">
                                <label for="tax_amount" class="form-label">' . h(erp_tax_label('amount')) . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'tax_amount', 'name' => 'tax_amount', 'class' => 'form-control text-end', 'maxlength' => (string) erp_amount_box_width(), 'inputmode' => 'decimal', 'autocomplete' => 'off', 'placeholder' => lang('worked out'))) . '
                            </div>
                            <div class="col-12 md:col-3 my-3">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    ' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'tax_deductible', 'name' => 'tax_deductible', 'value' => '1', 'class' => 'pg-switch no-bs')) . '
                                    <label for="tax_deductible">' . lang('Tax taken back') . '</label>
                                </div>
                            </div>' . ($with_on_behalf ? '
                            <div class="col-12 md:col-6 my-3">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    ' . $on_behalf_switch . '
                                </div>
                            </div>' : '') . '
                        </div>
                        ' . $on_behalf_help . '
                        <div class="form-text" data-tax-only="off">' . h(lang(array(
                            'string' => 'Leave the {var:1} amount empty to have it worked out from the rate; type it when the receipt prints it, so the books carry the same figure. Switch off "Tax taken back" for a receipt whose tax cannot be deducted: it then counts as cost.',
                            'vars' => erp_tax_label('tax'),
                        ))) . '</div>
                        <div class="d-flex align-items-center gap-3 mt-5">
                            ' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'tax_only', 'name' => 'tax_only', 'value' => '1', 'class' => 'pg-switch no-bs', 'aria-describedby' => 'tax_only_help')) . '
                            <label for="tax_only">' . h(lang(array('string' => 'The whole amount is {var:1} (paid at customs)', 'vars' => erp_tax_label('tax')))) . '</label>
                        </div>
                        <div class="pg-field-help" id="tax_only_help">
                            ' . h(lang(array('string' => 'For the paper of goods bought abroad that holds only the {var:1} paid at the border, with no goods on it.', 'vars' => erp_tax_label('tax')))) . '
                            <div class="mt-3" data-tax-only="on">' . h(lang(array(
                                'string' => 'Not for customs duty, which is an ordinary expense or part of the goods\' cost, nor for {var:1} that is not paid at the border but declared on the return (postponed accounting, reverse charge): entered here, it would be deducted without ever having been paid.',
                                'vars' => erp_tax_label('tax'),
                            ))) . '</div>
                            <div class="mt-3" data-tax-only="on">' . h(lang(array(
                                'string' => 'A forwarder\'s bill that holds both this {var:1} and services is recorded as two expenses: the {var:1} paid at customs with this switch on, the services with it off.',
                                'vars' => erp_tax_label('tax'),
                            ))) . '</div>
                        </div>
                        ' . ($fx_on
                            ? '<div class="row mt-3">
                            <div class="col-12 md:col-6 my-3">
                                <label for="currency" class="form-label">' . lang('Currency') . '</label>
                                ' . $liveform->output_field(array('type' => 'select', 'id' => 'currency', 'name' => 'currency', 'class' => 'form-control', 'options' => erp_invoice_form_keep_currency(erp_fx_currency_options(), $existing))) . '
                            </div>
                            <div class="col-12 md:col-3 my-3">
                                <label for="exchange_rate" class="form-label">' . lang('Exchange Rate') . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'exchange_rate', 'name' => 'exchange_rate', 'class' => 'form-control text-end', 'maxlength' => '20', 'inputmode' => 'decimal', 'autocomplete' => 'off', 'placeholder' => lang('rate of the expense date'))) . '
                                <div class="form-text">' . h(lang(array('string' => '{var:1} per unit; leave empty for the recorded rate of the expense date.', 'vars' => $base))) . '</div>
                            </div>
                        </div>'
                            : '') . '
                    </div>
                </div>';
        // Worked out by the script below as the figures are typed.
        $output_figures = '
                        <div class="d-flex flex-column gap-3" id="erp_expense_preview" aria-live="polite">
                            <span>' . lang('Net') . ': <b data-part="net">—</b></span>
                            <span>' . h(erp_tax_label('tax')) . ': <b data-part="tax">—</b></span>
                            <span>' . lang('Total') . ': <b data-part="total">—</b></span>
                        </div>';
    }

    // Repeating: a new expense can be written again by itself, every month
    // or every few months (includes/erp/expense_recurring.php).
    $output_repeat = '';

    if (!is_array($existing) && erp_expense_recurring_ready()) {
        $period_options = '';
        foreach (erp_expense_recurring_periods() as $months => $label) {
            $period_options .= '<option value="' . (int) $months . '"' . (((string) $liveform->get_field_value('repeat_every') === (string) $months) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        $output_repeat = '
                <div class="card my-7" data-tax-only="off">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Repeat') . '</h2>
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3 mb-3">
                            ' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'repeat', 'name' => 'repeat', 'value' => '1', 'class' => 'pg-switch no-bs')) . '
                            <label for="repeat">' . lang('Write this expense again by itself (rent, the internet line, a subscription)') . '</label>
                        </div>
                        <div class="row" id="erp_expense_repeat_fields">
                            <div class="col-12 md:col-6 my-3">
                                <label for="repeat_every" class="form-label">' . lang('How often') . '</label>
                                <select class="form-control" id="repeat_every" name="repeat_every">' . $period_options . '</select>
                            </div>
                            <div class="col-12 md:col-3 my-3">
                                <label for="repeat_due_days" class="form-label">' . lang('Due after (days)') . '</label>
                                ' . $liveform->output_field(array('type' => 'number', 'id' => 'repeat_due_days', 'name' => 'repeat_due_days', 'class' => 'form-control', 'min' => '0', 'max' => '365', 'placeholder' => '0')) . '
                            </div>
                            <div class="col-12 md:col-3 my-3">
                                <label for="repeat_end" class="form-label">' . lang('Until (optional)') . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'repeat_end', 'data-pg-date' => '', 'name' => 'repeat_end', 'class' => 'form-control', 'maxlength' => '10', 'autocomplete' => 'off')) . '
                            </div>
                            ' . ($can_cash ? '<div class="col-12 lg:col-4 my-3 d-flex align-items-end" id="erp_expense_repeat_pay">
                                <div class="d-flex align-items-center gap-3 mb-3">
                                    ' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'repeat_pay', 'name' => 'repeat_pay', 'value' => '1', 'class' => 'pg-switch no-bs')) . '
                                    <label for="repeat_pay">' . lang('Write the next ones as paid from the same till') . '</label>
                                </div>
                            </div>' : '') . '
                        </div>
                        <div class="form-text">' . lang('The next one is written on the same day of the month, with this amount and tax, and appears on the expenses list; one whose amount changes (electricity) is best left to pay, so the amount can be corrected before paying it. Paid ones suit a direct debit or a card subscription.') . '</div>
                    </div>
                </div>';
    }

    $form_currencies = array_merge(array(erp_base_currency(), $existing['currency'] ?? ''), array_values(erp_fx_currency_options()));

    // A change reaches the active repeat (erp_expense_recurrence_follow()).
    $repeating = is_array($existing) ? erp_expense_recurrence_of($existing) : null;

    if (is_array($repeating) && ((string) $repeating['status'] === 'active')) {
        $output_repeat = '
                <div class="alert theme-info my-7">' . lang('This expense repeats: the active repeat takes these values too (supplier, category, description, amount, tax). The expenses it wrote already stay as they are.') . '</div>';
    }

    $output_file = '';
    $kept = is_array($existing) ? erp_archive_file('expense', $id) : null;

    if ($kept === null) {
        $output_file = '
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('The receipt') . '</h2>
                    <div class="card-body">
                        <label for="receipt_file" class="form-label">' . lang('A picture or a PDF of the receipt') . '</label>
                        <input class="form-control" type="file" id="receipt_file" name="receipt_file" accept="image/jpeg,image/png,image/webp,application/pdf" />
                        <div class="form-text">' . h(lang(array('string' => 'Optional; at most {var:1} MB. On a phone the camera can take it.', 'vars' => erp_upload_mb_text(erp_upload_max_bytes(ERP_EXPENSE_FILE_MAX_BYTES))))) . '</div>
                    </div>
                </div>';
    }

    echo
    pg_page_shell([
        'title' => $page_title,
        'extra classes' => 'erp erp_expenses pg-measure-edit',
        'icon' => 'erp',
        'heading' => $page_title,
        'heading_description' => lang('The receipt as it is: what it cost, the tax on it, and how it was paid.'),
        'cancel' => array('enable' => 'true', 'url' => is_array($existing) ? ('edit_erp_expense.php?id=' . $id . $send_to_query) : 'erp_expenses.php'),
        'breadcrumb' => array(
            array('label' => lang('Expenses'), 'url' => pg_send_to_list_url($list_url)),
            array('label' => $page_title),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <form name="form" action="add_erp_expense.php' . h($form_query) . '" method="post" enctype="multipart/form-data" id="erp_expense_form" data-decimal-comma="' . (erp_decimal_comma() ? '1' : '0') . '" data-currency-steps="' . h(json_encode((object) erp_invoice_form_currency_steps($form_currencies))) . '" data-currency-thousandths="' . h(erp_invoice_form_currency_thousandths($form_currencies)) . '" data-decimal-mark="' . h(erp_number_separators()['decimal']) . '">
                ' . get_token_field() . pg_form_saved_once_field() . '
                ' . (($id > 0) ? '<input type="hidden" name="id" value="' . $id . '" />' : '') . '
                <div class="row">
                <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('What was spent') . '</h2>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-12 md:col-3 my-3">
                                <label for="expense_date" class="form-label">' . lang('Date') . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'expense_date', 'name' => 'expense_date', 'class' => 'form-control', 'maxlength' => '10', 'autocomplete' => 'off', 'required' => 'required') + ($paid ? array('readonly' => 'readonly') : array('data-pg-date' => ''))) . '
                                <div class="form-text" data-tax-only="on" hidden>' . lang('The date of the customs paper.') . '</div>
                            </div>
                            <div class="col-12 md:col-6 my-3">
                                <label for="category_id" class="form-label">' . lang('Category') . '</label>
                                ' . $liveform->output_field(array('type' => 'select', 'id' => 'category_id', 'name' => 'category_id', 'class' => 'form-control', 'options' => $category_options, 'required' => 'required')) . '
                            </div>
                            <div class="col-12 my-3">
                                <label for="supplier" class="form-label">' . lang('Supplier') . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'supplier', 'name' => 'supplier', 'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off', 'datalist' => 'erp_expense_suppliers', 'placeholder' => lang('Where it was spent'))) . '
                                <datalist id="erp_expense_suppliers">' . $output_suppliers . '</datalist>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-12 md:col-4 my-3">
                                <label for="supplier_tax_number" class="form-label">' . h(erp_tax_id_label()) . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'supplier_tax_number', 'name' => 'supplier_tax_number', 'class' => 'form-control', 'maxlength' => '32', 'autocomplete' => 'off', 'inputmode' => ((pg_erp_store_country() === 'TR') ? 'numeric' : ''))) . '
                                <div class="form-text">' . lang('The supplier\'s, as printed on the receipt.') . '</div>
                            </div>
                            <div class="col-12 md:col-4 my-3">
                                <label for="document_no" class="form-label">' . lang('Receipt number') . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'document_no', 'name' => 'document_no', 'class' => 'form-control', 'maxlength' => '64', 'autocomplete' => 'off')) . '
                                <div class="form-text" data-tax-only="on" hidden>' . lang('The number of the customs paper.') . '</div>
                            </div>
                            <div class="col-12 my-3">
                                <label for="description" class="form-label">' . lang('Description') . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'id' => 'description', 'name' => 'description', 'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off')) . '
                            </div>
                        </div>
                    </div>
                </div>

                ' . $output_money_card . '

                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Payment') . '</h2>
                    <div class="card-body">' . $output_payment . '
                    </div>
                </div>
                ' . $output_repeat . '
                ' . $output_file . '
                </div>
                <!-- The figures to read sit beside the form; written after it,
                     so on a narrow screen they do not push the first field down. -->
                <div class="col-12 lg:col-4 2xl:col-3 order-2">
                    <div class="position-sticky" style="top:3.3rem;">
                        <div class="card my-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Total') . '</h2>
                            <div class="card-body">' . $output_figures . '
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            ' . pg_save_bar_return_button() . '
                            ' . (!is_array($existing) ? '<button type="submit" name="submit_save" value="another" class="btn my-1 btn-outline theme-success"><i class="bi bi-plus-circle me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save and record another') . '</span></button>' : '') . '
                            <button type="submit" name="submit_save" value="save" data-pg-save-shortcut class="btn my-1 btn-solid theme-success"><i class="bi bi-check-circle me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string' => 'Save')) . '</span></button>
                        </div>
                    </div>
                </nav>
                </div>
                </div>
            </form>
        </div>
    </div>
</main>
' . get_date_picker_format() . pg_fields_script() . '
<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_typed_amount.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . '"></script>
<script>
(function () {
    var form = document.getElementById("erp_expense_form");
    if (!form) { return; }
    var comma = form.getAttribute("data-decimal-comma") === "1";
    var locale = document.documentElement.lang || undefined;

    // The same reading of a typed amount as erp_kurus(): two digits behind
    // the last separator make it the decimal point, a leading minus keeps its
    // sign. What erp_expense_number_typed() refuses reads as NaN.
    function kurus(value) {
        var text = String(value || "").replace(/\u00a0/g, " ").trim();
        if (text === "") { return null; }
        if (!/^-?\s*[0-9][0-9., ]*$/.test(text)) { return NaN; }
        var sign = text.charAt(0) === "-" ? -1 : 1;
        var raw = text.replace(/[^0-9.,]/g, "");
        if (thousandths() || (/[.,][0-9]{3,}$/.test(raw) && !/^[1-9][0-9]{0,2}[.,][0-9]{3}$/.test(raw))) {
            return sign * Math.floor(Math.round((window.pgTypedAmount(raw, { decimal: form.getAttribute("data-decimal-mark") }) || 0) * 1000) / 10);
        }
        var position = Math.max(raw.lastIndexOf("."), raw.lastIndexOf(","));
        if (position >= 0 && (raw.length - position - 1) <= 2) {
            var whole = raw.slice(0, position).replace(/[^0-9]/g, "") || "0";
            var fraction = (raw.slice(position + 1) + "00").slice(0, 2);
            return sign * (parseInt(whole, 10) * 100 + parseInt(fraction, 10));
        }
        return sign * parseInt(raw.replace(/[^0-9]/g, ""), 10) * 100;
    }
    // The same reading of a typed rate as erp_quantity_in(), which the save
    // uses: with both marks the last is the decimal one, a single point is
    // a decimal point, a single comma is one too unless it groups
    // thousands (1,500, never 0,385) on a store that writes a decimal point.
    function rate(value) {
        var text = String(value || "").replace(/\u00a0/g, " ").trim();
        if (text === "") { return 0; }
        if (!/^%?\s*[0-9][0-9., ]*\s*%?$/.test(text)) { return NaN; }
        var raw = text.replace(/[^0-9.,]/g, "");
        var dots = raw.split(".").length - 1;
        var commas = raw.split(",").length - 1;
        var mark = "";
        if (dots > 0 && commas > 0) {
            mark = raw.lastIndexOf(".") > raw.lastIndexOf(",") ? "." : ",";
        } else if (dots === 1) {
            mark = ".";
        } else if (commas === 1) {
            mark = (!comma && /^[1-9][0-9]{0,2},[0-9]{3}$/.test(raw)) ? "" : ",";
        }
        if (mark === "") { return parseFloat(raw.replace(/[^0-9]/g, "")); }
        var position = raw.lastIndexOf(mark);
        var whole = raw.slice(0, position).replace(/[^0-9]/g, "") || "0";
        var fraction = raw.slice(position + 1).replace(/[^0-9]/g, "") || "0";
        return parseFloat(whole + "." + fraction);
    }
    // The smallest unit of the chosen currency in hundredths: 100 for one
    // without decimals (pg_currency_minor_step()).
    var currencySteps = JSON.parse(form.getAttribute("data-currency-steps") || "{}") || {};
    function chosenCurrency() {
        return form.currency ? form.currency.value : ' . json_encode(erp_base_currency()) . ';
    }
    function smallestUnit() {
        return Number(currencySteps[chosenCurrency()]) || 1;
    }
    // Whether that currency writes three decimals (pg_currency_thousandths()).
    function thousandths() {
        return form.getAttribute("data-currency-thousandths").split(" ").indexOf(chosenCurrency()) > -1;
    }
    function money(value) {
        // A whole amount of a currency without a smaller unit prints none.
        var decimals = (smallestUnit() === 100 && value % 100 === 0) ? 0 : (thousandths() ? 3 : 2);
        return (value / 100).toLocaleString(locale, { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
    }
    // A rate at the three decimals it is kept with, and the tax at it, as
    // erp_apply_rate() works it out.
    function keptRate(percent) {
        return Math.round(percent * 1000) / 1000;
    }
    function taxAt(units, percent) {
        return Math.round(units * Math.round(percent * 1000) / 100000);
    }
    // The net and the tax as erp_expense_figures() works them out: in whole
    // units of a currency without decimals, unless a figure typed is not whole.
    function figures(amount, included, percent, typed, unit) {
        if (amount % unit !== 0 || (typed !== null && typed % unit !== 0)) { unit = 1; }
        if (typed !== null) { return [included ? amount - typed : amount, typed]; }
        var units = amount / unit;
        if (!included) { return [amount, taxAt(units, percent) * unit]; }
        // The net whose own tax comes to the total, as erp_split_gross().
        var near = Math.round(units * 100 / (100 + percent));
        var fits = [near, near - 1, near + 1].filter(function (net) { return net + taxAt(net, percent) === units; });
        var net = (fits.length ? fits[0] : near) * unit;
        return [net, amount - net];
    }
    function preview() {
        if (!form.amount) { return; }
        var amount = kurus(form.amount.value);
        var percent = rate(form.tax_rate.value);
        var typed = kurus(form.tax_amount.value);
        var included = form.includes_tax.checked;
        var allTax = form.tax_only.checked;
        var net, tax;
        if (amount === null || !(amount > 0) || !(percent >= 0 && percent < 100) || (allTax && !(keptRate(percent) > 0)) || (typed !== null && !(typed >= 0))) {
            form.querySelectorAll("#erp_expense_preview b").forEach(function (b) { b.textContent = "—"; });
            return;
        }
        var parts = allTax ? [0, amount] : figures(amount, included, percent, typed, smallestUnit());
        net = parts[0];
        tax = parts[1];
        form.querySelector("[data-part=net]").textContent = money(net);
        form.querySelector("[data-part=tax]").textContent = money(tax);
        form.querySelector("[data-part=total]").textContent = money(net + tax);
    }
    // The tax amount an expense was saved with belongs to its old figures:
    // once the amount or the rate changes, it is worked out again unless the
    // operator types one.
    if (form.tax_amount && form.querySelector("input[name=id]") && form.tax_amount.value !== "") {
        form.tax_amount.setAttribute("data-kept", "1");
    }
    ["amount", "tax_rate"].forEach(function (name) {
        if (!form[name]) { return; }
        form[name].addEventListener("input", function () {
            if (form.tax_amount && form.tax_amount.getAttribute("data-kept") === "1") {
                form.tax_amount.value = "";
                form.tax_amount.removeAttribute("data-kept");
            }
            preview();
        });
    });
    if (form.tax_amount) {
        form.tax_amount.addEventListener("input", function () {
            form.tax_amount.removeAttribute("data-kept");
            preview();
        });
    }
    if (form.includes_tax) { form.includes_tax.addEventListener("change", preview); }

    // An amount that is all tax has no net to include it in, no other tax
    // amount and no repeat: their fields go, and what the paper is asked for
    // and what it is not for come in their place.
    function taxOnly() {
        if (!form.tax_only) { return; }
        var on = form.tax_only.checked;
        form.querySelectorAll("[data-tax-only]").forEach(function (part) {
            part.hidden = (part.getAttribute("data-tax-only") === "on") !== on;
        });
        if (on) {
            form.tax_amount.value = "";
            form.tax_amount.removeAttribute("data-kept");
            if (form.repeat) { form.repeat.checked = false; }
        }
        preview();
    }
    if (form.tax_only) { form.tax_only.addEventListener("change", taxOnly); }

    // Paid now or later: only the fields of the choice are shown.
    function payment() {
        var now = form.querySelector("#pay_now");
        var later = document.getElementById("erp_expense_pay_later");
        var box = document.getElementById("erp_expense_pay_now");
        if (!now || !later || !box) { return; }
        box.hidden = !now.checked;
        later.hidden = now.checked;
        if (form.cash_account_id) { form.cash_account_id.required = now.checked; }
        // The next ones are written as paid only from the till this one is
        // paid from: with "pay later" there is none, so the switch goes.
        var repeatPay = document.getElementById("erp_expense_repeat_pay");
        if (repeatPay) {
            repeatPay.hidden = !now.checked;
            if (!now.checked && form.repeat_pay) { form.repeat_pay.checked = false; }
        }
    }
    form.querySelectorAll("input[name=pay]").forEach(function (radio) { radio.addEventListener("change", payment); });

    // A supplier picked from the list brings the tax number it had.
    var supplier = document.getElementById("supplier");
    var taxNumber = document.getElementById("supplier_tax_number");
    if (supplier && taxNumber) {
        supplier.addEventListener("change", function () {
            var option = document.querySelector("#erp_expense_suppliers option[value=\\"" + CSS.escape(supplier.value) + "\\"]");
            if (option && taxNumber.value === "" && option.getAttribute("data-tax-number")) {
                taxNumber.value = option.getAttribute("data-tax-number");
            }
        });
    }

    var currency = document.getElementById("currency");
    if (currency) {
        currency.addEventListener("change", function () {
            document.getElementById("erp_expense_currency_label").textContent = currency.value;
            preview();
        });
    }

    // The repeat fields only while repeating is asked for.
    var repeat = document.getElementById("repeat");
    var repeatFields = document.getElementById("erp_expense_repeat_fields");
    if (repeat && repeatFields) {
        var toggleRepeat = function () { repeatFields.hidden = !repeat.checked; };
        repeat.addEventListener("change", toggleRepeat);
        toggleRepeat();
    }

    // A new expense starts from the two switches of its category; the
    // operator can still change them, and a written expense keeps its own.
    var categorySelect = document.getElementById("category_id");
    var deductibleBox = document.getElementById("tax_deductible");
    var categoryDeductible = ' . (is_array($existing) ? 'null' : json_encode((object) $category_deductible)) . ';
    var behalfBox = document.getElementById("on_behalf");
    var categoryOnBehalf = ' . json_encode((object) $category_on_behalf) . ';
    // Set by hand, now or before a refused save, the mark stays with
    // whatever category is chosen next.
    var behalfByHand = !!behalfBox && !!categorySelect && behalfBox.checked !== !!categoryOnBehalf[categorySelect.value];
    if (behalfBox) {
        behalfBox.addEventListener("change", function (event) {
            if (event.isTrusted) {
                behalfByHand = true;
            }
        });
    }
    if (categorySelect && deductibleBox && categoryDeductible) {
        categorySelect.addEventListener("change", function () {
            if (!Object.prototype.hasOwnProperty.call(categoryDeductible, categorySelect.value)) {
                return;
            }
            var takenBack = !!categoryDeductible[categorySelect.value];
            // Held off by the mark, it is what the switch goes back to.
            if (deductibleBox.disabled) {
                deductibleBox.setAttribute("data-was-on", takenBack ? "1" : "0");
            } else {
                deductibleBox.checked = takenBack;
            }
            if (behalfBox && !behalfByHand) {
                behalfBox.checked = !!categoryOnBehalf[categorySelect.value];
                behalfBox.dispatchEvent(new Event("change"));
            }
        });
    }

    preview();
    taxOnly();
    payment();
})();
</script>' . erp_on_behalf_pair_script() . '
' .
    output_footer();

    $liveform->remove_form();

} else {

    validate_token_field();

    // Only a new expense: a change saved twice is the same change.
    if ($id === 0) {
        pg_form_saved_once_open('add_erp_expense');
    }

    // Every field of the form is one value. One posted as an array counts as
    // not given: (int) read an array category or till as record 1 and paid
    // from it, (string) wrote "Array" into the supplier and the description.
    pg_request_single_values(array('expense_date', 'category_id', 'supplier', 'supplier_tax_number', 'document_no', 'description', 'currency', 'exchange_rate',
        'amount', 'includes_tax', 'tax_rate', 'tax_amount', 'tax_only', 'tax_deductible', 'on_behalf', 'pay', 'cash_account_id', 'payment_method', 'paid_date', 'due_date',
        'repeat', 'repeat_every', 'repeat_due_days', 'repeat_end', 'repeat_pay', 'submit_save'));

    $liveform->add_fields_to_session();

    $date_in = function ($field) use ($liveform) {
        $value = trim((string) $liveform->get_field_value($field));

        if ($value === '') {
            return '';
        }

        return (validate_date($value) == false) ? false : prepare_form_data_for_input($value, 'date');
    };

    $expense_date = $paid ? (string) $existing['expense_date'] : $date_in('expense_date');

    if (($expense_date === false) || ($expense_date === '')) {
        $liveform->mark_error('expense_date', lang('Please enter a valid date.'));
        go($back);
    }

    $due_date = $date_in('due_date');
    $paid_date = $date_in('paid_date');

    if (($due_date === false) || ($paid_date === false)) {
        $liveform->mark_error(($due_date === false) ? 'due_date' : 'paid_date', lang('Please enter a valid date.'));
        go($back);
    }

    // A repeat's end date that is not a date is refused before anything is
    // saved: read as empty, it made the repeat run with no end.
    $repeat_asked = ($id === 0) && ((string) $liveform->get_field_value('repeat') !== '');
    $repeat_end = $repeat_asked ? $date_in('repeat_end') : '';

    if ($repeat_end === false) {
        $liveform->mark_error('repeat_end', lang('Please enter a valid date.'));
        go($back);
    }

    // The currency and the rate of its day, as a receipt reads them.
    $currency = $base;
    $exchange_rate = 1.0;
    $rate_date = $expense_date;
    $rate_source = 'base';

    if ($fx_on && !$paid) {
        $currency = strtoupper(trim((string) $liveform->get_field_value('currency')));
        $currency = ($currency !== '') ? $currency : $base;

        if ($currency !== $base) {
            // erp_fx_rate_in() keeps only digits and separators: 1e3 was read
            // as 13, -35 as 35, 1,5,0 as 15, and a word as no rate, so the
            // recorded one was taken in place of what was typed.
            if (!erp_fx_rate_typed_ok($liveform->get_field_value('exchange_rate'))) {
                $liveform->mark_error('exchange_rate', lang('Enter the exchange rate as a number.'));
                go($back);
            }

            // An expense opened again shows the rate it took; that figure
            // follows a changed date unless it was entered by hand.
            $kept = (is_array($existing) && (strtoupper((string) $existing['currency']) === $currency))
                ? array('rate' => (float) $existing['exchange_rate'], 'source' => (string) $existing['exchange_rate_source'])
                : array();
            $pick = erp_fx_rate_pick(erp_fx_rate_in($liveform->get_field_value('exchange_rate')), erp_fx_rate_for($currency, $expense_date), $expense_date, $kept);

            if (!$pick['missing']) {
                $exchange_rate = $pick['rate'];
                $rate_date = $pick['rate_date'];
                $rate_source = $pick['source'];
            } else {
                $liveform->mark_error('exchange_rate', lang(array(
                    'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates or enter the rate.',
                    'vars' => array(h($currency), prepare_form_data_for_output($expense_date, 'date')),
                )));
                go($back);
            }
        }
    } elseif (!$paid && is_array($existing)) {
        // Foreign currencies off draws no Currency box: a stored expense
        // keeps its own currency and rate, so one in another currency is
        // refused on save rather than rewritten in the home currency.
        $currency = strtoupper((string) $existing['currency']);
        $exchange_rate = (float) $existing['exchange_rate'];
        $rate_date = (string) $existing['exchange_rate_date'];
        $rate_source = (string) $existing['exchange_rate_source'];
    }

    $typed_tax = trim((string) $liveform->get_field_value('tax_amount'));

    // A value the readers below would cut down to its digits is refused,
    // never saved as some other figure.
    foreach (array('amount' => true, 'tax_rate' => false, 'tax_amount' => true) as $field => $signed) {
        if (!erp_expense_number_typed($liveform->get_field_value($field), $signed)) {
            $liveform->mark_error($field, ($field === 'tax_rate') ? lang('Enter the tax rate as a number between 0 and 100.') : lang('Enter the amount as a number.'));
            go($back);
        }
    }

    foreach (array('amount' => array(lang('Amount'), 'total_amount'), 'tax_amount' => array(erp_tax_label('amount'), 'tax_amount')) as $field => $of) {
        $typed_amount = erp_kurus($liveform->get_field_value($field), $currency);
        if ((($refusal = erp_amount_too_large_refusal($typed_amount)) !== '')
            || (($refusal = pg_money_fraction_refusal($of[0], $typed_amount, $currency, is_array($existing) ? $existing[$of[1]] : null, $liveform->get_field_value($field))) !== '')) {
            $liveform->mark_error($field, h($refusal));
            go($back);
        }
    }
    $pay = $can_cash && ((string) $liveform->get_field_value('pay') === '1');

    $result = erp_expense_save(array(
        'expense_date' => $expense_date,
        'category_id' => (int) $liveform->get_field_value('category_id'),
        'supplier' => (string) $liveform->get_field_value('supplier'),
        'supplier_tax_number' => (string) $liveform->get_field_value('supplier_tax_number'),
        'document_no' => (string) $liveform->get_field_value('document_no'),
        'description' => (string) $liveform->get_field_value('description'),
        'currency' => $currency,
        'exchange_rate' => $exchange_rate,
        'exchange_rate_date' => $rate_date,
        'exchange_rate_source' => $rate_source,
        'amount' => erp_kurus($liveform->get_field_value('amount'), $currency),
        'includes_tax' => ((string) $liveform->get_field_value('includes_tax') !== ''),
        'tax_rate' => erp_quantity_in($liveform->get_field_value('tax_rate')),
        'tax_amount' => ($typed_tax !== '') ? erp_kurus($typed_tax, $currency) : null,
        'tax_only' => ((string) $liveform->get_field_value('tax_only') !== ''),
        'tax_deductible' => ((string) $liveform->get_field_value('tax_deductible') !== ''),
        'due_date' => $pay ? '' : (string) $due_date,
        'pay' => $pay,
        'cash_account_id' => (int) $liveform->get_field_value('cash_account_id'),
        'payment_method' => (string) $liveform->get_field_value('payment_method'),
        'paid_date' => ($paid_date !== '') ? $paid_date : $expense_date,
    ) + (erp_on_behalf_ready('erp_expenses') ? array('on_behalf' => ((string) $liveform->get_field_value('on_behalf') !== '')) : array()), (int) $user['id'], $id);

    if (!$result['success']) {
        $liveform->mark_error(($result['field'] !== '') ? $result['field'] : '_error', h($result['error']));
        go($back);
    }

    $saved_id = (int) $result['id'];
    $another = ((string) ($_POST['submit_save'] ?? '') === 'another');

    // Repeating, asked for on a new expense. A repeat that cannot be saved
    // does not cost the operator the expense; the view says why.
    $repeat_warning = '';

    if ($repeat_asked && erp_expense_recurring_ready()) {
        $repeat = erp_expense_recurrence_create($saved_id, array(
            'every_months' => (int) $liveform->get_field_value('repeat_every'),
            'due_days' => (int) $liveform->get_field_value('repeat_due_days'),
            'pay' => $pay && ((string) $liveform->get_field_value('repeat_pay') !== ''),
            'cash_account_id' => (int) $liveform->get_field_value('cash_account_id'),
            'payment_method' => (string) $liveform->get_field_value('payment_method'),
            'end_date' => (string) $repeat_end,
        ), (int) $user['id']);

        if (!$repeat['success']) {
            $repeat_warning = $repeat['error'];
        }
    }

    // The receipt's file goes after the expense is safely in: a file that
    // cannot be kept does not cost the operator the expense.
    $file_warning = '';

    if (isset($_FILES['receipt_file']) && ((int) ($_FILES['receipt_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)) {
        $attached = erp_expense_attach($saved_id, $_FILES['receipt_file'], (int) $user['id']);

        if (!$attached['success']) {
            $file_warning = $attached['error'];
        }
    }

    log_activity(($id > 0) ? lang('erp expense was changed') : lang('erp expense was recorded'), $_SESSION['sessionusername']);

    $liveform->remove_form();

    if ($another && ($file_warning === '') && ($repeat_warning === '')) {
        $liveform_next = new liveform('add_erp_expense');
        $liveform_next->add_notice(h(lang(array('string' => 'Expense #{var:1} recorded; enter the next one below.', 'vars' => $saved_id))) . ' <a class="alert-link" href="edit_erp_expense.php?id=' . $saved_id . '">' . lang('Open the expense') . '</a>');
        if ($id === 0) {
            pg_form_saved_once_remember('add_erp_expense', PATH . SOFTWARE_DIRECTORY . '/add_erp_expense.php', 'add_erp_expense');
        }
        go(PATH . SOFTWARE_DIRECTORY . '/add_erp_expense.php');
    }

    $liveform_view = new liveform('edit_erp_expense');
    $liveform_view->add_notice(($id > 0) ? lang('The expense was saved.') : lang('The expense was recorded.'));

    if ($file_warning !== '') {
        $liveform_view->add_warning(h(lang('The expense was saved, but its file was not kept:') . ' ' . $file_warning));
    }

    if ($repeat_warning !== '') {
        $liveform_view->add_warning(h(lang('The expense was saved, but it does not repeat:') . ' ' . $repeat_warning));
    }

    if ($id === 0) {
        pg_form_saved_once_remember('add_erp_expense', PATH . SOFTWARE_DIRECTORY . '/edit_erp_expense.php?id=' . $saved_id . $send_to_query, 'edit_erp_expense');
    }

    go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_expense.php?id=' . $saved_id . $send_to_query);
}
