<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Phone Launch Site", its shop: the catalog (the Phones
 * group, a product for each model and storage size, and the Accessories
 * group), the buy page, the accessories page, the product, cart, checkout
 * and order pages and the order receipt e-mail. Included after parts.php
 * and mail.php in the same scope; returns array('pages' => ...,
 * 'widgets' => ..., 'catalog' => ...).
 *
 * The buy page always stands: every model with its storage sizes and
 * colours, what each order comes with, and the ways on without the shop
 * (the launch list, a trade-in quote, a question). With the shop each
 * model's sizes and the accessories are on sale there, each with its price
 * and Add to cart; the accessories page, the shop pages and the receipt
 * need the shop.
 *
 * The products are made at $phone_prices and the accessories' own prices
 * (parts.php). Every price a page shows is a listing's, the model cards'
 * and the tables' "From" prices too, so the page and the cart show one
 * amount after a price is changed or an offer starts.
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
// Phones and Accessories groups under the site's top group and a group for
// each model under Phones, each product found again by its SKU. A phone is
// one product per model and storage size (ORBIT-<MODEL>-<GB>) in its
// model's group, which the model's listings read; the colour is not a
// variant: every colour costs the same and the description names them.
$colour_names = array();
foreach ($colours as $c) $colour_names[] = $c['name'];
$colour_line = sprintf(lang('Comes in %s, all at the same price; we confirm your colour by e-mail before the phone ships.'), implode(', ', $colour_names));

$phone_groups = array();
foreach ($models as $key => $m) {
    $products = array();
    foreach ($m['storage'] as $gb) {
        $products[] = array(
            'sku'         => $phone_sku($key, $gb),
            'title'       => sprintf(lang('%1$s, %2$s'), $m['name'], $storage_sizes[$gb]),
            'description' => $m['text'] . ' ' . $colour_line,
            'price'       => $phone_prices[$key][$gb],
            'featured'    => $m['featured'],
            'keywords'    => lang('phone, smartphone, Orbit'),
        );
    }
    $phone_groups['phone_' . $key] = array(
        'parent'      => 'phones',
        'title'       => $m['name'],
        'description' => $m['text'],
        'sort_order'  => count($phone_groups) + 1,
        'products'    => $products,
    );
}
$accessory_products = array();
foreach ($accessories as $a) {
    $accessory_products[] = array(
        'sku'         => $a['sku'],
        'image'       => $a['image'],
        'title'       => $a['title'],
        'description' => $a['text'],
        'price'       => $a['price'],
    );
}
$catalog = array(
    'folder'  => 'pinegrap_launch_catalog',
    // The Details tab of every product's page.
    'details' => array(
        lang('Free tracked delivery in recycled packaging.'),
        lang('Easy returns, two years of warranty.'),
    ),
    'groups'  => array_merge(array(
        'phones' => array(
            'parent'      => 'root',
            'title'       => lang('Phones'),
            'description' => lang('Every Orbit model in every storage size.'),
            'products'    => array(),
        ),
    ), $phone_groups, array(
        'accessories' => array(
            'parent'      => 'root',
            'title'       => lang('Accessories'),
            'description' => lang('Cases, chargers and earbuds made for Orbit.'),
            'products'    => $accessory_products,
        ),
    )),
);

// ── Pages ───────────────────────────────────────────────────────────────

// A model on the buy page, at its own anchor (#buy-<model>, where the model
// cards lead): its render, its line, its storage sizes on sale (the shop's
// listing, left out without the shop), the colours, and the ways on that
// stand without the shop.
$buy_model = function ($key) use ($el, $heading, $para, $link, $image, $span, $icon, $container, $row, $col, $attr, $widget,
                                  $models, $storage_sizes, $render, $swatches, $searchable) {
    $m = $models[$key];
    $sizes = array();
    foreach ($m['storage'] as $gb) $sizes[] = $storage_sizes[$gb];
    $title = array();
    if ($m['featured']) $title[] = $span(lang('Most chosen'), 'badge text-bg-primary mb-2', lang('Badge'));
    $title[] = $heading('h2', $m['name'], 'h3 fw-semibold mb-1');
    $title[] = $para($m['tagline'], 'lead text-body-secondary mb-3');

    return $el('section', 'py-5 border-bottom', $m['name'], array(
        $container(array(
            $row(array(
                $col(array(
                    $el('div', 'ratio ratio-4x3 bg-body-tertiary rounded-4 overflow-hidden', lang('Picture Frame'), array(
                        $image($render($m['name'], 800, 600), $m['name'], 'object-fit-contain p-4'),
                    )),
                ), '', '6'),
                $col(array_merge($title, array(
                    $para($m['text'], 'text-body-secondary mb-2'),
                    $el('p', 'small mb-4', lang('Storage'), array(
                        $span(lang('Storage') . ': ', 'text-body-secondary', lang('Label')),
                        $span(implode(' · ', $sizes), 'fw-semibold', lang('Text')),
                    )),
                    $widget('buy_' . $key),
                    $el('h3', 'h6 fw-semibold mb-3', lang('Colours'), array(), array('text' => lang('Every colour, the same price'))),
                    $swatches('d-flex flex-wrap gap-4 mb-4'),
                    $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                        $link(lang('Get a trade-in quote'), '{{page:tradein}}?model=' . $key, 'btn btn-outline-secondary px-4'),
                        $el('a', 'btn btn-outline-secondary px-4 d-inline-flex align-items-center gap-2', lang('Link'), array(
                            $icon('bi-bell'),
                            $span(lang('Hear first'), '', lang('Link Text')),
                        ), array('href' => '{{page:newsletter}}')),
                    )),
                )), '', '6'),
            ), '4', '', 'g-lg-5 align-items-center'),
        )),
    ), array_merge($searchable('buy-' . $key, lang('price, buy, storage, colour, order')), array('_attrs' => array($attr('aria-label', $m['name'])))));
};

$buy_models = array();
foreach (array_keys($models) as $key) $buy_models[] = $buy_model($key);

// What every order comes with.
$promise_cols = array();
foreach ($buy_promises as $p) {
    $promise_cols[] = $col(array(
        $el('div', 'd-flex align-items-start gap-3 tpl-large-wrap', $p['title'], array(
            $icon_tile($p['icon']),
            $el('div', 'tpl-large-fit', lang('Text'), array(
                $heading('h3', $p['title'], 'h6 fw-semibold mb-1'),
                $para($p['text'], 'small text-body-secondary mb-0'),
            )),
        )),
    ), '6', '3');
}

$shop_pages[] = array(
    'key'              => 'buy',
    'name'             => lang('buy'),
    'folder'           => 'public',
    'title'            => lang('Buy Orbit'),
    'meta_description' => lang('Every Orbit model with its storage sizes and prices, the four colours, what each order comes with, and the accessories.'),
    'tree'             => $page(array(
        $page_header(lang('Buy Orbit'), lang('Three sizes of one phone. Pick a model and its storage; every colour costs the same.'), array(
            $el('nav', 'd-flex flex-wrap gap-2 mt-4', lang('Models'), array(
                $link($models['mini']['name'], '#buy-mini', 'btn btn-sm btn-outline-secondary px-3'),
                $link($models['one']['name'], '#buy-one', 'btn btn-sm btn-outline-secondary px-3'),
                $link($models['plus']['name'], '#buy-plus', 'btn btn-sm btn-outline-secondary px-3'),
                $link(lang('Accessories'), '#accessories', 'btn btn-sm btn-outline-secondary px-3'),
            ), array('_attrs' => array($attr('aria-label', lang('On this page'))))),
        )),
        $el('div', '', lang('Models'), $buy_models),
        $el('section', 'py-5 bg-body-tertiary', lang('With Every Order'), array(
            $container(array(
                $section_header(lang('With every order'), lang('What comes with your Orbit')),
                $row($promise_cols, '4'),
            )),
        )),
        $el('section', 'py-5', lang('Accessories'), array(
            $container(array(
                $section_header(lang('Made for Orbit'), lang('Accessories'), lang('Compare Models'), '{{page:compare}}'),
                $para(lang('Cases, chargers, a charging stand, earbuds and screen glass made for Orbit.'), 'text-body-secondary mb-4'),
                // The accessories on sale; left out on a site without the shop.
                $widget('accessory_catalog'),
            )),
        ), $searchable('accessories', lang('case, charger, earbuds, screen protector, accessories'))),
        $el('section', 'pb-5', lang('Not Ready Yet'), array(
            $container(array(
                $el('div', 'd-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 p-4 rounded-4 border', lang('Box'), array(
                    $el('div', '', lang('Text'), array(
                        $heading('h2', lang('Not ready to order?'), 'h5 fw-semibold mb-1'),
                        $para(lang('Join the launch list for offers and stock news, or ask us anything about the phone.'), 'text-body-secondary mb-0'),
                    )),
                    $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                        $link(lang('Join the launch list'), '{{page:newsletter}}', 'btn btn-primary px-4'),
                        $link(lang('Contact us'), '{{page:contact}}', 'btn btn-outline-secondary px-4'),
                    )),
                )),
            )),
        )),
    )),
);

// The accessories on sale, a page of the shop.
$shop_pages[] = array(
    'key'              => 'accessories',
    'requires'         => 'ecommerce',
    'name'             => lang('accessories'),
    'folder'           => 'public',
    'title'            => lang('Accessories'),
    'meta_description' => lang('Cases, chargers, a charging stand, earbuds and screen glass made for Orbit.'),
    'tree'             => $page(array(
        $page_header(lang('Accessories'), lang('Made for Orbit, in the same recycled materials and the same colours.')),
        $el('section', 'py-5', lang('Products'), array(
            $container(array($widget('accessory_catalog'))),
        )),
        $shared('launch_band'),
    )),
);

// The shop's own pages: a product's page, the cart, the checkout and the
// order.
$shop_page = function ($key, $name, $title, $widget_key, $more = array()) use ($page, $widget) {
    return array(
        'key'      => $key,
        'requires' => 'ecommerce',
        'name'     => $name,
        'folder'   => 'public',
        'title'    => $title,
        'search'   => false,
        'sitemap'  => false,
        'noindex'  => true,
        'tree'     => $page(array_merge(array($widget($widget_key)), $more), false),
    );
};
// Under the product, the reviews and the questions of the product the
// address names. Only a customer who bought it reviews it, with stars
// (includes/fn/reviews.php); anyone signed in may ask.
$product_thread = function ($name, $id, $widget_key) use ($el, $container, $row, $col, $widget) {
    return $el('section', 'py-5 border-top', $name, array(
        $container(array($row(array($col(array($widget($widget_key)), '', '8')), '', 'center'))),
    ), array('id' => $id));
};
$shop_pages[] = array_merge(
    $shop_page('product', lang('product-detail'), lang('Product'), 'product_detail', array(
        $product_thread(lang('Reviews'), 'reviews', 'product_reviews'),
        $product_thread(lang('Questions'), 'questions', 'product_questions'),
    )),
    array('search' => true, 'sitemap' => true, 'noindex' => false, 'meta_description' => lang('Product details, options and price.'),
          'comments' => array('label' => lang('Review'), 'allow_new' => true, 'rating' => true, 'auto_publish' => true, 'show_date' => true, 'login' => true,
                              'notify_email' => '{{site_email}}')));
$shop_pages[] = $shop_page('cart', lang('cart'), lang('Shopping Cart'), 'cart');
$shop_pages[] = $shop_page('checkout', lang('checkout'), lang('Checkout'), 'checkout');
// Under the order, the parcel lookup, for a customer who ordered without an
// account.
$shop_pages[] = $shop_page('order', lang('order-summary'), lang('Order Summary'), 'order_view', array(
    $el('section', 'pb-5', lang('Track Your Shipment'), array(
        $container(array(
            $el('a', 'btn btn-outline-secondary d-inline-flex align-items-center gap-2 px-4', lang('Link'), array(
                $icon('bi-truck'),
                $span(lang('Track Your Shipment'), '', lang('Link Text')),
            ), array('href' => $track_url)),
        )),
    )),
));

// The order receipt, sent to the billing address when an order is placed.
$shop_pages[] = array_merge($mail_settings, array(
    'key'      => 'email_order',
    'requires' => 'ecommerce',
    'name'     => lang('email-order-receipt'),
    'title'    => lang('Order Receipt E-mail'),
    'tree'     => $mail_page(array($widget('email_order'))),
));

// ── Widgets ─────────────────────────────────────────────────────────────

// A Bootstrap button component: a product card's Add to cart, which the
// listing wraps in the form that adds the product.
$shop_button = function ($text, $variant, $class = '', $extra = array()) {
    return array('type' => 'component', 'props' => array_merge(array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => $variant, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};

// A product's price, and under it the reference price the shop's rule names
// (the lowest price of the last days while an offer lowers the price, or
// the regular price); the line is left out for a product without one.
// $before and $after are the words around the price.
$shop_price = function ($sample, $class, $before = '', $after = '') use ($el, $span, $bind) {
    $line = array();
    if ($before !== '') $line[] = $span($before, '', lang('Text'));
    $line[] = $span($sample, '', lang('Price'), $bind('__price_formatted'));
    if ($after !== '') $line[] = $span($after, '', lang('Text'));
    return $el('div', '', lang('Price'), array(
        $el('div', $class, lang('Price'), $line),
        $el('div', 'pg-hide-if-empty small fw-normal text-body-secondary', lang('Reference Price'), array(
            $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
            $span($sample, '', lang('Price'), $bind('__reference_price')),
        )),
        pg_sw_stock_note(),
    ));
};
$shop_add = $shop_button(lang('Add to cart'), 'primary', 'position-relative z-2 text-nowrap',
    array('size' => 'sm', '_bindings' => array('action' => 'catalog_add_to_cart')));

// An accessory's card: its picture where the product has one, its name (the
// link to its page), its line, its price and Add to cart.
$accessory_card = $col(array(
    $el('div', 'card h-100 shadow-sm rounded-4 overflow-hidden plx-lift', lang('Product Card'), array(
        $el('div', 'ratio ratio-4x3 bg-body-tertiary', lang('Picture Frame'), array(
            $image($render($accessories['case']['title'], 1200, 900), $accessories['case']['title'], 'object-fit-cover', array(
                '_attrs'    => array($attr('loading', 'lazy')),
                '_bindings' => array('src' => '__image_url', 'alt' => '__short_description'))),
        ), $show_when('catalog_item_has_image')),
        $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
            $el('h3', 'h6 fw-semibold mb-2 position-static', lang('Product Name'), array(
                $link($accessories['case']['title'], '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                    array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
            )),
            $el('div', 'plx-card-text small text-body-secondary mb-3', lang('Description'), array(),
                array('text' => $accessories['case']['text'], '_bindings' => array('text' => '__description'))),
            $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mt-auto', lang('Price and Button'), array(
                $shop_price($money($accessories['case']['price']), 'fw-semibold plx-price'),
                $shop_add,
            )),
        )),
    )),
), '6', '4');

// A storage size on sale, one line of its model's list: the phone's name
// (the link to its page, with its reviews and questions), its price and Add
// to cart.
$size_line = function ($key) use ($el, $link, $models, $storage_sizes, $phone_prices, $money, $shop_price, $shop_add) {
    $gb = $models[$key]['storage'][0];
    return $el('div', 'd-flex flex-wrap align-items-center justify-content-between column-gap-3 row-gap-2 py-3 border-top', lang('Storage'), array(
        $link(sprintf(lang('%1$s, %2$s'), $models[$key]['name'], $storage_sizes[$gb]), '#', 'fw-semibold link-body-emphasis', array(),
            array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
        $el('div', 'd-flex align-items-center gap-3 ms-auto', lang('Price and Button'), array(
            $shop_price($money($phone_prices[$key][$gb]), 'text-end fw-semibold plx-price'),
            $shop_add,
        )),
    ));
};

// A listing of one group of the catalog, every product on one page. The
// notice after an add links this shop's cart.
$shop_listing = function ($group, $empty, $more = array()) {
    return array_merge(array(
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
    ), $more);
};

// A line of the receipt's totals, shown while its flag holds.
$shop_total_row = function ($name, $label, $token, $flag = '', $class = '', $style = 'text-align:right') use ($el, $span, $bind, $show_when, $mail_style) {
    return $el('tr', $class, $name, array(
        $el('td', 'ps-0' . ($class === '' ? ' text-body-secondary' : ''), lang('Label'), array($span($label, '', lang('Text')))),
        $el('td', 'pe-0 text-end', lang('Value'), array($span('$899.00', '', lang('Amount'), $bind($token))), $mail_style($style)),
    ), $flag !== '' ? $show_when($flag) : array());
};

$sample_phone = sprintf(lang('%1$s, %2$s'), $models['one']['name'], $storage_sizes['256']);

$shop_widgets = array();
foreach ($models as $key => $m) {
    // The model's sizes on sale, on the buy page.
    $shop_widgets['buy_' . $key] = array(
        'page'     => 'buy',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => $shop_listing('phone_' . $key, lang('No phones on sale right now.')),
        'tree'     => $widget_root(array(
            $el('div', 'mb-4', lang('Prices'), array(
                $el('h3', 'h6 fw-semibold mb-3', lang('Title'), array(), array('text' => lang('Choose your storage'))),
                $el('div', 'border-bottom', lang('Products'), array($loop(array($size_line($key))))),
                $para(lang('We confirm your colour by e-mail before the phone ships.'), 'small text-body-secondary mt-2 mb-0'),
            )),
        )),
    );
    // The model's "From" price wherever a page names it: its cheapest size.
    // Placed on several pages; it names the page it leads to. A blank empty
    // message, so with no size on sale the box goes and no sentence stands
    // in the middle of a card or a table's head.
    $from = explode('%s', lang('From %s')) + array('', '');
    $shop_widgets['price_' . $key] = array(
        'page'     => 'buy',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => $shop_listing('phone_' . $key, ' ', array('group_navigation' => 'none', 'items_per_page' => 1, 'max_results' => 1, 'order_by_field' => 'price')),
        'tree'     => $widget_root(array(
            $el('div', 'pg-hide-if-empty', lang('Price'), array(
                $loop(array($shop_price($money($phone_prices[$key][$m['storage'][0]]), '', $from[0], $from[1]))),
            )),
        )),
    );
}

$shop_widgets += array(

    // The accessories on sale, on their page and on the buy page.
    'accessory_catalog' => array(
        'page'     => 'accessories',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => $shop_listing('accessories', lang('No accessories on sale right now.')),
        'tree'     => $widget_root(array($row(array($loop(array($accessory_card))), '4'))),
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
    // product's breadcrumb starts at the buy page.
    'product_detail' => array(
        'page'     => 'product',
        'requires' => 'ecommerce',
        'slug'     => lang('product-detail'),
        'config'   => array(
            'regionType'              => 'catalog_item_view',
            'product_group_id'        => 0,
            'next_page_id'            => '{{tab:cart}}',
            'catalog_listing_page_id' => '{{tab:buy}}',
            'catalog_root_label'      => lang('Buy Orbit'),
            'not_found_message'       => lang('Product not found.'),
        ),
        'tree'     => 'starter',
    ),
    // The product's reviews: newest first, never pinned, a reply under the
    // review it answers.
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
            'title'     => lang('Reviews'),
            'empty'     => lang('No reviews yet. Be the first to review this product.'),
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
    // The product's questions (includes/fn/product_questions.php): a second
    // Comments widget that shows only questions, answered by the staff.
    'product_questions' => array(
        'page'     => 'product',
        'requires' => 'ecommerce',
        'slug'     => lang('questions'),
        'config'   => array(
            'regionType' => 'comments',
            'shows'      => 'questions',
            'order'      => 'newest',
            'featured'   => 'none',
            'layout'     => 'threaded',
            'max_depth'  => 1,
            'per_page'   => 10,
        ),
        'tree'     => $comment_thread(array(
            'title'     => lang('Questions and answers'),
            'empty'     => lang('No questions yet. Ask the first one about this product.'),
            'heading'   => lang('Ask a question'),
            'label'     => lang('Your question'),
            'sign_in'   => lang('Sign in to ask a question.'),
            'submit'    => lang('Send question'),
            'watch_box' => lang('Notify me when a new question is asked.'),
            'follow'    => lang('Notify me of new questions'),
            'unfollow'  => lang('Stop notifying me'),
            'close'     => lang('Stop new questions'),
            'reopen'    => lang('Allow new questions'),
            'reply'     => true,
            'watch'     => false,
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

    // The receipt: the order's number and date, its products, the totals,
    // the shipping and billing addresses, the colour note and the way to a
    // trade-in quote for the old phone.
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
                                $span($sample_phone, 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #ede9fe')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span('$899.00', '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #ede9fe;text-align:right')),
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
            $el('div', '', lang('Shipping Address'), array(
                $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Shipping Address'))),
                $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Jane Cooper')), $bind('__shipping_address_html'))),
            ), array_merge($mail_style('margin:0 0 16px'), $show_when('has_shipping'))),
            $el('div', '', lang('Billing Address'), array(
                $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Billing Address'))),
                $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Jane Cooper')), $bind('__billing_address_html'))),
            ), $mail_style('margin:0 0 16px')),
            $mail_box(array(
                $el('p', 'fw-semibold mb-1', lang('Title'), array(), array_merge(array('text' => lang('Your colour')), $mail_style('font-weight:600;margin:0 0 4px'))),
                $mail_para(lang('We write to you before the phone ships to confirm the colour you chose. Ordered accessories ship with it.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_para(lang('Trading in your old phone? Ask for a quote; the credit comes back to you once we have checked it.'), 'mb-1', 'margin:0 0 4px'),
            $mail_button(lang('Get a trade-in quote'), '{{page:tradein}}'),
            $mail_para(lang('Your order and its receipt are also on the order page:'), 'small mb-1', 'margin:0 0 4px;font-size:13px'),
            $link(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^', 'small', array($attr('style', 'font-size:13px;color:#5b21b6'))),
        )),
    ),
);

return array('pages' => $shop_pages, 'widgets' => $shop_widgets, 'catalog' => $catalog);
