<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/print_paper.php');
$user = validate_user();
validate_ecommerce_access($user);

// Stop early when the screen is opened without an existing record (stale
// link, hand-typed URL, row deleted meanwhile): a "not found" screen instead
// of a half-empty form and PHP notices from the unchecked row below.
$id = is_scalar($_REQUEST['id'] ?? null) ? (int) $_REQUEST['id'] : 0;
if (($id < 1) || ((int) db_value("SELECT COUNT(*) FROM orders WHERE id = '" . $id . "'") < 1)) {
    output_error(lang('Record not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.', 404);
}
include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_fields_printed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');
$liveform = new liveform('view_order');

// What was answered on each line, its own form's and its parts'.
$order_forms = pg_order_form_parts($id);
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_made_state.php');
$order_units_back = pg_orders_units_back(array($id));

// The payment period, number of payments and start date columns only when
// the order has a recurring line: otherwise they are three empty cells on
// every printed row.
$print_order_recurring = ((int) db_value("SELECT COUNT(*) FROM order_items WHERE order_id = '" . $id . "' AND recurring_payment_period != ''") > 0);
$output_recurring_headings = $print_order_recurring
    ? '<th scope="col">' . lang('Payment Period') . '</th><th scope="col">' . lang('Number of Payments') . '</th><th scope="col">' . lang('Start Date') . '</th>'
    : '';


$query = "SELECT
            orders.*,
            INET_NTOA(ip_address) AS ip_address,
            user.user_username AS username,
            user.user_role AS username_role,
            contacts.id AS contact_id,
            contacts.first_name AS contact_first_name,
            contacts.last_name AS contact_last_name,
            contacts.email_address AS contact_email_address,
            contacts.member_id,
            contacts.tax_number AS contact_tax_number,
            contacts.tax_office AS contact_tax_office
         FROM orders
         LEFT JOIN user ON orders.user_id = user.user_id
         LEFT JOIN contacts ON orders.contact_id = contacts.id" . pg_contact_since_sql('orders', null) . "
         WHERE orders.id = ?";
$result = db_q($query, array((string) $id)) or output_error('Query failed.');
$row = mysqli_fetch_assoc($result);
$status = $row['status'];
$order_number = $row['order_number'] ?? '';
$order_date = get_absolute_time(array('timestamp' => $row['order_date']));

// A day without its time: the month as a word where the paper's language and
// the site differ on the order of day and month.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/paper_date.php');
$paper_day = function ($day) {
    $worded = pg_paper_date($day);

    return ($worded !== '') ? h($worded) : prepare_form_data_for_output($day, 'date');
};
$order_placed_at = (int) $row['order_date'];
// The company the order was placed with, as it was on that day.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');
$company = pg_company_at((int) $row['order_date']);
$subtotal = $row['subtotal'] / 100;
$discount = $row['discount'] / 100;
$tax = $row['tax'] / 100;
$shipping = $row['shipping'] / 100;
$gift_card_discount = $row['gift_card_discount'] / 100;
$surcharge = $row['surcharge'] / 100;
$payment_installment = $row['payment_installment'];
$installment_charges = $row['installment_charges'] / 100;
$total = $row['total'] / 100;
$total_cents = (int)$row['total'];
$refunded_amount_cents = (int)($row['refunded_amount'] ?? 0);
$order_net = pg_order_net_of($row);
$commission = $row['commission'] / 100;
$transaction_id = pg_payment_unanswered_shown($row['transaction_id']);
$authorization_code = $row['authorization_code'];
$special_offer_code = $row['special_offer_code'];
$referral_source_code = $row['referral_source_code'];
$reference_code = $row['reference_code'];
$tracking_code = $row['tracking_code'];
$utm_source = $row['utm_source'];
$utm_medium = $row['utm_medium'];
$utm_campaign = $row['utm_campaign'];
$utm_term = $row['utm_term'];
$utm_content = $row['utm_content'];
$affiliate_code = $row['affiliate_code'];
// The currency the order is kept in, when another than the base; else the
// one the visitor was shown. Every amount of the order is printed in it
// (pg_order_money_symbol()); gift card balances stay in base.
$charged_code = pg_order_currency_code($row['charged_currency'] ?? '');
$currency_code = ($charged_code !== '') ? $charged_code : $row['currency_code'];
$order_money = pg_order_money_symbol($row);
$order_amount = function ($amount) use ($order_money) {
    return pg_format_money($amount, $order_money['symbol'], $order_money['suffix'], $order_money['code']);
};
// Where the order's prices hold their tax it is said, not added.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');
$order_tax_text = function ($cents) use ($row, $order_amount) {
    return pg_order_tax_words($row['prices_include_tax'] ?? 0, $cents, $order_amount($cents / 100));
};
$output_tax_rows = '';

foreach (($row['tax'] > 0) ? pg_tax_rows(pg_order_tax_lines($id, $row['tax'], ($status == 'incomplete') ? $row['discount'] : null), lang('Tax'), $order_tax_text($row['tax']), $order_tax_text) : array() as $tax_row) {
    $output_tax_rows .= '<tr><td style="padding:.15em .5em">' . $tax_row['label_html'] . '</td><td style="padding:.15em .5em;text-align:right">' . $tax_row['amount'] . '</td></tr>';
}

// A cash payment rounded to a coin: what the ERP's receipts hold, or, with no
// ERP to keep it, what the till says as the sale is printed (cash=1).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_rounding.php');
$cash_rounding = pg_cash_rounding_order((int) $id);

if (($cash_rounding === null) && ((string) ($_GET['cash'] ?? '') === '1') && ((string) $row['type'] === 'local') && !ERP_ENABLED) {
    $cash_taken = pg_cash_rounding($total_cents);
    $cash_rounding = ($cash_taken === $total_cents) ? null : array('cash' => $cash_taken, 'rounding' => $cash_taken - $total_cents);
}

$output_cash_rounding = ($cash_rounding === null) ? '' : '
        <tr><td style="padding:.15em .5em">' . lang('Cash rounding') . '</td><td style="padding:.15em .5em;text-align:right">' . (($cash_rounding['rounding'] < 0) ? '-' : '') . $order_amount(abs($cash_rounding['rounding']) / 100) . '</td></tr>
        <tr><td style="padding:.15em .5em">' . lang('Paid in cash') . '</td><td style="padding:.15em .5em;text-align:right">' . $order_amount($cash_rounding['cash'] / 100) . '</td></tr>';
$http_referer = $row['http_referer'];
$user_id = $row['user_id'];
$username = $row['username'];
$username_role = $row['username_role'];
$contact_id = $row['contact_id'];
$contact_first_name = $row['contact_first_name'];
$contact_last_name = $row['contact_last_name'];
$contact_email_address = $row['contact_email_address'];
$member_id = $row['member_id'];
$billing_salutation = $row['billing_salutation'];
$billing_first_name = $row['billing_first_name'] ?? '';
$billing_last_name = $row['billing_last_name'];
$billing_email_address = pg_privacy_shown_address($row['billing_email_address']);
$billing_company = $row['billing_company'];
$billing_address_1 = $row['billing_address_1'];
$billing_address_2 = $row['billing_address_2'];
$billing_city = $row['billing_city'] ?? '';
$billing_state = $row['billing_state'];
$billing_country = $row['billing_country'];
$billing_zip_code = $row['billing_zip_code'];
$billing_address_verified = $row['billing_address_verified'];
$billing_phone_number = $row['billing_phone_number'];
$billing_fax_number = $row['billing_fax_number'];
$custom_field_1 = $row['custom_field_1'];
$custom_field_2 = $row['custom_field_2'];
$po_number = $row['po_number'];
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
$order_note = $row['notes'] ?? '';
$payment_method = pg_order_payment_method_shown(array('id' => $id) + $row);
$ip_address = $row['ip_address'];
$order_type = $row['type'];
$order_invoice_id = (ERP_ENABLED && pg_schema_has('orders', 'erp_invoice_id')) ? (int) $row['erp_invoice_id'] : 0;
$order_tax = pg_order_tax_joined($row);
// The reverse charge of a VAT id VIES confirmed at checkout ('' for none,
// and for an order whose every line was delivered in the seller's country).
$order_vat_row = $row;

if (trim((string) ($row['vat_id'] ?? '')) !== '') {
    $order_vat_row['vat_lines'] = pg_vat_order_lines($id);
}

$order_vat_note = pg_vat_order_note($order_vat_row);

if ($order_vat_note === '') {
    $order_vat_note = pg_vat_outside_note(pg_vat_order_outside_countries($id));
}

$order_tax_exempt_shown = pg_vat_order_tax_exempt_shown($order_vat_row);

// Read before $row is reused by the later queries. An order put on the
// customer's account is stored as an offline payment, but no transfer is
// coming. paid_at exists from 2026.4.4 on; without it the unpaid state is off.
$order_on_account = !empty($row['erp_on_account']);
$order_awaiting_payment = isset($row['paid_at']) && pg_order_awaiting_payment($row);
$order_paid_at_till = ((int) ($row['paid_at'] ?? 0) > 0);
$order_payment_pending = $order_awaiting_payment && pg_order_payment_pending($row);
$order_cancelled_at = isset($row['cancelled_at']) ? (int) $row['cancelled_at'] : 0;
$order_cancellation_reason = isset($row['cancellation_reason']) ? trim((string) $row['cancellation_reason']) : '';

// The unpaid state and the cancellation reason beside the status line.
$output_status_note = '';
if ($order_awaiting_payment) {
    if (pg_order_gift_card_short_waits($row)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
        $output_status_note = ' (' . h(lang('Awaiting payment') . ': ' . pg_order_money($row, pg_order_short_asked(array('id' => $id) + $row))) . ')';
    } elseif ($order_on_account) {
        $output_status_note = ' (' . lang('On account') . ')';
    } elseif ($order_payment_pending) {
        $output_status_note = ' (' . pg_order_payment_pending_label($row) . ')';
    } elseif (pg_order_card_uncharged($row)) {
        $output_status_note = ' (' . pg_order_card_uncharged_label() . ')';
    } else {
        $part_payment = pg_order_part_payment_of($row);
        $output_status_note = ' (' . (is_array($part_payment)
            ? lang('Partially paid') . (($part_payment['left'] > 0) ? '; ' . lang('Still to be paid') . ': ' . h(pg_order_money($row, $part_payment['left'])) : '')
            : pg_order_offline_unpaid_label($row)) . ')';
    }
}
if (($status == 'cancelled') && (($order_cancellation_reason !== '') || ($order_cancelled_at > 0))) {
    $output_status_note .=
        '<div>' . lang('Cancellation reason') . ': ' . (($order_cancellation_reason !== '') ? h($order_cancellation_reason) : '-')
        . (($order_cancelled_at > 0) ? ' (' . get_absolute_time(array('timestamp' => $order_cancelled_at)) . ')' : '') . '</div>';
}
$source = '';

// These cells are only filled in for some order/product types, but they are always printed
// in the tables further down.
$output_custom_field_1_cell = '';
$output_custom_field_2_cell = '';
$output_custom_field_3_cell = '';
$output_custom_field_4_cell = '';

if ($tracking_code or $http_referer or $referral_source_code or $utm_source) {
    $source .=
        '<div class="card mt-5 bg-transparent border-0">
          
            <div class="card-body"><hr/>';
    if ($tracking_code) {
        $source .=
            '<div class="row" >
                <span class="translateable col fg-secondary">' . lang('Tracking Code') . ':</span>
                <span class="col text-end">' . h($tracking_code) . '</span>
            </div>';
    }
    if ($http_referer) {
        // if http referer is greater than 25 characters, then shorten text version
        if (mb_strlen($http_referer) > 25) {
            $http_referer_text = mb_substr($http_referer, 0, 25) . '...';
        } else {
            $http_referer_text = $http_referer;
        }
        $source .=
            '<div class="row" >
                <span class="translateable col fg-secondary">' . lang('Referring URL') . ':</span>
                <span class="col text-end"><a href="' . h(escape_url($http_referer)) . '" target="_blank">' . h($http_referer_text) . '</a></span>
            </div>';
    }
    if ($referral_source_code) {
        $source .=
            '<div class="row" >
                <span class="translateable col fg-secondary">' . lang('Referral Source') . ':</span>
                <span class="col text-end">' . h($referral_source_code) . '</span>
            </div>';
    }
    if ($utm_source) {
        $source .=
            '<hr/>
            <div class="row" >
                <span class="col-12"><h6 class="fg-secondary">' . lang('UTM') . '</h6></span>
            </div>
            <div class="row">
                <span class="translateable col fg-secondary">' . lang('Source') . ':</span>
                <span class="col text-end">' . h($utm_source) . '</span>
            </div>';
        if ($utm_medium) {
            $source .=
                '<div class="row" >
                    <span class="translateable col fg-secondary">' . lang('Campaign Medium') . ':</span>
                    <span class="col text-end">' . h($utm_medium) . '</span>
                </div>';
        }
        if ($utm_campaign) {
            $source .=
                '<div class="row" >
                    <span class="translateable col fg-secondary">' . lang('Campaign') . ':</span>
                    <span class="col text-end">' . h($utm_campaign) . '</span>
                </div>';
        }
        if ($utm_term) {
            $source .=
                '<div class="row" >
                    <span class="translateable col fg-secondary">' . lang('Term') . ':</span>
                    <span class="col text-end">' . h($utm_term) . '</span>
                </div>';
        }
        if ($utm_content) {
            $source .=
                '<div class="row" >
                    <span class="translateable col fg-secondary">' . lang('Content') . ':</span>
                    <span class="col text-end">' . h($utm_content) . '</span>
                </div>';
        }
    
    }
    $source .=
        '</div>
    </div>';
}
$fax = '';
if ($billing_fax_number) {
    $fax =
        '<div class="row" >
            <span class="translateable col fg-secondary">' . lang('Fax') . ':</span>
            <span class="col text-end">' . h($billing_fax_number) . '</span>
        </div>';
}
if ($payment_method == 'Credit/Debit Card') {
    $card_type = $row['card_type'];
    $cardholder = $row['cardholder'];
    $card_number = $row['card_number'];
    
    // if the credit card number is encrypted
    if ((mb_substr($card_number, 0, 1) != '*') && (mb_strlen($card_number) > 16)) {
        // if encryption is enabled, then decrypt the credit card number
        if (
            (defined('ENCRYPTION_KEY') == TRUE)
            && (extension_loaded('openssl') == TRUE)
        ) {
            $card_number = decrypt_credit_card_number($card_number, ENCRYPTION_KEY);
            
            // if the credit card number is not numeric, then there was a decryption error
            if (is_numeric($card_number) == FALSE) {
                $card_number = '[decryption error]';
                
            // else the credit card number was decrypted successfully,
            // so if the user does not have access to view card data,
            // then protect the credit card number
            } else if (($user['role'] == 3) && ($user['view_card_data'] == FALSE)) {
                $card_number = protect_credit_card_number($card_number);
            }
            
        // else encryption is disabled, so output error
        } else {
            $card_number = '[decryption error]';
        }
        
    // else the credit card number is stored in plain text, so if the user does not
    // have access to view card data, then protect it (the encrypted branch above
    // already does this for decrypted numbers)
    } else if (
        (mb_substr($card_number, 0, 1) != '*')
        && (($user['role'] == 3) && ($user['view_card_data'] == FALSE))
    ) {
        $card_number = protect_credit_card_number($card_number);
    }
    
    $expiration_month = $row['expiration_month'];
    $expiration_year = $row['expiration_year'];
    $card_verification_number = pg_card_verification_number_for_user($row['card_verification_number'], $user);
}
// if the billing address has been verified, then output "yes"
if ($billing_address_verified == '1') {
    $billing_address_verified = lang('Yes');
// else it has not been verified so output "no"
} else {
    $billing_address_verified = lang('No');
}
if ($row['opt_in']) {
    $opt_in = lang('Yes');
} else {
    $opt_in = lang('No');
}
if ($order_tax_exempt_shown) {
    $tax_exempt = lang('Yes');
} else {
    $tax_exempt = lang('No');
}
$output_gift_card_discount_row = '';
$gift_card_totals_lines = array();
// if there is a gift card discount, then prepare to output row for it
if ($gift_card_discount > 0) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_past.php');

    // get applied gift cards in order to output them
    $query =
        "SELECT
            id,
            gift_card_id,
            code,
            amount,
            new_balance,
            givex,
            authorization_number
        FROM applied_gift_cards
        WHERE order_id = ?
        ORDER BY id ASC";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    
    $applied_gift_cards = array();
    
    // loop through applied gift cards in order to add them to array
    while ($row = mysqli_fetch_assoc($result)) {
        $applied_gift_cards[] = $row;
    }
    
    // The customer's store credit and the plain cards, each by its name.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/credit_in_totals.php');
    $gift_card_totals_lines = pg_credit_order_totals_lines_staff($id, $gift_card_discount * 100);

    foreach ($gift_card_totals_lines as $totals_line) {
        $output_gift_card_discount_row .=
            '<div class="row" >
                <span class="translateable col fg-secondary">' . h($totals_line['label']) . ':</span>
                <span class="col text-end">' . pg_rtl_isolate('-' . $order_amount($totals_line['amount'] / 100)) . '</span>
            </div>';
    }
}
$output_surcharge_row = '';
// If there is a credit card surcharge, then output row for it.
if ($surcharge > 0) {
    $output_surcharge_row =
        '<div class="row" >
            <span class="translateable col fg-secondary">' . lang('Surcharge') . ':</span>
            <span class="col text-end">' . $order_amount($surcharge) . '</span>
        </div>';
}
$output_payment_information = '';
// if there was a payment method, then prepare to output payment information
if ($payment_method != '') {
    $output_credit_debit_card_information = '';
    
    // if Credit/Debit Card payment method was used for order, then prepare to output values for that payment method
    if ($payment_method == 'Credit/Debit Card') {
        $cardholder_row = '';
        if ($cardholder) {
            $cardholder_row =
                '<div class="row" >
                    <span class="translateable col fg-secondary">' . lang('Cardholder') . ':</span>
                    <span class="col text-end">' . h($cardholder) . '</span>
                </div>';
        }
        $expiration_row = '';
        if ($expiration_month and $expiration_year) {
            $expiration_row =
                '<div class="row" >
                    <span class="translateable col fg-secondary">' . lang('Expiration') . ':</span>
                    <span class="col text-end">' . h($expiration_month . '/' . $expiration_year) . '</span>
                </div>';
        }
        $card_verification_number_row = '';
        if ($card_verification_number) {
            $card_verification_number_row =
                '<div class="row" >
                    <span class="translateable col fg-secondary">' . lang('Verification Number') . ':</span>
                    <span class="col text-end">' . h($card_verification_number) . '</span>
                </div>';
        }
        
        // A renewal's order keeps neither: the card was given at the first order.
        $output_credit_debit_card_information =
            (((string) $card_type !== '') ? '<div class="row" >
                <span class="translateable col fg-secondary">' . lang('Card Type') . ':</span>
                <span class="col text-end">' . h($card_type) . '</span>
            </div>' : '') . '
            ' . $cardholder_row . (((string) $card_number !== '') ? '
            <div class="row" >
                <span class="translateable col fg-secondary">' . lang('Card Number') . ':</span>
                <span class="col text-end">' . h($card_number) . '</span>
            </div>' : '') . '
            ' . $expiration_row . '
            ' . $card_verification_number_row;
        
    }
    $transaction_id_row = '';
    if ($transaction_id) {
        $transaction_id_row .=
            '<div class="row" >
                <span class="translateable col fg-secondary">' . lang('Transaction ID') . ':</span>
                <span class="col text-end">' . h($transaction_id) . '</span>
            </div>';
    }
    $authorization_code_row = '';
    if ($authorization_code) {
        $authorization_code_row .=
            '<div class="row" >
                <span class="translateable col fg-secondary">' . lang('Authorization Code') . ':</span>
                <span class="col text-end">' . h($authorization_code) . '</span>
            </div>';
    }
    $output_payment_information =
        '
            <div class="card border-0 bg-transparent">
                   <div class="card-body">
                       <div class="row" >
                           <span class="translateable col fg-secondary">' . lang('Payment Method') . ':</span>
                           <span class="col translateable text-end">' . ($order_on_account ? lang('Put on account') : lang($payment_method)) . '</span>
                       </div>
                       ' . $output_credit_debit_card_information . '
                       ' . $transaction_id_row . '
                       ' . $authorization_code_row . '
                       ' . ($refunded_amount_cents > 0 ?
                           '<div class="row" style="color:#dc3545">
                               <span class="translateable col fg-secondary">' . lang('Total Refunded') . ':</span>
                               <span class="col text-end">' . pg_rtl_isolate('-' . $order_amount($refunded_amount_cents / 100)) . '</span>
                           </div>' : '') . '
                   </div>
            </div>';
}
$output_user_row = '';
// If this order has a user, then show user info.
if ($username != '') {
    $output_user_row =
        '<div class="row" >
            <span class="translateable col fg-secondary">' . (((string) $order_type === 'local') ? lang('Sold by') : lang('User')) . ':</span>
            <span class="col text-end">' . (pg_can_open_user($user, $username_role) ? '<a class="pg-link-secondary" href="edit_user.php?id=' . $user_id . '">' . h($username) . '</a>' : h($username)) . '</span>
        </div>';
}
$output_contact_row = '';
// If this order has a contact, then show contact info.
if ($contact_id != '') {
    $output_contact = '';
    
    // If there is a first name or last name, then output name.
    if (($contact_first_name != '') or ($contact_last_name != '')) {
        
        // If there is a first name, then start name with that.
        if ($contact_first_name != '') {
            $output_contact .= h($contact_first_name);
        }
        
        // If there is a last name, then add it to the name.
        if ($contact_last_name != '') {
            
            if ($output_contact != '') {
                $output_contact .= ' ';
            }
            
            $output_contact .= h($contact_last_name);
        }
     
    // Otherwise, if there is an email address then use that.
    } else if ($contact_email_address != '') {
        $output_contact = h($contact_email_address);
    // Otherwise show ID.
    } else {
        $output_contact = $contact_id;
    }
    $output_contact_row =
        '<div class="row" >
            <span class="translateable col fg-secondary">' . lang('Contact') . ':</span>
            <span class="col text-end">' . (pg_can_open_contact($user, $contact_id) ? '<a class="pg-link-secondary" href="edit_contact.php?id=' . $contact_id . '">' . $output_contact . '</a>' : $output_contact) . '</span>
        </div>';
}
$output_member_id_row = '';
if ($member_id != '') {
    $output_member_id_row =
        '<div class="row" >
            <span class="col fg-secondary">' . h(MEMBER_ID_LABEL) . ':</span>
            <span class="col text-end">' . h($member_id) . '</span>
        </div>';
}
// If we don't know the IP address for the order, then set it to empty string.
if ($ip_address == '0.0.0.0') {
    $ip_address = '';
}
$output_ip_address_row = '';
// If this order has an ip, then show ip. A counter sale's is the till's.
if (($ip_address != '') && ((string) $order_type !== 'local')) {
    $output_ip_address_row =
        '<div class="row" >
            <span class="translateable col fg-secondary">' . lang('IP Address') . ':</span>
            <span class="col text-end">' . h($ip_address) . '</span>
        </div>';
}
$output_affiliate = '';
// If the affiliate program is enabled and this order had an affiliate code, prepare affiliate output.
if (AFFILIATE_PROGRAM and $affiliate_code) {
    // The name stays empty, and its row hidden, when no contact carries the
    // code any more or the contact has no affiliate name.
    $output_affiliate_name = '';

    // get affiliate information from contact
    $query = "SELECT id, affiliate_name FROM contacts WHERE affiliate_code = ?";
    $result = db_q($query, array((string) $affiliate_code)) or output_error('Query failed.');
    
    // if a contact was found for affiliate code, prepare affilate name with link to contact
    if (mysqli_num_rows($result) > 0) {
        $row = mysqli_fetch_assoc($result);
        $affiliate_contact_id = $row['id'];
        $affiliate_name = $row['affiliate_name'];
        
        if ($affiliate_name) {
            $output_affiliate_name = pg_can_open_contact($user, $affiliate_contact_id)
                ? '<a href="edit_contact.php?id=' . $affiliate_contact_id . '">' . h($affiliate_name) . '</a>'
                : h($affiliate_name);
        }
    }
    
    // The commission's own status, as the order's screen says it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/commission_list.php');
    $commission_status = pg_commission_order_status_label($id);

    $output_affiliate =
        '<div class="card mt-5">
            <div class="card-body">
                <hr/>
                ' . pg_order_view_row(lang('Affiliate Name'), $output_affiliate_name) . '
                <div class="row">
                    <span class="translateable col fg-secondary">' . lang('Affiliate Code') . ':</span>
                    <span class="col text-end">' . h($affiliate_code) . '</span>
                </div>
                <div class="row">
                    <span class="translateable col fg-secondary">' . lang('Commission') . ':</span>
                    <span class="col text-end">' . $order_amount($commission) . (($commission_status !== '') ? ' (' . h($commission_status) . ')' : '') . '</span>
                </div>
            </div>
        </div>';
}
$output_custom_billing_information = '';
$output_custom_billing_form = get_submitted_form_content_without_form_fields(array('type' => 'custom_billing_form', 'order_id' => $id, 'style' => 'padding: 10px'));
if ($output_custom_billing_form != '') {
    $output_custom_billing_information =
        '<div class="card mt-5 border-0 bg-transparent">
            <div class="card-header bg-reset border-0 text-uppercase h5 fg-primary fw-bold">
                ' . lang('Custom Billing Information') . '
            </div>
            <div class="card-body">
                ' . $output_custom_billing_form . '
            </div>
        </div>';
}
// get all ship tos for order
$query = "SELECT
            DISTINCT ship_to_id,
            ship_to_name,
            salutation,
            first_name,
            last_name,
            company,
            address_1,
            address_2,
            city,
            " . (pg_ship_to_district_ready() ? "ship_tos.district," : "") . "
            state,
            zip_code,
            country,
            address_verified,
            phone_number,
            address_type,
            arrival_date,
            arrival_date_code,
            ship_date,
            delivery_date,
            shipping_method_code,
            shipping_methods.id AS shipping_method_id,
            shipping_methods.name AS shipping_method_name,
            shipping_cost,
            packages
         FROM order_items
         LEFT JOIN ship_tos ON order_items.ship_to_id = ship_tos.id
         LEFT JOIN shipping_methods ON ship_tos.shipping_method_id = shipping_methods.id
         WHERE order_items.order_id = ?
         ORDER BY ship_to_id";
$result = db_q($query, array((string) $id)) or output_error('Query failed.');
$ship_tos = array();
// assume that there are no real ship tos until we find out that there is one
$ship_to_exists = false;
// foreach ship to, add ship to to array
while ($row = mysqli_fetch_assoc($result)) {
    $ship_tos[] = $row;
    
    // if this is a real ship to, remember that
    if ($row['ship_to_id'] > 0) {
        $ship_to_exists = true;
    }
}

// the save and cancel buttons will only be outputted if a real ship to exists
$output_save_button = '';
$output_order_details = '';
// The item heading row of the layout without shipping, kept apart so it
// prints as a <thead> that repeats on every printed page.
$output_order_details_heading = '';
// The bundles' components and the gift cards of every line.
$lines_read = pg_order_view_lines_read($id);
$preorder_notes = pg_order_view_preorders($id);

if ($ship_to_exists == true) {
    // get all custom shipping form data for this order
    $query =
        "SELECT
            ship_to_id,
            data,
            name,
            " . pg_form_data_label_sql() . " AS label,
            type
        FROM form_data
        WHERE
            (order_id = ?)
            AND (ship_to_id != '0')
        ORDER BY id ASC";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    
    // initialize array that will be used for storing custom shipping form data for ship tos
    $ship_tos_for_custom_fields = array();
    
    // initialize array that will be used for storing custom field names for custom shipping form data
    $custom_field_names = array();
    
    // loop through the fields in order to determine custom field names and add fields to ship tos array for custom shipping form data
    while ($field = mysqli_fetch_assoc($result)) {
        // if this field name has not been added to the custom field names array, then add it,
        // so we can keep track of all necessary field names
        if (in_array($field['name'], $custom_field_names) == FALSE) {
            $custom_field_names[] = $field['name'];
        }
        
        // if there is not already form data for this field in the ship tos array, then just add data to the array
        if ((isset($ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]) == FALSE) || ($ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]['data'] == '')) {
            $ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]['data'] = $field['data'];
            $ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]['type'] = $field['type'];
            $ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]['label'] = $field['label'];
            
        // else there is already form data for this field, so this is probably a field that supports multiple values,
        // so just append this additional value
        } else {
            $ship_tos_for_custom_fields[$field['ship_to_id']][$field['name']]['data'] .= ', ' . $field['data'];
        }
    }
    
    $output_colspan = 13 + count($custom_field_names);

    // Read once for every recipient's card.
    $arrival_date_names = pg_order_view_arrival_names(pg_order_view_arrival_codes($ship_tos));
    $shipping_default_carrier = pg_shipping_default_carrier();
    $shipment_methods = pg_shipment_methods(array_column($ship_tos, 'ship_to_id'));
    
    // loop through all ship tos
    foreach ($ship_tos as $key => $recipient) {
        // if ship to is a real ship to, prepare header with ship to information
        if ($ship_tos[$key]['ship_to_id'] > 0) {
            // if this shipping address is verified, then convert salutation and country to all uppercase
            if ($ship_tos[$key]['address_verified'] == 1) {
                $ship_tos[$key]['salutation'] = mb_strtoupper($ship_tos[$key]['salutation']);
                $ship_tos[$key]['country'] = mb_strtoupper($ship_tos[$key]['country']);
            }
            
            $name = pg_person_name($ship_tos[$key]['first_name'], $ship_tos[$key]['last_name'], $ship_tos[$key]['country'], $ship_tos[$key]['salutation']);
            $address = implode(', ', pg_address_lines(array(
                'name' => '', 'company' => '', 'country_label' => pg_order_view_country($ship_tos[$key]['country']),
            ) + $ship_tos[$key], 'parts'));
            
            $output_address_verified_check_mark = '';

            // if the address has been verified, then prepare to output check mark
            if ($ship_tos[$key]['address_verified'] == 1) {
                $output_address_verified_check_mark = '<img src="' . OUTPUT_PATH . SOFTWARE_DIRECTORY . '/assets/images/check_mark.gif" width="7" height="7" alt="' . h(lang('Yes')) . '" />';
            }

            $output_arrival_date = '';

            if ($ship_tos[$key]['arrival_date'] != '0000-00-00') {
                $output_arrival_date = get_absolute_time(array('timestamp' => strtotime($ship_tos[$key]['arrival_date']), 'type' => 'date', 'format' => 'plain_text'));
            }

            $output_ship_date = '';
            $output_delivery_date = '';
            $output_shipping_tracking_numbers = '';

            // A complete order prints its ship and delivery dates and every
            // parcel with its carrier, as the order screen names them.
            if ($status != 'incomplete') {
                if (($ship_tos[$key]['ship_date'] != '') && ($ship_tos[$key]['ship_date'] != '0000-00-00')) {
                    $output_ship_date = $paper_day($ship_tos[$key]['ship_date']);
                }

                if (($ship_tos[$key]['delivery_date'] != '') && ($ship_tos[$key]['delivery_date'] != '0000-00-00')) {
                    $output_delivery_date = $paper_day($ship_tos[$key]['delivery_date']);
                }

                $parcels = array();

                foreach (pg_shipment_rows($ship_tos[$key]['ship_to_id']) as $shipment_row) {
                    $parcels[] = pg_shipment_view($shipment_row, $shipment_methods[$ship_tos[$key]['ship_to_id']] ?? '', $shipping_default_carrier)
                        + array('delivered_on' => pg_shipment_delivered_day($shipment_row));
                }

                $output_shipping_tracking_numbers = pg_print_order_tracking_text($parcels);
            }

            $shipping_method = $recipient['shipping_method_name']
                ? $recipient['shipping_method_name'] . ' (' . $recipient['shipping_method_code'] . ')'
                : $recipient['shipping_method_code'];

            $shipping_card_rows = array(
                lang('Ship to Name')      => pg_rtl_isolate(h($ship_tos[$key]['ship_to_name'])),
                lang('Full Name')         => pg_rtl_isolate(h($name)),
                lang('Company')           => pg_rtl_isolate(h($ship_tos[$key]['company'])),
                lang('Address')           => pg_rtl_isolate(h($address)),
                lang('Address Type')      => pg_order_view_address_type($ship_tos[$key]['address_type']),
                lang('Address Verified')  => $output_address_verified_check_mark,
                lang('Phone')             => pg_rtl_isolate(h($ship_tos[$key]['phone_number'])),
                lang('Req. Arrival Date') => pg_order_view_arrival_text($output_arrival_date, $ship_tos[$key]['arrival_date_code'], $arrival_date_names),
                lang('Ship Date')         => $output_ship_date,
                lang('Delivery Date')     => $output_delivery_date,
                lang('Shipping Method')   => h($shipping_method),
                lang('Tracking Numbers')  => $output_shipping_tracking_numbers,
                lang('Shipping Cost')     => ($ship_tos[$key]['shipping_cost'] > 0) ? $order_amount($ship_tos[$key]['shipping_cost'] / 100) : '',
                lang('Packages')          => h($ship_tos[$key]['packages']),
            );

            // The custom shipping form fields this recipient answered.
            foreach ($custom_field_names as $custom_field_name) {
                if (!isset($ship_tos_for_custom_fields[$ship_tos[$key]['ship_to_id']][$custom_field_name])) {
                    continue;
                }

                $field = $ship_tos_for_custom_fields[$ship_tos[$key]['ship_to_id']][$custom_field_name];

                // An html field's data is already markup.
                $shipping_card_rows = pg_print_order_answer_row($shipping_card_rows, $field['label'], $custom_field_name, prepare_form_data_for_output($field['data'], $field['type'], $field['type'] != 'html'));
            }

            $output_order_details .=
                '<tr>
                    <td colspan="' . $output_colspan . '" style="border: 0">' . pg_print_order_shipping_card($shipping_card_rows) . '</td>
                </tr>';
        }
        
        $product_list_style = ' ';
        if ($ship_tos[$key]['ship_to_id'] > 0) {
        } else {
            $product_list_style = ' style="border: 0"';
        }

        $output_custom_field_1_heading = '';

        // If the first custom product field prints for the buyer, then output heading for it.
        if (pg_product_field_printed(1)) {
            $output_custom_field_1_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL) . '</th>';
        }

        $output_custom_field_2_heading = '';

        // If the second custom product field prints for the buyer, then output heading for it.
        if (pg_product_field_printed(2)) {
            $output_custom_field_2_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL) . '</th>';
        }

        $output_custom_field_3_heading = '';

        // If the third custom product field prints for the buyer, then output heading for it.
        if (pg_product_field_printed(3)) {
            $output_custom_field_3_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL) . '</th>';
        }

        $output_custom_field_4_heading = '';

        // If the fourth custom product field prints for the buyer, then output heading for it.
        if (pg_product_field_printed(4)) {
            $output_custom_field_4_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL) . '</th>';
        }
        
        $output_order_details .=
            '<tr>
                <td colspan="' . $output_colspan . '"' . $product_list_style . '>
                    <table cellpadding="4" class="order_details table table-bordered w-auto">
                        <thead>
                        <tr>
                            <th scope="col">' . lang('Product ID / SKU') . '</th>
                            <th scope="col">' . lang('Short Description') . '</th>
                            <th scope="col">' . lang('Qty') . '</th>
                            <th scope="col">' . lang('Shipped Qty') . '</th>
                            <th scope="col">' . lang('Price') . '</th>
                            <th scope="col">' . lang('Total') . '</th>
                            ' . $output_recurring_headings . '
                            ' . $output_custom_field_1_heading . '
                            ' . $output_custom_field_2_heading . '
                            ' . $output_custom_field_3_heading . '
                            ' . $output_custom_field_4_heading . '
                        </tr>
                        </thead>
                        <tbody>';
        
        // get all order items in order for this ship to
        $query = "SELECT
                    order_items.id,
                    order_items.product_name,
                    order_items.quantity,
                    order_items.price,
                    order_items.recurring_payment_period,
                    order_items.recurring_number_of_payments,
                    order_items.recurring_start_date,
                    order_items.calendar_event_id,
                    order_items.recurrence_number,
                    order_items.show_shipped_quantity,
                    order_items.shipped_quantity,
                    products.id as product_id,
                    products.image_name as image_name,
                    " . pg_order_line_title_sql() . " AS short_description,
                    products.form_quantity_type,
                    products.custom_field_1,
                    products.custom_field_2,
                    products.custom_field_3,
                    products.custom_field_4
                 FROM order_items
                 LEFT JOIN products ON order_items.product_id = products.id
                 WHERE order_id = ? AND ship_to_id = ?";
        $result = db_q($query, array((string) $id, (string) $ship_tos[$key]['ship_to_id'])) or output_error('Query failed.');
        
        $order_items = array();
        
        // loop through order items in order to add them to array
        while ($row = mysqli_fetch_assoc($result)) {
            $order_items[] = $row;
        }
        
        // loop through order items in order to output them
        foreach ($order_items as $order_item) {
            $order_item_id = $order_item['id'];
            $product_name = $order_item['product_name'];
            $image_name = $order_item['image_name'];
            $quantity = $order_item['quantity'];
            $product_price = $order_item['price'] / 100;
            $product_total = ($order_item['price'] * $quantity) / 100;
            $recurring_payment_period = $order_item['recurring_payment_period'];
            $recurring_number_of_payments = $order_item['recurring_number_of_payments'];
            $recurring_start_date = $order_item['recurring_start_date'];
            $calendar_event_id = $order_item['calendar_event_id'];
            $recurrence_number = $order_item['recurrence_number'];
            $show_shipped_quantity = $order_item['show_shipped_quantity'];
            $shipped_quantity = $order_item['shipped_quantity'];
            $product_id = $order_item['product_id'];
            $short_description = pg_rtl_isolate(h($order_item['short_description']));
            $output_contents = pg_order_view_contents_fact($lines_read['components'][(int) $order_item_id] ?? array(), $order_item['quantity'], false);

            // What a bundle was sold with.
            if ($output_contents !== '') {
                $short_description .= '<p>' . $output_contents . '</p>';
            }

            // Goods that are not out yet.
            if (($preorder_note = $preorder_notes[(int) $order_item_id] ?? '') !== '') {
                $short_description .= '<p>' . h($preorder_note) . '</p>';
            }
            
            $output_image = '';
            // if a product was found, include link to product
            if ($product_id) {
                $output_product_name = '<a href="edit_product.php?id=' . (int) $product_id . '" class="pg-link-body-emphasis text-decoration-none">' .  pg_rtl_isolate(h($product_name)) . '</a>';
            
            // else a product was not found, so do not include a link to product   
            } else {
                $output_product_name = pg_rtl_isolate(h($product_name));
                // if a product image_name found, output
                if ($image_name) {
                    $output_image = '<img class="rounded-9 card-img pg-print-none" style="top:52px;position:sticky;" src="' . h(pg_file_page_address($image_name)) . '"/>';
                } 
            }
            
            // if calendars is enabled and this order item is for a calendar event reservation, then add calendar event name and date and time range to short description
            if ((CALENDARS == TRUE) && ($calendar_event_id != 0)) {
                $calendar_event = pg_calendar_event_order_line($calendar_event_id, $recurrence_number);
                
                $short_description .=
                    '<p>
                        ' . pg_rtl_isolate(h($calendar_event['name'])) . '<br />
                        ' . $calendar_event['date_and_time_range'] . '
                    </p>';
            }
            
            $output_shipped_quantity = '';
            
            // if the order is complete, then show shipped quantity field
            if ($status != 'incomplete') {
                // if the form has not been submitted yet and show shipped quantity is enabled, then prefill shipped quantity field
                if (
                    ($liveform->field_in_session('id') == FALSE)
                    && ($show_shipped_quantity == 1)
                ) {
                   $output_shipped_quantity =  $shipped_quantity;
                }
               
                $output_shipped_quantity = ' 
                    <div>
                        <span class="h-50 text-center h4">' . $output_shipped_quantity . '</span>
                    </div>';
                
                
                 
            }
            
            $output_recurring_payment_period = '';
            $output_recurring_number_of_payments = '';
            $output_recurring_start_date = '';
            
            // if order item is a recurring order item, then prepare 
            if ($recurring_payment_period != '') {
                $output_recurring_payment_period = '
                    <div class="col-12 sm:col-4 md:col-auto">
                        <div class="p-3  h-100 rounded-4">
                            <div class="h-50 text-center fg-secondary">' . lang('Payment Period') . '</div>
                            <div class="h-50 text-center">' . lang($recurring_payment_period) . '</div>
                        </div>
                    </div>';
                
                // if the number of payments is set to 0, then change value to [no limit]
                if ($recurring_number_of_payments == 0) {
                    $output_recurring_number_of_payments = lang('No limit');
                    
                // else the number of payments is greater than 0, so show value
                } else {
                    $output_recurring_number_of_payments = pg_format_number($recurring_number_of_payments, 0);
                }
                $output_recurring_number_of_payments = '
                    <div class="col-12 sm:col-4 md:col-auto">
                        <div class="p-3  h-100 rounded-4">
                            <div class="h-50 text-center fg-secondary">' . lang('Number of Payments') . '</div>
                            <div class="h-50 text-center">' . $output_recurring_number_of_payments . '</div>
                        </div>
                    </div>';
                    
                $output_recurring_start_date = '
                    <div class="col-12 sm:col-4 md:col-auto">
                        <div class="p-3  h-100 rounded-4">
                            <div class="h-50 text-center fg-secondary">' . lang('Start Date') . '</div>
                            <div class="h-50 text-center">' . get_absolute_time(array('timestamp' => strtotime($recurring_start_date), 'type' => 'date')) . '</div>
                        </div>
                    </div>';
            }
            $output_custom_field_1_cell = '';
            // If the first custom product field prints for the buyer, then output cell for it.
            if (pg_product_field_printed(1)) {
                $output_custom_field_1_cell = '<td>' . h($order_item['custom_field_1']) . '</td>';
            }
            $output_custom_field_2_cell = '';
            // If the second custom product field prints for the buyer, then output cell for it.
            if (pg_product_field_printed(2)) {
                $output_custom_field_2_cell = '<td>' . h($order_item['custom_field_2']) . '</td>';
            }
            $output_custom_field_3_cell = '';
            // If the third custom product field prints for the buyer, then output cell for it.
            if (pg_product_field_printed(3)) {
                $output_custom_field_3_cell = '<td>' . h($order_item['custom_field_3']) . '</td>';
            }
            $output_custom_field_4_cell = '';
            // If the fourth custom product field prints for the buyer, then output cell for it.
            if (pg_product_field_printed(4)) {
                $output_custom_field_4_cell = '<td>' . h($order_item['custom_field_4']) . '</td>';
            }
            $output_gift_cards = '';
            
            // get maximum quantity number, so we can determine how many gift cards there are for this order item
            $number_of_gift_cards = $lines_read['gift_cards'][(int) $order_item_id] ?? 0;
            
            // if there is a gift card for this order item, then prepare to output gift card data
            if ($number_of_gift_cards > 0) {
                // create loop in order to output all gift cards
                for ($quantity_number = 1; $quantity_number <= $number_of_gift_cards; $quantity_number++) {
                 
                    $output_legend_content = lang('Gift Card');
                    
                    // if number of gift cards is greater than 1, then add quantity number to legend
                    if ($number_of_gift_cards > 1) {
                        $output_legend_content .= ' (' . lang(array( 'string'=>'{var:1} of {var:2}','vars'=>array($quantity_number,$number_of_gift_cards) )) . ')'; 
                    }
                    
                    $output_legend = '';
                    
                    // if the legend content is not blank, then output a legend
                    if ($output_legend_content != '') {
                        $output_legend = '<div class="card-header bg-reset border-0 text-uppercase h5 fg-secondary fw-bold">' . $output_legend_content . '</div>';
                    }
                    // Get gift card data from database.
                    $order_item_gift_card = db_item(
                        "SELECT
                            gift_cards.id,
                            gift_cards.code,
                            order_item_gift_cards.from_name,
                            order_item_gift_cards.recipient_email_address,
                            order_item_gift_cards.message,
                            order_item_gift_cards.delivery_date
                        FROM order_item_gift_cards
                        LEFT JOIN gift_cards ON ((order_item_gift_cards.order_item_id = gift_cards.order_item_id) AND (order_item_gift_cards.quantity_number = gift_cards.quantity_number))
                        WHERE
                            (order_item_gift_cards.order_item_id = '" . $order_item_id . "')
                            AND (order_item_gift_cards.quantity_number = '" . $quantity_number . "')");
                    $output_code = '';
                    if ($order_item_gift_card['id']) {
                        $output_code = '<a class="pg-link-secondary" href="edit_gift_card.php?id=' . $order_item_gift_card['id'] . '">' . output_gift_card_code($order_item_gift_card['code']) . '</a>';
                    }
                    $output_delivery_date = '';
                    if (($delivery_word = pg_order_gift_card_delivery_word($order_item_id, $order_item_gift_card['delivery_date'])) !== '') {
                        $output_delivery_date = $delivery_word;
                    } else {
                        $output_delivery_date = get_absolute_time(array('timestamp' => strtotime($order_item_gift_card['delivery_date']), 'type' => 'date'));
                    }
                    
                    $output_gift_cards .=
                            '<fieldset' . ($output_top_margin ?? '') . '>
                                ' . $output_legend . '
                                <div style="padding: 0.7em">
                                    <table cellpadding="4" class="order_details table table-bordered w-auto">
                                        <tr>
                                            <td>' . lang('Code') . ':</td>
                                            <td>' . $output_code . '</td>
                                        </tr>
                                        <tr>
                                            <td>' . lang('Amount') . ':</td>
                                            <td>' . $order_amount($product_price) . '</td>
                                        </tr>
                                        <tr>
                                            <td>' . lang('Recipient Email') . ':</td>
                                            <td>' . h($order_item_gift_card['recipient_email_address']) . '</td>
                                        </tr>
                                        <tr>
                                            <td>' . lang('From Name') . ':</td>
                                            <td>' . h($order_item_gift_card['from_name']) . '</td>
                                        </tr>
                                        <tr>
                                            <td style="vertical-align: top">' . lang('Message') . ':</td>
                                            <td>' . nl2br(h($order_item_gift_card['message'])) . '</td>
                                        </tr>
                                        <tr>
                                            <td>' . lang('Delivery Date') . ':</td>
                                            <td>' . $output_delivery_date . '</td>
                                        </tr>
                                    </table>
                                </div>
                            </fieldset>';
                }
            }
            // assume that there is not a form to output until we find out otherwse
            $output_forms = '';
            
            // get maximum quantity number, so we can determine how many product forms there are for this order item
            $number_of_forms = $order_forms[(int) $order_item_id]['own'] ?? 0;
            
            // if there is a form for this order item, then prepare to output form
            if ($number_of_forms > 0) {
                // create loop in order to output all forms
                for ($quantity_number = 1; $quantity_number <= $number_of_forms; $quantity_number++) {
                   
                    $output_legend_content = lang('Form');
                    
                    // if number of forms is greater than 1, then add quantity number to legend
                    if ($number_of_forms > 1) {
                        $output_legend_content .= ' (' . lang(array( 'string'=>'{var:1} of {var:2}','vars'=>array($quantity_number,$number_of_forms) )) . ')';  
                    }

                    // The answers of a piece given back are nobody's order any more.
                    if (pg_order_piece_is_back($order_units_back[(int) $order_item_id] ?? null, $quantity_number, $number_of_forms)) {
                        $output_legend_content .= ' – ' . h(lang('Returned'));
                    }
                    
                    $output_legend = '';
                    
                    // if the legend content is not blank, then output a legend
                    if ($output_legend_content != '') {
                        $output_legend = '<div class="card-header bg-reset border-0 text-uppercase h5 fg-secondary fw-bold">' . $output_legend_content . '</div>';
                    }
                    
                    $output_forms .=
                        '<fieldset' . ($output_top_margin ?? '') . '>
                            ' . $output_legend . '
                            <div style="padding: 0.7em">
                                <table cellpadding="4" class="order_details table table-bordered w-auto">
                                    ' . get_submitted_product_form_content_without_form_fields($order_item_id, $quantity_number, 'print') . '
                                </table>
                            </div>
                        </fieldset>';
                }

                $output_forms .= pg_product_form_pieces_without_html($order_item['form_quantity_type'], $quantity, $number_of_forms);
            }

            // The forms of a bundle's products, after the line's own.
            foreach (pg_order_line_part_forms($order_forms, $order_item_id, true) as $part_form) {
                $output_forms .=
                    '<fieldset' . ($output_top_margin ?? '') . '>
                        <div class="card-header bg-reset border-0 text-uppercase h5 fg-secondary fw-bold">' . h($part_form['legend']) . '</div>
                        <div style="padding: 0.7em">
                            <table cellpadding="4" class="order_details table table-bordered w-auto">
                                ' . get_submitted_product_form_content_without_form_fields($order_item_id, $part_form['piece'], 'print', $part_form['part']) . '
                            </table>
                        </div>
                    </fieldset>' . pg_order_part_without_html($part_form);
            }
            
            $output_form_row = '';
            
            // if there is a form to output, then prepare form row
            if (($output_forms != '') || ($output_gift_cards != '')) {
                $colspan = $print_order_recurring ? 8 : 5;
                // If there is an extra column for the first custom product field, the add one to the colspan.
                if (pg_product_field_printed(1)) {
                    $colspan++;
                }
                // If there is an extra column for the second custom product field, the add one to the colspan.
                if (pg_product_field_printed(2)) {
                    $colspan++;
                }
                // If there is an extra column for the third custom product field, the add one to the colspan.
                if (pg_product_field_printed(3)) {
                    $colspan++;
                }
                // If there is an extra column for the fourth custom product field, the add one to the colspan.
                if (pg_product_field_printed(4)) {
                    $colspan++;
                }
                $output_form_row =
                        '<tr class="print-order-answers">
                            <td>&nbsp;</td>
                            <td colspan="' . $colspan . '">
                                <div style="padding: .7em">
                                    ' . $output_gift_cards . '
                                    ' . $output_forms . '
                                </div>
                            </td>
                        </tr>';
            }
            //shipable
            $output_order_details .=
                    '<tr >
                        <td>' . $output_product_name . '</td>
                        <td>' . $short_description . '</td>
                        <td class="print-order-figure">' . $quantity . '</td>
                        <td class="print-order-figure">' . $output_shipped_quantity . '</td>
                        <td class="print-order-figure" style="text-align: right">' . $order_amount($product_price) . '</td>
                        <td class="print-order-figure" style="text-align: right">' . $order_amount($product_total) . '</td>
                        ' . ($print_order_recurring ? '<td>' . $output_recurring_payment_period . '</td><td>' . $output_recurring_number_of_payments . '</td><td>' . $output_recurring_start_date . '</td>' : '') . '
                        ' . $output_custom_field_1_cell . '
                        ' . $output_custom_field_2_cell . '
                        ' . $output_custom_field_3_cell . '
                        ' . $output_custom_field_4_cell . '
                    </tr>
                    ' . $output_form_row;
        }
        $output_order_details .=
                '       </tbody>
                    </table>
                    </td>
                </tr>';
        
         // if this is not the last ship to, output empty row for spacing
            if ($key < (count($ship_tos) - 1)) {
                $output_order_details .=
                    '<tr>
                        <td colspan="' . $output_colspan . '" style="border: 0">&nbsp;</td>
                    </tr>';
            }
    
    }
    
    // if the order is complete, then output save
    if ($status != 'incomplete') {
        $output_save_button = '<button type="submit" name="submit_save" value="Save" class="btn my-1  btn-solid theme-success "><span class="material-icons me-3">save</span><span class="pg-btn-label" >' . lang(array('string'=>'Save') ) . '</span></button>';
    }
// else a real ship to does not exist
} else {
    $output_custom_field_1_heading = '';
    // If the first custom product field prints for the buyer, then output heading for it.
    if (pg_product_field_printed(1)) {
        $output_custom_field_1_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL) . '</th>';
    }
    $output_custom_field_2_heading = '';
    // If the second custom product field prints for the buyer, then output heading for it.
    if (pg_product_field_printed(2)) {
        $output_custom_field_2_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL) . '</th>';
    }
    $output_custom_field_3_heading = '';
    // If the third custom product field prints for the buyer, then output heading for it.
    if (pg_product_field_printed(3)) {
        $output_custom_field_3_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL) . '</th>';
    }
    $output_custom_field_4_heading = '';
    // If the fourth custom product field prints for the buyer, then output heading for it.
    if (pg_product_field_printed(4)) {
        $output_custom_field_4_heading = '<th scope="col">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL) . '</th>';
    }

    $output_order_details_heading =
            '<tr>
                <th scope="col">' . lang('Product ID / SKU') . '</th>
                <th scope="col">' . lang('Short Description') . '</th>
                <th scope="col">' . lang('Qty') . '</th>
                <th scope="col">' . lang('Price') . '</th>
                <th scope="col">' . lang('Total') . '</th>
                ' . $output_recurring_headings . '
                ' . $output_custom_field_1_heading . '
                ' . $output_custom_field_2_heading . '
                ' . $output_custom_field_3_heading . '
                ' . $output_custom_field_4_heading . '
            </tr>';

    // get all order items in order for this ship to
    $query = "SELECT
                order_items.id,
                order_items.product_name,
                order_items.quantity,
                order_items.price,
                order_items.recurring_payment_period,
                order_items.recurring_number_of_payments,
                order_items.recurring_start_date,
                order_items.calendar_event_id,
                order_items.recurrence_number,
                products.id as product_id,
                products.image_name as image_name,
                " . pg_order_line_title_sql() . " AS short_description,
                products.form_quantity_type,
                products.custom_field_1,
                products.custom_field_2,
                products.custom_field_3,
                products.custom_field_4
             FROM order_items
             LEFT JOIN products ON order_items.product_id = products.id
             WHERE order_id = ?";
    $result = db_q($query, array((string) $id)) or output_error('Query failed.');
    
    $order_items = array();
    
    // loop through order items in order to add them to array
    while ($row = mysqli_fetch_assoc($result)) {
        $order_items[] = $row;
    }
    
    // loop through order items in order to output them
    foreach ($order_items as $order_item) {
        $order_item_id = $order_item['id'];
        $image_name = $order_item['image_name'];
        $product_name = $order_item['product_name'];
        $quantity = $order_item['quantity'];
        $product_price = $order_item['price'] / 100;
        $product_total = ($order_item['price'] * $quantity) / 100;
        $recurring_payment_period = $order_item['recurring_payment_period'];
        $recurring_number_of_payments = $order_item['recurring_number_of_payments'];
        $recurring_start_date = $order_item['recurring_start_date'];
        $calendar_event_id = $order_item['calendar_event_id'];
        $recurrence_number = $order_item['recurrence_number'];
        $product_id = $order_item['product_id'];
        $short_description = pg_rtl_isolate(h($order_item['short_description']));
        $output_contents = pg_order_view_contents_fact($lines_read['components'][(int) $order_item_id] ?? array(), $order_item['quantity'], false);

        // What a bundle was sold with.
        if ($output_contents !== '') {
            $short_description .= '<p>' . $output_contents . '</p>';
        }

        // Goods that are not out yet.
        if (($preorder_note = $preorder_notes[(int) $order_item_id] ?? '') !== '') {
            $short_description .= '<p>' . h($preorder_note) . '</p>';
        }
        
        $output_image = '';
        // if a product was found, include link to product
        if ($product_id) {
            $output_product_name = '<a href="edit_product.php?id=' . (int) $product_id . '" class="pg-link-body-emphasis text-decoration-none">' .  pg_rtl_isolate(h($product_name)) . '</a>';
            // if a product image_name found, output
            if ($image_name) {
                $output_image = '<a href="edit_product.php?id=' . (int) $product_id . '" class="d-block pg-print-none" style="top:52px;position:sticky;" tabindex="-1" aria-hidden="true"><img class="rounded-9 card-img" src="' .  h(pg_file_page_address($image_name)) . '" alt=""/></a>';
            } 
        
        // else a product was not found, so do not include a link to product   
        } else {
            $output_product_name = pg_rtl_isolate(h($product_name));
            // if a product image_name found, output
            if ($image_name) {
                $output_image = '<img  class="rounded-9 card-img pg-print-none" style="top:52px;position:sticky;" src="' . h(pg_file_page_address($image_name)) . '"/>';
            } 
        }
        
        // if calendars is enabled and this order item is for a calendar event reservation, then add calendar event name and date and time range to short description
        if ((CALENDARS == TRUE) && ($calendar_event_id != 0)) {
            $calendar_event = pg_calendar_event_order_line($calendar_event_id, $recurrence_number);
            
            $short_description .=
                '<p>
                    ' . pg_rtl_isolate(h($calendar_event['name'])) . '<br />
                    ' . $calendar_event['date_and_time_range'] . '
                </p>';
        }
        
        $output_recurring_payment_period = '';
        $output_recurring_number_of_payments = '';
        $output_recurring_start_date = '';
        
        // if order item is a recurring order item, then prepare 
        if ($recurring_payment_period != '') {
            $output_recurring_payment_period = '
                <div class="col-12 sm:col-4 md:col-auto">
                    <div class="p-3  h-100 rounded-4">
                        <div class="h-50 text-center fg-secondary">' . lang('Payment Period') . '</div>
                        <div class="h-50 text-center">' . lang($recurring_payment_period) . '</div>
                    </div>
                </div>';
            
            // if the number of payments is set to 0, then change value to [no limit]
            if ($recurring_number_of_payments == 0) {
                $output_recurring_number_of_payments = lang('No limit');
                
            // else the number of payments is greater than 0, so show value
            } else {
                $output_recurring_number_of_payments = pg_format_number($recurring_number_of_payments, 0);
            }
            $output_recurring_number_of_payments = '
                <div class="col-12 sm:col-4 md:col-auto">
                    <div class="p-3  h-100 rounded-4">
                        <div class="h-50 text-center fg-secondary">' . lang('Number of Payments') . '</div>
                        <div class="h-50 text-center">' . $output_recurring_number_of_payments . '</div>
                    </div>
                </div>';
                    
            $output_recurring_start_date = '
                <div class="col-12 sm:col-4 md:col-auto">
                    <div class="p-3  h-100 rounded-4">
                        <div class="h-50 text-center fg-secondary">' . lang('Start Date') . '</div>
                        <div class="h-50 text-center">' . get_absolute_time(array('timestamp' => strtotime($recurring_start_date), 'type' => 'date')) . '</div>
                    </div>
                </div>';
        }
        $output_custom_field_1_cell = '';
        // If the first custom product field prints for the buyer, then output cell for it.
        if (pg_product_field_printed(1)) {
            $output_custom_field_1_cell = '<td>' . h($order_item['custom_field_1']) . '</td>';
        }
        $output_custom_field_2_cell = '';
        // If the second custom product field prints for the buyer, then output cell for it.
        if (pg_product_field_printed(2)) {
            $output_custom_field_2_cell = '<td>' . h($order_item['custom_field_2']) . '</td>';
        }
        $output_custom_field_3_cell = '';
        // If the third custom product field prints for the buyer, then output cell for it.
        if (pg_product_field_printed(3)) {
            $output_custom_field_3_cell = '<td>' . h($order_item['custom_field_3']) . '</td>';
        }
        $output_custom_field_4_cell = '';
        // If the fourth custom product field prints for the buyer, then output cell for it.
        if (pg_product_field_printed(4)) {
            $output_custom_field_4_cell = '<td>' . h($order_item['custom_field_4']) . '</td>';
        }
        $output_gift_cards = '';
        
        // get maximum quantity number, so we can determine how many gift cards there are for this order item
        $number_of_gift_cards = $lines_read['gift_cards'][(int) $order_item_id] ?? 0;
        
        // if there is a gift card for this order item, then prepare to output gift card data
        if ($number_of_gift_cards > 0) {
            // create loop in order to output all gift cards
            for ($quantity_number = 1; $quantity_number <= $number_of_gift_cards; $quantity_number++) {
               
                $output_legend_content = lang('Gift Card');
                
                // if number of gift cards is greater than 1, then add quantity number to legend
                if ($number_of_gift_cards > 1) {
                    $output_legend_content .= ' (' . lang(array( 'string'=>'{var:1} of {var:2}','vars'=>array($quantity_number,$number_of_gift_cards) )) . ')';
                }
                
                $output_legend = '';
                
                // if the legend content is not blank, then output a legend
                if ($output_legend_content != '') {
                    $output_legend = '<div class="card-header bg-reset border-0 text-uppercase h5 fg-secondary fw-bold">' . $output_legend_content . '</div>';
                }
                // Get gift card data from database.
                $order_item_gift_card = db_item(
                    "SELECT
                        gift_cards.id,
                        gift_cards.code,
                        order_item_gift_cards.from_name,
                        order_item_gift_cards.recipient_email_address,
                        order_item_gift_cards.message,
                        order_item_gift_cards.delivery_date
                    FROM order_item_gift_cards
                    LEFT JOIN gift_cards ON ((order_item_gift_cards.order_item_id = gift_cards.order_item_id) AND (order_item_gift_cards.quantity_number = gift_cards.quantity_number))
                    WHERE
                        (order_item_gift_cards.order_item_id = '" . $order_item_id . "')
                        AND (order_item_gift_cards.quantity_number = '" . $quantity_number . "')");
                $output_code = '';
                if ($order_item_gift_card['id']) {
                    $output_code = '<a class="pg-link-secondary" href="edit_gift_card.php?id=' . $order_item_gift_card['id'] . '">' . output_gift_card_code($order_item_gift_card['code']) . '</a>';
                }
                $output_delivery_date = '';
                if (($delivery_word = pg_order_gift_card_delivery_word($order_item_id, $order_item_gift_card['delivery_date'])) !== '') {
                    $output_delivery_date = $delivery_word;
                } else {
                    $output_delivery_date = get_absolute_time(array('timestamp' => strtotime($order_item_gift_card['delivery_date']), 'type' => 'date'));
                }
                
                $output_gift_cards .=
                        '<fieldset' . ($output_top_margin ?? '') . '>
                            ' . $output_legend . '
                            <div style="padding: 0.7em">
                                <table cellpadding="4" class="order_details table table-bordered w-auto">
                                    <tr>
                                        <td>' . lang('Code') . ':</td>
                                        <td>' . $output_code . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Amount') . ':</td>
                                        <td>' . $order_amount($product_price) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Recipient Email') . ':</td>
                                        <td>' . h($order_item_gift_card['recipient_email_address']) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('From Name') . ':</td>
                                        <td>' . h($order_item_gift_card['from_name']) . '</td>
                                    </tr>
                                    <tr>
                                        <td style="vertical-align: top">' . lang('Message') . ':</td>
                                        <td>' . nl2br(h($order_item_gift_card['message'])) . '</td>
                                    </tr>
                                    <tr>
                                        <td>' . lang('Delivery Date') . ':</td>
                                        <td>' . $output_delivery_date . '</td>
                                    </tr>
                                </table>
                            </div>
                        </fieldset>';
                    
            }
        }
        
        // assume that there is not a form to output until we find out otherwse
        $output_forms = '';
        
        // get maximum quantity number, so we can determine how many product forms there are for this order item
        $number_of_forms = $order_forms[(int) $order_item_id]['own'] ?? 0;
        
        // if there is a form for this order item, then prepare to output form
        if ($number_of_forms > 0) {
            // create loop in order to output all forms
            for ($quantity_number = 1; $quantity_number <= $number_of_forms; $quantity_number++) {
            
                $output_legend_content = lang('Form');
                
                // if number of forms is greater than 1, then add quantity number to legend
                if ($number_of_forms > 1) {
                    $output_legend_content .= ' (' . lang(array( 'string'=>'{var:1} of {var:2}','vars'=>array($quantity_number,$number_of_forms) )) . ')';
                }

                // The answers of a piece given back are nobody's order any more.
                if (pg_order_piece_is_back($order_units_back[(int) $order_item_id] ?? null, $quantity_number, $number_of_forms)) {
                    $output_legend_content .= ' – ' . h(lang('Returned'));
                }
                
                $output_legend = '';
                
                // if the legend content is not blank, then output a legend
                if ($output_legend_content != '') {
                    $output_legend = '<div class="card-header bg-reset border-0 text-uppercase h5 fg-secondary fw-bold">' . $output_legend_content . '</div>';
                }
                
                $output_forms .=
                            '<fieldset' . ($output_top_margin ?? '') . '>
                                ' . $output_legend . '
                                <div style="padding: 0.7em">
                                    <table cellpadding="4" class="order_details table table-bordered w-auto">
                                        ' . get_submitted_product_form_content_without_form_fields($order_item_id, $quantity_number, 'print') . '
                                    </table>
                                </div>
                            </fieldset>';
            }

            $output_forms .= pg_product_form_pieces_without_html($order_item['form_quantity_type'], $quantity, $number_of_forms);
        }

        // The forms of a bundle's products, after the line's own.
        foreach (pg_order_line_part_forms($order_forms, $order_item_id, true) as $part_form) {
            $output_forms .=
                '<fieldset' . ($output_top_margin ?? '') . '>
                    <div class="card-header bg-reset border-0 text-uppercase h5 fg-secondary fw-bold">' . h($part_form['legend']) . '</div>
                    <div style="padding: 0.7em">
                        <table cellpadding="4" class="order_details table table-bordered w-auto">
                            ' . get_submitted_product_form_content_without_form_fields($order_item_id, $part_form['piece'], 'print', $part_form['part']) . '
                        </table>
                    </div>
                </fieldset>' . pg_order_part_without_html($part_form);
        }
        
        $output_form_row = '';
        
        // if there is a form to output, then prepare form row
        if (($output_forms != '') || ($output_gift_cards != '')) {
            $colspan = $print_order_recurring ? 7 : 4;
            // If there is an extra column for the first custom product field, the add one to the colspan.
            if (pg_product_field_printed(1)) {
                $colspan++;
            }
            // If there is an extra column for the second custom product field, the add one to the colspan.
            if (pg_product_field_printed(2)) {
                $colspan++;
            }
            // If there is an extra column for the third custom product field, the add one to the colspan.
            if (pg_product_field_printed(3)) {
                $colspan++;
            }
            // If there is an extra column for the fourth custom product field, the add one to the colspan.
            if (pg_product_field_printed(4)) {
                $colspan++;
            }
            $output_form_row =
                    '<tr class="print-order-answers">
                        <td>&nbsp;</td>
                        <td colspan="' . $colspan . '">
                            <div style="padding: .7em">
                                ' . $output_gift_cards . '
                                ' . $output_forms . '
                            </div>
                        </td>
                    </tr>';
        }
        //not shipable
        $output_order_details .=
                '<tr >
                    <td>' . $output_product_name . '</td>
                    <td>' . $short_description . '</td>
                    <td class="print-order-figure">' . $quantity . '</td>
                    <td class="print-order-figure" style="text-align: right">' . $order_amount($product_price) . '</td>
                    <td class="print-order-figure" style="text-align: right">' . $order_amount($product_total) . '</td>
                    ' . ($print_order_recurring ? '<td>' . $output_recurring_payment_period . '</td><td>' . $output_recurring_number_of_payments . '</td><td>' . $output_recurring_start_date . '</td>' : '') . '
                    ' . $output_custom_field_1_cell . '
                    ' . $output_custom_field_2_cell . '
                    ' . $output_custom_field_3_cell . '
                    ' . $output_custom_field_4_cell . '
                </tr>
                ' . $output_form_row;
    }
}
$output_applied_gift_cards = '';
$output_applied_gift_card_rows = '';
// if there is a gift card discount and there is at least one applied gift card, then prepare to output applied gift cards
// this double check is not redundant, because there can be a situation where there is a discount with no gift cards if there was an error when the gift card transaction was submitted
if (($gift_card_discount > 0)  && (count($applied_gift_cards) > 0)) {
    // loop through applied gift cards in order to prepare to output them
    // A customer's store credit is told apart from the gift cards.
    $store_credit_ids = pg_credit_applied_ids($id);

    foreach ($applied_gift_cards as $applied_gift_card) {
        if ($applied_gift_card['givex'] == 0) {
            $output_gift_card_code = '<a href="edit_gift_card.php?id=' . $applied_gift_card['gift_card_id'] . '">' . output_gift_card_code($applied_gift_card['code']) . '</a>';
        } else {
            $output_gift_card_code = h($applied_gift_card['code']);
        }
        $output_applied_gift_card_rows .=
            '<div class="row" >
                <span class="translateable col fg-secondary">' . (isset($store_credit_ids[(int) $applied_gift_card['id']]) ? lang('Store credit') : lang('Code')) . ':</span>
                <span class="col text-end">' . $output_gift_card_code . '</span>
            </div>
            <div class="row" >
                <span class="translateable col fg-secondary">' . lang('Amount') . ':</span>
                <span class="col text-end">' . $order_amount($applied_gift_card['amount'] / 100) . '</span>
            </div>
            ' . (($applied_gift_card['givex'] != 0) ?
            '<div class="row" >
                <span class="translateable col fg-secondary">' . lang('Givex Auth') . ' #:</span>
                <span class="col text-end">' . h($applied_gift_card['authorization_number']) . '</span>
            </div>' : '') . '
            <div class="row" >
                <span class="translateable col fg-secondary">' . lang('Remaining Balance') . ':</span>
                <span class="col text-end">' . pg_format_money(pg_base_move_past_card_base($applied_gift_card['new_balance'], $order_placed_at, pg_base_move_past()) / 100, BASE_CURRENCY_SYMBOL) . '</span>
            </div>';
    }
    
    $output_applied_gift_cards =
        '<div class="card mt-5 bg-transparent border-0">
                <div class="card-body">
                    <div class="ord-section-title">' . h(pg_credit_applied_heading(pg_credit_applied_cards($id))) . '</div>
                    ' . $output_applied_gift_card_rows . '
                </div>
            </div>';
}
// -- Display preparation --
// The name and the company have lines of their own.
$billing_name_full = pg_rtl_isolate(h(pg_person_name($billing_first_name, $billing_last_name, $billing_country, $billing_salutation)));
// On one line, the whole address goes in the direction of its first letter.
$billing_address_inline = pg_rtl_isolate(h(implode(', ', pg_address_lines(array(
    'address_1' => $billing_address_1, 'address_2' => $billing_address_2, 'city' => $billing_city, 'state' => $billing_state,
    'zip_code' => $billing_zip_code, 'country' => $billing_country, 'country_label' => pg_order_view_country($billing_country),
), 'print'))));

// The header's payment block: method, offer code, applied offers, reference
// code, currency. The codes and offers print for a free order too, where the
// offer code made it free.
pg_widget_load('order_lists');
$order_offers = pg_order_view_offer_names(pg_sw_list_order_applied_offers($id), $special_offer_code);
$output_print_payment =
    ($payment_method ? '<div><strong>' . ($order_on_account ? lang('Put on account') : lang(h($payment_method))) . '</strong></div>' : '') .
    ($special_offer_code ? '<div>' . lang('Special Offer Code') . ': ' . h($special_offer_code) . ($order_offers['typed'] ? ' (' . h(lang('Applied')) . ')' : '') . '</div>' : '') .
    ($order_offers['names'] ? '<div style="overflow-wrap:anywhere">' . h((count($order_offers['names']) > 1) ? lang('Applied Offers') : lang('Applied Offer')) . ': ' . implode('; ', array_map(function ($name) { return pg_rtl_isolate(h($name)); }, $order_offers['names'])) . '</div>' : '') .
    ($reference_code ? '<div>' . lang('Reference Code') . ': ' . h($reference_code) . '</div>' : '') .
    (((ECOMMERCE_MULTICURRENCY === true) || ($charged_code !== '')) && ($currency_code != '') ? '<div>' . lang('Currency') . ': ' . h(pg_currency_name_and_code(get_currency_name_from_code($currency_code), $currency_code)) . '</div>' : '');

// A counter sale stores no payment method: its payment is what the order
// screen reads, the receipts written against its invoice.
if (((string) $order_type === 'local') && ($status != 'incomplete')) {
    list($counter_receipts, $counter_rounding) = pg_order_view_counter_receipts($order_invoice_id, $id);
    $counter_returned = pg_order_erp_returned($id);
    $counter_payment = pg_order_view_counter_payment(array(
        'erp' => (bool) ERP_ENABLED,
        'rounding' => $counter_rounding,
        'receipts' => $counter_receipts,
        'total' => $total_cents,
        'returned' => $counter_returned,
        'cancelled' => ($status == 'cancelled'),
        'paid_now' => $order_paid_at_till,
    ));
    $output_print_payment = pg_order_print_counter_payment(
        $counter_payment,
        $counter_receipts,
        $total_cents - (int) $counter_payment['paid'] - $counter_returned,
        function ($cents) use ($order_amount) {
            return $order_amount($cents / 100);
        }
    ) . $output_print_payment;
}

// Build print-friendly shipping section
$output_print_shipping = '';
if ($ship_to_exists) {
    foreach ($ship_tos as $key => $st) {
        if ($st['ship_to_id'] > 0) {
            $st_name = pg_rtl_isolate(h(pg_person_name($st['first_name'], $st['last_name'], $st['country'], $st['salutation'])));
            $st_addr = pg_address_html(array(
                'name' => '', 'company' => '', 'country_label' => pg_order_view_country($st['country']),
            ) + $st, 'receipt', '<br/>');
            $st_method = $st['shipping_method_name'] ? $st['shipping_method_name'] : $st['shipping_method_code'];
            if ($st_name) $output_print_shipping .= '<div><strong>' . $st_name . '</strong></div>';
            if ($st['company']) $output_print_shipping .= '<div>' . pg_rtl_isolate(h($st['company'])) . '</div>';
            if ($st_addr) $output_print_shipping .= '<div style="margin-top:2px">' . $st_addr . '</div>';
            if ($st['phone_number']) $output_print_shipping .= '<div>&#9990; ' . pg_rtl_isolate(h($st['phone_number'])) . '</div>';
            if ($st_method) $output_print_shipping .= '<div style="margin-top:3px">' . lang('Shipping Method') . ': ' . h($st_method) . '</div>';
        }
    }
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

echo
output_header_secure(
    array(
        'title'   => '#' . $order_number . ' - ' . lang('Order'),
        'heading' => lang('View Order'),
        'icon'    => 'store',
    )
) . '
<script>
    // A print view stands for the paper: light whatever the stored panel
    // theme. Set again on DOMContentLoaded, after backend.src.js (a
    // synchronous head script) has applied the stored theme.
    (function () {
        var pgPrintLight = function () { document.documentElement.setAttribute("data-bs-theme", "light"); };
        pgPrintLight();
        document.addEventListener("DOMContentLoaded", pgPrintLight);
    })();
</script>
<style>@layer custom {
@media print {
    @page { size: ' . pg_paper_size() . ' portrait; margin: 8mm 12mm; }
    /* An item row, the shipping card of a recipient and the totals never split
       between two sheets; the heading row of an item table repeats on each. */
    tr, .print-order-shipping-card, .print-order-totals { break-inside: avoid; }
    /* With recipients an outer row holds the whole item table of a recipient: kept
       whole, it left the sheet before it empty. An item row with form answers
       and the addresses of many recipients may be taller than a sheet too. */
    .print-order-shipments > tbody > tr, tr.print-order-answers, .print-order-info tr { break-inside: auto; }
}
body {

    font-family: "Lucida Grande","Lucida Sans Unicode","Lucida Sans",Lucida,Arial,Verdana,sans-serif;
    font-size: 85%;
    margin: 0;
    padding: .8em;
}
#content, main#content, .container-fluid { max-width: none !important; padding: 0 !important; margin: 0 !important; }
header, nav, .navbar, #sidebar, .pg-print-none { display: none !important; }
h1, h2 { margin: 0 0 .3em 0; }
h1 { font-size: 1.4em; }
h2 { font-size: 1.1em; }
table { border-collapse: collapse; }
td, th { text-align: left; vertical-align: top; }
.ord-section-title {
    font-size: .75em;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .06em;
    border-bottom: 1px solid #333;
    padding-bottom: 2px;
    margin-bottom: 5px;
}
.row { display: flex !important; margin: 1px 0 !important; margin-left: 0 !important; margin-right: 0 !important; }
.col { flex: 1; min-width: 0; padding: 0 !important; }
.col-auto { flex: 0 0 auto; padding: 0 !important; }

.text-end { text-align: right !important; }
.fw-bold, .fw-semibold { font-weight: bold !important; }
.badge { display: inline !important; font-size: .85em; font-weight: normal; }
.card, .card-body, .card-header { border: none !important; background: transparent !important; padding: 0 !important; margin: 0 !important; box-shadow: none !important; }
.mt-1, .mt-2, .mt-3 { margin-top: 4px !important; }
.mb-1, .mb-2, .mb-3 { margin-bottom: 4px !important; }
.pt-1, .pt-2, .pt-4 { padding-top: 0 !important; }
table.order_details { width: 100%; }
/* On a phone the figures and the payment columns are wider than the screen: the
   items scroll in their own box, and paper shows them whole. */
@media screen { .print-order-items { overflow-x: auto; } }
/* The shipping card stands in a cell across that table: it keeps to the width of
   the box, less the padding of its cell, and stays in view while the figures scroll. */
@media screen {
    .print-order-items { container-type: inline-size; }
    .print-order-shipping-card { position: sticky; inset-inline-start: 0; max-width: calc(100cqi - 8px); }
    /* A label of the card is not broken inside a word by a long value beside it. */
    .print-order-shipping-card .d-flex > .translateable { flex-shrink: 0; max-width: 50%; }
}
/* The address, shipping and customer columns stand under each other there. */
@media screen and (max-width: 600px) {
    .print-order-info > tbody > tr > td { display: block; width: auto !important; padding: 0 0 1em !important; overflow-wrap: anywhere; }
    /* The answers and gift cards of a line start at its second column. */
    .print-order-answers > td > div { max-width: 62cqi; }
}
/* A SKU or a name without a space breaks inside its cell: at its full length it
   pushed the quantity, the prices and the name of the recipient off the paper. The
   figures keep their own width. */
.order_details td { overflow-wrap: anywhere; }
.order_details th, .print-order-answers td td:first-child { overflow-wrap: break-word; }
.order_details td.print-order-figure { overflow-wrap: normal; white-space: nowrap; }
.print-order-note { margin-bottom: 1em; overflow-wrap: anywhere; }
legend { font-size: .9em; font-weight: bold; }
.product_form table { width: auto !important; }
.product_form td { border: none !important; }
' . pg_rtl_paper_css('.product_form td', $output_order_details)
    . (pg_tr_language_rtl(lang(array('info' => ''))) ? '
/* Read from right to left: what the rules above place by a side is turned round. */
td, th { text-align: right; }
.text-end, #print-order-content td[style*="text-align:right"] { text-align: left !important; }
.print-order-totals { margin-left: 0 !important; margin-right: auto; }
' : '') . '}</style>
<div id="print-order-content">

    <!-- HEADER: Order title | Organization -->
    <table style="width:100%;margin-bottom:1em">
        <tr>
            <td>
                <h1>' . lang('Order') . ' #' . h($order_number) . '</h1>
                <div>' . lang('Date') . ': ' . $order_date . '</div>
                <div>' . lang('Status') . ': ' . lang(ucwords($status)) . $output_status_note . '</div>
            </td>
            <td style="text-align:right;vertical-align:top">
                <strong>' . pg_rtl_isolate(h($company['name'])) . '</strong>
                <div>' . pg_organization_address_html($company, pg_order_view_country($company['country'])) . '</div>
            </td>
        </tr>
    </table>

    <!-- INFO SECTION: Billing | Shipping | Customer + Payment -->
    <table class="print-order-info" style="width:100%;margin-bottom:1em;font-size:.9em">
        <tr>
            <td style="width:' . ($ship_to_exists ? '33%' : '48%') . ';padding-right:1.5em;vertical-align:top">
                <div class="ord-section-title">' . lang('Billing Information') . '</div>
                ' . ($billing_name_full !== '' ? '<div><strong>' . $billing_name_full . '</strong></div>' : '') . '
                ' . ($billing_company ? '<div>' . pg_rtl_isolate(h($billing_company)) . '</div>' : '') . '
                ' . ($billing_address_inline ? '<div style="margin-top:3px">' . $billing_address_inline . '</div>' : '') . '
                ' . ($billing_phone_number ? '<div>&#9990; ' . pg_rtl_isolate(h($billing_phone_number)) . '</div>' : '') . '
                ' . ($billing_email_address ? '<div>@ ' . h($billing_email_address) . '</div>' : '') . '
                ' . ($billing_fax_number ? '<div>' . lang('Fax') . ': ' . h($billing_fax_number) . '</div>' : '') . '
                ' . ($po_number ? '<div style="margin-top:3px">' . lang('PO Number') . ': ' . h($po_number) . '</div>' : '') . '
                ' . ($custom_field_1 ? '<div>' . lang('Custom Field') . ' #1: ' . h($custom_field_1) . '</div>' : '') . '
                ' . ($custom_field_2 ? '<div>' . lang('Custom Field') . ' #2: ' . h($custom_field_2) . '</div>' : '') . '
                ' . ($order_tax['tax_number'] !== '' ? '<div style="margin-top:3px">' . h(pg_vat_tax_number_label()) . ': ' . h($order_tax['tax_number']) . '</div>' : '') . '
                ' . ($order_tax['tax_office'] !== '' ? '<div>' . lang('Tax Office') . ': ' . h($order_tax['tax_office']) . '</div>' : '') . '
                ' . ($order_vat_note !== '' ? '<div style="margin-top:3px">' . h($order_vat_note) . '</div>' : '') . '
            </td>
            ' . ($ship_to_exists && $output_print_shipping !== '' ?
            '<td style="width:33%;padding-right:1.5em;vertical-align:top">
                <div class="ord-section-title">' . lang('Shipping Information') . '</div>
                ' . $output_print_shipping . '
            </td>' : '') . '
            <td style="vertical-align:top">
                <div class="ord-section-title">' . lang('Customer Information') . '</div>
                <div style="font-size:.9em">' .
                $output_contact_row .
                $output_user_row .
                $output_member_id_row .
                $output_ip_address_row . '
                </div>' .
                ($output_print_payment !== '' ? '
                <div style="margin-top:6px">
                    <div class="ord-section-title">' . lang('Payment') . '</div>' .
                    $output_print_payment . '
                </div>' : '') . '
            </td>
        </tr>
    </table>

    ' . pg_order_note_print_html($order_note, '<div class="ord-section-title">' . h(lang('Buyer\'s note')) . '</div>', 'print-order-note') . '

    <!-- PRODUCTS -->
    <div class="ord-section-title" style="margin-bottom:.3em">' . lang('Products') . '</div>
    <div class="print-order-items" role="region" tabindex="0" aria-label="' . h(lang('Products')) . '"><table cellpadding="4" class="order_details' . ($ship_to_exists ? ' print-order-shipments' : '') . '" style="width:100%">' . ($output_order_details_heading != '' ? '<thead>' . $output_order_details_heading . '</thead>' : '') . '<tbody>' . $output_order_details . '</tbody></table></div>

    <!-- TOTALS -->
    <table class="print-order-totals" style="margin-left:auto;margin-top:.5em;border-collapse:collapse">
        <tr><td style="padding:.15em .5em">' . lang('Subtotal') . '</td><td style="padding:.15em .5em;text-align:right">' . $order_amount($subtotal) . '</td></tr>
        ' . ($discount > 0 ? '<tr><td style="padding:.15em .5em">' . lang('Discount') . '</td><td style="padding:.15em .5em;text-align:right">' . pg_rtl_isolate('-' . $order_amount($discount)) . '</td></tr>' : '') . '
        ' . $output_tax_rows . '
        ' . ($shipping > 0 ? '<tr><td style="padding:.15em .5em">' . lang('Shipping') . '</td><td style="padding:.15em .5em;text-align:right">' . $order_amount($shipping) . '</td></tr>' : '') . '
        ' . implode('', array_map(function ($totals_line) use ($order_amount) {
            return '<tr><td style="padding:.15em .5em">' . h($totals_line['label']) . '</td><td style="padding:.15em .5em;text-align:right">' . pg_rtl_isolate('-' . $order_amount($totals_line['amount'] / 100)) . '</td></tr>';
        }, $gift_card_totals_lines)) . '
        ' . ($surcharge > 0 ? '<tr><td style="padding:.15em .5em">' . lang('Surcharge') . '</td><td style="padding:.15em .5em;text-align:right">' . $order_amount($surcharge) . '</td></tr>' : '') . '
        ' . ($installment_charges > 0 && $payment_installment >= 2 ? '<tr><td style="padding:.15em .5em">' . lang('Number of Installments') . '</td><td style="padding:.15em .5em;text-align:right">' . (int) $payment_installment . '</td></tr><tr><td style="padding:.15em .5em">' . lang('Installment Charge') . '</td><td style="padding:.15em .5em;text-align:right">' . $order_amount($installment_charges) . '</td></tr>' : '') . '
        <tr style="border-top:2px solid #333"><td style="padding:.2em .5em"><strong>' . lang('Total') . '</strong></td><td style="padding:.2em .5em;text-align:right"><strong>' . $order_amount($total) . '</strong></td></tr>
        ' . ($order_net['refunded'] > 0 ? '<tr><td style="padding:.15em .5em;color:#dc3545">' . lang('Total Refunded') . '</td><td style="padding:.15em .5em;text-align:right;color:#dc3545">' . pg_rtl_isolate('-' . $order_amount($order_net['refunded'] / 100)) . '</td></tr>' : '') . '
        ' . ($order_net['credited'] > 0 ? '<tr><td style="padding:.15em .5em;color:#dc3545">' . lang('Credited on return invoices') . '</td><td style="padding:.15em .5em;text-align:right;color:#dc3545">' . pg_rtl_isolate('-' . $order_amount($order_net['credited'] / 100)) . '</td></tr>' : '') . '
        ' . ($order_net['refunded'] + $order_net['credited'] > 0 ?
            '<tr style="border-top:1px solid #333"><td style="padding:.2em .5em"><strong>' . lang('Net Total') . '</strong></td><td style="padding:.2em .5em;text-align:right"><strong>' . $order_amount($order_net['net'] / 100) . '</strong></td></tr>'
        : '') . $output_cash_rounding . '
    </table>

    <!-- EXTRA INFO: payment details, source, gift cards, affiliate -->
    ' . (($output_payment_information !== '' || $source !== '' || $output_applied_gift_cards !== '' || $output_affiliate !== '' || $output_custom_billing_information !== '') ?
    '<div style="margin-top:1em;padding-top:.5em;border-top:1px solid #ccc;font-size:.85em;display:flex;flex-wrap:wrap;gap:1.5em">' .
        $output_payment_information .
        $source .
        $output_applied_gift_cards .
        $output_affiliate .
        $output_custom_billing_information .
    '</div>' : '') . '

</div>
<script>
window.onload = function() { setTimeout(function() { window.print(); }, 500); };
</script>' .
output_footer_secure();
