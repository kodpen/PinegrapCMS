<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Theatre", its shop: the catalog (the Tickets group, a
 * product for each ticket band of $tickets; the Friends group, a product
 * for each tier of $tiers; the Gift Cards group, a gift card product for
 * each card of $gift_cards; the Gifts to the Theatre group, a donation
 * product for each gift of $theatre_gifts), the tickets and friends pages,
 * the product page with its reviews, the cart, checkout and order pages and
 * the order receipt e-mail. Included after parts.php and mail.php in the
 * same scope; returns array('pages' => ..., 'widgets' => ..., 'catalog' =>
 * ...).
 *
 * Every page and widget here needs the shop: the shared parts and the
 * public pages never link the pages, so a site without the shop has none
 * of them and no dead link. The home, a production, the visit and the
 * support page place listings of their own (the seat plan's levels, the
 * concessions, the friends tiers), left out without the shop.
 *
 * The products start with parts.php's prices ($ticket_prices,
 * $tier_prices) and the gift cards' and gifts' here. No page writes a
 * price: every one is read from its product, so a price changed in the
 * shop changes on every page. A ticket bought online is a seat in its band, not a date: a
 * ticket product gives a ticket with its code ('gives_tickets', while
 * Tickets is on under Site Settings, Features), changed for a seat at the
 * box office for any performance of the season. A gift card is sent by
 * e-mail with its code; a gift's amount is typed in the cart. Nothing is
 * shipped, so the checkout asks for no delivery address.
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

// A section that fades in as it comes into view.
$shop_fade = array('_fx' => array('effect' => 'fade', 'trigger' => 'view'));

// The gift cards: an amount towards tickets, sold only with the shop. A
// gift card product ('gift_card') sends the recipient an e-mail with its
// code when the order completes, spent at the checkout of the shop.
$gift_cards = array(
    'night'     => array('title' => lang('Theatre Gift Card: a Night Out'),
        'text'  => lang('Enough for a seat in the circle and an interval drink, sent by e-mail with its code.'),
        'price' => array('USD' => 50, 'EUR' => 45, 'GBP' => 40, 'TRY' => 1200)),
    'two_seats' => array('title' => lang('Theatre Gift Card: Two Seats'),
        'text'  => lang('Two seats in the stalls for any production of the season, sent by e-mail with its code.'),
        'price' => array('USD' => 100, 'EUR' => 90, 'GBP' => 80, 'TRY' => 2400)),
);

// The gifts to the theatre: donation products, whose amount the giver
// types in the cart; the price is only the amount the cart suggests.
$theatre_gifts = array(
    'doors'   => array('title' => lang('Keep the Doors Open'),
        'text'  => lang('A gift towards the free and low-price seats that keep the theatre open to everyone.'),
        'icon'  => 'bi-door-open',
        'price' => array('USD' => 25, 'EUR' => 25, 'GBP' => 20, 'TRY' => 600)),
    'writing' => array('title' => lang('Support New Writing'),
        'text'  => lang('A gift towards the commissions, readings and rehearsals of new plays.'),
        'icon'  => 'bi-pen',
        'price' => array('USD' => 50, 'EUR' => 45, 'GBP' => 40, 'TRY' => 1200)),
);

// ── The catalog ─────────────────────────────────────────────────────────
// Made once when the template is first opened (_pg_tpl_catalog()): the
// Tickets, Friends, Gift Cards and Gifts to the Theatre groups under the
// site's top group, each product found again by its SKU, in the order of
// the data. A listing reads one group, so the levels of the seat plan and
// the concessions are groups inside Tickets that hold the same products.
$ticket_products = array();
foreach ($tickets as $key => $t) {
    $ticket_products[$key] = array(
        'sku'         => 'THEATRE-TICKET-' . strtoupper($key),
        'title'       => sprintf(lang('Theatre Ticket: %s'), $t['title']),
        'description' => $t['who'] . '. ' . $t['view'] . '.',
        'price'       => $ticket_prices[$key],
        'shippable'   => false,
        'gives_tickets' => true,
        'featured'    => $key === 'stalls',
        'keywords'    => lang('ticket, seat, play, musical, theatre, performance'),
    );
}
$friend_products = array();
foreach ($tiers as $key => $t) {
    $friend_products[$key] = array(
        'sku'         => 'THEATRE-FRIEND-' . strtoupper($key),
        'title'       => sprintf(lang('Theatre Friends: %s'), $t['title']),
        'description' => $t['who'] . '. ' . implode(' · ', $t['benefits']) . '.',
        'price'       => $tier_prices[$key],
        'shippable'   => false,
        'featured'    => $key === 'best',
        'keywords'    => lang('friends, membership, priority booking, support, patron'),
    );
}
// The gift card's e-mail: ^^amount^^ is the bare figure, so the e-mail
// writes the currency sign itself, as a character, not the entity the
// setting may hold (&#8378;): the e-mail is plain text.
$card_symbol = html_entity_decode(defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '$', ENT_QUOTES, 'UTF-8');
$card_email = array(
    'subject' => sprintf(lang('Your %s gift card for the theatre'), pg_money_placed('^^amount^^', $card_symbol)),
    'body'    => implode("\n\n", array(
        sprintf(lang('Someone thought of you: a %s gift card for the theatre.'), pg_money_placed('^^amount^^', $card_symbol)),
        lang('From') . ': ^^from_name^^' . "\n" . lang('Message') . ': ^^message^^',
        lang('Your code') . ': ^^code^^',
        lang('Enter the code at the checkout when you buy tickets online.'),
    )),
);
$gift_card_products = array();
foreach ($gift_cards as $key => $v) {
    $gift_card_products[$key] = array(
        'sku'         => 'THEATRE-GIFTCARD-' . strtoupper($key),
        'title'       => $v['title'],
        'description' => $v['text'],
        'price'       => $v['price'],
        'gift_card'   => $card_email,
        'featured'    => $key === 'two_seats',
        'keywords'    => lang('gift card, gift voucher, gift, present, theatre tickets'),
    );
}
$gift_products = array();
foreach ($theatre_gifts as $key => $g) {
    $gift_products[$key] = array(
        'sku'         => 'THEATRE-DONATE-' . strtoupper($key),
        'title'       => $g['title'],
        'description' => $g['text'],
        'price'       => $g['price'],
        'donation'    => true,
        'featured'    => $key === 'doors',
        'keywords'    => lang('donation, donate, gift, support, charity, theatre'),
    );
}
$catalog = array(
    'folder'  => 'pinegrap_theatre_catalog',
    // The Details tab of every product's page.
    'details' => array(
        lang('Change your receipt for a seat in its band at the box office, for any performance of the season while seats remain.'),
        lang('Friends join for a year from the day of the order and your friends card comes by e-mail within two working days; a gift card comes by e-mail with its code.'),
        lang('A gift to the theatre: type the amount you give in the cart; the suggested amount is only a start.'),
    ),
    'groups'  => array(
        'tickets' => array(
            'parent'      => 'root',
            'title'       => lang('Tickets'),
            'description' => lang('Seats in each part of the house, for any performance of the season.'),
            'products'    => array_values($ticket_products),
        ),
        'seats' => array(
            'parent'      => 'tickets',
            'sort_order'  => 1,
            'title'       => lang('Seats by Level'),
            'description' => lang('The levels of the seat plan, from the stage back; the pages with the plan list this group.'),
            'products'    => array($ticket_products['stalls'], $ticket_products['circle'], $ticket_products['balcony']),
        ),
        'concessions' => array(
            'parent'      => 'tickets',
            'sort_order'  => 2,
            'title'       => lang('Concessions'),
            'description' => lang('Seats at a lower price for who you are; the visit page lists this group.'),
            'products'    => array($ticket_products['concession'], $ticket_products['young']),
        ),
        'friends' => array(
            'parent'      => 'root',
            'title'       => lang('Theatre Friends'),
            'description' => lang('A year of priority booking, no booking fees and a closer part in the theatre\'s work.'),
            'products'    => array_values($friend_products),
        ),
        'gift_cards' => array(
            'parent'      => 'root',
            'title'       => lang('Gift Cards'),
            'description' => lang('An evening at the theatre as a present, sent by e-mail with its code.'),
            'products'    => array_values($gift_card_products),
        ),
        'gifts' => array(
            'parent'      => 'root',
            'title'       => lang('Gifts to the Theatre'),
            'description' => lang('Give what you choose towards the theatre\'s work; type the amount in the cart.'),
            'products'    => array_values($gift_products),
        ),
    ),
);

// ── Pages ───────────────────────────────────────────────────────────────

// How a ticket bought online works, in three steps.
$ticket_steps = array(
    $step(1, lang('Choose your seats'), lang('One ticket for each person, in the part of the house you like; children need a ticket too.')),
    $step(2, lang('Pay online'), lang('The receipt comes by e-mail at once, with a link to your tickets and their codes.')),
    $step(3, lang('Pick your performance'), lang('At the box office or on the phone, show a ticket\'s code and choose the date; your seats are kept at the desk.')),
);

$shop_pages[] = array(
    'key'              => 'tickets',
    'requires'         => 'ecommerce',
    'name'             => lang('tickets'),
    'folder'           => 'public',
    'title'            => lang('Tickets'),
    'meta_description' => lang('Theatre tickets for every part of the house and gift cards: buy online, then pick your performance at the box office.'),
    'tree'             => $page(array(
        $page_header(lang('Tickets'), lang('Buy your seats online and choose the performance at the box office. Friends book before anyone else.')),
        $el('section', 'py-5', lang('Products'), array(
            $container(array($widget('ticket_catalog'))),
        ), $searchable('th-tickets-shop', lang('buy tickets, seats, stalls, dress circle, upper circle, concession, under 26'))),
        $el('section', 'py-5 bg-body-tertiary', lang('How It Works'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $section_header(lang('Buying online'), lang('How it works')),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), $ticket_steps),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body border mb-4', lang('Box'), array(
                            $heading('h3', lang('Which performance?'), 'pth-display h5 mb-2'),
                            $para(lang('See every date from today, with its access performances, and name the one you want at the box office.'), 'text-body-secondary mb-3'),
                            $link(lang('Find a Performance'), '{{page:whats_on}}', 'btn btn-primary px-4'),
                        )),
                        $el('div', 'p-4 rounded-4 bg-body border', lang('Box'), array(
                            $heading('h3', lang('Coming often?'), 'pth-display h5 mb-2'),
                            $para(lang('Theatre Friends book before tickets go on sale and pay no booking fees, all year.'), 'text-body-secondary mb-3'),
                            $link(lang('Become a Friend'), '{{page:friends}}', 'btn btn-outline-primary px-4'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $el('section', 'py-5', lang('Gift Cards'), array(
            $container(array(
                $section_header(lang('Give the theatre'), lang('Gift cards')),
                $para(lang('A gift card is sent by e-mail with its code on the day you choose; it pays for tickets to any production at the checkout.'), 'lead text-body-secondary mb-4'),
                $widget('gift_card_catalog'),
            )),
        ), array_merge($searchable('th-gift-cards', lang('gift, present, voucher, gift card, birthday')), $shop_fade)),
    )),
);

$shop_pages[] = array(
    'key'              => 'friends',
    'requires'         => 'ecommerce',
    'name'             => lang('theatre-friends'),
    'folder'           => 'public',
    'title'            => lang('Theatre Friends'),
    'meta_description' => lang('Join the Theatre Friends: a year of priority booking, no booking fees and invitations to open rehearsals.'),
    'tree'             => $page(array(
        $page_header(lang('Theatre Friends'), lang('Join for a year: book before anyone else and help the theatre make new work for everyone.')),
        $el('section', 'py-5', lang('Products'), array(
            $container(array($widget('friends_catalog'))),
        ), $searchable('th-friends-shop', lang('join, become a friend, membership, patron, priority booking, gift membership'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Benefits'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $section_header(lang('Every friend'), lang('What you get')),
                        $check_list($tiers['friend']['benefits']),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body border', lang('Box'), array(
                            $heading('h3', lang('Your friends card'), 'pth-display h5 mb-2'),
                            $para(lang('Your year starts on the day of the order and your friends card comes by e-mail within two working days. Until then, name the order number at the box office.'), 'text-body-secondary mb-3'),
                            $link(lang('Other ways to support us'), '{{page:support}}', 'btn btn-outline-primary px-4'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $el('section', 'py-5', lang('Gifts to the Theatre'), array(
            $container(array(
                $section_header(lang('Make a gift'), lang('Give to the theatre')),
                $para(lang('Choose where your gift goes and type the amount in the cart; every gift, large or small, keeps seats open to everyone.'), 'lead text-body-secondary mb-4'),
                $widget('gift_catalog'),
            )),
        ), array_merge($searchable('th-gifts', lang('donate, donation, gift, give, support, new writing')), $shop_fade)),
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
// A product's page: the product, then its reviews. Only a customer who
// bought the product writes a review (includes/fn/reviews.php), with
// stars; the theatre is told of each one.
$shop_pages[] = array_merge($shop_page('product', lang('product-detail'), lang('Product'), 'product_detail'), array(
    'search' => true, 'sitemap' => true, 'noindex' => false, 'meta_description' => lang('Product details, options, price and reviews.'),
    'tree'   => $page(array(
        $widget('product_detail'),
        $el('section', 'py-5 border-top', lang('Reviews'), array(
            $container(array(
                $row(array(
                    $col(array($widget('product_reviews')), '', '8'),
                ), '', 'center'),
            )),
        ), array_merge(array('id' => 'reviews'), $shop_fade)),
    ), false),
    'comments' => array('label' => lang('Review'), 'allow_new' => true, 'rating' => true, 'auto_publish' => true, 'show_date' => true, 'login' => true,
                        'notify_email' => '{{site_email}}'),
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

// A Bootstrap button component: a card's Add to cart, which the listing
// wraps in the form that adds the product.
$shop_button = function ($text, $variant, $class = '', $extra = array()) {
    return array('type' => 'component', 'props' => array_merge(array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => $variant, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};

// The pieces of a product in a listing: its name (the link to its page),
// its own description, the reference price line a reduced price asks for.
$shop_name = function ($title, $class) use ($el, $link) {
    return $el('h3', $class, lang('Product Name'), array(
        $link($title, '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
            array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
    ));
};
$shop_words = function ($text, $class = '') use ($el, $bind) {
    return $el('div', trim('pth-words small text-body-secondary ' . $class), lang('Description'), array(), array_merge(array('text' => $text), $bind('__description')));
};
$shop_reference = function ($price) use ($el, $span, $bind) {
    return $el('div', 'pg-hide-if-empty small fw-normal text-body-secondary', lang('Reference Price'), array(
        $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
        $span($price, '', lang('Price'), $bind('__reference_price')),
    ));
};

// A product's card of a listing on a shop page: an icon, the name, the
// description, the price and Add to cart. $p is the catalog's product the
// editor shows as the sample.
$shop_card = function ($icon_name, $p, $lg) use ($el, $span, $col, $bind, $money, $icon_tile, $shop_button, $shop_name, $shop_words, $shop_reference) {
    return $col(array(
        $el('article', 'card h-100 shadow-sm pth-lift', lang('Product Card'), array(
            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                $icon_tile($icon_name, 'align-self-start mb-3'),
                $shop_name($p['title'], 'pth-display h5 mb-1 position-static'),
                $shop_words($p['description']),
                $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-3 mt-auto pt-3', lang('Buy Line'), array(
                    $el('div', 'col', lang('Price'), array(
                        $span($money($p['price']), 'pth-price fw-semibold fs-5', lang('Price'), $bind('__price_formatted')),
                        $shop_reference($money($p['price'])),
                        pg_sw_stock_note(),
                    )),
                    $shop_button(lang('Add to cart'), 'primary', 'position-relative z-2 text-nowrap',
                        array('size' => 'sm', '_bindings' => array('action' => 'catalog_add_to_cart'))),
                )),
            )),
        )),
    ), '6', $lg);
};

// A product's card on the visit and support pages: the name, the price for
// one $unit (a seat, a year) and the description. It is bought on the
// product's page.
$price_card = function ($label, $p, $unit, $lg) use ($el, $span, $col, $bind, $money, $shop_name, $shop_words, $shop_reference) {
    return $col(array(
        $el('article', 'card h-100 shadow-sm p-4', $label, array(
            $shop_name($p['title'], 'pth-display h5 mb-2 position-static'),
            $el('p', 'pth-price h4 fw-bold text-primary mb-2', lang('Price'), array(
                $span($money($p['price']), '', lang('Amount'), $bind('__price_formatted')),
                $span($unit, '', lang('Text')),
            )),
            $shop_reference($money($p['price'])),
            pg_sw_stock_note(),
            $shop_words($p['description']),
        )),
    ), '6', $lg);
};

// A level of the seat plan: its colour in the plan by its place in the
// list (a fourth one has none), the name, the description and the price of
// a seat.
$seat_line = function ($p) use ($el, $span, $bind, $money, $th_bands, $th_swatch, $shop_name, $shop_words, $shop_reference) {
    $swatches = array();
    foreach (array_keys($th_bands) as $n) {
        $swatches[] = $th_swatch($n, array('_bindings' => array('show_if' => '__loop_index'), '_bindParams' => array('show_if' => array('op' => 'eq', 'value' => (string)$n))));
    }
    return $el('li', 'position-relative d-flex gap-3 py-3 border-bottom tpl-large-wrap', lang('Level'), array_merge($swatches, array(
        $el('div', 'flex-grow-1', lang('Text'), array(
            $shop_name($p['title'], 'h5 mb-1 position-static'),
            $shop_words($p['description']),
            $shop_reference($money($p['price'])),
            pg_sw_stock_note(),
        )),
        $el('p', 'text-end mb-0', lang('Price'), array(
            $span($money($p['price']), 'pth-price fs-4 fw-semibold text-body-emphasis', lang('Amount'), $bind('__price_formatted')),
            $span(lang('a seat'), 'd-block d-sm-inline small text-body-secondary ms-1', lang('Text')),
        )),
    )));
};

// The listing of one group: every product on one page, the notice after an
// add names this shop's cart. $list wraps the repeated $card; a row of
// columns when left out. A line of the seat plan is tied to its level by its
// place in the list, so those lists take no variant set in between.
$shop_listing = function ($page_key, $slug, $group, $empty, $card, $list = null, $list_groups = 'variant_sets') use ($widget_root, $row, $loop) {
    return array(
        'page'     => $page_key,
        'requires' => 'ecommerce',
        'slug'     => $slug,
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:' . $group . '}}',
            'group_navigation'         => $list_groups,
            'items_per_page'           => 24,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => $empty,
        ),
        'tree'     => $widget_root(array(
            $list ? $list($loop(array($card))) : $row(array($loop(array($card))), '4'),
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

// The seat plan's levels and the concessions, come in as their sections do.
$seat_list = function ($loop_node) use ($el) {
    return $el('ul', 'list-unstyled mb-4', lang('Price Bands'), array($loop_node));
};
$rising_row = function ($loop_node) use ($row, $rise) {
    return $rise($row(array($loop_node), '4'));
};
$no_tickets = lang('No tickets on sale online right now: book at the box office.');
$no_friends = lang('No friends tiers on sale online right now: ask at the box office.');

$shop_widgets = array(

    // The seat plan's levels on the three pages that draw it, the
    // concessions on the visit page and the friends tiers on the support
    // page, each price its product's.
    'home_seats'        => $shop_listing('home', lang('home-seat-prices'), 'seats', $no_tickets, $seat_line($ticket_products['stalls']), $seat_list, 'none'),
    'production_seats'  => $shop_listing('production', lang('production-seat-prices'), 'seats', $no_tickets, $seat_line($ticket_products['stalls']), $seat_list, 'none'),
    'visit_seats'       => $shop_listing('visit', lang('visit-seat-prices'), 'seats', $no_tickets, $seat_line($ticket_products['stalls']), $seat_list, 'none'),
    'visit_concessions' => $shop_listing('visit', lang('concession-prices'), 'concessions', $no_tickets,
        $price_card(lang('Ticket Card'), $ticket_products['concession'], lang('a seat'), '4'), $rising_row),
    'support_friends'   => $shop_listing('support', lang('friends-prices'), 'friends', $no_friends,
        $price_card(lang('Friends Card'), $friend_products['best'], lang('a year'), '3')),

    // The ticket bands, the friends tiers, the gift cards and the gifts on
    // sale, each group in its own listing.
    'ticket_catalog'  => $shop_listing('tickets', lang('ticket-catalog'), 'tickets', $no_tickets,
        $shop_card('bi-ticket-perforated', $ticket_products['stalls'], '4')),
    'gift_card_catalog' => $shop_listing('tickets', lang('gift-card-catalog'), 'gift_cards', lang('No gift cards on sale right now.'),
        $shop_card('bi-gift', $gift_card_products['two_seats'], '4')),
    'gift_catalog'    => $shop_listing('friends', lang('gift-catalog'), 'gifts', lang('No gifts can be made online right now: ask at the box office.'),
        $shop_card($theatre_gifts['doors']['icon'], $gift_products['doors'], '4')),
    'friends_catalog' => $shop_listing('friends', lang('friends-catalog'), 'friends', $no_friends,
        $shop_card('bi-person-heart', $friend_products['best'], '3')),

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
    // product's breadcrumb starts at the tickets page.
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
    // A product's reviews (the comments widget reads the product in the
    // address): newest first, with stars; the theatre's answer sits under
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
            'title'     => lang('Audience reviews'),
            'empty'     => lang('No reviews yet. Been to the theatre with this? Tell others what you think.'),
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

    // The receipt: the order's number and date, its products, the totals,
    // the billing address, what comes next for tickets, friends, gift
    // cards and gifts, and the way to the performances.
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
                                $span(sprintf(lang('Theatre Ticket: %s'), $tickets['stalls']['title']), 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #dde3ea')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span('$45.00', '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #dde3ea;text-align:right')),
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
                $el('p', 'fw-semibold mb-1', lang('Title'), array(), array_merge(array('text' => lang('What comes next')), $mail_style('font-weight:600;margin:0 0 4px'))),
                $mail_para(lang('For tickets, show a ticket\'s code or name this order number at the box office or on the phone and choose your performance; your seats wait at the desk. A friends card comes to this address within two working days, a gift card to its recipient with its code, and a gift\'s receipt is this e-mail.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_button(lang('Find a Performance'), '{{page:whats_on}}'),
            $mail_para(lang('Your order and its receipt are also on the order page:'), 'small mb-1', 'margin:0 0 4px;font-size:13px'),
            $link(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^', 'small', array($attr('style', 'font-size:13px;color:var(--bs-primary,#b91c1c)'))),
        )),
    ),
);

return array('pages' => $shop_pages, 'widgets' => $shop_widgets, 'catalog' => $catalog);
