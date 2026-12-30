<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Zoo", its shop: the catalog (the Tickets, Memberships,
 * Adoptions and Conservation Gifts groups: a product for each item of
 * $tickets and $memberships, one for each level of $adoption_levels of
 * every animal of $animals that can be adopted, and one for each gift of
 * $zoo_gifts), the buy tickets, adoption shop and give to conservation
 * pages, the product page with its reviews, the cart, checkout and order
 * pages and the order receipt e-mail. Included after parts.php, cards.php and mail.php in the same
 * scope; returns array('pages' => ..., 'widgets' => ..., 'catalog' => ...).
 *
 * Every page and widget here needs the shop: the public pages link none of
 * the pages, and the footer links the gifts only while the shop is on, so a
 * site without the shop has no dead link. The tickets and memberships pages
 * (pages_public.php) place a listing of their group each (day_tickets,
 * year_memberships); without the shop they keep their words.
 *
 * The prices are parts.php's own ($ticket_prices, $membership_prices,
 * $adoption_prices): the products are made from them, and a listing prints
 * each product's own price; the levels of the adopt page draw theirs from
 * their product too (adopt_price_<level>). A
 * ticket is shown at the gate and a membership card is printed at the
 * membership desk, both from the receipt; a paid membership also renews the
 * buyer's membership of the site for a year; an adoption pack comes by
 * e-mail. A gift to conservation is an amount the visitor types in the
 * cart, the product's price only its suggestion. Nothing is shipped, so the
 * checkout asks for no delivery address.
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
// Made once when the template is first opened (_pg_tpl_catalog()): three
// groups under the site's top group, each product found again by its SKU,
// in the order of the data.
$shop_sku = function ($prefix, $key) {
    return $prefix . strtoupper(str_replace('_', '-', $key));
};
$ticket_products = array();
foreach ($tickets as $key => $t) {
    $ticket_products[] = array(
        'sku'         => $shop_sku('ZOO-TICKET-', $key),
        'title'       => $t['title'],
        'description' => $t['who'] . '. ' . lang('One day in the whole park and the aquarium.'),
        'price'       => $ticket_prices[$key],
        'shippable'   => false,
        'featured'    => $key === 'family',
        'keywords'    => lang('zoo ticket, day ticket, entry, aquarium, family'),
    );
}
$membership_products = array();
foreach ($memberships as $key => $m) {
    $membership_products[] = array(
        'sku'         => $shop_sku('ZOO-MEMBER-', $key),
        'title'       => $m['title'],
        'description' => $m['who'] . '. ' . implode(' · ', $m['benefits']) . '.',
        'price'       => $membership_prices[$key],
        'shippable'   => false,
        // A paid membership renews the buyer's membership of the site for a
        // year (_pg_tpl_product_access()).
        'membership_days' => 365,
        'featured'    => $key === 'family',
        'keywords'    => lang('membership, annual pass, free entry, zoo'),
    );
}
// An adoption is one animal at one level for a year: a product for each
// level of each animal that can be adopted, the animal's key and the
// level's in its SKU.
$adoption_products = array();
foreach ($animals as $animal_key => $a) {
    if (!$a['adopt']) {
        continue;
    }
    foreach ($adoption_levels as $level_key => $l) {
        $adoption_products[] = array(
            'sku'         => $shop_sku('ZOO-ADOPT-', $animal_key . '_' . $level_key),
            'title'       => sprintf(lang('Adoption: %1$s, %2$s'), $a['title'], $l['title']),
            'description' => $a['summary'] . ' ' . implode(' · ', $l['benefits']) . '.',
            'price'       => $adoption_prices[$level_key],
            'shippable'   => false,
            'featured'    => $animal_key === 'giraffe' && $level_key === 'keeper',
            'keywords'    => lang('adopt an animal, adoption, gift, conservation, zoo'),
        );
    }
}
// The gifts to conservation: the amount is the visitor's, typed in the
// cart; the price is the amount suggested (_pg_tpl_product_kind()).
$zoo_gifts = array(
    'field' => array('title' => lang('Gift to the Field Projects'), 'text' => lang('Pays the rangers, the vets and the breeding programmes the zoo supports in the wild.'),
        'price' => array('USD' => 25, 'EUR' => 25, 'GBP' => 20, 'TRY' => 850)),
    'care'  => array('title' => lang('Gift to Animal Care'), 'text' => lang('Pays the food, the vets and the new habitats of the animals at the zoo.'),
        'price' => array('USD' => 50, 'EUR' => 50, 'GBP' => 40, 'TRY' => 1700)),
);
$gift_products = array();
foreach ($zoo_gifts as $key => $g) {
    $gift_products[] = array(
        'sku'         => $shop_sku('ZOO-DONATE-', $key),
        'title'       => $g['title'],
        'description' => $g['text'] . ' ' . lang('Type the amount you wish to give in the cart.'),
        'price'       => $g['price'],
        'donation'    => true,
        'featured'    => $key === 'field',
        'keywords'    => lang('donate, gift, conservation, wildlife, support the zoo'),
    );
}
$catalog = array(
    'folder'  => 'pinegrap_zoo_catalog',
    // The Details tab of every product's page.
    'details' => array(
        lang('Show the order receipt at the gate on the day of your visit; a membership card is printed at the membership desk beside the gate.'),
        lang('An adoption pack comes by e-mail within three working days, with the animal\'s photo, its story and the keepers\' news.'),
        lang('A gift to conservation asks nothing more: the receipt comes by e-mail, and the whole amount goes where you chose.'),
    ),
    'groups'  => array(
        'tickets' => array(
            'parent'      => 'root',
            'title'       => lang('Tickets'),
            'description' => lang('A day in the whole park and the aquarium, for one visitor or the family.'),
            'products'    => $ticket_products,
        ),
        'memberships' => array(
            'parent'      => 'root',
            'title'       => lang('Memberships'),
            'description' => lang('A year of free entry for one, two or the whole family.'),
            'products'    => $membership_products,
        ),
        'adoptions' => array(
            'parent'      => 'root',
            'title'       => lang('Adoptions'),
            'description' => lang('One animal for a year, at one of three levels.'),
            'products'    => $adoption_products,
        ),
        'gifts' => array(
            'parent'      => 'root',
            'title'       => lang('Conservation Gifts'),
            'description' => lang('A gift of the amount you choose to the zoo\'s work in the wild and at home.'),
            'products'    => $gift_products,
        ),
    ),
);

// ── Pages ───────────────────────────────────────────────────────────────

// How a ticket bought online works, in three steps.
$ticket_shop_steps = array(
    $step(1, lang('Choose your tickets'), lang('One for each visitor; children under three come in free.')),
    $step(2, lang('Pay online'), lang('The receipt comes by e-mail at once, with the order number.')),
    $step(3, lang('Show the receipt at the gate'), lang('On your phone or printed; a membership card is printed at the desk beside the gate.')),
);

$shop_pages[] = array(
    'key'              => 'buy_tickets',
    'requires'         => 'ecommerce',
    'name'             => lang('buy-tickets'),
    'folder'           => 'public',
    'title'            => lang('Buy Tickets'),
    'meta_description' => lang('Day tickets and memberships online: pay now and show the receipt at the gate of the zoo.'),
    'tree'             => $page(array(
        $page_header(lang('Buy Tickets'), lang('Buy your tickets online and walk past the queue at the gate. Children under three come in free.')),
        $el('section', 'py-5', lang('Tickets'), array(
            $container(array(
                $section_header(lang('Day tickets'), lang('The whole park and the aquarium for the day.')),
                $widget('ticket_catalog'),
            )),
        ), $searchable('zoo-shop-tickets', lang('buy tickets, zoo ticket, adult, child, senior, family, price'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Memberships'), array(
            $container(array(
                $section_header(lang('A year of visits'), lang('Free entry every day for a year; your membership of the site starts when the order is paid.')),
                $widget('membership_catalog'),
            )),
        ), $searchable('zoo-shop-memberships', lang('buy membership, annual pass, couple, family, free entry'))),
        $el('section', 'py-5', lang('How It Works'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Online in three steps'), 'pzo-display h3 mb-4'),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), $ticket_shop_steps),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body-tertiary mb-4', lang('Box'), array(
                            $heading('h2', lang('Adopt an animal'), 'pzo-display h5 mb-2'),
                            $para(lang('Feed a giraffe, a penguin or an orangutan for a year and help its cousins in the wild.'), 'text-body-secondary mb-3'),
                            $link(lang('Adoption Shop'), '{{page:adopt_shop}}', 'btn btn-primary px-4'),
                        )),
                        $el('div', 'p-4 rounded-4 bg-body-tertiary', lang('Box'), array(
                            $heading('h2', lang('Coming as a group?'), 'pzo-display h5 mb-2'),
                            $para(lang('Schools and groups of ten or more ask for a visit with a keeper and a group price.'), 'text-body-secondary mb-3'),
                            $link(lang('Ask for a group visit'), '{{page:visit_request}}', 'btn btn-outline-primary px-4'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);

// How an adoption bought online works, in three steps.
$adoption_shop_steps = array(
    $step(1, lang('Choose an animal and a level'), lang('Friend, Keeper or Guardian: the same three levels for every animal.')),
    $step(2, lang('Pay online'), lang('The receipt comes by e-mail at once, with the order number.')),
    $step(3, lang('Receive the adoption pack'), lang('The certificate, the photo and the animal\'s story come by e-mail within three working days.')),
);

$shop_pages[] = array(
    'key'              => 'adopt_shop',
    'requires'         => 'ecommerce',
    'name'             => lang('adoption-shop'),
    'folder'           => 'public',
    'title'            => lang('Adoption Shop'),
    'meta_description' => lang('Adopt a giraffe, a lion, an orangutan, a penguin or a sea turtle online for a year, as a gift or for yourself.'),
    'tree'             => $page(array(
        $page_header(lang('Adoption Shop'), lang('An adoption feeds an animal here for a year and helps its cousins in the wild.')),
        $el('section', 'py-5', lang('Adoptions'), array(
            $container(array($widget('adoption_catalog'))),
        ), $searchable('zoo-shop-adoptions', lang('adopt online, adoption gift, giraffe, penguin, orangutan, lion, sea turtle'))),
        $el('section', 'py-5 bg-body-tertiary', lang('How It Works'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Online in three steps'), 'pzo-display h3 mb-4'),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), $adoption_shop_steps),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body shadow-sm mb-4', lang('Box'), array(
                            $heading('h2', lang('What each level gives'), 'pzo-display h5 mb-2'),
                            $para(lang('From the certificate and the keepers\' news to a meeting with the animal and its keeper.'), 'text-body-secondary mb-3'),
                            $link(lang('Compare the levels'), '{{page:adopt}}', 'btn btn-outline-primary px-4'),
                        )),
                        $el('div', 'p-4 rounded-4 bg-body shadow-sm', lang('Box'), array(
                            $heading('h2', lang('Come and see them'), 'pzo-display h5 mb-2'),
                            $para(lang('Buy your day tickets in the same order and visit your animal at its feeding time.'), 'text-body-secondary mb-3'),
                            $link(lang('Buy Tickets'), '{{page:buy_tickets}}', 'btn btn-primary px-4'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);

// Give to conservation: the two gifts, each of the amount the visitor
// chooses, and what a gift pays for. Its sections fade in as they come
// into view.
$shop_fade = array('_fx' => array('effect' => 'fade', 'trigger' => 'view'));
$shop_pages[] = array(
    'key'              => 'donate',
    'requires'         => 'ecommerce',
    'name'             => lang('give-to-conservation'),
    'folder'           => 'public',
    'title'            => lang('Give to Conservation'),
    'meta_description' => lang('Give the amount you choose to the zoo\'s field projects in the wild or to the care of its animals.'),
    'tree'             => $page(array(
        $page_header(lang('Give to Conservation'), lang('Every gift, of any amount, goes to the animals: in the wild through our field projects, or here through their care.')),
        $el('section', 'py-5', lang('Gifts'), array(
            $container(array($widget('gift_catalog'))),
        ), array_merge($searchable('zoo-shop-gifts', lang('donate, donation, gift, conservation, field projects, animal care')), $shop_fade)),
        $el('section', 'py-5 bg-body-tertiary', lang('How It Works'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('A gift in three steps'), 'pzo-display h3 mb-4'),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), array(
                            $step(1, lang('Choose where it goes'), lang('The field projects in the wild or the animals\' care at the zoo.')),
                            $step(2, lang('Type your amount in the cart'), lang('The amount shown is a suggestion: give what suits you.')),
                            $step(3, lang('Pay online'), lang('The receipt comes by e-mail at once, with the order number.')),
                        )),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body shadow-sm', lang('Box'), array(
                            $heading('h2', lang('Rather adopt one animal?'), 'pzo-display h5 mb-2'),
                            $para(lang('An adoption feeds one animal for a year and brings you its news.'), 'text-body-secondary mb-3'),
                            $link(lang('Adoption Shop'), '{{page:adopt_shop}}', 'btn btn-outline-primary px-4'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $shop_fade),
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
// A product's page with its reviews under it: only a customer who bought
// the product writes one (includes/fn/reviews.php), with stars; the zoo is
// told of each one.
$shop_pages[] = array_merge($shop_page('product', lang('product-detail'), lang('Product'), 'product_detail'), array(
    'tree' => $page(array(
        $widget('product_detail'),
        $el('section', 'py-5 border-top', lang('Reviews'), array(
            $container(array(
                $row(array(
                    $col(array($widget('product_reviews')), '', '8'),
                ), '', 'center'),
            )),
        ), array_merge(array('id' => 'zoo-reviews'), $shop_fade)),
    ), false),
    'search' => true, 'sitemap' => true, 'noindex' => false, 'meta_description' => lang('Product details, options, price and reviews.'),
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

// A product's card of a listing, cut like the tickets page's stubs: an
// icon, its name (the link to its page), the sample's words, then its
// price and Add to cart under a dashed edge. Under the price stands the
// reference price the shop's rule names (the lowest price of the last days
// while an offer lowers the price, or the regular price); both its tokens are
// empty for a product without one, and the line is left out.
$shop_card = function ($icon_name, $title, $who, $price, $lg) use ($el, $link, $span, $para, $col, $bind, $icon_tile, $shop_button) {
    return $col(array(
        $el('article', 'card h-100 rounded-4 border-2 border-primary-subtle', lang('Product Card'), array(
            $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                $icon_tile($icon_name, 'align-self-start mb-3'),
                $el('h3', 'pzo-display h5 mb-1 position-static', lang('Product Name'), array(
                    $link($title, '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                        array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
                )),
                // The product's own description (rich text, raw token); the
                // sample's words show only on the canvas.
                $el('div', 'small text-body-secondary', lang('Description'), array(),
                    array('text' => $who, '_bindings' => array('text' => '__description'))),
                $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-3 mt-auto pt-3 border-top border-2 border-primary-subtle', lang('Buy Line'), array(
                    $el('div', 'col', lang('Price'), array(
                        $span($price, 'pzo-price d-block fw-bold fs-5 text-primary-emphasis', lang('Price'), $bind('__price_formatted')),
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

// The listing of one group: every product on one page, the notice after an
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
        $el('td', 'pe-0 text-end', lang('Value'), array($span('$55.00', '', lang('Amount'), $bind($token))), $mail_style($style)),
    ), $flag !== '' ? $show_when($flag) : array());
};

// The two groups listed twice: on the page that tells about them and on the
// buy tickets page.
$no_tickets      = lang('No tickets on sale online right now: buy them at the gate.');
$no_memberships  = lang('No memberships on sale online right now: join at the membership desk.');
$ticket_item     = $shop_card('bi-ticket-perforated', $tickets['family']['title'], $tickets['family']['who'], $money($ticket_prices['family']), '3');
$membership_item = $shop_card('bi-person-badge', $memberships['family']['title'], $memberships['family']['who'], $money($membership_prices['family']), '4');

$adoption_price_widgets = array();
foreach ($adoption_levels as $level_key => $l) {
    // A level's price on the adopt page: the first animal's, as every
    // animal's levels cost the same.
    $adoption_price_widgets['adopt_price_' . $level_key] = pg_design_template_price_widget(sprintf(lang('adoption-price-%s'), $level_key), 'adoptions',
        $el('div', 'mb-3', lang('Price'), array(
            $el('p', 'pzo-price h4 fw-bold text-primary-emphasis mb-0', lang('Price'), array(
                $span($money($adoption_prices[$level_key]), 'me-1', lang('Price'), $bind('__price_formatted')),
                $span(lang('a year'), 'small', lang('Unit')),
            )),
        )), $shop_sku('ZOO-ADOPT-', key($animals) . '_' . $level_key));
}

$shop_widgets = array(

    // The tickets and the memberships on the public pages about them.
    'day_tickets'        => $shop_listing('tickets', lang('day-tickets'), 'tickets', $no_tickets, $ticket_item),
    'year_memberships'   => $shop_listing('memberships', lang('year-memberships'), 'memberships', $no_memberships, $membership_item),

    // The tickets and memberships on sale on the buy tickets page, the
    // adoptions on their own.
    'ticket_catalog'     => $shop_listing('buy_tickets', lang('ticket-catalog'), 'tickets', $no_tickets, $ticket_item),
    'membership_catalog' => $shop_listing('buy_tickets', lang('membership-catalog'), 'memberships', $no_memberships, $membership_item),
    'adoption_catalog'   => $shop_listing('adopt_shop', lang('adoption-catalog'), 'adoptions', lang('No adoptions on sale online right now: ask at the gate desk.'),
        $shop_card('bi-heart', sprintf(lang('Adoption: %1$s, %2$s'), $animals['giraffe']['title'], $adoption_levels['keeper']['title']),
            $animals['giraffe']['summary'], $money($adoption_prices['keeper']), '4')),
    'gift_catalog'       => $shop_listing('donate', lang('gift-catalog'), 'gifts', lang('No gifts on sale online right now: give at the gate desk.'),
        $shop_card('bi-globe-americas', $zoo_gifts['field']['title'], $zoo_gifts['field']['text'], $money($zoo_gifts['field']['price']), '6')),

    // A product's reviews (the comments widget reads the product in the
    // address): newest first, with stars; the zoo's answer sits under the
    // review it answers. Every word says review like the page's comments
    // label.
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
            'empty'     => lang('No reviews yet. Bought this? Tell other visitors what you think.'),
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
    // product's breadcrumb starts at the buy tickets page.
    'product_detail' => array(
        'page'     => 'product',
        'requires' => 'ecommerce',
        'slug'     => lang('product-detail'),
        'config'   => array(
            'regionType'              => 'catalog_item_view',
            'product_group_id'        => 0,
            'next_page_id'            => '{{tab:cart}}',
            'catalog_listing_page_id' => '{{tab:buy_tickets}}',
            'catalog_root_label'      => lang('Buy Tickets'),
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

    // The receipt: the order's number and date, its products, the totals,
    // the billing address, what comes next for a ticket, a membership and
    // an adoption, and the way to today's feeding times.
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
                                $span($tickets['family']['title'], 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #dbe4d6')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span($money($ticket_prices['family']), '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #dbe4d6;text-align:right')),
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
                $mail_para(lang('Show this receipt at the gate on the day of your visit; a membership card is printed at the membership desk beside the gate. An adoption pack comes by e-mail within three working days.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_button(lang('Today at the Zoo'), '{{page:today}}'),
            $mail_para(lang('Your order and its receipt are also on the order page:'), 'small mb-1', 'margin:0 0 4px;font-size:13px'),
            $link(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^', 'small', array($attr('style', 'font-size:13px;color:#1f6b46;color:var(--bs-link-color,#1f6b46)'))),
        )),
    ),
);

return array('pages' => $shop_pages, 'widgets' => $shop_widgets + $adoption_price_widgets, 'catalog' => $catalog);
