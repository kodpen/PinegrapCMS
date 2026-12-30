<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Veterinary", its shop: the catalog (the Health Plans
 * group, a product for each plan of $plans that pays its year at once; the
 * Monthly Health Plans group, the same plans charged every month until the
 * owner cancels them under My Account; the Pet Care group, a product for
 * each item of $care_products), the shop page, the product page with its
 * reviews (stars), the favourites, the cart, checkout and order pages, the
 * order receipt e-mail, and the listings of the monthly plans on the home
 * and the health plans page. Included after parts.php and mail.php in the
 * same scope; returns array('pages' => ..., 'widgets' => ...,
 * 'catalog' => ...).
 *
 * Every page and widget here needs the shop: the public pages stand without
 * the two listings, and the footer and My Account link the favourites only
 * while the shop is on, so a site without it has no dead link.
 *
 * A plan's yearly product costs its monthly price times its months, per
 * currency, from parts.php's own $plans, so both products name the same
 * plan at the same rate. A plan bought online gives no membership access:
 * the reception books the first check, as for a sign-up request. A plan is
 * not shipped; the pet care products are.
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

// The pet care products, sold only with the shop. 'species' are the pets
// each one is for.
$care_products = array(
    'dental_kit' => array('icon' => 'bi-emoji-smile', 'species' => array('dog', 'cat'), 'featured' => true,
        'title' => lang('Pet Dental Care Kit'),
        'text'  => lang('A soft finger brush, a long brush and a meat-flavoured toothpaste, with our nurses\' guide to brushing at home.'),
        'price' => array('USD' => 19, 'EUR' => 17, 'GBP' => 15, 'TRY' => 620)),
    'calming'    => array('icon' => 'bi-moon-stars', 'species' => array('cat'), 'featured' => false,
        'title' => lang('Calming Diffuser for Cats'),
        'text'  => lang('A plug-in diffuser with a month\'s refill that helps a cat settle after a move, a visit or a new arrival.'),
        'price' => array('USD' => 29, 'EUR' => 26, 'GBP' => 23, 'TRY' => 950)),
    'hay_mix'    => array('icon' => 'bi-flower2', 'species' => array('small'), 'featured' => false,
        'title' => lang('Meadow Hay and Herb Mix'),
        'text'  => lang('Long-stemmed meadow hay with dried herbs, the food rabbits and guinea pigs need for healthy teeth.'),
        'price' => array('USD' => 12, 'EUR' => 11, 'GBP' => 9, 'TRY' => 390)),
    'carrier'    => array('icon' => 'bi-bag-heart', 'species' => array('cat', 'small'), 'featured' => false,
        'title' => lang('Top-Opening Pet Carrier'),
        'text'  => lang('A sturdy carrier that opens from the top, so a nervous cat or rabbit can be examined without being pulled out.'),
        'price' => array('USD' => 39, 'EUR' => 35, 'GBP' => 31, 'TRY' => 1290)),
);

// A plan's year, per currency: the monthly price times its months.
$plan_year_price = function ($key) use ($plans) {
    $out = array();
    foreach ($plans[$key]['price'] as $currency => $amount) $out[$currency] = $amount * $plans[$key]['months'];
    return $out;
};
// What a plan holds, in words: the products' description and the sample
// card's.
$plan_words = function ($key) use ($plans) {
    return $plans[$key]['text'] . ' ' . implode(' · ', $plans[$key]['points']) . '.';
};

// ── The catalog ─────────────────────────────────────────────────────────
// Made once when the template is first opened (_pg_tpl_catalog()): the
// Health Plans, Monthly Health Plans and Pet Care groups under the site's
// top group, each product found again by its SKU, in the order of the data.
$plan_products = array();
$monthly_products = array();
foreach ($plans as $key => $p) {
    $plan_products[] = array(
        'sku'         => $p['sku'],
        'title'       => $p['title'],
        'description' => $plan_words($key) . ' ' . sprintf(lang('%1$s, paid for twelve months at once.'), $plan_price($key)),
        'price'       => $plan_year_price($key),
        'shippable'   => false,
        'featured'    => $p['featured'],
        'keywords'    => lang('health plan, pet plan, preventive care, vaccination, wellness exam, flea, worm'),
    );
    // The same plan charged every month: the owner stops it from My
    // Subscriptions in My Account.
    $monthly_products[] = array(
        'sku'         => $p['sku'] . '-MONTHLY',
        'title'       => sprintf(lang('%s, Paid Monthly'), $p['title']),
        'description' => $plan_words($key) . ' ' . lang('Charged each month until you cancel it under My Account.'),
        'price'       => $p['price'],
        'shippable'   => false,
        'recurring'   => array('period' => 'Monthly'),
        'keywords'    => lang('monthly health plan, pet plan, subscription, preventive care, vaccination, wellness exam'),
    );
}
$care_shop_products = array();
foreach ($care_products as $key => $c) {
    $care_shop_products[] = array(
        'sku'         => 'VET-CARE-' . strtoupper(str_replace('_', '-', $key)),
        'title'       => $c['title'],
        'description' => $c['text'],
        'price'       => $c['price'],
        'featured'    => $c['featured'],
        'keywords'    => lang('pet care, pet supplies, dog, cat, rabbit, vet recommended'),
    );
}
$catalog = array(
    'folder'  => 'pinegrap_veterinary_catalog',
    // The Details tab of every product's page.
    'details' => array(
        lang('A health plan starts at your pet\'s first check: the reception calls within a working day to book it.'),
        lang('A plan paid monthly renews until you cancel it under My Account; a year paid at once does not renew.'),
        lang('Pet care products are chosen by our vets and nurses and sent within two working days, or wait for you at the reception.'),
    ),
    'groups'  => array(
        'plans' => array(
            'parent'      => 'root',
            'title'       => lang('Health Plans'),
            'description' => lang('A year of preventive care for your pet, paid at once.'),
            'products'    => $plan_products,
        ),
        'plans_monthly' => array(
            'parent'      => 'root',
            'title'       => lang('Monthly Health Plans'),
            'description' => lang('Preventive care for your pet, paid month by month until you cancel.'),
            'products'    => $monthly_products,
        ),
        'care'  => array(
            'parent'      => 'root',
            'title'       => lang('Pet Care Products'),
            'description' => lang('Everyday care our vets and nurses use and recommend.'),
            'products'    => $care_shop_products,
        ),
    ),
);

// ── Pages ───────────────────────────────────────────────────────────────

// How a plan bought online starts, in three steps.
$plan_shop_steps = array(
    $step(1, lang('Choose the plan'), lang('One plan for each pet; the plans page says which pets each plan is for.')),
    $step(2, lang('Pay the year online'), lang('The receipt comes by e-mail at once, with the order number.')),
    $step(3, lang('Book the first check'), lang('The reception calls within a working day; the plan runs for twelve months from that check.')),
);

$shop_pages[] = array(
    'key'              => 'shop',
    'requires'         => 'ecommerce',
    'name'             => lang('shop'),
    'folder'           => 'public',
    'title'            => lang('Shop'),
    'meta_description' => lang('Buy a year of a pet health plan online, and the dental kits, carriers and food our vets recommend.'),
    'tree'             => $page(array(
        $page_header(lang('Shop'), lang('A year of a health plan paid at once, and the everyday care our vets and nurses recommend.')),
        $el('section', 'py-5', lang('Health Plans'), array(
            $container(array(
                $section_header(lang('A year of care'), lang('Health Plans'), lang('Compare the plans'), '{{page:health_plans}}'),
                $widget('plan_catalog'),
            )),
        ), $searchable('vt-shop-plans', lang('buy a health plan, pay the year, pet plan, puppy, kitten, senior, rabbit'))),
        $el('section', 'py-5 bg-body-tertiary', lang('How It Works'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Buying a plan online'), 'pvt-display h3 mb-4'),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), $plan_shop_steps),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body border mb-4', lang('Box'), array(
                            $heading('h3', lang('Rather pay each month?'), 'pvt-display h5 mb-2'),
                            $para(lang('Every plan is also sold by the month on the health plans page, and renews until you cancel it under My Account.'), 'text-body-secondary mb-3'),
                            $link(lang('See the monthly plans'), '{{page:health_plans}}', 'btn btn-outline-primary px-4'),
                        )),
                        $el('div', 'p-4 rounded-4 bg-body border', lang('Box'), array(
                            $heading('h3', lang('Not sure what your pet needs?'), 'pvt-display h5 mb-2'),
                            $para(lang('Ask at your next visit: the vet checks the plan and the products fit your pet.'), 'text-body-secondary mb-3'),
                            $link(lang('Request an Appointment'), '{{page:appointment}}', 'btn btn-primary px-4'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $el('section', 'py-5', lang('Pet Care Products'), array(
            $container(array(
                $section_header(lang('Vet recommended'), lang('Pet Care Products')),
                $para(lang('Sent within two working days, or ready for you at the reception on your next visit.'), 'lead text-body-secondary mb-4'),
                $widget('care_catalog'),
            )),
        ), $searchable('vt-shop-care', lang('pet supplies, toothbrush, toothpaste, calming, diffuser, hay, rabbit food, carrier'))),
    )),
);

// The shop's own pages: a product's page, the cart, the checkout, the order
// and the favourites.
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
// A product: its page, then its reviews, which fade in as they come into
// view. Only an owner who bought the product writes a review
// (includes/fn/reviews.php), with stars; the practice is told of each one.
$shop_pages[] = array_merge($shop_page('product', lang('product-detail'), lang('Product'), 'product_detail'), array(
    'search'           => true,
    'sitemap'          => true,
    'noindex'          => false,
    'meta_description' => lang('Product details, options, price and reviews.'),
    'tree'             => $page(array(
        $widget('product_detail'),
        $el('section', 'py-5 border-top', lang('Reviews'), array(
            $container(array(
                $row(array(
                    $col(array($widget('product_reviews')), '', '8'),
                ), '', 'center'),
            )),
        ), array('id' => 'vt-reviews', '_fx' => array('effect' => 'fade', 'trigger' => 'view'))),
    ), false),
    'comments'         => array('label' => lang('Review'), 'allow_new' => true, 'rating' => true, 'auto_publish' => true, 'show_date' => true,
                                'login' => true, 'notify_email' => '{{site_email}}'),
));
$shop_pages[] = $shop_page('cart', lang('cart'), lang('Shopping Cart'), 'cart');
$shop_pages[] = $shop_page('checkout', lang('checkout'), lang('Checkout'), 'checkout');
$shop_pages[] = $shop_page('order', lang('order-summary'), lang('Order Summary'), 'order_view');
// The products a visitor kept with the heart of their cards.
$shop_pages[] = $shop_page('favourites', lang('favourites'), lang('Favourites'), 'wishlist');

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
$shop_button = function ($text, $variant, $class = '', $extra = array()) {
    return array('type' => 'component', 'props' => array_merge(array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => $variant, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};

// The heart that keeps a product among the visitor's favourites.
$shop_heart = function () use ($shop_button, $icon, $span) {
    $node = $shop_button('', 'secondary', 'position-absolute top-0 end-0 m-3 z-2 rounded-circle',
        array('btnType' => 'button', 'size' => 'sm', 'customName' => lang('Favourite'), '_bindings' => array('action' => 'catalog_wishlist')));
    $node['children'] = array(
        $icon('bi-heart', ''),
        $span(lang('Add to favourites'), 'visually-hidden', lang('Screen Reader Text')),
    );
    return $node;
};

// A product's card of a listing: an icon, its name (the link to its page),
// its description, its price, with what it is paid for (a month, a year)
// and the lowest price of the last 30 days while it is on offer, and Add to
// cart. The heart keeps it among the favourites.
$shop_card = function ($icon_name, $title, $text, $price, $unit = '', $lg = '3') use ($el, $link, $span, $col, $bind, $icon_tile, $shop_button, $shop_heart) {
    $amount = array($span($price, 'pvt-price fw-semibold fs-5', lang('Price'), $bind('__price_formatted')));
    if ($unit !== '') $amount[] = $span($unit, 'small text-body-secondary ms-1', lang('Unit'));
    return $col(array(
        $el('article', 'card h-100 border-0 shadow-sm rounded-4 pvt-lift', lang('Product Card'), array(
            $shop_heart(),
            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                $icon_tile($icon_name, 'align-self-start mb-3'),
                $el('h3', 'pvt-display h5 mb-2 position-static', lang('Product Name'), array(
                    $link($title, '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                        array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
                )),
                $el('div', 'small text-body-secondary', lang('Description'), array(), array_merge(array('text' => $text), $bind('__description'))),
                $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-3 mt-auto pt-3', lang('Buy Line'), array(
                    $el('div', '', lang('Price'), array(
                        $el('div', '', lang('Amount'), $amount),
                        $el('div', 'pg-hide-if-empty small text-body-secondary', lang('Reference Price'), array(
                            $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
                            $span($price, '', lang('Price'), $bind('__reference_price')),
                        )),
                        pg_sw_stock_note(),
                    )),
                    $shop_button(lang('Add to cart'), 'primary', 'position-relative z-2 text-nowrap',
                        array('size' => 'sm', '_bindings' => array('action' => 'catalog_add_to_cart'))),
                )),
            )),
        )),
    ), '6', $lg);
};

// The listing of one group on a page: every product at once, the notice after an
// add names this shop's cart.
$shop_listing = function ($page_key, $slug, $group, $empty, $card) use ($widget_root, $row, $loop) {
    return array(
        'page'     => $page_key,
        'requires' => 'ecommerce',
        'slug'     => $slug,
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:' . $group . '}}',
            'group_navigation'         => 'variant_sets',
            'items_per_page'           => 24,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => $empty,
        ),
        'tree'     => $widget_root(array(
            $row(array($loop(array($card))), '4'),
        )),
    );
};

// A line of the receipt's totals, shown while its flag holds.
$shop_total_row = function ($name, $label, $token, $flag = '', $class = '', $style = 'text-align:right') use ($el, $span, $bind, $show_when, $mail_style) {
    return $el('tr', $class, $name, array(
        $el('td', 'ps-0' . ($class === '' ? ' text-body-secondary' : ''), lang('Label'), array($span($label, '', lang('Text')))),
        $el('td', 'pe-0 text-end', lang('Value'), array($span('$45.00', '', lang('Amount'), $bind($token))), $mail_style($style)),
    ), $flag !== '' ? $show_when($flag) : array());
};

// An address of the receipt under its label.
$shop_address = function ($label, $token, $extra = array()) use ($el, $bind, $mail_style) {
    return $el('div', '', $label, array(
        $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => $label)),
        $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Jane Cooper')), $bind($token))),
    ), array_merge($mail_style('margin:0 0 16px'), $extra));
};

// The sample card of the monthly plans' two listings: the plan most owners
// choose.
$monthly_card = $shop_card($plans['adult']['icon'], sprintf(lang('%s, Paid Monthly'), $plans['adult']['title']),
    $plan_words('adult'), $money($plans['adult']['price']), lang('a month'));
$monthly_empty = lang('No monthly plans on sale online right now: send a sign-up request instead.');

$shop_widgets = array(

    // The plans and the pet care products on sale, each group in its own
    // listing. The sample cards are the plan most owners choose and the
    // dental kit.
    'plan_catalog' => $shop_listing('shop', lang('plan-catalog'), 'plans', lang('No health plans on sale online right now: send a sign-up request instead.'),
        $shop_card($plans['adult']['icon'], $plans['adult']['title'], $plan_words('adult'), $money($plan_year_price('adult')), lang('a year'))),
    'care_catalog' => $shop_listing('shop', lang('care-catalog'), 'care', lang('No pet care products on sale right now: ask at the reception.'),
        $shop_card($care_products['dental_kit']['icon'], $care_products['dental_kit']['title'],
            $care_products['dental_kit']['text'], $money($care_products['dental_kit']['price']))),

    // The monthly plans on the home and on the health plans page.
    'home_plans'       => $shop_listing('home', lang('monthly-plans'), 'plans_monthly', $monthly_empty, $monthly_card),
    'health_plan_list' => $shop_listing('health_plans', lang('health-plan-list'), 'plans_monthly', $monthly_empty, $monthly_card),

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
    // product's breadcrumb starts at the shop page.
    'product_detail' => array(
        'page'     => 'product',
        'requires' => 'ecommerce',
        'slug'     => lang('product-detail'),
        'config'   => array(
            'regionType'              => 'catalog_item_view',
            'product_group_id'        => 0,
            'next_page_id'            => '{{tab:cart}}',
            'catalog_listing_page_id' => '{{tab:shop}}',
            'catalog_root_label'      => lang('Shop'),
            'not_found_message'       => lang('Product not found.'),
        ),
        'tree'     => 'starter',
    ),
    // A product's reviews (the Comments widget reads the product in the
    // address): newest first, with stars; the practice's answer sits under
    // the review it answers. Every word says review, like the page's
    // comments label.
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
            'title'     => lang('Customer reviews'),
            'empty'     => lang('No reviews yet. Bought this for your pet? Tell other owners what you think.'),
            'heading'   => lang('Review this product'),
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

    // The visitor's favourites, added with the heart of the product cards.
    'wishlist' => array(
        'page'     => 'favourites',
        'requires' => 'ecommerce',
        'slug'     => lang('favourites'),
        'config'   => array('regionType' => 'wishlist', 'max_results' => 100, 'login_page_id' => '{{tab:login}}', 'shop_page_id' => '{{tab:shop}}'),
        'tree'     => 'starter',
    ),

    // The receipt: the order's number and date, its products, the totals,
    // the shipping address while something is sent, the billing address,
    // what comes next for a plan and for the products, and the way to an
    // appointment.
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
                                $span($plans['adult']['title'], 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #d1fae5')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span($money($plan_year_price('adult')), '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #d1fae5;text-align:right')),
                        )),
                    )),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
            $el('table', 'table table-sm mb-4', lang('Totals'), array(
                $el('tbody', '', lang('Rows'), array(
                    $shop_total_row(lang('Subtotal'), lang('Subtotal'), '__order_subtotal'),
                    $shop_total_row(lang('Discount'), lang('Discount'), '__order_discount', 'has_discount'),
                    $shop_total_row(lang('Shipping'), lang('Shipping'), '__order_shipping', 'has_shipping_cost'),
                    $shop_total_row(lang('Tax'), lang('VAT'), '__order_tax', 'has_tax'),
                    $shop_total_row(lang('Total'), lang('Total'), '__order_total', '', 'fw-bold', 'text-align:right;font-weight:700'),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 24px')),
            $shop_address(lang('Shipping Address'), '__shipping_address_html', $show_when('has_shipping')),
            $shop_address(lang('Billing Address'), '__billing_address_html'),
            $mail_box(array(
                $el('p', 'fw-semibold mb-1', lang('Title'), array(), array_merge(array('text' => lang('What comes next')), $mail_style('font-weight:600;margin:0 0 4px'))),
                $mail_para(lang('For a health plan, the reception calls within a working day to book your pet\'s first check. A plan paid monthly renews until you cancel it under My Account; a year paid at once runs for twelve months. Pet care products are sent within two working days, or wait for you at the reception.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_button(lang('Request an Appointment'), '{{page:appointment}}'),
            $mail_para(lang('Your order and its receipt are also on the order page:'), 'small mb-1', 'margin:0 0 4px;font-size:13px'),
            $link(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^', 'small', array($attr('style', 'font-size:13px;color:#047857'))),
        )),
    ),
);

return array('pages' => $shop_pages, 'widgets' => $shop_widgets, 'catalog' => $catalog);
