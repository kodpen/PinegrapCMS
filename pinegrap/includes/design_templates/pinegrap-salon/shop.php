<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Beauty Salon", its shop: the catalog (the Gift Cards
 * group: gift cards whose code the recipient gets by e-mail), the gift
 * cards section of the services page, the product, cart, checkout and order
 * pages and the order receipt e-mail. Included after parts.php and mail.php
 * in the same scope; returns array('pages' => ..., 'widgets' => ...,
 * 'catalog' => ...).
 *
 * Every page and widget here needs the shop: the services page places the
 * gift cards section as a widget and the account bar the cart link, so a
 * site without the shop has neither, and no page links the shop's pages.
 * Services are still paid in the salon; a card's code pays for them there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$shop_pages = array();

// ── The catalog ─────────────────────────────────────────────────────────
// Made once when the template is first opened (_pg_tpl_catalog()): the
// Gift Cards group under the site's top group, each card found again by its
// SKU. A card is a gift card product ('gift_card'): the recipient's e-mail
// carries its code when the order completes; ^^amount^^ is the bare figure,
// so the e-mail writes the currency sign itself.
$shop_currency = defined('BASE_CURRENCY_CODE') ? strtoupper((string)BASE_CURRENCY_CODE) : 'USD';
$shop_symbol   = defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '$';
$shop_money    = function (array $prices) use ($shop_currency, $shop_symbol) {
    return pg_money_text(isset($prices[$shop_currency]) ? $prices[$shop_currency] : $prices['USD'], $shop_symbol);
};
// The e-mail is plain text: the sign as a character, not the entity the
// setting may hold (&#8378;).
$shop_mail_symbol = html_entity_decode($shop_symbol, ENT_QUOTES, 'UTF-8');
$shop_card_email = array(
    'subject' => sprintf(lang('Your %s gift card for the salon'), pg_money_placed('^^amount^^', $shop_mail_symbol)),
    'body'    => implode("\n\n", array(
        sprintf(lang('Someone treated you: a %s gift card for the salon.'), pg_money_placed('^^amount^^', $shop_mail_symbol)),
        lang('From') . ': ^^from_name^^' . "\n" . lang('Message') . ': ^^message^^',
        lang('Your code') . ': ^^code^^',
        lang('Book a visit and show this code when you pay at the salon.'),
    )),
);
$shop_products = array(
    array(
        'sku'         => 'SALON-GIFT-50',
        'title'       => lang('Salon Gift Card'),
        'description' => lang('A gift card for any service at the salon, sent by e-mail with its code.'),
        'price'       => array('USD' => 50, 'EUR' => 50, 'GBP' => 40, 'TRY' => 2000),
        'gift_card'   => $shop_card_email,
        'keywords'    => lang('gift card, gift, voucher, present, salon'),
    ),
    array(
        'sku'         => 'SALON-GIFT-100',
        'title'       => lang('Pamper Day Gift Card'),
        'description' => lang('A gift card for a pamper day or a package, sent by e-mail with its code.'),
        'price'       => array('USD' => 100, 'EUR' => 100, 'GBP' => 80, 'TRY' => 4000),
        'gift_card'   => $shop_card_email,
        'featured'    => true,
        'keywords'    => lang('gift card, gift, voucher, present, pamper day, package'),
    ),
);
$catalog = array(
    'folder'  => 'pinegrap_salon_catalog',
    // The Details tab of every product's page.
    'details' => array(
        lang('The card comes by e-mail to the address you give at the checkout, on the day you choose.'),
        lang('The code pays for any service or package at the salon until the card is spent.'),
    ),
    'groups'  => array(
        'salon_gift_cards' => array(
            'parent'      => 'root',
            'title'       => lang('Gift Cards'),
            'description' => lang('Gift cards for the salon, sent by e-mail with their code.'),
            'products'    => $shop_products,
        ),
    ),
);

// ── Pages ───────────────────────────────────────────────────────────────

// The shop's own pages: a product's page, the cart, the checkout and the
// order.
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
$shop_pages[] = array_merge($shop_page('product', lang('product-detail'), lang('Product'), 'product_detail'),
    array('search' => true, 'sitemap' => true, 'noindex' => false, 'meta_description' => lang('Product details, options and price.')));
$shop_pages[] = $shop_page('cart', lang('cart'), lang('Shopping Cart'), 'cart');
$shop_pages[] = $shop_page('checkout', lang('checkout'), lang('Checkout'), 'checkout');
$shop_pages[] = $shop_page('order', lang('order-summary'), lang('Order Summary'), 'order_view');

// The order receipt, sent to the billing address when an order is placed.
$shop_pages[] = array_merge($mail_settings, array(
    'key'      => 'email_order',
    'requires' => 'ecommerce',
    'name'     => lang('email-order-receipt'),
    'title'    => lang('Order Receipt E-mail'),
    'tree'     => $mail_page(array($widget('email_order'))),
));

// ── Widgets ─────────────────────────────────────────────────────────────

// A Bootstrap button component: a card's Add to cart, which the listing
// wraps in the form that adds the product.
$shop_button = function ($text, $class = '') {
    return array('type' => 'component', 'props' => array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => 'primary', 'size' => 'sm', 'text' => $text, 'cssClass' => $class,
        '_bindings' => array('action' => 'catalog_add_to_cart')), 'children' => array());
};

// A card of the listing: the gift icon, its name (the link to its page),
// its price with the reference price the shop's rule names under it (left
// out for a card without one) and Add to cart.
$shop_card = function ($p) use ($el, $link, $span, $col, $bind, $icon_tile, $shop_button, $shop_money) {
    return $col(array(
        $el('article', 'card h-100 border-0 shadow-sm rounded-4 psl-lift', lang('Product Card'), array(
            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                $icon_tile('bi-gift', 'align-self-start mb-3'),
                $el('h3', 'h5 fw-semibold mb-2 position-static', lang('Product Name'), array(
                    $link($p['title'], '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                        array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
                )),
                $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-3 mt-auto pt-3', lang('Buy Line'), array(
                    $el('div', 'col', lang('Price'), array(
                        $span($shop_money($p['price']), 'fw-semibold fs-5', lang('Price'), $bind('__price_formatted')),
                        $el('div', 'pg-hide-if-empty small text-body-secondary', lang('Reference Price'), array(
                            $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
                            $span($shop_money($p['price']), '', lang('Price'), $bind('__reference_price')),
                        )),
                        pg_sw_stock_note(),
                    )),
                    $shop_button(lang('Add to cart'), 'position-relative z-2 text-nowrap'),
                )),
            )),
        )),
    ), '6', '4');
};

// A line of the receipt's totals, shown while its flag holds.
$shop_total_row = function ($label, $token, $flag = '', $class = '', $style = 'text-align:right') use ($el, $span, $bind, $show_when, $mail_style) {
    return $el('tr', $class, $label, array(
        $el('td', 'ps-0' . ($class === '' ? ' text-body-secondary' : ''), lang('Label'), array($span($label, '', lang('Text')))),
        $el('td', 'pe-0 text-end', lang('Value'), array($span('$100.00', '', lang('Amount'), $bind($token))), $mail_style($style)),
    ), $flag !== '' ? $show_when($flag) : array());
};

$shop_widgets = array(

    // The gift cards section of the services page: the Gift Cards group's
    // products. The whole section is the widget's, so a site without the
    // shop shows nothing in its place. The notice after an add links the
    // cart.
    'gift_cards' => array(
        'page'     => 'services',
        'requires' => 'ecommerce',
        'slug'     => lang('gift-cards'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:salon_gift_cards}}',
            'group_navigation'         => 'variant_sets',
            'items_per_page'           => 12,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => lang('No gift cards on sale right now.'),
        ),
        'tree'     => $widget_root(array(
            $el('section', 'py-5 border-top', lang('Gift Cards'), array(
                $container(array(
                    $section_header(lang('A present that is time off'), lang('Gift Cards')),
                    $para(lang('Buy a card online: it comes by e-mail with its code, on the day you choose, and pays for any service or package at the salon.'), 'text-body-secondary mb-4'),
                    $row(array($loop(array($shop_card($shop_products[0])))), '4'),
                )),
            ), $searchable('gift-cards', lang('gift card, voucher, present, birthday, gift'))),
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

    // The shop's pages draw the editor's own layouts for their kinds. A
    // product's breadcrumb starts at the services page.
    'product_detail' => array(
        'page'     => 'product',
        'requires' => 'ecommerce',
        'slug'     => lang('product-detail'),
        'config'   => array(
            'regionType'              => 'catalog_item_view',
            'product_group_id'        => 0,
            'next_page_id'            => '{{tab:cart}}',
            'catalog_listing_page_id' => '{{tab:services}}',
            'catalog_root_label'      => lang('Gift Cards'),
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
            'cart_section_label'          => lang('Your cart'),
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

    // The receipt: the order's number and date, what was bought, the
    // totals, the billing address and when the cards go out.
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
                                $span($shop_products[1]['title'], 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #f3d9e4')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span('$100.00', '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #f3d9e4;text-align:right')),
                        )),
                    )),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
            $el('table', 'table table-sm mb-4', lang('Totals'), array(
                $el('tbody', '', lang('Rows'), array(
                    $shop_total_row(lang('Subtotal'), '__order_subtotal'),
                    $shop_total_row(lang('Discount'), '__order_discount', 'has_discount'),
                    $shop_total_row(lang('VAT'), '__order_tax', 'has_tax'),
                    $shop_total_row(lang('Total'), '__order_total', '', 'fw-bold', 'text-align:right;font-weight:700'),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 24px')),
            $el('div', '', lang('Billing Address'), array(
                $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Billing Address'))),
                $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Selin Aydın')), $bind('__billing_address_html'))),
            ), $mail_style('margin:0 0 16px')),
            $mail_box(array(
                $el('p', 'fw-semibold mb-1', lang('Title'), array(), array_merge(array('text' => lang('What happens next')), $mail_style('font-weight:600;margin:0 0 4px'))),
                $mail_para(lang('Each gift card goes by e-mail to the address given for it, with its code, on the day chosen at the checkout.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_para(lang('Your order and its receipt are also on the order page:'), 'small mb-1', 'margin:0 0 4px;font-size:13px'),
            $link(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^', 'small', array($attr('style', 'font-size:13px;color:#be185d'))),
        )),
    ),
);

return array('pages' => $shop_pages, 'widgets' => $shop_widgets, 'catalog' => $catalog);
