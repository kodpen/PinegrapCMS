<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - create an account.
 *
 * An opening balance can be entered here and is written as a movement rather
 * than onto the balance directly, so where the figure came from stays readable
 * a year later.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
// A form that only creates: the read-only accountant is told on arrival,
// not after filling it in.
if (!validate_erp_access($user, 'write')) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
include_once('liveform.class.php');
$liveform = new liveform('add_erp_account');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_accounts.php';

// If the form has not been submitted yet, then show it.
if (!$_POST) {

    // Defaults, applied only on the first visit so a failed save comes back
    // holding what the user typed rather than the defaults.
    if ($liveform->field_in_session('kind') == false) {
        $liveform->assign_field_value('kind', 'customer');
        $liveform->assign_field_value('status', 'active');
        $liveform->assign_field_value('is_person', '1');
        $liveform->assign_field_value('opening_amount', '0');
        $liveform->assign_field_value('opening_date', prepare_form_data_for_output(date('Y-m-d'), 'date'));
        $liveform->assign_field_value('currency', erp_base_currency());
        $liveform->assign_field_value('overdue_notify_customer', '1');
        $liveform->assign_field_value('invoice_mail', '1');
        $liveform->assign_field_value('contact_id', '0');
        $liveform->assign_field_value('country_code', erp_default_country_code());

        // Opened from a contact's screen: the form comes filled in from the
        // card, the way the order bridge would fill it, for the operator to
        // check before it is saved. A contact that already has an account is
        // sent to that account instead of getting a second one. One value
        // only: an array (?contact_id[]=x) cast to 1 and filled in the first
        // contact.
        $from_contact = is_scalar($_GET['contact_id'] ?? null) ? (int) $_GET['contact_id'] : 0;

        if ($from_contact > 0) {
            $existing_id = (int) db_value("SELECT id FROM erp_accounts WHERE contact_id = '" . $from_contact . "' ORDER BY id ASC LIMIT 1");

            if ($existing_id > 0) {
                $liveform->remove_form();
                $liveform_edit = new liveform('edit_erp_account');
                $liveform_edit->add_notice(lang('This contact already has an account; this is it.'));
                go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . $existing_id);
            }

            // Opened from an order's documents card: what the card leaves
            // empty comes from that order's billing block, as the order's
            // first invoice would open the account (erp_account_data_for_contact()).
            // Only an order of this contact counts.
            $from_order = is_scalar($_GET['order_id'] ?? null) ? (int) $_GET['order_id'] : 0;
            $order = ($from_order > 0)
                ? db_item("SELECT * FROM orders WHERE id = '" . $from_order . "' AND contact_id = '" . $from_contact . "' LIMIT 1")
                : null;

            // A contact the viewer may not open is named on the form and no
            // more; the order's own billing block still fills it for who may
            // open the order. The save takes the rest from the contact.
            if (erp_contact_search_scope($user, $from_contact) === 'all') {
                $prefill = erp_account_data_for_contact($from_contact, is_array($order) ? $order : null);
            } else {
                $prefill = erp_account_data_from_contact($from_contact);

                if (is_array($prefill)) {
                    $prefill = erp_account_data_names_only($prefill);

                    if (is_array($order) && USER_MANAGE_ECOMMERCE) {
                        $prefill = erp_account_data_with_order($prefill, $order, $from_contact);
                    }
                }
            }

            if (is_array($prefill)) {
                foreach (array('title', 'tax_number', 'tax_office', 'email', 'phone', 'address', 'district', 'city', 'state', 'postcode', 'language') as $field) {
                    $liveform->assign_field_value($field, (string) ($prefill[$field] ?? ''));
                }
                $liveform->assign_field_value('is_person', $prefill['is_person'] ? '1' : '0');
                $liveform->assign_field_value('country_code', strtoupper(trim((string) ($prefill['country_code'] ?? erp_default_country_code()))));
                $liveform->assign_field_value('contact_id', (string) $from_contact);
            }
        }
    }

    $connected = erp_connected_records(0, (int) $liveform->get_field_value('contact_id'), $user);

    echo
    pg_page_shell([
        'title' => lang('Create Account'),
        'extra classes' => 'erp erp_accounts pg-measure-edit',
        'icon' => 'erp',
        'heading' => lang('Create Account'),
        'heading_description' => lang('Add a customer or a supplier, with an opening balance if they already owe or are owed.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_accounts.php'),
        'breadcrumb' => array(
            array('label' => lang('Accounts'), 'url' => $list_url),
            array('label' => lang('Create Account')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
        </div>
    </div>

    <form name="form" action="add_erp_account.php" method="post">
        ' . get_token_field() . pg_form_saved_once_field() . '
        <div class="row">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                ' . erp_account_form_cards($liveform, true, false, $connected, null, false) . '
            </div>

            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <div class="position-sticky" style="top:3.3rem;">
                    ' . erp_account_form_notes_card($liveform) . '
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

// Otherwise the form has been submitted so process it.
} else {

    validate_token_field();
    pg_form_saved_once_open('add_erp_account');

    // Every field of the form is one value. One posted as an array counts as
    // not given: (string) wrote "Array" onto the card with a notice.
    pg_request_single_values(erp_account_form_single_fields());

    $liveform->add_fields_to_session();

    $liveform->validate_required_field('title', lang(array('string' => '{var:1} is required', 'vars' => lang('Name'))));
    $country_code = erp_account_form_country($liveform);
    erp_account_form_check_formats($liveform, $country_code);
    erp_account_form_check_tax_number_taken($liveform, $country_code);
    $vat_said = erp_account_form_check_vat($liveform, $country_code);

    list($payment_days, $overdue_notify_days) = erp_account_form_check_days($liveform);

    $opening_amount = trim((string) $liveform->get_field_value('opening_amount'));
    $opening_date = trim((string) $liveform->get_field_value('opening_date'));

    if (($opening_amount !== '') && !erp_amount_text_valid($opening_amount)) {
        $liveform->mark_error('opening_amount', lang('Please enter a valid amount.'));
    }

    if (($opening_date !== '') && (validate_date($opening_date) == false)) {
        $liveform->mark_error('opening_date', lang('Please enter a valid date.'));
    }

    // The account's currency: the base unless foreign currency is on and an
    // allowed code was chosen.
    $currency = erp_base_currency();
    if (erp_fx_enabled()) {
        $chosen = strtoupper(trim((string) $liveform->get_field_value('currency')));
        if ($chosen !== '') {
            if (!erp_fx_currency_allowed($chosen)) {
                $liveform->mark_error('currency', lang('That currency is not enabled for the ERP.'));
            }
            $currency = $chosen;
        }
    }

    // A foreign-currency opening figure is booked at the recorded rate of
    // its date; without one the account cannot be opened in that currency.
    $opening = erp_kurus($opening_amount, $currency);
    $opening_date_sql = ($opening_date !== '') ? prepare_form_data_for_input($opening_date, 'date') : date('Y-m-d');
    $opening_rate = array('rate' => 1.0, 'rate_date' => $opening_date_sql, 'source' => 'base');

    // A figure past the integer bound was cast to a random number on the
    // ledger row; checked again below at the opening rate.
    if (($opening !== 0) && !$liveform->check_field_error('opening_amount') && (($refusal = erp_account_opening_refusal($opening)) !== '')) {
        $liveform->mark_error('opening_amount', $refusal);
    }

    if (!$liveform->check_field_error('opening_amount') && (($refusal = pg_money_fraction_refusal(lang('Opening Balance'), $opening, $currency, null, $opening_amount)) !== '')) {
        $liveform->mark_error('opening_amount', h($refusal));
    }

    // The opening entry is refused in a locked period. Asked before the card
    // is saved: refused after it, the account stayed without its opening
    // balance, which only the Opening balances screen could then enter.
    if (($opening !== 0) && ($liveform->check_form_errors() == false) && (($refusal = erp_lock_refusal($opening_date_sql)) !== '')) {
        $liveform->mark_error('opening_date', $refusal);
    }

    if (($opening !== 0) && ($currency !== erp_base_currency()) && ($liveform->check_form_errors() == false)) {
        $opening_rate = erp_fx_rate_for($currency, $opening_date_sql);
        if (!is_array($opening_rate)) {
            $liveform->mark_error('opening_amount', lang(array(
                'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates, or create the account with 0 and enter the balance under Accounts, Opening balances, where a rate can be typed.',
                'vars' => array($currency, prepare_form_data_for_output($opening_date_sql, 'date')),
            )));
        } elseif (($refusal = erp_account_opening_refusal($opening, (float) $opening_rate['rate'])) !== '') {
            $liveform->mark_error('opening_amount', $refusal);
        }
    }

    // A contact that already belongs to another account refuses the save
    // before anything is written.
    erp_account_form_let_gone_contact_go($liveform, 0);
    $contact_id = max(0, (int) $liveform->get_field_value('contact_id'));

    if ($contact_id > 0) {
        $other = db_item("SELECT id, title FROM erp_accounts WHERE contact_id = '" . $contact_id . "' LIMIT 1");

        if (is_array($other)) {
            $liveform->mark_error('contact_id', lang(array('string' => 'This contact is already linked to the account "{var:1}". Unlink it there first.', 'vars' => h($other['title']))));
        }
    }

    if ($liveform->check_form_errors() == true) {
        go(PATH . SOFTWARE_DIRECTORY . '/add_erp_account.php');
    }

    // An empty country choice takes the store's country. What was left empty
    // comes from the contact, after the checks: a refused save shows only
    // what was typed.
    $fields = erp_account_data_filled_from_contact(erp_account_form_save_fields($liveform, $country_code, $currency, $contact_id,
        $payment_days, $overdue_notify_days, erp_default_country_code()), $contact_id, $left_out);
    $typed_number = trim((string) $liveform->get_field_value('tax_number'));
    $result = erp_account_save(array('id' => 0) + $fields + array('created_by' => (int) $user['id']));

    if (!$result['success']) {
        $liveform->mark_error('_error', h($result['error']));
        go(PATH . SOFTWARE_DIRECTORY . '/add_erp_account.php');
    }

    // The mirror on the contact, so its screen finds the account.
    if ($contact_id > 0) {
        erp_account_link_contact((int) $result['id'], $contact_id);
    }

    if ($opening !== 0) {
        $opened = erp_account_open(array(
            'account_id' => $result['id'],
            'amount' => $opening,
            'doc_date' => $opening_date_sql,
            'currency' => $currency,
            'exchange_rate' => $opening_rate['rate'],
            'exchange_rate_date' => $opening_rate['rate_date'],
            'exchange_rate_source' => $opening_rate['source'],
            'created_by' => (int) $user['id'],
        ));

        // The account itself is saved by now, so a refused opening balance is
        // reported against the account rather than losing the whole entry.
        if (!$opened['success']) {
            $liveform->remove_form();
            $liveform_edit = new liveform('edit_erp_account');
            $liveform_edit->mark_error('_error', $opened['error']);
            if ($left_out !== '') {
                $liveform_edit->add_warning($left_out);
            }
            pg_form_saved_once_remember('add_erp_account', PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . (int) $result['id'], 'edit_erp_account');
            go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . (int) $result['id']);
        }
    }

    log_activity(lang(array('string' => 'erp account ({var:1}) was created', 'vars' => $liveform->get_field_value('title'))), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_list = new liveform('erp_accounts');
    $liveform_list->add_notice(lang('The account has been created.'));

    // A number the contact gave is asked about like a typed one, now that the
    // account stands.
    if (($typed_number === '') && ($fields['tax_number'] !== '')) {
        $vat_said = erp_account_vat_answer($fields['tax_number'], $fields['country_code']);
    }

    if ($left_out !== '') {
        $liveform_list->add_warning($left_out);
    }

    if ($vat_said['notice'] !== '') {
        $liveform_list->add_notice($vat_said['notice']);
    }

    if ($vat_said['warning'] !== '') {
        $liveform_list->add_warning($vat_said['warning']);
    }

    pg_form_saved_once_remember('add_erp_account', PATH . SOFTWARE_DIRECTORY . '/erp_accounts.php', 'erp_accounts');
    go(PATH . SOFTWARE_DIRECTORY . '/erp_accounts.php');
}
