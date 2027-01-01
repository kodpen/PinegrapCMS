<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Checkout legal documents: the pre-information form and the distance sales
 * contract a customer reads and accepts before paying. A document is a
 * template from the store settings with ^^field^^ placeholders, filled from
 * the order; the filled copy is kept in order_documents at submit time, so a
 * later template edit never changes what a customer agreed to.
 *
 * Template syntax follows the e-mail merge fields:
 *   ^^field^^                    the field's value, HTML-escaped
 *   [[text ^^field^^ text]]      the text only when the field has a value
 *   [[text ^^field^^||other]]    "other" when the field is empty
 * ^^order_lines^^ is the only field that carries markup (the line table, built
 * here with every value escaped).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * The document types a store can require at checkout, keyed by the value
 * stored in order_documents.type.
 *
 * @return array  type => label
 */
function pg_legal_document_types()
{
    return array(
        'preinfo'  => lang('Pre-Information Form'),
        'contract' => lang('Distance Sales Contract'),
    );
}

/**
 * Every type order_documents keeps, with its name: the two documents of
 * pg_legal_document_types() and the KVKK notice with its explicit consent,
 * which is kept with the order but never required.
 *
 * @return array  type => label
 */
function pg_legal_document_labels()
{
    return pg_legal_document_types() + array('kvkk' => lang('Personal Data Notice'));
}

/**
 * The placeholders a template may use, with a short description each for the
 * settings card.
 *
 * @return array  field name => description
 */
function pg_legal_document_placeholders()
{
    return array(
        'seller_name'       => lang('Organization name'),
        'seller_address'    => lang('Organization address'),
        'seller_email'      => lang('Store e-mail address'),
        'seller_tax_office' => lang('Tax office'),
        'seller_tax_number' => lang('Tax number'),
        'seller_website'    => lang('Website address'),
        'buyer_name'        => lang('Customer name'),
        'buyer_company'     => lang('Customer company'),
        'buyer_address'     => lang('Billing address'),
        'buyer_phone'       => lang('Customer phone'),
        'buyer_email'       => lang('Customer e-mail address'),
        'delivery_address'  => lang('Delivery name and address'),
        'shipping_method'   => lang('Shipping method'),
        'arrival_date'      => lang('Estimated delivery date'),
        'preorder_delivery' => lang('Pre-ordered products and the day each is delivered from (empty without one)'),
        'order_lines'       => lang('Table of ordered items'),
        'subtotal'          => lang('Subtotal'),
        'discount'          => lang('Discount'),
        'tax'               => lang('Tax'),
        'shipping'          => lang('Shipping'),
        'surcharge'         => lang('Surcharge'),
        'total'             => lang('Total'),
        'payment_method'    => lang('Payment method'),
        'order_number'      => lang('Order number (empty before the order is placed)'),
        'today'             => lang('Date the document was produced'),
    );
}

/**
 * The placeholder names in a template that are not known fields, in the
 * order they first appear. A misspelt name would print nothing in a document
 * a customer signs, so the settings save refuses it.
 *
 * @param string $template
 * @return string[]
 */
function pg_legal_document_unknown_placeholders($template)
{
    $known = pg_legal_document_placeholders();
    $unknown = array();

    if (preg_match_all('/\^\^(.*?)\^\^/s', (string) $template, $matches)) {
        foreach ($matches[1] as $name) {
            if (!isset($known[$name]) && !in_array($name, $unknown, true)) {
                $unknown[] = $name;
            }
        }
    }

    return $unknown;
}

/**
 * Fill a template.
 *
 * Text values are escaped and their line breaks become <br>; values in $html
 * are inserted as they are and must be built safe by the caller. A field that
 * is neither (an unknown name) prints nothing. Conditionals are resolved
 * first, on the raw values, so [[...]] decides on emptiness and never on the
 * escaped form.
 *
 * @param string $template
 * @param array  $text  field => plain text
 * @param array  $html  field => trusted markup
 * @return string
 */
function pg_legal_document_render($template, array $text, array $html = array())
{
    $template = (string) $template;

    $value_of = function ($name) use ($text, $html) {
        if (array_key_exists($name, $html)) {
            return (string) $html[$name];
        }

        if (array_key_exists($name, $text)) {
            return nl2br(h(trim((string) $text[$name])), false);
        }

        return '';
    };

    $is_filled = function ($name) use ($text, $html) {
        if (array_key_exists($name, $html)) {
            return trim((string) $html[$name]) !== '';
        }

        return array_key_exists($name, $text) && (trim((string) $text[$name]) !== '');
    };

    // [[positive ^^field^^ positive||negative]]: the field named in the
    // positive part decides. Without a negative part an empty field removes
    // the whole bracket. No part reaches past a closing ]]: a bracket
    // without a field is no condition and stays as written, rather than
    // running on to the next bracket's field.
    $template = preg_replace_callback(
        '/\[\[((?:(?!\]\]).)*?\^\^((?:(?!\]\]).)*?)\^\^(?:(?!\]\]|\|\|).)*?)(\|\|((?:(?!\]\]).)*?))?\]\]/s',
        function ($match) use ($is_filled) {
            if ($is_filled($match[2])) {
                return $match[1];
            }

            return isset($match[4]) ? $match[4] : '';
        },
        $template
    );

    return preg_replace_callback(
        '/\^\^(.*?)\^\^/s',
        function ($match) use ($value_of) {
            return $value_of($match[1]);
        },
        $template
    );
}

/**
 * The table of ordered items printed for ^^order_lines^^.
 *
 * @param array    $lines  each: name, quantity, unit_price, line_total (minor units),
 *                         event (the event, day and hour it reserves, plain text),
 *                         repeat (what a subscription charges again, plain text)
 * @param callable $money  minor units => display text
 * @return string
 */
function pg_legal_document_lines_html(array $lines, $money)
{
    $rows = '';

    foreach ($lines as $line) {
        $rows .= '<tr>'
            . '<td>' . h((string) ($line['name'] ?? ''))
            . ((string) ($line['event'] ?? '') !== '' ? '<br><small>' . h((string) $line['event']) . '</small>' : '')
            . ((string) ($line['repeat'] ?? '') !== '' ? '<br><small>' . h((string) $line['repeat']) . '</small>' : '') . '</td>'
            . '<td style="text-align: end">' . h((string) ($line['quantity'] ?? '')) . '</td>'
            . '<td style="text-align: end; white-space: nowrap">' . h((string) $money((int) round($line['unit_price'] ?? 0))) . '</td>'
            . '<td style="text-align: end; white-space: nowrap">' . h((string) $money((int) round($line['line_total'] ?? 0))) . '</td>'
            . '</tr>';
    }

    return '<table class="pg-legal-lines" style="width: 100%; border-collapse: collapse">'
        . '<thead><tr>'
        . '<th style="text-align: start">' . h(lang('Item')) . '</th>'
        . '<th style="text-align: end">' . h(lang('Qty')) . '</th>'
        . '<th style="text-align: end">' . h(lang('Unit Price')) . '</th>'
        . '<th style="text-align: end">' . h(lang('Amount')) . '</th>'
        . '</tr></thead>'
        . '<tbody>' . $rows . '</tbody>'
        . '</table>';
}

/**
 * The name an ordered item goes by in the documents: what the shop calls the
 * product, its short description, as the cart and the order receipt show it.
 * order_items.product_name is the Product ID / SKU at the time of sale; it is
 * printed only when the product has no short description or no longer exists.
 *
 * @param string|null $short_description  products.short_description, null for a deleted product
 * @param string|null $product_name       order_items.product_name
 * @return string
 */
function pg_legal_document_item_name($short_description, $product_name)
{
    $short_description = trim((string) $short_description);

    return ($short_description !== '') ? $short_description : (string) $product_name;
}

/**
 * The sentence printed for ^^preorder_delivery^^: each product of the order
 * sold as a pre-order with the day it is delivered from or, when it is not
 * shipped, available from, in the order of the lines. The same product with the same day on two lines (two addresses) is
 * named once. Plain text; '' when no line is a pre-order.
 *
 * @param array $lines  each: title, preorder_day (as the site prints it, '' for goods in stock),
 *                      preorder_ships beside a day (pg_preorder_ships())
 * @return string
 */
function pg_legal_document_preorder_text(array $lines)
{
    $products = array();

    foreach ($lines as $line) {
        $day = trim((string) ($line['preorder_day'] ?? ''));

        if ($day !== '') {
            $vars = array(trim((string) ($line['title'] ?? '')), $day);
            $products[] = pg_preorder_ships($line)
                ? lang(array('string' => '{var:1}, delivered from {var:2}', 'vars' => $vars))
                : lang(array('string' => '{var:1}, available from {var:2}', 'vars' => $vars));
        }
    }

    return $products
        ? lang(array('string' => 'Pre-order in this order: {var:1}.', 'vars' => array(implode('; ', array_unique($products)))))
        : '';
}

/**
 * Join the non-empty parts of an address, one line per part group.
 *
 * @param array $lines  each a string or a list of strings joined by a space
 * @return string
 */
function pg_legal_document_address(array $lines)
{
    $out = array();

    foreach ($lines as $line) {
        $parts = array_filter(array_map('trim', array_map('strval', (array) $line)), 'strlen');

        if ($parts) {
            $out[] = implode(' ', $parts);
        }
    }

    return implode("\n", $out);
}

/**
 * The field values for one order: plain text values and the line table.
 *
 * Amounts are integer minor units; an amount of zero leaves its field empty,
 * so [[...]] can drop a discount, tax or shipping row the order does not
 * have. The total is always printed.
 *
 * @param array    $order      orders row fields (billing_*, subtotal, discount, gift_card_discount, tax, shipping, surcharge, installment_charges, total, order_number)
 * @param array    $lines      see pg_legal_document_lines_html() and pg_legal_document_preorder_text()
 * @param array    $ship_tos   each: name, address (text), method, arrival_date
 * @param array    $seller     name, address, email, tax_office, tax_number, website
 * @param array    $extra      payment_method, today (already formatted)
 * @param callable $money      minor units => display text
 * @return array  array('text' => field => text, 'html' => field => markup)
 */
function pg_legal_document_values(array $order, array $lines, array $ship_tos, array $seller, array $extra, $money)
{
    $amount = function ($key, $always = false) use ($order, $money) {
        $minor = (int) round($order[$key] ?? 0);

        return (($minor === 0) && !$always) ? '' : (string) $money($minor);
    };

    $deliveries = array();
    $methods = array();
    $arrivals = array();

    // Addresses with a day of their own each say it in brackets: the list of
    // days alone does not tell whose is whose, and the address stands inside
    // a sentence of the contract.
    $own_days = count(array_unique(array_map(function ($ship_to) {
        return trim((string) ($ship_to['arrival_date'] ?? ''));
    }, $ship_tos))) > 1;

    foreach ($ship_tos as $ship_to) {
        $own_day = $own_days ? trim((string) ($ship_to['arrival_date'] ?? '')) : '';
        $deliveries[] = pg_legal_document_address(array($ship_to['name'] ?? '', $ship_to['address'] ?? ''))
            . (($own_day !== '') ? ' (' . $own_day . ')' : '');

        if (trim((string) ($ship_to['method'] ?? '')) !== '' && !in_array($ship_to['method'], $methods, true)) {
            $methods[] = $ship_to['method'];
        }

        if (trim((string) ($ship_to['arrival_date'] ?? '')) !== '' && !in_array($ship_to['arrival_date'], $arrivals, true)) {
            $arrivals[] = $ship_to['arrival_date'];
        }
    }

    $billing_country = $order['billing_country_code'] ?? $order['billing_country'] ?? '';
    // The name and the company have fields of their own.
    $buyer_address = implode("\n", pg_address_lines(array(
        'name' => '', 'company' => '', 'country' => $billing_country, 'country_label' => $order['billing_country'] ?? '',
    ) + pg_address_of($order, 'billing_')));

    $discount = (int) round($order['discount'] ?? 0) + (int) round($order['gift_card_discount'] ?? 0);
    // The instalment difference a card payment adds to the total is an
    // added cost like the card surcharge: printed with it, so the parts add
    // up to the total (an order paid at once stores '').
    $surcharge = (int) round((float) ($order['surcharge'] ?? 0)) + (int) round((float) ($order['installment_charges'] ?? 0));

    $text = array(
        'seller_name'       => (string) ($seller['name'] ?? ''),
        'seller_address'    => (string) ($seller['address'] ?? ''),
        'seller_email'      => (string) ($seller['email'] ?? ''),
        'seller_tax_office' => (string) ($seller['tax_office'] ?? ''),
        'seller_tax_number' => (string) ($seller['tax_number'] ?? ''),
        'seller_website'    => (string) ($seller['website'] ?? ''),
        'buyer_name'        => pg_person_name($order['billing_first_name'] ?? '', $order['billing_last_name'] ?? '', $billing_country),
        'buyer_company'     => (string) ($order['billing_company'] ?? ''),
        'buyer_address'     => $buyer_address,
        'buyer_phone'       => (string) ($order['billing_phone_number'] ?? ''),
        'buyer_email'       => pg_privacy_shown_address($order['billing_email_address'] ?? ''),
        // A single recipient whose address is not known yet (a download, a
        // service) is delivered to the buyer.
        'delivery_address'  => $deliveries ? implode("\n\n", array_filter($deliveries, 'strlen')) : $buyer_address,
        'shipping_method'   => implode(', ', $methods),
        'arrival_date'      => implode(', ', $arrivals),
        'preorder_delivery' => pg_legal_document_preorder_text($lines),
        'subtotal'          => $amount('subtotal', true),
        'discount'          => ($discount === 0) ? '' : (string) $money($discount),
        'tax'               => $amount('tax'),
        'shipping'          => $amount('shipping'),
        'surcharge'         => ($surcharge === 0) ? '' : (string) $money($surcharge),
        'total'             => $amount('total', true),
        'payment_method'    => (string) ($extra['payment_method'] ?? ''),
        'order_number'      => (string) ($order['order_number'] ?? ''),
        'today'             => (string) ($extra['today'] ?? ''),
    );

    if ($text['delivery_address'] === '') {
        $text['delivery_address'] = $buyer_address;
    }

    return array(
        'text' => $text,
        'html' => array('order_lines' => pg_legal_document_lines_html($lines, $money)),
    );
}

/**
 * A cart's order fields for the documents shown at checkout.
 *
 * A cart row has no totals until the order is placed. Subtotal, tax and
 * shipping are the sums of its item and recipient rows (the same sums the
 * placed order stores); a recurring line that starts later is charged on its
 * own once it starts and counts in none of them, as at the checkout
 * (pg_order_line_charged_today()). The total is the one the checkout page
 * showed and submit_order.php compares against, so offers, gift cards and
 * rounding are the checkout's own; the difference to the row sums is placed
 * below. The cart's order discount ($seen['order_discount']) is taken first
 * and the tax taken again per rate on what it leaves of the lines
 * (pg_order_charged_tax()), so the discount and the tax read as the
 * checkout's; a donation takes no share of the discount.
 * Billing fields the visitor has typed or the page filled in replace the
 * row's, which a cart has only after an earlier submit. A field the page drew
 * empty says nothing and keeps the row's value; a field the checkout link
 * posted empty ($seen['typed'], pg_legal_document_typed_snapshot()) is one
 * the visitor cleared, and clears it.
 *
 * @param array $order     orders row fields
 * @param array $lines     each with line_total and tax (minor units), rate (the line's tax rate,
 *                         null when not kept), charged (false for a line charged later; true
 *                         when missing) and donation (bool), in the order of their ids
 * @param array $ship_tos  each with cost (minor units)
 * @param array $seen      total (minor units or null), order_discount (minor units), billing (field => value), payment_method, typed (bool),
 *                         settle_rates (bool, pg_order_charges_settle_rates()), step (the smallest
 *                         amount the cart's currency has, pg_order_money_step(); 1 when missing)
 * @return array  the order fields with amounts, billing and payment method filled
 */
function pg_legal_document_cart_order(array $order, array $lines, array $ship_tos, array $seen)
{
    $subtotal = 0;
    $tax = 0;
    $shipping = 0;
    $charged = array();
    $step = max(1, (int) ($seen['step'] ?? 1));

    foreach ($lines as $line) {
        if (isset($line['charged']) && !$line['charged']) {
            continue;
        }

        $subtotal += (int) round($line['line_total'] ?? 0);
        $tax += (int) round($line['tax'] ?? 0);
        $charged[] = array(
            'amount' => (int) round($line['line_total'] ?? 0),
            'rate' => $line['rate'] ?? null,
            'tax' => (int) round($line['tax'] ?? 0),
            'donation' => !empty($line['donation']),
        ) + array_intersect_key($line, array('apart' => 0, 'unsent' => 0));
    }

    foreach ($ship_tos as $ship_to) {
        $shipping += (int) round($ship_to['cost'] ?? 0);
    }

    // The order discount the cart worked out (apply_offers_to_cart()) lowers
    // the tax as submit_order.php and the checkout pages lower it: taken
    // again per rate on what the discount leaves of the lines; never more
    // than the subtotal.
    $order_discount = (int) round((float) ($seen['order_discount'] ?? 0));
    $order_discount = max(0, min($order_discount, max(0, $subtotal)));

    if (($order_discount > 0) && ($subtotal > 0)) {
        $tax = pg_order_charged_tax($charged, $order_discount, $step, $seen['include'] ?? 0);
    }

    // Where the shipping holds tax on the order's invoice it is a minor unit
    // lower when it would leave a rate's total no amount reaches, as the
    // checkout shows and submit_order.php charges it
    // (pg_order_charges_reachable()).
    if (!empty($seen['settle_rates']) && ($shipping > 0)) {
        $shipping = pg_order_charges_reachable($charged, $order_discount, array('shipping' => $shipping), $step, $seen['include'] ?? 0)['shipping'];
    }

    $goods = $subtotal - $order_discount + pg_order_tax_added($seen['include'] ?? 0, $tax);
    $before = $goods + $shipping;
    $total = (isset($seen['total']) && is_int($seen['total']) && ($seen['total'] >= 0)) ? $seen['total'] : $before;
    $discount = $order_discount;

    // A recipient row keeps the cost of a shipping method the checkout no
    // longer offers or has not had chosen yet; the checkout then shows no
    // shipping, and its total is the goods with their tax. Any other shortfall
    // is what else the checkout took off (gift cards); a higher total is
    // shipping the rows do not know yet.
    if (($total !== $before) && ($total === $goods)) {
        $shipping = 0;
    } elseif ($total < $before) {
        $discount += $before - $total;
    } elseif ($total > $before) {
        $shipping += $total - $before;
    }

    $order['subtotal'] = $subtotal;
    $order['tax'] = $tax;
    $order['shipping'] = $shipping;
    $order['discount'] = $discount;
    $order['gift_card_discount'] = 0;
    // The card surcharge depends on the payment method chosen at the very
    // end; the total shown is the one without it.
    $order['surcharge'] = 0;
    // So is an instalment difference, which a payment attempt may have
    // left on the cart's row.
    $order['installment_charges'] = 0;
    $order['total'] = $total;
    $order['order_number'] = '';

    $billing = (isset($seen['billing']) && is_array($seen['billing'])) ? $seen['billing'] : array();
    $typed = !empty($seen['typed']);

    foreach (pg_legal_document_billing_fields() as $field) {
        // The country arrives as a code; the caller names it.
        if (($field === 'billing_country') || !array_key_exists($field, $billing)) {
            continue;
        }

        $value = trim((string) $billing[$field]);

        if (($value !== '') || $typed) {
            $order[$field] = $value;
        }
    }

    if (trim((string) ($seen['payment_method'] ?? '')) !== '') {
        $order['payment_method'] = (string) $seen['payment_method'];
    }

    return $order;
}

/**
 * The billing fields a checkout page posts and the documents print.
 *
 * @return string[]
 */
function pg_legal_document_billing_fields()
{
    return array(
        'billing_first_name', 'billing_last_name', 'billing_company',
        'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
        'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_email_address',
    );
}

/**
 * What a rendered checkout page shows: its total, the billing values in its
 * fields and the payment method ticked.
 *
 * The total is the hidden "total" field (major units, as submit_order.php
 * reads it). Only input values and the selected option of the country list
 * are read; a field the page draws empty is left out. The payment method is
 * the ticked choice, or the hidden field a page with one method draws.
 *
 * @param string $html
 * @return array  total (minor units or null), billing (field => value), payment_method
 */
function pg_legal_document_form_snapshot($html)
{
    $html = (string) $html;
    $wanted = array_flip(pg_legal_document_billing_fields());
    $snapshot = array('total' => null, 'billing' => array(), 'payment_method' => '');
    // A checkout with one payment method draws it as a hidden field instead
    // of a choice; it names the method only where the page offers no choice.
    $choices = false;
    $hidden_method = '';

    $attribute = function ($tag, $name) {
        if (preg_match('/\s' . $name . '\s*=\s*"([^"]*)"/i', $tag, $match) || preg_match("/\\s" . $name . "\\s*=\\s*'([^']*)'/i", $tag, $match)) {
            return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return null;
    };

    if (preg_match_all('/<input\b[^>]*>/i', $html, $inputs)) {
        foreach ($inputs[0] as $tag) {
            $name = $attribute($tag, 'name');
            $value = $attribute($tag, 'value');
            $type = strtolower((string) $attribute($tag, 'type'));

            if (($name === null) || ($value === null)) {
                continue;
            }

            if (($name === 'total') && ($snapshot['total'] === null)) {
                $amount = str_replace(',', '', trim($value));

                if (is_numeric($amount)) {
                    $snapshot['total'] = (int) round((float) $amount * 100);
                }
            } elseif (($name === 'payment_method') && in_array($type, array('radio', 'checkbox'), true)) {
                $choices = true;

                if (preg_match('/\schecked\b/i', $tag)) {
                    $snapshot['payment_method'] = $value;
                }
            } elseif (($name === 'payment_method') && ($type === 'hidden')) {
                if (($hidden_method === '') && (trim($value) !== '')) {
                    $hidden_method = $value;
                }
            } elseif (isset($wanted[$name]) && !in_array($type, array('radio', 'checkbox', 'hidden'), true) && (trim($value) !== '')) {
                $snapshot['billing'][$name] = $value;
            }
        }
    }

    if (preg_match('/<select\b[^>]*\sname\s*=\s*"billing_country"[^>]*>(.*?)<\/select>/is', $html, $select)
        && preg_match('/<option\b[^>]*\sselected\b[^>]*>/i', $select[1], $option)) {
        $code = $attribute($option[0], 'value');

        if (($code !== null) && (trim($code) !== '')) {
            $snapshot['billing']['billing_country'] = trim($code);
        }
    }

    if (!$choices && ($hidden_method !== '')) {
        $snapshot['payment_method'] = $hidden_method;
    }

    return $snapshot;
}

/**
 * The page's snapshot with what the checkout form holds now laid over it.
 *
 * The checkout's document link posts the form's billing fields and payment
 * method at the moment of the click (assets/js/pg_legal_documents.js), so
 * the document shows what the visitor has typed but not yet sent. Only the
 * billing fields and a known payment method are taken, each as one line of
 * plain text of bounded length. A field that was posted, empty included,
 * replaces the snapshot's and marks the result `typed`: an empty one is a
 * value the visitor cleared. The total stays the page's: the form's hidden
 * total can carry an instalment fee the documents do not count as part of it.
 *
 * Nothing here is stored; the values are for the one page they were posted to.
 *
 * @param array $seen    pg_legal_document_form_snapshot() for this cart, or array()
 * @param array $posted  the request's fields
 * @return array  total, billing, payment_method, typed
 */
function pg_legal_document_typed_snapshot(array $seen, array $posted)
{
    $seen += array('total' => null, 'billing' => array(), 'payment_method' => '');

    if (!is_array($seen['billing'])) {
        $seen['billing'] = array();
    }

    foreach (pg_legal_document_billing_fields() as $field) {
        if (!isset($posted[$field]) || !is_string($posted[$field])) {
            continue;
        }

        // One line of text, as the input holds it: no control characters,
        // and no longer than a field of the order could hold. A value that is
        // not UTF-8 is left out rather than cut into one that is.
        $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $posted[$field]);

        if ($value === null) {
            continue;
        }

        $seen['billing'][$field] = mb_substr(trim($value), 0, ($field === 'billing_country') ? 10 : 255, 'UTF-8');
        $seen['typed'] = true;
    }

    if (isset($posted['payment_method']) && is_string($posted['payment_method'])
        && isset(pg_legal_document_payment_methods()[$posted['payment_method']])) {
        $seen['payment_method'] = $posted['payment_method'];
    }

    return $seen;
}

/**
 * Does a posted form token belong to this session? The comparison
 * validate_token_field() makes, answered rather than enforced: the document
 * page falls back to the values it was drawn with instead of failing.
 *
 * @param mixed $session_token
 * @param mixed $posted_token
 * @return bool
 */
function pg_legal_document_token_matches($session_token, $posted_token)
{
    return is_string($session_token) && is_string($posted_token)
        && ($session_token !== '') && hash_equals($session_token, $posted_token);
}

/**
 * Whether a checkout box (legal_preinfo, legal_contract, legal_kvkk) was
 * ticked, from the value the form posted. A browser posts a checkbox only
 * when it is ticked, with the box's value: '1' for the boxes Pinegrap draws,
 * whatever value a designer gave a box bound to the field. '0' is the value
 * of no ticked box. The server's refusal and the acceptance kept with the
 * order both read this, so an order the check lets through is never kept as
 * not accepted.
 *
 * @param mixed $value  the liveform's single value of the field
 * @return bool
 */
function pg_legal_document_ticked($value)
{
    if (!is_scalar($value)) {
        return false;
    }

    $value = trim((string) $value);

    return ($value !== '') && ($value !== '0');
}

/**
 * The two acceptance checkboxes for a checkout form, each linking to its
 * document filled from the visitor's cart.
 *
 * @param array  $checked  field => value from the visitor's last submit
 * @param string $url      the document page's address, without the type
 * @return string
 */
function pg_legal_documents_checkboxes_html(array $checked, $url)
{
    $labels = array(
        'preinfo'  => lang('the Pre-Information Form'),
        'contract' => lang('the Distance Sales Contract'),
    );

    $rows = '';

    foreach ($labels as $type => $label) {
        $field = 'legal_' . $type;
        $link = '<a href="' . h($url . (strpos($url, '?') === false ? '?' : '&') . 'type=' . $type) . '" target="_blank" rel="noopener">' . h($label) . '</a>';
        $text = ($type === 'preinfo')
            ? lang(array('string' => 'I have read and approve {var:1}.', 'vars' => array($link)))
            : lang(array('string' => 'I have read and accept {var:1}.', 'vars' => array($link)));

        $rows .= '<div class="form-check pg-legal-document">'
            . '<input class="form-check-input software_input_checkbox" type="checkbox" name="' . $field . '" id="' . $field . '" value="1" required'
            . (((string) ($checked[$field] ?? '') === '1') ? ' checked' : '') . '>'
            . ' <label class="form-check-label" for="' . $field . '">' . $text . '</label>'
            . '</div>';
    }

    return '<div class="pg-legal-documents mb-3">' . $rows . '</div>';
}

/**
 * Put a block in front of a checkout form's purchase button (the tag named
 * submit_purchase_now). A page without that button is returned as it is.
 *
 * @param string $html
 * @param string $block
 * @return string
 */
function pg_legal_documents_insert_before_purchase($html, $block)
{
    return pg_legal_insert_before_tag($html, $block, 'name="submit_purchase_now"');
}

/**
 * The KVKK lines of a checkout: a sentence linking the store's notice page
 * and, when the store has written a consent sentence, a box the customer may
 * leave unticked (explicit consent is never a condition of the order).
 *
 * @param array  $checked      field => value from the visitor's last submit
 * @param string $notice_url   the notice page's address ('' for no link), unescaped
 * @param string $consent      the consent sentence ('' for no box), plain text
 * @return string  '' when there is neither
 */
function pg_legal_kvkk_html(array $checked, $notice_url, $consent)
{
    $notice_url = (string) $notice_url;
    $consent = trim((string) $consent);
    $rows = '';

    if ($notice_url !== '') {
        $link = '<a href="' . h($notice_url) . '" target="_blank" rel="noopener">' . h(lang('the Personal Data Notice')) . '</a>';
        $rows .= '<p class="pg-legal-kvkk-notice small mb-2">' . lang(array('string' => 'How your personal data is processed is explained in {var:1}.', 'vars' => array($link))) . '</p>';
    }

    if ($consent !== '') {
        $rows .= '<div class="form-check">'
            . '<input class="form-check-input software_input_checkbox" type="checkbox" name="legal_kvkk" id="legal_kvkk" value="1"'
            . (((string) ($checked['legal_kvkk'] ?? '') === '1') ? ' checked' : '') . '>'
            . ' <label class="form-check-label" for="legal_kvkk">' . nl2br(h($consent), false) . '</label>'
            . '</div>';
    }

    return ($rows !== '') ? '<div class="pg-legal-kvkk mb-3">' . $rows . '</div>' : '';
}

/**
 * Put a block in front of the tag that carries $needle (an attribute such as
 * name="submit_register"), the first one from byte $from on (else the first
 * on the page). A page without it is returned as it is.
 *
 * @param string $html
 * @param string $block
 * @param string $needle
 * @param int    $from
 * @return string
 */
function pg_legal_insert_before_tag($html, $block, $needle, $from = 0)
{
    $html = (string) $html;
    $at = strpos($html, (string) $needle, min((int) $from, strlen($html)));

    // Nothing after $from: the first one on the page.
    if (($at === false) && ($from > 0)) {
        $at = strpos($html, (string) $needle);
    }

    if ($at === false) {
        return $html;
    }

    $tag = strrpos(substr($html, 0, $at), '<');

    if ($tag === false) {
        return $html;
    }

    return substr($html, 0, $tag) . $block . substr($html, $tag);
}

/**
 * Give a sign-up form (the registration and membership entrance screens and
 * their designer widgets) the KVKK lines of pg_legal_kvkk_html(), in front of
 * its register button: the legacy screens' submit_register (their page also
 * holds a login form), else the first submit control after a mark of the
 * sign-up (a custom layout, whose login form comes first), else a widget's
 * first. A page that
 * already has the lines, or no such button, is returned as it is.
 *
 * @param string $html
 * @param array  $values    field => value from the visitor's last submit
 * @param string $notice_url
 * @param string $consent
 * @return string
 */
function pg_legal_kvkk_signup_html($html, array $values, $notice_url, $consent)
{
    $html = (string) $html;

    if (strpos($html, 'pg-legal-kvkk') !== false) {
        return $html;
    }

    $block = pg_legal_kvkk_html($values, $notice_url, $consent);

    if ($block === '') {
        return $html;
    }

    if (strpos($html, 'name="submit_register"') !== false) {
        return pg_legal_insert_before_tag($html, $block, 'name="submit_register"');
    }

    // A custom layout's buttons carry no name, and its login form comes
    // first: the register button is the first one after something a login
    // form never has. The password copy is not there where the password is
    // chosen after a mailed link: then the sign-up form itself, or the
    // member number of a membership's.
    $copy = false;

    foreach (array('name="password_verify"', 'id="register-form"', 'name="member_id"') as $mark) {
        $copy = ($copy === false) ? strpos($html, $mark) : $copy;
    }

    return pg_legal_insert_before_tag($html, $block, 'type="submit"', ($copy === false) ? 0 : $copy);
}

/**
 * pg_legal_kvkk_signup_html() with the store's settings.
 *
 * @param string $html
 * @param array  $values  pg_legal_documents_form_values() of the sign-up
 *                        liveform (register, membership_entrance), taken
 *                        before the screen is drawn: drawing it may drop the
 *                        form from the session
 * @return string
 */
function pg_legal_kvkk_signup_inject($html, array $values)
{
    $kvkk = pg_legal_kvkk_settings();

    if (($kvkk['url'] === '') && ($kvkk['consent'] === '')) {
        return (string) $html;
    }

    return pg_legal_kvkk_signup_html($html, $values, $kvkk['url'], $kvkk['consent']);
}

/**
 * Whether a sign-up post gave the explicit KVKK consent: the store asks for
 * it and the visitor ticked the box.
 *
 * @param mixed  $posted   the posted legal_kvkk
 * @param string $consent  the consent sentence ('' when none is asked)
 * @return bool
 */
function pg_legal_kvkk_consent_given($posted, $consent)
{
    return (trim((string) $consent) !== '') && is_scalar($posted) && ((string) $posted === '1');
}

/**
 * The KVKK copy kept with an order: which notice page the checkout linked
 * and the consent sentence as the customer read it. Whether consent was
 * given is the row's accepted_at.
 *
 * @param string $notice_url  the notice page's full address ('' for none), unescaped
 * @param string $consent     the consent sentence ('' for none)
 * @return string  '' when the checkout showed neither
 */
function pg_legal_kvkk_copy_html($notice_url, $consent)
{
    $notice_url = (string) $notice_url;
    $consent = trim((string) $consent);

    if (($notice_url === '') && ($consent === '')) {
        return '';
    }

    $html = '<h2>' . h(lang('Personal Data Notice')) . '</h2>';

    if ($notice_url !== '') {
        $html .= '<p>' . lang(array('string' => 'The checkout linked the notice at {var:1}.', 'vars' => array('<a href="' . h($notice_url) . '">' . h($notice_url) . '</a>'))) . '</p>';
    }

    if ($consent !== '') {
        $html .= '<h3>' . h(lang('Explicit consent')) . '</h3><p>' . nl2br(h($consent), false) . '</p>';
    }

    return $html;
}

/**
 * The config_text row of the KVKK notice's own switch: '1' on, '0' off.
 *
 * @return string
 */
function pg_legal_kvkk_switch_name()
{
    return 'ecommerce_kvkk_enabled';
}

/**
 * Whether the KVKK notice is shown, from its stored switch. A site that has
 * not stored it yet (the update step writes it from the checkout documents'
 * switch) follows the checkout documents' switch, as it did before the
 * switch existed. Pure.
 *
 * @param string $stored        the config_text value ('' when no row)
 * @param bool   $documents_on  pg_legal_documents_enabled()
 * @return bool
 */
function pg_legal_kvkk_switch_on($stored, $documents_on)
{
    $stored = (string) $stored;

    if (($stored === '1') || ($stored === '0')) {
        return $stored === '1';
    }

    return (bool) $documents_on;
}

/**
 * Whether the KVKK notice page and the consent sentence are shown at
 * checkout and on the sign-up forms; on and off apart from the checkout
 * documents.
 *
 * @return bool
 */
function pg_legal_kvkk_enabled()
{
    return pg_schema_has('order_documents')
        && pg_legal_kvkk_switch_on(pg_config_text(pg_legal_kvkk_switch_name()), pg_legal_documents_enabled());
}

/**
 * The store's KVKK settings while the KVKK notice is switched on: the notice
 * page's address (relative and full) and the consent sentence. A page that
 * no longer exists gives no link.
 *
 * @return array  url, full_url, consent; all '' when off or not set
 */
function pg_legal_kvkk_settings()
{
    $settings = array('url' => '', 'full_url' => '', 'consent' => '');

    if (!pg_legal_kvkk_enabled()) {
        return $settings;
    }

    $page_id = defined('ECOMMERCE_KVKK_PAGE_ID') ? (int) ECOMMERCE_KVKK_PAGE_ID : 0;
    $page_name = ($page_id > 0) ? (string) get_page_name($page_id) : '';

    if ($page_name !== '') {
        $settings['url'] = PATH . encode_url_path($page_name);
        // full_url is written into the order's kept documents, so it names
        // the configured host, not the Host header of the checkout request.
        $settings['full_url'] = URL_SCHEME . HOSTNAME_SETTING . $settings['url'];
    }

    $settings['consent'] = trim(pg_config_text('ecommerce_kvkk_consent_text'));

    return $settings;
}

/**
 * The built-in template for a type in a language: the language's own file
 * when one ships, the English one otherwise.
 *
 * @param string $type      preinfo or contract
 * @param string $language  e.g. tr, en
 * @return string  '' for an unknown type
 */
function pg_legal_document_default_template($type, $language)
{
    if (!isset(pg_legal_document_types()[$type])) {
        return '';
    }

    $language = preg_replace('/[^a-z]/', '', strtolower((string) $language));
    $folder = PG_FUNCTIONS_DIR . '/includes/legal_documents/';

    foreach (array($language, 'en') as $code) {
        if (($code !== '') && is_file($folder . $type . '.' . $code . '.html')) {
            return (string) file_get_contents($folder . $type . '.' . $code . '.html');
        }
    }

    return '';
}

/**
 * A template as Settings posted it, as it is stored: '' for the built-in one,
 * so a later improvement to it reaches a store that never changed it and it
 * goes on following the language. Built-in is the text of the language the
 * form was drawn in, too: the panel's language may have changed while the
 * form was open. Another language's built-in text was put there by hand and
 * is kept.
 *
 * @param string $type     preinfo or contract
 * @param string $posted   browsers post line breaks as CRLF
 * @param string $drawn    the language the form was drawn in, '' when unknown
 * @param string $language the language of the request that saves
 * @return string
 */
function pg_legal_document_template_posted($type, $posted, $drawn, $language)
{
    $clean = function ($text) {
        return trim(str_replace("\r\n", "\n", (string) $text));
    };
    $value = $clean($posted);

    $built_in = function ($code) use ($clean, $type) {
        return $clean(pg_legal_document_default_template($type, $code));
    };

    return pg_built_in_text_posted($value, '', $drawn, $built_in, $language);
}

/**
 * The config_text row that holds the field the Legal documents card has
 * announced and will not announce again.
 *
 * @return string
 */
function pg_legal_document_field_seen_name()
{
    return 'ecommerce_legal_field_seen';
}

/**
 * The document types whose own text lacks ^^preorder_delivery^^, which the
 * built-in texts have: the card says it once to a shop with a text of its
 * own. Pure.
 *
 * @param array  $stored  type => the stored template, '' for the built-in one
 * @param string $seen    the row's value
 * @return string[]  types; empty when there is nothing to say
 */
function pg_legal_document_field_news(array $stored, $seen)
{
    if ((string) $seen === 'preorder_delivery') {
        return array();
    }

    return array_keys(array_filter($stored, function ($template) {
        return (trim((string) $template) !== '') && (strpos((string) $template, '^^preorder_delivery^^') === false);
    }));
}

/**
 * pg_legal_document_field_news() of this shop, from its stored templates.
 * Nothing where the answer could not be kept (no config_text table).
 *
 * @return string[]
 */
function pg_legal_document_field_news_now()
{
    if (!pg_schema_has('config', 'ecommerce_preinfo_template') || !pg_schema_has('config_text')) {
        return array();
    }

    $stored = db_item("SELECT ecommerce_preinfo_template AS preinfo, ecommerce_contract_template AS contract FROM config LIMIT 1");

    return pg_legal_document_field_news(is_array($stored) ? $stored : array(), pg_config_text(pg_legal_document_field_seen_name()));
}

/**
 * The note of the Legal documents card about the new field, with the button
 * that closes it for good; '' when there is nothing to say.
 *
 * @param string[] $types  pg_legal_document_field_news()
 * @return string HTML
 */
function pg_legal_document_field_note_html(array $types)
{
    if (!$types) {
        return '';
    }

    $names = implode(', ', array_intersect_key(pg_legal_document_types(), array_flip($types)));
    // The field stays in one piece where the line wraps, as it is copied.
    $say = function ($text) {
        return preg_replace('/(?:\[\[ )?\^\^preorder_delivery\^\^(?:\]\])?/', '<code class="text-nowrap">$0</code>', h($text));
    };

    return '
                    <div class="col-12" id="legal_field_note">
                        <div class="alert theme-info d-flex gap-3 align-items-start mb-0 small">
                            <i class="bi bi-info-circle" aria-hidden="true"></i>
                            <div class="text-break">
                                <p class="mb-2">' . $say(lang('The built-in templates have a new field, ^^preorder_delivery^^. It names the products sold as a pre-order and the day each is delivered from.')) . '</p>
                                <p class="mb-4">' . $say(lang(array('string' => 'Your own text was not changed: {var:1}. You can place [[ ^^preorder_delivery^^]] in its paragraph on delivery; it prints nothing for an order without a pre-order.', 'vars' => array($names)))) . '</p>
                                <button type="submit" name="legal_field_seen" value="1" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Got it')) . '</button>
                            </div>
                        </div>
                    </div>';
}

/**
 * Whether checkout documents are switched on and the schema has their place.
 *
 * @return bool
 */
function pg_legal_documents_enabled()
{
    return defined('ECOMMERCE_LEGAL_DOCUMENTS')
        && (ECOMMERCE_LEGAL_DOCUMENTS === true)
        && pg_schema_has('order_documents');
}

/**
 * Whether a new site begins with the checkout documents switched on. Turkish
 * distance-selling rules require both documents of a seller in Türkiye, so a
 * site there starts with them, whatever its language; its template columns
 * stay empty and read the built-in templates. Any other country, and a
 * restored backup (no country), starts off, as an upgrade does.
 *
 * @param string $country  the new site's two-letter country code, '' for a backup
 * @return bool
 */
function pg_legal_documents_on_for_new_site($country)
{
    return strtoupper(trim((string) $country)) === 'TR';
}

/**
 * The stored template for a type, or the built-in one when none is stored.
 *
 * @param string $type
 * @return string
 */
function pg_legal_document_template($type)
{
    $columns = array('preinfo' => 'ecommerce_preinfo_template', 'contract' => 'ecommerce_contract_template');

    if (!isset($columns[$type])) {
        return '';
    }

    $stored = pg_schema_has('config', $columns[$type])
        ? (string) db_value("SELECT " . $columns[$type] . " FROM config LIMIT 1")
        : '';

    return (trim($stored) !== '') ? $stored : pg_legal_document_default_template($type, lang(array('info' => true)));
}

/**
 * The seller block, from the organization and ERP settings.
 *
 * @return array
 */
function pg_legal_document_seller()
{
    $constant = function ($name) {
        return defined($name) ? trim((string) constant($name)) : '';
    };

    $email = $constant('ECOMMERCE_EMAIL_ADDRESS');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/organization_address.php');

    return array(
        'name'       => $constant('ORGANIZATION_NAME'),
        'address'    => implode("\n", pg_organization_address_lines((array) pg_organization_address(), $constant('ORGANIZATION_COUNTRY'), 'plain')),
        'email'      => ($email !== '') ? $email : $constant('EMAIL_ADDRESS'),
        'tax_office' => $constant('ERP_SELLER_TAX_OFFICE'),
        'tax_number' => $constant('ERP_SELLER_VKN'),
        'website'    => $constant('ERP_WEB_ADDRESS'),
    );
}

/**
 * The payment methods an order can carry (orders.payment_method), with the
 * name a customer reads.
 *
 * @return array  stored value => label
 */
function pg_legal_document_payment_methods()
{
    $methods = array(
        'Credit/Debit Card'       => lang('Credit/Debit Card'),
        'PayPal Express Checkout' => lang('PayPal Express Checkout'),
        'Offline Payment'         => lang('Offline Payment'),
        'Pay With Iyzico'         => lang('Pay with iyzico'),
    );

    // Each redirect driver's method, under the name the service writes.
    foreach (array_keys(pg_payment_driver_methods()) as $method) {
        $methods[$method] = pg_payment_method_label($method);
    }

    return $methods;
}

/**
 * The customer-facing name of a stored payment method.
 *
 * @param string $payment_method  an orders.payment_method value
 * @return string
 */
function pg_legal_document_payment_label($payment_method)
{
    if (($payment_method === 'Offline Payment') && !empty($_SESSION['ecommerce']['offline_payment_label'])) {
        return (string) $_SESSION['ecommerce']['offline_payment_label'];
    }

    $labels = pg_legal_document_payment_methods();

    return isset($labels[$payment_method]) ? $labels[$payment_method] : (string) $payment_method;
}

/**
 * Fill every document type for an order from its stored rows.
 *
 * Amounts are shown in the visitor's currency, as the checkout showed them;
 * an order or cart kept in a market's currency prints them in that currency
 * (pg_order_display_begin()).
 * A placed order is read as stored. A cart (status incomplete) carries no
 * totals on its row yet, so its amounts come from its item and recipient
 * rows and from what the checkout page showed ($seen, see
 * pg_legal_document_cart_order()).
 *
 * @param int   $order_id
 * @param array $seen  the checkout page's snapshot for this cart
 * @return array  type => html; empty when the order is not found
 */
function pg_legal_documents_for_order($order_id, array $seen = array())
{
    $order_id = (int) $order_id;

    $order = db_item(
        "SELECT
            orders.status,
            orders.order_number,
            orders.billing_first_name,
            orders.billing_last_name,
            orders.billing_company,
            orders.billing_address_1,
            orders.billing_address_2,
            orders.billing_city,
            orders.billing_state,
            orders.billing_zip_code,
            orders.billing_country,
            orders.billing_phone_number,
            orders.billing_email_address,
            orders.subtotal,
            orders.discount,
            orders.gift_card_discount,
            orders.tax,
            orders.shipping,
            orders.surcharge,
            orders.installment_charges,
            orders.total,
            orders.payment_method
        FROM orders
        WHERE orders.id = '" . $order_id . "'"
    );

    if (!$order) {
        return array();
    }

    $lines = array();
    // A cart's totals count the lines the order charges when it is placed, as
    // the checkout's do (submit_order.php); a placed order's are stored.
    $clearcommerce = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && ECOMMERCE_CREDIT_DEBIT_CARD
        && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');
    $today = date('Y-m-d');

    // A line saved for later is no part of the order.
    $items = (array) db_items(
        "SELECT
            order_items.id,
            order_items.product_name,
            " . pg_order_line_title_sql() . " AS short_description,
            order_items.quantity,
            order_items.price,
            order_items.tax_total,
            order_items.recurring_start_date,
            order_items.product_id,
            order_items.calendar_event_id,
            order_items.recurrence_number,
            products.recurring,
            products.selection_type,
            products.start" . (pg_schema_has('order_items', 'tax_rate') ? ",
            order_items.tax_rate" : "") . "
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . $order_id . "'" . pg_order_item_active_sql() . "
        ORDER BY order_items.id"
    );

    // The buyer agrees to the day of a pre-order. The documents are
    // made before the order's lines take stock, so its product still says it.
    $preorders = pg_preorder_labels(array_column($items, 'product_id'), false);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/checkout_reserved_events.php');

    foreach ($items as $item) {
        $quantity = (int) $item['quantity'];
        $lines[(int) $item['id']] = array(
            'name'       => pg_legal_document_item_name($item['short_description'], $item['product_name'])
                . pg_preorder_list_text($preorders[(int) $item['product_id']] ?? ''),
            // Two dates of one event read the same without it.
            'event'      => ((int) $item['calendar_event_id'] > 0)
                ? pg_reserved_event_text(pg_calendar_event_reserved((int) $item['calendar_event_id'], (int) $item['recurrence_number'])) : '',
            'quantity'   => $quantity,
            'unit_price' => (int) round($item['price']),
            'line_total' => (int) round($item['price'] * $quantity),
            'tax'        => (int) round((float) $item['tax_total']),
            'rate'       => $item['tax_rate'] ?? null,
            'charged'    => pg_order_line_charged_today($item['recurring'], $item['recurring_start_date'], $item['start'], $today, $clearcommerce),
            'donation'   => ($item['selection_type'] === 'donation'),
            'title'      => pg_legal_document_item_name($item['short_description'], $item['product_name']),
            'product_id' => (int) $item['product_id'],
        );
    }

    // What each subscription charges after this order, how much and how often.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/renewal_words.php');

    foreach (pg_renewal_order_lines($order_id) as $renewal) {
        if (isset($lines[(int) $renewal['item']])) {
            $lines[(int) $renewal['item']]['repeat'] = $renewal['words'];
        }
    }

    // The same day apart from the note, for ^^preorder_delivery^^.
    $preorder_days = $preorders ? pg_preorder_days_text(array_column($lines, 'product_id')) : array();

    foreach ($lines as $line_id => $line) {
        $lines[$line_id]['preorder_day'] = $preorder_days[$line['product_id']]['day'] ?? '';
        $lines[$line_id]['preorder_ships'] = $preorder_days[$line['product_id']]['ships'] ?? null;
    }

    $ship_tos = array();
    $shipping_costs = pg_order_shipping_costs($order_id);

    foreach ((array) db_items(
        "SELECT
            ship_tos.id,
            ship_tos.first_name,
            ship_tos.last_name,
            ship_tos.company,
            ship_tos.address_1,
            ship_tos.address_2,
            ship_tos.city,
            ship_tos.state,
            ship_tos.zip_code,
            ship_tos.country,
            ship_tos.arrival_date," . (pg_ship_to_district_ready() ? "
            ship_tos.district," : "") . "
            ship_tos.shipping_cost,
            shipping_methods.name AS shipping_method_name
        FROM ship_tos
        LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id
        WHERE ship_tos.order_id = '" . $order_id . "'
        ORDER BY ship_tos.id"
    ) as $ship_to) {
        $arrival = (string) $ship_to['arrival_date'];

        $ship_tos[] = array(
            // The person with the company beside them, in the address.
            'name'         => '',
            'address'      => implode("\n", pg_address_lines(array(
                'name' => pg_person_name($ship_to['first_name'], $ship_to['last_name'], $ship_to['country'])
                    . (($ship_to['company'] !== '') ? ' (' . $ship_to['company'] . ')' : ''),
                'company' => '',
                // The country in the site's language, as the order summary names it.
                'country_label' => pg_geo_country_label_site($ship_to['country']),
            ) + $ship_to)),
            // In the site's language, as the order summary names it.
            'method'       => pg_tr_data_text((string) $ship_to['shipping_method_name']),
            'arrival_date' => (($arrival !== '') && ($arrival !== '0000-00-00')) ? prepare_form_data_for_output($arrival, 'date', false) : '',
            'cost'         => $shipping_costs[(int) $ship_to['id']]['cost'],
        );
    }

    if ($order['status'] === 'incomplete') {
        if (!array_key_exists('settle_rates', $seen)) {
            $seen['settle_rates'] = pg_order_charges_settle_rates();
        }

        $seen['step'] = pg_order_money_step($order_id);
        $seen['include'] = pg_order_include_tax($order_id);
        $lines = pg_order_shipping_apart($order_id, array_filter($lines, function ($line) {
            return $line['charged'];
        })) + $lines;
        ksort($lines);
        $order = pg_legal_document_cart_order($order, $lines, $ship_tos, $seen);

        // The checkout posts a country code; the documents name the country
        // below. A country the visitor took off the form (typed, empty) is none.
        $seen_country = trim((string) ($seen['billing']['billing_country'] ?? ''));

        if ($seen_country !== '') {
            $order['billing_country'] = $seen_country;
        } elseif (!empty($seen['typed']) && is_array($seen['billing'] ?? null) && array_key_exists('billing_country', $seen['billing'])) {
            $order['billing_country'] = '';
        }
    }

    // The country in the site's language, as the order summary names it: a
    // stored code or English name becomes 'Türkiye' on a Turkish site.
    $billing_country = trim((string) ($order['billing_country'] ?? ''));
    $order['billing_country_code'] = $billing_country;
    $order['billing_country'] = ($billing_country !== '') ? pg_geo_country_label_site($billing_country) : '';

    // An order or a cart kept in a market's currency holds its amounts in
    // that currency: printed as they are, as its receipt and the checkout
    // print them, not converted by the visitor's rate once more.
    $display = function_exists('pg_order_display_begin') ? pg_order_display_begin($order_id) : null;

    // The plain-text price keeps a symbol stored as an entity (&#8378;); the
    // renderer escapes every value, so the entity becomes the character here.
    $money = function ($minor) {
        return html_entity_decode(prepare_price_for_output($minor, false, '', 'plain_text'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };

    $values = pg_legal_document_values(
        $order,
        $lines,
        $ship_tos,
        pg_legal_document_seller(),
        array(
            'payment_method' => pg_legal_document_payment_label((string) $order['payment_method']),
            'today'          => prepare_form_data_for_output(date('Y-m-d'), 'date', false),
        ),
        $money
    );

    if (function_exists('pg_order_display_end')) {
        pg_order_display_end($display);
    }

    $documents = array();

    foreach (array_keys(pg_legal_document_types()) as $type) {
        $documents[$type] = pg_legal_document_render(pg_legal_document_template($type), $values['text'], $values['html']);
    }

    return $documents;
}

/**
 * Who ticks the documents' boxes in this request: 'panel' while staff act as
 * the customer, else 'checkout', the buyer.
 *
 * @return string
 */
function pg_legal_acceptance_source()
{
    return pg_consent_answer_origin('checkout', $_SESSION['software'] ?? null)['source'];
}

/**
 * Keep the filled documents with a placed order.
 *
 * Runs once the order row has its number. Every type is stored, accepted or
 * not, so the order shows what was in front of the customer; accepted_at is
 * set only for the types the customer ticked. A second call for the same
 * order stores nothing (the copy is the one from the moment of the order).
 * The KVKK copy (pg_legal_kvkk_copy_html()) is kept beside them, or alone
 * while the documents are off, when the KVKK notice is on and the store
 * links a notice page or asks for explicit consent; it counts as accepted
 * only when the consent box was there and ticked.
 * Each stored and accepted type also writes a granted contract row to the
 * consent log (pg_legal_documents_consent_events()).
 *
 * A payment service's message that completes the order after the visitor
 * left passes the address, browser and time the visitor accepted them with
 * (orders.legal_acceptance); the visitor's own request leaves them null and
 * its own are used. The time is accepted_at and the consent rows' time;
 * created_at stays the moment the copy is kept.
 *
 * Staff who act as the customer (an order taken on the phone) are named as
 * the ones who accepted: order_documents.source and the consent rows say
 * 'panel', without an address and a browser (pg_consent_answer_origin()).
 *
 * @param int         $order_id
 * @param string[]    $accepted_types  types accepted
 * @param string|null $ip              the visitor's address (null: this request's)
 * @param string|null $agent           the visitor's browser (null: this request's)
 * @param int|null    $at              when the visitor accepted (null: now)
 * @param string      $source          with $ip: 'panel' when staff acting as the
 *                                     customer accepted (else this request says)
 * @return int  number of documents stored
 */
function pg_legal_documents_store($order_id, array $accepted_types, $ip = null, $agent = null, $at = null, $source = 'checkout')
{
    $order_id = (int) $order_id;

    $documents_on = pg_legal_documents_enabled();

    if (($order_id <= 0) || (!$documents_on && !pg_legal_kvkk_enabled())) {
        return 0;
    }

    if (db_value("SELECT COUNT(*) FROM order_documents WHERE order_id = '" . $order_id . "' AND type IN ('preinfo', 'contract', 'kvkk')")) {
        return 0;
    }

    $now = time();
    $accepted_at = ($at !== null) ? (int) $at : $now;

    // Who ticked the boxes: the buyer, or staff acting as the buyer. A payment
    // service's message hands over an acceptance given in another request with
    // its source, as this request's session says nothing about it.
    $origin = ($ip === null) ? pg_consent_answer_origin('checkout', $_SESSION['software'] ?? null)
        : (($source === 'panel') ? array('source' => 'panel', 'ip' => '', 'user_agent' => '') : array('source' => 'checkout'));
    $ip = $origin['ip'] ?? $ip;
    $agent = $origin['user_agent'] ?? $agent;

    // The visitor's address as the firewall resolves it: behind a CDN or a
    // trusted proxy REMOTE_ADDR is the proxy, the same for every customer.
    if ($ip === null) {
        $ip = function_exists('waf_client_ip') ? waf_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '');
    }

    if ($agent === null) {
        $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    }

    $ip = substr((string) $ip, 0, 45);
    $agent = mb_substr((string) $agent, 0, 255);
    $stored = array();

    // With the checkout documents off, the KVKK copy is kept alone.
    $documents = $documents_on ? pg_legal_documents_for_order($order_id) : array();
    $kvkk = pg_legal_kvkk_settings();

    // Explicit consent is accepted only where the checkout asked for it.
    if ($kvkk['consent'] === '') {
        $accepted_types = array_values(array_diff($accepted_types, array('kvkk')));
    }

    if ($documents || (!$documents_on && db_value("SELECT 1 FROM orders WHERE id = '" . $order_id . "'"))) {
        $documents['kvkk'] = pg_legal_kvkk_copy_html($kvkk['full_url'], $kvkk['consent']);
    }

    // The column comes with 11.0.433: until the update has run the documents
    // are kept without it.
    $source_ready = pg_schema_has('order_documents', 'source');
    $source = ($origin['source'] === 'panel') ? 'panel' : '';

    foreach ($documents as $type => $html) {
        if (trim($html) === '') {
            continue;
        }

        $accepted = in_array($type, $accepted_types, true) ? "'" . $accepted_at . "'" : 'NULL';

        if (db(
            "INSERT INTO order_documents (order_id, type, html, accepted_at, ip, user_agent, " . ($source_ready ? 'source, ' : '') . "created_at)
            VALUES ('" . $order_id . "', '" . e($type) . "', '" . e($html) . "', " . $accepted . ", '" . e($ip) . "', '" . e($agent) . "', " . ($source_ready ? "'" . $source . "', " : '') . "'" . $now . "')"
        ) !== false) {
            $stored[] = (string) $type;
        }
    }

    // Each accepted document is also a consent the buyer gave, kept in the
    // consent log as proof that outlives the order's personal fields.
    if ($stored && function_exists('pg_consent_log_record')) {
        $order = db_item("SELECT billing_email_address, user_id, contact_id FROM orders WHERE id = '" . $order_id . "'");

        foreach (pg_legal_documents_consent_events(is_array($order) ? $order : array(), $stored, $accepted_types, $ip, $agent, $accepted_at, $origin['source']) as $event) {
            pg_consent_log_record($event);
        }
    }

    return count($stored);
}

/**
 * The consent rows an order's stored documents give: one granted row on the
 * contract channel per type that was both stored and accepted, for the
 * order's buyer, with the ip, user agent and time the document was kept with.
 *
 * @param array    $order           orders row: billing_email_address, user_id, contact_id
 * @param string[] $stored_types    types written to order_documents
 * @param string[] $accepted_types  types the customer accepted
 * @param string   $ip
 * @param string   $agent
 * @param int      $now             the documents' accepted_at
 * @param string   $source          who accepted: checkout (the buyer) or panel (staff)
 * @return array[]  events for pg_consent_log_record()
 */
function pg_legal_documents_consent_events(array $order, array $stored_types, array $accepted_types, $ip, $agent, $now, $source = 'checkout')
{
    $events = array();

    foreach ($stored_types as $type) {
        if (!in_array($type, $accepted_types, true)) {
            continue;
        }

        $events[] = array(
            'channel'    => 'contract',
            'purpose'    => (string) $type,
            'status'     => 'granted',
            'source'     => (string) $source,
            'email'      => (string) ($order['billing_email_address'] ?? ''),
            'user_id'    => (int) ($order['user_id'] ?? 0),
            'contact_id' => (int) ($order['contact_id'] ?? 0),
            'ip'         => (string) $ip,
            'user_agent' => (string) $agent,
            'created_at' => (int) $now,
        );
    }

    return $events;
}

/**
 * A liveform's values as the visitor last submitted them.
 *
 * Read before a checkout renderer runs: the designer's checkout drops the
 * form from the session while it draws its messages.
 *
 * @param string $form  liveform name (express_order, order_preview)
 * @return array  field => value
 */
function pg_legal_documents_form_values($form)
{
    $values = array();

    foreach ((array) ($_SESSION['software']['liveforms'][(string) $form][0] ?? array()) as $field => $data) {
        if (is_array($data) && isset($data['value']) && is_scalar($data['value'])) {
            $values[$field] = (string) $data['value'];
        }
    }

    return $values;
}

/**
 * The address of the page that shows a document filled from the cart.
 *
 * @return string
 */
function pg_legal_document_page_url()
{
    // Unescaped: pg_legal_documents_checkboxes_html() escapes the link once.
    return PATH . SOFTWARE_DIRECTORY . '/legal_document.php';
}

/**
 * The address of the cart's document of $type on the checkout being drawn,
 * in the language that checkout is served in.
 *
 * The document page is a script of its own, not a routed page, so it learns
 * the language only from pg_lang (init.php), as a form posted from a page in
 * another language does. Without it a visitor on /en/... read the document in
 * the source language, while the copy kept with the order at submit (whose
 * form carries pg_lang) was the target language's: two different texts.
 *
 * @param string      $type      a key of pg_legal_document_types(); '' for the
 *                               address the checkboxes add their type to
 * @param string|null $language  pg_lang value, '' for none; null for the
 *                               language the current page is drawn in
 * @param string|null $page_url  the document page's address; null for the site's
 * @return string  unescaped
 */
function pg_legal_document_cart_url($type = '', $language = null, $page_url = null)
{
    if ($page_url === null) {
        $page_url = pg_legal_document_page_url();
    }

    if ($language === null) {
        $language = (function_exists('pg_tr_active') && pg_tr_active()) ? pg_tr_language() : '';
    }

    $query = array();

    if ((string) $type !== '') {
        $query[] = 'type=' . rawurlencode((string) $type);
    }

    if ((string) $language !== '') {
        $query[] = 'pg_lang=' . rawurlencode((string) $language);
    }

    return $page_url . ($query ? '?' . implode('&', $query) : '');
}

/**
 * Give a rendered checkout page its acceptance checkboxes.
 *
 * Every checkout (the designer's express order, the classic express order
 * and the classic order preview) passes its output through here. The page's
 * total and billing values are kept for the document page the checkboxes
 * link to, so the documents show what the visitor is looking at. A page that
 * already carries the fields (a designer tree that binds them) gets none
 * added; a page without a purchase button needs none. The KVKK lines
 * (pg_legal_kvkk_html()) follow the same rule on their own, under their own
 * switch (pg_legal_kvkk_enabled()). Either way a page with
 * the documents gets the script that makes their links post what the visitor
 * has typed since the page was drawn.
 *
 * @param string $html
 * @param array  $values  pg_legal_documents_form_values() taken before rendering
 * @return string
 */
function pg_legal_documents_inject($html, array $values = array())
{
    $html = (string) $html;

    $documents_on = pg_legal_documents_enabled();

    if ((strpos($html, 'name="submit_purchase_now"') === false) || (!$documents_on && !pg_legal_kvkk_enabled())) {
        return $html;
    }

    $block = '';

    if ($documents_on) {
        $_SESSION['ecommerce']['legal_documents_seen'] = array('order_id' => (int) ($_SESSION['ecommerce']['order_id'] ?? 0)) + pg_legal_document_form_snapshot($html);

        if (strpos($html, 'name="legal_preinfo"') === false) {
            $block = pg_legal_documents_checkboxes_html($values, pg_legal_document_cart_url());
        }
    }

    if (strpos($html, 'pg-legal-kvkk') === false) {
        $kvkk = pg_legal_kvkk_settings();
        $block .= pg_legal_kvkk_html($values, $kvkk['url'], $kvkk['consent']);
    }

    return (($block !== '') ? pg_legal_documents_insert_before_purchase($html, $block) : $html) . ($documents_on ? pg_legal_documents_script() : '');
}

/**
 * Whether a rendered checkout page carries the terms and conditions checkbox:
 * a field named exactly "terms" (the classic pages, the order preview
 * widget) or "agree_terms" (the designer's express order widget). Pure.
 *
 * @param string $html
 * @return bool
 */
function pg_checkout_terms_drawn($html)
{
    return (bool) preg_match('/<input\b[^>]*\sname\s*=\s*(["\']?)(?:agree_)?terms\1(?=[\s\/>])/i', (string) $html);
}

/**
 * Whether a posted order agreed to the terms: either box ticked, the
 * classic "terms" or the designer express order's "agree_terms", so an
 * order is not refused for the box its page does not draw. Pure.
 *
 * @param mixed $terms       the posted "terms"
 * @param mixed $agree_terms the posted "agree_terms"
 * @return bool
 */
function pg_checkout_terms_agreed($terms, $agree_terms)
{
    foreach (array($terms, $agree_terms) as $value) {
        if (is_scalar($value) && trim((string) $value) !== '') {
            return true;
        }
    }

    return false;
}

/**
 * Keep, for the checkout page just drawn, whether it carried the terms
 * checkbox. A layout may leave the control out although the page has a terms
 * page; submit_order.php then does not ask for it (pg_checkout_terms_required()).
 * The record lives in the session, so a visitor cannot change it by posting.
 * Only a draw with a purchase button counts: an empty cart says nothing about
 * the form the visitor posts.
 *
 * @param int    $page_id  the express order or order preview page
 * @param string $html     its rendered output
 */
function pg_checkout_terms_note($page_id, $html)
{
    $page_id = (int) $page_id;
    $html = (string) $html;

    if (($page_id <= 0) || (strpos($html, 'name="submit_purchase_now"') === false)) {
        return;
    }

    $_SESSION['ecommerce']['terms_drawn'][$page_id] = pg_checkout_terms_drawn($html);
}

/**
 * Whether an order posted from a checkout page must carry the ticked terms
 * checkbox: the page has a terms page and was not last drawn without the
 * control. Nothing recorded (an old session, a post that no draw preceded)
 * asks for it, as before. Pure.
 *
 * @param string     $terms_page_name  the checkout page's terms page, '' for none
 * @param int|string $page_id          the posted checkout page id
 * @param mixed      $ecommerce        $_SESSION['ecommerce']
 * @return bool
 */
function pg_checkout_terms_required($terms_page_name, $page_id, $ecommerce)
{
    if ((string) $terms_page_name === '') {
        return false;
    }

    $drawn = is_array($ecommerce) ? ($ecommerce['terms_drawn'] ?? null) : null;
    $page_id = (int) $page_id;

    if (!is_array($drawn) || !array_key_exists($page_id, $drawn)) {
        return true;
    }

    return $drawn[$page_id] !== false;
}

/**
 * The script tag of assets/js/pg_legal_documents.js, stamped with the file's
 * time: a click on a document link posts the checkout form's billing fields
 * and payment method to the document page, so the document is filled with
 * what the form holds at that moment. Without the script, or opened in a new
 * tab by a modified click, the link stays a plain GET.
 *
 * @param string|null $base  the software directory's address; null for the site's
 * @return string
 */
function pg_legal_documents_script($base = null)
{
    $file = '/assets/js/pg_legal_documents.js';

    if ($base === null) {
        $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY;
    }

    return '<script src="' . h($base . $file . '?v=' . (int) @filemtime(PG_FUNCTIONS_DIR . $file)) . '" defer></script>';
}

/**
 * The documents for the visitor's current cart, as the checkout shows them.
 *
 * @param array $posted  the fields the checkout's document link posted (see
 *                       pg_legal_document_typed_snapshot()); empty for the
 *                       values the page was drawn with
 * @return array  type => html; empty without a cart
 */
function pg_legal_documents_for_cart(array $posted = array())
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if ($order_id <= 0) {
        return array();
    }

    $seen = (array) ($_SESSION['ecommerce']['legal_documents_seen'] ?? array());

    if ((int) ($seen['order_id'] ?? 0) !== $order_id) {
        $seen = array();
    }

    if (!empty($posted)) {
        $seen = pg_legal_document_typed_snapshot($seen, $posted);
    }

    // The cart's order discount as the checkout last worked it out; the
    // documents split it from the tax the way the checkout does.
    $seen['order_discount'] = (int) round((float) ($_SESSION['ecommerce']['order_discount'] ?? 0));

    return pg_legal_documents_for_order($order_id, $seen);
}


/**
 * A document as a page of its own: the shape the cart document page, a
 * stored copy and an e-mail attachment share.
 *
 * @param string $title     escaped here
 * @param string $body      the document's markup
 * @param string $language  html lang code
 * @param string $note      plain text shown under the document ('' for none)
 * @return string
 */
function pg_legal_document_page_html($title, $body, $language, $note = '')
{
    return '<!DOCTYPE html>
<html lang="' . h((string) $language) . '"' . pg_tr_dir_attr($language) . '>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>' . h((string) $title) . '</title>
<style>
body { margin: 0; padding: 1.5rem 1rem 3rem; background: #fff; color: #212529; font: 15px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
main { max-width: 52rem; margin: 0 auto; }
h2 { font-size: 1.5rem; margin: 0 0 1rem; }
h3 { font-size: 1.05rem; margin: 1.5rem 0 .5rem; }
table { width: 100%; border-collapse: collapse; margin: .5rem 0 1rem; }
th, td { padding: .35rem .5rem; border-bottom: 1px solid #dee2e6; vertical-align: top; }
th { font-weight: 600; }
.pg-legal-empty, .pg-legal-note { padding: 1rem; border: 1px solid #dee2e6; border-radius: .375rem; }
.pg-legal-note { margin-top: 2rem; color: #495057; overflow-wrap: anywhere; }
@media print { body { padding: 0; } }
</style>
</head>
<body>
<main dir="auto">' . $body . ((trim((string) $note) !== '') ? '<p class="pg-legal-note">' . nl2br(h((string) $note)) . '</p>' : '') . '</main>
</body>
</html>';
}

/**
 * The file name an e-mailed copy is attached under: the document's name and
 * the order number, ASCII only (a Turkish name would reach some mail clients
 * as "=?utf-8?...").
 *
 * @param string $label         the document's name
 * @param string $order_number
 * @return string
 */
function pg_legal_document_file_name($label, $order_number)
{
    $base = strtolower(pg_address_to_ascii((string) $label));
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', $base), '-');
    $number = preg_replace('/[^0-9A-Za-z]+/', '', (string) $order_number);

    return (($base !== '') ? $base : 'document') . (($number !== '') ? '-' . $number : '') . '.html';
}

/**
 * A moment as the documents print it: the date in the site's order, the
 * time on the site's clock (Site Settings: 12 or 24 hours). For a buyer who
 * reads another language than the site's, one that writes day and month the
 * other way round, the month is a word: the copy above the note has its dates
 * in that language's order.
 *
 * @param int         $timestamp
 * @param string|null $site  'day_month' or 'month_day'; DATE_FORMAT when null
 * @return string
 */
function pg_legal_document_time_text($timestamp, $site = null)
{
    if (pg_tr_active()) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/paper_date.php');

        $worded = pg_paper_date(date('Y-m-d H:i:s', (int) $timestamp), 'date and time', null, $site);

        if ($worded !== '') {
            return $worded;
        }
    }

    $date = (defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day')) ? 'n/j/Y' : 'j/n/Y';
    $clock = (defined('TIME_FORMAT') && (TIME_FORMAT == 'twelve_hours')) ? 'g:i A' : 'H:i';

    return date($date . ' ' . $clock, (int) $timestamp);
}

/**
 * Whether staff accepted a kept document while they acted as the customer.
 * A row without the column, or with it empty, is the buyer's own. Pure.
 *
 * @param array $row  order_documents row
 * @return bool
 */
function pg_legal_document_given_by_staff(array $row)
{
    return ($row['source'] ?? '') === 'panel';
}

/**
 * The note printed under a stored copy: when it was accepted, or that it
 * was not, and that staff gave it where they acted as the customer.
 *
 * @param array $row  order_documents row
 * @return string
 */
function pg_legal_document_acceptance_note(array $row)
{
    $accepted = (int) ($row['accepted_at'] ?? 0);

    if (($accepted > 0) && pg_legal_document_given_by_staff($row)) {
        $vars = array(pg_legal_document_time_text($accepted));

        return (($row['type'] ?? '') === 'kvkk')
            ? lang(array('string' => 'Explicit consent given by staff for the customer, by telephone, on {var:1}.', 'vars' => $vars))
            : lang(array('string' => 'Accepted by staff for the customer, by telephone, on {var:1}.', 'vars' => $vars));
    }

    if (($row['type'] ?? '') === 'kvkk') {
        return ($accepted > 0)
            ? lang(array('string' => 'Explicit consent given by the customer on {var:1}.', 'vars' => array(pg_legal_document_time_text($accepted))))
            : lang('The customer gave no explicit consent.');
    }

    if ($accepted <= 0) {
        return lang('This copy was kept with the order without being accepted.');
    }

    return lang(array('string' => 'Accepted by the customer on {var:1}.', 'vars' => array(pg_legal_document_time_text($accepted))));
}

/**
 * The acceptance note as the store's staff read it: with the address and the
 * browser the document was accepted from, which is what the shop shows when a
 * buyer says they never ordered. The buyer's own page and e-mail carry the
 * note alone.
 *
 * @param array $row  order_documents row
 * @return string
 */
function pg_legal_document_acceptance_proof(array $row)
{
    $parts = array(pg_legal_document_acceptance_note($row));

    if ((int) ($row['accepted_at'] ?? 0) > 0) {
        foreach (array('ip' => lang('IP Address'), 'user_agent' => lang('Browser')) as $name => $label) {
            $value = trim((string) ($row[$name] ?? ''));

            if ($value !== '') {
                $parts[] = $label . ': ' . $value;
            }
        }
    }

    return implode("\n", $parts);
}

/**
 * The documents kept with an order, by type.
 *
 * @param int $order_id
 * @return array  type => order_documents row; empty without the table
 */
function pg_legal_documents_of_order($order_id)
{
    $order_id = (int) $order_id;
    $documents = array();

    if (($order_id <= 0) || !pg_schema_has('order_documents')) {
        return $documents;
    }

    foreach ((array) db_items("SELECT id, type, html, accepted_at, ip, user_agent, " . (pg_schema_has('order_documents', 'source') ? 'source, ' : '') . "created_at FROM order_documents WHERE order_id = '" . $order_id . "' ORDER BY id") as $row) {
        if (!isset($documents[$row['type']])) {
            $documents[$row['type']] = $row;
        }
    }

    return $documents;
}

/**
 * Whether the visitor may read the documents of a placed order: the
 * customer the order belongs to, the guest who has just placed it (the
 * receipt's order in the session), or staff who manage the store.
 *
 * @param array $order  orders row with id and user_id
 * @return bool
 */
function pg_legal_document_may_view(array $order)
{
    if (defined('USER_MANAGE_ECOMMERCE') && (USER_MANAGE_ECOMMERCE === true)) {
        return true;
    }

    $user_id = defined('USER_ID') ? (int) USER_ID : 0;

    if (($user_id > 0) && ((int) ($order['user_id'] ?? 0) === $user_id)) {
        return true;
    }

    $completed = (int) ($_SESSION['ecommerce']['completed_order_id'] ?? 0);

    return ($completed > 0) && ($completed === (int) ($order['id'] ?? 0));
}

/**
 * The kept copies of an order as e-mail attachments, one standalone HTML
 * page each, for the order receipt.
 *
 * @param int    $order_id
 * @param string $order_number
 * @return array  attachments for email(): name, content, type
 */
function pg_legal_documents_attachments($order_id, $order_number)
{
    $types = pg_legal_document_labels();
    $attachments = array();

    foreach (pg_legal_documents_of_order($order_id) as $type => $row) {
        if (!isset($types[$type]) || (trim((string) $row['html']) === '')) {
            continue;
        }

        $attachments[] = array(
            'name'    => pg_legal_document_file_name($types[$type], $order_number),
            'content' => pg_legal_document_page_html($types[$type], (string) $row['html'], lang(array('info' => true)), pg_legal_document_acceptance_note($row)),
            'type'    => 'text/html',
        );
    }

    return $attachments;
}

/**
 * The address of a document's copy kept with a placed order: the document
 * page with the order's id and the type. Unescaped.
 *
 * @param int         $order_id
 * @param string      $type      a key of pg_legal_document_types()
 * @param string|null $page_url  the document page's address; null for the site's
 * @return string
 */
function pg_legal_document_copy_url($order_id, $type, $page_url = null)
{
    if ($page_url === null) {
        $page_url = pg_legal_document_page_url();
    }

    return $page_url . '?order_id=' . (int) $order_id . '&type=' . rawurlencode((string) $type);
}

/**
 * The links a customer's order view gives to the copies kept with the
 * order: one per kept type (the two documents and the KVKK copy), '' for a
 * type the order has no copy of.
 *
 * @param array       $kept      type => order_documents row (pg_legal_documents_of_order())
 * @param int         $order_id
 * @param string|null $page_url  the document page's address; null for the site's
 * @return array  type => address (unescaped), every type of pg_legal_document_labels() in its order
 */
function pg_legal_document_copy_urls(array $kept, $order_id, $page_url = null)
{
    $urls = array();

    foreach (array_keys(pg_legal_document_labels()) as $type) {
        $urls[$type] = isset($kept[$type]) ? pg_legal_document_copy_url($order_id, $type, $page_url) : '';
    }

    return $urls;
}

/**
 * The last day of an order's right of withdrawal, from the withdrawal window
 * of each of its deliveries (pg_return_window()).
 *
 * The legal period alone counts, not the days a shop gives of itself. For the
 * goods of one order delivered separately it runs from the last delivery, so
 * the latest deadline is the order's. A delivery with no known or planned date
 * leaves the last delivery unknown: no date is given
 * rather than one that could be too early. The date is an estimate while any
 * delivery is estimated, since that delivery may still arrive later.
 *
 * @param array $windows  pg_return_window() of every delivery (null for one
 *                        with no date)
 * @return array|null  deadline (Y-m-d), estimated, open; null when the order
 *                     has no delivery or one of them has no date
 */
function pg_legal_withdrawal_deadline(array $windows)
{
    $last = null;
    $estimated = false;

    foreach ($windows as $window) {
        if (!is_array($window)) {
            return null;
        }

        $deadline = pg_return_date((string) ($window['legal_deadline'] ?? ''));

        if ($deadline === '') {
            return null;
        }

        if (!empty($window['estimated'])) {
            $estimated = true;
        }

        if (($last === null) || (strcmp($deadline, $last['legal_deadline']) > 0)) {
            $last = $window;
        }
    }

    if ($last === null) {
        return null;
    }

    return array(
        'deadline'  => (string) $last['legal_deadline'],
        'estimated' => $estimated,
        'open'      => !empty($last['legal_open']),
    );
}

/**
 * The withdrawal deadline of an order, read from its deliveries.
 *
 * Only recipients with goods to ship count (an order of downloads or services
 * alone has no delivery to start the period). A cancelled order has none, nor
 * has one whose goods carry no right of withdrawal today
 * (pg_withdrawal_line_exempt()).
 * Each delivery's window is the returns flow's (pg_return_delivery_state()),
 * so the arrival dates of its parcels count: a known delivery once every
 * parcel has arrived, and the latest arrival in the estimate while some have.
 *
 * @param int    $order_id
 * @param string $today  Y-m-d in the site's time zone; '' for today
 * @return array|null  pg_legal_withdrawal_deadline()
 */
function pg_legal_withdrawal_of_order($order_id, $today = '')
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return null;
    }

    if ((string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'") === 'cancelled') {
        return null;
    }

    $ship_tos = db_items(
        "SELECT ship_tos.id
        FROM ship_tos
        WHERE
            (ship_tos.order_id = '" . $order_id . "')
            AND EXISTS (
                SELECT 1 FROM order_items
                WHERE (order_items.order_id = '" . $order_id . "') AND (order_items.ship_to_id = ship_tos.id))");

    if (!is_array($ship_tos) || empty($ship_tos)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');

    if (!pg_withdrawal_sent_goods_have_right($order_id)) {
        return null;
    }

    if (pg_return_date($today) === '') {
        $today = date('Y-m-d');
    }

    $windows = array();

    foreach ($ship_tos as $ship_to) {
        $state = pg_return_delivery_state($order_id, (int) $ship_to['id'], $today);
        $windows[] = is_array($state) ? $state['window'] : null;
    }

    return pg_legal_withdrawal_deadline($windows);
}

/**
 * The line an order's legal documents card prints under the links: the last
 * day of the right of withdrawal, and whether it is an estimate.
 *
 * @param array|null $withdrawal  pg_legal_withdrawal_deadline()
 * @param string     $date_text   the deadline as the page writes dates
 * @return string  plain text, '' when there is no deadline
 */
function pg_legal_withdrawal_text($withdrawal, $date_text)
{
    $date_text = trim((string) $date_text);

    if (!is_array($withdrawal) || ($date_text === '')) {
        return '';
    }

    if (!$withdrawal['open']) {
        return lang(array('string' => 'The right of withdrawal ended on {var:1}.', 'vars' => array($date_text)));
    }

    return $withdrawal['estimated']
        ? lang(array('string' => 'Last day of the right of withdrawal: {var:1} (estimated; the period runs from delivery).', 'vars' => array($date_text)))
        : lang(array('string' => 'Last day of the right of withdrawal: {var:1}', 'vars' => array($date_text)));
}

/**
 * The order screen's card listing the documents kept with the order: each
 * one's name, whether and when it was accepted, from which address or by
 * staff, and a link to the copy.
 *
 * @param int $order_id
 * @return string  '' when nothing is kept
 */
function pg_legal_documents_panel_card($order_id)
{
    $types = pg_legal_document_labels();
    $rows = '';
    $by_staff = false;

    foreach (pg_legal_documents_of_order($order_id) as $type => $row) {
        if (!isset($types[$type])) {
            continue;
        }

        $accepted = (int) $row['accepted_at'];
        // Explicit consent is optional: none given is no fault of the order.
        $status = ($accepted > 0)
            ? h(pg_legal_document_time_text($accepted))
            : (($type === 'kvkk')
                ? '<span class="fg-secondary">' . h(lang('No consent')) . '</span>'
                : '<span class="fg-danger">' . h(lang('Not accepted')) . '</span>');

        // One sentence under the list says it for all of them: an order's
        // documents are accepted together.
        $by_staff = $by_staff || (($accepted > 0) && pg_legal_document_given_by_staff($row));
        $address = ($accepted > 0) ? trim((string) $row['ip']) : '';

        $rows .= '<div><dt><a class="pg-link-secondary" href="' . h(pg_legal_document_copy_url($order_id, $type)) . '" target="_blank" rel="noopener">' . h($types[$type]) . '</a></dt>'
            . '<dd>' . $status . (($address !== '') ? '<span class="pg-kv-note">' . h($address) . '</span>' : '') . '</dd></div>';
    }

    if ($rows === '') {
        return '';
    }

    // The last day the customer may still withdraw: the deadline of the last
    // delivery, marked when it rests on planned dates rather than a delivery.
    $withdrawal = pg_legal_withdrawal_of_order($order_id);

    if (is_array($withdrawal)) {
        $note = !$withdrawal['open']
            ? lang('Ended')
            : ($withdrawal['estimated'] ? lang('Estimated') : '');

        $rows .= '<div><dt>' . h(lang('Right of withdrawal until')) . '</dt>'
            . '<dd' . ($withdrawal['estimated'] ? ' title="' . h(lang('Estimated from the ship date or the expected delivery date; the period runs from delivery.')) . '"' : '') . '>'
            . h(pg_return_day_text($withdrawal['deadline']))
            . (($note !== '') ? '<span class="pg-kv-note">' . h($note) . '</span>' : '') . '</dd></div>';
    }

    return '<div class="card pg-card mt-5">
                <h2 class="card-header bg-reset border-0 pg-title-section">
                    ' . h(lang('Legal Documents')) . '
                </h2>
                <div class="card-body">
                    <dl class="pg-kv mb-0">' . $rows . '</dl>'
                    . ($by_staff ? '<p class="small fg-secondary mt-3 mb-0">' . h(lang('Accepted by staff for the customer, by telephone.')) . '</p>' : '') . '
                </div>
            </div>';
}
