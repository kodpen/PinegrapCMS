<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "News Portal", its paid subscription: the catalog (the
 * Subscriptions group with a monthly and a yearly plan), the Subscribe
 * page that sells them, the product, cart, checkout and order pages and
 * the order receipt e-mail. Included by pinegrap-news.php in its own scope
 * once the pages and widgets above exist; returns
 * array('pages' => ..., 'widgets' => ..., 'catalog' => ...).
 *
 * A plan is a recurring product ('recurring', _pg_tpl_recurring_columns()):
 * the first order charges the first period and the store renews it each
 * period until the reader cancels it in My Account. The subscription pays
 * for the reporting; every article stays free to read, so the plans lock
 * nothing away and grant no folder.
 *
 * Every page and widget here needs the shop, and the shared parts link the
 * Subscribe page only while the site has it ($shop): a site without the
 * shop has none of them and no dead link.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$sub_pages = array();
$sub_widgets = array();

// The plans: the product's SKU, name, line, period, prices and the words
// its card shows under the price. The yearly plan is the featured one.
$sub_plans = array(
    'monthly' => array(
        'sku'      => 'PGN-1001',
        'title'    => lang('Monthly Subscription'),
        'text'     => lang('Support the newsroom every month and cancel whenever you like.'),
        'period'   => 'Monthly',
        'price'    => array('USD' => 8, 'TRY' => 280),
        'per'      => lang('a month'),
        'featured' => false,
    ),
    'yearly' => array(
        'sku'      => 'PGN-1002',
        'title'    => lang('Yearly Subscription'),
        'text'     => lang('A year of independent reporting for the price of ten months.'),
        'period'   => 'Yearly',
        'price'    => array('USD' => 80, 'TRY' => 2800),
        'per'      => lang('a year'),
        'featured' => true,
    ),
);

// ── The catalog ─────────────────────────────────────────────────────────
// Made once when the template is first opened (_pg_tpl_catalog()), each
// plan found again by its SKU.
$sub_products = array();
foreach ($sub_plans as $p) {
    $sub_products[] = array(
        'sku'          => $p['sku'],
        'title'        => $p['title'],
        'description'  => $p['text'],
        'price'        => $p['price'],
        'shippable'    => false,
        'recurring'    => array('period' => $p['period']),
        'featured'     => $p['featured'],
        'keywords'     => lang('subscription, subscribe, support, independent journalism'),
    );
}
$sub_catalog = array(
    'folder'  => 'pinegrap_news_catalog',
    // The Details tab of every product's page.
    'details' => array(
        lang('Renews each period until you cancel it in My Account; the subscription stops at the end of the period already paid.'),
        lang('Every article stays free to read: your subscription pays for the reporting.'),
    ),
    'groups'  => array(
        'subscriptions' => array(
            'parent'      => 'root',
            'title'       => lang('Subscriptions'),
            'description' => lang('Monthly and yearly subscriptions that pay for the newsroom\'s reporting.'),
            'products'    => $sub_products,
        ),
    ),
);

// A node with an interaction: played by the platform's script, which
// honours reduced motion.
$sub_fx = function ($node, $effect, $delay = 0) {
    $fx = array('effect' => $effect, 'trigger' => 'view');
    if ($delay > 0) $fx['delay'] = $delay;
    $node['props']['_fx'] = $fx;
    return $node;
};

// The sample price on a plan's card in the editor: the listing writes the
// product's own price on the site.
$sub_price = function ($key) use ($sub_plans) {
    $cur = (defined('BASE_CURRENCY_CODE') && strtoupper((string)BASE_CURRENCY_CODE) === 'TRY') ? 'TRY' : 'USD';
    $amount = $sub_plans[$key]['price'][$cur];
    return $cur === 'TRY' ? pg_money_placed(number_format($amount, 0, ',', '.'), '₺') : pg_money_placed(number_format($amount, 2), '$');
};

// ── The Subscribe page ──────────────────────────────────────────────────
// The newsroom's case first (what the money pays for, in the paper's own
// voice), the plans in the middle, then what stays free: the newsletter
// and the notifications.
$sub_paid_for = array(
    array('bi-geo-alt', lang('Reporters in the city'), lang('Reporters at the council, the courts and the schools, every working day.')),
    array('bi-search', lang('Investigations'), lang('Months spent on one story when a story needs it, with the lawyers to stand by it.')),
    array('bi-patch-check', lang('Fact-checking'), lang('An editor checks every article before it is published, and corrects it in the open.')),
);
$sub_paid_cols = array();
$n = 0;
foreach ($sub_paid_for as $f) {
    $sub_paid_cols[] = $col(array($sub_fx($el('div', 'h-100 ps-3 border-start border-3 border-primary', $f[1], array(
        $icon($f[0], 'fs-3 text-primary d-block mb-2'),
        $heading('h3', $f[1], 'h5 fw-bold mb-1'),
        $para($f[2], 'small text-body-secondary mb-0'),
    )), 'fade', 100 * $n++)), '4');
}

$sub_pages[] = array(
    'key'              => 'subscribe',
    'requires'         => 'ecommerce',
    'name'             => lang('subscribe'),
    'folder'           => 'public',
    'title'            => lang('Subscribe'),
    'meta_description' => lang('Subscribe to the newsroom: a monthly or yearly subscription pays for independent reporting, and every article stays free to read.'),
    'tree'             => $page(array(
        $page_header(lang('Subscribe'), lang('Independent reporting costs money. A subscription pays for it, and every article stays free for everyone to read.')),
        $band(lang('What It Pays For'), array(
            $sec_head(lang('What your subscription pays for')),
            $row($sub_paid_cols, '4', '', 'g-lg-5'),
        ), 'py-4 py-lg-5', array('id' => 'paid-for')),
        $band(lang('Plans'), array(
            $sec_head(lang('Choose a plan')),
            $widget('subscription_plans'),
            $para(lang('Renews each period until you cancel; cancel in My Account at any time and keep reading to the end of the period you paid for.'), 'small text-body-secondary mt-3 mb-0'),
        ), 'py-4 py-lg-5 bg-body-tertiary', array('id' => 'plans')),
        $band(lang('Free to Read'), array(
            $row(array(
                $col(array(
                    $side_card(lang('Newsletter'), lang('The Morning Briefing'), array(
                        $para(lang('The top stories of the day in your inbox every morning, free.'), 'small text-body-secondary mb-3'),
                        $link(lang('Sign up for the newsletter'), '{{page:newsletter}}', 'btn btn-sm btn-secondary'),
                    ), 'p-4 border bg-body h-100'),
                ), '6'),
                $col(array(
                    $side_card(lang('Notifications'), lang('Breaking news on this device'), array(
                        $para(lang('One notification when a big story breaks. No account and no e-mail address.'), 'small text-body-secondary mb-3'),
                        $link(lang('Turn on notifications'), '{{page:newsletter}}#notify', 'btn btn-sm btn-secondary'),
                    ), 'p-4 border bg-body h-100'),
                ), '6'),
            ), '4'),
        ), 'py-4 py-lg-5'),
    )),
);

// The shop's own pages: a plan's page, the cart, the checkout and the
// order.
$sub_shop_page = function ($key, $name, $title, $widget_key) use ($page, $widget) {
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
$sub_pages[] = array_merge($sub_shop_page('product', lang('product-detail'), lang('Product'), 'product_detail'),
    array('search' => true, 'sitemap' => true, 'noindex' => false, 'meta_description' => lang('Product details, options and price.')));
$sub_pages[] = $sub_shop_page('cart', lang('cart'), lang('Shopping Cart'), 'cart');
$sub_pages[] = $sub_shop_page('checkout', lang('checkout'), lang('Checkout'), 'checkout');
$sub_pages[] = $sub_shop_page('order', lang('order-summary'), lang('Order Summary'), 'order_view');

// The order receipt, sent to the billing address when an order is placed.
$sub_pages[] = array_merge($mail_settings, array(
    'key'      => 'email_order',
    'requires' => 'ecommerce',
    'name'     => lang('email-order-receipt'),
    'title'    => lang('Order Receipt E-mail'),
    'tree'     => $mail_page(array($widget('email_order'))),
));

// ── Widgets ─────────────────────────────────────────────────────────────

// A plan's card: its name (the link to its page), the renewal line, the
// price with the reference price line under it (left out for a plan without
// one) and Subscribe, which the listing wraps in the form that adds it.
$sub_card = function ($key) use ($el, $link, $span, $col, $para, $bind, $icon, $sub_plans, $sub_price, $sub_fx) {
    $p = $sub_plans[$key];
    return $col(array($sub_fx($el('article', 'card h-100 border-0 shadow-sm', lang('Product Card'), array(
        $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
            $icon('bi-newspaper', 'fs-2 text-primary mb-3'),
            $el('h3', 'h4 fw-bold mb-2 position-static', lang('Product Name'), array(
                $link($p['title'], '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                    array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
            )),
            $para(lang('Renews until you cancel.'), 'small text-body-secondary mb-0'),
            $el('div', 'd-flex align-items-center justify-content-between gap-3 mt-auto pt-4', lang('Buy Line'), array(
                $el('div', 'fw-bold fs-4', lang('Price'), array(
                    $span($sub_price($key), '', lang('Price'), $bind('__price_formatted')),
                    $el('div', 'pg-hide-if-empty fs-6 fw-normal text-body-secondary', lang('Reference Price'), array(
                        $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
                        $span($sub_price($key), '', lang('Price'), $bind('__reference_price')),
                    )),
                    pg_sw_stock_note(),
                )),
                array('type' => 'component', 'props' => array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
                    'variant' => 'primary', 'text' => lang('Subscribe'), 'cssClass' => 'position-relative z-2 text-nowrap px-4',
                    '_bindings' => array('action' => 'catalog_add_to_cart')), 'children' => array()),
            )),
        )),
    )), 'slide-up')), '6');
};

// The plans on sale. The notice after an add leads to the cart.
$sub_widgets['subscription_plans'] = array(
    'page'     => 'subscribe',
    'requires' => 'ecommerce',
    'slug'     => lang('catalog'),
    'config'   => array(
        'regionType'               => 'catalog_listing',
        'product_group_id'         => '{{product_group:subscriptions}}',
        'group_navigation'         => 'variant_sets',
        'items_per_page'           => 12,
        'order_by_field'           => 'sort_order',
        'order_by_direction'       => 'ASC',
        'detail_page_id'           => '{{tab:product}}',
        'add_to_cart_stay_on_page' => false,
        'add_to_cart_next_page_id' => '{{tab:cart}}',
        'empty_message'            => lang('No subscriptions on sale right now. The Morning Briefing is free.'),
    ),
    'tree'     => $widget_root(array(
        $row(array($loop(array($sub_card('yearly')))), '4', 'center'),
    )),
);

// The shop's pages draw the editor's own layouts for their kinds.
$sub_widgets['product_detail'] = array(
    'page'     => 'product',
    'requires' => 'ecommerce',
    'slug'     => lang('product-detail'),
    'config'   => array(
        'regionType'              => 'catalog_item_view',
        'product_group_id'        => 0,
        'next_page_id'            => '{{tab:cart}}',
        'catalog_listing_page_id' => '{{tab:subscribe}}',
        'not_found_message'       => lang('Product not found.'),
    ),
    'tree'     => 'starter',
);
$sub_widgets['cart'] = array(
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
);
$sub_widgets['checkout'] = array(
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
);
$sub_widgets['order_view'] = array(
    'page'     => 'order',
    'requires' => 'ecommerce',
    'slug'     => lang('order'),
    'config'   => array('regionType' => 'order_view', 'date_format' => ''),
    'tree'     => 'starter',
    'starter_add' => array(array('after' => '__item_short_description', 'nodes' => array(pg_sw_order_event_lines()))),
);

// A line of the receipt's totals, shown while its flag holds.
$sub_total_row = function ($label, $token, $flag = '', $class = '', $style = 'text-align:right') use ($el, $span, $bind, $show_when, $mail_style) {
    return $el('tr', $class, $label, array(
        $el('td', 'ps-0' . ($class === '' ? ' text-body-secondary' : ''), lang('Label'), array($span($label, '', lang('Text')))),
        $el('td', 'pe-0 text-end', lang('Value'), array($span('$80.00', '', lang('Amount'), $bind($token))), $mail_style($style)),
    ), $flag !== '' ? $show_when($flag) : array());
};

// The receipt: the order's number and date, its plans, the totals, the
// billing address, and where the reader manages the subscription.
$sub_widgets['email_order'] = array(
    'page'     => 'email_order',
    'requires' => 'ecommerce',
    'slug'     => lang('order'),
    'config'   => array('regionType' => 'order_view', 'date_format' => ''),
    'tree'     => $widget_root(array(
        $mail_heading(lang('Thank you for subscribing')),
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
                            $span($sub_plans['yearly']['title'], 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                            $span(' × ', 'text-body-secondary', lang('Text')),
                            $span('1', '', lang('Quantity'), $bind('__item_qty')),
                            pg_sw_order_event_lines(true),
                        ), $mail_style('padding:8px 0;border-bottom:1px solid #d8dfe9')),
                        $el('td', 'pe-0 text-end', lang('Total'), array(
                            $span('$80.00', '', lang('Amount'), $bind('__item_total')),
                        ), $mail_style('padding:8px 0;border-bottom:1px solid #d8dfe9;text-align:right')),
                    )),
                )),
            )),
        ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
        $el('table', 'table table-sm mb-4', lang('Totals'), array(
            $el('tbody', '', lang('Rows'), array(
                $sub_total_row(lang('Subtotal'), '__order_subtotal'),
                $sub_total_row(lang('Discount'), '__order_discount', 'has_discount'),
                $sub_total_row(lang('VAT'), '__order_tax', 'has_tax'),
                $sub_total_row(lang('Total'), '__order_total', '', 'fw-bold', 'text-align:right;font-weight:700'),
            )),
        ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 24px')),
        $el('div', '', lang('Billing Address'), array(
            $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Billing Address'))),
            $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Jane Cooper, Sample Street 1, Istanbul')), $bind('__billing_address_html'))),
        ), $mail_style('margin:0 0 16px')),
        $mail_box(array(
            $el('p', 'fw-semibold mb-1', lang('Title'), array(), array_merge(array('text' => lang('Your subscription')), $mail_style('font-weight:600;margin:0 0 4px'))),
            $mail_para(lang('It renews each period until you cancel it. Pause it, cancel it or change the card in My Account.'), 'mb-0', 'margin:0'),
        ), lang('Next Step')),
        $mail_button(lang('Go to My Account'), '{{page:my_account}}'),
        $mail_para(lang('Your order and its receipt are also on the order page:'), 'small mb-1', 'margin:0 0 4px;font-size:13px'),
        $link(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^', 'small', array($attr('style', 'font-size:13px;color:#0047ab'))),
    )),
);

return array('pages' => $sub_pages, 'widgets' => $sub_widgets, 'catalog' => $sub_catalog);
