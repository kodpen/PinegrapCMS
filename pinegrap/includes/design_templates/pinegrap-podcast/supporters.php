<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Podcast Network", its supporters and its shop: the
 * support page (the tiers, what supporters get, a year given as a gift, a
 * gift of any amount),
 * the supporters' area (its home and a page for each bonus episode of
 * $bonus_episodes) in the supporters folder, and with the shop the catalog
 * (a group for the three tiers and one each for the tier renewed monthly,
 * the gift and the one-off gift), the support page's tier listing and buy
 * boxes, the product, cart, checkout and order pages and the order
 * receipt e-mail. Included after parts.php and mail.php in the same scope;
 * returns array('pages' => ..., 'widgets' => ..., 'catalog' => ...).
 *
 * A tier's product renews the buyer's membership by $membership_days once
 * its order is paid, and is not shipped. The supporters' pages sit in the
 * supporters folder, whose access is the membership: a supporter hears the
 * bonus episodes, anybody else is asked to sign in or to support. A bonus
 * episode's player is the page's own static audio element: the staff put
 * the recording's file in place in the designer.
 *
 * The Friend tier renewed monthly ($monthly_support) is a subscription:
 * the shop charges the card again each month until the supporter pauses or
 * cancels it from My Account, and each paid month renews the membership.
 *
 * The gift is a product without membership days: it would renew the
 * buyer's own membership, so the network opens the recipient's year by
 * hand from the order.
 *
 * The one-off gift is a donation product: the giver types the amount in
 * the cart, and no membership opens.
 *
 * The support page writes no price: each comes from the catalog with its
 * widget, so a price or an offer changed in the shop shows there. Without
 * the shop the page still stands: the widgets are left out and the page
 * links the contact page; no tree outside the shop's own
 * pages links a shop page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$supporter_pages = array();

// ── The catalog ─────────────────────────────────────────────────────────
// Made once when the template is first opened (_pg_tpl_catalog()): the
// Supporters group under the site's top group, and under it a group with
// the three tiers, which the support page lists, and a group of one product
// each for the buy boxes. A product is found again by its SKU.
$su_groups = array(
    'supporters' => array(
        'parent'      => 'root',
        'title'       => lang('Supporters'),
        'description' => lang('Monthly support for the network, with bonus episodes for supporters, a tier renewed monthly, a year of support as a gift and gifts of any amount.'),
        'products'    => array(),
    ),
);
$su_n = 0;
$su_tier_products = array();
foreach ($tiers as $su_key => $t) {
    $su_tier_products[] = array(
        'sku'             => $t['sku'],
        'title'           => $t['title'],
        'description'     => $t['text'] . ' ' . implode(' · ', $t['perks']),
        'price'           => $t['price'],
        'shippable'       => false,
        'membership_days' => $membership_days,
        'featured'        => $su_key === 'friend',
        'keywords'        => lang('support the podcast, supporter, membership, bonus episodes'),
    );
}
$su_groups['support_tiers'] = array(
    'parent'      => 'supporters',
    'title'       => lang('Supporter Tiers'),
    'description' => lang('Listener, Friend of the Network and Patron, each for a month at a time.'),
    'sort_order'  => ++$su_n,
    'products'    => $su_tier_products,
);
// The Friend tier renewed monthly, in a group of its own so that its buy
// box lists that one product.
$su_groups['support_monthly'] = array(
    'parent'      => 'supporters',
    'title'       => $monthly_support['title'],
    'description' => $monthly_support['text'],
    'sort_order'  => ++$su_n,
    'products'    => array(array(
        'sku'             => $monthly_support['sku'],
        'title'           => $monthly_support['title'],
        'description'     => $monthly_support['text'] . ' ' . implode(' · ', $tiers['friend']['perks']),
        'price'           => $monthly_support['price'],
        'shippable'       => false,
        'membership_days' => $monthly_support['days'],
        'recurring'       => array('period' => 'Monthly'),
        'featured'        => false,
        'keywords'        => lang('support the podcast, monthly subscription, auto-renew, pay monthly, supporter'),
    )),
);
foreach ($gift_memberships as $su_key => $g) {
    $su_groups['support_' . $su_key] = array(
        'parent'      => 'supporters',
        'title'       => $g['title'],
        'description' => $g['text'],
        'sort_order'  => ++$su_n,
        'products'    => array(array(
            'sku'         => $g['sku'],
            'title'       => $g['title'],
            'description' => $g['text'],
            'price'       => $g['price'],
            'shippable'   => false,
            'featured'    => false,
            'keywords'    => lang('gift, present, support the podcast, supporter'),
        )),
    );
}
$su_groups['support_once'] = array(
    'parent'      => 'supporters',
    'title'       => $one_off_gift['title'],
    'description' => $one_off_gift['text'],
    'sort_order'  => ++$su_n,
    'products'    => array(array(
        'sku'         => $one_off_gift['sku'],
        'title'       => $one_off_gift['title'],
        'description' => $one_off_gift['text'],
        'price'       => $one_off_gift['price'],
        'shippable'   => false,
        'donation'    => true,
        'featured'    => false,
        'keywords'    => lang('donation, donate, one-off gift, tip, support the podcast'),
    )),
);
$catalog = array(
    'folder'  => 'pinegrap_podcast_catalog',
    // The Details tab of every product's page.
    'details' => array(
        lang('Your support starts as soon as the order is paid. Bought while signed in, it opens the supporters\' area in your account; bought without an account, it opens with the member number we send you by e-mail.'),
        lang('A tier runs for a month: buy it again before it ends to keep the bonus episodes, or choose the tier renewed monthly. A gift is opened for the person you name within one working day.'),
        lang('A one-off gift opens no membership: type the amount you give in the cart; the suggested amount is only a start.'),
    ),
    'groups'  => $su_groups,
);

// ── The support page ────────────────────────────────────────────────────

// How supporting works, in three steps.
$su_steps = array(
    $step(1, lang('Choose a tier'), lang('Listener, Friend or Patron: each runs for a month and you can change it any time.')),
    $step(2, lang('Pay online'), lang('Pay at the checkout as for any order; the receipt comes by e-mail at once.')),
    $step(3, lang('Listen to the bonus episodes'), lang('The supporters\' area opens in the account you bought your support with, or with the member number from our e-mail.')),
);

// The Friend tier renewed monthly: what it is, its price and its buy box,
// beside how it is paused or cancelled. It fades in as it scrolls into
// view; without the shop the price and the button are left out and the
// contact link stays.
$su_monthly_box = $el('div', 'p-4 p-lg-5 rounded-4 border', lang('Renewed Monthly'), array(
    $row(array(
        $col(array(
            $icon_tile($monthly_support['icon'], 'mb-3'),
            $heading('h2', lang('Rather not buy every month?'), 'ppd-display h3 mb-2'),
            $para($monthly_support['text'], 'mb-3'),
            $check_list(array(
                lang('Everything a Friend of the Network gets'),
                lang('Charged on the same day each month, with a receipt by e-mail'),
                lang('Pause, resume or cancel it under My Account, My Subscriptions'),
            ), 'list-unstyled small mb-0'),
        ), '', '8'),
        $col(array(
            $widget('buy_monthly'),
            $link(lang('Questions? Write to us'), '{{page:contact}}', 'btn btn-link btn-sm px-0'),
        ), '', '4', '', '12', 'text-lg-end'),
    ), '4', '', 'align-items-center'),
));

// The gift: what it is, and its buy box with the price.
$su_gift = $gift_memberships['gift'];
$su_gift_box = $el('div', 'p-4 p-lg-5 rounded-4 bg-primary-subtle', lang('Gift'), array(
    $row(array(
        $col(array(
            $icon_tile($su_gift['icon'], 'mb-3'),
            $heading('h2', $su_gift['title'], 'ppd-display h3 mb-2'),
            $para($su_gift['text'], 'mb-2'),
            $para(lang('Pay for it here and tell us in the order\'s notes who it is for: we open their year and write to them within one working day.'), 'small mb-0'),
        ), '', '8'),
        $col(array(
            $widget('buy_gift'),
            $link(lang('Ask about a gift'), '{{page:contact}}', 'btn btn-link btn-sm px-0'),
        ), '', '4', '', '12', 'text-lg-end'),
    ), '4', '', 'align-items-center'),
));

// The one-off gift: for whoever would rather not join a tier.
$su_once_box = $el('div', 'p-4 p-lg-5 rounded-4 border', lang('One-Off Gift'), array(
    $row(array(
        $col(array(
            $icon_tile($one_off_gift['icon'], 'mb-3'),
            $heading('h2', lang('Give once'), 'ppd-display h3 mb-2'),
            $para($one_off_gift['text'], 'mb-2'),
            $para(lang('Type the amount you give in the cart. Every gift, large or small, goes to the recordings.'), 'small mb-0'),
        ), '', '8'),
        $col(array(
            $widget('buy_once'),
            $link(lang('Give another way'), '{{page:contact}}', 'btn btn-link btn-sm px-0'),
        ), '', '4', '', '12', 'text-lg-end'),
    ), '4', '', 'align-items-center'),
));

$supporter_pages[] = array(
    'key'              => 'support',
    'name'             => lang('support-us'),
    'folder'           => 'public',
    'title'            => lang('Support Us'),
    'meta_description' => lang('Support the network from a few a month: bonus episodes, episodes without sponsor mentions, questions for the guests and a seat at the live recording.'),
    'tree'             => $page(array(
        $page_header(lang('Support Us'),
            lang('Every podcast of the network is free to hear. Supporters keep it that way, and hear a little more.')),
        $el('section', 'py-5', lang('Tiers'), array(
            $container(array(
                $section_header(lang('Supporters'), lang('Choose how you support')),
                $para(lang('Listener keeps the microphones on, Friend adds the bonus episodes, and Patron takes a seat at the live recording.'), 'lead text-body-secondary mb-4'),
                $widget('buy_tiers'),
                $el('p', 'text-center mt-3 mb-0', lang('Questions'), array(
                    $link(lang('Questions? Write to us'), '{{page:contact}}', 'btn btn-link'),
                )),
            )),
        ), $searchable('pd-tiers', lang('support, supporter, membership, tier, price, monthly, bonus episodes'))),
        $fx($el('section', 'pb-5', lang('Renewed Monthly'), array(
            $container(array($su_monthly_box)),
        ), $searchable('pd-monthly', lang('subscription, renewed monthly, auto-renew, monthly payment, pause, cancel'))), $fade_in),
        $el('section', 'py-5 bg-body-tertiary', lang('What Supporters Get'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $section_header(lang('Supporters'), lang('What supporters get')),
                        $check_list(array(
                            lang('Bonus episodes every month, in the supporters\' area'),
                            lang('Every episode without sponsor mentions'),
                            lang('Questions for the guests before we record'),
                            lang('Your name in the episode notes, if you like'),
                            lang('A seat at the live recording each season'),
                        )),
                    ), '', '6'),
                    $col(array(
                        $heading('h2', lang('How it works'), 'ppd-display h4 mb-3'),
                        $el('ol', 'list-unstyled mb-0', lang('Steps'), $su_steps),
                    ), '', '6'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $el('section', 'py-5', lang('Gift'), array(
            $container(array($su_gift_box)),
        ), $searchable('pd-gift', lang('gift, present, a year of support'))),
        $fx($el('section', 'pb-5', lang('One-Off Gift'), array(
            $container(array($su_once_box)),
        ), $searchable('pd-once', lang('donate, donation, one-off, once, tip, any amount'))), $fade_in),
        $el('section', 'pb-5', lang('FAQ'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $heading('h2', lang('Questions about supporting'), 'ppd-display h4 mb-3'),
                        $link(lang('All questions'), '{{page:faq}}', 'btn btn-outline-primary px-4'),
                    ), '', '4'),
                    $col(array(
                        $el('div', 'accordion', lang('Questions'), array(
                            $faq(1, lang('Does my support renew by itself?'), lang('Only if you choose the tier renewed monthly: you pay each month until you pause or cancel it under My Account. Any other tier runs for a month from the day the order is paid; buy it again to keep the bonus episodes.'), lang('renew, cancel, subscription, automatic'), 'pd-support'),
                            $faq(2, lang('Where do I hear the bonus episodes?'), lang('In the supporters\' area, where they play in the browser. It opens in the account you bought your support with, or with the member number from our e-mail.'), lang('bonus episodes, where, listen, sign in'), 'pd-support'),
                            $faq(3, lang('Can I support without paying online?'), lang('Yes. Write to us and we send you our bank details; your support starts when it arrives.'), lang('bank transfer, pay, without card'), 'pd-support'),
                        ), array('id' => 'pd-support')),
                    ), '', '8'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);

// ── The supporters' area ────────────────────────────────────────────────

// A link tile of the supporters' home: an icon, a title, a line, the link.
$su_tile = function ($icon_name, $title, $text, $href) use ($el, $para, $link, $col, $icon_tile) {
    return $col(array(
        $el('article', 'card h-100 border-0 shadow-sm rounded-4 ppd-lift', $title, array(
            $el('div', 'card-body p-4', lang('Card Body'), array(
                $icon_tile($icon_name, 'mb-3'),
                $el('h2', 'ppd-display h5 mb-2 position-static', lang('Title'), array(
                    $link($title, $href, 'stretched-link link-body-emphasis text-decoration-none'),
                )),
                $para($text, 'small text-body-secondary mb-0'),
            )),
        )),
    ), '6', '4');
};

// A bonus episode's card: the podcast it belongs to, its length, its title
// (the link to its page) and what it holds.
$su_bonus_card = function ($key) use ($el, $para, $span, $link, $col, $icon, $bonus_episodes, $podcasts) {
    $b = $bonus_episodes[$key];
    return $col(array(
        $el('article', 'card h-100 border-0 shadow-sm rounded-4 ppd-lift', lang('Bonus Episode Card'), array(
            $el('div', 'card-body p-4', lang('Card Body'), array(
                $el('p', 'd-flex flex-wrap align-items-center gap-2 small text-primary mb-2', lang('Details'), array(
                    $icon('bi-soundwave'),
                    $span($podcasts[$b['podcast']]['title'], 'fw-semibold', lang('Podcast')),
                    $span('·', '', lang('Separator')),
                    $span(sprintf(lang('%d min'), $b['minutes']), '', lang('Length')),
                )),
                $el('h3', 'ppd-display h5 mb-2 position-static', lang('Title'), array(
                    $link($b['title'], '{{page:bonus_' . $key . '}}', 'stretched-link link-body-emphasis text-decoration-none'),
                )),
                $para($b['summary'], 'small text-body-secondary mb-0'),
            )),
        )),
    ), '', '4');
};
$su_bonus_cards = array();
foreach (array_keys($bonus_episodes) as $su_key) $su_bonus_cards[] = $su_bonus_card($su_key);

$supporter_pages[] = array(
    'key'              => 'supporters_home',
    'name'             => lang('supporters'),
    'folder'           => 'supporters',
    'title'            => lang('Supporters\' Area'),
    'meta_description' => lang('The supporters\' own pages: the bonus episodes, questions for the guests and the supporters\' newsletter.'),
    'search'           => false,
    'sitemap'          => false,
    'tree'             => $page(array(
        $page_header(lang('Supporters\' Area'), lang('Thank you for keeping the microphones on. Here are this month\'s bonus episodes, and the ways to take part.')),
        $el('section', 'py-5', lang('Bonus Episodes'), array(
            $container(array(
                $section_header(lang('Only for supporters'), lang('Bonus episodes')),
                $row($su_bonus_cards, '4'),
            )),
        )),
        $el('section', 'py-5 bg-body-tertiary', lang('Supporter Links'), array(
            $container(array(
                $row(array(
                    $su_tile('bi-question-circle', lang('Ask the Next Guest'), lang('Send us your question for a guest before we record.'), '{{page:contact}}'),
                    $su_tile('bi-envelope-paper', lang('The Supporters\' Newsletter'), lang('What we are recording next, sent once a month.'), '{{page:newsletter}}'),
                    $su_tile('bi-person-circle', lang('My Account'), lang('Your details, your orders and when your support ends.'), '{{page:my_account}}'),
                ), '4'),
            )),
        )),
        $el('section', 'py-5', lang('Renewal'), array(
            $container(array(
                $el('div', 'p-4 rounded-4 bg-primary-subtle d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3', lang('Renewal'), array(
                    $el('div', '', lang('Text'), array(
                        $heading('h2', lang('Keep your support going'), 'ppd-display h5 mb-1'),
                        $para(lang('A tier runs for a month. Buy it again before it ends, or choose the tier renewed monthly, and the bonus episodes stay open without a gap.'), 'small mb-0'),
                    )),
                    $link(lang('Compare the tiers'), '{{page:support}}', 'btn btn-primary px-4 text-nowrap'),
                )),
            )),
        )),
    ), false),
);

// A bonus episode's page: the podcast and length over the title, the
// player, what the episode holds, and the way back to the other bonus
// episodes.
$su_bonus_names = array('outtakes' => lang('bonus-outtakes'), 'askus' => lang('bonus-supporters-questions'), 'live' => lang('bonus-live-recording'));
foreach ($bonus_episodes as $su_key => $b) {
    $su_podcast = $podcasts[$b['podcast']];
    $supporter_pages[] = array(
        'key'              => 'bonus_' . $su_key,
        'name'             => $su_bonus_names[$su_key],
        'folder'           => 'supporters',
        'title'            => $b['title'],
        'meta_description' => $b['summary'],
        'search'           => false,
        'sitemap'          => false,
        'tree'             => $page(array(
            $page_header($b['title'], $b['summary'], array(
                $el('p', 'd-flex flex-wrap align-items-center gap-2 small mt-3 mb-0', lang('Details'), array(
                    $span(lang('Bonus episode'), 'badge text-bg-primary', lang('Badge')),
                    $span($su_podcast['title'], 'fw-semibold', lang('Podcast')),
                    $span('·', '', lang('Separator')),
                    $span(sprintf(lang('%d min'), $b['minutes']), '', lang('Length')),
                )),
            )),
            $el('section', 'py-5', lang('Episode'), array(
                $container(array(
                    $row(array(
                        $col(array(
                            $player($b['title']),
                            $heading('h2', lang('Episode Notes'), 'ppd-display h4 mb-3'),
                            $para($b['summary'], 'mb-3'),
                            $para(lang('Recorded for the network\'s supporters. Please keep it among supporters: it is not in the public feed.'), 'small text-body-secondary mb-4'),
                            $link(lang('All bonus episodes'), '{{page:supporters_home}}', 'btn btn-outline-primary px-4'),
                        ), '', '8'),
                    ), '4', 'center'),
                )),
            )),
        ), false),
    );
}

// ── The shop's pages ────────────────────────────────────────────────────

// The shop's own pages: a product's page, the cart, the checkout and the
// order.
$su_shop_page = function ($key, $name, $title, $widget_key) use ($page, $widget) {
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
$supporter_pages[] = array_merge($su_shop_page('product', lang('product-detail'), lang('Product'), 'product_detail'),
    array('search' => true, 'sitemap' => true, 'noindex' => false, 'meta_description' => lang('Product details, options and price.')));
$supporter_pages[] = $su_shop_page('cart', lang('cart'), lang('Shopping Cart'), 'cart');
$supporter_pages[] = $su_shop_page('checkout', lang('checkout'), lang('Checkout'), 'checkout');
$supporter_pages[] = $su_shop_page('order', lang('order-summary'), lang('Order Summary'), 'order_view');

// The order receipt, sent to the billing address when an order is placed.
$supporter_pages[] = array_merge($mail_settings, array(
    'key'      => 'email_order',
    'requires' => 'ecommerce',
    'name'     => lang('email-order-receipt'),
    'title'    => lang('Order Receipt E-mail'),
    'tree'     => $mail_page(array($widget('email_order'))),
));

// ── Widgets ─────────────────────────────────────────────────────────────

// A Bootstrap button component: a buy box's Add to cart, which the
// listing wraps in the form that adds the product.
$su_button = function ($text, $variant, $class = '', $extra = array()) {
    return array('type' => 'component', 'props' => array_merge(array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => $variant, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};

// A product's price with what it is for ("a month") and, under it, the
// price before an offer or the lowest of the last 30 days while the product
// is on one; both words are empty otherwise and that line goes.
$su_price = function ($prices, $label) use ($el, $span, $bind, $money) {
    return $el('div', 'mb-3', lang('Price'), array(
        $span($money($prices), 'ppd-price display-6 fw-bold', lang('Value'), $bind('__price_formatted')),
        $span($label, 'small ms-1', lang('Label')),
        $el('div', 'pg-hide-if-empty small text-body-secondary text-wrap', lang('Reference Price'), array(
            $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
            $span($money($prices), '', lang('Price'), $bind('__reference_price')),
        )),
        pg_sw_stock_note(),
    ));
};

// A listing of a group's products on the support page; the cart opens
// after an add. Left out on a site without the shop.
$su_listing = function ($group_key, $limit, $empty, $children) use ($widget_root) {
    return array(
        'page'     => 'support',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:' . $group_key . '}}',
            'group_navigation'         => $limit > 1 ? 'variant_sets' : 'none',
            'items_per_page'           => $limit,
            'max_results'              => $limit,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => false,
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => $empty,
        ),
        'tree'     => $widget_root($children),
    );
};
// A buy box: the one product of a group, as its price over its button.
$su_buy_box = function ($group_key, $label, $price) use ($su_listing, $loop, $el, $su_button) {
    return $su_listing($group_key, 1, '', array($loop(array(
        $el('div', 'mb-2', lang('Buy Box'), array(
            $price,
            $el('div', 'd-grid', lang('Buy Button'), array(
                $su_button($label, 'primary', '', array('_bindings' => array('action' => 'catalog_add_to_cart'))),
            )),
        )),
    ))));
};

// A line of the receipt's totals, shown while its flag holds.
$su_total_row = function ($name, $label, $token, $sample, $flag = '', $class = '', $style = 'text-align:right') use ($el, $span, $bind, $show_when, $mail_style) {
    return $el('tr', $class, $name, array(
        $el('td', 'ps-0' . ($class === '' ? ' text-body-secondary' : ''), lang('Label'), array($span($label, '', lang('Text')))),
        $el('td', 'pe-0 text-end', lang('Value'), array($span($sample, '', lang('Amount'), $bind($token))), $mail_style($style)),
    ), $flag !== '' ? $show_when($flag) : array());
};
$su_sample_price = $money($tiers['friend']['price']);

$supporter_widgets = array();
// The tiers: a card for each product of the tiers' group, with its name
// (the link to its page), what it gives, its price a month and its button.
$su_tier = $tiers['friend'];
$supporter_widgets['buy_tiers'] = $su_listing('support_tiers', 12, lang('Support cannot be bought online right now: write to us and we will find a way.'), array(
    $row(array($loop(array(
        $col(array(
            $el('article', 'card h-100 border-0 shadow-sm rounded-4 p-4 text-center ppd-lift position-relative', lang('Tier Card'), array(
                $icon_tile('bi-headphones', 'align-self-center mb-3'),
                $el('h3', 'ppd-display h4 mb-3 position-static', lang('Title'), array(
                    $link($su_tier['title'], '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                        array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
                )),
                $el('div', 'text-body-secondary mb-3', lang('Description'), array(),
                    array_merge(array('text' => $su_tier['text'] . ' ' . implode(' · ', $su_tier['perks'])), $bind('__description'))),
                $el('div', 'mt-auto', lang('Buy Line'), array(
                    $su_price($su_tier['price'], lang('a month')),
                    $su_button(lang('Become a supporter'), 'primary', 'position-relative z-2', array('_bindings' => array('action' => 'catalog_add_to_cart'))),
                )),
            )),
        ), '', '4'),
    ))), '4', 'center'),
));
$supporter_widgets['buy_monthly'] = $su_buy_box('support_monthly', lang('Support monthly'), $su_price($monthly_support['price'], lang('a month')));
$supporter_widgets['buy_gift'] = $su_buy_box('support_gift', lang('Give a year'), $su_price($su_gift['price'], lang('a year')));
$supporter_widgets['buy_once'] = $su_buy_box('support_once', lang('Give once'), $su_price($one_off_gift['price'], lang('suggested')));

$supporter_widgets += array(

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
            'catalog_listing_page_id' => '{{tab:support}}',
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

    // The receipt: the order's number and date, its tiers, the totals,
    // the billing address, and the way into the supporters' area.
    'email_order' => array(
        'page'     => 'email_order',
        'requires' => 'ecommerce',
        'slug'     => lang('order'),
        'config'   => array('regionType' => 'order_view', 'date_format' => ''),
        'tree'     => $widget_root(array(
            $mail_heading(lang('Thank you for your support')),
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
                                $span($tiers['friend']['title'], 'fw-semibold', lang('Product Name'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary', lang('Text')),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #fed7aa')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span($su_sample_price, '', lang('Amount'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #fed7aa;text-align:right')),
                        )),
                    )),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
            $el('table', 'table table-sm mb-4', lang('Totals'), array(
                $el('tbody', '', lang('Rows'), array(
                    $su_total_row(lang('Subtotal'), lang('Subtotal'), '__order_subtotal', $su_sample_price),
                    $su_total_row(lang('Discount'), lang('Discount'), '__order_discount', $su_sample_price, 'has_discount'),
                    $su_total_row(lang('Tax'), lang('VAT'), '__order_tax', $su_sample_price, 'has_tax'),
                    $su_total_row(lang('Total'), lang('Total'), '__order_total', $su_sample_price, '', 'fw-bold', 'text-align:right;font-weight:700'),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 24px')),
            $el('div', '', lang('Billing Address'), array(
                $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Billing Address'))),
                $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Jane Cooper, Sample Street 1, Istanbul')), $bind('__billing_address_html'))),
            ), $mail_style('margin:0 0 16px')),
            $mail_box(array(
                $el('p', 'fw-semibold mb-1', lang('Title'), array(), array_merge(array('text' => lang('Your bonus episodes are waiting')), $mail_style('font-weight:600;margin:0 0 4px'))),
                $mail_para(lang('Once the payment is confirmed, the supporters\' area opens in the account you bought your support with, or with the member number we send you by e-mail. A gift is opened for the person you named within one working day.'), 'mb-0', 'margin:0'),
            ), lang('Next Step')),
            $mail_button(lang('Go to the Supporters\' Area'), '{{page:supporters_home}}'),
            $mail_para(lang('Your order and its receipt are also on the order page:'), 'small mb-1', 'margin:0 0 4px;font-size:13px'),
            $link(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^', 'small', array($attr('style', 'font-size:13px;color:#c2410c'))),
        )),
    ),
);

return array('pages' => $supporter_pages, 'widgets' => $supporter_widgets, 'catalog' => $catalog);
