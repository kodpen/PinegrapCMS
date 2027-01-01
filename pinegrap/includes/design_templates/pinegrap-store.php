<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Design template "Online Store": a shop front. A home page that shows four
 * categories, each in a layout of its own (a grid, a pinned look, a lookbook, a
 * strip), a header whose menu opens the categories, the shop with its
 * filters, one product page for every product, the cart, checkout and the
 * order summary, the sign-in and account pages, a help page, a contact page
 * whose messages become conversations (the inbox and the conversation page),
 * a blog with its post page, a staff area (the blog's form, the staff
 * directory), a support center that searches the whole site and a
 * newsletter that collects e-mail addresses. The header's search box looks
 * through the products; the support center's looks through everything.
 * Built on Bootstrap 5.
 * Read by pg_design_templates() (includes/fn/designer.php).
 *
 * Opening the template gives the site the catalog the pages list ('catalog':
 * a store group with four categories and their products, the pictures from
 * includes/design_templates/pinegrap-store/) and the newsletter's contact
 * group ('contact_groups'), each made once and found again by its name the
 * next time (_pg_tpl_catalog(), _pg_tpl_contact_groups()).
 *
 * The newsletter is one form: the newsletter page owns it (its fields, its
 * contact group, its welcome e-mail) and the band at the foot of the other
 * pages is a widget that shows that same form, so every sign-up lands in one
 * list whichever page it came from.
 *
 * Placeholders, filled when the template is opened (pg_design_template_prepare()):
 *   {{page:<key>}}                  address of the template page with that key
 *   {{tab:<key>}}                   that page in a widget setting; its id once published
 *   {{folder:<key>}}                id of that template folder
 *   {{product_group:<key>}}         id of a group of the catalog below ('root': the site's top group)
 *   {{product_group_path:<key>}}    that group's address on the shop page
 *   {{product_group_image:<key>}}   that group's picture
 *   {{contact_group:<key>}}         id of a contact group below
 *   {{site_name}}, {{site_email}}, {{year}}
 * See includes/design_templates/hello-pinegrap.php for widgets, shared
 * components and 'requires'.
 *
 * The version follows the template, not the software: raise it whenever the
 * pages change, so a design records which edition it started from.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

$panel_url = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '') . '/welcome.php';

// ── Node builders ───────────────────────────────────────────────────────
// Same shapes the editor's createNode() produces; the editor gives every
// node its id when the tabs open.
$el = function ($tag, $class, $name, $children = array(), $extra = array()) {
    $props = array('tag' => $tag, 'cssClass' => $class);
    if ($name !== '') $props['customName'] = $name;
    return array('type' => 'semantic', 'props' => array_merge($props, $extra), 'children' => $children);
};
$heading = function ($tag, $text, $class, $extra = array()) {
    return array('type' => 'content', 'props' => array_merge(array('contentType' => 'heading', 'tag' => $tag, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};
$para = function ($text, $class = '', $extra = array()) {
    return array('type' => 'content', 'props' => array_merge(array('contentType' => 'paragraph', 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};
$link = function ($text, $href, $class, $attrs = array(), $extra = array()) {
    $props = array('contentType' => 'link', 'text' => $text, 'href' => $href, 'cssClass' => $class);
    if ($attrs) $props['_attrs'] = $attrs;
    return array('type' => 'content', 'props' => array_merge($props, $extra), 'children' => array());
};
$image = function ($src, $alt, $class, $extra = array()) {
    return array('type' => 'content', 'props' => array_merge(array('contentType' => 'image', 'src' => $src, 'alt' => $alt,
        'fluid' => false, 'rounded' => false, 'cssClass' => $class), $extra), 'children' => array());
};
$icon = function ($name, $class) use ($el) {
    return $el('i', 'bi ' . $name . ' ' . $class, '', array(), array('_attrs' => array(array('name' => 'aria-hidden', 'value' => 'true'))));
};
$span = function ($text, $class, $name = '', $extra = array()) use ($el) {
    return $el('span', $class, $name, array(), array_merge(array('text' => $text), $extra));
};
$container = function ($children, $class = '') {
    return array('type' => 'container', 'props' => array('fluid' => false, 'cssClass' => $class), 'children' => $children);
};
// A gutter above 4 is wider than the container's side padding and pushes a
// phone screen sideways; wider gaps are given from lg up (g-4 g-lg-5).
$row = function ($children, $gutter = '', $justify = '', $class = '') {
    return array('type' => 'row', 'props' => array('gutter' => $gutter, 'justify' => $justify, 'align' => '', 'cssClass' => $class), 'children' => $children);
};
$col = function ($children, $md = '', $lg = '', $sm = '', $xs = '12', $class = '') {
    return array('type' => 'col', 'props' => array('xs' => $xs, 'sm' => $sm, 'md' => $md, 'lg' => $lg, 'xl' => '', 'xxl' => '',
                                                  'offsetXs' => '', 'offsetMd' => '', 'order' => '', 'cssClass' => $class), 'children' => $children);
};
$root = function ($children) {
    return array('type' => 'root', 'props' => array('cssClass' => 'd-flex flex-column min-vh-100'), 'children' => $children);
};
$widget_root = function ($children) {
    return array('type' => 'root', 'props' => array(), 'children' => $children);
};
$loop = function ($children) {
    return array('type' => 'loop_area', 'props' => array(), 'children' => $children);
};
$widget = function ($key) {
    return array('type' => 'shared_ref', 'props' => array('templateWidget' => $key), 'children' => array());
};
$shared = function ($key) {
    return array('type' => 'shared_ref', 'props' => array('templateShared' => $key), 'children' => array());
};
$bind = function ($token) {
    return array('_bindings' => array('text' => $token));
};
$show_when = function ($flag) {
    return array('_bindings' => array('eo_visible_if' => $flag));
};
// Motion: a node's interaction (props._fx, played by pg_fx.src.js, which
// honours reduced motion). $rise lets the items of a row slide up one after
// another as they scroll in.
$fx = function ($node, $effect) {
    $node['props']['_fx'] = $effect;
    return $node;
};
$rise = function ($node, $stagger = 90) use ($fx) {
    return $fx($node, array('effect' => 'slide-up', 'trigger' => 'view', 'stagger' => $stagger));
};
// A widget's listing fades in as it scrolls into view; the motion sits on a
// plain wrapper, as a widget's own tree is the widget's.
$listing_in = function ($widget_node) use ($fx) {
    return $fx(array('type' => 'semantic', 'props' => array('tag' => 'div', 'cssClass' => '', 'customName' => lang('Products')), 'children' => array($widget_node)),
        array('effect' => 'fade', 'trigger' => 'view', 'duration' => 600));
};
// A part of a page the site search can point a result at (Search and SERP in
// the editor's options): its anchor, the switch, and the topics a visitor
// may search for that the part does not say itself.
$searchable = function ($id, $topics = '') {
    $props = array('id' => $id, 'searchSection' => true);
    if ($topics !== '') $props['searchKeywords'] = $topics;
    return $props;
};
// The language switcher button: the server draws it for each request and
// leaves it out while the site has a single language, so it can stay in the
// header of every site.
$lang_switcher = function ($class = '', $variant = 'secondary') {
    return array('type' => 'component', 'props' => array(
        'componentType' => 'language_switcher',
        'variant' => $variant, 'outline' => true, 'size' => 'sm',
        'align' => 'lg-end', 'display' => 'name', 'icon' => 'translate',
        'cssClass' => $class,
    ), 'children' => array());
};
$attr = function ($name, $value) {
    return array('name' => $name, 'value' => $value);
};
// A Bootstrap button component.
$button = function ($text, $variant, $class = '', $extra = array()) {
    return array('type' => 'component', 'props' => array_merge(array('componentType' => 'btn', 'btnElement' => 'button', 'btnType' => 'submit',
        'variant' => $variant, 'text' => $text, 'cssClass' => $class), $extra), 'children' => array());
};
// The product card's Add to Cart: the listing wraps the card in the form
// that adds the product.
$add_to_cart = function ($text, $variant, $class = '', $outline = false) use ($button) {
    return $button($text, $variant, $class, array('size' => 'sm', 'outline' => $outline, '_bindings' => array('action' => 'catalog_add_to_cart')));
};
// The favourite heart in the corner of a product card, above the card's
// stretched link: the listing marks it with the card's product and draws it
// hidden, the page's script shows it, filled for a product the visitor
// saved. A product group's card has none.
$heart = function () use ($button, $el, $span, $attr) {
    $node = $button('', 'secondary', 'position-absolute top-0 end-0 m-2 z-2 rounded-circle shadow-sm',
        array('btnType' => 'button', 'size' => 'sm', 'customName' => lang('Favourite'), '_bindings' => array('action' => 'catalog_wishlist')));
    $node['children'] = array(
        $el('i', 'bi bi-heart', '', array(), array('_attrs' => array($attr('aria-hidden', 'true')))),
        $span(lang('Add to favourites'), 'visually-hidden', lang('Screen Reader Text')),
    );
    return $node;
};

// The sample picture a product card shows until the widget fills it in.
$sample_product = 'https://picsum.photos/seed/pinegrap-store-product/600/600';

// ── The parts every page repeats ────────────────────────────────────────

// The categories of the catalog below, in the order the menus list them.
$categories = array(
    'electronics' => array('title' => lang('Electronics'), 'icon' => 'bi-headphones', 'text' => lang('Headphones, watches, speakers and cameras.')),
    'home'        => array('title' => lang('Home & Living'), 'icon' => 'bi-lamp', 'text' => lang('Lamps, mugs, clocks and pots for every room.')),
    'fashion'     => array('title' => lang('Fashion'), 'icon' => 'bi-handbag', 'text' => lang('Bags, sunglasses and accessories for every day.')),
    'sports'      => array('title' => lang('Sports & Outdoors'), 'icon' => 'bi-bicycle', 'text' => lang('Gear for the road, the trail and the gym.')),
);
$category_url = function ($key) {
    return '{{page:shop}}/{{product_group_path:' . $key . '}}';
};

// The line above the header: a word on shipping and returns. A shared
// component, written once for every page.
$announcement = function () use ($el, $icon, $span) {
    return $el('p', 'd-flex align-items-center gap-2 mb-0 text-body-secondary', lang('Announcement'), array(
        $icon('bi-truck', 'text-primary'),
        $span(lang('Sent the same working day · Easy returns'), ''),
    ));
};

// The bar above the header: the announcement on the left, the language
// switcher, the cart link and the login region on the right. A shared
// component like the header under it: the two system widgets and the
// announcement are placed inside it. On a phone the links sit closer
// together; where they still do not fit, the login region moves under them
// as a whole instead of breaking its two-word labels.
$account_bar = function () use ($el, $widget, $shared, $lang_switcher) {
    return $el('div', 'bg-body-tertiary border-bottom small', lang('Account Bar'), array(
        $el('div', 'container d-flex flex-wrap align-items-center justify-content-between gap-2 py-1', lang('Account Area'), array(
            $el('div', 'd-none d-md-block', lang('Announcement Area'), array($shared('announcement'))),
            $el('div', 'd-flex flex-wrap align-items-center justify-content-end column-gap-1 column-gap-sm-2 row-gap-1 ms-auto', lang('Account Links'), array(
                $lang_switcher('text-nowrap'), $widget('cart_link'), $widget('login_region'),
            )),
        )),
    ));
};
// Every page places the bar as one shared component, so a change to it is
// made once for the whole site. The builder above is the component's tree.
$account_bar_tree = $account_bar;
$account_bar = function () use ($shared) {
    return $shared('account_bar');
};

// The header: the store's name, the search over the products, and the
// category bar whose first item opens every category at once (a mega menu).
// The links to the current page are marked active on the server (smart
// active state), which is what lets one header serve every page.
$header = function () use ($el, $link, $icon, $span, $image, $categories, $category_url, $attr) {
    $mega = array();
    foreach ($categories as $key => $c) {
        $mega[] = $el('div', 'col-6 col-lg-3', $c['title'], array(
            $el('a', 'd-block text-decoration-none link-body-emphasis', lang('Category Link'), array(
                $el('div', 'ratio ratio-4x3 rounded-3 overflow-hidden bg-body-tertiary mb-2', lang('Picture Frame'), array(
                    $image('{{product_group_image:' . $key . '}}', $c['title'], 'object-fit-cover',
                        array('_attrs' => array($attr('loading', 'lazy')))),
                )),
                $span($c['title'], 'd-block fw-semibold', lang('Category Name')),
                $span($c['text'], 'd-block small text-body-secondary', lang('Category Text')),
            ), array('href' => $category_url($key))),
        ));
    }
    $items = array(
        $el('li', 'nav-item dropdown position-static', lang('All Categories'), array(
            $el('a', 'nav-link dropdown-toggle fw-semibold', lang('Menu Button'), array(
                $icon('bi-grid-3x3-gap', 'me-1'),
                $span(lang('All Categories'), ''),
            ), array('href' => '#', '_attrs' => array(
                $attr('role', 'button'),
                $attr('data-bs-toggle', 'dropdown'),
                $attr('aria-expanded', 'false'),
            ))),
            $el('div', 'dropdown-menu w-100 mt-0 border-0 border-top rounded-0 shadow py-4', lang('Mega Menu'), array(
                $el('div', 'container', lang('Mega Menu Container'), array(
                    $el('div', 'row g-4', lang('Categories'), $mega),
                )),
            )),
        )),
    );
    foreach ($categories as $key => $c) {
        $items[] = $el('li', 'nav-item', lang('Nav Item'), array($link($c['title'], $category_url($key), 'nav-link')));
    }
    $items[] = $el('li', 'nav-item ms-lg-auto', lang('Nav Item'), array($link(lang('All Products'), '{{page:shop}}', 'nav-link fw-semibold text-primary')));
    $items[] = $el('li', 'nav-item', lang('Nav Item'), array($link(lang('Blog'), '{{page:blog}}', 'nav-link')));
    $items[] = $el('li', 'nav-item', lang('Nav Item'), array($link(lang('Help'), '{{page:search}}', 'nav-link')));
    $items[] = $el('li', 'nav-item', lang('Nav Item'), array($link(lang('Contact us'), '{{page:contact}}', 'nav-link')));

    return $el('header', 'bg-body border-bottom', lang('Site Header'), array(
        $el('div', 'container d-flex flex-wrap align-items-center gap-3 py-3', lang('Header Top'), array(
            $link('{{site_name}}', '{{page:home}}', 'fs-4 fw-bold text-decoration-none link-body-emphasis me-lg-4'),
            // The shop page's own search: its listing reads ?query=.
            $el('form', 'd-flex flex-grow-1 order-last order-lg-0 col-12 col-lg', lang('Search Form'), array(
                $el('div', 'input-group', lang('Search Box'), array(
                    $el('input', 'form-control', '', array(), array('_attrs' => array(
                        $attr('type', 'search'),
                        $attr('name', 'query'),
                        $attr('placeholder', lang('Search for a product…')),
                        $attr('aria-label', lang('Search for a product')),
                    ))),
                    $el('button', 'btn btn-primary px-3', lang('Search Button'), array(
                        $icon('bi-search', ''),
                    ), array('_attrs' => array($attr('type', 'submit'), $attr('aria-label', lang('Search'))))),
                )),
            ), array('_attrs' => array($attr('action', '{{page:shop}}'), $attr('method', 'get'), $attr('role', 'search')))),
            // Outside the navbar, so an icon of its own rather than
            // .navbar-toggler-icon, whose picture the navbar supplies.
            $el('button', 'btn btn-outline-secondary d-lg-none ms-auto', lang('Toggler'), array(
                $icon('bi-list', 'fs-5'),
            ), array('_attrs' => array(
                $attr('type', 'button'),
                $attr('data-bs-toggle', 'collapse'),
                $attr('data-bs-target', '#ps-nav'),
                $attr('aria-controls', 'ps-nav'),
                $attr('aria-expanded', 'false'),
                $attr('aria-label', lang('Toggle navigation')),
            ))),
        )),
        $el('nav', 'navbar navbar-expand-lg py-0 border-top', lang('Category Bar'), array(
            $el('div', 'container', lang('Category Bar Container'), array(
                $el('div', 'collapse navbar-collapse', lang('Nav Links'), array(
                    $el('ul', 'navbar-nav w-100 gap-lg-2', lang('Nav Menu'), $items),
                ), array('id' => 'ps-nav')),
            )),
        ), array('smartActive' => true)),
    ));
};

// The guest parcel lookup (track_shipment.php in the software folder):
// the order number and the billing e-mail show an order's parcels without
// signing in.
$track_url = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : 'pinegrap') . '/track_shipment.php';

// The footer: about the store, the categories, help and the account.
$footer = function () use ($el, $para, $link, $icon, $heading, $categories, $category_url, $attr, $track_url) {
    // A list link only a signed-in or only a signed-out visitor gets.
    $signed_in = function ($l) { return array('show_if' => 'not_empty', 'link' => $l); };
    $signed_out = function ($l) { return array('show_if' => 'empty', 'link' => $l); };
    $list = function ($title, $links) use ($el, $heading) {
        $items = array();
        foreach ($links as $l) {
            $items[] = isset($l['show_if'])
                ? $el('li', 'mb-2', lang('List Item'), array($l['link']), array(
                    '_bindings'   => array('show_if' => '__visit_signed_in'),
                    '_bindParams' => array('show_if' => array('op' => $l['show_if'])),
                ))
                : $el('li', 'mb-2', lang('List Item'), array($l));
        }
        return $el('div', 'col-6 col-lg-2', $title, array(
            $heading('h2', $title, 'h6 text-uppercase small fw-bold mb-3'),
            $el('ul', 'list-unstyled small mb-0', lang('Links'), $items),
        ));
    };
    $plain = 'link-body-emphasis text-decoration-none';
    $shop_links = array();
    foreach ($categories as $key => $c) $shop_links[] = $link($c['title'], $category_url($key), $plain);
    $shop_links[] = $link(lang('Gift Cards'), $category_url('gift_cards'), $plain);
    $shop_links[] = $link(lang('All Products'), '{{page:shop}}', $plain);
    $social = function ($name, $label) use ($el, $icon, $attr) {
        return $el('a', 'link-body-emphasis fs-5', $label, array($icon($name, '')), array('href' => '#', '_attrs' => array($attr('aria-label', $label))));
    };

    return $el('footer', 'mt-auto bg-body text-body pt-5 pb-4 border-top', lang('Site Footer'), array(
        $el('div', 'container', lang('Footer Container'), array(
            $el('div', 'row g-4', lang('Footer Columns'), array(
                $el('div', 'col-12 col-lg-3', lang('About the Store'), array(
                    $link('{{site_name}}', '{{page:home}}', 'fs-5 fw-bold text-decoration-none link-body-emphasis'),
                    $para(lang('Good products at fair prices, packed with care and sent the same day.'), 'small text-body-secondary mt-2 mb-3'),
                    $el('div', 'd-flex gap-3', lang('Social Links'), array(
                        $social('bi-instagram', 'Instagram'),
                        $social('bi-facebook', 'Facebook'),
                        $social('bi-twitter-x', 'X'),
                        $social('bi-youtube', 'YouTube'),
                    )),
                )),
                $list(lang('Shop'), $shop_links),
                $list(lang('Help'), array(
                    $link(lang('Support Center'), '{{page:search}}', $plain),
                    $link(lang('Shipping & Returns'), '{{page:help}}', $plain),
                    $link(lang('Track Your Shipment'), $track_url, $plain),
                    $link(lang('Contact us'), '{{page:contact}}', $plain),
                    $link(lang('Blog'), '{{page:blog}}', $plain),
                    $link(lang('Newsletter'), '{{page:newsletter}}', $plain),
                )),
                $list(lang('My Account'), array(
                    $signed_out($link(lang('Log In'), '{{page:login}}', $plain)),
                    $signed_out($link(lang('Sign Up'), '{{page:register}}', $plain)),
                    $signed_in($link(lang('My Account'), '{{page:my_account}}', $plain)),
                    $signed_in($link(lang('My Orders'), '{{page:my_account}}', $plain)),
                    $link(lang('Inbox'), '{{page:inbox}}', $plain),
                    $link(lang('Shopping Cart'), '{{page:cart}}', $plain),
                    $link(lang('Favourites'), '{{page:favourites}}', $plain),
                    $link(lang('Affiliate Program'), '{{page:affiliate}}', $plain),
                    $signed_in($link(lang('Log out'), '{{page:logout}}', $plain)),
                )),
                $el('div', 'col-6 col-lg-3', lang('Contact Details'), array(
                    $heading('h2', lang('Get in Touch'), 'h6 text-uppercase small fw-bold mb-3'),
                    $el('p', 'small d-flex align-items-center gap-2 mb-2', lang('Email'), array(
                        $icon('bi-envelope', 'text-primary'),
                        $link('hello@example.com', 'mailto:hello@example.com', 'link-body-emphasis text-decoration-none text-break'),
                    )),
                    // The number never breaks; in a 320 px column it moves under its icon.
                    $el('p', 'small d-flex flex-wrap align-items-center column-gap-2 mb-0', lang('Phone'), array(
                        $icon('bi-telephone', 'text-primary'),
                        $link('+90 555 000 00 00', 'tel:+905550000000', 'link-body-emphasis text-decoration-none text-nowrap'),
                    )),
                )),
            )),
            // No payment marks: the text is written once, the shop's methods change.
            $el('div', 'border-top mt-4 pt-4 text-center', lang('Footer Bottom'), array(
                $para('© {{year}} {{site_name}}', 'small text-body-secondary mb-0'),
            )),
        )),
    ), array('_attrs' => array($attr('data-bs-theme', 'dark'))));
};

// A page of the store: the account bar, the shared header, the page's own
// content, the newsletter band (left off where it would be in the way: the
// cart, checkout, the account pages) and the shared footer.
$page = function ($main, $newsletter = true) use ($root, $account_bar, $shared, $el, $widget) {
    $children = array(
        $account_bar(),
        $shared('header'),
        $el('main', '', lang('Main Content'), $main),
    );
    if ($newsletter) $children[] = $widget('newsletter_band');
    $children[] = $shared('footer');
    return $root($children);
};

// The staff pages' own menu, under the header: one shared component.
$staff_bar = function () use ($el, $link) {
    $item = function ($key, $text) use ($link) {
        return $link($text, '{{page:' . $key . '}}', 'nav-link px-0');
    };
    return $el('div', 'bg-body-tertiary border-bottom', lang('Staff Bar'), array(
        $el('div', 'container d-flex flex-wrap align-items-center gap-4 py-2 small', lang('Staff Bar Container'), array(
            $el('span', 'badge text-bg-secondary', lang('Staff Badge'), array(), array('text' => lang('Staff'))),
            $el('nav', 'nav nav-underline gap-4', lang('Staff Links'), array(
                $item('staff', lang('Staff Area')),
                $item('blog_new', lang('New Blog Post')),
                $item('staff_entry', lang('Add to the Staff Directory')),
                $item('inbox', lang('Inbox')),
            ), array('smartActive' => true)),
        )),
    ));
};

// A page of the staff area: the staff bar under the header, no newsletter.
$staff_page = function ($main) use ($root, $account_bar, $shared, $el) {
    return $root(array(
        $account_bar(),
        $shared('header'),
        $shared('staff_bar'),
        $el('main', '', lang('Main Content'), $main),
        $shared('footer'),
    ));
};

// The top band of the inner pages: title and one sentence.
$page_header = function ($title, $lead) use ($el, $heading, $para, $container) {
    return $el('header', 'py-5 bg-body-tertiary border-bottom', lang('Page Header'), array(
        $container(array(
            $heading('h1', $title, 'display-6 fw-bold mb-2'),
            $para($lead, 'lead text-body-secondary mb-0'),
        )),
    ));
};

// The heading over a section: a small line above, the title, and a link to
// everything on the right.
$section_header = function ($eyebrow, $title, $more_text = '', $more_href = '') use ($el, $heading, $para, $link) {
    $text = array(
        $para($eyebrow, 'text-primary fw-semibold text-uppercase small mb-1'),
        $heading('h2', $title, 'h3 fw-bold mb-0'),
    );
    $children = array($el('div', '', lang('Text'), $text));
    if ($more_text !== '') $children[] = $link($more_text, $more_href, 'link-primary text-decoration-none fw-semibold text-nowrap');
    return $el('div', 'd-flex flex-wrap align-items-end justify-content-between gap-2 mb-4', lang('Section Header'), $children);
};

// The four promises of the store, under the products.
$benefits = function ($class = 'py-5 border-top') use ($el, $icon, $para, $container, $row, $col, $rise) {
    $item = function ($icon_name, $title, $text) use ($el, $icon, $para, $col) {
        return $col(array(
            $el('div', 'd-flex align-items-start gap-3', lang('Benefit'), array(
                $el('div', 'd-inline-flex align-items-center justify-content-center rounded-3 bg-primary-subtle text-primary p-3 flex-shrink-0', lang('Icon Box'), array(
                    $icon($icon_name, 'fs-4'),
                )),
                $el('div', '', lang('Text'), array(
                    $para($title, 'fw-semibold mb-1'),
                    $para($text, 'small text-body-secondary mb-0'),
                )),
            )),
        ), '', '3', '6');
    };
    return $el('section', $class, lang('Benefits'), array(
        $container(array(
            $rise($row(array(
                $item('bi-truck', lang('Fast dispatch'), lang('Orders placed by 3 pm on a working day leave the same day.')),
                $item('bi-arrow-repeat', lang('Easy returns'), lang('Changed your mind? Send it back, and the money goes back the way you paid.')),
                $item('bi-credit-card', lang('Ways to pay'), lang('The checkout lists every way you can pay before you place your order.')),
                $item('bi-headset', lang('Friendly support'), lang('A real person answers, on weekdays from 9 to 6.')),
            ), '4')),
        )),
    ));
};

// ── Product cards: the layouts of the home page's category listings ─────

// The product's name, linked to its page; the whole card is the link.
$product_title = function ($tag, $class) use ($el, $link) {
    return $el($tag, $class, lang('Product Name'), array(
        $link(lang('Wireless Headphones'), '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
            array('_bindings' => array('text' => '__short_description', 'href' => '__detail_url'))),
    ));
};
$product_picture = function ($frame, $class = 'object-fit-cover') use ($el, $image, $sample_product, $attr) {
    return $el('div', $frame, lang('Picture Frame'), array(
        $image($sample_product, lang('Product'), $class, array(
            '_attrs'    => array($attr('loading', 'lazy')),
            '_bindings' => array('src' => '__image_url', 'alt' => '__short_description'),
        )),
    ));
};
// The price, and under it the reference price the shop's rule names (the
// lowest price of the last days while an offer lowers the price, or the
// regular price): its label and amount are empty for a product without
// one, and Hide when empty then leaves the line out.
$price = function ($class) use ($el, $span, $bind) {
    return $el('div', $class, lang('Price'), array(
        $span(lang('$89.00'), '', lang('Price'), $bind('__price_formatted')),
        $el('div', 'pg-hide-if-empty small fw-normal text-body-secondary', lang('Reference Price'), array(
            $span(lang('Lowest price of the last 30 days'), 'me-1', lang('Label'), $bind('__reference_label')),
            $span(lang('$89.00'), '', lang('Price'), $bind('__reference_price')),
        )),
        pg_sw_stock_note(),
    ));
};

// Grid: a picture, the category, the name, the price and the button.
$card_grid = function () use ($el, $col, $product_title, $product_picture, $price, $add_to_cart, $heart) {
    return $col(array(
        $el('div', 'card h-100 border-0 shadow-sm overflow-hidden', lang('Product Card'), array(
            $product_picture('ratio ratio-1x1 bg-body-tertiary'),
            $heart(),
            $el('div', 'card-body d-flex flex-column', lang('Card Body'), array(
                $product_title('h3', 'h6 card-title mb-3'),
                $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mt-auto position-relative z-2', lang('Price and Button'), array(
                    $price('fw-bold fs-5'),
                    $add_to_cart(lang('Add to Cart'), 'primary'),
                )),
            )),
        )),
    ), '4', '3', '', '6');
};

// Lookbook: a square picture with the name and the price on a frosted
// label.
$card_lookbook = function () use ($el, $col, $product_title, $product_picture, $price, $heart) {
    return $col(array(
        $el('div', 'position-relative rounded-4 overflow-hidden h-100', lang('Product Card'), array(
            $product_picture('ratio ratio-1x1'),
            $heart(),
            $el('div', 'position-absolute bottom-0 start-0 end-0 m-3 p-3 rounded-3 bg-body bg-opacity-75 shadow-sm', lang('Label'), array(
                $product_title('h3', 'h6 mb-1 text-truncate'),
                $price('small fw-semibold text-body-secondary'),
            )),
        )),
    ), '', '3', '', '6');
};

// Strip: small cards side by side, scrolled sideways on a phone.
$card_strip = function () use ($el, $col, $product_title, $product_picture, $price, $add_to_cart, $heart) {
    return $col(array(
        $el('div', 'card h-100 border shadow-none', lang('Product Card'), array(
            $product_picture('ratio ratio-4x3 bg-body-tertiary'),
            $heart(),
            $el('div', 'card-body', lang('Card Body'), array(
                $product_title('h3', 'h6 card-title mb-1'),
                $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 position-relative z-2', lang('Price and Button'), array(
                    $price('fw-semibold'),
                    $add_to_cart(lang('Add'), 'primary', '', true),
                )),
            )),
        )),
    ), '4', '3', '6', '9');
};

// A home page listing: the products of one category, in one of the layouts
// above, four at most, without the search, the sorting or the pages.
$home_listing = function ($group, $card = null, $row_class = '', $gutter = '4') use ($widget_root, $row, $loop) {
    return array(
        'page'     => 'home',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:' . $group . '}}',
            'group_navigation'         => 'variant_sets',
            'items_per_page'           => 4,
            'max_results'              => 4,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            // The notice after an add names this store's cart, not the one
            // the visitor happened to see last on a site with two shops.
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => lang('Product not found.'),
        ),
        'tree'     => $widget_root($card ? array(
            $row(array($loop(array($card()))), $gutter, '', $row_class),
        ) : array()),
    );
};

// The pieces of the pinned look, three products of Home & Living: a pin on
// each in the picture and a line beside it. A pin, its number and its line
// are tied to their product by its SKU, never by its place in the list, so a
// product that is gone takes its pin with it, the others keep theirs, and a
// product that is not in the picture is not listed beside it.
$look_pieces = array(1 => 'PGS-2001', 2 => 'PGS-2002', 3 => 'PGS-2003');
$look_listing = function ($slug, $children) use ($home_listing) {
    $widget = $home_listing('home');
    $widget['slug'] = $slug;
    $widget['config']['items_per_page'] = $widget['config']['max_results'] = 24;
    $widget['config']['group_navigation'] = 'none';
    $widget['config']['empty_message'] = ' ';
    $widget['tree']['children'] = $children;
    return $widget;
};
$look_when = function ($sku) {
    return array('show_if' => array('op' => 'eq', 'value' => $sku));
};
// The pins, drawn in the picture's frame: links for the mouse only, a screen
// reader and the keyboard have the same products in the list.
$look_pins = function () use ($link, $loop, $attr, $look_pieces, $look_when, $look_listing) {
    $pins = array();
    foreach ($look_pieces as $n => $sku) {
        $pins[] = $link((string)$n, '#', 'pg-store-pin pg-store-pin-' . $n . ' text-bg-primary text-decoration-none',
            array($attr('aria-hidden', 'true'), $attr('tabindex', '-1')),
            array('_label' => lang('Pin'), '_bindings' => array('href' => '__detail_url', 'show_if' => '__name'), '_bindParams' => $look_when($sku)));
    }
    return $look_listing(lang('home-look-pins'), array($loop($pins)));
};
$look_lines = function () use ($el, $span, $image, $loop, $rise, $attr, $bind, $product_title, $price, $sample_product, $look_pieces, $look_when, $look_listing) {
    $numbers = array();
    $asked = array('_bindings' => array(), '_bindParams' => array());
    foreach ($look_pieces as $n => $sku) {
        $numbers[] = $span((string)$n, 'pg-store-num text-bg-primary', lang('Number'),
            array('_bindings' => array('show_if' => '__name'), '_bindParams' => $look_when($sku)));
        $name = $n === 1 ? 'show_if' : 'show_if_' . $n;
        $asked['_bindings'][$name] = '__name';
        $asked['_bindParams'][$name] = array('op' => 'eq', 'value' => $sku);
    }
    $asked['_bindParams']['show_if']['join'] = 'any';
    $line = $el('li', 'position-relative d-flex align-items-center gap-3 tpl-large-wrap', lang('Piece'), array_merge($numbers, array(
        $image($sample_product, '', 'pg-store-thumb', array(
            '_attrs'    => array($attr('loading', 'lazy')),
            '_bindings' => array('src' => '__image_url'),
        )),
        $el('div', 'flex-grow-1 min-w-0', lang('Text'), array(
            $product_title('h3', 'h6 fw-semibold mb-0'),
            $el('p', 'small text-body-secondary mb-0', lang('Category'), array(), array_merge(array('text' => lang('Home & Living')), $bind('__category_name'))),
        )),
        $price('fw-semibold text-end'),
    )), $asked);
    return $look_listing(lang('home-look'), array(
        $rise($el('ol', 'list-unstyled d-grid gap-3 mb-4', lang('Pieces'), array($loop(array($line)))), 100),
    ));
};

// ── Form fields ─────────────────────────────────────────────────────────
$field = function ($id, $label, $control, $class = 'mb-3') use ($el, $attr) {
    return $el('div', $class, $label, array(
        $el('label', 'form-label', lang('Label'), array(), array('text' => $label, '_attrs' => array($attr('for', $id)))),
        $control,
    ));
};
$input = function ($id, $type, $name, $autocomplete = '', $required = true, $extra_attrs = array(), $cf = array()) use ($el, $attr) {
    $attrs = array($attr('type', $type), $attr('name', $name));
    if ($required) $attrs[] = $attr('required', '');
    if ($autocomplete !== '') $attrs[] = $attr('autocomplete', $autocomplete);
    $props = array('id' => $id, '_attrs' => array_merge($attrs, $extra_attrs));
    if ($cf) $props['_cf'] = $cf;
    return $el('input', 'form-control', '', array(), $props);
};
$textarea = function ($id, $name, $rows, $required = true, $cf = array()) use ($el, $attr) {
    $attrs = array($attr('name', $name), $attr('rows', (string)$rows));
    if ($required) $attrs[] = $attr('required', '');
    $props = array('id' => $id, '_attrs' => $attrs);
    if ($cf) $props['_cf'] = $cf;
    return $el('textarea', 'form-control', '', array(), $props);
};
$submit = function ($text, $name, $class = 'btn btn-primary px-4') use ($el, $attr) {
    return $el('button', $class, $name, array(), array('text' => $text, '_attrs' => array($attr('type', 'submit'))));
};
$captcha = function () use ($el) {
    return $el('div', 'mb-3', lang('CAPTCHA'), array(), array('_bindings' => array('section' => 'captcha')));
};
// The consent box under the newsletter's e-mail field: what was agreed to
// is stored with the sign-up.
$consent = function ($id) use ($el, $attr) {
    return $el('div', 'form-check small', lang('Consent'), array(
        $el('input', 'form-check-input', '', array(), array('id' => $id, '_attrs' => array(
            $attr('type', 'checkbox'), $attr('name', 'consent'), $attr('value', 'yes'), $attr('required', ''),
        ))),
        $el('label', 'form-check-label', lang('Label'), array(), array(
            'text'   => lang('I would like to receive e-mails about new products and offers. I can unsubscribe at any time.'),
            '_attrs' => array($attr('for', $id)),
        )),
    ));
};
// The newsletter's e-mail field and button, in one line. The address is the
// contact's, so the sign-up becomes a contact of the newsletter's group.
$newsletter_line = function ($id) use ($el, $attr, $submit) {
    return $el('div', 'input-group input-group-lg mb-3', lang('E-mail and Button'), array(
        $el('label', 'visually-hidden', lang('Label'), array(), array('text' => lang('Email'), '_attrs' => array($attr('for', $id)))),
        $el('input', 'form-control', '', array(), array('id' => $id, '_cf' => array('contact_field' => 'email_address'), '_attrs' => array(
            $attr('type', 'email'), $attr('name', 'email'), $attr('required', ''), $attr('autocomplete', 'email'),
            $attr('placeholder', lang('Your e-mail address')),
        ))),
        $submit(lang('Subscribe'), lang('Send'), 'btn btn-primary px-4'),
    ));
};

// A file field; what is sent is kept in the template folder named. One
// that takes only pictures is a collection's image kind.
$file = function ($id, $name, $folder, $accept = 'image/*', $required = false) use ($el, $attr) {
    $attrs = array($attr('type', 'file'), $attr('name', $name), $attr('accept', $accept));
    if ($required) $attrs[] = $attr('required', '');
    return $el('input', 'form-control', '', array(), array('id' => $id, '_attrs' => $attrs,
        '_cf' => array('upload_folder_id' => '{{folder:' . $folder . '}}')
            + ($accept === 'image/*' ? array('kind' => 'image') : array())));
};

// ── Blog, inbox and staff parts ─────────────────────────────────────────

// A picture that leaves with its row when the record has none (the
// pg-hide-if-empty row of the form widgets).
$optional_image = function ($token, $alt_token, $class, $frame, $sample, $alt, $extra = array()) use ($el, $image) {
    return $el('div', 'pg-hide-if-empty', lang('Picture'), array(
        $el('span', 'pg-field-value d-block ' . $frame, lang('Picture Frame'), array(
            $image($sample, $alt, $class, array_merge(array('_bindings' => array('src' => $token, 'alt' => $alt_token)), $extra)),
        )),
    ));
};

// A blog post card of the lists (the blog page and the home page).
$post_card = function () use ($el, $heading, $para, $span, $link, $col, $optional_image, $bind) {
    return $col(array(
        $el('article', 'card h-100 border-0 shadow-sm rounded-4 overflow-hidden', lang('Post Card'), array(
            $optional_image('cover_image', 'title', 'card-img-top object-fit-cover', 'ratio ratio-16x9',
                'https://picsum.photos/seed/pinegrap-store-post/800/450', lang('Cover Image')),
            $el('div', 'card-body d-flex flex-column', lang('Card Body'), array(
                $para(lang('Date'), 'small text-body-secondary mb-2', $bind('submitted_date_and_time')),
                $el('h2', 'h5 card-title fw-bold', lang('Post Title'), array(
                    $link(lang('How to choose headphones you will wear every day'), '#',
                        'stretched-link link-body-emphasis text-decoration-none', array(),
                        array('_bindings' => array('text' => 'title', 'href' => 'form_item_view'))),
                )),
                $para(lang('A short summary of the post. It is what makes a visitor open it, so two sentences are enough.'),
                    'card-text text-body-secondary', $bind('summary')),
                $span(lang('Read More'), 'mt-auto small fw-semibold text-primary', lang('Read More')),
            )),
        )),
    ), '6', '4');
};

// The record's Edit button, shown to whoever may edit the submissions of
// its form; it opens the record in the control panel and comes back.
$edit_button = function () use ($link) {
    return $link(lang('Edit'), '#', 'btn btn-sm btn-outline-secondary', array(),
        array('_bindings' => array('href' => '__edit_url', 'eo_visible_if' => 'can_edit')));
};

// Summarize the post with AI: with the visitor's own assistant (each link
// opens it with a question about the post's address) or with the browser's
// built-in model, whose button the browser shows only where it can
// summarize and whose points come into the box below. Shown for a post
// anybody may open.
$ai_summary = function () use ($el, $link, $icon, $span, $attr, $bind, $show_when) {
    $assistant = function ($text, $token) use ($link, $attr) {
        return $link($text, '#', 'btn btn-sm btn-outline-secondary', array($attr('rel', 'noopener nofollow')),
            array('target' => '_blank', '_bindings' => array('href' => $token)));
    };
    return $el('aside', 'border rounded-4 p-3 mb-4', lang('AI Summary'), array(
        $el('div', 'd-flex flex-wrap align-items-center gap-2', lang('AI Buttons'), array(
            $icon('bi-stars', 'text-primary'),
            $span(lang('Summarize this post with AI'), 'small fw-semibold me-1', lang('Label')),
            $assistant('ChatGPT', '__ai_chatgpt_url'),
            $assistant('Claude', '__ai_claude_url'),
            $assistant('Perplexity', '__ai_perplexity_url'),
            $assistant('Google AI', '__ai_google_url'),
            $el('button', 'btn btn-sm btn-primary', lang('Summarize Here Button'), array(), array(
                'text' => lang('Summarize here'), '_bindings' => array('action' => 'ai_summarize'))),
        )),
        $el('div', 'small mt-3', lang('Summary Box'), array(), array_merge(
            array('text' => lang('The main points of the post, written by the visitor\'s browser.')), $bind('__ai_summary'))),
    ), $show_when('has_ai_links'));
};

// The comments of a record page (a post's comments, a conversation's
// replies), in the reading column: the page's Comments widget, which reads
// the record the page's view above it shows.
$comments_section = function ($name, $widget_key) use ($el, $container, $row, $col, $widget) {
    return $el('section', 'pb-5', $name, array(
        $container(array(
            $row(array(
                $col(array($widget($widget_key)), '', '8'),
            ), '', 'center'),
        )),
    ));
};

// A Messages node: the notices and errors of the form it sits in.
$messages = function ($class = '') {
    return array('type' => 'content', 'props' => array('contentType' => 'messages', 'cssClass' => $class), 'children' => array());
};

// A thread of the Comments widget: the comments in the widget's order, each
// a card with its writer, badges, date, the comment it answers where the
// thread stops going deeper, its words, its file and its links; the page
// links; the form (its notices first, the comment being answered, the
// stars while the page asks for them, the words, the name for whoever types
// one, the file, the staff's publish options, the box to follow the thread,
// the CAPTCHA); the box to follow or stop following; the staff's Stop and
// Allow buttons. A part under a flag shows only while it holds for the
// visitor. $w: the words (title, empty, heading, label, sign_in, submit,
// watch_box, follow, unfollow, close, reopen), reply (each comment can be
// answered and shared), watch (the boxes to follow the thread).
$comment_thread = function ($w) use ($el, $heading, $para, $link, $image, $span, $attr, $bind, $show_when, $loop, $widget_root, $messages) {
    $actions = array();
    if ($w['reply']) {
        $actions[] = $link(lang('Reply'), '#', 'link-primary', array(), array('_bindings' => array('action' => 'comment_reply')));
        $actions[] = $link(lang('Share'), '#', 'link-secondary', array(), array('_bindings' => array('action' => 'comment_share')));
    }
    // Bound to the comment's edit screen, so the list adds no pencil of its own.
    $actions[] = $link(lang('Edit'), '#', 'link-secondary', array(), array('_bindings' => array('href' => '__comment_edit_url', 'eo_visible_if' => 'comment_can_edit')));

    $badges = array(
        $span(lang('Jane Cooper'), 'fw-semibold', lang('Name'), $bind('__comment_name')),
        $span('jane', 'small text-body-secondary', lang('User Name'), array('_bindings' => array('text' => '__comment_staff_name', 'eo_visible_if' => 'is_staff'))),
        $span(lang('Badge'), 'badge rounded-pill text-bg-secondary', lang('Badge'), array('_bindings' => array('text' => '__comment_badge', 'eo_visible_if' => 'comment_has_badge'))),
    );
    if ($w['reply']) {
        $badges[] = $span(lang('Featured'), 'badge rounded-pill text-bg-primary', lang('Featured'), $show_when('comment_is_featured'));
    }
    $card = $el('div', 'card border-0 bg-body-tertiary rounded-4 flex-grow-1', lang('Comment Card'), array(
        $el('div', 'card-body p-4', lang('Card Body'), array(
            $el('p', 'small fw-semibold text-danger-emphasis mb-2 pg-hide-if-empty', lang('Comment Status'), array(),
                array('text' => lang('Awaiting approval'), '_bindings' => array('text' => '__comment_status', 'eo_visible_if' => 'comment_is_pending'))),
            $el('div', 'text-warning mb-1', lang('Stars'), pg_sw_part_comment_stars(), $show_when('comment_has_rating')),
            $el('div', 'd-flex flex-wrap align-items-center gap-2', lang('Name Line'), $badges),
            $span(lang('2 days ago'), 'd-block small text-body-secondary pg-hide-if-empty', lang('Time'), $bind('__comment_date')),
            $el('blockquote', 'border-start border-3 ps-3 my-2 small text-body-secondary', lang('Quote'), array(
                $el('p', 'mb-1', lang('In reply to'), array(
                    $span(lang('In reply to'), 'me-1', lang('Label')),
                    $link(lang('Jane Cooper'), '#', 'fw-semibold link-body-emphasis', array(), array('_bindings' => array('href' => '__comment_parent_url', 'text' => '__comment_parent_name'))),
                )),
                $el('p', 'mb-0 pg-hide-if-empty', lang('Quoted text'), array(), array('text' => lang('Quoted text'), '_bindings' => array('text' => '__comment_quote'))),
            ), $show_when('comment_has_quote')),
            $el('div', 'mt-2', lang('Message'), array(), array('text' => lang('Comment text'), '_bindings' => array('text' => '__comment_message_html'))),
            $el('div', 'mt-3', lang('Photo'), array(
                $image('', lang('Photo'), 'img-thumbnail', array('loading' => 'lazy', 'maxWidth' => '160px', 'maxHeight' => '160px',
                    '_bindings' => array('src' => '__comment_file_url'))),
            ), $show_when('comment_has_image')),
            $el('p', 'small mt-3 mb-0', lang('Attachment'), array(
                $link('file.pdf', '#', 'me-2', array(), array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__comment_file_url', 'text' => '__comment_file_name'))),
                $span('12 KB', 'text-body-secondary', lang('Value'), $bind('__comment_file_size')),
            ), $show_when('comment_has_file')),
            $el('div', 'd-flex flex-wrap gap-3 mt-3 small', lang('Comment Actions'), $actions),
        )),
    ));

    $label = function ($for, $text, $class = 'form-label') use ($el, $attr) {
        return $el('label', $class, lang('Label'), array(), array('text' => $text, '_attrs' => array($attr('for', $for))));
    };
    $control = function ($tag, $class, $id, $value, $attrs = array()) use ($el) {
        return $el($tag, $class, lang('Field'), array(), array('id' => $id, '_attrs' => $attrs, '_bindings' => array('value' => $value)));
    };
    $fields = array($messages());
    if ($w['reply']) {
        // The comment being answered. Reply shows the box by its hidden
        // attribute, so it takes no display utility (d-flex would keep it
        // on screen, empty).
        $fields[] = $el('div', 'alert alert-secondary py-2 small', lang('Replying To'), array(
            $span(lang('Replying to'), 'me-1', lang('Text')),
            $el('strong', '', lang('Name'), array(), array('text' => lang('Jane Cooper'), '_bindings' => array('text' => '__reply_to_name'))),
            $link(lang('Cancel'), '#', 'ms-3 alert-link', array(), array('_bindings' => array('action' => 'comment_reply_cancel'))),
        ), $show_when('is_replying'));
    }
    $fields[] = $el('div', 'mb-3', lang('Rating'), array(
        $el('div', 'form-label', lang('Label'), array(), array('text' => lang('Rating'))),
        $el('div', '', lang('Stars'), array(), array('_bindings' => array('section' => 'comment_rating_input'))),
    ), $show_when('rating_on'));
    $fields[] = $el('div', 'mb-3', lang('Message'), array(
        $label('comment_message', $w['label']),
        $control('textarea', 'form-control', 'comment_message', 'comment_message', array($attr('rows', '5'))),
    ));
    $fields[] = $el('div', 'mb-3', lang('Your Name'), array(
        $label('comment_name', lang('Your Name')),
        $control('input', 'form-control', 'comment_name', 'comment_name', array($attr('type', 'text'))),
    ), $show_when('name_is_typed'));
    $fields[] = $el('div', 'mb-3', lang('Your Name'), array(
        $label('comment_name_type', lang('Your Name')),
        $control('select', 'form-select', 'comment_name_type', 'comment_name_type'),
    ), $show_when('name_is_chosen'));
    $fields[] = $el('p', 'mb-3 small', lang('Posting as'), array(
        $span(lang('Posting as'), 'me-1', lang('Label')),
        $el('strong', '', lang('Name'), array(), array('text' => lang('Jane Cooper'), '_bindings' => array('text' => '__comment_author_name'))),
    ), $show_when('name_is_fixed'));
    $fields[] = $el('div', 'mb-3', lang('Attach a File'), array(
        $label('comment_file', lang('Attach a File')),
        $control('input', 'form-control', 'comment_file', 'comment_file', array($attr('type', 'file'))),
    ), $show_when('files_on'));
    $fields[] = $el('div', 'mb-3 small', lang('Publish'), array(), array('_bindings' => array('section' => 'comment_publish')));
    if ($w['watch']) {
        $fields[] = $el('div', 'form-check mb-3', lang('Watch'), array(
            $control('input', 'form-check-input', 'comment_watcher', 'comment_watcher', array($attr('type', 'checkbox'))),
            $label('comment_watcher', $w['watch_box'], 'form-check-label'),
        ), $show_when('watching_on'));
    }
    $fields[] = $el('div', 'mb-3', lang('CAPTCHA'), array(), array('_bindings' => array('section' => 'comment_captcha')));
    $fields[] = $el('div', '', lang('Send Button'), array(
        $el('button', 'btn btn-primary px-4', lang('Send Button'), array(), array('text' => $w['submit'], '_attrs' => array($attr('type', 'submit')), '_bindings' => array('action' => 'comment_submit'))),
    ));

    $small_button = function ($text, $action) use ($el, $attr) {
        return $el('button', 'btn btn-sm btn-outline-secondary', lang('Send Button'), array(), array('text' => $text, '_attrs' => array($attr('type', 'submit')), '_bindings' => array('action' => $action)));
    };

    $children = array(
        $heading('h2', $w['title'], 'h4 fw-bold mb-3', array('_bindings' => array('text' => '__comments_title', 'eo_visible_if' => 'has_comments'))),
        $el('div', 'pg-hide-if-empty', lang('Comment List'), array(
            $loop(array($el('div', 'd-flex mb-3', lang('Comment'), array(
                $el('div', 'flex-shrink-0 border-start border-2 ms-2 me-3', lang('Reply Indent'), array(), $show_when('comment_is_reply')),
                $card,
            )))),
            $el('div', 'mt-3', lang('Pagination'), array(), array('_bindings' => array('section' => 'comment_pagination'))),
        )),
        $para($w['empty'], 'text-body-secondary', $show_when('no_comments')),
        $el('div', 'mt-4', lang('Add a comment'), array(
            $heading('h3', $w['heading'], 'h5 fw-bold mb-2', $show_when('comments_open')),
            $el('p', 'small text-body-secondary mb-3 pg-hide-if-empty', lang('Text'), array(), array('_bindings' => array('text' => '__comments_intro', 'eo_visible_if' => 'comments_open'))),
            $el('div', 'alert alert-secondary', lang('Closed'), array(), array('_bindings' => array('text' => '__comments_closed_message', 'eo_visible_if' => 'comments_closed'))),
            $el('div', 'alert alert-secondary d-flex flex-wrap align-items-center gap-2', lang('Sign in'), array(
                $span($w['sign_in'], '', lang('Text')),
                $link(lang('Sign in'), '#', 'alert-link', array(), array('rel' => 'nofollow', '_bindings' => array('href' => '__login_url'))),
            ), $show_when('must_sign_in')),
            $el('form', 'card card-body border-0 bg-body-tertiary rounded-4 p-4', lang('Comment Form'), $fields, array('_bindings' => array('action' => 'comment_form', 'eo_visible_if' => 'can_comment'))),
        )),
    );
    if ($w['watch']) {
        // Following the thread: how many follow it, the visitor's own
        // button, and the staff's list of who follows.
        $children[] = $el('div', 'small border-top pt-3 mt-4 d-flex flex-column gap-2 pg-hide-if-empty', lang('Watch'), array(
            $el('p', 'mb-0 pg-hide-if-empty', lang('Text'), array(), $bind('__watcher_count_text')),
            $el('form', 'd-flex flex-wrap align-items-center gap-2', lang('Watch Form'), array(
                $messages('w-100'),
                $small_button($w['follow'], 'comment_watch'),
                $small_button($w['unfollow'], 'comment_unwatch'),
            ), array('_bindings' => array('action' => 'comment_watch_form'))),
            $el('div', '', lang('Watchers'), array(), array('_bindings' => array('section' => 'comment_watchers'))),
        ), $show_when('watching_on'));
    }
    $children[] = $el('div', 'd-flex justify-content-end mt-3', lang('Staff Controls'), array(
        $el('form', 'd-flex gap-2', lang('Open or Close'), array(
            $small_button($w['close'], 'comment_close'),
            $small_button($w['reopen'], 'comment_reopen'),
        ), array('_bindings' => array('action' => 'comment_allow_new_form'))),
    ), $show_when('is_staff'));

    return $widget_root($children);
};

// ── Pages ───────────────────────────────────────────────────────────────

$pages = array();

// Home, on the Online Store family: the campaign hero, the categories, the
// four categories each in a layout of its own (a grid, the pinned look, a
// lookbook, a strip), the blog, the Google reviews and the promises.
$category_tiles = array();
foreach ($categories as $key => $c) {
    $category_tiles[] = $el('a', 'col-6 col-lg-3 text-decoration-none link-body-emphasis', $c['title'], array(
        $el('div', 'position-relative rounded-4 overflow-hidden', lang('Category Card'), array(
            $el('div', 'ratio ratio-4x3 bg-body-tertiary', lang('Picture Frame'), array(
                $image('{{product_group_image:' . $key . '}}', $c['title'], 'object-fit-cover', array('_attrs' => array($attr('loading', 'lazy')))),
            )),
        )),
        $el('div', 'd-flex align-items-center justify-content-between gap-2 mt-2', lang('Category Name'), array(
            $span($c['title'], 'fw-semibold', lang('Name')),
            $icon('bi-arrow-right', 'text-primary'),
        )),
    ), array('href' => $category_url($key)));
}

// The campaign hero's parts (Online Store: Campaign Hero, store-campaign):
// a promise under the buttons, and a smaller offer beside the panel whose
// words and category picture are one link to that category.
$campaign_promise = function ($icon_name, $text) use ($el, $icon, $span) {
    return $el('li', 'd-flex align-items-center gap-2', $text, array(
        $icon($icon_name, ''),
        $span($text, ''),
    ));
};
$campaign_offer = function ($surface, $kicker, $kicker_class, $title, $more, $category, $alt) use ($el, $para, $heading, $span, $icon, $image, $category_url) {
    return $el('a', 'flex-fill rounded-4 p-4 ' . $surface . ' text-decoration-none link-body-emphasis d-flex align-items-center gap-3', lang('Offer'), array(
        $el('div', 'flex-grow-1', lang('Text'), array(
            $para($kicker, 'small text-uppercase fw-semibold mb-1 ' . $kicker_class),
            $heading('h3', $title, 'h4 fw-bold mb-2'),
            $el('span', 'small fw-semibold d-inline-flex align-items-center gap-1', lang('Link Text'), array(
                $span($more, ''),
                $icon('bi-arrow-right', ''),
            )),
        )),
        $image('{{product_group_image:' . $category . '}}', $alt, 'pg-store-offer-pic tpl-large-fit'),
    ), array('href' => $category_url($category)));
};

$pages[] = array(
    'key'              => 'home',
    'name'             => lang('home'),
    'folder'           => 'public',
    'title'            => lang('Home Page'),
    'meta_description' => lang('Electronics, home goods, fashion and sports gear, delivered to your door.'),
    'tree'             => $page(array(
        // Online Store: Campaign Hero (store-campaign): the season's offer
        // on a panel in the palette's colour with the three promises,
        // beside this week's two offers, each opening a category. The panel
        // rises on load, the offers fade in after it.
        $el('section', 'py-4 py-lg-5', lang('Store Campaign'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('div', 'h-100 rounded-4 p-4 p-lg-5 text-bg-primary d-flex flex-column justify-content-center', lang('Campaign'), array(
                            $span(lang('New season'), 'badge text-bg-secondary align-self-start mb-3', lang('Badge')),
                            $heading('h1', lang('Everything you love, delivered to your door'), 'display-5 fw-bold mb-3'),
                            $para(lang('Fresh arrivals in every category, sent the same working day, and no fuss if you send something back.'), 'lead mb-4'),
                            $el('div', 'd-flex flex-wrap gap-2 mb-4', lang('Buttons'), array(
                                $link(lang('Shop Now'), '{{page:shop}}', 'btn btn-secondary btn-lg px-4'),
                                $link(lang('See the Offers'), $category_url('electronics'), 'btn btn-link btn-lg text-reset'),
                            )),
                            $el('ul', 'list-unstyled d-flex flex-wrap gap-3 small fw-semibold mb-0', lang('Promises'), array(
                                $campaign_promise('bi-truck', lang('Fast dispatch')),
                                $campaign_promise('bi-arrow-repeat', lang('Easy returns')),
                                $campaign_promise('bi-shield-check', lang('Secure payment')),
                            )),
                        )), array('effect' => 'slide-up', 'trigger' => 'load', 'duration' => 800)),
                    ), '', '8'),
                    $col(array(
                        $fx($el('aside', 'd-flex flex-column gap-4 h-100', lang('Side Offers'), array(
                            $heading('h2', lang('This week\'s offers'), 'small text-uppercase fw-semibold text-body-secondary mb-0'),
                            $campaign_offer('bg-secondary-subtle', lang('This week'), 'text-secondary-emphasis', lang('Up to 30% off fashion'), lang('Shop the collection'), 'fashion', lang('Fashion')),
                            $campaign_offer('bg-body-tertiary', lang('New in'), 'text-body-secondary', lang('Make your home yours'), lang('Shop home & living'), 'home', lang('Home & Living')),
                        )), array('effect' => 'fade', 'trigger' => 'load', 'duration' => 600, 'delay' => 300)),
                    ), '', '4'),
                ), '4'),
            )),
        )),

        // The categories, as picture tiles.
        $el('section', 'pb-5', lang('Categories'), array(
            $container(array(
                $section_header(lang('Categories'), lang('Shop by category'), lang('All Products'), '{{page:shop}}'),
                $rise($el('div', 'row g-3 g-lg-4', lang('Category Tiles'), $category_tiles)),
            )),
        )),

        // Electronics: a grid of cards.
        $el('section', 'py-5 bg-body-tertiary', lang('Electronics'), array(
            $container(array(
                $section_header(lang('Electronics'), lang('Technology that keeps up with you'), lang('See all'), $category_url('electronics')),
                $listing_in($widget('home_electronics')),
            )),
        )),

        // Online Store: Shop the Look (store-look): the Home & Living
        // category's picture pinned, its pieces listed beside it (both are
        // listings of the category). The photo fades in, the list rises.
        $el('section', 'py-5', lang('Store (Shop the Look)'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $fx($el('figure', 'pg-store-look ps-look', lang('Look Photo'), array(
                            $image('{{product_group_image:home}}', lang('Home & Living'), '', array('_attrs' => array($attr('loading', 'lazy')))),
                            $widget('home_look_pins'),
                        )), array('effect' => 'fade', 'trigger' => 'view', 'duration' => 700)),
                    ), '', '7'),
                    $col(array(
                        $para(lang('Home & Living'), 'small text-uppercase fw-semibold mb-2 text-primary'),
                        $heading('h2', lang('Small things that make a home'), 'h2 fw-bold mb-3'),
                        $para(lang('Everything in the picture is in the store today: find its number below.'), 'text-body-secondary mb-4'),
                        $widget('home_look'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('Shop home & living'), $category_url('home'), 'btn btn-primary px-4'),
                            $link(lang('All Products'), '{{page:shop}}', 'btn btn-secondary px-4'),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5 align-items-center'),
            )),
        )),

        // Fashion: a lookbook on a dark band.
        $el('section', 'py-5 bg-body text-body', lang('Fashion'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $rise($el('div', '', lang('Text'), array(
                            $para(lang('Fashion'), 'text-primary fw-semibold text-uppercase small mb-2'),
                            $heading('h2', lang('The lookbook'), 'display-6 fw-bold mb-3'),
                            $para(lang('Pieces that go with everything you already own, picked for the season.'), 'text-body-secondary mb-4'),
                            $link(lang('Shop fashion'), $category_url('fashion'), 'btn btn-primary px-4'),
                        ))),
                    ), '', '3'),
                    $col(array(
                        $listing_in($widget('home_fashion')),
                    ), '', '9'),
                ), '4', '', 'align-items-center'),
            )),
        ), array('_attrs' => array($attr('data-bs-theme', 'dark')))),

        // Sports & Outdoors: a strip of small cards.
        $el('section', 'py-5', lang('Sports & Outdoors'), array(
            $container(array(
                $section_header(lang('Sports & Outdoors'), lang('Ready for the road and the trail'), lang('See all'), $category_url('sports')),
                $listing_in($widget('home_sports')),
            )),
        )),

        // The blog's three newest posts.
        $el('section', 'py-5 bg-body-tertiary', lang('From the Blog'), array(
            $container(array(
                $section_header(lang('Blog'), lang('Guides, tips and news from the store'), lang('All posts'), '{{page:blog}}'),
                $listing_in($widget('home_posts')),
            )),
        )),

        // The store's rating and newest reviews on Google: a whole section
        // inside the widget, so nothing shows until Google Reviews is set up
        // and Google returns reviews.
        $widget('google_reviews'),

        $benefits(),
    )),
);

// The shop's quick ways into a category: its icon, name and what is in it.
$category_links = array();
foreach ($categories as $key => $c) {
    $category_links[] = $col(array(
        $el('a', 'h-100 d-flex align-items-center gap-3 p-3 rounded-4 border text-decoration-none link-body-emphasis', $c['title'], array(
            $el('span', 'd-inline-flex align-items-center justify-content-center rounded-3 bg-primary-subtle text-primary p-2 flex-shrink-0', lang('Icon Box'), array(
                $icon($c['icon'], 'fs-5'),
            )),
            $el('span', 'overflow-hidden', lang('Text'), array(
                $span($c['title'], 'd-block fw-semibold', lang('Name')),
                $span($c['text'], 'd-none d-md-block small text-body-secondary text-truncate', lang('Description')),
            )),
        ), array('href' => $category_url($key))),
    ), '', '3', '', '6');
}

// The shop: every category, opened in place, with the search, the sorting
// and the filters.
$pages[] = array(
    'key'              => 'shop',
    'requires'         => 'ecommerce',
    'name'             => lang('shop'),
    'folder'           => 'public',
    'title'            => lang('Shop'),
    'meta_description' => lang('Every product of the store, by category, ready to order online.'),
    'tree'             => $page(array(
        $page_header(lang('Shop'), lang('Every product of the store, by category. Search, sort and filter to find yours.')),
        $el('nav', 'pt-4', lang('Categories'), array(
            $container(array(
                $rise($el('div', 'row g-2 g-md-3', lang('Category Tiles'), $category_links), 70),
            )),
        ), array('_attrs' => array($attr('aria-label', lang('Categories'))))),
        $listing_in($widget('shop_catalog')),
    )),
);

// One product: the page every product's link opens.
$pages[] = array(
    'key'              => 'product',
    'requires'         => 'ecommerce',
    'name'             => lang('product-detail'),
    'folder'           => 'public',
    'title'            => lang('Product'),
    'meta_description' => lang('Product details, options and price.'),
    'sitemap'          => false,
    // Reviews: only a customer who bought the product writes one
    // (includes/fn/reviews.php), with stars, newest first.
    'comments'         => array('label' => lang('Review'), 'allow_new' => true, 'rating' => true, 'auto_publish' => true, 'show_date' => true, 'login' => true,
                                'notify_email' => '{{site_email}}'),
    'tree'             => $page(array(
        $widget('product_detail'),
        $el('section', 'py-5 border-top', lang('Reviews'), array(
            $container(array(
                $row(array(
                    $col(array($listing_in($widget('product_reviews'))), '', '8'),
                ), '', 'center'),
            )),
        )),
        $el('section', 'py-5 border-top', lang('Questions'), array(
            $container(array(
                $row(array(
                    $col(array($listing_in($widget('product_questions'))), '', '8'),
                ), '', 'center'),
            )),
        )),
        $benefits('py-5 border-top bg-body-tertiary'),
    )),
);
$pages[] = array(
    'key'      => 'cart',
    'requires' => 'ecommerce',
    'name'     => lang('cart'),
    'folder'   => 'public',
    'title'    => lang('Shopping Cart'),
    'search'   => false,
    'sitemap'  => false,
    'noindex'  => true,
    // The store's promises under the cart, before the visitor checks out.
    'tree'     => $page(array($widget('cart'), $benefits('py-5 border-top bg-body-tertiary')), false),
);
$pages[] = array(
    'key'      => 'checkout',
    'requires' => 'ecommerce',
    'name'     => lang('checkout'),
    'folder'   => 'public',
    'title'    => lang('Checkout'),
    'search'   => false,
    'sitemap'  => false,
    'noindex'  => true,
    'tree'     => $page(array($widget('checkout')), false),
);
$pages[] = array(
    'key'      => 'order',
    'requires' => 'ecommerce',
    'name'     => lang('order-summary'),
    'folder'   => 'public',
    'title'    => lang('Order Summary'),
    'search'   => false,
    'sitemap'  => false,
    'noindex'  => true,
    'tree'     => $page(array($widget('order_view')), false),
);

// The newsletter: its page owns the form. What is sent adds the address to
// the newsletter's contact group, and the subscriber gets the welcome
// e-mail.
$pages[] = array(
    'key'              => 'newsletter',
    'name'             => lang('newsletter'),
    'folder'           => 'public',
    'title'            => lang('Newsletter'),
    'meta_description' => lang('New products and offers, in your inbox first.'),
    'form'             => array(
        'form_name'            => lang('Newsletter'),
        'confirmation_message' => lang('Thank you! You are now subscribed to our newsletter.'),
        'contact_group_id'     => '{{contact_group:newsletter}}',
        'confirm_email'        => 1,
        'confirm_subject'      => lang('Welcome to our newsletter'),
        'confirm_page_id'      => '{{tab:email_welcome}}',
    ),
    'tree'             => $page(array(
        $page_header(lang('Newsletter'), lang('New products and offers, in your inbox first.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'card border-0 shadow-sm', lang('Form Card'), array(
                            $el('div', 'card-body p-4 p-lg-5', lang('Card Body'), array($widget('newsletter_form'))),
                        )),
                    ), '', '7'),
                    $col(array(
                        $el('div', 'p-4 border rounded-3 bg-body-tertiary', lang('What You Get'), array(
                            $heading('h2', lang('What you get'), 'h5 mb-3'),
                            $el('ul', 'list-unstyled mb-0', lang('Check List'), array(
                                $el('li', 'd-flex gap-2 mb-2', lang('List Item'), array($icon('bi-check2-circle', 'text-primary'), $span(lang('New products before anyone else'), ''))),
                                $el('li', 'd-flex gap-2 mb-2', lang('List Item'), array($icon('bi-check2-circle', 'text-primary'), $span(lang('Offers only subscribers get'), ''))),
                                $el('li', 'd-flex gap-2 mb-0', lang('List Item'), array($icon('bi-check2-circle', 'text-primary'), $span(lang('One e-mail a week at most, never your address to anyone else'), ''))),
                            )),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    ), false),
);

// Contact: a message to the store; the staff are told, the sender gets a
// reply.
$pages[] = array(
    'key'              => 'contact',
    'name'             => lang('contact-us'),
    'folder'           => 'public',
    'title'            => lang('Contact us'),
    'meta_description' => lang('Questions about an order or a product? Write to us.'),
    'form'             => array(
        'form_name'            => lang('Contact Form'),
        'confirmation_message' => lang('Thank you, your message has reached us. We will get back to you soon.'),
        // What is sent opens the conversation page: its first message is
        // this one, and the answers follow as comments. A visitor without an
        // account gets one (auto-registration), which that page tells them.
        'confirmation_page_id' => '{{tab:conversation}}',
        'auto_registration'    => 1,
        'notify_email'         => '{{site_email}}',
        'notify_subject'       => lang('New message: ^^subject^^'),
        'notify_page_id'       => '{{tab:email_new_message}}',
        'confirm_email'        => 1,
        'confirm_subject'      => lang('We received your message'),
        'confirm_page_id'      => '{{tab:email_message_received}}',
    ),
    'tree'             => $page(array(
        $page_header(lang('Contact us'), lang('Questions about an order or a product? Write to us; we answer on weekdays.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('contact_form')), '', '7'),
                    $col(array(
                        $el('div', 'p-4 border rounded-3 bg-body-tertiary mb-4', lang('Contact Details'), array(
                            $heading('h2', lang('Contact Details'), 'h5 mb-4'),
                            $el('p', 'd-flex align-items-center gap-2 mb-3', lang('Email'), array(
                                $icon('bi-envelope', 'text-primary'),
                                $link('hello@example.com', 'mailto:hello@example.com', 'link-body-emphasis text-decoration-none'),
                            )),
                            $el('p', 'd-flex align-items-center gap-2 mb-3', lang('Phone'), array(
                                $icon('bi-telephone', 'text-primary'),
                                $link('+90 555 000 00 00', 'tel:+905550000000', 'link-body-emphasis text-decoration-none'),
                            )),
                            $el('p', 'd-flex align-items-start gap-2 mb-3', lang('Address'), array(
                                $icon('bi-geo-alt', 'text-primary mt-1'),
                                $span(lang('Sample Street 1, 34000 Istanbul, Türkiye'), ''),
                            )),
                            $para(lang('Weekdays 09:00–18:00'), 'small text-body-secondary mb-0'),
                        )),
                        $el('div', 'p-4 border rounded-3 mb-4', lang('Inbox Note'), array(
                            $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Title'), array(
                                $icon('bi-inbox', 'text-primary'),
                                $span(lang('Follow the answer in your inbox'), ''),
                            )),
                            $para(lang('Your message becomes a conversation: the page that opens after you send it, and your inbox, show our answers, and you can write back there. If you have no account yet, one is opened for you.'), 'small text-body-secondary mb-3'),
                            $link(lang('Open my inbox'), '{{page:inbox}}', 'btn btn-sm btn-outline-primary'),
                        )),
                        $el('div', 'p-4 border rounded-3', lang('Help Note'), array(
                            $para(lang('Most questions about shipping and returns are answered on the help page.'), 'small text-body-secondary mb-3'),
                            $link(lang('Shipping & Returns'), '{{page:help}}', 'btn btn-sm btn-outline-primary'),
                        )),
                    ), '', '5'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);

// Help: shipping, returns and payment, and the questions customers ask.
// A question: a search section of its own, so a search that matches it
// opens the page at the question (the marking opens the answer).
$faq = function ($n, $question, $answer, $topics = '', $parent = 'ps-faq') use ($el, $para, $attr, $searchable) {
    $id = 'ps-faq-' . $n;
    return $el('div', 'accordion-item', lang('Question'), array(
        $el('h3', 'accordion-header', lang('Question Header'), array(
            $el('button', 'accordion-button collapsed', lang('Question'), array(), array(
                'text'   => $question,
                '_attrs' => array(
                    $attr('type', 'button'),
                    $attr('data-bs-toggle', 'collapse'),
                    $attr('data-bs-target', '#' . $id),
                    $attr('aria-expanded', 'false'),
                    $attr('aria-controls', $id),
                ),
            )),
        )),
        $el('div', 'accordion-collapse collapse', lang('Answer'), array(
            $el('div', 'accordion-body text-body-secondary', lang('Answer'), array($para($answer, 'mb-0'))),
        ), array('id' => $id, '_attrs' => array($attr('data-bs-parent', '#' . $parent)))),
    ), $searchable($id . '-item', $topics));
};
$help_card = function ($icon_name, $title, $text) use ($el, $heading, $para, $icon, $col) {
    return $col(array(
        $el('div', 'card h-100', lang('Help Card'), array(
            $el('div', 'card-body p-4', lang('Card Body'), array(
                $el('div', 'd-inline-flex align-items-center justify-content-center rounded-3 bg-primary-subtle text-primary p-3 mb-3', lang('Icon Box'), array(
                    $icon($icon_name, 'fs-4'),
                )),
                $heading('h2', $title, 'h5'),
                $para($text, 'text-body-secondary mb-0'),
            )),
        )),
    ), '', '4');
};
$pages[] = array(
    'key'              => 'help',
    'name'             => lang('shipping-and-returns'),
    'folder'           => 'public',
    'title'            => lang('Shipping & Returns'),
    'meta_description' => lang('How we ship, how to return a product and how to pay.'),
    'tree'             => $page(array(
        $page_header(lang('Shipping & Returns'), lang('How we ship, how to return a product and how to pay.')),
        $el('section', 'py-5', lang('Help Topics'), array(
            $container(array(
                $row(array(
                    $help_card('bi-truck', lang('Shipping'), lang('Orders placed by 3 pm on a working day leave the same day and arrive in 1–3 working days. The checkout shows the shipping cost before you pay.')),
                    $help_card('bi-arrow-repeat', lang('Returns'), lang('Send a product back unused. The money goes back the way you paid once the parcel reaches us.')),
                    $help_card('bi-credit-card', lang('Payment'), lang('The checkout lists every way you can pay before you place your order.')),
                ), '4'),
            )),
        )),
        $el('section', 'pb-5', lang('Frequently Asked Questions'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Questions'), 'text-primary fw-semibold text-uppercase small mb-2'),
                        $heading('h2', lang('Frequently asked questions'), 'h3 fw-bold mb-3'),
                        $para(lang('Did not find your answer? Write to us and we will get back to you on the same working day.'), 'text-body-secondary mb-4'),
                        $link(lang('Write to Us'), '{{page:contact}}', 'btn btn-outline-primary'),
                    ), '', '4'),
                    $col(array(
                        $el('div', 'accordion', lang('FAQ'), array(
                            $faq(1, lang('How can I follow my order?'), lang('Once your order leaves, the order summary shows the tracking number. Signed-in customers find every order under My Account.')),
                            $faq(2, lang('Can I change or cancel my order?'), lang('Write to us as soon as you can. An order that has not left yet can be changed or cancelled.')),
                            $faq(3, lang('Do I need an account to order?'), lang('No. You can check out as a guest; an account only keeps your addresses and your orders in one place.')),
                            $faq(4, lang('Which countries do you ship to?'), lang('Change this answer to the countries you ship to and what shipping costs there.')),
                        ), array('id' => 'ps-faq')),
                    ), '', '8'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);

// Blog: every post, newest first, with a search.
$pages[] = array(
    'key'              => 'blog',
    'name'             => lang('blog'),
    'folder'           => 'public',
    'title'            => lang('Blog'),
    'meta_description' => lang('Buying guides, care tips and news from the store.'),
    'tree'             => $page(array(
        $page_header(lang('Blog'), lang('Buying guides, care tips and news from the store.')),
        $el('section', 'py-5', lang('Posts'), array(
            $container(array($widget('blog_list'))),
        )),
    )),
);

// A blog post: the post the list linked to (?r=), and its comments.
$pages[] = array(
    'key'              => 'blog_post',
    'name'             => lang('blog-post'),
    'folder'           => 'public',
    'title'            => lang('Blog Post'),
    'meta_description' => lang('A post from our blog.'),
    'sitemap'          => false,
    'comments'         => array('label' => lang('Comment'), 'allow_new' => true, 'auto_publish' => true, 'show_date' => true, 'login' => true,
                                'email_page' => '{{tab:email_reply}}', 'email_subject' => pg_comment_mail_subject(lang('New comment on the blog'), 'title'),
                                'notify_email' => '{{site_email}}'),
    'tree'             => $page(array(
        $widget('blog_post'),
        $comments_section(lang('Comments'), 'post_comments'),
    )),
);

// Signing in and out.
$sign_page = function ($key, $name, $title, $widget_key) use ($page, $widget) {
    return array(
        'key'     => $key,
        'name'    => $name,
        'folder'  => 'public',
        'title'   => $title,
        'search'  => false,
        'sitemap' => false,
        'tree'    => $page(array($widget($widget_key)), false),
    );
};
$pages[] = $sign_page('login', lang('login'), lang('Log In'), 'login');
$pages[] = $sign_page('register', lang('register'), lang('Sign Up'), 'register');
$pages[] = $sign_page('forgot_password', lang('forgot-password'), lang('Forgot Password'), 'forgot_password');
$pages[] = $sign_page('set_password', lang('set-password'), lang('Set Password'), 'set_password');
$pages[] = $sign_page('logout', lang('logout'), lang('Logout'), 'logout');

// My account: the customer's own pages, behind the registration folder.
// $flag shows the card only while that widget flag is on.
$link_card = function ($icon_name, $title, $text, $href, $href_token = '', $flag = '') use ($el, $heading, $para, $icon) {
    $extra = array('href' => $href);
    if ($href_token !== '') $extra['_bindings'] = array('href' => $href_token);
    if ($flag !== '') $extra['_bindings']['eo_visible_if'] = $flag;
    return $el('a', 'col-12 col-md-6 col-lg-4 text-decoration-none link-body-emphasis', $title, array(
        $el('div', 'card h-100 border-0 shadow-sm', lang('Card'), array(
            $el('div', 'card-body d-flex align-items-start gap-3', lang('Card Body'), array(
                $icon($icon_name, 'fs-3 text-primary'),
                $el('div', '', lang('Text'), array(
                    $heading('h2', $title, 'h6 mb-1'),
                    $para($text, 'small text-body-secondary mb-0'),
                )),
            )),
        )),
    ), $extra);
};
$account_cards = array(
    $link_card('bi-inbox', lang('Inbox'), lang('Your conversations with us and our answers.'), '{{page:inbox}}'),
    $link_card('bi-person-vcard', lang('My Profile'), lang('Your name, phone and address.'), '#', '__profile_url'),
    $link_card('bi-journal-bookmark', lang('Address Book'), lang('Where your orders are sent.'), '#', '__address_book_url'),
    $link_card('bi-heart', lang('Favourites'), lang('The products you saved.'), '#', '__my_account_wishlist_url'),
    $link_card('bi-shield-lock', lang('Change Password'), lang('A new password for your account.'), '#', '__change_password_url'),
    $link_card('bi-envelope-paper', lang('Email Preferences'), lang('The mailing lists you receive.'), '#', '__email_preferences_url'),
    $link_card('bi-people', lang('Staff Directory'), lang('The people you can reach, and how.'), '{{page:staff_directory}}'),
    $link_card('bi-megaphone', lang('Affiliate Program'), lang('Share your link and earn a commission on the orders it brings.'), '{{page:affiliate}}'),
    $link_card('bi-bag', lang('Continue Shopping'), lang('Back to the products.'), '{{page:shop}}'),
    // The staff area: drawn only for the members its private folder lets in.
    $link_card('bi-person-badge', lang('Staff Area'), lang('Blog posts, the staff directory and every conversation, in one place.'), '#', '__staff_url', 'is_staff'),
);
$pages[] = array(
    'key'     => 'my_account',
    'name'    => lang('my-account'),
    'folder'  => 'registration',
    'title'   => lang('My Account'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array($widget('my_account'), $widget('account_invoices'), $widget('account_security')), false),
);
$pages[] = array_merge($sign_page('profile', lang('my-profile'), lang('My Profile'), 'profile'), array('folder' => 'registration'));
$pages[] = array_merge($sign_page('change_password', lang('change-password'), lang('Change Password'), 'change_password'), array('folder' => 'registration'));
$pages[] = array_merge($sign_page('email_preferences', lang('email-preferences'), lang('Email Preferences'), 'email_preferences'), array('folder' => 'registration'));
$pages[] = array_merge($sign_page('address_book', lang('address-book'), lang('Address Book'), 'address_book'), array('folder' => 'registration', 'requires' => 'ecommerce'));
// Favourites: open to every visitor, signed in or not. noindex like the
// cart: each visitor sees only their own list, a crawler the empty state.
$pages[] = array_merge($sign_page('favourites', lang('favourites'), lang('Favourites'), 'wishlist'), array('requires' => 'ecommerce', 'noindex' => true));

// The affiliate programme: a member applies with the business address and
// the code they want; the staff approve the application. In the
// registration folder, as the form's handler sends a visitor who is not
// signed in to sign in first and would lose what was typed.
$affiliate_step = function ($n, $title, $text) use ($el, $heading, $para, $span) {
    return $el('li', 'col-12 col-md-4', $title, array(
        $el('div', 'd-flex gap-3 h-100 p-4 rounded-4 bg-body-tertiary', lang('Step'), array(
            $span((string)$n, 'flex-shrink-0 d-inline-flex align-items-center justify-content-center rounded-circle text-bg-primary fw-bold ps-step-number', lang('Number')),
            $el('div', '', lang('Text'), array(
                $heading('h3', $title, 'h6 fw-bold mb-1'),
                $para($text, 'small text-body-secondary mb-0'),
            )),
        )),
    ));
};
// The three steps in a row, then the form: the editor's layout of the form
// brings its own centred card.
$pages[] = array(
    'key'      => 'affiliate',
    'name'     => lang('affiliate-program'),
    'folder'   => 'registration',
    'requires' => 'ecommerce',
    'title'    => lang('Affiliate Program'),
    'search'   => false,
    'sitemap'  => false,
    'tree'     => $page(array(
        $page_header(lang('Affiliate Program'), lang('Recommend the store and earn a commission on every order your link brings.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $el('div', 'mb-5', lang('How it works'), array(
                    $heading('h2', lang('How it works'), 'h4 fw-bold mb-4'),
                    $rise($el('ol', 'row g-3 g-lg-4 list-unstyled mb-0', lang('Steps'), array(
                        $affiliate_step(1, lang('Send the form'), lang('Your address, your website if you have one and the code you would like.')),
                        $affiliate_step(2, lang('We approve your account'), lang('We write to you as soon as your application is approved.')),
                        $affiliate_step(3, lang('Share your link'), lang('A visitor who comes through your link and orders earns you a commission.')),
                    ))),
                )),
                $widget('affiliate_sign_up'),
            )),
        )),
    ), false),
);

// The inbox: the member's conversations (for the staff, everybody's), and
// the conversation page, where both sides answer as comments.
$pages[] = array(
    'key'     => 'inbox',
    'name'    => lang('inbox'),
    'folder'  => 'registration',
    'title'   => lang('Inbox'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $page_header(lang('Inbox'), lang('The messages you sent us from the contact page, and our answers.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('inbox_list')), '', '8'),
                    $col(array(
                        $el('div', 'p-4 border rounded-3 bg-body-tertiary', lang('Inbox Note'), array(
                            $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Title'), array(
                                $icon('bi-chat-left-text', 'text-primary'),
                                $span(lang('A question about an order?'), ''),
                            )),
                            $para(lang('Write to us from the contact page; your message and our answers stay here, in one conversation.'), 'small text-body-secondary mb-3'),
                            $link(lang('New message'), '{{page:contact}}', 'btn btn-sm btn-primary'),
                        )),
                    ), '', '4'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    ), false),
);
$pages[] = array(
    'key'      => 'conversation',
    'name'     => lang('conversation'),
    'folder'   => 'registration',
    'title'    => lang('Conversation'),
    'search'   => false,
    'sitemap'  => false,
    // The label is the lower-case noun key: the shared 'Reply' is a verb button.
    'comments' => array('label' => lang('reply'), 'allow_new' => true, 'auto_publish' => true, 'show_date' => true, 'login' => true,
                        'email_page' => '{{tab:email_reply}}', 'email_subject' => pg_comment_mail_subject(lang('There is a new reply to your conversation'), 'subject'),
                        'notify_email' => '{{site_email}}'),
    'tree'     => $page(array(
        $widget('conversation'),
        $comments_section(lang('Replies'), 'conversation_replies'),
    ), false),
);
$pages[] = array(
    'key'     => 'staff_directory',
    'name'    => lang('staff-directory'),
    'folder'  => 'registration',
    'title'   => lang('Staff Directory'),
    'search'  => false,
    'sitemap' => false,
    'tree'    => $page(array(
        $page_header(lang('Staff Directory'), lang('The people behind the store, and how to reach them.')),
        $el('section', 'py-5', lang('Directory'), array(
            $container(array($widget('staff_directory'))),
        )),
    ), false),
);

// The staff area, behind the private folder.
$staff_shortcut = function ($icon_name, $title, $text, $href) use ($el, $heading, $para, $icon) {
    return $el('a', 'col-12 col-md-6 col-lg-4 text-decoration-none link-body-emphasis', $title, array(
        $el('div', 'card h-100 border-0 shadow-sm rounded-4', lang('Card'), array(
            $el('div', 'card-body d-flex align-items-start gap-3 p-4', lang('Card Body'), array(
                $icon($icon_name, 'fs-3 text-primary'),
                $el('div', '', lang('Text'), array(
                    $heading('h2', $title, 'h6 fw-bold mb-1'),
                    $para($text, 'small text-body-secondary mb-0'),
                )),
            )),
        )),
    ), array('href' => $href));
};
$pages[] = array(
    'key'     => 'staff',
    'name'    => lang('staff'),
    'folder'  => 'private',
    'title'   => lang('Staff Area'),
    'search'  => false,
    'sitemap' => false,
    'noindex' => true,
    'tree'    => $staff_page(array(
        $el('section', 'py-5 bg-body-tertiary border-bottom', lang('Staff Welcome'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('span', 'badge rounded-pill text-bg-primary mb-3', lang('Badge'), array(), array('text' => lang('Staff only'))),
                        $heading('h1', lang('Welcome to the staff area'), 'display-6 fw-bold mb-3'),
                        $para(lang('Orders, products and customers are handled in the control panel. The blog, the staff directory and the conversations with customers are kept here.'), 'lead text-body-secondary mb-4'),
                        $el('div', 'd-flex flex-wrap gap-2', lang('Buttons'), array(
                            $link(lang('Open the control panel'), $panel_url, 'btn btn-primary px-4'),
                            $link(lang('New Blog Post'), '{{page:blog_new}}', 'btn btn-outline-secondary'),
                        )),
                    ), '', '8'),
                )),
            )),
        )),
        $el('section', 'py-5', lang('Shortcuts'), array(
            $container(array(
                $section_header(lang('Staff'), lang('Shortcuts')),
                $el('div', 'row g-3 g-lg-4', lang('Link Cards'), array(
                    $staff_shortcut('bi-journal-plus', lang('New Blog Post'), lang('Write a post; it appears on the blog as soon as you send it.'), '{{page:blog_new}}'),
                    $staff_shortcut('bi-person-plus', lang('Add to the Staff Directory'), lang('Add a colleague to the directory members see.'), '{{page:staff_entry}}'),
                    $staff_shortcut('bi-chat-left-text', lang('All Conversations'), lang('Every message from the contact page. Answer below each one.'), '{{page:inbox}}'),
                )),
                $el('div', 'alert alert-secondary d-flex gap-2 mt-4 mb-0', lang('Access Note'), array(
                    $icon('bi-info-circle', 'mt-1'),
                    $span(lang('Only the site staff and the users given access to the private folder see these pages. To let someone in, open their account under Users and tick the folder in Private Content Access.'), ''),
                )),
            )),
        )),
    )),
);

// The blog's first posts, written into its form when the form is made:
// the template carries them, so they are there on every site. Each is
// edited or deleted like any other post.
$post_body = function ($paragraphs) {
    return implode("\n\n", $paragraphs);
};
$sample_posts = array(
    array(
        'title'       => lang('How to choose headphones you will wear every day'),
        'summary'     => lang('Comfort first, sound second, battery third: three questions that narrow a long list down to the pair for you.'),
        'content'     => $post_body(array(
            lang('The best headphones are the ones you forget you are wearing. Before you compare sound, try the fit: soft cushions, a light headband and ear cups that do not press after an hour.'),
            lang('Then think about where you will use them. On a train or in an open office, noise cancelling is worth it; at the gym, a pair that stays put and shrugs off sweat matters more.'),
            lang('Last comes the battery. A full day of listening and a quick charge for the mornings you forget are enough for most of us.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-store-post-1/1200/675.jpg',
    ),
    array(
        'title'       => lang('Caring for a leather bag'),
        'summary'     => lang('A little care twice a year keeps a leather bag soft and good-looking for a long time.'),
        'content'     => $post_body(array(
            lang('Leather is skin, and it likes the same things: a gentle clean, some moisture and no long days in the sun.'),
            lang('Wipe the bag with a soft, dry cloth every few weeks. Twice a year, rub in a thin layer of leather conditioner and let it rest overnight before you use the bag again.'),
            lang('When you put it away, fill it with paper so it keeps its shape, and keep it in a cotton bag rather than plastic, so the leather can breathe.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-store-post-2/1200/675.jpg',
    ),
    array(
        'title'       => lang('Gift ideas for someone who loves their home'),
        'summary'     => lang('A lamp for the reading corner, a mug for slow mornings: small things that make a room feel finished.'),
        'content'     => $post_body(array(
            lang('Gifts for the home do not have to be big. The ones people use every day are the ones they remember.'),
            lang('A warm lamp turns a chair into a reading corner. A good mug makes the morning coffee a small ritual. A clock or a plant gives an empty shelf a reason to be there.'),
            lang('Not sure about their style? Pick something in a plain colour and a simple shape; it goes with everything.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-store-post-3/1200/675.jpg',
    ),
    array(
        'title'       => lang('How returns work, step by step'),
        'summary'     => lang('Changed your mind? Sending an order back takes a few minutes. Here is what happens and when your money comes back.'),
        'content'     => $post_body(array(
            lang('You can send back what you ordered as long as it is unused and in its box.'),
            lang('Write to us from the contact page with your order number. We answer with the return address and, where it applies, a prepaid label. Pack the item well and hand it to the courier.'),
            lang('As soon as the parcel reaches us and we have checked it, the money goes back the way you paid. Your inbox on the site shows every step.'),
        )),
        'cover_image' => 'https://picsum.photos/seed/pinegrap-store-post-4/1200/675.jpg',
    ),
);

// The staff's forms: the blog and the staff directory.
$staff_form_page = function ($key, $name, $title, $lead, $widget_key, $form) use ($staff_page, $page_header, $el, $container, $row, $col, $widget) {
    return array(
        'key'     => $key,
        'name'    => $name,
        'folder'  => 'private',
        'title'   => $title,
        'search'  => false,
        'sitemap' => false,
        'noindex' => true,
        'form'    => $form,
        'tree'    => $staff_page(array(
            $page_header($title, $lead),
            $el('section', 'py-5', lang('Content'), array(
                $container(array(
                    $row(array(
                        $col(array(
                            $el('div', 'card border-0 shadow-sm rounded-4', lang('Form Card'), array(
                                $el('div', 'card-body p-4', lang('Card Body'), array($widget($widget_key))),
                            )),
                        ), '', '8'),
                    ), '', 'center'),
                )),
            )),
        )),
    );
};
$pages[] = $staff_form_page('blog_new', lang('new-blog-post'), lang('New Blog Post'),
    lang('Write the post; it appears on the blog as soon as you send it.'), 'blog_form',
    array(
        'form_name'            => lang('Blog Posts'),
        'collection'           => 1,
        'confirmation_message' => lang('The post is published.'),
        'confirmation_page_id' => '{{tab:blog}}',
        // The template's sample posts are written in when the form is made,
        // so the blog and the home page do not open empty
        // (pg_cf_seed_sample_records()).
        'sample_records'       => $sample_posts,
        // The cover is the posts' share image (pg_cf_share_image_field_id()).
        'share_image_field'    => 'cover_image',
    ));
$pages[] = $staff_form_page('staff_entry', lang('add-to-staff-directory'), lang('Add to the Staff Directory'),
    lang('Signed-in members see the directory from their account.'), 'staff_form',
    array(
        'form_name'            => lang('Staff Directory'),
        'collection'           => 1,
        'schema_type'          => 'ItemPage',
        'confirmation_message' => lang('The person is in the staff directory.'),
        'confirmation_page_id' => '{{tab:staff_directory}}',
    ));

// The support center: a search over the whole site - pages, posts, the
// parts of pages marked as search sections and the products - with the
// common questions under it, each a search section of its own.
$help_topic = function ($icon_name, $text, $href) use ($el, $icon, $span) {
    return $el('a', 'list-group-item list-group-item-action d-flex align-items-center gap-2', lang('Topic'), array(
        $icon($icon_name, 'text-primary'),
        $span($text, '', lang('Text')),
    ), array('href' => $href));
};
$pages[] = array(
    'key'              => 'search',
    'name'             => lang('support-center'),
    'folder'           => 'public',
    'title'            => lang('Support Center'),
    'meta_description' => lang('Search the store: products, guides and answers about orders, shipping and returns.'),
    'tree'             => $page(array(
        $page_header(lang('Support Center'), lang('Search the whole store: products, guides and the answers to the questions we hear most.')),
        $el('section', 'py-5', lang('Content'), array(
            $container(array(
                $row(array(
                    $col(array($widget('site_search')), '', '8'),
                    $col(array(
                        $el('div', 'p-4 border rounded-3 bg-body-tertiary mb-4', lang('Popular Topics'), array(
                            $heading('h2', lang('Popular topics'), 'h5 mb-3'),
                            $el('div', 'list-group', lang('Topics'), array(
                                $help_topic('bi-truck', lang('Shipping & Returns'), '{{page:help}}'),
                                $help_topic('bi-receipt', lang('My Orders'), '{{page:my_account}}'),
                                $help_topic('bi-inbox', lang('Inbox'), '{{page:inbox}}'),
                                $help_topic('bi-journal-text', lang('Blog'), '{{page:blog}}'),
                                $help_topic('bi-envelope', lang('Contact us'), '{{page:contact}}'),
                            )),
                        )),
                        $el('div', 'p-4 border rounded-3', lang('Still Need Help'), array(
                            $heading('h2', lang('Still need help?'), 'h5 mb-2'),
                            $para(lang('Write to us from the contact page; the answer comes to your inbox on this site.'), 'small text-body-secondary mb-3'),
                            $link(lang('Write to Us'), '{{page:contact}}', 'btn btn-sm btn-primary'),
                        )),
                    ), '', '4'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
        $el('section', 'py-5 bg-body-tertiary', lang('Frequently Asked Questions'), array(
            $container(array(
                $row(array(
                    $col(array(
                        $para(lang('Questions'), 'text-primary fw-semibold text-uppercase small mb-2'),
                        $heading('h2', lang('Frequently asked questions'), 'h3 fw-bold mb-3'),
                        $para(lang('Did not find your answer? Write to us and we will get back to you on the same working day.'), 'text-body-secondary mb-0'),
                    ), '', '4'),
                    $col(array(
                        $el('div', 'accordion', lang('FAQ'), array(
                            $faq(11, lang('Where is my order?'), lang('The order summary and My Account show every order and, once it has left, its tracking number. The e-mail we send when an order leaves carries it too.'), lang('order status, tracking, delivery, shipment, parcel'), 'ps-help-faq'),
                            $faq(12, lang('How do I return a product?'), lang('Write to us from the contact page with your order number. We send you the return address and refund the money once the parcel reaches us.'), lang('return, refund, exchange, send back'), 'ps-help-faq'),
                            $faq(13, lang('I forgot my password. What now?'), lang('Press Forgot Password on the sign-in page and enter your e-mail address. We send you a link to choose a new password.'), lang('password, sign in, log in, account, reset'), 'ps-help-faq'),
                            $faq(14, lang('Where do I find your answer to my message?'), lang('In your inbox: sign in and open Inbox from the menu under your name. Every reply is on the conversation page, and you can write back there.'), lang('inbox, reply, answer, conversation'), 'ps-help-faq'),
                        ), array('id' => 'ps-help-faq')),
                    ), '', '8'),
                ), '4', '', 'g-lg-5'),
            )),
        )),
    )),
);

// The site's error page.
$pages[] = array(
    'key'     => 'error',
    'name'    => lang('page-not-found'),
    'folder'  => 'public',
    'title'   => lang('Page Not Found'),
    'search'  => false,
    'sitemap' => false,
    'noindex' => true,
    'tree'    => $page(array($widget('error_page')), false),
);

// ── E-mail pages ────────────────────────────────────────────────────────
// Sent as the body of an e-mail, never visited. E-mail programs drop linked
// stylesheets, so the few rules that shape them are written on the elements
// next to the Bootstrap classes.
$mail_style = function ($css) use ($attr) {
    return array('_attrs' => array($attr('style', $css)));
};
$mail_page = function ($children) use ($el, $shared, $mail_style, $attr) {
    return array('type' => 'root', 'props' => array('cssClass' => ''), 'children' => array(
        $el('div', 'bg-body-tertiary py-4 px-3', lang('E-mail Frame'), array(
            $el('div', 'mx-auto bg-body border rounded-3 overflow-hidden', lang('E-mail Card'), array(
                $shared('email_header'),
                $el('div', 'p-4', lang('E-mail Body'), $children, $mail_style('padding:24px')),
                $shared('email_footer'),
            ), $mail_style('max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;overflow:hidden')),
        ), array('_attrs' => array($attr('data-bs-theme', 'light'), $attr('style', 'background:#f3f4f6;padding:24px 12px;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.55;color:#1f2937')))),
    ));
};
$mail_heading = function ($text) use ($heading, $attr) {
    return $heading('h1', $text, 'h4 fw-bold mb-3', array('_attrs' => array($attr('style', 'font-size:22px;font-weight:700;margin:0 0 16px;color:#111827'))));
};
$mail_para = function ($text, $class = 'mb-3', $style = 'margin:0 0 16px') use ($para, $attr) {
    return $para($text, $class, array('_attrs' => array($attr('style', $style))));
};
$mail_button = function ($text, $href, $extra = array()) use ($el, $link, $mail_style, $attr) {
    return $el('p', 'my-4', lang('Button'), array(
        $link($text, $href, 'btn btn-primary px-4', array($attr('style',
            'display:inline-block;padding:10px 22px;border-radius:8px;font-weight:600;text-decoration:none;'
            . 'background-color:#0d6efd;background-color:var(--bs-primary,#0d6efd);color:#ffffff;color:var(--pg-on-primary,#ffffff)')), $extra),
    ), $mail_style('margin:24px 0'));
};
$mail_line = function ($label, $values) use ($el, $span, $mail_style, $attr) {
    return $el('p', 'pg-hide-if-empty mb-1', lang('Line'), array(
        $span($label . ': ', 'text-body-secondary', lang('Label'), array('_attrs' => array($attr('style', 'color:#6b7280')))),
        $el('span', 'pg-field-value fw-semibold', lang('Value'), $values),
    ), $mail_style('margin:0 0 4px'));
};
$mail_box = function ($children, $name) use ($el, $mail_style) {
    return $el('div', 'bg-body-tertiary rounded-3 p-3 my-3', $name, $children,
        $mail_style('background:#f3f4f6;border-radius:8px;padding:16px;margin:16px 0'));
};

$mail_settings = array('folder' => 'private', 'search' => false, 'sitemap' => false, 'noindex' => true);

// The contact form's notification: what the staff receive for a message.
$pages[] = array_merge($mail_settings, array(
    'key'   => 'email_new_message',
    'name'  => lang('email-new-message'),
    'title' => lang('New Message E-mail'),
    'tree'  => $mail_page(array($widget('email_message_admin'))),
));
// The contact form's reply to the sender.
$pages[] = array_merge($mail_settings, array(
    'key'   => 'email_message_received',
    'name'  => lang('email-message-received'),
    'title' => lang('Message Received E-mail'),
    'tree'  => $mail_page(array($widget('email_message_sender'))),
));
// The comment an e-mail is about, in a box: who wrote it and when, its
// stars, the comment it answers, its words and its file, then its View or
// Reply button. The button is bound to the comment's own address, with no
// flag over it: an e-mail whose card has no such link keeps the fixed
// comment the System region carries. No form, no control; every colour
// written for mail programs that drop the stylesheet, with its fallback
// inside var().
$mail_comment_tree = $widget_root(array(
    $el('div', '', lang('Comment List'), array(
        pg_sw_part_comment_mail_about(),
        $loop(array(
            $mail_box(array(
                $el('p', 'mb-1', lang('Name Line'), array(
                    $span(lang('Jane Cooper'), 'fw-semibold', lang('Name'), array_merge($bind('__comment_name'), $mail_style('font-weight:600;color:#111827'))),
                    $span('·', '', lang('Separator'), array('_attrs' => array($attr('aria-hidden', 'true'), $attr('style', 'color:#6b7280;margin:0 6px')))),
                    $span(lang('Date'), 'text-body-secondary', lang('Date'), array_merge($bind('__comment_date'), $mail_style('color:#6b7280'))),
                ), $mail_style('margin:0 0 8px')),
                $el('div', '', lang('Stars'), pg_sw_part_comment_stars(), array_merge(
                    $show_when('comment_has_rating'), $mail_style('color:#b45309;margin:0 0 8px'))),
                $el('blockquote', '', lang('Quote'), array(
                    $el('p', 'small mb-1', lang('In reply to'), array(
                        $span(lang('In reply to'), 'me-1', lang('Label'), $mail_style('margin-right:4px')),
                        $span(lang('Jane Cooper'), 'fw-semibold', lang('Name'), $bind('__comment_parent_name')),
                    ), $mail_style('font-size:13px;margin:0 0 4px')),
                    $el('p', 'mb-0 pg-hide-if-empty', lang('Quoted text'), array(), array_merge(
                        array('text' => lang('Quoted text'), '_bindings' => array('text' => '__comment_quote')), $mail_style('margin:0'))),
                ), array_merge($show_when('comment_has_quote'),
                    $mail_style('margin:0 0 12px;padding:0 0 0 12px;border-left:3px solid #e5e7eb;color:#6b7280'))),
                $el('div', '', lang('Message'), array(), array('text' => lang('Comment text'), '_bindings' => array('text' => '__comment_message_html'))),
                $el('p', 'small mt-2 mb-0', lang('Attachment'), array(
                    $link('file.pdf', '#', '', array($attr('style', 'color:#0d6efd;color:var(--bs-link-color,#0d6efd)')),
                        array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__comment_file_url', 'text' => '__comment_file_name'))),
                ), array_merge($show_when('comment_has_file'), $mail_style('font-size:13px;margin:8px 0 0'))),
            ), lang('Comment')),
            $mail_button(lang('View or Reply'), '#', array('_bindings' => array('href' => '__comment_url'))),
        )),
    )),
));

// A new reply or comment: sent to the sender of a conversation and to the
// visitors watching a page. Its Comments widget draws the comment in the
// layout above, with its "View or Reply" button; the System region after it
// keeps the fixed comment and its own button for an e-mail the widget does
// not draw (a card edited so it lost its link to the comment).
$pages[] = array_merge($mail_settings, array(
    'key'   => 'email_reply',
    'name'  => lang('email-new-reply'),
    'title' => lang('New Reply E-mail'),
    'tree'  => $mail_page(array(
        $mail_heading(lang('There is a new reply')),
        $mail_para(lang('Something new was written on a page you follow. You can read it below and answer it on the page.')),
        $widget('email_comment'),
        array('type' => 'region', 'props' => array('regionType' => 'system', 'regionName' => ''), 'children' => array()),
    )),
));
// The newsletter's welcome, sent to a new subscriber.
$pages[] = array_merge($mail_settings, array(
    'key'   => 'email_welcome',
    'name'  => lang('email-newsletter-welcome'),
    'title' => lang('Newsletter Welcome E-mail'),
    'tree'  => $mail_page(array(
        $mail_heading(lang('Welcome to our newsletter')),
        $mail_para(lang('Thank you for subscribing. From now on you hear about new products and offers first, at most once a week.')),
        $mail_para(lang('Changed your mind? Every e-mail we send has a link to unsubscribe.'), 'small text-body-secondary mb-3'),
        $mail_button(lang('Start Shopping'), '{{page:shop}}'),
    )),
));
// The order receipt, sent to the billing address when an order is placed.
$pages[] = array_merge($mail_settings, array(
    'key'      => 'email_order',
    'requires' => 'ecommerce',
    'name'     => lang('email-order-receipt'),
    'title'    => lang('Order Receipt E-mail'),
    'tree'     => $mail_page(array($widget('email_order'))),
));

// The account e-mails: the welcome after a sign-up and the password reset
// link. Their Account E-mail widgets fill in the member's name and links.
$pages[] = array_merge($mail_settings, array(
    'key'   => 'email_account_welcome',
    'name'  => lang('email-account-welcome'),
    'title' => lang('Account Welcome E-mail'),
    'tree'  => $mail_page(array($widget('account_email_welcome'))),
));
$pages[] = array_merge($mail_settings, array(
    'key'   => 'email_password_reset',
    'name'  => lang('email-password-reset'),
    'title' => lang('Password Reset E-mail'),
    'tree'  => $mail_page(array($widget('account_email_reset'))),
));
// The member's first name after "Hello,", in an element of its own: a
// translated page matches whole texts.
$mail_account_greeting = function () use ($el, $span, $bind, $mail_style) {
    return $el('p', 'mb-3', lang('Greeting'), array(
        $span(lang('Hello,'), 'me-1', lang('Label'), $mail_style('margin-right:4px')),
        $span(lang('Jane'), '', lang('First Name'), $bind('__user_first_name')),
    ), $mail_style('margin:0 0 16px'));
};

// ── Widgets ─────────────────────────────────────────────────────────────

$login_item = function ($text, $token, $flag = '') use ($el, $link) {
    $extra = ($flag !== '') ? array('_bindings' => array('eo_visible_if' => $flag)) : array();
    return $el('li', '', lang('Menu Item'), array(
        $link($text, '#', 'dropdown-item', array(), array('_bindings' => array('href' => $token))),
    ), $extra);
};
$login_page_item = function ($text, $href) use ($el, $link) {
    return $el('li', '', lang('Menu Item'), array($link($text, $href, 'dropdown-item')));
};
$login_divider = function () use ($el) {
    return $el('li', '', lang('Divider'), array($el('hr', 'dropdown-divider', lang('Divider Line'))));
};

$widgets = array(

    // The header's view of the session.
    'login_region' => array(
        'page'   => '',
        'slug'   => lang('login-region'),
        'config' => array(
            'regionType'         => 'login_region',
            'login_page_id'      => '{{tab:login}}',
            'register_page_id'   => '{{tab:register}}',
            'show_register_link' => true,
            'account_page_id'    => '{{tab:my_account}}',
            'staff_page_id'      => '{{tab:staff}}',
        ),
        'tree'   => $widget_root(array(
            $el('div', 'd-flex align-items-center gap-1 gap-sm-2', lang('Signed Out'), array(
                $link(lang('Log In'), '#', 'btn btn-sm btn-link text-decoration-none text-nowrap', array(), array('_bindings' => array('href' => '__login_url'))),
                $link(lang('Sign Up'), '#', 'btn btn-sm btn-primary text-nowrap', array(), array('_bindings' => array('href' => '__register_url'))),
            ), $show_when('is_signed_out')),
            $el('div', 'dropdown', lang('Signed In'), array(
                $el('button', 'btn btn-link d-flex align-items-center gap-2 p-0 border-0 link-body-emphasis text-decoration-none text-nowrap dropdown-toggle', lang('Account Button'), array(
                    $image('https://placehold.co/64x64/f1f5f9/334155?text=JC', lang('Jane Cooper'), 'rounded-circle object-fit-cover',
                        array('width' => '28', 'height' => '28', '_bindings' => array('src' => '__user_avatar_url', 'alt' => '__user_name'))),
                    $span(lang('Jane'), 'fw-semibold', lang('First Name'), $bind('__user_first_name')),
                ), array('_attrs' => array(
                    $attr('type', 'button'),
                    $attr('data-bs-toggle', 'dropdown'),
                    $attr('aria-expanded', 'false'),
                ))),
                $el('ul', 'dropdown-menu dropdown-menu-end shadow-sm', lang('Account Menu'), array(
                    $el('li', 'px-3 py-2', lang('Account Summary'), array(
                        $span(lang('Jane Cooper'), 'd-block fw-semibold', lang('Full Name'), $bind('__user_name')),
                        $span(lang('jane.cooper@example.com'), 'd-block small text-body-secondary', lang('Email'), $bind('__user_email')),
                    )),
                    $login_divider(),
                    $login_item(lang('My Account'), '__my_account_url'),
                    $login_page_item(lang('Inbox'), '{{page:inbox}}'),
                    $login_item(lang('Edit my profile'), '__profile_url'),
                    $login_item(lang('Staff area'), '__staff_url', 'is_staff'),
                    $login_item(lang('Control panel'), '__panel_url', 'has_panel_access'),
                    $login_divider(),
                    $login_item(lang('Log out'), '__logout_url'),
                )),
            ), $show_when('is_signed_in')),
            $loop(array()),
        )),
    ),

    // The way to the cart, beside the login region.
    'cart_link' => array(
        'page'     => '',
        'requires' => 'ecommerce',
        'slug'     => lang('cart-link'),
        'config'   => array('regionType' => 'cart_link', 'cart_page_id' => '{{tab:cart}}'),
        'tree'     => 'starter',
    ),

    // The home page's categories in their layouts (Home & Living is the
    // pinned look, drawn on the page itself).
    'home_electronics' => $home_listing('electronics', $card_grid),
    'home_fashion'     => $home_listing('fashion', $card_lookbook, '', '3'),
    'home_look_pins'   => $look_pins(),
    'home_look'        => $look_lines(),
    'home_sports'      => $home_listing('sports', $card_strip, 'flex-nowrap overflow-x-auto pb-2'),

    // The shop: the store's categories open in place; the filters (price,
    // in stock, the products' attributes) sit in the side panel.
    'shop_catalog' => array(
        'page'     => 'shop',
        'requires' => 'ecommerce',
        'slug'     => lang('catalog'),
        'config'   => array(
            'regionType'               => 'catalog_listing',
            'product_group_id'         => '{{product_group:store}}',
            'group_navigation'         => 'drill_down',
            'search_enabled'           => true,
            'sort_control_enabled'     => true,
            'price_filter_enabled'     => true,
            'stock_filter_enabled'     => true,
            'show_attribute_filters'   => true,
            'order_by_field'           => 'sort_order',
            'order_by_direction'       => 'ASC',
            'items_per_page'           => 12,
            'detail_page_id'           => '{{tab:product}}',
            'add_to_cart_stay_on_page' => true,
            'add_to_cart_next_page_id' => '{{tab:cart}}',
            'empty_message'            => lang('Product not found.'),
        ),
        'tree'     => 'starter',
    ),
    'product_detail' => array(
        'page'     => 'product',
        'requires' => 'ecommerce',
        'slug'     => lang('product-detail'),
        'config'   => array(
            'regionType'              => 'catalog_item_view',
            'product_group_id'        => 0,
            'next_page_id'            => '{{tab:cart}}',
            'catalog_listing_page_id' => '{{tab:shop}}',
            'not_found_message'       => lang('Product not found.'),
        ),
        'tree'     => 'starter',
        // Two parts with nearly the same name are told apart by the code
        // under the name; the attributes (model, size) stand under the text,
        // and their box goes for a product without any.
        'starter_add' => array(
            array('after' => '__short_description', 'nodes' => array(
                $el('div', 'pg-hide-if-empty small text-body-secondary mb-2', lang('Product ID / SKU'), array(
                    $span(lang('Product ID / SKU') . ':', 'me-1', lang('Label')),
                    $span('PRD-1001', 'pg-field-value text-break', lang('Value'), array_merge($bind('__name'), array('_attrs' => array(array('name' => 'dir', 'value' => 'ltr'))))),
                )),
            )),
            array('after' => '__description', 'nodes' => array(
                $el('div', 'pg-hide-if-empty mb-4', lang('Attributes'), array(
                    $el('dl', 'pg-field-value row small mb-0', lang('Attributes'), array(
                        array('type' => 'loop_area', 'props' => array('source' => 'product.attributes'), 'children' => array(
                            $el('dt', 'col-5 fw-semibold text-break', lang('Attribute'), array(), array_merge(array('text' => lang('Attribute')), $bind('__attr_name'))),
                            $el('dd', 'col-7 text-break mb-1', lang('Attribute value'), array(), array_merge(array('text' => lang('Attribute value')), $bind('__attr_value'))),
                        )),
                    )),
                )),
            )),
        ),
    ),
    // The product's reviews (the comments widget reads the product in the
    // address): newest first, never pinned; a store reply shows under its
    // review. Its own layout, so every word says review like the page's
    // comments label, where the editor's starter says comment.
    'product_reviews' => array(
        'page'     => 'product',
        'requires' => 'ecommerce',
        'slug'     => lang('reviews'),
        'config'   => array(
            'regionType' => 'comments',
            'order'      => 'newest',
            'featured'   => 'none',
            'layout'     => 'flat',
            'per_page'   => 10,
        ),
        'tree'     => $comment_thread(array(
            'title'     => lang('Customer reviews'),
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
    // comments widget on the product page, beside the reviews. Anyone signed
    // in asks without a purchase; staff answer under the question.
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

    // The newsletter's own form, on its page: the address and the consent.
    'newsletter_form' => array(
        'page'   => 'newsletter',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $heading('h2', lang('Subscribe to our newsletter'), 'h4 fw-bold mb-2'),
            $para(lang('Leave your e-mail address; we write when there is something worth reading.'), 'text-body-secondary mb-4'),
            $newsletter_line('ps-newsletter-email'),
            $consent('ps-newsletter-consent'),
            $captcha(),
            $loop(array()),
        )),
    ),

    // The band at the foot of the pages: the same form, the newsletter
    // page's, so every sign-up lands in one list.
    'newsletter_band' => array(
        'page'   => '',
        'slug'   => lang('newsletter'),
        'config' => array(
            'regionType'          => 'custom_form',
            'form_source'         => 'existing',
            'form_id'             => '{{tab:newsletter}}',
            'custom_form_page_id' => '{{tab:newsletter}}',
        ),
        'tree'   => $widget_root(array(
            $el('section', 'py-5', lang('Newsletter'), array(
                $container(array(
                    $el('div', 'rounded-4 p-4 p-lg-5 bg-primary-subtle', lang('Newsletter Band'), array(
                        $row(array(
                            $col(array(
                                $el('div', 'd-flex align-items-start gap-3', lang('Text'), array(
                                    $icon('bi-envelope-paper-heart', 'fs-1 text-primary lh-1'),
                                    $el('div', '', lang('Words'), array(
                                        $heading('h2', lang('Hear about new products first'), 'h4 fw-bold mb-1'),
                                        $para(lang('Offers and new arrivals, at most once a week. Unsubscribe whenever you like.'), 'text-body-secondary mb-0'),
                                    )),
                                )),
                            ), '', '6'),
                            $col(array(
                                $newsletter_line('ps-band-email'),
                                $consent('ps-band-consent'),
                                $captcha(),
                            ), '', '6'),
                        ), '4', '', 'align-items-center'),
                    )),
                )),
            )),
            $loop(array()),
        )),
    ),

    // Contact: the fields are the page's form.
    'contact_form' => array(
        'page'   => 'contact',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $row(array(
                $col(array($field('ps-contact-first-name', lang('First Name'), $input('ps-contact-first-name', 'text', 'first_name', 'given-name', true, array(), array('contact_field' => 'first_name')))), '6'),
                $col(array($field('ps-contact-last-name', lang('Last Name'), $input('ps-contact-last-name', 'text', 'last_name', 'family-name', false, array(), array('contact_field' => 'last_name')))), '6'),
                $col(array($field('ps-contact-email', lang('Email'), $input('ps-contact-email', 'email', 'email', 'email', true, array(), array('contact_field' => 'email_address')))), '6'),
                $col(array($field('ps-contact-order', lang('Order Number'), $input('ps-contact-order', 'text', 'order_number', 'off', false))), '6'),
            ), '3'),
            $field('ps-contact-subject', lang('Subject'), $input('ps-contact-subject', 'text', 'subject', 'off')),
            $field('ps-contact-message', lang('Your Message'), $textarea('ps-contact-message', 'message', 6)),
            $captcha(),
            $submit(lang('Send Message'), lang('Send')),
            $loop(array()),
        )),
    ),

    // The three newest posts on the home page.
    'home_posts' => array(
        'page'   => 'home',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:blog_new}}',
            'detail_page_id'      => '{{tab:blog_post}}',
            'items_per_page'      => 3,
            'max_results'         => 3,
            'order_by_field'      => 'submitted_date_and_time',
            'order_by_direction'  => 'DESC',
            'empty_message'       => lang('No posts yet.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array($post_card()))), '4'),
        )),
    ),

    // The blog: every post, newest first, with a search over the posts.
    'blog_list' => array(
        'page'   => 'blog',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:blog_new}}',
            'detail_page_id'      => '{{tab:blog_post}}',
            'items_per_page'      => 9,
            'order_by_field'      => 'submitted_date_and_time',
            'order_by_direction'  => 'DESC',
            'search_enabled'      => true,
            'search_fields'       => array('title', 'summary', 'content'),
            'search_width'        => 'full',
            'search_label'        => lang('Search the blog...'),
            'empty_message'       => lang('No posts yet.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array($post_card()))), '4', '', 'g-lg-5'),
        )),
    ),

    // One post.
    'blog_post' => array(
        'page'   => 'blog_post',
        'slug'   => lang('form-detail'),
        'config' => array(
            'regionType'          => 'form_item_view',
            'custom_form_page_id' => '{{tab:blog_new}}',
            'access_control'      => 'public',
            'not_found_message'   => lang('This post could not be found. It may have been removed.'),
        ),
        'tree'   => $widget_root(array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'text-center py-5', lang('Not Found'), array(
                            $icon('bi-journal-x', 'display-5 text-body-tertiary'),
                            $heading('h2', lang('Post not found'), 'h3 mt-3'),
                            $para(lang('This post could not be found. It may have been removed.'), 'text-body-secondary mb-4', $bind('not_found')),
                            $link(lang('Back to the blog'), '{{page:blog}}', 'btn btn-primary px-4'),
                        ), $show_when('record_not_found')),
                        $el('article', '', lang('Post'), array(
                            $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-3', lang('Toolbar'), array(
                                $link(lang('All posts'), '{{page:blog}}', 'small fw-semibold text-decoration-none'),
                                $edit_button(),
                            )),
                            $para(lang('Blog'), 'text-primary fw-semibold text-uppercase small mb-2'),
                            $heading('h1', lang('How to choose headphones you will wear every day'), 'display-6 fw-bold mb-3', $bind('title')),
                            $el('p', 'd-flex flex-wrap align-items-center gap-2 small text-body-secondary mb-4', lang('Post Details'), array(
                                $icon('bi-calendar3', ''),
                                $span(lang('Date'), '', lang('Date'), $bind('submitted_date_and_time')),
                                // The author line leaves when the record has no contact name.
                                $el('span', 'pg-hide-if-empty d-inline-flex align-items-center gap-2 ms-2', lang('Author'), array(
                                    $icon('bi-person', ''),
                                    $span(lang('Jane Cooper'), 'pg-field-value', lang('Value'), $bind('submitter_name')),
                                )),
                            )),
                            $ai_summary(),
                            $optional_image('cover_image', 'title', 'rounded-4 object-fit-cover', 'ratio ratio-16x9 mb-4',
                                'https://picsum.photos/seed/pinegrap-store-post/1200/675', lang('Cover Image')),
                            $para(lang('A short summary of the post. It is what makes a visitor open it, so two sentences are enough.'), 'lead mb-4', $bind('summary')),
                            $el('div', 'fs-6 lh-lg', lang('Post Content'), array(), array_merge(
                                array('text' => lang('The body of the post. Write it on the staff page; headings, links, tables and pictures are kept.')), $bind('content'))),
                        ), $show_when('record_found')),
                    ), '', '8'),
                ), '', 'center'),
            ), 'py-5'),
        )),
    ),

    // A post's comments: the post page's own Comments widget, under the
    // post view (whose record the comments belong to). Oldest first, an
    // answer under the comment it answers and one more level under that; a
    // featured comment comes first. Twenty comments with their answers to a
    // page, each a permalink.
    'post_comments' => array(
        'page'   => 'blog_post',
        'slug'   => lang('comments'),
        'config' => array(
            'regionType' => 'comments',
            'order'      => 'oldest',
            'featured'   => 'first',
            'layout'     => 'threaded',
            'max_depth'  => 2,
            'per_page'   => 20,
        ),
        'tree'   => $comment_thread(array(
            'title'     => lang('Comments'),
            'empty'     => lang('No comments yet. Be the first to share your thoughts.'),
            'heading'   => lang('Leave a comment'),
            'label'     => lang('Your comment'),
            'sign_in'   => lang('Sign in to add your comment.'),
            'submit'    => lang('Post comment'),
            'watch_box' => lang('Notify me when a new comment is added.'),
            'follow'    => lang('Notify me of new comments'),
            'unfollow'  => lang('Stop notifying me'),
            'close'     => lang('Stop new comments'),
            'reopen'    => lang('Allow new comments'),
            'reply'     => true,
            'watch'     => true,
        )),
    ),

    // The staff page's blog form: what a post is made of.
    'blog_form' => array(
        'page'   => 'blog_new',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $field('ps-post-title', lang('Title'), pg_cf_with_role($input('ps-post-title', 'text', 'title', 'off', true, array($attr('maxlength', '150'))), 'title')),
            $field('ps-post-summary', lang('Summary'), pg_cf_with_role($textarea('ps-post-summary', 'summary', 3), 'description')),
            $field('ps-post-cover', lang('Cover Image'), pg_cf_with_role($file('ps-post-cover', 'cover_image', 'public'), 'media')),
            $field('ps-post-content', lang('Content'), $textarea('ps-post-content', 'content', 14, true, array('wysiwyg' => true))),
            $submit(lang('Publish'), lang('Send')),
            $loop(array()),
        )),
    ),

    // The staff page's directory form: one person.
    'staff_form' => array(
        'page'   => 'staff_entry',
        'slug'   => 'form',
        'config' => array('regionType' => 'custom_form', 'form_source' => 'page'),
        'tree'   => $widget_root(array(
            $row(array(
                $col(array($field('ps-staff-name', lang('Full Name'), $input('ps-staff-name', 'text', 'full_name', 'off'))), '6'),
                $col(array($field('ps-staff-title', lang('Job Title'), $input('ps-staff-title', 'text', 'job_title', 'off'))), '6'),
                $col(array($field('ps-staff-department', lang('Department'), $input('ps-staff-department', 'text', 'department', 'off', false))), '6'),
                $col(array($field('ps-staff-photo', lang('Photo'), $file('ps-staff-photo', 'photo', 'public'))), '6'),
                $col(array($field('ps-staff-email', lang('Email'), $input('ps-staff-email', 'email', 'email', 'off', false))), '6'),
                $col(array($field('ps-staff-phone', lang('Phone'), $input('ps-staff-phone', 'tel', 'phone', 'off', false))), '6'),
            ), '3'),
            $field('ps-staff-bio', lang('A few words'), $textarea('ps-staff-bio', 'bio', 3, false)),
            $submit(lang('Add'), lang('Send')),
            $loop(array()),
        )),
    ),

    // The directory members see.
    'staff_directory' => array(
        'page'   => 'staff_directory',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'          => 'form_list_view',
            'custom_form_page_id' => '{{tab:staff_entry}}',
            'items_per_page'      => 24,
            'order_by_field'      => 'full_name',
            'order_by_direction'  => 'ASC',
            'search_enabled'      => true,
            'search_fields'       => array('full_name', 'job_title', 'department'),
            'search_width'        => 'half',
            'search_label'        => lang('Search by name or department...'),
            'empty_message'       => lang('The directory is empty for now.'),
        ),
        'tree'   => $widget_root(array(
            $row(array($loop(array(
                $col(array(
                    $el('div', 'card h-100 border-0 shadow-sm rounded-4', lang('Person Card'), array(
                        $el('div', 'card-body d-flex align-items-start gap-3', lang('Card Body'), array(
                            $optional_image('photo', 'full_name', 'rounded-circle object-fit-cover', 'flex-shrink-0',
                                'https://picsum.photos/seed/pinegrap-person/128/128', lang('Photo'), array('width' => '64', 'height' => '64')),
                            $el('div', 'min-w-0', lang('Details'), array(
                                $heading('h2', lang('Jane Cooper'), 'h6 fw-bold mb-0', $bind('full_name')),
                                $para(lang('Customer Support'), 'small text-body-secondary mb-2', $bind('job_title')),
                                $el('p', 'pg-hide-if-empty small mb-1', lang('Department'), array(
                                    $icon('bi-diagram-3', 'text-primary me-1'),
                                    $span(lang('Operations'), 'pg-field-value', lang('Value'), $bind('department')),
                                )),
                                $el('p', 'pg-hide-if-empty small mb-1 text-break', lang('Email'), array(
                                    $icon('bi-envelope', 'text-primary me-1'),
                                    $span(lang('jane.cooper@example.com'), 'pg-field-value', lang('Value'), $bind('email')),
                                )),
                                $el('p', 'pg-hide-if-empty small mb-1', lang('Phone'), array(
                                    $icon('bi-telephone', 'text-primary me-1'),
                                    $span('+90 555 000 00 00', 'pg-field-value', lang('Value'), $bind('phone')),
                                )),
                                $el('p', 'pg-hide-if-empty small text-body-secondary mt-2 mb-0', lang('A few words'), array(
                                    $span(lang('Happy to help with orders and accounts.'), 'pg-field-value', lang('Value'), $bind('bio')),
                                )),
                            )),
                        )),
                    )),
                ), '6', '4'),
            ))), '4'),
        )),
    ),

    // The inbox: conversations the member started (a signed-in submission
    // of the contact form), or is watching; the staff see them all.
    'inbox_list' => array(
        'page'   => 'inbox',
        'slug'   => lang('form-list'),
        'config' => array(
            'regionType'              => 'form_list_view',
            'custom_form_page_id'     => '{{tab:contact}}',
            'detail_page_id'          => '{{tab:conversation}}',
            'items_per_page'          => 20,
            'order_by_field'          => 'submitted_date_and_time',
            'order_by_direction'      => 'DESC',
            'viewer_filter'           => true,
            'viewer_filter_submitter' => true,
            'viewer_filter_watcher'   => true,
            'viewer_filter_editor'    => true,
            'empty_message'           => lang('No conversations yet. Start one from the contact page.'),
        ),
        'tree'   => $widget_root(array(
            $el('div', 'list-group shadow-sm rounded-4', lang('Conversation List'), array(
                $loop(array(
                    $el('a', 'list-group-item list-group-item-action py-3', lang('Conversation'), array(
                        $el('div', 'd-flex w-100 justify-content-between gap-3', lang('Top Line'), array(
                            $span(lang('A question about my order'), 'fw-semibold text-truncate', lang('Subject'), $bind('subject')),
                            $span(lang('Date'), 'small text-body-secondary text-nowrap', lang('Date'), $bind('submitted_date_and_time')),
                        )),
                        $el('div', 'd-flex align-items-center gap-2 small text-body-secondary mt-1', lang('Replies'), array(
                            $icon('bi-chat-left-text', ''),
                            $span('0', 'fw-semibold', lang('Reply Count'), $bind('number_of_comments')),
                            $span(lang('replies'), '', lang('Label')),
                        )),
                    ), array('href' => '#', '_bindings' => array('href' => 'form_item_view'))),
                )),
            )),
        )),
    ),

    // One conversation: the first message; the answers follow as comments.
    'conversation' => array(
        'page'   => 'conversation',
        'slug'   => lang('form-detail'),
        'config' => array(
            'regionType'          => 'form_item_view',
            'custom_form_page_id' => '{{tab:contact}}',
            'access_control'      => 'submitter_only',
            'not_found_message'   => lang('This conversation could not be found, or it is not yours to read.'),
        ),
        'tree'   => $widget_root(array(
            $container(array(
                $row(array(
                    $col(array(
                        $el('div', 'text-center py-5', lang('Not Found'), array(
                            $icon('bi-chat-left-dots', 'display-5 text-body-tertiary'),
                            $heading('h2', lang('Conversation not found'), 'h3 mt-3'),
                            $para(lang('This conversation could not be found, or it is not yours to read.'), 'text-body-secondary mb-4', $bind('not_found')),
                            $link(lang('Back to the inbox'), '{{page:inbox}}', 'btn btn-primary px-4'),
                        ), $show_when('record_not_found')),
                        $el('div', '', lang('Conversation'), array(
                            $el('div', 'alert alert-success d-flex gap-2', lang('Sent Notice'), array(
                                $icon('bi-check-circle', 'mt-1'),
                                $span(lang('Thank you, your message has reached us. Our answers appear on this page and in your inbox, and you can write back below.'), ''),
                            ), array_merge(array('_attrs' => array($attr('role', 'status'))), $show_when('submitted_this_session'))),
                            $el('div', 'alert alert-secondary', lang('New Account'), array(
                                $el('p', 'fw-semibold mb-2', lang('Title'), array(), array('text' => lang('We opened an account for you'))),
                                $el('p', 'mb-1', lang('Sign-in Email'), array(
                                    $span(lang('Email') . ': ', ''),
                                    $span('sample@example.com', 'fw-semibold', lang('Value'), $bind('__new_account_email')),
                                )),
                                // The single-use set password link, for the person who sent the form
                                // while it is live; the sentence below covers a used or expired link.
                                $link(lang('Set your password'), '#', 'btn btn-sm btn-primary', array(),
                                    array('_bindings' => array('href' => '__new_account_set_password_url', 'eo_visible_if' => 'has_set_password_link'))),
                                $para(lang('You can set a password with "Forgot password" on the sign-in page.'), 'small mt-2 mb-0'),
                            ), $show_when('has_new_account')),
                            $el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mb-3', lang('Toolbar'), array(
                                $link(lang('Inbox'), '{{page:inbox}}', 'small fw-semibold text-decoration-none'),
                                $edit_button(),
                            )),
                            $heading('h1', lang('A question about my order'), 'h3 fw-bold mb-1', $bind('subject')),
                            $el('p', 'd-flex flex-wrap align-items-center gap-2 small text-body-secondary mb-4', lang('Conversation Details'), array(
                                $icon('bi-calendar3', ''),
                                $span(lang('Date'), '', lang('Date'), $bind('submitted_date_and_time')),
                                $icon('bi-hash', 'ms-2'),
                                $span('ABC123', '', lang('Reference Code'), $bind('reference_code')),
                            )),
                            $el('div', 'card border-0 bg-body-tertiary rounded-4', lang('First Message'), array(
                                $el('div', 'card-body p-4', lang('Card Body'), array(
                                    $el('p', 'd-flex align-items-center gap-2 fw-semibold mb-2', lang('Sender'), array(
                                        $icon('bi-person-circle', 'fs-5 text-primary'),
                                        $el('span', '', lang('Name'), array(
                                            $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
                                            $span(' ', ''),
                                            $span(lang('Cooper'), '', lang('Last Name'), $bind('last_name')),
                                        )),
                                    )),
                                    $el('div', 'small mb-3', lang('Contact Details'), array(
                                        $el('p', 'pg-hide-if-empty mb-1', lang('Email'), array($span(lang('Email') . ': ', 'text-body-secondary', lang('Label')), $span('jane.cooper@example.com', 'pg-field-value text-break', lang('Email'), $bind('email')))),
                                        $el('p', 'pg-hide-if-empty mb-1', lang('Order Number'), array($span(lang('Order Number') . ': ', 'text-body-secondary', lang('Label')), $span('PG-12345', 'pg-field-value', lang('Order Number'), $bind('order_number')))),
                                    )),
                                    $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                                        array('text' => lang('Hello, I would like to know when my order will be shipped.')), $bind('message'))),
                                )),
                            )),
                        ), $show_when('record_found')),
                    ), '', '8'),
                ), '', 'center'),
            ), 'py-5'),
        )),
    ),

    // The answers in a conversation: the conversation page's own Comments
    // widget, which shows them only to whoever may read the conversation
    // above it. Oldest first, one after another, all on one page, never
    // pinned. No Reply, Share or follow box: the conversation has two sides,
    // its sender is e-mailed every answer and the staff every new message.
    'conversation_replies' => array(
        'page'   => 'conversation',
        'slug'   => lang('comments'),
        'config' => array(
            'regionType' => 'comments',
            'order'      => 'oldest',
            'featured'   => 'none',
            'layout'     => 'flat',
            'max_depth'  => 1,
            'per_page'   => 0,
        ),
        'tree'   => $comment_thread(array(
            'title'     => lang('Replies'),
            'empty'     => lang('No replies yet. Our answer will appear here.'),
            'heading'   => lang('Write a reply'),
            'label'     => lang('Your reply'),
            'sign_in'   => lang('Sign in to reply.'),
            'submit'    => lang('Send reply'),
            'watch_box' => '',
            'follow'    => '',
            'unfollow'  => '',
            'close'     => lang('Stop new replies'),
            'reopen'    => lang('Allow new replies'),
            'reply'     => false,
            'watch'     => false,
        )),
    ),

    // The affiliate application: the editor's layout of the form. Sent, it
    // stays on its page with the confirmation below instead of the form.
    'affiliate_sign_up' => array(
        'page'     => 'affiliate',
        'requires' => 'ecommerce',
        'slug'     => lang('affiliate-sign-up'),
        'config'   => array(
            'regionType'           => 'affiliate_sign_up_form',
            'submit_button_label'  => lang('Send Application'),
            'confirmation_message' => lang('Thank you. Your application has been sent; we will write to you once it is approved.'),
        ),
        'tree'     => 'starter',
    ),

    // The store's rating and newest reviews on Google, as a section of the
    // home page. The widget draws nothing until a Places key and the
    // store's Place ID are saved, and the section shows only while Google
    // returns reviews. Google asks for each review's author and its link,
    // and for "Google Maps" beside what is shown without a map.
    'google_reviews' => array(
        'page'   => 'home',
        'slug'   => lang('google-reviews'),
        'config' => array('regionType' => 'google_reviews'),
        'tree'   => $widget_root(array(
            $el('section', 'py-5', lang('Google Reviews'), array(
                $container(array(
                    $el('div', 'd-flex flex-wrap align-items-end justify-content-between gap-2 mb-4', lang('Section Header'), array(
                        $el('div', '', lang('Text'), array(
                            $para(lang('Reviews on Google'), 'text-primary fw-semibold text-uppercase small mb-1'),
                            $heading('h2', lang('What customers say'), 'h3 fw-bold mb-0'),
                        )),
                        $el('p', 'd-flex flex-wrap align-items-center gap-2 mb-0', lang('Rating'), array(
                            $icon('bi-star-fill', 'text-warning'),
                            $span(lang('4.9'), 'fw-bold fs-5', lang('Average Rating'), $bind('__place_rating')),
                            $el('span', 'small text-body-secondary', lang('Number of ratings'), array(
                                $span('120', '', lang('Number'), $bind('__place_review_count')),
                                $span(' ' . lang('ratings'), '', lang('Label')),
                            )),
                        )),
                    )),
                    $rise($row(array($loop(array($col(array(
                        $el('article', 'd-flex flex-column h-100 p-4 rounded-4 bg-body-tertiary', lang('Review'), array(
                            $el('div', 'd-flex align-items-center gap-2 mb-3', lang('Author'), array(
                                $image('', '', 'rounded-circle flex-shrink-0 object-fit-cover', array('width' => '40', 'height' => '40',
                                    '_attrs' => array($attr('referrerpolicy', 'no-referrer')),
                                    '_bindings' => array('src' => '__review_author_photo', 'eo_visible_if' => 'review_has_photo'))),
                                $el('div', 'small', lang('Name and time'), array(
                                    $link(lang('Author name'), '#', 'd-block fw-semibold link-body-emphasis text-decoration-none', array(),
                                        array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_author_url', 'text' => '__review_author_name'))),
                                    $span(lang('2 weeks ago'), 'text-body-secondary', lang('When'), $bind('__review_relative_time')),
                                )),
                            )),
                            $el('p', 'small mb-2', lang('Review rating'), array(
                                $icon('bi-star-fill', 'text-warning'),
                                $span('5', 'ms-1', lang('Rating'), $bind('__review_rating')),
                                $span('/5', '', lang('Out of')),
                            )),
                            $el('p', 'mb-3', lang('Review text'), array(), array('text' => lang('Review text'),
                                '_bindings' => array('text' => '__review_text', 'eo_visible_if' => 'review_has_text'))),
                            $link(lang('Read on Google Maps'), '#', 'small link-primary mt-auto', array(),
                                array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__review_url'))),
                        )),
                    ), '6', '4')))), '4')),
                    $el('div', 'd-flex flex-wrap justify-content-between align-items-center gap-2 mt-4 small', lang('Attribution'), array(
                        $link(lang('See all reviews on Google Maps'), '#', 'link-primary fw-semibold text-decoration-none', array(),
                            array('target' => '_blank', 'rel' => 'noopener', '_bindings' => array('href' => '__place_maps_url'))),
                        $span('Google Maps', 'text-body-secondary notranslate', lang('Google attribution'),
                            array('_attrs' => array($attr('translate', 'no')), '_bindings' => array('text' => '__google_attribution'))),
                    )),
                )),
            ), $show_when('has_reviews')),
        )),
    ),

    // The member's account.
    'my_account' => array(
        'page'   => 'my_account',
        'slug'   => lang('my-account'),
        'config' => array(
            'regionType'       => 'my_account',
            'login_page_id'    => '{{tab:login}}',
            'show_submissions' => false,
            'staff_page_id'    => '{{tab:staff}}',
        ),
        'tree'   => $widget_root(array(
            $container(array(
                $el('div', 'd-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4', lang('Account Header'), array(
                    $el('div', '', lang('Greeting'), array(
                        $para(lang('Welcome back'), 'text-body-secondary mb-1'),
                        $heading('h1', lang('Jane Cooper'), 'h3 fw-bold mb-1', $bind('__display_name')),
                        $para(lang('jane.cooper@example.com'), 'small text-body-secondary mb-0', $bind('email_address')),
                    )),
                    $link(lang('Log out'), '#', 'btn btn-outline-secondary', array(), array('_bindings' => array('href' => '__logout_url'))),
                )),
                $heading('h2', lang('My Orders'), 'h5 mb-3', $show_when('has_orders')),
                $el('div', 'mb-5', lang('Order History'), array(), array('_bindings' => array('section' => 'order_history'))),
                // The balance, the reward points that can become credit, and the
                // cards with the orders that spent them.
                $heading('h2', lang('Store credit'), 'h5 mb-3', $show_when('has_store_credit')),
                $el('div', 'mb-5', lang('Store credit'), array(), array('_bindings' => array('section' => 'store_credit', 'eo_visible_if' => 'has_store_credit'))),
                $el('div', 'row g-3', lang('Link Cards'), $account_cards),
                $loop(array()),
            ), 'py-5'),
        )),
    ),

    // Signing in, up and out, and the password: the layouts their widgets
    // get from the palette.
    'login' => array(
        'page'   => 'login',
        'slug'   => lang('login'),
        'config' => array(
            'regionType'              => 'login_form',
            'show_remember_me'        => true,
            'register_page_id'        => '{{tab:register}}',
            'show_register_link'      => true,
            'forgot_password_page_id' => '{{tab:forgot_password}}',
        ),
        'tree'   => 'starter',
    ),
    'register' => array(
        'page'   => 'register',
        'slug'   => lang('registration'),
        'config' => array(
            'regionType'            => 'registration',
            'show_remember_me'      => true,
            'login_page_id'         => '{{tab:login}}',
            'redirect_page_id'      => '{{tab:my_account}}',
            'welcome_email_page_id' => '{{tab:email_account_welcome}}',
            'welcome_email_subject' => lang('Welcome! Your account is ready'),
        ),
        'tree'   => 'starter',
    ),
    'forgot_password' => array(
        'page'   => 'forgot_password',
        'slug'   => lang('forgot-password'),
        'config' => array(
            'regionType'          => 'forgot_password',
            'login_page_id'       => '{{tab:login}}',
            'reset_email_page_id' => '{{tab:email_password_reset}}',
            'reset_email_subject' => lang('Reset your password'),
        ),
        'tree'   => 'starter',
    ),
    // The account e-mails' widgets, drawn for the member the e-mail is
    // sent to. The reset e-mail's button carries the set password link: a
    // page without it is not sent (the built-in e-mail goes instead).
    'account_email_welcome' => array(
        'page'   => 'email_account_welcome',
        'slug'   => lang('account-email'),
        'config' => array('regionType' => 'account_email'),
        'tree'   => $widget_root(array(
            $mail_heading(lang('Welcome!')),
            $mail_account_greeting(),
            $mail_para(lang('Your account is ready.')),
            $mail_button(lang('Go to my account'), '#', array('_bindings' => array('href' => '__my_account_url'))),
            $el('div', '', lang('Confirm my address'), array(
                $mail_button(lang('Confirm my address'), '#', array('_bindings' => array('href' => '__confirm_address_url'))),
                $mail_para(lang('Opened in the browser where you signed up, the link confirms your address and nothing else changes.'), 'small text-body-secondary mb-3', 'font-size:13px;color:#6b7280;margin:0 0 16px'),
                $mail_para(lang('Opened anywhere else, it asks you for a new password, signs out every device and removes the passkeys, two-step sign-in and connected sign-in providers of the account.'), 'small text-body-secondary mb-3', 'font-size:13px;color:#6b7280;margin:0 0 16px'),
            ), $show_when('can_confirm_address')),
            $mail_para(lang('Happy shopping!'), 'small text-body-secondary mb-0', 'font-size:13px;color:#6b7280;margin:0'),
        )),
    ),
    'account_email_reset' => array(
        'page'   => 'email_password_reset',
        'slug'   => lang('account-email'),
        'config' => array('regionType' => 'account_email'),
        'tree'   => $widget_root(array(
            $mail_heading(lang('Reset your password')),
            $mail_account_greeting(),
            $mail_para(lang('We received a request to reset your password.')),
            $mail_button(lang('Set a new password'), '#', array('_bindings' => array('href' => '__set_password_url'))),
            $mail_para(lang('The link works for 24 hours. If you did not ask for it, ignore this e-mail; your password stays the same.'), 'small text-body-secondary mb-0', 'font-size:13px;color:#6b7280;margin:0'),
        )),
    ),
    'set_password' => array(
        'page'   => 'set_password',
        'slug'   => lang('set-password'),
        'config' => array('regionType' => 'set_password', 'redirect_page_id' => '{{tab:my_account}}', 'forgot_password_page_id' => '{{tab:forgot_password}}'),
        'tree'   => 'starter',
    ),
    'logout' => array(
        'page'   => 'logout',
        'slug'   => lang('logout'),
        'config' => array('regionType' => 'logout', 'login_page_id' => '{{tab:login}}'),
        'tree'   => 'starter',
    ),
    'profile' => array(
        'page'   => 'profile',
        'slug'   => lang('profile'),
        'config' => array('regionType' => 'account_profile', 'my_account_page_id' => '{{tab:my_account}}'),
        'tree'   => 'starter',
    ),
    'change_password' => array(
        'page'   => 'change_password',
        'slug'   => lang('change-password'),
        'config' => array('regionType' => 'change_password', 'my_account_page_id' => '{{tab:my_account}}'),
        'tree'   => 'starter',
    ),
    'email_preferences' => array(
        'page'   => 'email_preferences',
        'slug'   => lang('email-preferences'),
        'config' => array('regionType' => 'email_preferences', 'my_account_page_id' => '{{tab:my_account}}'),
        'tree'   => 'starter',
    ),
    // The customer's invoices and returns from the ERP, under the account
    // overview on the same page; it draws nothing for a member without an
    // ERP account, so a site that does not use the ERP never sees it.
    'account_invoices' => array(
        'page'   => 'my_account',
        'slug'   => lang('invoices'),
        'config' => array('regionType' => 'account_invoices', 'max_results' => 50),
        'tree'   => 'starter',
    ),
    // Google connection, remembered devices and two-step verification,
    // under the account overview on the same page.
    'account_security' => array(
        'page'   => 'my_account',
        'slug'   => lang('security'),
        'config' => array('regionType' => 'account_security', 'login_page_id' => '{{tab:login}}'),
        'tree'   => 'starter',
    ),
    'address_book' => array(
        'page'     => 'address_book',
        'requires' => 'ecommerce',
        'slug'     => lang('address-book'),
        'config'   => array('regionType' => 'address_book', 'my_account_page_id' => '{{tab:my_account}}'),
        'tree'     => 'starter',
    ),
    // The products saved with the hearts of the catalog. On a page of its
    // own that every visitor can open: a visitor who is not signed in keeps
    // a list in this browser until they sign in.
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
    // The support center's search: the whole store for ?query=, ten results
    // a page. A result that matches a search section links to that part of
    // its page (^^__result_section^^ names it).
    'site_search' => array(
        'page'   => 'search',
        'slug'   => lang('search'),
        'config' => array(
            'regionType'             => 'search_results',
            'search_scope'           => 'all',
            'result_order'           => 'pages',
            'results_per_page'       => 10,
            'empty_message'          => lang('Nothing matched your search. Try fewer or different words.'),
            'product_group_id'       => '{{product_group:store}}',
            'catalog_detail_page_id' => '{{tab:product}}',
        ),
        'tree'   => $widget_root(array(
            $el('form', 'd-flex gap-2 mb-4', lang('Search Form'), array(
                $el('div', 'input-group input-group-lg', lang('Search Box'), array(
                    $el('input', 'form-control', '', array(), array(
                        '_attrs'    => array($attr('type', 'search'), $attr('placeholder', lang('Search the site…')), $attr('aria-label', lang('Search the site'))),
                        '_bindings' => array('value' => 'search_query'),
                    )),
                    $el('button', 'btn btn-primary px-4', lang('Search Button'), array($icon('bi-search', '')), array(
                        '_attrs'    => array($attr('type', 'submit'), $attr('aria-label', lang('Search'))),
                        '_bindings' => array('action' => 'submit_search'),
                    )),
                )),
            ), array('_bindings' => array('action' => 'search_form'))),
            $para(lang('Results heading'), 'fw-semibold mb-3', $bind('__results_heading')),
            $el('div', 'd-flex flex-column gap-3', lang('Results'), array(
                $loop(array(
                    $el('article', 'card border-0 shadow-sm rounded-4', lang('Result Row'), array(
                        $el('div', 'card-body', lang('Card Body'), array(
                            $el('div', 'min-w-0', lang('Details'), array(
                                $el('h2', 'h5 fw-bold mb-1', lang('Result Title'), array(
                                    $link(lang('Title'), '#', 'stretched-link link-body-emphasis text-decoration-none', array(),
                                        array('_bindings' => array('href' => '__result_url', 'text' => '__result_title'))),
                                    $span(lang('Page'), 'badge bg-body text-body-emphasis border fw-normal align-middle ms-2', lang('Result Type'), $bind('__result_type_label')),
                                )),
                                $para(lang('Shipping and returns'), 'small fw-semibold text-primary mb-1', array_merge(array('customName' => lang('Result Section')), $bind('__result_section'))),
                                $para(lang('Excerpt'), 'small text-body-secondary mb-1', $bind('__result_excerpt')),
                                $para(lang('Price'), 'fw-semibold mb-0', $bind('__result_price')),
                            )),
                        )),
                    )),
                )),
            )),
            $el('div', 'mt-4', lang('Pagination'), array(), array('_bindings' => array('section' => 'pagination'))),
        )),
    ),

    'error_page' => array(
        'page'   => 'error',
        'slug'   => lang('error'),
        'config' => array('regionType' => 'error_page'),
        'tree'   => 'starter',
    ),

    // The e-mail pages' widgets: drawn for the submission just sent and the
    // order just placed.
    'email_message_admin' => array(
        'page'   => 'email_new_message',
        'slug'   => lang('form-detail'),
        'config' => array(
            'regionType'          => 'form_item_view',
            'custom_form_page_id' => '{{tab:contact}}',
            'access_control'      => 'public',
            'not_found_message'   => lang('The message could not be found.'),
        ),
        'tree'   => $widget_root(array(
            $mail_heading(lang('A new message has arrived')),
            $mail_para(lang('It came from the contact form. Answer it on the conversation page: the answer reaches the sender by e-mail and in their inbox.')),
            $mail_box(array(
                $mail_line(lang('Sender'), array(
                    $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
                    $span(' ', ''),
                    $span(lang('Cooper'), '', lang('Last Name'), $bind('last_name')),
                )),
                $mail_line(lang('Email'), array($span('jane.cooper@example.com', '', lang('Email'), $bind('email')))),
                $mail_line(lang('Order Number'), array($span('PG-12345', '', lang('Order Number'), $bind('order_number')))),
                $mail_line(lang('Subject'), array($span(lang('A question about my order'), '', lang('Subject'), $bind('subject')))),
            ), lang('Sender')),
            $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                array('text' => lang('Hello, I would like to know when my order will be shipped.')), $bind('message'))),
            $mail_button(lang('Open the conversation'), '{{page:conversation}}?r=^^reference_code^^'),
            $el('p', 'small text-body-secondary mt-4 mb-0', lang('Reference'), array(
                $span(lang('Reference Code') . ': ', ''),
                $span('ABC123', '', lang('Reference Code'), $bind('reference_code')),
            ), $mail_style('font-size:13px;color:#6b7280;margin:24px 0 0')),
        )),
    ),
    'email_message_sender' => array(
        'page'   => 'email_message_received',
        'slug'   => lang('form-detail'),
        'config' => array(
            'regionType'          => 'form_item_view',
            'custom_form_page_id' => '{{tab:contact}}',
            'access_control'      => 'public',
            'not_found_message'   => lang('The message could not be found.'),
        ),
        'tree'   => $widget_root(array(
            $mail_heading(lang('Your message has reached us')),
            $el('p', 'mb-3', lang('Greeting'), array(
                $span(lang('Hello') . ' ', ''),
                $span(lang('Jane'), '', lang('First Name'), $bind('first_name')),
            ), $mail_style('margin:0 0 16px')),
            $mail_para(lang('Thank you for writing to us. Our answer will be on the conversation page and in your inbox, and we will let you know by e-mail when it is there.')),
            $mail_box(array(
                $el('p', 'fw-semibold mb-2', lang('Subject'), array(), array_merge(
                    array('text' => lang('A question about my order'), '_attrs' => array($attr('style', 'font-weight:600;margin:0 0 8px'))), $bind('subject'))),
                $el('div', 'lh-lg', lang('Message'), array(), array_merge(
                    array('text' => lang('Hello, I would like to know when my order will be shipped.')), $bind('message'))),
            ), lang('Your Message')),
            $mail_button(lang('Open the conversation'), '{{page:conversation}}?r=^^reference_code^^'),
            // The account the form opened for a visitor who had none: the
            // address it signs in with, and how to choose a password (the
            // set password link is shown on the conversation page, not mailed).
            $el('div', 'border-top pt-3', lang('New Account'), array(
                $el('p', 'mb-2', lang('Sign-in Email'), array(
                    $span(lang('We opened an account for you with this address:') . ' ', ''),
                    $span('sample@example.com', 'fw-semibold', lang('Value'), $bind('__new_account_email')),
                ), $mail_style('margin:0 0 8px')),
                $el('p', 'mb-0', lang('Password'), array(
                    $span(lang('To choose your password, use') . ' ', ''),
                    $link(lang('Forgot Password'), '{{page:forgot_password}}', ''),
                ), $mail_style('margin:0')),
            ), array_merge($mail_style('border-top:1px solid #e5e7eb;padding-top:16px'), $show_when('has_new_account'))),
        )),
    ),
    // The comment of the reply e-mail, drawn for the comment the e-mail is
    // about, flat and alone. The pages that name the e-mail keep their
    // comment settings.
    'email_comment' => array(
        'page'   => 'email_reply',
        'slug'   => lang('comments'),
        'config' => array(
            'regionType' => 'comments',
            'order'      => 'oldest',
            'featured'   => 'none',
            'layout'     => 'flat',
            'max_depth'  => 1,
            'per_page'   => 0,
        ),
        'tree'   => $mail_comment_tree,
    ),
    'email_order' => array(
        'page'     => 'email_order',
        'requires' => 'ecommerce',
        'slug'     => lang('order'),
        'config'   => array('regionType' => 'order_view', 'date_format' => ''),
        'tree'     => $widget_root(array(
            $mail_heading(lang('Thank you for your order')),
            $el('p', 'mb-3', lang('Order Details'), array(
                $span(lang('Order Number') . ': ', 'text-body-secondary'),
                $span('PG-12345', 'fw-semibold', lang('Order Number'), $bind('__order_no')),
                $span(' · ', 'text-body-secondary'),
                $span('27.09.2026', '', lang('Date'), $bind('__order_date')),
            ), $mail_style('margin:0 0 16px')),
            $el('table', 'table align-middle mb-3', lang('Order Items'), array(
                $el('tbody', '', lang('Rows'), array(
                    $loop(array(
                        $el('tr', '', lang('Row'), array(
                            $el('td', 'ps-0', lang('Product'), array(
                                $span(lang('Sample Product Name'), 'fw-semibold', lang('Product'), $bind('__item_short_description')),
                                $span(' × ', 'text-body-secondary'),
                                $span('1', '', lang('Quantity'), $bind('__item_qty')),
                                pg_sw_order_event_lines(true),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #e5e7eb')),
                            $el('td', 'pe-0 text-end', lang('Total'), array(
                                $span(lang('$89.00'), '', lang('Total'), $bind('__item_total')),
                            ), $mail_style('padding:8px 0;border-bottom:1px solid #e5e7eb;text-align:right')),
                        )),
                    )),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 16px')),
            $el('table', 'table table-sm mb-4', lang('Totals'), array(
                $el('tbody', '', lang('Rows'), array(
                    $el('tr', '', lang('Subtotal'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('Subtotal'), ''))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$89.00'), '', lang('Subtotal'), $bind('__order_subtotal'))), $mail_style('text-align:right')),
                    )),
                    $el('tr', '', lang('Discount'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('Discount'), ''))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$89.00'), '', lang('Discount'), $bind('__order_discount'))), $mail_style('text-align:right')),
                    ), $show_when('has_discount')),
                    $el('tr', '', lang('Shipping'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('Shipping'), ''))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$89.00'), '', lang('Shipping'), $bind('__order_shipping'))), $mail_style('text-align:right')),
                    ), $show_when('has_shipping_cost')),
                    $el('tr', '', lang('Tax'), array(
                        $el('td', 'ps-0 text-body-secondary', lang('Label'), array($span(lang('VAT'), ''))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$89.00'), '', lang('VAT'), $bind('__order_tax'))), $mail_style('text-align:right')),
                    ), $show_when('has_tax')),
                    $el('tr', 'fw-bold', lang('Total'), array(
                        $el('td', 'ps-0', lang('Label'), array($span(lang('Total'), ''))),
                        $el('td', 'pe-0 text-end', lang('Value'), array($span(lang('$89.00'), '', lang('Total'), $bind('__order_total'))), $mail_style('text-align:right;font-weight:700')),
                    )),
                )),
            ), $mail_style('width:100%;border-collapse:collapse;margin:0 0 24px')),
            $el('div', 'row g-3', lang('Addresses'), array(
                $el('div', 'col-sm-6', lang('Billing Address'), array(
                    $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Billing Address'))),
                    $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Sample Street 1, 34000 Istanbul, Türkiye')), $bind('__billing_address_html'))),
                )),
                $el('div', 'col-sm-6', lang('Shipping Address'), array(
                    $el('p', 'small text-body-secondary mb-1', lang('Label'), array(), array('text' => lang('Shipping Address'))),
                    $el('div', '', lang('Address'), array(), array_merge(array('text' => lang('Sample Street 1, 34000 Istanbul, Türkiye')), $bind('__shipping_address_html'))),
                ), $show_when('has_shipping')),
            )),
            $mail_button(lang('View your order'), '{{page:order}}?order_id=^^__order_id^^'),
        )),
    ),
);

// ── The catalog ─────────────────────────────────────────────────────────
// Made once when the template is first opened (_pg_tpl_catalog()): a group
// is found again by its title under its parent, a product by its SKU.
// Prices in the base currency, USD for any currency not listed; the pictures
// are in includes/design_templates/pinegrap-store/.
$product = function ($sku, $image, $title, $description, $usd, $try, $flags = array()) {
    return array_merge(array(
        'sku'         => $sku,
        'image'       => $image,
        'title'       => $title,
        'description' => $description,
        'price'       => array('USD' => $usd, 'EUR' => $usd, 'GBP' => $usd, 'TRY' => $try),
    ), $flags);
};
// The gift cards: a gift card product ('gift_card') sends the recipient an
// e-mail with its code when the order completes; ^^amount^^ is the bare
// figure, so the e-mail writes the currency sign itself, as a character, not
// the entity the setting may hold (&#8378;): the e-mail is plain text.
$card_symbol = html_entity_decode(defined('BASE_CURRENCY_SYMBOL') ? (string)BASE_CURRENCY_SYMBOL : '$', ENT_QUOTES, 'UTF-8');
$card_email = array(
    'subject' => sprintf(lang('Your %s gift card for the store'), pg_money_placed('^^amount^^', $card_symbol)),
    'body'    => implode("\n\n", array(
        sprintf(lang('Someone thought of you: a %s gift card for the store.'), pg_money_placed('^^amount^^', $card_symbol)),
        lang('From') . ': ^^from_name^^' . "\n" . lang('Message') . ': ^^message^^',
        lang('Your code') . ': ^^code^^',
        lang('Enter the code at the checkout of our online store.'),
    )),
);
$catalog = array(
    'folder'  => 'pinegrap_store_catalog',
    // The Details tab of every product page.
    'details' => array(
        lang('Sent within one working day; delivered in 1–3 working days.'),
        lang('Easy returns if you change your mind.'),
    ),
    'groups' => array(
        'store' => array(
            'parent'      => 'root',
            'title'       => lang('Store'),
            'description' => lang('Every product of the store, by category.'),
        ),
        'electronics' => array(
            'parent' => 'store', 'sort_order' => 1,
            'title' => $categories['electronics']['title'], 'description' => $categories['electronics']['text'],
            'image' => 'category-electronics.jpg',
            'products' => array(
                $product('PGS-1001', 'electronics-headphones.jpg', lang('Wireless Headphones'), lang('Over-ear headphones with active noise cancelling and 30 hours of battery life.'), 129, 4999, array('new' => true, 'featured' => true)),
                $product('PGS-1002', 'electronics-smartwatch.jpg', lang('Smart Watch'), lang('Counts your steps, your sleep and your heart rate, and shows your messages at a glance.'), 199, 7499, array('new' => true)),
                $product('PGS-1003', 'electronics-speaker.jpg', lang('Bluetooth Speaker'), lang('A compact speaker with a big sound, water resistant for the garden and the beach.'), 79, 2999),
                $product('PGS-1004', 'electronics-camera.jpg', lang('Instant Camera'), lang('Prints the moment in seconds. Comes with a strap and ten sheets of film.'), 99, 3799),
                $product('PGS-1005', 'electronics-tablet.jpg', lang('Tablet'), lang('A 10-inch screen for reading, films and video calls, light enough to carry everywhere.'), 299, 11499),
            ),
        ),
        'home' => array(
            'parent' => 'store', 'sort_order' => 2,
            'title' => $categories['home']['title'], 'description' => $categories['home']['text'],
            'image' => 'category-home.jpg',
            'products' => array(
                $product('PGS-2001', 'home-lamp.jpg', lang('Desk Lamp'), lang('A dimmable lamp with a warm light and a steady metal base.'), 49, 1899, array('new' => true)),
                $product('PGS-2002', 'home-cup-hot.jpg', lang('Ceramic Mug'), lang('Hand-glazed stoneware that keeps your coffee warm a little longer.'), 19, 699),
                $product('PGS-2003', 'home-clock.jpg', lang('Wall Clock'), lang('A silent wall clock with a clean face that suits any room.'), 39, 1499),
                $product('PGS-2004', 'home-flower2.jpg', lang('Plant Pot'), lang('A ceramic pot with a saucer, for plants large and small.'), 29, 999),
            ),
        ),
        'fashion' => array(
            'parent' => 'store', 'sort_order' => 3,
            'title' => $categories['fashion']['title'], 'description' => $categories['fashion']['text'],
            'image' => 'category-fashion.jpg',
            'products' => array(
                $product('PGS-3001', 'fashion-backpack2.jpg', lang('Everyday Backpack'), lang('Water-repellent fabric, a padded laptop sleeve and plenty of pockets.'), 69, 2599, array('featured' => true)),
                $product('PGS-3002', 'fashion-sunglasses.jpg', lang('Sunglasses'), lang('Polarised lenses with full UV protection in a light frame.'), 59, 2199, array('new' => true)),
                $product('PGS-3003', 'fashion-handbag.jpg', lang('Leather Handbag'), lang('Soft leather, an inner zip pocket and a strap that adjusts.'), 119, 4499),
                $product('PGS-3004', 'fashion-watch.jpg', lang('Classic Watch'), lang('A slim watch with a leather strap that goes with everything.'), 89, 3399),
                $product('PGS-3005', 'fashion-umbrella.jpg', lang('Compact Umbrella'), lang('Opens and closes with one button and stands up to the wind.'), 25, 899),
            ),
        ),
        'sports' => array(
            'parent' => 'store', 'sort_order' => 4,
            'title' => $categories['sports']['title'], 'description' => $categories['sports']['text'],
            'image' => 'category-sports.jpg',
            'products' => array(
                $product('PGS-4001', 'sports-bicycle.jpg', lang('City Bike'), lang('A light aluminium frame, seven gears and a comfortable saddle.'), 449, 16999, array('featured' => true)),
                $product('PGS-4002', 'sports-cup-straw.jpg', lang('Sports Bottle'), lang('Keeps drinks cold for 24 hours, with a leak-proof lid and a straw.'), 22, 799, array('new' => true)),
                $product('PGS-4003', 'sports-compass.jpg', lang('Hiking Compass'), lang('A reliable compass with a sighting mirror and a lanyard.'), 29, 1099),
                $product('PGS-4004', 'sports-stopwatch.jpg', lang('Digital Stopwatch'), lang('Lap times to the hundredth of a second, on a large display.'), 19, 699),
            ),
        ),
        // Not one of the menus' categories: the footer links it.
        'gift_cards' => array(
            'parent' => 'store', 'sort_order' => 5,
            'title' => lang('Gift Cards'), 'description' => lang('A gift card for anything in the store, sent by e-mail with its code.'),
            'image' => 'gift-card.jpg',
            'products' => array(
                $product('PGS-5001', 'gift-card.jpg', lang('Store Gift Card'), lang('A gift card for anything in the store, sent by e-mail with its code on the day you choose.'), 25, 1000,
                    array('gift_card' => $card_email, 'keywords' => lang('gift card, gift, voucher, present'))),
                $product('PGS-5002', 'gift-card.jpg', lang('Large Gift Card'), lang('A larger gift card for a birthday or a big day, sent by e-mail with its code on the day you choose.'), 100, 4000,
                    array('gift_card' => $card_email, 'keywords' => lang('gift card, gift, voucher, present, birthday'))),
            ),
        ),
    ),
);

// ── Search sections ─────────────────────────────────────────────────────
// The parts of the pages the site search points a result at (Search and
// SERP in the editor's options): a result that matches one links to it,
// the words are marked when the visitor arrives, and the page's structured
// data names it. A part is found by its id ('#…') or by the name it has in
// the layer tree, once per page; it keeps an id it already has. The topics
// are words a visitor may search for that the part does not say itself.
// Parts inside a shared component or a widget belong to that, not to the
// page, so only the page's own parts are listed here.
$search_sections = array(
    'help' => array(
        lang('Help Topics') => array('shipping-returns-payment', lang('shipping, delivery, dispatch, returns, refund, payment, card, bank transfer')),
    ),
    'contact' => array(
        lang('Contact Details') => array('contact-details', lang('address, phone, e-mail, opening hours, location')),
    ),
);
$searchable_tree = function ($node, $marks, &$used) use (&$searchable_tree) {
    if (!is_array($node)) return $node;
    if (isset($node['props']) && is_array($node['props'])) {
        $p = $node['props'];
        $name = isset($p['customName']) ? (string)$p['customName'] : (isset($p['_label']) ? (string)$p['_label'] : '');
        $key = null;
        if (!empty($p['id']) && isset($marks['#' . $p['id']]) && !isset($used['#' . $p['id']])) {
            $key = '#' . $p['id'];
        } elseif ($name !== '' && isset($marks[$name]) && !isset($used[$name])) {
            $key = $name;
        }
        if ($key !== null) {
            $used[$key] = true;
            if (empty($p['id'])) $node['props']['id'] = $marks[$key][0];
            $node['props']['searchSection'] = true;
            if ($marks[$key][1] !== '') $node['props']['searchKeywords'] = $marks[$key][1];
        }
    }
    if (!empty($node['children']) && is_array($node['children'])) {
        foreach ($node['children'] as $i => $child) $node['children'][$i] = $searchable_tree($child, $marks, $used);
    }
    return $node;
};
foreach ($pages as $i => $p) {
    if (!isset($search_sections[$p['key']])) continue;
    $used = array();
    $pages[$i]['tree'] = $searchable_tree($p['tree'], $search_sections[$p['key']], $used);
}

// The template's User Styles: the look and palette chosen for the design
// draw everything else. They keep a palette's primary and second coloured
// text readable where the page's own colours do not reach it.
$store_css = implode("\n", array(
    // The header's menu wraps where the visitor's text is large.
    pg_design_template_large_text_nav_css('lg'),
    // The numbered steps of the affiliate page: a round badge of one size.
    '.ps-step-number{width:2rem;height:2rem}',
    // Light theme, grey sections: Coral's primary is made readable on the
    // page background and falls to 4.46:1 on this grey. Primary text, links
    // and outline buttons there take the primary darkened a seventh towards
    // the text colour where the browser mixes colours, else its emphasis
    // tint. The dark rules below are more specific and win in dark.
    '.bg-body-tertiary :is(.text-primary,.link-primary){color:var(--bs-primary-text-emphasis)!important}',
    '.bg-body-tertiary :is(.btn-outline-primary,.btn-link){--bs-btn-color:var(--bs-primary-text-emphasis)}',
    '@supports (color:color-mix(in srgb,red 50%,blue)){'
        . '.bg-body-tertiary :is(.text-primary,.link-primary){color:color-mix(in srgb,var(--bs-primary) 85%,var(--bs-emphasis-color))!important}'
        . '.bg-body-tertiary :is(.btn-outline-primary,.btn-link){--bs-btn-color:color-mix(in srgb,var(--bs-primary) 85%,var(--bs-emphasis-color))}}',
    // Dark theme, grey sections (the account bar, the category bands, page
    // headers): the palette's primary and second colours are made readable
    // on the page background and fall to about 4:1 on this lighter grey
    // (Coral 4.13:1). Links, eyebrows, the Log In link and outline buttons
    // there take the primary's emphasis tint, lightened a fifth towards the
    // text colour where the browser mixes colours, and the second colour
    // gives way to the body's second text colour.
    '[data-bs-theme=dark] .bg-body-tertiary :is(.text-primary,.link-primary){color:var(--bs-primary-text-emphasis)!important}',
    '[data-bs-theme=dark] .bg-body-tertiary :is(.btn-outline-primary,.btn-link){--bs-btn-color:var(--bs-primary-text-emphasis)}',
    '@supports (color:color-mix(in srgb,red 50%,blue)){'
        . '[data-bs-theme=dark] .bg-body-tertiary :is(.text-primary,.link-primary){color:color-mix(in srgb,var(--bs-primary-text-emphasis) 80%,var(--bs-emphasis-color))!important}'
        . '[data-bs-theme=dark] .bg-body-tertiary :is(.btn-outline-primary,.btn-link){--bs-btn-color:color-mix(in srgb,var(--bs-primary-text-emphasis) 80%,var(--bs-emphasis-color))}}',
    '[data-bs-theme=dark] .bg-body-tertiary .link-secondary{color:var(--bs-secondary-color)!important}',
    '[data-bs-theme=dark] .bg-body-tertiary .btn-outline-secondary{--bs-btn-color:var(--bs-secondary-color)}',
    // Pills, tabs and underlined links there (the staff bar) read the link
    // colour: they take the same tint.
    '[data-bs-theme=dark] .bg-body-tertiary .nav{--bs-nav-link-color:var(--bs-primary-text-emphasis)}',
    '@supports (color:color-mix(in srgb,red 50%,blue)){[data-bs-theme=dark] .bg-body-tertiary .nav{--bs-nav-link-color:color-mix(in srgb,var(--bs-primary-text-emphasis) 80%,var(--bs-emphasis-color))}}',
    // The primary's soft tint (the account card, soft bands): a palette's
    // primary and second colours are made readable on the page background
    // and fall under 4.5:1 here with several palettes (Coral 3.41:1, the
    // second colour of Graphite 3.16:1). Text, links and outline buttons
    // take the colour's emphasis tint, Bootstrap's pair for a soft tint.
    '.bg-primary-subtle :is(.text-primary,.link-primary){color:var(--bs-primary-text-emphasis)!important}',
    '.bg-primary-subtle :is(.btn-outline-primary,.btn-link){--bs-btn-color:var(--bs-primary-text-emphasis)}',
    '.bg-primary-subtle .link-secondary{color:var(--bs-secondary-text-emphasis)!important}',
    '.bg-primary-subtle .btn-outline-secondary{--bs-btn-color:var(--bs-secondary-text-emphasis)}',
    // The home's pinned look: the pins on the lamp, the mug and the clock
    // of the Home & Living picture (the family places them for its own
    // sample photo).
    '.ps-look .pg-store-pin-1{top:36%;left:28%}.ps-look .pg-store-pin-2{top:50%;left:68%}.ps-look .pg-store-pin-3{top:76%;left:52%}',
));

return array(
    'name'        => lang('Online Store'),
    'version'     => '1.6.12',
    // Switched on at the first Publish where they are off: the shop, and
    // the forms the newsletter, the contact page and the blog's staff form
    // are.
    'features'    => array('commerce', 'forms'),
    'framework'   => 'bootstrap5',
    'order'       => 20,
    'icon'        => 'bi-bag-heart',
    // The picture on the template's card and beside the designs made from
    // it: a shop front (pg_design_thumb_svg()).
    'thumb'       => 'store',
    'requires'    => 'ecommerce',
    'description' => lang('A shop front: a home page that shows four categories in four layouts and the store\'s Google reviews, a menu that opens the categories, the shop with filters, one product page, cart, checkout and account pages, an affiliate sign-up page, a blog, an inbox, a staff area, a help page, a support center that searches the whole store and a newsletter.'),

    // The theme the template is made for; the operator can pick another
    // before opening it, and change it later in the editor.
    'look'        => 'modern-sharp',
    'palette'     => 'coral',
    'palettes'    => array('berry', 'deep-teal', 'coral'),
    'looks'       => array('modern-sharp', 'pill'),

    // What the installer lists on the template's card, after the points
    // every template shares.
    'highlights'  => array(
        lang('A catalog to start from: four categories and their products, with pictures.'),
        lang('Gift cards on sale, sent by e-mail with their code.'),
        lang('A newsletter form on the pages: every address joins one contact group, ready for e-mail campaigns.'),
        lang('A blog with sample posts, an inbox for the conversations with customers and a staff area come ready.'),
        lang('The store\'s Google reviews on the home page, and an affiliate sign-up page for the customers who recommend it.'),
    ),

    // Made (or found again) when the template is opened; see _pg_tpl_folders().
    'folders'     => array(
        'root'         => array('name' => 'pinegrap_store', 'access' => 'public'),
        'public'       => array('name' => 'public', 'parent' => 'root', 'access' => 'public'),
        'registration' => array('name' => 'registration', 'parent' => 'root', 'access' => 'registration'),
        'private'      => array('name' => 'private', 'parent' => 'root', 'access' => 'private'),
    ),

    'catalog'        => $catalog,

    'contact_groups' => array(
        'newsletter' => array(
            'name'         => lang('Newsletter Subscribers'),
            'description'  => lang('Our news by e-mail. You can leave this list at any time.'),
            'subscription' => true,
        ),
    ),

    'pages'       => $pages,

    // The sector's own pages, compared beside home by the likeness test
    // (pg_design_template_likeness_pages()).
    'signature_pages' => array('help'),

    'widgets'     => $widgets,

    'shared'      => array(
        'account_bar'  => array('name' => lang('Store Account Bar'), 'tree' => $account_bar_tree()),
        'announcement' => array('name' => lang('Store Announcement'), 'tree' => $announcement()),
        'header'       => array('name' => lang('Store Header'), 'tree' => $header()),
        'footer'       => array('name' => lang('Store Footer'), 'tree' => $footer()),
        'staff_bar'    => array('name' => lang('Store Staff Bar'), 'tree' => $staff_bar()),
        'email_header' => array('name' => lang('Store E-mail Header'), 'tree' =>
            $el('div', 'px-4 py-3 border-bottom', lang('E-mail Header'), array(
                $link('{{site_name}}', '{{page:home}}', 'fs-5 fw-bold text-decoration-none link-body-emphasis',
                    array($attr('style', 'font-size:18px;font-weight:700;color:#111827;text-decoration:none'))),
            ), $mail_style('padding:16px 24px;border-bottom:1px solid #e5e7eb'))),
        'email_footer' => array('name' => lang('Store E-mail Footer'), 'tree' =>
            $el('div', 'px-4 py-3 border-top small text-body-secondary', lang('E-mail Footer'), array(
                $para('© {{year}} {{site_name}}', 'mb-1', array('_attrs' => array($attr('style', 'margin:0 0 4px')))),
                $link(lang('Visit the Store'), '{{page:home}}', 'link-secondary',
                    array($attr('style', 'color:#6b7280'))),
            ), $mail_style('padding:16px 24px;border-top:1px solid #e5e7eb;font-size:13px;color:#6b7280'))),
    ),

    'assets'      => array(
        // The Online Store family's rules for the blocks the pages place
        // (designer-blocks-store), then the template's own.
        'css' => pg_design_template_user_styles(array('store-campaign', 'store-look'), $store_css),
    ),
);
