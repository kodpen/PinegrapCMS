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
    // With it switched off since, a till that still holds another currency
    // asks for the same.
    $fx_on = erp_fx_enabled();
    $tills = (array) db_items("SELECT id, name, currency, balance FROM erp_cash_accounts WHERE is_active = 1 ORDER BY sort_order ASC, name ASC");

    foreach ($tills as $key => $till) {
        $tills[$key]['currency'] = erp_till_money_currency($till, erp_fx_enabled());
        $fx_on = $fx_on || ($tills[$key]['currency'] !== erp_base_currency());
    }

    $till_options = array();
    $till_count = 0;
    $till_currencies = array();
    $till_options[lang('Choose a till or bank account')] = '';

    // The status column reads each till's balance, so the operator sees what
    // the From till holds before moving money out of it.
    $balance_rows = '';

    foreach ($tills as $till) {
        $till_options[h(erp_till_option_label($till['name'], $till['currency'], erp_base_currency(), $fx_on))] = (string) (int) $till['id'];
        $till_count++;
        $till_currencies[(string) (int) $till['id']] = erp_transfer_till_currency($till['currency'], erp_base_currency());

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
                            <div class="col-12 md:col-4 my-3">
                                <div class="form-field">
                                    <label for="amount" class="form-label"><span id="erp_transfer_amount_label" data-one="' . h(lang('Amount')) . '" data-two="' . h(lang('Amount that left')) . '">' . lang('Amount') . '</span></label>
                                    <label class="form-control form-adorn form-adorn-end">
                                        <span class="form-adorn-text text-truncate" aria-hidden="true">' . ($fx_on ? lang('in the till currency') : BASE_CURRENCY_SYMBOL) . '</span>
                                        ' . $liveform->output_field(array(
                                            'type' => 'text', 'id' => 'amount', 'name' => 'amount',
                                            'class' => 'form-ghost text-end', 'maxlength' => (string) erp_amount_box_width(),
                                            'inputmode' => 'decimal', 'autocomplete' => 'off', 'required' => 'required')) . '
                                    </label>
                                </div>
                            </div>
                            ' . ($fx_on ? '
                            <!-- Between two currencies only; the script below hides it while both tills hold one. -->
                            <div class="col-12 md:col-4 my-3" id="erp_transfer_received">
                                <div class="form-field">
                                    <label for="amount_received" class="form-label">' . lang('Amount that arrived') . '</label>
                                    <label class="form-control form-adorn form-adorn-end">
                                        <span class="form-adorn-text text-truncate" aria-hidden="true" id="erp_transfer_received_currency">' . lang('in the till currency') . '</span>
                                        ' . $liveform->output_field(array(
                                            'type' => 'text', 'id' => 'amount_received', 'name' => 'amount_received',
                                            'class' => 'form-ghost text-end', 'maxlength' => (string) erp_amount_box_width(),
                                            'inputmode' => 'decimal', 'autocomplete' => 'off', 'required' => 'required',
                                            'aria-describedby' => 'erp_transfer_rate')) . '
                                    </label>
                                    <div class="form-text" id="erp_transfer_rate" aria-live="polite" data-text="' . h(lang('Rate: {var:1}')) . '"></div>
                                </div>
                            </div>' : '') . '
                            <div class="col-12 md:col-4 my-3">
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
                                    <div class="form-text">' . lang('A transfer is not cancelled: a wrong one is put right with a transfer the other way, the two amounts swapped.') . '</div>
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
</main>' . ($fx_on ? '
<script type="application/json" id="erp_transfer_currencies">' . json_encode((object) $till_currencies, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>
<script src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_typed_amount.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . '"></script>
<script>
(function () {
    // Two tills in two currencies need what left and what arrived; the rate is
    // what the two amounts make, shown and never asked for.
    var codes = JSON.parse(document.getElementById("erp_transfer_currencies").textContent || "{}");
    var mark = ' . json_encode((string) erp_number_separators()['decimal'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
    var get = function (id) { return document.getElementById(id); };
    var from = get("from_id"), to = get("to_id"), left = get("amount"), arrived = get("amount_received");
    var label = get("erp_transfer_amount_label"), leftCode = left.parentNode.querySelector(".form-adorn-text"), rate = get("erp_transfer_rate");
    var inTill = leftCode.textContent;

    // The last separator with at most two digits behind it is the decimal
    // one, as erp_kurus() reads the box; in a currency counted in thousandths
    // three digits behind the site mark are a fraction too (1.250).
    var thousandths = ' . json_encode(pg_currency_thousandths_codes(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
    var read = function (box, code) {
        if (thousandths.indexOf(code) !== -1) {
            return window.pgTypedAmount(box.value, { decimal: mark }) || 0;
        }
        var text = box.value.replace(/[^0-9.,]/g, "");
        if (/[.,][0-9]{3,}$/.test(text) && !/^[1-9][0-9]{0,2}[.,][0-9]{3}$/.test(text)) {
            return Math.floor(Math.round((window.pgTypedAmount(text, { decimal: mark }) || 0) * 1000) / 10) / 100;
        }
        var at = Math.max(text.lastIndexOf("."), text.lastIndexOf(","));
        var whole = text, fraction = "";
        if ((at >= 0) && (text.length - at - 1 <= 2)) {
            whole = text.slice(0, at);
            fraction = text.slice(at + 1);
        }
        return parseFloat((whole.replace(/[^0-9]/g, "") || "0") + "." + (fraction || "0"));
    };

    // The dearer currency is the one, so the rate reads 1 USD = 154.0000 JPY.
    var rateText = function (a, codeA, b, codeB) {
        if (!(a > 0) || !(b > 0)) {
            return "";
        }
        var one = (b >= a) ? codeA : codeB, other = (b >= a) ? codeB : codeA;
        var figure = (b >= a) ? (b / a) : (a / b);
        return rate.getAttribute("data-text").replace("{var:1}", "1 " + one + " = " + figure.toFixed(4).replace(".", mark) + " " + other);
    };

    var show = function () {
        var a = codes[from.value] || "", b = codes[to.value] || "";
        var two = (a !== "") && (b !== "") && (a !== b);
        get("erp_transfer_received").hidden = !two;
        arrived.disabled = !two;
        label.textContent = label.getAttribute(two ? "data-two" : "data-one");
        leftCode.textContent = two ? a : inTill;
        get("erp_transfer_received_currency").textContent = two ? b : inTill;
        rate.textContent = two ? rateText(read(left, a), a, read(arrived, b), b) : "";
    };

    from.addEventListener("change", show);
    to.addEventListener("change", show);
    left.addEventListener("input", show);
    arrived.addEventListener("input", show);
    show();
})();
</script>' : '') .
    output_footer();

    $liveform->remove_form();

} else {

    validate_token_field();
    pg_form_saved_once_open('add_erp_transfer');

    // Every field of the form is one value. One posted as an array counts as
    // not given: (int) read an array till as till 1 and moved the money out
    // of or into it, (string) wrote "Array" into the description.
    pg_request_single_values(array('from_id', 'to_id', 'amount', 'amount_received', 'doc_date', 'description'));

    $liveform->add_fields_to_session();

    // The box is not sent while both tills hold one currency; a figure kept
    // from an earlier try would be read as this transfer's.
    if (!isset($_POST['amount_received'])) {
        $liveform->assign_field_value('amount_received', '');
    }

    $back = PATH . SOFTWARE_DIRECTORY . '/add_erp_transfer.php';

    $doc_date = trim((string) $liveform->get_field_value('doc_date'));

    if (($doc_date !== '') && (validate_date($doc_date) == false)) {
        $liveform->mark_error('doc_date', lang('Please enter a valid date.'));
        go($back);
    }

    // What left is in the currency of the From till, what arrived in that of
    // the To till.
    $sent = array();
    foreach (array('amount' => array('from_id', lang('Amount')), 'amount_received' => array('to_id', lang('Amount that arrived'))) as $field => $side) {
        $side_currency = erp_till_id_money_currency((int) $liveform->get_field_value($side[0]));
        if ((($refusal = erp_amount_too_large_refusal(erp_kurus($liveform->get_field_value($field), $side_currency))) !== '')
            || (($refusal = pg_money_fraction_refusal($side[1], erp_kurus($liveform->get_field_value($field), $side_currency), $side_currency, null, $liveform->get_field_value($field))) !== '')) {
            $liveform->mark_error($field, h($refusal));
            go($back);
        }
        $sent[$field] = erp_kurus($liveform->get_field_value($field), $side_currency);
    }

    $result = erp_post_transfer(array(
        'from_id' => (int) $liveform->get_field_value('from_id'),
        'to_id' => (int) $liveform->get_field_value('to_id'),
        'amount' => $sent['amount'],
        'amount_received' => $sent['amount_received'],
        'doc_date' => ($doc_date !== '') ? prepare_form_data_for_input($doc_date, 'date') : date('Y-m-d'),
        'description' => trim((string) $liveform->get_field_value('description')),
        'created_by' => (int) $user['id'],
    ));

    if (!$result['success']) {
        $liveform->mark_error(in_array($result['field'], array('amount', 'amount_received'), true) ? $result['field'] : '_error', $result['error']);
        go($back);
    }

    log_activity(lang('erp transfer was recorded'), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_list = new liveform('erp_cash');
    $liveform_list->add_notice(($result['difference'] === 0)
        ? lang('Transfer recorded.')
        : lang(array(
            'string' => 'Transfer recorded. Exchange difference: {var:1}.',
            'vars' => erp_money_out($result['difference']),
        )));

    pg_form_saved_once_remember('add_erp_transfer', PATH . SOFTWARE_DIRECTORY . '/erp_cash.php', 'erp_cash');
    go(PATH . SOFTWARE_DIRECTORY . '/erp_cash.php');
}
