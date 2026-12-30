<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Events and Conferences", its tickets: the tickets page
 * (what each pass includes, how to pay, the common questions), the passes
 * on sale in the shop, the product, cart, checkout and order pages, the
 * order receipt e-mail, and the catalog the shop sells the passes from.
 * Included after parts.php, mail.php and events.php in the same scope;
 * returns array('pages' => ..., 'widgets' => ..., 'catalog' => ...).
 *
 * The tickets page is always there: on a site without the shop its passes
 * lead to the registration form (an invoice, or a free event), so no link
 * of the template leads nowhere. With the shop, the passes are products of
 * the Tickets group, not shipped, and the page lists them with an Add to
 * cart button; the shop pages and the receipt need the shop.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$ticket_pages = array();

// Without the shop there is no pass to buy: the page speaks of registering.
$shop_on = pg_design_template_shop_on();

// ── The catalog ─────────────────────────────────────────────────────────
// Made once when the template is first opened (_pg_tpl_catalog()): the
// Tickets group under the site's top group, a product for each pass found
// again by its SKU. Prices in the base currency, USD's figure for any
// currency not listed. A pass is not shipped: the cart goes to checkout without a
// shipping step. The prices are $pass_prices (parts.php), the cards' too.
// Each pass gives tickets ('gives_tickets'): while Tickets is on, every pass
// sold comes as a ticket with its code, checked in at the door.
$pass_products = array();
foreach ($passes as $key => $p) {
    $pass_products[] = array(
        'sku'         => $p['sku'],
        'title'       => $p['title'],
        'description' => $p['text'] . ' ' . implode(' · ', $p['items']),
        'price'       => $pass_prices[$key],
        'shippable'   => false,
        'featured'    => !empty($p['featured']),
        'gives_tickets' => true,
    );
}
$catalog = array(
    'folder'  => 'pinegrap_events_catalog',
    // The Details tab of every pass's page.
    'details' => array(
        lang('Your pass comes as a ticket with its code in the order receipt; show it on your phone at the door.'),
        lang('Register each attendee on the registration form with the e-mail the pass was bought with.'),
    ),
    'groups'  => array(
        'tickets' => array(
            'parent'      => 'root',
            'title'       => lang('Tickets'),
            'description' => lang('The passes of the annual conference.'),
            'products'    => $pass_products,
        ),
    ),
    // The registration form's fee (its payment setting): a hidden product
    // priced 0, so registering stays free until the operator prices it.
    'fees'    => array(
        'registration_fee' => array(
            'sku'         => 'EVENTS-REGISTRATION-FEE',
            'title'       => lang('Registration fee'),
            'description' => lang('The fee paid with a registration. At a price of 0 registering stays free.'),
            'price'       => array('USD' => 0, 'EUR' => 0, 'GBP' => 0, 'TRY' => 0),
        ),
    ),
);

// ── Pages ───────────────────────────────────────────────────────────────

// The passes themselves are the shop's cards (the ticket_passes widget); a
// site without the shop keeps the note with the way to register, and the
// questions.
$ticket_pages[] = array(
    'key'              => 'tickets',
    'name'             => lang('tickets'),
    'folder'           => 'public',
    'title'            => lang('Tickets'),
    'meta_description' => $shop_on
        ? lang('The conference passes, what each includes and what it costs; buy online or register and pay by invoice.')
        : lang('How to register for the conference, choose a pass and pay by invoice.'),
    'tree'             => $page(array(
        $page_header(lang('Tickets'), $shop_on
            ? lang('Three passes for the conference; most of our other events are free. Buy online, or register and we send your company an invoice.')
            : lang('Register for the conference, choose your pass and we send you an invoice; most of our other events are free.')),
        // The passes on sale in the shop; left out on a site without it.
        $widget('ticket_passes'),
        $el('section', $shop_on ? 'pb-5' : 'py-5', lang('Register'), array(
            $container(array(
                $el('div', 'd-flex flex-column flex-md-row align-items-md-center gap-3 p-4 rounded-4 bg-primary-subtle', lang('Note'), array(
                    $icon('bi-receipt', 'fs-3 text-primary'),
                    $el('div', 'flex-grow-1', lang('Text'), array(
                        $heading('h2', lang('Paying by invoice, or coming as a team?'), 'h6 fw-bold mb-1'),
                        $para(lang('Register and choose your pass; the invoice comes within a working day. For five or more, write to us for a group price and one invoice.'), 'small mb-0'),
                    )),
                    $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                        $link(lang('Register'), '{{page:registration}}', 'btn btn-primary px-4 text-nowrap'),
                        $link(lang('Write to us'), '{{page:contact}}', 'btn btn-outline-primary px-4 text-nowrap'),
                    )),
                )),
            )),
        ), array('id' => 'register-by-invoice')),
        $el('section', 'py-5 bg-body-tertiary', lang('FAQ'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Good to know'), 'small text-uppercase fw-semibold text-primary mb-1'),
                        $heading('h2', lang('Tickets and payment'), 'h3 fw-bold mb-3'),
                        $para(lang('Anything else? Write to us and the answer comes to your inbox.'), 'text-body-secondary mb-3'),
                        $link(lang('Contact us'), '{{page:contact}}', 'btn btn-outline-primary px-4'),
                    ), '', '4'),
                    $col(array(
                        $el('div', 'accordion', lang('Questions'), array_values(array_filter(array(
                            $faq(1, lang('Can my company pay by invoice?'), lang('Yes. Choose a pass on the registration form and add the invoice address in the notes; the invoice comes within a working day.'), lang('invoice, bank transfer, company, pay later'), 'ev-ticket-faq'),
                            $faq(2, lang('Can I get a refund?'), lang('Up to 30 days before the conference, in full. After that, pass your ticket to a colleague instead: write under your registration.'), lang('refund, cancel, money back'), 'ev-ticket-faq'),
                            $shop_on ? $faq(3, lang('Do I still need to register after buying?'), lang('Yes, once for each attendee, with the e-mail the pass was bought with, so we can print the badges.'), lang('register, badge, attendee, after buying'), 'ev-ticket-faq') : null,
                            $faq(4, lang('Are there student or non-profit prices?'), lang('A few places at half price for students and non-profits. Write to us first.'), lang('student, discount, non-profit, NGO, cheaper'), 'ev-ticket-faq'),
                        ))), array('id' => 'ev-ticket-faq')),
                    ), '', '8'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $shared('register_band'),
    )),
);

// The shop's own pages: a pass's page, the cart, the checkout and the order.
$shop_page = function ($key, $name, $title, $widget_key) use ($page, $widget) {
    return array(
        'key'      => $key,
        'requires' => 'ecommerce',
        'name'     => $name,
        'folder'   => 'public',
        'title'    => $title,
        'search'   => false,
        'sitemap'  => false,
        'noindex'  => true,
        'tree'     => $page(array($widget($widget_key)), false),
    );
};
$ticket_pages[] = array_merge($shop_page('product', lang('product-detail'), lang('Product'), 'product_detail'),
    array('search' => true, 'sitemap' => true, 'noindex' => false, 'meta_description' => lang('Product details, options and price.')));
$ticket_pages[] = $shop_page('cart', lang('cart'), lang('Shopping Cart'), 'cart');
$ticket_pages[] = $shop_page('checkout', lang('checkout'), lang('Checkout'), 'checkout');
$ticket_pages[] = $shop_page('order', lang('order-summary'), lang('Order Summary'), 'order_view');

// The order receipt, sent to the billing address when an order is placed.
$ticket_pages[] = array_merge($mail_settings, array(
    'key'      => 'email_order',
    'requires' => 'ecommerce',
    'name'     => lang('email-order-receipt'),
    'title'    => lang('Order Receipt E-mail'),
    'tree'     => $mail_page(array($widget('email_order'))),
));

// ── Widgets ─────────────────────────────────────────────────────────────

// A Bootstrap button component: the pass card's Add to cart, which the
// listing wraps in the form that adds the product.
$button = function ($text, $variant, $class = '', $extra = array()) {
    return array('type' => 'component', 'props' => array_merge(array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => $variant, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};

// A line of the receipt's totals, shown while its flag holds.
$total_row = function ($name, $label, $token, $flag = '', $class = '', $style = 'text-align:right') use ($el, $span, $bind, $show_when, $mail_style) {
    return $el('tr', $class, $name, array(
        $el('td', 'ps-0' . ($class === '' ? ' text-body-secondary' : ''), lang('Label'), array($span($label, '', lang('Text')))),
        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$249.00'), '', lang('Amount'), $bind($token))), $mail_style($style)),
    ), $flag !== '' ? $show_when($flag) : array());
};

$ticket_widgets = array(

    // The lowest pass on sale, under the home's way to the passes.
    'passes_from' => pg_design_template_price_widget(lang('passes-from'), 'tickets',
        $el('div', 'small text-body-secondary mt-1 mb-0', lang('Price'), array(
            $span(lang('Starting at'), 'me-1', lang('Label')),
            $span($passes['day']['price'], 'fw-semibold', lang('Price'), $bind('__price_formatted')),
        ))),

    // The passes on sale: the Tickets group's products, each a card with
    // its name (the link to its page), what it includes, its price with the
    // reference price the shop's rule names, Add to cart, a mark while the
    // shop has the pass as featured in the group, and the way to
    // register with it (the pass's name in the address chooses it on the
    // form). The notice after an add links this shop's cart.
    'ticket_passes' => array(
        'page'     => 'tickets',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:tickets}}',
            'group_navigation'         => 'variant_sets',
            'items_per_page'           => 12,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => lang('No passes on sale right now.'),
        ),
        'tree'     => $widget_root(array(
            $el('section', 'py-5', lang('Buy Online'), array(
                $container(array(
                    $section_header(lang('Buy online'), lang('Passes in the shop'), lang('Your cart'), '{{page:cart}}'),
                    $row(array($loop(array($col(array(
                        $el('article', 'card h-100 border-0 shadow-sm rounded-4 pev-lift', lang('Pass Card'), array(
                            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                                // The mark stands beside the icon, so the name and the
                                // price keep one line across the cards.
                                $el('div', 'd-flex align-items-start justify-content-between gap-2 mb-3', lang('Card Header'), array(
                                    $icon_tile('bi-ticket-perforated', 'flex-shrink-0'),
                                    $span(lang('Most chosen'), 'badge text-bg-primary text-wrap', lang('Badge'), $show_when('catalog_item_is_featured')),
                                )),
                                $el('h3', 'h5 fw-bold mb-2 position-static', lang('Product Name'), array(
                                    $link(lang('Conference Pass'), '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                                        array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
                                )),
                                $el('div', 'small text-body-secondary', lang('Description'), array(),
                                    array('text' => $passes['full']['text'], '_bindings' => array('text' => '__description'))),
                                $el('div', 'mt-auto pt-2 mb-3', lang('Price'), array(
                                    $el('span', 'display-6 fw-bold', lang('Price'), array(), array_merge(array('text' => $passes['full']['price']), $bind('__price_formatted'))),
                                    $el('div', 'pg-hide-if-empty small text-body-secondary', lang('Reference Price'), array(
                                        $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
                                        $span($passes['full']['price'], '', lang('Price'), $bind('__reference_price')),
                                    )),
                                    pg_sw_stock_note(),
                                )),
                                $el('div', 'd-grid gap-2 position-relative z-2', lang('Buttons'), array(
                                    $button(lang('Add to cart'), 'primary', '', array('_bindings' => array('action' => 'catalog_add_to_cart'))),
                                    $link(lang('Register with this pass'), '{{page:registration}}?pass=^^__short_description^^%%url%%', 'btn btn-outline-primary'),
                                )),
                            )),
                        )),
                    ), '6', '4')))), '4'),
                )),
            ), $searchable('buy-online', lang('ticket, pass, price, buy'))),
        )),
    ),

    // The way to the cart, beside the login region; left out without the
    // shop.
    'cart_link' => array(
        'page'     => '',
        'requires' => 'ecommerce',
        'slug'     => lang('cart-link'),
        'config'   => array('regionType' => 'cart_link', 'cart_page_id' => '{{tab:cart}}'),
        'tree'     => 'starter',
    ),

    // The shop's pages draw the editor's own layouts for their kinds.
    'product_detail' => array(
        'page'     => 'product',
        'requires' => 'ecommerce',
        'slug'     => lang('product-detail'),
        'config'   => array(
            'regionType'              => 'catalog_item_view',
            'product_group_id'        => 0,
            'next_page_id'            => '{{tab:cart}}',
            'catalog_listing_page_id' => '{{tab:tickets}}',
            'catalog_root_label'      => lang('Tickets'),
            'not_found_message'       => lang('Product not found.'),
        ),
        'tree'     => 'starter',
    ),
    'cart' => array(
        'page'     => 'cart',
        'requires' => 'ecommerce',
        'slug'     => lang('cart'),
        'config'   => array(
            'regionType'                    => 'shopping_cart',
            'next_page_id_with_shipping'    => '{{tab:checkout}}',
            'next_page_id_without_shipping' => '{{tab:checkout}}',
            'detail_page_id'                => '{{tab:product}}',
        ),
        'tree'     => 'starter',
    ),
    'checkout' => array(
        'page'     => 'checkout',
        'requires' => 'ecommerce',
        'slug'     => lang('checkout'),
        'config'   => array(
            'regionType'                  => 'express_order',
            'next_page_id'                => '{{tab:order}}',
            'order_receipt_email_page_id' => '{{tab:email_order}}',
            'order_receipt_email_subject' => lang('Order Receipt #'),
            'cart_section_label'          => lang('Your passes'),
            'purchase_button_label'       => lang('Complete Order'),
            'update_button_label'         => lang('Update'),
        ),
        'tree'     => 'starter',
    ),
    'order_view' => array(
        'page'     => 'order',
        'requires' => 'ecommerce',
        'slug'     => lang('order'),
        'config'   => array('regionType' => 'order_view', 'date_format' => ''),
        'tree'     => 'starter',
        'starter_add' => array(array('after' => '__item_short_description', 'nodes' => array(pg_sw_order_event_lines()))),
    ),

    // The receipt: the order's number and date, its passes, the totals,
    // the billing address, and the reminder to register each attendee.
    'email_order' => array(
        'page'     => 'email_order',
        'requires' => 'ecommerce',
        'slug'     => lang('order'),
        'config'   => array('regionType' => 'order_view', 'date_format' => ''),
        'tree'     => $widget_root(array(
            $mail_heading(lang('Thank you for your order')),
            $el('p', 'mb-3', lang('Order Details'), array(
                $span(lang('Order Number') . ': ', 'text-body-secondary', lang('Label')),
                $span('PG-12345', 'fw-semibold', lang('Order Number'), $bind('__order_no')),
                $span(' · ', 'text-body-secondary', lang('Text')),
                $span(lang('Date'), '', lang('Date'), $bind('__order_date')),
            ), $mail_style('margin:0 0 16px')),
            $el('table', 'table align-middle mb-3', lang('Order Items'), array(
                $el('tbody', '', lang('Rows'), array(
                    $loop(array(
                        $el('tr', '', lang('Row'), array(
                            $el('td', 'ps-0', lang('Product'), array(
                                $span(lang('Conference Pass'), 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #e0e7ff')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span(lang('$249.00'), '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #e0e7ff;text-align:right')),
                        )),
                    )),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
            $el('table', 'table table-sm mb-4', lang('Totals'), array(
                $el('tbody', '', lang('Rows'), array(
                    $total_row(lang('Subtotal'), lang('Subtotal'), '__order_subtotal'),
                    $total_row(lang('Discount'), lang('Discount'), '__order_discount', 'has_discount'),
                    $total_row(lang('Tax'), lang('VAT'), '__order_tax', 'has_tax'),
                    $total_row(lang('Total'), lang('Total'), '__order_total', '', 'fw-bold', 'text-align:right;font-weight:700'),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 24px')),
            $el('div', '', lang('Billing Address'), array(
                $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Billing Address'))),
                $el('div', '', lang('Address'), array(), array_merge(array('text' => $venue['address']), $bind('__billing_address_html'))),
            ), $mail_style('margin:0 0 16px')),
            $mail_box(array(
                $el('p', 'fw-semibold mb-1', lang('Title'), array(), array_merge(array('text' => lang('One more step: register each attendee')), $mail_style('font-weight:600;margin:0 0 4px'))),
                $mail_para(lang('Fill in the registration form once for each pass, with the e-mail it was bought with, so we can print the badges.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_button(lang('Register attendees'), '{{page:registration}}'),
            $mail_para(lang('Your order and its receipt are also on the order page:'), 'small mb-1', 'margin:0 0 4px;font-size:13px'),
            $link(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^', 'small', array($attr('style', 'font-size:13px;color:#4338ca'))),
        )),
    ),
);

return array('pages' => $ticket_pages, 'widgets' => $ticket_widgets, 'catalog' => $catalog);
