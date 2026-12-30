<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Online Courses", its shop: the catalog the courses, the
 * membership and the gift cards are sold from, the course cards and lines
 * the pages place, the buy box on each course page and on the pricing page,
 * the product page with its reviews and questions, the Favourites, cart,
 * checkout and order pages, and the order receipt e-mail. Included after parts.php and mail.php in the same scope;
 * returns array('pages' => ..., 'widgets' => ..., 'catalog' => ...).
 *
 * A course is a product of its own group under the Courses group, so its
 * page's buy box lists that one product; the product grants the course's
 * private folder once its order is paid (no end date), and is not shipped.
 * The Membership group sells it by the year or as a subscription renewed
 * every month; both renew the buyer's membership by their days. Everything
 * here needs the shop: on a site without it the course pages keep their
 * enrolment request.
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
// Courses group under the site's top group, a group for each course and one
// for the membership under it, each with its product found again by its
// SKU. Prices in the base currency, USD for any currency not listed.
$course_groups = array(
    'courses' => array(
        'parent'      => 'root',
        'title'       => lang('Courses'),
        'description' => lang('The school\'s online courses and the all-access membership.'),
        'products'    => array(),
    ),
);
$n = 0;
foreach ($courses as $key => $c) {
    $course_groups['courses_' . $key] = array(
        'parent'      => 'courses',
        'title'       => $c['title'],
        'description' => $c['summary'],
        'sort_order'  => ++$n,
        'products'    => array(array(
            'sku'            => $c['sku'],
            'title'          => $c['title'],
            'description'    => $c['summary'] . ' ' . implode(' · ', $c['outcomes']),
            'price'          => $c['prices'],
            'shippable'      => false,
            'private_folder' => $c['folder'],
            'private_days'   => 0,
        )),
    );
}
$course_groups['membership'] = array(
    'parent'      => 'courses',
    'title'       => lang('Membership'),
    'description' => $membership['text'],
    'sort_order'  => ++$n,
    'products'    => array(
        array(
            'sku'             => $membership['sku'],
            'title'           => lang('All-Access Membership, One Year'),
            'description'     => $membership['text'] . ' ' . implode(' · ', $membership['items']) . ' · ' . lang('Renew when the year ends: nothing is charged by itself'),
            'price'           => $membership['prices'],
            'shippable'       => false,
            'membership_days' => $membership['days'],
            'featured'        => true,
        ),
        // Renewed by itself: each month's charge is an order that renews the
        // membership again. 31 days, so a long month leaves no gap between
        // two charges.
        array(
            'sku'             => 'COURSES-MEMBERSHIP-MONTHLY',
            'title'           => lang('All-Access Membership, Renewed Monthly'),
            'description'     => lang('The members\' library and the monthly live sessions, renewed every month until you stop it in My Account.') . ' ' . implode(' · ', $membership['items']),
            'price'           => array('USD' => 19, 'EUR' => 18, 'GBP' => 16, 'TRY' => 699),
            'shippable'       => false,
            'membership_days' => 31,
            'recurring'       => array('period' => 'Monthly'),
        ),
    ),
);

// Gift cards: the recipient's e-mail carries the code when the order
// completes. It is plain text: ^^amount^^ is the bare figure, so the e-mail
// writes the currency sign itself, as a character, not the entity the
// setting may hold (&#8378;).
$gift_symbol = html_entity_decode(defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '$', ENT_QUOTES, 'UTF-8');
$gift_email = array(
    'subject' => sprintf(lang('Your %s gift card for our courses'), pg_money_placed('^^amount^^', $gift_symbol)),
    'body'    => implode("\n\n", array(
        sprintf(lang('Someone gave you something to learn: a %s gift card for our online courses.'), pg_money_placed('^^amount^^', $gift_symbol)),
        lang('From') . ': ^^from_name^^' . "\n" . lang('Message') . ': ^^message^^',
        lang('Your code') . ': ^^code^^',
        lang('Choose a course and enter this code at the checkout.'),
    )),
);
$gift_cards = array(
    array(
        'sku'         => 'COURSES-GIFT-50',
        'title'       => lang('Course Gift Card'),
        'description' => lang('A gift card towards any course or the membership, sent by e-mail with its code.'),
        'price'       => array('USD' => 50, 'EUR' => 50, 'GBP' => 40, 'TRY' => 2000),
        'gift_card'   => $gift_email,
        'keywords'    => lang('gift card, gift, voucher, present, course'),
    ),
    array(
        'sku'         => 'COURSES-GIFT-100',
        'title'       => lang('Whole Course Gift Card'),
        'description' => lang('A gift card that pays for any one of our courses, sent by e-mail with its code.'),
        'price'       => array('USD' => 100, 'EUR' => 100, 'GBP' => 80, 'TRY' => 4000),
        'gift_card'   => $gift_email,
        'keywords'    => lang('gift card, gift, voucher, present, course'),
    ),
);
$course_groups['course_gift_cards'] = array(
    'parent'      => 'courses',
    'title'       => lang('Gift Cards'),
    'description' => lang('Gift cards for our courses, sent by e-mail with their code.'),
    'sort_order'  => ++$n,
    'products'    => $gift_cards,
);
$catalog = array(
    'folder'  => 'pinegrap_courses_catalog',
    // The Details tab of every product's page.
    'details' => array(
        lang('A course opens in My Courses as soon as the order is paid: sign in with the address you bought it with.'),
        lang('A membership opens the library as soon as the order is paid: in the account you bought it with, or with the member number we send you by e-mail.'),
        lang('A course has no end date: every lesson, its project and the instructor\'s feedback stay yours.'),
    ),
    'groups'  => $course_groups,
    // The enrolment request's fee (its payment setting): a hidden product,
    // in no group and not shipped.
    'fees'    => array(
        'enrolment_fee' => array(
            'sku'         => 'COURSES-ENROLMENT-FEE',
            'title'       => lang('Enrolment fee'),
            'description' => lang('The fee paid with an enrolment request.'),
            'price'       => array('USD' => 20, 'EUR' => 18, 'GBP' => 16, 'TRY' => 600),
        ),
    ),
);

// ── Pages ───────────────────────────────────────────────────────────────

// The shop's own pages: a product's page, Favourites, the cart, the
// checkout and the order.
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
// address names. Only a student who bought the course reviews it, with
// stars (includes/fn/reviews.php); anyone signed in may ask.
$thread_section = function ($name, $id, $widget_key) use ($el, $container, $row, $col, $widget, $fx, $fade_in) {
    return $el('section', 'py-5 border-top', $name, array(
        $container(array($row(array(
            $col(array($fx($el('div', '', $name, array($widget($widget_key))), $fade_in)), '', '8'),
        ), '', 'center'))),
    ), array('id' => $id));
};
$shop_pages[] = array_merge(
    $shop_page('product', lang('product-detail'), lang('Product'), 'product_detail', array(
        $thread_section(lang('Reviews'), 'reviews', 'product_reviews'),
        $thread_section(lang('Questions'), 'questions', 'product_questions'),
    )),
    array('search' => true, 'sitemap' => true, 'noindex' => false, 'meta_description' => lang('Product details, options, price, reviews and questions.'),
          'comments' => array('label' => lang('Review'), 'allow_new' => true, 'rating' => true, 'auto_publish' => true, 'show_date' => true, 'login' => true,
                              'notify_email' => '{{site_email}}')));
// The courses saved with the hearts. Every visitor can open it: one who is
// not signed in keeps a list in this browser until they sign in.
$shop_pages[] = $shop_page('favourites', lang('favourites'), lang('Favourites'), 'wishlist');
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

// A Bootstrap button component: the buy box's Add to cart, which the
// listing wraps in the form that adds the product.
$button = function ($text, $variant, $class = '', $extra = array()) {
    return array('type' => 'component', 'props' => array_merge(array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => $variant, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};

// A product's price, and under it the reference price the shop's rule names
// (the lowest price of the last days while an offer lowers the price, or
// the regular price); the line is left out for a product without one. $class
// is the price's own size and weight: the small line under it keeps to the
// page's text size. $box is the box around both.
$price = function ($sample, $class, $box = '') use ($el, $span, $bind) {
    return $el('div', $box, lang('Price'), array(
        $span($sample, $class, lang('Price'), $bind('__price_formatted')),
        $el('div', 'pg-hide-if-empty small text-body-secondary', lang('Reference Price'), array(
            $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
            $span($sample, '', lang('Price'), $bind('__reference_price')),
        )),
        pg_sw_stock_note(),
    ));
};
// The average of a product's reviews, shown once it has one.
$rating = function ($class = '') use ($el, $span, $icon, $bind, $show_when) {
    return $el('span', trim('d-inline-flex align-items-center gap-1 ' . $class), lang('Rating'), array(
        $icon('bi-star-fill', 'text-warning'),
        $span('4.8', 'fw-semibold', lang('Average Rating'), $bind('__rating_avg')),
        $span('12', 'text-body-secondary', lang('Number of ratings'), $bind('__rating_count')),
    ), $show_when('has_rating'));
};
// The heart that keeps a product in Favourites: drawn hidden, shown by the
// page's script, filled for a product already kept.
$heart = function ($class) use ($button, $el, $span, $attr) {
    $node = $button('', 'secondary', $class, array('btnType' => 'button', 'outline' => true, 'customName' => lang('Favourite'), '_bindings' => array('action' => 'catalog_wishlist')));
    $node['children'] = array(
        $el('i', 'bi bi-heart', '', array(), array('_attrs' => array($attr('aria-hidden', 'true')))),
        $span(lang('Add to favourites'), 'visually-hidden', lang('Screen Reader Text')),
    );
    return $node;
};

// A listing of one group's products, each drawn as $card; $most is how many
// the group holds. The cart opens after an add. Left out on a site without
// the shop.
$group_listing = function ($page_key, $group_key, $most, $card) use ($widget_root, $loop) {
    return array(
        'page'     => $page_key,
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:' . $group_key . '}}',
            'group_navigation'         => $most > 1 ? 'variant_sets' : 'none',
            'items_per_page'           => $most,
            'max_results'              => $most,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => false,
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => '',
        ),
        'tree'     => $widget_root(array($loop(array($card)))),
    );
};

// A course on sale as a card: its picture, subject and level, instructor
// and length are the page's own words; the name, the text, the rating and
// the price are its product's. It opens the course's page.
$course_card = function ($key) use ($courses, $instructors, $course_lessons, $el, $image, $para, $span, $icon, $photo, $attr, $subject_badge, $level_badge, $price, $rating) {
    $c = $courses[$key];
    return $el('article', 'card h-100 border-0 shadow-sm rounded-4 overflow-hidden pco-lift', lang('Course Card'), array(
        $el('div', 'ratio ratio-16x9 bg-body-tertiary', lang('Picture Frame'), array(
            $image($photo('course-' . $key, 800, 450), $c['title'], 'object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
        )),
        $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
            $el('div', 'd-flex flex-wrap align-items-center gap-2 mb-2', lang('Badges'), array($subject_badge($c['subject']), $level_badge($c['level']), $rating('small ms-auto'))),
            $el('h3', 'h5 fw-bold position-static', lang('Course Title'), array(
                $el('a', 'stretched-link link-body-emphasis text-decoration-none', lang('Link'), array(),
                    array('text' => $c['title'], 'href' => '{{page:course_' . $key . '}}', '_bindings' => array('text' => '__short_description'))),
            )),
            $el('div', 'pco-card-text small text-body-secondary mb-2', lang('Description'), array(), array('text' => $c['summary'], '_bindings' => array('text' => '__description'))),
            $para($instructors[$c['instructor']]['name'], 'small fw-semibold mb-3'),
            $el('div', 'd-flex flex-wrap align-items-center gap-3 small text-body-secondary mt-auto', lang('Course Details'), array(
                $el('span', 'd-inline-flex align-items-center gap-1', lang('Lessons'), array($icon('bi-collection-play'), $span(sprintf(lang('%d lessons'), count($course_lessons($key))), '', lang('Text')))),
                $el('span', 'd-inline-flex align-items-center gap-1', lang('Length'), array($icon('bi-clock'), $span($c['length'], '', lang('Text')))),
                $price(pg_design_template_price_text($c['prices']), 'fs-5 fw-bold text-body', 'ms-auto text-end'),
            )),
        )),
    ));
};
// A course as one line: its name, opening the course's page, and its price.
$course_line = function ($key) use ($courses, $el, $link, $price) {
    return $el('div', 'd-flex justify-content-between align-items-center gap-3 py-2 border-top', lang('Course Line'), array(
        $link($courses[$key]['title'], '{{page:course_' . $key . '}}', 'link-body-emphasis', array(), array('_bindings' => array('text' => '__short_description'))),
        $price(pg_design_template_price_text($courses[$key]['prices']), 'fw-bold', 'text-end'),
    ));
};
// The buy box: the price, Add to cart beside the heart, and the way to the
// product's page with its reviews and questions.
$buy_box = function ($sample, $label) use ($el, $link, $button, $price, $rating, $heart) {
    return $el('div', 'mb-3', lang('Buy Box'), array(
        $price($sample, 'display-6 fw-bold', 'mb-3'),
        $el('div', 'd-flex gap-2 mb-2', lang('Buy Button'), array(
            $button($label, 'primary', 'btn-lg flex-grow-1', array('_bindings' => array('action' => 'catalog_add_to_cart'))),
            $heart('btn-lg'),
        )),
        $el('div', 'd-flex flex-wrap align-items-center gap-2 small', lang('Reviews'), array(
            $rating(),
            $link(lang('Reviews and questions'), '#', 'fw-semibold', array(), array('_bindings' => array('href' => '__detail_url'))),
        )),
    ));
};
// The membership, by the year or renewed every month: each its own box with
// its name, its price and the way to join.
$membership_box = $el('div', 'border rounded-4 p-3 mb-3', lang('Membership'), array(
    $el('h3', 'h6 fw-bold mb-1', lang('Product Name'), array(
        $link(lang('All-Access Membership, One Year'), '#', 'link-body-emphasis text-decoration-none', array(), array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
    )),
    $price(pg_design_template_price_text($membership['prices']), 'fs-3 fw-bold text-primary', 'mb-2'),
    $el('div', 'd-grid', lang('Buy Button'), array(
        $button(lang('Become a member'), 'primary', '', array('_bindings' => array('action' => 'catalog_add_to_cart'))),
    )),
));
// A gift card of the pricing page's section.
$gift_box = $col(array(
    $el('article', 'card h-100 border-0 shadow-sm rounded-4 pco-lift', lang('Gift Card'), array(
        $el('div', 'card-body d-flex flex-column p-4', lang('Card Body'), array(
            $icon_tile('bi-gift', 'align-self-start mb-3'),
            $el('h3', 'h5 fw-bold position-static', lang('Product Name'), array(
                $link($gift_cards[0]['title'], '#', 'stretched-link link-body-emphasis text-decoration-none', array(), array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
            )),
            $el('div', 'pco-card-text small text-body-secondary', lang('Description'), array(), array('text' => $gift_cards[0]['description'], '_bindings' => array('text' => '__description'))),
            $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-3 mt-auto pt-3', lang('Buy Line'), array(
                $price(pg_design_template_price_text($gift_cards[0]['price']), 'fs-5 fw-bold', 'col'),
                $button(lang('Add to cart'), 'primary', 'position-relative z-2 text-nowrap', array('size' => 'sm', '_bindings' => array('action' => 'catalog_add_to_cart'))),
            )),
        )),
    )),
), '6', '4');

// The sample amount the receipt's bound figures hold in the editor.
$sample_price = pg_design_template_price_text($courses['web']['prices']);

// A line of the receipt's totals, shown while its flag holds.
$total_row = function ($name, $label, $token, $flag = '', $class = '', $style = 'text-align:right') use ($sample_price, $el, $span, $bind, $show_when, $mail_style) {
    return $el('tr', $class, $name, array(
        $el('td', 'ps-0' . ($class === '' ? ' text-body-secondary' : ''), lang('Label'), array($span($label, '', lang('Text')))),
        $el('td', 'pe-0 text-end', lang('Value'), array($span($sample_price, '', lang('Amount'), $bind($token))), $mail_style($style)),
    ), $flag !== '' ? $show_when($flag) : array());
};

$first_course = reset($courses);
$shop_widgets = array();
foreach ($courses as $key => $c) {
    $shop_widgets['buy_' . $key] = $group_listing('course_' . $key, 'courses_' . $key, 1, $buy_box(pg_design_template_price_text($c['prices']), lang('Buy the course')));
    // Placed on more pages than one; they name the page they lead to, so a
    // site that takes only some of the template's pages (site_capability.php)
    // and not that one gets no card leading nowhere.
    $shop_widgets['course_card_' . $key] = $group_listing('course_' . $key, 'courses_' . $key, 1, $course_card($key));
    $shop_widgets['course_line_' . $key] = $group_listing('course_' . $key, 'courses_' . $key, 1, $course_line($key));
}
$shop_widgets['buy_membership'] = $group_listing('pricing', 'membership', 2, $membership_box);
// The whole section is the widget's, so a site without the shop shows
// nothing in its place.
$shop_widgets['gift_cards'] = $group_listing('pricing', 'course_gift_cards', 12, $gift_box);
$shop_widgets['gift_cards']['tree'] = $widget_root(array(
    $el('section', 'py-5', lang('Gift Cards'), array(
        $container(array(
            $section_header(lang('For someone who wants to learn'), lang('Gift Cards')),
            $para(lang('Buy a card online: it comes by e-mail with its code and pays for any course or the membership.'), 'text-body-secondary mb-4'),
            $row(array($loop(array($gift_box))), '4'),
        )),
    ), $searchable('gift-cards', lang('gift card, voucher, present, birthday, gift'))),
));

$shop_widgets += array(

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
            'catalog_listing_page_id' => '{{tab:courses}}',
            'catalog_root_label'      => lang('Courses'),
            'not_found_message'       => lang('Product not found.'),
        ),
        'tree'     => 'starter',
    ),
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
    // The visitor's saved courses, on the Favourites page.
    'wishlist' => array(
        'page'     => 'favourites',
        'requires' => 'ecommerce',
        'slug'     => lang('favourites'),
        'config'   => array(
            'regionType'    => 'wishlist',
            'max_results'   => 100,
            'login_page_id' => '{{tab:login}}',
            'shop_page_id'  => '{{tab:courses}}',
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
            'cart_section_label'          => lang('Your courses'),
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

    // The receipt: the order's number and date, its courses, the totals,
    // the billing address, and the way into the classroom.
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
                                $span($first_course['title'], 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #ccfbf1')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span($sample_price, '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #ccfbf1;text-align:right')),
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
                $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Jane Cooper, Sample Street 1, Istanbul')), $bind('__billing_address_html'))),
            ), $mail_style('margin:0 0 16px')),
            $mail_box(array(
                $el('p', 'fw-semibold mb-1', lang('Title'), array(), array_merge(array('text' => lang('Your course is ready')), $mail_style('font-weight:600;margin:0 0 4px'))),
                $mail_para(lang('Once the payment is confirmed, a course opens in My Courses: sign in with the address you bought it with. A membership opens the library in the account you bought it with, or with the member number we send you by e-mail.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_button(lang('Go to My Courses'), '{{page:my_courses}}'),
            $mail_para(lang('Your order and its receipt are also on the order page:'), 'small mb-1', 'margin:0 0 4px;font-size:13px'),
            $link(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^', 'small', array($attr('style', 'font-size:13px;color:#0f766e'))),
        )),
    ),
);

return array('pages' => $shop_pages, 'widgets' => $shop_widgets, 'catalog' => $catalog);
