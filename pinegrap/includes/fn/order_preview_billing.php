<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The billing details the Order Preview asks itself, on a site with no page
 * that takes them: which ones, what they start with, the fields as HTML, and
 * how submit_order() reads, checks and writes them. The sentences and the
 * write are order_billing.php's. Every other site is asked nothing here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php');

/**
 * The billing columns that make up the address, in the order of the form. Pure.
 *
 * @return string[]
 */
function pg_order_preview_billing_address_columns()
{
    return array('billing_country', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code');
}

/**
 * What the Order Preview asks, in the order of the form: nothing where a page
 * of the site takes the billing details or the cart is empty; else who the
 * buyer is, and the address where a tax or a payment service reads it. One
 * recipient's address does for the service, but not for the tax of a line
 * that is not shipped. Pure.
 *
 * @param array $facts billing_page (bool), lines (int), recipients (int),
 *                     tax_unshipped (bool: a taxable line that is not shipped
 *                     while the site takes tax), address_service (bool: a
 *                     service that is sent the address is on for the page)
 * @return string[] billing columns of orders
 */
function pg_order_preview_billing_columns(array $facts)
{
    if (!empty($facts['billing_page']) || empty($facts['lines'])) {
        return array();
    }

    $columns = array('billing_email_address', 'billing_first_name', 'billing_last_name', 'billing_phone_number');

    if (!empty($facts['tax_unshipped']) || (!empty($facts['address_service']) && ((int) ($facts['recipients'] ?? 0) !== 1))) {
        $columns = array_merge($columns, pg_order_preview_billing_address_columns());
    }

    return $columns;
}

/**
 * Whether one of a page's payment methods is sent the buyer's address: the
 * card with the gateways below, Pay With Iyzico and PayTR. Stripe and PayPal
 * are sent the e-mail address alone, a card kept for manual processing and an
 * offline payment go to no service. Pure.
 *
 * @param array  $methods pg_payment_checkout_methods()
 * @param string $gateway ECOMMERCE_PAYMENT_GATEWAY
 * @return bool
 */
function pg_order_preview_billing_service_reads_address(array $methods, $gateway)
{
    $gateways = array('Authorize.Net', 'ClearCommerce', 'First Data Global Gateway', 'PayPal Payflow Pro', 'PayPal Payments Pro', 'Sage', 'Iyzipay');

    return (in_array('Credit/Debit Card', $methods, true) && in_array((string) $gateway, $gateways, true))
        || (bool) array_intersect($methods, array('Pay With Iyzico', 'PayTR'));
}

/**
 * What the Order Preview asks for an order now (pg_order_preview_billing_columns()).
 *
 * @param int $order_id
 * @return string[]
 */
function pg_order_preview_billing_asked($order_id)
{
    if (((int) $order_id <= 0) || (pg_checkout_billing_page_id($_SESSION['ecommerce'] ?? array()) > 0)) {
        return array();
    }

    $lines = (array) db_items(
        "SELECT order_items.ship_to_id, order_items.price, products.taxable, products.recurring
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql());
    $recipients = array();
    $tax_unshipped = false;
    $recurring = false;

    foreach ($lines as $line) {
        if ((int) $line['ship_to_id'] > 0) {
            $recipients[(int) $line['ship_to_id']] = true;
        } elseif (!empty($line['taxable']) && (ECOMMERCE_TAX == true)) {
            $tax_unshipped = true;
        }

        $recurring = $recurring || (!empty($line['recurring']) && ($line['price'] > 0));
    }

    return pg_order_preview_billing_columns(array(
        'lines' => count($lines),
        'recipients' => count($recipients),
        'tax_unshipped' => $tax_unshipped,
        'address_service' => pg_order_preview_billing_service_reads_address(
            pg_payment_checkout_methods(array('recurring' => $recurring, 'card_brands' => true)),
            defined('ECOMMERCE_PAYMENT_GATEWAY') ? ECOMMERCE_PAYMENT_GATEWAY : ''),
    ));
}

/**
 * The columns of an order the fields start from. A country and state without
 * the rest of an address were written while the page was drawn, for the tax:
 * the buyer's own contact goes before them. Pure.
 *
 * @param array $order   the billing columns
 * @param array $contact the signed-in buyer's contact, empty for a guest
 * @return array
 */
function pg_order_preview_billing_order_start(array $order, array $contact)
{
    $typed = trim(($order['billing_address_1'] ?? '') . ($order['billing_address_2'] ?? '') . ($order['billing_city'] ?? '') . ($order['billing_zip_code'] ?? ''));

    if (($typed === '') && (trim((string) ($contact['business_country'] ?? '')) !== '')) {
        $order['billing_country'] = '';
        $order['billing_state'] = '';
    }

    return $order;
}

/**
 * Opens the fields on the page being drawn: a field nobody sent starts with
 * the order's value, else the signed-in buyer's contact, the country else
 * with the shop's default. Where the address is asked, the order takes its
 * country and state, so the tax the page shows is that address's.
 *
 * Called before the page takes the tax.
 *
 * @param int      $order_id
 * @param liveform $form     order_preview
 * @return string[] what is asked; empty also while somebody else's payment
 *                  for the order is open
 */
function pg_order_preview_billing_open($order_id, $form)
{
    $asked = pg_order_preview_billing_asked($order_id);

    if (!$asked) {
        return array();
    }

    pg_widget_load('billing_information');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');

    $order = (array) db_item("SELECT " . implode(', ', pg_order_billing_columns()) . " FROM orders WHERE id = '" . (int) $order_id . "'");
    $contact = (USER_LOGGED_IN && empty($_SESSION['software']['ghost']))
        ? (array) db_item("SELECT " . implode(', ', array_filter(pg_bi_address_fields())) . " FROM contacts WHERE id = '" . (int) USER_CONTACT_ID . "'")
        : array();
    $start = pg_bi_start_values(pg_order_preview_billing_order_start($order, $contact), $contact, false);

    if ($start['billing_country'] === '') {
        $start['billing_country'] = (string) db_value("SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1");
    }

    foreach ($asked as $column) {
        if (!isset($form->get_field($column)['value'])) {
            $form->assign_field_value($column, $start[$column]);
        }
    }

    $place = array();

    foreach (array_intersect(array('billing_country', 'billing_state'), $asked) as $column) {
        $value = $form->get_field_value($column);

        if (is_scalar($value) && ((string) $value !== (string) ($order[$column] ?? ''))) {
            $place[$column] = (string) $value;
        }
    }

    $open = pg_order_under_payment_bill((int) $order_id, function () use ($order_id, $place) {
        if ($place) {
            pg_order_billing_write($order_id, $place);
        }
    });

    return $open ? $asked : array();
}

/**
 * The tax-exempt box of a page that asks the billing details itself: it has
 * none, so the certificate of the signed-in buyer answers for it, as on a
 * billing page whose layout has no box.
 *
 * Called after pg_checkout_exempt_settle(), which says why a certificate no
 * longer holds, and before the page takes the tax.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_preview_billing_exempt($order_id)
{
    pg_checkout_exempt_open((int) $order_id);
    pg_checkout_exempt_drawn((int) $order_id, false);
}

/**
 * The fields as HTML, with the labels, marks and widths of the billing page.
 *
 * @param string[] $asked  pg_order_preview_billing_open()
 * @param liveform $form   order_preview, with the values
 * @param string   $shape  table (the classic page's rows), groups (a layout
 *                         file's) or widget (the designer's widgets' columns)
 * @return string '' when nothing is asked
 */
function pg_order_preview_billing_html(array $asked, $form, $shape)
{
    if (!$asked) {
        return '';
    }

    $table = ($shape === 'table');
    $widget = ($shape === 'widget');
    $address = in_array('billing_country', $asked, true);
    $class = $table ? 'software_input_text' : 'form-control';
    $text = function ($name, $length, $more = array()) use ($form, $class) {
        return $form->output_field($more + array('type' => 'text', 'name' => $name, 'id' => $name, 'maxlength' => (string) $length, 'class' => $class));
    };
    $required = array('required' => 'true');
    $rows = array(
        'billing_email_address' => array(lang('Email') . '*', $text('billing_email_address', 100, $required + array('type' => 'email'))),
        'billing_first_name' => array(lang('First Name') . '*', $text('billing_first_name', 50, $required)),
        'billing_last_name' => array(lang('Last Name') . '*', $text('billing_last_name', 50, $required)),
        'billing_phone_number' => array(lang('Phone') . '*', $text('billing_phone_number', 50, $required + array('type' => 'tel', 'autocomplete' => 'tel'))),
    );
    $script = '';

    if ($address) {
        pg_widget_load('account');

        $options = array();

        foreach (_pg_acct_country_options() as $option) {
            $options[isset($options[$option[1]]) ? $option[1] . ' (' . $option[0] . ')' : $option[1]] = $option[0];
        }

        $select = $table ? 'software_select' : ($widget ? 'form-select' : 'form-control');
        $rows += array(
            'billing_country' => array(lang('Country') . '*', $form->output_field($required + array('type' => 'select', 'name' => 'billing_country', 'id' => 'billing_country', 'options' => $options, 'class' => $select))),
            'billing_address_1' => array(lang('Address 1') . '*', $text('billing_address_1', pg_address_line_length(), $required)),
            'billing_address_2' => array(lang('Address 2'), $text('billing_address_2', pg_address_line_length())),
            'billing_city' => array(lang('City') . '*', $text('billing_city', 50, $required)),
            'billing_state' => array('', $text('billing_state', 50, array('id' => 'billing_state_text_box'))
                . $form->output_field(array('type' => 'select', 'name' => 'billing_state', 'id' => 'billing_state_pick_list', 'class' => $select))),
            'billing_zip_code' => array(lang('Zip / Postal Code'), $text('billing_zip_code', 50)),
        );
        $script = pg_order_preview_billing_places_script();
    }

    $label_class = $widget ? ' class="form-label"' : '';
    $wide = array('billing_email_address', 'billing_address_1', 'billing_address_2');
    $html = '';

    foreach ($rows as $name => $row) {
        if (!in_array($name, $asked, true)) {
            continue;
        }

        $label = '<label' . $label_class . ' for="' . $name . '">' . h($row[0]) . (($name === 'billing_zip_code') ? '<span id="billing_zip_code_required" style="display: none">*</span>' : '') . '</label>';

        if ($name === 'billing_state') {
            $label = '<label' . $label_class . ' for="billing_state_text_box">' . h(lang('State / Province')) . '</label>'
                . '<label' . $label_class . ' for="billing_state_pick_list" style="display: none">' . h(lang('State / Province')) . '*</label>';
        }

        $html .= $table
            ? '<tr><td>' . $label . '</td><td>' . $row[1] . '</td></tr>'
            : '<div class="' . ($widget ? (in_array($name, $wide, true) ? 'col-12 mb-3' : 'col-sm-6 mb-3') : 'form-group') . '">' . $label . $row[1] . '</div>';
    }

    return '<div id="order_preview_billing" style="scroll-margin-top: 7rem">'
        . '<input type="hidden" name="billing_asked" value="1">'
        . ($table ? '<table style="margin-bottom: 1.5em">' . $html . '</table>' : ($widget ? '<div class="row">' . $html . '</div>' : $html))
        . $script
        . '</div>';
}

/**
 * The billing page's script for the state and the zip code of the country.
 *
 * @return string
 */
function pg_order_preview_billing_places_script()
{
    $countries = (array) db_items("SELECT name, code, zip_code_required AS zip FROM countries ORDER BY name", 'code');

    foreach (pg_state_rows() as $state) {
        $countries[$state['country_code']]['states'][] = array('name' => $state['name'], 'code' => $state['code']);
    }

    return '<script>
            software.countries = ' . str_replace('</', '<\/', encode_json($countries)) . ';
            software.init_country({
                country_id: "billing_country",
                state_text_box_id: "billing_state_text_box",
                state_pick_list_id: "billing_state_pick_list",
                zip_code_id: "billing_zip_code"' . pg_address_labels_init_props('billing_city') . '});
        </script>';
}

/**
 * The name a layout file is given while the fields are asked: it prints it
 * where it shows who the order is billed to, and
 * pg_order_preview_billing_into_layout() puts the fields there.
 */
const PG_ORDER_PREVIEW_BILLING_PLACE = 'pg-order-preview-billing-place';

/**
 * Puts the fields into a drawn layout file: in its billing block, without the
 * link of that block that leads nowhere, else under a heading in front of the
 * purchase button. Pure.
 *
 * @param string $html
 * @param string $fields pg_order_preview_billing_html(), '' for none
 * @return string
 */
function pg_order_preview_billing_into_layout($html, $fields)
{
    $html = (string) $html;

    if ((string) $fields === '') {
        return $html;
    }

    $at = strpos($html, PG_ORDER_PREVIEW_BILLING_PLACE);

    if ($at === false) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/legal_documents.php');

        return pg_legal_documents_insert_before_purchase($html, '<h2>' . h(lang('Billing Information')) . '</h2>' . $fields);
    }

    $before = substr($html, 0, $at);
    $after = str_replace(PG_ORDER_PREVIEW_BILLING_PLACE, '', substr($html, $at));
    $heading = preg_match_all('/<h[1-6]\b/i', $before, $headings, PREG_OFFSET_CAPTURE) ? end($headings[0])[1] : $at;

    return substr($before, 0, $heading)
        . preg_replace('/<a\s[^>]*href=""[^>]*>.*?<\/a>/is', '', substr($before, $heading))
        . $fields . $after;
}

/**
 * What is still missing of what is asked, by the checkout's own rule. Pure.
 *
 * @param string[] $asked
 * @param array    $order the billing columns
 * @param array    $needs pg_ship_to_address_needs() of the country
 * @return array column => sentence
 */
function pg_order_preview_billing_missing(array $asked, array $order, array $needs)
{
    return array_intersect_key(pg_order_billing_missing($order, $needs), array_flip($asked));
}

/**
 * Reads what was posted, checks it and writes it on the order: the buyer's
 * part of a purchase. A page drawn before it had the fields posts none of
 * them: it comes back with them, and nothing is written.
 *
 * The caller has asked that the site has no billing page, and that this is no
 * return from a payment.
 *
 * @param int      $order_id
 * @param liveform $liveform order_preview
 * @return array|null whole (bool: every answer is there and right), moved
 *                    (bool: the country or the state is not the one the page
 *                    was drawn with); null when nothing is asked
 */
function pg_order_preview_billing_take($order_id, $liveform)
{
    $asked = pg_order_preview_billing_asked($order_id);
    $liveform->add_fields_to_session();
    pg_liveform_single_values($liveform, array_keys($_POST));
    $liveform->unmark_errors();

    if (!$asked) {
        return null;
    }

    if (!array_intersect($asked, array_keys($_POST))) {
        $liveform->mark_error('incomplete_billing_error', lang('Sorry, your order could not be completed because the billing info is incomplete. Please update the billing info below.'));

        return array('whole' => false, 'moved' => false);
    }

    require_once(PG_FUNCTIONS_DIR . '/shipping.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/ship_to_choice.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/address_places.php');

    // A field that is not asked now is not read, whatever the page posted.
    foreach (array_diff(array_intersect(pg_order_billing_columns(), array_keys($_POST)), $asked) as $column) {
        $liveform->assign_field_value($column, '');
    }

    $address = in_array('billing_country', $asked, true);
    $read = function () use ($liveform, $asked) {
        $values = array();

        foreach ($asked as $column) {
            $values[$column] = (string) $liveform->get_field_value($column);
        }

        return $values;
    };
    $values = $read();
    $needs = ($address && ($values['billing_country'] !== ''))
        ? pg_ship_to_address_needs($values['billing_country'])
        : array('state' => false, 'zip_code' => false);

    foreach (pg_order_preview_billing_missing($asked, $values, $needs) as $column => $sentence) {
        $liveform->mark_error($column, $sentence);
    }

    if (!$liveform->check_field_error('billing_email_address') && !validate_email_address($values['billing_email_address'])) {
        $liveform->mark_error('billing_email_address', lang('Email is invalid.'));
    }

    $held = (array) db_item("SELECT billing_country, billing_state, billing_address_verified FROM orders WHERE id = '" . (int) $order_id . "'");
    $verified = array();

    if ($address) {
        pg_place_liveform_fix($liveform, 'billing_');
    }

    pg_address_liveform_lengths($liveform, 'billing_');

    if ($address) {
        pg_address_liveform_places($liveform, 'billing_');
        $verified['billing_address_verified'] = verify_address(array(
            'liveform' => $liveform,
            'address_type' => 'billing',
            'old_address_verified' => $held['billing_address_verified'] ?? ''));
    }

    $values = $read();
    pg_order_billing_write($order_id, $values + $verified + pg_order_preview_billing_shipping_person($values, $_SESSION['ecommerce']['billing_from_shipping'] ?? null, (int) $order_id));
    $whole = !$liveform->check_form_errors();

    if ($whole && !$address) {
        pg_order_preview_billing_from_recipient($order_id);
    }

    return array(
        'whole' => $whole,
        'moved' => $address && ((($held['billing_country'] ?? '') !== $values['billing_country']) || (($held['billing_state'] ?? '') !== $values['billing_state'])),
    );
}

/**
 * The address an order is billed to where none was asked: its one
 * recipient's, on an order that holds none, or holds the one taken here
 * before the recipient's was changed. One the buyer named as their own (the
 * box of the shipping step) is followed alone, whoever else is in the cart.
 * Pure.
 *
 * @param array $order      the address columns of the order
 * @param array $recipients rows of ship_tos: id, address_1, address_2, city, state, zip_code, country
 * @param mixed $taken      what an earlier call took, null for none
 * @param int   $named      the recipient the box took it from, 0 for none
 * @return array column => value, empty when nothing is taken
 */
function pg_order_preview_billing_recipient_address(array $order, array $recipients, $taken, $named = 0)
{
    $held = array();
    $address = array();

    foreach (pg_order_preview_billing_address_columns() as $column) {
        $held[$column] = (string) ($order[$column] ?? '');
    }

    if (($named > 0) && ($held === $taken)) {
        $recipients = array_filter($recipients, function ($recipient) use ($named) {
            return (int) $recipient['id'] === (int) $named;
        });
    }

    if (count($recipients) !== 1) {
        return array();
    }

    foreach (pg_order_preview_billing_address_columns() as $column) {
        $address[$column] = (string) (reset($recipients)[substr($column, 8)] ?? '');
    }

    $empty = trim($held['billing_address_1'] . $held['billing_address_2'] . $held['billing_city'] . $held['billing_zip_code']) === '';

    return ($empty || ($held === $taken)) ? $address : array();
}

/**
 * The country and state to take off an order that is sent without an address:
 * the page wrote them while it was drawn, for the tax of a line that is not in
 * the cart any more, and the buyer never saw them. Pure.
 *
 * @param array $order the address columns of the order
 * @return array column => '', empty when an address stands beside them
 */
function pg_order_preview_billing_drawn_place(array $order)
{
    $typed = trim(($order['billing_address_1'] ?? '') . ($order['billing_address_2'] ?? '') . ($order['billing_city'] ?? '') . ($order['billing_zip_code'] ?? ''));
    $place = trim(($order['billing_country'] ?? '') . ($order['billing_state'] ?? ''));

    return (($typed === '') && ($place !== '')) ? array('billing_country' => '', 'billing_state' => '') : array();
}

/**
 * pg_order_preview_billing_recipient_address() written on the order, else
 * what pg_order_preview_billing_drawn_place() takes off it.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_preview_billing_from_recipient($order_id)
{
    $kept = $_SESSION['ecommerce']['billing_from_recipient'] ?? null;
    $kept = (is_array($kept) && ($kept['order_id'] === (int) $order_id)) ? $kept : array();
    $named = (int) ($kept['ship_to_id'] ?? 0);
    $order = (array) db_item("SELECT " . implode(', ', pg_order_preview_billing_address_columns()) . " FROM orders WHERE id = '" . (int) $order_id . "'");
    $address = pg_order_preview_billing_recipient_address(
        $order,
        $recipients = (array) db_items("SELECT id, address_1, address_2, city, state, zip_code, country, address_verified FROM ship_tos WHERE order_id = '" . (int) $order_id . "'" . pg_ship_to_active_sql()),
        $kept['address'] ?? null,
        $named);

    if ($address) {
        $verified = array_column($recipients, 'address_verified', 'id');
        pg_order_billing_write($order_id, $address + array('billing_address_verified' => $verified[$named] ?? reset($verified)));
        $_SESSION['ecommerce']['billing_from_recipient'] = array('order_id' => (int) $order_id, 'address' => $address, 'ship_to_id' => isset($verified[$named]) ? $named : 0);
    } elseif ($place = pg_order_preview_billing_drawn_place($order)) {
        pg_order_billing_write($order_id, $place);
    }
}

/**
 * Remembers what the box "My billing address is the same as this shipping
 * address." of the shipping step wrote on the order. The Order Preview that
 * asks the billing details shows neither the title nor the company, and an
 * address only where it asks one, so the buyer could not correct them there:
 * the first two go with the recipient's name, the address with the
 * recipient's address (pg_order_preview_billing_recipient_address()).
 *
 * @param int $order_id
 * @param int $ship_to_id the recipient the box was ticked for
 * @return void
 */
function pg_order_preview_billing_same_as_shipping($order_id, $ship_to_id)
{
    $order = db_item("SELECT " . implode(', ', pg_order_billing_columns()) . " FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order)) {
        return;
    }

    $_SESSION['ecommerce']['billing_from_shipping'] = array('order_id' => (int) $order_id)
        + array_map('strval', array_intersect_key($order, array_flip(array('billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company'))));

    $address = array();

    foreach (pg_order_preview_billing_address_columns() as $column) {
        $address[$column] = (string) $order[$column];
    }

    $_SESSION['ecommerce']['billing_from_recipient'] = array('order_id' => (int) $order_id, 'address' => $address, 'ship_to_id' => (int) $ship_to_id);
}

/**
 * The title and the company of an order whose billing details the shipping
 * step took from a recipient: the recipient's while the buyer keeps that name
 * on the page, none for another person. Pure.
 *
 * @param array $values   the posted columns
 * @param mixed $kept     what pg_order_preview_billing_same_as_shipping() kept
 * @param int   $order_id
 * @return array column => value, empty when nothing was taken for this order
 */
function pg_order_preview_billing_shipping_person(array $values, $kept, $order_id)
{
    if (!is_array($kept) || ((int) ($kept['order_id'] ?? 0) !== (int) $order_id)) {
        return array();
    }

    $same = pg_order_billing_name_key($values['billing_first_name'] ?? '', $values['billing_last_name'] ?? '')
        === pg_order_billing_name_key($kept['billing_first_name'], $kept['billing_last_name']);

    return array(
        'billing_salutation' => $same ? $kept['billing_salutation'] : '',
        'billing_company'    => $same ? $kept['billing_company'] : '',
    );
}

/**
 * Keeps what was typed when another button of the page is pressed (a gift
 * card, the store credit), or when a purchase comes back before
 * pg_order_preview_billing_take() reads it. Unchecked: the purchase checks it.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_preview_billing_keep($order_id)
{
    if (!isset($_POST['billing_asked'])) {
        return;
    }

    $values = array();

    foreach (pg_order_preview_billing_asked($order_id) as $column) {
        if (isset($_POST[$column]) && is_string($_POST[$column])) {
            $values[$column] = trim($_POST[$column]);
        }
    }

    if ($values) {
        pg_order_billing_write($order_id, $values);
    }
}

/**
 * What the contact of an order takes from it, as the fields of the billing
 * form: an answer nobody was asked keeps the contact's own. Pure.
 *
 * @param array $order   the billing columns
 * @param array $contact the contact's row
 * @return array field => value
 */
function pg_order_preview_billing_contact_values(array $order, array $contact)
{
    $values = array('referral_source' => (string) ($contact['lead_source'] ?? ''));
    $address = pg_order_preview_billing_address_columns();
    $has_address = trim(($order['billing_address_1'] ?? '') . ($order['billing_city'] ?? '')) !== '';

    foreach (pg_order_billing_columns() as $column) {
        $own = (string) ($contact[($column === 'billing_phone_number') ? 'business_phone' : (in_array($column, $address, true) ? 'business_' : '') . substr($column, 8)] ?? '');
        $value = (string) ($order[$column] ?? '');

        if ($column !== 'billing_fax_number') {
            $values[$column] = in_array($column, $address, true) ? ($has_address ? $value : $own) : (($value !== '') ? $value : $own);
        }
    }

    return $values;
}

/**
 * Writes the order's billing details on its contact, as the billing page
 * does. A signed-in buyer was not asked whether the contact is to be updated:
 * it changes only where it names nobody or has no phone.
 *
 * @param int        $order_id
 * @param int        $contact_id
 * @param int|string $user_id  the signed-in buyer, '' for a guest
 * @param bool       $made     pg_checkout_contact_take(): the contact is new
 * @param bool       $ghost
 * @return void
 */
function pg_order_preview_billing_contact($order_id, $contact_id, $user_id, $made, $ghost)
{
    $order = (array) db_item("SELECT " . implode(', ', pg_order_billing_columns()) . ", opt_in FROM orders WHERE id = '" . (int) $order_id . "'");
    $form = new liveform('order_preview_billing');
    $form->remove_form();

    foreach (pg_order_preview_billing_contact_values($order, (array) db_item("SELECT * FROM contacts WHERE id = '" . (int) $contact_id . "'")) as $field => $value) {
        $form->assign_field_value($field, $value);
    }

    $form->assign_field_value('update_contact_displayed', 'false');
    $kept = $_SESSION['software']['update_contact'] ?? null;
    pg_checkout_contact_write((int) $order_id, $contact_id, $user_id, $made, (int) ($order['opt_in'] ?? 0), $ghost, $form, !$made);

    // Nobody was asked, so nothing is remembered for a page that asks.
    if ($kept === null) {
        unset($_SESSION['software']['update_contact']);
    } else {
        $_SESSION['software']['update_contact'] = $kept;
    }

    $form->remove_form();

    if ($made) {
        pg_audit_site_record('create', 'contacts', (int) $contact_id);
    }

    pg_checkout_contact_announce($contact_id, $made, true);
}
