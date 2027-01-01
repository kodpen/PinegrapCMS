<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - record money collected from, or paid to, an account.
 *
 * Both halves land together: the till moves and the account moves in one
 * transaction, because a till that has grown without anybody's debt shrinking
 * is money the books cannot explain.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
$liveform = new liveform('add_erp_receipt');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_cash.php';

// Collecting and paying are the same movement with the signs swapped, so they
// are one screen that knows which way round it is.
$direction = (($_REQUEST['direction'] ?? 'collection') === 'payment') ? 'payment' : 'collection';
$is_collection = ($direction === 'collection');

$page_title = $is_collection ? lang('Record a Receipt') : lang('Record a Payment');

// Reached from an invoice: that invoice decides the account and suggests the
// amount, so neither is left for the user to get wrong.
// Each of these is one value: an array (?invoice_id[]=x) cast to 1 and
// picked the first invoice, account or order.
$preset_invoice_id = is_scalar($_REQUEST['invoice_id'] ?? null) ? (int) $_REQUEST['invoice_id'] : 0;
$preset_invoice = null;

if ($preset_invoice_id > 0) {
    $preset_invoice = db_item("SELECT i.*, a.title AS account_title
        FROM erp_invoices i
        LEFT JOIN erp_accounts a ON i.account_id = a.id
        WHERE i.id = '" . $preset_invoice_id . "' LIMIT 1");

    if (!is_array($preset_invoice)) {
        $preset_invoice_id = 0;
    }
}

// Reached from an account (the list drawer): the account is chosen, the
// amount is left to the operator. Reached from an order's documents card (a
// refund to record), the amount with its currency, the method and the words
// come too, and the operator is sent back to the order afterwards.
$preset_account_id = (($preset_invoice === null) && is_scalar($_REQUEST['account_id'] ?? null)) ? (int) $_REQUEST['account_id'] : 0;
$preset_amount = max(0, is_scalar($_GET['amount'] ?? null) ? (int) $_GET['amount'] : 0);
$preset_amount_currency = (is_string($_GET['currency'] ?? null) && preg_match('/^[A-Z]{3}$/D', $_GET['currency'])) ? $_GET['currency'] : '';
$preset_method = is_string($_GET['method'] ?? null) ? $_GET['method'] : '';
$preset_description = trim(mb_substr(is_string($_GET['description'] ?? null) ? $_GET['description'] : '', 0, 200));
$back_order_id = is_scalar($_REQUEST['back_order'] ?? null) ? (int) $_REQUEST['back_order'] : 0;

if (($back_order_id > 0) && !db_value("SELECT id FROM orders WHERE id = '" . $back_order_id . "' LIMIT 1")) {
    $back_order_id = 0;
}
if (($preset_account_id > 0) && ((int) db_value("SELECT COUNT(*) FROM erp_accounts WHERE id = '" . $preset_account_id . "'") === 0)) {
    $preset_account_id = 0;
}

// An invoice this movement cannot close (cancelled, a return, the other
// side, already paid) is refused before the form is drawn, with the same
// reason a save would give, instead of after the form is filled in.
$preset_refusal = (!$_POST && ($preset_invoice !== null))
    ? erp_receipt_invoice_refusal($preset_invoice, (int) $preset_invoice['account_id'], erp_fx_money_currency($preset_invoice), $is_collection)
    : '';

if ($preset_refusal !== '') {
    $invoice_url = 'edit_erp_invoice.php?id=' . (int) $preset_invoice['id'];

    echo
    pg_page_shell([
        'title' => $page_title,
        'extra classes' => 'erp erp_cash pg-measure-edit',
        'icon' => 'erp',
        'heading' => $page_title,
        'cancel' => array('enable' => 'true', 'url' => $invoice_url, 'title' => lang('Back to the invoice')),
        'breadcrumb' => array(
            array('label' => lang('Cash and Bank'), 'url' => $list_url),
            array('label' => $page_title),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="alert theme-warning my-7" role="alert">' . h($preset_refusal) . '</div>
        </div>
    </div>
</main>
' .
    output_footer();

} elseif (!$_POST) {

    // The currency the money is in: the invoice's when closing one, the base
    // otherwise, and only a choice at all with foreign currency switched on.
    // With it off an order's invoice may still be in another currency: the
    // form then names that currency instead of asking for one. The refund of
    // an order comes with its currency too; one the list does not offer is
    // named the same way, so its figure never stands under another currency.
    $fx_on = erp_fx_enabled();
    $output_refund_question = '';

    // A refund of an order whose money pays another invoice is asked about
    // once more.
    if (!$is_collection && ($back_order_id > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
        $output_refund_question = pg_refund_elsewhere_markup(pg_refund_elsewhere_take('add_erp_receipt.php', $back_order_id), get_token_field());
    }

    // Without an invoice the form starts in the account's own currency; an
    // amount the address brought is in the currency it came with.
    $preset_currency = ($preset_invoice !== null)
        ? erp_fx_money_currency($preset_invoice)
        : erp_fx_account_currency(($preset_amount > 0) ? 0 : $preset_account_id);

    if (($preset_invoice === null) && !$is_collection && ($back_order_id > 0) && ($preset_amount_currency !== '')) {
        $preset_currency = $preset_amount_currency;
    }

    $preset_foreign = ($preset_currency !== erp_base_currency())
        && (!$fx_on || (($preset_invoice === null) && !erp_fx_currency_allowed($preset_currency)));

    // The amount the form starts with. While an exchange order waits for its
    // difference, that is the money to come: a return paid the rest.
    $preset_open = ($preset_invoice !== null) ? erp_invoice_open_amount($preset_invoice) : 0;

    if ($preset_open > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_exchange_money.php');
        $exchange_asked = erp_exchange_orders_asked(erp_overdue_orders(array($preset_invoice)));
        $preset_open = min($preset_open, (reset($exchange_asked) > 0) ? reset($exchange_asked) : $preset_open);
    }

    if ($liveform->field_in_session('doc_date') == false) {
        $liveform->assign_field_value('doc_date', prepare_form_data_for_output(date('Y-m-d'), 'date'));
        $liveform->assign_field_value('payment_method', 'cash');
        $liveform->assign_field_value('currency', $preset_currency);
        $liveform->assign_field_value('exchange_rate', '');

        if (($preset_invoice === null) && ($preset_account_id > 0)) {
            $liveform->assign_field_value('account_id', (string) $preset_account_id);

            if ($preset_amount > 0) {
                $liveform->assign_field_value('amount', erp_money_input($preset_amount, $preset_currency));
            }
            if (in_array($preset_method, erp_cash_payment_methods(), true)) {
                $liveform->assign_field_value('payment_method', $preset_method);
            }
            if ($preset_description !== '') {
                $liveform->assign_field_value('description', $preset_description);
            }
        }

        if ($preset_invoice !== null) {
            $liveform->assign_field_value('account_id', (string) (int) $preset_invoice['account_id']);
            // One order's own payment on an invoice of several comes with its amount.
            $liveform->assign_field_value('amount', erp_money_input(($preset_amount > 0) ? min($preset_amount, $preset_open) : $preset_open, $preset_currency));
            $liveform->assign_field_value('description', lang(array(
                'string' => 'Invoice {var:1}',
                'vars' => $preset_invoice['full_number'],
            )));
        }
    }

    // The cash an amount the form came with is paid in: the open amount of a
    // sales invoice, the refund of an order. The script swaps the two with the
    // method, and the save tells a rounded amount from a part payment.
    $cash_exact = ($preset_invoice !== null)
        ? ($is_collection ? $preset_open : 0)
        : ((!$is_collection && ($back_order_id > 0)) ? max($preset_amount, (int) $liveform->get_field_value('cash_exact')) : 0);
    $cash_rounded = pg_cash_rounding($cash_exact, $preset_currency, !$is_collection);
    $output_cash_rounding = '';

    if ($cash_rounded !== $cash_exact) {
        if (((string) $liveform->get_field_value('payment_method') === 'cash') && (erp_kurus($liveform->get_field_value('amount')) === $cash_exact)) {
            $liveform->assign_field_value('amount', erp_money_input($cash_rounded));
        }

        $output_cash_rounding = '<input type="hidden" name="cash_exact" value="' . $cash_exact . '" data-exact="' . h(erp_money_input($cash_exact)) . '" data-cash="' . h(erp_money_input($cash_rounded)) . '" />
                                <div class="form-text" id="erp_receipt_cash_rounding">' . h(lang(array('string' => 'In cash {var:1} is rounded to {var:2}; the difference is booked as cash rounding.', 'vars' => array(erp_money_out_currency($cash_exact, $preset_currency), erp_money_out_currency($cash_rounded, $preset_currency))))) . '</div>';
    }

    // The currency beside the amount: the form's own value, so a refused
    // form keeps the choice it came back with; an invoice fixes it.
    $amount_currency = ($preset_invoice !== null) ? $preset_currency : strtoupper(trim((string) $liveform->get_field_value('currency')));
    if ($amount_currency === '') {
        $amount_currency = $preset_currency;
    }

    // Today's recorded rate for each currency the money may come in, so the
    // operator sees what an empty rate box will be filled with.
    $output_rate_hints = '';
    if ($fx_on) {
        $rate_hints = array();
        foreach (($preset_invoice !== null && $preset_currency !== erp_base_currency()) ? array($preset_currency) : erp_fx_currencies() as $code) {
            $known = erp_fx_rate_for($code, date('Y-m-d'));
            $rate_hints[] = $code . ': ' . (is_array($known)
                ? (erp_fx_rate_text($known['rate']) . ' (' . prepare_form_data_for_output($known['rate_date'], 'date') . ')')
                : lang('no rate recorded'));
        }
        $output_rate_hints = h(implode(', ', $rate_hints));
    }

    $account_options = array();
    $account_options[lang('Choose an account')] = '';
    $offered_currencies = $fx_on ? array_values(erp_fx_currency_options()) : array();

    // liveform prints option labels as-is; account titles come from contact names typed at checkout.
    // Keyed by id, so two accounts of the same name stay two options.
    $account_currencies = array();
    $listed_accounts = erp_accounts(array('status' => 'active'));
    $account_labels = erp_account_list_labels($listed_accounts);

    foreach ($listed_accounts as $account) {
        $account_currencies[(string) (int) $account['id']] = erp_fx_start_currency($account['currency'], $offered_currencies, erp_base_currency());
        $account_options['account_' . (int) $account['id']] = array('label' => h($account_labels[(int) $account['id']]), 'value' => (string) (int) $account['id']);
    }

    // The account the form came up with (the drawer, the order's refund, a
    // refused save) may be passive by now: it still owes or is owed.
    $chosen_account_id = (int) $liveform->get_field_value('account_id');
    if ($chosen_account_id > 0) {
        $account_options = erp_invoice_form_keep_account($account_options, erp_account($chosen_account_id));
    }

    // The open invoices a receipt can close, every account's.
    $open_invoices = (($preset_invoice === null) && $is_collection) ? (array) db_items(erp_receipt_open_invoices_sql()) : array();
    $show_till_currency = ($fx_on || $preset_foreign);

    foreach ($open_invoices as $open_invoice) {
        $show_till_currency = ($show_till_currency || (erp_fx_money_currency($open_invoice) !== erp_base_currency()));
    }

    $till_options = array();
    $till_methods = array();
    $till_count = 0;
    $till_options[lang('Choose a till or bank account')] = '';

    $tills = (array) db_items("SELECT id, name, currency, kind FROM erp_cash_accounts WHERE is_active = 1 ORDER BY sort_order ASC, name ASC");
    $output_no_till = '';

    // The invoice, or the refund the form came with, fixes the currency: only
    // the tills the save takes it into are listed.
    if (($preset_invoice !== null) || $preset_foreign) {
        $till_currency = ($preset_currency !== '') ? $preset_currency : erp_base_currency();
        $till_allowed = erp_fx_currency_allowed($till_currency);
        $offered_tills = erp_receipt_tills_offered($tills, $till_currency, erp_base_currency(), $fx_on, $till_allowed);

        if (empty($offered_tills) && (!empty($tills) || ($till_currency !== erp_base_currency()))) {
            $output_no_till = erp_receipt_no_till_hint($till_currency, $fx_on, $till_allowed,
                ((int) $user['role'] < 3) ? pg_settings_link('accounting', 'pgset-erp-currency') : '');
        }

        $tills = $offered_tills;
    }

    foreach ($tills as $till) {
        // The till's currency on the label, since the money has to match it.
        $till_options[h(erp_till_option_label($till['name'], $till['currency'], erp_base_currency(), $show_till_currency))] = (string) (int) $till['id'];
        $till_methods[(int) $till['id']] = erp_till_usual_method($till['kind']);
        $till_count++;
    }

    $method_options = array();
    $method_options[lang('Cash')] = 'cash';
    $method_options[lang('Bank transfer')] = 'transfer';
    $method_options[lang('Card')] = 'card';
    $method_options[lang('Cheque')] = 'cheque';
    $method_options[lang('Other')] = 'other';

    // Without an invoice the money lands on the open account, which is what the
    // plan asks for: nothing is matched to the oldest open invoice behind the
    // user's back, because a customer who finds a different invoice marked paid
    // cannot reconcile with you.
    $output_invoice_picker = '';

    if (($preset_invoice === null) && $is_collection) {

        // Every account's oldest open invoices, at most 200 each; the page's
        // script keeps only the chosen account's on the list, since an
        // invoice of another account is refused on save.
        $invoice_options = array();
        $invoice_accounts = array();
        $invoice_currencies = array();
        $per_account = array();

        foreach ($open_invoices as $open_invoice) {
            $invoice_account_id = (int) $open_invoice['account_id'];

            if (($per_account[$invoice_account_id] ?? 0) >= 200) {
                continue;
            }

            $per_account[$invoice_account_id] = ($per_account[$invoice_account_id] ?? 0) + 1;

            $label = h($open_invoice['full_number'] . ' - ' . prepare_form_data_for_output((string) $open_invoice['issue_date'], 'date', false)
                . ' - ' . erp_money_out_currency((int) $open_invoice['open_amount'], (string) $open_invoice['currency']));
            $invoice_options['invoice_' . (int) $open_invoice['id']] = array('label' => $label, 'value' => (string) (int) $open_invoice['id']);
            $invoice_accounts[(string) (int) $open_invoice['id']] = $invoice_account_id;

            if (!$fx_on && (erp_fx_money_currency($open_invoice) !== erp_base_currency())) {
                $invoice_currencies[(string) (int) $open_invoice['id']] = erp_fx_money_currency($open_invoice);
            }
        }

        if (!empty($invoice_options)) {

            $invoice_options = array(lang('Leave it on the open account') => '') + $invoice_options;

            $output_invoice_picker = '
                        <div class="row">
                            <div class="col-12 pg-field-span-6 my-3">
                                <label for="invoice_id" class="form-label">' . lang('Invoice to Close') . '</label>
                                ' . $liveform->output_field(array(
                                    'type' => 'select', 'id' => 'invoice_id', 'name' => 'invoice_id',
                                    'class' => 'form-control', 'options' => $invoice_options)) . '
                                <div class="form-text">' . lang('Optional. The invoice has to belong to the account chosen above. Anything over what it is short of stays on the open account.') . '</div>
                                <script type="application/json" id="erp_receipt_invoice_accounts">' . json_encode((object) $invoice_accounts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>
                                <script type="application/json" id="erp_receipt_invoice_currencies">' . json_encode((object) $invoice_currencies, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>
                            </div>
                        </div>';
        }
    }

    // Money to be given back pays no invoice, so the box is not offered where
    // the form came to close one or to refund an order.
    $output_held_deposit = (erp_held_deposit_ready() && ($preset_invoice === null) && ($back_order_id <= 0)) ? '
                        <div class="form-field my-3">
                            <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'held_deposit', 'name' => 'held_deposit', 'value' => '1', 'class' => 'no-bs', 'aria-describedby' => 'held_deposit_help')) . '</div>
                            <label for="held_deposit">' . lang('Deposit, to be given back') . '</label>
                        </div>
                        <div class="form-text" id="held_deposit_help">' . ($is_collection
                            ? lang('It pays no invoice and stops no reminder until you give it back or set it against a document.')
                            : lang('The account will give it back: it pays none of its invoices until you say so.')) . '</div>' : '';

    echo
    pg_page_shell([
        'title' => $page_title,
        'extra classes' => 'erp erp_cash pg-measure-edit',
        'icon' => 'erp',
        'heading' => $page_title,
        'heading_description' => $is_collection
            ? lang('Money coming in: the till grows and what the account owes you falls.')
            : lang('Money going out: the till falls and what you owe the account falls with it.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_cash.php'),
        'breadcrumb' => array(
            array('label' => lang('Cash and Bank'), 'url' => $list_url),
            array('label' => $page_title),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
            ' . $output_refund_question . '
            <form name="form" action="add_erp_receipt.php" method="post">
                ' . get_token_field() . pg_form_saved_once_field() . '
                <input type="hidden" name="direction" value="' . h($direction) . '" />
                ' . (($back_order_id > 0) ? '<input type="hidden" name="back_order" value="' . $back_order_id . '" />' : '') . '
                ' . (($preset_invoice !== null)
                    ? '<input type="hidden" name="invoice_id" value="' . $preset_invoice_id . '" />'
                    : '') . '
                <div class="row">
                <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card my-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">
                        ' . $page_title . '
                    </h2>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-12 md:col-6 my-3">
                                <label for="' . (($preset_invoice !== null) ? 'account_id_locked' : 'account_id') . '" class="form-label">' . lang('Account') . '</label>
                                ' . (($preset_invoice !== null)
                                    ? '<input type="hidden" name="account_id" value="' . (int) $preset_invoice['account_id'] . '" />
                                <input class="form-control" type="text" id="account_id_locked" value="' . h($preset_invoice['account_title']) . '" readonly="readonly" />
                                <div class="form-text">' . lang(array(
                                        'string' => 'Closing invoice {var:1}, {var:2} still outstanding.',
                                        'vars' => array($preset_invoice['full_number'], erp_money_out_currency(erp_invoice_open_amount($preset_invoice), $preset_currency)),
                                    )) . '</div>'
                                    : $liveform->output_field(array(
                                        'type' => 'select', 'id' => 'account_id', 'name' => 'account_id',
                                        'class' => 'form-control', 'data-pg-combobox' => '', 'required' => 'required', 'options' => $account_options))
                                    . erp_account_quick_link('#account_id', $is_collection ? 'customer' : 'supplier')) . '
                            </div>
                            <div class="col-12 md:col-6 my-3">
                                ' . (($output_no_till !== '')
                                    ? '<div class="form-label">' . lang('Till or Bank Account') . '</div>' . $output_no_till
                                    : '<label for="cash_account_id" class="form-label">' . lang('Till or Bank Account') . '</label>
                                ' . $liveform->output_field(array(
                                    'type' => 'select', 'id' => 'cash_account_id', 'name' => 'cash_account_id',
                                    'class' => 'form-control', 'options' => $till_options, 'required' => 'required'))
                                . erp_no_till_hint($till_count)) . '
                                <script type="application/json" id="erp_receipt_till_methods">' . json_encode((object) $till_methods, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>
                            </div>
                            <div class="col-12 md:col-3 my-3">
                                <label for="amount" class="form-label">' . lang('Amount') . '</label>
                                <label class="form-control form-adorn form-adorn-end">
                                    <span class="form-adorn-text" id="erp_receipt_currency_label" aria-hidden="true">' . (($fx_on || ($amount_currency !== erp_base_currency())) ? h($amount_currency) : BASE_CURRENCY_SYMBOL) . '</span>
                                    ' . $liveform->output_field(array(
                                        'type' => 'text', 'id' => 'amount', 'name' => 'amount',
                                        'class' => 'form-ghost text-end', 'maxlength' => (string) erp_amount_box_width(),
                                        'inputmode' => 'decimal', 'autocomplete' => 'off', 'required' => 'required')) . '
                                </label>
                                ' . $output_cash_rounding . '
                            </div>
                        </div>
                        ' . (($fx_on && !$preset_foreign)
                            ? '<div class="row">
                            <div class="col-12 md:col-6 my-3">
                                <label for="' . (($preset_invoice !== null) ? 'currency_locked' : 'currency') . '" class="form-label">' . lang('Currency') . '</label>
                                ' . (($preset_invoice !== null)
                                    ? '<input type="hidden" name="currency" value="' . h($preset_currency) . '" />
                                <input class="form-control" type="text" id="currency_locked" value="' . h($preset_currency) . '" readonly="readonly" />
                                <div class="form-text">' . ($is_collection ? lang('The invoice\'s currency; the receipt is entered in it.') : lang('The invoice\'s currency; the payment is entered in it.')) . '</div>'
                                    : $liveform->output_field(array(
                                        'type' => 'select', 'id' => 'currency', 'name' => 'currency',
                                        'class' => 'form-control', 'options' => erp_fx_currency_options())) . '
                                <script type="application/json" id="erp_receipt_account_currencies">' . json_encode((object) $account_currencies, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>
                                <div class="form-text">' . lang('Has to match the till and, when one is chosen, the invoice.') . '</div>') . '
                            </div>
                            <div class="col-12 md:col-3 my-3">
                                <label for="exchange_rate" class="form-label">' . lang('Exchange Rate') . '</label>
                                ' . $liveform->output_field(array(
                                    'type' => 'text', 'id' => 'exchange_rate', 'name' => 'exchange_rate',
                                    'class' => 'form-control text-end', 'maxlength' => '20', 'inputmode' => 'decimal',
                                    'autocomplete' => 'off', 'placeholder' => $is_collection ? lang('rate of the receipt date') : lang('rate of the payment date'))) . '
                                <div class="form-text">' . h(lang(array('string' => $is_collection ? '{var:1} per unit; leave empty for the recorded rate of the receipt date. Ignored for the base currency.' : '{var:1} per unit; leave empty for the recorded rate of the payment date. Ignored for the base currency.', 'vars' => erp_base_currency()))) . (($output_rate_hints !== '') ? ' ' . $output_rate_hints : '') . '</div>
                            </div>
                        </div>'
                            : ($preset_foreign
                                ? '<div class="row">
                            <div class="col-12 md:col-6 my-3">
                                <label for="currency_locked" class="form-label">' . lang('Currency') . '</label>
                                <input type="hidden" name="currency" value="' . h($preset_currency) . '" />
                                <input class="form-control" type="text" id="currency_locked" value="' . h($preset_currency) . '" readonly="readonly" />
                                <div class="form-text">' . ($is_collection ? lang('The invoice\'s currency; the receipt is entered in it.') : lang('The invoice\'s currency; the payment is entered in it.')) . '</div>
                            </div>
                        </div>'
                                : '<input type="hidden" name="currency" id="erp_receipt_currency" value="' . h($amount_currency) . '" data-base="' . h(erp_base_currency()) . '" data-symbol="' . h(html_entity_decode((string) BASE_CURRENCY_SYMBOL, ENT_QUOTES, 'UTF-8')) . '" />')) . '
                        ' . $output_invoice_picker . '
                        <div class="row">
                            <div class="col-12 my-3">
                                <label for="description" class="form-label">' . lang('Description') . '</label>
                                ' . $liveform->output_field(array(
                                    'type' => 'text', 'id' => 'description', 'name' => 'description',
                                    'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off')) . '
                                <div class="form-text">' . lang('The customer or supplier reads this on their statement.') . '</div>
                            </div>
                        </div>' . $output_held_deposit . '
                    </div>
                </div>
                </div>
                <!-- The date and the method are two short fields and the
                     invoice being closed is read, not filled: they sit beside
                     the form, written after it, so on a narrow screen they do
                     not push the account and the amount down. -->
                <div class="col-12 lg:col-4 2xl:col-3 order-2">
                    <div class="position-sticky" style="top:3.3rem;">
                        <div class="card my-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Details') . '</h2>
                            <div class="card-body pt-0">
                                <div class="row">
                                    <div class="col-12 sm:col-6 lg:col-12 my-3">
                                        <label for="doc_date" class="form-label">' . lang('Date') . '</label>
                                        ' . $liveform->output_field(array(
                                            'type' => 'text', 'id' => 'doc_date', 'data-pg-date' => '', 'name' => 'doc_date',
                                            'class' => 'form-control', 'size' => '10', 'maxlength' => '10',
                                            'autocomplete' => 'off')) . '
                                        ' . get_date_picker_format() . pg_fields_script() . '
                                    </div>
                                    <div class="col-12 sm:col-6 lg:col-12 my-3">
                                        <label for="payment_method" class="form-label">' . lang('Payment Method') . '</label>
                                        ' . $liveform->output_field(array(
                                            'type' => 'select', 'id' => 'payment_method', 'name' => 'payment_method',
                                            'class' => 'form-control', 'options' => $method_options)) . '
                                    </div>
                                </div>
                            </div>
                        </div>
                        ' . (($preset_invoice !== null)
                            ? '<div class="card my-7">
                            <h2 class="card-header bg-reset border-0 pg-title-section">' . lang('Summary') . '</h2>
                            <div class="card-body pt-0">
                                <dl class="row mb-0">
                                    <dt class="sm:col-5 fg-secondary fw-normal">' . lang('Invoice') . '</dt><dd class="sm:col-7"><a href="edit_erp_invoice.php?id=' . (int) $preset_invoice['id'] . '">' . h($preset_invoice['full_number']) . '</a></dd>
                                    <dt class="sm:col-5 fg-secondary fw-normal">' . lang('Account') . '</dt><dd class="sm:col-7 text-break">' . h((string) $preset_invoice['account_title']) . '</dd>
                                    <dt class="sm:col-5 fg-secondary fw-normal">' . lang('Invoice Date') . '</dt><dd class="sm:col-7">' . h(prepare_form_data_for_output((string) $preset_invoice['issue_date'], 'date')) . '</dd>
                                    <dt class="sm:col-5 fg-secondary fw-normal">' . lang('Invoice Total') . '</dt><dd class="sm:col-7">' . h(erp_money_out_currency((int) $preset_invoice['grand_total'], $preset_currency)) . '</dd>
                                    <dt class="sm:col-5 fg-secondary fw-normal">' . lang('Outstanding') . '</dt><dd class="sm:col-7 mb-0">' . h(erp_money_out_currency(erp_invoice_open_amount($preset_invoice), $preset_currency)) . '</dd>
                                </dl>
                            </div>
                        </div>'
                            : '') . '
                    </div>
                </div>
                <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            <button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success"' . (($output_no_till !== '') ? ' disabled="disabled" aria-describedby="erp_receipt_no_till"' : '') . '><i class="bi bi-check-circle me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang(array('string' => 'Save')) . '</span></button>
                        </div>
                    </div>
                </nav>
                </div>
                </div>
            </form>
            ' . (($preset_invoice === null) ? erp_account_quick_modal() : '') . '
        </div>
    </div>
</main>
<script>
(function () {
    // The amount the form came with, in coins while the method is cash; one
    // the operator typed is left alone.
    var exact = document.querySelector("input[name=cash_exact]");
    var method = document.getElementById("payment_method");
    if (exact && method) {
        var swap = function () {
            var amount = document.getElementById("amount");
            var cash = (method.value === "cash");
            document.getElementById("erp_receipt_cash_rounding").hidden = !cash;
            if (amount.value === exact.getAttribute(cash ? "data-exact" : "data-cash")) {
                amount.value = exact.getAttribute(cash ? "data-cash" : "data-exact");
            }
        };
        method.addEventListener("change", swap);
        swap();
    }

    // The method follows the till: money into a card terminal is a card
    // payment. A method the operator picked, or the form came with, stays.
    var till = document.getElementById("cash_account_id");
    var methods = document.getElementById("erp_receipt_till_methods");
    if (till && method && methods) {
        var usual = JSON.parse(methods.textContent || "{}");
        var own = (method.value !== "cash");
        var following = false;
        method.addEventListener("change", function () {
            own = own || !following;
        });
        till.addEventListener("change", function () {
            if (!own && usual[till.value]) {
                following = true;
                method.value = usual[till.value];
                method.dispatchEvent(new Event("change", { bubbles: true }));
                following = false;
            }
        });
    }

    // The amount box names the currency the money is entered in.
    var currency = document.getElementById("currency");
    if (currency) {
        currency.addEventListener("change", function () {
            document.getElementById("erp_receipt_currency_label").textContent = currency.value;
        });
    }

    // The currency follows the account picked, until one is picked by hand or
    // an amount is typed, which is in the currency shown.
    var kept = document.getElementById("erp_receipt_account_currencies");
    if (currency && kept && window.jQuery) {
        var accountCurrencies = JSON.parse(kept.textContent || "{}");
        var byHand = false;
        currency.addEventListener("change", function (event) {
            byHand = byHand || !event.erpFollows;
        });
        window.jQuery(document).on("change", "#account_id", function () {
            var code = accountCurrencies[this.value];
            if (byHand || !code || (code === currency.value) || (document.getElementById("amount").value.trim() !== "")) {
                return;
            }
            var follows = new Event("change", { bubbles: true });
            follows.erpFollows = true;
            currency.value = code;
            currency.dispatchEvent(follows);
        });
    }

    // With foreign currencies off nothing asks for a currency: the money is in
    // the picked invoice\'s, the store\'s own otherwise.
    var hidden = document.getElementById("erp_receipt_currency");
    var codes = document.getElementById("erp_receipt_invoice_currencies");
    codes = JSON.parse((codes && codes.textContent) || "{}");
    var follow = function () {
        var picked = document.getElementById("invoice_id");
        if (hidden && picked) {
            var code = codes[picked.value] || "";
            hidden.value = code || hidden.getAttribute("data-base");
            document.getElementById("erp_receipt_currency_label").textContent = code || hidden.getAttribute("data-symbol");
        }
    };

    // The invoice list shows only the chosen account\'s open invoices, and
    // nothing to pick before an account is chosen.
    var invoice = document.getElementById("invoice_id");
    var map = document.getElementById("erp_receipt_invoice_accounts");
    if (invoice && map && window.jQuery) {
        var owners = JSON.parse(map.textContent || "{}");
        var all = Array.prototype.slice.call(invoice.options);
        var deposit = document.getElementById("held_deposit");
        var filter = function () {
            var account = document.getElementById("account_id");
            var chosen = account ? String(account.value) : "";
            var keep = invoice.value;
            while (invoice.options.length) {
                invoice.remove(0);
            }
            all.forEach(function (option) {
                if ((option.value === "") || ((chosen !== "") && (String(owners[option.value]) === chosen))) {
                    invoice.add(option);
                }
            });
            invoice.value = (owners[keep] !== undefined && String(owners[keep]) === chosen) ? keep : "";
            // A deposit to be given back pays no invoice.
            if (deposit && deposit.checked) {
                invoice.value = "";
            }
            invoice.disabled = (invoice.options.length < 2) || !!(deposit && deposit.checked);
            follow();
        };
        // Delegated through jQuery: the account box is a combobox whose
        // change is a jQuery event, which a native listener never hears.
        window.jQuery(document).on("change", "#account_id, #held_deposit", filter);
        window.jQuery(document).on("change", "#invoice_id", follow);
        filter();
    }
})();
</script>
' .
    output_footer();

    $liveform->remove_form();

} else {

    validate_token_field();
    pg_form_saved_once_open('add_erp_receipt');

    // Every field of the form is one value. One posted as an array counts as
    // not given: (int) read an array account, till or invoice as record 1 and
    // posted the money there, (string) wrote "Array" into the description.
    pg_request_single_values(array('account_id', 'cash_account_id', 'invoice_id', 'amount', 'doc_date', 'currency', 'exchange_rate', 'payment_method', 'description', 'cash_exact', 'held_deposit'));

    $liveform->add_fields_to_session();

    // A refused refund comes back in the currency it was entered in.
    $posted_currency = strtoupper(trim((string) $liveform->get_field_value('currency')));
    $posted_currency = preg_match('/^[A-Z]{3}$/D', $posted_currency) ? $posted_currency : '';

    $back = PATH . SOFTWARE_DIRECTORY . '/add_erp_receipt.php?direction=' . $direction
        . (($preset_invoice_id > 0) ? '&invoice_id=' . $preset_invoice_id : '')
        . (($back_order_id > 0) ? '&back_order=' . $back_order_id : '')
        . (($back_order_id > 0) && !$is_collection && ($posted_currency !== '') ? '&currency=' . $posted_currency : '');

    $doc_date = trim((string) $liveform->get_field_value('doc_date'));

    if (($doc_date !== '') && (validate_date($doc_date) == false)) {
        $liveform->mark_error('doc_date', lang('Please enter a valid date.'));
        go($back);
    }

    $doc_date_sql = ($doc_date !== '') ? prepare_form_data_for_input($doc_date, 'date') : date('Y-m-d');

    // The money's currency and the rate of its day. Without foreign currency
    // the base is used and the rate is 1, or the form names the currency of
    // the invoice it closes and erp_receipt_money() takes that invoice's rate;
    // with it, an empty rate box means the recorded rate of the receipt date,
    // a typed one is the operator's.
    $currency = erp_base_currency();
    $exchange_rate = 1.0;
    $rate_date = $doc_date_sql;
    $rate_source = 'base';

    if (erp_fx_enabled()) {
        $currency = strtoupper(trim((string) $liveform->get_field_value('currency')));

        if ($currency === '') {
            $currency = erp_base_currency();
        }

        // Said before a rate is asked for a currency the ERP does not use.
        if (!erp_fx_currency_allowed($currency)) {
            $liveform->mark_error('currency', lang('That currency is not enabled for the ERP.'));
            go($back);
        }

        if ($currency !== erp_base_currency()) {
            // erp_fx_rate_in() keeps only digits and separators: 1,5,0 was
            // read as 15, 1e3 as 13 and -35 as 35.
            if (!erp_fx_rate_typed_ok($liveform->get_field_value('exchange_rate'))) {
                $liveform->mark_error('exchange_rate', lang('Enter the exchange rate as a number.'));
                go($back);
            }

            $recorded = erp_fx_rate_for($currency, $doc_date_sql);
            $typed = erp_fx_rate_in($liveform->get_field_value('exchange_rate'));

            if ($typed > 0) {
                $exchange_rate = $typed;
                $rate_source = (is_array($recorded) && erp_rate_same($recorded['rate'], $typed)) ? $recorded['source'] : 'manual';
                $rate_date = ($rate_source === 'manual') ? $doc_date_sql : $recorded['rate_date'];
            } elseif (is_array($recorded)) {
                $exchange_rate = $recorded['rate'];
                $rate_date = $recorded['rate_date'];
                $rate_source = $recorded['source'];
            } else {
                $liveform->mark_error('exchange_rate', lang(array(
                    'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates or enter the rate.',
                    'vars' => array(h($currency), prepare_form_data_for_output($doc_date_sql, 'date')),
                )));
                go($back);
            }
        }
    } elseif (!in_array(strtoupper(trim((string) $liveform->get_field_value('currency'))), array('', $currency), true)) {
        $currency = strtoupper(trim((string) $liveform->get_field_value('currency')));
        $exchange_rate = 0.0;
        $rate_source = '';
    }

    if (($refusal = erp_amount_too_large_refusal(erp_kurus($liveform->get_field_value('amount'), $currency))) !== '') {
        $liveform->mark_error('amount', h($refusal));
        go($back);
    }

    // A typed fraction in a currency without decimals is refused, unless it
    // is what is left of the invoice. An order's refund is paid back as the
    // order was charged.
    if ($back_order_id <= 0) {
        $receipt_invoice_id = (int) ($preset_invoice_id ?: $liveform->get_field_value('invoice_id'));
        $receipt_invoice = ($preset_invoice !== null) ? $preset_invoice : (($receipt_invoice_id > 0) ? db_item("SELECT * FROM erp_invoices WHERE id = '" . $receipt_invoice_id . "'") : null);
        $fraction = pg_money_fraction_refusal(lang('Amount'), erp_kurus($liveform->get_field_value('amount'), $currency), $currency, is_array($receipt_invoice) && $receipt_invoice ? erp_invoice_open_amount($receipt_invoice) : null, $liveform->get_field_value('amount'));

        if ($fraction !== '') {
            $liveform->mark_error('amount', h($fraction));
            go($back);
        }
    } elseif (($fraction = pg_money_thousandth_refusal(lang('Amount'), $liveform->get_field_value('amount'), $currency)) !== '') {
        $liveform->mark_error('amount', h($fraction));
        go($back);
    }

    // erp_post_receipt() refuses these too; asked here so the reason sits on
    // the box to fix: a rate the column cannot store, or an amount too large
    // in the home currency at that rate.
    if (erp_fx_enabled() && ($currency !== erp_base_currency())) {
        $receipt_amount = erp_kurus($liveform->get_field_value('amount'), $currency);
        $rate_field = erp_receipt_rate_refusal_field($receipt_amount, $exchange_rate);

        if ($rate_field !== '') {
            $liveform->mark_error($rate_field, h(erp_receipt_rate_refusal($receipt_amount, $exchange_rate)));
            go($back);
        }
    }

    // The value goes through as posted; erp_post_receipt() checks it against
    // the enum and refuses anything else, so a forged value is an error here
    // rather than a row with a guessed method.
    $payment_method = (string) $liveform->get_field_value('payment_method');

    // A payment that is an order's refund: when part of that money pays
    // another invoice by now, the form asks once more before it is recorded.
    if (!$is_collection && ($back_order_id > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
        $refund_paid = erp_kurus($liveform->get_field_value('amount'), $currency);
        $refund_elsewhere = pg_refund_elsewhere($back_order_id, $refund_paid, array(
            'currency' => $currency,
            'amount_base' => ($currency === erp_base_currency()) ? $refund_paid : erp_home_value($refund_paid, $exchange_rate),
            'doc_date' => $doc_date_sql,
        ));

        if (pg_refund_elsewhere_asks($refund_elsewhere, pg_refund_elsewhere_posted($_POST))) {
            pg_refund_elsewhere_keep('add_erp_receipt.php', $back_order_id, $_POST, $refund_elsewhere, array(
                'title' => lang('Record the payment all the same?'),
                'button' => lang('Record the refund'),
            ));
            $liveform->add_warning(h(pg_refund_elsewhere_text($refund_elsewhere)) . ' ' . h(lang('Nothing has been recorded yet.')));
            go($back);
        }
    }

    $receipt = array(
        'direction' => $direction,
        'account_id' => (int) $liveform->get_field_value('account_id'),
        'cash_account_id' => (int) $liveform->get_field_value('cash_account_id'),
        'amount' => erp_kurus($liveform->get_field_value('amount'), $currency),
        'doc_date' => $doc_date_sql,
        'currency' => $currency,
        'exchange_rate' => $exchange_rate,
        'exchange_rate_date' => $rate_date,
        'exchange_rate_source' => $rate_source,
        'payment_method' => $payment_method,
        'description' => trim((string) $liveform->get_field_value('description')),
        'invoice_id' => (int) $liveform->get_field_value('invoice_id'),
        'order_id' => $back_order_id,
        'held_deposit' => ((string) $liveform->get_field_value('held_deposit') === '1'),
        // A refund paid in coins names what it was rounded from.
        'rounded_from' => (!$is_collection && ($back_order_id > 0)) ? (int) $liveform->get_field_value('cash_exact') : 0,
        'created_by' => (int) $user['id'],
    );

    // A confirmed refund's money comes off the other invoice in the same
    // transaction as the payment.
    if (!empty($refund_elsewhere['takes']) && pg_refund_elsewhere_chosen($_POST) && pg_refund_elsewhere_may_free()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_elsewhere.php');
        $result = erp_refund_elsewhere_pay($refund_elsewhere['takes'], (string) db_value("SELECT order_number FROM orders WHERE id = '" . $back_order_id . "'"), $receipt, $_SESSION['sessionusername']);
    } else {
        $result = erp_post_receipt($receipt);
    }

    if (!$result['success']) {
        $liveform->mark_error('_error', h($result['error']));
        go($back);
    }

    log_activity($is_collection ? lang('erp receipt was recorded') : lang('erp payment was recorded'), $_SESSION['sessionusername']);

    if (!empty($refund_elsewhere['amount'])) {
        pg_refund_elsewhere_log((string) db_value("SELECT order_number FROM orders WHERE id = '" . $back_order_id . "'"), $refund_elsewhere, $_SESSION['sessionusername'], false);
    }

    // Read before the form is thrown away, not after.
    $settled_invoice_id = (int) ($preset_invoice_id ?: $liveform->get_field_value('invoice_id'));

    $liveform->remove_form();

    // Back to whichever screen the question was asked on.
    if ($back_order_id > 0) {
        $liveform_order = new liveform('view_order');
        $liveform_order->add_notice($is_collection ? lang('Receipt recorded.') : lang('Payment recorded.'));
        pg_form_saved_once_remember('add_erp_receipt', PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . $back_order_id . '#erp_order_documents', 'view_order');
        go(PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . $back_order_id . '#erp_order_documents');
    }

    if ($settled_invoice_id > 0) {
        $liveform_invoice = new liveform('edit_erp_invoice');
        $liveform_invoice->add_notice($is_collection ? lang('Receipt recorded.') : lang('Payment recorded.'));
        pg_form_saved_once_remember('add_erp_receipt', PATH . SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $settled_invoice_id, 'edit_erp_invoice');
        go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . $settled_invoice_id);
    }

    $liveform_list = new liveform('erp_cash');
    $liveform_list->add_notice($is_collection ? lang('Receipt recorded.') : lang('Payment recorded.'));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');

    if (($opening_warning = erp_opening_twice_warning((int) $receipt['account_id'], (string) $receipt['doc_date'], 'money')) !== '') {
        $liveform_list->add_warning(h($opening_warning));
    }

    pg_form_saved_once_remember('add_erp_receipt', PATH . SOFTWARE_DIRECTORY . '/erp_cash.php', 'erp_cash');
    go(PATH . SOFTWARE_DIRECTORY . '/erp_cash.php');
}
