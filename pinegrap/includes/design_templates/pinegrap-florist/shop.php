<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Florist", its shop: the catalog (the Flower Shop group
 * with all bouquets of $bouquets, a group per occasion holding its own, the
 * renewing subscriptions and the prepaid bundles of $plans, and the vases,
 * extras and gift cards of $extras, the gift card a gift card product), the
 * listings of the home, the bouquets and the subscriptions page, the shop page, the product
 * page with its reviews, the cart, checkout, order and Favourites pages and
 * the order receipt e-mail. Included after parts.php and mail.php in the
 * same scope; returns array('pages' => ..., 'widgets' => ..., 'catalog' => ...).
 *
 * Every page and widget here needs the shop: the record pages never link
 * them, the public pages place their listings only, and the footer and the account menu link Favourites only while the
 * shop is on, so a site without the shop has none of them and no dead link.
 *
 * The products are made from parts.php's prices ($bouquet_prices,
 * $plan_prices, $plan_total, $extras). A bouquet bought here is the regular
 * size. A renewing subscription costs one delivery and is charged again each
 * week, two weeks or month until the customer stops it under My Account; it
 * is no parcel of the checkout, so the florist agrees the address and the day
 * with the buyer. A prepaid bundle is the plan's three months paid at once
 * and is never charged again. The delivery day of an order is the
 * checkout's requested arrival date, which the store sets up in its
 * shipping settings; the template creates none.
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
// Flower Shop group under the site's top group, all bouquets, a group per
// occasion with its own, then the subscriptions and the extras. Each product
// is found again by its SKU, so a bouquet is one product in its two groups.
$shop_groups = array(
    'florist_shop' => array(
        'parent'      => 'root',
        'title'       => lang('Flower Shop'),
        'description' => lang('Bouquets for every occasion, flower subscriptions, vases, extras and gift cards.'),
        'keywords'    => lang('flowers, bouquet, florist, delivery, gift'),
    ),
);
$sort = 0;
$bouquet_products = array();
foreach ($bouquets as $bkey => $b) {
    $bouquet_products[$bkey] = array(
        'sku'         => 'FLORIST-BQ-' . strtoupper(str_replace('-', '', $bkey)),
        'title'       => $b['title'],
        'description' => $b['text'] . ' ' . sprintf(lang('Flowers: %s.'), implode(', ', $b['flowers'])),
        'price'       => $bouquet_prices[$bkey],
        'shippable'   => true,
        'featured'    => !empty($b['featured']),
        'keywords'    => $occasions[$b['occasion']]['title'] . ', ' . $b['style'] . ', ' . implode(', ', $b['flowers']),
    );
}
// The favourites first: the home lists the first ones of this group.
$favourite_bouquets = array_filter($bouquet_products, function ($p) { return $p['featured']; });
$shop_groups['fl_bouquets'] = array(
    'parent'      => 'florist_shop',
    'sort_order'  => ++$sort,
    'title'       => lang('All Bouquets'),
    'description' => lang('Every bouquet of the shop, arranged by hand on the day it leaves.'),
    'products'    => array_values($favourite_bouquets + $bouquet_products),
);
foreach ($occasions as $okey => $o) {
    $products = array();
    foreach ($bouquets as $bkey => $b) {
        if ($b['occasion'] === $okey) $products[] = $bouquet_products[$bkey];
    }
    $shop_groups['fl_' . $okey] = array(
        'parent'      => 'florist_shop',
        'sort_order'  => ++$sort,
        'title'       => $o['title'],
        'description' => $o['text'],
        'products'    => $products,
    );
}
// A subscription charged per delivery until the customer stops it.
$renewal_periods = array('weekly' => 'Weekly', 'fortnightly' => 'Every Two Weeks', 'monthly' => 'Monthly');
$renewing_products = array();
foreach ($plans as $pkey => $p) {
    $renewing_products[$pkey] = array(
        'sku'         => 'FLORIST-SUB-' . strtoupper($pkey) . '-RENEWING',
        'title'       => sprintf(lang('%s, Renewing'), $p['title']),
        'description' => $p['text'] . ' ' . lang('Paid per delivery and charged again each time until you stop it under My Account; we agree the address and the day with you after the order.'),
        'price'       => $plan_prices[$pkey],
        'recurring'   => array('period' => $renewal_periods[$pkey]),
        'shippable'   => false,
        'featured'    => !empty($p['featured']),
        'keywords'    => lang('flower subscription, renewing, weekly flowers, monthly flowers'),
    );
}
$shop_groups['fl_subscriptions_renewing'] = array(
    'parent'      => 'florist_shop',
    'sort_order'  => ++$sort,
    'title'       => lang('Renewing Subscriptions'),
    'description' => lang('Fresh flowers every week, every two weeks or every month, paid as they arrive until you stop.'),
    'products'    => array_values($renewing_products),
);
$subscription_products = array();
foreach ($plans as $pkey => $p) {
    $subscription_products[] = array(
        'sku'         => 'FLORIST-SUB-' . strtoupper($pkey),
        'title'       => sprintf(lang('%s, Three Months'), $p['title']),
        'description' => $p['text'] . ' ' . sprintf(lang('%1$d deliveries over three months, paid at once; we agree the day with you after the order.'), (int)$p['deliveries']),
        'price'       => $plan_total($pkey),
        'shippable'   => true,
        'featured'    => !empty($p['featured']),
        'keywords'    => lang('flower subscription, weekly flowers, prepaid, gift'),
    );
}
$shop_groups['fl_subscriptions'] = array(
    'parent'      => 'florist_shop',
    'sort_order'  => ++$sort,
    'title'       => lang('Prepaid Subscriptions'),
    'description' => lang('Three months of fresh flowers paid at once: for your home, or as a gift that keeps arriving.'),
    'products'    => $subscription_products,
);
// The gift card is a gift card product ('gift_card'): the recipient gets an
// e-mail with its code when the order completes. ^^amount^^ is the bare
// figure, so the e-mail writes the currency sign itself, as a character, not
// the entity the setting may hold (&#8378;): the e-mail is plain text.
$card_symbol = html_entity_decode(defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '$', ENT_QUOTES, 'UTF-8');
$card_email = array(
    'subject' => sprintf(lang('Your %s gift card for the florist'), pg_money_placed('^^amount^^', $card_symbol)),
    'body'    => implode("\n\n", array(
        sprintf(lang('Someone thought of you: a %s gift card for the florist.'), pg_money_placed('^^amount^^', $card_symbol)),
        lang('From') . ': ^^from_name^^' . "\n" . lang('Message') . ': ^^message^^',
        lang('Your code') . ': ^^code^^',
        lang('Enter the code at the checkout of our online shop for any bouquet or subscription, or show it in the shop.'),
    )),
);
$extra_products = array();
foreach ($extras as $x) {
    $extra_product = array(
        'sku'         => $x['sku'],
        'title'       => $x['title'],
        'description' => $x['text'],
        'price'       => $x['price'],
        'shippable'   => $x['shippable'],
        'featured'    => false,
        'keywords'    => lang('vase, chocolates, gift card, extras, gift'),
    );
    if (!empty($x['gift_card'])) $extra_product['gift_card'] = $card_email;
    $extra_products[] = $extra_product;
}
$shop_groups['fl_extras'] = array(
    'parent'      => 'florist_shop',
    'sort_order'  => ++$sort,
    'title'       => lang('Vases, Extras and Gift Cards'),
    'description' => lang('A vase that fits, a little sweet to go with the flowers, or a gift card sent by e-mail.'),
    'products'    => $extra_products,
);
$catalog = array(
    'folder'  => 'pinegrap_florist_catalog',
    // The Details tab of every product's page.
    'details' => array(
        $cutoff_text() . '; ' . lang('choose the day at the checkout.'),
        lang('A bouquet is the regular size; for a deluxe or grand one, or a card message, send an order request.'),
        lang('A renewing subscription is charged again each week, two weeks or month until you stop it under My Account.'),
        lang('A gift card is sent by e-mail with its code as soon as the order is paid.'),
    ),
    'groups'  => $shop_groups,
);
$sample_product = $shop_groups['fl_love']['products'][0];

// ── Pages ───────────────────────────────────────────────────────────────

// How buying works, in three steps.
$shop_steps = array(
    $step(1, lang('Choose the flowers'), lang('Browse by occasion, add a vase or chocolates, or a flower subscription.')),
    $step(2, lang('Choose the day'), lang('At the checkout, pick the day the flowers should arrive and give the recipient\'s address.')),
    $step(3, lang('We arrange and deliver'), lang('We arrange the flowers by hand on the morning they leave, and tell you when they are delivered.')),
);

$shop_pages[] = array(
    'key'              => 'shop',
    'requires'         => 'ecommerce',
    'name'             => lang('flower-shop'),
    'folder'           => 'public',
    'title'            => lang('Flower Shop'),
    'meta_description' => lang('Buy bouquets by occasion, flower subscriptions, vases and gift cards, and choose the delivery day at the checkout.'),
    'tree'             => $page(array(
        $page_header(lang('Flower Shop'), lang('Bouquets by occasion, flower subscriptions, vases, extras and gift cards: pay now and choose the delivery day at the checkout.')),
        $el('section', 'py-5', lang('Products'), array(
            $container(array($widget('shop_catalog'))),
        ), $searchable('fl-shop', lang('buy flowers, shop, order online, gift card, vase, chocolates, prepaid subscription, renewing subscription'))),
        $el('section', 'py-5 bg-body-tertiary', lang('How It Works'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $section_header(lang('Ordering online'), lang('How it works')),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), $shop_steps),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body border', lang('Box'), array(
                            $heading('h3', lang('A card message, another size or a special wish?'), 'pfl-display h5 mb-2'),
                            $para(lang('Send an order request instead: write the card, choose the size and the time, and we confirm the price before anything is paid.'), 'text-body-secondary mb-3'),
                            $link(lang('Order Flowers'), '{{page:order_request}}', 'btn btn-primary px-4'),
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
// A product: its page, then its reviews. Only a customer who bought the
// product writes a review (includes/fn/reviews.php), with stars; the florist
// is told of each one and answers under it.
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
        ), array('id' => 'reviews', '_fx' => $fade_in)),
    ), false),
    'comments'         => array('label' => lang('Review'), 'allow_new' => true, 'rating' => true, 'auto_publish' => true, 'show_date' => true, 'login' => true,
                                'notify_email' => '{{site_email}}'),
));
$shop_pages[] = $shop_page('cart', lang('cart'), lang('Shopping Cart'), 'cart');
$shop_pages[] = $shop_page('checkout', lang('checkout'), lang('Checkout'), 'checkout');
$shop_pages[] = $shop_page('order', lang('order-summary'), lang('Order Summary'), 'order_view');

// Favourites: the bouquets saved with the hearts of the shop and the product
// page. Every visitor can open it: one who is not signed in keeps a list in
// this browser until they sign in, and the footer's link is their way in.
// The widget brings its own title and container.
$shop_pages[] = array_merge($shop_page('favourites', lang('favourites'), lang('Favourites'), 'wishlist'), array(
    'tree' => $page(array(
        $el('section', 'py-4', lang('Favourites'), array($widget('wishlist')), array('_fx' => $fade_in)),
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

// A line of the receipt's totals, shown while its flag holds.
$shop_total_row = function ($name, $label, $token, $flag = '', $class = '', $style = 'text-align:right') use ($el, $span, $bind, $show_when, $mail_style) {
    return $el('tr', $class, $name, array(
        $el('td', 'ps-0' . ($class === '' ? ' text-body-secondary' : ''), lang('Label'), array($span($label, '', lang('Text')))),
        $el('td', 'pe-0 text-end', lang('Value'), array($span('$75.00', '', lang('Amount'), $bind($token))), $mail_style($style)),
    ), $flag !== '' ? $show_when($flag) : array());
};

// The heart that saves a product to Favourites, on a card's corner.
$shop_heart = array('type' => 'component', 'props' => array(
    'componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'button', 'size' => 'sm', 'text' => '', 'variant' => 'link',
    'cssClass' => 'position-absolute top-0 end-0 m-3 z-2 rounded-circle bg-body text-body-emphasis border', 'customName' => lang('Favourite'),
    '_bindings' => array('action' => 'catalog_wishlist'),
), 'children' => array(
    $icon('bi-heart'),
    $span(lang('Add to favourites'), 'visually-hidden', lang('Label')),
));

// A product's card of a listing: its picture where the catalog has one, its
// name (the link to its page), its line, its price with the lowest one of
// the last thirty days under it when it is on sale, and Add to cart. $item
// is the product the canvas shows, $sample_picture its sample picture.
$product_card = function ($item, $icon_name, $sample_picture, $unit, $lg) use ($el, $link, $span, $col, $bind, $image, $show_when, $icon_tile, $money, $shop_heart) {
    $amount = array($span($money($item['price']), 'pfl-price fs-5 fw-semibold', lang('Price'), $bind('__price_formatted')));
    if ($unit !== '') $amount[] = $span($unit, 'small text-body-secondary ms-1', lang('Text'));
    return $col(array(
        $el('article', 'card h-100 border-0 shadow-sm rounded-4 overflow-hidden pfl-lift', lang('Product Card'), array(
            $el('div', 'ratio ratio-1x1 bg-body-tertiary', lang('Picture Frame'), array(
                $image($sample_picture, $item['title'], 'w-100 h-100 object-fit-cover', array(
                    '_bindings' => array('src' => '__image_url', 'alt' => '__short_description'))),
            ), $show_when('catalog_item_has_image')),
            $shop_heart,
            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                $icon_tile($icon_name, 'mb-3 align-self-start'),
                $el('h3', 'pfl-display h4 mb-2 position-static', lang('Product Name'), array(
                    $link($item['title'], '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                        array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
                )),
                $el('div', 'small text-body-secondary', lang('Description'), array(), array_merge(array('text' => $item['description']), $bind('__description'))),
                $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-3 mt-auto pt-3', lang('Buy Line'), array(
                    $el('div', '', lang('Price'), array(
                        $el('div', '', lang('Amount'), $amount),
                        $el('div', 'pg-hide-if-empty small text-body-secondary', lang('Reference Price'), array(
                            $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
                            $span($money($item['price']), 'pfl-price', lang('Price'), $bind('__reference_price')),
                        )),
                        pg_sw_stock_note(),
                    )),
                    array('type' => 'component', 'props' => array(
                        'componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'button', 'size' => 'sm', 'text' => lang('Add to cart'), 'variant' => 'primary',
                        'cssClass' => 'position-relative z-2 text-nowrap', 'customName' => lang('Add to cart'),
                        '_bindings' => array('action' => 'catalog_add_to_cart'),
                    ), 'children' => array()),
                )),
            )),
        )),
    ), '6', $lg);
};
// A listing of one group's products on a public page; $max holds it to the
// group's first ones, $around sets the cards in a section of the widget's
// own. An add goes on to this shop's cart.
$product_listing = function ($page_key, $group, $slug, $card, $empty, $max = 0, $around = null) use ($widget_root, $row, $loop) {
    $cards = $row(array($loop(array($card))), '4');
    return array(
        'page'     => $page_key,
        'requires' => 'ecommerce',
        'slug'     => $slug,
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:' . $group . '}}',
            'group_navigation'         => 'variant_sets',
            'items_per_page'           => 12,
            'max_results'              => $max,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => $empty,
        ),
        'tree'     => $widget_root(array($around ? $around($cards) : $cards)),
    );
};
$first_favourite = key($favourite_bouquets);
$bouquet_sample = $product_card($favourite_bouquets[$first_favourite], 'bi-flower1', $photo('bouquet-' . $first_favourite, 600, 600), '', '3');

$shop_widgets = array(

    // The favourite bouquets on the home, every bouquet on the bouquets page
    // and the renewing subscriptions on the subscriptions page.
    'home_bouquets' => $product_listing('home', 'fl_bouquets', lang('bouquets'), $bouquet_sample,
        lang('No flowers on sale here right now.'), count($favourite_bouquets)),
    'bouquet_catalog' => $product_listing('bouquets', 'fl_bouquets', lang('bouquets'), $bouquet_sample,
        lang('No flowers on sale here right now.')),
    'renewing_subscriptions' => $product_listing('subscriptions', 'fl_subscriptions_renewing', lang('subscriptions'),
        $product_card($renewing_products['weekly'], 'bi-arrow-repeat', $photo('subscriptions-table', 600, 600), lang('per delivery'), '4'),
        lang('No subscriptions on sale right now. Send us a subscription request.'), 0,
        function ($cards) use ($el, $container, $section_header, $para, $link) {
            return $el('section', 'py-5 bg-body-tertiary', lang('Renewing Subscriptions'), array($container(array(
                $section_header(lang('Pay as the flowers arrive'), lang('Flowers that keep coming')),
                $para(lang('A renewing subscription is paid per delivery and charged again each time until you stop it under My Account. Prefer to talk first, or to give three months as a gift? Send us a subscription request.'), 'lead text-body-secondary mb-4'),
                $cards,
                $link(lang('Start a Subscription'), '{{page:subscribe}}', 'btn btn-outline-primary px-4 mt-4'),
            ))));
        }),

    // The products on sale, in the editor's listing layout: the Flower
    // Shop's groups (an occasion, the subscriptions, the extras) open in
    // place. The notice after an add links this shop's cart.
    'shop_catalog' => array(
        'page'     => 'shop',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:florist_shop}}',
            'group_navigation'         => 'drill_down',
            'search_enabled'           => true,
            'sort_control_enabled'     => true,
            'price_filter_enabled'     => true,
            'items_per_page'           => 12,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => lang('No flowers on sale here right now.'),
        ),
        'tree'     => 'starter',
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
            'catalog_root_label'      => lang('Flower Shop'),
            'not_found_message'       => lang('Product not found.'),
        ),
        'tree'     => 'starter',
    ),
    // A product's reviews (the comments widget reads the product in the
    // address): newest first, with stars; the florist's answer sits under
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
            'title'     => lang('Customer reviews'),
            'empty'     => lang('No reviews yet. Had these flowers? Tell others what you think.'),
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
    // The visitor's saved flowers, on the Favourites page.
    'wishlist' => array(
        'page'     => 'favourites',
        'requires' => 'ecommerce',
        'slug'     => lang('favourites'),
        'config'   => array(
            'regionType'    => 'wishlist',
            'max_results'   => 100,
            'login_page_id' => '{{tab:login}}',
            'shop_page_id'  => '{{tab:shop}}',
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
    // totals, the billing and delivery addresses, what happens next and
    // the way to the order page.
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
                                $span($sample_product['title'], 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #f1dfe2')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span($money($sample_product['price']), '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #f1dfe2;text-align:right')),
                        )),
                    )),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
            $el('table', 'table table-sm mb-4', lang('Totals'), array(
                $el('tbody', '', lang('Rows'), array(
                    $shop_total_row(lang('Subtotal'), lang('Subtotal'), '__order_subtotal'),
                    $shop_total_row(lang('Discount'), lang('Discount'), '__order_discount', 'has_discount'),
                    $shop_total_row(lang('Delivery'), lang('Delivery'), '__order_shipping', 'has_shipping'),
                    $shop_total_row(lang('Tax'), lang('VAT'), '__order_tax', 'has_tax'),
                    $shop_total_row(lang('Total'), lang('Total'), '__order_total', '', 'fw-bold', 'text-align:right;font-weight:700'),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 24px')),
            $el('div', '', lang('Billing Address'), array(
                $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Billing Address'))),
                $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Ayşe Kaya')), $bind('__billing_address_html'))),
            ), $mail_style('margin:0 0 16px')),
            $el('div', '', lang('Delivery Address'), array(
                $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Delivery Address'))),
                $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Elif Demir')), $bind('__shipping_address_html'))),
            ), array_merge($mail_style('margin:0 0 16px'), $show_when('has_shipping'))),
            $mail_box(array(
                $el('p', 'fw-semibold mb-1', lang('Title'), array(), array_merge(array('text' => lang('What happens next')), $mail_style('font-weight:600;margin:0 0 4px'))),
                $mail_para(lang('We arrange the flowers by hand on the morning of the day you chose and tell you when they are delivered. For a subscription we write to agree the day of the first delivery; a gift card goes to its recipient by e-mail with its code as soon as the order is paid.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_button(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^'),
            $mail_para(lang('A question about the delivery? Reply to this e-mail or call us:') . ' ' . $florist['phone'], 'small mb-0', 'margin:0;font-size:13px'),
        )),
    ),
);

return array('pages' => $shop_pages, 'widgets' => $shop_widgets, 'catalog' => $catalog);
