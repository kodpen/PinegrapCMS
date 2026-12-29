<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a payment service must be told about the buyer and the order of a
 * booking's deposit or of a form's fee does not hold yet: the payment step
 * asks for the missing fields alone, checks them as the checkout does and
 * writes them on that order as its billing address. Loaded by the two
 * payments that use it (form_payment_step.php, booking_deposit_pay.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The fields of orders.billing_* a payment method is refused without. A
 * method that is not listed needs none of them.
 *
 * @return array method => field names without billing_
 */
function pg_form_payment_needs()
{
    return array(
        'Pay With Iyzico' => array('first_name', 'last_name', 'email_address', 'address_1', 'city', 'country', 'state', 'zip_code'),
        'PayTR'           => array('first_name', 'last_name', 'email_address', 'phone_number', 'address_1', 'city', 'country', 'state'),
    );
}

/**
 * The countries and states the step asks with, as the checkout reads them.
 *
 * @return array states (country code => list of [code, name]), zip (codes of
 *               the countries that ask for one), codes, default
 */
function pg_form_payment_places()
{
    pg_widget_load('express_order');
    pg_widget_load('shipping_address');

    return _eo_state_list_place() + array('codes' => array_column(_eo_country_rows(), 'code'), 'default' => _eo_default_country());
}

/**
 * The fields a method needs and the order does not hold. The state and the
 * zip code are asked where the address's country has them, as at the
 * checkout. Pure.
 *
 * @param string $method
 * @param array  $order  the orders row
 * @param array  $places pg_form_payment_places()
 * @return array field names without billing_
 */
function pg_form_payment_missing($method, array $order, array $places)
{
    $country = trim((string) ($order['billing_country'] ?? ''));
    $missing = array();

    foreach (pg_form_payment_needs()[(string) $method] ?? array() as $field) {
        if ((trim((string) ($order['billing_' . $field] ?? '')) === '')
            && (($field !== 'state') || !empty($places['states'][$country]))
            && (($field !== 'zip_code') || in_array($country, $places['zip'], true))) {
            $missing[] = $field;
        }
    }

    return $missing;
}

/**
 * The missing fields as they are drawn: while the country itself is asked,
 * the state and the zip code are drawn with it and follow it. Pure.
 *
 * @param string $method
 * @param array  $order
 * @param array  $places
 * @return array
 */
function pg_form_payment_asked($method, array $order, array $places)
{
    $missing = pg_form_payment_missing($method, $order, $places);

    foreach (in_array('country', $missing, true) ? array_intersect(array('state', 'zip_code'), pg_form_payment_needs()[(string) $method]) : array() as $field) {
        if (trim((string) ($order['billing_' . $field] ?? '')) === '') {
            $missing[] = $field;
        }
    }

    return $missing;
}

/**
 * Reads the posted fields into the form of this payment and marks what is
 * missing or wrong. Pure but for the form.
 *
 * @param object $form   liveform of the payment
 * @param string $method
 * @param array  $order
 * @param array  $places
 * @param array  $posted
 * @return array column => value to write; what is wrong stands on the form
 */
function pg_form_payment_buyer_read($form, $method, array $order, array $places, array $posted)
{
    $values = array();

    foreach (pg_form_payment_asked($method, $order, $places) as $field) {
        $name = 'billing_' . $field;
        $values[$name] = (isset($posted[$name]) && is_string($posted[$name])) ? trim($posted[$name]) : '';

        if (($field === 'country') && !in_array($values[$name], $places['codes'], true)) {
            $values[$name] = '';
        }
    }

    $whole = $values + $order;
    $states = $places['states'][(string) ($whole['billing_country'] ?? '')] ?? array();

    // The pick list of another country, sent by a browser without scripts,
    // is no state of this one.
    if (isset($values['billing_state']) && $states) {
        $values['billing_state'] = pg_sa_state_pick($values['billing_state'], $states);
    }

    foreach ($values as $name => $value) {
        $form->set($name, $value);
    }

    $words = array('first_name' => lang('First Name is required.'), 'last_name' => lang('Last Name is required.'),
        'email_address' => lang('Email is required.'), 'phone_number' => lang('Phone is required.'), 'address_1' => lang('Address 1 is required.'),
        'country' => lang('Country is required.'), 'zip_code' => pg_address_required_error('zip', $whole['billing_country'] ?? ''));

    foreach (pg_form_payment_missing($method, $values + $order, $places) as $field) {
        $form->mark_error('billing_' . $field, $words[$field] ?? pg_address_required_error($field, $whole['billing_country'] ?? ''));
    }

    if (!empty($values['billing_email_address']) && !validate_email_address($values['billing_email_address'])) {
        $form->mark_error('billing_email_address', lang('Email is invalid.'));
    }

    pg_address_liveform_lengths($form, 'billing_');

    return array_filter($values, 'strlen');
}

/**
 * Asks the visitor for what the chosen method needs, or writes on the order
 * what they answered. Called before the driver is.
 *
 * @param string $method
 * @param array  $order  the orders row, by reference: the written fields
 * @return array|null the outcome that shows the payment again, null to go on
 */
function pg_form_payment_buyer_ask($method, array &$order)
{
    $form = new liveform('payment_buyer', (int) $order['id']);
    $form->remove_form();

    if (!isset(pg_form_payment_needs()[(string) $method])) {
        return null;
    }

    $places = pg_form_payment_places();

    if (!pg_form_payment_missing($method, $order, $places)) {
        return null;
    }

    $form->set('payment_method', (string) $method);

    // Not asked yet: shown without a word of refusal.
    if (!isset($_POST['billing_asked'])) {
        return array('outcome' => 'failed', 'error' => '');
    }

    $values = pg_form_payment_buyer_read($form, $method, $order, $places, $_POST);
    $errors = $form->check_form_errors() ? $form->get_errors() : array();

    if ($errors) {
        return array('outcome' => 'failed', 'error' => implode(' ', $errors));
    }

    db_q("UPDATE orders SET " . implode(' = ?, ', array_keys($values)) . " = ? WHERE id = ? AND status = 'incomplete'",
        array_merge(array_values($values), array((int) $order['id']))) or output_error('Query failed.');
    $order = $values + $order;
    $form->remove_form();

    return null;
}

/**
 * What the fields start with: what was typed, else the signed-in customer's
 * own contact when the order is theirs, never a contact found by a typed
 * e-mail address. The contact's address is taken only for an order that
 * holds no part of one.
 *
 * @param object $form
 * @param array  $order
 * @return array billing column => value
 */
function pg_form_payment_buyer_start($form, array $order)
{
    foreach (array_unique(array_merge(...array_values(pg_form_payment_needs()))) as $field) {
        if ($form->get_field_value('billing_' . $field) !== null) {
            return array();
        }
    }

    $user_id = (defined('USER_LOGGED_IN') && USER_LOGGED_IN && defined('USER_ID')) ? (int) USER_ID : 0;

    if (($user_id <= 0) || ((int) ($order['user_id'] ?? 0) !== $user_id)) {
        return array();
    }

    $contact = db_item("SELECT contacts.* FROM user INNER JOIN contacts ON contacts.id = user.user_contact WHERE user.user_id = '" . $user_id . "' LIMIT 1");
    $address = array('address_1', 'city', 'state', 'zip_code', 'country');
    $partly = trim(implode('', array_map(function ($field) use ($order) {
        return (string) ($order['billing_' . $field] ?? '');
    }, $address))) !== '';
    $values = array();

    foreach (pg_form_payment_contact(is_array($contact) ? $contact : null, '', $user_id) as $field => $value) {
        if (!$partly || !in_array($field, $address, true)) {
            $values['billing_' . $field] = (string) $value;
        }
    }

    return $values;
}

/**
 * The fields the payment step draws for the order, under one line that says
 * who asks for them. Beside other payment choices they are shown while the
 * method that needs them is the chosen one; without scripts they stay shown
 * and optional, and the server asks for them.
 *
 * @param array  $methods pg_form_payment_methods()
 * @param array  $order   the orders row
 * @param string $form_id the id of the <form> they are drawn in
 * @param array|null $places pg_form_payment_places(), read when null
 * @return array html ('' when nothing is asked), chosen (the method to keep)
 */
function pg_form_payment_buyer_html(array $methods, array $order, $form_id, $places = null)
{
    $form = new liveform('payment_buyer', (int) $order['id']);
    $answer = array('html' => '', 'chosen' => (string) $form->get_field_value('payment_method'));
    $needing = array_intersect_key($methods, pg_form_payment_needs());

    if (!$needing) {
        return $answer;
    }

    $places = $places ?? pg_form_payment_places();
    $asked = array();
    $askers = array();
    $asking = array();

    foreach (array_keys($needing) as $method) {
        foreach (pg_form_payment_asked($method, $order, $places) as $field) {
            $asked[] = $field;
            $askers[$field][] = $method;
            $asking[$method] = $needing[$method];
        }
    }

    if (!$asked) {
        return $answer;
    }

    $start = pg_form_payment_buyer_start($form, $order);
    $value = function ($field) use ($form, $start) {
        return (string) ($form->get_field_value('billing_' . $field) ?? $start['billing_' . $field] ?? '');
    };
    $country = in_array('country', $asked, true) ? $value('country') : (string) $order['billing_country'];
    $country = (($country === '') && in_array('country', $asked, true)) ? $places['default'] : $country;
    $must = (count($methods) > 1) ? ' data-pg-pay-must' : ' required';
    $star = '<span class="text-danger">*</span>';
    $rows = '';

    foreach (array(
        'first_name'    => array(lang('First Name'), 'text', 'given-name'),
        'last_name'     => array(lang('Last Name'), 'text', 'family-name'),
        'email_address' => array(lang('Email'), 'email', 'email'),
        'phone_number'  => array(lang('Phone'), 'tel', 'tel'),
        'address_1'     => array(lang('Address 1'), 'text', 'address-line1'),
        'country'       => array(lang('Country'), '', 'country'),
        'state'         => array(lang('State / Province'), '', ''),
        'city'          => array(lang('City'), 'text', 'address-level2'),
        'zip_code'      => array(lang('Zip / Postal Code'), 'text', 'postal-code'),
    ) as $field => $box) {
        if (!in_array($field, $asked, true)) {
            continue;
        }

        $name = 'billing_' . $field;
        $wrong = $form->check_field_error($name);
        $said = $wrong ? '<div class="invalid-feedback d-block">' . h((string) $form->get($name, 'error_message')) . '</div>' : '';

        if ($field === 'state') {
            $rows .= str_replace(array(' required data-pg-sa-state="list"', '</select></div>', 'class="form-select"'),
                array($must . ' data-pg-sa-state="list"' . ($wrong ? ' aria-invalid="true"' : ''), '</select>' . $said . '</div>', 'class="form-select' . ($wrong ? ' is-invalid' : '') . '"'),
                _eo_state_row_html('billing_', $value('state'), $places['states'][$country] ?? array(), pg_address_labels_html($box[0], 'state', 'billing_country', $country)));
            continue;
        }

        $label = array('text' => h($box[0]), 'attrs' => '');
        $slot = array('city' => 'city', 'zip_code' => 'zip')[$field] ?? '';

        if (($slot !== '') && in_array('country', $asked, true)) {
            $label = pg_address_labels_html($box[0], $slot, 'billing_country', $country);
        } elseif ($slot !== '') {
            // No country box to follow: the word of the order's own country.
            $label['text'] = h(pg_address_label_swap($box[0], pg_address_label_words()[$slot], pg_address_label_form($country)) ?? $box[0]);
        }

        $zip_free = ($field === 'zip_code') && !in_array($country, $places['zip'], true);
        $attrs = ' id="' . $name . '" name="' . $name . '" autocomplete="' . $box[2] . '"' . ($zip_free ? '' : $must) . ($wrong ? ' aria-invalid="true"' : '');
        $own = (count($askers[$field]) < count($asking)) ? ' data-pg-pay-for="' . h(implode('|', $askers[$field])) . '"' : '';
        $rows .= '<div class="col-12 col-md-6 mb-3"' . $own . '><label class="form-label small fw-semibold" for="' . $name . '"' . $label['attrs'] . '>' . $label['text'] . ' '
            . ($zip_free ? str_replace('">', '" hidden>', $star) : $star) . '</label>'
            . (($field === 'country')
                ? '<select class="form-select' . ($wrong ? ' is-invalid' : '') . '"' . $attrs . '><option value="">' . h(lang('Select...')) . '</option>' . _eo_country_options($country) . '</select>'
                : '<input type="' . $box[1] . '" class="form-control' . ($wrong ? ' is-invalid' : '') . '" value="' . h($value($field)) . '" maxlength="' . (int) pg_address_text_field($name)[0] . '"' . $attrs . '>')
            . $said . '</div>';
    }

    $answer['html'] = '<fieldset class="mb-3" data-pg-pay-buyer><legend class="small text-body-secondary fw-normal fs-6">'
        . h(lang(array('string' => '{var:1}: the payment service asks for these details of the payer. Only what is missing is asked.', 'vars' => array(implode(', ', $asking))))) . '</legend>'
        . '<input type="hidden" name="billing_asked" value="1"><div class="row">' . $rows . '</div></fieldset>'
        . ((count($methods) > 1) ? pg_form_payment_buyer_script($form_id, array_keys($asking)) : '')
        . (in_array('country', $asked, true) ? pg_sa_state_script($form_id, $places['states'], $places['zip'], 'billing_') . pg_ship_to_district_script() : '');

    return $answer;
}

/**
 * Shows the fields while a method that needs them is chosen; switched off,
 * they are neither checked by the browser nor posted. A field only some of
 * those methods ask for follows its own (data-pg-pay-for). Pure.
 *
 * @param string $form_id
 * @param array  $needing methods
 * @return string
 */
function pg_form_payment_buyer_script($form_id, array $needing)
{
    return '<script>(function(){'
        . 'var f=document.getElementById(' . encode_json((string) $form_id) . '),b=f&&f.querySelector("[data-pg-pay-buyer]");if(!b)return;'
        . 'var m=' . str_replace('</', '<\/', encode_json(array_values($needing))) . ';'
        . 'b.querySelectorAll("[data-pg-pay-must]").forEach(function(x){x.required=true;});'
        . 'function show(){var r=f.querySelector("input[name=payment_method]:checked"),on=!!r&&m.indexOf(r.value)!==-1;b.hidden=!on;b.disabled=!on;'
        . 'b.querySelectorAll("[data-pg-pay-for]").forEach(function(x){var no=!r||x.getAttribute("data-pg-pay-for").split("|").indexOf(r.value)===-1;x.hidden=no;x.querySelectorAll("input,select").forEach(function(i){i.disabled=no;});});}'
        . 'f.addEventListener("change",show);show();'
        . '})();</script>';
}
