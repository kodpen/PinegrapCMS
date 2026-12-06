<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Marketplace", its public pages: home, categories, how it
 * works, sell with us, about, the questions page and the gift guide.
 * Included after parts.php in the same scope (its builders and the market's
 * data); returns array('pages' => ..., 'widgets' => ...).
 *
 * Every page here stands without the shop: the product cards are samples
 * that open the maker list of their category, and every figure (categories,
 * makers, products, prices, promises, steps) comes from parts.php, so a
 * change made there reaches every page here. The home page places two list
 * widgets of other parts: home_sellers (the makers) and home_posts (the
 * Journal).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$public_pages = array();

// A picture that loads when it comes near the screen.
$lazy = array('_attrs' => array($attr('loading', 'lazy')));

// A band of text beside a picture; $flip puts the picture first from lg up.
// The band is a search section under its anchor $id, with the topics a
// visitor may search for that it does not say itself.
$market_band = function ($id, $eyebrow, $title, $text, $points, $picture, $alt, $flip = false, $topics = '', $class = 'py-5')
    use ($el, $heading, $para, $image, $container, $row, $col, $check_list, $searchable, $lazy) {
    $text_col = $col(array(
        $para($eyebrow, 'pmk-eyebrow text-uppercase fw-semibold text-primary mb-2'),
        $heading('h2', $title, 'h2 fw-semibold mb-3'),
        $para($text, 'lead text-body-secondary mb-4'),
        $check_list($points),
    ), '', '6', '', '12', $flip ? 'order-lg-last' : '');
    $picture_col = $col(array(
        $el('div', 'ratio ratio-4x3 rounded-4 overflow-hidden bg-body-tertiary', lang('Picture Frame'), array(
            $image($picture, $alt, 'object-fit-cover', $lazy),
        )),
    ), '', '6');
    return $el('section', $class, $title, array(
        $container(array(
            $row(array($text_col, $picture_col), '4', '', 'g-lg-5 align-items-center'),
        )),
    ), $searchable($id, $topics));
};

// Three tiles of an icon, a title and a line, in a row.
$market_tiles = function ($items) use ($el, $heading, $para, $col, $row, $icon_tile) {
    $cols = array();
    foreach ($items as $v) {
        $cols[] = $col(array(
            $el('div', 'h-100 p-4 rounded-4 bg-body-tertiary', $v['title'], array(
                $icon_tile($v['icon'], 'mb-3'),
                $heading('h3', $v['title'], 'h5 fw-semibold mb-2'),
                $para($v['text'], 'small text-body-secondary mb-0'),
            )),
        ), '', '4');
    }
    return $row($cols, '4');
};

// The numbered steps of the market, as an ordered list.
$market_step_list = function ($steps) use ($el, $step) {
    $items = array();
    foreach (array_values($steps) as $n => $s) $items[] = $step($n + 1, $s[0], $s[1]);
    return $el('ol', 'list-unstyled mb-0', lang('Steps'), $items);
};

// A group of questions under its title; each question is a search section
// of its own ($faq).
$faq_group = function ($id, $title, $items) use ($el, $heading, $faq) {
    $children = array();
    foreach ($items as $n => $q) $children[] = $faq($n + 1, $q[0], $q[1], $q[2], $id);
    return $el('div', 'mb-5', $title, array(
        $heading('h2', $title, 'h4 fw-semibold mb-3'),
        $el('div', 'accordion', lang('Questions'), $children, array('id' => $id)),
    ));
};

// A strip that sends the visitor on: a title, a line and one button.
$market_strip = function ($title, $text, $button, $href, $class = 'py-5') use ($el, $heading, $para, $link, $container) {
    return $el('section', $class, $title, array(
        $container(array(
            $el('div', 'p-4 p-lg-5 rounded-4 bg-body-tertiary d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3', lang('Text'), array(
                $el('div', '', lang('Text'), array(
                    $heading('h2', $title, 'h4 fw-semibold mb-1'),
                    $para($text, 'text-body-secondary mb-0'),
                )),
                $link($button, $href, 'btn btn-primary px-4 text-nowrap'),
            )),
        )),
    ));
};

// The featured products, one per maker, in the order of the makers.
$featured_cards = array();
foreach ($market_products as $seller_key => $products) {
    foreach (array_values($products) as $i => $p) {
        if (!empty($p['featured'])) $featured_cards[] = $product_card($seller_key, $i);
    }
}

// The category tiles, in the order of the menu.
$category_tiles = array();
foreach (array_keys($categories) as $key) $category_tiles[] = $category_tile($key);

// ── Home ────────────────────────────────────────────────────────────────
// The Makers' Hero: the ways in by category beside a collage of three
// featured pieces, each tagged with the maker who made it.
$hero_categories = array();
foreach ($categories as $key => $c) {
    $hero_categories[] = $el('a', 'btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1', $c['title'], array(
        $icon($c['icon']),
        $span($c['title'], '', lang('Link Text')),
    ), array('href' => '{{page:categories}}#category-' . $key));
}

// The Maker Spotlight: the first featured maker's shop beside three of its
// pieces, each with the price the shop shows.
$spotlight_key = 'clay';
foreach ($sellers as $key => $s) {
    if (!empty($s['featured'])) {
        $spotlight_key = $key;
        break;
    }
}
$spotlight = $sellers[$spotlight_key];
$spotlight_pieces = array();
foreach (array_keys($market_products[$spotlight_key]) as $i) $spotlight_pieces[] = $market_shop_piece($spotlight_key, $i);

// The One Cart: the featured pieces of three makers in a sample basket,
// with one delivery and one total in every currency the prices list.
$basket_lines = array(array('clay', 0), array('silver', 0), array('grove', 0));
$basket_delivery = array('USD' => 6, 'EUR' => 6, 'GBP' => 5, 'TRY' => 260);
$basket_subtotal = array();
foreach ($basket_lines as $b) {
    foreach ($market_products[$b[0]][$b[1]]['price'] as $currency => $amount) {
        $basket_subtotal[$currency] = (isset($basket_subtotal[$currency]) ? $basket_subtotal[$currency] : 0) + $amount;
    }
}
$basket_total = array();
foreach ($basket_subtotal as $currency => $amount) {
    $basket_total[$currency] = $amount + (isset($basket_delivery[$currency]) ? $basket_delivery[$currency] : 0);
}
$basket_groups = array();
foreach ($basket_lines as $b) {
    $s = $sellers[$b[0]];
    $p = $market_products[$b[0]][$b[1]];
    $basket_groups[] = $el('div', 'pg-market-group', $s['name'], array(
        $el('p', 'small fw-semibold text-body-secondary d-flex align-items-center gap-2 mb-2', lang('Maker'), array(
            $icon('bi-shop'),
            $span($s['name'], '', lang('Text')),
        )),
        $el('div', 'd-flex align-items-center gap-3', lang('Piece'), array(
            $image($photo($b[0] . '-' . ($b[1] + 1), 112, 112), $p['title'], 'pg-market-thumb', $lazy),
            $span($p['title'], 'flex-grow-1 fw-semibold text-body-emphasis', lang('Title')),
            $span($money($p['price']), 'pg-market-price fw-semibold', lang('Price')),
        )),
    ));
}
$basket_sum = function ($label, $amount, $strong = false) use ($el, $span) {
    return array(
        $el('dt', $strong ? 'fw-bold text-body-emphasis' : 'fw-normal text-body-secondary', lang('Term'), array($span($label, '', lang('Text')))),
        $el('dd', $strong ? 'fw-bold text-body-emphasis' : '', lang('Value'), array($span($amount, 'pg-market-price', lang('Value')))),
    );
};
// The market's steps as the One Cart's points, each with its icon.
$basket_icons = array('bi-search', 'bi-basket', 'bi-truck', 'bi-chat-heart');
$basket_points = array();
foreach (array_values($market_steps) as $n => $st) {
    $basket_points[] = $el('li', 'd-flex gap-3', $st[0], array(
        $icon($basket_icons[$n % 4], 'fs-4 text-primary'),
        $el('div', '', lang('Text'), array(
            $heading('h3', $st[0], 'h6 fw-semibold mb-1'),
            $para($st[1], 'small text-body-secondary mb-0'),
        )),
    ));
}

$public_pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('A market of independent makers: ceramics, jewellery, prints, woven bags and pantry goods made by hand, in one cart.'),
    'tree'             => $page(array(
        // The market in one line, the search, the two ways on and the
        // categories, beside the pieces and who made them. The words rise
        // on load, the collage and the one-cart note fade in after them.
        $el('section', 'py-5 overflow-hidden', lang('Marketplace Hero'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('div', '', lang('Body'), array(
                            $para(lang('Made by hand, sold by us'), 'pmk-eyebrow text-uppercase fw-semibold text-primary mb-2'),
                            $heading('h1', lang('Things made by people you can name'), 'display-4 fw-semibold mb-3'),
                            $para(lang('Bowls, rings, prints and pantry goods from independent makers, in one cart and one delivery.'), 'lead text-body-secondary mb-4'),
                            $search_box('mk-hero-search', 'mb-4 pmk-search'),
                            $el('div', 'd-flex flex-wrap gap-2 mb-4', lang('Buttons'), array(
                                $link(lang('Shop by category'), '{{page:categories}}', 'btn btn-primary btn-lg px-4'),
                                $link(lang('Meet the makers'), '{{page:sellers}}', 'btn btn-secondary btn-lg px-4'),
                            )),
                            $para(lang('Browse'), 'small fw-semibold text-body-secondary mb-2'),
                            $el('div', 'd-flex flex-wrap gap-2', lang('Categories'), $hero_categories),
                        )), array('effect' => 'slide-up', 'trigger' => 'load', 'duration' => 800)),
                    ), '', '6'),
                    $col(array(
                        $fx($market_collage(array(array('clay', 0), array('silver', 0), array('ink', 0))),
                            array('effect' => 'fade', 'trigger' => 'load', 'duration' => 800, 'delay' => 200)),
                        $fx($market_cart_note(), array('effect' => 'fade', 'trigger' => 'load', 'duration' => 600, 'delay' => 400)),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            ), 'py-lg-4'),
        )),

        // The categories, each opening its part of the categories page.
        $el('section', 'py-5 border-top', lang('Categories'), array(
            $container(array(
                $section_header(lang('Browse'), lang('Shop by category'), lang('All categories'), '{{page:categories}}'),
                $rise($row($category_tiles, '3'), 100),
            )),
        )),

        // One maker's shop: cover and portrait, the story and its facts,
        // beside three of its pieces. The card fades in, the pieces rise.
        $el('section', 'py-5 bg-body-tertiary', lang('Marketplace (Maker Spotlight)'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('article', 'card border-0 shadow-sm overflow-hidden h-100', lang('Maker Card'), array(
                            $el('div', 'ratio ratio-21x9 bg-body-tertiary', lang('Cover'), array(
                                $image($photo('shop-' . $spotlight_key, 1200, 514), $spotlight['tagline'], 'object-fit-cover', $lazy),
                            )),
                            $image($photo('logo-' . $spotlight_key, 176, 176), $spotlight['maker'], 'pg-market-avatar shadow-sm', $lazy),
                            $el('div', 'card-body p-4 pt-3', lang('Card Body'), array(
                                $para(lang('Maker of the month'), 'pmk-eyebrow text-uppercase fw-semibold text-primary mb-2'),
                                $heading('h2', $spotlight['name'], 'h3 fw-semibold mb-1'),
                                $el('p', 'd-flex flex-wrap align-items-center gap-2 text-body-secondary mb-3', lang('Maker and Place'), array(
                                    $icon('bi-person'),
                                    $span($spotlight['maker'], 'fw-semibold', lang('Maker')),
                                    $icon('bi-geo-alt', 'ms-2'),
                                    $span($cities[$spotlight['city']], '', lang('City')),
                                )),
                                $para($spotlight['story'], 'mb-4'),
                                $market_facts(array(
                                    array(lang('Category'), $categories[$spotlight['category']]['title']),
                                    array(lang('Pieces'), (string)count($market_products[$spotlight_key])),
                                )),
                                $link(lang('See the makers'), $makers_in($spotlight['category']), 'btn btn-primary px-4'),
                            )),
                        )), $fade_in),
                    ), '', '6'),
                    $col(array(
                        $para(lang('From the shop'), 'small text-uppercase fw-semibold text-body-secondary mb-3'),
                        $rise($el('div', 'pg-market-pieces', lang('Pieces'), $spotlight_pieces)),
                        $el('div', 'mt-4', lang('More'), array(
                            $link(lang('All Makers'), '{{page:sellers}}', 'btn btn-secondary px-4'),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        )),

        // The makers the home page puts first: the Sellers list.
        $el('section', 'py-5', lang('Makers'), array(
            $container(array(
                $section_header(lang('The makers'), lang('Shops we love'), lang('All Makers'), '{{page:sellers}}'),
                $widget('home_sellers'),
            )),
        )),

        // A first piece from each maker.
        $el('section', 'py-5 bg-body-tertiary', lang('Featured Products'), array(
            $container(array(
                $section_header(lang('Just made'), lang('Something from every maker'), lang('Gift Guide'), '{{page:gift_guide}}'),
                $rise($row($featured_cards, '4'), 100),
            )),
        )),

        // Many makers, one order: the steps beside a sample basket whose
        // pieces sit under their makers, with one delivery and one total.
        $el('section', 'py-5', lang('Marketplace (One Cart)'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('div', '', lang('Section Header'), array(
                            $para(lang('How it works'), 'pmk-eyebrow text-uppercase fw-semibold text-primary mb-2'),
                            $heading('h2', lang('Many makers, one order'), 'h2 fw-semibold mb-3'),
                            $para(lang('Everything goes into one cart and one checkout.'), 'lead text-body-secondary mb-4'),
                        )), $fade_in),
                        $rise($el('ol', 'list-unstyled d-grid gap-4 mb-4', lang('Steps'), $basket_points), 100),
                        $link(lang('How it works'), '{{page:how_it_works}}', 'btn btn-secondary px-4'),
                    ), '', '6'),
                    $col(array(
                        $fx($el('aside', 'pg-market-basket card border shadow-sm p-4', lang('Basket'), array_merge(
                            array($el('div', 'd-flex align-items-center justify-content-between gap-2', lang('Basket Header'), array(
                                $span(lang('Your basket'), 'fw-semibold text-body-emphasis', lang('Title')),
                                $span(str_replace('{var}', (string)count($basket_lines), lang('{var} makers')), 'badge text-bg-primary', lang('Badge')),
                            ))),
                            $basket_groups,
                            array(
                                $el('dl', 'pg-market-sum mb-4', lang('Summary'), array_merge(
                                    $basket_sum(lang('Subtotal'), $money($basket_subtotal)),
                                    $basket_sum(lang('One delivery'), $money($basket_delivery)),
                                    $basket_sum(lang('Total'), $money($basket_total), true)
                                )),
                                $link(lang('Shop by category'), '{{page:categories}}', 'btn btn-primary w-100'),
                            )
                        )), array('effect' => 'slide-up', 'trigger' => 'view', 'duration' => 700, 'delay' => 150)),
                    ), '', '5', '', '12', 'offset-lg-1'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        )),

        // What every order comes with, and after it the market's own Google
        // reviews, which show once Google Reviews is set up.
        $el('section', 'py-5 border-top', lang('Promises'), array(
            $container(array($rise($promise_row(), 100), $widget('google_reviews'))),
        )),

        // The newest from the Journal.
        $el('section', 'py-5 bg-body-tertiary', lang('From the Journal'), array(
            $container(array(
                $section_header(lang('Journal'), lang('Stories from the workshops'), lang('All stories'), '{{page:blog}}'),
                $widget('home_posts'),
            )),
        )),

        $shared('maker_band'),
    )),
);

// ── Categories ──────────────────────────────────────────────────────────
// A section for each category (#category-<key>, the anchor the menu, the
// footer and the tiles open): its picture and line, its makers, their
// products and the link to the maker list filtered to it.
$category_links = array();
$category_sections = array();
$band_n = 0;
foreach ($categories as $key => $c) {
    $category_links[] = $el('li', 'nav-item', lang('Nav Item'), array($link($c['title'], '#category-' . $key, 'nav-link px-0')));
    $maker_names = array();
    $category_cards = array();
    foreach ($sellers as $seller_key => $s) {
        if ($s['category'] !== $key) continue;
        $maker_names[] = $s['name'];
        foreach (array_keys($market_products[$seller_key]) as $i) $category_cards[] = $product_card($seller_key, $i);
    }
    $category_sections[] = $el('section', 'py-5' . ($band_n % 2 === 1 ? ' bg-body-tertiary' : ''), $c['title'], array(
        $container(array(
            $row(array(
                $col(array(
                    $el('div', 'ratio ratio-4x3 rounded-4 overflow-hidden bg-body-tertiary', lang('Picture Frame'), array(
                        $image($photo('category-' . $key, 800, 600), $c['title'], 'object-fit-cover', $lazy),
                    )),
                ), '', '4'),
                $col(array(
                    $el('h2', 'h3 fw-semibold d-flex align-items-center gap-2 mb-2', lang('Title'), array(
                        $icon($c['icon'], 'text-primary'),
                        $span($c['title'], '', lang('Text')),
                    )),
                    $para($c['text'], 'lead text-body-secondary mb-3'),
                    $para(sprintf(lang('Made by %s.'), implode(', ', $maker_names)), 'small text-body-secondary mb-3'),
                    $link(lang('See the makers'), $makers_in($key), 'btn btn-outline-primary px-4'),
                ), '', '8'),
            ), '4', '', 'g-lg-5 align-items-center mb-4'),
            $rise($row($category_cards, '4'), 100),
        )),
    ), $searchable('category-' . $key, $c['topics']));
    $band_n++;
}

$public_pages[] = array(
    'key'              => 'categories',
    'name'             => lang('categories'),
    'folder'           => 'public',
    'title'            => lang('Categories'),
    'meta_description' => lang('Home and living, jewellery, art and prints, bags and clothing, pantry: every category of the market and the makers behind it.'),
    'tree'             => $page(array_merge(
        array($page_header(lang('Categories'), lang('Five corners of the market, each with its makers and what they make.'), array(
            $el('nav', 'mt-3', lang('Jump to'), array(
                $el('ul', 'nav column-gap-4 small', lang('Jump Links'), $category_links),
            ), array('_attrs' => array($attr('aria-label', lang('Categories'))))),
        ))),
        $category_sections,
        array($shared('maker_band'))
    )),
);

// ── How it works ────────────────────────────────────────────────────────
$public_pages[] = array(
    'key'              => 'how_it_works',
    'name'             => lang('how-it-works'),
    'folder'           => 'public',
    'title'            => lang('How it works'),
    'meta_description' => lang('How the market works: one cart for every maker, one payment, tracked delivery and 30 days to return.'),
    'tree'             => $page(array(
        $page_header(lang('How it works'), lang('Many makers, one cart: we sell, pack and send everything, so you pay once and follow one order.')),
        $el('section', 'py-5', lang('Steps'), array(
            $container(array(
                $row(array(
                    $col(array($market_step_list($market_steps)), '', '7'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body-tertiary', lang('In Short'), array(
                            $heading('h2', lang('Who sells what?'), 'h5 fw-semibold mb-2'),
                            $para(lang('Every order is sold and sent by us; the makers make it. That is why one cart, one payment and one return address cover every shop.'), 'small text-body-secondary mb-0'),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $searchable('steps', lang('how to buy, order, cart, checkout'))),
        $el('section', 'py-5 bg-body-tertiary', lang('Promises'), array(
            $container(array(
                $section_header(lang('Every order'), lang('What every order comes with')),
                $rise($promise_row(), 100),
            )),
        )),
        $market_band('delivery', lang('Delivery'), lang('Packed once, tracked to your door'),
            lang('Makers send their pieces to us; we check them, pack your whole order together and send it with tracking.'),
            array(lang('Orders usually leave within three working days'), lang('A tracking link by e-mail when it leaves'), lang('Paper and card packing, no plastic')),
            $photo('packing', 1200, 900), lang('Hands wrapping a ceramic cup in paper'), false, lang('delivery, shipping, tracking, packaging')),
        $market_band('returns', lang('Returns'), lang('30 days to change your mind'),
            lang('Send a piece back within 30 days, whichever shop it came from; ask from your account and we tell you how.'),
            array(lang('One return address for every shop'), lang('Refunds to the card you paid with'), lang('Food and made-to-measure pieces are not returnable once opened or made')),
            $photo('returns', 1200, 900), lang('A parcel being taped shut for its return'), true, lang('returns, refund, exchange, money back'), 'py-5 bg-body-tertiary'),
        $market_band('reviews', lang('Reviews'), lang('Tell the maker what you think'),
            lang('Every maker\'s page carries the reviews of the people who bought from them; we read every one, and so do they.'),
            array(lang('Stars and a few words on the maker\'s page or under the piece you bought'), lang('Photos of the piece at home are welcome'), lang('A problem goes to Help, not a review: we answer it faster')),
            $photo('review', 1200, 900), lang('A handmade bowl of fruit on a kitchen table'), false, lang('reviews, ratings, feedback')),
        $market_strip(lang('Something wrong with an order?'), lang('Tell us from your account: we answer every request and you can follow it there.'), lang('Help with an Order'), '{{page:help}}'),
        $shared('maker_band'),
    )),
);

// ── Sell with us ────────────────────────────────────────────────────────
$sell_reasons = array(
    array('icon' => 'bi-camera', 'title' => lang('We take the photos'), 'text' => lang('Send us your pieces or let us visit: we photograph them and write the listings with you.')),
    array('icon' => 'bi-box-seam', 'title' => lang('We handle the orders'), 'text' => lang('Payments, packing, delivery, returns and questions are ours; you hear what sold.')),
    array('icon' => 'bi-people', 'title' => lang('Buyers who care how it is made'), 'text' => lang('Your shop sits beside a small number of makers, chosen by hand, not thousands.')),
);
$sell_steps = array(
    array(lang('Apply'), lang('Tell us about your work and send a few photos; it takes ten minutes.')),
    array(lang('We get to know you'), lang('We call or visit, see the work and agree the pieces and prices together.')),
    array(lang('Your shop opens'), lang('Your page, story and products go live, and the market tells its readers.')),
    array(lang('You keep making'), lang('We send you the orders to make or restock, and pay for what has sold every month.')),
);
$sell_looking_for = array(
    lang('Pieces you make yourself, or in a small workshop you run'),
    lang('Materials you can name and a process you can show'),
    lang('Enough stock for a few orders, or a lead time you can keep'),
    lang('Photos that show the work as it is'),
);

$public_pages[] = array(
    'key'              => 'sell',
    'name'             => lang('sell-with-us'),
    'folder'           => 'public',
    'title'            => lang('Sell with us'),
    'meta_description' => lang('Open a shop on the market: we take the photos, the orders and the parcels, you keep making. Apply in ten minutes.'),
    'tree'             => $page(array(
        // For makers: the words beside a collage of three other shops'
        // pieces, each tagged with its maker. The words rise on load.
        $el('section', 'py-5 overflow-hidden', lang('Hero'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('div', '', lang('Body'), array(
                            $para(lang('For makers'), 'pmk-eyebrow text-uppercase fw-semibold text-primary mb-2'),
                            $heading('h1', lang('Sell with us'), 'display-4 fw-semibold mb-3'),
                            $para(lang('Open a shop with us: we take the photos, the orders and the parcels, you keep making.'), 'lead text-body-secondary mb-4'),
                            $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                                $link(lang('Apply to Sell'), '{{page:apply}}', 'btn btn-primary btn-lg px-4'),
                                $link(lang('Meet the makers'), '{{page:sellers}}', 'btn btn-secondary btn-lg px-4'),
                            )),
                        )), array('effect' => 'slide-up', 'trigger' => 'load', 'duration' => 800)),
                    ), '', '6'),
                    $col(array(
                        $fx($market_collage(array(array('loom', 0), array('timber', 0), array('grove', 0))),
                            array('effect' => 'fade', 'trigger' => 'load', 'duration' => 800, 'delay' => 200)),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            ), 'py-lg-4'),
        )),
        $el('section', 'py-5', lang('Why Sell With Us'), array(
            $container(array(
                $section_header(lang('Why us'), lang('You make, we do the rest')),
                $rise($market_tiles($sell_reasons)),
            )),
        ), $searchable('why-sell', lang('sell, open a shop, become a maker, seller'))),
        $el('section', 'py-5 bg-body-tertiary', lang('How to Join'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('From application to open shop'), 'h3 fw-semibold mb-4'),
                        $rise($market_step_list($sell_steps), 100),
                    ), '', '7'),
                    $col(array(
                        $el('div', 'p-4 rounded-4 bg-body', lang('What We Look For'), array(
                            $heading('h2', lang('What we look for'), 'h5 fw-semibold mb-3'),
                            $check_list($sell_looking_for),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        ), $searchable('how-to-join', lang('apply, application, requirements, join'))),
        $el('section', 'py-5', lang('Questions'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $faq_group('mk-faq-sell', lang('Questions from makers'), array(
                            array(lang('What does it cost to open a shop?'), lang('Nothing to open it. We agree a price with you for each piece; the difference to the price in the shop pays for the photos, packing, delivery and the market itself.'), lang('cost, fee, commission, price')),
                            array(lang('Do I send every order myself?'), lang('No. You send your pieces to us in batches, or we collect them; we pack and send the orders.'), lang('shipping, stock, delivery')),
                            array(lang('When am I paid?'), lang('Once a month, for what sold in the month before, to the bank account you give us.'), lang('payment, payout, bank')),
                            array(lang('How long does an application take?'), lang('We answer every application within two weeks; you can follow it, and write to us about it, from your account.'), lang('application, answer, how long')),
                        )),
                    ), '', '8'),
                ), '4', 'center'),
            )),
        )),
        $market_strip(lang('Ready to open your shop?'), lang('Tell us about your work: it takes ten minutes, and we answer every application.'), lang('Apply to Sell'), '{{page:apply}}', 'pb-5'),
    )),
);

// ── About ───────────────────────────────────────────────────────────────
$about_values = array(
    array('icon' => 'bi-person-heart', 'title' => lang('Made by people you can name'), 'text' => lang('Every piece says who made it and where; every maker has a page and a story.')),
    array('icon' => 'bi-hand-thumbs-up', 'title' => lang('Chosen by hand'), 'text' => lang('We meet every maker and see their work before their shop opens, and we keep the market small.')),
    array('icon' => 'bi-recycle', 'title' => lang('Less, and better'), 'text' => lang('Small runs, natural materials and packing without plastic: things meant to be kept.')),
);
$about_figures = array(
    array((string)count($sellers), lang('makers')),
    array((string)count($categories), lang('categories')),
    array((string)count($cities), lang('cities')),
    array('30', lang('days to return')),
);
$figure_cols = array();
foreach ($about_figures as $f) {
    $figure_cols[] = $col(array(
        $el('div', 'text-center', $f[1], array(
            $para($f[0], 'display-5 fw-semibold text-primary mb-0'),
            $para($f[1], 'small text-body-secondary mb-0'),
        )),
    ), '3', '', '', '6');
}

$public_pages[] = array(
    'key'              => 'about',
    'name'             => lang('about'),
    'folder'           => 'public',
    'title'            => lang('About Us'),
    'meta_description' => lang('Who we are: a small market of independent makers, chosen by hand, with one cart and one delivery for every shop.'),
    'tree'             => $page(array(
        $page_header(lang('About Us'), lang('A market of independent makers: things made by hand, in small numbers, by people you can name.')),
        $el('section', 'py-5', lang('Our Story'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Why a market of makers'), 'h3 fw-semibold mb-3'),
                        $para(lang('We kept meeting makers whose work deserved more buyers, and buyers who wanted to know who made what they bought. The market puts the two together.'), 'text-body-secondary'),
                        $para(lang('We sell, pack and send every order ourselves, so a maker can stay at the bench and a buyer can order from several shops at once.'), 'text-body-secondary mb-0'),
                    ), '', '6'),
                    $col(array(
                        $el('div', 'ratio ratio-4x3 rounded-4 overflow-hidden bg-body-tertiary', lang('Picture Frame'), array(
                            $image($photo('about', 1200, 900), lang('Makers and the market team around a table of finished pieces'), 'object-fit-cover', $lazy),
                        )),
                    ), '', '6'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        ), $searchable('our-story', lang('company, team, who we are'))),
        $el('section', 'py-5 border-top', lang('Figures'), array(
            $container(array($row($figure_cols, '4'))),
        )),
        $el('section', 'py-5 bg-body-tertiary', lang('Our Values'), array(
            $container(array(
                $section_header(lang('What we stand for'), lang('How we choose and sell'), lang('Meet the makers'), '{{page:sellers}}'),
                $rise($market_tiles($about_values)),
            )),
        ), $searchable('values', lang('values, sustainability, handmade, small makers'))),
        $market_strip(lang('Press and partners'), lang('Journalists, shops and partners: write to us and the right person answers.'), lang('Contact Us'), '{{page:contact}}'),
        $shared('maker_band'),
    )),
);

// ── Questions ───────────────────────────────────────────────────────────
$public_pages[] = array(
    'key'              => 'faq',
    'name'             => lang('faq'),
    'folder'           => 'public',
    'title'            => lang('Frequently Asked Questions'),
    'meta_description' => lang('Answers about ordering from several makers, delivery, returns, reviews, your account and selling on the market.'),
    'tree'             => $page(array(
        $page_header(lang('Frequently Asked Questions'), lang('Orders, delivery, returns and the makers. Not answered here? Ask us from Help.')),
        $el('section', 'py-5', lang('Questions'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $faq_group('mk-faq-order', lang('Ordering'), array(
                            array(lang('Can I order from several makers at once?'), lang('Yes. Everything goes into one cart and one checkout, and we send it together.'), lang('several shops, cart, one order')),
                            array(lang('Who sells the products?'), lang('We do: every order is sold and sent by us, the makers make it. Your receipt and your return go to us.'), lang('seller, who sells, receipt, invoice')),
                            array(lang('Can I ask for a piece made to order?'), lang('Some makers take orders to measure. Ask from Help with the piece you have in mind and we ask the maker.'), lang('custom, made to order, personalised')),
                        )),
                        $faq_group('mk-faq-delivery', lang('Delivery and returns'), array(
                            array(lang('How long does delivery take?'), lang('Orders usually leave within three working days and arrive two to five working days later; made-to-order pieces say their own time.'), lang('delivery, shipping, how long')),
                            array(lang('How do I track my order?'), lang('With the link in the e-mail we send when it leaves, or from your account.'), lang('tracking, where is my order')),
                            array(lang('How do I return something?'), lang('Within 30 days of delivery: ask from Help with the order number and we send you the address and a label.'), lang('return, refund, exchange')),
                            array(lang('My piece arrived damaged. What now?'), lang('We are sorry. Send a photo from Help with the order number: we replace it or refund it, and you keep nothing broken.'), lang('damaged, broken, faulty, replace')),
                        )),
                        $faq_group('mk-faq-makers', lang('The makers'), array(
                            array(lang('How are the makers chosen?'), lang('We meet every maker and see their work before their shop opens, and we keep the market small.'), lang('makers, chosen, quality')),
                            array(lang('How do I review a maker?'), lang('On the maker\'s page, under their story: stars and a few words. Every review is read.'), lang('review, rating, feedback')),
                            array(lang('I make things. Can I sell here?'), lang('Tell us about your work: it takes ten minutes, and we answer every application.'), lang('sell, apply, open a shop')),
                        )),
                    ), '', '8'),
                ), '4', 'center'),
            )),
        )),
        $market_strip(lang('Still have a question?'), lang('Send it from Help: we answer every request and you can follow it from your account.'), lang('Help with an Order'), '{{page:help}}', 'pb-5'),
    )),
);

// ── Gift guide ──────────────────────────────────────────────────────────
// Ideas by who the gift is for, each from the makers of matching shops,
// and the smallest piece of each maker as the small gifts. Every card is a
// product of parts.php, so the prices follow its table.
$gift_ideas = array(
    'kitchen' => array('title' => lang('For the kitchen'), 'text' => lang('For whoever cooks for everyone.'), 'sellers' => array('clay', 'timber', 'grove'),
        'topics' => lang('kitchen, cooking, tableware, food gifts')),
    'wear'    => array('title' => lang('Something to wear'), 'text' => lang('Light enough to wear every day.'), 'sellers' => array('silver', 'loom'),
        'topics' => lang('jewellery, scarf, bag, accessories')),
    'walls'   => array('title' => lang('For the walls'), 'text' => lang('Prints in small numbered runs.'), 'sellers' => array('ink'),
        'topics' => lang('art, prints, posters, cards')),
);
$gift_sections = array();
$band_n = 0;
foreach ($gift_ideas as $key => $g) {
    $gift_cards = array();
    foreach ($g['sellers'] as $seller_key) {
        if (!isset($market_products[$seller_key])) continue;
        foreach (array_keys($market_products[$seller_key]) as $i) {
            if (count($gift_cards) < 4) $gift_cards[] = $product_card($seller_key, $i);
        }
    }
    $gift_sections[] = $el('section', 'py-5' . ($band_n % 2 === 1 ? ' bg-body-tertiary' : ''), $g['title'], array(
        $container(array(
            $section_header(lang('Gift ideas'), $g['title']),
            $para($g['text'], 'text-body-secondary mb-4'),
            $rise($row($gift_cards, '4'), 100),
        )),
    ), $searchable('gift-' . $key, $g['topics']));
    $band_n++;
}
// The smallest piece of each maker, by the price the shop shows.
$small_gifts = array();
foreach ($market_products as $seller_key => $products) {
    $cheapest = null;
    foreach (array_values($products) as $i => $p) {
        $amount = isset($p['price'][$base_currency]) ? $p['price'][$base_currency] : $p['price']['USD'];
        if ($cheapest === null || $amount < $cheapest[1]) $cheapest = array($i, $amount);
    }
    if ($cheapest !== null) $small_gifts[] = $product_card($seller_key, $cheapest[0]);
}

$public_pages[] = array(
    'key'              => 'gift_guide',
    'name'             => lang('gift-guide'),
    'folder'           => 'public',
    'title'            => lang('Gift Guide'),
    'meta_description' => lang('Handmade gift ideas from independent makers: for the kitchen, to wear, for the walls, and small gifts from every shop.'),
    'tree'             => $page(array_merge(
        array($page_header(lang('Gift Guide'), lang('Handmade gifts chosen from every shop of the market, by who they are for.'))),
        $gift_sections,
        array(
            $el('section', 'py-5' . ($band_n % 2 === 1 ? ' bg-body-tertiary' : ''), lang('Small Gifts'), array(
                $container(array(
                    $section_header(lang('From every maker'), lang('Small gifts')),
                    $rise($row($small_gifts, '4'), 100),
                )),
            ), $searchable('gift-small', lang('small gifts, cheap, stocking fillers, under budget'))),
            $market_strip(lang('Not sure what to choose?'), lang('Tell us who it is for and what you have in mind: we suggest a few pieces.'), lang('Ask Us'), '{{page:help}}'),
            $shared('maker_band'),
        )
    )),
);

// The home page's lists (home_sellers, home_posts) belong to the parts
// that build those lists; this part places no widget of its own.
$public_widgets = array(

    // The market's Google rating and its newest reviews, under the promises
    // of the home page. The widget draws nothing until a Places key and the
    // market's Place ID are saved, and this layout shows only while Google
    // returns reviews. Google asks for each review's author and its link,
    // and for "Google Maps" beside what is shown without a map.
    'google_reviews' => array(
        'page'   => 'home',
        'slug'   => lang('google-reviews'),
        'config' => array('regionType' => 'google_reviews'),
        'tree'   => $widget_root(array(
            $el('div', 'mt-5 pt-5 border-top', lang('Google Reviews'), array(
                $el('div', 'd-flex flex-wrap align-items-end justify-content-between gap-3 mb-4', lang('Section Header'), array(
                    $el('div', '', lang('Title'), array(
                        $para(lang('What buyers say'), 'pmk-eyebrow text-uppercase fw-semibold text-primary mb-2'),
                        $heading('h2', lang('Reviews on Google'), 'h3 fw-semibold mb-0'),
                    )),
                    $el('p', 'd-flex flex-wrap align-items-center gap-2 mb-0', lang('Rating'), array(
                        $icon('bi-star-fill', 'text-warning'),
                        $span('4.8', 'fs-5 fw-bold', lang('Average Rating'), $bind('__place_rating')),
                        $el('span', 'small text-body-secondary', lang('Number of ratings'), array(
                            $span('120', '', lang('Number'), $bind('__place_review_count')),
                            $span(' ' . lang('ratings'), '', lang('Label')),
                        )),
                    )),
                )),
                $row(array($loop(array($col(array(
                    $el('article', 'card h-100 border-0 shadow-sm rounded-4', lang('Review'), array(
                        $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
                            $el('div', 'd-flex align-items-center gap-3 mb-3', lang('Author'), array(
                                $image('', '', 'rounded-circle flex-shrink-0 object-fit-cover', array('width' => '44', 'height' => '44',
                                    '_attrs' => array($attr('referrerpolicy', 'no-referrer'), $attr('loading', 'lazy')),
                                    '_bindings' => array('src' => '__review_author_photo', 'eo_visible_if' => 'review_has_photo'))),
                                $el('div', '', lang('Name and time'), array(
                                    $link(lang('Author name'), '#', 'd-block fw-semibold link-body-emphasis text-decoration-none', array(),
                                        array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_author_url', 'text' => '__review_author_name'))),
                                    $span(lang('2 weeks ago'), 'small text-body-secondary', lang('When'), $bind('__review_relative_time')),
                                )),
                            )),
                            $el('p', 'small mb-2', lang('Review rating'), array(
                                $icon('bi-star-fill', 'text-warning'),
                                $span('5', 'ms-1 fw-semibold', lang('Rating'), $bind('__review_rating')),
                                $span('/5', 'text-body-secondary', lang('Out of')),
                            )),
                            $el('p', 'mb-4 flex-grow-1', lang('Review text'), array(), array('text' => lang('Review text'),
                                '_bindings' => array('text' => '__review_text', 'eo_visible_if' => 'review_has_text'))),
                            $link(lang('Read on Google Maps'), '#', 'small link-body-emphasis', array(),
                                array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_url'))),
                        )),
                    ), array('_fx' => array('effect' => 'fade', 'trigger' => 'view'))),
                ), '6', '4')))), '4'),
                $el('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 small', lang('Attribution'), array(
                    $link(lang('See all reviews on Google Maps'), '#', 'link-body-emphasis', array(),
                        array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__place_maps_url'))),
                    $span('Google Maps', 'text-body-secondary notranslate', lang('Google attribution'),
                        array('_attrs' => array($attr('translate', 'no')), '_bindings' => array('text' => '__google_attribution'))),
                )),
            ), $show_when('has_reviews')),
        )),
    ),
);

return array('pages' => $public_pages, 'widgets' => $public_widgets);
