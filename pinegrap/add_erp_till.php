<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - open a till or a bank account.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/till_form.php');
include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
$liveform = new liveform('add_erp_till');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cash.php';

if (!$_POST) {

    if ($liveform->field_in_session('kind') == false) {
        $liveform->assign_field_value('kind', 'cash');
        $liveform->assign_field_value('is_active', '1');
        $liveform->assign_field_value('opening_balance', '0');
        $liveform->assign_field_value('currency', erp_base_currency());
    }

    // The way from a form that found no till in its currency names it.
    if (is_string($_GET['currency'] ?? null) && erp_fx_enabled() && erp_fx_currency_allowed($_GET['currency'])) {
        $liveform->assign_field_value('currency', strtoupper(trim($_GET['currency'])));
    }

    echo
    pg_page_shell([
        'title' => lang('Open a Till'),
        'extra classes' => 'erp erp_cash pg-measure-edit',
        'icon' => 'erp',
        'heading' => lang('Open a Till'),
        'heading_description' => lang('Add somewhere money is kept: a cash drawer, a bank account or a card terminal.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_cash.php'),
        'breadcrumb' => array(
            array('label' => lang('Cash and Bank'), 'url' => $list_url),
            array('label' => lang('Open a Till')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '

    <form name="form" action="add_erp_till.php" method="post">
        ' . get_token_field() . pg_form_saved_once_field() . '
        <div class="row">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                ' . erp_till_form_cards($liveform, false, false) . '
            </div>
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <!-- 3.3rem: the fixed control panel header covers the top of the window. -->
                <div class="position-sticky" style="top:3.3rem;">' . erp_till_form_status_card($liveform) . '
                </div>
            </div>
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            <button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success"><i class="bi bi-plus-circle me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string' => 'Create')) . '</span></button>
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
    pg_form_saved_once_open('add_erp_till');

    // Every field of the form is one value. One posted as an array counts as
    // not given: (string) wrote "Array" into the name, bank or IBAN.
    pg_request_single_values(array('name', 'kind', 'currency', 'is_active', 'bank_name', 'iban', 'opening_balance'));

    $liveform->add_fields_to_session();

    $liveform->validate_required_field('name', lang(array('string' => '{var:1} is required', 'vars' => lang('Name'))));

    // A typo in the opening figure would be saved as 0, and an IBAN with a
    // wrong check digit would be kept: both are refused on their field.
    if (($refusal = erp_till_opening_refusal($liveform->get_field_value('opening_balance'))) !== '') {
        $liveform->mark_error('opening_balance', $refusal);
    }
    if (($refusal = erp_till_iban_refusal($liveform->get_field_value('iban'))) !== '') {
        $liveform->mark_error('iban', $refusal);
    }

    // A passive till is in no total, so it opens empty or active.
    if (($refusal = erp_till_passive_refusal(1, (string) $liveform->get_field_value('is_active'), erp_kurus($liveform->get_field_value('opening_balance')))) !== '') {
        $liveform->mark_error('is_active', $refusal);
    }

    if ($liveform->check_form_errors() == true) {
        go(PATH . SOFTWARE_DIRECTORY . '/add_erp_till.php');
    }

    $kinds = array('cash', 'bank', 'pos', 'credit_card');
    $kind = in_array($liveform->get_field_value('kind'), $kinds, true) ? $liveform->get_field_value('kind') : 'cash';

    // The base currency unless foreign currency is on and an allowed code was chosen.
    $currency = erp_base_currency();
    if (erp_fx_enabled()) {
        $chosen = strtoupper(trim((string) $liveform->get_field_value('currency')));
        if ($chosen !== '') {
            if (!erp_fx_currency_allowed($chosen)) {
                $liveform->mark_error('currency', lang('That currency is not enabled for the ERP.'));
                go(PATH . SOFTWARE_DIRECTORY . '/add_erp_till.php');
            }
            $currency = $chosen;
        }
    }

    if (($refusal = pg_money_fraction_refusal(lang('Opening Balance'), erp_kurus($liveform->get_field_value('opening_balance'), $currency), $currency, null, $liveform->get_field_value('opening_balance'))) !== '') {
        $liveform->mark_error('opening_balance', h($refusal));
        go(PATH . SOFTWARE_DIRECTORY . '/add_erp_till.php');
    }

    erp_query("INSERT INTO erp_cash_accounts SET
        name = '" . escape(trim((string) $liveform->get_field_value('name'))) . "',
        kind = '" . escape($kind) . "',
        currency = '" . escape($currency) . "',
        iban = '" . escape(erp_till_iban_normalise($liveform->get_field_value('iban'))) . "',
        bank_name = '" . escape(trim((string) $liveform->get_field_value('bank_name'))) . "',
        opening_balance = '" . erp_kurus($liveform->get_field_value('opening_balance'), $currency) . "',
        is_active = '" . (($liveform->get_field_value('is_active') === '0') ? 0 : 1) . "',
        created_at = '" . time() . "',
        updated_at = '" . time() . "'");

    $till_id = (int) mysqli_insert_id(db::$con);

    // The opening figure is a column rather than a movement, so the balance is
    // derived again rather than nudged.
    erp_cash_refresh_balance($till_id);

    log_activity(lang(array('string' => 'erp till ({var:1}) was opened', 'vars' => $liveform->get_field_value('name'))), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_list = new liveform('erp_cash');
    $liveform_list->add_notice(lang('The till has been opened.'));

    pg_form_saved_once_remember('add_erp_till', PATH . SOFTWARE_DIRECTORY . '/erp_cash.php', 'erp_cash');
    go(PATH . SOFTWARE_DIRECTORY . '/erp_cash.php');
}
