<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - edit an account, and read its statement.
 *
 * There is no delete button. An account with movements behind it is what a
 * balance is made of, and removing it would silently rewrite figures that have
 * already been reported. An account that should no longer be used is set to
 * passive instead, which keeps its history readable.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/account_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_opened_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/statement_print.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/statement_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/time_rates_cards.php');
include_once('liveform.class.php');
$liveform = new liveform('edit_erp_account');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_accounts.php';

// The filtered list the account was opened from: the back arrow, the
// breadcrumb, Save and every reload of this screen keep it.
$send_to = pg_send_to_url('');
$send_to_query = ($send_to !== '') ? '&send_to=' . urlencode($send_to) : '';
$self_action = h('edit_erp_account.php' . (($send_to !== '') ? '?send_to=' . urlencode($send_to) : ''));

// If the form has not been submitted yet, then show it.
if (!$_POST) {

    // One number: an array (?id[]=x) cast to 1 and opened the first account.
    $account_id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;
    $account = ($account_id > 0) ? erp_account($account_id) : null;

    if (!is_array($account)) {
        output_error(lang('The account could not be found.') . ' <a href="' . h($list_url) . '">' . lang('Accounts') . '</a>');
        exit();
    }

    // Pre-populate the fields, but only when the form is not already carrying
    // what the user typed into a save that came back with an error.
    if ($liveform->field_in_session('id') == false) {
        $liveform->assign_field_value('id', (string) $account_id);
        $liveform->assign_field_value('title', $account['title']);
        $liveform->assign_field_value('kind', $account['kind']);
        $liveform->assign_field_value('status', $account['status']);
        $liveform->assign_field_value('is_person', ((int) $account['is_person'] === 1) ? '1' : '0');
        $liveform->assign_field_value('tax_number', $account['tax_number']);
        $liveform->assign_field_value('tax_office', $account['tax_office']);
        $liveform->assign_field_value('email', pg_privacy_shown_address($account['email']));
        $liveform->assign_field_value('phone', $account['phone']);
        $liveform->assign_field_value('address', $account['address']);
        $liveform->assign_field_value('district', $account['district']);
        $liveform->assign_field_value('city', $account['city']);
        $liveform->assign_field_value('state', (string) ($account['state'] ?? ''));
        $liveform->assign_field_value('postcode', $account['postcode']);
        $liveform->assign_field_value('country_code', strtoupper(trim((string) $account['country_code'])));
        $liveform->assign_field_value('notes', $account['notes']);
        $liveform->assign_field_value('payment_days', (string) (int) ($account['payment_days'] ?? 0));
        $liveform->assign_field_value('overdue_notify_days', (string) (int) ($account['overdue_notify_days'] ?? 0));
        $liveform->assign_field_value('lead_days', (string) (int) ($account['lead_days'] ?? 0));
        $liveform->assign_field_value('language', erp_account_language_known($account['language'] ?? ''));
        // On until the column arrives, which is also what the upgrade writes.
        $liveform->assign_field_value('overdue_notify_customer', ((int) ($account['overdue_notify_customer'] ?? 1) === 1) ? '1' : '');
        $liveform->assign_field_value('invoice_email', (string) ($account['invoice_email'] ?? ''));
        $liveform->assign_field_value('invoice_mail', ((int) ($account['invoice_mail'] ?? 1) === 1) ? '1' : '');
        $liveform->assign_field_value('credit_limit', function_exists('erp_credit_input_value') ? erp_credit_input_value((int) ($account['credit_limit'] ?? 0)) : '');
        $liveform->assign_field_value('currency', strtoupper(trim((string) $account['currency'])));
        $contact_shown = erp_account_form_contact_shown($account);
        $liveform->assign_field_value('contact_id', (string) $contact_shown);
        $liveform->assign_field_value('opened_values', pg_form_opened_text(array('contact_id' => $contact_shown) + $account, erp_account_form_opened_kinds()));
    }

    // The contact the form is carrying: the linked one on a fresh visit, the
    // one just picked when a save came back refused.
    $connected = erp_connected_records($account_id, (int) $liveform->get_field_value('contact_id'), $user);

    $readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;

    $account_currency = strtoupper(trim((string) $account['currency']));
    $movement_count = (int) db_value("SELECT COUNT(*) FROM erp_account_transactions WHERE account_id = '" . $account_id . "'");
    $has_movements = ($movement_count > 0);

    // The own-currency position beside the base one, for an account kept in
    // another currency.
    $output_balance_fc = '';
    if (erp_fx_enabled() && (erp_account_own_currency($account_currency) !== erp_base_currency())) {
        $balance_fc = (int) $account['balance_fc'];
        $output_balance_fc = '<span class="fg-secondary">' . h(erp_balance_fc_text($balance_fc, $account['balance'], $account_currency)) . '</span>';
    }

    // The account's card at the e-document provider, when the provider hands
    // its cards over: linked and the same, linked and different, or none yet.
    $output_card_sync = '';
    $card_provider = function_exists('erp_edoc_accounts_provider') ? erp_edoc_accounts_provider() : '';

    if ($card_provider !== '') {
        $card_label = (string) erp_edoc_info($card_provider)['label'];
        $card_row = erp_edoc_account_card_of($card_provider, $account_id);

        if ($card_row !== null) {
            $card_diff = erp_edoc_account_diff(erp_edoc_account_erp_card($account), erp_edoc_account_stored_card($card_row));
            $output_card_sync = '<a class="btn btn-sm btn-outline theme-secondary m-1" href="erp_account_sync_item.php?id=' . (int) $card_row['id'] . '"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>'
                . h(empty($card_diff)
                    ? lang(array('string' => 'Card at {var:1}: the same', 'vars' => $card_label))
                    : lang(array('string' => 'Card at {var:1}: {var:2} difference(s)', 'vars' => array($card_label, count($card_diff)))))
                . '</a>';
        } else {
            $output_card_sync = '<a class="btn btn-sm btn-outline theme-secondary m-1" href="erp_account_sync_item.php?account_id=' . $account_id . '"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'No card at {var:1}', 'vars' => $card_label))) . '</a>';
        }
    }

    // What the exchange rates left for each currency whose movements are at
    // zero, a line each, and one press writes it.
    $output_fx_square = '';
    $output_fx_square_form = '';
    $fx_square = erp_fx_square_lines($account);

    foreach ($fx_square['lines'] as $at => $line) {
        // One press settles a currency, under the last line of it.
        $output_fx_square .= '<div class="d-flex flex-column align-items-start gap-3"><span>' . h(erp_fx_square_line_text($line) . ' ' . erp_fx_square_line_day($line)) . '</span>'
            . (($readonly || (($fx_square['lines'][$at + 1]['currency'] ?? '') === $line['currency'])) ? '' : '<button type="submit" form="erp_fx_square_form" name="fx_currency" value="' . h($line['currency']) . '" class="pg-button pg-button-quiet pg-button-sm">'
                . '<i class="bi bi-currency-exchange" aria-hidden="true"></i>' . h(($line['type'] === 'mixed') ? lang('Take the exchange difference back') : lang('Write the exchange difference')) . '</button>') . '</div>';
    }

    if (!empty($fx_square['open'])) {
        $output_fx_square .= '<span class="fg-secondary">' . h(lang(array(
            'string' => 'No exchange difference is offered for {var:1}: the movements in it are not at zero, so what is left there is still open.',
            'vars' => implode(', ', $fx_square['open']),
        ))) . '</span>';
    }

    if (!empty($fx_square['lines']) && !$readonly) {
        // Outside the account form, which its buttons stand in.
        $output_fx_square_form = '
    <form id="erp_fx_square_form" action="' . $self_action . '" method="post">
        ' . get_token_field() . '
        <input type="hidden" name="id" value="' . $account_id . '">
        <input type="hidden" name="step" value="fx_square">
    </form>';
    }

    if ($output_fx_square !== '') {
        $output_fx_square = '<div class="d-flex flex-column align-items-start gap-5 small">' . $output_fx_square . '</div>';
    }

    $balance = (int) $account['balance'];
    $balance_class = ($balance > 0) ? 'fg-success' : (($balance < 0) ? 'fg-danger' : 'fg-secondary');
    // Saying which way round it is beats a minus sign the reader has to read
    // the sign convention off.
    $balance_side = ($balance > 0) ? lang('owes you') : (($balance < 0) ? lang('you owe') : '');

    // Money no invoice has taken, which the balance does not tell apart, and
    // the invoices some of it still stands on after a return.
    $output_held = erp_over_allocated_account_html(erp_over_allocated_account($account_id));

    // Deposits to be given back, a line of their own each currency.
    foreach (array('sales', 'purchase') as $deposit_direction) {
        $output_held .= erp_held_deposit_html(erp_held_deposit_rows(array($account_id), $deposit_direction), $deposit_direction);
    }

    // The refunds whose money still pays one of its invoices.
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_elsewhere.php');
    $may_free = !$readonly && erp_can_record_receipt();
    $output_refunded = erp_refund_elsewhere_html(erp_refund_elsewhere_notes($account_id), true, $may_free);
    $output_refunded_form = (($output_refunded !== '') && $may_free) ? erp_refund_elsewhere_form($account_id) : '';

    // The credit limit beside the balance: what is left of it, or by how
    // much the account is over.
    $output_credit = '';
    $credit_state = function_exists('erp_credit_state') ? erp_credit_state($account) : null;

    if ($credit_state !== null) {
        $output_credit = '<div class="small mt-3 ' . ($credit_state['over'] ? 'fg-danger fw-bold' : 'fg-secondary') . '">'
            . '<i class="bi bi-speedometer2 me-1" aria-hidden="true"></i>'
            . h($credit_state['over']
                ? lang(array('string' => 'Credit limit {var:1}, over by {var:2}', 'vars' => array(erp_money_out($credit_state['limit']), erp_money_out($credit_state['owed'] - $credit_state['limit']))))
                : lang(array('string' => 'Credit limit {var:1}, {var:2} left', 'vars' => array(erp_money_out($credit_state['limit']), erp_money_out($credit_state['available'])))))
            . '</div>';

        // The balance above has the deposit taken off and holds the invoices
        // of paid orders until their receipt is recorded, so it is not the
        // debt the limit weighs: the figures are said side by side.
        if (($credit_state['deposit'] > 0) || ($credit_state['paid'] > 0)) {
            $output_credit .= '<dl class="pg-kv mt-3 mb-0" id="erp_account_credit_weighed">
                            <dt>' . lang('Owed, as the limit counts it') . '</dt><dd>' . h(erp_money_out($credit_state['owed'])) . '</dd>
                            ' . (($credit_state['deposit'] > 0) ? '<dt>' . lang('Deposit held') . '</dt><dd>' . h(erp_money_out($credit_state['deposit'])) . '</dd>' : '') . '
                            ' . (($credit_state['paid'] > 0) ? '<dt>' . lang('Paid orders without a receipt yet') . '</dt><dd>' . h(erp_money_out($credit_state['paid'])) . '</dd>' : '') . '
                        </dl>';
        }
    }

    // What the account has run up in late payment fees this year, with the
    // button that writes it on an invoice draft (includes/erp/late_fee.php).
    // The status column stands inside the account form, so the panel's own
    // form is printed after it and the button names that form. late_fee_from
    // is the start the panel's own link chose.
    $late_fee_from = function_exists('erp_late_fee_day') ? erp_late_fee_day($_GET['late_fee_from'] ?? '') : '';
    $output_late_fee = function_exists('erp_late_fee_panel') ? erp_late_fee_panel($account, '', '', 'account', 'erp_late_fee_form', $late_fee_from) : '';
    $output_late_fee_form = (strpos($output_late_fee, 'form="erp_late_fee_form"') !== false)
        ? erp_late_fee_form($account_id, '', '', 'account', 'erp_late_fee_form', '', $late_fee_from) : '';

    // ------------------------------------------------------------ statement
    //
    // Deliberately not a sortable list: a statement is read down the page in date
    // order because each line's balance is the one before it plus this line.
    // Sorting it by any other column turns that column of figures into
    // nonsense, so the ordering is not the reader's to change.
    // An account of many movements shows its latest, the older ones on request.
    $statement_shown = erp_statement_card_shown($_GET['movements'] ?? null, $movement_count);
    $statement = erp_statement_card($account_id, $statement_shown);
    $output_statement_rows = erp_statement_card_carried_html($statement);

    foreach ($statement['rows'] as $row) {
        // The total owed, between the payments and the deposits.
        if (!empty($row['heading'])) {
            $output_statement_rows .= '
            <tr class="fw-bold" data-pg-sort-fixed>
                <td class="align-middle" colspan="4">' . h($row['description']) . '</td>
                <td class="align-middle text-end">' . h(erp_money_out((int) $row['running_balance'])) . '</td>
            </tr>';
            continue;
        }

        $is_debit = ($row['direction'] === 'debit');

        // The statement runs in the base currency; a movement made in another
        // currency also says what it was in that currency.
        $row_currency = strtoupper(trim((string) $row['currency']));
        $output_fc = (erp_fx_enabled() && ($row_currency !== erp_base_currency()))
            ? ' <span class="fg-secondary small">' . h(erp_money_out_currency((int) $row['amount'], $row_currency, false)) . '</span>'
            : '';

        // A receipt or payment opens on its own screen, where it can be
        // allocated or cancelled.
        $output_description = h($row['description']);
        if (in_array((string) $row['doc_type'], array('collection', 'payment'), true) && ((int) $row['doc_id'] > 0)) {
            $output_description = erp_receipt_link_html((int) $row['doc_id'], (string) $row['description'], 'pg-link-body-emphasis');
        }

        // The printed sheet is handed over, so a reason stays on the screen.
        // The documents are read once, for the whole statement.
        $outsider_facts = $outsider_facts ?? erp_outsider_movement_facts($statement['rows']);
        $output_description = erp_statement_print_words($output_description, (string) $row['description'], erp_outsider_movement_text($row, $outsider_facts));

        $output_statement_rows .= '
            <tr>
                <td class="align-middle text-nowrap" data-sort="' . h(str_replace('-', '', (string) $row['doc_date'])) . '">' . h(prepare_form_data_for_output($row['doc_date'], 'date')) . '</td>
                <td class="align-middle">' . $output_description . '</td>
                <td class="align-middle text-end"' . ($is_debit ? ' data-sort="' . (int) $row['amount_base'] . '"' : '') . '>' . ($is_debit ? h(erp_money_out((int) $row['amount_base'], false)) . $output_fc : '') . '</td>
                <td class="align-middle text-end"' . ($is_debit ? '' : ' data-sort="' . (int) $row['amount_base'] . '"') . '>' . ($is_debit ? '' : h(erp_money_out((int) $row['amount_base'], false)) . $output_fc) . '</td>
                <td class="align-middle text-end" data-sort="' . (int) $row['running_balance'] . '">' . h(erp_money_out((int) $row['running_balance'])) . '</td>
            </tr>';
    }

    if ($output_statement_rows === '') {
        $output_statement_rows = pg_table_empty_row(5, lang('There are no movements on this account yet.'));
    }

    // The head of the printed statement: the form above it is not printed.
    $output_paper_head = erp_statement_print_head(lang('Statement'), (string) $account['title'], array(
        erp_tax_id_label((string) $account['country_code']) => (string) $account['tax_number'],
        lang('Tax Office') => (string) $account['tax_office'],
        lang('Balance') => trim(erp_money_out(abs($balance)) . ' ' . $balance_side)
            . (($output_balance_fc !== '') ? ' (' . erp_balance_fc_text((int) $account['balance_fc'], $account['balance'], $account_currency) . ')' : ''),
        lang('Period') => erp_statement_print_period($statement['rows']),
    ), (string) prepare_form_data_for_output(date('Y-m-d H:i:s'), 'date and time', false));

    // Where it was talked about in the workspace, and the tasks about it.
    $output_workspace_button = '';

    if (defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $output_workspace_button = ws_record_button($user, 'erp_account', (int) $account_id, (string) $account['title']);
    }

    // A sales quote is written to a customer, so a pure supplier gets no quote links.
    $show_quotes = function_exists('erp_quotes_ready') && erp_quotes_ready() && ((string) $account['kind'] !== 'supplier');

    // Account prices apply to sales only (invoices, quotes, the store), so a
    // pure supplier gets no link to them, like the quote links.
    $show_prices = function_exists('erp_price_lists_ready') && erp_price_lists_ready() && ((string) $account['kind'] !== 'supplier');

    // A purchase order goes to a supplier, so a pure customer gets no new
    // order (erp_purchase_order_account_refusal()); its list still shows the
    // orders written to it before it became a customer only.
    $purchase_orders_on = function_exists('erp_purchase_orders_ready') && erp_purchase_orders_ready();
    $can_order = $purchase_orders_on && ((string) $account['kind'] !== 'customer');
    $show_purchase_orders = $can_order || ($purchase_orders_on
        && ((int) db_value("SELECT COUNT(*) FROM erp_purchase_orders WHERE account_id = '" . (int) $account_id . "'") > 0));

    // The linked contact's address when it is not the account's, in a form of
    // its own above the account's.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_address.php');
    $output_address = pg_erp_account_address_html(pg_erp_account_address($account_id), pg_erp_account_address_may_use($user));

    if ($output_address !== '') {
        $output_address = '
    <form action="' . $self_action . '" method="post" class="mt-7">
        ' . get_token_field() . '
        <input type="hidden" name="id" value="' . $account_id . '">
        <input type="hidden" name="step" value="contact_address">
        ' . $output_address . '
    </form>';
    }

    // Whose account it is, when that has to be chosen.
    $output_choice = erp_account_contact_choice_html($account, !$readonly);

    if ($output_choice !== '') {
        $output_address = '
    <form action="' . $self_action . '" method="post" class="mt-7">
        ' . get_token_field() . '
        <input type="hidden" name="id" value="' . $account_id . '">
        <input type="hidden" name="step" value="contact_choice">
        ' . $output_choice . '
    </form>' . $output_address;
    }

    // The same for a person's postal address; its button only fills the form.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_postal.php');
    $output_postal = pg_erp_account_postal_html(pg_erp_account_postal($account_id), pg_erp_account_address_may_use($user), 'erp_account_form');

    if ($output_postal !== '') {
        $output_address .= '
    <div class="' . (($output_address !== '') ? 'mt-5' : 'mt-7') . '">' . $output_postal . '</div>';
    }

    // The customer's hourly rates, a form of its own under the account's.
    $output_time_rates = '';

    if (((string) $account['kind'] !== 'supplier') && ws_time_rates_card_may($user)) {
        $output_time_rates = '
    <div class="row">
        <div class="col-12 lg:col-8 2xl:col-9">' . ws_time_rates_card_html('erp_account_id', $account_id, 'edit_erp_account.php', $send_to) . '</div>
    </div>';
    }

    // The record this screen shows, named to the top bar's "Ask the assistant".
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    pg_assistant_panel_subject('erp_account', $account_id);

    echo
    pg_page_shell([
        'title' => lang('Edit Account'),
        'extra classes' => 'erp erp_accounts pg-measure-edit erp-paper-screen',
        'icon' => 'erp',
        'heading' => h($account['title']),
        'heading_description' => lang('The account details, and every movement behind its balance.'),
        'cancel' => array('enable' => 'true', 'url' => pg_send_to_url('erp_accounts.php')),
        'breadcrumb' => array(
            array('label' => lang('Accounts'), 'url' => pg_send_to_list_url($list_url)),
            array('label' => $account['title']),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                        <a class="btn btn-sm btn-outline theme-secondary" href="erp_reconciliation.php?id=' . $account_id . '"><i class="bi bi-envelope-paper me-1"></i>' . lang('Reconciliation Letter') . '</a>
                        ' . ($show_prices ? '<a class="btn btn-sm btn-outline theme-secondary" href="erp_account_prices.php?account_id=' . $account_id . '"><i class="bi bi-tags me-1" aria-hidden="true"></i>' . lang('Account prices') . (((($price_count = erp_account_price_count($account_id)) > 0) || ((float) ($account['discount_rate'] ?? 0) > 0)) ? ' <span class="badge theme-secondary">' . (($price_count > 0) ? (int) $price_count : h(erp_percent_text($account['discount_rate']))) . '</span>' : '') . '</a>' : '') . '
                        <a class="btn btn-sm btn-outline theme-secondary" href="erp_invoices.php?filter=open&amp;account_id=' . $account_id . '"><i class="bi bi-receipt me-1" aria-hidden="true"></i>' . lang('Open invoices') . '</a>
                        ' . (!(defined('USER_ERP_READONLY') && USER_ERP_READONLY) ? '<a class="btn btn-sm btn-outline theme-secondary" href="add_erp_manual_invoice.php?account_id=' . $account_id . (((string) $account['kind'] === 'supplier') ? '&amp;direction=purchase' : '') . '"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>' . lang('New Invoice') . '</a>' : '') . '
                        ' . ($show_quotes ? '<a class="btn btn-sm btn-outline theme-secondary" href="erp_quotes.php?account_id=' . $account_id . '"><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>' . lang('Quotes') . '</a>' : '') . '
                        ' . (($show_quotes && !(defined('USER_ERP_READONLY') && USER_ERP_READONLY)) ? '<a class="btn btn-sm btn-outline theme-secondary" href="add_erp_quote.php?account_id=' . $account_id . '"><i class="bi bi-file-earmark-plus me-1" aria-hidden="true"></i>' . lang('New quote') . '</a>' : '') . '
                        ' . ($show_purchase_orders ? '<a class="btn btn-sm btn-outline theme-secondary" href="erp_purchase_orders.php?account_id=' . $account_id . '"><i class="bi bi-cart-check me-1" aria-hidden="true"></i>' . lang('Purchase orders') . '</a>' : '') . '
                        ' . (($can_order && !(defined('USER_ERP_READONLY') && USER_ERP_READONLY)) ? '<a class="btn btn-sm btn-outline theme-secondary" href="add_erp_purchase_order.php?account_id=' . $account_id . '"><i class="bi bi-cart-plus me-1" aria-hidden="true"></i>' . lang('New purchase order') . '</a>' : '') . '
                        ' . $output_card_sync . '
                        ' . $output_workspace_button . '
                    </nav>
            ' . erp_account_shared_number_html($account) . '
        </div>
    </div>' . $output_address . '

    <form name="form" id="erp_account_form" action="' . $self_action . '" method="post"' . pg_record_form_attributes('erp_account', $account_id, (bool) $liveform->check_form_errors()) . '>
        ' . get_token_field() . '
        ' . $liveform->field(array('type' => 'hidden', 'name' => 'id')) . '
        ' . pg_form_opened_field($liveform->get_field_value('opened_values')) . '
        ' . ($readonly
            // The read-only accountant reads the card: every field disabled,
            // no contact search, no Save. The fieldset holds the whole row,
            // so the cards stay straight in their columns.
            ? '<fieldset disabled>'
            : '') . '
    <div class="row">
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
                ' . erp_account_form_cards($liveform, false, $has_movements, $connected, $account) . '
        </div>

        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">
                        ' . lang('Balance') . '
                    </h2>
                    <div class="card-body">
                        <div class="h4 mb-1 ' . $balance_class . '">' . h(erp_money_out(abs($balance))) . '</div>
                        ' . (($balance_side !== '') ? '<div class="fg-secondary">' . h($balance_side) . '</div>' : '') . '
                        ' . (($output_balance_fc !== '') ? '<div>' . $output_balance_fc . '</div>' : '') . '
                        ' . $output_credit . '
                    </div>
                    ' . (($output_held !== '') ? '<div class="card-footer bg-reset" id="erp_account_held">' . $output_held . '</div>' : '') . '
                    ' . (($output_refunded !== '') ? '<div class="card-footer bg-reset" id="erp_refund_elsewhere"><div class="d-flex flex-column gap-5 small">' . $output_refunded . '</div></div>' : '') . '
                    ' . (($output_fx_square !== '') ? '<div class="card-footer bg-reset">' . $output_fx_square . '</div>' : '') . '
                    ' . (($output_late_fee !== '') ? '<div class="card-footer bg-reset">' . $output_late_fee . '</div>' : '') . '
                </div>
            </div>
        </div>
        ' . ($readonly ? '' : '
        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                <div class="container">
                    <div class="btn-group flex-wrap justify-content-center">
                        <button type="submit" id="save_button" name="submit_save" value="Save" class="btn my-1 btn-solid theme-success"><i class="bi bi-check-circle me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string' => 'Save')) . '</span></button>
                    </div>
                </div>
            </nav>
        </div>') . '
    </div>
        ' . ($readonly ? '</fieldset>' : '') . '
    </form>' . $output_fx_square_form . $output_late_fee_form . $output_refunded_form . $output_time_rates . '

    <div class="row erp-paper">
        <div class="col-12">' . $output_paper_head . '
            <div class="card pg-card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">
                    ' . lang('Statement') . '
                </h2>
                <form method="get" action="get_erp_statement_pdf.php" target="_blank" class="pg-report-tools disable_shortcut erp-paper-off px-6" id="erp_statement_pdf">
                    <input type="hidden" name="id" value="' . $account_id . '" />
                    <span class="pg-report-field">
                        <label class="pg-report-label" for="statement_from">' . lang('Start') . '</label>
                        <input type="date" data-pg-date class="form-control" id="statement_from" name="from" value="" aria-describedby="statement_period_note" />
                    </span>
                    <span class="pg-report-field">
                        <label class="pg-report-label" for="statement_to">' . lang('End') . '</label>
                        <input type="date" data-pg-date class="form-control" id="statement_to" name="to" value="" aria-describedby="statement_period_note" />
                    </span>
                    <button type="submit" class="pg-button pg-button-quiet"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>' . lang('PDF') . '</button>
                    <span class="pg-report-label text-wrap" id="statement_period_note">' . lang('Leave the dates empty for every movement.') . '</span>
                </form>
                ' . erp_statement_card_tools_html($movement_count, $statement_shown, 'edit_erp_account.php?id=' . $account_id . $send_to_query) . '<div class="card-body p-0 position-relative table-responsive">
                    <table class="table table-hover align-middle mb-0" data-pg-sort>
                        <thead>
                            <tr>
                                <th>' . lang('Date') . '</th>
                                <th>' . lang('Description') . '</th>
                                <th class="text-end">' . lang('Debit') . '</th>
                                <th class="text-end">' . lang('Credit') . '</th>
                                <th class="text-end">' . lang('Balance') . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_statement_rows . '</tbody>
                        <tfoot>
                            <tr class="fw-bold">
                                <td colspan="4">' . lang('Closing Balance') . '</td>
                                <td class="text-end">' . h(erp_money_out((int) $statement['closing'])) . '</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>' .
    get_date_picker_format() . pg_fields_script() .
    output_footer();

    $liveform->remove_form();

// Otherwise the form has been submitted so process it.
} else {

    validate_token_field();

    // Every field of the form is one value. One posted as an array counts as
    // not given: (int) read an array id as 1 and saved over that account,
    // (string) wrote "Array" onto the card with a notice.
    pg_request_single_values(array_merge(erp_account_form_single_fields(), array('id', 'step', 'contact_address', 'contact_choice', 'fx_currency', 'refund_elsewhere', 'back')));

    // The Balance card's button, a form of its own beside the account's.
    if (($_POST['step'] ?? '') === 'fx_square') {
        $account_id = (int) ($_POST['id'] ?? 0);
        $account = ($account_id > 0) ? erp_account($account_id) : null;

        if (!is_array($account)) {
            $liveform_list = new liveform('erp_accounts');
            $liveform_list->mark_error('_error', lang('The account could not be found.'));
            go(pg_send_to_url(PATH . SOFTWARE_DIRECTORY . '/erp_accounts.php'));
        }

        $written = erp_fx_square_post($account_id, (int) $user['id'], (string) ($_POST['fx_currency'] ?? ''));

        if ($written['success']) {
            if ($written['taken_back'] !== 0) {
                log_activity(lang(array(
                    'string' => 'erp account ({var:1}): an exchange difference written while a deposit was held was taken back ({var:2})',
                    'vars' => array($account['title'], erp_money_out($written['taken_back'])),
                )), $_SESSION['sessionusername']);
                $liveform->add_notice(lang(array('string' => 'The exchange difference was taken back: {var:1}.', 'vars' => erp_money_out($written['taken_back']))));
            }

            if ($written['amount'] !== 0) {
                log_activity(lang(array(
                    'string' => 'erp account ({var:1}): the exchange difference left at a zero balance was written ({var:2})',
                    'vars' => array($account['title'], erp_money_out($written['amount'])),
                )), $_SESSION['sessionusername']);
                $liveform->add_notice(lang(array('string' => 'The exchange difference was written: {var:1}.', 'vars' => erp_money_out($written['amount']))));
            }
        } else {
            $liveform->mark_error('_error', h($written['error']));
        }

        go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . $account_id . $send_to_query);
    }

    // The customer's hourly rates.
    if (($_POST['step'] ?? '') === 'time_rates') {
        $account_id = (int) ($_POST['id'] ?? 0);

        if (!ws_time_rates_card_may($user) || !is_array(erp_account($account_id))) {
            output_error(lang('The account could not be found.') . ' <a href="' . h($list_url) . '">' . lang('Accounts') . '</a>');
            exit();
        }

        ws_time_rates_card_post('erp_account_id', $account_id, $_POST, (int) $user['id']);

        go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . $account_id . $send_to_query . '#time_rates');
    }

    // "Use this address" of the notice above the account's form.
    if (($_POST['step'] ?? '') === 'contact_address') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_address.php');

        $account_id = (int) ($_POST['id'] ?? 0);
        $used = pg_erp_account_address_use($account_id, $user, $_POST['contact_address'] ?? '');

        if ($used['success']) {
            $liveform->add_notice(h($used['text']));
        } else {
            $liveform->mark_error('_error', h($used['text']));
        }

        go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . $account_id . $send_to_query);
    }

    // Whose account it is, answered on the notice above the form.
    if (($_POST['step'] ?? '') === 'contact_choice') {
        $account = erp_account((int) ($_POST['id'] ?? 0));

        if (!is_array($account)) {
            output_error(lang('The account could not be found.') . ' <a href="' . h($list_url) . '">' . lang('Accounts') . '</a>');
            exit();
        }

        $chosen = erp_account_contact_choose($account, $_POST['contact_choice'] ?? '');

        if ($chosen['success']) {
            $liveform->add_notice(h($chosen['text']));
        } else {
            $liveform->mark_error('_error', h($chosen['text']));
        }

        go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . (int) $account['id'] . $send_to_query);
    }

    // The button of a refund whose money still pays another invoice, on this
    // screen's Balance card and on the invoice itself.
    if (($_POST['step'] ?? '') === 'refund_elsewhere') {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_elsewhere.php');

        $account_id = (int) ($_POST['id'] ?? 0);
        $pressed = erp_refund_elsewhere_pressed($_POST);
        $on_invoice = (($_POST['back'] ?? '') === 'invoice') && ($pressed !== null);
        $answer_form = $on_invoice ? new liveform('edit_erp_invoice') : $liveform;

        if (!erp_can_record_receipt()) {
            $written = array('success' => false, 'error' => lang('Access denied'));
        } elseif ($pressed === null) {
            $written = array('success' => false, 'error' => lang('No money of this refund is left on that invoice.'));
        } else {
            $written = erp_refund_elsewhere_press($account_id, $pressed, (int) $user['id']);
        }

        if ($written['success']) {
            $row = $written['rows'][0];
            $answer_form->add_notice(h(lang(array(
                'string' => '{var:1} was taken off invoice {var:2}; it asks for that much again.',
                'vars' => array(erp_money_out_currency((int) array_sum(array_column($written['rows'], 'over')), (string) $row['money']), (string) $row['full_number']),
            ))));
        } else {
            $answer_form->mark_error('_error', h($written['error']));
        }

        if ($on_invoice) {
            go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $pressed[1] . $send_to_query);
        }

        go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . $account_id . $send_to_query);
    }

    $liveform->add_fields_to_session();

    $account_id = (int) $liveform->get_field_value('id');

    // This screen only edits. Without an existing account behind the id the
    // save would fall through to an insert and create a record nobody asked for.
    $account = ($account_id > 0) ? erp_account($account_id) : null;

    if (($account_id <= 0) || ($account === null)) {
        $liveform->remove_form();
        $liveform_list = new liveform('erp_accounts');
        $liveform_list->mark_error('_error', lang('The account could not be found.'));
        go(pg_send_to_url(PATH . SOFTWARE_DIRECTORY . '/erp_accounts.php'));
    }

    // The two the checks below read: one nobody changed here is the stored one.
    $untouched = erp_account_form_untouched($liveform, array(
        'currency' => strtoupper(trim((string) $liveform->get_field_value('currency'))),
        'contact_id' => (int) $liveform->get_field_value('contact_id'),
    ));

    // The number the account carries already, picked, says whose the account is.
    $picked = !in_array('contact_id', $untouched, true) && ((int) $liveform->get_field_value('contact_id') > 0)
        && (pg_contact_account_holder($account_id, (int) $liveform->get_field_value('contact_id')) !== 'theirs');

    foreach ($untouched as $column) {
        $liveform->assign_field_value($column, (string) $account[$column]);
    }

    $liveform->validate_required_field('title', lang(array('string' => '{var:1} is required', 'vars' => lang('Name'))));
    $country_code = erp_account_form_country($liveform);
    erp_account_form_check_formats($liveform, $country_code, $account['credit_limit'] ?? null);
    // Before the contact relink below, which writes.
    erp_account_form_check_tax_number_taken($liveform, $country_code, $account_id, (string) $account['tax_number']);
    $vat_said = erp_account_form_check_vat($liveform, $country_code, (string) $account['tax_number']);

    list($payment_days, $overdue_notify_days) = erp_account_form_check_days($liveform);

    // The stored currency unless foreign currency is on and an allowed code
    // was posted; an account with movements posts its own code back.
    $stored = erp_account($account_id);
    $currency = erp_account_own_currency($stored['currency'] ?? '');
    if (erp_fx_enabled()) {
        $chosen = strtoupper(trim((string) $liveform->get_field_value('currency')));
        $locked = ((int) db_value("SELECT COUNT(*) FROM erp_account_transactions WHERE account_id = '" . $account_id . "'") > 0);
        if (($chosen !== '') && ($chosen !== $currency)) {
            if ($locked) {
                $liveform->mark_error('currency', lang('Cannot be changed once there are movements.'));
            } elseif (!erp_fx_currency_allowed($chosen)) {
                $liveform->mark_error('currency', lang('That currency is not enabled for the ERP.'));
            } else {
                $currency = $chosen;
            }
        }
    }

    // The contact link is checked before anything is written: a contact that
    // belongs to another card refuses the whole save, with the reason on the
    // field, rather than saving the card and dropping the link quietly.
    $gone = erp_account_form_let_gone_contact_go($liveform, (int) $account['contact_id']);
    $contact_id = max(0, (int) $liveform->get_field_value('contact_id'));

    if ((($contact_id !== (int) $account['contact_id']) || $picked) && ($liveform->check_form_errors() == false)) {
        $linked = erp_account_link_contact($account_id, $contact_id);

        if (!$linked['success']) {
            $liveform->mark_error('contact_id', h($linked['error']));
        }
    }

    // A save that is refused goes back to the form as it was drawn.
    if ($gone || in_array('contact_id', $untouched, true)) {
        $liveform->assign_field_value('contact_id', (string) erp_account_form_contact_shown($account));
    }

    if ($liveform->check_form_errors() == true) {
        go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . $account_id . $send_to_query);
    }

    // An empty country choice is saved as empty: the store's country applies.
    $fields = erp_account_form_save_fields($liveform, $country_code, $currency, $contact_id, $payment_days, $overdue_notify_days, '');

    // A field nobody changed here goes back as it is stored now: the credit
    // limit or the status may have moved while the screen was open.
    foreach (erp_account_form_untouched($liveform, $fields) as $column) {
        $fields[$column] = $account[$column];
    }

    $fields['email'] = pg_privacy_kept_address($fields['email'], $account['email']);

    $result = erp_account_save(array('id' => $account_id) + $fields + array('created_by' => (int) $user['id']));

    if (!$result['success']) {
        $liveform->mark_error('_error', h($result['error']));
        go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_account.php?id=' . $account_id . $send_to_query);
    }

    log_activity(lang(array('string' => 'erp account ({var:1}) was changed', 'vars' => $liveform->get_field_value('title'))), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_list = new liveform('erp_accounts');
    $liveform_list->add_notice(lang('The account has been saved.'));

    if ($vat_said['notice'] !== '') {
        $liveform_list->add_notice($vat_said['notice']);
    }

    if ($vat_said['warning'] !== '') {
        $liveform_list->add_warning($vat_said['warning']);
    }

    go(pg_send_to_url(PATH . SOFTWARE_DIRECTORY . '/erp_accounts.php'));
}
