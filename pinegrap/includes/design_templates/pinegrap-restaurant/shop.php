<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Restaurant", its shop: the catalog (the Gift Vouchers
 * group, a product for each voucher of $vouchers, the two amounts gift
 * cards), the vouchers page, the product page with its reviews, the cart,
 * checkout and order pages and the order receipt e-mail.
 * Included after parts.php and mail.php in the same scope; returns
 * array('pages' => ..., 'widgets' => ..., 'catalog' => ...).
 *
 * Every page and widget here needs the shop: the shared parts link the
 * vouchers page only while the shop is on, so a site without the shop has
 * none of them and no dead link.
 *
 * The prices are $vouchers' own (parts.php): the cards write them with
 * $money(), the products are made from the same figures, so the page and
 * the cart show one amount. A voucher is sent by e-mail, so the products
 * are not shippable and the checkout asks for no delivery address.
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
// Gift Vouchers group under the site's top group, each product found again
// by its SKU.
// A gift card ('gift_card') sends the recipient an e-mail with its code
// when the order completes (_pg_tpl_gift_card_columns()); ^^amount^^ is the
// bare figure, so the e-mail writes the currency sign itself, as a
// character, not the entity the setting may hold (&#8378;): the e-mail is
// plain text.
$card_symbol = html_entity_decode(defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '$', ENT_QUOTES, 'UTF-8');
$card_email = array(
    'subject' => sprintf(lang('Your %s gift card for our restaurant'), pg_money_placed('^^amount^^', $card_symbol)),
    'body'    => implode("\n\n", array(
        sprintf(lang('Someone would like to see you at our table: a %s gift card for our restaurant.'), pg_money_placed('^^amount^^', $card_symbol)),
        lang('From') . ': ^^from_name^^' . "\n" . lang('Message') . ': ^^message^^',
        lang('Your code') . ': ^^code^^',
        lang('Name the code in your reservation request or give it to your waiter when you pay.'),
    )),
);
$voucher_products = array();
foreach ($vouchers as $key => $v) {
    $product = array(
        'sku'         => $v['sku'],
        'title'       => $v['title'],
        'description' => $v['text'],
        'price'       => $v['price'],
        'shippable'   => false,
        'featured'    => $key === 'gift100',
        'keywords'    => lang('gift voucher, gift card, gift, dinner, tasting menu, cooking class'),
    );
    if (!empty($v['gift_card'])) $product['gift_card'] = $card_email;
    $voucher_products[] = $product;
}
$catalog = array(
    'folder'  => 'pinegrap_restaurant_catalog',
    // The Details tab of every product's page.
    'details' => array(
        lang('Sent by e-mail with its code: a gift card as soon as the order completes, a menu or class voucher within one working day.'),
        lang('Valid for a year; name the code in your reservation request or give it to your waiter.'),
    ),
    'groups'  => array(
        'vouchers' => array(
            'parent'      => 'root',
            'title'       => lang('Gift Vouchers'),
            'description' => lang('Vouchers for a dinner, a tasting menu or the cooking class, sent by e-mail.'),
            'products'    => $voucher_products,
        ),
    ),
);

// ── Pages ───────────────────────────────────────────────────────────────

// How a voucher works, in three steps.
$voucher_steps = array(
    $step(1, lang('Choose a voucher'), lang('An amount to spend as they like, or a tasting menu or the cooking class already chosen.')),
    $step(2, lang('Order it online'), lang('Pay at the checkout as for any order; the receipt comes by e-mail at once.')),
    $step(3, lang('We send it by e-mail'), lang('A gift card\'s code as soon as the order completes, a menu or class voucher within one working day, ready to print or to forward.')),
);

$shop_pages[] = array(
    'key'              => 'vouchers',
    'requires'         => 'ecommerce',
    'name'             => lang('gift-vouchers'),
    'folder'           => 'public',
    'title'            => lang('Gift Vouchers'),
    'meta_description' => lang('Gift vouchers for a dinner, the Seasons Menu for two or a place at the cooking class, sent by e-mail and valid for a year.'),
    'tree'             => $page(array(
        $page_header(lang('Gift Vouchers'), lang('A dinner, the Seasons Menu for two or a morning in our kitchen, for someone you would like to see at our table.')),
        $el('section', 'py-5', lang('Vouchers'), array(
            $container(array($widget('voucher_catalog'))),
        ), $searchable('rt-vouchers', lang('gift, present, voucher, gift card, tasting menu, cooking class'))),
        $el('section', 'py-5 bg-body-tertiary', lang('How It Works'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $section_header(lang('Gift vouchers'), lang('How it works')),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), $voucher_steps),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'p-4 rounded-3 bg-body border', lang('Box'), array(
                            $heading('h3', lang('Using a voucher'), 'prt-display h5 mb-2'),
                            $para(lang('Name the voucher\'s code in the wishes of your reservation request or give it to your waiter. A voucher is valid for a year from the order and may be spent on food, wine and our events.'), 'text-body-secondary mb-3'),
                            $link(lang('Reserve a Table'), '{{page:reserve}}', 'btn btn-primary px-4'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);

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
// A voucher's page, then its reviews: only a guest who bought it writes one
// (includes/fn/reviews.php), with stars; the restaurant is told of each.
// The reviews fade in as they come into view.
$shop_pages[] = array_merge($shop_page('product', lang('product-detail'), lang('Product'), 'product_detail'), array(
    'tree'             => $page(array(
        $widget('product_detail'),
        $el('section', 'py-5 border-top', lang('Reviews'), array(
            $container(array(
                $row(array(
                    $col(array($widget('product_reviews')), '', '8'),
                ), '', 'center'),
            )),
        ), array('id' => 'rt-reviews', '_fx' => array('effect' => 'fade', 'trigger' => 'view'))),
    ), false),
    'search'           => true,
    'sitemap'          => true,
    'noindex'          => false,
    'meta_description' => lang('Product details, options, price and reviews.'),
    'comments'         => array('label' => lang('Review'), 'allow_new' => true, 'rating' => true, 'auto_publish' => true, 'show_date' => true,
                                'login' => true, 'notify_email' => '{{site_email}}'),
));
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

// A Bootstrap button component: a voucher card's Add to cart, which the
// listing wraps in the form that adds the product.
$shop_button = function ($text, $variant, $class = '', $extra = array()) {
    return array('type' => 'component', 'props' => array_merge(array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => $variant, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};

// A voucher's card of the listing: its icon, its name (the link to its
// page), its price, the reference price line a reduced price asks for, and
// Add to cart.
$voucher_card = function ($sample_key) use ($el, $link, $span, $col, $bind, $icon_tile, $shop_button, $vouchers, $money) {
    $v = $vouchers[$sample_key];
    return $col(array(
        $el('article', 'card h-100 shadow-sm prt-lift', lang('Product Card'), array(
            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                $icon_tile($v['icon'], 'align-self-start mb-3'),
                $el('h3', 'prt-display h5 mb-2 position-static', lang('Product Name'), array(
                    $link($v['title'], '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                        array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
                )),
                $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-3 mt-auto pt-3', lang('Buy Line'), array(
                    $el('div', 'col', lang('Price'), array(
                        $span($money($v['price']), 'prt-price fw-semibold fs-5', lang('Price'), $bind('__price_formatted')),
                        $el('div', 'pg-hide-if-empty small fw-normal text-body-secondary', lang('Reference Price'), array(
                            $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
                            $span($money($v['price']), '', lang('Price'), $bind('__reference_price')),
                        )),
                        pg_sw_stock_note(),
                    )),
                    $shop_button(lang('Add to cart'), 'primary', 'position-relative z-2 text-nowrap',
                        array('size' => 'sm', '_bindings' => array('action' => 'catalog_add_to_cart'))),
                )),
            )),
        )),
    ), '6', '4');
};

// A line of the receipt's totals, shown while its flag holds.
$shop_total_row = function ($name, $label, $token, $flag = '', $class = '', $style = 'text-align:right') use ($el, $span, $bind, $show_when, $mail_style) {
    return $el('tr', $class, $name, array(
        $el('td', 'ps-0' . ($class === '' ? ' text-body-secondary' : ''), lang('Label'), array($span($label, '', lang('Text')))),
        $el('td', 'pe-0 text-end', lang('Value'), array($span('$100.00', '', lang('Amount'), $bind($token))), $mail_style($style)),
    ), $flag !== '' ? $show_when($flag) : array());
};

$shop_widgets = array(

    // The vouchers on sale: the Gift Vouchers group's products, every one
    // on one page. The notice after an add links this shop's cart.
    'voucher_catalog' => array(
        'page'     => 'vouchers',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:vouchers}}',
            'group_navigation'         => 'variant_sets',
            'items_per_page'           => 24,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => lang('No gift vouchers on sale right now.'),
        ),
        'tree'     => $widget_root(array(
            $row(array($loop(array($voucher_card('gift100')))), '4'),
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
    // product's breadcrumb starts at the vouchers page.
    'product_detail' => array(
        'page'     => 'product',
        'requires' => 'ecommerce',
        'slug'     => lang('product-detail'),
        'config'   => array(
            'regionType'              => 'catalog_item_view',
            'product_group_id'        => 0,
            'next_page_id'            => '{{tab:cart}}',
            'catalog_listing_page_id' => '{{tab:vouchers}}',
            'catalog_root_label'      => lang('Gift Vouchers'),
            'not_found_message'       => lang('Product not found.'),
        ),
        'tree'     => 'starter',
    ),
    // A voucher's reviews (the comments widget reads the product in the
    // address): newest first, with stars; the restaurant's answer sits under
    // the review it answers.
    'product_reviews' => array(
        'page'     => 'product',
        'requires' => 'ecommerce',
        'slug'     => lang('reviews'),
        'config'   => array(
            'regionType' => 'comments',
            'order'      => 'newest',
            'featured'   => 'none',
            'layout'     => 'threaded',
            'max_depth'  => 1,
            'per_page'   => 10,
        ),
        'tree'     => $comment_thread(array(
            'title'     => lang('Guest reviews'),
            'empty'     => lang('No reviews yet. Given or received this one? Tell other guests what you think.'),
            'heading'   => lang('Review this voucher'),
            'label'     => lang('Your review'),
            'sign_in'   => lang('Sign in to write a review.'),
            'submit'    => lang('Submit review'),
            'watch_box' => lang('Notify me when a new review is added.'),
            'follow'    => lang('Notify me of new reviews'),
            'unfollow'  => lang('Stop notifying me'),
            'close'     => lang('Stop new reviews'),
            'reopen'    => lang('Allow new reviews'),
            'reply'     => true,
            'watch'     => true,
        )),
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

    // The receipt: the order's number and date, its vouchers, the totals,
    // the billing address, when the voucher comes and the way to reserve a
    // table with it.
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
                                $span($vouchers['gift100']['title'], 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #e7e5e4')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span('$100.00', '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #e7e5e4;text-align:right')),
                        )),
                    )),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
            $el('table', 'table table-sm mb-4', lang('Totals'), array(
                $el('tbody', '', lang('Rows'), array(
                    $shop_total_row(lang('Subtotal'), lang('Subtotal'), '__order_subtotal'),
                    $shop_total_row(lang('Discount'), lang('Discount'), '__order_discount', 'has_discount'),
                    $shop_total_row(lang('Tax'), lang('VAT'), '__order_tax', 'has_tax'),
                    $shop_total_row(lang('Total'), lang('Total'), '__order_total', '', 'fw-bold', 'text-align:right;font-weight:700'),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 24px')),
            $el('div', '', lang('Billing Address'), array(
                $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Billing Address'))),
                $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Jane Cooper')), $bind('__billing_address_html'))),
            ), $mail_style('margin:0 0 16px')),
            $mail_box(array(
                $el('p', 'fw-semibold mb-1', lang('Title'), array(), array_merge(array('text' => lang('Your voucher')), $mail_style('font-weight:600;margin:0 0 4px'))),
                $mail_para(lang('We send the voucher to this address within one working day, with its code, ready to print or to forward.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_para(lang('To spend it, name the code in a reservation request or give it to your waiter.'), 'mb-1', 'margin:0 0 4px'),
            $mail_button(lang('Reserve a Table'), '{{page:reserve}}'),
            $mail_para(lang('Your order and its receipt are also on the order page:'), 'small mb-1', 'margin:0 0 4px;font-size:13px'),
            $link(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^', 'small', array($attr('style', 'font-size:13px;color:#9f1239'))),
        )),
    ),
);

return array('pages' => $shop_pages, 'widgets' => $shop_widgets, 'catalog' => $catalog);
