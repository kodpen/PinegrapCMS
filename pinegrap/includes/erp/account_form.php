<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the account form, shared by the create and the edit screen.
 *
 * Two screens, one set of fields. They are described once here because an
 * account that can be created carrying a field the edit screen does not show is
 * an account nobody can afterwards correct.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * The fields an account is described by, as the cards they are shown in.
 *
 * @param liveform $liveform
 * @param bool     $with_opening  Show the opening balance card. Creating only:
 *                                once an account has movements behind it, the
 *                                opening figure is one of them and is corrected
 *                                there rather than retyped here.
 * @param bool     $currency_locked  The account already has movements, so its
 *                                currency is shown but cannot be changed: the
 *                                own-currency balance is summed over movements
 *                                in that currency.
 * @param array|null $connected  erp_connected_records() of the contact the
 *                                form carries, or null for none
 * @param array|null $account  The stored account (edit screen), for the
 *                                e-Invoice state under the tax number
 * @param bool     $with_notes  Close with the Notes card. The create screen
 *                                draws it in its status column instead
 *                                (erp_account_form_notes_card()).
 * @return string  HTML
 */
function erp_account_form_cards($liveform, $with_opening = false, $currency_locked = false, $connected = null, $account = null, $with_notes = true)
{
    $kind_options = array();
    $kind_options[lang('Customer')] = 'customer';
    $kind_options[lang('Supplier')] = 'supplier';
    $kind_options[lang('Customer and supplier')] = 'both';

    $status_options = array();
    $status_options[lang('Active')] = 'active';
    $status_options[lang('Passive')] = 'passive';

    $person_options = array();
    $person_options[lang('Person')] = '1';
    $person_options[lang('Company')] = '0';

    // The account's country decides which rules and words apply: VKN / TCKN
    // and a tax office are Turkish; elsewhere it is a tax number and there is
    // no tax office to name. The form is drawn for the country it holds and
    // follows a change of the country field without a reload.
    $country = erp_account_country((string) $liveform->get_field_value('country_code'));
    $is_tr = ($country === 'TR');
    $tr_only = $is_tr ? '' : ' d-none';
    $not_tr = $is_tr ? ' d-none' : '';

    // The Query button beside the number asks GİB, through the e-document
    // provider, whether the number typed is an e-Invoice user and under which
    // name it is registered; the name field can take that name over. Only
    // with a provider that can answer, for a Turkish account, and for someone
    // who may change the card (the answer is kept on it).
    $taxpayer_lookup = function_exists('erp_edoc_installed') && erp_edoc_installed()
        && erp_edoc_supports('check_taxpayer')
        && !(defined('USER_ERP_READONLY') && USER_ERP_READONLY);
    $lookup_account_id = is_array($account) ? (int) ($account['id'] ?? 0) : 0;

    $country_options = erp_account_form_country_options(
        (array) db_items("SELECT code, name FROM countries WHERE code <> '' ORDER BY id"),
        (string) $liveform->get_field_value('country_code'));

    $output = '
    <div class="card my-7">
        <h2 class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Account') . '
        </h2>
        <div class="card-body">
            <div class="row">
                <div class="col-12 my-3">
                    <label for="title" class="form-label">' . lang('Name') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'title', 'name' => 'title',
                        'class' => 'form-control', 'maxlength' => '255',
                        'autocomplete' => 'off', 'required' => 'required')) . '
                </div>
                <div class="col-12 md:col-6 my-3">
                    <label for="kind" class="form-label">' . lang('Type') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'select', 'id' => 'kind', 'name' => 'kind',
                        'class' => 'form-control', 'options' => $kind_options)) . '
                </div>
                <div class="col-12 md:col-6 my-3">
                    <label for="status" class="form-label">' . lang('Status') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'select', 'id' => 'status', 'name' => 'status',
                        'class' => 'form-control', 'options' => $status_options)) . '
                </div>
            </div>
            ' . erp_currency_form_row($liveform, $currency_locked, lang('The currency the account is kept in. Its balance is reported in the base currency as well.')) . '
            <div class="row">
                <div class="col-12 md:col-3 my-3">
                    <label for="payment_days" class="form-label">' . lang('Payment term (days)') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'payment_days', 'name' => 'payment_days',
                        'class' => 'form-control', 'maxlength' => '4', 'inputmode' => 'numeric',
                        'autocomplete' => 'off')) . '
                    <div class="form-text">' . h(lang(array('string' => 'Days from the invoice date to its due date. 0 uses the store default, currently {var:1} days.', 'vars' => (defined('ERP_DEFAULT_DUE_DAYS') ? (int) ERP_DEFAULT_DUE_DAYS : 0)))) . '</div>
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="overdue_notify_days" class="form-label">' . lang('Reminder threshold (days)') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'overdue_notify_days', 'name' => 'overdue_notify_days',
                        'class' => 'form-control', 'maxlength' => '4', 'inputmode' => 'numeric',
                        'autocomplete' => 'off')) . '
                    <div class="form-text">' . h(lang(array('string' => 'Days overdue before this account\'s invoices are announced. 0 uses the store threshold, currently {var:1} days.', 'vars' => (defined('ERP_OVERDUE_NOTIFY_DAYS') ? (int) ERP_OVERDUE_NOTIFY_DAYS : 0)))) . '</div>
                </div>
                <div class="col-12 md:col-6 my-3">
                    <div class="form-label">' . lang('Reminder e-mail to the customer') . '</div>
                    <div class="form-field">
                        <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'overdue_notify_customer', 'name' => 'overdue_notify_customer', 'value' => '1', 'class' => 'no-bs')) . '</div>
                        <label class="" for="overdue_notify_customer">' . lang('Write to this account when its invoices pass the threshold') . '</label>
                    </div>
                    <div class="form-text">' . h((defined('ERP_OVERDUE_NOTIFY_CUSTOMER') && ERP_OVERDUE_NOTIFY_CUSTOMER)
                        ? lang('Goes to the account\'s e-mail address under Contact Information. Switch it off for a customer who asked not to be written to.')
                        : lang('Reminder e-mails to customers are switched off in Site Settings › Accounting › Reminders and notices; this choice takes effect once they are on.')) . '</div>
                </div>
            </div>' . (waf_table_has_column('erp_accounts', 'lead_days') ? '
            <div class="row">
                <div class="col-12 md:col-6 my-3">
                    <label for="lead_days" class="form-label">' . lang('Lead time (days)') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'lead_days', 'name' => 'lead_days',
                        'class' => 'form-control', 'maxlength' => '3', 'inputmode' => 'numeric',
                        'autocomplete' => 'off')) . '
                    <div class="form-text">' . h(lang('For a supplier: days from a purchase order to its goods. Stock Planning uses it until it can measure them from the supplier\'s own orders and invoices. 0 is not set.')) . '</div>
                </div>' . (erp_account_language_ready() ? '
                <div class="col-12 md:col-6 my-3">
                    <label for="language" class="form-label">' . lang('Document language') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'select', 'id' => 'language', 'name' => 'language',
                        'class' => 'form-control', 'options' => erp_account_form_language_options())) . '
                    <div class="form-text">' . h(lang('Quotes, invoices without an order, purchase orders, payment reminders and reconciliation letters to this account are written in it, e-mail and PDF alike. An invoice made from an order keeps the order\'s language.')) . '</div>
                </div>' : '') . '
            </div>' : '') . ((function_exists('erp_mail_ready') && erp_mail_ready() && waf_table_has_column('erp_accounts', 'invoice_email')) ? '
            <div class="row">
                <div class="col-12 md:col-6 my-3">
                    <label for="invoice_email" class="form-label">' . lang('Invoice e-mail address') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'invoice_email', 'name' => 'invoice_email',
                        'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off',
                        'inputmode' => 'email', 'spellcheck' => 'false', 'autocapitalize' => 'off')) . '
                    <div class="form-text">' . lang('Where invoices are e-mailed when that is not the account\'s e-mail address, such as the customer\'s accounts department. Empty uses the address under Contact Information.') . ' ' . lang('Quotes, purchase orders and reconciliation letters go here only when the account has no other address.') . '</div>
                </div>
                <div class="col-12 md:col-6 my-3">
                    <div class="form-label">' . lang('Invoices by e-mail') . '</div>
                    <div class="form-field">
                        <div class="switch">' . $liveform->output_field(array('type' => 'checkbox', 'id' => 'invoice_mail', 'name' => 'invoice_mail', 'value' => '1', 'class' => 'no-bs')) . '</div>
                        <label class="" for="invoice_mail">' . lang('Send this account its invoices on their own') . '</label>
                    </div>
                    <div class="form-text">' . h((function_exists('erp_mail_auto_on') && erp_mail_auto_on())
                        ? lang('Each issued invoice goes to the account by e-mail. Switch it off for a customer who does not want them; an invoice can still be sent from its own screen.')
                        : lang('Sending invoices on their own is switched off in Site Settings › Accounting › Web orders; this choice takes effect once it is on. An invoice can always be sent from its own screen.')) . '</div>
                </div>
            </div>' : '') . ((function_exists('erp_credit_ready') && erp_credit_ready()) ? '
            <div class="row">
                <div class="col-12 pg-field-span-3 my-3">
                    <label for="credit_limit" class="form-label">' . h(lang(array('string' => 'Credit limit ({var:1})', 'vars' => erp_base_currency()))) . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'credit_limit', 'name' => 'credit_limit',
                        'class' => 'form-control', 'maxlength' => (string) erp_account_amount_box_width(), 'inputmode' => 'decimal',
                        'autocomplete' => 'off', 'placeholder' => lang('No limit'))) . '
                    <div class="form-text">' . h((erp_credit_mode() === 'block')
                        ? lang('The most this customer may owe, in the base currency. An invoice typed in the ERP that would take the balance past it is refused until a payment comes in. Empty is no limit; order invoices are never held back.')
                        : lang('The most this customer may owe, in the base currency. An invoice typed in the ERP that takes the balance past it is still issued, with a warning, and the account list shows the account as over. Empty is no limit.')) . '</div>
                </div>
            </div>' : '') . '
        </div>
    </div>

    <div class="card my-7">
        <h2 class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Tax Details') . '
        </h2>
        <div class="card-body">
            <div class="row">
                <div class="col-12 md:col-6 my-3">
                    <label for="is_person" class="form-label">' . lang('Taxpayer') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'select', 'id' => 'is_person', 'name' => 'is_person',
                        'class' => 'form-control', 'options' => $person_options)) . '
                    <div class="form-text' . $tr_only . '" data-erp-tr-only>' . lang('Decides whether the number is read as a TCKN or a VKN.') . '</div>
                </div>
                <div class="col-12 md:col-4 my-3">
                    <label for="tax_number" class="form-label" data-label-tr="' . h(lang('VKN / TCKN')) . '" data-label-other="' . h(lang('Tax number')) . '">' . h(erp_tax_id_label($country)) . '</label>
                    ' . ($taxpayer_lookup ? '<div class="' . ($is_tr ? 'input-group' : '') . '" data-erp-tax-group>' : '') . '
                    ' . $liveform->output_field(array_merge(array(
                        'type' => 'text', 'id' => 'tax_number', 'name' => 'tax_number',
                        'class' => 'form-control', 'maxlength' => (string) erp_tax_number_width(),
                        'autocomplete' => 'off'), $is_tr ? array('inputmode' => 'numeric') : array())) . '
                    ' . ($taxpayer_lookup ? '<button type="button" class="btn btn-outline theme-secondary' . $tr_only . '" data-erp-tr-only data-erp-taxpayer-lookup'
                        . ' data-account-id="' . $lookup_account_id . '"'
                        . ' data-busy="' . h(lang('Querying')) . '"'
                        . ' data-failed="' . h(lang('The answer could not be read. Try again in a moment.')) . '"'
                        . ' data-filled="' . h(lang('The name field now holds the registered name; save the account to keep it.')) . '"'
                        . ' data-use="' . h(lang('Use the registered name')) . '"'
                        . ' title="' . h(lang('Asks GİB whether the number is an e-Invoice user and under which name it is registered.')) . '">'
                        . '<i class="bi bi-search me-1" aria-hidden="true"></i>' . lang('Query') . '</button></div>' : '') . '
                    ' . erp_account_form_einvoice_state($account) . '
                </div>
                <div class="col-12 my-3' . $tr_only . '" data-erp-tr-only>
                    <label for="tax_office" class="form-label">' . lang('Tax Office') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'tax_office', 'name' => 'tax_office',
                        'class' => 'form-control', 'maxlength' => '100', 'autocomplete' => 'off')) . '
                </div>
                ' . ($taxpayer_lookup ? '<div class="col-12"><div class="form-text text-break mt-0" data-erp-taxpayer-answer aria-live="polite"></div></div>' : '') . '
            </div>
        </div>
    </div>

    <div class="card my-7">
        <h2 class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Contact Information') . '
        </h2>
        <div class="card-body">
            <div class="row">
                <div class="col-12 md:col-6 my-3">
                    <label for="email" class="form-label">' . lang('E-mail Address') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'email', 'name' => 'email',
                        'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off',
                        'inputmode' => 'email', 'spellcheck' => 'false', 'autocapitalize' => 'off')) . '
                </div>
                <div class="col-12 md:col-4 my-3">
                    <label for="phone" class="form-label">' . lang('Phone Number') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'phone', 'name' => 'phone',
                        'class' => 'form-control', 'maxlength' => '50', 'autocomplete' => 'off', 'inputmode' => 'tel')) . '
                </div>
                <div class="col-12 my-3">
                    <label for="address" class="form-label">' . lang('Address') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'address', 'name' => 'address',
                        'class' => 'form-control', 'maxlength' => '255', 'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 md:col-3 my-3"' . pg_places_input_attrs('country_code', 'city') . '>
                    <label for="district" class="form-label">' . lang('District') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'district', 'name' => 'district',
                        'class' => 'form-control', 'maxlength' => '100', 'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="city" class="form-label" data-label-tr="' . h(lang('Province')) . '" data-label-other="' . h(lang('City')) . '">' . h(lang(erp_address_city_label_key($country))) . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'city', 'name' => 'city',
                        'class' => 'form-control', 'maxlength' => '100', 'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 md:col-3 my-3' . $not_tr . '" data-erp-not-tr>
                    <label for="state" class="form-label">' . lang('State / Province') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'state', 'name' => 'state',
                        'class' => 'form-control', 'maxlength' => '100', 'autocomplete' => 'off')) . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="postcode" class="form-label">' . lang('Postal Code') . '</label>
                    ' . $liveform->output_field(array_merge(array(
                        'type' => 'text', 'id' => 'postcode', 'name' => 'postcode',
                        'class' => 'form-control', 'maxlength' => '20',
                        'autocomplete' => 'off'), $is_tr ? array('inputmode' => 'numeric') : array())) . '
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="country_code" class="form-label">' . lang('Country') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'select', 'id' => 'country_code', 'name' => 'country_code',
                        'class' => 'form-control', 'options' => $country_options,
                        'data-erp-store-country' => erp_default_country_code())) . '
                </div>
            </div>
        </div>
    </div>
    ' . pg_places_suggest_script() . '
    <script>
    (function () {
        // Follows a change of country: the Turkish-only fields and words
        // show for Turkey alone; the rules themselves are checked on save.
        // The empty choice is the store\'s country, as the save reads it.
        var select = document.getElementById("country_code");
        if (!select) {
            return;
        }
        select.addEventListener("change", function () {
            var tr = ((select.value || select.getAttribute("data-erp-store-country") || "") === "TR");
            document.querySelectorAll("[data-erp-tr-only]").forEach(function (element) {
                element.classList.toggle("d-none", !tr);
            });
            document.querySelectorAll("[data-erp-not-tr]").forEach(function (element) {
                element.classList.toggle("d-none", tr);
            });
            // Without the Query button the number box stands alone: an
            // input group would keep its right corners square.
            document.querySelectorAll("[data-erp-tax-group]").forEach(function (element) {
                element.classList.toggle("input-group", tr);
            });
            // The tax number and the city (İl for Turkey) say it in the
            // country\'s words.
            document.querySelectorAll("label[data-label-tr]").forEach(function (label) {
                label.textContent = label.getAttribute(tr ? "data-label-tr" : "data-label-other");
            });
            // A Turkish tax number and postcode are digits only.
            ["tax_number", "postcode"].forEach(function (id) {
                var input = document.getElementById(id);
                if (!input) {
                    return;
                }
                if (tr) {
                    input.setAttribute("inputmode", "numeric");
                } else {
                    input.removeAttribute("inputmode");
                }
            });
        });
    })();
    (function () {
        // Query: GİB\'s answer about the number typed, under the field. The
        // registered name goes into an empty name field; a different name
        // already there is only replaced on request. Nothing is saved until
        // the form is.
        var button = document.querySelector("[data-erp-taxpayer-lookup]");
        var answer = document.querySelector("[data-erp-taxpayer-answer]");
        if (!button || !answer || !window.fetch || !window.FormData) {
            return;
        }
        var number = document.getElementById("tax_number");
        // The digits of the number the answer on screen is about.
        var asked = null;
        var digits = function (input) {
            return input ? String(input.value || "").replace(/\D/g, "") : "";
        };
        var say = function (text, failed) {
            answer.textContent = text;
            answer.classList.toggle("fg-danger", !!failed);
        };
        // A different number typed after the question: the answer and its
        // offer of the registered name were about the old one.
        if (number) {
            number.addEventListener("input", function () {
                if ((asked !== null) && (asked !== digits(number))) {
                    asked = null;
                    say("", false);
                }
            });
        }
        var putName = function (name) {
            var field = document.getElementById("title");
            if (!field) {
                return;
            }
            field.value = name;
            field.dispatchEvent(new Event("input", {bubbles: true}));
            field.dispatchEvent(new Event("change", {bubbles: true}));
        };
        button.addEventListener("click", function () {
            var body = new FormData();
            body.append("tax_number", number ? number.value : "");
            body.append("account_id", button.getAttribute("data-account-id") || "0");
            button.disabled = true;
            asked = digits(number);
            say(button.getAttribute("data-busy") + "…", false);
            // The token is read as it leaves: the page\'s keeper renews one that
            // ran out while the card was left open (pg_token_retry.js).
            window.pgPanelToken.ask(function () {
                body.set("token", window.software_token);
                return fetch("erp_taxpayer_lookup.php", {method: "POST", body: body, credentials: "same-origin"})
                    .then(function (response) {
                        return response.json();
                    });
            })
                .then(function (data) {
                    // The number was changed while GİB was being asked.
                    if (asked !== digits(number)) {
                        return;
                    }
                    if (!data || !data.ok) {
                        say((data && data.message) ? data.message : button.getAttribute("data-failed"), true);
                        return;
                    }
                    say(data.message, false);
                    if (data.state) {
                        var holder = document.createElement("div");
                        holder.innerHTML = data.state;
                        var fresh = holder.firstElementChild;
                        var old = document.querySelector("[data-erp-einvoice-state]");
                        var group = button.closest("[data-erp-tax-group]");
                        if (fresh && old) {
                            old.replaceWith(fresh);
                        } else if (fresh && group) {
                            group.after(fresh);
                        }
                    }
                    var name = (data.title || "").trim();
                    var field = document.getElementById("title");
                    if (!name || !field) {
                        return;
                    }
                    if (field.value.trim() === "") {
                        putName(name);
                        answer.appendChild(document.createTextNode(" " + button.getAttribute("data-filled")));
                    } else if (field.value.trim() !== name) {
                        var use = document.createElement("button");
                        use.type = "button";
                        use.className = "btn btn-sm btn-outline theme-primary ms-3 my-1";
                        use.textContent = button.getAttribute("data-use");
                        use.addEventListener("click", function () {
                            putName(name);
                            use.remove();
                            answer.appendChild(document.createTextNode(" " + button.getAttribute("data-filled")));
                        });
                        answer.appendChild(use);
                    }
                })
                .catch(function () {
                    if (asked === digits(number)) {
                        say(button.getAttribute("data-failed"), true);
                    }
                })
                .then(function () {
                    button.disabled = false;
                });
        });
    })();
    </script>';

    if ($with_opening) {
        $output .= '
    <div class="card my-7">
        <h2 class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Opening Balance') . '
        </h2>
        <div class="card-body">
            <div class="row">
                <div class="col-12 md:col-4 my-3">
                    <label for="opening_amount" class="form-label">' . lang('Amount') . '</label>
                    <label class="form-control form-adorn form-adorn-end">
                        <span class="form-adorn-text text-truncate" aria-hidden="true">' . (erp_fx_enabled() ? lang('in the account currency') : BASE_CURRENCY_SYMBOL) . '</span>
                        ' . $liveform->output_field(array(
                            'type' => 'text', 'id' => 'opening_amount', 'name' => 'opening_amount',
                            'class' => 'form-ghost text-end', 'maxlength' => (string) erp_account_amount_box_width(),
                            'inputmode' => 'decimal', 'autocomplete' => 'off')) . '
                    </label>
                    <div class="form-text">' . lang('Positive when they owe you, negative when you owe them.') . (erp_fx_enabled() ? ' ' . lang('A foreign-currency opening figure is converted at the recorded rate of its date.') : '') . '</div>
                </div>
                <div class="col-12 md:col-3 my-3">
                    <label for="opening_date" class="form-label">' . lang('Date') . '</label>
                    ' . $liveform->output_field(array(
                        'type' => 'text', 'id' => 'opening_date', 'data-pg-date' => '', 'name' => 'opening_date',
                        'class' => 'form-control', 'size' => '10', 'maxlength' => '10',
                        'autocomplete' => 'off')) . '
                    ' . get_date_picker_format() . pg_fields_script() . '                </div>
                <div class="col-12 md:col-5 my-3">
                    <div class="form-text pt-7">' . lang('Recorded as a movement rather than written straight onto the balance, so it can be traced later like any other entry.') . '</div>
                </div>
            </div>
        </div>
    </div>';
    }

    $output .= erp_account_form_contact_card($liveform, $connected, $with_opening);

    if ($with_notes) {
        $output .= erp_account_form_notes_card($liveform);
    }

    return $output;
}

/**
 * The country select's options, named and ordered in the panel language
 * (pg_geo_country_label()); two rows that share a label keep both options
 * by adding the code. A code the table holds twice (an old and a new name
 * of one country) is one option, the older row's: two options with one
 * value made the edit screen mark both selected.
 *
 * A card that holds no country gets an empty choice first, which the save
 * keeps empty (the store's country applies). Without it the browser chose
 * the first country listed and Save wrote that onto the card.
 *
 * A country the list does not hold ("UK") stays the select's choice, as its
 * code: without an option of its own the browser showed the first country and
 * Save wrote that one. The save asks for another.
 *
 * @param array  $rows   countries rows (code, name) in id order
 * @param string $value  The country the form holds
 * @return array  label => code
 */
function erp_account_form_country_options(array $rows, $value)
{
    $options = array();

    if (trim((string) $value) === '') {
        $options['—'] = '';
    }

    $country_rows = array();
    foreach ($rows as $country_row) {
        $code = strtoupper((string) $country_row['code']);
        if (($code === '') || isset($country_rows[$code])) {
            continue;
        }
        $country_rows[$code] = array(
            'code' => $code,
            'label' => pg_geo_country_label((string) $country_row['name'], $code));
    }

    foreach (pg_geo_sort_by_label(array_values($country_rows)) as $country_row) {
        $label = h($country_row['label']);
        if (isset($options[$label])) {
            $label .= ' (' . h($country_row['code']) . ')';
        }
        $options[$label] = $country_row['code'];
    }

    $held = strtoupper(trim((string) $value));

    if (($held !== '') && !empty($country_rows) && !isset($country_rows[$held])) {
        $options = array(h($held) => $held) + $options;
    }

    return $options;
}

/**
 * The Notes card: one free text box, short enough for a status column.
 *
 * @param liveform $liveform
 * @return string  HTML
 */
function erp_account_form_notes_card($liveform)
{
    return '
    <div class="card my-7">
        <h2 class="card-header bg-reset border-0 pg-title-section">
            ' . lang('Notes') . '
        </h2>
        <div class="card-body">
            ' . $liveform->output_field(array(
                'type' => 'textarea', 'id' => 'notes', 'name' => 'notes', 'aria-label' => lang('Notes'),
                'class' => 'form-control', 'rows' => '3')) . '
        </div>
    </div>';
}

/**
 * What GİB last said about this account's tax number, for the line under it.
 *
 * Written by erp_edoc_account_check_taxpayer(); an account nobody has asked
 * about says so rather than looking like a "no".
 *
 * @param array|null $account  An erp_accounts row
 * @return string
 */
function erp_account_form_einvoice_state($account)
{
    if (!is_array($account) || !array_key_exists('einvoice_checked_at', $account)) {
        return '';
    }

    $checked_at = (int) $account['einvoice_checked_at'];

    if ($checked_at <= 0) {
        // Only worth saying when there is an e-document provider to ask; a
        // store without one never registers for e-Invoice at all.
        if (!function_exists('erp_edoc_active') || (erp_edoc_active() === '')) {
            return '';
        }

        return '<div class="form-text" data-erp-einvoice-state>' . lang('Whether this number is registered for e-Invoice has not been asked yet.') . '</div>';
    }

    $is_user = ((int) $account['einvoice_user'] === 1);
    $alias = trim((string) $account['einvoice_alias']);

    return '<div class="form-text" data-erp-einvoice-state>'
        . '<span class="badge theme-' . ($is_user ? 'success' : 'secondary') . '">'
        . ($is_user ? lang('e-Invoice taxpayer') : lang('Not an e-Invoice taxpayer')) . '</span> '
        . h(lang(array('string' => 'asked {var:1}', 'vars' => pg_short_time_text($checked_at))))
        . (($is_user && ($alias !== '')) ? '<br />' . h($alias) : '')
        . '</div>';
}

/**
 * The card that ties the account to a contact.
 *
 * The hidden contact_id is what is saved; the search box fills it, the
 * unlink button empties it. Beside them stand the connected records, and on
 * a pick the script draws in their place what the search answered - the user
 * behind the contact and the order count appear after the save, when the row
 * is read again.
 *
 * @param liveform   $liveform
 * @param array|null $connected  erp_connected_records() of the form's contact
 * @param bool       $creating   the account is new: what is left empty is
 *                               filled from the contact when it is saved
 * @return string  HTML
 */
function erp_account_form_contact_card($liveform, $connected, $creating = false)
{
    $output_records = erp_connected_records_html($connected);
    $has_contact = ($output_records !== '');
    $contact_url = $has_contact ? $connected['records']['contact']['url'] : '';

    // Taken away by the script once another contact is picked.
    $output_open = ($contact_url !== '')
        ? '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($contact_url) . '" data-erp-contact-open>' . h(lang('Open contact')) . '</a>'
        : '';

    if (!$has_contact) {
        $output_records = '<div class="fg-secondary">' . lang('No contact is linked to this account.') . '</div>';
    }

    $scope = erp_contact_search_scope();

    // The read-only accountant reads who is linked: no search, no Unlink.
    if ($scope === 'none') {
        return pg_person_card_shell_html('my-7', $output_records, $output_open);
    }

    // The box and an empty answer say what can be typed.
    $search_all = ($scope !== 'names');
    $placeholder = $search_all ? lang('Name, company, e-mail or phone') : lang('Name or company');
    $no_results = $search_all ? lang('No contacts found.') : lang('No contacts found. Only names and companies are searched.');

    if ($scope === 'groups') {
        $no_results = lang('No contacts found. Outside your contact groups a contact is found by its name, its company or its whole phone number.');
    }

    return pg_person_card_shell_html('my-7', '
        <div data-erp-contact-card data-erp-contacts-url="get_erp_contacts.php" data-erp-own-account="' . (int) $liveform->get_field_value('id') . '">
            ' . $liveform->output_field(array('type' => 'hidden', 'id' => 'contact_id', 'name' => 'contact_id')) . '
            <div class="row">
                <div class="col-12 md:col-6 my-3 position-relative">
                    <label for="contact_search" class="form-label">' . lang('Find a contact') . '</label>
                    <input type="text" id="contact_search" class="form-control" maxlength="100" autocomplete="off" role="combobox" aria-autocomplete="list" aria-controls="erp_contact_results" aria-expanded="false" placeholder="' . h($placeholder) . '" data-erp-contact-search />
                    <div class="menu shadow-sm w-100" id="erp_contact_results" data-erp-contact-results></div>
                    <div class="visually-hidden" role="status" aria-live="polite" aria-atomic="true" data-erp-contact-status></div>
                    <div class="form-text">' . lang('Orders placed by the linked contact are billed to this account, and the contact screen shows the balance. One contact links to one account.')
                        . ($creating ? ' ' . lang('E-mail, phone, address, tax number and tax office left empty are filled in from the contact when the account is created.') : '') . '</div>
                </div>
                <div class="col-12 md:col-6 my-3">
                    <div data-erp-contact-summary>' . $output_records . '</div>
                    <button type="button" class="pg-button pg-button-ghost pg-button-sm fg-danger mt-3 no-submit" data-erp-contact-unlink' . ($has_contact ? '' : ' hidden') . '><i class="bi bi-x-circle" aria-hidden="true"></i>' . h(lang('Unlink')) . '</button>
                </div>
            </div>
        <script>
        (function () {
            var card = document.querySelector("[data-erp-contact-card]");
            if (!card) { return; }
            var url = card.getAttribute("data-erp-contacts-url");
            var hidden = card.querySelector("#contact_id");
            var input = card.querySelector("[data-erp-contact-search]");
            var menu = card.querySelector("[data-erp-contact-results]");
            var summary = card.querySelector("[data-erp-contact-summary]");
            var unlink = card.querySelector("[data-erp-contact-unlink]");
            var status = card.querySelector("[data-erp-contact-status]");
            var open = document.querySelector("[data-erp-contact-open]");
            var texts = ' . json_encode(array(
                'kind' => lang('Contact'),
                'none' => lang('No contact is linked to this account.'),
                'noResults' => $no_results,
                'pending' => lang('Linked when the account is saved.'),
                'unlinkPending' => lang('The link is removed when the account is saved.'),
                'taken' => lang('already linked to another account'),
            ), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
            var timer = 0, request = 0, announceTimer = 0;

            function escapeHtml(text) {
                return String(text).replace(/[&<>"]/g, function (c) { return {"&": "&amp;", "<": "&lt;", ">": "&gt;", "\"": "&quot;"}[c]; });
            }
            function close() { menu.classList.remove("show"); menu.innerHTML = ""; input.setAttribute("aria-expanded", "false"); }
            function items() { return Array.prototype.slice.call(menu.querySelectorAll("button:not([disabled])")); }
            // Emptied first and filled a moment later, so the same sentence
            // twice in a row is read again.
            function announce(text) {
                window.clearTimeout(announceTimer);
                status.textContent = "";
                announceTimer = window.setTimeout(function () { status.textContent = text; }, 150);
            }
            function pick(contact) {
                hidden.value = String(contact.id);
                input.value = "";
                var lines = [];
                if (contact.company && contact.company !== contact.name) { lines.push(escapeHtml(contact.company)); }
                if (contact.email && contact.email !== contact.name) { lines.push(escapeHtml(contact.email)); }
                // Answered only of a contact the viewer may open.
                if (contact.phone) { lines.push(escapeHtml(contact.phone)); }
                if (contact.city) { lines.push(escapeHtml(contact.city)); }
                // The look of a row of pg_person_rows_html().
                summary.innerHTML = "<div class=\"d-flex flex-column gap-3\"><div class=\"pg-contact-card\">"
                    + "<span class=\"pg-contact-pic d-inline-flex align-items-center justify-content-center bg-subtle-secondary fg-secondary fs-xl\" aria-hidden=\"true\"><i class=\"bi bi-person\"></i></span>"
                    + "<span class=\"pg-contact-who text-break\"><b>" + escapeHtml(contact.name) + "</b><span>" + escapeHtml(texts.kind) + "</span>"
                    + lines.map(function (line) { return "<span>" + line + "</span>"; }).join("") + "</span></div>"
                    + "<div class=\"small fg-emphasis-warning\"><i class=\"bi bi-info-circle me-1\" aria-hidden=\"true\"></i>" + escapeHtml(texts.pending) + "</div></div>";
                unlink.hidden = false;
                if (open) { open.remove(); open = null; }
                // The picked result goes with the list: focus returns to the
                // box instead of falling to the page.
                close();
                input.focus();
                announce(contact.name + ". " + texts.pending);
            }
            function render(results) {
                menu.innerHTML = "";
                if (!results.length) {
                    var empty = document.createElement("span");
                    empty.className = "menu-text fg-secondary small";
                    empty.textContent = texts.noResults;
                    menu.appendChild(empty);
                    announce(texts.noResults);
                }
                results.forEach(function (contact) {
                    var item = document.createElement("button");
                    item.type = "button";
                    // A menu item is a flex row, which drops the spaces between
                    // its parts: drawn as a block, the name (and the mark) on
                    // the first line and the rest under it, wrapped.
                    item.className = "menu-item d-block text-wrap text-break no-submit";
                    var taken = contact.account_id > 0 && String(contact.account_id) !== card.getAttribute("data-erp-own-account");
                    var details = [];
                    if (contact.company && contact.company !== contact.name) { details.push(escapeHtml(contact.company)); }
                    if (contact.email && contact.email !== contact.name) { details.push(escapeHtml(contact.email)); }
                    if (contact.phone) { details.push(escapeHtml(contact.phone)); }
                    item.innerHTML = escapeHtml(contact.name)
                        + (taken ? " <span class=\"badge theme-warning ms-1\">" + escapeHtml(texts.taken) + "</span>" : "")
                        + (details.length ? "<div class=\"fg-secondary small\">" + details.join(" · ") + "</div>" : "");
                    if (taken) { item.disabled = true; }
                    item.addEventListener("click", function () { pick(contact); });
                    menu.appendChild(item);
                });
                menu.classList.add("show");
                input.setAttribute("aria-expanded", "true");
            }
            input.addEventListener("input", function () {
                var query = input.value.trim();
                if (window.pgTyping.length(query) < 2) { close(); return; }
                var current = ++request;
                window.clearTimeout(timer);
                timer = window.setTimeout(function () {
                    fetch(url + "?q=" + encodeURIComponent(query), { credentials: "same-origin" })
                        .then(function (r) { return r.ok ? r.json() : { results: [] }; })
                        .then(function (data) {
                            if (current !== request || document.activeElement !== input) { return; }
                            render((data && data.results) ? data.results : []);
                        })
                        .catch(close);
                }, 250);
            });
            input.addEventListener("keydown", function (event) {
                if (event.key === "Enter") { event.preventDefault(); var first = menu.querySelector("button:not([disabled])"); if (first) { first.click(); } }
                if (event.key === "ArrowDown") { event.preventDefault(); var first = items()[0]; if (first) { first.focus(); } }
                if (event.key === "Escape") { close(); }
            });
            // The arrows move through the results; up from the first one and
            // Escape go back to the box.
            menu.addEventListener("keydown", function (event) {
                var list = items();
                var at = list.indexOf(document.activeElement);
                if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                    event.preventDefault();
                    if (event.key === "ArrowUp" && at <= 0) {
                        input.focus();
                    } else if (list.length) {
                        list[Math.min(list.length - 1, Math.max(0, at + (event.key === "ArrowDown" ? 1 : -1)))].focus();
                    }
                }
                if (event.key === "Escape") { event.preventDefault(); close(); input.focus(); }
            });
            document.addEventListener("click", function (event) {
                if (!card.contains(event.target)) { close(); }
            });
            unlink.addEventListener("click", function () {
                hidden.value = "0";
                summary.innerHTML = "<div class=\"fg-secondary\">" + escapeHtml(texts.none) + "</div>"
                    + "<div class=\"small fg-emphasis-warning mt-3\"><i class=\"bi bi-info-circle me-1\"></i>" + escapeHtml(texts.unlinkPending) + "</div>";
                unlink.hidden = true;
                if (open) { open.remove(); open = null; }
                // The button that held the focus is gone.
                input.focus();
            });
        })();
        </script>
        </div>', $output_open);
}

/**
 * The currency row shared by the account and the till forms.
 *
 * Nothing at all while foreign currency is off: the record is in the base
 * currency and the screen does not ask. Locked, the code is shown read-only
 * and posted through a hidden field, so a save keeps it.
 *
 * @param liveform $liveform
 * @param bool     $locked
 * @param string   $help
 * @return string  HTML
 */
function erp_currency_form_row($liveform, $locked, $help)
{
    if (!erp_fx_enabled()) {
        return '';
    }

    $current = strtoupper(trim((string) $liveform->get_field_value('currency')));

    if ($current === '') {
        $current = erp_base_currency();
    }

    if ($locked) {
        $field = '<input type="hidden" name="currency" value="' . h($current) . '" />
                    <input class="form-control" type="text" id="currency_locked" value="' . h($current) . '" readonly="readonly" />
                    <div class="form-text">' . lang('Cannot be changed once there are movements.') . '</div>';
    } else {
        $options = erp_fx_currency_options();
        // A code that is no longer allowed still has to be shown, or the save
        // would silently move the record to the base currency.
        if (!in_array($current, $options, true)) {
            $options[h($current)] = $current;
        }
        $field = $liveform->output_field(array(
            'type' => 'select', 'id' => 'currency', 'name' => 'currency',
            'class' => 'form-control', 'options' => $options)) . '
                    <div class="form-text">' . $help . '</div>';
    }

    return '
            <div class="row">
                <div class="col-12 pg-field-span-6 my-3">
                    <label for="' . ($locked ? 'currency_locked' : 'currency') . '" class="form-label">' . lang('Currency') . '</label>
                    ' . $field . '
                </div>
            </div>';
}

/**
 * The country the form was sent with, or '' with the field marked when it is
 * not one the store knows. An empty choice stays empty (the store's country
 * applies).
 *
 * @param liveform $liveform
 * @return string
 */
function erp_account_form_country($liveform)
{
    $code = strtoupper(trim((string) $liveform->get_field_value('country_code')));

    if ($code === '') {
        return '';
    }

    $refusal = erp_account_country_refusal($code);

    if ($refusal !== '') {
        $liveform->mark_error('country_code', $refusal);
        return '';
    }

    return $code;
}

/**
 * The choices of the account form's "Document language" box: blank, which
 * names the site's own language, then every language of the site.
 *
 * @return array  label => code
 */
function erp_account_form_language_options()
{
    $languages = erp_account_language_options();
    $options = array(lang(array('string' => 'The site\'s language ({var:1})', 'vars' => (string) reset($languages))) => '');

    return $options + array_flip($languages);
}

/**
 * The fields of the account form, every one of which holds one value.
 *
 * The screens hand them to pg_request_single_values() before they read the
 * post, so one sent as an array (title[]=x) counts as not given: (string)
 * read it as the text "Array" and saved that onto the card.
 *
 * @return array
 */
function erp_account_form_single_fields()
{
    return array('title', 'kind', 'status', 'is_person', 'tax_number', 'tax_office', 'email', 'phone', 'address', 'district', 'city', 'state',
        'postcode', 'country_code', 'currency', 'contact_id', 'notes', 'payment_days', 'overdue_notify_days', 'overdue_notify_customer', 'lead_days', 'language',
        'invoice_email', 'invoice_mail', 'credit_limit', 'opening_amount', 'opening_date', 'opened_values');
}

/**
 * The format checks an account card is held to on save, marked on the
 * fields. An empty field is not judged here - the e-document readiness
 * check says what a document still needs.
 *
 * Everywhere: a tax number is letters, digits and the usual separators, and
 * fits the card. For a Turkish account (its own country, or the store's
 * when it has none) also the tax authority's rules - ten or eleven digits
 * whose check digits hold, a five-digit postcode, a person's name in two
 * parts - because GİB's integrators refuse a document without them and the
 * card is where the mistake is cheapest to fix. Other countries' formats
 * are too many to check and are taken as typed.
 *
 * @param liveform $liveform
 * @param string   $country_code  The account's country; the store's when empty
 * @param int|string|null $stored_credit_limit  the limit kept now, null for a new account
 * @return void
 */
function erp_account_form_check_formats($liveform, $country_code = '', $stored_credit_limit = null)
{
    $country = erp_account_country($country_code);
    $tax = erp_tax_number_check((string) $liveform->get_field_value('tax_number'), $country);

    if ($tax['error'] !== '') {
        $liveform->mark_error('tax_number', $tax['error']);
    }

    // The box stops typing at the limit, but one filled from a contact's two
    // address lines can come longer.
    if (erp_account_address_too_long($liveform->get_field_value('address'))) {
        $liveform->mark_error('address', lang(array('string' => 'The address can be at most {var:1} characters long.', 'vars' => array(erp_account_address_max()))));
    }

    $postcode = trim((string) $liveform->get_field_value('postcode'));

    if (($postcode !== '') && ($country !== '') && function_exists('erp_edoc_postcode_valid') && !erp_edoc_postcode_valid($postcode, $country)) {
        $liveform->mark_error('postcode', lang('A Turkish postcode has five digits.'));
    }

    $credit_limit = trim((string) $liveform->get_field_value('credit_limit'));

    if (($credit_limit !== '') && (!erp_credit_limit_text_valid($credit_limit) || (erp_kurus($credit_limit) < 0))) {
        $liveform->mark_error('credit_limit', lang('Enter the credit limit as an amount, or leave it empty for none.'));
    } elseif (($credit_limit !== '') && !erp_account_amount_fits(erp_kurus($credit_limit))) {
        // Twenty digits read as a float, which the save cast to a random
        // integer (a warning from PHP 8.5).
        $liveform->mark_error('credit_limit', lang('The amount is too large.'));
    } elseif (($refusal = pg_money_fraction_refusal(lang('Credit limit'), erp_kurus($credit_limit), erp_base_currency(), $stored_credit_limit, $credit_limit)) !== '') {
        $liveform->mark_error('credit_limit', h($refusal));
    }

    // Checked like the invoice address: the invoice mail falls back to it,
    // and the mails skip an address filter_var() refuses.
    $email = trim((string) $liveform->get_field_value('email'));

    if (($email !== '') && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $liveform->mark_error('email', lang('Please enter a valid email address.'));
    }

    $invoice_email = trim((string) $liveform->get_field_value('invoice_email'));

    if (($invoice_email !== '') && !filter_var($invoice_email, FILTER_VALIDATE_EMAIL)) {
        $liveform->mark_error('invoice_email', lang('The invoice e-mail address is not an e-mail address.'));
    }

    // A Turkish person's card needs a first name and a surname: an
    // individual is carried that way on every GİB e-document.
    if (($country === 'TR') && ((string) $liveform->get_field_value('is_person') === '1') && (trim((string) $liveform->get_field_value('title')) !== '')
        && function_exists('erp_edoc_person_name') && (erp_edoc_person_name((string) $liveform->get_field_value('title')) === null)) {
        $liveform->mark_error('title', lang('A person needs a first name and a surname. If this is a company, choose company as the taxpayer type.'));
    }
}

/**
 * Whether a figure typed on the account form fits the card: a true integer
 * of kurus no larger than the line cap (ERP_MAX_LINE_AMOUNT, ten trillion
 * in the main unit) either way. erp_kurus() reads more than sixteen whole
 * digits as a float, and an (int) cast of it stored a random number. Pure.
 *
 * @param int|float $kurus
 * @return bool
 */
function erp_account_amount_fits($kurus)
{
    return is_int($kurus) && ($kurus <= ERP_MAX_LINE_AMOUNT) && ($kurus >= -ERP_MAX_LINE_AMOUNT);
}

/**
 * How many characters the opening amount and the credit limit boxes hold:
 * the largest figure erp_account_amount_fits() takes, with a sign, both
 * decimals and a thousands mark every three digits. Fifteen cut one
 * billion with kurus short in the opening box. Pure.
 *
 * @return int
 */
function erp_account_amount_box_width()
{
    return strlen('-' . number_format(ERP_MAX_LINE_AMOUNT / 100, 2, ',', '.'));
}

/**
 * Why an opening figure cannot be booked, or '': one that does not fit the
 * card (erp_account_amount_fits()), or whose base figure at the opening
 * rate would pass ERP_MAX_BASE_AMOUNT, where erp_to_base() no longer
 * returns a true integer and the ledger row got a random base amount. Pure.
 *
 * @param int|float $kurus          The opening figure in the account currency
 * @param float     $exchange_rate  Base units per unit; 1 in the base currency
 * @return string
 */
function erp_account_opening_refusal($kurus, $exchange_rate = 1.0)
{
    if (!erp_account_amount_fits($kurus)) {
        return lang('The amount is too large.');
    }

    if (!erp_base_amount_fits($kurus, $exchange_rate)) {
        return lang('The amount is too large in the home currency.');
    }

    return '';
}

/**
 * Marks the tax number when another active account already holds it, with
 * the message the New account dialog shows. The CSV import matches cards
 * by this number and account sync skips a number two cards carry, so a
 * second card with it would never be found again.
 *
 * Runs after erp_account_form_check_formats(): an empty or malformed
 * number is not looked up. On edit ($stored_number given) only a changed
 * number is checked, as the ERP API does, so cards that already share one
 * still save.
 *
 * @param liveform      $liveform
 * @param string        $country_code   The account's country; the store's when empty
 * @param int           $account_id     The card being saved, 0 when new
 * @param string|null   $stored_number  The card's saved number on edit, null on create
 * @param callable|null $lookup         function ($number, $account_id): array('id', 'title')|null; the database by default
 * @return void
 */
function erp_account_form_check_tax_number_taken($liveform, $country_code, $account_id = 0, $stored_number = null, $lookup = null)
{
    $country = erp_account_country($country_code);
    $tax = erp_tax_number_check((string) $liveform->get_field_value('tax_number'), $country);

    if (($tax['value'] === '') || ($tax['error'] !== '')) {
        return;
    }

    // Both sides normalised: an older card may hold the number with spaces.
    if (($stored_number !== null) && ($tax['value'] === erp_tax_number_check((string) $stored_number, $country)['value'])) {
        return;
    }

    if ($lookup === null) {
        $lookup = function ($number, $account_id) {
            return erp_account_by_tax_number($number, $account_id, true);
        };
    }

    $other = $lookup($tax['value'], (int) $account_id);

    if (is_array($other)) {
        $liveform->mark_error('tax_number', lang(array(
            'string' => 'This number already belongs to the account “{var:1}”. Search for it instead.',
            'vars' => array(h((string) $other['title'])),
        )));
    }
}

/**
 * What a VIES answer about an account card's tax number means for the save:
 * error stops the form on the tax number box; notice (confirmed) and
 * warning (not confirmed) are shown on the next screen. Pure.
 *
 * A confirmed id and a VIES that cannot be reached never stop the save: the
 * card is the accountant's record, and the service being down is no reason
 * to lose what was typed. Whether an id VIES does not know (or one that is
 * not shaped like a VAT id) is refused or only warned about is the caller's
 * $refuse_invalid: a card may hold a national tax number that is no EU VAT id.
 *
 * @param array $check           an answer of pg_vat_check(), array() for none
 * @param bool  $refuse_invalid  Refuse an unknown or malformed id instead of warning
 * @return array{error:string,notice:string,warning:string}
 */
function erp_account_vat_outcome(array $check, $refuse_invalid)
{
    $outcome = array('error' => '', 'notice' => '', 'warning' => '');
    $status = (string) ($check['status'] ?? '');

    if ($status === 'valid') {
        $name = trim((string) ($check['name'] ?? ''));
        $outcome['notice'] = ($name !== '')
            ? lang(array('string' => 'The EU VAT service (VIES) confirmed the tax number ({var:1}).', 'vars' => array(h($name))))
            : lang('The EU VAT service (VIES) confirmed the tax number.');
    } elseif ($status === 'unavailable') {
        $outcome['warning'] = lang('The EU VAT service (VIES) could not be reached, so the tax number was saved unchecked.');
    } elseif (($status === 'invalid') || ($status === 'malformed')) {
        $text = ($status === 'malformed')
            ? lang('This is not a valid EU VAT id for the account\'s country.')
            : lang('The EU VAT service (VIES) does not know this tax number.');
        $outcome[$refuse_invalid ? 'error' : 'warning'] = $text;
    }

    return $outcome;
}

/**
 * Checks the card's tax number against VIES when it is an EU VAT id that
 * matters across a border: the account's country and the store's are both
 * member states and differ (pg_vat_checkout_applies(), as at checkout). A
 * Turkish card, a card in the store's own country or one outside the EU
 * never reaches VIES. On edit only a changed number is checked (compared
 * without case and separators), so saving an untouched card makes no call.
 *
 * Runs after erp_account_form_check_formats(): a number already marked is
 * not sent. An error is marked on the tax number box; the notice and the
 * warning are returned for the screen the save goes to.
 *
 * @param liveform      $liveform
 * @param string        $country_code    The account's country; the store's when empty
 * @param string|null   $stored_number   The card's saved number on edit, null on create
 * @param bool          $refuse_invalid  See erp_account_vat_outcome()
 * @param callable|null $check           function ($number, $country): pg_vat_check()'s answer; VIES by default
 * @param string|null   $store_country   The store's country; erp_default_country_code() by default
 * @return array{notice:string,warning:string}
 */
function erp_account_form_check_vat($liveform, $country_code, $stored_number = null, $refuse_invalid = false, $check = null, $store_country = null)
{
    $number = trim((string) $liveform->get_field_value('tax_number'));

    if (($number === '') || $liveform->check_field_error('tax_number')) {
        return array('notice' => '', 'warning' => '');
    }

    $outcome = erp_account_vat_answer($number, $country_code, $stored_number, $refuse_invalid, $check, $store_country);

    if ($outcome['error'] !== '') {
        $liveform->mark_error('tax_number', $outcome['error']);
    }

    return array('notice' => $outcome['notice'], 'warning' => $outcome['warning']);
}

/**
 * What VIES says about one tax number, for a number that is not on the form
 * too: the parameters and the cases it is asked in are those of
 * erp_account_form_check_vat().
 *
 * @param string        $number
 * @param string        $country_code
 * @param string|null   $stored_number
 * @param bool          $refuse_invalid
 * @param callable|null $check
 * @param string|null   $store_country
 * @return array{error:string,notice:string,warning:string}
 */
function erp_account_vat_answer($number, $country_code, $stored_number = null, $refuse_invalid = false, $check = null, $store_country = null)
{
    $nothing = array('error' => '', 'notice' => '', 'warning' => '');
    $country = erp_account_country($country_code);
    $store = ($store_country === null) ? erp_default_country_code() : strtoupper(trim((string) $store_country));

    if (!pg_vat_checkout_applies($number, $country, $store)) {
        return $nothing;
    }

    $key = function ($value) {
        return strtoupper((string) preg_replace('/[\s.\/_-]+/', '', (string) $value));
    };

    if (($stored_number !== null) && ($key($number) === $key($stored_number))) {
        return $nothing;
    }

    if ($check === null) {
        $check = function ($number, $country) {
            return pg_vat_check($number, array('country' => $country));
        };
    }

    return erp_account_vat_outcome((array) $check($number, $country), $refuse_invalid);
}

/**
 * The payment term and the reminder threshold as posted, trimmed, with a
 * value that is not whole days from 0 to 3650 marked on its field.
 *
 * @param liveform $liveform
 * @return array  array($payment_days, $overdue_notify_days) as strings
 */
function erp_account_form_check_days($liveform)
{
    $payment_days = trim((string) $liveform->get_field_value('payment_days'));

    if (erp_account_days_refused($payment_days)) {
        $liveform->mark_error('payment_days', lang('Payment term must be a whole number of days, 0 to 3650.'));
    }

    $overdue_notify_days = trim((string) $liveform->get_field_value('overdue_notify_days'));

    if (erp_account_days_refused($overdue_notify_days)) {
        $liveform->mark_error('overdue_notify_days', lang('Reminder threshold must be a whole number of days, 0 to 3650.'));
    }

    $lead_days = trim((string) $liveform->get_field_value('lead_days'));

    if (($lead_days !== '') && ((preg_match('/^[0-9]{1,3}$/', $lead_days) !== 1) || ((int) $lead_days > 365))) {
        $liveform->mark_error('lead_days', lang('Lead time must be a whole number of days, 0 to 365.'));
    }

    return array($payment_days, $overdue_notify_days);
}

/**
 * The account's columns compared with what Edit Account was drawn with.
 *
 * @return array column => kind (includes/fn/form_opened_values.php)
 */
function erp_account_form_opened_kinds()
{
    return array_diff_key(pg_form_opened_kinds('erp_accounts'), array_flip(array(
        'id', 'balance', 'balance_fc', 'balance_updated_at', 'created_by', 'created_at', 'updated_at')));
}

/**
 * The fields nobody changed on Edit Account since it was drawn.
 *
 * @param liveform $liveform
 * @param array    $fields erp_account_form_save_fields(), or some of them
 * @return array column names
 */
function erp_account_form_untouched($liveform, array $fields)
{
    return pg_form_opened_untouched($liveform->get_field_value('opened_values'), $fields, erp_account_form_opened_kinds());
}

/**
 * The notice above the form of an account that carries a contact number
 * nobody can tell the holder of (pg_contact_account_holder()), with the two
 * answers: the buttons send contact_choice, link or let_go.
 *
 * @param array $account  erp_accounts row
 * @param bool  $may_use  whether the viewer may change the account
 * @return string  HTML, '' when there is nothing to choose
 */
function erp_account_contact_choice_html($account, $may_use)
{
    $contact_id = (int) $account['contact_id'];

    if (pg_contact_account_holder((int) $account['id'], $contact_id) !== 'undecided') {
        return '';
    }

    $button = function ($choice, $class, $text) {
        return '<button type="submit" name="contact_choice" value="' . $choice . '" class="pg-button ' . $class . ' pg-button-sm">' . h($text) . '</button>';
    };

    return '<div class="alert theme-warning d-flex flex-wrap align-items-center gap-3 mb-0" data-erp-contact-choice>'
        . '<div class="d-flex align-items-start gap-3 min-w-0"><i class="bi bi-person-exclamation" aria-hidden="true"></i><span class="min-w-0 text-break">'
        . h(lang(array('string' => 'This account carries contact number {var:1}, but it is not known whether it is the account of the contact who has that number now. Until you choose, no order of the contact is billed to it.', 'vars' => $contact_id))) . '</span></div>'
        . ($may_use ? '<div class="d-flex flex-wrap gap-2">' . $button('link', 'pg-button-quiet', lang('Link the contact')) . $button('let_go', 'pg-button-ghost', lang('Not this contact\'s')) . '</div>' : '')
        . '</div>';
}

/**
 * The press of one of them.
 *
 * @param array $account  erp_accounts row
 * @param mixed $choice   link or let_go
 * @return array  success, text
 */
function erp_account_contact_choose($account, $choice)
{
    $contact_id = (int) $account['contact_id'];

    // Chosen by somebody else in the meantime.
    if (!in_array($choice, array('link', 'let_go'), true) || (pg_contact_account_holder((int) $account['id'], $contact_id) !== 'undecided')) {
        return array('success' => false, 'text' => lang('Nothing was changed: the account or the contact has changed in the meantime.'));
    }

    $done = erp_account_link_contact((int) $account['id'], ($choice === 'link') ? $contact_id : 0);

    return array('success' => $done['success'], 'text' => !$done['success'] ? $done['error']
        : (($choice === 'link') ? lang('The contact is linked to this account.') : lang('The account no longer carries the number of a contact.')));
}

/**
 * The contact Edit Account shows for an account: the one it is known to be
 * of, 0 while its number is not known to be its contact's. Such a number is
 * left as it is by a save that picks nobody.
 *
 * @param array $account  erp_accounts row
 * @return int
 */
function erp_account_form_contact_shown($account)
{
    return in_array(pg_contact_account_holder((int) $account['id'], (int) $account['contact_id']), array('', 'theirs'), true) ? (int) $account['contact_id'] : 0;
}

/**
 * Refuses a picked contact that was deleted while the form was open, and
 * puts the account's stored contact back. The card names no deleted contact
 * and has no Unlink for one, so its number left in the form would refuse
 * every later save too.
 *
 * @param liveform $liveform
 * @param int      $stored_id  the contact the account is saved with, 0 for none
 * @return bool  true when it was refused
 */
function erp_account_form_let_gone_contact_go($liveform, $stored_id)
{
    $contact_id = max(0, (int) $liveform->get_field_value('contact_id'));

    if (($contact_id === 0) || ($contact_id === (int) $stored_id)
        || ((int) db_value("SELECT COUNT(*) FROM contacts WHERE id = '" . $contact_id . "'") > 0)) {
        return false;
    }

    $liveform->assign_field_value('contact_id', (string) (int) $stored_id);
    $liveform->mark_error('contact_id', lang('The contact could not be found.'));

    return true;
}

/**
 * The card's fields as erp_account_save() takes them, without 'id' and
 * 'created_by'. Every key is sent: the save writes some columns (contact,
 * state, country, invoice e-mail, credit limit) only when their key is
 * present, so a key left out would quietly keep the stored value.
 *
 * @param liveform $liveform
 * @param string   $country_code  The checked country choice, '' for none
 * @param string   $currency      The account's currency, decided by the screen
 * @param int      $contact_id    The checked contact link, 0 for none
 * @param string   $payment_days
 * @param string   $overdue_days
 * @param string   $fallback_country  Saved when no country was chosen: the
 *                                store's when creating, '' when editing
 * @return array
 */
function erp_account_form_save_fields($liveform, $country_code, $currency, $contact_id, $payment_days, $overdue_days, $fallback_country = '')
{
    $country_code = ($country_code !== '') ? $country_code : (string) $fallback_country;

    // A Turkish address has no state: the province is the city. A state
    // typed there, or held by an older card whose state box the form hides,
    // fills an empty city rather than being dropped (erp_api_account_state_rule()).
    $state = (string) $liveform->get_field_value('state');
    $city = (string) $liveform->get_field_value('city');

    if (($state !== '') && (erp_account_country($country_code) === 'TR')) {
        if (trim($city) === '') {
            $city = $state;
        }
        $state = '';
    }

    // Saved the way erp_tax_number_check() reads it: a Turkish number as its
    // digits (734.512.8907 is 7345128907), like the API and the New account
    // dialog; elsewhere as typed.
    $tax_number = (string) $liveform->get_field_value('tax_number');

    // Only a number with separators asks for the country.
    if ((preg_match('/\D/', $tax_number) === 1) && (preg_match('/^[0-9\s.\-]+$/', $tax_number) === 1)
        && (erp_account_country($country_code) === 'TR')) {
        $tax_number = preg_replace('/\D/', '', $tax_number);
    }

    return array(
        'contact_id' => (int) $contact_id,
        'kind' => $liveform->get_field_value('kind'),
        'title' => $liveform->get_field_value('title'),
        'is_person' => ($liveform->get_field_value('is_person') === '1'),
        'tax_number' => $tax_number,
        'tax_office' => $liveform->get_field_value('tax_office'),
        'email' => $liveform->get_field_value('email'),
        'phone' => $liveform->get_field_value('phone'),
        'address' => $liveform->get_field_value('address'),
        'district' => $liveform->get_field_value('district'),
        'city' => $city,
        'state' => $state,
        'postcode' => $liveform->get_field_value('postcode'),
        'country_code' => $country_code,
        'currency' => $currency,
        'status' => $liveform->get_field_value('status'),
        'notes' => $liveform->get_field_value('notes'),
        'payment_days' => (int) $payment_days,
        'lead_days' => min(365, max(0, (int) $liveform->get_field_value('lead_days'))),
        'overdue_notify_days' => (int) $overdue_days,
        'overdue_notify_customer' => ($liveform->get_field_value('overdue_notify_customer') === '1'),
        'invoice_email' => (string) $liveform->get_field_value('invoice_email'),
        'invoice_mail' => ($liveform->get_field_value('invoice_mail') === '1'),
        'credit_limit' => erp_kurus((string) $liveform->get_field_value('credit_limit')),
        'language' => (string) $liveform->get_field_value('language'),
    );
}
